<?php

namespace App\Http\Controllers;

use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\StockLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OutletStockTransferController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['q' => 'nullable|string|max:150', 'item' => 'nullable|integer|min:1']);
        $search = $data['q'] ?? '';
        $selected = isset($data['item'])
            ? InventoryRecord::where('kind', 'items')->findOrFail($data['item'])
            : null;
        $items = InventoryRecord::where('kind', 'items')
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
            ->orderBy('name')->orderBy('id')->simplePaginate(15, pageName: 'items_page')->withQueryString();

        return view($request->routeIs('admin.*') ? 'admin.operations.stock-transfers' : 'register.stock-transfers', [
            'locations' => PosRecord::where('kind', 'locations')->where('status', 'active')->orderBy('title')->get(),
            'transfers' => PosRecord::where('kind', 'stock-transfer')->with(['lines', 'user'])
                ->latest('id')->simplePaginate(20, pageName: 'history_page')->withQueryString(),
            'items' => $items, 'selected' => $selected, 'search' => $search,
        ]);
    }

    public function dispatch(Request $request, StockLedger $ledger): RedirectResponse
    {
        $data = $request->validate([
            'source' => 'required|integer|min:1',
            'destination' => 'required|integer|min:1|different:source',
            'item' => 'required|integer|min:1',
            'quantity' => 'required|integer|min:1|max:999999999',
            'notes' => 'nullable|string|max:1000',
            'token' => 'required|uuid',
        ]);
        $previous = fn () => PosRecord::where('kind', 'stock-transfer')
            ->where('user_id', $request->user()->id)->where('submission_token', $data['token'])->exists();

        try {
            DB::transaction(function () use ($request, $ledger, $data, $previous): void {
                if ($previous()) {
                    return;
                }

                $outlets = PosRecord::where('kind', 'locations')->where('status', 'active')
                    ->whereKey([(int) $data['source'], (int) $data['destination']])
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                if ($outlets->count() !== 2) {
                    throw ValidationException::withMessages(['destination' => 'Choose two different active outlets.']);
                }

                $item = InventoryRecord::where('kind', 'items')->lockForUpdate()->findOrFail($data['item']);
                if ($previous()) {
                    return;
                }
                $quantity = (int) $data['quantity'];
                if (StockLedger::onHand($item, (int) $data['source']) < $quantity) {
                    throw ValidationException::withMessages(['quantity' => 'The source outlet does not have enough stock to dispatch this transfer.']);
                }

                $transfer = PosRecord::create([
                    'kind' => 'stock-transfer', 'status' => 'in-transit',
                    'title' => $item->name, 'reference' => (string) Str::ulid(),
                    'submission_token' => $data['token'], 'user_id' => $request->user()->id,
                    'location_id' => $data['source'], 'related_id' => $data['destination'],
                    'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                    'details' => [
                        'notes' => $data['notes'] ?? null,
                        'sku' => $item->code,
                        'source' => $outlets[$data['source']]->title,
                        'destination' => $outlets[$data['destination']]->title,
                    ],
                ]);
                $transfer->lines()->create([
                    'inventory_record_id' => $item->id, 'name' => $item->name, 'quantity' => $quantity, 'unit_price' => 0,
                ]);
                $ledger->transfer($transfer, $item, $quantity, receiving: false);
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            if (! $previous()) {
                throw $exception;
            }
        }

        return to_route($request->routeIs('admin.*') ? 'admin.stock-transfers' : 'register.stock-transfers')->with('stock_transfer_status', 'Stock dispatched.');
    }

    public function receive(Request $request, int $transfer, StockLedger $ledger): RedirectResponse
    {
        DB::transaction(function () use ($request, $transfer, $ledger): void {
            $record = PosRecord::where('kind', 'stock-transfer')->lockForUpdate()->findOrFail($transfer);
            if ($record->status === 'received') {
                return;
            }
            abort_unless($record->status === 'in-transit', 409);

            $line = $record->lines()->sole();
            $item = InventoryRecord::where('kind', 'items')->lockForUpdate()->findOrFail($line->inventory_record_id);
            if (StockLedger::onHand($item, $record->related_id) + $line->quantity > 999999999) {
                throw ValidationException::withMessages(['quantity' => 'Receiving this transfer would exceed the destination stock limit.']);
            }
            $ledger->transfer($record, $item, $line->quantity, receiving: true);
            $record->update([
                'status' => 'received',
                'details' => [...$record->details,
                    'received_by' => $request->user()->id,
                    'receiver_name' => $request->user()->name,
                    'received_at' => now(config('inventory.timezone'))->toDateTimeString(),
                ],
            ]);
        }, 5);

        return back()->with('stock_transfer_status', 'Stock received.');
    }
}
