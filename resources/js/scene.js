/*
 * The scene behind the pages (all of it on the home page, less elsewhere). Paints the banyan, mist, wreaths and grass on 2D canvases, each once
 * per theme or width change and only when it comes near the screen. The movement is cheap:
 * CSS sways `transform`; one requestAnimationFrame loop sets `translate` (parallax) and
 * `rotate` (a lean with scroll speed), and stops when everything has settled.
 * Without this script the CSS sky and all the content are still there.
 */
const root = document.body;
const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
const phone = window.matchMedia('(max-width: 639px)');
/* How much of the scene this page has; see layouts/app.blade.php. */
const mood = root.dataset.mood;
const isFull = mood === 'full';

const PALETTES = {
    day: { d: ['#2b5638', '#356542'], m: ['#4a7d47', '#3d6f42'], l: ['#8ab35c', '#6d9d4f'], far: ['#8fb79b', '#9fc3a6'], t: ['#54463a', '#6d5a48', '#a38c70'], r: ['#b9d6d0', '#98bfae', '#7ba98d'] },
    dawn: { d: ['#435f4a', '#4e6b50'], m: ['#6a8656', '#5c7a51'], l: ['#c1b973', '#96a062'], far: ['#b3aebb', '#c0b6bd'], t: ['#57474a', '#6f5b57', '#c39d88'], r: ['#e4c5c5', '#c4b0b8', '#9ea392'] },
    dusk: { d: ['#2b4037', '#36503c'], m: ['#526b41', '#45603f'], l: ['#ad9450', '#808546'], far: ['#a78d9f', '#b397a1'], t: ['#3b2f33', '#54413f', '#b98367'], r: ['#dcaaa6', '#c0949c', '#a98791'] },
    night: { d: ['#07191a', '#0b2423'], m: ['#123830', '#0f2f2a'], l: ['#3f7762', '#22503f'], far: ['#143440', '#173b46'], t: ['#060d12', '#0f1d23', '#3f5f66'], r: ['#17384a', '#122c39', '#0e232c'] },
};

let palette = PALETTES[root.dataset.theme];
const isNight = () => root.dataset.theme === 'night';

/** Repeatable random numbers, so every redraw gives the same tree. */
function rng(seed) {
    let s = seed;

    return () => {
        s = (s * 16807) % 2147483647;

        return s / 2147483647;
    };
}

/* ---------- Brushes ---------- */

function leaf(g, x, y, length, angle, colours) {
    const width = length * (0.34 + 0.045 * Math.sin(angle * 5));
    g.save();
    g.translate(x, y);
    g.rotate(angle);
    [-1, 1].forEach((side, i) => {
        g.fillStyle = colours[i];
        g.beginPath();
        g.moveTo(0, 0);
        g.bezierCurveTo(length * 0.16, side * width * 1.2, length * 0.67, side * width, length, 0);
        g.lineTo(0, 0);
        g.fill();
    });
    if (length > 11) {
        g.strokeStyle = 'rgba(255,255,235,.2)';
        g.lineWidth = 0.7;
        g.beginPath();
        g.moveTo(0, 0);
        g.lineTo(length * 0.92, 0);
        if (length > 18) {
            for (const side of [-1, 1]) {
                for (let i = 1; i <= 3; i++) {
                    const start = length * i * .17;
                    g.moveTo(start, 0);
                    g.quadraticCurveTo(start + length * .08, side * width * .4, start + length * .24, side * width * (.85 - i * .12));
                }
            }
        }
        g.stroke();
    }
    g.restore();
}

/** A hanging twig with leaves on both sides. */
function spray(g, r, x, y, length, angle, size, tone, twig) {
    const step = size * 0.44;
    const n = Math.max(3, Math.round(length / step));
    const points = [[x, y, angle]];
    let a = angle;
    for (let i = 0; i < n; i++) {
        a += (Math.PI / 2 - a) * 0.09 + (r() - 0.5) * 0.12;
        x += Math.cos(a) * step;
        y += Math.sin(a) * step;
        points.push([x, y, a]);
    }
    g.strokeStyle = twig;
    g.lineCap = 'round';
    g.lineWidth = Math.max(0.8, size * 0.07);
    g.beginPath();
    points.forEach((p) => g.lineTo(p[0], p[1]));
    g.stroke();
    points.forEach((p, i) => {
        const s = size * (0.72 + 0.4 * Math.sin(Math.PI * Math.min(1, (i + 2) / (n + 2)))) * (0.85 + r() * 0.3);
        leaf(g, p[0], p[1], s, p[2] + (i % 2 ? 1 : -1) * (0.55 + r() * 0.5), tone(r));
    });
    const end = points[n];
    leaf(g, end[0], end[1], size * 0.85, end[2], tone(r));
}

