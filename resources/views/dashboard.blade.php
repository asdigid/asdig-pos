<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ $preview ? '' : csrf_token() }}">
    <title>Register · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
@php
    $registerUser = auth()->user();
    $shiftActions = array_filter(
        ['open' => 'open-shift', 'close' => 'close-shift', 'cash-in' => 'cash-in', 'cash-out' => 'cash-out'],
        fn ($permission) => $registerUser->hasModulePermission('register-shifts', $permission),
    );
    $canSell = $registerUser->hasModulePermission('register', 'complete-sale');
    $backOffice = $registerUser->is_admin ? 'admin.dashboard' : $registerUser->firstBackOfficeModule();
    $splitLayout = $store['register_layout'] === 'split';
    $catalogDisabled = $store['register_catalog_display'] === 'hidden';
    $catalogDisplay = $splitLayout && ! $catalogDisabled ? 'inline' : $store['register_catalog_display'];
@endphp
<body class="register-page" data-pos-theme="{{ $store['register_theme'] }}" data-pos-appearance="{{ $store['register_appearance'] }}">
    <div class="register-shell" data-register
         @unless ($canSell) data-register-sales-readonly @endunless
         @unless ($registerUser->hasModulePermission('register', 'discount')) data-register-no-discount @endunless
         @unless ($store['allow_new_held_orders']) data-register-no-new-held-orders @endunless
         @unless ($registerUser->hasModulePermission('register', 'hold-order')) data-register-no-hold @endunless
         @unless ($registerUser->hasModulePermission('register', 'edit-held-order')) data-register-no-held-edit @endunless
         @unless ($registerUser->hasModulePermission('register', 'discard-held-order')) data-register-no-held-discard @endunless
         @unless ($registerUser->hasModulePermission('register', 'quotation')) data-register-no-quotation @endunless
         @if ($preview) data-register-preview @endif
         data-history="{{ route('register.history') }}" data-quotation-cart="{{ route('register.quotation.cart', 0) }}"
         data-shift="{{ route('register.shift') }}" data-shift-actions="{{ implode(',', array_keys($shiftActions)) }}"
         data-products="{{ route('register.products') }}" data-customers="{{ route('register.customers') }}"
         data-holds="{{ route('register.held') }}" data-checkout="{{ route('register.checkout') }}"
         data-quote="{{ route('register.quote') }}"
         data-mode-setting="{{ $store['register_mode'] }}" data-view-setting="{{ $store['register_product_view'] }}"
         data-retail-layout="{{ $store['register_retail_layout'] }}" data-cafe-layout="{{ $store['register_cafe_layout'] }}"
         data-tax-inclusive="{{ $store['tax_price_mode'] === 'inclusive' ? 'true' : 'false' }}"
         data-category-setting="{{ $store['register_categories'] }}"
         data-dine-in-timing="{{ $store['cafe_dine_in_timing'] }}" data-takeaway-timing="{{ $store['cafe_takeaway_timing'] }}"
         data-cafe-payment-timing="{{ $store['cafe_payment_timing'] ?? 'cashier-choice' }}"
         data-optional-order-table="{{ ($store['cafe_optional_order_table'] ?? false) ? 'true' : 'false' }}"
         data-approval-discount-at="{{ (int) $store['approval_discount_at'] }}"
         data-point-value="{{ \App\Operations\CustomerAccount::POINT_VALUE }}"
         data-payment-reference-required="{{ (int) $store['payment_reference_required'] }}"
         data-default-payment="{{ $store['default_payment'] }}" data-user="{{ auth()->id() }}"
         data-active-outlet="{{ $activeOutlet?->id }}">
        <header class="register-header">
            <div>
                <div class="register-store">{{ $store['store_name'] }}</div>
                <div class="register-inline">
                    <h1>Register</h1>
                    <span class="register-store">
                        {{ $activeOutlet?->title ?? 'No outlet assigned' }}@if (filled($activeOutlet?->details['abbreviation'] ?? null)) ({{ $activeOutlet->details['abbreviation'] }})@endif
                    </span>
                </div>
            </div>
            <span class="register-mode-label" data-register-mode-label>{{ $store['register_mode'] === 'cafe' ? 'Café' : 'Retail' }}</span>
            <div class="register-account">
                <span>{{ auth()->user()->name }}</span>
                @if ($backOffice)
                    <a href="{{ route($backOffice) }}">{{ $registerUser->is_admin ? 'Admin' : 'Back office' }}</a>
                @endif
                    <details class="register-options">
                        <summary class="register-secondary">Options</summary>
                        <div class="register-options-panel">
                            @can('administer-pos')
                                <form class="register-option-row register-outlet-option" method="post" action="{{ route('register.outlet') }}">
                                    @csrf
                                    <label for="register-outlet">Outlet for this register</label>
                                    <select id="register-outlet" name="location_id">
                                        <option value="">Use store default</option>
                                        @foreach ($registerOutlets as $outlet)
                                            <option value="{{ $outlet->id }}" @selected((string) $outlet->id === $assignedOutletId)>
                                                {{ $outlet->title }}@if (filled($outlet->details['abbreviation'] ?? null)) ({{ $outlet->details['abbreviation'] }})@endif
                                            </option>
                                        @endforeach
                                    </select>
                                    <button class="register-secondary" type="submit">Apply outlet</button>
                                </form>
                            @endcan
                            <div class="register-option-row">
                                <label for="register-layout-choice">Layout</label>
                                <select id="register-layout-choice">
                                    <option value="">Use store default</option>
                                    <option value="1">Layout 1</option>
                                    <option value="2">Layout 2</option>
                                </select>
                            </div>
                            @if ($store['register_mode'] === 'both')
                                <div class="register-option-row">
                                    <span>Mode</span>
                                    <div class="register-segment" role="group" aria-label="Register mode">
                                        <button type="button" data-register-mode="retail" aria-pressed="true">Retail</button>
                                        <button type="button" data-register-mode="cafe" aria-pressed="false">Café</button>
                                    </div>
                                </div>
                            @endif
                            @if ($store['register_product_view'] === 'choice')
                                <div class="register-option-row" data-layout-view-option>
                                    <span>Product view</span>
                                    <div class="register-segment" role="group" aria-label="Product view">
                                        <button type="button" data-register-view="list" aria-pressed="true">List</button>
                                        <button type="button" data-register-view="grid" aria-pressed="false">Grid</button>
                                    </div>
                                </div>
                            @endif
                            @if (! $catalogDisabled && $store['register_categories'] !== 'hide')
                                <div class="register-option-row">
                                    <label for="register-category-position">Category position</label>
                                    <select id="register-category-position">
                                        <option value="">Use store default</option>
                                        <option value="above">Above</option>
                                        <option value="left">Left</option>
                                    </select>
                                </div>
                            @endif
                            @if (! $catalogDisabled && $store['register_categories'] === 'choice')
                                <div class="register-option-row">
                                    <span>Categories</span>
                                    <button type="button" class="register-secondary" data-register-category-toggle
                                        aria-controls="register-categories" aria-pressed="true">Hide categories</button>
                                </div>
                            @endif
                        </div>
                    </details>
                <button type="button" class="register-secondary" data-register-fullscreen hidden>Full screen</button>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="register-secondary">Sign out</button>
                </form>
            </div>
            <details class="register-mobile-only register-mobile-menu" data-register-mobile-menu>
                <summary>Menu</summary>
                <div class="register-mobile-menu-panel" data-register-mobile-menu-panel></div>
            </details>
        </header>

        <main>
            <noscript><p>This register requires JavaScript to search products and complete checkout.</p></noscript>
            <p class="register-status" data-register-status role="status" hidden></p>
            <dialog class="register-confirm-dialog register-sale-complete" data-register-success aria-labelledby="register-sale-complete-title">
                <div class="register-card-heading"><h2 id="register-sale-complete-title">Sale complete</h2></div>
                <p class="register-store">Receipt number <span data-register-completed-receipt></span></p>
                <dl class="register-confirm-amounts">
                    <div class="register-confirm-total"><dt>Sale total</dt><dd data-register-completed-total></dd></div>
                    <div class="register-confirm-change" data-register-completed-change-row hidden><dt>Change to give</dt><dd data-register-completed-change></dd></div>
                </dl>
                <div class="register-sale-complete-actions">
                <a class="register-print-receipt" data-register-print-receipt @unless ($registerUser->hasModulePermission('register', 'print-receipt')) hidden @endunless target="_blank" rel="noopener"><x-receipt-icon name="print" /> Print receipt</a>
                @if ($store['receipt_email'] || $store['receipt_whatsapp'] || $store['receipt_telegram'])
                    <button type="button" class="register-secondary" data-register-send-receipt>Send receipt</button>
                @endif
                    <a data-register-receipt @unless ($registerUser->hasModulePermission('register', 'receipt')) hidden @endunless target="_blank" rel="noopener">Open receipt</a>
                    <a data-register-kitchen target="_blank" rel="noopener" hidden>Kitchen ticket</a>
                </div>
                <form method="dialog">
                    <button type="submit" class="register-secondary">New sale</button>
                </form>
            </dialog>

            <div class="register-workspace" data-register-layout="order" @if ($splitLayout) data-register-split-layout @endif>
                <section class="register-card register-catalog" aria-labelledby="register-products-title">
                    <div class="register-card-heading">
                        <h2 id="register-products-title">Products</h2>
                        <div class="register-inline" data-register-product-actions>
                            <button class="register-secondary" type="button" data-register-history @unless ($registerUser->hasModulePermission('register', 'history')) hidden @endunless>Recent transactions</button>
                            <button class="register-secondary" type="button" data-register-shift @unless ($registerUser->hasModulePermission('register-shifts', 'view')) hidden @endunless>Cashier shift</button>
                            <button class="register-secondary" type="button" data-register-quote disabled @unless ($registerUser->hasModulePermission('register', 'quotation')) hidden @endunless>Save quotation</button>
                            <a data-register-quotation-link target="_blank" rel="noopener" hidden>Open quotation</a>
                            @can('manage-register-stock')
                                <button type="button" class="register-secondary" data-register-stock>Stock transactions</button>
                            @endcan
                            @unless ($preview)
                                @if ($registerUser->hasModulePermission('stock-counts', 'view'))
                                    <a class="register-secondary" href="{{ route('register.stock-counts', ['location' => $activeOutlet?->id]) }}">Stock counts</a>
                                @endif
                                @if ($registerUser->hasModulePermission('stock-transfers', 'view'))
                                    <a class="register-secondary" href="{{ route('register.stock-transfers') }}">Stock transfers</a>
                                @endif
                            @endunless
                        </div>
                    </div>
                    <div class="register-catalog-search-area" data-catalog-display="{{ $catalogDisplay }}" data-default-catalog-display="{{ $store['register_catalog_display'] }}">
                        <form class="register-search" data-register-search>
                            <label for="register-product-search">Scan barcode or search by name</label>
                            <div class="register-inline register-item-search-row">
                                <div class="register-item-search-field">
                                @can('administer-pos')
                                    <button type="button" class="register-new-item" data-register-new-item aria-label="Add inventory item" title="Add inventory item">
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="m14 6 4 4M4 20l4.5-1L20 7.5 16.5 4 5 15.5z"/>
                                        </svg>
                                    </button>
                                @endcan
                                <input id="register-product-search" type="search" maxlength="96" aria-controls="register-catalog-results" placeholder="Item name or SKU" autocomplete="off" autofocus>
                                </div>
                                <select class="register-transaction-mode" data-register-transaction-mode aria-label="Transaction mode">
                                    <option value="sale">Sale</option>
                                    @if ($registerUser->hasModulePermission('register-returns', 'add'))<option value="return">Return</option>@endif
                                </select>
                                <button type="button" class="register-secondary" data-register-catalog-toggle
                                    @if ($catalogDisabled) hidden @endif
                                    aria-controls="register-catalog-results" aria-expanded="{{ $catalogDisplay === 'inline' ? 'true' : 'false' }}">{{ $catalogDisplay === 'inline' ? 'Hide catalog' : 'Show catalog' }}</button>
                            </div>
                        </form>
                        <div class="register-catalog-browser" id="register-catalog-results" data-category-position="{{ $store['register_category_position'] }}" @if ($catalogDisplay !== 'inline') hidden @endif>
                            <nav class="register-categories" id="register-categories" aria-label="Product categories" @if ($catalogDisabled || $store['register_categories'] === 'hide') hidden @endif>
                                <button type="button" data-register-category="" aria-pressed="true">All products</button>
                                @foreach ($categories as $category)
                                    <button type="button" data-register-category="{{ $category->id }}"
                                        data-retail="{{ (int) $category->has_retail }}"
                                        data-cafe="{{ (int) $category->has_cafe }}"
                                        aria-pressed="false">{{ $categoryPaths->get($category->id, $category->name) }}</button>
                                @endforeach
                            </nav>
                            <div class="register-product-panel" tabindex="0" aria-label="Products">
                                <p class="register-search-status" data-register-product-status role="status"></p>
                                <div class="register-products" data-register-products></div>
                            </div>
                        </div>
                    </div>
                    <div class="register-mobile-only" data-register-mobile-cart>
                        <div class="register-card-heading">
                            <h2>Ordered items</h2>
                            <div class="register-inline">
                                <button type="button" class="register-secondary" data-register-mobile-held>Open / held orders</button>
                                <button type="button" class="register-secondary" data-register-mobile-hold disabled>Hold</button>
                            </div>
                        </div>
                    </div>
                    <h2 class="register-order-table-title">Ordered items</h2>
                    @include('register.order-body')
                    @include('register.cart-actions')
                    <div data-register-return-workspace hidden></div>
                    <div class="register-cart-actions register-return-cart-actions" data-register-return-actions hidden>
                        <button class="register-text register-destructive" type="button" form="register-stock-form" data-register-cancel-return>Cancel return</button>
                    </div>
                </section>

                <section class="register-card register-order" aria-labelledby="register-order-title">
                    <div class="register-card-heading">
                        <button type="button" class="register-secondary register-mobile-only" data-register-mobile-back>← Back to cart</button>
                        <h2 id="register-order-title">Order summary</h2>
                        <div class="register-inline">
                            <button class="register-secondary" type="button" data-register-held>Open / held orders</button>
                            <button class="register-secondary" type="button" data-register-resumed-reprint aria-label="Reprint saved order" title="Reprint saved order" aria-haspopup="dialog" hidden><x-receipt-icon name="print" /></button>
                            <button class="register-secondary" type="button" data-register-hold disabled>Hold</button>
                        </div>
                    </div>

                    <dialog class="register-confirm-dialog" data-register-return-confirm aria-labelledby="register-return-confirm-title">
                        <div class="register-card-heading"><h2 id="register-return-confirm-title">Confirm return</h2></div>
                        <ul data-register-return-confirm-items></ul>
                        <p data-register-return-confirm-total></p>
                        <p role="status" data-register-return-confirm-error hidden></p>
                        <div class="register-inline">
                            <button type="button" class="register-secondary" data-register-return-confirm-back autofocus>Return to edit</button>
                            <button type="button" data-register-return-confirm-post>Confirm return</button>
                        </div>
                    </dialog>
                    <div data-register-return-sidebar hidden></div>
                    <div class="register-order-footer">
                        <div class="register-checkout-content">
                        <button type="button" class="register-secondary" data-register-back-to-order hidden>← Back to order</button>
                        <p class="register-payment-order" role="status" data-register-tab-payment-status hidden></p>
                        <p class="register-payment-order" data-register-payment-order hidden></p>
                        <div class="register-checkout-selectors">
                        <div class="register-customer">
                            <label for="register-customer-search">Customer</label>
                            <div class="register-inline" data-register-customer-picker>
                                <input id="register-customer-search" type="search" maxlength="100" placeholder="Walk-in · search by name or phone" autocomplete="off">
                                <button type="button" class="register-secondary" data-register-remove-customer aria-label="Clear customer" title="Clear customer" disabled>×</button>
                                <button type="button" class="register-secondary" data-register-new-customer aria-label="Add new customer" title="Add new customer">+</button>
                            </div>
                            <ul class="register-customer-results" data-register-customer-results></ul>
                        </div>

                            <label class="register-timing-field" for="register-timing" hidden>Payment timing
                                <select id="register-timing">
                                    <option value="when-ordering">Pay when ordering</option>
                                    <option value="before-leaving">Pay before leaving</option>
                                </select>
                            </label>
                        </div>
                        @include('register.cafe-fields')
                        <div data-register-layout-cart hidden><h3>Ordered items</h3></div>
                        <button type="button" class="register-mobile-only register-secondary" data-register-mobile-breakdown aria-controls="register-order-breakdown" aria-expanded="false">Order breakdown</button>
                        <div id="register-order-breakdown">
                        <div class="register-change"><span>Items</span><strong data-register-item-count>0</strong></div>
                        <div class="register-discounts" data-register-discounts hidden>
                            <div class="register-change"><span>Subtotal</span><strong data-register-subtotal></strong></div>
                            <div class="register-change"><span>Price rule discount</span><strong data-register-discount></strong></div>
                            <div class="register-change" data-register-manual-discount-row hidden><span>Manual discount</span><strong data-register-manual-discount></strong></div>
                        </div>
                        <div class="register-change" data-register-tax-row hidden>
                            <span>{{ $store['tax_price_mode'] === 'inclusive' ? 'Tax included' : 'Tax' }}</span>
                            <strong data-register-tax-total>Rp 0</strong>
                        </div>
                        </div>
                        <fieldset class="register-customer-account" data-register-customer-account hidden>
                            <legend>Loyalty and store credit</legend>
                            <label><input type="checkbox" data-register-redeem-points> Redeem points <span data-register-points-balance></span></label>
                            <label><input type="checkbox" data-register-use-credit> Use store credit <span data-register-credit-balance></span></label>
                            <small data-register-account-applied role="status" hidden></small>
                        </fieldset>
                        <div class="register-total"><span>Total due</span><strong data-register-total>Rp 0</strong></div>
                        <div class="register-kitchen-payment-note">
                            <p>Save the order to create a kitchen ticket. Resume it from Open / held orders when the customer is ready to pay.</p>
                            <button type="button" class="register-secondary" data-register-review-send-kitchen>Save order for kitchen</button>
                        </div>
                        <div class="register-payment-method">
                            <label for="register-payment-method">Payment method</label>
                            <select id="register-payment-method">
                                <option value="cash">Cash</option>
                                @if (\App\Operations\StoreSettings::paymentEnabled($store, 'card'))
                                    <option value="card">Card</option>
                                @endif
                                @if (\App\Operations\StoreSettings::paymentEnabled($store, 'qris'))
                                    <option value="qris">QRIS</option>
                                @endif
                                @if (\App\Operations\StoreSettings::paymentEnabled($store, 'transfer'))
                                    <option value="transfer">Bank transfer</option>
                                @endif
                                @if (\App\Operations\StoreSettings::paymentEnabled($store, 'gift-card'))
                                    <option value="gift-card">Gift card</option>
                                @endif
                            </select>
                        </div>
                        <div id="register-payment-details" data-register-payment-details>
                            <form class="register-payment" id="register-payment" data-register-payment>
                            <div class="register-cash-fields" data-register-cash-fields>
                                <div>
                                    <label for="register-cash">Cash received (IDR)</label>
                                    <div class="register-inline register-cash-controls">
                                        <div class="register-cash-input">
                                            <span aria-hidden="true">Rp</span>
                                            <input type="text" id="register-cash" inputmode="numeric" autocomplete="off">
                                            <button type="button" data-register-clear-cash aria-label="Clear cash received" title="Clear cash received" hidden>×</button>
                                        </div>
                                        <button type="button" class="register-secondary" data-register-exact>Exact<br>Cash</button>
                                    </div>
                                </div>
                                <div class="register-cash-balances">
                                    <div class="register-change"><span>Cash still due</span><strong data-register-cash-due>Rp 0</strong></div>
                                    <div class="register-change"><span>Change</span><strong data-register-change>Rp 0</strong></div>
                                </div>
                            </div>
                            <div data-register-add-payment-row hidden>
                                <button type="button" class="register-secondary" data-register-add-payment aria-expanded="false" aria-controls="register-invoice-payment">+ Add payment</button>
                                <div id="register-invoice-payment" class="register-invoice-payment" hidden>
                                    <div class="register-invoice-balance">
                                        <span>Remaining balance</span>
                                        <strong data-register-invoice-balance>Rp 0</strong>
                                    </div>
                                    <label for="register-second-payment">Payment method for balance</label>
                                    <select id="register-second-payment">
                                        @if ($store['payment_invoice'])
                                            <option value="invoice">Invoice</option>
                                        @endif
                                    </select>
                                    <div data-register-invoice-date-row>
                                        <label for="register-invoice-date">Invoice due date</label>
                                        <input type="date" id="register-invoice-date" min="{{ now(config('inventory.timezone'))->toDateString() }}">
                                    </div>
                                </div>
                            </div>
                            <div data-register-gift-fields hidden>
                                <label for="register-gift-code">Gift card code</label>
                                <input id="register-gift-code" maxlength="80" autocomplete="off">
                            </div>
                            <div data-register-card-slot>
                                <div class="register-card-payment-fields" data-register-card-fields hidden>
                                    <label for="register-card-reference" data-register-reference-label>Terminal transaction reference</label>
                                    <input id="register-card-reference" maxlength="80" placeholder="e.g. EDC-085412" autocomplete="off" disabled>
                                    <div class="register-card-payment-options">
                                        <div data-register-provider-row>
                                            <label for="register-card-provider" data-register-provider-label>Terminal bank / provider (optional)</label>
                                            <input id="register-card-provider" maxlength="80" list="register-card-providers" autocomplete="off">
                                            <datalist id="register-card-providers">
                                                <option value="BCA"><option value="Mandiri"><option value="BRI"><option value="BNI">
                                            </datalist>
                                        </div>
                                        <div data-register-card-network-row>
                                            <label for="register-card-network">Card network (optional)</label>
                                            <select id="register-card-network">
                                                <option value="">Select card network</option>
                                                @foreach (['Visa', 'Mastercard', 'JCB', 'GPN', 'Other'] as $network)
                                                    <option>{{ $network }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <label class="register-confirm" data-register-external-confirm hidden>
                                <input id="register-confirm-payment" type="checkbox"> Payment received on external terminal or account
                            </label>

                            </form>
                            <dialog class="register-confirm-dialog" data-register-confirm-dialog aria-labelledby="register-confirm-title">
                                <div class="register-card-heading">
                                    <h2 id="register-confirm-title">Confirm sale</h2>
                                    <span class="register-confirm-method" data-register-confirm-method></span>
                                </div>
                                <p class="register-payment-order" data-register-confirm-order hidden></p>
                                <dl class="register-confirm-amounts">
                                    <div class="register-confirm-total"><dt>Total due</dt><dd data-register-confirm-total></dd></div>
                                    <div data-register-confirm-points-row hidden><dt>Loyalty points</dt><dd data-register-confirm-points></dd></div>
                                    <div data-register-confirm-credit-row hidden><dt>Store credit</dt><dd data-register-confirm-credit></dd></div>
                                    <div data-register-confirm-cash><dt>Cash received</dt><dd data-register-confirm-received></dd></div>
                                    <div class="register-confirm-change" data-register-confirm-cash data-register-cash-change-only><dt>Change to give</dt><dd data-register-confirm-change></dd></div>
                                    <div data-register-confirm-invoice-row hidden><dt data-register-confirm-balance-label>Invoiced</dt><dd data-register-confirm-invoice></dd></div>
                                    <div data-register-confirm-invoice-row data-register-confirm-invoice-date-row hidden><dt>Invoice due date</dt><dd data-register-confirm-invoice-date></dd></div>
                                    <div data-register-confirm-card-row hidden><dt data-register-confirm-reference-label>Terminal reference</dt><dd data-register-confirm-card-reference></dd></div>
                                </dl>
                                <label data-register-approval-reason-row hidden>
                                    Reason for the manual discount
                                    <input type="text" data-register-approval-reason maxlength="500" autocomplete="off">
                                </label>
                                <form method="dialog" class="register-inline">
                                    <button value="cancel" class="register-secondary" autofocus>Back</button>
                                    <button value="confirm" data-register-confirm-submit>Confirm and complete sale</button>
                                </form>
                            </dialog>
                        </div>
                        <details class="register-notes register-comment" data-register-comment open>
                            <summary id="register-notes-label" data-register-notes-label>Sale comment</summary>
                            @include('register.comment-fields')
                        </details>
                        </div>
                        <div class="register-checkout-action">
                            <button type="button" data-register-review-payment hidden disabled>Review payment</button>
                            <button type="submit" form="register-payment" data-register-complete disabled>Complete sale</button>
                        </div>
                    </div>
                    <dialog class="register-confirm-dialog" data-register-customer-dialog aria-labelledby="register-new-customer-title">
                        <h2 id="register-new-customer-title">New customer</h2>
                        <form data-register-new-customer-form action="{{ route('register.customers.store') }}">
                            <label>Name <input name="name" required maxlength="150" autocomplete="name" autofocus></label>
                            <label>Phone <input name="phone" type="tel" maxlength="40" autocomplete="tel"></label>
                            <label>Email <input name="email" type="email" maxlength="254" autocomplete="email"></label>
                            <label>Address <textarea name="address" rows="3" maxlength="1000" autocomplete="street-address"></textarea></label>
                            <p data-register-customer-error role="alert" hidden></p>
                            <div class="register-inline">
                                <button type="button" class="register-secondary" data-register-cancel-customer>Cancel</button>
                                <button type="submit">Save customer</button>
                            </div>
                        </form>
                    </dialog>
                    <dialog class="register-confirm-dialog" data-register-save-order aria-labelledby="register-save-order-title">
                        <div class="register-card-heading"><h2 id="register-save-order-title" data-register-save-title>Hold order</h2></div>
                        <form method="dialog">
                            <label for="register-order-name">Order name (optional)</label>
                            <input id="register-order-name" maxlength="80" placeholder="Customer name or order label" autofocus>
                            <div class="register-inline">
                                <button value="cancel" formnovalidate class="register-secondary">Back</button>
                                <button value="save" data-register-save-submit>Hold order</button>
                            </div>
                        </form>
                    </dialog>
                    <dialog class="register-confirm-dialog" data-register-order-saved aria-labelledby="register-order-saved-title" aria-describedby="register-order-saved-message">
                        <div class="register-card-heading"><h2 id="register-order-saved-title">Order saved</h2></div>
                        <p id="register-order-saved-message"></p>
                        <div class="register-inline register-order-saved-print">
                            <a class="register-print-receipt" data-register-held-ticket target="_blank" rel="noopener" hidden>Print kitchen ticket</a>
                            <a class="register-print-receipt" data-register-customer-slip target="_blank" rel="noopener" hidden>Print customer slip</a>
                            <a class="register-print-receipt" data-register-cancellation-ticket target="_blank" rel="noopener" hidden>Print cancellation ticket</a>
                        </div>
                        <form method="dialog" class="register-inline">
                            <button autofocus>Done</button>
                        </form>
                    </dialog>
                    <dialog class="register-confirm-dialog register-reprint-dialog" data-register-reprint-dialog aria-labelledby="register-reprint-title" aria-describedby="register-reprint-order">
                        <div class="register-card-heading">
                            <h2 id="register-reprint-title">Reprint order</h2>
                            <form method="dialog"><button class="register-secondary" autofocus>Close</button></form>
                        </div>
                        <p id="register-reprint-order"></p>
                        <div class="register-reprint-round" data-register-current-summary hidden>
                            <a class="register-print-receipt" target="_blank" rel="noopener">Print current order summary</a>
                        </div>
                        <div data-register-reprint-rounds></div>
                    </dialog>
                    <dialog class="register-confirm-dialog" data-register-cancel-order-dialog aria-labelledby="register-cancel-order-title" aria-describedby="register-cancel-order-message">
                        <div class="register-card-heading"><h2 id="register-cancel-order-title"></h2></div>
                        <p id="register-cancel-order-message"></p>
                        <form method="dialog" class="register-inline">
                            <button class="register-secondary" value="keep" autofocus>Keep order</button>
                            <button class="register-danger-button" data-register-confirm-cart-action></button>
                        </form>
                    </dialog>
                    <dialog class="register-confirm-dialog register-alert-dialog" data-register-alert aria-labelledby="register-alert-title" aria-describedby="register-alert-message">
                        <h2 id="register-alert-title">Check the register</h2>
                        <p id="register-alert-message"></p>
                        <form method="dialog" class="register-inline">
                            <button autofocus>OK</button>
                        </form>
                    </dialog>
                </section>
            </div>

            <div class="register-mobile-only register-mobile-bar" data-register-mobile-review-bar>
                <div class="register-inline"><span>Total due</span><strong data-register-mobile-total>Rp 0</strong></div>
                <button type="button" data-register-mobile-review disabled>Review payment</button>
            </div>
            <div class="register-mobile-only register-mobile-bar" data-register-mobile-complete-bar>
                <button type="submit" form="register-payment" data-register-mobile-complete disabled>Complete sale</button>
            </div>

            @if ($employee)
                <details class="register-card register-staff">
                    <summary>Staff messages and assigned work</summary>
                    @include('staff-activity')
                </details>
            @endif
        </main>

        @include('register.history-dialog')
        @include('register.stock-dialog')
        @can('administer-pos')
            <dialog class="register-card register-stock-dialog" data-register-item-dialog aria-labelledby="register-new-item-title">
                <h2 id="register-new-item-title">New inventory item</h2>
                <form method="post" action="{{ route('admin.inventory.items.store') }}">
                    @csrf
                    <label>Item name <input name="name" required maxlength="150" autofocus></label>
                    <label>SKU or barcode <input name="code" required maxlength="96"></label>
                    <label>Price (IDR) <input name="price" type="number" min="0" max="999999999" required></label>
                    <input type="hidden" name="opening_at_register" value="1">
                    <label>Stock on hand <input name="stock" type="number" min="0" max="999999999" value="1" required></label>
                    <p data-register-item-error role="alert" hidden></p>
                    <div class="register-inline">
                        <button type="button" class="register-secondary" data-register-item-cancel>Cancel</button>
                        <button type="submit">Save item</button>
                    </div>
                </form>
            </dialog>
        @endcan

        <dialog class="register-save-order-dialog" data-receipt-delivery-dialog aria-labelledby="receipt-delivery-title">
            <div class="register-card-heading">
                <h2 id="receipt-delivery-title">Send receipt</h2>
                <form method="dialog"><button type="submit" class="register-secondary" autofocus>Close</button></form>
            </div>
            <p data-receipt-delivery-status role="status"></p>
            <div class="register-inline" data-receipt-share hidden>
                <a data-receipt-whatsapp target="_blank" rel="noopener noreferrer" hidden><x-receipt-icon name="whatsapp" /> WhatsApp</a>
                <a data-receipt-telegram target="_blank" rel="noopener noreferrer" hidden><x-receipt-icon name="telegram" /> Telegram</a>
            </div>
            <form data-receipt-email-form hidden>
                <label for="receipt-email">Email address</label>
                <input id="receipt-email" type="email" maxlength="254" autocomplete="email" required>
                <button type="submit"><x-receipt-icon name="email" /> Send email</button>
            </form>
        </dialog>

        <dialog class="register-held-dialog" data-register-held-dialog aria-labelledby="register-held-title">
            <div class="register-card-heading">
                <h2 id="register-held-title">Open / held orders</h2>
                <div class="register-inline">
                    <button type="button" class="register-secondary" data-register-cancelled-tabs>Cancelled tabs</button>
                    <button type="button" class="register-secondary" data-register-held-reprint-back hidden>Back to orders</button>
                    <form method="dialog"><button type="submit" class="register-secondary">Close</button></form>
                </div>
            </div>
            <div data-register-held-table>
                <label for="register-held-search">Table or order number</label>
                <input id="register-held-search" type="search" placeholder="Table 2A or #25" autocomplete="off" autofocus>
                <p class="register-search-status" role="status" data-register-held-search-status></p>
                <div class="register-held-table-wrap" data-register-held-results>
                    <table class="register-held-table">
                        <thead><tr><th scope="col">Order no.</th><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Saved at</th><th scope="col">Actions</th></tr></thead>
                        <tbody data-register-held-list></tbody>
                    </table>
                </div>
            </div>
            <div data-register-held-reprint-view hidden>
                <p data-register-held-reprint-order></p>
                <div data-register-held-reprint-rounds></div>
            </div>
            <div data-register-cancelled-view hidden>
                <form data-register-cancelled-search>
                    <label for="register-cancelled-search">Table or order number</label>
                    <div class="register-inline">
                        <input id="register-cancelled-search" type="search" placeholder="Table 2A or #25" maxlength="80">
                        <button type="submit" class="register-secondary">Search</button>
                    </div>
                </form>
                <p class="register-search-status" role="status" data-register-cancelled-status></p>
                <div class="register-held-table-wrap" data-register-cancelled-results hidden>
                    <table class="register-held-table">
                        <thead><tr><th scope="col">Order no.</th><th scope="col">Table / service</th><th scope="col">Cancelled at</th><th scope="col">Actions</th></tr></thead>
                        <tbody data-register-cancelled-list></tbody>
                    </table>
                </div>
            </div>
        </dialog>

        <dialog class="register-save-order-dialog" data-register-discard-dialog aria-labelledby="register-discard-title" aria-describedby="register-discard-message">
            <div class="register-card-heading"><h2 id="register-discard-title">Discard held order?</h2></div>
            <p id="register-discard-message"></p>
            <form method="dialog">
                <p class="errors" data-register-discard-error role="alert" hidden></p>
                <div class="register-inline">
                    <button type="button" class="register-secondary" data-register-discard-back autofocus>Back</button>
                    <button type="submit" class="register-danger-button" data-register-discard-submit>Discard order</button>
                </div>
            </form>
        </dialog>

        <dialog class="register-save-order-dialog register-line-editor" data-register-line-editor aria-labelledby="register-line-editor-title">
            <div class="register-card-heading"><h2 id="register-line-editor-title">Edit item</h2></div>
            <form method="dialog">
                <label data-register-discount-mode-field hidden>Discount type
                    <select id="register-discount-mode" disabled>
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed amount (IDR)</option>
                    </select>
                </label>
                <input id="register-line-value" type="number" aria-labelledby="register-line-editor-title" inputmode="numeric" step="1" required autofocus>
                <div class="register-inline register-line-editor-actions">
                    <span id="register-line-limit" hidden></span>
                    <button type="button" class="register-secondary" data-register-line-editor-back>Back</button>
                    <button type="submit" value="apply">Apply</button>
                </div>
            </form>
        </dialog>

        <div class="admin-loader register-loader" data-register-loader role="status" hidden>
            <span class="admin-loader-spinner" aria-hidden="true"></span>
            <span data-register-loader-label>Loading…</span>
        </div>
    </div>
</body>
</html>
