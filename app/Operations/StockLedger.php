<?php

namespace App\Operations;

use App\Inventory\CatalogPricing;
use App\Inventory\CatalogTax;
use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use Illuminate\Validation\ValidationException;

class StockLedger
{
    public static function onHand(InventoryRecord $item, ?int $locationId): int
    {
        return (int) ($locationId === null
            ? ($item->details['stock'] ?? 0)
            : ($item->details['outlet_stock'][$locationId] ?? 0));
    }

    public static function totalOnHand(InventoryRecord $item): int
    {
        return self::onHand($item, null) + array_sum($item->details['outlet_stock'] ?? []);
    }

    public function count(PosRecord $record, InventoryRecord $item, int $counted, string $reason): void
    {
        $delta = $counted - self::onHand($item, $record->location_id);
        $this->writeMovement($record, $item, $record->location_id, $delta, 'stock-count', $reason);
    }

    public function transfer(PosRecord $record, InventoryRecord $item, int $quantity, bool $receiving): void
    {
        $this->writeMovement(
            $record,
            $item,
            $receiving ? $record->related_id : $record->location_id,
            $receiving ? $quantity : -$quantity,
            $receiving ? 'transfer-received' : 'transfer-dispatched',
            $record->reference,
        );
    }

    public function post(PosRecord $record, array $lines, ?string $giftCode, bool $deferGiftRedemption = false): void
    {
        $quotation = $record->kind === 'quotations';
        $sale = $record->kind === 'sales' || $quotation;
        $pricing = new CatalogPricing;
        $tier = $sale && $record->customer_id
            ? CatalogPricing::customerTier(Customer::find($record->customer_id))
            : null;
        $products = InventoryRecord::whereIn('id', array_column($lines, 'item'))
            ->whereIn('kind', $sale || ($record->kind === 'customer-return' && $record->related_id) ? ['items', 'item-kits'] : ['items'])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($sale) {
            $products->load(['targets' => fn ($query) => $query->where('inventory_links.role', 'category')]);
        }
        $settings = $sale ? StoreSettings::get('store-config') : [];
        $inclusive = ($settings['tax_price_mode'] ?? null) === 'inclusive';
        $taxLines = [];
        $taxTotal = 0;
        $total = 0;
        $movement = [];
        $lineModifiers = [];
        $lineDiscounts = [];
        $manualDiscountTotal = 0;
        $unitCosts = [];
        $kitComponents = [];

        foreach ($lines as $line) {
            $product = $products->get($line['item']);
            if (! $product) {
                throw ValidationException::withMessages(['lines' => 'An inventory item is no longer available.']);
            }

            $quantity = (int) $line['quantity'];
            $price = $sale ? $pricing->quote($product, $record->occurred_on, $tier)['price'] : (int) $line['cost'];
            $modifierNames = [];
            if ($sale && ! empty($line['modifiers'])) {
                $modifiers = $product->targets()->wherePivot('role', 'modifiers')->whereIn('inventory_records.id', $line['modifiers'])
                    ->where('inventory_records.kind', 'modifiers')->orderBy('inventory_records.id')->lockForUpdate()->get();
                if ($modifiers->count() !== count($line['modifiers'])) {
                    throw ValidationException::withMessages(['lines' => "Refresh the cart. Some options are unavailable for {$product->name}."]);
                }
                foreach ($modifiers as $modifier) {
                    $price += (int) $modifier->details['additional_price'];
                    $modifierNames[] = $modifier->name;
                }
            }
            if ($price > 999999999) {
                throw ValidationException::withMessages(['lines' => 'A line’s unit price exceeds the register limit.']);
            }
            $rate = $sale ? (int) round(($line['discount'] ?? 0) * 100) : 0;
            $fixed = $sale ? ($line['discount_amount'] ?? null) : null;
            if ($fixed !== null && (int) $fixed > $price) {
                throw ValidationException::withMessages(['lines' => 'The discount amount cannot exceed the unit price.']);
            }
            $discount = $fixed !== null ? (int) $fixed : intdiv($price * $rate + 5000, 10000);
            $price -= $discount;
            $taxRate = $sale ? CatalogTax::basisPoints($product, (float) $settings['default_tax_rate']) : 0;
            $tax = CatalogTax::unitAmount($price, $taxRate, $inclusive) * $quantity;
            $taxTotal += $tax;
            $total += $price * $quantity + ($inclusive ? 0 : $tax);
            $entry = $record->lines()->create([
                'inventory_record_id' => $product->id,
                'name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $price,
            ]);
            if ($taxRate > 0) {
                $taxLines[$entry->id] = ['rate' => $taxRate / 100, 'amount' => $tax];
            }
            if ($discount > 0) {
                $manualDiscountTotal += $discount * $quantity;
                $lineDiscounts[$entry->id] = $fixed !== null ? ['amount' => $discount] : $rate / 100;
            }
            if ($modifierNames) {
                $lineModifiers[$entry->id] = $modifierNames;
            }

            if ($quotation) {
                continue;
            }
            if ($product->kind === 'items') {
                if ($sale && isset($product->details['pricing_cost'])) {
                    $unitCosts[$entry->id] = (int) $product->details['pricing_cost'];
                }
                $movement[$product->id] = ($movement[$product->id] ?? 0) + ($sale || $record->kind === 'supplier-return' ? -$quantity : $quantity);
            } elseif ($record->kind === 'customer-return') {
                $components = $line['kit_components'] ?? [];
                if ($components === []) {
                    throw ValidationException::withMessages(['lines' => "The original component quantities for {$product->name} are unavailable."]);
                }
                foreach ($components as $id => $units) {
                    $movement[$id] = ($movement[$id] ?? 0) + $quantity * $units;
                }
            } else {
                $components = $product->targets()->wherePivot('role', 'components')->lockForUpdate()->get();
                if ($components->isEmpty()) {
                    throw ValidationException::withMessages(['lines' => "The kit {$product->name} has no components."]);
                }
                $kitCost = 0;
                foreach ($components as $component) {
                    $kitComponents[$entry->id][$component->id] = (int) $component->pivot->quantity;
                    $componentCost = $component->details['pricing_cost'] ?? null;
                    $kitCost = $kitCost === null || $componentCost === null
                        ? null : $kitCost + (int) $componentCost * (int) $component->pivot->quantity;
                    $movement[$component->id] = ($movement[$component->id] ?? 0) - $quantity * $component->pivot->quantity;
                }
                if ($kitCost !== null) {
                    $unitCosts[$entry->id] = $kitCost;
                }
            }
        }

        if ($tier?->details['enabled'] ?? false) {
            $record->details = [...$record->details, 'price_tier' => [
                'name' => $tier->name, 'discount_percent' => $tier->details['discount_percent'],
            ]];
        }
        if ($record->kind === 'sales') {
            $record->details = [...$record->details, 'unit_costs' => $unitCosts, 'kit_components' => $kitComponents];
        }
        if (! $quotation) {
            $record->details = [...$record->details, 'outlet_stock_posted' => true];
            $this->moveStock($record, $movement, 'stock');
        }
        $record->amount = $total;
        if ($taxLines) {
            $record->details = [...$record->details, 'tax' => [
                'inclusive' => $inclusive, 'total' => $taxTotal, 'lines' => $taxLines,
            ]];
        }
        if ($lineDiscounts) {
            $record->details = [...$record->details, 'line_discounts' => $lineDiscounts, 'manual_discount_total' => $manualDiscountTotal];
        }
        if ($lineModifiers) {
            $record->details = [...$record->details, 'line_modifiers' => $lineModifiers];
        }

        if (! $deferGiftRedemption && $record->kind === 'sales' && $record->details['payment_method'] === 'gift-card') {
            $this->redeemGiftCard($record, $giftCode, $total);
        }

        $record->save();
    }

