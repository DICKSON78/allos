/** One block of a shape: where it is, how big, how it is turned, and its colour. */
export type Block = { x: number; y: number; z: number; sx: number; sy: number; sz: number; rx: number; ry: number; rz: number; color: number };

/** Places block i of n, at a time in seconds. */
type Shape = (i: number, n: number, time: number, out: Block) => void;
export type ShapeName = 'loop' | 'screen' | 'data' | 'shield' | 'servers' | 'mountain' | 'layers' | 'stairs';

/** Colours by number: see palette in engine.ts. */
const NAVY = 0;
const BRAND = 1;
const CYAN = 2;
const SKY = 3;
const WHITE = 4;

/** The same random number for the same block, always. */
export const random = (i: number, salt = 0) => {
    const s = Math.sin(i * 127.1 + salt * 311.7) * 43758.5453;

    return s - Math.floor(s);
};

const set = (o: Block, x: number, y: number, z: number, sx: number, sy: number, sz: number, color: number, rx = 0, ry = 0, rz = 0) => {
    o.x = x;
    o.y = y;
    o.z = z;
    o.sx = sx;
    o.sy = sy;
    o.sz = sz;
    o.color = color;
    o.rx = rx;
    o.ry = ry;
    o.rz = rz;
};

const hide = (o: Block) => set(o, 0, 0, 0, 0, 0, 0, NAVY);
const bump = (x: number, z: number, cx: number, cz: number, wx: number, wz: number) => Math.exp(-(((x - cx) / wx) ** 2) - ((z - cz) / wz) ** 2);

/** The sign of Allos as a road of blocks that keeps moving. */
const loop: Shape = (i, n, time, o) => {
    const lanes = 8;
    const lane = i % lanes;
    const a = ((Math.floor(i / lanes) + random(i) * 0.5) / Math.ceil(n / lanes) + time * (0.03 + lane * 0.003)) * Math.PI * 2;
    const dx = 4.5 * Math.cos(a);
    const dy = 4.2 * Math.cos(2 * a);
    const length = Math.hypot(dx, dy);
    const side = (lane - (lanes - 1) / 2) * 0.155;
    const lift = random(i, 3) > 0.9 ? 0.45 + 0.35 * Math.sin(time * 1.6 + i) : 0;
    const size = 0.1 + random(i, 1) * 0.05;
    const tone = random(i, 2);
    set(
        o,
        4.5 * Math.sin(a) - (dy / length) * side,
        2.1 * Math.sin(2 * a) + (dx / length) * side,
        1.1 * Math.cos(a) + lift,
        size * (1.2 + random(i, 4) * 2),
        size,
        size * (1 + random(i, 5) * 1.6),
        lane < 4 ? (tone > 0.9 ? WHITE : tone > 0.3 ? CYAN : SKY) : tone > 0.93 ? WHITE : tone > 0.25 ? BRAND : CYAN,
        0,
        0,
        Math.atan2(dy, dx),
    );
};

