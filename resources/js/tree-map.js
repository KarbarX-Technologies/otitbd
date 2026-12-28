const svg = (tag, attrs) => {
    const element = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [key, value] of Object.entries(attrs)) element.setAttribute(key, value);
    return element;
};
const clamp = (n, min, max) => Math.min(max, Math.max(min, n));
const width = 208, column = 280;

// Only the people and links authorized by FamilyTree are present in the document.
export function mountMap(tree, signal) {
    const map = tree.querySelector('[data-map]');
    const viewport = map.querySelector('[data-viewport]');
    const world = map.querySelector('[data-world]');
    const mini = map.querySelector('[data-minimap]');
    const lines = world.querySelector('svg');
    const label = map.querySelector('[data-zoom="actual"]');
    const reset = map.querySelector('[data-map-reset]');
    const people = new Map();
    for (const el of world.querySelectorAll('[data-node]')) {
        people.set(el.dataset.node, { el, parents: [], spouses: [], children: [], path: el.dataset.path });
    }
    const selected = people.get(tree.dataset.chosen);
    // Keep connectors centered on cards when a long name needs extra lines.
    let height = 66, row = 90;
    function measureNames() {
        let needed = height;
        for (const name of world.querySelectorAll('.kin-text')) {
            needed = Math.max(needed, name.offsetHeight + 14);
        }
        if (needed === height) return false;
        height = needed;
        row = height + 24;
        world.style.setProperty('--node-height', height + 'px');
        return true;
    }
    const lookup = str => str.split(' ').map(id => people.get(id)).filter(Boolean);
    for (const person of people.values()) {
        person.parents = lookup(person.el.dataset.parents);
        person.spouses = lookup(person.el.dataset.spouses);
        for (const parent of person.parents) parent.children.push(person);
    }

    const folded = new Set();
    const descendants = tree.dataset.mode === 'descendants';
    // Keep the route to the selected person open when folding other branches.
    const ancestors = new Set(selected.parents);
    for (const ancestor of ancestors) {
        for (const parent of ancestor.parents) ancestors.add(parent);
    }
    let extentX, extentY, scale = 1, x = 0, y = 0, windowRect, visible;
    const W = () => viewport.clientWidth;
    const H = () => viewport.clientHeight;
    const fit = () => Math.min(1, (W() - 24) / extentX, (H() - 24) / extentY);

    // At very small scales spread the columns across the viewport. Cards
    // simplify to dots while the connecting lines stay easy to follow.
    function horizontal(s) {
        const room = (W() - 50) / extentX;
        return s < .5 ? Math.max(s, Math.min(.5, room)) : s;
    }

    function paint() {
        const sx = horizontal(scale);
        x = clamp(x, W() / 2 - extentX * sx, W() / 2);
        y = clamp(y, H() / 2 - extentY * scale, H() / 2);
        world.style.transform = `translate(${x}px, ${y}px) scale(${sx}, ${scale})`;
        map.classList.toggle('is-distant', scale < .58);
        map.classList.toggle('is-tiny', scale < .32);
        world.style.setProperty('--dot', Math.min(1, scale / sx));
        label.textContent = Math.max(1, Math.round(scale * 100)) + '%';
        const left = Math.max(0, -x / sx), top = Math.max(0, -y / scale);
        windowRect.setAttribute('x', left);
        windowRect.setAttribute('y', top);
        windowRect.setAttribute('width', Math.min(extentX, (W() - x) / sx) - left);
        windowRect.setAttribute('height', Math.min(extentY, (H() - y) / scale) - top);
    }

    function center(person = selected) {
        x = W() / 2 - (person.x + width / 2) * horizontal(scale);
        y = H() / 2 - (person.y + height / 2) * scale;
        paint();
    }

    function zoom(value, cx = W() / 2, cy = H() / 2) {
        const next = clamp(value, fit(), 2);
        x = cx - (cx - x) * horizontal(next) / horizontal(scale);
        y = cy - (cy - y) * next / scale;
        scale = next;
        paint();
    }

    function draw() {
        // Recompute reachability after a fold. A second path through another
        // parent must not immediately reopen the branch that was just folded.
        const omitted = new Set();
        for (const parent of folded) {
            const queue = [...parent.children];
            for (const child of queue) {
                if (child === selected || child === parent || ancestors.has(child) || omitted.has(child)) continue;
                omitted.add(child);
                queue.push(...child.children);
            }
        }
        visible = new Set([selected]);
        selected.level = 0;
        const levels = new Map();
        for (const person of visible) {
            if (!levels.has(person.level)) levels.set(person.level, []);
            levels.get(person.level).push(person);
            const visit = (others, delta) => {
                for (const other of others) {
                    if (visible.has(other) || omitted.has(other)) continue;
                    other.level = person.level + delta;
                    visible.add(other);
                }
            };
            visit(person.children, 1);
            if (!descendants) {
                visit(person.spouses, 0);
                visit(person.parents, -1);
            }
        }
        const first = Math.min(...levels.keys()), last = Math.max(...levels.keys());
        extentX = (last - first) * column + width;
        world.style.width = extentX + 'px';
        mini.replaceChildren();
        lines.replaceChildren();
        for (const person of people.values()) person.el.hidden = !visible.has(person);
        // A sweep in each direction groups siblings together without ever
        // drawing a person twice, including marriages between branches.
        for (const group of levels.values()) group.forEach((p, i) => p.rank = (i + .5) / group.length);
        for (const direction of [1, -1, 1]) {
            for (let i = direction === 1 ? first : last; i >= first && i <= last; i += direction) {
                const group = levels.get(i);
                for (const p of group) {
                    const adjacent = direction === 1 ? p.parents : p.children;
                    const family = [p, ...p.spouses.filter(s => visible.has(s))];
                    const refs = adjacent.filter(r => visible.has(r));
                    const related = refs.length ? refs : family;
                    p.order = related.reduce((total, item) => total + item.rank, 0) / related.length;
                }
                group.sort((a, b) => a.order - b.order);
                group.forEach((p, j) => p.rank = (j + .5) / group.length);
            }
        }
        // Align the selected person with their immediate family. Centering
        // each column independently puts the parents many screens away.
        const anchors = new Map();
        for (const [level, group] of levels) {
            const near = level === 0 ? [selected] : group.filter(p => Math.abs(level) === 1 &&
                (selected.parents.includes(p) || selected.children.includes(p)));
            anchors.set(level, near.length ? near.reduce((sum, p) => sum + group.indexOf(p), 0) / near.length : (group.length - 1) / 2);
        }
        const axis = Math.max(...anchors.values());
        extentY = height;
        for (const [level, group] of levels) {
            group.forEach((p, i) => {
                p.x = (p.level - first) * column;
                p.y = (axis - anchors.get(level) + i) * row;
                extentY = Math.max(extentY, p.y + height);
                p.el.style.transform = `translate(${p.x}px,${p.y}px)`;
                p.el.classList.toggle('is-route', p.path !== '');
                mini.append(svg('rect', { x: p.x, y: p.y, width, height, class: p === selected ? 'is-selected' : '' }));
                if (p.button) {
                    const collapsed = folded.has(p);
                    p.button.textContent = collapsed ? '+' : '−';
                    p.button.setAttribute('aria-expanded', String(!collapsed));
                    p.button.title = (collapsed ? map.dataset.expand : map.dataset.collapse) + ' · ' + p.el.querySelector('.kin-name').textContent;
                    p.button.setAttribute('aria-label', p.button.title);
                }
            });
        }
        world.style.height = extentY + 'px';
        mini.setAttribute('viewBox', `0 0 ${extentX} ${extentY}`);
        function connect(a, b, type) {
            const same = a.level === b.level;
            const middle = (a.x + b.x + width) / 2;
            const y1 = a.y + height / 2, y2 = b.y + height / 2;
            // Extend under the cards so the links still meet the dots at Fit zoom.
            const ends = same
                ? `H${a.x} C${a.x - 38} ${y1} ${b.x - 38} ${y2} ${b.x} ${y2}`
                : `H${a.x + width} C${middle} ${y1} ${middle} ${y2} ${b.x} ${y2}`;
            const path = `M${a.x + width / 2} ${y1} ${ends} H${b.x + width / 2}`;
            const direct = a === selected || b === selected;
            lines.append(svg('path', { d: path, class: direct ? type + ' direct' : type }));
        }
        for (const p of visible) {
            for (const c of p.children) if (visible.has(c)) connect(p, c, 'child');
            for (const s of p.spouses) if (visible.has(s) && s.el.dataset.node > p.el.dataset.node) connect(p, s, 'spouse');
        }
        const path = [...visible].filter(p => p.path !== '').sort((a, b) => a.path - b.path);
        path.forEach((p, i) => {
            const prev = path[i - 1];
            if (!prev || p.path - prev.path !== 1) return;
            if (prev.level <= p.level) connect(prev, p, 'route');
            else connect(p, prev, 'route');
        });
        windowRect = svg('rect', { class: 'map-window' });
        mini.append(windowRect);
        reset.hidden = !folded.size;
        const count = visible.size.toLocaleString(document.documentElement.lang);
        map.querySelector('[data-map-count]').textContent = map.dataset.count.replace('#', count);
    }

    for (const person of people.values()) {
        if (!person.children.some(child => child !== selected && !ancestors.has(child))) continue;
        const button = document.createElement('button');
        button.type = 'button';
        button.addEventListener('click', () => {
            if (folded.has(person)) folded.delete(person);
            else folded.add(person);
            draw();
            center(visible.has(person) ? person : selected);
        });
        person.el.append(button);
        person.button = button;
    }
    reset.addEventListener('click', () => { folded.clear(); draw(); center(); });
    map.querySelectorAll('[data-zoom]').forEach(button => button.addEventListener('click', () => {
        const action = button.dataset.zoom;
        if (action === 'fit') {
            scale = fit();
            x = (W() - extentX * horizontal(scale)) / 2;
            y = (H() - extentY * scale) / 2;
            paint();
        } else zoom(action === 'actual' ? 1 : scale * (action === 'in' ? 1.35 : 1 / 1.35));
    }));
    mini.addEventListener('click', event => {
        const pos = new DOMPoint(event.clientX, event.clientY).matrixTransform(mini.getScreenCTM().inverse());
        x = W() / 2 - pos.x * horizontal(scale);
        y = H() / 2 - pos.y * scale;
        paint();
    });
    viewport.addEventListener('wheel', event => {
        if (!event.ctrlKey && !event.metaKey) return;
        event.preventDefault();
        const rect = viewport.getBoundingClientRect();
        zoom(scale * Math.exp(-event.deltaY / 260), event.clientX - rect.left, event.clientY - rect.top);
    }, { passive: false });
    viewport.addEventListener('keydown', event => {
        const delta = { ArrowLeft: [90, 0], ArrowRight: [-90, 0], ArrowUp: [0, 90], ArrowDown: [0, -90] }[event.key];
        if (!delta) return;
        event.preventDefault();
        x += delta[0]; y += delta[1]; paint();
    });
    viewport.addEventListener('focusin', event => {
        const node = event.target.closest('[data-node]');
        if (node && event.target.matches(':focus-visible')) center(people.get(node.dataset.node));
    });
    const pointers = new Map();
    let moved = false;
    viewport.addEventListener('dragstart', event => event.preventDefault());
    viewport.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        if (!pointers.size) moved = false;
        pointers.set(event.pointerId, event);
    });
    viewport.addEventListener('pointermove', event => {
        const before = pointers.get(event.pointerId);
        if (!before) return;
        const dx = event.clientX - before.clientX, dy = event.clientY - before.clientY;
        if (!moved && Math.hypot(dx, dy) < 5) return;
        moved = true;
        viewport.setPointerCapture(event.pointerId);
        const other = [...pointers.values()].find(e => e.pointerId !== event.pointerId);
        if (other) {
            const distance = e => Math.hypot(e.clientX - other.clientX, e.clientY - other.clientY);
            const rect = viewport.getBoundingClientRect();
            zoom(scale * distance(event) / Math.max(1, distance(before)), other.clientX - rect.left, other.clientY - rect.top);
        } else {
            x += dx; y += dy; paint();
        }
        pointers.set(event.pointerId, event);
    });
    const release = event => pointers.delete(event.pointerId);
    window.addEventListener('pointerup', release, { signal });
    window.addEventListener('pointercancel', release, { signal });
    viewport.addEventListener('click', event => {
        if (moved && event.detail) { event.preventDefault(); event.stopPropagation(); }
    }, true);
    measureNames();
    draw();
    document.fonts.ready.then(() => {
        if (!signal.aborted && measureNames()) {
            draw();
            center();
        }
    });
    const recenter = () => {
        scale = Math.min(1, Math.max(.65, (W() - 32) / (column * 2 + width)));
        center();
    };
    recenter();
    const resize = new ResizeObserver(() => center());
    resize.observe(viewport);
    signal.addEventListener('abort', () => resize.disconnect());
    return recenter;
}