    public function redeemGiftCard(PosRecord $record, ?string $giftCode, int $amount): void
    {
        if (! $giftCode || $amount < 1) {
            throw ValidationException::withMessages(['gift_code' => 'Enter a gift card code for a sale with a positive total.']);
        }
        $card = PosRecord::where('kind', 'gift-cards')->where('reference', strtoupper($giftCode))->lockForUpdate()->first();
        if (! $card || $card->status !== 'active' || $card->balance < $amount) {
            throw ValidationException::withMessages(['gift_code' => 'The gift card is unavailable or has an insufficient balance.']);
        }
        $card->decrement('balance', $amount);
        $card->postings()->create(['action' => 'redemption', 'value' => -$amount, 'note' => $record->reference]);
        $record->details = [...$record->details, 'gift_card_id' => $card->id, 'gift_card_amount' => $amount];
    }

    public function void(PosRecord $record, string $reason): void
    {
        if ($record->kind === 'customer-return' && array_key_exists('refunds', $record->details)) {
            throw ValidationException::withMessages(['reason' => 'This return has a recorded settlement and cannot be voided independently.']);
        }
        if (($record->details['payment_method'] ?? null) === 'exchange') {
            throw ValidationException::withMessages(['reason' => 'An exchange sale cannot be voided separately from its return.']);
        }
        if (PosRecord::where('related_id', $record->id)->where('status', 'posted')
            ->whereIn('kind', ['customer-return', 'supplier-return'])->exists()) {
            throw ValidationException::withMessages(['reason' => 'A posted return is linked to this record.']);
        }
        if ($record->kind === 'sales' && PosRecord::where('kind', 'customer-invoices')
            ->where('related_id', $record->id)->where('status', '!=', 'voided')->exists()) {
            throw ValidationException::withMessages(['reason' => 'Resolve the linked customer invoice before voiding this sale.']);
        }

        $movement = $record->postings()->where('action', 'stock')->pluck('value', 'inventory_record_id')
            ->map(fn ($quantity) => -(int) $quantity)->all();
        $this->moveStock($record, $movement, 'stock-reversal');

        if ($record->details['gift_card_id'] ?? null) {
            $card = PosRecord::where('kind', 'gift-cards')->lockForUpdate()->findOrFail($record->details['gift_card_id']);
            $amount = $record->details['gift_card_amount'] ?? $record->amount;
            $card->increment('balance', $amount);
            $card->postings()->create(['action' => 'redemption-reversal', 'value' => $amount, 'note' => $record->reference]);
        }
        $record->postings()->create(['action' => 'voided', 'note' => $reason]);
    }

