import { initializeAdminNavigation } from './admin-navigation';
import { initializeAdminSales } from './admin-sales';
import { initializeRoleSetup, confirmRoleNavigation } from './admin-role-setup';
import { initializeRegister } from './register';

const admin = document.querySelector<HTMLElement>('.admin');
const menuToggle = document.querySelector<HTMLButtonElement>('[data-admin-menu-toggle]');

if (admin && menuToggle) {
    const mobileLayout = window.matchMedia('(max-width: 48rem)');

    const workspace = admin.querySelector<HTMLElement>('.admin-workspace');
    const setSidebarOpen = (open: boolean) => {
        admin.classList.toggle('admin-menu-collapsed', !open);
        menuToggle.setAttribute('aria-expanded', String(open));
        const drawerOpen = open && mobileLayout.matches;
        admin.classList.toggle('admin-mobile-drawer-open', drawerOpen);
        if (workspace) workspace.inert = drawerOpen;
    };

    const closeHeaderMenus = () => {
        admin.querySelectorAll<HTMLDetailsElement>('.admin-header-menu[open]').forEach((menu) => {
            menu.open = false;
        });
    };

    mobileLayout.addEventListener('change', ({ matches }) => setSidebarOpen(!matches));
    menuToggle.addEventListener('click', () => {
        const opening = menuToggle.getAttribute('aria-expanded') === 'false';
        if (opening) closeHeaderMenus();
        setSidebarOpen(opening);

        if (opening && mobileLayout.matches) {
            admin.querySelector<HTMLElement>('.admin-brand')?.focus();
        }
    });
    admin.querySelectorAll('[data-admin-sidebar-dismiss]').forEach(control => {
        control.addEventListener('click', () => {
            setSidebarOpen(false);
            menuToggle.focus();
        });
    });
    admin.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobileLayout.matches && menuToggle.getAttribute('aria-expanded') === 'true') {
            setSidebarOpen(false);
            menuToggle.focus();
        }
    });

    setSidebarOpen(!mobileLayout.matches);
    menuToggle.hidden = false;

    admin.querySelectorAll<HTMLDetailsElement>('.admin-header-menu').forEach((menu) => {
        menu.addEventListener('toggle', () => {
            if (menu.open && mobileLayout.matches) setSidebarOpen(false);
        });
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('.admin-header-menu')) {
            closeHeaderMenus();
        }
    });

    admin.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const open = admin.querySelector<HTMLDetailsElement>('.admin-header-menu[open]');
            if (open) {
                closeHeaderMenus();
                open.querySelector('summary')?.focus();
            }
        }
    });

    initializeAdminNavigation(admin, (main) => {
        closeHeaderMenus();
        if (mobileLayout.matches) {
            setSidebarOpen(false);
        }
        initializeInventory(main);
        initializeAdminSales(main, initializeInventory);
        initializeReceiptPreviews(main);
        initializeAppearance(main);
        initializeRegisterLayoutPreviews(main);
        initializeRoleSetup(main);
    }, confirmRoleNavigation);
}

function initializeInventoryImport(scope: ParentNode): void {
    const form = scope.querySelector<HTMLFormElement>('[data-inventory-import]');
    if (!form) return;

    const section = form.parentElement!;
    const file = form.querySelector<HTMLInputElement>('input[type="file"]')!;
    const preview = form.querySelector<HTMLButtonElement>('[data-import-preview]')!;
    const fingerprint = form.querySelector<HTMLInputElement>('input[name="fingerprint"]');
    const fields: Record<string, string> = { price: 'Price', pricing_cost: 'Cost', category: 'Category' };
    const confirm = form.querySelector<HTMLButtonElement>('[data-import-confirm]')!;
    const status = section.querySelector<HTMLElement>('[data-import-status]')!;
    const error = section.querySelector<HTMLElement>('[data-import-error]')!;
    const results = section.querySelector<HTMLElement>('[data-import-results]')!;
    const rows = results.querySelector('tbody')!;
    let check: AbortController | undefined;

    function resetPreview(): void {
        check?.abort();
        if (fingerprint) fingerprint.value = '';
        confirm.hidden = results.hidden = error.hidden = true;
        status.textContent = '';
        error.textContent = '';
        rows.replaceChildren();
        preview.disabled = false;
    }

    file.addEventListener('change', resetPreview);
    form.addEventListener('submit', (event) => {
        if (confirm.hidden || confirm.disabled) {
            event.preventDefault();
            return;
        }
        confirm.disabled = preview.disabled = true;
    });
    preview.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        resetPreview();
        const controller = new AbortController();
        check = controller;
        preview.disabled = true;
        status.textContent = 'Checking the file…';
        const payload = new FormData(form);
        payload.set('preview', '1');

        try {
            const response = await fetch(form.action, {
                method: 'POST', body: payload, signal: controller.signal,
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (controller.signal.aborted) return;
            if (!response.ok) throw new Error(data.errors?.file?.[0] ?? data.message ?? 'Could not preview this import.');

            type Change = { from: string | number | null; to: string | number };
            for (const example of data.sample as Array<{ row: number; name: string; code: string | null; changes?: Record<string, Change> }>) {
                const row = rows.insertRow();
                for (const value of [example.row, example.name, example.code ?? '—']) {
                    row.insertCell().textContent = String(value);
                }
                if (example.changes) {
                    const list = document.createElement('ul');
                    for (const [field, change] of Object.entries(example.changes)) {
                        const line = document.createElement('li');
                        line.textContent = `${fields[field]}: ${change.from ?? '—'} → ${change.to}`;
                        list.append(line);
                    }
                    row.insertCell().append(list);
                }
            }
            if (fingerprint) fingerprint.value = data.fingerprint;
            status.textContent = `${data.count} ${data.count === 1 ? 'record is' : 'records are'} ready to import.`
                + (!fingerprint && data.count > 10 ? ' Showing the first 10 records.' : '');
            if (fingerprint) {
                status.textContent = `${data.count} ${data.count === 1 ? 'item is' : 'items are'} ready to update.`;
            }
            results.hidden = confirm.hidden = false;
        } catch (failure) {
            if (controller.signal.aborted) return;
            status.textContent = '';
            error.textContent = failure instanceof Error ? failure.message : 'Could not preview this import.';
            error.hidden = false;
        } finally {
            if (!controller.signal.aborted) preview.disabled = false;
        }
    });
}

