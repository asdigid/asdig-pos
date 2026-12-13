<?php

namespace App\Http\Controllers;

use App\Inventory\CategoryHierarchy;
use App\Inventory\CatalogPricing;
use App\Inventory\CatalogTax;
use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\SaleReceiptNumber;
use App\Operations\SalesApproval;
use App\Operations\SalesApprovalRequired;
use App\Operations\StockLedger;
use App\Operations\ReceiptPrint;
use App\Operations\CustomerAccount;
use App\Operations\RegisterTill;
use App\Operations\StoreSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    private const PAYMENT_LOCK_SECONDS = 180;

    public function index(Request $request, StaffWorkspaceController $workspace): View
    {
        return $workspace->register($request);
    }

    public function assignOutlet(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['nullable', 'integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')->where('status', 'active')],
        ]);
        $id = $data['location_id'] ?? null;
        $cookie = $id === null
            ? cookie()->forget(StoreSettings::REGISTER_OUTLET_COOKIE, '/register')
            : cookie(StoreSettings::REGISTER_OUTLET_COOKIE, (string) $id, 60 * 24 * 365, '/register');

        return to_route('register.index')->withCookie($cookie);
    }

    public function products(Request $request, CatalogPricing $pricing): JsonResponse
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:96',
            'category' => 'nullable|integer|min:1',
            'mode' => 'nullable|in:retail,cafe',
            'customer' => 'nullable|integer|min:1',
            'ids' => 'sometimes|array|min:1|max:50',
            'ids.*' => 'required|integer|min:1',
        ]);
        $search = $data['q'] ?? '';
        $tier = isset($data['customer']) ? CatalogPricing::customerTier(Customer::find($data['customer'])) : null;
        $categoryIds = isset($data['category']) ? CategoryHierarchy::load()->subtree((int) $data['category']) : [];
        $store = StoreSettings::get('store-config');
        $locationId = StoreSettings::registerLocation(
            $store, $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE),
        )?->id;
        $products = InventoryRecord::query()->whereIn('kind', ['items', 'item-kits'])
            ->with(['targets' => fn ($query) => $query->whereIn('inventory_links.role', ['modifiers', 'category', 'components'])])
            ->when(isset($data['ids']), fn (Builder $query) => $query->whereIn('id', $data['ids']))
            ->when(isset($data['mode']) && ! isset($data['ids']), fn (Builder $query) => $query
                ->where(fn (Builder $items) => $items->whereNull('details->register_mode')->orWhere('details->register_mode', $data['mode'])))
            ->when($categoryIds !== [], fn (Builder $query) => $query->whereHas('targets', fn (Builder $target) => $target
                ->where('inventory_links.role', 'category')->whereIntegerInRaw('inventory_links.target_id', $categoryIds)))
            ->when($search !== '', fn (Builder $query) => $query
                ->where(fn (Builder $matches) => $matches
                    ->whereLike('code', "%$search%")
                    ->orWhereLike('name', "%$search%"))
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [strtoupper($search)]))
            ->orderBy('name')->orderBy('id')->limit(isset($data['ids']) ? 50 : 30)->get();

        return response()->json($products->map(function (InventoryRecord $product) use ($pricing, $locationId, $store, $tier): array {
            $quote = $pricing->quote($product, tier: $tier);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'price' => $quote['price'],
                'tax_basis_points' => CatalogTax::basisPoints($product, (float) $store['default_tax_rate']),
                'base_price' => $quote['base'],
                'stock' => $product->kind === 'items' ? StockLedger::onHand($product, $locationId) : null,
                'components' => $product->targets->where('pivot.role', 'components')->map(fn (InventoryRecord $component) => [
                    'id' => $component->id, 'quantity' => (int) $component->pivot->quantity, 'stock' => StockLedger::onHand($component, $locationId),
                ])->values(),
                'menu_photo' => $product->details['menu_photo'] ?? null,
                'category' => $product->targets->firstWhere('pivot.role', 'category')?->name,
                'modifiers' => $product->targets->where('pivot.role', 'modifiers')->map(fn (InventoryRecord $modifier) => [
                    'id' => $modifier->id, 'name' => $modifier->name, 'price' => (int) $modifier->details['additional_price'],
                ])->values(),
            ];
        }))->header('Cache-Control', 'private, no-store');
    }

    public function customers(Request $request): JsonResponse
    {
        $search = $request->validate(['q' => 'required|string|max:100'])['q'];
        $customers = Customer::query()->where(fn (Builder $query) => $query->whereLike('name', "%$search%")->orWhereLike('phone', "%$search%"))
            ->orderBy('name')->orderBy('id')->limit(15)->get(['id', 'name', 'profile', 'loyalty_points', 'store_credit'])
            ->map(fn (Customer $customer) => [
                ...CustomerAccount::registerData($customer),
                ...(!empty($customer->profile['sale_message']) ? ['sale_message' => $customer->profile['sale_message']] : []),
            ]);

        return response()->json($customers)->header('Cache-Control', 'private, no-store');
    }

    public function held(Request $request): JsonResponse
    {
        if ($request->query('status') === 'cancelled') {
            return $this->cancelledTabs($request);
        }

        $records = $this->holds($request)->with('customer')->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['open'])
            ->latest('updated_at')->latest('id')->get();

        return response()->json($records->map(fn (PosRecord $hold) => [
            'id' => $hold->id, 'title' => $hold->title, 'mode' => $hold->details['mode'],
            'order_name' => $hold->details['order_name'] ?? $hold->customer?->name,
            'saved_at' => $hold->created_at->copy()->timezone(config('inventory.timezone'))->format('d M Y, H:i T'),
            ...$this->heldPrintLinks($hold), 'open' => $hold->status === 'open',
            'prints' => $this->heldPrintHistory($hold),
            'payment_in_progress' => $this->activePaymentLock($hold) !== null,
            'table' => $hold->details['table'] ?? null, 'guests' => $hold->details['guests'] ?? null,
        ]))->header('Cache-Control', 'private, no-store');
    }

    private function cancelledTabs(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => 'nullable|string|max:80']);
        $search = preg_replace('/\s+/', ' ', trim($data['search'] ?? ''));
        $records = $this->cancelledOrders()->where('details->timing', 'before-leaving')
            ->where('details->mode', 'cafe')->whereNotNull('details->cancellation_print')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $number = trim(ltrim($search, '#'));
                $validNumber = ctype_digit($number) && strlen($number) <= 18;
                if (str_starts_with($search, '#')) {
                    $query->where('id', $validNumber ? (int) $number : 0);

                    return;
                }
                $query->where(function (Builder $matches) use ($number, $search, $validNumber): void {
                    $matches->whereLike('title', '%'.$search.'%');
                    if ($validNumber) {
                        $matches->orWhere('id', (int) $number);
                    }
                });
            })
            ->latest('updated_at')->latest('id')->limit(50)->get();

        return response()->json($records->map(fn (PosRecord $hold) => [
            'id' => $hold->id, 'title' => $hold->title,
            'cancelled_at' => $hold->updated_at->copy()->timezone(config('inventory.timezone'))->format('d M Y, H:i T'),
            'kitchen_cancellation' => $this->heldCancellationLink($hold),
        ]))->header('Cache-Control', 'private, no-store');
    }

    public function hold(Request $request): JsonResponse
    {
        $data = $request->validate([...$this->orderRules($request), 'token' => 'required|uuid']);
        if (! isset($data['order_name']) && isset($data['customer_id'])) {
            $customerName = Customer::whereKey($data['customer_id'])->value('name');
            $data['order_name'] = $customerName === null ? null : mb_substr($customerName, 0, 80);
        }

        try {
            $hold = DB::transaction(function () use ($request, $data) {
                $open = ($data['timing'] ?? null) === 'before-leaving';
                $table = $data['table'] ?? null;
                $capacity = null;
                if ($open && $table !== null) {
                    // Serialize seat allocation with other saves and changes to the table configuration.
                    $settings = StoreSettings::get('store-config', lock: true);
                    $tables = StoreSettings::cafeTables($settings['cafe_tables']);
                    if (! in_array($table, $tables, true)) {
                        throw ValidationException::withMessages(['table' => 'Select a configured table.']);
                    }
                    $capacity = StoreSettings::sharedTables($settings['cafe_shared_tables'], $tables)[$table] ?? null;
                }

                if (! isset($data['hold_id']) && ($retry = $this->holds($request)->where('user_id', $request->user()->id)
                    ->where('submission_token', $data['token'])->first())) {
                    return $retry;
                }
                if (! $open && ! isset($data['hold_id']) && ! StoreSettings::get('store-config')['allow_new_held_orders']) {
                    throw ValidationException::withMessages(['hold_id' => 'New held orders are disabled.']);
                }

                $date = now(config('inventory.timezone'))->toDateString();
                $existing = isset($data['hold_id'])
                    ? $this->holds($request)->lockForUpdate()->findOrFail($data['hold_id'])
                    : new PosRecord([
                        'kind' => 'register-hold', 'status' => 'held', 'user_id' => $request->user()->id,
                        'reference' => (string) Str::ulid(), 'occurred_on' => $date,
                        'submission_token' => $data['token'],
                    ]);

                $settings ??= StoreSettings::get('store-config');
                $this->checkSavedOrder($existing, $data, $open, $settings['cafe_payment_timing'] ?? 'cashier-choice');
                if ($this->activePaymentLock($existing)) {
                    throw ValidationException::withMessages(['hold_id' => 'Payment is in progress for this order.']);
                }
                if ($capacity !== null) {
                    $data = $this->assignSharedSeats($existing, $data, $capacity);
                }
                $details = [...$this->orderDetails($data), 'lines' => $data['lines'], 'quotation_id' => $data['quotation_id'] ?? null];
                $title = $this->orderTitle($data, 'Held cart');
                if ($data['mode'] === 'cafe') {
                    $details = $this->recordHeldPrint($existing, $details, $title, $data['token']);
                    $details['serving_queue'] = $this->servingQueueFor($existing, (bool) $settings['cafe_serving_numbers'], $date);
                }
                $existing->status = $open ? 'open' : 'held';
                $existing->open_table = $open && $table !== null && $capacity === null ? mb_strtolower($table) : null;
                $existing->fill([
                    'title' => $title, 'customer_id' => $data['customer_id'] ?? null,
                    'location_id' => $existing->location_id ?? StoreSettings::registerLocation(
                        $settings, $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE),
                    )?->id,
                    'details' => $details,
                ])->save();

                return $existing;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            $hold = $this->holds($request)->where('user_id', $request->user()->id)->where('submission_token', $data['token'])->first();
            if (! $hold && ($data['timing'] ?? null) === 'before-leaving'
                && isset($data['table']) && PosRecord::where('open_table', mb_strtolower($data['table']))->exists()) {
                throw ValidationException::withMessages(['table' => 'This table already has an open order. Resume it from Open orders.']);
            }
            if (! $hold) {
                throw $exception;
            }
        }

        $printLinks = ($hold->details['order_print_token'] ?? null) === $data['token']
            ? $this->heldPrintLinks($hold)
            : ['kitchen' => null, 'customer_slip' => null];

        return response()->json([
            'id' => $hold->id, ...$printLinks,
            'kitchen_print_kind' => $printLinks['kitchen'] === null ? null
                : ($this->heldPrintAdditions($hold) === null ? 'original' : 'addition'),
            'kitchen_cancellation' => ($hold->details['cancellation_token'] ?? null) === $data['token']
                ? $this->heldCancellationLink($hold) : null,
            'open' => $hold->status === 'open',
        ]);
    }

    public function resume(Request $request, int $record): JsonResponse
    {
        $hold = $this->holds($request)->with('customer')->findOrFail($record);
        $customer = $hold->customer && ! $hold->customer->trashed() ? CustomerAccount::registerData($hold->customer) : null;

        return response()->json([
            'id' => $hold->id, 'customer' => $customer,
            ...Arr::except($hold->details, ['print_history', 'order_print_token', 'cancellation_print', 'cancellation_token', 'payment_lock']),
            'title' => $hold->title, 'prints' => $this->heldPrintHistory($hold), 'open' => $hold->status === 'open',
            'current_summary' => $hold->details['mode'] === 'cafe' ? route('register.order-summary', $hold) : null,
            'payment_in_progress' => $this->activePaymentLock($hold) !== null,
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function paymentLock(Request $request, int $record): JsonResponse
    {
        $tabs = PosRecord::where('kind', 'register-hold')->where('details->mode', 'cafe')
            ->where('details->timing', 'before-leaving');
        if ($request->isMethod('GET')) {
            $state = $this->paymentLockState($tabs->findOrFail($record));
        } else {
            $data = $request->validate(['token' => 'required|uuid', 'renew' => 'sometimes|boolean']);
            $state = DB::transaction(function () use ($request, $record, $tabs, $data): string {
                $hold = (clone $tabs)->lockForUpdate()->findOrFail($record);
                if ($hold->status !== 'open') {
                    return $this->paymentLockState($hold);
                }
                $lock = $this->activePaymentLock($hold);
                $user = $request->user()->id;
                $ownsLock = $lock && $lock['user_id'] === $user && $lock['token'] === $data['token'];
                if ($request->isMethod('DELETE')) {
                    if ($ownsLock) {
                        PosRecord::withoutTimestamps(fn () => $hold->update(['details' => Arr::except($hold->details, 'payment_lock')]));
                    }

                    return $this->paymentLockState($hold);
                }
                if (! $ownsLock && ($lock || ($data['renew'] ?? false))) {
                    return $this->paymentLockState($hold);
                }
                $details = $hold->details;
                $details['payment_lock'] = [
                    'token' => $data['token'], 'user_id' => $user,
                    'expires_at' => now()->getTimestamp() + self::PAYMENT_LOCK_SECONDS,
                ];
                PosRecord::withoutTimestamps(fn () => $hold->update(['details' => $details]));

                return 'acquired';
            }, 5);
        }

        return response()->json(['state' => $state])->header('Cache-Control', 'private, no-store');
    }

    private function activePaymentLock(PosRecord $hold): ?array
    {
        $lock = $hold->details['payment_lock'] ?? null;

        return ($lock['expires_at'] ?? 0) > now()->getTimestamp() ? $lock : null;
    }

    private function paymentLockState(PosRecord $hold): string
    {
        return match ($hold->status) {
            'completed' => 'paid',
            'open' => $this->activePaymentLock($hold) ? 'in_progress' : 'available',
            default => 'closed',
        };
    }

    public function discard(Request $request, int $record): JsonResponse
    {
        $hold = DB::transaction(function () use ($request, $record): PosRecord {
            $hold = $this->holds($request)->lockForUpdate()->find($record);
            if (! $hold) {
                return $this->cancelledHold($request, $record);
            }
            if ($this->activePaymentLock($hold)) {
                throw ValidationException::withMessages(['hold_id' => 'Payment is in progress for this order.']);
            }

            $details = Arr::except($hold->details, 'payment_lock');
            $details['cancelled_by'] = $request->user()->id;
            if ($details['mode'] === 'cafe') {
                $history = $details['print_history'] ?? [];
                $history[] = $this->heldCancellationSnapshot($details, $hold->title, null, 'Full cancellation');
                $details['print_history'] = $history;
                $details['cancellation_print'] = count($history);
            }
            $hold->update(['status' => 'discarded', 'open_table' => null, 'details' => $details]);

            return $hold;
        }, 5);

        return response()->json(['discarded' => true, 'kitchen_cancellation' => $this->heldCancellationLink($hold)]);
    }

    private function cancelledHold(Request $request, int $record): PosRecord
    {
        return $this->cancelledOrders()->where('details->cancelled_by', $request->user()->id)->findOrFail($record);
    }

    private function cancelledOrders(): Builder
    {
        return PosRecord::where('kind', 'register-hold')->where('status', 'discarded');
    }

    public function checkout(Request $request, StockLedger $stock, RegisterTill $till, CustomerAccount $accounts, SalesApproval $approvals): JsonResponse
    {
        $token = $request->validate(['token' => 'required|uuid'])['token'];
        $existing = $this->saleByToken($request, $token);
        if ($existing) {
            return $this->completed($existing);
        }

        $data = $request->validate([
            ...$this->orderRules($request),
            'payment_lock_required' => 'sometimes|boolean',
            'approval_reason' => 'nullable|string|max:500',
            'expected_location_id' => 'sometimes|nullable|integer|min:1',
            'payment' => 'required|in:cash,cash-invoice,cash-card,cash-transfer,cash-qris,cash-gift-card,card,transfer,qris,gift-card,customer-balance',
            'loyalty_points' => 'nullable|integer|min:0|max:999999999999',
            'store_credit' => 'nullable|integer|min:0|max:999999999999',
            'cash_received' => 'required_if:payment,cash,cash-invoice,cash-card,cash-transfer,cash-qris,cash-gift-card|nullable|integer|min:0|max:9007199254740991',
            'invoice_due_on' => 'exclude_unless:payment,cash-invoice|required|date_format:Y-m-d|after_or_equal:'.now(config('inventory.timezone'))->toDateString(),
            'gift_code' => 'required_if:payment,gift-card,cash-gift-card|nullable|string|max:80',
            'expected_total' => 'required|integer|min:0|max:9007199254740991',
            'external_confirmed' => 'required_if:payment,card,transfer,qris,cash-card,cash-transfer,cash-qris|nullable|boolean',
            'qris_reference' => 'exclude_unless:payment,qris,cash-qris|nullable|string|max:80',
            'transfer_reference' => 'exclude_unless:payment,transfer,cash-transfer|nullable|string|max:80',
            'transfer_bank' => 'exclude_unless:payment,transfer,cash-transfer|nullable|string|max:80',
            'card_reference' => 'exclude_unless:payment,card,cash-card|nullable|string|max:80',
            'card_provider' => 'exclude_unless:payment,card,cash-card|nullable|string|max:80',
            'card_network' => 'exclude_unless:payment,card,cash-card|nullable|in:Visa,Mastercard,JCB,GPN,Other',
        ]);
        if ($data['payment'] === 'cash-invoice' && empty($data['customer_id'])) {
            throw ValidationException::withMessages(['customer_id' => 'Select a registered customer to invoice the balance.']);
        }
        if (in_array($data['payment'], ['card', 'transfer', 'qris', 'cash-card', 'cash-transfer', 'cash-qris'], true) && empty($data['external_confirmed'])) {
            throw ValidationException::withMessages(['payment' => 'Confirm that the external payment has been received.']);
        }

        try {
            $sale = DB::transaction(function () use ($request, $data, $token, $stock, $till, $accounts, $approvals): PosRecord {
                $shift = $till->lock($request->user()->id);
                if ($existing = $this->saleByToken($request, $token)) {
                    return $existing;
                }
                $quote = isset($data['quotation_id']) ? PosRecord::where('kind', 'quotations')
                    ->where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($data['quotation_id']) : null;
                if ($quote && $quote->status !== 'issued') {
                    throw ValidationException::withMessages(['quotation_id' => 'This quotation has already been converted.']);
                }
                if ($quote?->quotationExpired()) {
                    throw ValidationException::withMessages(['quotation_id' => 'This quotation has expired. Ask a manager to extend it or create a new quotation.']);
                }
                $settings = StoreSettings::get('store-config');
                $method = Str::after($data['payment'], 'cash-');
                if ($method !== 'customer-balance' && ! StoreSettings::paymentEnabled($settings, $method)) {
                    throw ValidationException::withMessages(['payment' => 'This payment method is disabled. Choose another method.']);
                }
                if ($settings['payment_reference_required'] && in_array($method, ['card', 'transfer', 'qris'], true)
                    && blank($data[$method.'_reference'] ?? null)) {
                    throw ValidationException::withMessages(['payment' => 'Enter a payment reference before completing the sale.']);
                }
                $location = StoreSettings::registerLocation($settings, $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE));
                if (array_key_exists('expected_location_id', $data)
                    && ($data['expected_location_id'] === null ? null : (int) $data['expected_location_id']) !== $location?->id) {
                    throw ValidationException::withMessages(['expected_location_id' => 'The register outlet changed. Reload the register before taking payment.']);
                }
                $issuedAt = now('Asia/Jakarta');
                $sale = PosRecord::create([
                    'kind' => 'sales', 'status' => 'completed', 'user_id' => $request->user()->id,
                    'title' => $this->orderTitle($data, 'Register sale'),
                    'reference' => SaleReceiptNumber::issue($settings, $location?->id, $issuedAt->format('ym'), $location?->details['abbreviation'] ?? null),
                    'submission_token' => $token, 'related_id' => $quote?->id, 'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                    'customer_id' => $data['customer_id'] ?? null, 'location_id' => $location?->id,
                    'details' => [
                        ...$this->orderDetails($data), 'payment_method' => $data['payment'],
                        ...Arr::only($data, ['card_reference', 'card_provider', 'card_network', 'transfer_reference', 'transfer_bank', 'qris_reference']),
                    ],
                ]);
                $hold = isset($data['hold_id']) ? $this->holds($request)->lockForUpdate()->findOrFail($data['hold_id']) : null;
                $lock = $hold ? $this->activePaymentLock($hold) : null;
                if ($lock && ($lock['user_id'] !== $request->user()->id || $lock['token'] !== $token)) {
                    throw ValidationException::withMessages(['hold_id' => 'Payment is in progress on another register.']);
                }
                if (($data['payment_lock_required'] ?? false) && ! $lock) {
                    throw ValidationException::withMessages(['hold_id' => 'The payment lock expired. Return to the order and start payment again.']);
                }
                if ($hold?->status === 'open' && isset($hold->details['table_group'])) {
                    if (isset($data['guests']) && (int) $data['guests'] !== $hold->details['guests']) {
                        throw ValidationException::withMessages(['guests' => 'Save the updated guest count before collecting payment.']);
                    }
                    $data['table_group'] = $hold->details['table_group'];
                    $data['guests'] = $hold->details['guests'];
                    $sale->title = $this->orderTitle($data, 'Register sale');
                    $sale->details = [...$sale->details, ...$this->orderDetails($data)];
                    $sale->save();
                }
                $open = ($data['timing'] ?? null) === 'before-leaving';
                if ($open && $hold?->status !== 'open') {
                    throw ValidationException::withMessages(['hold_id' => 'Send this order to the kitchen before collecting payment.']);
                }
                if ($hold) {
                    $this->checkSavedOrder($hold, $data, $open, $settings['cafe_payment_timing'] ?? 'cashier-choice');
                    if ($open && $this->kitchenQuantities($hold->details['lines']) != $this->kitchenQuantities($data['lines'])) {
                        throw ValidationException::withMessages(['lines' => 'Send the updated items to the kitchen before collecting payment.']);
                    }
                }

                $stock->post($sale, $data['lines'], $data['gift_code'] ?? null, deferGiftRedemption: true);
                if ($sale->amount !== (int) $data['expected_total']) {
                    throw ValidationException::withMessages(['expected_total' => 'Prices changed. Refresh the cart and review the total before paying.']);
                }
                $manualDiscount = (int) ($sale->details['manual_discount_total'] ?? 0);
                $discountThreshold = (int) $settings['approval_discount_at'];
                if ($discountThreshold > 0 && $manualDiscount >= $discountThreshold) {
                    $approvals->require($sale, $data, ['Manual discount'], $manualDiscount, $data['approval_reason'] ?? '');
                }
                $due = $accounts->settleSale($sale, $data);
                if ($data['payment'] === 'gift-card') {
                    $stock->redeemGiftCard($sale, $data['gift_code'], $due);
                    $sale->save();
                }
                if ($data['mode'] === 'cafe') {
                    $queue = $this->servingQueueFor($hold, (bool) $settings['cafe_serving_numbers'], $sale->occurred_on);
                    if ($queue !== null) {
                        $sale->update(['details' => [...$sale->details, 'serving_queue' => $queue]]);
                    }
                }
                if ($data['payment'] === 'cash-invoice') {
                    $received = (int) $data['cash_received'];
                    if ($received <= 0 || $received >= $due) {
                        throw ValidationException::withMessages(['cash_received' => 'Enter cash greater than zero and less than the sale total.']);
                    }
                    $balance = $due - $received;
                    $invoice = PosRecord::create([
                        'kind' => 'customer-invoices', 'status' => 'unpaid', 'user_id' => $request->user()->id,
                        'reference' => (string) Str::ulid(), 'title' => 'Balance for sale '.$sale->reference,
                        'related_id' => $sale->id, 'customer_id' => $sale->customer_id,
                        'occurred_on' => $data['invoice_due_on'], 'amount' => $balance, 'balance' => $balance,
                        'details' => ['register_split_payment' => true],
                    ]);
                    $sale->update(['details' => [
                        ...$sale->details, 'cash_received' => $received, 'invoice_id' => $invoice->id,
                        'invoice_reference' => $invoice->reference, 'invoice_amount' => $balance,
                        'invoice_due_on' => $invoice->occurred_on,
                    ]]);
                } elseif (str_starts_with($data['payment'], 'cash-')) {
                    $received = (int) $data['cash_received'];
                    if ($received <= 0 || $received >= $due) {
                        throw ValidationException::withMessages(['cash_received' => 'Enter cash greater than zero and less than the sale total.']);
                    }
                    $balance = $due - $received;
                    if ($data['payment'] === 'cash-gift-card') {
                        $stock->redeemGiftCard($sale, $data['gift_code'], $balance);
                    }
                    $sale->update(['details' => [
                        ...$sale->details, 'cash_received' => $received, 'second_payment_amount' => $balance,
                    ]]);
                } elseif ($data['payment'] === 'cash') {
                    $received = (int) $data['cash_received'];
                    if ($received < $due) {
                        throw ValidationException::withMessages(['cash_received' => 'Cash received must cover the sale total.']);
                    }
                    $sale->update(['details' => [
                        ...$sale->details, 'cash_received' => $received, 'change_due' => $received - $due,
                    ]]);
                }
                if ($hold) {
                    $hold->status = 'completed';
                    $hold->open_table = null;
                    $hold->details = Arr::except($hold->details, 'payment_lock');
                    $hold->save();
                }

                if ($quote) {
                    $quote->update(['status' => 'converted']);
                }
                $cash = $sale->details['cash_received'] ?? 0;
                $till->post($shift, 'cash-sale', $cash - ($sale->details['change_due'] ?? 0), $sale->reference);

                return $sale;
            }, 5);
        } catch (SalesApprovalRequired $exception) {
            return $approvals->pending($exception);
        } catch (UniqueConstraintViolationException $exception) {
            $sale = $this->saleByToken($request, $token);
            if (! $sale) {
                throw $exception;
            }
        }

        return $this->completed($sale);
    }

    public function quote(Request $request, StockLedger $stock): JsonResponse
    {
        $data = $request->validate([
            ...$this->orderRules($request, quotation: true),
            'table' => 'exclude',
            'token' => 'required|uuid',
            'expected_total' => 'required|integer|min:0|max:9007199254740991',
        ]);
        $quotes = PosRecord::where('kind', 'quotations')->where('user_id', $request->user()->id);
        $find = fn () => (clone $quotes)->where('submission_token', $data['token'])->first();
        try {
            $quote = $find() ?? DB::transaction(function () use ($request, $data, $stock): PosRecord {
                $quote = PosRecord::create([
                    'kind' => 'quotations', 'status' => 'issued', 'user_id' => $request->user()->id,
                    'title' => 'Quotation', 'reference' => (string) Str::ulid(),
                    'submission_token' => $data['token'], 'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                    'customer_id' => $data['customer_id'] ?? null,
                    'location_id' => StoreSettings::registerLocation(
                        StoreSettings::get('store-config'), $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE),
                    )?->id,
                    'details' => [
                        'notes' => $data['notes'] ?? null, 'mode' => $data['mode'], 'lines' => $data['lines'],
                        'expires_on' => now(config('inventory.timezone'))->addDays(30)->toDateString(),
                    ],
                ]);
                $stock->post($quote, $data['lines'], null);
                if ($quote->amount !== (int) $data['expected_total']) {
                    throw ValidationException::withMessages(['expected_total' => 'Prices changed. Refresh prices and review the quotation.']);
                }
                return $quote;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            $quote = $find() ?? throw $exception;
        }

        return response()->json(['url' => route('register.quotation', $quote)]);
    }

    public function quotation(Request $request, int $record): View
    {
        $quote = PosRecord::where('kind', 'quotations')->where('user_id', $request->user()->id)
            ->with(['customer', 'lines'])->findOrFail($record);

        return view('register.quotation', compact('quote'));
    }

    public function transaction(Request $request, int $record): View|JsonResponse
    {
        $sale = PosRecord::where('user_id', $request->user()->id)
            ->where(fn ($query) => $query->where(fn ($sales) => $sales->where('kind', 'sales')->where('status', 'completed'))
                ->orWhere(fn ($returns) => $returns->where('kind', 'customer-return')->where('status', 'posted')))
            ->with(['customer', 'lines', 'related'])->findOrFail($record);

        $view = view($sale->kind === 'sales' ? 'register.transaction' : 'register.return-transaction', compact('sale'));

        return $request->expectsJson()
            ? response()->json(['html' => $view->fragment('transaction')])->header('Cache-Control', 'private, no-store')
            : $view;
    }

    public function returnReceipt(Request $request, int $record): View|JsonResponse
    {
        $return = PosRecord::where('kind', 'customer-return')->where('status', 'posted')
            ->where('user_id', $request->user()->id)->with(['customer', 'related', 'lines', 'location'])->findOrFail($record);
        $autoPrint = $request->boolean('print') && ! $request->expectsJson();
        if ($autoPrint) {
            ReceiptPrint::issue($return, $request->user());
        }
        $printAction = ReceiptPrint::allowedAction($return, $request->user());
        $view = view('register.return-receipt', [
            'autoPrint' => $autoPrint, 'printAction' => $printAction,
            'return' => $return, 'template' => StoreSettings::get('receipt-template'),
            'store' => StoreSettings::get('store-config'),
        ]);

        return $request->expectsJson()
            ? response()->json(['html' => $view->fragment('receipt'), 'print_action' => $printAction])->header('Cache-Control', 'private, no-store')
            : $view;
    }

    public function receipt(Request $request, int $record): View|JsonResponse
    {
        $sale = PosRecord::where('kind', 'sales')->where('user_id', $request->user()->id)
            ->with(['customer', 'location', 'lines'])->findOrFail($record);
        $kitchen = $request->boolean('kitchen') && ($sale->details['mode'] ?? null) === 'cafe';

        $returns = $kitchen ? collect() : PosRecord::where('kind', 'customer-return')->where('status', 'posted')
            ->where('related_id', $sale->id)->latest('id')->get();

        $autoPrint = ! $kitchen && $request->boolean('print') && ! $request->expectsJson();
        if ($autoPrint) {
            ReceiptPrint::issue($sale, $request->user());
        }
        $printAction = $kitchen ? null : ReceiptPrint::allowedAction($sale, $request->user());
        $view = view('register-receipt', [
            'autoPrint' => $autoPrint, 'printAction' => $printAction, 'controlledPrint' => ! $kitchen,
            'sale' => $sale, 'kitchen' => $kitchen, 'returns' => $returns, 'template' => StoreSettings::get('receipt-template'),
            'store' => StoreSettings::get('store-config'),
        ]);

        return $request->expectsJson()
            ? response()->json(['html' => $view->fragment('receipt'), 'print_action' => $printAction])->header('Cache-Control', 'private, no-store')
            : $view;
    }

    public function kitchenTicket(Request $request, int $record): View
    {
        return $this->heldOrderPrint($request, $record, customerSlip: false);
    }

    public function customerSlip(Request $request, int $record): View
    {
        return $this->heldOrderPrint($request, $record, customerSlip: true);
    }

    public function currentOrderSummary(Request $request, int $record): Response
    {
        $hold = $this->holds($request)->findOrFail($record);
        abort_unless($hold->details['mode'] === 'cafe', 404);
        $print = $this->heldPrintSnapshot($hold->details, $hold->title, null, 'Current order summary');

        return response()->view('register.kitchen-ticket', [
            'hold' => $hold, 'lines' => $print['lines'], 'template' => StoreSettings::get('receipt-template'),
            'customerSlip' => false, 'print' => $print, 'cancellation' => false, 'customerSlipUrl' => null, 'currentSummary' => true,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function heldOrderPrint(Request $request, int $record, bool $customerSlip): View
    {
        $selected = $request->query('print');
        $hold = $this->holds($request)->find($record);
        if (! $hold) {
            abort_if($customerSlip || $selected === null, 404);
            $hold = $this->cancelledOrders()->where(function (Builder $orders) use ($request): void {
                $orders->where('details->timing', 'before-leaving')
                    ->orWhere('details->cancelled_by', $request->user()->id);
            })->findOrFail($record);
            abort_unless($selected === (string) ($hold->details['cancellation_print'] ?? ''), 404);
        }
        abort_unless($hold->details['mode'] === 'cafe', 404);
        $history = $hold->details['print_history'] ?? [];
        if ($selected !== null) {
            abort_unless(is_string($selected) && ctype_digit($selected) && isset($history[(int) $selected - 1]), 404);
            $number = (int) $selected;
        } else {
            abort_if($this->heldPrintAdditions($hold) === [], 404);
            $number = count($history) ?: null;
        }
        $print = $number !== null
            ? $history[$number - 1]
            : $this->heldPrintSnapshot($hold->details, $hold->title, $this->heldPrintAdditions($hold), 'Latest available print');
        $cancellation = $print['cancellation'] ?? false;
        abort_if($customerSlip && $cancellation, 404);

        return view('register.kitchen-ticket', [
            'hold' => $hold, 'lines' => collect($print['lines']), 'template' => StoreSettings::get('receipt-template'),
            'customerSlip' => $customerSlip, 'print' => $print, 'cancellation' => $cancellation,
            'customerSlipUrl' => $cancellation ? null : route('register.customer-slip', ['record' => $hold, 'print' => $number]),
        ]);
    }

    private function recordHeldPrint(PosRecord $hold, array $details, string $title, string $token): array
    {
        if (($hold->details['mode'] ?? null) !== 'cafe') {
            $details['print_history'] = [$this->heldPrintSnapshot($details, $title, null, 'Original order')];
            $details['order_print_token'] = $token;

            return $details;
        }

        $history = $hold->details['print_history'] ?? [];
        $previous = $this->kitchenQuantities($hold->details['lines']);
        $current = $this->kitchenQuantities($details['lines']);
        $previousAdditions = $this->heldPrintAdditions($hold);
        if ($history === [] && $previousAdditions !== []) {
            $history[] = $this->heldPrintSnapshot($hold->details, $hold->title, $previousAdditions, 'Previous saved print');
        }
        $details['print_additions'] = $previousAdditions;
        $details['order_print_token'] = $hold->details['order_print_token'] ?? null;
        $details['cancellation_print'] = $hold->details['cancellation_print'] ?? null;
        $details['cancellation_token'] = $hold->details['cancellation_token'] ?? null;
        if ($previous != $current) {
            $removed = collect($previous)->map(fn (int $quantity, string $key): int => $quantity - ($current[$key] ?? 0))
                ->filter(fn (int $quantity): bool => $quantity > 0)->all();
            $details['cancellation_print'] = null;
            $details['cancellation_token'] = null;
            if ($removed !== []) {
                $number = count(array_filter($history, fn (array $print): bool => $print['cancellation'] ?? false)) + 1;
                $history[] = $this->heldCancellationSnapshot($hold->details, $title, $removed, 'Cancellation #'.$number);
                $details['cancellation_print'] = count($history);
                $details['cancellation_token'] = $token;
            }
            $additions = collect($current)->map(fn (int $quantity, string $key): int => $quantity - ($previous[$key] ?? 0))
                ->filter(fn (int $quantity): bool => $quantity > 0)->all();
            $details['print_additions'] = $additions;
            $details['order_print_token'] = null;
            if ($additions !== []) {
                $number = count(array_column($history, 'addition_number')) + 1;
                $history[] = [
                    ...$this->heldPrintSnapshot($details, $title, $additions, 'Addition #'.$number),
                    'addition_number' => $number,
                ];
                $details['order_print_token'] = $token;
            }
        }
        $details['print_history'] = $history;

        return $details;
    }

    private function heldCancellationSnapshot(array $details, string $title, ?array $removed, string $label): array
    {
        $details['notes'] = null;

        return [...$this->heldPrintSnapshot($details, $title, $removed, $label), 'cancellation' => true];
    }

    private function heldPrintSnapshot(array $details, string $title, ?array $additions, string $label): array
    {
        $products = InventoryRecord::whereIn('kind', ['items', 'item-kits'])
            ->whereIn('id', array_column($details['lines'], 'item'))
            ->with(['targets' => fn ($query) => $query->where('inventory_links.role', 'modifiers')])
            ->get()->keyBy('id');
        $lines = collect($details['lines'])->map(function (array $line) use ($products, &$additions): array {
            $product = $products->get($line['item']);
            $quantity = (int) $line['quantity'];
            if ($additions !== null) {
                $key = $this->kitchenLineKey($line);
                $quantity = min($quantity, $additions[$key] ?? 0);
                $additions[$key] = ($additions[$key] ?? 0) - $quantity;
            }

            return [
                'name' => $product?->name ?? 'Unavailable item #'.$line['item'],
                'quantity' => $quantity,
                'modifiers' => $product?->targets->whereIn('id', $line['modifiers'] ?? [])->pluck('name')->all() ?? [],
            ];
        })->where('quantity', '>', 0)->values()->all();

        return ['label' => $label, 'title' => $title, 'notes' => $details['notes'] ?? null, 'lines' => $lines];
    }

    private function kitchenQuantities(array $lines): array
    {
        $quantities = [];
        foreach ($lines as $line) {
            $key = $this->kitchenLineKey($line);
            $quantities[$key] = ($quantities[$key] ?? 0) + (int) $line['quantity'];
        }

        return $quantities;
    }

    private function kitchenLineKey(array $line): string
    {
        $modifiers = $line['modifiers'] ?? [];
        sort($modifiers, SORT_NUMERIC);

        return $line['item'].':'.implode(',', $modifiers);
    }

    private function orderRules(Request $request, bool $quotation = false): array
    {
        $store = StoreSettings::get('store-config');
        $policy = $store['cafe_payment_timing'] ?? 'cashier-choice';
        $fixedTiming = ! $quotation && ! $request->filled('hold_id') && $policy !== 'cashier-choice';
        $optionalTable = ($store['cafe_optional_order_table'] ?? false)
            && $request->input('timing', 'when-ordering') === 'when-ordering';

        return [
            'mode' => 'required|in:retail,cafe',
            'service' => 'exclude_unless:mode,cafe|required|in:dine-in,takeaway',
            'timing' => ['exclude_unless:mode,cafe', ...($fixedTiming ? [] : ['sometimes']), 'required',
                Rule::in($fixedTiming ? [$policy] : ['when-ordering', 'before-leaving'])],
            'table' => ['exclude_unless:mode,cafe', 'exclude_unless:service,dine-in', Rule::requiredIf(! $optionalTable),
                'nullable', 'string', 'max:32', Rule::in(StoreSettings::cafeTables($store['cafe_tables']))],
            'guests' => 'exclude_unless:timing,before-leaving|exclude_unless:service,dine-in|nullable|integer|min:1|max:99',
            'new_group' => 'sometimes|boolean',
            'order_name' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:1000',
            'receipt_note' => 'sometimes|boolean',
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'hold_id' => 'nullable|integer|min:1',
            'quotation_id' => 'nullable|integer|min:1',
            'lines' => 'required|array|min:1|max:50',
            'lines.*' => 'required|array:item,quantity,modifiers,discount,discount_amount',
            'lines.*.item' => ['required', 'integer', Rule::exists('inventory_records', 'id')->whereIn('kind', ['items', 'item-kits'])],
            'lines.*.discount' => 'sometimes|numeric|decimal:0,2|min:0|max:100',
            'lines.*.discount_amount' => 'sometimes|nullable|integer|min:0|max:999999999',
            'lines.*.quantity' => 'required|integer|min:1|max:99999',
            'lines.*.modifiers' => ['sometimes', 'bail', 'array', 'list', 'max:12', function (string $attribute, array $ids, \Closure $fail): void {
                // Modifier IDs may repeat across different products.
                if (count(array_unique(array_filter($ids, 'is_scalar'), SORT_STRING)) !== count($ids)) {
                    $fail('Each modifier can only be selected once per product.');
                }
            }],
            'lines.*.modifiers.*' => 'required|integer|min:1',
        ];
    }

    private function servingQueueFor(?PosRecord $hold, bool $enabled, string $date): ?array
    {
        if (array_key_exists('serving_queue', $hold?->details ?? [])) {
            return $hold->details['serving_queue'];
        }
        if (! $enabled) {
            return null;
        }

        $key = 'serving-queue-'.$date;
        DB::table('pos_settings')->insertOrIgnore(['key' => $key, 'value' => '0']);
        $counter = DB::table('pos_settings')->where('key', $key);
        $number = (int) (clone $counter)->lockForUpdate()->value('value') + 1;
        $counter->update(['value' => (string) $number]);

        return ['number' => $number, 'date' => $date];
    }

    private function orderDetails(array $data): array
    {
        return [
            'mode' => $data['mode'], 'timing' => $data['timing'] ?? 'when-ordering', 'service' => $data['service'] ?? null, 'table' => $data['table'] ?? null,
            'table_group' => $data['table_group'] ?? null, 'guests' => $data['guests'] ?? null,
            'order_name' => $data['order_name'] ?? null,
            'notes' => $data['notes'] ?? null, 'receipt_note' => (bool) ($data['receipt_note'] ?? false),
        ];
    }

    private function orderTitle(array $data, string $fallback): string
    {
        if ($data['mode'] === 'cafe') {
            return isset($data['table']) ? 'Table '.$data['table'].($data['table_group'] ?? '')
                : ($data['service'] === 'dine-in' ? 'Dine-in order' : 'Takeaway order');
        }

        return $fallback;
    }

    private function assignSharedSeats(PosRecord $order, array $data, int $capacity): array
    {
        $others = PosRecord::where('kind', 'register-hold')->where('status', 'open')
            ->where('details->table', $data['table'])
            ->when($order->exists, fn (Builder $query) => $query->whereKeyNot($order->id))
            ->lockForUpdate()->get();
        $group = $order->details['table_group'] ?? null;
        if ($group === null && $others->isNotEmpty() && ! ($data['new_group'] ?? false)) {
            throw ValidationException::withMessages(['table' => 'Open an existing order or choose New group order for a separate bill.']);
        }

        $guests = $data['guests'] ?? $order->details['guests'] ?? null;
        $free = $capacity - $others->sum(fn (PosRecord $other) => $other->details['guests'] ?? $capacity);
        if ($guests === null || $guests > $free) {
            throw ValidationException::withMessages(['guests' => $free > 0
                ? "Enter a guest count from 1 to {$free} for this group."
                : 'This table has no seats available.']);
        }

        if ($group === null) {
            $used = $others->map(fn (PosRecord $other) => $other->details['table_group'] ?? null)->all();
            for ($index = 0; $index < $capacity; $index++) {
                $candidate = ($index < 26 ? '' : chr(64 + intdiv($index, 26))).chr(65 + $index % 26);
                if (! in_array($candidate, $used, true)) {
                    $group = $candidate;
                    break;
                }
            }
        }

        return [...$data, 'guests' => (int) $guests, 'table_group' => $group];
    }

    private function holds(Request $request): Builder
    {
        return PosRecord::where('kind', 'register-hold')->where(function (Builder $orders) use ($request): void {
            $orders->where('status', 'open')->orWhere(function (Builder $held) use ($request): void {
                $held->where('status', 'held')->where('user_id', $request->user()->id);
            });
        });
    }

    private function checkSavedOrder(PosRecord $record, array $data, bool $open, string $timingPolicy): void
    {
        if ($record->status === 'open' && (! $open
            || ($record->details['table'] ?? null) !== ($data['table'] ?? null)
            || ($record->details['service'] ?? null) !== ($data['service'] ?? null))) {
            throw ValidationException::withMessages(['table' => 'An open order must keep its payment timing, service type and table.']);
        }
        if ($timingPolicy !== 'cashier-choice' && ($record->details['mode'] ?? null) === 'cafe'
            && $data['mode'] === 'cafe' && ($record->details['timing'] ?? 'when-ordering') !== ($data['timing'] ?? 'when-ordering')) {
            throw ValidationException::withMessages(['timing' => 'This saved order must keep its original payment timing.']);
        }
    }

    private function heldPrintAdditions(PosRecord $hold): ?array
    {
        if (array_key_exists('print_additions', $hold->details)) {
            return $hold->details['print_additions'];
        }

        return ($hold->details['kitchen_additions'] ?? []) ?: null;
    }

    private function heldPrintLinks(PosRecord $hold, ?int $number = null): array
    {
        $printable = $hold->details['mode'] === 'cafe' && ($number !== null || $this->heldPrintAdditions($hold) !== []);
        $history = $hold->details['print_history'] ?? [];
        $params = ['record' => $hold, 'print' => $number ?? (count($history) ?: null)];
        $cancellation = $number !== null && ($history[$number - 1]['cancellation'] ?? false);

        return [
            'kitchen' => $printable ? route('register.kitchen', $params) : null,
            'customer_slip' => $printable && ! $cancellation ? route('register.customer-slip', $params) : null,
        ];
    }

    private function heldCancellationLink(PosRecord $hold): ?string
    {
        $number = $hold->details['cancellation_print'] ?? null;

        return $number === null ? null : route('register.kitchen', ['record' => $hold, 'print' => $number]);
    }

    private function heldPrintHistory(PosRecord $hold): array
    {
        if ($hold->details['mode'] !== 'cafe') {
            return [];
        }
        $history = $hold->details['print_history'] ?? [];
        if ($history === []) {
            return $this->heldPrintAdditions($hold) === []
                ? []
                : [['label' => 'Latest available print', ...$this->heldPrintLinks($hold)]];
        }

        return array_map(fn (array $print, int $index): array => [
            'label' => $print['label'], 'cancellation' => $print['cancellation'] ?? false,
            ...$this->heldPrintLinks($hold, $index + 1),
        ], $history, array_keys($history));
    }

    private function saleByToken(Request $request, string $token): ?PosRecord
    {
        $sale = PosRecord::where('kind', 'sales')->where('submission_token', $token)->first();
        abort_if($sale && $sale->user_id !== $request->user()->id, 404);

        return $sale;
    }

    private function completed(PosRecord $sale): JsonResponse
    {
        $needsKitchenTicket = ($sale->details['mode'] ?? null) === 'cafe'
            && ($sale->details['timing'] ?? 'when-ordering') === 'when-ordering';

        return response()->json([
            'receipt' => route('register.receipt', $sale),
            'receipt_number' => $sale->receiptNumber(),
            'delivery' => route('register.receipts.delivery', $sale),
            'kitchen' => $needsKitchenTicket ? route('register.receipt', [$sale, 'kitchen' => 1]) : null,
            'total' => $sale->amount, 'change' => $sale->details['change_due'] ?? null,
        ]);
    }
}
