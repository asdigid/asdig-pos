<?php

namespace App\Http\Controllers;

use App\Inventory\BulkItemUpdate;
use App\Inventory\CategoryHierarchy;
use App\Inventory\ImportWorkbook;
use App\Inventory\ImportSpreadsheet;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryImportController extends Controller
{
    private const ROW_LIMIT = 500;

    public function index(Request $request): View
    {
        $kind = $request->route('inventory');
        $definition = config("inventory.resources.$kind");

        $update = (bool) $request->route('bulk_update');
        $history = $update ? PosRecord::where('kind', 'inventory-bulk-update')->with('user')->latest('id')->limit(10)->get() : collect();
        $batches = $update ? (int) ceil(InventoryRecord::where('kind', 'items')->count() / self::ROW_LIMIT) : 0;

        return view('admin.inventory.import', [
            'title' => $update ? 'Update existing items' : 'Import '.config("pos.admin_menu.inventory.children.$kind"),
            'description' => $update ? 'Export current items, edit the fields you need, and preview changes by SKU.' : 'Use a spreadsheet to add catalog records in bulk.',
            'sectionTitle' => 'Inventory', 'kind' => $kind, 'definition' => $definition,
            'headers' => $update ? BulkItemUpdate::HEADERS : $this->headers($definition), 'rowLimit' => self::ROW_LIMIT,
            ...compact('update', 'history', 'batches'),
        ]);
    }

    public function template(Request $request): StreamedResponse|BinaryFileResponse
    {
        $kind = $request->route('inventory');
        $headers = $this->headers(config("inventory.resources.$kind"));

        $sample = $request->boolean('sample');
        $records = $sample ? config("inventory-import-samples.$kind", []) : [];
        $name = $kind.($sample ? '-import-sample' : '-import-template');
        if ($request->query('format') === 'xlsx') {
            return response()->download(ImportWorkbook::create($headers, $records), "$name.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
        }

        return response()->streamDownload(function () use ($headers, $records): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $headers, escape: '');
            foreach ($records as $record) {
                fputcsv($file, array_map(fn ($header) => $record[$header] ?? '', $headers), escape: '');
            }
            fclose($file);
        }, "$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $page = (int) ($request->validate(['batch' => 'nullable|integer|min:1|max:100000'])['batch'] ?? 1);
        $page = max(1, $page);
        $categories = CategoryHierarchy::load()->paths();
        $items = InventoryRecord::where('kind', 'items')
            ->with(['targets' => fn ($query) => $query->where('inventory_links.role', 'category')])
            ->orderBy('id')->forPage($page, self::ROW_LIMIT)->get();
        $rows = $items->map(fn (InventoryRecord $item) => [
            'code' => $item->code, 'price' => $item->price,
            'pricing_cost' => $item->details['pricing_cost'] ?? null,
            'category' => $categories->get($item->targets->first()?->id),
        ])->all();

        return response()->download(ImportWorkbook::create(BulkItemUpdate::HEADERS, $rows), "items-update-$page.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function store(Request $request, InventoryController $inventory): RedirectResponse|JsonResponse
    {
        $kind = $request->route('inventory');
        $definition = config("inventory.resources.$kind");
        $upload = $request->validate(['file' => 'required|file|extensions:csv,xlsx|max:2048'])['file'];
        $file = fopen('php://temp', 'w+');
        $preview = $request->boolean('preview');
        $update = (bool) $request->route('bulk_update');

        try {
            if (strtolower($upload->getClientOriginalExtension()) === 'xlsx') {
                ImportSpreadsheet::writeCsv($upload->getPathname(), $file);
            } else {
                $contents = $upload->get();
                if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
                    $this->fail('Save the spreadsheet as CSV UTF-8 and upload it again.');
                }
                fwrite($file, str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents);
            }
            rewind($file);
            [$headers, $separator] = $update
                ? $this->readColumns($file, BulkItemUpdate::HEADERS, ['code'])
                : $this->readHeader($file, $definition);
            if ($preview) {
                // Allow later rows to resolve records created earlier in the same file, then discard all changes.
                DB::beginTransaction();
            }
            try {
                $result = DB::transaction(function () use ($file, $headers, $separator, $inventory, $kind, $definition, $update, $preview, $request): array {
                    $count = 0;
                    $sample = [];
                    $seen = [];
                    $updater = $update ? new BulkItemUpdate : null;
                    $categories = $update ? CategoryHierarchy::load(lock: true) : null;
                    for ($row = 2; ($cells = fgetcsv($file, separator: $separator, escape: '')) !== false; $row++) {
                        $cells = array_map(fn ($cell) => trim((string) $cell), $cells);
                        if (! array_filter($cells, fn ($cell) => $cell !== '')) {
                            continue;
                        }
                        if (++$count > self::ROW_LIMIT) {
                            $this->fail('Split the spreadsheet into files with up to '.self::ROW_LIMIT.' records each.');
                        }
                        if (count($cells) !== count($headers)) {
                            $this->fail("CSV row $row has the wrong number of columns.");
                        }
                        try {
                            $columns = array_combine($headers, $cells);
                            if ($updater) {
                                $code = strtoupper($columns['code'] ?? '');
                                if (isset($seen[$code])) {
                                    $this->fail("Duplicate SKU $code.");
                                }
                                $seen[$code] = true;
                                $item = $updater->apply($columns, $categories);
                                if ($item['changes'] !== []) {
                                    $sample[] = ['row' => $row, ...$item];
                                }
                                continue;
                            }
                            $data = $this->resolveRow($kind, $definition, $columns);
                            $record = new InventoryRecord(['kind' => $kind]);
                            $inventory->saveRecord(Request::create('/', 'POST', $data), $record);
                            if (count($sample) < 10) {
                                $sample[] = ['row' => $row, 'name' => $record->name, 'code' => $record->code];
                            }
                        } catch (ValidationException $exception) {
                            $this->fail("CSV row $row. ".collect($exception->errors())->flatten()->implode(' '));
                        }
                    }

                    if (! $update) {
                        return compact('count', 'sample');
                    }

                    $count = count($sample);
                    if ($count === 0) {
                        $this->fail('The file does not change any items.');
                    }
                    $actor = $request->user()->id;
                    $fingerprint = hash_hmac('sha256', json_encode([$actor, $sample], JSON_THROW_ON_ERROR), config('app.key'));
                    if (! $preview) {
                        $confirmed = $request->input('fingerprint');
                        if (! is_string($confirmed) || ! hash_equals($fingerprint, $confirmed)) {
                            $this->fail('The file or item values changed. Preview the file again before applying it.');
                        }
                        PosRecord::create([
                            'kind' => 'inventory-bulk-update', 'status' => 'posted', 'title' => 'Bulk item update',
                            'user_id' => $actor, 'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                            'details' => ['items' => $sample],
                        ]);
                    }

                    return compact('count', 'sample', 'fingerprint');
                });
            } finally {
                if ($preview) {
                    DB::rollBack();
                }
            }
        } finally {
            fclose($file);
        }

        $count = $result['count'];
        if ($count === 0) {
            $this->fail('Add at least one data row below the CSV header.');
        }

        if ($preview) {
            return response()->json($result)->header('Cache-Control', 'private, no-store');
        }

        return $update
            ? to_route('admin.inventory.items.bulk-update')->with('inventory_status', "Updated $count items.")
            : to_route("admin.inventory.$kind")->with('inventory_status', "Imported $count records.");
    }

    private function headers(array $definition): array
    {
        return ['name', ...(($definition['sellable'] ?? false) ? ['code', 'price'] : []),
            ...array_keys($definition['fields']), ...array_keys($definition['links'] ?? [])];
    }

    private function readHeader($file, array $definition): array
    {
        $allowed = $this->headers($definition);
        $required = ['name'];
        if ($definition['sellable'] ?? false) {
            array_push($required, 'code', 'price');
        }
        return $this->readColumns($file, $allowed, $required);
    }

    private function readColumns($file, array $allowed, array $required): array
    {
        foreach ([',', ';'] as $separator) {
            rewind($file);
            $header = fgetcsv($file, separator: $separator, escape: '');
            $header = $header === false ? [] : array_map(fn ($value) => strtolower(trim((string) $value)), $header);
            if ($header !== [] && ! array_diff($header, $allowed) && ! array_diff($required, $header)
                && count(array_unique($header)) === count($header)) {
                return [$header, $separator];
            }
        }

        $this->fail('The CSV header is invalid. Download the template or export for this operation.');
    }

    private function resolveRow(string $kind, array $definition, array $cells): array
    {
        $data = array_map(fn (string $value) => $value === '' ? null : $value, $cells);
        foreach ($definition['fields'] as $field => [, $type]) {
            if ($type === 'checkbox' && isset($data[$field])) {
                $value = filter_var($data[$field], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($value === null) {
                    $this->fail("Use yes or no for $field.");
                }
                $data[$field] = $value;
            } elseif ($field === 'register_mode' && ! isset($data[$field])) {
                unset($data[$field]);
            } elseif ($type === 'weekdays') {
                $data[$field] = isset($data[$field]) ? $this->split($data[$field]) : null;
            }
        }
        foreach ($definition['links'] ?? [] as $field => [, $types, $mode]) {
            $value = $data[$field] ?? null;
            unset($data[$field]);
            if ($value === null) {
                continue;
            }
            $data[$field] = match ($mode) {
                'single' => $this->resolveLink($types, $value),
                'multiple' => array_map(fn (string $entry) => $this->resolveLink($types, $entry), $this->split($value)),
                'quantity' => array_map(function (string $entry) use ($types): array {
                    [$code, $quantity] = array_pad(explode(':', $entry, 2), 2, '');
                    return ['item' => $this->resolveLink($types, trim($code)), 'quantity' => trim($quantity)];
                }, $this->split($value)),
            };
        }
        if (! ($definition['sellable'] ?? false) && isset($data['name'])) {
            $sameName = InventoryRecord::where('kind', $kind)->where('name', $data['name']);
            if ($kind === 'categories') {
                $parent = $data['parent_category'] ?? null;
                $sameName->where(fn ($query) => $parent === null
                    ? $query->whereDoesntHave('targets', fn ($target) => $target->where('inventory_links.role', 'parent_category'))
                    : $query->whereHas('targets', fn ($target) => $target->where('inventory_links.role', 'parent_category')->where('inventory_records.id', $parent)));
            } elseif ($kind === 'attributes') {
                $sameName->where('details->value', $data['value'] ?? null);
            }
            if ($sameName->exists()) {
                $this->fail('A catalog record with this name already exists.');
            }
        }

        return $data;
    }

    private function resolveLink(array $types, string $value): int
    {
        if ($types === ['categories']) {
            $segments = preg_split('/\s*[>›]\s*/u', $value);
            $matches = CategoryHierarchy::load()->allSegments()->filter(fn ($path) => $path === $segments
                || (count($segments) === 1 && end($path) === $value))->keys();
        } else {
            $byCode = array_intersect($types, ['items', 'item-kits']) !== [];
            $query = InventoryRecord::whereIn('kind', $types);
            if ($types === ['attributes'] && str_contains($value, '=')) {
                [$name, $attribute] = array_map('trim', explode('=', $value, 2));
                $query->where('name', $name)->where('details->value', $attribute);
            } else {
                $query->where($byCode ? 'code' : 'name', $byCode ? strtoupper($value) : $value);
            }
            $matches = $query->limit(2)->pluck('id');
        }
        if ($matches->count() !== 1) {
            $this->fail("Could not match one {$types[0]} record for “$value”. Import linked records first and use the exact name, category path, or SKU.");
        }

        return (int) $matches->first();
    }

    private function split(string $value): array
    {
        return array_map('trim', explode('|', $value));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
