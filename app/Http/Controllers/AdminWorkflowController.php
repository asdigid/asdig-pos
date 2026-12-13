<?php

namespace App\Http\Controllers;

use App\Inventory\CatalogPricing;
use App\Inventory\CatalogTax;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\ReceiptPrint;
use App\Operations\StoreSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminWorkflowController extends Controller
{
    public function index(Request $request): View
    {
        $workflow = $request->route('workflow');
        [$title, $description, $kind, $statuses] = match ($workflow) {
            'register-returns' => ['Returns', 'Review customer returns and their original sales.', 'customer-return', ['posted']],
            'register' => ['Held orders', 'Review saved orders, payment status, and discarded orders.', 'register-hold', ['held', 'open', 'discarded']],
            'register-shifts' => ['Cashier shifts', 'Compare expected and counted cash on closed shifts.', 'register-shift', ['open', 'closed']],
            'reports.activity' => ['Transaction activity', 'Review recorded receipt prints, voids, stock movements, and till activity.', 'sales', []],
        };
        $activity = $workflow === 'reports.activity';
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'location' => ['nullable', Rule::exists('pos_records', 'id')->where('kind', 'locations')],
            'status' => ['nullable', Rule::in($statuses)],
            'q' => 'nullable|string|max:120',
        ]);
        $activityModules = [
            'customer-return' => 'register-returns', 'receiving' => 'receiving', 'supplier-return' => 'register-stock',
            'stock-count' => 'stock-counts', 'stock-transfer' => 'stock-transfers', 'register-shift' => 'register-shifts',
        ];
        $kinds = $activity ? ['sales', ...array_keys(array_filter($activityModules,
            fn ($module) => $request->user()->hasModulePermission($module, 'view')))] : [$kind];
        $records = PosRecord::whereIn('kind', $kinds)
            ->when($statuses !== [], fn ($query) => $query->whereIn('status', $statuses))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($workflow !== 'register-shifts' && isset($filters['location']),
                fn ($query) => $query->where('location_id', $filters['location']))
            ->when(isset($filters['q']), fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('reference', '%'.$filters['q'].'%')
                ->orWhereLike('title', '%'.$filters['q'].'%')
                ->orWhereHas('customer', fn ($customer) => $customer->whereLike('name', '%'.$filters['q'].'%'))
                ->orWhereHas('user', fn ($user) => $user->whereLike('name', '%'.$filters['q'].'%'))
                ->orWhereHas('related', fn ($original) => $original->whereLike('reference', '%'.$filters['q'].'%'))));

        if ($activity) {
            $timezone = config('inventory.timezone');
            $fromUtc = isset($filters['from']) ? Carbon::parse($filters['from'], $timezone)->utc() : null;
            $beforeUtc = isset($filters['to']) ? Carbon::parse($filters['to'], $timezone)->addDay()->utc() : null;
            $rows = DB::table('pos_postings')
                ->joinSub($records->select('id', 'kind', 'reference', 'location_id'), 'record', 'record.id', '=', 'pos_postings.pos_record_id')
                ->leftJoin('pos_records as outlet', 'outlet.id', '=', 'record.location_id')
                ->when($fromUtc, fn ($query) => $query->where('pos_postings.created_at', '>=', $fromUtc))
                ->when($beforeUtc, fn ($query) => $query->where('pos_postings.created_at', '<', $beforeUtc))
                ->select('pos_postings.*', 'record.reference', 'record.kind', 'outlet.title as outlet')
                ->orderByDesc('pos_postings.id')->simplePaginate(30)
                ->through(function (object $row) use ($timezone): object {
                    $row->recorded_at = Carbon::parse($row->created_at, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i:s');

                    return $row;
                });
        } else {
            $rows = $records->with(['location', 'user', 'related', 'customer'])
                ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('occurred_on', '>=', $date))
                ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('occurred_on', '<=', $date))
                ->latest('id')->simplePaginate(30);
        }

        return view('admin.operations.workflow', [
            'title' => $title, 'description' => $description, 'workflow' => $workflow, 'activity' => $activity,
            'rows' => $rows->appends($filters), 'filters' => $filters, 'statuses' => $statuses,
            'locations' => $workflow === 'register-shifts' ? collect() : PosRecord::where('kind', 'locations')->orderBy('title')->get(['id', 'title']),
        ]);
    }
    public function showReturn(int $record): View
    {
        $return = $this->returnRecord($record);

        return view('admin.operations.sales-workflow-detail', [
            'title' => 'Return details', 'description' => 'Review the returned items and settlement.',
            'record' => $return, 'isReturn' => true,
        ]);
    }

    public function returnReceipt(Request $request, int $record): View
    {
        $return = $this->returnRecord($record);
        $autoPrint = $request->boolean('print');
        if ($autoPrint) {
            ReceiptPrint::issue($return, $request->user());
        }

        return view('register.return-receipt', [
            'return' => $return, 'autoPrint' => $autoPrint,
            'printAction' => ReceiptPrint::allowedAction($return, $request->user()),
            'template' => StoreSettings::get('receipt-template'), 'store' => StoreSettings::get('store-config'),
            'printRoute' => 'admin.register-returns.receipt',
            'backUrl' => route('admin.register-returns.show', $return),
            'backLabel' => 'Back to return details',
        ]);
    }

    private function returnRecord(int $record): PosRecord
    {
        return PosRecord::where('kind', 'customer-return')->where('status', 'posted')
            ->with(['lines', 'related', 'location', 'customer', 'user'])->findOrFail($record);
    }

    public function showHeldOrder(int $record, CatalogPricing $pricing): View
    {
        $hold = PosRecord::where('kind', 'register-hold')->whereIn('status', ['held', 'open', 'discarded'])
            ->with(['customer', 'location', 'user'])->findOrFail($record);
        $cart = $hold->details['lines'] ?? [];
        $products = InventoryRecord::whereIn('id', array_column($cart, 'item'))
            ->whereIn('kind', ['items', 'item-kits'])
            ->with(['targets' => fn ($query) => $query->whereIn('inventory_links.role', ['category', 'modifiers'])])
            ->get()->keyBy('id');
        $tier = CatalogPricing::customerTier($hold->customer?->trashed() ? null : $hold->customer);
        $settings = StoreSettings::get('store-config');
        $inclusive = $settings['tax_price_mode'] === 'inclusive';
        $lines = collect($cart)->map(function (array $line) use ($products, $pricing, $tier, $settings, $inclusive): array {
            $product = $products->get($line['item']);
            $quantity = (int) $line['quantity'];
            $modifiers = $product?->targets->where('pivot.role', 'modifiers')->whereIn('id', $line['modifiers'] ?? []);
            $amount = null;
            if ($product && $modifiers->count() === count($line['modifiers'] ?? [])) {
                $price = $pricing->quote($product, tier: $tier)['price'] + $modifiers->sum('details.additional_price');
                $discount = $line['discount_amount'] ?? intdiv($price * (int) round(($line['discount'] ?? 0) * 100) + 5000, 10000);
                if ($discount <= $price) {
                    $unit = $price - $discount;
                    $rate = CatalogTax::basisPoints($product, (float) $settings['default_tax_rate']);
                    $amount = $quantity * ($unit + ($inclusive ? 0 : CatalogTax::unitAmount($unit, $rate, false)));
                }
            }

            return [
                'name' => $product?->name ?? 'Unavailable item #'.$line['item'],
                'quantity' => $quantity, 'modifiers' => $modifiers?->pluck('name')->all() ?? [], 'amount' => $amount,
            ];
        });

        return view('admin.operations.sales-workflow-detail', [
            'title' => 'Held order details', 'description' => 'Review saved items and payment status. Estimates use current prices.',
            'record' => $hold, 'isReturn' => false, 'heldLines' => $lines,
            'paymentLocked' => ($hold->details['payment_lock']['expires_at'] ?? 0) > now()->getTimestamp(),
            'estimate' => $lines->isNotEmpty() && $lines->every(fn (array $line) => $line['amount'] !== null) ? $lines->sum('amount') : null,
        ]);
    }

}
