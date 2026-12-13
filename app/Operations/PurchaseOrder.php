<?php

namespace App\Operations;

use App\Models\PosRecord;
use Illuminate\Support\Facades\DB;

class PurchaseOrder
{
    public static function receipts(int $orderId)
    {
        return PosRecord::where('kind', 'receiving')->where('details->purchase_order_id', $orderId);
    }

    public static function received(int $orderId): array
    {
        return DB::table('pos_lines')->whereIn('pos_record_id', self::receipts($orderId)->where('status', 'posted')->select('id'))
            ->groupBy('inventory_record_id')->selectRaw('inventory_record_id, SUM(quantity) AS units')
            ->pluck('units', 'inventory_record_id')->map(fn ($units) => (int) $units)->all();
    }

    public static function refreshStatus(PosRecord $order): void
    {
        $received = self::received($order->id);
        $order->update(['status' => $received === [] ? 'issued'
            : ($order->lines->every(fn ($line) => ($received[$line->inventory_record_id] ?? 0) >= $line->quantity)
                ? 'received' : 'partial')]);
    }
}