/** A tapering stroke along a cubic curve: trunks, roots, blades of grass. */
function ribbon(g, p, w0, w1, fill) {
    const left = [];
    const right = [];
    const N = 28;
    for (let i = 0; i <= N; i++) {
        const t = i / N;
        const u = 1 - t;
        const at = (k) => u * u * u * p[0][k] + 3 * u * u * t * p[1][k] + 3 * u * t * t * p[2][k] + t * t * t * p[3][k];
        const slope = (k) => 3 * u * u * (p[1][k] - p[0][k]) + 6 * u * t * (p[2][k] - p[1][k]) + 3 * t * t * (p[3][k] - p[2][k]);
        const dx = slope(0);
        const dy = slope(1);
        const m = Math.hypot(dx, dy) || 1;
        const w = (w0 + (w1 - w0) * t) / 2;
        left.push([at(0) - (dy / m) * w, at(1) + (dx / m) * w]);
        right.unshift([at(0) + (dy / m) * w, at(1) - (dx / m) * w]);
    }
    g.fillStyle = fill;
    g.beginPath();
    left.concat(right).forEach((q) => g.lineTo(q[0], q[1]));
    g.closePath();
    g.fill();
}

/** A shiuli blossom: white petals, orange heart. */
function blossom(g, x, y, R, turn) {
    const night = isNight();
    g.save();
    g.translate(x, y);
    g.rotate(turn);
    g.shadowColor = 'rgba(40,40,30,.42)';
    g.shadowBlur = R * 0.3;
    g.shadowOffsetY = R * 0.08;
    for (let i = 0; i < 6; i++) {
        g.save();
        g.rotate((i / 6) * Math.PI * 2);
        const f = g.createLinearGradient(0, 0, R, 0);
        f.addColorStop(0.1, night ? '#c9b9a0' : '#ffd9ae');
        f.addColorStop(0.42, night ? '#dfe8e6' : '#fffaf0');
        f.addColorStop(1, night ? '#b4c8cb' : '#ecdccb');
        g.fillStyle = f;
        g.beginPath();
        g.moveTo(R * 0.08, 0);
        g.bezierCurveTo(R * 0.3, -R * 0.42, R * 0.78, -R * 0.5, R * 0.95, -R * 0.16);
        g.quadraticCurveTo(R * 0.8, -R * 0.02, R * 0.97, R * 0.14);
        g.bezierCurveTo(R * 0.8, R * 0.34, R * 0.34, R * 0.26, R * 0.08, 0);
        g.fill();
        g.restore();
    }
    const c = g.createRadialGradient(0, 0, 0, 0, 0, R * 0.27);
    c.addColorStop(0, '#c9501a');
    c.addColorStop(0.6, '#ee8434');
    c.addColorStop(1, 'rgba(240,140,60,0)');
    g.fillStyle = c;
    g.beginPath();
    g.arc(0, 0, R * 0.27, 0, 7);
    g.fill();
    g.restore();
}

function bud(g, x, y, length, angle) {
    g.save();
    g.translate(x, y);
    g.rotate(angle);
    g.strokeStyle = '#e07b33';
    g.lineCap = 'round';
    g.lineWidth = length * 0.17;
    g.beginPath();
    g.moveTo(0, 0);
    g.lineTo(length * 0.55, 0);
    g.stroke();
    g.fillStyle = isNight() ? '#d5dfde' : '#fff8ee';
    g.beginPath();
    g.ellipse(length * 0.76, 0, length * 0.3, length * 0.19, 0, 0, 7);
    g.fill();
    g.restore();
}

/** Fade out what is drawn along the gradient. Baked in: a CSS mask costs time on every frame. */
function fade(g, W, H, gradient) {
    gradient.addColorStop(0, '#000');
    gradient.addColorStop(1, 'transparent');
    g.globalCompositeOperation = 'destination-in';
    g.fillStyle = gradient;
    g.fillRect(0, 0, W, H);
}

/* ---------- Drawings, one per canvas[data-k] ---------- */

/** Soft beams around the sun or moon: each from, to (degrees). */
function draw_rays(g, W, H) {
    const c = W / 2;
    g.fillStyle = getComputedStyle(root).getPropertyValue('--glow');
    /* Read back, the canvas always writes it as rgba(r, g, b, a). */
    const glow = g.fillStyle;
    const clear = glow.replace(/[\d.]+\)$/, '0)');
    const f = g.createConicGradient((-70 * Math.PI) / 180, c, c);
    [[6, 21], [48, 69], [92, 112], [140, 160], [205, 230], [290, 312]].forEach(([from, to]) => {
        f.addColorStop(from / 360, clear);
        f.addColorStop((from + to) / 720, glow);
        f.addColorStop(to / 360, clear);
    });
    g.fillStyle = f;
    g.fillRect(0, 0, W, H);
    fade(g, W, H, g.createRadialGradient(c, c, c * 0.1, c, c, c * 0.95));
}

