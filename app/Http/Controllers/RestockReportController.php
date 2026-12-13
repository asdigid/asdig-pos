<?php

namespace App\Http\Controllers;

use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\PurchaseOrder;
use App\Operations\StockLedger;
use App\Operations\StoreSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RestockReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'outlet' => ['nullable', ...$this->outletRules()],
            'q' => 'nullable|string|max:150',
            'all_items' => 'nullable|boolean',
        ]);
        $outlets = PosRecord::where('kind', 'locations')->where('status', 'active')->orderBy('title')->get(['id', 'title']);
        $store = StoreSettings::get('store-config');
        $outlet = $outlets->firstWhere('id', $filters['outlet'] ?? $store['default_location']) ?? $outlets->first();
        $search = $filters['q'] ?? '';
        $allItems = $request->boolean('all_items');
        $page = Paginator::resolveCurrentPage();
        $threshold = (int) $store['low_stock_at'];
        $target = min(999999999, max(1, $threshold * 2));
        $rows = [];

        if ($outlet) {
            [$threshold, $target, $rows] = DB::transaction(function () use ($outlet, $search, $allItems, $page, $threshold, $target): array {
                $saved = DB::table('pos_settings')->where('key', $this->settingsKey($outlet->id))->value('value');
                $policy = $saved ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : [];
                $threshold = $policy['threshold'] ?? $threshold;
                $target = $policy['target'] ?? $target;

                $incoming = DB::table('pos_lines')->join('pos_records', 'pos_records.id', '=', 'pos_lines.pos_record_id')
                    ->where('pos_records.kind', 'stock-transfer')->where('pos_records.status', 'in-transit')
                    ->where('pos_records.related_id', $outlet->id)->groupBy('inventory_record_id')
                    ->selectRaw('inventory_record_id, SUM(quantity) AS units')->pluck('units', 'inventory_record_id');
                $onOrder = [];
                foreach (PosRecord::where('kind', 'purchase-orders')->where('location_id', $outlet->id)
                    ->whereIn('status', ['issued', 'partial'])->with('lines')->lazyById() as $order) {
                    $received = PurchaseOrder::received($order->id);
                    foreach ($order->lines as $line) {
                        $id = $line->inventory_record_id;
                        $onOrder[$id] = ($onOrder[$id] ?? 0) + max(0, $line->quantity - ($received[$id] ?? 0));
                    }
                }
                $items = InventoryRecord::where('kind', 'items')
                    ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                        ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
                    ->orderBy('name')->orderBy('id')->cursor();

                $rows = $items->filter(fn (InventoryRecord $item) => $allItems
                    || isset($item->details['outlet_stock'][$outlet->id]) || $incoming->has($item->id) || isset($onOrder[$item->id]))
                    ->map(function (InventoryRecord $item) use ($outlet, $incoming, $onOrder, $target): array {
                        $onHand = StockLedger::onHand($item, $outlet->id);
                        $inTransit = (int) $incoming->get($item->id, 0);

                        $supplierDue = $onOrder[$item->id] ?? 0;
                        $projected = $onHand + $inTransit + $supplierDue;

                        return [
                            'item' => $item, 'onHand' => $onHand, 'incoming' => $inTransit, 'onOrder' => $supplierDue,
                            'projected' => $projected, 'suggested' => max(0, $target - $projected),
                        ];
                    })->filter(fn (array $row) => $row['onHand'] <= $threshold)
                    ->skip(($page - 1) * 25)->take(26)->values()->all();

                return [$threshold, $target, $rows];
            });
        }

        return view('admin.operations.restock', [
            'title' => 'Restock Suggestions',
            'description' => 'See what each outlet should add after accounting for stock already on the way.',
            ...compact('outlets', 'outlet', 'threshold', 'target', 'search', 'allItems'),
            'rows' => (new Paginator($rows, 25, $page, ['path' => $request->url()]))->withQueryString(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'outlet' => ['required', ...$this->outletRules()],
            'threshold' => 'required|integer|min:0|max:999999999',
            'target' => 'required|integer|gte:threshold|min:1|max:999999999',
        ]);
        DB::table('pos_settings')->upsert([[
            'key' => $this->settingsKey((int) $data['outlet']),
            'value' => json_encode(['threshold' => (int) $data['threshold'], 'target' => (int) $data['target']], JSON_THROW_ON_ERROR),
        ]], ['key'], ['value']);

        return to_route('admin.reports.restock', ['outlet' => $data['outlet']])->with('restock_status', 'Outlet targets saved.');
    }

    private function outletRules(): array
    {
        return ['integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')->where('status', 'active')];
    }

    private function settingsKey(int $outlet): string
    {
        return "restock-outlet-$outlet";
    }
}