    private function moveStock(PosRecord $record, array $movement, string $action): void
    {
        $items = InventoryRecord::where('kind', 'items')->whereIn('id', array_keys($movement))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($movement as $id => $delta) {
            $item = $items->get($id);

            if (! $item) {
                throw ValidationException::withMessages(['lines' => 'An item required for this stock movement is missing.']);
            }

            $locationId = ($record->details['outlet_stock_posted'] ?? false) ? $record->location_id : null;
            $this->writeMovement($record, $item, $locationId, $delta, $action, $item->name);
        }
    }

    private function writeMovement(PosRecord $record, InventoryRecord $item, ?int $locationId, int $delta, string $action, string $note): void
    {
        $stock = self::onHand($item, $locationId) + $delta;
        if ($stock < 0) {
            throw ValidationException::withMessages(['lines' => "Not enough stock for {$item->name} at this location. Refresh the cart and adjust the quantity."]);
        }
        if ($stock > 999999999) {
            throw ValidationException::withMessages(['lines' => "The stock movement would put {$item->name} outside its allowed stock range."]);
        }

        $details = $item->details;
        if ($locationId === null) {
            $details['stock'] = $stock;
        } else {
            $details['outlet_stock'][$locationId] = $stock;
        }
        $item->update(['details' => $details]);
        $record->postings()->create(['inventory_record_id' => $item->id, 'action' => $action, 'value' => $delta, 'note' => $note]);
    }
}
