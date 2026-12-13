type Mode = 'retail' | 'cafe';
type Modifier = { id: number; name: string; price: number };
type StockComponent = { id: number; quantity: number; stock: number };
type Product = { id: number; name: string; category: string | null; code: string; price: number; base_price: number; tax_basis_points: number; stock: number | null; components: StockComponent[]; menu_photo: number | null; modifiers: Modifier[] };
type Customer = { id: number; name: string; sale_message?: string; loyalty_points?: number; store_credit?: number; price_tier_id?: number };
type CartLine = { product: Product; quantity: number; discount: number; discountAmount?: number; modifiers: number[] };
type SavedLine = { item: number | string; quantity: number | string; modifiers?: (number | string)[]; discount?: number | string; discount_amount?: number | string | null };
type HeldOrderPrintLinks = { kitchen: string | null; customer_slip: string | null };
type HeldOrderSaveResult = HeldOrderPrintLinks & { kitchen_cancellation: string | null; kitchen_print_kind?: 'original' | 'addition' | null };
type HeldOrderPrint = HeldOrderPrintLinks & { label: string; cancellation?: boolean };
type HeldPrintOrder = { id: number; title: string; order_name?: string | null; prints: HeldOrderPrint[] };
type HeldOrder = HeldPrintOrder & { saved_at: string; mode: Mode; open: boolean; table: string | null; guests: number | null; payment_in_progress: boolean };
type CancelledTab = { id: number; title: string; cancelled_at: string; kitchen_cancellation: string };
type ResumedOrder = HeldPrintOrder & {
    current_summary: string | null;
    payment_in_progress: boolean;
    quotation_id?: number | null; customer: Customer | null; mode: Mode; service: string | null; table: string | null;
    guests?: number | null; table_group?: string | null; notes: string | null; receipt_note: boolean; lines: SavedLine[]; timing?: string; open: boolean;
};
type CompletedOrder = { receipt: string; receipt_number: string; delivery: string; kitchen: string | null; total: number; change: number | null };
type TabPaymentStatus = 'available' | 'in_progress' | 'paid' | 'closed' | 'unavailable';
type TabPaymentLockResponse = { state: Exclude<TabPaymentStatus, 'unavailable'> | 'acquired' };
type TabPayment = { id: number; token: string; status: TabPaymentStatus; ownsLock: boolean; version: number; timer?: number };

const idr = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const money = (amount: number) => `Rp ${idr.format(amount)}`;

function textElement(tag: string, content: string, className?: string): HTMLElement {
    const element = document.createElement(tag);
    element.textContent = content;
    if (className) element.className = className;
    return element;
}

function button(label: string, action: () => void, className = 'register-secondary'): HTMLButtonElement {
    const control = document.createElement('button');
    control.type = 'button';
    control.className = className;
    control.textContent = label;
    control.addEventListener('click', action);
    return control;
}