/** A dashboard, seen as a relief. */
const screen: Shape = (i, n, time, o) => {
    const cols = Math.floor(Math.sqrt(n * 1.6));
    const rows = Math.floor(n / cols);
    const col = i % cols;
    const row = Math.floor(i / cols);

    if (row >= rows) {
        return hide(o);
    }

    const u = (col + 0.5) / cols;
    const v = 1 - (row + 0.5) / rows;
    const cell = 8.4 / cols;
    let depth = 0.12;
    let color = WHITE;

    if (v > 0.9) {
        depth = 0.3;
        color = u < 0.1 ? CYAN : BRAND;
    } else if (u < 0.17) {
        depth = 0.22;
        color = Math.floor(v * 14) % 2 && u > 0.03 && u < 0.13 ? SKY : BRAND;
    } else if (u > 0.22 && u < 0.56 && v > 0.42 && v < 0.84) {
        const bar = Math.floor((u - 0.22) / 0.0425);
        const top = 0.45 + 0.34 * (0.45 + 0.4 * Math.sin(bar * 1.3 + time * 0.8) ** 2 + bar * 0.02);

        if (v < top && ((u - 0.22) / 0.0425) % 1 < 0.72) {
            depth = 0.75;
            color = bar % 2 ? BRAND : CYAN;
        }
    } else if (u > 0.6 && u < 0.96 && v > 0.42 && v < 0.84) {
        const x = (u - 0.78) * 1.6;
        const y = v - 0.63;
        const r = Math.hypot(x, y);

        if (r > 0.115 && r < 0.2) {
            const share = (Math.atan2(y, x) / Math.PI + 1) / 2;
            depth = 0.75;
            color = share < 0.45 ? BRAND : share < 0.8 ? CYAN : SKY;
        }
    } else if (u > 0.22 && u < 0.96 && v < 0.36 && v > 0.06 && Math.floor(v * 20) % 2) {
        depth = 0.4;
        color = u < 0.27 ? CYAN : u < 0.7 - random(Math.floor(v * 20)) * 0.25 ? SKY : u > 0.86 ? BRAND : WHITE;
    }

    depth += 0.16 * Math.sin(col * 0.25 + row * 0.2 + time * 2);
    set(o, (u - 0.5) * 8.4, (v - 0.5) * cell * rows, depth / 2, cell * 0.88, cell * 0.88, Math.max(0.04, depth), color);
};

/** Columns that rise and fall, like figures through a year. */
const data: Shape = (i, n, time, o) => {
    const cols = Math.floor(Math.sqrt(n));
    const col = i % cols;
    const row = Math.floor(i / cols);

    if (row >= cols) {
        return hide(o);
    }

    const x = (col / cols - 0.5) * 9;
    const z = (row / cols - 0.5) * 9;
    const wave = 0.5 + 0.25 * Math.sin(x * 0.9 + time * 1.5) + 0.25 * Math.cos(z * 1.1 - time * 1.1 + x * 0.3);
    const h = 0.08 + 2.9 * wave ** 2.4 * (0.55 + 0.45 * random(i)) * Math.max(0, 1 - Math.hypot(x, z) / 6.4);
    set(o, x, h / 2 - 1.2, z, (9 / cols) * 0.72, h, (9 / cols) * 0.72, h > 1.5 ? WHITE : h > 0.9 ? SKY : h > 0.4 ? CYAN : BRAND);
};

const cells: Record<number, [number, number][]> = {};

const near = (x: number, y: number, ax: number, ay: number, bx: number, by: number) => {
    const t = Math.min(1, Math.max(0, ((x - ax) * (bx - ax) + (y - ay) * (by - ay)) / ((bx - ax) ** 2 + (by - ay) ** 2)));

    return Math.hypot(x - ax - t * (bx - ax), y - ay - t * (by - ay));
};

const halfWidth = (y: number) => (y > 0.4 ? 2.25 : 2.25 * Math.sqrt(Math.max(0, 1 - ((0.4 - y) / 3.2) ** 2)));

/** A shield with the check sign standing out of it. */
const shield: Shape = (i, n, time, o) => {
    const size = Math.sqrt(19.6 / n);
    cells[n] ??= (() => {
        const list: [number, number][] = [];

        for (let y = -2.8; y < 2.7; y += size) {
            for (let x = -2.3; x < 2.3; x += size) {
                if (Math.abs(x) < halfWidth(y) && y < 2.15 + 0.4 * (1 - Math.abs(x) / 2.25)) {
                    list.push([x, y]);
                }
            }
        }

        return list;
    })();
    const cell = cells[n][i];

    if (!cell) {
        // What is left over circles around it, and does not get in.
        const a = random(i) * Math.PI * 2 + time * 0.25;
        const r = 3.6 + random(i, 1) * 0.9;

        return set(o, Math.cos(a) * r, (random(i, 2) - 0.5) * 3.5, Math.sin(a) * r, 0.1, 0.1, 0.1, CYAN, a, a, 0);
    }

    const [x, y] = cell;
    const edge = Math.abs(x) > halfWidth(y) - 0.32 || Math.abs(x) > halfWidth(y - 0.34) || y > 1.82 + 0.4 * (1 - Math.abs(x) / 2.25);
    const check = Math.min(near(x, y, -0.95, 0.05, -0.25, -0.7), near(x, y, -0.25, -0.7, 1.05, 0.85)) < 0.24;
    const depth = (check ? 1 : edge ? 0.75 : 0.35) + 0.14 * Math.sin(time * 2 + y * 2);
    set(o, x, y, -0.13 * x * x + depth / 2, size * 0.88, size * 0.88, depth, check ? WHITE : edge ? CYAN : BRAND);
};