/** The moon in its real phase (the sun is CSS). */
function draw_orb(g, W) {
    const R = W * 0.46;
    const moon = Number(root.dataset.moon);
    g.translate(W / 2, W / 2);
    g.fillStyle = 'rgba(70,100,118,.35)';
    g.beginPath();
    g.arc(0, 0, R, 0, 7);
    g.fill();
    if (moon > 0.5) {
        g.scale(-1, 1);
    }
    const p = moon > 0.5 ? 1 - moon : moon;
    g.beginPath();
    g.arc(0, 0, R, -Math.PI / 2, Math.PI / 2);
    g.ellipse(0, 0, R * Math.abs(Math.cos(2 * Math.PI * p)), R, 0, Math.PI / 2, -Math.PI / 2, p < 0.25);
    g.closePath();
    g.clip();
    const f = g.createRadialGradient(-R * 0.3, -R * 0.3, 0, 0, 0, R * 1.2);
    f.addColorStop(0, '#fffdf0');
    f.addColorStop(1, '#d9dccb');
    g.fillStyle = f;
    g.fillRect(-R, -R, 2 * R, 2 * R);
    [[-0.32, -0.3, 0.3], [0.12, -0.38, 0.22], [0.34, -0.05, 0.24], [-0.42, 0.14, 0.2], [0.05, 0.42, 0.16]].forEach(([x, y, size]) => {
        const h = g.createRadialGradient(x * R, y * R, 0, x * R, y * R, size * R);
        h.addColorStop(0, 'rgba(140,152,148,.5)');
        h.addColorStop(0.6, 'rgba(140,152,148,.3)');
        h.addColorStop(1, 'rgba(140,152,148,0)');
        g.fillStyle = h;
        g.fillRect(-R, -R, 2 * R, 2 * R);
    });
}

function draw_ridge(g, W, H, a) {
    const k = Number(a);
    const r = rng(311 + k * 97);
    const ph = [r() * 6, r() * 6, r() * 6, r() * 6];
    const f = g.createLinearGradient(0, 0, 0, H);
    f.addColorStop(0.05, palette.r[k]);
    f.addColorStop(0.72, `${palette.r[k]}00`);
    g.fillStyle = f;
    g.beginPath();
    g.moveTo(0, H);
    for (let x = 0; x <= W; x += 3) {
        const trees = k ? Math.abs(Math.sin(x / (26 + k * 8) + ph[2] + Math.sin(x / 90) * 1.5)) * (5 + k * 4) + Math.abs(Math.sin(x / 11 + ph[3])) * 3 : 0;
        g.lineTo(x, H * 0.24 + Math.sin(x / 260 + ph[0]) * 22 + Math.sin(x / 110 + ph[1]) * 9 - trees);
    }
    g.lineTo(W, H);
    g.fill();
}

function draw_trunk(g, W, H) {
    const { t } = palette;
    const r = rng(523);
    const X = (u) => W * u;
    const limb = (y, x1, y1, w) => {
        const p = [[X(0.72), y], [X(0.62), y * 0.62], [X(0.36), y1 + 40], [X(x1), y1]];
        ribbon(g, p, w, w * 0.22, t[0]);
        ribbon(g, p.map((q) => [q[0], q[1] - w * 0.16]), w * 0.4, w * 0.05, t[1]);
    };
    limb(H * 0.42, -0.02, H * 0.09, W * 0.13);
    limb(H * 0.3, 0.16, 0, W * 0.09);
    for (let i = 0; i < 26; i++) {
        const u = i < 13 ? i / 12 : r();
        const w = W * (0.045 + r() * 0.05);
        const p = [[X(0.34 + 0.86 * u), -10], [X(0.62 + 0.36 * u), H * 0.26], [X(0.6 + 0.36 * u + (r() - 0.5) * 0.05), H * 0.62], [X(0.4 + 0.72 * u), H + 10]];
        ribbon(g, p, w * 0.8, w * 1.2, t[i % 3 === 0 ? 0 : 1]);
        g.globalAlpha = 0.5 * (1 - u) + 0.08;
        ribbon(g, p.map((q) => [q[0] - w * 0.3, q[1]]), w * 0.12, w * 0.16, t[2]);
        if (i % 2) {
            g.globalAlpha = 0.45;
            ribbon(g, p.map((q) => [q[0] + w * 0.42, q[1]]), w * 0.1, w * 0.16, t[0]);
        }
        g.globalAlpha = 1;
    }
    /* Hanging roots. */
    g.globalAlpha = 0.6;
    for (let i = 0; i < 7; i++) {
        const x = X(0.1 + r() * 0.44);
        ribbon(g, [[x, 0], [x + 5, H * 0.15], [x - 6, H * 0.3], [x + 3, H * (0.32 + r() * 0.3)]], 2.4, 0.7, t[1]);
    }
    g.globalAlpha = 1;
    fade(g, W, H, g.createLinearGradient(0, H * 0.62, 0, H * 0.98));
}

