<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\PurchaseOrder;
use App\Operations\StockLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseOrderReceivingController extends Controller
{
    public function store(Request $request, int $record, StockLedger $stock): RedirectResponse
    {
        $data = $request->validate([
            'token' => 'required|uuid',
            'reference' => 'nullable|string|max:100',
            'quantities' => 'required|array|max:50',
            'quantities.*' => 'nullable|integer|min:0|max:999999',
        ]);

        DB::transaction(function () use ($request, $record, $stock, $data): void {
            $order = PosRecord::where('kind', 'purchase-orders')->lockForUpdate()->findOrFail($record);
            if (PurchaseOrder::receipts($order->id)->where('submission_token', $data['token'])->exists()) {
                return;
            }
            if (! in_array($order->status, ['issued', 'partial'], true)) {
                throw ValidationException::withMessages(['quantities' => 'Issue the order before receiving against it.']);
            }
            $received = PurchaseOrder::received($order->id);
            $ordered = $order->lines->keyBy('inventory_record_id');
            $lines = [];
            foreach ($data['quantities'] as $id => $quantity) {
                if (! $quantity) {
                    continue;
                }
                $line = $ordered->get($id);
                if (! $line || $quantity > $line->quantity - ($received[$id] ?? 0)) {
                    throw ValidationException::withMessages(['quantities' => 'Enter quantities within the amounts still due on this order.']);
                }
                $lines[] = ['item' => $line->inventory_record_id, 'quantity' => (int) $quantity, 'cost' => $line->unit_price];
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => 'Enter at least one quantity received.']);
            }

            $receipt = PosRecord::create([
                'kind' => 'receiving', 'status' => 'posted', 'title' => 'Receipt for '.$order->reference,
                'reference' => (string) Str::ulid(), 'submission_token' => $data['token'],
                'related_id' => $order->related_id, 'location_id' => $order->location_id, 'user_id' => $request->user()->id,
                'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                'details' => ['purchase_order_id' => $order->id, 'supplier_reference' => $data['reference'] ?? null],
            ]);
            $stock->post($receipt, $lines, null);
            PurchaseOrder::refreshStatus($order);
        }, 5);

        return to_route('admin.purchase-orders.show', $record)->with('operation_status', 'Delivery received and stock updated.');
    }
}