export function initializeRegister(root: HTMLElement): void {
    const preview = root.hasAttribute('data-register-preview');
    const options = root.querySelector<HTMLDetailsElement>('.register-options');
    if (options) {
        document.addEventListener('pointerdown', (event) => {
            if (options.open && event.target instanceof Node && !options.contains(event.target)) {
                options.open = false;
            }
        });
        options.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && options.open) {
                event.preventDefault();
                options.open = false;
                options.querySelector('summary')?.focus();
            }
        });
    }

    const get = <ElementType extends HTMLElement>(selector: string) => root.querySelector<ElementType>(selector)!;
    const endpoint = {
        products: root.dataset.products!,
        customers: root.dataset.customers!,
        holds: root.dataset.holds!,
        checkout: root.dataset.checkout!,
    };
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')!.content;
    const search = get<HTMLInputElement>('#register-product-search');
    const categoryPanel = get<HTMLElement>('#register-categories');
    const categoryToggle = root.querySelector<HTMLButtonElement>('[data-register-category-toggle]');
    const fixedMode = root.dataset.modeSetting === 'retail' || root.dataset.modeSetting === 'cafe'
        ? root.dataset.modeSetting : null;
    const fixedView = root.dataset.viewSetting === 'list' || root.dataset.viewSetting === 'grid'
        ? root.dataset.viewSetting : null;
    const categoryButtons = root.querySelectorAll<HTMLButtonElement>('[data-register-category]');
    let category = '';
    const catalogArea = get<HTMLElement>('[data-catalog-display]');
    const catalogResults = get<HTMLElement>('#register-catalog-results');
    const catalogDisabled = catalogArea.dataset.defaultCatalogDisplay === 'hidden';
    let popupCatalog = catalogDisabled || catalogArea.dataset.catalogDisplay === 'popup';

    const catalogToggle = get<HTMLButtonElement>('[data-register-catalog-toggle]');
    let catalogPinned = false;

    function setCatalogVisibility(visible: boolean, searchList = false): void {
        if (catalogDisabled && !search.value.trim()) visible = false;
        catalogResults.toggleAttribute('data-register-search-list', visible && searchList);
        catalogResults.hidden = !visible;
        visible = visible && !searchList;
        catalogToggle.textContent = visible ? 'Hide catalog' : 'Show catalog';
        catalogToggle.setAttribute('aria-expanded', String(visible));
    }

    function showCatalog(open: boolean): void {
        const wasSearchList = catalogResults.hasAttribute('data-register-search-list');
        const searchList = mode === 'retail' && !catalogPinned && Boolean(search.value.trim())
            && (catalogResults.hidden || wasSearchList);
        if (popupCatalog || open || wasSearchList) {
            if (open && searchList && !wasSearchList) products.replaceChildren();
            setCatalogVisibility(open || catalogPinned, open && searchList);
        }
    }

    catalogToggle.addEventListener('click', () => {
        catalogPinned = catalogResults.hidden || catalogResults.hasAttribute('data-register-search-list');
        setCatalogVisibility(catalogPinned);
        if (catalogPinned) {
            renderProducts();
            void lookup();
        }
    });

    const products = get<HTMLElement>('[data-register-products]');
    const productStatus = get<HTMLElement>('[data-register-product-status]');
    const customerSearch = get<HTMLInputElement>('#register-customer-search');
    const customerDialog = get<HTMLDialogElement>('[data-register-customer-dialog]');
    const customerResults = get<HTMLUListElement>('[data-register-customer-results]');
    const customerAccount = get<HTMLFieldSetElement>('[data-register-customer-account]');
    const redeemPoints = get<HTMLInputElement>('[data-register-redeem-points]');
    const useCredit = get<HTMLInputElement>('[data-register-use-credit]');
    const pointValue = Number(root.dataset.pointValue);
    const clearCustomer = get<HTMLButtonElement>('[data-register-remove-customer]');
    const service = get<HTMLSelectElement>('#register-service');
    const timing = get<HTMLSelectElement>('#register-timing');
    const timingPolicy = root.dataset.cafePaymentTiming ?? 'cashier-choice';
    const table = get<HTMLSelectElement>('#register-table');
    const tableField = get<HTMLElement>('[data-register-table-label]');
    const tableLabel = get<HTMLElement>('#register-table-field-label');
    const seatingControls = get<HTMLElement>('[data-register-seating-controls]');
    const seatStatus = get<HTMLElement>('[data-register-seat-status]');
    const refreshSeats = get<HTMLButtonElement>('[data-register-refresh-seats]');
    const groupDialog = get<HTMLDialogElement>('[data-register-table-group-dialog]');
    const tableGroups = get<HTMLElement>('[data-register-table-groups]');
    const guestField = get<HTMLElement>('[data-register-guest-field]');
    const guests = get<HTMLInputElement>('#register-guests');
    let newGroup = false;
    let seatingLoaded = false;
    let existingGroups = false;
    let seatingRequest: AbortController | undefined;

    const payment = get<HTMLSelectElement>('#register-payment-method');
    const cash = get<HTMLInputElement>('#register-cash');
    const clearCash = get<HTMLButtonElement>('[data-register-clear-cash]');
    const addPayment = get<HTMLButtonElement>('[data-register-add-payment]');
    const invoicePayment = get<HTMLElement>('#register-invoice-payment');
    const secondPayment = get<HTMLSelectElement>('#register-second-payment');
    for (const option of payment.options) {
        if (option.value !== 'cash') secondPayment.append(option.cloneNode(true));
    }
    const invoiceDate = get<HTMLInputElement>('#register-invoice-date');
    const exactCash = get<HTMLButtonElement>('[data-register-exact]');
    let splitSelected = false;
    const giftCode = get<HTMLInputElement>('#register-gift-code');
    const externalPayment = get<HTMLInputElement>('#register-confirm-payment');
    const cardFields = get<HTMLElement>('[data-register-card-fields]');
    const cardSlot = get<HTMLElement>('[data-register-card-slot]');
    const cardReference = get<HTMLInputElement>('#register-card-reference');
    const cardProvider = get<HTMLInputElement>('#register-card-provider');
    const cardNetwork = get<HTMLSelectElement>('#register-card-network');
    const note = get<HTMLTextAreaElement>('#register-notes');
    const receiptNote = get<HTMLInputElement>('#register-receipt-note');
    const cart = get<HTMLUListElement>('[data-register-lines]');
    const emptyCart = get<HTMLElement>('[data-register-empty]');
    const alertDialog = get<HTMLDialogElement>('[data-register-alert]');
    const alertMessage = get<HTMLElement>('#register-alert-message');
    const status = get<HTMLElement>('[data-register-status]');
    const loader = get<HTMLElement>('[data-register-loader]');
    const paymentDetails = get<HTMLElement>('[data-register-payment-details]');
    const confirmation = get<HTMLDialogElement>('[data-register-confirm-dialog]');
    const taxInclusive = root.dataset.taxInclusive === 'true';
    const orderLayout = root.querySelector('[data-register-layout="order"]') !== null;
    const complete = get<HTMLButtonElement>('[data-register-complete]');
    const handset = window.matchMedia('(max-width: 40rem)');
    const compactCatalog = window.matchMedia('(width < 48rem), (orientation: portrait) and (max-width: 56rem)');
    const phone = {
        get matches() { return handset.matches || (catalogLayout && compactCatalog.matches); },
    };
    let catalogLayout = false;
    const mobileReview = get<HTMLButtonElement>('[data-register-mobile-review]');
    const mobileComplete = get<HTMLButtonElement>('[data-register-mobile-complete]');
    const mobileBack = get<HTMLButtonElement>('[data-register-mobile-back]');
    const mobileHold = get<HTMLButtonElement>('[data-register-mobile-hold]');
    function trashIcon(): SVGSVGElement {
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(icon.namespaceURI, 'path');
        path.setAttribute('d', 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5m4-5v5');
        icon.append(path);
        return icon;
    }

    const orderBody = get<HTMLElement>('.register-order-body');
    const orderBodyOrigin = document.createComment('Register order body');
    orderBody.before(orderBodyOrigin);
    const alertOrigin = document.createComment('Register alert dialog');
    alertDialog.before(alertOrigin);
    let cartScroll = 0;
    const success = get<HTMLDialogElement>('[data-register-success]');
    success.addEventListener('close', () => search.focus({ preventScroll: true }));
    const hold = get<HTMLButtonElement>('[data-register-hold]');
    const refresh = get<HTMLButtonElement>('[data-register-refresh]');
    const clearCart = get<HTMLButtonElement>('[data-register-clear-cart]');
    const cancelSavedOrderButton = get<HTMLButtonElement>('[data-register-cancel]');
    const heldDialog = get<HTMLDialogElement>('[data-register-held-dialog]');
    const heldList = get<HTMLTableSectionElement>('[data-register-held-list]');
    const heldTitle = get<HTMLElement>('#register-held-title');
    const heldTable = get<HTMLElement>('[data-register-held-table]');
    const heldSearch = get<HTMLInputElement>('#register-held-search');
    const heldSearchStatus = get<HTMLElement>('[data-register-held-search-status]');
    const heldResults = get<HTMLElement>('[data-register-held-results]');
    heldSearch.addEventListener('input', filterHeldOrders);
    const heldReprintView = get<HTMLElement>('[data-register-held-reprint-view]');
    const heldReprintOrder = get<HTMLElement>('[data-register-held-reprint-order]');
    const heldReprintRounds = get<HTMLElement>('[data-register-held-reprint-rounds]');
    const heldReprintBack = get<HTMLButtonElement>('[data-register-held-reprint-back]');
    const cancelledTabs = get<HTMLButtonElement>('[data-register-cancelled-tabs]');
    const cancelledView = get<HTMLElement>('[data-register-cancelled-view]');
    const cancelledSearch = get<HTMLInputElement>('#register-cancelled-search');
    const cancelledStatus = get<HTMLElement>('[data-register-cancelled-status]');
    const cancelledResults = get<HTMLElement>('[data-register-cancelled-results]');
    const cancelledList = get<HTMLTableSectionElement>('[data-register-cancelled-list]');
    let heldListTrigger: HTMLButtonElement | null = null;
    let cancelledRequest: AbortController | undefined;
    let cancelledSearchTimer: number | undefined;
    heldReprintBack.addEventListener('click', () => {
        showHeldOrderList();
        (heldListTrigger ?? heldDialog.querySelector<HTMLButtonElement>('form button'))?.focus();
        heldListTrigger = null;
    });
    cancelledTabs.addEventListener('click', () => {
        heldListTrigger = cancelledTabs;
        heldTitle.textContent = 'Cancelled tabs';
        heldTable.hidden = true;
        cancelledTabs.hidden = true;
        cancelledView.hidden = false;
        heldReprintBack.hidden = false;
        cancelledSearch.value = '';
        cancelledSearch.focus();
        void loadCancelledTabs();
    });
    get<HTMLFormElement>('[data-register-cancelled-search]').addEventListener('submit', event => {
        event.preventDefault();
        void loadCancelledTabs();
    });
    cancelledSearch.addEventListener('input', () => {
        stopCancelledSearch();
        cancelledResults.hidden = true;
        cancelledSearchTimer = window.setTimeout(() => void loadCancelledTabs(), 180);
    });
    heldDialog.addEventListener('close', stopCancelledSearch);
    const reprintDialog = get<HTMLDialogElement>('[data-register-reprint-dialog]');
    const reprintOrder = get<HTMLElement>('#register-reprint-order');
    const reprintRounds = get<HTMLElement>('[data-register-reprint-rounds]');
    const currentSummary = get<HTMLElement>('[data-register-current-summary]');
    const currentSummaryLink = currentSummary.querySelector('a')!;
    const resumedReprint = get<HTMLButtonElement>('[data-register-resumed-reprint]');
    let resumedPrintOrder: ResumedOrder | null = null;
    resumedReprint.addEventListener('click', () => {
        if (resumedPrintOrder) showHeldReprints(resumedPrintOrder);
    });
    const saveOrderDialog = get<HTMLDialogElement>('[data-register-save-order]');
    const lineEditor = get<HTMLDialogElement>('[data-register-line-editor]');
    const lineEditorInput = get<HTMLInputElement>('#register-line-value');
    get<HTMLButtonElement>('[data-register-line-editor-back]').addEventListener('click', () => lineEditor.close('cancel'));
    const orderName = get<HTMLInputElement>('#register-order-name');
    let nameBeforeHolding = '';
    const cartLines = new Map<number, CartLine>();

    let nextLine = 0;
    let pendingScans = 0;
    let mode: Mode = 'retail';
    let display: 'list' | 'grid' = 'list';
    let modeInitialized = false;
    let customer: Customer | null = null;
    let quotationId: number | null = null;
    let resumedId: number | null = null;
    let resumedOpen = false;
    let tabPayment: TabPayment | null = null;
    let saving = false;
    let saleToken = crypto.randomUUID();
    let holdToken = crypto.randomUUID();
    let currentProducts: Product[] = [];
    let productRequest: AbortController | undefined;
    let customerRequest: AbortController | undefined;
    let productTimer: number | undefined;
    let customerTimer: number | undefined;

    async function request<Result>(url: string | URL, options: RequestInit = {}): Promise<Result> {
        if (preview && (options.method ?? 'GET').toUpperCase() !== 'GET') {
            throw new Error('This action is only available in the live register.');
        }
        const response = await fetch(url, {
            cache: 'no-store', credentials: 'same-origin', ...options,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        if (response.status === 401 || response.status === 419 || response.redirected) {
            throw new Error('Your session expired. Sign in again before continuing.');
        }
        if (!response.ok) {
            const data = await response.json().catch(() => null);
            const issue = data?.errors ? (Object.values(data.errors).flat()[0] ?? null) : null;
            const message = typeof issue === 'string' ? issue : response.status === 404
                ? 'This record is no longer available.'
                : response.status === 409 && typeof data?.message === 'string' ? data.message
                : response.status >= 500 ? 'The server could not confirm the request. Check the order before trying again.' : 'The register request failed.';
            throw new Error(message);
        }
        if (!response.headers.get('Content-Type')?.includes('application/json')) {
            throw new Error('The server returned an unexpected response. Check the order before trying again.');
        }
        return response.json() as Promise<Result>;
    }

    let noticeTimeout: number | undefined;

    function notify(message: string, failed = false, dismissAfter?: number, placement?: 'restored' | 'order'): void {
        window.clearTimeout(noticeTimeout);
        const inOrder = (placement === 'order' || placement === 'restored') && !failed;
        if (!inOrder && status.classList.contains('register-status-order')) {
            for (const property of ['width', 'left', 'top']) status.style.removeProperty(property);
        }
        status.hidden = failed || !message;
        status.classList.toggle('register-status-order', inOrder);
        status.classList.toggle('register-status-overlay', placement === 'restored' && !failed);
        if (failed) {
            alertMessage.textContent = message;
            if (!alertDialog.open) alertDialog.showModal();
            positionOrderDialog(alertDialog);
            return;
        }
        if (placement === 'restored' && message) {
            status.replaceChildren(
                textElement('strong', message, 'register-status-title'),
                textElement('span', 'Your saved items are back in the cart. Review the order or continue to checkout.', 'register-status-description'),
            );
        } else {
            status.textContent = message;
        }
        if (inOrder && message) positionOrderOverlay(status);
        if (message && dismissAfter !== undefined) {
            noticeTimeout = window.setTimeout(() => { status.hidden = true; }, dismissAfter);
        }
    }

    const fullscreen = get<HTMLButtonElement>('[data-register-fullscreen]');
    if (document.fullscreenEnabled && typeof document.documentElement.requestFullscreen === 'function') {
        const syncFullscreen = () => {
            fullscreen.textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
        };
        fullscreen.hidden = false;
        document.addEventListener('fullscreenchange', syncFullscreen);
        fullscreen.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                } else {
                    await document.documentElement.requestFullscreen();
                }
            } catch {
                notify('Could not change full-screen mode in this browser.', true);
            }
        });
        syncFullscreen();
    }

    async function withLoader(label: string, work: () => Promise<void>): Promise<void> {
        if (saving) return;
        saving = true;
        status.hidden = true;
        get<HTMLElement>('[data-register-loader-label]').textContent = label;
        loader.hidden = false;
        root.setAttribute('aria-busy', 'true');
        try {
            await work();
        } catch (failure) {
            notify(failure instanceof Error ? failure.message : 'The request failed. Try again.', true);
        } finally {
            loader.hidden = true;
            root.removeAttribute('aria-busy');
            saving = false;
        }
    }

    function beforeLeaving(): boolean {
        return mode === 'cafe' && timing.value === 'before-leaving';
    }

    function canLeaveTableUnassigned(): boolean {
        return root.dataset.optionalOrderTable === 'true' && timing.value === 'when-ordering';
    }

    function sharedCapacity(): number {
        return beforeLeaving() && service.value === 'dine-in'
            ? Number(table.selectedOptions[0]?.dataset.seats ?? 0)
            : 0;
    }

    async function refreshSeating(chooseGroup = false): Promise<void> {
        seatingRequest?.abort();
        const capacity = sharedCapacity();
        seatStatus.hidden = seatingControls.hidden = !capacity;
        seatingLoaded = false;
        if (!capacity) return;

        const current = new AbortController();
        seatingRequest = current;
        const tableName = table.value;
        seatStatus.textContent = 'Checking seats…';
        refreshSeats.textContent = 'Refresh seats';
        refreshSeats.disabled = true;
        tableGroups.replaceChildren();
        guestField.hidden = true;

        try {
            const records = await request<HeldOrder[]>(endpoint.holds, { signal: current.signal });
            if (current.signal.aborted) return;
            const groups = records.filter((record) => record.open && record.table === tableName);
            const occupied = groups.reduce((sum, group) => sum + (group.guests ?? capacity), 0);
            const free = Math.max(0, capacity - occupied);
            const active = groups.find((group) => group.id === resumedId);
            existingGroups = groups.length > 0;
            seatingLoaded = true;
            seatStatus.textContent = `${occupied}/${capacity} seats occupied · ${free} free${active ? ` · Editing ${active.title}` : ''}`;
            guests.max = String(free + (active?.guests ?? 0));
            guestField.hidden = !active && (free === 0 || (existingGroups && !newGroup));
            refreshSeats.disabled = false;
            if (resumedOpen || !chooseGroup || !existingGroups || saving) return;

            for (const group of groups) {
                const caption = `${group.title} · ${group.guests ?? '?'} guests${group.order_name ? ` · ${group.order_name}` : ''}`;
                tableGroups.append(button(`View order on ${caption}`, () => {
                    if (saving) return;
                    groupDialog.close();
                    if (cartLines.size) {
                        showHeldConfirmation('Replace current cart?', `View the order on ${caption} and replace the current cart.`, 'View order', () => resumeHeldOrder(group.id));
                    } else {
                        void withLoader('Opening group order…', () => resumeHeldOrder(group.id));
                    }
                }));
            }
            if (existingGroups && free > 0) {
                tableGroups.append(button('New group order', () => {
                    newGroup = true;
                    guestField.hidden = false;
                    groupDialog.close();
                    guests.focus();
                }));
            }
            get<HTMLElement>('#register-table-group-title').textContent = `Table ${tableName}`;
            groupDialog.showModal();
            positionOrderDialog(groupDialog);
        } catch {
            if (current.signal.aborted) return;
            seatStatus.textContent = 'Could not check available seats.';
            refreshSeats.textContent = 'Retry';
            refreshSeats.disabled = false;
        }
    }

    function resetSeating(chooseGroup = false): void {
        newGroup = false;
        guests.value = '';
        void refreshSeating(chooseGroup);
    }

    function setDefaultTiming(): void {
        timing.value = timingPolicy === 'cashier-choice'
            ? (service.value === 'dine-in' ? root.dataset.dineInTiming ?? 'before-leaving' : root.dataset.takeawayTiming ?? 'when-ordering')
            : timingPolicy;
    }

    function setMode(next: Mode): void {
        const changed = mode !== next;
        mode = next;
        if (changed) {
            productRequest?.abort();
            setProductStatus('');
            category = '';
            currentProducts = [];
        }
        categoryButtons.forEach((control) => {
            control.hidden = !!control.dataset.registerCategory && control.dataset[next] !== '1';
            control.setAttribute('aria-pressed', String(control.dataset.registerCategory === category));
        });
        root.querySelectorAll<HTMLButtonElement>('[data-register-mode]').forEach((control) => {
            control.setAttribute('aria-pressed', String(control.dataset.registerMode === next));
            control.disabled = resumedOpen;
        });
        get<HTMLElement>('[data-register-cafe]').hidden = next !== 'cafe';
        get<HTMLElement>('.register-timing-field').hidden = next !== 'cafe' || timingPolicy !== 'cashier-choice';
        void refreshSeating();
        get<HTMLElement>('[data-register-notes-label]').textContent = next === 'cafe' ? 'Kitchen or order comment' : 'Sale comment';
        if (!preview) {
            try { localStorage.setItem(`asdig-register-mode-${root.dataset.user}`, mode); } catch { /* Browser storage is optional. */ }
        }
        const modeLabel = root.querySelector<HTMLElement>('[data-register-mode-label]');
        if (modeLabel) modeLabel.textContent = next === 'cafe' ? 'Café' : 'Retail';
        if (!modeInitialized || changed) {
            applyRegisterLayout();
            setDisplay(fixedView ?? (next === 'cafe' ? 'grid' : 'list'));
            modeInitialized = true;
        }
        renderCart();
    }

    function setDisplay(next: 'list' | 'grid'): void {
        display = next;
        root.querySelectorAll<HTMLButtonElement>('[data-register-view]').forEach((control) => {
            control.setAttribute('aria-pressed', String(control.dataset.registerView === next));
        });
        renderProducts();
    }

    function renderProducts(): void {
        const searchList = catalogResults.hasAttribute('data-register-search-list');
        products.dataset.layout = searchList ? 'list' : catalogLayout ? 'grid' : display;
        products.replaceChildren(...currentProducts.map((product) => {
            const control = button('', () => {
                if (addProduct(product) && (searchList || (popupCatalog && !catalogPinned))) {
                    search.value = '';
                    showCatalog(false);
                    search.focus();
                }
            }, 'register-product');
            if (!searchList && product.menu_photo !== null && Number.isInteger(product.menu_photo) && product.menu_photo >= 0 && product.menu_photo < 9) {
                const photo = document.createElement('span');
                photo.className = 'register-menu-photo';
                photo.setAttribute('aria-hidden', 'true');
                photo.style.backgroundPosition = `${(product.menu_photo % 3) * 50}% ${Math.floor(product.menu_photo / 3) * 50}%`;
                control.append(photo);
            }
            const price = textElement('span', money(product.price), 'register-price');
            if (searchList) {
                const currency = textElement('span', 'Rp');
                const amount = textElement('span', idr.format(product.price));
                price.replaceChildren(currency, document.createTextNode(' '), amount);
            }
            const stock = product.stock === null ? null : textElement('small', String(product.stock));
            if (stock) stock.setAttribute('aria-label', `${product.stock} in stock`);
            control.append(textElement('strong', product.name));
            if (!searchList && (catalogLayout || popupCatalog || splitWorkspace.hasAttribute('data-register-split-layout'))) {
                const meta = textElement('span', '', 'register-product-meta');
                meta.append(price);
                if (stock) meta.append(stock);
                control.append(meta);
            } else {
                control.append(textElement('span', product.code, 'register-product-code'), price);
                if (stock) {
                    stock.textContent = product.stock === 0 ? 'Out of stock' : `${product.stock} in stock`;
                    control.append(stock);
                }
            }
            control.disabled = product.stock === 0;
            return control;
        }));
    }

    function setProductStatus(message: string, loading = false): void {
        productStatus.textContent = message;
        productStatus.toggleAttribute('data-loading', loading);
    }

    function productUrl(person: Customer | null = customer): URL {
        const url = new URL(endpoint.products);
        if (person) url.searchParams.set('customer', String(person.id));
        return url;
    }

    async function lookup(addExactMatch = false): Promise<void> {
        productRequest?.abort();
        const query = search.value.trim();
        if (catalogDisabled && !query) return;
        const controller = new AbortController();
        productRequest = controller;
        const url = productUrl();
        url.searchParams.set('mode', mode);
        if (query) url.searchParams.set('q', query);
        if (category && !catalogResults.hasAttribute('data-register-search-list')) url.searchParams.set('category', category);
        const quietSearch = mode === 'retail' && Boolean(query);
        setProductStatus(quietSearch ? '' : 'Loading products…', !quietSearch);
        try {
            const found = await request<Product[]>(url, { signal: controller.signal });
            if (controller.signal.aborted || search.value.trim() !== query) return;
            const exact = addExactMatch && mode === 'retail' && query
                ? found.find((product) => product.code.toUpperCase() === query.toUpperCase())
                : undefined;
            if (exact && addProduct(exact)) {
                search.value = '';
                showCatalog(false);
                setProductStatus('');
                if (!catalogResults.hidden) void lookup();
                return;
            }
            currentProducts = found;
            renderProducts();
            setProductStatus(found.length ? '' : 'No products found.');
        } catch (failure) {
            if (!controller.signal.aborted) {
                setProductStatus(failure instanceof Error ? failure.message : 'Products could not be loaded.');
            }
        }
    }

    async function submitSearch(): Promise<void> {
        window.clearTimeout(productTimer);
        const query = search.value.trim();
        if (!query) {
            if (mode === 'retail' && catalogResults.hidden) return;
            showCatalog(true);
            void lookup();
            return;
        }

        productRequest?.abort();
        search.value = '';
        pendingScans++;
        updateTotals();
        setProductStatus(mode === 'retail' ? '' : 'Looking up item…', mode !== 'retail');
        try {
            const url = productUrl();
            const requestedTier = customer?.price_tier_id;
            const requestedMode = mode;
            url.searchParams.set('mode', requestedMode);
            url.searchParams.set('q', query);
            const found = await request<Product[]>(url);
            if (mode !== requestedMode || customer?.price_tier_id !== requestedTier) return;
            const exact = found.find((product) => product.code.toUpperCase() === query.toUpperCase());
            if (exact) {
                if (addProduct(exact) && !search.value) {
                    showCatalog(false);
                    if (mode === 'retail' && !catalogResults.hidden) void lookup();
                }
                setProductStatus('');
            } else if (!search.value) {
                search.value = query;
                currentProducts = found;
                showCatalog(true);
                renderProducts();
                setProductStatus(found.length ? '' : 'No products found.');
            }
        } catch (failure) {
            if (!search.value) search.value = query;
            if (catalogDisabled) showCatalog(true);
            setProductStatus(failure instanceof Error ? failure.message : 'Products could not be loaded.');
        } finally {
            pendingScans--;
            updateTotals();
        }
    }

    function stockComponents(product: Product): StockComponent[] {
        return product.stock === null ? product.components : [{ id: product.id, quantity: 1, stock: product.stock }];
    }

    function quantityLimit(product: Product, current?: CartLine): number {
        const components = stockComponents(product);
        if (!components.length) return 0;
        const used = new Map<number, number>();
        for (const line of cartLines.values()) {
            if (line === current) continue;
            for (const component of stockComponents(line.product)) {
                used.set(component.id, (used.get(component.id) ?? 0) + component.quantity * line.quantity);
            }
        }
        return Math.max(0, Math.min(99999, ...components.map((component) =>
            Math.floor((component.stock - (used.get(component.id) ?? 0)) / component.quantity))));
    }

    function addProduct(product: Product): boolean {
        if (saving) return false;
        const existing = [...cartLines.entries()].find(([, line]) => line.product.id === product.id && line.modifiers.length === 0 && line.discount === 0 && !line.discountAmount);
        const quantity = (existing?.[1].quantity ?? 0) + 1;
        if (quantity > quantityLimit(product, existing?.[1])) {
            notify('There is not enough stock to add another unit.', true);
            return false;
        }
        if (!existing && cartLines.size >= 50) {
            notify('This order already contains 50 lines.', true);
            return false;
        }
        cartLines.set(existing?.[0] ?? nextLine++, { product, quantity, modifiers: [], discount: 0 });
        notify('');
        renderCart();
        return true;
    }

    function beforeManualDiscount(line: CartLine): number {
        return line.product.price + line.product.modifiers
            .filter((modifier) => line.modifiers.includes(modifier.id))
            .reduce((sum, modifier) => sum + modifier.price, 0);
    }

    function unitPrice(line: CartLine): number {
        const price = beforeManualDiscount(line);
        return price - (line.discountAmount ?? Math.round(price * Math.round(line.discount * 100) / 10000));
    }

    function lineTax(line: CartLine): number {
        const rate = line.product.tax_basis_points ?? 0;
        const divisor = 10000 + (taxInclusive ? rate : 0);
        return Math.round(unitPrice(line) * rate / divisor) * line.quantity;
    }

    function lineTotal(line: CartLine): number {
        return unitPrice(line) * line.quantity + (taxInclusive ? 0 : lineTax(line));
    }

    function total(): number {
        return [...cartLines.values()].reduce((sum, line) => sum + lineTotal(line), 0);
    }

    function accountPayment(gross = total()) {
        const points = redeemPoints.checked ? Math.min(customer?.loyalty_points ?? 0, Math.floor(gross / pointValue)) : 0;
        const value = points * pointValue;
        const credit = useCredit.checked ? Math.min(customer?.store_credit ?? 0, gross - value) : 0;
        return { points, value, credit, due: gross - value - credit };
    }

    function showSummaryMoney(element: HTMLElement, value: number, deduction = false): void {
        const sign = deduction ? '−' : '';
        if (orderLayout) {
            showSplitMoney(element, (deduction ? '-' : '') + idr.format(value), 'register-summary-money');
            element.classList.toggle('is-deduction', deduction);
        } else {
            element.textContent = sign + money(value);
        }
    }

    function cashReceived(): number {
        const value = cash.value.trim().replace(/^Rp\s*/i, '');
        if (!/^\d+$|^\d{1,3}(?:\.\d{3})+$/.test(value)) return NaN;
        const amount = Number(value.replaceAll('.', ''));
        return Number.isSafeInteger(amount) ? amount : NaN;
    }

    function formatCashReceived(): number {
        const amount = cashReceived();
        if (Number.isSafeInteger(amount)) cash.value = idr.format(amount);
        return amount;
    }

    function updateTotals(): void {
        timing.disabled = resumedOpen || (mode === 'cafe' && timingPolicy !== 'cashier-choice');
        const optionalTable = canLeaveTableUnassigned();
        tableField.hidden = service.value !== 'dine-in' || (optionalTable && table.options.length <= 1);
        const label = optionalTable ? 'Table (optional)' : 'Table';
        if (tableLabel.textContent !== label) tableLabel.textContent = label;
        clearCash.hidden = cash.value === '';
        const gross = total();
        const { points, value, credit, due } = accountPayment(gross);
        const covered = due === 0 && value + credit > 0;
        root.toggleAttribute('data-register-balance-covered', covered);
        const applied = get<HTMLElement>('[data-register-account-applied]');
        applied.hidden = value + credit === 0;
        applied.textContent = [
            points > 0 ? `${idr.format(points)} points · ${money(value)}` : '',
            credit > 0 ? `Store credit · ${money(credit)}` : '',
        ].filter(Boolean).join(' · ');
        const itemCount = root.querySelector<HTMLElement>('[data-register-item-count]');
        if (itemCount) itemCount.textContent = idr.format([...cartLines.values()].reduce((sum, line) => sum + line.quantity, 0));
        showSummaryMoney(get<HTMLElement>('[data-register-total]'), due);
        const tax = [...cartLines.values()].reduce((sum, line) => sum + lineTax(line), 0);
        showSummaryMoney(get<HTMLElement>('[data-register-tax-total]'), tax);
        get<HTMLElement>('[data-register-tax-row]').hidden = !orderLayout && tax === 0;
        const discount = [...cartLines.values()].reduce((sum, line) =>
            sum + (line.product.base_price - line.product.price) * line.quantity, 0);
        const manualDiscount = [...cartLines.values()].reduce((sum, line) =>
            sum + (beforeManualDiscount(line) - unitPrice(line)) * line.quantity, 0);
        get<HTMLElement>('[data-register-discounts]').hidden = !orderLayout && discount + manualDiscount <= 0;
        get<HTMLElement>('[data-register-manual-discount-row]').hidden = manualDiscount <= 0;
        showSummaryMoney(get<HTMLElement>('[data-register-manual-discount]'), manualDiscount, true);
        showSummaryMoney(get<HTMLElement>('[data-register-subtotal]'), gross + discount + manualDiscount - (taxInclusive ? 0 : tax));
        showSummaryMoney(get<HTMLElement>('[data-register-discount]'), discount, discount > 0);
        const cashDue = root.querySelector<HTMLElement>('[data-register-cash-due]');
        const received = cashReceived() || 0;
        const unpaid = Math.max(0, due - received);
        if (cashDue) showSummaryMoney(cashDue, unpaid);
        showSplitMoney(get<HTMLElement>('[data-register-invoice-balance]'), idr.format(unpaid), 'register-summary-money');
        addPayment.disabled = !splitSelected && (due <= 0 || unpaid === 0);
        exactCash.disabled = splitSelected;
        get<HTMLElement>('.register-cash-balances').hidden = splitSelected;
        showSummaryMoney(get<HTMLElement>('[data-register-change]'), Math.max(0, received - due));
        const blocked = cartLines.size === 0 || pendingScans > 0;
        const paymentBlocked = tabPayment !== null && tabPayment.status !== 'available';
        hold.disabled = blocked || paymentBlocked
            || (resumedId === null && !beforeLeaving() && root.hasAttribute('data-register-no-new-held-orders'))
            || root.hasAttribute(resumedId === null ? 'data-register-no-hold' : 'data-register-no-held-edit');
        refresh.disabled = blocked;
        clearCart.disabled = pendingScans > 0 || (cartLines.size === 0 && resumedId === null);
        cancelSavedOrderButton.hidden = resumedId === null;
        cancelSavedOrderButton.disabled = pendingScans > 0 || paymentBlocked || root.hasAttribute('data-register-no-held-discard');
        get<HTMLButtonElement>('[data-register-quote]').disabled = blocked || root.hasAttribute('data-register-no-quotation');
        const needsKitchenOrder = beforeLeaving() && !resumedOpen;
        root.toggleAttribute('data-register-needs-kitchen-order', needsKitchenOrder);
        complete.disabled = blocked || needsKitchenOrder || paymentBlocked || root.hasAttribute('data-register-sales-readonly');
        hold.textContent = beforeLeaving() ? 'Save order for kitchen' : 'Hold';
        mobileHold.disabled = hold.disabled;
        mobileHold.textContent = hold.textContent;
        mobileReview.disabled = paymentBlocked || (!catalogLayout && complete.disabled);
        mobileComplete.disabled = complete.disabled;
        reviewPayment.disabled = blocked || paymentBlocked;
        reviewSendKitchen.disabled = hold.disabled;
        syncPaymentReview();
        get<HTMLElement>('[data-register-mobile-total]').textContent = money(due);
    }

    const discountMode = get<HTMLSelectElement>('#register-discount-mode');
    const discountModeField = get<HTMLElement>('[data-register-discount-mode-field]');

    function limitQuantityInput(input: HTMLInputElement, maximum?: () => number): void {
        let lastValue = input.value;
        input.oninput = () => {
            if (maximum) input.max = String(maximum());
            const value = input.value;
            if (input.validity.badInput || (value !== '' && (!/^\d+$/.test(value) || input.validity.rangeOverflow))) {
                input.value = lastValue;
                return;
            }
            lastValue = value;
        };
        input.onchange = () => { lastValue = input.value; };
    }

    function editLineValue(trigger: HTMLButtonElement, label: string, value: number, min: number, max: number, apply: (value: number) => void, step = 1, discount = false): void {
        const limitHint = get<HTMLElement>('#register-line-limit');
        limitHint.hidden = discount;
        if (discount) {
            lineEditorInput.removeAttribute('aria-describedby');
        } else {
            limitHint.textContent = `Max quantity: ${max}`;
            lineEditorInput.setAttribute('aria-describedby', limitHint.id);
        }
        discountModeField.hidden = !discount;
        discountMode.disabled = !discount;
        lineEditorInput.inputMode = step === 1 ? 'numeric' : 'decimal';
        get<HTMLElement>('#register-line-editor-title').textContent = label;
        lineEditorInput.step = String(step);
        lineEditorInput.min = String(min);
        lineEditorInput.max = String(max);
        lineEditorInput.value = String(value);
        lineEditorInput.oninput = lineEditorInput.onchange = null;
        if (!discount) limitQuantityInput(lineEditorInput);
        lineEditor.returnValue = '';
        const row = trigger.closest('.register-cart-line');
        lineEditor.onclose = () => {
            row?.classList.remove('is-editing');
            if (lineEditor.returnValue === 'apply') apply(lineEditorInput.valueAsNumber);
        };
        lineEditor.showModal();
        row?.classList.add('is-editing');
        const anchor = trigger.getBoundingClientRect();
        const { width, height } = lineEditor.getBoundingClientRect();
        const left = Math.min(Math.max(8, anchor.left + (anchor.width - width) / 2), window.innerWidth - width - 8);
        const top = anchor.bottom + height + 16 <= window.innerHeight ? anchor.bottom + 8 : anchor.top - height - 8;
        lineEditor.style.left = `${left}px`;
        lineEditor.style.top = `${Math.max(8, top)}px`;
        lineEditorInput.select();
    }

    function editDiscount(trigger: HTMLButtonElement, line: CartLine, update: () => void): void {
        const base = beforeManualDiscount(line);
        const saving = base - unitPrice(line);
        const rate = line.discountAmount === undefined ? line.discount : base ? saving * 100 / base : 0;
        const percentage = line.discountAmount === undefined || line.discountAmount === 0;
        discountMode.value = percentage ? 'percentage' : 'fixed';
        discountMode.onchange = () => {
            const percent = discountMode.value === 'percentage';
            lineEditorInput.step = percent ? '0.01' : '1';
            lineEditorInput.max = String(percent ? 100 : base);
            lineEditorInput.inputMode = percent ? 'decimal' : 'numeric';
            lineEditorInput.value = String(percent ? Number(rate.toFixed(2)) : saving);
            lineEditorInput.select();
        };
        editLineValue(trigger, 'Discount per unit', percentage ? rate : saving, 0, percentage ? 100 : base, (value) => {
            const percent = discountMode.value === 'percentage';
            line.discount = percent ? value : 0;
            line.discountAmount = percent ? undefined : value;
            update();
        }, percentage ? .01 : 1, true);
    }

    function showLineMoney(element: HTMLElement, value: number): void {
        showSplitMoney(element, idr.format(value), 'register-line-money');
    }

    function showSplitMoney(element: HTMLElement, amount: string, className: string): void {
        element.replaceChildren(
            textElement('span', 'Rp ', 'register-money-symbol'),
            textElement('span', amount, 'register-money-value'),
        );
        element.classList.add(className);
    }

    function renderCart(): void {
        const onPhone = phone.matches || catalogLayout;
        cart.replaceChildren(...[...cartLines.entries()].map(([key, line]) => {
            const row = document.createElement('li');
            row.className = 'register-cart-line';
            const top = document.createElement('div');
            top.className = 'register-line-heading';
            const quantity = document.createElement('input');
            quantity.type = 'number';
            quantity.min = '1';
            quantity.max = '99999';
            quantity.inputMode = 'numeric';
            quantity.value = String(line.quantity);
            quantity.setAttribute('aria-label', `Quantity for ${line.product.name}`);
            const taxAmount = textElement('span', '', 'register-line-tax');
            const updateLineTax = () => showLineMoney(taxAmount, lineTax(line));
            updateLineTax();
            const subtotal = textElement('strong', '', 'register-line-amount');
            showLineMoney(subtotal, lineTotal(line));
            quantity.addEventListener('change', () => {
                const changed = quantity.valueAsNumber;
                const limit = quantityLimit(line.product, line);
                if (Number.isInteger(changed) && changed >= 1 && (changed <= limit || changed < line.quantity)) {
                    line.quantity = changed;
                    showLineMoney(subtotal, lineTotal(line));
                    updateLineTax();
                    updateTotals();
                } else if (changed > limit && changed !== line.quantity) {
                    notify(`Only ${limit} available for ${line.product.name} in this line.`, true);
                }
                quantity.value = String(line.quantity);
            });
            limitQuantityInput(quantity, () => Math.max(quantityLimit(line.product, line), line.quantity - 1));
            const remove = button('', () => {
                cartLines.delete(key);
                renderCart();
                if (!onPhone) search.focus();
            }, 'register-remove-line');
            remove.setAttribute('aria-label', `Remove ${line.product.name}`);
            remove.append(trashIcon());
            const price = textElement('span', '', 'register-line-unit-price');
            showLineMoney(price, beforeManualDiscount(line));
            let updateDiscount = () => {};
            const name = textElement('strong', line.product.name);
            const itemDetails = document.createElement('details');
            if (onPhone) {
                top.classList.add('register-mobile-line');
                const quantityControls = textElement('div', '', 'register-mobile-quantity');
                const step = (delta: number) => {
                    quantity.value = String(Math.min(99999, Math.max(1, line.quantity + delta)));
                    quantity.dispatchEvent(new Event('change'));
                };
                const decrease = button('−', () => step(-1), 'register-secondary');
                const increase = button('+', () => step(1), 'register-secondary');
                const syncQuantityButtons = () => {
                    decrease.disabled = line.quantity <= 1;
                    increase.disabled = line.quantity >= Number(quantity.max);
                };
                quantity.addEventListener('change', syncQuantityButtons);
                syncQuantityButtons();
                decrease.setAttribute('aria-label', `Decrease quantity for ${line.product.name}`);
                increase.setAttribute('aria-label', `Increase quantity for ${line.product.name}`);
                quantityControls.append(decrease, quantity, increase);
                top.append(name, subtotal, quantityControls, remove);
                itemDetails.className = 'register-mobile-item-details';
                itemDetails.append(textElement('summary', 'Item details'));
                const detailsRow = (label: string, value: HTMLElement) => {
                    const detail = textElement('div', '', 'register-mobile-item-detail');
                    detail.append(textElement('span', label), value);
                    itemDetails.append(detail);
                };
                detailsRow('Unit price', price);
                detailsRow('Tax', taxAmount);
                if (orderLayout) {
                    const discount = button('', () => editDiscount(discount, line, updateDiscount), 'register-text register-cell-edit');
                    discount.disabled = root.hasAttribute('data-register-no-discount');
                    updateDiscount = () => {
                        const saving = beforeManualDiscount(line) - unitPrice(line);
                        discount.textContent = money(saving);
                        showLineMoney(subtotal, lineTotal(line));
                        updateLineTax();
                        updateTotals();
                    };
                    updateDiscount();
                    detailsRow('Discount per unit', discount);
                }
            } else {
                top.append(name, price);
                const quantityEdit = button(String(line.quantity), () => {
                    const limit = quantityLimit(line.product, line);
                    if (!limit) {
                        notify(`No stock is available for ${line.product.name} in this line. Remove the item or adjust another line.`, true);
                        return;
                    }
                    editLineValue(quantityEdit, 'Quantity', Math.min(line.quantity, limit), 1, limit, (value) => {
                        if (cartLines.get(key) !== line) return;
                        quantity.value = String(value);
                        quantity.dispatchEvent(new Event('change'));
                        quantityEdit.textContent = String(line.quantity);
                    });
                }, 'register-text register-cell-edit');
                quantityEdit.setAttribute('aria-label', `Edit quantity for ${line.product.name}`);
                top.append(quantityEdit);
            }
            if (!onPhone && orderLayout) {
                top.classList.add('register-line-two-rows');
                const amount = button('', () => editDiscount(amount, line, updateDiscount), 'register-text register-cell-edit');
                amount.disabled = root.hasAttribute('data-register-no-discount');
                amount.setAttribute('aria-label', `Edit discount per unit for ${line.product.name}`);
                updateDiscount = () => {
                    showLineMoney(amount, beforeManualDiscount(line) - unitPrice(line));
                    showLineMoney(subtotal, lineTotal(line));
                    updateLineTax();
                    updateTotals();
                };
                amount.classList.add('register-line-discount-amount');
                updateDiscount();
                top.append(amount);
                top.append(
                    textElement('small', [line.product.category ?? 'Uncategorized', line.product.code].filter(Boolean).join(' | '), 'register-line-category'),
                );
            }
            if (!onPhone) top.append(subtotal, remove);
            row.append(top);
            if (onPhone) row.append(itemDetails);
            if (line.product.modifiers.length > 0 && (mode === 'cafe' || line.modifiers.length > 0)) {
                const options = document.createElement('details');
                options.className = 'register-modifiers';
                options.open = line.modifiers.length > 0;
                options.append(textElement('summary', 'Modifiers'));
                if (line.quantity > 1) {
                    options.append(button('Split one unit for different options', () => {
                        if (cartLines.size >= 50) {
                            notify('This order already contains 50 lines.', true);
                            return;
                        }
                        line.quantity--;
                        cartLines.set(nextLine++, { product: line.product, quantity: 1, discount: line.discount, discountAmount: line.discountAmount, modifiers: [...line.modifiers] });
                        renderCart();
                    }, 'register-text'));
                }
                for (const modifier of line.product.modifiers) {
                    const label = document.createElement('label');
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.checked = line.modifiers.includes(modifier.id);
                    checkbox.addEventListener('change', () => {
                        if (checkbox.checked && line.modifiers.length >= 12) {
                            checkbox.checked = false;
                            return;
                        }
                        line.modifiers = checkbox.checked
                            ? [...line.modifiers, modifier.id] : line.modifiers.filter((id) => id !== modifier.id);
                        if (line.discountAmount !== undefined) {
                            line.discountAmount = Math.min(line.discountAmount, beforeManualDiscount(line));
                        }
                        showLineMoney(price, beforeManualDiscount(line));
                        showLineMoney(subtotal, lineTotal(line));
                        updateDiscount();
                        updateTotals();
                    });
                    label.append(checkbox, textElement('span', `${modifier.name} · +${money(modifier.price)}`));
                    options.append(label);
                }
                (onPhone ? itemDetails : row).append(options);
            }
            return row;
        }));
        emptyCart.hidden = cartLines.size > 0;
        updateTotals();
    }

    function updateCustomer(person: Customer | null): void {
        const pricingChanged = customer?.price_tier_id !== person?.price_tier_id;
        customer = person;
        if (pricingChanged) {
            productRequest?.abort();
            currentProducts = [];
            renderProducts();
            if (!catalogResults.hidden) void lookup();
        }
        redeemPoints.checked = useCredit.checked = false;
        const points = person?.loyalty_points ?? 0;
        const credit = person?.store_credit ?? 0;
        customerAccount.hidden = points === 0 && credit === 0;
        redeemPoints.disabled = points === 0;
        useCredit.disabled = credit === 0;
        get<HTMLElement>('[data-register-points-balance]').textContent = `(${idr.format(points)} available)`;
        get<HTMLElement>('[data-register-credit-balance]').textContent = `(${money(credit)} available)`;
        updateTotals();
        window.clearTimeout(customerTimer);
        customerRequest?.abort();
        customerSearch.value = person?.name ?? '';
        customerSearch.readOnly = person !== null;
        clearCustomer.disabled = person === null;
        customerResults.replaceChildren();
    }

    for (const control of [redeemPoints, useCredit]) {
        control.addEventListener('change', () => {
            if (accountPayment().due === 0 && splitSelected) setSplitPayment(false);
            updateTotals();
        });
    }

    function cartSnapshot(): SavedLine[] {
        return [...cartLines.values()].map((line) => ({
            item: line.product.id, quantity: line.quantity, discount: line.discount,
            discount_amount: line.discountAmount, modifiers: line.modifiers,
        }));
    }

    async function applyCustomer(person: Customer | null): Promise<void> {
        if (customer?.price_tier_id !== person?.price_tier_id && cartLines.size > 0) {
            await refreshLines(cartSnapshot(), 'Cart repriced for the selected customer.', person);
        }
        updateCustomer(person);
    }

    async function lookupCustomers(): Promise<void> {
        customerRequest?.abort();
        const q = customerSearch.value.trim();
        customerResults.replaceChildren();
        if (q.length < 2 || customer) return;
        const controller = new AbortController();
        customerRequest = controller;
        try {
            const url = new URL(endpoint.customers);
            url.searchParams.set('q', q);
            const found = await request<Customer[]>(url, { signal: controller.signal });
            if (controller.signal.aborted || customerSearch.value.trim() !== q || customer) return;
            if (found.length === 1) {
                void withLoader('Selecting customer…', async () => {
                    await applyCustomer(found[0]);
                    if (found[0].sale_message) notify(found[0].sale_message, false, undefined, 'order');
                });
                return;
            }
            customerResults.replaceChildren(...found.map((person) => {
                const row = document.createElement('li');
                row.append(button(person.name, () => void withLoader('Selecting customer…', async () => {
                    await applyCustomer(person);
                    customerSearch.focus();
                    if (person.sale_message) notify(person.sale_message, false, undefined, 'order');
                }), 'register-text register-customer-result'));
                return row;
            }));
            if (!found.length) customerResults.append(textElement('li', 'No matching customers.'));
        } catch (failure) {
            if (!controller.signal.aborted) {
                customerResults.replaceChildren(textElement('li', failure instanceof Error ? failure.message : 'Search failed.'));
            }
        }
    }

    function syncPaymentFields(): void {
        const isCash = payment.value === 'cash';
        const method = splitSelected ? secondPayment.value : payment.value;
        const invoicing = splitSelected && method === 'invoice';
        const isCard = method === 'card';
        const isTransfer = method === 'transfer';
        const isQris = method === 'qris';
        const needsReference = isCard || isTransfer || isQris;
        get<HTMLElement>('[data-register-provider-row]').hidden = isQris;
        (splitSelected && needsReference ? invoicePayment : cardSlot).append(cardFields);
        cardFields.hidden = !needsReference;
        cardReference.disabled = !needsReference;
        cardReference.placeholder = isTransfer ? 'e.g. TRX-085412' : isQris ? 'e.g. QR-085412' : 'e.g. EDC-085412';
        get<HTMLElement>('[data-register-reference-label]').textContent = isTransfer ? 'Transfer reference (optional)' : isQris ? 'QRIS reference (optional)' : 'Terminal reference (optional)';
        get<HTMLElement>('[data-register-provider-label]').textContent = isTransfer ? 'Receiving bank (optional)' : 'Terminal bank / provider (optional)';
        get<HTMLElement>('[data-register-card-network-row]').hidden = !isCard;
        cardReference.value = cardProvider.value = cardNetwork.value = '';
        get<HTMLElement>('[data-register-cash-fields]').hidden = !isCash;
        get<HTMLElement>('[data-register-add-payment-row]').hidden = !isCash || secondPayment.options.length === 0;
        get<HTMLElement>('[data-register-gift-fields]').hidden = method !== 'gift-card';
        get<HTMLElement>('[data-register-external-confirm]').hidden = !['card', 'qris', 'transfer'].includes(method);
        get<HTMLElement>('[data-register-invoice-date-row]').hidden = !invoicing;
        invoiceDate.disabled = !invoicing;
        externalPayment.checked = false;
    }

    function setSplitPayment(selected: boolean): void {
        splitSelected = selected;
        invoicePayment.hidden = !selected;
        addPayment.textContent = selected ? 'Remove added payment' : '+ Add payment';
        addPayment.setAttribute('aria-expanded', String(selected));
        if (!selected) {
            invoiceDate.value = '';
            secondPayment.selectedIndex = 0;
        }
        syncPaymentFields();
    }

    function updatePayment(): void {
        setSplitPayment(false);
        updateTotals();
    }

    function order(quotation = false) {
        if (!quotation) {
            for (const line of cartLines.values()) {
                if (line.quantity > quantityLimit(line.product, line)) {
                    throw new Error(`There is not enough stock for ${line.product.name}. Adjust the quantity before continuing.`);
                }
            }
        }
        if (!quotation && mode === 'cafe' && service.value === 'dine-in' && !canLeaveTableUnassigned() && !table.value.trim()) {
            table.focus();
            throw new Error(table.disabled ? 'Configure café tables in Store settings first.' : 'Select a table for dine-in.');
        }
        if (!quotation && sharedCapacity()) {
            if (!seatingLoaded) throw new Error('Wait for the register to check the table’s available seats.');
            if (!resumedOpen && guests.max === '0') throw new Error('This table has no seats available.');
            if (!resumedOpen && existingGroups && !newGroup) {
                throw new Error('Click Refresh seats to open an existing order or start a new group.');
            }
            if (!guests.value || !guests.validity.valid) {
                guests.focus();
                throw new Error('Enter a guest count within the available seats.');
            }
        }
        return {
            mode, service: service.value, timing: timing.value, table: table.value.trim() || null, customer_id: customer?.id ?? null,
            guests: sharedCapacity() ? guests.valueAsNumber : null, new_group: newGroup,
            order_name: orderName.value.trim() || null, notes: note.value, receipt_note: receiptNote.checked, hold_id: resumedId, quotation_id: quotationId,
            lines: [...cartLines.values()].map((line) => ({ item: line.product.id, quantity: line.quantity, discount: line.discount, discount_amount: line.discountAmount, modifiers: line.modifiers })),
        };
    }

    function resetOrder(): void {
        stopTrackingTabPayment();
        setPaymentExpanded(false);
        cartLines.clear();
        quotationId = null;
        resumedId = null;
        setResumedPrintOrder(null);
        resumedOpen = false;
        service.disabled = false;
        table.disabled = table.options.length <= 1;
        saleToken = crypto.randomUUID();
        holdToken = crypto.randomUUID();
        updateCustomer(null);
        get<HTMLInputElement>('[data-register-approval-reason]').value = '';
        table.value = '';
        resetSeating();
        service.value = 'dine-in';
        setDefaultTiming();
        setMode(fixedMode ?? mode);
        cash.value = '';
        giftCode.value = '';
        note.value = '';
        orderName.value = '';
        receiptNote.checked = false;
        syncCommentDisclosure();
        orderBody.scrollTop = 0;
        payment.value = root.dataset.defaultPayment ?? 'cash';
        updatePayment();
        renderCart();
    }

    async function refreshLines(lines: SavedLine[], restoring: boolean | string = false, person: Customer | null = customer): Promise<void> {
        const url = productUrl(person);
        for (const item of new Set(lines.map((line) => line.item))) url.searchParams.append('ids[]', String(item));
        const live = await request<Product[]>(url);
        const unavailable: string[] = [];
        const updated = new Map<number, CartLine>();
        for (const line of lines) {
            const product = live.find((candidate) => candidate.id === Number(line.item));
            if (!product) {
                unavailable.push([...cartLines.values()].find((entry) => entry.product.id === Number(line.item))?.product.name ?? `Item #${line.item}`);
                continue;
            }
            const selected = (line.modifiers ?? []).map(Number);
            const modifiers = selected.filter((id) => product.modifiers.some((modifier) => modifier.id === id));
            if (modifiers.length !== selected.length) unavailable.push(`${product.name} options`);
            const restored = { product, quantity: Number(line.quantity), discount: Number(line.discount ?? 0), modifiers,
                discountAmount: line.discount_amount == null ? undefined : Number(line.discount_amount) };
            if (restored.discountAmount !== undefined && restored.discountAmount > beforeManualDiscount(restored)) {
                restored.discountAmount = 0;
                unavailable.push(`${product.name} discount`);
            }
            updated.set(nextLine++, restored);
        }
        cartLines.clear();
        updated.forEach((line, id) => cartLines.set(id, line));
        renderCart();
        notify(unavailable.length
            ? `Unavailable and removed: ${unavailable.join(', ')}. Review the order before paying.`
            : typeof restoring === 'string' ? restoring : restoring ? 'Held order loaded.' : 'Cart prices refreshed.',
            unavailable.length > 0, 4_000, restoring === true ? 'restored' : undefined);
    }

    const discardDialog = get<HTMLDialogElement>('[data-register-discard-dialog]');
    const discardSubmit = get<HTMLButtonElement>('[data-register-discard-submit]');
    const discardBack = get<HTMLButtonElement>('[data-register-discard-back]');
    const discardError = get<HTMLElement>('[data-register-discard-error]');
    let confirmHeldAction: (() => Promise<void>) | null = null;

    function filterHeldOrders(): void {
        const query = heldSearch.value.trim().toLowerCase().replace(/\s+/g, ' ');
        const orderNumber = query.replace(/^#\s*/, '');
        let hasMatches = false;
        for (const row of heldList.rows) {
            const matchesTable = !query.startsWith('#') && row.dataset.tableSearch?.includes(query);
            row.hidden = !!query && row.dataset.orderNumber !== orderNumber && !matchesTable;
            hasMatches ||= !row.hidden;
        }
        heldResults.hidden = !hasMatches;
        heldSearchStatus.textContent = hasMatches ? ''
            : query ? 'No orders match that table or order number.' : 'No open or held orders.';
    }

    discardBack.addEventListener('click', () => discardDialog.close());
    discardDialog.addEventListener('cancel', (event) => {
        if (discardSubmit.disabled) event.preventDefault();
    });
    discardDialog.querySelector('form')!.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!confirmHeldAction || discardSubmit.disabled || saving) return;
        discardSubmit.disabled = discardBack.disabled = true;
        discardError.hidden = true;
        try {
            await confirmHeldAction();
            discardDialog.close();
            if (heldDialog.open) heldDialog.querySelector<HTMLButtonElement>('button')?.focus();
        } catch (failure) {
            discardError.textContent = failure instanceof Error ? failure.message : 'Could not update this order.';
            discardError.hidden = false;
        } finally {
            discardSubmit.disabled = discardBack.disabled = false;
        }
    });

    function showHeldConfirmation(title: string, message: string, action: string, callback: () => Promise<void>, destructive = false): void {
        confirmHeldAction = callback;
        get<HTMLElement>('#register-discard-title').textContent = title;
        get<HTMLElement>('#register-discard-message').textContent = message;
        discardSubmit.textContent = action;
        discardSubmit.classList.toggle('register-danger-button', destructive);
        discardError.hidden = true;
        discardDialog.showModal();
    }

    async function resumeHeldOrder(id: number): Promise<void> {
        const saved = await request<ResumedOrder>(`${endpoint.holds}/${id}`);
        await refreshLines(saved.lines, true, saved.customer);
        stopTrackingTabPayment();
        if (root.hasAttribute('data-register-reviewing-payment')) setPaymentExpanded(false);
        if (root.hasAttribute('data-mobile-checkout')) showMobileCheckout(false);
        quotationId = saved.quotation_id ?? null;
        resumedId = saved.id;
        setResumedPrintOrder(saved);
        resumedOpen = saved.open;
        saleToken = crypto.randomUUID();
        holdToken = crypto.randomUUID();
        if (saved.open && saved.mode === 'cafe') {
            tabPayment = { id: saved.id, token: saleToken, status: saved.payment_in_progress ? 'in_progress' : 'available', ownsLock: false, version: 0 };
            scheduleTabPaymentCheck(tabPayment);
        }
        setMode(saved.mode);
        service.value = saved.service ?? 'dine-in';
        timing.value = saved.timing ?? 'when-ordering';
        table.value = saved.table ?? '';
        newGroup = false;
        guests.value = saved.guests?.toString() ?? '';
        void refreshSeating();
        service.disabled = resumedOpen;
        table.disabled = (resumedOpen && !!table.value) || table.options.length <= 1;
        updateTotals();
        if (saved.table && !table.value) {
            table.value = '';
            notify('The original table is unavailable. Select a table before continuing.', true);
        }
        note.value = saved.notes ?? '';
        orderName.value = saved.order_name ?? '';
        receiptNote.checked = saved.receipt_note;
        syncCommentDisclosure();
        cash.value = '';
        setSplitPayment(false);
        updateTotals();
        giftCode.value = '';
        updatePayment();
        updateCustomer(saved.customer);
        if (heldDialog.open) heldDialog.close();
    }

    function setResumedPrintOrder(order: ResumedOrder | null): void {
        resumedPrintOrder = order?.current_summary || order?.prints?.length ? order : null;
        resumedReprint.hidden = !resumedPrintOrder;
    }

    function showHeldReprints(record: ResumedOrder): void {
        currentSummary.hidden = !record.current_summary;
        if (record.current_summary) currentSummaryLink.href = record.current_summary;
        else currentSummaryLink.removeAttribute('href');
        renderHeldReprints(record, reprintOrder, reprintRounds);
        reprintDialog.showModal();
        positionOrderDialog(reprintDialog);
    }

    function renderHeldReprints(record: HeldPrintOrder, orderLabel: HTMLElement, rounds: HTMLElement): void {
        orderLabel.textContent = `#${record.id} · ${record.order_name || record.title}`;
        rounds.replaceChildren(...record.prints.map(print => {
            const round = textElement('section', '', 'register-reprint-round');
            const links = textElement('div', '', 'register-held-actions');
            round.append(textElement('h3', print.label), links);
            const kitchenLabel = print.cancellation ? 'Print cancellation ticket' : 'Kitchen ticket';
            for (const [label, href] of [[kitchenLabel, print.kitchen], ['Customer slip', print.customer_slip]]) {
                if (!href) continue;
                const link = document.createElement('a');
                link.className = 'register-print-receipt';
                link.textContent = label;
                link.href = href;
                link.target = '_blank';
                link.rel = 'noopener';
                link.setAttribute('aria-label', `${print.label}: ${label}`);
                links.append(link);
            }
            return round;
        }));
    }

    function showHeldOrderList(): void {
        stopCancelledSearch();
        heldTitle.textContent = 'Open / held orders';
        heldTable.hidden = false;
        heldReprintView.hidden = true;
        heldReprintBack.hidden = true;
        cancelledTabs.hidden = false;
        cancelledView.hidden = true;
    }

    function showHeldPrintView(record: HeldPrintOrder, title: string, trigger: HTMLButtonElement | null): void {
        heldListTrigger = trigger;
        renderHeldReprints(record, heldReprintOrder, heldReprintRounds);
        heldTitle.textContent = title;
        heldTable.hidden = true;
        cancelledTabs.hidden = true;
        heldReprintView.hidden = false;
        heldReprintBack.hidden = false;
        heldReprintBack.focus();
    }

    function cancelSavedOrder(id: number): Promise<{ kitchen_cancellation: string | null }> {
        return request(`${endpoint.holds}/${id}`, { method: 'DELETE' });
    }

    function stopCancelledSearch(): void {
        window.clearTimeout(cancelledSearchTimer);
        cancelledRequest?.abort();
    }

    async function loadCancelledTabs(): Promise<void> {
        stopCancelledSearch();
        const controller = new AbortController();
        cancelledRequest = controller;
        const url = new URL(endpoint.holds, window.location.href);
        url.searchParams.set('status', 'cancelled');
        const search = cancelledSearch.value.trim();
        if (search) url.searchParams.set('search', search);
        cancelledResults.hidden = true;
        cancelledStatus.textContent = 'Loading cancelled tabs…';
        try {
            const tabs = await request<CancelledTab[]>(url, { signal: controller.signal });
            if (controller.signal.aborted) return;
            cancelledList.replaceChildren(...tabs.map(tab => {
                const row = document.createElement('tr');
                row.append(textElement('td', `#${tab.id}`), textElement('td', tab.title), textElement('td', tab.cancelled_at));
                const link = document.createElement('a');
                link.textContent = 'Reprint cancellation ticket';
                link.href = tab.kitchen_cancellation;
                link.target = '_blank';
                link.rel = 'noopener';
                row.insertCell().append(link);
                return row;
            }));
            cancelledResults.hidden = !tabs.length;
            cancelledStatus.textContent = tabs.length === 50 ? 'Showing the 50 most recent matches.'
                : tabs.length ? '' : 'No cancelled tabs found.';
        } catch (failure) {
            if (controller.signal.aborted) return;
            cancelledStatus.textContent = failure instanceof Error ? failure.message : 'Could not load cancelled tabs.';
        }
    }

    async function showHeldOrders(): Promise<void> {
        const records = await request<HeldOrder[]>(endpoint.holds);
        heldList.replaceChildren(...records.map((record) => {
            const entry = document.createElement('tr');
            entry.dataset.orderNumber = String(record.id);
            if (record.table) entry.dataset.tableSearch = `${record.title} ${record.table}`.toLowerCase();
            const name = textElement('td', record.order_name || record.title);
            if (record.order_name && record.mode === 'cafe') {
                name.append(textElement('small', record.title, 'register-held-context'));
            }
            entry.append(textElement('td', `#${record.id}`), name,
                textElement('td', record.payment_in_progress ? 'Payment in progress' : record.open ? 'Open tab' : record.mode === 'cafe' ? 'Café' : 'Retail'),
                textElement('td', record.saved_at));
            const actions = textElement('div', '', 'register-held-actions');
            actions.append(
                button('Resume', () => {
                    if (saving) return;
                    if (cartLines.size) {
                        showHeldConfirmation('Replace current cart?', `Resume order #${record.id} · ${record.order_name || record.title} and replace the current cart.`, 'Resume order', () => resumeHeldOrder(record.id));
                    } else {
                        void withLoader('Loading held order…', () => resumeHeldOrder(record.id));
                    }
                }),
                button(record.open ? 'Cancel tab' : 'Discard', () => {
                    const label = `Order #${record.id} · ${record.order_name || record.title}`;
                    showHeldConfirmation(
                        record.open ? 'Cancel open tab?' : 'Discard held order?',
                        record.mode === 'cafe' ? `${label}. A kitchen cancellation ticket will be available after confirmation.` : label,
                        record.open ? 'Cancel tab' : 'Discard order',
                        async () => {
                            const result = await cancelSavedOrder(record.id);
                            if (resumedId === record.id) resetOrder();
                            entry.remove();
                            filterHeldOrders();
                            void refreshSeating();
                            if (result.kitchen_cancellation) {
                                showHeldPrintView({
                                    ...record,
                                    prints: [{
                                        label: 'Full cancellation', cancellation: true,
                                        kitchen: result.kitchen_cancellation, customer_slip: null,
                                    }],
                                }, 'Order cancelled', null);
                            }
                        },
                        true,
                    );
                }, 'register-text register-destructive'),
            );
            if (record.prints?.length) {
                const reprint = button('Reprint', () => showHeldPrintView(record, 'Reprint order', reprint));
                actions.append(reprint);
            }
            entry.insertCell().append(actions);
            return entry;
        }));
        heldListTrigger = null;
        heldSearch.value = '';
        showHeldOrderList();
        filterHeldOrders();
        if (!heldDialog.open) heldDialog.showModal();
    }

    get<HTMLFormElement>('[data-register-search]').addEventListener('submit', (event) => {
        event.preventDefault();
        void submitSearch();
    });
    search.addEventListener('input', () => {
        window.clearTimeout(productTimer);
        productRequest?.abort();
        const hasQuery = search.value.trim() !== '';
        showCatalog(hasQuery);
        if (!popupCatalog || hasQuery) productTimer = window.setTimeout(() => void lookup(true), 180);
    });
    search.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        void submitSearch();
    });

    search.addEventListener('keydown', (event) => {
        if ((popupCatalog || catalogResults.hasAttribute('data-register-search-list')) && event.key === 'ArrowDown' && !catalogResults.hidden) {
            const result = products.querySelector<HTMLButtonElement>('button:not(:disabled)');
            if (result) {
                event.preventDefault();
                result.focus();
            }
        }
    });
    catalogArea.addEventListener('keydown', (event) => {
        if ((popupCatalog || catalogResults.hasAttribute('data-register-search-list')) && !catalogPinned && event.key === 'Escape' && !catalogResults.hidden) {
            event.preventDefault();
            showCatalog(false);
            search.focus();
        }
    });

    const categoryPosition = root.querySelector<HTMLSelectElement>('#register-category-position');
    if (categoryPosition && !preview) {
        const defaultPosition = catalogResults.dataset.categoryPosition;
        const positionKey = `asdig-register-category-position-${root.dataset.user}`;
        try {
            const saved = localStorage.getItem(positionKey);
            if (saved === 'left' || saved === 'above') categoryPosition.value = saved;
        } catch { /* Browser storage is optional. */ }

        const applyCategoryPosition = () => {
            catalogResults.dataset.categoryPosition = categoryPosition.value || defaultPosition;
        };
        applyCategoryPosition();
        categoryPosition.addEventListener('change', () => {
            applyCategoryPosition();
            try {
                if (categoryPosition.value) localStorage.setItem(positionKey, categoryPosition.value);
                else localStorage.removeItem(positionKey);
            } catch { /* Browser storage is optional. */ }
        });
    }

    categoryToggle?.addEventListener('click', () => {
        categoryPanel.hidden = !categoryPanel.hidden;
        const visible = !categoryPanel.hidden;
        categoryToggle.setAttribute('aria-pressed', String(visible));
        categoryToggle.textContent = visible ? 'Hide categories' : 'Show categories';
        if (visible && popupCatalog) {
            showCatalog(true);
            void lookup();
        }
        if (!visible && category) {
            category = '';
            categoryButtons.forEach((control) => control.setAttribute('aria-pressed', String(!control.dataset.registerCategory)));
            void lookup();
        }
    });
    categoryButtons.forEach((control) => {
        control.addEventListener('click', () => {
            category = control.dataset.registerCategory ?? '';
            products.parentElement?.scrollTo({ top: 0 });
            categoryButtons.forEach((item) => {
                item.setAttribute('aria-pressed', String(item === control));
            });
            window.clearTimeout(productTimer);
            void lookup();
        });
    });
    const itemDialog = root.querySelector<HTMLDialogElement>('[data-register-item-dialog]');
    if (itemDialog) {
        const itemForm = itemDialog.querySelector('form')!;
        const itemSave = itemForm.querySelector<HTMLButtonElement>('[type="submit"]')!;
        const itemCancel = get<HTMLButtonElement>('[data-register-item-cancel]');
        const itemError = get<HTMLElement>('[data-register-item-error]');
        get<HTMLButtonElement>('[data-register-new-item]').addEventListener('click', () => {
            itemForm.reset();
            itemError.hidden = true;
            itemDialog.showModal();
        });
        itemCancel.addEventListener('click', () => itemDialog.close());
        itemDialog.addEventListener('cancel', (event) => {
            if (itemSave.disabled) event.preventDefault();
        });
        itemForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (itemSave.disabled) return;
            itemSave.disabled = itemCancel.disabled = true;
            itemError.hidden = true;
            try {
                const item = await request<{ name: string; code: string }>(itemForm.action, {
                    method: 'POST',
                    body: JSON.stringify(Object.fromEntries(new FormData(itemForm))),
                });
                itemDialog.close();
                search.value = item.code;
                category = '';
                root.querySelectorAll<HTMLElement>('[data-register-category]').forEach((control) => {
                    control.setAttribute('aria-pressed', String(control.dataset.registerCategory === ''));
                });
                search.focus();
                showCatalog(true);
                void lookup();
                notify(`Added ${item.name} to inventory.`, false, 4000);
            } catch (failure) {
                itemError.textContent = failure instanceof Error ? failure.message : 'Could not save the item.';
                itemError.hidden = false;
            } finally {
                itemSave.disabled = itemCancel.disabled = false;
            }
        });
    }

    const customerForm = get<HTMLFormElement>('[data-register-new-customer-form]');
    const customerError = get<HTMLElement>('[data-register-customer-error]');
    const customerCancel = get<HTMLButtonElement>('[data-register-cancel-customer]');
    const customerSave = customerForm.querySelector<HTMLButtonElement>('[type="submit"]')!;
    get<HTMLButtonElement>('[data-register-new-customer]').addEventListener('click', () => {
        customerForm.reset();
        customerError.hidden = true;
        const search = customer ? '' : customerSearch.value.trim();
        const field = /^\+?[\d\s().-]+$/.test(search) ? 'phone' : 'name';
        (customerForm.elements.namedItem(field) as HTMLInputElement).value = search.slice(0, field === 'phone' ? 40 : 150);
        customerDialog.showModal();
        positionOrderDialog(customerDialog);
        positionOrderDialog(cancelOrderDialog);
    });
    customerCancel.addEventListener('click', () => customerDialog.close());
    customerDialog.addEventListener('cancel', (event) => {
        if (customerSave.disabled) event.preventDefault();
    });
    customerForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (customerSave.disabled) return;
        customerSave.disabled = customerCancel.disabled = true;
        customerError.hidden = true;
        try {
            const person = await request<Customer>(customerForm.action, {
                method: 'POST',
                body: JSON.stringify(Object.fromEntries(new FormData(customerForm))),
            });
            customerDialog.close();
            await applyCustomer(person);
            clearCustomer.focus();
        } catch (failure) {
            customerError.textContent = failure instanceof Error ? failure.message : 'Could not save the customer.';
            customerError.hidden = false;
        } finally {
            customerSave.disabled = customerCancel.disabled = false;
        }
    });

    customerSearch.addEventListener('input', () => {
        clearCustomer.disabled = customerSearch.value === '';
        window.clearTimeout(customerTimer);
        customerRequest?.abort();
        customerResults.replaceChildren();
        customerTimer = window.setTimeout(() => void lookupCustomers(), 180);
    });
    clearCustomer.addEventListener('click', () => void withLoader('Clearing customer…', async () => {
        await applyCustomer(null);
        customerSearch.focus();
    }));
    root.querySelectorAll<HTMLButtonElement>('[data-register-mode]').forEach((control) => {
        control.addEventListener('click', () => setMode(control.dataset.registerMode === 'cafe' ? 'cafe' : 'retail'));
    });
    root.querySelectorAll<HTMLButtonElement>('[data-register-view]').forEach((control) => {
        control.addEventListener('click', () => setDisplay(control.dataset.registerView === 'grid' ? 'grid' : 'list'));
    });
    refreshSeats.addEventListener('click', () => void refreshSeating(true));
    table.addEventListener('change', () => resetSeating(true));
    timing.addEventListener('change', () => {
        resetSeating();
        updateTotals();
    });
    service.addEventListener('change', () => {
        setDefaultTiming();
        resetSeating();
        updateTotals();
    });
    payment.addEventListener('change', updatePayment);
    get<HTMLButtonElement>('[data-register-quote]').addEventListener('click', () => void withLoader('Saving quotation…', async () => {
        const result = await request<{ url: string }>(root.dataset.quote!, {
            method: 'POST',
            body: JSON.stringify({ ...order(true), token: crypto.randomUUID(), expected_total: total() }),
        });
        const link = get<HTMLAnchorElement>('[data-register-quotation-link]');
        link.href = result.url;
        link.hidden = false;
        notify('Quotation saved.', false, 4_000);
    }));
    const transactionMode = get<HTMLSelectElement>('[data-register-transaction-mode]');
    const transactionModeOrigin = document.createComment('Transaction mode');
    transactionMode.before(transactionModeOrigin);
    let openVerifiedReturn: ((reference?: string, exchanging?: boolean) => void) | undefined;
    {
        const stockDialog = get<HTMLDialogElement>('[data-register-stock-dialog]');
        type StockLine = { id: number; name: string; remaining: number; price: number; unit_price?: number; discount?: number | { amount: number } };
        const form = get<HTMLFormElement>('[data-register-stock-form]');
        const type = form.elements.namedItem('type') as HTMLSelectElement;
        const reference = form.elements.namedItem('reference') as HTMLInputElement;
        const notes = form.elements.namedItem('notes') as HTMLTextAreaElement;
        const lines = get<HTMLElement>('[data-stock-lines]');
        const message = get<HTMLElement>('[data-stock-status]');
        const supplier = get<HTMLElement>('[data-stock-supplier]');
        const source = get<HTMLElement>('[data-stock-source]');
        const submit = get<HTMLButtonElement>('[data-stock-submit]');
        const lookupButton = get<HTMLButtonElement>('[data-stock-lookup]');
        let stockToken = crypto.randomUUID();
        let busy = false;
        const productPicker = get<HTMLElement>('[data-stock-product]');
        const productResults = get<HTMLElement>('[data-stock-results]');
        const stockSearch = get<HTMLInputElement>('[data-stock-search]');
        const refundOptions = get<HTMLElement>('[data-stock-refund-options]');
        const exchange = form.elements.namedItem('exchange') as HTMLInputElement;
        const exchangeSummary = get<HTMLElement>('[data-stock-exchange-summary]');
        const refundReference = form.elements.namedItem('refund_reference') as HTMLInputElement;
        const found = get<HTMLElement>('[data-return-found]');
        const receiptSummary = get<HTMLElement>('[data-return-receipt]');
        const partial = get<HTMLButtonElement>('[data-return-partial]');
        const full = get<HTMLButtonElement>('[data-return-total]');
        const processReturn = get<HTMLButtonElement>('[data-return-process]');
        const returnModeOptions = get<HTMLElement>('[data-return-mode-options]');
        const instructions = get<HTMLElement>('[data-return-instructions]');
        const notesField = get<HTMLElement>('[data-stock-notes]');
        type ReturnSource = { items: StockLine[]; reference: string; customer: string | null; date: string; amount: number; previously_returned: number; payment: string | null; invoice_balance: number; points_redeemed?: boolean; pricing_customer?: Customer | null };
        const editor = get<HTMLElement>('[data-stock-editor]');
        const review = get<HTMLElement>('[data-return-review]');
        const reviewTitle = get<HTMLElement>('#return-review-title');
        const reviewItems = get<HTMLTableSectionElement>('[data-return-review-items]');
        const editReturn = get<HTMLButtonElement>('[data-return-edit]');
        const returnWorkspace = get<HTMLElement>('[data-register-return-workspace]');
        const returnSidebar = get<HTMLElement>('[data-register-return-sidebar]');
        const actionPanel = get<HTMLElement>('[data-stock-action-panel]');
        const stockHeading = get<HTMLElement>('#register-stock-title').parentElement!;
        const registerSummary = get<HTMLElement>('[data-return-register-summary]');
        const returnActions = get<HTMLElement>('[data-register-return-actions]');
        const cancelReturn = get<HTMLButtonElement>('[data-register-cancel-return]');
        const closeStock = get<HTMLButtonElement>('[data-stock-close]');
        let inReturnWorkspace = false;

        function leaveReturn(): void {
            if (busy) return;
            if (!inReturnWorkspace) {
                stockDialog.close();
                return;
            }
            inReturnWorkspace = false;
            form.append(stockHeading, editor, review, actionPanel);
            registerSummary.hidden = returnWorkspace.hidden = returnSidebar.hidden = returnActions.hidden = true;
            get<HTMLElement>('[data-return-columns]').hidden = true;
            root.removeAttribute('data-return-mode');
            closeStock.hidden = false;
            cancelReturn.textContent = 'Cancel return';
            transactionModeOrigin.after(transactionMode);
            transactionMode.value = 'sale';
            transactionMode.focus();
        }

        function enterReturnWorkspace(): void {
            if (inReturnWorkspace || !returnOnly) return;
            inReturnWorkspace = true;
            stockDialog.close();
            for (const control of form.querySelectorAll('input, select, textarea, button')) {
                control.setAttribute('form', form.id);
            }
            returnWorkspace.append(stockHeading, editor, review);
            returnSidebar.append(actionPanel);
            get<HTMLElement>('[data-return-columns]').hidden = false;
            processReturn.hidden = true;
            returnModeOptions.hidden = false;
            submit.hidden = false;
            get<HTMLElement>('#register-stock-title').textContent = 'Return mode';
            closeStock.hidden = true;
            lookupButton.before(transactionMode);
            transactionMode.value = 'return';
            root.setAttribute('data-return-mode', '');
            registerSummary.hidden = returnWorkspace.hidden = returnSidebar.hidden = returnActions.hidden = false;
            get<HTMLElement>('[data-return-register-customer]').textContent = returnSource?.customer ?? 'Walk-in';
            const paymentLabels: Record<string, string> = { cash: 'Cash', card: 'Card', qris: 'QRIS', transfer: 'Bank transfer', 'gift-card': 'Gift card', invoice: 'Invoice' };
            const method = returnSource?.payment;
            const label = (value: string) => paymentLabels[value] ?? value;
            get<HTMLElement>('[data-return-register-payment]').textContent = method?.startsWith('cash-')
                ? `Cash + ${label(method.slice(5))}` : method ? label(method) : '—';
            showMobileCheckout(false);
            (lines.querySelector<HTMLInputElement>('input[type=number]') ?? cancelReturn).focus();
        }

        transactionMode.addEventListener('change', () => {
            if (inReturnWorkspace) {
                transactionMode.value = 'return';
                leaveReturn();
            } else if (transactionMode.value === 'return') {
                transactionMode.value = 'sale';
                startReturn();
            }
        });

        const returnConfirm = get<HTMLDialogElement>('[data-register-return-confirm]');
        const returnConfirmBack = get<HTMLButtonElement>('[data-register-return-confirm-back]');
        const returnConfirmPost = get<HTMLButtonElement>('[data-register-return-confirm-post]');
        const returnConfirmError = get<HTMLElement>('[data-register-return-confirm-error]');
        returnConfirmBack.addEventListener('click', () => returnConfirm.close());
        returnConfirmPost.addEventListener('click', () => form.requestSubmit(submit));
        returnConfirm.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
        returnConfirm.addEventListener('close', () => {
            if (returnStep === 'review') returnStep = 'edit';
        });
        const positionReturnConfirm = () => positionOrderDialog(returnConfirm);
        window.addEventListener('resize', positionReturnConfirm);
        window.addEventListener('scroll', positionReturnConfirm, true);

        let returnStep: 'edit' | 'review' | 'done' = 'edit';

        function setReturnStep(step: typeof returnStep): void {
            returnStep = step;
            editor.hidden = step !== 'edit';
            get<HTMLElement>('[data-stock-form-fields]').hidden = step !== 'edit';
            review.hidden = step === 'edit';
            editReturn.hidden = step !== 'review';
            reviewTitle.textContent = step === 'done' ? 'Return posted' : 'Review return';
            submit.textContent = step === 'done' ? 'Done' : step === 'review' ? 'Confirm return' : verified() ? 'Review return' : 'Post transaction';
            submit.type = step === 'done' ? 'button' : 'submit';
            if (step !== 'edit') submit.disabled = false;
        }

        editReturn.addEventListener('click', () => {
            if (busy) return;
            setReturnStep('edit');
            message.textContent = '';
            submit.focus();
        });
        submit.addEventListener('click', () => {
            if (returnStep === 'done') leaveReturn();
        });

        let returnSource: ReturnSource | null = null;
        let returnMode: 'partial' | 'total' | null = null;
        let returnOnly = false;
        const verified = () => type.value === 'verified-return';
        const returnValue = () => [...lines.querySelectorAll<HTMLElement>('[data-id]')].reduce((sum, row) => {
            const [quantity, cost] = row.querySelectorAll<HTMLInputElement>('input[type=number]');
            return sum + (quantity.disabled ? 0 : (quantity.valueAsNumber || 0) * (cost.valueAsNumber || 0));
        }, 0);
        function updateReturnSummary(quantity: number, value: number, credit: number, refund: number): void {
            const signedMoney = (amount: number) => amount ? `−${money(amount)}` : money(0);
            get<HTMLElement>('[data-return-register-quantity]').textContent = quantity ? `−${quantity}` : '0';
            get<HTMLElement>('[data-return-register-total]').textContent = signedMoney(value);
            get<HTMLElement>('[data-return-register-credit-row]').hidden = !credit;
            get<HTMLElement>('[data-return-register-credit]').textContent = signedMoney(credit);
            get<HTMLElement>('[data-return-register-refund]').textContent = signedMoney(refund);
        }

        function reviewExchange(): void {
            const value = returnValue();
            const difference = total() - value;
            const credit = Math.min(value, returnSource?.invoice_balance ?? 0);
            if (inReturnWorkspace && returnStep !== 'done') {
                const quantity = [...lines.querySelectorAll<HTMLInputElement>('input[type=number]:not([hidden]):enabled')]
                    .reduce((sum, input) => sum + (input.valueAsNumber || 0), 0);
                updateReturnSummary(quantity, value, credit, value - credit);
            }
            if (inReturnWorkspace && returnSource && returnMode && returnStep === 'edit') {
                const quantities = [...lines.querySelectorAll<HTMLInputElement>('[data-id] input[type=number]:not([hidden])')];
                const allRemaining = quantities.length === returnSource.items.length
                    && quantities.every((input) => input.valueAsNumber === Number(input.max));
                returnMode = allRemaining ? 'total' : 'partial';
                partial.setAttribute('aria-pressed', String(!allRemaining));
                full.setAttribute('aria-pressed', String(allRemaining));
            }
            if (verified() && returnMode && !busy && returnStep === 'edit') {
                submit.disabled = !lines.querySelector(returnOnly ? '[data-id]' : 'input[type=checkbox]:checked');
            }
            exchangeSummary.hidden = returnValue() === 0 && !exchange.checked;
            exchangeSummary.textContent = exchange.checked
                ? `Replacement cart ${money(total())} · Return ${money(returnValue())} · ${difference < 0 ? 'Refund' : 'Collect cash'} ${money(Math.abs(difference))}`
                : `Return value ${money(value)}${credit ? ` · Estimated invoice credit ${money(credit)} · Refund ${money(value - credit)}` : ` · Refund ${money(value)}`}`;
        }
        exchange.addEventListener('change', () => void withLoader('Checking replacement prices…', async () => {
            try {
                if (exchange.checked && returnSource) await applyCustomer(returnSource.pricing_customer ?? null);
            } catch (failure) {
                exchange.checked = false;
                throw failure;
            } finally {
                reviewExchange();
            }
        }));
        lines.addEventListener('input', reviewExchange);
        const linked = () => type.value === 'verified-return' || type.value === 'supplier-return';

        function showStockLines(items: StockLine[]): void {
            lines.replaceChildren(...items.map((item) => {
                const row = textElement('div', '', 'register-stock-line');
                row.dataset.id = String(item.id);
                const quantity = document.createElement('input');
                quantity.type = 'number';
                quantity.min = verified() ? '1' : '0';
                quantity.max = String(linked() ? item.remaining : 99999);
                quantity.value = verified() ? String(returnOnly || returnMode === 'total' ? item.remaining : 1) : linked() ? '0' : String(item.remaining);
                quantity.setAttribute('aria-label', `Quantity for ${item.name} (maximum ${item.remaining})`);
                const cost = document.createElement('input');
                cost.type = 'number';
                cost.min = '0';
                cost.max = '999999999';
                cost.value = type.value === 'receiving' ? '' : String(item.price);
                cost.placeholder = 'Unit cost';
                cost.required = !linked();
                cost.readOnly = linked();
                cost.setAttribute('aria-label', `Unit value for ${item.name} in rupiah`);
                if (verified() && returnOnly) {
                    row.className = 'register-line-heading register-cart-line';
                    const name = textElement('span', item.name);
                    name.append(textElement('small', `${item.remaining} returnable`, 'register-held-context'));
                    const unit = textElement('span', money(item.unit_price ?? item.price));
                    const discount = textElement('span', typeof item.discount === 'object' ? money(item.discount.amount) : `${item.discount ?? 0}%`);
                    const amount = textElement('span', '', 'register-return-line-total');
                    const updateAmount = () => {
                        const quantityValue = quantity.valueAsNumber || 0;
                        amount.textContent = quantityValue ? `−${money(quantityValue * item.price)}` : money(0);
                    };
                    quantity.required = true;
                    quantity.addEventListener('input', updateAmount);
                    updateAmount();
                    function removeReturnLine(): void {
                        if (!row.isConnected) return;
                        row.remove();
                        reviewExchange();
                    }
                    function focusRemainingQuantity(): void {
                        (lines.querySelector<HTMLInputElement>('input[type=number]') ?? lookupButton).focus();
                    }
                    quantity.min = '0';
                    quantity.addEventListener('blur', () => {
                        if (quantity.valueAsNumber === 0) removeReturnLine();
                    });
                    quantity.addEventListener('keydown', (event) => {
                        if (event.key !== 'Enter' || quantity.valueAsNumber !== 0) return;
                        event.preventDefault();
                        removeReturnLine();
                        focusRemainingQuantity();
                    });
                    const remove = button('', () => {
                        removeReturnLine();
                        focusRemainingQuantity();
                    }, 'register-remove-line');
                    remove.setAttribute('aria-label', `Remove ${item.name}`);
                    remove.append(trashIcon());
                    cost.hidden = true;
                    row.append(name, unit, quantity, discount, amount, remove, cost);
                    for (const input of [quantity, cost]) input.setAttribute('form', form.id);
                } else if (verified()) {
                    const selected = document.createElement('input');
                    selected.type = 'checkbox';
                    selected.checked = returnMode === 'total';
                    quantity.disabled = !selected.checked;
                    const label = document.createElement('label');
                    label.append(selected, ` ${item.name} (${item.remaining} available)`);
                    selected.addEventListener('change', () => {
                        quantity.disabled = !selected.checked;
                        reviewExchange();
                    });
                    const lineTotal = textElement('span', '', 'register-return-line-total');
                    const updateLineTotal = () => {
                        const amount = selected.checked ? (quantity.valueAsNumber || 0) * item.price : 0;
                        lineTotal.textContent = amount ? `−${money(amount)}` : money(0);
                    };
                    quantity.addEventListener('input', updateLineTotal);
                    selected.addEventListener('change', updateLineTotal);
                    updateLineTotal();
                    row.append(label, quantity, textElement('span', money(item.price)), lineTotal, cost);
                    cost.hidden = true;
                } else {
                    row.append(textElement('span', item.name), quantity, cost);
                }
                return row;
            }));
            submit.disabled = items.length === 0;
            reviewExchange();
        }

        function clearReturnSource(): void {
            returnSource = null;
            returnMode = null;
            found.hidden = instructions.hidden = true;
            notesField.hidden = refundOptions.hidden = verified();
            notes.required = !verified() && type.value !== 'receiving';
        }

        function chooseReturn(mode: 'partial' | 'total'): void {
            if (busy || !returnSource || (inReturnWorkspace && mode === 'partial')) return;
            returnMode = mode;
            partial.setAttribute('aria-pressed', String(mode === 'partial'));
            full.setAttribute('aria-pressed', String(mode === 'total'));
            instructions.textContent = returnOnly ? 'Remove items the customer is keeping or adjust the return quantities.' : mode === 'total'
                ? 'All eligible quantities are selected. Review them before confirming.'
                : 'Select the items to return and enter the quantity for each.';
            instructions.hidden = notesField.hidden = refundOptions.hidden = false;
            notes.required = true;
            message.textContent = '';
            showStockLines(returnSource.items);
            enterReturnWorkspace();
            reviewExchange();
        }

        processReturn.addEventListener('click', () => chooseReturn('total'));
        partial.addEventListener('click', () => chooseReturn('partial'));
        full.addEventListener('click', () => chooseReturn('total'));

        function changeStockType(): void {
            clearReturnSource();
            setReturnStep('edit');
            const lookupOnly = verified() && returnOnly && !inReturnWorkspace;
            submit.hidden = lookupOnly;
            processReturn.hidden = true;
            returnModeOptions.hidden = lookupOnly;
            refundOptions.hidden = true;
            exchange.checked = false;
            refundReference.value = '';
            productPicker.hidden = linked();
            productResults.replaceChildren();
            stockSearch.value = '';
            supplier.hidden = type.value !== 'receiving';
            source.hidden = !linked();
            notes.required = !verified() && type.value !== 'receiving';
            reference.value = '';
            const items = new Map<number, StockLine>();
            if (!linked()) {
                for (const line of cartLines.values()) {
                    if (line.product.stock === null) continue;
                    const previous = items.get(line.product.id);
                    items.set(line.product.id, {
                        id: line.product.id, name: line.product.name,
                        remaining: (previous?.remaining ?? 0) + line.quantity, price: line.product.price,
                    });
                }
            }
            showStockLines([...items.values()]);
            message.textContent = linked()
                ? 'Enter the original reference to load eligible items.'
                : items.size ? 'Review the items copied from the current cart.' : 'Search for an inventory item or start with items from the register cart.';
        }

        root.querySelector<HTMLButtonElement>('[data-register-stock]')?.addEventListener('click', () => {
            returnOnly = false;
            get<HTMLElement>('[data-stock-type]').hidden = false;
            get<HTMLElement>('#register-stock-title').textContent = 'Stock transaction';
            form.reset();
            stockToken = crypto.randomUUID();
            changeStockType();
            stockDialog.showModal();
        });
        openVerifiedReturn = (original, exchanging = false) => {
            returnOnly = !exchanging;
            get<HTMLElement>('[data-stock-type]').hidden = true;
            get<HTMLElement>('#register-stock-title').textContent = 'Verified return';
            form.reset();
            stockToken = crypto.randomUUID();
            type.value = 'verified-return';
            changeStockType();
            exchange.checked = exchanging;
            reference.value = original ?? '';
            stockDialog.showModal();
            reference.focus();
            if (original) lookupButton.click();
        };
        closeStock.addEventListener('click', leaveReturn);
        cancelReturn.addEventListener('click', leaveReturn);
        stockDialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
        type.addEventListener('change', changeStockType);
        reference.addEventListener('input', () => {
            if (!linked()) return;
            clearReturnSource();
            showStockLines([]);
        });
        reference.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            lookupButton.click();
        });
        get<HTMLButtonElement>('[data-stock-find]').addEventListener('click', async () => {
            if (busy || !stockSearch.value.trim()) return;
            const requestedType = type.value;
            const searchTerm = stockSearch.value.trim();
            const url = new URL(root.dataset.products!, location.href);
            url.searchParams.set('q', searchTerm);
            busy = true;
            try {
                const products = (await request<Product[]>(url)).filter((product) => product.stock !== null);
                if (requestedType !== type.value || searchTerm !== stockSearch.value.trim()) return;
                productResults.replaceChildren(...products.map((product) => button(product.name, () => {
                    if (lines.querySelector(`[data-id="${product.id}"]`)) return;
                    const existing = [...lines.children];
                    showStockLines([{ id: product.id, name: product.name, remaining: 1, price: product.price }]);
                    lines.prepend(...existing);
                    productResults.replaceChildren();
                })));
                message.textContent = products.length ? 'Select an item to add it to the transaction.' : 'No inventory items found.';
            } catch (failure) {
                message.textContent = failure instanceof Error ? failure.message : 'Could not find inventory items.';
            } finally {
                busy = false;
            }
        });
        stockSearch.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            get<HTMLButtonElement>('[data-stock-find]').click();
        });
        lookupButton.addEventListener('click', async () => {
            if (busy) return;
            busy = true;
            const requestedType = type.value;
            const requestedReference = reference.value.trim();
            clearReturnSource();
            showStockLines([]);
            message.textContent = 'Finding transaction…';
            const url = new URL(stockDialog.dataset.sourceUrl!, location.href);
            url.search = new URLSearchParams({ type: requestedType, reference: requestedReference }).toString();
            try {
                if (requestedType === 'verified-return') url.searchParams.set('summary', '1');
                const result = await request<StockLine[] | ReturnSource>(url);
                if (requestedType !== type.value || requestedReference !== reference.value.trim()) return;
                if (!Array.isArray(result)) {
                    returnSource = result;
                    receiptSummary.textContent = [result.reference, result.customer ?? 'Walk-in', result.date, money(result.amount),
                        result.payment?.replaceAll('-', ' '), `${result.previously_returned} previously returned`].filter(Boolean).join(' · ');
                    get<HTMLElement>('[data-stock-exchange-option]').hidden = returnOnly || Boolean(result.points_redeemed);
                    if (result.points_redeemed) exchange.checked = false;
                    if (exchange.checked) await applyCustomer(result.pricing_customer ?? null);
                    partial.setAttribute('aria-pressed', 'false');
                    full.setAttribute('aria-pressed', 'false');
                    const lookupOnly = returnOnly && !inReturnWorkspace;
                    partial.disabled = full.disabled = processReturn.disabled = !result.items.length;
                    processReturn.hidden = !lookupOnly || !result.items.length;
                    found.hidden = false;
                    message.textContent = result.items.length
                        ? (lookupOnly ? '' : 'Choose partial or total return.')
                        : 'No eligible items remain.';
                    if (result.items.length) (lookupOnly ? processReturn : partial).focus();
                    return;
                }
                showStockLines(result);
                message.textContent = result.length ? 'Enter the quantity to return for each item.' : 'No eligible items remain.';
            } catch (failure) {
                message.textContent = failure instanceof Error ? failure.message : 'Could not load the document.';
            } finally {
                busy = false;
            }
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (busy || submit.disabled) return;
            const entries = [...lines.querySelectorAll<HTMLElement>('[data-id]')].map((row) => {
                const [quantity, cost] = row.querySelectorAll<HTMLInputElement>('input[type=number]');
                return { id: Number(row.dataset.id), quantity: quantity.disabled ? 0 : quantity.valueAsNumber, cost: linked() ? null : cost.valueAsNumber };
            }).filter((line) => line.quantity > 0);
            if (!entries.length) {
                message.textContent = 'Select at least one item and quantity.';
                return;
            }
            const exchanging = type.value === 'verified-return' && exchange.checked;
            const replacement = exchanging ? [...cartLines.values()] : [];
            if (exchanging && (!replacement.length || replacement.some((line) => line.modifiers.length || line.discount || line.discountAmount))) {
                message.textContent = 'Prepare the replacement items in the register cart without manual discounts or modifiers.';
                return;
            }
            if (verified() && returnStep === 'edit') {
                reviewItems.replaceChildren();
                for (const entry of entries) {
                    const item = returnSource?.items.find((line) => line.id === entry.id);
                    if (!item) continue;
                    const row = reviewItems.insertRow();
                    for (const value of [item.name, `−${entry.quantity}`, money(item.price), `−${money(item.price * entry.quantity)}`]) {
                        row.insertCell().textContent = value;
                    }
                }
                get<HTMLElement>('[data-return-review-reference]').textContent = receiptSummary.textContent;
                get<HTMLElement>('[data-return-review-amount]').textContent = exchangeSummary.textContent;
                message.textContent = '';
                if (inReturnWorkspace) {
                    const items = [...reviewItems.rows].map((row) => {
                        const [name, quantity, , amount] = [...row.cells].map((cell) => cell.textContent);
                        return textElement('li', `${name} · ${quantity} · ${amount}`);
                    });
                    get<HTMLElement>('[data-register-return-confirm-items]').replaceChildren(...items);
                    get<HTMLElement>('[data-register-return-confirm-total]').textContent = exchangeSummary.textContent;
                    returnConfirmError.hidden = true;
                    returnStep = 'review';
                    returnConfirm.showModal();
                    positionReturnConfirm();
                } else {
                    setReturnStep('review');
                    reviewTitle.focus();
                }
                return;
            }
            busy = true;
            submit.disabled = returnConfirmBack.disabled = returnConfirmPost.disabled = true;
            returnConfirmError.hidden = true;
            try {
                const result = await request<{ reference: string; amount: number; return_receipt?: string; exchange_receipt?: string; exchange_difference?: number; invoice_credit?: number; points_restored?: number; refunds?: Record<string, number> }>(stockDialog.dataset.storeUrl!, {
                    method: 'POST',
                    body: JSON.stringify({
                        type: type.value, token: stockToken, reference: reference.value.trim(), notes: notes.value,
                        supplier: new FormData(form).get('supplier') || null, lines: entries,
                        refund_reference: refundReference.value.trim() || null,
                        replacement: exchanging ? replacement.map((line) => ({ item: line.product.id, quantity: line.quantity })) : null,
                        replacement_total: exchanging ? total() : null,
                        cash_difference: exchanging ? Math.max(0, total() - returnValue()) : null,
                    }),
                });
                const posted = `Posted ${result.reference} · ${money(result.amount)}`;
                if (type.value === 'verified-return') {
                    const settlements = Object.entries(result.refunds ?? {}).map(([method, amount]) => `${method.replaceAll('-', ' ')} refund ${money(amount)}`);
                    if (result.points_restored) settlements.push(`${idr.format(result.points_restored)} points restored`);
                    if ((result.exchange_difference ?? 0) > 0) settlements.push(`Cash collected ${money(result.exchange_difference!)}`);
                    if (result.invoice_credit) settlements.push(`Invoice credit ${money(result.invoice_credit)}`);
                    message.textContent = [posted, ...settlements].join(' · ');
                    clearReturnSource();
                    showStockLines([]);
                    stockToken = crypto.randomUUID();
                    get<HTMLElement>('[data-return-review-amount]').textContent = `Return total ${money(result.amount)}`;
                    setReturnStep('done');
                    if (returnConfirm.open) returnConfirm.close();
                    if (inReturnWorkspace) {
                        cancelReturn.textContent = 'Back to sale';
                        updateReturnSummary(entries.reduce((sum, line) => sum + line.quantity, 0), result.amount,
                            result.invoice_credit ?? 0, Object.values(result.refunds ?? {}).reduce((sum, amount) => sum + amount, 0));
                    }
                    submit.focus();
                    if (result.return_receipt) {
                        const open = textElement('a', 'Open return receipt') as HTMLAnchorElement;
                        open.href = result.return_receipt;
                        open.dataset.historyOpenReceipt = '';
                        const print = textElement('a', 'Print return receipt') as HTMLAnchorElement;
                        const printUrl = new URL(result.return_receipt, location.href);
                        printUrl.searchParams.set('print', '1');
                        print.href = printUrl.href;
                        print.target = '_blank';
                        print.rel = 'noopener';
                        message.append(document.createElement('br'), open, ' · ', print);
                    }
                    if (result.exchange_receipt) {
                        resetOrder();
                        exchange.checked = false;
                        reviewExchange();
                        const receipt = textElement('a', 'Open exchange receipt') as HTMLAnchorElement;
                        receipt.href = result.exchange_receipt;
                        receipt.target = '_blank';
                        receipt.rel = 'noopener';
                        message.append(' · ', receipt);
                    }
                } else {
                    stockDialog.close();
                    notify(posted);
                }
                void lookup();
            } catch (failure) {
                const status = returnConfirm.open ? returnConfirmError : message;
                status.textContent = failure instanceof Error ? failure.message : 'Could not post the transaction.';
                status.hidden = false;
                submit.disabled = false;
            } finally {
                busy = returnConfirmBack.disabled = returnConfirmPost.disabled = false;
                reviewExchange();
            }
        });
    }
    const historyDialog = get<HTMLDialogElement>('[data-register-history-dialog]');
    const historyForm = get<HTMLFormElement>('[data-register-history-search]');
    const historyStatus = get<HTMLElement>('[data-register-history-status]');
    const historyRows = get<HTMLTableSectionElement>('[data-register-history-rows]');
    const previousHistory = get<HTMLButtonElement>('[data-register-history-prev]');
    const nextHistory = get<HTMLButtonElement>('[data-register-history-next]');
    let historyPage = 1;
    let historyRequest = 0;
    let historyFilters = new URLSearchParams();

    const historyTitle = get<HTMLElement>('#register-history-title');
    const transactionTitle = get<HTMLElement>('#register-history-detail-title');
    const transactionPanel = get<HTMLElement>('[data-register-history-transaction]');
    const transactionStatus = get<HTMLElement>('[data-register-transaction-status]');
    const transactionContent = get<HTMLElement>('[data-register-transaction-content]');
    const historyBack = get<HTMLButtonElement>('[data-register-history-back]');
    let transactionRequest = 0;
    let transactionTrigger: HTMLButtonElement | null = null;

    function showHistoryList(): void {
        transactionRequest++;
        transactionPanel.hidden = true;
        transactionContent.replaceChildren();
        transactionTrigger?.setAttribute('aria-expanded', 'false');
        if (historyDialog.open) (transactionTrigger?.isConnected ? transactionTrigger : historyTitle).focus();
        transactionTrigger = null;
    }

    async function showTransaction(url: string, trigger: HTMLButtonElement, isReturn: boolean): Promise<void> {
        const query = ++transactionRequest;
        transactionTrigger?.setAttribute('aria-expanded', 'false');
        transactionTrigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        transactionTitle.textContent = isReturn ? 'Posted return' : 'Completed sale';
        transactionContent.replaceChildren();
        transactionStatus.hidden = false;
        transactionStatus.textContent = 'Loading transaction…';
        transactionPanel.hidden = false;
        transactionPanel.scrollTop = 0;
        trigger.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        transactionTitle.focus({ preventScroll: true });
        try {
            const result = await request<{ html: string }>(url);
            if (query !== transactionRequest || !historyDialog.open) return;
            // The same-origin endpoint renders this fragment with Blade's escaped sale fields.
            transactionContent.innerHTML = result.html;
            transactionStatus.hidden = true;
        } catch (error) {
            if (query === transactionRequest) {
                transactionStatus.textContent = error instanceof Error ? error.message : 'Could not load the transaction.';
            }
        }
    }

    const historyReceipt = get<HTMLDialogElement>('[data-history-receipt-dialog]');
    const receiptStatus = get<HTMLElement>('[data-history-receipt-status]');
    const receiptContent = get<HTMLElement>('[data-history-receipt-content]');
    const receiptPrint = get<HTMLAnchorElement>('[data-history-print-receipt]');
    let receiptRequest = 0;

    root.addEventListener('click', async (event) => {
        if (!(event.target instanceof Element)) return;
        const link = event.target.closest<HTMLAnchorElement>('[data-history-open-receipt]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const query = ++receiptRequest;
        receiptContent.replaceChildren();
        receiptStatus.textContent = 'Loading receipt…';
        receiptPrint.hidden = true;
        historyReceipt.showModal();
        try {
            const result = await request<{ html: string; print_action?: string | null }>(link.href);
            if (query !== receiptRequest || !historyReceipt.open) return;
            receiptContent.innerHTML = result.html;
            receiptStatus.textContent = '';
            const printUrl = new URL(link.href);
            printUrl.searchParams.set('print', '1');
            receiptPrint.href = printUrl.href;
            receiptPrint.hidden = !result.print_action;
            receiptPrint.textContent = result.print_action === 'reprint-receipt' ? 'Reprint receipt' : 'Print receipt';
        } catch (error) {
            if (query === receiptRequest && historyReceipt.open) {
                receiptStatus.textContent = error instanceof Error ? error.message : 'Could not load the receipt.';
            }
        }
    });

    historyBack.addEventListener('click', showHistoryList);
    historyDialog.addEventListener('close', showHistoryList);

    const activeSaleDialog = get<HTMLDialogElement>('[data-register-active-sale]');
    const activeSaleError = get<HTMLElement>('[data-register-active-sale-error]');
    const holdAndOpen = get<HTMLButtonElement>('[data-register-active-hold]');
    const finishSale = get<HTMLButtonElement>('[data-register-active-complete]');
    let pendingRegisterAction: (() => void) | null = null;
    let afterHold: (() => void) | null = null;

    function afterActiveSale(action: () => void, returning = false): void {
        if (!cartLines.size) {
            action();
            return;
        }
        pendingRegisterAction = action;
        activeSaleError.hidden = true;
        finishSale.disabled = complete.disabled;
        get<HTMLElement>('[data-register-active-message]').textContent = returning
            ? 'Complete or hold the current sale before starting a return.'
            : 'Complete or hold the current sale before opening this transaction.';
        holdAndOpen.textContent = beforeLeaving()
            ? (returning ? 'Save and continue' : 'Save and open')
            : (returning ? 'Hold and continue' : 'Hold and open');
        activeSaleDialog.showModal();
    }

    function startReturn(reference?: string): void {
        afterActiveSale(() => {
            if (historyDialog.open) historyDialog.close();
            openVerifiedReturn?.(reference);
        }, true);
    }

    get<HTMLButtonElement>('[data-register-active-back]').addEventListener('click', () => activeSaleDialog.close());
    finishSale.addEventListener('click', () => {
        activeSaleDialog.close();
        if (historyDialog.open) historyDialog.close();
        if (tabPayment) {
            beginPaymentReview();
        } else {
            if (phone.matches) showMobileCheckout(true);
            setPaymentExpanded(true);
            complete.focus();
        }
    });
    holdAndOpen.addEventListener('click', () => {
        const action = pendingRegisterAction;
        if (!action || saving) return;
        try {
            order();
        } catch (error) {
            activeSaleError.textContent = error instanceof Error ? error.message : 'Check the order details.';
            activeSaleError.hidden = false;
            return;
        }
        afterHold = action;
        activeSaleDialog.close();
        openHoldDialog();
    });

    async function loadQuotation(id: number): Promise<void> {
        const url = root.dataset.quotationCart!.replace(/\/0$/, `/${id}`);
        const quote = await request<{ mode: Mode; lines: SavedLine[]; customer: Customer | null; notes: string | null; amount: number }>(url);
        await refreshLines(quote.lines, 'Quotation loaded. Review current prices before checkout.', quote.customer);
        stopTrackingTabPayment();
        quotationId = id;
        resumedId = null;
        setResumedPrintOrder(null);
        resumedOpen = false;
        saleToken = crypto.randomUUID();
        holdToken = crypto.randomUUID();
        service.disabled = false;
        table.disabled = table.options.length <= 1;
        table.value = '';
        resetSeating();
        service.value = 'dine-in';
        setDefaultTiming();
        setMode(fixedMode ?? quote.mode);
        note.value = quote.notes ?? '';
        syncCommentDisclosure();
        orderName.value = '';
        receiptNote.checked = false;
        cash.value = giftCode.value = '';
        payment.value = root.dataset.defaultPayment ?? 'cash';
        updateCustomer(quote.customer);
        updatePayment();
        updateTotals();
        historyDialog.close();
    }

    async function searchHistory(page: number): Promise<void> {
        type Row = { id: number; reference: string; customer: string | null; table: string | null; serving_number: number | null; date: string; amount: number; status: string; kind: 'sales' | 'customer-return' | 'quotations'; original_reference: string | null; refund_amount: number | null; can_return?: boolean; return_status?: 'partial' | 'returned' | null; return_references?: string[]; document: string | null; transaction: string | null };
        const query = ++historyRequest;
        const url = new URL(root.dataset.history!, location.href);
        url.search = historyFilters.toString();
        url.searchParams.set('page', String(page));
        historyStatus.textContent = 'Loading…';
        historyRows.replaceChildren();
        previousHistory.disabled = nextHistory.disabled = true;
        try {
            const result = await request<{ rows: Row[]; next: boolean }>(url);
            if (query !== historyRequest) return;
            historyPage = page;
            previousHistory.disabled = page === 1;
            nextHistory.disabled = !result.next;
            historyStatus.textContent = result.rows.length ? '' : 'No matching records.';
            for (const record of result.rows) {
                const row = historyRows.insertRow();
                const isReturn = record.kind === 'customer-return';
                const kindLabel = isReturn ? 'Return' : record.status === 'exchange' ? 'Exchange' : record.kind === 'sales' ? 'Sale' : 'Quotation';
                const reference = row.insertCell();
                reference.textContent = record.reference;
                if (record.original_reference) {
                    reference.append(textElement('small', `Original ${record.original_reference}`, 'register-held-context'));
                }
                for (const returnReference of record.return_references ?? []) {
                    reference.append(textElement('small', `Return ref. ${returnReference}`, 'register-held-context'));
                }
                const amount = isReturn && record.refund_amount !== null ? `${money(record.refund_amount)} refunded` : money(record.amount);
                for (const value of [kindLabel, record.customer ?? 'Walk-in', record.table ?? '', String(record.serving_number ?? ''), record.date, amount]) {
                    row.insertCell().textContent = value;
                }
                const actions = row.insertCell();
                const group = textElement('div', '', 'register-inline');
                actions.append(group);
                const transactionUrl = record.transaction;
                if (transactionUrl) {
                    const open = button('Open transaction', () => afterActiveSale(() => void showTransaction(transactionUrl, open, isReturn)));
                    open.setAttribute('aria-controls', transactionPanel.id);
                    open.setAttribute('aria-expanded', 'false');
                    group.append(open);
                }
                for (const action of record.document ? (transactionUrl ? ['Print'] : ['Open', 'Print']) : []) {
                    const link = textElement('a', action, 'register-secondary') as HTMLAnchorElement;
                    const documentUrl = new URL(record.document!, location.href);
                    if (action === 'Print') documentUrl.searchParams.set('print', '1');
                    link.href = documentUrl.href;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    group.append(link);
                }
                if (record.return_status === 'returned') {
                    group.append(textElement('span', 'Returned', 'register-held-context'));
                } else if (record.can_return) {
                    group.append(button(record.return_status === 'partial' ? 'Return remaining' : 'Return', () => startReturn(record.reference)));
                    if (cartLines.size) {
                        group.append(button('Exchange', () => {
                            historyDialog.close();
                            openVerifiedReturn?.(record.reference, true);
                        }));
                    }
                } else if (record.status === 'issued') {
                    group.append(button('Load quotation', () => {
                        if (cartLines.size) {
                            showHeldConfirmation('Replace current cart?', `Load quotation ${record.reference} into the register.`, 'Load quotation', () => loadQuotation(record.id));
                        } else {
                            void loadQuotation(record.id).catch((error: Error) => { historyStatus.textContent = error.message; });
                        }
                    }));
                } else if (record.status === 'converted') {
                    group.append(textElement('span', 'Converted'));
                }
            }
        } catch (error) {
            if (query === historyRequest) {
                historyStatus.textContent = error instanceof Error ? error.message : 'Could not load register history.';
                previousHistory.disabled = historyPage === 1;
            }
        }
    }

    function searchCurrentFilters(): void {
        historyFilters = new URLSearchParams();
        new FormData(historyForm).forEach((value, key) => historyFilters.append(key, String(value).trim()));
        if (!historyFilters.has('types[]')) {
            historyRequest++;
            historyRows.replaceChildren();
            previousHistory.disabled = nextHistory.disabled = true;
            historyStatus.textContent = 'Select at least one transaction type.';
            return;
        }
        void searchHistory(1);
    }
    get<HTMLButtonElement>('[data-register-history]').addEventListener('click', () => {
        historyDialog.showModal();
        searchCurrentFilters();
    });
    historyForm.addEventListener('submit', (event) => { event.preventDefault(); searchCurrentFilters(); });
    historyForm.querySelectorAll('input[name="types[]"]').forEach((input) => input.addEventListener('change', searchCurrentFilters));
    previousHistory.addEventListener('click', () => void searchHistory(historyPage - 1));
    nextHistory.addEventListener('click', () => void searchHistory(historyPage + 1));

    type ShiftSnapshot = {
        open: { opening: number; expected: number; movements: { action: string; value: number; note: string | null }[] } | null;
        last_closed: { expected: number; counted: number; difference: number } | null;
    };
    const shiftDialog = get<HTMLDialogElement>('[data-register-shift-dialog]');
    const shiftForm = get<HTMLFormElement>('[data-register-shift-form]');
    const shiftAction = shiftForm.elements.namedItem('action') as HTMLSelectElement;
    const shiftAmount = shiftForm.elements.namedItem('amount') as HTMLInputElement;
    const shiftNote = shiftForm.elements.namedItem('note') as HTMLInputElement;
    const shiftSubmit = shiftForm.querySelector<HTMLButtonElement>('button[type=submit]')!;
    const shiftError = get<HTMLElement>('[data-register-shift-error]');
    let shiftToken = crypto.randomUUID();
    let shiftBusy = false;

    function syncShiftAction(): void {
        const movement = ['cash-in', 'cash-out'].includes(shiftAction.value);
        get<HTMLElement>('[data-register-shift-note]').hidden = !movement;
        shiftNote.required = movement;
        shiftAmount.min = movement ? '1' : '0';
        get<HTMLElement>('[data-register-shift-amount-label]').textContent =
            shiftAction.value === 'open' ? 'Opening cash (IDR)' : shiftAction.value === 'close' ? 'Counted cash (IDR)' : 'Amount (IDR)';
    }
    function showShift(snapshot: ShiftSnapshot): void {
        const { open, last_closed: closed } = snapshot;
        const actions = open ? [['cash-in', 'Cash in'], ['cash-out', 'Cash out'], ['close', 'Close shift']] : [['open', 'Open shift']];
        const allowed = (root.dataset.shiftActions ?? '').split(',');
        shiftAction.replaceChildren(...actions.filter(([value]) => allowed.includes(value))
            .map(([value, label]) => new Option(label, value)));
        const summary = open ? `Opening cash ${money(open.opening)} · Expected cash ${money(open.expected)}` : 'No shift is open.';
        get<HTMLElement>('[data-register-shift-summary]').textContent = closed
            ? `${summary} Last close · Expected ${money(closed.expected)} · Counted ${money(closed.counted)} · Difference ${money(closed.difference)}`
            : summary;
        get<HTMLElement>('[data-register-shift-movements]').replaceChildren(...(open?.movements ?? []).map((entry) =>
            textElement('li', `${entry.action.replaceAll('-', ' ')} · ${money(entry.value)}${entry.note ? ` · ${entry.note}` : ''}`)));
        shiftAmount.value = shiftNote.value = '';
        syncShiftAction();
        shiftSubmit.disabled = shiftAction.options.length === 0;
    }
    shiftAction.addEventListener('change', syncShiftAction);
    get<HTMLButtonElement>('[data-register-shift]').addEventListener('click', async () => {
        if (shiftBusy) return;
        shiftDialog.showModal();
        shiftSubmit.disabled = true;
        shiftBusy = true;
        shiftError.textContent = 'Loading…';
        try {
            showShift(await request<ShiftSnapshot>(root.dataset.shift!));
            shiftError.textContent = '';
        } catch (error) {
            shiftError.textContent = error instanceof Error ? error.message : 'Could not load the shift.';
        } finally { shiftBusy = false; }
    });
    shiftForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (shiftSubmit.disabled || shiftBusy) return;
        shiftBusy = shiftSubmit.disabled = true;
        shiftError.textContent = '';
        try {
            showShift(await request<ShiftSnapshot>(root.dataset.shift!, {
                method: 'POST',
                body: JSON.stringify({ action: shiftAction.value, amount: shiftAmount.valueAsNumber, note: shiftNote.value.trim() || null, token: shiftToken }),
            }));
            shiftToken = crypto.randomUUID();
            shiftError.textContent = 'Saved.';
        } catch (error) {
            shiftError.textContent = error instanceof Error ? error.message : 'Could not save the shift.';
        } finally { shiftBusy = shiftSubmit.disabled = false; }
    });

    clearCash.addEventListener('click', () => {
        cash.value = '';
        cash.focus();
        updateTotals();
    });
    cash.addEventListener('input', () => {
        const value = cash.value.trim().replace(/^Rp\s*/i, '');
        if (/^[\d.]+$/.test(value) && /\d/.test(value)) {
            const amount = Number(value.replaceAll('.', ''));
            if (Number.isSafeInteger(amount)) {
                const digitsAfterCaret = cash.value.slice(cash.selectionEnd ?? cash.value.length).replace(/\D/g, '').length;
                const formatted = idr.format(amount);
                if (cash.value !== formatted) {
                    cash.value = formatted;
                    let caret = formatted.length;
                    let remaining = digitsAfterCaret;
                    while (caret > 0 && remaining > 0) {
                        caret--;
                        if (formatted[caret] !== '.') remaining--;
                    }
                    cash.setSelectionRange(caret, caret);
                }
            }
        }
        updateTotals();
    });
    cash.addEventListener('change', () => {
        formatCashReceived();
        updateTotals();
    });
    secondPayment.addEventListener('change', syncPaymentFields);
    addPayment.addEventListener('click', () => {
        setSplitPayment(!splitSelected);
        updateTotals();
        if (splitSelected) secondPayment.focus();
    });
    exactCash.addEventListener('click', () => {
        cash.value = idr.format(accountPayment().due);
        updateTotals();
    });
    get<HTMLElement>('[data-register-held]').addEventListener('click', () => void withLoader('Loading held orders…', showHeldOrders));
    const cancelOrderDialog = get<HTMLDialogElement>('[data-register-cancel-order-dialog]');
    const confirmCartAction = get<HTMLButtonElement>('[data-register-confirm-cart-action]');
    function confirmOrderAction(value: 'clear' | 'cancel-saved', label: string, message: string): void {
        get<HTMLElement>('#register-cancel-order-title').textContent = `${label}?`;
        get<HTMLElement>('#register-cancel-order-message').textContent = message;
        confirmCartAction.value = value;
        confirmCartAction.textContent = label;
        cancelOrderDialog.returnValue = '';
        cancelOrderDialog.showModal();
        positionOrderDialog(cancelOrderDialog);
    }
    clearCart.addEventListener('click', () => {
        confirmOrderAction('clear', 'Clear cart', resumedId === null
            ? 'This clears the current cart.'
            : 'This clears the current cart. The saved order will still be available in Open / held orders.');
    });
    cancelSavedOrderButton.addEventListener('click', () => {
        confirmOrderAction('cancel-saved', 'Cancel saved order', 'This removes the saved order from Open / held orders.');
    });
    cancelOrderDialog.addEventListener('close', () => {
        if (cancelOrderDialog.returnValue === 'clear') {
            resetOrder();
            notify('Cart cleared.', false, 2_500, 'order');
            search.focus();
        } else if (cancelOrderDialog.returnValue === 'cancel-saved' && resumedId !== null) {
            const id = resumedId;
            void withLoader('Cancelling saved order…', async () => {
                const result = await cancelSavedOrder(id);
                resetOrder();
                showOrderPrintResult(
                    'Order cancelled',
                    result.kitchen_cancellation ? 'Print the cancellation ticket so the kitchen knows what to stop preparing.'
                        : 'The saved order was cancelled.',
                    { kitchen: null, customer_slip: null, ...result },
                );
            });
        }
    });
    refresh.addEventListener('click', () => void withLoader('Refreshing prices…', async () => {
        await refreshLines(cartSnapshot());
    }));
    hold.addEventListener('click', () => {
        try {
            order();
        } catch (failure) {
            notify(failure instanceof Error ? failure.message : 'Check the order details.', true);
            return;
        }
        openHoldDialog();
    });

    function openHoldDialog(): void {
        const label = beforeLeaving() ? 'Save order for kitchen' : 'Hold order';
        get<HTMLElement>('[data-register-save-title]').textContent = label;
        get<HTMLElement>('[data-register-save-submit]').textContent = label;
        nameBeforeHolding = orderName.value;
        if (!orderName.value.trim() && customer) {
            orderName.value = Array.from(customer.name).slice(0, 80).join('');
        }
        saveOrderDialog.returnValue = '';
        saveOrderDialog.showModal();
        positionOrderDialog(saveOrderDialog);
    }

    const orderSavedDialog = get<HTMLDialogElement>('[data-register-order-saved]');
    const heldTicket = get<HTMLAnchorElement>('[data-register-held-ticket]');
    const customerSlip = get<HTMLAnchorElement>('[data-register-customer-slip]');
    const cancellationTicket = get<HTMLAnchorElement>('[data-register-cancellation-ticket]');
    let afterOrderSaved: (() => void) | null = null;
    orderSavedDialog.addEventListener('close', () => {
        const next = afterOrderSaved;
        afterOrderSaved = null;
        if (next) next();
        else search.focus();
    });

    function showOrderPrintResult(title: string, message: string, prints: HeldOrderSaveResult, next: (() => void) | null = null): void {
        const mixed = !!prints.kitchen && !!prints.kitchen_cancellation;
        heldTicket.textContent = prints.kitchen_print_kind === 'addition' ? 'Print additions' : 'Print kitchen ticket';
        cancellationTicket.textContent = mixed ? 'Print cancellations' : 'Print cancellation ticket';
        for (const [link, href] of [[heldTicket, prints.kitchen], [customerSlip, mixed ? null : prints.customer_slip], [cancellationTicket, prints.kitchen_cancellation]] as const) {
            link.hidden = !href;
            if (href) link.href = href;
            else link.removeAttribute('href');
        }
        get<HTMLElement>('#register-order-saved-title').textContent = title;
        const description = get<HTMLElement>('#register-order-saved-message');
        description.textContent = message;
        description.hidden = !message;
        if (message) orderSavedDialog.setAttribute('aria-describedby', description.id);
        else orderSavedDialog.removeAttribute('aria-describedby');
        afterOrderSaved = next;
        orderSavedDialog.showModal();
        positionOrderDialog(orderSavedDialog);
    }

    saveOrderDialog.addEventListener('close', () => {
        const onHeld = afterHold;
        afterHold = null;
        if (saveOrderDialog.returnValue !== 'save') {
            orderName.value = nameBeforeHolding;
            return;
        }
        void withLoader(beforeLeaving() ? 'Opening kitchen order…' : 'Holding order…', async () => {
            let held: HeldOrderSaveResult;
            try {
                held = await request(endpoint.holds, { method: 'POST', body: JSON.stringify({ ...order(), token: holdToken }) });
            } catch (error) {
                void refreshSeating();
                if (!onHeld) throw error;
                activeSaleError.textContent = error instanceof Error ? error.message : 'Could not hold the order.';
                activeSaleError.hidden = false;
                activeSaleDialog.showModal();
                return;
            }
            resetOrder();
            showOrderPrintResult(
                'Order saved',
                '',
                held,
                onHeld,
            );
        });
    });
    function usesDesktopPaymentReview(): boolean {
        return !phone.matches && (catalogLayout || (mode === 'cafe' && resumedOpen));
    }

    function tabPaymentRequest(tab: TabPayment, method: 'GET' | 'POST' | 'DELETE', renew = false): Promise<TabPaymentLockResponse> {
        return request(`${endpoint.holds}/${tab.id}/payment-lock`, method === 'GET' ? {} : {
            method, body: JSON.stringify({ token: tab.token, renew }), keepalive: method === 'DELETE',
        });
    }

    function scheduleTabPaymentCheck(tab: TabPayment): void {
        window.clearTimeout(tab.timer);
        if (tabPayment === tab && !['paid', 'closed'].includes(tab.status)) {
            const delay = tab.ownsLock && tab.status !== 'unavailable' ? 20_000 : 2_000;
            tab.timer = window.setTimeout(() => void checkTabPayment(tab), delay);
        }
    }

    async function checkTabPayment(tab: TabPayment): Promise<void> {
        if (tabPayment !== tab) return;
        const version = tab.version;
        try {
            if (saving) return;
            const { state } = await tabPaymentRequest(tab, tab.ownsLock ? 'POST' : 'GET', tab.ownsLock);
            if (tabPayment !== tab || version !== tab.version || saving) return;
            const lostLock = tab.ownsLock && state !== 'acquired';
            const previous = tab.status;
            tab.ownsLock = state === 'acquired';
            tab.status = state === 'acquired' ? 'available' : state;
            if (lostLock) {
                confirmation.close('cancel');
                setPaymentExpanded(false);
                showMobileCheckout(false);
                if (state === 'available') notify('The payment lock expired. Select Take payment again.');
            }
            if (previous !== tab.status || lostLock) updateTotals();
        } catch {
            if (tabPayment === tab && version === tab.version && !saving && tab.status !== 'unavailable') {
                tab.status = 'unavailable';
                updateTotals();
            }
        } finally {
            if (version === tab.version) scheduleTabPaymentCheck(tab);
        }
    }

    function stopTrackingTabPayment(): void {
        const tab = tabPayment;
        if (!tab) return;
        tabPayment = null;
        window.clearTimeout(tab.timer);
        if (tab.ownsLock) void tabPaymentRequest(tab, 'DELETE').catch(() => {});
    }

    async function releaseTabPayment(): Promise<void> {
        const tab = tabPayment;
        if (!tab?.ownsLock) return;
        const version = ++tab.version;
        window.clearTimeout(tab.timer);
        tab.ownsLock = false;
        tab.status = 'in_progress';
        updateTotals();
        try {
            const { state } = await tabPaymentRequest(tab, 'DELETE');
            if (tabPayment === tab && version === tab.version) {
                tab.status = state === 'acquired' ? 'available' : state;
            }
        } catch {
            if (tabPayment === tab && version === tab.version) tab.status = 'unavailable';
        } finally {
            if (tabPayment === tab && version === tab.version) {
                updateTotals();
                scheduleTabPaymentCheck(tab);
            }
        }
    }

    function beginPaymentReview(): void {
        const tab = tabPayment;
        if (!tab) {
            if (phone.matches) showMobileCheckout(true);
            else setPaymentExpanded(true);
            return;
        }
        if (tab.status !== 'available' || saving) return;
        const version = ++tab.version;
        window.clearTimeout(tab.timer);
        void withLoader('Opening payment…', async () => {
            try {
                const { state } = await tabPaymentRequest(tab, 'POST');
                if (tabPayment !== tab || version !== tab.version) {
                    if (state === 'acquired') await tabPaymentRequest(tab, 'DELETE');
                    return;
                }
                tab.ownsLock = state === 'acquired';
                tab.status = state === 'acquired' ? 'available' : state;
                updateTotals();
                if (tab.ownsLock) {
                    if (phone.matches) showMobileCheckout(true);
                    else setPaymentExpanded(true);
                }
            } catch (failure) {
                await tabPaymentRequest(tab, 'DELETE').catch(() => {});
                throw failure;
            } finally {
                if (version === tab.version) scheduleTabPaymentCheck(tab);
            }
        });
    }

    function syncPaymentReview(): void {
        const tab = mode === 'cafe' && resumedOpen ? resumedPrintOrder : null;
        const reviewing = root.hasAttribute('data-register-reviewing-payment');
        root.toggleAttribute('data-register-resumed-cafe', tab !== null);
        reviewPayment.hidden = !usesDesktopPaymentReview() || reviewing;
        backToOrder.hidden = !reviewing;
        const label = tabPayment?.status === 'paid' ? 'Paid'
            : tabPayment?.status === 'in_progress' ? 'Payment in progress'
                : tabPayment?.status === 'closed' ? 'Order closed'
                    : tabPayment?.status === 'unavailable' ? 'Payment unavailable' : 'Take payment';
        reviewPayment.textContent = tab ? label : 'Review payment';
        mobileReview.textContent = tab ? label : catalogLayout ? 'View order' : 'Review payment';
        const context = tab ? `${tab.title} · Order #${tab.id}` : '';
        tabPaymentStatus.textContent = tab && tabPayment?.status !== 'available' ? `${context} · ${label}` : '';
        tabPaymentStatus.hidden = !tabPaymentStatus.textContent;
        paymentOrder.textContent = context;
        paymentOrder.hidden = !tab || !(reviewing || root.hasAttribute('data-mobile-checkout'));
        confirmOrder.textContent = context;
        confirmOrder.hidden = !tab;
    }

    function setPaymentExpanded(expanded: boolean): void {
        if (usesDesktopPaymentReview()) {
            if (expanded === root.hasAttribute('data-register-reviewing-payment')) return;
            if (expanded) orderScroll = orderBody.scrollTop;
            root.toggleAttribute('data-register-reviewing-payment', expanded);
            syncPaymentReview();
            if (expanded) {
                checkoutContent.scrollTop = 0;
                const target = complete.disabled ? reviewSendKitchen : payment.value === 'cash' ? cash : payment;
                target.focus({ preventScroll: true });
            } else {
                orderBody.scrollTop = orderScroll;
            }
            return;
        }
        if (orderLayout) return;
        paymentDetails.hidden = !expanded;
        complete.setAttribute('aria-expanded', String(expanded));
        complete.textContent = expanded ? 'Hide payment details' : 'Complete sale';
    }

    const mobileBreakdown = get<HTMLButtonElement>('[data-register-mobile-breakdown]');
    const mobileMenu = get<HTMLDetailsElement>('[data-register-mobile-menu]');
    const mobileMenuPanel = get<HTMLElement>('[data-register-mobile-menu-panel]');
    const accountActions = get<HTMLElement>('.register-account');
    const productActions = get<HTMLElement>('[data-register-product-actions]');
    const accountOrigin = document.createComment('Account actions');
    const productActionsOrigin = document.createComment('Product actions');
    accountActions.before(accountOrigin);
    productActions.before(productActionsOrigin);
    document.addEventListener('pointerdown', (event) => {
        if (mobileMenu.open && event.target instanceof Node && !mobileMenu.contains(event.target)) mobileMenu.open = false;
    });
    mobileBreakdown.addEventListener('click', () => {
        mobileBreakdown.setAttribute('aria-expanded', String(mobileBreakdown.getAttribute('aria-expanded') !== 'true'));
    });

    const cafeFields = get<HTMLElement>('[data-register-cafe]');
    const cafeFieldsOrigin = document.createComment('Café controls');
    cafeFields.before(cafeFieldsOrigin);

    function positionCafeFields(): void {
        if (phone.matches && !catalogLayout && !root.hasAttribute('data-mobile-checkout')) {
            orderBody.before(cafeFields);
        } else {
            cafeFieldsOrigin.after(cafeFields);
        }
    }

    function showMobileCheckout(open: boolean): void {
        root.toggleAttribute('data-mobile-checkout', open);
        positionCafeFields();
        if (open) {
            cartScroll = window.scrollY;
            setPaymentExpanded(true);
            mobileBack.focus({ preventScroll: true });
            window.scrollTo(0, 0);
        } else {
            mobileBreakdown.setAttribute('aria-expanded', 'false');
        }
        syncPaymentReview();
    }

    const splitWorkspace = get<HTMLElement>('[data-register-layout]');
    const layoutChoice = get<HTMLSelectElement>('#register-layout-choice');
    const layoutCart = get<HTMLElement>('[data-register-layout-cart]');
    const layoutCartHeading = get<HTMLElement>('[data-register-layout-cart] > h3');
    const orderTitle = get<HTMLElement>('.register-order-table-title');
    const mobileCart = get<HTMLElement>('[data-register-mobile-cart]');
    const layoutViewOption = root.querySelector<HTMLElement>('[data-layout-view-option]');
    const legacySplit = splitWorkspace.hasAttribute('data-register-split-layout');
    const totalRow = get<HTMLElement>('.register-checkout-content > .register-total');
    const totalOrigin = document.createComment('Register total');
    totalRow.before(totalOrigin);
    const checkoutAction = get<HTMLElement>('.register-checkout-action');
    const checkoutContent = get<HTMLElement>('.register-checkout-content');
    const reviewPayment = get<HTMLButtonElement>('[data-register-review-payment]');
    const backToOrder = get<HTMLButtonElement>('[data-register-back-to-order]');
    const paymentOrder = get<HTMLElement>('[data-register-payment-order]');
    const confirmOrder = get<HTMLElement>('[data-register-confirm-order]');
    const tabPaymentStatus = get<HTMLElement>('[data-register-tab-payment-status]');
    const reviewSendKitchen = get<HTMLButtonElement>('[data-register-review-send-kitchen]');
    let orderScroll = 0;

    reviewPayment.addEventListener('click', beginPaymentReview);
    reviewSendKitchen.addEventListener('click', () => hold.click());
    backToOrder.addEventListener('click', () => {
        setPaymentExpanded(false);
        void releaseTabPayment().then(() => reviewPayment.focus({ preventScroll: true }));
    });
    const cartActions = get<HTMLElement>('.register-catalog > .register-cart-actions');
    const cartActionsOrigin = document.createComment('Register cart actions');
    cartActions.before(cartActionsOrigin);
    const layoutOverrides = new Map<Mode, string>();

    function layoutStorageKey(): string {
        return `asdig-register-layout-${root.dataset.user}-${mode}`;
    }

    function applyRegisterLayout(): void {
        let override = layoutOverrides.get(mode) ?? '';
        if (!preview && !layoutOverrides.has(mode)) {
            try { override = localStorage.getItem(layoutStorageKey()) ?? ''; } catch { /* Browser storage is optional. */ }
        }
        layoutChoice.value = override === '1' || override === '2' ? override : '';
        catalogLayout = (layoutChoice.value || (mode === 'cafe' ? root.dataset.cafeLayout : root.dataset.retailLayout)) === '2';
        splitWorkspace.toggleAttribute('data-register-catalog-layout', catalogLayout);
        splitWorkspace.toggleAttribute('data-register-split-layout', !catalogLayout && (legacySplit || catalogArea.dataset.defaultCatalogDisplay === 'inline'));
        layoutCart.hidden = !catalogLayout;
        orderTitle.hidden = catalogLayout;
        catalogToggle.hidden = catalogDisabled || catalogLayout;
        if (layoutViewOption) layoutViewOption.hidden = catalogLayout;
        popupCatalog = catalogDisabled || (!catalogLayout && !legacySplit && catalogArea.dataset.defaultCatalogDisplay === 'popup');
        catalogArea.dataset.catalogDisplay = popupCatalog ? 'popup' : 'inline';
        setCatalogVisibility(catalogPinned || !popupCatalog || Boolean(search.value.trim()));
        mobileBack.textContent = catalogLayout ? '← Back to catalog' : '← Back to cart';
        if (catalogLayout) {
            layoutCart.append(cartActions);
            checkoutAction.prepend(totalRow);
        } else {
            totalOrigin.after(totalRow);
            cartActionsOrigin.after(cartActions);
        }
        renderProducts();
        syncMobileLayout();
        syncCommentDisclosure();
        if (!catalogResults.hidden) void lookup();
    }

    layoutChoice.addEventListener('change', () => {
        layoutOverrides.set(mode, layoutChoice.value);
        try {
            if (layoutChoice.value) localStorage.setItem(layoutStorageKey(), layoutChoice.value);
            else localStorage.removeItem(layoutStorageKey());
        } catch { /* Browser storage is optional. */ }
        applyRegisterLayout();
    });

    function syncMobileLayout(): void {
        root.toggleAttribute('data-register-compact', phone.matches);
        if (!usesDesktopPaymentReview()) root.removeAttribute('data-register-reviewing-payment');
        if (phone.matches) {
            mobileMenuPanel.append(accountActions, productActions);
            if (catalogLayout) layoutCartHeading.after(orderBody);
            else mobileCart.append(orderBody);
            positionCafeFields();
            root.append(alertDialog);
        } else {
            mobileMenu.open = false;
            accountOrigin.after(accountActions);
            productActionsOrigin.after(productActions);
            if (catalogLayout) layoutCartHeading.after(orderBody);
            else orderBodyOrigin.after(orderBody);
            alertOrigin.after(alertDialog);
            showMobileCheckout(false);
        }
        if (tabPayment?.ownsLock && !root.hasAttribute('data-register-reviewing-payment') && !root.hasAttribute('data-mobile-checkout')) {
            void releaseTabPayment();
        }
        renderCart();
    }

    const saleComment = get<HTMLDetailsElement>('[data-register-comment]');
    function syncCommentDisclosure(): void {
        saleComment.open = (!catalogLayout && !phone.matches) || Boolean(note.value.trim() || receiptNote.checked);
    }
    syncCommentDisclosure();
    for (const viewport of [handset, compactCatalog]) {
        viewport.addEventListener('change', () => {
            syncCommentDisclosure();
            syncMobileLayout();
        });
    }
    mobileReview.addEventListener('click', beginPaymentReview);
    mobileBack.addEventListener('click', () => {
        showMobileCheckout(false);
        void releaseTabPayment().then(() => mobileReview.focus({ preventScroll: true }));
        window.scrollTo(0, cartScroll);
    });
    mobileHold.addEventListener('click', () => hold.click());
    window.addEventListener('pagehide', () => {
        if (!saving) void releaseTabPayment();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted && tabPayment && !tabPayment.ownsLock) {
            setPaymentExpanded(false);
            showMobileCheckout(false);
            void checkTabPayment(tabPayment);
        }
    });
    get<HTMLButtonElement>('[data-register-mobile-held]').addEventListener('click', () => {
        get<HTMLButtonElement>('[data-register-held]').click();
    });

    complete.addEventListener('click', () => {
        if (orderLayout) return;
        const opening = paymentDetails.hidden;
        setPaymentExpanded(opening);
        if (opening && payment.value === 'cash') cash.focus();
    });

    function positionOrderDialog(element: HTMLDialogElement): void {
        if (!element.open) return;
        const screenCentered = !catalogLayout;
        element.toggleAttribute('data-register-screen-centered', screenCentered);
        positionOrderOverlay(element, screenCentered);
    }

    function positionOrderOverlay(element: HTMLElement, screenCentered = false): void {
        const orderPanel = get<HTMLElement>('.register-order').getBoundingClientRect();
        const section = screenCentered
            ? new DOMRect(0, 0, window.innerWidth, window.innerHeight)
            : orderPanel.width ? orderPanel : root.getBoundingClientRect();
        const room = 8;
        element.style.width = `${Math.max(0, Math.min(section.width - room * 2, window.innerWidth - room * 2))}px`;
        const dialog = element.getBoundingClientRect();
        const left = Math.max(room, Math.min(section.left + (section.width - dialog.width) / 2, window.innerWidth - dialog.width - room));
        element.style.left = `${left}px`;
        const top = Math.max(0, section.top);
        const bottom = Math.min(window.innerHeight, section.bottom);
        const center = bottom > top ? (top + bottom) / 2 : window.innerHeight / 2;
        element.style.top = `${Math.max(dialog.height / 2 + room, Math.min(center, window.innerHeight - dialog.height / 2 - room))}px`;
    }

    function positionOrderDialogs(): void {
        if (!status.hidden && status.classList.contains('register-status-order')) positionOrderOverlay(status);
        positionOrderDialog(confirmation);
        positionOrderDialog(success);
        positionOrderDialog(alertDialog);
        positionOrderDialog(customerDialog);
        positionOrderDialog(cancelOrderDialog);
        positionOrderDialog(saveOrderDialog);
        positionOrderDialog(orderSavedDialog);
        positionOrderDialog(reprintDialog);
        positionOrderDialog(groupDialog);
    }

    window.addEventListener('resize', positionOrderDialogs);
    window.addEventListener('scroll', positionOrderDialogs, true);

    get<HTMLFormElement>('[data-register-payment]').addEventListener('submit', (event) => {
        event.preventDefault();
        if (saving || complete.disabled || paymentDetails.hidden) return;
        if (tabPayment && !tabPayment.ownsLock) return;
        if (usesDesktopPaymentReview() && !root.hasAttribute('data-register-reviewing-payment')) return;
        const { due, points, value, credit } = accountPayment();
        const covered = due === 0 && value + credit > 0;
        const tender = covered ? 'customer-balance' : payment.value;
        const split = !covered && splitSelected;
        const received = tender === 'cash' ? formatCashReceived() : NaN;
        const approvalThreshold = Number(root.dataset.approvalDiscountAt ?? 0);
        const discount = [...cartLines.values()].reduce((sum, line) =>
            sum + (beforeManualDiscount(line) - unitPrice(line)) * line.quantity, 0);
        get<HTMLElement>('[data-register-approval-reason-row]').hidden = approvalThreshold <= 0 || discount < approvalThreshold;
        const methodForBalance = secondPayment.value;
        const effectiveMethod = split ? methodForBalance : tender;
        const invoicing = split && methodForBalance === 'invoice';
        try {
            order();
            if (tender === 'cash' && split) {
                if (invoicing && !customer) {
                    customerSearch.focus();
                    throw new Error('Select a registered customer to invoice the balance.');
                }
                if (!Number.isSafeInteger(received) || received <= 0 || received >= due) {
                    cash.focus();
                    throw new Error('Enter cash greater than zero and less than the sale total.');
                }
                if (invoicing && !invoiceDate.value) {
                    invoiceDate.focus();
                    throw new Error('Enter an invoice due date.');
                }
            } else if (tender === 'cash' && (!Number.isSafeInteger(received) || received < due)) {
                cash.focus();
                throw new Error('Enter cash received that covers the total due.');
            }
            if (effectiveMethod === 'gift-card' && !giftCode.value.trim()) {
                giftCode.focus();
                throw new Error('Enter the gift card code.');
            }
            if (root.dataset.paymentReferenceRequired === '1' && ['card', 'qris', 'transfer'].includes(effectiveMethod) && !cardReference.value.trim()) {
                cardReference.focus();
                throw new Error('Enter the payment reference.');
            }
            if (['card', 'qris', 'transfer'].includes(effectiveMethod) && !externalPayment.checked) {
                throw new Error('Confirm that the external payment has been received.');
            }
        } catch (failure) {
            notify(failure instanceof Error ? failure.message : 'Check the payment details.', true);
            return;
        }
        const balanceLabel = secondPayment.selectedOptions[0]?.textContent ?? methodForBalance;
        const method = covered ? 'Customer balance' : split ? `Cash + ${balanceLabel}` : payment.selectedOptions[0]?.textContent ?? tender;
        get<HTMLButtonElement>('[data-register-confirm-submit]').textContent =
            invoicing ? 'Complete sale & issue invoice' : 'Confirm and complete sale';
        confirmation.querySelectorAll<HTMLElement>('[data-register-confirm-invoice-row]').forEach((row) => {
            row.hidden = !split || (row.hasAttribute('data-register-confirm-invoice-date-row') && !invoicing);
        });
        get<HTMLElement>('[data-register-confirm-card-row]').hidden = !['card', 'transfer', 'qris'].includes(effectiveMethod) || !cardReference.value.trim();
        get<HTMLElement>('[data-register-confirm-reference-label]').textContent = effectiveMethod === 'transfer' ? 'Transfer reference' : effectiveMethod === 'qris' ? 'QRIS reference' : 'Terminal reference';
        get<HTMLElement>('[data-register-confirm-card-reference]').textContent = cardReference.value.trim();
        get<HTMLElement>('[data-register-confirm-method]').textContent = method;
        get<HTMLElement>('[data-register-confirm-total]').textContent = money(due);
        get<HTMLElement>('[data-register-confirm-points-row]').hidden = points === 0;
        get<HTMLElement>('[data-register-confirm-points]').textContent = `${idr.format(points)} · ${money(value)}`;
        get<HTMLElement>('[data-register-confirm-credit-row]').hidden = credit === 0;
        get<HTMLElement>('[data-register-confirm-credit]').textContent = money(credit);
        confirmation.querySelectorAll<HTMLElement>('[data-register-confirm-cash]').forEach((row) => {
            row.hidden = tender !== 'cash' || (split && row.hasAttribute('data-register-cash-change-only'));
        });
        if (tender === 'cash') {
            get<HTMLElement>('[data-register-confirm-received]').textContent = money(received);
            get<HTMLElement>('[data-register-confirm-change]').textContent = money(received - due);
        }
        if (split) {
            get<HTMLElement>('[data-register-confirm-balance-label]').textContent = invoicing ? 'Invoiced' : balanceLabel;
            get<HTMLElement>('[data-register-confirm-invoice]').textContent = money(due - received);
            get<HTMLElement>('[data-register-confirm-invoice-date]').textContent = invoiceDate.value;
        }
        confirmation.returnValue = '';
        confirmation.showModal();
        positionOrderDialog(confirmation);
    });

    const sendReceipt = root.querySelector<HTMLButtonElement>('[data-register-send-receipt]');
    let receiptDeliveryUrl = '';
    if (sendReceipt) {
        const dialog = get<HTMLDialogElement>('[data-receipt-delivery-dialog]');
        const status = get<HTMLElement>('[data-receipt-delivery-status]');
        const share = get<HTMLElement>('[data-receipt-share]');
        const whatsapp = get<HTMLAnchorElement>('[data-receipt-whatsapp]');
        const telegram = get<HTMLAnchorElement>('[data-receipt-telegram]');
        const emailForm = get<HTMLFormElement>('[data-receipt-email-form]');
        const email = get<HTMLInputElement>('#receipt-email');
        const emailSubmit = emailForm.querySelector<HTMLButtonElement>('button')!;
        let emailUrl: string | null = null;
        sendReceipt.addEventListener('click', async () => {
            if (!receiptDeliveryUrl || sendReceipt.disabled) return;
            sendReceipt.disabled = true;
            status.textContent = 'Loading delivery options…';
            share.hidden = emailForm.hidden = true;
            dialog.showModal();
            try {
                const delivery = await request<{ email_url: string | null; email: string | null; whatsapp: string | null; telegram: string | null }>(receiptDeliveryUrl);
                emailUrl = delivery.email_url;
                email.value = delivery.email ?? '';
                emailForm.hidden = !emailUrl;
                whatsapp.hidden = !delivery.whatsapp;
                telegram.hidden = !delivery.telegram;
                whatsapp.href = delivery.whatsapp ?? '';
                telegram.href = delivery.telegram ?? '';
                share.hidden = !delivery.whatsapp && !delivery.telegram;
                status.textContent = share.hidden && emailForm.hidden
                    ? 'Receipt delivery is disabled in Store settings.'
                    : 'Receipt links expire after 7 days.';
            } catch (failure) {
                status.textContent = failure instanceof Error ? failure.message : 'Could not load delivery options.';
            } finally {
                sendReceipt.disabled = false;
            }
        });
        emailForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!emailUrl || emailSubmit.disabled) return;
            emailSubmit.disabled = true;
            status.textContent = 'Sending receipt…';
            try {
                await request(emailUrl, { method: 'POST', body: JSON.stringify({ email: email.value.trim() }) });
                status.textContent = 'Receipt emailed.';
            } catch (failure) {
                status.textContent = failure instanceof Error ? failure.message : 'Could not email the receipt.';
            } finally {
                emailSubmit.disabled = false;
            }
        });
    }

    confirmation.addEventListener('close', () => {
        if (confirmation.returnValue !== 'confirm' || complete.disabled || (tabPayment && !tabPayment.ownsLock)) return;
        void withLoader('Completing sale…', async () => {
            const balance = accountPayment();
            const covered = balance.due === 0 && balance.value + balance.credit > 0;
            const tender = covered ? 'customer-balance' : payment.value;
            const split = !covered && splitSelected;
            const method = split ? secondPayment.value : tender;
            const result = await request<CompletedOrder>(endpoint.checkout, {
                method: 'POST',
                body: JSON.stringify({
                    ...order(), token: saleToken, payment_lock_required: tabPayment !== null,
                    expected_location_id: root.dataset.activeOutlet ? Number(root.dataset.activeOutlet) : null,
                    payment: split ? `cash-${secondPayment.value}` : tender, expected_total: total(),
                    loyalty_points: balance.points, store_credit: balance.credit,
                    approval_reason: get<HTMLInputElement>('[data-register-approval-reason]').value.trim() || null,
                    invoice_due_on: split && secondPayment.value === 'invoice' ? invoiceDate.value : null,
                    cash_received: tender === 'cash' && cash.value !== '' ? cashReceived() : null,
                    gift_code: method === 'gift-card' ? giftCode.value.trim() : null,
                    external_confirmed: externalPayment.checked,
                    qris_reference: method === 'qris' ? cardReference.value.trim() || null : null,
                    card_reference: method === 'card' ? cardReference.value.trim() || null : null,
                    card_provider: method === 'card' ? cardProvider.value.trim() || null : null,
                    card_network: method === 'card' ? cardNetwork.value || null : null,
                    transfer_reference: method === 'transfer' ? cardReference.value.trim() || null : null,
                    transfer_bank: method === 'transfer' ? cardProvider.value.trim() || null : null,
                }),
            });
            if (tabPayment) tabPayment.ownsLock = false;
            resetOrder();
            showMobileCheckout(false);
            get<HTMLAnchorElement>('[data-register-receipt]').href = result.receipt;
            const printReceipt = new URL(result.receipt, window.location.href);
            printReceipt.searchParams.set('print', '1');
            get<HTMLAnchorElement>('[data-register-print-receipt]').href = printReceipt.href;
            receiptDeliveryUrl = result.delivery;
            const kitchen = get<HTMLAnchorElement>('[data-register-kitchen]');
            kitchen.href = result.kitchen ?? '';
            kitchen.hidden = result.kitchen === null;
            get<HTMLElement>('[data-register-completed-receipt]').textContent = result.receipt_number;
            get<HTMLElement>('[data-register-completed-total]').textContent = money(result.total);
            get<HTMLElement>('[data-register-completed-change-row]').hidden = result.change === null;
            get<HTMLElement>('[data-register-completed-change]').textContent = result.change === null ? '' : money(result.change);
            window.scrollTo({ top: 0 });
            success.showModal();
            positionOrderDialog(success);
            void lookup();
        });
    });

    let initialMode: Mode = 'retail';
    if (!preview && !fixedMode) {
        try {
            if (localStorage.getItem(`asdig-register-mode-${root.dataset.user}`) === 'cafe') initialMode = 'cafe';
        } catch { /* Use the retail default. */ }
    }
    payment.value = root.dataset.defaultPayment ?? 'cash';
    setDefaultTiming();
    setMode(fixedMode ?? initialMode);
    updatePayment();
}