function draw_far(g, W, H, a, vw) {
    const { far } = palette;
    const r = rng(77);
    const size = vw < 700 ? 12 : 19;
    const tone = (q) => (q() > 0.5 ? far : [far[1], far[0]]);
    const n = Math.round((W / size) * 1.6);
    for (let i = 0; i < n; i++) {
        const x = r() * W;
        const edge = Math.pow(Math.abs(x / W - 0.5) * 2, 1.7);
        spray(g, r, x, r() * H * 0.62 * edge - 14, size * (2.5 + r() * 3), Math.PI / 2 + (r() - 0.5) * 1.4, size, tone, far[0]);
    }
}

function draw_canopy(g, W, H, a, vw) {
    const { d, m, l, t } = palette;
    const isLeft = a === 'l';
    const r = rng(isLeft ? 1201 : 907);
    const size = !isFull || vw < 700 ? 13 : 22;
    const envelope = (u) => 0.09 + 0.78 * Math.pow(1 - u, 2.7);
    const pass = (n, tone, reach) => {
        for (let i = 0; i < n; i++) {
            const u = Math.pow(r(), 1.35) * 0.9;
            const x = (isLeft ? u : 1 - u) * W;
            const y = r() * envelope(u) * H * reach - size * 1.6;
            spray(g, r, x, y, size * (2 + r() * 2.6), Math.PI / 2 + (isLeft ? -0.35 : 0.35) + (r() - 0.5) * 1.7, size, tone, t[0]);
        }
    };
    const n = Math.round((W * H * 0.23) / (size * size));
    pass(n * 0.42, () => d, 0.8);
    pass(n * 0.36, (q) => (q() < 0.72 ? m : d), 0.86);
    pass(n * 0.2, (q) => (q() < 0.42 ? l : m), 0.92);
    for (let i = 0; i < 5; i++) {
        const u = 0.04 + r() * 0.34;
        const x = (isLeft ? u : 1 - u) * W;
        spray(g, r, x, envelope(u) * H * 0.62, H * (0.1 + r() * 0.13), Math.PI / 2, size * 0.8, (q) => (q() < 0.35 ? l : m), t[1]);
    }
}

function draw_side(g, W, H, a, vw, seed) {
    const { d, m, l, t, far } = palette;
    const isFar = a[1] === 'f';
    const r = rng(seed * 131 + 17);
    const size = (W < 200 ? 15 : 22) * (isFar ? 0.8 : 1);
    if (a[0] === 'r') {
        g.translate(W, 0);
        g.scale(-1, 1);
    }
    const tones = isFar ? [() => far] : [() => d, (q) => (q() < 0.7 ? m : d), (q) => (q() < 0.42 ? l : m)];
    const base = H * 0.08;
    if (!isFar) {
        ribbon(g, [[-10, base], [W * 0.3, base + H * 0.02], [W * 0.5, H * 0.3], [W * 0.56, H * 0.62]], size * 0.36, 1, t[1]);
    }
    tones.forEach((tone, k) => {
        for (let i = 0; i < 8; i++) {
            const u = r();
            const y = base + u * u * H * 0.34 + (r() - 0.5) * size;
            spray(g, r, -8 + u * W * 0.48, y, Math.min(H * 0.42, size * (2.4 + r() * (4 + k))), Math.PI / 2 - 0.15 - r() * 0.95, size, tone, isFar ? far[0] : t[1]);
        }
    });
}

function draw_flower(g, W, H, a) {
    blossom(g, W / 2, W / 2, W * 0.46, Number(a) * 1.3);
}

