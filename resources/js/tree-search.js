/* Live results for both drawings. A normal form submission still works without JS. */
if (document.querySelector('[data-tree-search]')) {
    let timer;
    let pending;
    const clear = () => {
        clearTimeout(timer);
        pending?.abort();
        document.querySelector('[data-tree-found]')?.replaceChildren();
    };
    document.addEventListener('input', (event) => {
        const form = event.target.closest('[data-tree-search]');
        if (!form) return;
        clear();
        if (!event.target.value.trim()) return;
        timer = setTimeout(async () => {
            const url = new URL(form.action);
            url.search = new URLSearchParams(new FormData(form));
            pending = new AbortController();
            const { signal } = pending;
            try {
                const response = await fetch(url, { signal, headers: { 'X-Tree-Search': 'results' } });
                if (!response.ok) return;
                const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
                const results = parsed.querySelector('[data-tree-found]');
                if (results && form.isConnected && !signal.aborted) {
                    form.parentElement.querySelector('[data-tree-found]').replaceWith(results);
                }
            } catch {
                // Search can still be submitted even if a live lookup fails.
            }
        }, 250);
    });
    const menu = () => document.querySelector('[data-search-menu]');
    document.addEventListener('toggle', (event) => {
        if (event.target === menu() && menu().open) {
            menu().querySelector('input[type=search]').focus({ preventScroll: true });
        }
    }, true);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu()?.open) {
            menu().open = false;
            menu().querySelector('summary').focus();
            clear();
        }
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-search-menu]') && menu()?.open) {
            menu().open = false;
            clear();
        }
    });
}
