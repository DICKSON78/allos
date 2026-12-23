import {
    AmbientLight,
    BoxGeometry,
    BufferAttribute,
    BufferGeometry,
    Color,
    DirectionalLight,
    DynamicDrawUsage,
    Fog,
    HemisphereLight,
    InstancedMesh,
    MeshStandardMaterial,
    Object3D,
    PCFSoftShadowMap,
    PerspectiveCamera,
    Points,
    PointsMaterial,
    Scene,
    Vector3,
    WebGLRenderer,
} from 'three';
import { random, scatter, shapes, views } from './shapes';
import type { Block, ShapeName } from './shapes';

/** The colour in which far blocks disappear: the pale blue of the page behind them. */
const AIR = '#e6f3fd';
const palette = ['#1c2568', '#3443b0', '#109fe3', '#8ed2f6', '#ffffff'].map((c) => new Color(c));

/** Where a shape stands on the page: x and y from the middle, as a share of the width and height. */
export type Place = { shape: ShapeName; x: number; y: number };
export type Engine = { go: (progress: number) => void; point: (x: number, y: number) => void;
    /** A wave runs through the blocks from under the finger or the mouse. */
    hit: () => void;
    /** 0 while the scene fills the screen, 1 when it has gone: the blocks fly apart. */
    leave: (away: number) => void; play: (on: boolean) => void; dispose: () => void };

const blank = (): Block => ({ x: 0, y: 0, z: 0, sx: 0, sy: 0, sz: 0, rx: 0, ry: 0, rz: 0, color: 0 });
const mix = (a: number, b: number, k: number) => a + (b - a) * k;
const smooth = (k: number) => {
    const x = Math.min(1, Math.max(0, k));

    return x * x * (3 - 2 * x);
};

/** The one graphics engine that all the scenes of a phone share. Each scene keeps a plain copy of its picture. */
const shared = { renderer: null as WebGLRenderer | null, users: 0, ratio: 1, size: '' };

const borrow = () => {
    if (!shared.renderer) {
        shared.renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
        shared.ratio = Math.min(window.devicePixelRatio, 1.75);
        shared.size = '';
    }

    shared.users++;

    return shared.renderer;
};

const giveBack = () => {
    if (--shared.users === 0) {
        shared.renderer!.dispose();
        shared.renderer!.forceContextLoss();
        shared.renderer = null;
    }
};