/** Leaves and buds along the arch. The canvas is 1.52 times as wide as the photo. */
function draw_wreath(g, W) {
    const { d, m, l, t } = palette;
    const r = rng(1613);
    const w = W / 1.52;
    const x0 = w * 0.26;
    const R = w / 2;
    const y0 = w * 1.25 * 0.16;
    const straight = w * 1.25 - R;
    const total = straight + (R * Math.PI) / 2;
    const size = w * 0.115;
    const y1 = y0 + w * 1.25;
    /* A point on the rim, from the foot (0) to the top (1), and its direction. */
    const at = (u, side) => {
        const along = u * total;
        let x = x0;
        let y = y0 + R + straight - along;
        let n = -Math.PI / 2;
        if (along >= straight) {
            const q = (along - straight) / R;
            x = x0 + R - Math.cos(q) * R;
            y = y0 + R - Math.sin(q) * R;
            n += q;
        }

        return side < 0 ? [x, y, n] : [2 * (x0 + R) - x, y, Math.PI - n];
    };
    const pick = (pass) => [d, r() < 0.75 ? m : d, r() < 0.55 ? l : m][pass];

    [[-1, 0.97], [1, 0.9]].forEach(([side, end]) => {
        g.strokeStyle = t[1];
        g.lineWidth = Math.max(1, w * 0.009);
        g.beginPath();
        for (let i = 0; i <= 40; i++) {
            const q = at((i / 40) * end, side);
            g.lineTo(q[0], q[1]);
        }
        g.stroke();
        [46, 34, 22].forEach((n, pass) => {
            for (let i = 0; i < n; i++) {
                const u = ((i + r() * 0.6) / n) * end;
                const q = at(u, side);
                const out = i % 2 ? -1 : 0.8;
                leaf(g, q[0], q[1], size * (1.12 - (u / end) * 0.55) * (0.8 + r() * 0.45), q[2] - side * out * (0.3 + r() * 0.75), pick(pass));
            }
        });
        [0.3, 0.52, 0.74, 0.88].forEach((u) => {
            const q = at(u * end, side);
            bud(g, q[0], q[1], size * 0.95, q[2] + side * 0.75);
            bud(g, q[0], q[1], size * 0.8, q[2] + side * 1.15);
        });
    });
    [40, 30, 18].forEach((n, pass) => {
        for (let i = 0; i < n; i++) {
            const isLeft = i % 2 === 0;
            const u = Math.pow(r(), 1.7) * 0.5;
            const x = isLeft ? x0 + u * w : x0 + w - u * w;
            const y = y1 + w * 0.035 * Math.sin(u * Math.PI) + (r() - 0.5) * w * 0.03;
            leaf(g, x, y, size * (1.3 - u) * (0.8 + r() * 0.4), (isLeft ? 0 : Math.PI) + (r() - 0.5) * 1.7, pick(pass));
        }
    });
    [[x0, -2.6], [x0, 2.5], [x0, 1.9], [x0 + w, -0.5], [x0 + w, 0.6], [x0 + w, 1.2]].forEach(([x, angle]) => leaf(g, x, y1 - w * 0.03, size * 1.7, angle, pick(1)));
}

/** The small sprig around a medallion. */
function draw_sprig(g, W) {
    const { d, m, l } = palette;
    const r = rng(887);
    const c = W / 2;
    const R = W * 0.355;
    [-1, 1].forEach((side) => {
        for (let i = 0; i < 17; i++) {
            const u = i / 16;
            const q = Math.PI / 2 - side * (0.12 + u * 2.05);
            const shade = r();
            leaf(g, c + Math.cos(q) * R, c + Math.sin(q) * R, W * 0.125 * (1 - u * 0.45), q - (side * Math.PI) / 2 + side * (i % 2 ? 0.6 : -0.45), shade < 0.3 ? l : shade < 0.7 ? m : d);
        }
    });
    blossom(g, c, c + R * 1.03, W * 0.1, 0.4);
    blossom(g, c - W * 0.13, c + R * 0.93, W * 0.07, 1.1);
    blossom(g, c + W * 0.13, c + R * 0.95, W * 0.062, 2);
}

function draw_grass(g, W, H) {
    const { d, m, l } = palette;
    const r = rng(4021);
    const n = Math.round(W / 4.2);
    for (let i = 0; i < n; i++) {
        const isLeft = r() < 0.5;
        const u = Math.pow(r(), 2.1) * 0.4;
        const x = (isLeft ? u : 1 - u) * W;
        const h = H * (0.9 - u * 1.9) * (0.35 + r() * 0.65);
        if (h < 6) {
            continue;
        }
        const lean = (r() - 0.5) * h * 0.5 + (isLeft ? 1 : -1) * h * 0.1;
        const shade = r();
        ribbon(g, [[x, H + 4], [x, H - h * 0.4], [x + lean * 0.4, H - h * 0.75], [x + lean, H - h]], 3.4, 0.3, (shade < 0.5 ? d : shade < 0.8 ? m : l)[0]);
    }
}

const DRAWINGS = {
    orb: draw_orb, rays: draw_rays, ridge: draw_ridge, trunk: draw_trunk, far: draw_far, canopy: draw_canopy, side: draw_side,
    flower: draw_flower, wreath: draw_wreath, sprig: draw_sprig, grass: draw_grass,
};

function paint(canvas) {
    const W = canvas.offsetWidth;
    const H = canvas.offsetHeight;
    const vw = root.offsetWidth;
    const state = `${root.dataset.theme} ${vw}`;
    if (!W || !H || canvas.painted === state) {
        return;
    }
    canvas.painted = state;
    /* The far leaves and the tree line are soft: few pixels, stretched, look like mist and cost no blur filter. */
    const isSoft = ['ridge', 'far', 'rays'].includes(canvas.dataset.k) || canvas.dataset.a?.[1] === 'f';
    const ratio = isSoft ? 0.4 : Math.min(1.5, window.devicePixelRatio || 1);
    canvas.width = Math.round(W * ratio);
    canvas.height = Math.round(H * ratio);
    const g = canvas.getContext('2d');
    g.scale(ratio, ratio);
    DRAWINGS[canvas.dataset.k](g, W, H, canvas.dataset.a, vw, Number(canvas.dataset.seed));
}

