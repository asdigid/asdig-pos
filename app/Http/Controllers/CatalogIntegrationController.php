<?php

namespace App\Http\Controllers;

use App\Inventory\CatalogPricing;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\StockLedger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogIntegrationController extends Controller
{
    public function outlets(): JsonResponse
    {
        $outlets = PosRecord::where('kind', 'locations')->where('status', 'active')->orderBy('title')->get(['id', 'title']);

        return response()->json(['data' => $outlets->map(fn (PosRecord $outlet) => [
            'id' => $outlet->id, 'name' => $outlet->title,
        ])]);
    }

    public function products(Request $request, CatalogPricing $pricing): JsonResponse
    {
        $page = $this->productsPage($request, ['items', 'item-kits']);

        return $this->response($page, function (InventoryRecord $product) use ($pricing): array {
            return [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->code,
                'type' => $product->kind === 'items' ? 'item' : 'kit',
                'price_idr' => $pricing->quote($product)['price'],
            ];
        });
    }

    public function stock(Request $request, int $outlet): JsonResponse
    {
        PosRecord::where('kind', 'locations')->where('status', 'active')->findOrFail($outlet);
        $page = $this->productsPage($request, ['items']);

        return $this->response($page, fn (InventoryRecord $product) => [
            'id' => $product->id,
            'sku' => $product->code,
            'outlet_id' => $outlet,
            'quantity_on_hand' => StockLedger::onHand($product, $outlet),
        ]);
    }

    private function productsPage(Request $request, array $types): array
    {
        $filters = $request->validate([
            'limit' => 'nullable|integer|min:1|max:100',
            'after_id' => 'nullable|integer|min:1',
        ]);
        $limit = (int) ($filters['limit'] ?? 50);
        $records = InventoryRecord::whereIn('kind', $types)
            ->when(isset($filters['after_id']), fn ($query) => $query->where('id', '>', $filters['after_id']))
            ->orderBy('id')->limit($limit + 1)->get();
        $page = $records->take($limit);

        return [$page, $records->count() > $limit ? $page->last()->id : null];
    }

    private function response(array $page, callable $serialize): JsonResponse
    {
        /** @var Collection $records */
        [$records, $nextId] = $page;

        return response()->json([
            'data' => $records->map($serialize)->values(),
            'next_after_id' => $nextId,
        ]);
    }
}
