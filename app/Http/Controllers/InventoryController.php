<?php

namespace App\Http\Controllers;

use App\Inventory\CategoryHierarchy;
use App\Inventory\CatalogPricing;
use App\Inventory\Code39;
use App\Models\InventoryRecord;
use App\Operations\StoreSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function index(Request $request): View|Response
    {
        $kind = $request->route('inventory');
        $rules = ['q' => 'nullable|string|max:150'];
        if ($kind === 'items') {
            $rules['category_scope'] = 'nullable|in:parent';
        }
        $filters = $request->validate($rules);
        $search = $filters['q'] ?? '';
        $parentCategoriesOnly = ($filters['category_scope'] ?? null) === 'parent';

        $categorySegments = collect();
        $categoryLineages = collect();
        $browseCategories = $kind === 'categories' && $search === '';

        if ($kind === 'categories') {
            $hierarchy = CategoryHierarchy::load();
            $categories = InventoryRecord::where('kind', $kind)->orderBy('name')->orderBy('id')->get(['id', 'name']);
            $categorySegments = $hierarchy->allSegments();
            $categories = $categories->filter(fn (InventoryRecord $category) => $browseCategories
                || mb_stripos(implode(' › ', $categorySegments->get($category->id, [$category->name])), $search) !== false)
                ->sortBy(fn (InventoryRecord $category) => implode("\0", $categorySegments->get($category->id, [$category->name])), SORT_NATURAL | SORT_FLAG_CASE);
            $page = Paginator::resolveCurrentPage();
            $options = ['path' => $request->url()];

            if ($browseCategories) {
                $categoryLineages = $categories->mapWithKeys(
                    fn (InventoryRecord $category) => [$category->id => $hierarchy->lineage($category->id)],
                );
                $departments = $categories->groupBy(fn (InventoryRecord $category) => collect(
                    $categoryLineages->get($category->id, []),
                )->last() ?? $category->id);
                $perPage = 5;
                $page = min($page, max(1, (int) ceil($departments->count() / $perPage)));
                $rows = $departments->forPage($page, $perPage)->collapse()->values();
                $records = new LengthAwarePaginator($rows, $departments->count(), $perPage, $page, $options);
            } else {
                // A simple paginator needs one extra row to determine whether a next page exists.
                $records = new Paginator($categories->slice(($page - 1) * 20, 21)->values(), 20, $page, $options);
            }
        } else {
            $records = InventoryRecord::where('kind', $kind)
                ->when($kind === 'items', fn ($query) => $query->with([
                    'targets' => fn ($category) => $category->wherePivot('role', 'category'),
                ]))
                ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                    ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
                ->when($parentCategoriesOnly, fn ($query) => $query->whereHas('targets', fn ($category) => $category
                    ->where('inventory_links.role', 'category')
                    ->whereIn('inventory_links.target_id', DB::table('inventory_links')->select('target_id')
                        ->where('role', CategoryHierarchy::PARENT_ROLE))))
                ->orderBy('name')->orderBy('id')->simplePaginate(20);
        }

        $view = $this->page($kind, 'index', [
            'records' => $records->withQueryString(),
            'browseCategories' => $browseCategories,
            'categoryLineages' => $categoryLineages,
            'search' => $search,
            'parentCategoriesOnly' => $parentCategoriesOnly,
            'categorySegments' => $categorySegments,
            'definition' => config("inventory.resources.$kind"),
        ]);

        return $request->header('X-Admin-Fragment') === 'inventory-table'
            ? response($view->fragment('inventory-table'))->header('Cache-Control', 'private, no-store')
            : $view;
    }

    public function create(Request $request): View
    {
        return $this->form($request->route('inventory'), new InventoryRecord(['details' => []]));
    }

    public function edit(Request $request): View
    {
        $kind = $request->route('inventory');

        return $this->form($kind, $this->record($request));
    }

    public function save(Request $request): RedirectResponse|JsonResponse
    {
        $kind = $request->route('inventory');
        $record = $request->route('record') ? $this->record($request) : new InventoryRecord(['kind' => $kind]);
        if ($kind === 'categories' && $record->exists && $request->boolean('move_category')) {
            return $this->moveCategory($request, $record);
        }

        $this->saveRecord($request, $record);

        if ($request->expectsJson()) {
            return response()->json($record->only(['id', 'name', 'code', 'price']), $record->wasRecentlyCreated ? 201 : 200);
        }

        return to_route("admin.inventory.$kind")->with('inventory_status', 'Record saved.');
    }

    public function saveRecord(Request $request, InventoryRecord $record): void
    {
        $kind = $record->kind;
        $definition = config("inventory.resources.$kind");

        $rules = ['name' => 'required|string|max:150'];
        if ($record->exists && $kind === 'items') {
            $rules['stock_at_open'] = 'nullable|integer|min:0|max:999999999';
        }

        if ($definition['sellable'] ?? false) {
            if (is_string($request->input('code'))) {
                $request->merge(['code' => strtoupper(trim($request->input('code')))]);
            }
            $rules['code'] = ['required', 'string', 'max:96', Rule::unique('inventory_records')->ignore($record->id)];
            $rules['price'] = 'required|integer|min:0|max:999999999';
        }

        foreach ($definition['fields'] as $field => [$label, $type, $rule]) {
            $rules[$field] = $rule;
            if ($type === 'checkbox' && ! $request->has($field)) {
                $request->merge([$field => false]);
            }
        }

        foreach ($definition['links'] ?? [] as $role => [$label, $types, $mode]) {
            $exists = Rule::exists('inventory_records', 'id')->where(fn (Builder $query) => $query->whereIn('kind', $types));
            if ($mode === 'single') {
                $rules[$role] = ['nullable', 'integer', $exists];
            } elseif ($mode === 'multiple') {
                $rules[$role] = ['sometimes', 'array', 'max:100'];
                $rules["$role.*"] = ['required', 'integer', 'distinct', $exists];
            } else {
                $rules[$role] = ['required', 'array', 'min:1', 'max:100'];
                $rules["$role.*"] = ['required', 'array:item,quantity'];
                $rules["$role.*.item"] = ['required', 'integer', 'distinct', $exists];
                $rules["$role.*.quantity"] = 'required|integer|min:1|max:999999';
            }
        }

        if ($kind === 'price-rules') {
            $rules['weekdays.*'] = 'required|integer|between:1,7|distinct';
        }

        if ($kind === 'pricing-rules') {
            $rules['products'] = ['required_without:categories', 'array', 'max:100'];
            $rules['value'] .= $request->input('method') === 'margin' ? '|max:99.99' : '|integer';
        }

        $data = $request->validate($rules);
        $details = array_replace(array_fill_keys(array_keys($definition['fields']), null), array_intersect_key($data, $definition['fields']));
        if ($kind === 'items' && ! array_key_exists('pricing_cost', $data)) {
            unset($details['pricing_cost']);
        }
        if ($kind === 'items' && ! $record->exists && $request->boolean('opening_at_register')) {
            $outlet = StoreSettings::registerLocation(
                StoreSettings::get('store-config'), $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE),
            );
            if ($outlet) {
                $details['outlet_stock'] = [$outlet->id => (int) $details['stock']];
                $details['stock'] = 0;
            }
        }
        if (! isset($data['register_mode'])) {
            unset($details['register_mode']);
        } elseif ($data['register_mode'] === 'both') {
            $details['register_mode'] = null;
        }

        if ($kind === 'price-rules') {
            if ($details['discount_type'] === 'percent' && $details['amount'] > 100) {
                throw ValidationException::withMessages(['amount' => 'A percentage discount must be between 1 and 100.']);
            }
            if ($details['starts_on'] && $details['ends_on'] && $details['ends_on'] < $details['starts_on']) {
                throw ValidationException::withMessages(['ends_on' => 'The end date must be on or after the start date.']);
            }
        }

        $links = [];
        foreach ($definition['links'] ?? [] as $role => [$label, $types, $mode]) {
            foreach ((array) ($data[$role] ?? []) as $selection) {
                $links[] = [
                    'target_id' => $mode === 'quantity' ? $selection['item'] : $selection,
                    'role' => $role,
                    'quantity' => $mode === 'quantity' ? $selection['quantity'] : null,
                ];
            }
        }

        try {
            DB::transaction(function () use ($record, $data, $details, $links): void {
                if ($record->kind === 'categories' && isset($data['parent_category'])) {
                    $this->validateCategoryParent($record, (int) $data['parent_category']);
                }

                $categoryId = isset($data['category']) ? (int) $data['category'] : null;
                $parentCategory = $categoryId !== null && CategoryHierarchy::load(lock: true)->parentIds()->has($categoryId);
                $current = $record->exists ? InventoryRecord::whereKey($record->id)->lockForUpdate()->firstOrFail() : $record;
                if ($parentCategory && (! $current->exists || ! $current->targets()->wherePivot('role', 'category')
                    ->where('inventory_records.id', $categoryId)->exists())) {
                    throw ValidationException::withMessages(['category' => 'Choose the final category in the branch.']);
                }
                if ($record->exists && $record->kind === 'items'
                    && (int) $current->details['stock'] !== (int) ($data['stock_at_open'] ?? $record->details['stock'])) {
                    throw ValidationException::withMessages(['stock' => 'Stock changed while this form was open. Reload the item and enter the adjustment again.']);
                }
                $current->fill(['name' => $data['name'], 'code' => $data['code'] ?? null, 'price' => $data['price'] ?? null, 'details' => [...($current->details ?? []), ...$details]]);
                $current->save();

                DB::table('inventory_links')->where('owner_id', $current->id)->delete();
                if ($links !== []) {
                    DB::table('inventory_links')->insert(array_map(
                        fn (array $link): array => ['owner_id' => $current->id, ...$link],
                        $links,
                    ));
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! isset($data['code']) || ! InventoryRecord::where('code', $data['code'])
                ->where('id', '!=', $record->id ?? 0)->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['code' => 'This SKU or barcode is already in use.']);
        } catch (QueryException $exception) {
            if (! $this->isForeignKeyViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => 'A selected catalog record was removed. Reload the form and select it again.']);
        }
    }

    private function moveCategory(Request $request, InventoryRecord $record): JsonResponse
    {
        $data = $request->validate(['parent_category' => 'present|nullable|integer|min:1']);
        $parentId = isset($data['parent_category']) ? (int) $data['parent_category'] : null;

        DB::transaction(function () use ($record, $parentId): void {
            $this->validateCategoryParent($record, $parentId);
            $category = InventoryRecord::where('kind', 'categories')->lockForUpdate()->findOrFail($record->id);
            $category->targets()->wherePivot('role', CategoryHierarchy::PARENT_ROLE)->detach();

            if ($parentId !== null) {
                $category->targets()->attach($parentId, ['role' => CategoryHierarchy::PARENT_ROLE]);
            }
        }, 3);

        return response()->json(['message' => 'Category moved.']);
    }

    private function validateCategoryParent(InventoryRecord $record, ?int $parentId): void
    {
        $hierarchy = CategoryHierarchy::load(lock: true);
        if ($parentId === null) {
            return;
        }

        $lineage = $hierarchy->lineage($parentId);
        if ($lineage === [] || in_array($record->id, $lineage, true)) {
            throw ValidationException::withMessages([
                'parent_category' => 'Select an existing category outside this category’s branch.',
            ]);
        }
    }

    public function destroy(Request $request): RedirectResponse
    {
        $kind = $request->route('inventory');

        try {
            $this->record($request)->delete();
        } catch (QueryException $exception) {
            if (! $this->isForeignKeyViolation($exception)) {
                throw $exception;
            }

            return to_route("admin.inventory.$kind")->withErrors(['delete' => 'This record is linked to inventory or transaction history and cannot be deleted.']);
        }

        return to_route("admin.inventory.$kind")->with('inventory_status', 'Record deleted.');
    }

    public function priceCheck(Request $request, CatalogPricing $pricing): View
    {
        $query = $request->validate(['q' => 'nullable|string|max:150'])['q'] ?? '';
        $results = collect();

        if ($query !== '') {
            $results = InventoryRecord::whereIn('kind', ['items', 'item-kits'])
                ->where(fn ($matches) => $matches->where('code', strtoupper($query))->orWhereLike('name', "%$query%"))
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [strtoupper($query)])
                ->orderBy('name')->limit(30)->get()
                ->map(fn (InventoryRecord $product) => ['product' => $product, 'quote' => $pricing->quote($product)]);
        }

        return $this->page('price-check', 'price-check', compact('query', 'results'));
    }

    public function printLabels(Request $request, CatalogPricing $pricing): View
    {
        $design = $this->record($request);
        $data = $request->validate([
            'product' => ['nullable', 'integer', Rule::exists('inventory_records', 'id')->whereIn('kind', ['items', 'item-kits'])],
            'copies' => 'nullable|integer|min:1|max:100',
        ]);
        $product = isset($data['product']) ? InventoryRecord::whereIn('kind', ['items', 'item-kits'])->findOrFail($data['product']) : null;
        $barcode = $product && $design->details['show_barcode'] ? Code39::encode($product->code) : null;
        if ($barcode && $barcode['width'] * 0.25 > $design->details['width'] - 4) {
            $barcode = null;
        }

        return $this->page('label-designs', 'labels', [
            'design' => $design,
            'product' => $product,
            'products' => $this->choices(['items', 'item-kits']),
            'copies' => $data['copies'] ?? 1,
            'quote' => $product ? $pricing->quote($product) : null,
            'barcode' => $barcode,
        ]);
    }

    private function record(Request $request): InventoryRecord
    {
        return InventoryRecord::where('kind', $request->route('inventory'))->findOrFail($request->route('record'));
    }

    private function isForeignKeyViolation(QueryException $exception): bool
    {
        return in_array($exception->errorInfo[1] ?? null, [1451, 1452, 787], true)
            || (($exception->errorInfo[1] ?? null) === 19 && str_contains($exception->errorInfo[2] ?? '', 'FOREIGN KEY'));
    }

    private function choices(array $kinds): Collection
    {
        return InventoryRecord::whereIn('kind', $kinds)->orderBy('name')->orderBy('id')->get(['id', 'name', 'code', 'price']);
    }

    private function form(string $kind, InventoryRecord $record): View
    {
        $definition = config("inventory.resources.$kind");
        $selections = $record->exists ? $record->targets()->get()->groupBy('pivot.role') : collect();
        $options = [];
        $categoryPaths = null;
        $categoryParents = collect();

        foreach ($definition['links'] ?? [] as $role => [$label, $types]) {
            $options[$role] = $this->choices($types);
            if ($types === ['categories']) {
                $hierarchy ??= CategoryHierarchy::load();
                $categoryPaths ??= $hierarchy->paths();
                if ($role === 'category') {
                    $categoryParents = $hierarchy->parentIds();
                    $assigned = $selections->get($role, collect())->first()?->id;
                    $options[$role] = $options[$role]->reject(fn ($option) =>
                        $option->id !== $assigned && $categoryParents->has($option->id));
                }
                if ($role === CategoryHierarchy::PARENT_ROLE && $record->exists) {
                    $excluded = array_flip($hierarchy->subtree($record->id));
                    $options[$role] = $options[$role]->reject(fn ($option) => isset($excluded[$option->id]));
                }
                $options[$role] = $options[$role]->sortBy(fn ($option) => $categoryPaths->get($option->id, $option->name), SORT_NATURAL | SORT_FLAG_CASE);
            }
        }

        return $this->page($kind, 'form', compact('definition', 'record', 'selections', 'options', 'categoryPaths', 'categoryParents'));
    }

    private function page(string $kind, string $page, array $data): View
    {
        return view('admin.inventory.'.$page, [
            ...$data,
            'kind' => $kind,
            'title' => config("pos.admin_menu.inventory.children.$kind"),
            'sectionTitle' => config('pos.admin_menu.inventory.label'),
            'description' => config('pos.admin_descriptions')["inventory.$kind"],
        ]);
    }
}