function initializeInventory(scope: ParentNode): void {
    initializeInventoryImport(scope);
    const components = scope.querySelector<HTMLElement>('[data-inventory-components]');
    const rows = components?.querySelector<HTMLElement>('[data-component-rows]');
    const template = components?.querySelector<HTMLTemplateElement>('[data-component-template]');
    const add = components?.querySelector<HTMLButtonElement>('[data-component-add]');

    if (rows && template && add) {
        let nextIndex = rows.children.length;

        const updateButtons = () => {
            add.disabled = rows.children.length >= Number(components?.dataset.rowLimit ?? 100);
            rows.querySelectorAll<HTMLButtonElement>('[data-component-remove]').forEach((button) => {
                button.hidden = false;
                button.disabled = rows.children.length < 2;
            });
        };

        add.hidden = false;
        updateButtons();

        add.addEventListener('click', () => {
            const row = template.content.cloneNode(true) as DocumentFragment;
            row.querySelectorAll<HTMLInputElement | HTMLSelectElement>('[name]').forEach((field) => {
                field.name = field.name.replace('INDEX', String(nextIndex));
            });
            const item = row.querySelector('select');
            rows.append(row);
            nextIndex++;
            updateButtons();
            item?.focus();
        });

        rows.addEventListener('click', (event) => {
            if (event.target instanceof HTMLButtonElement && event.target.matches('[data-component-remove]')) {
                event.target.closest('[data-component-row]')?.remove();
                updateButtons();
                add.focus();
            }
        });
    }

    scope.querySelector('[data-print-labels]')?.addEventListener('click', () => window.print());
}

initializeInventory(document);
initializeAdminSales(document, initializeInventory);
initializeReceiptPreviews(document);
initializeAppearance(document);
initializeRegisterLayoutPreviews(document);

function initializeRegisterLayoutPreviews(scope: ParentNode): void {
    const pickers = scope.querySelector<HTMLElement>('[data-layout-pickers]');
    const dialog = pickers?.querySelector<HTMLDialogElement>('[data-layout-dialog]');
    if (!pickers || !dialog) return;
    const frame = dialog.querySelector('iframe')!;
    const form = pickers.closest('form')!;

    let choice: HTMLButtonElement | undefined;
    pickers.querySelectorAll<HTMLButtonElement>('[data-layout-choice]').forEach((button) => {
        button.addEventListener('click', () => {
            const picker = button.closest<HTMLElement>('[data-layout-picker]')!;
            choice = button;
            dialog.querySelector('h2')!.textContent = `${picker.dataset.mode} · ${button.dataset.layoutLabel}`;
            dialog.querySelector('[data-layout-description]')!.textContent = button.dataset.layoutChoice === '1'
                ? 'Ordered items appear below product search.'
                : 'Ordered items appear inside the order summary.';
            const url = new URL(pickers.dataset.previewUrl!, location.href);
            url.searchParams.set('mode', picker.dataset.mode === 'Café' ? 'cafe' : 'retail');
            url.searchParams.set('layout', button.dataset.layoutChoice!);
            const values = new FormData(form);
            for (const setting of ['register_catalog_display', 'register_product_view', 'register_categories', 'register_category_position']) {
                const value = values.get(setting);
                if (typeof value === 'string') url.searchParams.set(setting, value);
            }
            frame.src = url.href;
            dialog.showModal();
        });
    });

    dialog.querySelector('[data-layout-cancel]')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => frame.removeAttribute('src'));
    dialog.querySelector('[data-layout-use]')?.addEventListener('click', () => {
        if (!choice) return;
        const picker = choice.closest<HTMLElement>('[data-layout-picker]')!;
        picker.querySelector('input')!.value = choice.dataset.layoutChoice!;
        picker.querySelectorAll<HTMLButtonElement>('[data-layout-choice]').forEach((button) => {
            const selected = button === choice;
            button.dataset.selected = String(selected);
            button.querySelector<HTMLElement>('[data-layout-selected]')!.hidden = !selected;
        });
        dialog.close();
    });
}

