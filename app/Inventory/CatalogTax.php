<?php

namespace App\Inventory;

use App\Models\InventoryRecord;

class CatalogTax
{
    public static function basisPoints(InventoryRecord $product, float $defaultRate = 0): int
    {
        $rate = $product->details['tax_rate'] ?? $product->targets->firstWhere('pivot.role', 'category')?->details['tax_rate'] ?? $defaultRate;

        return (int) round((float) $rate * 100);
    }

    public static function unitAmount(int $price, int $basisPoints, bool $inclusive): int
    {
        $divisor = 10000 + ($inclusive ? $basisPoints : 0);

        return intdiv($price * $basisPoints + intdiv($divisor, 2), $divisor);
    }
}
