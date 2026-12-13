<?php

namespace App\Operations;

use App\Models\PosRecord;

class SalePayments
{
    public const LABELS = [
        'cash' => 'Cash', 'card' => 'Card', 'transfer' => 'Bank transfer', 'qris' => 'QRIS',
        'gift-card' => 'Gift card', 'store-credit' => 'Store credit', 'points' => 'Loyalty points',
        'invoice' => 'Invoice balance at checkout', 'exchange' => 'Exchange credit', 'unknown' => 'Unclassified',
    ];

    public static function breakdown(PosRecord $sale): array
    {
        $details = $sale->details;
        $method = $details['payment_method'] ?? 'unknown';
        $remaining = $sale->amount;
        $parts = [];
        $add = function (string $key, int $amount) use (&$remaining, &$parts): void {
            $amount = max(0, min($remaining, $amount));
            if ($amount > 0) {
                $parts[$key] = ($parts[$key] ?? 0) + $amount;
                $remaining -= $amount;
            }
        };

        $add('store-credit', $details['customer_account']['credit_used'] ?? 0);
        $add('points', $details['customer_account']['points_value'] ?? 0);
        if ($method === 'exchange') {
            $add('exchange', $details['exchange_credit'] ?? 0);
            $add('cash', $details['exchange_cash'] ?? 0);
            $method = 'unknown';
        } elseif (str_starts_with($method, 'cash-')) {
            $add('cash', $details['cash_received'] ?? 0);
            $method = substr($method, 5);
        }
        $add(isset(self::LABELS[$method]) ? $method : 'unknown', $remaining);

        return $parts;
    }
}
