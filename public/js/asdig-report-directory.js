(() => {
    const directory = document.querySelector('[data-report-directory]');
    if (!directory) return;

    const key = 'asdig-pos.report-directory';
    const rows = [...directory.querySelectorAll('[data-report]')];
    const filters = directory.querySelector('[data-report-filters]');
    const empty = directory.querySelector('[data-report-empty]');
    let activity = {};
    let filter = 'all';
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (saved && typeof saved === 'object') activity = saved;
    } catch {
        // Browser storage may be unavailable.
    }

    const info = row => activity[row.dataset.report] ?? {};

    function render() {
        const field = { recent: 'openedAt', popular: 'opens' }[filter];
        const ordered = [...rows];
        if (field) ordered.sort((a, b) => (info(b)[field] ?? 0) - (info(a)[field] ?? 0));

        for (const row of ordered) {
            const favorite = row.querySelector('[data-report-favorite]');
            const data = info(row);
            row.hidden = filter === 'favorites' ? !data.favorite : Boolean(field && !data.opens);
            row.parentElement.append(row);
            if (!favorite) continue;
            favorite.hidden = false;
            favorite.textContent = data.favorite ? '★' : '☆';
            favorite.setAttribute('aria-pressed', String(Boolean(data.favorite)));
        }
        empty.hidden = rows.some(row => !row.hidden);
    }

    filters.hidden = false;
    directory.addEventListener('click', event => {
        const tab = event.target.closest('[data-report-filter]');
        if (tab) {
            filter = tab.dataset.reportFilter;
            filters.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button === tab)));
            render();
            return;
        }

        const control = event.target.closest('[data-report-open], [data-report-favorite]');
        if (!control) return;
        const row = control.closest('[data-report]');
        const data = info(row);
        const favorite = control.hasAttribute('data-report-favorite');
        if (favorite) {
            data.favorite = !data.favorite;
        } else {
            data.opens = (data.opens ?? 0) + 1;
            data.openedAt = Date.now();
        }
        activity[row.dataset.report] = data;
        try {
            localStorage.setItem(key, JSON.stringify(activity));
        } catch {
            // Changes still work for the current page.
        }
        if (favorite) {
            render();
            if (!row.hidden) control.focus();
            else filters.querySelector('[aria-pressed="true"]').focus();
        }
    });
    render();
})();
