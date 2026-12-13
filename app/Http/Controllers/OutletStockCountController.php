<?php

namespace App\Http\Controllers;

use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\StockLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OutletStockCountController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'location' => $this->locationRules(),
            'q' => 'nullable|string|max:150',
            'item' => 'nullable|integer|min:1',
            'movement' => 'nullable|in:adjust,history',
        ]);
        $location = isset($data['location']) ? (int) $data['location'] : null;
        $search = $data['q'] ?? '';
        $items = InventoryRecord::where('kind', 'items');
        $selected = isset($data['item']) ? (clone $items)->findOrFail($data['item']) : null;
        $mode = $data['movement'] ?? null;
        if ($mode !== null && $request->routeIs('admin.stock-counts')) {
            abort_unless($selected, 404);
            if ($mode === 'adjust') {
                abort_unless($request->user()->hasModulePermission('stock-counts', 'add'), 403);
            }

            return $this->itemMovements($selected, $location, $mode);
        }

        $records = $items->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
            ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
            ->orderBy('name')->orderBy('id')->simplePaginate(20)->withQueryString();

        $history = $selected ? PosRecord::where('kind', 'stock-count')->where('location_id', $location)
            ->whereHas('postings', fn ($query) => $query->where('inventory_record_id', $selected->id))
            ->with('user')->latest('id')->limit(10)->get() : collect();

        return view($request->routeIs('admin.*') ? 'admin.operations.stock-counts' : 'register.stock-counts', [
            'locations' => PosRecord::where('kind', 'locations')->where('status', 'active')->orderBy('title')->get(),
            'location' => $location, 'search' => $search, 'records' => $records,
            'selected' => $selected, 'history' => $history, 'token' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, StockLedger $ledger): RedirectResponse|JsonResponse
    {
        $adjusting = $request->routeIs('admin.stock-counts.store') && $request->input('movement') === 'adjust';
        if ($adjusting) {
            abort_unless($request->user()->hasModulePermission('stock-counts', 'view')
                && $request->user()->hasModulePermission('stock-counts', 'add'), 403);
        }

        $data = $request->validate([
            'location' => $this->locationRules(),
            'item' => 'required|integer|min:1',
            'expected' => 'required|integer|min:0|max:999999999',
            ...($adjusting
                ? ['delta' => 'required|integer|between:-999999999,999999999|not_in:0']
                : ['counted' => 'required|integer|min:0|max:999999999']),
            'reason' => 'required|string|max:1000',
            'token' => 'required|uuid',
            'q' => 'nullable|string|max:150',
        ]);
        $location = isset($data['location']) ? (int) $data['location'] : null;

        DB::transaction(function () use ($request, $ledger, $data, $location, $adjusting): void {
            $item = InventoryRecord::where('kind', 'items')->lockForUpdate()->findOrFail($data['item']);
            if (PosRecord::where('kind', 'stock-count')->where('user_id', $request->user()->id)
                ->where('submission_token', $data['token'])->exists()) {
                return;
            }

            $before = StockLedger::onHand($item, $location);
            if ($before !== (int) $data['expected']) {
                throw ValidationException::withMessages(['counted' => 'Stock changed since you opened this count. Review the current quantity and count again.']);
            }

            $counted = $adjusting ? $before + (int) $data['delta'] : (int) $data['counted'];
            if ($counted < 0 || $counted > 999999999) {
                throw ValidationException::withMessages(['delta' => 'The resulting stock must be between 0 and 999999999.']);
            }

            $record = PosRecord::create([
                'kind' => 'stock-count', 'status' => 'posted',
                'title' => $item->name, 'reference' => (string) Str::ulid(),
                'submission_token' => $data['token'], 'location_id' => $location,
                'user_id' => $request->user()->id, 'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                'details' => ['before' => $before, 'counted' => $counted, 'reason' => $data['reason']],
            ]);
            $ledger->count($record, $item, $counted, $data['reason']);
        }, 5);

        if ($adjusting && $request->expectsJson()) {
            return response()->json(['message' => 'Stock adjustment saved.']);
        }

        return to_route($request->routeIs('admin.*') ? 'admin.stock-counts' : 'register.stock-counts', ['location' => $location, 'item' => $data['item'], 'q' => $data['q'] ?? null, 'movement' => $adjusting ? 'adjust' : null])
            ->with('stock_count_status', $adjusting ? 'Stock adjustment saved.' : 'Stock count saved.');
    }

    private function itemMovements(InventoryRecord $selected, ?int $location, string $mode): View
    {
        $history = DB::table('pos_postings as movement')
            ->join('pos_records as record', 'record.id', '=', 'movement.pos_record_id')
            ->leftJoin('users as employee', 'employee.id', '=', 'record.user_id')
            ->where('movement.inventory_record_id', $selected->id)
            ->whereIn('movement.action', ['stock', 'stock-reversal', 'stock-count', 'transfer-dispatched', 'transfer-received'])
            ->where(function ($query) use ($location): void {
                $query->where(fn ($incoming) => $incoming->where('movement.action', 'transfer-received')
                    ->where('record.related_id', $location))
                    ->orWhere(fn ($other) => $other->where('movement.action', '!=', 'transfer-received')
                        ->where('record.location_id', $location));
            })
            ->orderByDesc('movement.id')->simplePaginate(25, [
                'movement.created_at', 'movement.action', 'movement.value', 'movement.note',
                'record.kind', 'record.reference', 'employee.name as employee',
            ])->withQueryString();

        return view('admin.operations.item-stock-movements', [
            ...compact('selected', 'location', 'mode', 'history'),
            'locations' => PosRecord::where('kind', 'locations')->where('status', 'active')->orderBy('title')->get(),
            'onHand' => StockLedger::onHand($selected, $location),
            'token' => (string) Str::uuid(),
        ]);
    }

    private function locationRules(): array
    {
        return ['nullable', 'integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')->where('status', 'active')];
    }
}
