<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\ReceiptPrint;
use App\Operations\StockLedger;
use App\Operations\StoreSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StoreOperationsController extends Controller
{
    public function overview(Request $request): View|Response|StreamedResponse
    {
        $reports = $request->routeIs('admin.reports');
        $today = now(config('inventory.timezone'));
        $filters = $reports ? $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'location' => ['nullable', 'integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')],
            'export' => 'nullable|in:csv,transactions',
        ]) : [];
        $from = $filters['from'] ?? ($reports ? $today->copy()->startOfMonth()->toDateString() : $today->toDateString());
        $to = $filters['to'] ?? $today->toDateString();
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        $location = $filters['location'] ?? null;

        $activity = PosRecord::whereBetween('occurred_on', [$from, $to])
            ->when($location, fn ($query) => $query->where('location_id', $location));
        $reportStatuses = ['sales' => 'completed', 'expenses' => 'recorded', 'receiving' => 'posted'];
        $sales = (clone $activity)->where('kind', 'sales')->where('status', $reportStatuses['sales']);

        if (($filters['export'] ?? null) === 'transactions') {
            $transactions = PosRecord::whereBetween('occurred_on', [$from, $to])
                ->where(function ($query) use ($reportStatuses, $location): void {
                    $query->where(function ($regular) use ($reportStatuses, $location): void {
                        $regular->when($location !== null, fn ($record) => $record->where('location_id', $location))
                            ->where(function ($types) use ($reportStatuses): void {
                                foreach ($reportStatuses as $kind => $status) {
                                    $types->orWhere(fn ($record) => $record->where('kind', $kind)->where('status', $status));
                                }
                            });
                    })->orWhere(fn ($returned) => $returned->verifiedSalesReturns($location));
                })->with(['location', 'related.location'])->orderBy('occurred_on')->orderBy('id');

            return response()->streamDownload(function () use ($transactions): void {
                $file = fopen('php://output', 'w');
                fputcsv($file, ['Date', 'Transaction type', 'Reference', 'Name', 'Location', 'Status', 'Amount (IDR)', 'Original sale'], escape: '');
                foreach ($transactions->lazy(500) as $record) {
                    $isReturn = $record->kind === 'customer-return';
                    $outlet = $isReturn ? $record->related?->location : $record->location;
                    fputcsv($file, [
                        $record->occurred_on,
                        match ($record->kind) {
                            'sales' => 'Sale',
                            'customer-return' => 'Verified return',
                            'expenses' => 'Expense',
                            'receiving' => 'Stock receipt',
                        },
                        $this->csvText($record->kind === 'sales' ? $record->receiptNumber() : ($record->reference ?? '#'.$record->id)),
                        $this->csvText($record->title),
                        $this->csvText($outlet?->title ?? 'No location'),
                        $record->status,
                        $isReturn ? -$record->amount : $record->amount,
                        $isReturn ? $this->csvText($record->related?->receiptNumber() ?? '') : '',
                    ], escape: '');
                }
                fclose($file);
            }, "asdig-pos-transactions-$from-$to.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $gross = (int) (clone $sales)->sum('amount');
        $returned = $reports ? (int) PosRecord::whereBetween('occurred_on', [$from, $to])
            ->verifiedSalesReturns($location)->sum('amount') : 0;
        $salesMetrics = $reports ? [
            'Gross sales (IDR)' => $gross,
            'Verified returns (IDR)' => $returned,
            'Net sales (IDR)' => $gross - $returned,
        ] : ['Sales (IDR)' => $gross];
        $metrics = [
            ...$salesMetrics,
            'Completed sales' => (clone $sales)->count(),
            'Recorded expenses (IDR)' => (int) (clone $activity)->where('kind', 'expenses')->where('status', $reportStatuses['expenses'])->sum('amount'),
            'Posted receipts' => (int) (clone $activity)->where('kind', 'receiving')->where('status', $reportStatuses['receiving'])->count(),
        ];

        if ($reports && isset($filters['export'])) {
            return response()->streamDownload(function () use ($metrics, $from, $to): void {
                $file = fopen('php://output', 'w');
                fputcsv($file, ['From', 'To', 'Metric', 'Value'], escape: '');
                foreach ($metrics as $name => $value) {
                    fputcsv($file, [$from, $to, $name, $value], escape: '');
                }
                fclose($file);
            }, 'asdig-pos-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $threshold = (int) StoreSettings::get('store-config')['low_stock_at'];
        $lowStock = InventoryRecord::where('kind', 'items')->orderBy('name')->orderBy('id')->cursor()
            ->filter(fn (InventoryRecord $item) => StockLedger::totalOnHand($item) <= $threshold)->take(10)->collect();

        $trend = $reports ? $this->reportTrend($activity, $from, $to, $reportStatuses) : [];

        $view = $this->page($reports ? 'reports' : 'dashboard', 'overview', [
            'reports' => $reports, 'from' => $from, 'to' => $to, 'location' => $location, 'metrics' => $metrics, 'trend' => $trend,
            'locations' => $this->locations(), 'sales' => $sales->with('location')->latest('id')->limit(10)->get(),
            'lowStock' => $lowStock, 'threshold' => $threshold, 'customerCount' => Customer::count(),
        ]);

        return $request->header('X-Admin-Fragment') === 'overview-results'
            ? response($view->fragment('overview-results'))->header('Cache-Control', 'private, no-store')
            : $view;
    }

    private function csvText(string $value): string
    {
        return preg_match('/^(?:\s*[=+@-]|[\t\r\n])/', $value) ? "'".$value : $value;
    }

    private function reportTrend(\Illuminate\Database\Eloquent\Builder $activity, string $from, string $to, array $statuses): array
    {
        $start = \Illuminate\Support\Carbon::parse($from);
        $end = \Illuminate\Support\Carbon::parse($to);
        $days = (int) $start->diffInDays($end) + 1;
        $interval = max(1, (int) ceil($days / 12));
        $periods = [];

        for ($offset = 0; $offset < $days; $offset += $interval) {
            $first = $start->copy()->addDays($offset)->toDateString();
            $last = $start->copy()->addDays(min($days, $offset + $interval) - 1)->toDateString();
            $periods[] = ['label' => $first === $last ? $first : "$first to $last", 'sales' => 0, 'expenses' => 0];
        }

        $totals = (clone $activity)->where(function ($query) use ($statuses): void {
            $query->where(fn ($sales) => $sales->where('kind', 'sales')->where('status', $statuses['sales']))
                ->orWhere(fn ($expenses) => $expenses->where('kind', 'expenses')->where('status', $statuses['expenses']));
        })->select('occurred_on', 'kind')->selectRaw('SUM(amount) AS total')->groupBy('occurred_on', 'kind')->get();

        foreach ($totals as $total) {
            $offset = (int) $start->diffInDays(\Illuminate\Support\Carbon::parse($total->occurred_on));
            $periods[intdiv($offset, $interval)][$total->kind] += (int) $total->total;
        }

        return $periods;
    }

    public function reportDirectory(): View
    {
        return view('admin.operations.reports-directory-page', [
            'title' => 'Report Directory',
            'sectionTitle' => 'Reports',
            'description' => 'Browse reports and related records.',
        ]);
    }

    public function inventoryReport(Request $request): View
    {
        $filters = $request->validate([
            'location' => ['nullable', Rule::anyOf([
                'in:unassigned',
                ['integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')],
            ])],
            'low' => 'nullable|boolean',
        ]);
        $location = $filters['location'] ?? null;
        $lowOnly = $request->boolean('low');
        $threshold = (int) StoreSettings::get('store-config')['low_stock_at'];
        $locations = $this->locations();
        $onHand = fn (InventoryRecord $item): int => $location === null
            ? StockLedger::totalOnHand($item)
            : StockLedger::onHand($item, $location === 'unassigned' ? null : (int) $location);

        $query = InventoryRecord::where('kind', 'items')->orderBy('name')->orderBy('id');
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $items = $lowOnly
            ? new \Illuminate\Pagination\Paginator(
                $query->cursor()->filter(fn (InventoryRecord $item) => $onHand($item) <= $threshold)
                    ->skip(($page - 1) * 25)->take(26)->values()->all(),
                25, $page, ['path' => $request->url()],
            )
            : $query->simplePaginate(25);

        return view('admin.operations.reports-inventory', [
            ...compact('location', 'locations', 'lowOnly', 'threshold', 'onHand'),
            'items' => $items->withQueryString(),
            'title' => 'Inventory Reports',
            'sectionTitle' => 'Reports',
            'description' => 'Review current stock by location and identify items at or below the low-stock threshold.',
        ]);
    }

    public function settings(Request $request): View
    {
        $key = $request->route('setting');

        $section = $request->route('section', 'store');
        $page = $section === 'store' ? $key : $section;

        return $this->page($page, 'settings', [
            'section' => $section,
            'sections' => config("operations.store_sections.$section"),
            'key' => $key, 'fields' => config("operations.settings.$key"), 'values' => StoreSettings::get($key),
            'locations' => $this->locations(),
            'store' => $key === 'receipt-template' ? StoreSettings::get('store-config') : [],
        ]);
    }

    public function saveStorePreferences(Request $request): RedirectResponse
    {
        $section = $request->route('section');
        $fields = collect(config("operations.store_sections.$section"))->flatten()->all();
        $specs = array_intersect_key(config('operations.settings.store-config'), array_flip($fields));
        $data = $request->validate(array_map(fn (array $spec) => $spec[2], $specs));

        DB::transaction(function () use ($data, $section): void {
            $current = array_replace($this->lockStoreConfig(), $data);
            if ($section === 'payments' && ! StoreSettings::paymentEnabled($current, $current['default_payment'])) {
                throw ValidationException::withMessages(['default_payment' => 'Choose an enabled payment method as the default.']);
            }
            DB::table('pos_settings')->where('key', 'store-config')
                ->update(['value' => json_encode($current, JSON_THROW_ON_ERROR)]);
        }, 5);

        $route = $section === 'delivery' ? 'admin.receipt-template' : "admin.store-config.$section";

        return to_route($route)->with('operation_status', 'Settings saved.');
    }

    public function saveReceiptNumbering(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'receipt_sequence_mode' => config('operations.settings.store-config.receipt_sequence_mode')[2],
        ]);

        DB::transaction(function () use ($data): void {
            $current = $this->lockStoreConfig();
            $current['receipt_sequence_mode'] = $data['receipt_sequence_mode'] ?? null;
            DB::table('pos_settings')->where('key', 'store-config')
                ->update(['value' => json_encode($current, JSON_THROW_ON_ERROR)]);
        }, 5);

        return to_route('admin.receipt-template')->with('operation_status', 'Receipt numbering saved.');
    }

    public function appearance(Request $request): View
    {
        return $this->page('appearance', 'appearance', [
            'area' => $request->query('area') === 'register' ? 'register' : 'admin',
            'values' => StoreSettings::get('store-config'),
            'themes' => config('operations.settings.store-config.admin_theme')[4],
            'modes' => config('operations.settings.store-config.admin_appearance')[4],
        ]);
    }

    public function saveAppearance(Request $request): RedirectResponse
    {
        $fields = config('operations.settings.store-config');
        $data = $request->validate([
            'area' => 'required|in:admin,register',
            'theme' => ['required', Rule::in(array_keys($fields['admin_theme'][4]))],
            'appearance' => ['required', Rule::in(array_keys($fields['admin_appearance'][4]))],
        ]);

        DB::transaction(function () use ($data): void {
            $current = $this->lockStoreConfig();
            $area = $data['area'];
            $current[$area.'_theme'] = $data['theme'];
            $current[$area.'_appearance'] = $data['appearance'];
            DB::table('pos_settings')->where('key', 'store-config')
                ->update(['value' => json_encode($current, JSON_THROW_ON_ERROR)]);
        }, 5);

        return to_route('admin.appearance', ['area' => $data['area']])->with('operation_status', ucfirst($data['area']).' appearance applied.');
    }

    private function lockStoreConfig(): array
    {
        DB::table('pos_settings')->insertOrIgnore(['key' => 'store-config', 'value' => '{}']);

        return StoreSettings::get('store-config', lock: true);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $key = $request->route('setting');
        $rules = array_map(fn (array $field) => $field[2], config("operations.settings.$key"));
        if ($key === 'store-config') {
            $rules['store_logo'] = 'nullable|image|mimes:png,jpg,jpeg,webp|max:4096';
            $rules['remove_store_logo'] = 'sometimes|boolean';
            $rules['outlet_receipt_prefixes.*'] = 'nullable|alpha:ascii|max:12';
            $rules['outlet_receipt_sequences.*'] = 'required|in:monthly,continuous,shared-monthly,independent-continuous';
            $rules['default_tax_rate'] = 'sometimes|'.$rules['default_tax_rate'];
            $rules['default_location'] = ['nullable', 'integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')->where('status', 'active')];
        }
        $section = $key === 'store-config' ? $request->input('store_section') : null;
        if ($section !== null) {
            abort_unless(in_array($section, ['store', 'register'], true), 422);
            $fields = collect(config("operations.store_sections.$section"))->flatten()->all();
            $extras = $section === 'store'
                ? ['store_logo', 'remove_store_logo']
                : ['register_retail_layout', 'register_cafe_layout'];
            $rules = array_intersect_key($rules, array_flip([...$fields, ...$extras]));
        }
        $data = $request->validate($rules);
        $logo = $data['store_logo'] ?? null;
        $removeLogo = (bool) ($data['remove_store_logo'] ?? false);
        unset($data['store_logo'], $data['remove_store_logo']);
        $newLogo = $logo?->store('store-logos', 'local');
        if ($logo && ! $newLogo) {
            throw ValidationException::withMessages(['store_logo' => 'The logo could not be uploaded. Try again.']);
        }

        try {
            $oldLogo = DB::transaction(function () use ($key, $data, $newLogo, $removeLogo, $section): ?string {
                $oldLogo = null;
                if ($key === 'store-config') {
                    $current = $this->lockStoreConfig();
                    $preferences = collect(config('operations.store_sections'))->only(['payments', 'taxes'])->flatten()->all();
                    $preferences = [...$preferences, 'allow_unverified_returns', 'allow_new_held_orders',
                        'approval_refund_at', 'approval_unverified_return', 'approval_discount_at'];
                    $data = array_replace($section !== null ? $current : array_intersect_key($current, array_flip($preferences)), $data);
                    if (! StoreSettings::paymentEnabled($data, $data['default_payment'])) {
                        throw ValidationException::withMessages(['default_payment' => 'Choose an enabled payment method as the default.']);
                    }
                    $oldLogo = $current['logo_path'] ?? null;
                    $data['logo_path'] = $newLogo ?? ($removeLogo ? null : $oldLogo);
                    $tables = StoreSettings::cafeTables($data['cafe_tables'] ?? null);
                    foreach ($tables as $table) {
                        if (mb_strlen($table) > 32) {
                            throw ValidationException::withMessages(['cafe_tables' => 'Each café table number or name must be 32 characters or fewer.']);
                        }
                    }
                    if (count($tables) !== count(array_unique(array_map('mb_strtolower', $tables)))) {
                        throw ValidationException::withMessages(['cafe_tables' => 'Use a different name for each café table.']);
                    }
                    $previous = StoreSettings::sharedTables($current['cafe_shared_tables'], StoreSettings::cafeTables($current['cafe_tables']));
                    $shared = StoreSettings::sharedTables($data['cafe_shared_tables'] ?? null, $tables);
                    foreach (PosRecord::where('kind', 'register-hold')->where('status', 'open')->get() as $order) {
                        $table = $order->details['table'] ?? null;
                        if ($table !== null && (! in_array($table, $tables, true) || ($previous[$table] ?? null) !== ($shared[$table] ?? null))) {
                            throw ValidationException::withMessages(['cafe_shared_tables' => 'Close the open orders for Table '.$table.' before changing its seating settings.']);
                        }
                    }
                    foreach (['admin_theme', 'register_theme', 'admin_appearance', 'register_appearance', 'register_layout', 'register_retail_layout', 'register_cafe_layout', 'register_category_position'] as $field) {
                        $data[$field] ??= $current[$field];
                    }
                    $data['sale_receipt_prefix'] = array_key_exists('sale_receipt_prefix', $data)
                        ? strtoupper($data['sale_receipt_prefix'] ?? '') : $current['sale_receipt_prefix'];
                    $data['store_receipt_abbreviation'] = array_key_exists('store_receipt_abbreviation', $data)
                        ? strtoupper($data['store_receipt_abbreviation'] ?? '') : $current['store_receipt_abbreviation'];
                    if (! array_key_exists('receipt_sequence_mode', $data)) {
                        $data['receipt_sequence_mode'] = $current['receipt_sequence_mode'];
                    }
                    $prefixes = $current['outlet_receipt_prefixes'];
                    foreach ($data['outlet_receipt_prefixes'] ?? [] as $id => $prefix) {
                        $prefixes[$id] = strtoupper($prefix ?? '');
                    }
                    $outlets = $this->locations()->keyBy('id')->all();
                    $prefixes = array_filter(array_intersect_key($prefixes, $outlets));
                    $codes = array_filter([$data['sale_receipt_prefix'], ...array_values($prefixes)]);
                    if (count($codes) !== count(array_unique($codes))) {
                        throw ValidationException::withMessages(['outlet_receipt_prefixes' => 'Use a different receipt prefix for each outlet and for sales without an outlet.']);
                    }
                    $data['outlet_receipt_prefixes'] = $prefixes;
                    $data['outlet_receipt_sequences'] = array_intersect_key(array_replace(
                        $current['outlet_receipt_sequences'], $data['outlet_receipt_sequences'] ?? [],
                    ), $outlets);
                    $data['cafe_tables'] = implode("\n", $tables);
                    $data['cafe_payment_timing'] ??= $current['cafe_payment_timing'];
                    $data['cafe_serving_numbers'] = (bool) ($data['cafe_serving_numbers'] ?? $current['cafe_serving_numbers']);
                    $data['cafe_optional_order_table'] = (bool) ($data['cafe_optional_order_table'] ?? $current['cafe_optional_order_table']);
                }

                if ($key === 'receipt-template') {
                    $data = array_replace(StoreSettings::get($key, lock: true), $data);
                }
                DB::table('pos_settings')->upsert(
                    [['key' => $key, 'value' => json_encode($data, JSON_THROW_ON_ERROR)]],
                    ['key'], ['value'],
                );
                return $oldLogo;
            }, 5);
        } catch (\Throwable $failure) {
            if ($newLogo) {
                Storage::disk('local')->delete($newLogo);
            }
            throw $failure;
        }
        if ($oldLogo && ($newLogo || $removeLogo)) {
            Storage::disk('local')->delete($oldLogo);
        }

        $route = $section === 'register' ? 'admin.store-config.register' : "admin.$key";

        return to_route($route)->with('operation_status', 'Settings saved.');
    }

    public function storeLogo(): StreamedResponse
    {
        $path = StoreSettings::get('store-config')['logo_path'] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function receipt(Request $request, int $record): View
    {
        $sale = PosRecord::where('kind', 'sales')->with(['lines', 'location', 'customer'])->findOrFail($record);

        $data = [
            'sale' => $sale, 'template' => StoreSettings::get('receipt-template'), 'store' => StoreSettings::get('store-config'),
        ];

        $autoPrint = $request->boolean('print');
        if ($autoPrint) {
            ReceiptPrint::issue($sale, $request->user());
        }
        $data['printAction'] = ReceiptPrint::allowedAction($sale, $request->user());

        if ($autoPrint || $request->boolean('preview')) {
            return view('register-receipt', [
                ...$data, 'kitchen' => false, 'embedded' => true, 'controlledPrint' => true,
                'autoPrint' => $autoPrint, 'printRoute' => 'admin.sales.receipt',
            ]);
        }

        return $this->page('sales', 'receipt', $data);
    }

    private function locations()
    {
        return PosRecord::where('kind', 'locations')->orderBy('title')->get(['id', 'title', 'status', 'details']);
    }

    private function page(string $key, string $view, array $data): View
    {
        return view("admin.operations.$view", [
            ...$data, 'title' => config("pos.admin_menu.$key"), 'sectionTitle' => null,
            'description' => config('pos.admin_descriptions')[$key],
        ]);
    }
}
