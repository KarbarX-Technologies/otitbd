/*
 * Two families in one drawing. Every person is an ordinary link to the same drawing around them;
 * this fetches that page and changes only the drawing, keeps the way back, and lets the board be
 * dragged and zoomed.
 */
const find = () => document.querySelector('[data-bracket]');
let latest = 0;
let board;
let world;
let [scale, x, y] = [1, 0, 0];

function put(glides) {
    world.classList.toggle('is-gliding', glides);
    world.style.transform = `translate(${x}px, ${y}px) scale(${scale})`;
}

function zoom(by, atX = board.clientWidth / 2, atY = board.clientHeight / 2) {
    const next = Math.min(1.8, Math.max(0.3, scale * by));
    x = atX - ((atX - x) * next) / scale;
    y = atY - ((atY - y) * next) / scale;
    scale = next;
}

/* Room for the zoom buttons above the drawing. */
const ABOVE = 62;

/* All of it, clear of the buttons at both ends. */
function fit(glides) {
    scale = Math.min(1, (board.clientWidth - 124) / world.offsetWidth, (board.clientHeight - ABOVE - 14) / world.offsetHeight);
    x = (board.clientWidth - world.offsetWidth * scale) / 2;
    y = ABOVE + (board.clientHeight - ABOVE - 14 - world.offsetHeight * scale) / 2;
    put(glides);
}

/* To begin with: all of it, or where that would be too small to read, the couple in the middle. */
function begin() {
    if (board.clientWidth === 0) {
        return;
    }
    fit(false);
    if (scale < 0.8) {
        scale = 0.88;
        x = board.clientWidth / 2 - (world.offsetWidth / 2) * scale;
        y = Math.min(ABOVE, board.clientHeight / 2 - Number(board.dataset.middle) * scale);
        put(false);
    }
}

function prepare() {
    board = find().querySelector('[data-board]');
    world = board.firstElementChild;
    board.classList.add('is-live');
    board.querySelector('[data-board-tools]').hidden = false;
    begin();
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

async function go(url, isBack) {
    const mine = ++latest;
    try {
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
        if (event.button === 0 && board.contains(event.target) && !event.target.closest('[data-board-tools]')) {
            held = { x: event.clientX - x, y: event.clientY - y, fromX: event.clientX, fromY: event.clientY };
        }
    });
    document.addEventListener('pointermove', (event) => {
        if (!held || (!wasDragged && Math.hypot(event.clientX - held.fromX, event.clientY - held.fromY) < 6)) {
            return;
        }
        wasDragged = true;
        board.classList.add('is-dragged');
        [x, y] = [event.clientX - held.x, event.clientY - held.y];
        put(false);
    });
    const release = () => {
        held = null;
        board.classList.remove('is-dragged');
    };
    document.addEventListener('pointerup', release);
    document.addEventListener('pointercancel', release);
    document.addEventListener('dragstart', (event) => {
        if (board.contains(event.target)) {
            event.preventDefault();
        }
    });

    document.addEventListener('click', (event) => {
        // The end of a drag is not a choice.
        if (wasDragged && board.contains(event.target)) {
            wasDragged = false;
            event.preventDefault();
            return;
        }
        const tool = event.target.closest('[data-board-tools] button');
        if (tool) {
            if (tool.dataset.pan) {
                x += Number(tool.dataset.pan) * 260 * scale;
            } else if (tool.dataset.zoom) {
                zoom(Number(tool.dataset.zoom));
            } else {
                fit(true);
            }
            put(true);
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

    document.addEventListener('wheel', (event) => {
        if (!board.contains(event.target)) {
            return;
        }
        if (event.ctrlKey || event.metaKey) {
            const box = board.getBoundingClientRect();
            zoom(Math.exp(-event.deltaY * 0.004), event.clientX - box.left, event.clientY - box.top);
        } else if (event.shiftKey || Math.abs(event.deltaX) > Math.abs(event.deltaY)) {
            x -= event.deltaX || event.deltaY;
        } else {
            return;
        }
        event.preventDefault();
        put(false);
    }, { passive: false });
    document.addEventListener('keydown', (event) => {
        if (!board.contains(event.target) || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        const step = { ArrowLeft: [90, 0], ArrowRight: [-90, 0], ArrowUp: [0, 90], ArrowDown: [0, -90] }[event.key];
        const by = { '+': 1.2, '=': 1.2, '-': 1 / 1.2 }[event.key];
        if (step) {
            [x, y] = [x + step[0], y + step[1]];
        } else if (by) {
            zoom(by);
        } else {
            return;
        }
        event.preventDefault();
        put(true);
    });
    /* Someone reached with the Tab key comes into view. */
    document.addEventListener('focusin', (event) => {
        if (!event.target.closest('.is-live > .kin-world')) {
            return;
        }
        board.scrollTo(0, 0);
        const [one, box] = [event.target.getBoundingClientRect(), board.getBoundingClientRect()];
        if (event.target.matches(':focus-visible') && (one.left < box.left || one.right > box.right || one.top < box.top || one.bottom > box.bottom)) {
            x += box.left + box.width / 2 - (one.left + one.width / 2);
            y += box.top + box.height / 2 - (one.top + one.height / 2);
            put(false);
        }
    });

    window.addEventListener('popstate', () => go(location.href, true));
    let width = window.innerWidth;
    window.addEventListener('resize', () => {
        if (width !== window.innerWidth) {
            width = window.innerWidth;
            begin();
        }
    });
}
