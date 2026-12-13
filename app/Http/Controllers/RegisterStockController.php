<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\SaleReceiptNumber;
use App\Operations\StockLedger;
use App\Operations\StoreSettings;
use App\Operations\SalesApproval;
use App\Operations\SalesApprovalRequired;
use App\Operations\RegisterTill;
use App\Operations\RegisterRefund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterStockController extends Controller
{
    public function verifiedSource(Request $request): JsonResponse
    {
        $request->merge(['type' => 'verified-return']);

        return $this->source($request);
    }

    public function verifiedStore(Request $request, StockLedger $stock, RegisterTill $till, RegisterRefund $refund): JsonResponse
    {
        $request->merge(['type' => 'verified-return']);

        return $this->store($request, $stock, $till, $refund);
    }

    public function source(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:verified-return,supplier-return',
            'reference' => 'required|string|max:80',
        ]);
        $source = $this->findSource($request, $data['type'], $data['reference']);
        $used = $source->returnedQuantities();

        $items = $source->lines()->with('inventoryRecord')->get()
            ->filter(fn ($line) => $line->inventoryRecord?->kind === 'items'
                || isset($source->details['kit_components'][$line->id]))
            ->map(fn ($line) => [
                'id' => $line->id, 'name' => $line->name,
                'remaining' => $line->quantity - ($used[$line->id] ?? 0),
                'price' => $this->returnPrice($source, $line),
                'unit_price' => $line->unit_price,
                'discount' => $source->details['line_discounts'][$line->id] ?? 0,
            ])->filter(fn ($line) => $line['remaining'] > 0)->values();
        if ($data['type'] !== 'verified-return' || ! $request->boolean('summary')) {
            return response()->json($items);
        }

        $invoiceBalance = PosRecord::where('kind', 'customer-invoices')->where('related_id', $source->id)
            ->where('status', '!=', 'voided')->value('balance');

        return response()->json([
            'items' => $items,
            'reference' => $source->receiptNumber(),
            'customer' => $source->customer?->name,
            'pricing_customer' => $source->customer && ! $source->customer->trashed()
                ? \App\Operations\CustomerAccount::registerData($source->customer) : null,
            'date' => $source->occurred_on,
            'amount' => $source->amount,
            'previously_returned' => array_sum($used),
            'payment' => $source->details['payment_method'] ?? null,
            'invoice_balance' => (int) $invoiceBalance,
            ...(($source->details['customer_account']['points_used'] ?? 0) > 0 ? ['points_redeemed' => true] : []),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, StockLedger $stock, RegisterTill $till, RegisterRefund $refund): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:receiving,customer-return,verified-return,supplier-return',
            'token' => 'required|uuid',
            'supplier' => 'required_if:type,receiving|nullable|integer',
            'reference' => 'required_if:type,verified-return,supplier-return|nullable|string|max:80',
            'notes' => 'required_unless:type,receiving|nullable|string|max:1000',
            'refund_reference' => 'nullable|string|max:150',
            'replacement_total' => 'required_with:replacement|nullable|integer|min:0|max:9007199254740991',
            'cash_difference' => 'required_with:replacement|nullable|integer|min:0|max:9007199254740991',
            'replacement' => 'nullable|list|min:1|max:50',
            'replacement.*' => 'required|array:item,quantity',
            'replacement.*.item' => 'required|integer|min:1',
            'replacement.*.quantity' => 'required|integer|min:1|max:99999',
            'lines' => 'required|list|min:1|max:50',
            'lines.*.id' => 'required|integer|min:1|distinct',
            'lines.*.quantity' => 'required|integer|min:1|max:99999',
            'lines.*.cost' => 'required_if:type,receiving,customer-return|nullable|integer|min:0|max:999999999',
        ]);
        $approvals = new SalesApproval;
        $type = $data['type'];
        if ($type !== 'verified-return' && ! empty($data['replacement'])) {
            throw ValidationException::withMessages(['replacement' => 'Exchanges require a verified customer return.']);
        }
        $kind = $type === 'verified-return' ? 'customer-return' : $type;
        $previous = fn () => PosRecord::where('kind', $kind)->where('user_id', $request->user()->id)
            ->where('submission_token', $data['token'])->first();

        try {
            $record = $previous() ?? DB::transaction(function () use ($request, $stock, $data, $type, $kind, $till, $refund, $approvals): PosRecord {
                $settings = StoreSettings::get('store-config');
                if ($type === 'customer-return' && ! $settings['allow_unverified_returns']) {
                    throw ValidationException::withMessages(['type' => 'Returns without a receipt are disabled.']);
                }
                $shift = $type === 'verified-return' ? $till->lock($request->user()->id) : null;
                $source = isset($data['reference']) && in_array($type, ['verified-return', 'supplier-return'], true)
                    ? $this->findSource($request, $type, $data['reference'], true) : null;
                $supplier = $type === 'receiving'
                    ? PosRecord::where('kind', 'suppliers')->where('status', 'active')->lockForUpdate()->findOrFail($data['supplier']) : null;
                $used = $source ? $source->returnedQuantities() : [];
                $lines = [];
                $quantities = [];
                foreach ($data['lines'] as $input) {
                    $quantity = (int) $input['quantity'];
                    if ($source) {
                        $line = $source->lines()->find($input['id']);
                        if (! $line || $quantity > $line->quantity - ($used[$line->id] ?? 0)) {
                            throw ValidationException::withMessages(['lines' => 'A return quantity exceeds the remaining quantity on the original document.']);
                        }
                        $quantities[$line->id] = $quantity;
                        $lines[] = [
                            'item' => $line->inventory_record_id, 'quantity' => $quantity, 'cost' => $this->returnPrice($source, $line),
                            'kit_components' => $source->details['kit_components'][$line->id] ?? [],
                        ];
                    } else {
                        $lines[] = ['item' => $input['id'], 'quantity' => $quantity, 'cost' => $input['cost']];
                    }
                }

                $locationId = $source
                    ? (($source->details['outlet_stock_posted'] ?? false) ? $source->location_id : null)
                    : StoreSettings::registerLocation(StoreSettings::get('store-config'), $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE))?->id;

                $record = PosRecord::create([
                    'kind' => $kind, 'status' => 'posted', 'user_id' => $request->user()->id,
                    'reference' => (string) Str::ulid(), 'submission_token' => $data['token'],
                    'title' => match ($type) {
                        'receiving' => 'Register stock receipt',
                        'verified-return' => 'Verified customer return',
                        'supplier-return' => 'Supplier return',
                        default => 'Customer return without receipt',
                    },
                    'related_id' => $source?->id ?? $supplier?->id,
                    'customer_id' => $source?->customer_id,
                    'location_id' => $locationId,
                    'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                    'details' => ['notes' => $data['notes'] ?? null, 'returned_quantities' => $quantities],
                ]);
                $stock->post($record, $lines, null);
                if ($kind === 'customer-return') {
                    $exceptions = [];
                    $threshold = (int) $settings['approval_refund_at'];
                    if ($threshold > 0 && $record->amount >= $threshold) {
                        $exceptions[] = 'High-value return';
                    }
                    if ($type === 'customer-return' && $settings['approval_unverified_return']) {
                        $exceptions[] = 'Return without receipt';
                    }
                    $approvals->require($record, $data, $exceptions, $record->amount, $data['notes'] ?? '');
                }

                if ($type === 'verified-return') {
                    $refundAmount = $record->amount;
                    $exchange = [];
                    if (! empty($data['replacement'])) {
                        if (($source->details['customer_account']['points_used'] ?? 0) > 0) {
                            throw ValidationException::withMessages(['replacement' => 'Post the return first to restore points, then ring up the replacement separately.']);
                        }
                        if (PosRecord::where('kind', 'customer-invoices')->where('related_id', $source->id)
                            ->where('status', '!=', 'voided')->exists()) {
                            throw ValidationException::withMessages(['replacement' => 'Post the invoice return first, then ring up the replacement separately.']);
                        }
                        $settings = StoreSettings::get('store-config');
                        $replacement = PosRecord::create([
                            'kind' => 'sales', 'status' => 'completed', 'title' => 'Exchange sale',
                            'user_id' => $request->user()->id, 'customer_id' => $source->customer_id,
                            'location_id' => $locationId, 'related_id' => $record->id,
                            'reference' => SaleReceiptNumber::issue($settings, $locationId, now('Asia/Jakarta')->format('ym'), $record->location?->details['abbreviation'] ?? null),
                            'occurred_on' => $record->occurred_on,
                            'details' => ['payment_method' => 'exchange'],
                        ]);
                        $stock->post($replacement, $data['replacement'], null);
                        $difference = $replacement->amount - $record->amount;
                        if ($replacement->amount !== (int) $data['replacement_total']
                            || max(0, $difference) !== (int) $data['cash_difference']) {
                            throw ValidationException::withMessages(['replacement' => 'The exchange total changed. Refresh the cart and confirm the cash difference.']);
                        }
                        $refundAmount = max(0, -$difference);
                        $exchange = ['exchange_sale_id' => $replacement->id, 'exchange_credit' => min($record->amount, $replacement->amount), 'exchange_difference' => $difference];
                        $replacement->update(['details' => [
                            ...$replacement->details, 'exchange_credit' => $exchange['exchange_credit'], 'exchange_cash' => max(0, $difference),
                        ]]);
                        $till->post($shift, 'exchange-cash', max(0, $difference), $replacement->reference);
                    }
                    $settlement = $refund->record($source, $record, $refundAmount, $data['refund_reference'] ?? null);
                    $record->update(['details' => [...$record->details, ...$settlement, ...$exchange]]);
                    $till->post($shift, 'cash-refund', -($settlement['refunds']['cash'] ?? 0), $record->reference);
                }

                return $record;
            }, 5);
        } catch (SalesApprovalRequired $exception) {
            return $approvals->pending($exception);
        } catch (UniqueConstraintViolationException $exception) {
            $record = $previous() ?? throw $exception;
        }

        return response()->json([
            'reference' => $record->reference, 'amount' => $record->amount,
            ...($type === 'verified-return' ? ['return_receipt' => route('register.return.receipt', $record)] : []),
            ...array_intersect_key($record->details, array_flip(['refunds', 'invoice_credit', 'exchange_difference', 'points_restored'])),
            ...(!empty($record->details['exchange_sale_id']) ? [
                'exchange_receipt' => route('register.receipt', $record->details['exchange_sale_id']),
            ] : []),
        ]);
    }

    private function findSource(Request $request, string $type, string $reference, bool $lock = false): PosRecord
    {
        $sale = $type === 'verified-return';

        $receiptId = $sale ? PosRecord::receiptId($reference) : null;

        $sources = PosRecord::where('kind', $sale ? 'sales' : 'receiving')
            ->where('status', $sale ? 'completed' : 'posted')
            ->when($sale && ! $request->user()->can('administer-pos'), fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($lock, fn ($query) => $query->lockForUpdate());

        if (! $sale || $receiptId !== null) {
            return $sources->where($receiptId === null ? 'reference' : 'id', $receiptId ?? $reference)->firstOrFail();
        }

        $matches = $sources->whereIn('reference', SaleReceiptNumber::lookupReferences($reference))->limit(2)->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages(['reference' => 'Enter the full receipt number with hyphens.']);
        }

        return $matches->first() ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(PosRecord::class);
    }

    private function returnPrice(PosRecord $source, \App\Models\PosLine $line): int
    {
        $tax = $source->details['tax'] ?? [];
        $lineTax = ($tax['inclusive'] ?? false) ? 0 : ($tax['lines'][$line->id]['amount'] ?? 0);

        return $line->unit_price + intdiv($lineTax, $line->quantity);
    }
}
