export function initializeAdminSales(scope: ParentNode, initializeInventory: (scope: ParentNode) => void): void {
    const sales = scope.querySelector<HTMLElement>('[data-admin-sales], [data-admin-inventory], [data-admin-customers], [data-admin-operation]');
    if (!sales) return;

    const overview = sales.hasAttribute('data-admin-overview');
    const customers = sales.hasAttribute('data-admin-customers');
    const inventoryRecord = sales.dataset.adminInventory;
    const operationRecord = sales.dataset.adminOperation;
    const editableList = customers || inventoryRecord !== undefined || operationRecord !== undefined;
    const recordName = customers ? 'customer' : inventoryRecord ?? operationRecord ?? 'item';
    const tableFragment = overview ? 'overview-results' : customers ? 'customers-table' : inventoryRecord !== undefined ? 'inventory-table' : 'sales-table';
    const recordStatus = sales.querySelector<HTMLElement>('[data-record-status]');
    const filters = sales.querySelector<HTMLFormElement>('.sales-filters');
    const table = sales.querySelector<HTMLElement>('[data-sales-table]');
    const loader = sales.querySelector<HTMLElement>('[data-sales-loader]');
    const tableError = sales.querySelector<HTMLElement>('[data-sales-error]');
    const dialog = sales.querySelector<HTMLDialogElement>('dialog')!;
    const detail = dialog.querySelector<HTMLElement>('[data-sale-detail-content]')!;
    const detailStatus = dialog.querySelector<HTMLElement>('[data-sale-detail-status]')!;
    const detailError = dialog.querySelector<HTMLElement>('[data-sale-detail-error]')!;
    const title = dialog.querySelector<HTMLElement>('#sale-detail-title')!;
    const close = dialog.querySelector<HTMLButtonElement>('[data-sale-close]')!;
    const receiptDialog = sales.querySelector<HTMLDialogElement>('[data-sale-receipt-dialog]')!;
    const receiptFrame = receiptDialog.querySelector<HTMLIFrameElement>('iframe')!;
    const receiptClose = receiptDialog.querySelector<HTMLButtonElement>('[data-sale-receipt-close]')!;
    let tableRequest: AbortController | undefined;
    let detailRequest: AbortController | undefined;
    let filterTimer: number | undefined;
    let writing = false;
    const itemOverview = dialog.querySelector<HTMLElement>('[data-item-overview]');
    const itemTabs = dialog.querySelector<HTMLElement>('[data-item-tabs]');
    const overviewTab = dialog.querySelector<HTMLButtonElement>('[data-item-overview-tab]');
    let itemTrigger: HTMLAnchorElement | undefined;
    let itemUrl: string | undefined;
    let itemDirty = false;

    function confirmItemChange(): boolean {
        return !itemDirty || window.confirm('Discard unsaved item changes?');
    }

    async function openItemPanel(url: string, mode: string): Promise<void> {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        itemUrl = url;
        itemDirty = false;
        if (itemOverview) itemOverview.hidden = true;
        overviewTab?.removeAttribute('aria-current');
        detail.replaceChildren();
        detailError.hidden = true;
        detailStatus.textContent = 'Loading…';
        detailStatus.hidden = false;
        itemTabs?.querySelectorAll<HTMLAnchorElement>('[data-item-action]').forEach(tab => {
            if (tab.dataset.itemAction === mode) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
            if (mode !== 'edit' && tab.dataset.itemAction !== 'edit' && !tab.hidden) {
                const destination = new URL(tab.href);
                const location = new URL(url).searchParams.get('location');
                if (location) destination.searchParams.set('location', location);
                else destination.searchParams.delete('location');
                tab.href = destination.href;
            }
        });

        try {
            const response = await fetch(url, { cache: 'no-store', signal: request.signal });
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted) return;
            const panel = page.querySelector(mode === 'edit' ? '#admin-content .inventory-form-panel' : '[data-item-movements]');
            if (!panel) throw new Error();
            detail.replaceChildren(panel);
            initializeInventory(detail);
        } catch {
            if (!request.signal.aborted) {
                detailError.textContent = 'This item section could not be loaded. Select the tab to try again.';
                detailError.hidden = false;
            }
        } finally {
            if (detailRequest === request) detailStatus.hidden = true;
        }
    }

    function showItemOverview(link: HTMLAnchorElement, refreshActions = false): void {
        if (!itemOverview || !itemTabs || !overviewTab) return;
        detailRequest?.abort();
        detail.replaceChildren();
        detailStatus.hidden = true;
        detailError.hidden = true;
        itemDirty = false;
        itemUrl = undefined;
        overviewTab.setAttribute('aria-current', 'page');
        itemTabs.hidden = false;
        itemTabs.querySelector('[data-item-action][aria-current]')?.removeAttribute('aria-current');
        itemOverview.hidden = false;
        itemTrigger = link;
        title.textContent = link.textContent?.trim() ?? 'Item';
        itemOverview.querySelectorAll<HTMLElement>('[data-item-summary]').forEach(field => {
            field.textContent = link.getAttribute(`data-item-${field.dataset.itemSummary}`) || '—';
        });
        if (!refreshActions) {
            overviewTab.focus({ preventScroll: true });
            return;
        }
        dialog.classList.add('item-workspace-dialog');
        const tabs = Array.from(itemTabs.querySelectorAll<HTMLAnchorElement>('[data-item-action]'));
        for (const tab of tabs) {
            const url = link.getAttribute(`data-item-${tab.dataset.itemAction}`);
            tab.hidden = !url;
            if (url) tab.href = url;
        }
        if (!dialog.open) {
            link.focus({ preventScroll: true });
            dialog.showModal();
        }
    }
    let saleLink: string | undefined;
    let listScroll: { x: number; y: number } | undefined;

    function filterUrl(filters: HTMLFormElement): URL {
        const url = new URL(filters.action);
        for (const [key, value] of new FormData(filters)) {
            if (customers && key === 'status' && value === 'active') continue;
            if (typeof value === 'string' && value.trim()) url.searchParams.set(key, value.trim());
        }
        return url;
    }

    async function loadTable(url: URL): Promise<void> {
        if (!table || !loader || !tableError) return;
        tableRequest?.abort();
        const request = new AbortController();
        tableRequest = request;
        loader.hidden = false;
        tableError.hidden = true;
        table.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal, cache: 'no-store', headers: { 'X-Admin-Fragment': tableFragment } });
            if (!response.ok) throw new Error();
            const markup = await response.text();
            if (request.signal.aborted || !table.isConnected) return;
            const result = document.createElement('template');
            result.innerHTML = markup;
            if (!result.content.querySelector('[data-sales-results]')) throw new Error();
            const scrollX = window.scrollX;
            const scrollY = window.scrollY;
            const scrollOffsets = Array.from(table.querySelectorAll('.inventory-table-wrap'), wrap => wrap.scrollLeft);
            table.replaceChildren(result.content);
            if (editableList || overview) {
                table.querySelectorAll('.inventory-table-wrap').forEach((wrap, index) => {
                    wrap.scrollLeft = scrollOffsets[index] ?? 0;
                });
                window.scrollTo(scrollX, scrollY);
            }
            if (!overview) history.replaceState(history.state, '', url);
        } catch {
            if (!request.signal.aborted && table.isConnected) {
                tableError.textContent = overview
                    ? 'The change was saved. Reload this page to refresh the totals and rows.'
                    : editableList
                    ? `The ${recordName} list could not be refreshed. Search again or use Reset to retry.`
                    : 'Sales could not be loaded. Change a filter or use Reset to try again.';
                tableError.hidden = false;
            }
        } finally {
            if (tableRequest === request) {
                loader.hidden = true;
                table.setAttribute('aria-busy', 'false');
            }
        }
    }

    function refreshFilters(delay = 0): void {
        if (!filters || !table) return;
        window.clearTimeout(filterTimer);
        tableRequest?.abort();
        filterTimer = window.setTimeout(() => {
            if (!table.isConnected) return;
            const url = filterUrl(filters);
            const from = url.searchParams.get('from');
            const to = url.searchParams.get('to');
            if (from && to && from > to && tableError) {
                tableError.textContent = 'The end date must be on or after the start date.';
                tableError.hidden = false;
                return;
            }
            void loadTable(url);
        }, delay);
    }

    filters?.querySelector('[name="q"]')?.addEventListener('input', () => refreshFilters(250));
    filters?.addEventListener('change', (event) => {
        if (event.target instanceof HTMLSelectElement
            || (event.target instanceof HTMLInputElement && event.target.type === 'date')) refreshFilters();
    });
    filters?.addEventListener('submit', (event) => {
        event.preventDefault();
        refreshFilters();
    });
    filters?.addEventListener('reset', (event) => {
        event.preventDefault();
        filters?.querySelectorAll<HTMLInputElement | HTMLSelectElement>('input, select').forEach(control => { control.value = customers && control.name === 'status' ? 'active' : ''; });
        refreshFilters();
    });

    function renderDetail(markup: string): void {
        const result = document.createElement('template');
        result.innerHTML = markup;
        if (!result.content.querySelector('[data-sale-detail-result]')) throw new Error();
        detail.replaceChildren(result.content);
    }

    async function openDetail(link: HTMLAnchorElement): Promise<void> {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        detail.replaceChildren();
        dialog.classList.remove('admin-dialog-compact');
        detailError.hidden = true;
        const recordEdit = link.hasAttribute('data-record-edit');
        title.textContent = recordEdit ? `Edit ${recordName}` : operationRecord ? `${recordName.charAt(0).toUpperCase()}${recordName.slice(1)} details` : 'Sale details';
        detailStatus.textContent = recordEdit ? `Loading ${recordName}…` : operationRecord ? 'Loading details…' : 'Loading sale…';
        detailStatus.hidden = false;
        if (!dialog.open) dialog.showModal();
        else close.focus({ preventScroll: true });
        try {
            const response = await fetch(link.href, {
                signal: request.signal,
                cache: 'no-store',
                headers: recordEdit ? { Accept: 'text/html', 'X-Admin-Fragment': 'edit-form' } : { 'X-Admin-Fragment': 'sale-detail' },
            });
            if (!response.ok) throw new Error();
            const markup = await response.text();
            if (request.signal.aborted) return;
            if (recordEdit) {
                const page = new DOMParser().parseFromString(markup, 'text/html');
                const panel = page.querySelector('#admin-content .inventory-form-panel');
                if (!panel) throw new Error();
                detail.replaceChildren(panel);
                initializeInventory(detail);
                const fields = panel.querySelectorAll('form[data-record-modal-form] :is(input:not([type="hidden"]), select, textarea)');
                dialog.classList.toggle('admin-dialog-compact', fields.length > 0 && fields.length <= 2);
            } else {
                renderDetail(markup);
            }
        } catch {
            if (!request.signal.aborted) {
                detailError.textContent = recordEdit ? `The ${recordName} form could not be loaded.` : 'Details could not be loaded.';
                detailError.hidden = false;
            }
        } finally {
            if (detailRequest === request) detailStatus.hidden = true;
        }
    }

    sales.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const modalLink = 'a[data-item-workspace], a[data-sale-view], a[data-record-edit]';
        let link = event.target.closest<HTMLAnchorElement>('a');
        if (!link && !event.target.closest('button, input, select, textarea, label, summary, [contenteditable], [role="button"], [role="link"], [draggable="true"]')
            && !window.getSelection()?.toString()) {
            link = event.target.closest('tbody tr')?.querySelector<HTMLAnchorElement>(modalLink) ?? null;
        }
        if (table && link?.closest('.inventory-pagination')) {
            event.preventDefault();
            window.clearTimeout(filterTimer);
            void loadTable(new URL(link.href));
            return;
        }
        if (link?.matches('[data-item-workspace]')) {
            event.preventDefault();
            if (!writing) showItemOverview(link, true);
            return;
        }
        if (!link?.matches('[data-sale-view], [data-record-edit]')) return;
        event.preventDefault();
        if (writing) return;
        if ((editableList || overview) && !dialog.open) listScroll = { x: window.scrollX, y: window.scrollY };
        if (overview) saleLink = link.hasAttribute('data-sale-view') ? link.href : undefined;
        if (!dialog.open) link.focus({ preventScroll: true });
        void openDetail(link);
    });

    close.addEventListener('click', () => { if (!writing && confirmItemChange()) dialog.close(); });
    dialog.addEventListener('cancel', (event) => { if (writing || !confirmItemChange()) event.preventDefault(); });
    itemTabs?.addEventListener('click', event => {
        const tab = event.target instanceof Element ? event.target.closest<HTMLAnchorElement>('[data-item-action]') : null;
        if (!tab) return;
        event.preventDefault();
        if (!writing && confirmItemChange()) {
            void openItemPanel(tab.href, tab.dataset.itemAction ?? 'edit');
        }
    });
    overviewTab?.addEventListener('click', () => {
        if (!writing && itemTrigger && itemUrl && confirmItemChange()) showItemOverview(itemTrigger);
    });
    dialog.addEventListener('close', () => {
        detailRequest?.abort();
        if (itemTrigger) {
            const trigger = Array.from(table?.querySelectorAll<HTMLAnchorElement>('[data-item-workspace]') ?? [])
                .find(link => link.href === itemTrigger?.href);
            (trigger ?? filters?.querySelector<HTMLElement>('[name="q"]'))?.focus({ preventScroll: true });
            itemTrigger = undefined;
            itemUrl = undefined;
            itemDirty = false;
        }
        if (overview && saleLink && document.activeElement === document.body) {
            const row = Array.from(table?.querySelectorAll<HTMLAnchorElement>('[data-sale-view]') ?? [])
                .find(link => link.href === saleLink);
            (row ?? table?.querySelector<HTMLElement>('[data-overview-sales-heading]'))?.focus({ preventScroll: true });
        }
    });
    receiptClose.addEventListener('click', () => receiptDialog.close());
    receiptDialog.addEventListener('close', () => receiptFrame.removeAttribute('src'));
    receiptFrame.addEventListener('load', () => {
        receiptFrame.contentDocument?.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !event.defaultPrevented && receiptDialog.open) {
                event.preventDefault();
                receiptDialog.close();
            }
        });
    });

    detail.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const receipt = event.target.closest<HTMLAnchorElement>('[data-sale-receipt]');
        if (receipt && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            const url = new URL(receipt.href);
            url.searchParams.set('preview', '1');
            receipt.focus({ preventScroll: true });
            receiptFrame.src = url.href;
            receiptDialog.showModal();
        }
        if (itemTrigger) {
            const link = event.target.closest<HTMLAnchorElement>('[data-item-movements] a');
            if (link && new URL(link.href).searchParams.has('movement')) {
                event.preventDefault();
                if (!writing && confirmItemChange()) {
                    void openItemPanel(link.href, new URL(link.href).searchParams.get('movement') ?? 'history');
                }
                return;
            }
        }
        if (event.target.closest('[data-record-edit-cancel]')) {
            event.preventDefault();
            if (!writing && confirmItemChange()) {
                if (itemTrigger) showItemOverview(itemTrigger);
                else dialog.close();
            }
        }
    });
    detail.addEventListener('input', event => {
        if (!itemTrigger || !(event.target instanceof Element)) return;
        if (event.target.closest('[data-item-adjustment], [data-record-modal-form]')) itemDirty = true;
        if (event.target instanceof HTMLInputElement && event.target.name === 'delta') {
            const field = event.target;
            const form = field.form;
            const output = form?.querySelector<HTMLOutputElement>('[data-item-quantity]');
            const current = form ? Number(new FormData(form).get('expected')) : 0;
            if (output) output.value = field.value && !field.validity.badInput
                ? (current + field.valueAsNumber).toLocaleString('id-ID') : current.toLocaleString('id-ID');
        }
    });

    detail.addEventListener('submit', async (event) => {
        if (!(event.target instanceof HTMLFormElement)) return;
        if (itemTrigger && event.target.method === 'get' && event.target.closest('[data-item-movements]')) {
            event.preventDefault();
            const url = new URL(event.target.action);
            new FormData(event.target).forEach((value, key) => url.searchParams.set(key, String(value)));
            if (!writing && confirmItemChange()) void openItemPanel(url.href, url.searchParams.get('movement') ?? 'history');
            return;
        }
        const stockForm = event.target.hasAttribute('data-item-adjustment');
        const recordForm = (editableList || overview) && event.target.hasAttribute('data-record-modal-form');
        if (!recordForm && !stockForm && !event.target.closest('[data-sale-detail-result]')) return;
        event.preventDefault();
        if (writing) return;
        const form = event.target;
        const body = new FormData(form, event.submitter);
        const submit = form.querySelector('button');
        writing = true;
        close.disabled = true;
        if (submit) submit.disabled = true;
        detailError.hidden = true;
        detailStatus.textContent = stockForm ? 'Saving stock adjustment…' : recordForm ? `Saving ${recordName}…` : 'Updating sale…';
        detailStatus.hidden = false;
        try {
            const headers = new Headers({ Accept: 'application/json' });
            if (!recordForm && !stockForm) headers.set('X-Admin-Fragment', 'sale-detail');
            const response = await fetch(form.action, {
                method: 'POST', body, headers,
            });
            if (response.status === 422) {
                const error = await response.json();
                detailError.textContent = Object.values<string[]>(error.errors ?? {}).flat().join(' ') || 'Check the form and try again.';
                detailError.hidden = false;
                return;
            }
            if (!response.ok) throw new Error();
            if (stockForm && itemUrl) {
                const result = await response.json();
                if (!result.message) throw new Error();
                await openItemPanel(itemUrl, 'adjust');
                const feedback = document.createElement('p');
                feedback.className = 'inventory-feedback';
                feedback.setAttribute('role', 'status');
                feedback.textContent = result.message;
                detail.prepend(feedback);
                await loadTable(new URL(location.href));
                const updated = Array.from(table?.querySelectorAll<HTMLAnchorElement>('[data-item-workspace]') ?? [])
                    .find(link => link.href === itemTrigger?.href);
                if (updated) itemTrigger = updated;
                return;
            }
            if (recordForm) {
                const saved = await response.json();
                if (!saved.id) throw new Error();
                const editUrl = new URL(form.action);
                editUrl.pathname += '/edit';
                if (itemTrigger) {
                    const updatedName = typeof saved.name === 'string' ? saved.name : itemTrigger.textContent;
                    itemTrigger.textContent = updatedName;
                    itemTrigger.dataset.itemCode = saved.code ?? '';
                    if (typeof saved.price === 'number') itemTrigger.dataset.itemPrice = `Rp ${saved.price.toLocaleString('id-ID')}`;
                    await loadTable(new URL(location.href));
                    const updated = Array.from(table?.querySelectorAll<HTMLAnchorElement>('[data-item-workspace]') ?? [])
                        .find(link => link.dataset.itemEdit === editUrl.href);
                    showItemOverview(updated ?? itemTrigger);
                    return;
                }
                dialog.close();
                await loadTable(new URL(location.href));
                if (recordStatus) {
                    recordStatus.textContent = `${recordName.charAt(0).toUpperCase()}${recordName.slice(1)} saved.`;
                    recordStatus.hidden = false;
                }
                const row = Array.from(table?.querySelectorAll<HTMLAnchorElement>('[data-record-edit]') ?? [])
                    .find(link => link.href === editUrl.href);
                (row ?? filters?.querySelector<HTMLElement>('[name="q"]') ?? table?.querySelector<HTMLElement>('[data-overview-stock-heading]'))?.focus({ preventScroll: true });
                if (listScroll) window.scrollTo(listScroll.x, listScroll.y);
                return;
            }
            renderDetail(await response.text());
            await loadTable(new URL(location.href));
        } catch {
            detailError.textContent = recordForm
                ? `The ${recordName} save could not be confirmed. Check the record before trying again.`
                : stockForm ? 'The stock adjustment could not be confirmed. Check Item History before retrying.'
                    : 'The sale update could not be confirmed. Open the sale again to check its status.';
            detailError.hidden = false;
        } finally {
            writing = false;
            detailStatus.hidden = true;
            close.disabled = false;
            if (submit) submit.disabled = false;
            if (!form.isConnected && dialog.open && !itemTrigger) close.focus();
        }
    });
}