/** One canvas per frame, so a slow phone still answers a tap while the tree is painted. */
const waiting = new Set();

function paintSoon(canvas) {
    if (!waiting.size) {
        requestAnimationFrame(paintNext);
    }
    waiting.add(canvas);
}

function paintNext() {
    const [canvas] = waiting;
    const isFirst = !canvas.painted;
    paint(canvas);
    if (isFirst && !calm.matches) {
        canvas.animate({ opacity: [0, getComputedStyle(canvas).opacity] }, { duration: 700, easing: 'ease-out' });
    }
    waiting.delete(canvas);
    if (waiting.size) {
        requestAnimationFrame(paintNext);
    }
}

/* ---------- Small things: stars, rain, leaves, sprays, blossoms ---------- */

function add(parent, tag, className, style, data = {}) {
    const el = document.createElement(tag);
    el.className = className;
    Object.assign(el.style, style);
    Object.assign(el.dataset, data);
    parent.append(el);

    return el;
}

function furnish() {
    const r = rng(7919);
    const some = (n) => (phone.matches ? Math.ceil(n / 2) : n);
    const place = (name) => document.querySelector(`[data-${name}]`);
    const edges = place('edges');

    /* side, top %, height, drift. Every second spray has a soft one behind it, but not on phones. */
    const sides = [['l', 23, 460, -0.1], ['r', 30, 520, 0.09], ['l', 41, 520, 0.1], ['r', 50, 460, -0.1], ['l', 60, 500, -0.09], ['r', 68, 520, 0.1], ['l', 75, 420, 0.08]];
    /* On the other pages: only beside the text on a wide screen, fewer on a short page. An odd step keeps both sides in use. */
    const gap = Math.ceil(5600 / root.offsetHeight) | 1;
    const isRoomy = window.matchMedia('(min-width: 1366px)').matches;
    const shown = (i) => isFull || (mood === 'quiet' && isRoomy && i % gap === 0);
    sides.forEach(([side, top, height, drift], i) => {
        if (!shown(i)) {
            return;
        }
        (phone.matches || i % 2 ? [false] : [true, false]).forEach((far) => {
            const box = add(edges, 'div', `side ${side}${far ? ' back' : ''}`, { top: `${top + (far ? 4.5 : 0)}%`, height: `${height}px` }, {
                rail: '', p: far ? 0.26 : drift * 1.5, m: far ? 5 : 14, g: (side === 'l' ? -1 : 1) * (far ? 0.6 : 1),
            });
            add(box, 'canvas', far ? '' : 'sway', { animationDelay: `${-Math.round(r() * 180) / 10}s` }, { k: 'side', a: side + (far ? 'f' : 'n'), seed: i + (far ? 40 : 3), live: '' });
        });
    });

    for (let i = 0; isFull && i < 16; i += phone.matches ? 4 : 2) {
        const size = `${Math.round(15 + r() * 10)}px`;
        const style = { left: `${i % 4 < 2 ? 88 + r() * 9 : 1 + r() * 7}%`, top: `${4 + i * 5.4}%`, width: size, animationDelay: `${-Math.round(r() * 480) / 20}s` };
        if (i % 3 === 1) {
            add(edges, 'canvas', 'fall', { ...style, height: size }, { k: 'flower', a: i, live: '' });
        } else {
            add(edges, 'div', 'fall', style, { live: '' }).innerHTML = '<svg viewBox="0 0 44 28"><path d="M2 14C10 2 26 0 42 13C27 25 11 25 2 14Z"/><path d="M2 14C15 12 28 12 42 13" fill="none" stroke="#fff" stroke-opacity=".35"/></svg>';
        }
    }

    for (let i = 0; i < some(46); i++) {
        const size = `${1 + r() * 1.4}px`;
        add(place('stars'), 'i', 'star', { left: `${r() * 100}%`, top: `${r() * 52}%`, width: size, height: size, opacity: 0.3 + r() * 0.6 });
    }

    if (isFull && root.dataset.weather === 'rain') {
        place('rain').dataset.live = '';
        for (let i = 0; i < some(36); i++) {
            add(place('rain'), 'i', 'drop', { left: `${r() * 104}%`, animationDelay: `${-r() * 1.1}s` });
        }
    }

    place('shimmer').dataset.live = '';
    for (let i = 0; i < 16; i += 2) {
        const width = 7 + i * 1.3 + r() * 9;
        add(place('shimmer'), 'i', 'ripple', { left: `${50 - width / 2 + (r() - 0.5) * 7}%`, bottom: `${290 - i * 15 - r() * 6}px`, width: `${width}%`, height: `${1.5 + i * 0.14}px`, animationDelay: `${-r() * 7}s` });
    }

    if (isFull) {
        place('flies').dataset.live = '';
    }
    for (let i = 0; isFull && i < some(6); i++) {
        add(place('flies'), 'i', 'fly', { left: `${4 + r() * 92}%`, bottom: `${60 + r() * 360}px`, animationDelay: `${-r() * 14}s` });
    }

    /* Blossoms on the rim of each frame: x %, y %, size %. */
    document.querySelectorAll('[data-blooms]').forEach((wreath) => {
        [[17, 83, 22], [83, 85, 19], [30, 89, 16], [74, 20.5, 15], [71, 90, 13], [13, 71, 14], [16.5, 55, 10], [82.5, 31, 11], [63, 13, 10], [85, 66, 9]].slice(0, Number(wreath.dataset.blooms)).forEach(([x, y, size], i) => {
            const spot = add(wreath, 'span', '', { left: `${x}%`, top: `${y}%`, width: `${size}%`, margin: `-${size / 2}% 0 0 -${size / 2}%`, animationDelay: `${0.15 + i * 0.13}s` }, { rv: 'bloom' });
            add(spot, 'canvas', '', {}, { k: 'flower', a: i * 3 + 1 });
        });
    });
}

