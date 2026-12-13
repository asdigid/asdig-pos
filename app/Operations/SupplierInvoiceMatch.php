<?php

namespace App\Operations;

use App\Models\PosRecord;
use Illuminate\Database\Eloquent\Collection;

class SupplierInvoiceMatch
{
    public static function differences(PosRecord $invoice, ?PosRecord $order, Collection $receipts, array $billed): array
    {
        $ordered = $order?->lines->keyBy('inventory_record_id') ?? collect();
        $posted = $receipts->where('status', 'posted')->flatMap(fn (PosRecord $receipt) => $receipt->lines);
        $received = $posted->groupBy('inventory_record_id');
        $ids = collect(array_keys($billed))->merge($received->keys())->unique();
        $rows = [];

        foreach ($ids as $id) {
            $line = $billed[$id] ?? null;
            $po = $ordered->get($id);
            $deliveries = $received->get($id, collect());
            $quantity = (int) $deliveries->sum('quantity');
            $unitCosts = $deliveries->pluck('unit_price')->map(fn ($cost) => (int) $cost)->unique()->values()->all();
            $flags = [];
            if (($line['quantity'] ?? 0) !== $quantity) {
                $flags[] = 'Billed quantity differs from selected receipts';
            }
            if ($line && $order && (! $po || $line['quantity'] > $po->quantity)) {
                $flags[] = 'Billed quantity exceeds the order';
            }
            if ($line && $po && $line['unit_cost'] !== (int) $po->unit_price) {
                $flags[] = 'Unit price differs from purchase order';
            }
            if ($line && array_diff($unitCosts, [$line['unit_cost']]) !== []) {
                $flags[] = 'Unit price differs from a receipt';
            }
            $rows[] = [
                'name' => $line['name'] ?? $deliveries->first()?->name ?? $po?->name ?? 'Item #'.$id,
                'ordered' => $po?->quantity, 'received' => $quantity, 'billed' => $line['quantity'] ?? 0,
                'order_cost' => $po?->unit_price, 'receipt_costs' => $unitCosts,
                'invoice_cost' => $line['unit_cost'] ?? null, 'flags' => $flags,
            ];
        }

        $lineTotal = array_sum(array_map(fn (array $line) => $line['quantity'] * $line['unit_cost'], $billed));
        $issues = [];
        if ($receipts->isEmpty()) {
            $issues[] = 'No stock receipts selected.';
        }
        if ($receipts->contains(fn (PosRecord $receipt) => $receipt->status !== 'posted')) {
            $issues[] = 'A linked receipt has been voided.';
        }
        if ($order?->status === 'cancelled') {
            $issues[] = 'The linked purchase order is cancelled.';
        }
        if ($lineTotal !== $invoice->amount) {
            $issues[] = 'Invoice total differs from the billed line total. Check any tax, fees, or discounts.';
        }

        return [
            'rows' => $rows, 'lineTotal' => $lineTotal, 'issues' => $issues,
            'hasDifferences' => $issues !== [] || collect($rows)->contains(fn (array $row) => $row['flags'] !== []),
        ];
    }
}
