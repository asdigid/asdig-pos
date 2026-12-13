let hasUnsavedPermissions = () => false;

export function confirmRoleNavigation(): boolean {
    return !hasUnsavedPermissions() || window.confirm('Leave this page and discard unsaved permission changes?');
}

export function initializeRoleSetup(scope: ParentNode): void {
    const form = scope.querySelector<HTMLFormElement>('[data-role-setup-form]');
    if (!form) {
        hasUnsavedPermissions = () => false;
        return;
    }

    const status = form.querySelector<HTMLElement>('[data-role-save-status]')!;
    const discard = form.querySelector<HTMLButtonElement>('[data-role-discard]')!;
    const save = form.querySelector<HTMLButtonElement>('button[type="submit"]')!;
    const checkboxes = Array.from(form.querySelectorAll<HTMLInputElement>('input[type="checkbox"][name]:enabled'));
    const saved: Record<string, string[]> = JSON.parse(form.dataset.savedPermissions!);
    const initial = checkboxes.map(input => saved[input.name.slice('permissions['.length, -3)]?.includes(input.value) ?? false);

    const dirty = () => form.isConnected && checkboxes.some((input, index) => input.checked !== initial[index]);
    const update = () => {
        const changed = dirty();
        status.textContent = changed ? 'Unsaved permission changes' : 'Permissions up to date';
        save.disabled = !changed;
        discard.disabled = !changed;
    };

    hasUnsavedPermissions = dirty;
    discard.hidden = false;
    // The global role editor updates dependent checkboxes as the change event bubbles.
    form.addEventListener('change', () => queueMicrotask(update));
    discard.addEventListener('click', () => {
        checkboxes.forEach((input, index) => { input.checked = initial[index]; });
        update();
    });
    update();
}

window.addEventListener('beforeunload', (event) => {
    if (hasUnsavedPermissions()) {
        event.preventDefault();
        event.returnValue = true;
    }
});
