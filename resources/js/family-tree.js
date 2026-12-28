import { mountMap } from './tree-map.js';

// Draw connectors between the real cards, including after a font or width change.
function mountFocus(tree, signal) {
    const focus = tree.querySelector('[data-focus]');
    const svg = focus.querySelector('svg');
    const selected = focus.querySelector('[aria-current]');
    const ranks = focus.querySelectorAll('.kin-rank');
    const bounds = el => el.getBoundingClientRect();
    const draw = () => {
        const base = bounds(focus);
        svg.replaceChildren();
        const visible = new Map();
        for (const rank of ranks) {
            const { left, right } = bounds(rank);
            const [prev, next] = rank.parentNode.querySelectorAll('.kin-skip');
            prev.hidden = rank.scrollLeft <= 1;
            next.hidden = rank.scrollLeft + rank.clientWidth >= rank.scrollWidth - 1;
            for (const card of rank.children) {
                const rect = bounds(card);
                if (rect.width && rect.left >= left - 1 && rect.right <= right + 1) {
                    visible.set(card.firstElementChild.dataset.focusPerson, {
                        x: rect.left + rect.width / 2 - base.left, y: rect.top - base.top + focus.scrollTop,
                        w: rect.width, h: rect.height, card,
                    });
                }
            }
        }
        const path = d => {
            const line = document.createElementNS(svg.namespaceURI, 'path');
            line.setAttribute('d', d);
            svg.append(line);
        };
        for (const from of visible.values()) {
            for (const id of from.card.dataset.children?.split(' ') ?? []) {
                const to = visible.get(id);
                if (!to || to.y <= from.y) continue;
                const y = from.y + from.h, mid = (y + to.y) / 2;
                path(`M${from.x} ${y} C${from.x} ${mid} ${to.x} ${mid} ${to.x} ${to.y}`);
            }
        }
        const middle = [...visible.values()].filter(p => p.card.closest('.kin-middle'));
        for (let i = 1; i < middle.length; i++) {
            const a = middle[i - 1], b = middle[i];
            path(`M${a.x + a.w / 2} ${a.y + a.h / 2} L${b.x - b.w / 2} ${b.y + b.h / 2}`);
        }
    };
    // Reserve space for both paging buttons. Use a whole number of cards
    // across each row, including when the sidebar changes the available width.
    const observer = new ResizeObserver(entries => {
        for (const { target: band } of entries) {
            const rank = band.querySelector('.kin-rank');
            const side = band.closest('.kin-middle');
            const total = rank.children.length;
            const available = band.clientWidth;
            const mobile = matchMedia('(width < 64rem)').matches;
            const pages = !mobile && (side ? total > 1 : total * 182 - 10 > available);
            band.classList.toggle('is-paged', pages);
            const count = side ? 1 : Math.max(1, Math.min(total, Math.floor((rank.clientWidth + 10) / 182)));
            const maxWidth = pages ? Infinity : side ? 232 : 186;
            rank.style.setProperty('--rank-width', Math.min(maxWidth, (rank.clientWidth + 10) / count - 10) + 'px');
        }
        draw();
    });
    for (const rank of ranks) {
        rank.after(focus.querySelector('template').content.cloneNode(true));
        rank.parentNode.querySelectorAll('.kin-skip').forEach((button, i) => {
            button.addEventListener('click', () => {
                const step = rank.children[1]?.offsetLeft - rank.children[0].offsetLeft;
                rank.scrollBy({ left: (i ? 1 : -1) * step, behavior: motion() ? 'smooth' : 'instant' });
            });
        });
        rank.addEventListener('scroll', draw);
        observer.observe(rank.parentElement);
    }
    signal.addEventListener('abort', () => observer.disconnect());
    draw();
    return () => selected.focus({ preventScroll: true });
}

const motion = () => !matchMedia('(prefers-reduced-motion: reduce)').matches;
function showWorkspace(tree) {
    const toolbar = tree.querySelector('.kin-navigator');
    const top = tree.querySelector('.kin-workspace').getBoundingClientRect().top;
    window.scrollBy({ top: top - toolbar.offsetHeight - 16, behavior: 'instant' });
}

const find = () => document.querySelector('[data-tree]');
let controller, pending, recenter;

function mount(tree) {
    controller?.abort();
    controller = new AbortController();
    recenter = tree.querySelector('[data-map]') ? mountMap(tree, controller.signal) : mountFocus(tree, controller.signal);
    tree.querySelector('[data-tree-back]').hidden = !history.state?.tree;
    const recent = tree.querySelector('[data-recent]');
    for (const slug of history.state?.recent ?? []) {
        // Never recover a name from history if access has changed.
        const link = tree.querySelector(`[data-directory-person="${CSS.escape(slug)}"]`);
        if (!link || slug === tree.dataset.chosen) continue;
        const a = document.createElement('a');
        a.href = link.href;
        a.dataset.treeGo = '';
        a.textContent = link.firstElementChild.textContent;
        recent.append(a);
        recent.hidden = false;
    }
}

async function go(url, push) {
    pending?.abort();
    const request = pending = new AbortController();
    const old = find();
    old.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { signal: request.signal, headers: { Accept: 'text/html' } });
        const html = await response.text();
        if (request.signal.aborted) return;
        const next = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-tree]');
        if (!response.ok || !next) throw new Error('Tree unavailable');
        if (push) {
            const recent = (history.state?.recent ?? []).filter(id => id !== old.dataset.chosen);
            if (old.dataset.chosen !== next.dataset.chosen) recent.push(old.dataset.chosen);
            if (old.dataset.chosen === next.dataset.chosen && old.dataset.mode === next.dataset.mode) {
                history.replaceState(history.state, '', url);
            } else {
                history.pushState({ tree: true, recent: recent.slice(-5) }, '', url);
            }
        }
        const scrolled = old.querySelector('.kin-workspace').getBoundingClientRect().top < 85;
        old.replaceWith(next);
        mount(next);
        if (scrolled) showWorkspace(next);
        const target = next.querySelector('[data-viewport], [data-focus] [aria-current]');
        target.focus({ preventScroll: true });
        if (motion()) next.querySelector('.kin-workspace').animate([{ opacity: .55, transform: 'translateY(4px)' }, { opacity: 1, transform: 'none' }], 180);
    } catch {
        if (!request.signal.aborted) location.assign(url);
    }
}

if (find()) {
    mount(find());
    document.addEventListener('click', event => {
        const tree = find();
        if (!event.target.closest('[data-generations]')) tree.querySelector('[data-generations]').open = false;
        if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.defaultPrevented) return;
        if (event.target.closest('[data-tree-back]')) history.back();
        if (event.target.closest('[data-tree-center]')) {
            recenter();
            showWorkspace(tree);
        }
        if (event.target.closest('[data-focus] [aria-current]')) {
            event.preventDefault();
            const panel = tree.querySelector('.kin-panel');
            panel.scrollTop = 0;
            if (matchMedia('(width < 64rem)').matches) panel.scrollIntoView({ block: 'start' });
            panel.querySelector('h2').focus({ preventScroll: true });
            return;
        }
        const link = event.target.closest('[data-tree] a[data-tree-go]');
        if (link) {
            event.preventDefault();
            go(link.href, true);
        }
    });
    document.addEventListener('keydown', event => {
        const menu = find().querySelector('[data-generations]');
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    window.addEventListener('popstate', () => go(location.href, false));
}