/** Draws a crowd of blocks that rebuilds itself from one shape into the next. */
export function createEngine(canvas: HTMLCanvasElement, places: { wide: Place[]; narrow: Place[] }, still: boolean, onReady: () => void): Engine {
    const small = window.innerWidth < 1024;
    const count = small ? 1300 : 2600;
    const copy = small ? canvas.getContext('2d') : null;
    const renderer = small ? borrow() : new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
    let ratio = small ? shared.ratio : Math.min(window.devicePixelRatio, 1.75);
    small || renderer.setPixelRatio(ratio);
    renderer.setClearColor(AIR, 0);
    renderer.shadowMap.enabled = !small;
    renderer.shadowMap.type = PCFSoftShadowMap;

    const scene = new Scene();
    const fog = new Fog(AIR, 10, 26);
    scene.fog = fog;
    const camera = new PerspectiveCamera(38, 1, 0.1, 80);
    const sun = new DirectionalLight('#ffffff', 2.4);
    sun.position.set(-5, 9, 7);
    sun.castShadow = !small;
    sun.shadow.mapSize.set(1024, 1024);
    Object.assign(sun.shadow.camera, { left: -8, right: 8, top: 7, bottom: -7, near: 1, far: 26 });
    sun.shadow.bias = -0.0015;
    sun.shadow.normalBias = 0.02;
    const back = new DirectionalLight('#109fe3', 2);
    back.position.set(6, 2, -8);
    scene.add(sun, back, new HemisphereLight('#ffffff', '#7fa6d8', 1.5), new AmbientLight('#ffffff', 0.3));

    const geometry = new BoxGeometry(1, 1, 1);
    const material = new MeshStandardMaterial({ roughness: 0.5, metalness: 0.08 });
    const mesh = new InstancedMesh(geometry, material, count);
    mesh.instanceMatrix.setUsage(DynamicDrawUsage);
    mesh.castShadow = mesh.receiveShadow = !small;
    mesh.frustumCulled = false;
    scene.add(mesh);

    // Dust far behind and in front, so that a moving camera shows how deep the room is.
    const specks = new Float32Array(420 * 3).map((_, i) => (random(i, 21) - 0.5) * [44, 26, 40][i % 3]);
    const dustShape = new BufferGeometry().setAttribute('position', new BufferAttribute(specks, 3));
    const dustLook = new PointsMaterial({ color: '#109fe3', size: 0.075, transparent: true, opacity: 0.45, fog: false });
    const dust = new Points(dustShape, dustLook);
    dust.frustumCulled = false;
    scene.add(dust);

    const dummy = new Object3D();
    const color = new Color();
    const a = blank();
    const b = blank();
    const from = new Vector3();
    const at = new Vector3();
    const c = blank();
    const pointer = { x: 0, y: 0, tx: 0, ty: 0, power: 0, moved: -9 };
    const ray = new Vector3();
    const origin = new Vector3();
    const away = { now: 0, goal: 0 };
    let wave = 9;
    let speed = 0;
    let width = canvas.parentElement!.clientWidth;
    let height = canvas.parentElement!.clientHeight;
    let target = 0;
    let progress = 0;
    let floor = 0;
    let further = 1;
    let opening = still ? 1 : 0;
    let time = still ? 4 : 0;
    let last = 0;
    let frame = 0;
    let slow = 0;
    let ready = false;
    let playing = false;

    const list = () => (width < 1024 ? places.narrow : places.wide);

    /**
     * On a phone a shape stands just above its words, which begin 48 pixels before the end of its picture.
     * This looks for the lowest point it reaches while it turns and moves, and how far it has to go down or up from the middle.
     */
    const measure = (tries = 3) => {
        const { shape } = places.narrow[0];
        const v = views[shape];
        const tan = 2 * Math.tan((camera.fov * Math.PI) / 360);
        const distance = Math.max(v.width / 0.9 / (tan * camera.aspect), v.height / 0.74 / tan, 8.5) * further;
        let lowest = 1;
        let highest = -1;
        camera.clearViewOffset();

        for (const turn of [-1, -0.5, 0, 0.5, 1]) {
            at.set(...v.at);
            from.set(...v.from).sub(at).setLength(distance).applyAxisAngle(camera.up, still ? 0 : v.swing * 1.7 * turn);
            camera.position.copy(at).add(from);
            camera.lookAt(at);
            camera.updateMatrixWorld();

            for (const moment of [4, 6, 8]) {
                for (let i = 0; i < count; i++) {
                    shapes[shape](i, count, moment, a);

                    // Loose dust around a shape does not count.
                    if (Math.max(a.sx, a.sy, a.sz) > 0.1) {
                        ray.set(a.x, a.y - a.sy / 2, a.z + a.sz / 2).project(camera);

                        if (Math.abs(ray.x) < 1.05) {
                            lowest = Math.min(lowest, ray.y);
                            highest = Math.max(highest, ray.y);
                        }
                    }
                }
            }
        }

        // On a short phone a tall shape steps back until its top is in the picture as well.
        const over = (highest - lowest) / 2 / Math.max(0.2, 1 - (48 + 12 + 12) / height);

        if (over > 1.01 && tries > 0) {
            further *= over;

            return measure(tries - 1);
        }

        floor = 1 - (48 + 12) / height - (1 - lowest) / 2;
    };

    const draw = () => {
        // Hidden, or not laid out yet: nothing to draw on.
        if (width < 2 || height < 2) {
            return;
        }

        const all = list();
        const p = Math.min(all.length - 1, Math.max(0, progress));
        const index = Math.min(all.length - 1, Math.floor(p));
        const now = all[index];
        const next = all[Math.min(all.length - 1, index + 1)];
        // Each shape stands still for a while before the blocks move on.
        const step = smooth((p - index - 0.22) / 0.56);
        const intro = opening < 1;

        // Last picture's camera is close enough to know where the mouse points.
        origin.copy(camera.position);
        ray.set(pointer.x, -pointer.y, 0.5).unproject(camera).sub(origin).normalize();

        for (let i = 0; i < count; i++) {
            const delay = random(i, 11) * 0.45;
            let k: number;

            if (intro) {
                scatter(i, count, time, a);
                shapes[now.shape](i, count, time, b);
                k = smooth((opening - delay) / 0.55);
            } else {
                shapes[now.shape](i, count, time, a);
                k = step === 0 ? 0 : smooth((step - delay) / 0.55);
                k > 0 && shapes[next.shape](i, count, time, b);
            }

            if (k > 0) {
                // On its way a block leaves the straight line and turns over.
                const arc = Math.sin(Math.PI * k);
                const turn = arc * (random(i, 12) - 0.5) * 5;
                dummy.position.set(mix(a.x, b.x, k) + arc * (random(i, 13) - 0.5) * 3.4, mix(a.y, b.y, k) + arc * (random(i, 14) - 0.35) * 2.8, mix(a.z, b.z, k) + arc * (random(i, 15) - 0.3) * 4);
                dummy.rotation.set(mix(a.rx, b.rx, k) + turn, mix(a.ry, b.ry, k) + turn, mix(a.rz, b.rz, k));
                dummy.scale.set(mix(a.sx, b.sx, k), mix(a.sy, b.sy, k), mix(a.sz, b.sz, k));
                color.lerpColors(palette[a.color], palette[b.color], k);
            } else {
                dummy.position.set(a.x, a.y, a.z);
                dummy.rotation.set(a.rx, a.ry, a.rz);
                dummy.scale.set(a.sx, a.sy, a.sz);
                color.copy(palette[a.color]);
            }

            if (away.now > 0.001) {
                scatter(i, count, time, c);
                const f = away.now * (0.35 + random(i, 16) * 0.65);
                dummy.position.lerp(from.set(c.x * 0.8, c.y + 5, c.z * 0.5 + 3), f);
                dummy.rotation.x += f * 4;
                dummy.rotation.z += f * 3;
            }

            // Blocks step aside for the mouse, along the line from the eye through it.
            if (pointer.power > 0.01 || wave < 2) {
                const { x, y, z } = dummy.position;
                const along = (x - origin.x) * ray.x + (y - origin.y) * ray.y + (z - origin.z) * ray.z;
                const dx = x - origin.x - ray.x * along;
                const dy = y - origin.y - ray.y * along;
                const dz = z - origin.z - ray.z * along;
                const d = Math.sqrt(dx * dx + dy * dy + dz * dz) + 0.001;
                const near = d < 1.9 ? (1 - d / 1.9) ** 2 * pointer.power * (0.6 + random(i, 17) * 1.1) : 0;
                const ring = wave < 2 ? Math.exp(-(((d - wave * 6) / 0.7) ** 2)) * (1 - wave / 2) * 1.3 : 0;
                const push = (near + ring) / d;

                if (push > 0.002) {
                    dummy.position.set(x + dx * push - ray.x * ring, y + dy * push - ray.y * ring, z + dz * push - ray.z * ring);
                    dummy.rotation.x += (near + ring) * 1.6;
                    dummy.rotation.y += (near + ring) * 1.2;
                }
            }

            dummy.updateMatrix();
            mesh.setMatrixAt(i, dummy.matrix);
            mesh.setColorAt(i, color);
        }

        mesh.instanceMatrix.needsUpdate = true;
        mesh.instanceColor!.needsUpdate = true;

        const v = views[now.shape];
        const w = views[next.shape];
        from.set(...v.from).lerp(new Vector3(...w.from), step);
        at.set(...v.at).lerp(new Vector3(...w.at), step);
        // A shape takes a fixed share of the screen: more on a phone, where the words stand below it.
        const share = width < 1024 ? 0.9 : 0.48;
        const tan = 2 * Math.tan((camera.fov * Math.PI) / 360);
        const need = Math.max(mix(v.width, w.width, step) / share / (tan * camera.aspect), mix(v.height, w.height, step) / (width < 1024 ? 0.74 : 0.8) / tan);
        const distance = Math.max(need, 8.5) * (width < 1024 ? further : 1) * (1 + 0.5 * (1 - smooth(opening))) * (1 + 0.12 * Math.sin(Math.PI * step));
        const swing = mix(v.swing, w.swing, step) * Math.sin(time * 0.42) * 1.7 + (width < 1024 ? 0 : pointer.x * 0.3) + (p - index) * 0.25 - (step > 0.5 ? 0.25 : 0) * step;
        from.sub(at).setLength(distance).applyAxisAngle(camera.up, still ? 0 : swing);
        from.y += width < 1024 ? 0 : pointer.y * 1.1;
        camera.position.copy(at).add(from);
        camera.lookAt(at);
        camera.rotateZ(Math.max(-0.09, Math.min(0.09, speed * 0.05)));
        fog.near = distance * 0.95;
        fog.far = distance + 17;
        const low = width < 1024 ? floor : mix(now.y, next.y, step);
        camera.setViewOffset(width, height, -mix(now.x, next.x, step) * width, -low * height, width, height);
        dust.rotation.y = time * 0.012 + p * 0.35;
        dust.position.y = p * 0.9 - 1;

        if (copy) {
            const size = `${width} ${height} ${shared.ratio}`;

            if (shared.size !== size) {
                shared.size = size;
                renderer.setPixelRatio(shared.ratio);
                renderer.setSize(width, height, false);
            }
        }

        renderer.render(scene, camera);

        if (copy) {
            const picture = renderer.domElement;

            if (canvas.width !== picture.width || canvas.height !== picture.height) {
                canvas.width = picture.width;
                canvas.height = picture.height;
            }

            copy.clearRect(0, 0, canvas.width, canvas.height);
            copy.drawImage(picture, 0, 0);
        }

        if (!ready) {
            ready = true;
            onReady();
        }
    };

    const loop = (stamp: number) => {
        if (!playing) {
            return;
        }

        const delta = Math.min(0.05, (stamp - last) / 1000 || 0.016);
        // A slow graphics card gets fewer pixels, not fewer pictures.
        slow = stamp - last > 26 ? slow + 1 : Math.max(0, slow - 1);

        if (slow > 40 && ratio > 0.75) {
            ratio = Math.max(0.75, ratio * 0.8);

            if (small) {
                shared.ratio = Math.min(shared.ratio, ratio);
            } else {
                renderer.setPixelRatio(ratio);
            }

            slow = 0;
        } else if (slow > 90 && sun.castShadow) {
            sun.castShadow = false;
            slow = 0;
        }

        last = stamp;
        time += delta;
        opening = Math.min(1, opening + delta / 2.6);
        const before = progress;
        progress += (target - progress) * (1 - Math.exp(-delta * 5));
        speed += ((progress - before) / delta - speed) * (1 - Math.exp(-delta * 4));
        away.now += (away.goal - away.now) * (1 - Math.exp(-delta * 6));
        wave += delta;
        pointer.power += ((time - pointer.moved < 0.35 ? 1 : 0) - pointer.power) * (1 - Math.exp(-delta * 2.6));
        pointer.x += (pointer.tx - pointer.x) * (1 - Math.exp(-delta * 3));
        pointer.y += (pointer.ty - pointer.y) * (1 - Math.exp(-delta * 3));
        draw();
        frame = requestAnimationFrame(loop);
    };

    const resize = new ResizeObserver(() => {
        const box = canvas.parentElement!;
        width = box.clientWidth;
        height = box.clientHeight;

        if (width < 2 || height < 2) {
            return;
        }

        small || renderer.setSize(width, height, false);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
        further = 1;
        width < 1024 && measure();
        (still || !playing) && draw();
    });
    resize.observe(canvas.parentElement!);

    return {
        go(value) {
            target = value;

            if (still) {
                progress = Math.round(value);
                draw();
            }
        },
        point(x, y) {
            pointer.tx = x;
            pointer.ty = y;
            pointer.moved = time;
        },
        hit() {
            wave = 0;
        },
        leave(value) {
            away.goal = value;
        },
        play(on) {
            if (still || on === playing) {
                return;
            }

            playing = on;
            last = performance.now();
            cancelAnimationFrame(frame);
            on && (frame = requestAnimationFrame(loop));
        },
        dispose() {
            playing = false;
            cancelAnimationFrame(frame);
            resize.disconnect();
            mesh.dispose();
            geometry.dispose();
            material.dispose();
            dustShape.dispose();
            dustLook.dispose();
            sun.shadow.map?.dispose();

            if (small) {
                giveBack();
            } else {
                renderer.dispose();
                renderer.forceContextLoss();
            }
        },
    };
}
