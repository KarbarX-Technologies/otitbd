/*
 * Two families in one drawing. Every person is an ordinary link to the same drawing around them;
 * this fetches that page and changes only the drawing, keeps the way back, and lets a wide drawing
 * be dragged sideways.
 */
const find = () => document.querySelector('[data-bracket]');
let latest = 0;
let board;

/* A drawing wider than its place begins with the couple in the middle. */
function prepare() {
    board = find().querySelector('[data-board]');
    board.scrollLeft = (board.scrollWidth - board.clientWidth) / 2;
}

/* The people passed on the way here, each a link back. */
function showTrail(trail) {
    const nav = find().querySelector('[data-bracket-trail]');
    nav.hidden = trail.length < 2;
    trail.forEach(({ name, url }, i) => {
        const isLast = i === trail.length - 1;
        const one = document.createElement(isLast ? 'b' : 'a');
        one.textContent = name;
        if (!isLast) {
            one.href = url;
            one.dataset.treeGo = '';
        }
        nav.append(one, isLast ? '' : ' › ');
    });
}

const here = (url) => ({ slug: find().dataset.chosen, name: find().dataset.name, url });

/* Ticks are sent one after the other, so the last answer knows them all, and only that one is drawn. */
let ticks = Promise.resolve();
let waiting = 0;

async function tick(url, body) {
    const mine = latest;
    const here = location.href;
    try {
        const sent = await fetch(url, { method: 'POST', body, headers: { Accept: 'text/html' } });
        if (!sent.ok) {
            throw new Error('not saved');
        }
        const next = new DOMParser().parseFromString(await sent.text(), 'text/html').querySelector('[data-bracket]');
        if (!next) {
            throw new Error('not a bracket');
        }
        if (mine !== latest || waiting > 1) {
            return;
        }
        const hadFocus = document.activeElement?.closest('[data-tick]')?.dataset.tick;
        const input = find().querySelector('input[type=search]');
        const query = input.value;
        const searching = find().querySelector('[data-tree-found]').childElementCount || document.activeElement === input;
        const left = board.scrollLeft;
        find().replaceWith(next);
        showTrail(history.state?.trail ?? []);
        prepare();
        board.scrollLeft = left;
        if (searching && query) {
            const nextInput = find().querySelector('input[type=search]');
            nextInput.closest('details').open = true;
            nextInput.value = query;
            nextInput.focus({ preventScroll: true });
            nextInput.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        // Back to the one that was ticked, unless the reader has moved on.
        if (hadFocus) {
            [...find().querySelectorAll(`[data-tick="${hadFocus}"] button`)].find((one) => one.offsetParent !== null)?.focus({ preventScroll: true });
        }
    } catch {
        location.assign(here);
    } finally {
        waiting--;
    }
}

async function go(url, isBack) {
    const mine = ++latest;
    try {
        await ticks;
        const response = await fetch(url, { headers: { Accept: 'text/html' } });
        const next = new DOMParser().parseFromString(await response.text(), 'text/html');
        const drawing = next.querySelector('[data-bracket]');
        if (!response.ok || !drawing) {
            throw new Error('not a bracket');
        }
        if (mine !== latest) {
            return;
        }
        const hadFocus = find().contains(document.activeElement);
        const before = history.state?.trail ?? [here(location.href)];
        find().replaceWith(drawing);
        document.title = next.title;
        let trail = before;
        if (!isBack) {
            const passed = before.findIndex(({ slug }) => slug === drawing.dataset.chosen);
            trail = [...(passed < 0 ? before : before.slice(0, passed)), here(url)].slice(-6);
            history.pushState({ trail }, '', url);
        }
        showTrail(trail);
        prepare();
        const isPhone = board.clientWidth === 0;
        if (hadFocus) {
            const cards = isPhone ? '[data-middle-card]' : '[data-board]';
            find().querySelector(`${cards} [aria-current]`)?.focus({ preventScroll: true });
        }
        if (isPhone && !isBack) {
            find().querySelector('[data-middle-card]').scrollIntoView({ block: 'center' });
        }
    } catch {
        location.assign(url);
    }
}

if (find()) {
    const trail = history.state?.trail ?? [here(location.href)];
    history.replaceState({ trail }, '');
    showTrail(trail);
    prepare();

    let held = null;
    let wasDragged = false;
    document.addEventListener('pointerdown', (event) => {
        wasDragged = false;
        if (event.button === 0 && event.pointerType === 'mouse' && event.target.closest('.kin-world')) {
            held = { left: board.scrollLeft, x: event.clientX };
        }
    });
    document.addEventListener('pointermove', (event) => {
        if (!held || (!wasDragged && Math.abs(event.clientX - held.x) < 6)) {
            return;
        }
        wasDragged = true;
        board.scrollLeft = held.left + held.x - event.clientX;
    });
    const release = () => {
        held = null;
    };
    document.addEventListener('pointerup', release);
    document.addEventListener('pointercancel', release);
    document.addEventListener('dragstart', (event) => {
        if (board.contains(event.target)) {
            event.preventDefault();
        }
    });

    document.addEventListener('click', (event) => {
        const done = event.target.closest('[data-picking-done]');
        if (done && waiting && !event.ctrlKey && !event.metaKey) {
            event.preventDefault();
            ticks.then(() => location.assign(done.href));
            return;
        }
        // The end of a drag is not a choice.
        if (wasDragged && board.contains(event.target)) {
            wasDragged = false;
            event.preventDefault();
            return;
        }
        const link = event.target.closest('[data-bracket] a[data-tree-go]');
        if (link && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            go(link.href, false);
        }
    });
    /* The right button does the same on a person (the owner's wish). A long press on a touch screen keeps its own menu. */
    document.addEventListener('contextmenu', (event) => {
        const link = event.pointerType === 'touch' ? null : event.target.closest('[data-board] a[data-tree-go]');
        if (link) {
            event.preventDefault();
            go(link.href, false);
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-bracket] [data-tick]');
        if (form) {
            event.preventDefault();
            const [url, body] = [form.action, new FormData(form)];
            // Shown at once; the answer puts it right if need be.
            find().querySelectorAll(`[data-tick="${form.dataset.tick}"] button`).forEach((one) => one.setAttribute('aria-pressed', body.get('_method') === 'PUT'));
            waiting++;
            ticks = ticks.then(() => tick(url, body));
        }
    });

    window.addEventListener('popstate', () => go(location.href, true));
}