/** Racks with lights that blink, and packets that travel between them. */
const servers: Shape = (i, n, time, o) => {
    const inRacks = Math.floor(n * 0.76);
    const racks = 15;

    if (i < inRacks) {
        const each = Math.floor(inRacks / racks);
        const rack = Math.floor(i / each);

        if (rack >= racks) {
            return hide(o);
        }

        const unit = i % each;
        const wide = 5;
        const levels = Math.ceil(each / wide);
        const level = Math.floor(unit / wide);
        const slot = unit % wide;
        const light = slot === wide - 1;
        const tall = 3.1 / levels;

        return set(
            o,
            ((rack % 5) - 2) * 1.75 + (slot - 2) * 0.215,
            level * tall - 1.7,
            (Math.floor(rack / 5) - 1) * 2.3 + (light ? 0.06 : 0),
            0.19,
            tall * 0.72,
            0.95,
            light ? (Math.sin(time * (1.5 + random(i) * 4) + i) > 0.1 ? CYAN : WHITE) : (level + rack) % 7 === 0 ? SKY : BRAND,
        );
    }

    const along = random(i) > 0.5;
    const line = Math.floor(random(i, 1) * 4);
    const way = ((random(i, 2) + time * (0.03 + random(i, 3) * 0.06)) % 1) * 11 - 5.5;
    const across = along ? (line - 1.5) * 2.3 + (random(i, 4) - 0.5) * 0.3 : (line - 1.5) * 1.75 + (random(i, 4) - 0.5) * 0.25;
    set(o, along ? way : across, -1.85, along ? across : way, along ? 0.3 : 0.07, 0.05, along ? 0.07 : 0.3, random(i, 5) > 0.7 ? WHITE : CYAN);
};

/** Kilimanjaro: the flat, white top of Kibo, and the sharp Mawenzi beside it. */
const mountain: Shape = (i, n, time, o) => {
    const clouds = Math.floor(n * 0.05);

    if (i < clouds) {
        const bank = i % 5;
        const x = ((random(bank, 9) * 11 + time * 0.45) % 11) - 4;

        return set(o, x + (random(i, 1) - 0.5) * 1.8, 0.35 + bank * 0.12 + random(i, 2) * 0.12, 2.6 + (random(i, 3) - 0.5) * 0.9 + bank * 0.15, 0.32, 0.07, 0.2, WHITE);
    }

    const m = n - clouds;
    const cols = Math.floor(Math.sqrt(m * 1.75));
    const rows = Math.floor(m / cols);
    const col = (i - clouds) % cols;
    const row = Math.floor((i - clouds) / cols);

    if (row >= rows) {
        return hide(o);
    }

    const x = (col / (cols - 1) - 0.5) * 14;
    const z = (row / (rows - 1) - 0.5) * 8;
    const rough = random(i, 6) * 0.16;
    const kibo = Math.min(3.05 + rough, 4 * bump(x, z, -0.5, 0, 2.5, 2.1));
    const mawenzi = 1.35 * bump(x, z, 3.3, 0.2, 0.75, 0.9) * (0.75 + 0.5 * random(col, 4));
    const h = 0.12 + rough + 0.95 * bump(x, z, 0.4, 0, 5, 3) + Math.max(0, kibo) * 0.95 + mawenzi;
    // Glaciers reach down in tongues.
    const snow = 3.05 - 0.45 * Math.sin(x * 3.7 + z * 2.3) ** 2;
    set(o, x, h / 2 - 1.8, z, (14 / cols) * 0.94, h, (8 / rows) * 0.94, h > snow ? WHITE : h > 2.2 ? SKY : h > 1.15 ? CYAN : h > 0.5 ? BRAND : NAVY);
};

