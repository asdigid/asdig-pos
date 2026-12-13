<?php

namespace App\Http\Controllers;

use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\SupplierInvoiceMatch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierInvoiceMatchController extends Controller
{
    public function edit(int $record): View
    {
        $invoice = PosRecord::where('kind', 'supplier-invoices')->where('status', '!=', 'voided')
            ->with('related')->findOrFail($record);
        $match = $invoice->details['purchase_match'] ?? [];
        $orders = PosRecord::where('kind', 'purchase-orders')->where('related_id', $invoice->related_id)
            ->whereIn('status', ['issued', 'partial', 'received'])->latest('id')->get();
        $receipts = PosRecord::where('kind', 'receiving')->where('related_id', $invoice->related_id)
            ->where('status', 'posted')->latest('id')->get();
        $products = InventoryRecord::where('kind', 'items')->orderBy('name')->get(['id', 'name', 'code']);

        return view('admin.operations.supplier-invoice-match-form', [
            'title' => 'Match supplier invoice', 'description' => 'Link purchasing records and enter the quantities and unit prices billed by the supplier.',
            ...compact('invoice', 'match', 'orders', 'receipts', 'products'),
        ]);
    }

    public function update(Request $request, int $record): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => 'nullable|integer|min:1',
            'receipt_ids' => 'nullable|array|max:50|required_without:order_id',
            'receipt_ids.*' => 'required|integer|distinct|min:1',
            'lines' => 'required|array|min:1|max:50',
            'lines.*' => 'required|array:item,quantity,cost',
            'lines.*.item' => ['required', 'integer', 'distinct', Rule::exists('inventory_records', 'id')->where('kind', 'items')],
            'lines.*.quantity' => 'required|integer|min:1|max:999999',
            'lines.*.cost' => 'required|integer|min:0|max:999999999',
        ]);

        DB::transaction(function () use ($request, $record, $data): void {
            $invoice = PosRecord::where('kind', 'supplier-invoices')->where('status', '!=', 'voided')->lockForUpdate()->findOrFail($record);
            $orderId = isset($data['order_id']) ? (int) $data['order_id'] : null;
            $order = $orderId ? PosRecord::where('kind', 'purchase-orders')->where('related_id', $invoice->related_id)
                ->whereIn('status', ['issued', 'partial', 'received'])->lockForUpdate()->find($orderId) : null;
            if ($orderId && ! $order) {
                throw ValidationException::withMessages(['order_id' => 'Choose an issued purchase order from this supplier.']);
            }

            $receiptIds = array_map('intval', $data['receipt_ids'] ?? []);
            $receipts = PosRecord::where('kind', 'receiving')->where('related_id', $invoice->related_id)->where('status', 'posted')
                ->whereKey($receiptIds)->orderBy('id')->lockForUpdate()->get();
            if ($receipts->count() !== count($receiptIds) || ($order && $receipts->contains(
                fn (PosRecord $receipt) => (int) ($receipt->details['purchase_order_id'] ?? 0) !== $order->id,
            ))) {
                throw ValidationException::withMessages(['receipt_ids' => 'Choose posted receipts from this supplier and the selected purchase order.']);
            }
            foreach ($receiptIds as $receiptId) {
                if (PosRecord::where('kind', 'supplier-invoices')->where('status', '!=', 'voided')->whereKeyNot($invoice->id)
                    ->whereJsonContains('details->purchase_match->receipt_ids', $receiptId)->exists()) {
                    throw ValidationException::withMessages(['receipt_ids' => 'A selected receipt is already linked to another active invoice.']);
                }
            }

            $items = InventoryRecord::whereIn('id', array_column($data['lines'], 'item'))->pluck('name', 'id');
            $billed = [];
            foreach ($data['lines'] as $line) {
                $id = (int) $line['item'];
                $billed[$id] = ['name' => $items[$id], 'quantity' => (int) $line['quantity'], 'unit_cost' => (int) $line['cost']];
            }
            $match = ['order_id' => $orderId, 'receipt_ids' => $receiptIds, 'billed' => $billed];
            if (($invoice->details['purchase_match'] ?? []) != $match) {
                $details = $invoice->details;
                unset($details['purchase_match_approval']);
                $invoice->update(['details' => [
                    ...$details, 'purchase_match' => $match, 'purchase_match_by' => $request->user()->id,
                ]]);
                $invoice->postings()->create(['action' => 'invoice-match', 'note' => 'Updated by '.$request->user()->name]);
            }
        }, 5);

        return to_route('admin.invoices.suppliers.show', $record)->with('operation_status', 'Invoice match saved.');
    }
}
