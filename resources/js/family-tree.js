/*
 * The whole family tree. Every tap is an ordinary link that works by itself; this fetches the
 * same page and changes only the tree, so nothing else is loaded again.
 */
const find = () => document.querySelector('[data-tree]');
let latest = 0;

/* What is drawn at this width: the phone's tree or the computer's. */
const seen = (selector) => [...find().querySelectorAll(selector)].find((one) => one.offsetParent !== null);

function reveal() {
    const row = seen('.kin-row[aria-current], .kin-half[aria-current]');
    const box = row?.closest('[data-tree-columns]');
    if (box) {
        const card = row.closest('.kin-card');
        box.scrollLeft = Math.min(box.scrollLeft, card.offsetLeft);
        box.scrollLeft = Math.max(box.scrollLeft, card.offsetLeft + card.offsetWidth - box.clientWidth);
        return;
    }
    // On a phone, keep the chosen row clear of the sheet.
    const sheet = seen('.kin-panel');
    const hidden = row && sheet ? row.getBoundingClientRect().bottom + 12 - sheet.getBoundingClientRect().top : 0;
    if (hidden > 0) {
        window.scrollBy({ top: hidden, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
}

/* What was folded or unfolded by hand stays so; the way to the chosen person is always open. */
function keepFolds(from, to) {
    const were = new Map([...from.querySelectorAll('[data-fold]')].map((fold) => [fold.dataset.fold, fold.open]));
    to.querySelectorAll('[data-fold]').forEach((fold) => {
        fold.open = were.get(fold.dataset.fold) ?? fold.open;
    });
    let fold = to.querySelector('[data-tree-phone] [aria-current]')?.closest('[data-fold]');
    for (; fold; fold = fold.parentElement.closest('[data-fold]')) {
        fold.open = true;
    }
}

/* Light the line from the eldest couple to this person, on a computer. */
function light(drawing, person, isLooking) {
    const trail = person?.dataset.trail.split(' ') ?? [];
    const has = (slug) => trail.includes(slug);
    const mark = (selector, name, test) => drawing.querySelectorAll(selector).forEach((one) => one.classList.toggle(name, Boolean(test(one))));

    drawing.classList.toggle('is-looking', isLooking);
    mark('[data-p]', 'is-hot', (one) => has(one.dataset.p));
    mark('[data-to]', 'is-hot', (one) => has(one.dataset.to));
    // Lit lines lie on top of the others.
    drawing.querySelectorAll('path.is-hot').forEach((path) => path.parentNode.append(path));

    const words = find().querySelector('[data-tree-steps]');
    if (person?.dataset.steps && words && drawing.matches('[data-tree-columns]')) {
        words.textContent = person.dataset.steps;
    }
}

function lightChosen() {
    find().querySelectorAll('[data-tree-lit]').forEach((drawing) => {
        light(drawing, drawing.querySelector(`[data-p="${find().dataset.chosen}"]`), false);
    });
}

async function load(url) {
    const response = await fetch(url, { headers: { Accept: 'text/html' } });
    const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-tree]');
    if (!response.ok || !next) {
        throw new Error('not a tree');
    }
    return next;
}

async function go(url, push, isHome = false) {
    const mine = ++latest;
    try {
        const next = await load(url);
        if (mine !== latest) {
            return;
        }
        const at = find().contains(document.activeElement);
        const wasOpen = seen('.kin-panel') !== undefined;
        const left = find().querySelector('[data-tree-columns]')?.scrollLeft ?? 0;
        if (push) {
            history.pushState({ tree: true }, '', url);
        }
        next.classList.toggle('is-new', next.dataset.branch !== find().dataset.branch);
        if (!isHome) {
            keepFolds(find(), next);
        }
        find().replaceWith(next);
        lightChosen();
        find().querySelector('[data-tree-columns]').scrollLeft = left;
        const isSheet = seen('.kin-panel') && !seen('[data-tree-columns]');
        find().classList.toggle('is-raised', Boolean(isSheet) && !wasOpen);
        // Into the sheet when it opens; back to the person when it closes.
        if (at) {
            (isSheet ? seen('[data-tree-name]') : seen(`[data-p="${find().dataset.chosen}"]`))?.focus({ preventScroll: true });
        }
        const home = isHome ? seen('.kin-half[aria-current]') : null;
        if (home) {
            home.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        } else {
            reveal();
        }
    } catch {
        location.assign(url);
    }
}

if (find()) {
    reveal();
    lightChosen();

    let looking = null;
    const look = (person) => {
        if (person === looking) {
            return;
        }
        looking = person;
        if (person) {
            light(person.closest('[data-tree-lit]'), person, true);
        } else {
            lightChosen();
        }
    };
    const personAt = (event) => event.target.closest?.('[data-tree-lit] [data-trail]') ?? null;
    document.addEventListener('pointerover', (event) => {
        if (event.pointerType === 'mouse') {
            look(personAt(event));
        }
    });
    document.addEventListener('focusin', (event) => {
        if (event.target.matches(':focus-visible')) {
            look(personAt(event));
        }
    });
    document.addEventListener('focusout', () => look(null));
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-tree] a[data-tree-go]');
        if (link && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            go(link.href, true, link.matches('[data-tree-home]'));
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
