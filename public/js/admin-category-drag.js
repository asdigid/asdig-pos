(() => {
    let source;
    let highlighted;
    let saving = false;

    function highlight(target) {
        if (highlighted === target) return;
        if (highlighted) highlighted.style.outline = '';
        highlighted = target;
        if (target) target.style.outline = '2px solid currentColor';
    }

    function dropTarget(event) {
        const target = event.target.closest('[data-category-id], [data-category-root]');
        if (!source || !target || target.closest('[data-category-table]') !== source.closest('[data-category-table]')) return;
        const ancestors = target.dataset.lineage?.split(',') ?? [];
        if (ancestors.includes(source.dataset.categoryId)) return;
        if ((target.dataset.categoryId ?? '') === (source.dataset.lineage.split(',')[1] ?? '')) return;
        return target;
    }

    document.addEventListener('dragstart', event => {
        const handle = event.target.closest('[data-category-handle]');
        if (!handle || saving) {
            if (handle) event.preventDefault();
            return;
        }
        source = handle.closest('[data-category-id]');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', source.dataset.categoryId);
    });

    document.addEventListener('dragover', event => {
        const target = dropTarget(event);
        highlight(target);
        if (!target) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
    });

    document.addEventListener('dragend', () => {
        source = undefined;
        highlight(undefined);
    });

    document.addEventListener('drop', async event => {
        const target = dropTarget(event);
        if (!target || saving) return;
        event.preventDefault();
        const row = source;
        const table = row.closest('[data-category-table]');
        const message = table.querySelector('[data-category-message]');
        source = undefined;
        highlight(undefined);
        saving = true;
        message.hidden = false;
        message.textContent = 'Moving category…';
        try {
            const response = await fetch(row.dataset.moveUrl, {
                method: 'PUT',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': table.dataset.csrf,
                },
                body: JSON.stringify({ move_category: true, parent_category: target.dataset.categoryId ?? null }),
            });
            if (response.status === 422) {
                const error = await response.json();
                message.textContent = error.errors?.parent_category?.[0] ?? 'This category could not be moved.';
            } else if (response.ok) {
                window.location.reload();
            } else {
                throw new Error();
            }
        } catch {
            message.textContent = 'The move could not be confirmed. Reload the list before trying again.';
        } finally {
            saving = false;
        }
    });
})();