/* ---------- Movement ---------- */

let layers = [];
let frame = 0;
let lastTime = 0;
let scrolled = window.scrollY;
let pointer = 0;
let pointerGoal = 0;
let gust = 0;

/** Read every position once, so the loop never asks the browser for layout. */
function measure() {
    layers = [...document.querySelectorAll('[data-p], [data-m]')].filter((el) => el !== root).map((el) => ({
        el,
        p: Number(el.dataset.p ?? 0),
        m: Number(el.dataset.m ?? 0),
        g: Number(el.dataset.g ?? 0),
        middle: 'rail' in el.dataset ? el.offsetTop + el.offsetHeight / 2 : null,
    }));
    wake();
}

function wake() {
    if (!frame) {
        lastTime = 0;
        frame = requestAnimationFrame(move);
    }
}

function move(time) {
    frame = 0;
    if (calm.matches || mood === 'still' || root.classList.contains('light')) {
        layers.forEach(({ el }) => {
            el.style.translate = '';
            el.style.rotate = '';
        });

        return;
    }

    /* The same speed on 60 Hz and 120 Hz screens. */
    if (lastTime) {
        judge(time - lastTime);
    }
    const ticks = lastTime ? Math.min(3, (time - lastTime) / 16.7) : 1;
    lastTime = time;
    const ease = (share) => 1 - Math.pow(1 - share, ticks);

    const goal = Math.max(0, window.scrollY);
    const step = (goal - scrolled) * ease(0.13);
    scrolled += step;
    pointer += (pointerGoal - pointer) * ease(0.07);
    gust += (Math.max(-6, Math.min(6, (step / ticks) * 1.6)) - gust) * ease(0.1);

    const settled = Math.abs(goal - scrolled) < 0.4 && Math.abs(pointerGoal - pointer) < 0.002 && Math.abs(gust) < 0.02;
    if (settled) {
        scrolled = goal;
        pointer = pointerGoal;
        gust = 0;
    }

    const centre = scrolled + window.innerHeight / 2;
    layers.forEach((layer) => {
        const y = layer.middle === null ? scrolled * layer.p : Math.max(-190, Math.min(190, (centre - layer.middle) * layer.p));
        layer.el.style.translate = `${(-pointer * layer.m).toFixed(2)}px ${y.toFixed(1)}px`;
        if (layer.g) {
            layer.el.style.rotate = `${(gust * layer.g).toFixed(2)}deg`;
        }
    });

    if (!settled) {
        frame = requestAnimationFrame(move);
    }
}

/**
 * A device that draws under about 30 frames a second keeps the picture and loses the movement.
 * Judged on the running average, so one slow frame does not count.
 */
let average = 16;
let judged = 0;

function judge(gap) {
    if (gap > 500 || waiting.size) {
        return;
    }
    average += (gap - average) * 0.08;
    judged++;
    if (judged > 30 && average > 32) {
        root.classList.add('light');
        wake();
    }
}

/** Also judge the first seconds, before anybody scrolls. */
function watchSpeed() {
    let last = 0;
    let frames = 0;
    const next = (time) => {
        if (last) {
            judge(time - last);
        }
        last = time;
        if (++frames < 90 && !root.classList.contains('light')) {
            requestAnimationFrame(next);
        }
    };
    setTimeout(() => requestAnimationFrame(next), 1500);
}

