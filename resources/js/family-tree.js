/*
 * The whole family tree. Every tap is an ordinary link that works by itself; this fetches the
 * same page and changes only the tree, so nothing else is loaded again.
 */
const find = () => document.querySelector('[data-tree]');
const calm = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
let latest = 0;

/* What is drawn at this width: the phone's tree or the computer's. */
const seen = (selector) => [...find().querySelectorAll(selector)].find((one) => one.offsetParent !== null);

function reveal() {
    const row = seen('.kin-row[aria-current]');
    const box = row?.closest('[data-tree-columns]');
    if (box) {
        const card = row.closest('.kin-card');
        box.scrollLeft = Math.min(box.scrollLeft, card.offsetLeft);
        box.scrollLeft = Math.max(box.scrollLeft, card.offsetLeft + card.offsetWidth - box.clientWidth);
    }
}

async function load(url) {
    const response = await fetch(url, { headers: { Accept: 'text/html' } });
    const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-tree]');
    if (!response.ok || !next) {
        throw new Error('not a tree');
    }
    return next;
}

async function go(url, push) {
    const mine = ++latest;
    try {
        const next = await load(url);
        if (mine !== latest) {
            return;
        }
        const at = document.activeElement?.dataset.p;
        const left = find().querySelector('[data-tree-columns]')?.scrollLeft ?? 0;
        if (push) {
            history.pushState({ tree: true }, '', url);
        }
        find().replaceWith(next);
        find().querySelector('[data-tree-columns]').scrollLeft = left;
        if (at) {
            seen(`[data-p="${CSS.escape(at)}"]`)?.focus({ preventScroll: true });
        }
        reveal();
    } catch {
        location.assign(url);
    }
}

if (find()) {
    reveal();
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-tree] a[data-tree-go]');
        if (link && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            go(link.href, true);
        }
    });

    /* Names while typing. The form alone does the same with the Enter key. */
    let typing;
    let asked = 0;
    const clear = () => {
        asked++;
        clearTimeout(typing);
        find().querySelector('[data-tree-found]').replaceChildren();
    };
    document.addEventListener('input', (event) => {
        const form = event.target.closest('[data-tree-search]');
        if (!form) {
            return;
        }
        if (event.target.value.trim() === '') {
            clear();
            return;
        }
        clearTimeout(typing);
        typing = setTimeout(async () => {
            const mine = ++asked;
            const next = await load(`${form.action.split('?')[0]}?${new URLSearchParams(new FormData(form))}`).catch(() => null);
            if (next && mine === asked) {
                find().querySelector('[data-tree-found]').replaceWith(next.querySelector('[data-tree-found]'));
            }
        }, 250);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && event.target.closest('[data-tree-search], [data-tree-found]')) {
            clear();
        }
    });
    window.addEventListener('popstate', () => go(location.href, false));
}