function initializeAppearance(scope: ParentNode): void {
    const settings = scope.querySelector<HTMLElement>('[data-appearance-settings]');
    const dialog = settings?.querySelector<HTMLDialogElement>('[data-appearance-dialog]');
    if (!settings || !dialog) return;

    const title = dialog.querySelector('h2')!;
    const mode = dialog.querySelector('select')!;
    const sample = dialog.querySelector<HTMLElement>('[data-appearance-sample]')!;
    const area = dialog.querySelector<HTMLInputElement>('[name="area"]')!;
    const theme = dialog.querySelector<HTMLInputElement>('[name="theme"]')!;
    const colorOptions = settings.querySelectorAll<HTMLInputElement>('.appearance-mode-form input[type="radio"]');

    settings.querySelectorAll<HTMLButtonElement>('[data-appearance-theme]').forEach((button) => {
        button.addEventListener('click', () => {
            area.value = button.dataset.appearanceArea!;
            theme.value = button.dataset.appearanceTheme!;
            mode.value = Array.from(colorOptions).find((option) => option.checked)?.value ?? button.dataset.appearanceMode!;
            title.textContent = `${button.dataset.appearanceName} · ${button.dataset.appearanceLabel}`;
            sample.dataset.appearanceSample = area.value;
            sample.dataset.posTheme = theme.value;
            sample.dataset.posAppearance = mode.value;
            dialog.showModal();
        });
    });
    colorOptions.forEach((option) => option.addEventListener('change', () => {
        settings.querySelectorAll<HTMLElement>('.appearance-thumbnail [data-appearance-sample]').forEach((thumbnail) => {
            thumbnail.dataset.posAppearance = option.value;
        });
    }));
    mode.addEventListener('change', () => { sample.dataset.posAppearance = mode.value; });
    dialog.querySelector('[data-appearance-cancel]')?.addEventListener('click', () => dialog.close());
}

function initializeReceiptPreviews(scope: ParentNode): void {
    const savedStoreCode = scope.querySelector<HTMLElement>('[data-receipt-store-code]')?.dataset.receiptStoreCode;
    const sequence = scope.querySelector<HTMLSelectElement>('[name="receipt_sequence_mode"]');
    if (savedStoreCode === undefined || !sequence) return;

    for (const preview of scope.querySelectorAll<HTMLElement>('[data-outlet-receipt-preview]')) {
        const example = preview.querySelector<HTMLElement>('[data-receipt-preview-example]')!;
        const output = preview.querySelector('output')!;

        const update = () => {
            const abbreviation = savedStoreCode;
            const location = preview.dataset.locationAbbreviation;
            const code = abbreviation && location !== '' ? abbreviation + (location ?? '') : (preview.dataset.receiptPrefix ?? '');
            example.hidden = !/^[A-Z][A-Z0-9]{0,19}$/.test(code) || !/^[A-Z]{0,8}$/.test(abbreviation);
            const continues = ['continuous', 'independent-continuous'].includes(sequence.value || preview.dataset.receiptSequence || '');
            output.value = `${code}-${preview.dataset.outletReceiptPreview}-${continues ? '0043' : '0001'}`;
        };

        sequence.addEventListener('change', update);
        update();
    }
}

const register = document.querySelector<HTMLElement>('[data-register]');
if (register) initializeRegister(register);

if (document.querySelector('[data-print-on-load]')) {
    window.addEventListener('load', () => window.print(), { once: true });
}

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) return;
    const button = event.target.closest<HTMLButtonElement>('[data-role-action-info]');
    if (!button) return;
    const help = button.popoverTargetElement;
    if (!(help instanceof HTMLElement)) return;

    const icon = button.getBoundingClientRect();
    const above = window.innerHeight - icon.bottom < 110;
    help.style.setProperty('--role-help-x', `${icon.left}px`);
    help.style.setProperty('--role-help-y', `${above ? icon.top - 4 : icon.bottom + 4}px`);
    help.toggleAttribute('data-above', above);
});

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'checkbox') return;
    const row = input.closest('[data-role-module]');
    const view = row?.querySelector<HTMLInputElement>('input[value="view"]');
    if (!row || !view) return;

    if (input === view && !view.checked) {
        row.querySelectorAll<HTMLInputElement>('input[type="checkbox"]:enabled').forEach(action => { action.checked = false; });
    } else if (input.checked) {
        view.checked = true;
        const requirement = input.dataset.roleRequires;
        if (requirement) {
            const parent = row.querySelector<HTMLInputElement>(`input[value="${CSS.escape(requirement)}"]`);
            if (parent) parent.checked = true;
        }
    } else {
        row.querySelectorAll<HTMLInputElement>('[data-role-requires]').forEach(action => {
            if (action.dataset.roleRequires === input.value) action.checked = false;
        });
    }
});

initializeRoleSetup(document);