// Only a few distant birds at a time, confined to the open sky above the title.
function watchBirds(sky) {
    let timer;
    function schedule() {
        clearTimeout(timer);
        sky.replaceChildren();
        if (document.hidden || calm.matches || navigator.connection?.saveData) return;
        timer = setTimeout(cross, 2400 + Math.random() * 2500);
    }
    function cross() {
        if (!isNight() && !root.classList.contains('light') && root.dataset.weather !== 'rain' && window.scrollY < 100) {
            const flock = document.createElement('div');
            flock.className = 'flight';
            const count = 1 + Math.floor(Math.random() * 3);
            for (let i = 0; i < count; i++) {
                const bird = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                bird.setAttribute('width', '28');
                bird.setAttribute('height', '14');
                bird.style.translate = '0 ' + (Math.random() * 12) + 'px';
                const wings = document.createElementNS(bird.namespaceURI, 'path');
                wings.setAttribute('d', 'M0 0 Q5 -3 10 1 Q15 -3 20 0 Q14 -1 10 4 Q6 -1 0 0');
                wings.setAttribute('fill', 'currentColor');
                wings.style.animationDelay = -Math.random() + 's';
                bird.append(wings);
                flock.append(bird);
            }
            sky.append(flock);
            const y = 102 + Math.random() * 15;
            const animation = flock.animate([
                { transform: `translate(-100px, ${y}px)` },
                { transform: `translate(48vw, ${y - 15}px)` },
                { transform: `translate(105vw, ${y + 12}px)` },
            ], { duration: phone.matches ? 7800 : 13500, direction: Math.random() < .5 ? 'normal' : 'reverse' });
            animation.onfinish = () => flock.remove();
        }
        timer = setTimeout(cross, 36000 + Math.random() * 39000);
    }
    document.addEventListener('visibilitychange', schedule);
    calm.addEventListener('change', schedule);
    schedule();
}

/* ---------- Start ---------- */

const canvases = () => document.querySelectorAll('canvas[data-k]');

/** Paint when near the screen; let nothing sway off screen. */
function watch() {
    const near = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
        target.isNear = isIntersecting;
        if (isIntersecting) {
            paintSoon(target);
        }
    }), { rootMargin: '500px 0px' });
    canvases().forEach((canvas) => near.observe(canvas));

    const live = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => target.classList.toggle('off', !isIntersecting)), { rootMargin: '150px 0px' });
    document.querySelectorAll('[data-live]').forEach((el) => live.observe(el));

    /* Rise and bloom once. What is on the screen at the start is already there: leave it. */
    const seen = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting, boundingClientRect }) => {
        if (isIntersecting) {
            seen.unobserve(target);
            if (target.dataset.rv === 'bloom' || boundingClientRect.top > window.innerHeight * 0.6) {
                target.classList.add(target.dataset.rv);
            }
        }
    }));
    document.querySelectorAll('[data-rv]').forEach((el) => seen.observe(el));
}

function repaint() {
    palette = PALETTES[root.dataset.theme];
    canvases().forEach((canvas) => canvas.isNear && paintSoon(canvas));
}

/** A page left open moves on to dusk, night and dawn by itself, and its sun or moon keeps crossing the sky. */
function followClock() {
    const orb = document.querySelector('.orb');
    let crossing = JSON.parse(orb.dataset.crossing);
    const changes = JSON.parse(root.dataset.changes || '[]');
    const check = () => {
        const due = changes.filter(({ at }) => at * 1000 <= Date.now()).pop();
        if (due && due.theme !== root.dataset.theme) {
            root.dataset.theme = due.theme;
            crossing = due.crossing;
            document.querySelectorAll('[data-theme-words]').forEach((el) => (el.textContent = due.words));
            document.querySelector('meta[name="theme-color"]').content = getComputedStyle(root).getPropertyValue('--s0');
            repaint();
        }
        const [from, to] = crossing;
        orb.style.setProperty('--p', Math.max(0, Math.min(1, (Date.now() / 1000 - from) / (to - from))).toFixed(3));
    };
    if (changes.length) {
        setInterval(check, 60000);
        document.addEventListener('visibilitychange', check);
    }
}

furnish();
if (isFull) watchBirds(document.querySelector('[data-birds]'));
watch();
measure();
followClock();
if (!calm.matches && mood !== 'still') {
    watchSpeed();
}

let paintedWidth = root.offsetWidth;
let resizing = 0;
new ResizeObserver(() => {
    clearTimeout(resizing);
    resizing = setTimeout(() => {
        measure();
        if (root.offsetWidth !== paintedWidth) {
            paintedWidth = root.offsetWidth;
            repaint();
        }
    }, 80);
}).observe(root);

const onScroll = () => {
    root.classList.toggle('scrolled', window.scrollY > 16);
    wake();
};
window.addEventListener('scroll', onScroll, { passive: true });
onScroll();
calm.addEventListener('change', wake);
document.addEventListener('visibilitychange', () => root.classList.toggle('asleep', document.hidden));
window.addEventListener('pointermove', (event) => {
    if (event.pointerType === 'mouse' && !phone.matches) {
        pointerGoal = event.clientX / window.innerWidth - 0.5;
        wake();
    }
}, { passive: true });
