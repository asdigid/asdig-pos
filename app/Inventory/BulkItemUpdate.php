<?php

namespace App\Inventory;

use App\Models\InventoryRecord;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BulkItemUpdate
{
    public const HEADERS = ['code', 'price', 'pricing_cost', 'category'];

    public function apply(array $cells, CategoryHierarchy $categories): array
    {
        $data = Validator::make(array_filter($cells, fn ($value) => $value !== ''), [
            'code' => 'required|string|max:96',
            'price' => 'sometimes|integer|min:0|max:999999999',
            'pricing_cost' => 'sometimes|integer|min:0|max:999999999',
            'category' => 'sometimes|string|max:1000',
        ])->validate();

        $code = strtoupper($data['code']);
        $item = InventoryRecord::where('kind', 'items')->where('code', $code)->lockForUpdate()->first();
        if (! $item) {
            throw ValidationException::withMessages(['code' => "Item SKU $code was not found."]);
        }

        $oldCategory = $item->targets()->wherePivot('role', 'category')->first()?->id;
        $changes = [];
        $fields = ['price' => $item->price, 'pricing_cost' => $item->details['pricing_cost'] ?? null];
        foreach ($fields as $key => $before) {
            if (isset($data[$key]) && ($before === null || (int) $before !== (int) $data[$key])) {
                $changes[$key] = ['from' => $before === null ? null : (int) $before, 'to' => (int) $data[$key]];
            }
        }
        if (isset($data['category'])) {
            $matches = $categories->paths()->filter(fn ($path) => $path === $data['category'])->keys();
            if ($matches->count() !== 1) {
                throw ValidationException::withMessages(['category' => 'Use the exact category path from the export.']);
            }
            $target = (int) $matches->first();
            if ($target !== $oldCategory) {
                if ($categories->parentIds()->has($target)) {
                    throw ValidationException::withMessages(['category' => 'Choose a final category in the branch.']);
                }
                $changes['category'] = [
                    'from' => $oldCategory ? implode(' › ', $categories->segments($oldCategory)) : null,
                    'to' => implode(' › ', $categories->segments($target)),
                ];
                $item->targets()->wherePivot('role', 'category')->detach();
                $item->targets()->attach($target, ['role' => 'category']);
            }
        }

        if (isset($changes['price'])) {
            $item->price = $changes['price']['to'];
        }
        if (isset($changes['pricing_cost'])) {
            $item->details = [...$item->details, 'pricing_cost' => $changes['pricing_cost']['to']];
        }
        $item->save();

        return ['id' => $item->id, 'code' => $code, 'name' => $item->name, 'changes' => $changes];
    }
}
