<?php

namespace App\Inventory;

use App\Models\Customer;
use App\Models\InventoryRecord;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class CatalogPricing
{
    private ?Collection $rules = null;

    private ?Collection $pricingRules = null;

    private ?CategoryHierarchy $categoryHierarchy = null;

    /** @var array<int, list<int>> */
    private array $productCategoryBranches = [];

    public static function customerTier(?Customer $customer): ?InventoryRecord
    {
        $id = $customer?->profile['price_tier_id'] ?? null;

        return $id ? InventoryRecord::where('kind', 'price-tiers')->find($id) : null;
    }

    public function quote(InventoryRecord $product, ?string $date = null, ?InventoryRecord $tier = null): array
    {
        $date ??= now(config('inventory.timezone'))->toDateString();
        $weekday = Carbon::parse($date, config('inventory.timezone'))->dayOfWeekIso;
        $price = $this->sellingPrice($product);
        $best = $price;
        $appliedRule = null;
        if ($tier?->details['enabled'] ?? false) {
            $basisPoints = (int) round((float) $tier->details['discount_percent'] * 100);
            $best = $price - intdiv($price * $basisPoints + 5000, 10000);
            $appliedRule = $best < $price ? $tier->name : null;
        }

        $this->rules ??= InventoryRecord::query()->where('kind', 'price-rules')->with('targets')->orderBy('id')->get();

        foreach ($this->rules as $rule) {
            $details = $rule->details;

            if (! $details['enabled']
                || ($details['starts_on'] && $details['starts_on'] > $date)
                || ($details['ends_on'] && $details['ends_on'] < $date)
                || (! empty($details['weekdays']) && ! in_array($weekday, $details['weekdays']))
                || ($rule->targets->isNotEmpty() && ! $this->matchesTarget($rule, $product))) {
                continue;
            }

            $discount = $details['discount_type'] === 'percent'
                ? intdiv($price * $details['amount'] + 50, 100)
                : $details['amount'];

            $discounted = max(0, $price - $discount);

            if ($discounted < $best) {
                $best = $discounted;
                $appliedRule = $rule->name;
            }
        }

        return ['base' => $price, 'price' => $best, 'rule' => $appliedRule];
    }

    private function matchesTarget(InventoryRecord $rule, InventoryRecord $product): bool
    {
        if ($rule->targets->contains($product)) {
            return true;
        }

        $categories = $rule->targets->where('pivot.role', 'categories')->modelKeys();
        if ($categories === []) {
            return false;
        }

        $branches = $this->productCategoryBranches[$product->id] ??= $this->categoryBranches($product);

        return array_intersect($categories, $branches) !== [];
    }

    /** @return list<int> */
    private function categoryBranches(InventoryRecord $product): array
    {
        $hierarchy = $this->categoryHierarchy ??= CategoryHierarchy::load();
        $categories = $product->targets()
            ->wherePivotIn('role', ['category', 'secondary_categories'])
            ->get(['inventory_records.id']);

        return $categories->flatMap(fn (InventoryRecord $category) => $hierarchy->lineage($category->id))
            ->unique()->values()->all();
    }

    private function sellingPrice(InventoryRecord $product): int
    {
        if ($product->kind !== 'items' || ! isset($product->details['pricing_cost'])) {
            return $product->price;
        }

        $this->pricingRules ??= InventoryRecord::where('kind', 'pricing-rules')->with('targets')->get()
            ->filter(fn (InventoryRecord $rule) => $rule->details['enabled'])
            ->sortBy(fn (InventoryRecord $rule) => [-(int) $rule->details['priority'], $rule->id]);

        $rule = $this->pricingRules->first(fn (InventoryRecord $rule) => $this->matchesTarget($rule, $product));
        if ($rule === null) {
            return $product->price;
        }

        $cost = (int) $product->details['pricing_cost'];
        if ($rule->details['method'] === 'fixed_profit') {
            return $cost + (int) $rule->details['value'];
        }

        $marginBasisPoints = (int) round((float) $rule->details['value'] * 100);
        $denominator = 10000 - $marginBasisPoints;

        return intdiv($cost * 10000 + $denominator - 1, $denominator);
    }

}