/** The parts of a system, lifted off each other. */
const layers: Shape = (i, n, time, o) => {
    const floors = 6;
    const each = Math.floor(n / floors);
    const side = Math.floor(Math.sqrt(each));
    const floor = Math.floor(i / each);
    const k = i % each;

    if (floor >= floors || k >= side * side) {
        return hide(o);
    }

    const col = k % side;
    const row = Math.floor(k / side);
    const cell = 5 / side;
    const edge = col === 0 || row === 0 || col === side - 1 || row === side - 1;
    const block = random(Math.floor(col / 3) + Math.floor(row / 3) * 13, floor);
    const h = edge ? 0.12 : 0.08 + (block > 0.55 ? block * 0.38 : 0);
    const tone = [BRAND, CYAN, BRAND, SKY, BRAND, CYAN][floor];
    set(o, (col / (side - 1) - 0.5) * 5, (floor - 2.5) * 1.02 + h / 2 + 0.2 * Math.sin(time * 1.1 + floor * 0.9), (row / (side - 1) - 0.5) * 5, cell * 0.86, h, cell * 0.86, edge ? tone : block > 0.8 ? WHITE : block > 0.55 ? (tone === CYAN ? BRAND : CYAN) : tone);
};

/** Steps that wind upwards. */
const stairs: Shape = (i, n, time, o) => {
    // A phone has fewer blocks, so its steps are narrower and just as close.
    const wide = n < 2000 ? 8 : 14;
    const deep = 3;
    const steps = Math.floor(n / (wide * deep));
    const step = Math.floor(i / (wide * deep));

    if (step >= steps) {
        return hide(o);
    }

    const k = i % (wide * deep);
    const a = (step / steps) * Math.PI * 4.4 + time * 0.28;
    const r = 0.9 + ((k % wide) / wide) * 2.1;
    const b = a + (Math.floor(k / wide) - 1) * 0.075;
    const end = k % wide === wide - 1;
    set(o, Math.cos(b) * r, (step / steps - 0.5) * 6, Math.sin(b) * r, 1.96 / wide, end ? 0.3 : 0.09, 0.21, end ? WHITE : step % 6 === 0 ? SKY : step % 2 ? CYAN : BRAND, 0, -b, 0);
};

/** Where the blocks come from when a page opens. */
export const scatter: Shape = (i, _n, _time, o) => {
    const a = random(i, 7) * Math.PI * 2;
    const r = 5 + random(i, 8) * 14;
    const size = 0.05 + random(i, 1) * 0.14;
    set(o, Math.cos(a) * r, Math.sin(a) * r * 0.7, (random(i, 9) - 0.6) * 24, size, size, size, Math.floor(random(i, 2) * 5), a, r, 0);
};

export const shapes: Record<ShapeName, Shape> = { loop, screen, data, shield, servers, mountain, layers, stairs };

/** The camera for each shape, how far it swings, and how wide the shape is. */
export const views: Record<ShapeName, { from: [number, number, number]; at: [number, number, number]; swing: number; width: number; height: number }> = {
    loop: { from: [-2.4, 1, 10.5], at: [0, 0, 0], swing: 0.2, width: 11.4, height: 5.6 },
    screen: { from: [-4.6, 1.8, 9.2], at: [0, 0, 0], swing: 0.16, width: 9.2, height: 6.4 },
    data: { from: [5.4, 5.6, 8.4], at: [0, -0.7, 0], swing: 0.3, width: 11.5, height: 7.4 },
    shield: { from: [3.4, 0.7, 9], at: [0, -0.1, 0], swing: 0.24, width: 7.4, height: 6.6 },
    servers: { from: [-6.4, 4, 9], at: [0, -0.4, 0], swing: 0.24, width: 11.5, height: 7 },
    mountain: { from: [1.6, 1.7, 12], at: [0, -0.2, 0], swing: 0.07, width: 13.5, height: 5.4 },
    layers: { from: [6, 4.2, 8.6], at: [0, 0, 0], swing: 0.3, width: 8.4, height: 8.8 },
    stairs: { from: [2, 3, 10.5], at: [0, 0, 0], swing: 0.1, width: 7.4, height: 8.4 },
};
