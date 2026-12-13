type NavigationMode = 'push' | 'history';

export function initializeAdminNavigation(root: HTMLElement, onRender: (main: HTMLElement) => void, confirmLeave = () => true): void {
    const loader = root.querySelector<HTMLElement>('[data-admin-loader]');
    const errorBanner = root.querySelector<HTMLElement>('[data-admin-navigation-error]');
    const workspace = root.querySelector<HTMLElement>('.admin-workspace');

    if (!loader || !errorBanner || !workspace) {
        return;
    }

    let pending: { controller: AbortController; writing: boolean } | undefined;
    let deferredHistory = false;
    let renderedUrl = location.href;

    const isAdminPage = (url: URL) => url.origin === location.origin
        && (url.pathname === '/admin' || url.pathname.startsWith('/admin/'));

    const visit = async (url: URL, mode: NavigationMode, body?: FormData) => {
        if (pending?.writing) {
            deferredHistory ||= mode === 'history';
            return;
        }

        pending?.controller.abort();
        const controller = new AbortController();
        pending = { controller, writing: body !== undefined };
        errorBanner.hidden = true;
        loader.hidden = false;
        workspace.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, {
                method: body ? 'POST' : 'GET',
                body,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'text/html' },
                signal: controller.signal,
            });
            const destination = new URL(response.url);

            if (response.redirected && destination.origin === location.origin && !isAdminPage(destination)) {
                location.replace(destination.href);
                return;
            }

            if (!response.ok || !isAdminPage(destination)) {
                if (!body && destination.origin === location.origin) {
                    location.assign(destination.href);
                    return;
                }

                throw new Error(`Admin request returned ${response.status}`);
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (controller.signal.aborted || deferredHistory) {
                return;
            }

            const main = page.querySelector<HTMLElement>('#admin-content');
            const breadcrumb = page.querySelector('.admin-breadcrumb');
            const menu = page.querySelector<HTMLElement>('.admin-nav');
            const currentMenu = root.querySelector<HTMLElement>('.admin-nav');

            if (!main || !breadcrumb || !menu || !currentMenu) {
                if (!body) {
                    location.assign(destination.href);
                    return;
                }

                throw new Error('Admin response is missing the workspace');
            }

            const openSections = new Set(
                Array.from(currentMenu.querySelectorAll<HTMLDetailsElement>('details[open]'))
                    .map((section) => section.dataset.adminSection),
            );
            menu.querySelectorAll<HTMLDetailsElement>('details').forEach((section) => {
                section.open ||= openSections.has(section.dataset.adminSection);
            });

            if (destination.href !== location.href) {
                if (mode === 'history') {
                    history.replaceState(null, '', destination.href);
                } else {
                    history.pushState(null, '', destination.href);
                }
            }

            renderedUrl = location.href;
            document.title = page.title;
            root.dataset.posTheme = page.body.dataset.posTheme ?? '';
            root.dataset.posAppearance = page.body.dataset.posAppearance ?? '';
            const menuScroll = currentMenu.scrollTop;
            currentMenu.replaceWith(menu);
            menu.scrollTop = menuScroll;
            root.querySelector('.admin-breadcrumb')?.replaceWith(breadcrumb);
            root.querySelector('#admin-content')?.replaceWith(main);
            onRender(main);
            window.scrollTo(0, 0);
            main.focus({ preventScroll: true });
        } catch {
            if (controller.signal.aborted || deferredHistory) {
                return;
            }

            if (mode === 'history') {
                location.reload();
                return;
            }

            errorBanner.textContent = body
                ? 'The result could not be confirmed. Reload the page to check your changes.'
                : 'The page could not be loaded. Try opening it again.';
            errorBanner.dataset.feedbackTone = body ? 'warning' : 'error';
            errorBanner.hidden = false;
        } finally {
            if (pending?.controller === controller) {
                pending = undefined;
                loader.hidden = true;
                workspace.removeAttribute('aria-busy');

                if (deferredHistory) {
                    deferredHistory = false;
                    void visit(new URL(location.href), 'history');
                }
            }
        }
    };

    root.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!(link instanceof HTMLAnchorElement) || link.target || link.hasAttribute('download')
            || link.hasAttribute('data-full-page') || link.hash) {
            return;
        }

        const url = new URL(link.href);
        if (isAdminPage(url)) {
            event.preventDefault();
            if (confirmLeave()) void visit(url, 'push');
        }
    });

    root.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.target
            || form.hasAttribute('data-full-page')) {
            return;
        }

        const url = new URL(form.action);
        const signingOut = form.hasAttribute('data-admin-signout') && url.origin === location.origin;
        if (!isAdminPage(url) && !signingOut) {
            return;
        }

        event.preventDefault();
        if (!form.matches('[data-role-setup-form]') && !confirmLeave()) return;
        const data = new FormData(form, event.submitter);

        if (form.method === 'get') {
            url.search = '';
            for (const [key, value] of data) {
                if (typeof value === 'string') {
                    url.searchParams.append(key, value);
                }
            }
            void visit(url, 'push');
        } else {
            void visit(url, 'push', data);
        }
    });

    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (isAdminPage(url) && !url.hash) {
            if (confirmLeave()) void visit(url, 'history');
            else history.pushState(history.state, '', renderedUrl);
        }
    });
}
