/*
 * Sygma Solar Suite – full-house view for the 3D roof designer.
 *
 * Adds to the building: doors, windows and floor bands, the wall-mounted equipment (DCDB, inverter,
 * ACDB, net meter, main board), the cable routes, three earthing pits with their strips, a lightning
 * arrester with its down conductor, the EB pole with the service wire, clickable material cards and
 * the routes the power-flow animation runs along.
 *
 * Plan coordinates: x = east, y = north (metres). three.js: x = east, y = up, z = -north.
 */
import * as THREE from 'three';

const v3 = (x, y, h) => new THREE.Vector3(x, h, -y);

/* ---------- procedural textures (drawn once on a canvas, no image files) ---------- */
const TEX = {};
function canvasTex(key, size, draw, repeat) {
    if (TEX[key]) return TEX[key];
    const c = document.createElement('canvas'); c.width = c.height = size;
    draw(c.getContext('2d'), size);
    const t = new THREE.CanvasTexture(c);
    t.wrapS = t.wrapT = THREE.RepeatWrapping; t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 8;
    if (repeat) t.repeat.set(repeat, repeat);
    return (TEX[key] = t);
}
function speckle(x, n, size, cols, rMin, rMax) {
    for (let i = 0; i < n; i++) {
        x.fillStyle = cols[(Math.random() * cols.length) | 0];
        const r = rMin + Math.random() * (rMax - rMin);
        x.fillRect(Math.random() * size, Math.random() * size, r, r);
    }
}
/** Lawn: base green with thousands of short blades in lighter and darker greens. */
export function grassTexture() {
    return canvasTex('grass', 512, (x, n) => {
        x.fillStyle = '#5f8a3a'; x.fillRect(0, 0, n, n);
        for (let i = 0; i < 60; i++) { // soft patches
            x.fillStyle = Math.random() < 0.5 ? 'rgba(80,120,45,0.18)' : 'rgba(120,150,60,0.16)';
            const cx = Math.random() * n, cy = Math.random() * n, r = 20 + Math.random() * 60;
            for (const ox of [-n, 0, n]) for (const oy of [-n, 0, n]) { x.beginPath(); x.arc(cx + ox, cy + oy, r, 0, 7); x.fill(); } // wraps: tiles seamlessly
        }
        const cols = ['#4f7a2e', '#6e9b42', '#83ad4f', '#3f6a25', '#76a046', '#93b85a'];
        x.lineWidth = 1.2;
        for (let i = 0; i < 9000; i++) {
            const px = Math.random() * n, py = Math.random() * n, h = 3 + Math.random() * 6, lean = (Math.random() - 0.5) * 3;
            x.strokeStyle = cols[(Math.random() * cols.length) | 0];
            x.beginPath(); x.moveTo(px, py); x.lineTo(px + lean, py - h); x.stroke();
        }
    });
}
/** Painted cement plaster: light warm paint with fine grain. */
export function plasterTexture() {
    return canvasTex('plaster', 256, (x, n) => {
        x.fillStyle = '#f4e6c8'; x.fillRect(0, 0, n, n);
        speckle(x, 5000, n, ['rgba(0,0,0,0.03)', 'rgba(255,255,255,0.08)', 'rgba(150,110,60,0.04)'], 1, 2.5);
    });
}
/** Roof terrace: concrete / weathering-tile grey with grain. */
export function concreteTexture() {
    return canvasTex('concrete', 256, (x, n) => {
        x.fillStyle = '#c9c4ba'; x.fillRect(0, 0, n, n);
        speckle(x, 6000, n, ['rgba(0,0,0,0.06)', 'rgba(255,255,255,0.08)', 'rgba(90,80,60,0.05)'], 1, 3);
    });
}
/** Paving stones for the apron around the house and the front path. */
export function paverTexture() {
    return canvasTex('paver', 256, (x, n) => {
        x.fillStyle = '#b9b2a6'; x.fillRect(0, 0, n, n);
        const t = n / 4;
        for (let i = 0; i < 4; i++) for (let j = 0; j < 4; j++) {
            const v = 175 + ((Math.random() * 22) | 0);
            x.fillStyle = `rgb(${v},${v - 6},${v - 16})`; x.fillRect(i * t + 2, j * t + 2, t - 4, t - 4);
        }
        speckle(x, 2500, n, ['rgba(0,0,0,0.06)', 'rgba(255,255,255,0.06)'], 1, 2);
    });
}
/** Exposed brick for the gate pillars and compound wall base. */
export function brickTexture() {
    return canvasTex('brick', 256, (x, n) => {
        x.fillStyle = '#d9cbb4'; x.fillRect(0, 0, n, n);                       // mortar
        const bh = n / 8, bw = n / 4;
        for (let r = 0; r < 8; r++) for (let c = -1; c < 5; c++) {
            const v = (Math.random() * 30) | 0;
            x.fillStyle = `rgb(${168 + v},${82 + (v >> 1)},${52 + (v >> 2)})`;
            x.fillRect(c * bw + (r % 2 ? bw / 2 : 0) + 2, r * bh + 2, bw - 4, bh - 4);
        }
        speckle(x, 1500, n, ['rgba(0,0,0,0.08)', 'rgba(255,255,255,0.05)'], 1, 2);
    });
}
/** Sky: deep blue at the top fading to a hazy horizon. */
export function skyTexture() {
    const c = document.createElement('canvas'); c.width = 4; c.height = 256;
    const x = c.getContext('2d'), g = x.createLinearGradient(0, 0, 0, 256);
    g.addColorStop(0, '#5b9be0'); g.addColorStop(0.55, '#a9cdf0'); g.addColorStop(1, '#e8f1f8');
    x.fillStyle = g; x.fillRect(0, 0, 4, 256);
    const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}

const M = {
    accent: new THREE.MeshStandardMaterial({ color: 0xc8643b, roughness: 0.85 }),      // terracotta feature wall
    accentDark: new THREE.MeshStandardMaterial({ color: 0xa94f2c, roughness: 0.85 }),
    rail: new THREE.MeshStandardMaterial({ color: 0x1f2937, roughness: 0.45, metalness: 0.5 }), // balcony railing
    slab: new THREE.MeshStandardMaterial({ color: 0xf6efe2, roughness: 0.9 }),
    cwall: new THREE.MeshStandardMaterial({ color: 0xf1e7d3, roughness: 0.92 }),      // compound wall
    gate: new THREE.MeshStandardMaterial({ color: 0x374151, roughness: 0.4, metalness: 0.6 }),
    lamp: new THREE.MeshStandardMaterial({ color: 0xfff7d6, roughness: 0.3, emissive: 0xfff1b8, emissiveIntensity: 0.35 }),
    palmTrunk: new THREE.MeshStandardMaterial({ color: 0x8a7355, roughness: 1 }),
    frond: new THREE.MeshStandardMaterial({ color: 0x2f7d32, roughness: 0.9, side: THREE.DoubleSide }),
    nut: new THREE.MeshStandardMaterial({ color: 0x6b8e23, roughness: 0.8 }),
    wood: new THREE.MeshStandardMaterial({ color: 0x7a4a2a, roughness: 0.6 }),
    frame: new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.6 }),
    chajja: new THREE.MeshStandardMaterial({ color: 0xe3dccb, roughness: 0.9 }),
    step: new THREE.MeshStandardMaterial({ color: 0x9ca3af, roughness: 0.9 }),
    bush: new THREE.MeshStandardMaterial({ color: 0x3d7a33, roughness: 1 }),
    bush2: new THREE.MeshStandardMaterial({ color: 0x4f8f3c, roughness: 1 }),
    flower: new THREE.MeshStandardMaterial({ color: 0xe11d48, roughness: 0.8 }),
    flower2: new THREE.MeshStandardMaterial({ color: 0xf59e0b, roughness: 0.8 }),
    pot: new THREE.MeshStandardMaterial({ color: 0xb4532a, roughness: 0.9 }),
    box: new THREE.MeshStandardMaterial({ color: 0xe5e7eb, roughness: 0.5, metalness: 0.1 }),
    inverter: new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.4, metalness: 0.15 }),
    screen: new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.3, emissive: 0x0ea5e9, emissiveIntensity: 0.25 }),
    meter: new THREE.MeshStandardMaterial({ color: 0xfefce8, roughness: 0.5 }),
    door: new THREE.MeshStandardMaterial({ color: 0x6b3a1e, roughness: 0.55 }),
    glass: new THREE.MeshStandardMaterial({ color: 0x3b5470, roughness: 0.08, metalness: 0.6, envMapIntensity: 1 }),
    sill: new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.8 }),
    band: new THREE.MeshStandardMaterial({ color: 0xcfc6b4, roughness: 0.9 }),
    dc: new THREE.MeshStandardMaterial({ color: 0xf97316, roughness: 0.6 }),        // DC conduit
    ac: new THREE.MeshStandardMaterial({ color: 0x1f2937, roughness: 0.6 }),        // AC cable
    earth: new THREE.MeshStandardMaterial({ color: 0x16a34a, roughness: 0.6 }),     // earthing strip
    la: new THREE.MeshStandardMaterial({ color: 0x9ca3af, roughness: 0.3, metalness: 0.8 }),
    laDown: new THREE.MeshStandardMaterial({ color: 0xb45309, roughness: 0.4, metalness: 0.6 }), // copper down conductor
    pit: new THREE.MeshStandardMaterial({ color: 0x9ca3af, roughness: 0.95 }),
    pitLid: new THREE.MeshStandardMaterial({ color: 0x4b5563, roughness: 0.8 }),
    pole: new THREE.MeshStandardMaterial({ color: 0x6b7280, roughness: 0.9 }),
    wire: new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.6 }),
    zone: new THREE.MeshBasicMaterial({ color: 0x38bdf8, transparent: true, opacity: 0.1, depthWrite: false, side: THREE.DoubleSide }),
};

function polyline(points) {
    const path = new THREE.CurvePath();
    for (let i = 0; i < points.length - 1; i++) if (points[i].distanceTo(points[i + 1]) > 1e-4) path.add(new THREE.LineCurve3(points[i], points[i + 1]));
    return path;
}
function tube(points, mat, r = 0.03) {
    const path = polyline(points);
    const segs = Math.max(8, Math.round(path.getLength() * 6));
    const m = new THREE.Mesh(new THREE.TubeGeometry(path, segs, r, 8, false), mat);
    m.castShadow = true;
    return { mesh: m, path, length: path.getLength() };
}
function label(text, sub) {
    const c = document.createElement('canvas'); c.width = 512; c.height = sub ? 150 : 100;
    const x = c.getContext('2d');
    x.fillStyle = 'rgba(15,23,42,.82)'; x.beginPath(); x.roundRect(4, 4, 504, c.height - 8, 22); x.fill();
    x.fillStyle = '#fff'; x.font = 'bold 48px sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(text, 256, sub ? 52 : c.height / 2);
    if (sub) { x.fillStyle = '#fcd34d'; x.font = '36px sans-serif'; x.fillText(sub, 256, 108); }
    const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(c), transparent: true }));
    s.scale.set(1.9, (1.9 * c.height) / 512, 1); s.renderOrder = 10;
    s.userData.label = true;
    return s;
}

/** Which wall carries the equipment: the back wall (facing away from the panels), at least 3.5 m long. */
export function pickWall(pts, panelAz, want) {
    const n = pts.length;
    if (Number.isInteger(want) && want >= 0 && want < n) return want;
    const back = (panelAz + 180) % 360;
    let best = 0, bs = Infinity;
    for (let i = 0; i < n; i++) {
        const q = pts[i], r = pts[(i + 1) % n], dx = r[0] - q[0], dy = r[1] - q[1], L = Math.hypot(dx, dy);
        if (L < 0.5) continue;
        const az = (Math.atan2(dy / L, -dx / L) * 180 / Math.PI + 360) % 360;   // outward normal (dy, -dx)
        const diff = Math.abs(((az - back + 540) % 360) - 180);
        const score = diff + (L < 3.5 ? 200 : 0);
        if (score < bs) { bs = score; best = i; }
    }
    return best;
}

/**
 * @param o {pts (counter-clockwise), H, parapet, panels: [{c:[x,y]}], front, obs, az, wall, plain}
 * @returns {group, pick: Mesh[], flows: {name: {path, length}}, wall, lengths, labels: Sprite[], zone}
 */
export function buildHouse(o) {
    const g = new THREE.Group();
    const pts = o.pts, n = pts.length, H = o.H, par = o.parapet || 0;
    const pick = [], flows = {}, labels = [], lengths = {};
    const wall = pickWall(pts, o.az, o.wall);
    const A = pts[wall], B = pts[(wall + 1) % n];
    const L = Math.hypot(B[0] - A[0], B[1] - A[1]), u = [(B[0] - A[0]) / L, (B[1] - A[1]) / L], out = [u[1], -u[0]];
    const P = (s, off, h) => v3(A[0] + u[0] * s + out[0] * off, A[1] + u[1] * s + out[1] * off, h);
    const rotY = Math.atan2(B[1] - A[1], B[0] - A[0]);
    const add = (m) => { g.add(m); return m; };
    const item = (key, mesh, card) => { mesh.userData.card = key; mesh.traverse((c) => { c.userData.card = key; }); pick.push(mesh); return mesh; };

    // --- doors, windows, floor bands on every wall
    const floors = Math.max(1, Math.round(H / 3.1)), fh = H / floors;
    const front = pickWall(pts, (o.az + 180) % 360, null);       // wall facing the panels' side: main door
    const PLINTH = 0.45;
    let doorAt = null;
    for (let i = 0; i < n; i++) {
        const q = pts[i], r = pts[(i + 1) % n], dx = r[0] - q[0], dy = r[1] - q[1], len = Math.hypot(dx, dy);
        if (len < 1.2) continue;
        const e = [dx / len, dy / len], ot = [e[1], -e[0]], ry = Math.atan2(dy, dx);
        const at = (s, off, h) => v3(q[0] + e[0] * s + ot[0] * off, q[1] + e[1] * s + ot[1] * off, h);
        for (let f = 1; f < floors; f++) {
            const band = new THREE.Mesh(new THREE.BoxGeometry(len + 0.06, 0.14, 0.06), M.band);
            band.position.copy(at(len / 2, 0.03, f * fh)); band.rotation.y = ry; add(band);
        }
        const busyFrom = i === wall ? Math.max(0, L / 2 - 3) : -1, busyTo = i === wall ? Math.min(L, L / 2 + 3) : -1;
        for (let f = 0; f < floors; f++) {
            const count = Math.floor((len - 0.8) / 3.2);
            for (let k = 0; k < count; k++) {
                const s = (len / count) * (k + 0.5);
                if (s > busyFrom - 0.8 && s < busyTo + 0.8) continue;
                if (f === 0 && i === front && k === Math.floor(count / 2)) {
                    const df = new THREE.Mesh(new THREE.BoxGeometry(1.25, 2.3, 0.07), M.frame);
                    df.position.copy(at(s, 0.035, PLINTH + 1.15)); df.rotation.y = ry; add(df);
                    const d = new THREE.Mesh(new THREE.BoxGeometry(1.0, 2.1, 0.06), M.door);
                    d.position.copy(at(s, 0.06, PLINTH + 1.05)); d.rotation.y = ry; d.castShadow = true; add(d);
                    const knob = new THREE.Mesh(new THREE.SphereGeometry(0.035, 10, 8), M.la);
                    knob.position.copy(at(s + 0.38, 0.11, PLINTH + 1.0)); add(knob);
                    const sun = new THREE.Mesh(new THREE.BoxGeometry(1.7, 0.08, 0.7), M.chajja);
                    sun.position.copy(at(s, 0.35, PLINTH + 2.45)); sun.rotation.y = ry; sun.castShadow = true; add(sun);
                    [0.15, 0.3, 0.45].forEach((hgt, j) => { // steps up to the plinth
                        const st = new THREE.Mesh(new THREE.BoxGeometry(1.6, hgt, 0.32 * (3 - j)), M.step);
                        st.position.copy(at(s, 0.16 * (3 - j), hgt / 2)); st.rotation.y = ry; st.receiveShadow = true; add(st);
                    });
                    doorAt = { at: at(s, 0, 0), out: v3(ot[0], ot[1], 0).normalize(), ry, base: [q[0] + e[0] * s, q[1] + e[1] * s], dir: ot };
                    continue;
                }
                const wy = f * fh + 1.5;
                const fr = new THREE.Mesh(new THREE.BoxGeometry(1.36, 1.36, 0.05), M.frame);
                fr.position.copy(at(s, 0.025, wy)); fr.rotation.y = ry; add(fr);
                const w = new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.2, 0.05), M.glass);
                w.position.copy(at(s, 0.04, wy)); w.rotation.y = ry; add(w);
                const mull = new THREE.Mesh(new THREE.BoxGeometry(0.05, 1.2, 0.06), M.frame);
                mull.position.copy(at(s, 0.045, wy)); mull.rotation.y = ry; add(mull);
                const sill = new THREE.Mesh(new THREE.BoxGeometry(1.45, 0.06, 0.14), M.sill);
                sill.position.copy(at(s, 0.07, wy - 0.7)); sill.rotation.y = ry; add(sill);
                const sun = new THREE.Mesh(new THREE.BoxGeometry(1.6, 0.07, 0.55), M.chajja); // RCC sunshade (chajja)
                sun.position.copy(at(s, 0.275, wy + 0.85)); sun.rotation.y = ry; sun.castShadow = true; add(sun);
            }
        }
    }

    // --- front of the house: terracotta feature block, balcony with railing (two floors and more)
    if (!o.bare) addFacade(g, pts, front, H, par, floors, fh, PLINTH, doorAt);

    // --- equipment on the wall (left → right): DCDB, inverter, ACDB, net meter, main board
    const gap = Math.min(0.95, Math.max(0.55, (L - 1.4) / 5));
    const s0 = Math.max(0.9, L / 2 - gap * 2);
    const EQ = [
        ['dcdb', 0.32, 0.42, 0.15, 1.65, M.box, 'DCDB'],
        ['inverter', 0.46, 0.58, 0.2, 1.55, M.inverter, 'Inverter'],
        ['acdb', 0.32, 0.42, 0.15, 1.65, M.box, 'ACDB'],
        ['meter', 0.24, 0.34, 0.13, 1.7, M.meter, 'Net meter'],
        ['board', 0.36, 0.46, 0.12, 1.65, M.box, 'Main board'],
    ];
    const pos = {};
    EQ.forEach(([key, w, h, d, y, mat, name], i) => {
        const s = s0 + i * gap;
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat);
        m.position.copy(P(s, d / 2 + 0.01, y)); m.rotation.y = rotY; m.castShadow = true;
        if (key === 'inverter') {
            const scr = new THREE.Mesh(new THREE.BoxGeometry(0.16, 0.08, 0.01), M.screen);
            scr.position.set(0, 0.12, d / 2 + 0.005); m.add(scr);
        }
        if (key === 'meter') {
            const scr = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.05, 0.01), M.screen);
            scr.position.set(0, 0.06, d / 2 + 0.005); m.add(scr);
        }
        add(item(key, m));
        pos[key] = { s, y, h, d };
        if (!o.plain) { const lb = label(name); lb.position.copy(P(s, 0.45, y + h / 2 + 0.4 + (i % 2) * 0.5)); lb.userData.card = key; pick.push(lb); add(lb); labels.push(lb); }
    });
    const top = (k) => P(pos[k].s, pos[k].d / 2 + 0.01, pos[k].y + pos[k].h / 2);
    const bot = (k) => P(pos[k].s, pos[k].d / 2 + 0.01, pos[k].y - pos[k].h / 2);

    // --- DC cable: from the array along the roof to the wall's corner, over the parapet, down to the DCDB
    const inside = (s, off) => [A[0] + u[0] * s - out[0] * off, A[1] + u[1] * s - out[1] * off];
    let near = null, nd = Infinity;
    o.panels.forEach((p) => { const d = Math.hypot(p.c[0] - A[0], p.c[1] - A[1]); if (d < nd) { nd = d; near = p; } });
    const roofY = H + 0.08, overY = H + par + 0.12, drop = 0.45;
    if (near) {
        // wall-frame coordinates of the panel
        const rel = [near.c[0] - A[0], near.c[1] - A[1]], sp = rel[0] * u[0] + rel[1] * u[1], op = -(rel[0] * out[0] + rel[1] * out[1]);
        const pts3 = [v3(near.c[0], near.c[1], H + (o.front || 0) + 0.05), v3(near.c[0], near.c[1], roofY)];
        const c1 = inside(sp, op), c2 = inside(drop, op), c3 = inside(drop, 0.35);
        pts3.push(v3(c1[0], c1[1], roofY), v3(c2[0], c2[1], roofY), v3(c3[0], c3[1], roofY), v3(c3[0], c3[1], overY), P(drop, 0.1, overY),
            P(drop, 0.1, pos.dcdb.y + pos.dcdb.h / 2 + 0.35), P(pos.dcdb.s, 0.1, pos.dcdb.y + pos.dcdb.h / 2 + 0.35), top('dcdb'));
        const t = tube(pts3, M.dc, 0.035); add(item('dccable', t.mesh));
        flows.dc = t; lengths.dc = t.length;
        // structure earthing strip: alongside the conduit, then down to the DC earth pit
        const e1 = inside(sp + 0.3, op), e2 = inside(drop + 0.25, op), e3 = inside(drop + 0.25, 0.35);
        const et = tube([v3(e1[0], e1[1], H + 0.1), v3(e1[0], e1[1], roofY - 0.04), v3(e2[0], e2[1], roofY - 0.04), v3(e3[0], e3[1], roofY - 0.04), v3(e3[0], e3[1], overY - 0.05),
            P(drop + 0.25, 0.06, overY - 0.05), P(drop + 0.25, 0.06, 0.05), P(drop + 0.25, 1.4, 0.05)], M.earth, 0.02);
        add(item('earthing', et.mesh)); lengths.earthDc = et.length;
    }
    // DCDB → inverter (DC), inverter → ACDB → meter → board (AC)
    const seg = (a, b, mat, key) => {
        const y = Math.min(pos[a].y - pos[a].h / 2, pos[b].y - pos[b].h / 2) - 0.18;
        const t = tube([bot(a), P(pos[a].s, 0.1, y), P(pos[b].s, 0.1, y), bot(b)], mat, 0.025);
        add(item(key, t.mesh)); return t;
    };
    flows.dc2 = seg('dcdb', 'inverter', M.dc, 'dccable');
    flows.ac1 = seg('inverter', 'acdb', M.ac, 'accable');
    flows.ac2 = seg('acdb', 'meter', M.ac, 'accable');
    flows.home = seg('meter', 'board', M.ac, 'accable');
    lengths.ac = flows.ac1.length + flows.ac2.length + flows.home.length;
    // board → into the house
    const into = tube([P(pos.board.s, pos.board.d / 2, pos.board.y), P(pos.board.s, -0.6, pos.board.y), P(pos.board.s + 0.8, -0.6, pos.board.y)], M.ac, 0.02);
    into.mesh.visible = false; flows.house = into; g.add(into.mesh);

    // --- earthing pits (DC, AC, lightning), 1.4 m out from the wall
    const pit = (s, key, name) => {
        const base = new THREE.Mesh(new THREE.BoxGeometry(0.5, 0.12, 0.5), M.pit); base.position.copy(P(s, 1.4, 0.06)); base.rotation.y = rotY;
        const lid = new THREE.Mesh(new THREE.BoxGeometry(0.34, 0.03, 0.34), M.pitLid); lid.position.set(0, 0.075, 0); base.add(lid);
        base.receiveShadow = true; add(item(key, base));
        if (!o.plain) { const lb = label(name); lb.scale.multiplyScalar(0.8); lb.position.copy(P(s, 1.4, 0.75)); lb.userData.card = key; pick.push(lb); add(lb); labels.push(lb); }
    };
    pit(drop + 0.25, 'earthing', 'DC earth');
    pit(pos.inverter.s, 'earthing', 'AC earth');
    const ia = P(pos.inverter.s, pos.inverter.d / 2 + 0.01, pos.inverter.y - pos.inverter.h / 2);
    const acE = tube([ia.clone().add(new THREE.Vector3(0, 0, 0)), P(pos.inverter.s + 0.12, 0.06, pos.inverter.y - pos.inverter.h / 2), P(pos.inverter.s + 0.12, 0.06, 0.05), P(pos.inverter.s, 1.4, 0.05)], M.earth, 0.018);
    add(item('earthing', acE.mesh)); lengths.earthAc = acE.length;

    // --- lightning arrester: on the staircase room if there is one, else the far corner of the equipment wall
    const room = (o.obs || []).find((x) => x.type === 'room');
    const laBase = room ? [room.x, room.y, H + room.h] : (() => { const c = inside(L - 0.5, 0.5); return [c[0], c[1], H]; })();
    const mastH = 3;
    const la = new THREE.Group();
    const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.04, mastH, 10), M.la); mast.position.y = mastH / 2; la.add(mast);
    const head = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 0.32, 16), M.la); head.position.y = mastH + 0.16; la.add(head);
    const spike = new THREE.Mesh(new THREE.ConeGeometry(0.035, 0.45, 10), M.la); spike.position.y = mastH + 0.55; la.add(spike);
    const foot = new THREE.Mesh(new THREE.BoxGeometry(0.35, 0.05, 0.35), M.la); foot.position.y = 0.025; la.add(foot);
    la.position.copy(v3(laBase[0], laBase[1], laBase[2])); la.traverse((c) => { c.castShadow = true; });
    add(item('la', la));
    if (!o.plain) { const lb = label('Lightning arrester'); lb.position.copy(v3(laBase[0], laBase[1], laBase[2] + mastH + 1.1)); lb.userData.card = 'la'; pick.push(lb); add(lb); labels.push(lb); }
    // down conductor: to the roof, to the far end of the equipment wall, down, to its own pit
    const sLa = L - 0.35, dIn = inside(sLa, 0.35);
    const dPts = [v3(laBase[0], laBase[1], laBase[2] + 0.05)];
    if (room) dPts.push(v3(laBase[0] + room.w / 2 + 0.05, laBase[1], laBase[2] + 0.05), v3(laBase[0] + room.w / 2 + 0.05, laBase[1], roofY - 0.03));
    dPts.push(v3(dIn[0], dIn[1], roofY - 0.03), v3(dIn[0], dIn[1], overY), P(sLa, 0.06, overY), P(sLa, 0.06, 0.05), P(sLa, 1.4, 0.05));
    const down = tube(dPts, M.laDown, 0.02); add(item('la', down.mesh)); lengths.laDown = down.length;
    pit(sLa, 'earthing', 'LA earth');
    // protection zone (shown on request)
    const zr = Math.max(12, Math.min(40, L * 2.2));
    const zone = new THREE.Mesh(new THREE.SphereGeometry(zr, 40, 20, 0, Math.PI * 2, 0, Math.PI / 2), M.zone);
    zone.position.copy(v3(laBase[0], laBase[1], 0)); zone.visible = false; g.add(zone);

    // --- EB pole and service wire to the meter
    const pole = new THREE.Group();
    const poleH = 8;
    const shaft = new THREE.Mesh(new THREE.BoxGeometry(0.2, poleH, 0.2), M.pole); shaft.position.y = poleH / 2; pole.add(shaft);
    const arm = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.08, 0.08), M.pole); arm.position.y = poleH - 0.4; pole.add(arm);
    const polePos = P(L + 3.5, 5, 0); pole.position.copy(polePos); pole.rotation.y = rotY; pole.traverse((c) => { c.castShadow = true; });
    add(item('pole', pole));
    const hook = P(pos.meter.s, 0.15, Math.min(H - 0.3, 3.2));
    const topP = polePos.clone().add(new THREE.Vector3(0, poleH - 0.4, 0));
    const mid = topP.clone().lerp(hook, 0.5); mid.y -= 0.6;
    const sag = new THREE.QuadraticBezierCurve3(topP, mid, hook);
    const wirePts = sag.getPoints(24).concat([P(pos.meter.s, 0.15, pos.meter.y + pos.meter.h / 2 + 0.05), top('meter')]);
    const wire = tube(wirePts, M.wire, 0.015); add(item('pole', wire.mesh));
    flows.grid = wire;

    // --- garden: paved apron round the house, front path, shrubs and flower pots
    if (!o.bare) { addGarden(g, pts, doorAt, wall, L); addCompound(g, pts, front, doorAt, H); }

    return { group: g, pick, flows, wall, lengths, labels, zone, zoneR: zr, wallMid: P(L / 2, 0, 1.6), outDir: v3(out[0], out[1], 0).normalize(), laTop: v3(laBase[0], laBase[1], laBase[2] + mastH + 0.8) };
}

/** Front wall: a terracotta block from the ground to the parapet on one side, a balcony with a railing on the other. */
function addFacade(g, pts, front, H, par, floors, fh, plinth, door) {
    const n = pts.length, q = pts[front], r = pts[(front + 1) % n], dx = r[0] - q[0], dy = r[1] - q[1], len = Math.hypot(dx, dy);
    if (len < 5) return;
    const e = [dx / len, dy / len], ot = [e[1], -e[0]], ry = Math.atan2(dy, dx);
    const at = (s, off, h) => v3(q[0] + e[0] * s + ot[0] * off, q[1] + e[1] * s + ot[1] * off, h);
    const box = (w, h, d, mat, s, off, y, shadow = true) => {
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat); m.position.copy(at(s, off, y)); m.rotation.y = ry;
        m.castShadow = shadow; m.receiveShadow = true; g.add(m); return m;
    };
    const doorS = door ? Math.hypot(door.base[0] - q[0], door.base[1] - q[1]) : len / 2;
    // feature block on the side away from the door: thin terracotta cladding (windows stay in front of it) and a deep frame round it
    const right = doorS < len / 2, a = right ? Math.max(doorS + 1.2, len * 0.58) : 0.15, b = right ? len - 0.15 : Math.min(doorS - 1.2, len * 0.42);
    if (b - a > 1.6) {
        const w = b - a, mid = (a + b) / 2, top = H + par;
        box(w, top - plinth, 0.03, M.accent, mid, 0.015, plinth + (top - plinth) / 2, false);
        box(0.3, top + 0.15 - plinth, 0.4, M.accentDark, a, 0.2, plinth + (top + 0.15 - plinth) / 2);
        box(0.3, top + 0.15 - plinth, 0.4, M.accentDark, b, 0.2, plinth + (top + 0.15 - plinth) / 2);
        box(w + 0.3, 0.3, 0.45, M.accentDark, mid, 0.22, top + 0.15);
        for (let f = 1; f < floors; f++) box(w, 0.22, 0.35, M.accentDark, mid, 0.17, f * fh);   // floor ledges inside the frame
    }
    // balcony on each upper floor over the door side, with a black railing
    if (floors > 1) {
        const ba = right ? 0.3 : Math.max(b + 0.5, doorS - 2.4), bb = right ? Math.min(a - 0.5, doorS + 2.4) : len - 0.3, bw = bb - ba, dep = 1.2;
        if (bw > 1.8) for (let f = 1; f < floors; f++) {
            const y = f * fh, mid = (ba + bb) / 2;
            box(bw, 0.16, dep, M.slab, mid, dep / 2, y);
            box(bw + 0.04, 0.05, 0.05, M.rail, mid, dep - 0.03, y + 1.0);                     // hand rail
            [0.35, 0.65].forEach((h) => box(bw, 0.03, 0.03, M.rail, mid, dep - 0.03, y + h, false));
            for (let s = ba; s <= bb + 0.01; s += Math.max(0.5, bw / Math.ceil(bw / 0.6))) box(0.04, 1.0, 0.04, M.rail, s, dep - 0.03, y + 0.58, false);
            [ba, bb].forEach((s) => { const side = box(0.04, 0.05, dep, M.rail, s, dep / 2, y + 1.0, false); side.rotation.y = ry; });
            // balcony door (wood, glass top) behind the railing
            const dS = mid;
            box(1.1, 2.15, 0.06, M.wood, dS, 0.05, y + 0.08 + 1.08);
            box(0.8, 0.7, 0.07, M.glass, dS, 0.06, y + 1.75, false);
        }
    }
}

/** Compound wall in front with brick pillars, a sliding gate in front of the path and lamps on the pillars; coconut trees. */
function addCompound(g, pts, front, door, H) {
    const n = pts.length, q = pts[front], r = pts[(front + 1) % n], dx = r[0] - q[0], dy = r[1] - q[1], len = Math.hypot(dx, dy);
    if (len < 4) return;
    const e = [dx / len, dy / len], ot = [e[1], -e[0]], ry = Math.atan2(dy, dx);
    const at = (s, off, h) => v3(q[0] + e[0] * s + ot[0] * off, q[1] + e[1] * s + ot[1] * off, h);
    const brick = brickTexture().clone(); brick.needsUpdate = true; brick.repeat.set(0.6, 1.2);
    const bMat = new THREE.MeshStandardMaterial({ map: brick, roughness: 0.95 }); bMat.userData.own = true;
    const box = (w, h, d, mat, s, off, y, rot = ry) => {
        const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat); m.position.copy(at(s, off, y)); m.rotation.y = rot;
        m.castShadow = true; m.receiveShadow = true; g.add(m); return m;
    };
    const D = 7.3, ext = 3, gs = door ? Math.hypot(door.base[0] - q[0], door.base[1] - q[1]) : len / 2, gw = 3.2, wh = 1.15;
    const segs = [[-ext, gs - gw / 2 - 0.3], [gs + gw / 2 + 0.3, len + ext]];
    segs.forEach(([a, b]) => {
        if (b - a < 0.2) return;
        box(b - a, wh, 0.2, M.cwall, (a + b) / 2, D, wh / 2);
        box(b - a + 0.06, 0.07, 0.28, M.coping || M.chajja, (a + b) / 2, D, wh + 0.035);
        for (let s = a + 3; s < b - 1; s += 3) box(0.3, wh + 0.12, 0.3, M.cwall, s, D, (wh + 0.12) / 2);   // small piers
    });
    // side walls back towards the house
    [-ext, len + ext].forEach((s) => { const sw = box(D - 1.5, wh, 0.2, M.cwall, s, 1.5 + (D - 1.5) / 2, wh / 2, ry + Math.PI / 2); sw.rotation.y = ry + Math.PI / 2; });
    // gate pillars (exposed brick, cap, lamp) and the gate
    [gs - gw / 2 - 0.25, gs + gw / 2 + 0.25].forEach((s) => {
        box(0.5, 1.7, 0.5, bMat, s, D, 0.85);
        box(0.62, 0.1, 0.62, M.chajja, s, D, 1.75);
        box(0.22, 0.3, 0.22, M.lamp, s, D, 1.95);
        box(0.3, 0.05, 0.3, M.rail, s, D, 2.12);
    });
    box(gw, 0.06, 0.06, M.gate, gs, D, 1.4); box(gw, 0.06, 0.06, M.gate, gs, D, 0.12);
    for (let h = 0.25; h < 1.4; h += 0.16) box(gw - 0.1, 0.1, 0.035, M.gate, gs, D, h);           // horizontal slats
    box(0.06, 1.35, 0.06, M.gate, gs, D, 0.75);                                                     // the two leaves meet here
    // coconut trees: at the front corners, outside the compound line of the house
    let seed = 11; const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    [[-ext + 1.0, D - 1.3, 8.5], [len + ext - 1.0, D - 1.1, 9.5], [len + ext - 0.8, 2.0, 7.5]].forEach(([s, off, h]) => palm(g, at(s, off, 0), h, rnd));
}

function palm(g, base, h, rnd) {
    const tree = new THREE.Group(); tree.position.copy(base); g.add(tree);
    const lean = (rnd() - 0.5) * 0.25, dir = rnd() * Math.PI * 2, segs = 6;
    let p = new THREE.Vector3(0, 0, 0);
    for (let i = 0; i < segs; i++) {                       // slightly curved trunk in segments, thinner at the top
        const len = h / segs, r0 = 0.2 - i * 0.015, r1 = 0.2 - (i + 1) * 0.015;
        const t = (i + 0.5) / segs, ang = lean * t * 2;
        const d = new THREE.Vector3(Math.sin(ang) * Math.cos(dir), Math.cos(ang), Math.sin(ang) * Math.sin(dir)).normalize();
        const m = new THREE.Mesh(new THREE.CylinderGeometry(r1, r0, len, 10), M.palmTrunk);
        m.position.copy(p).addScaledVector(d, len / 2); m.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), d);
        m.castShadow = true; tree.add(m); p = p.clone().addScaledVector(d, len);
    }
    const crown = new THREE.Group(); crown.position.copy(p); tree.add(crown);
    const frondGeo = new THREE.PlaneGeometry(0.7, 3.2, 1, 6);
    const pos = frondGeo.attributes.position;                  // taper to a point and droop
    for (let i = 0; i < pos.count; i++) {
        const y = pos.getY(i) + 1.6, k = y / 3.2;
        pos.setX(i, pos.getX(i) * (1 - k * 0.85) * (0.6 + Math.sin(k * Math.PI) * 0.6));
        pos.setY(i, y); pos.setZ(i, -k * k * 1.4);
    }
    frondGeo.computeVertexNormals();
    for (let i = 0; i < 11; i++) {
        const f = new THREE.Mesh(frondGeo, M.frond);
        f.rotation.set(-0.9 - rnd() * 0.5, (i / 11) * Math.PI * 2 + rnd() * 0.3, 0, 'YXZ');
        f.castShadow = true; crown.add(f);
    }
    for (let i = 0; i < 5; i++) {
        const c = new THREE.Mesh(new THREE.SphereGeometry(0.13, 8, 6), M.nut);
        c.position.set(Math.cos(i * 1.3) * 0.22, -0.25, Math.sin(i * 1.3) * 0.22); crown.add(c);
    }
}

/** Apron, front path and planting. Shrubs keep clear of the equipment wall's middle and its pits. */
function addGarden(g, pts, door, wall, L) {
    let seed = 7; const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647); // same planting on every redraw
    const n = pts.length, pav = paverTexture().clone(); pav.needsUpdate = true; pav.repeat.set(1, 1);
    const pavMat = new THREE.MeshStandardMaterial({ map: pav, roughness: 0.95 }); pavMat.userData.own = true;
    const apron = 0.9;
    for (let i = 0; i < n; i++) {
        const q = pts[i], r = pts[(i + 1) % n], dx = r[0] - q[0], dy = r[1] - q[1], len = Math.hypot(dx, dy);
        if (len < 0.05) continue;
        const e = [dx / len, dy / len], ot = [e[1], -e[0]];
        const slab = new THREE.Mesh(new THREE.BoxGeometry(len + apron * 2, 0.05, apron), pavMat);
        slab.position.copy(v3(q[0] + e[0] * len / 2 + ot[0] * apron / 2, q[1] + e[1] * len / 2 + ot[1] * apron / 2, 0.025));
        slab.rotation.y = Math.atan2(dy, dx); slab.receiveShadow = true; g.add(slab);
        // shrubs along the wall, beyond the apron
        const busy = i === wall ? [L / 2 - 3.5, L / 2 + 3.5] : null;
        const count = Math.floor(len / 1.6);
        for (let k = 0; k < count; k++) {
            const s = (len / count) * (k + 0.5);
            if (busy && s > busy[0] && s < busy[1]) continue;
            if (i === wall && (s < 1.2 || s > L - 1.0)) continue;   // DC and LA earthing runs
            if (door && Math.hypot(q[0] + e[0] * s - door.base[0], q[1] + e[1] * s - door.base[1]) < 1.6) continue;
            const off = apron + 0.45, rr = 0.35 + rnd() * 0.2;
            const b = new THREE.Mesh(new THREE.SphereGeometry(rr, 12, 9), rnd() < 0.5 ? M.bush : M.bush2);
            b.scale.y = 0.8; b.position.copy(v3(q[0] + e[0] * s + ot[0] * off, q[1] + e[1] * s + ot[1] * off, rr * 0.7));
            b.castShadow = true; b.receiveShadow = true; g.add(b);
            if (rnd() < 0.45) for (let f = 0; f < 5; f++) {
                const fl = new THREE.Mesh(new THREE.SphereGeometry(0.05, 6, 5), rnd() < 0.5 ? M.flower : M.flower2);
                const a = rnd() * Math.PI * 2, h = rnd() * 0.6;
                fl.position.copy(b.position).add(new THREE.Vector3(Math.cos(a) * rr * 0.9, rr * 0.3 + h * rr * 0.4, Math.sin(a) * rr * 0.9)); g.add(fl);
            }
        }
    }
    if (door) {
        const plen = 6;
        const path = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.05, plen), pavMat);
        path.position.copy(v3(door.base[0] + door.dir[0] * (apron + plen / 2), door.base[1] + door.dir[1] * (apron + plen / 2), 0.03));
        path.rotation.y = door.ry; path.receiveShadow = true; g.add(path);
        [-1, 1].forEach((sd) => { // two flower pots by the steps
            const e = [-door.dir[1], door.dir[0]];
            const pot = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.16, 0.4, 14), M.pot);
            pot.position.copy(v3(door.base[0] + e[0] * sd * 1.1 + door.dir[0] * 1.2, door.base[1] + e[1] * sd * 1.1 + door.dir[1] * 1.2, 0.2)); pot.castShadow = true; g.add(pot);
            const pl = new THREE.Mesh(new THREE.SphereGeometry(0.3, 12, 9), M.bush2); pl.position.copy(pot.position).add(new THREE.Vector3(0, 0.38, 0)); pl.castShadow = true; g.add(pl);
        });
    }
}

/** Material cards: what each part is, its size for this system and why it matters. */
export function cards(spec) {
    const kw = spec.kw, inv = spec.inverterKw, three = inv > 5;
    const m = (x) => Math.ceil(x) + ' m';
    const acSq = kw <= 3.5 ? 4 : kw <= 6 ? 6 : kw <= 10 ? 10 : kw <= 20 ? 16 : 25;
    return {
        panels: { title: 'Solar panels', icon: 'bi-grid-3x3', rows: [['Count', spec.n + ' × ' + spec.watt + ' W'], ['Capacity', kw.toFixed(2) + ' kW'], ['Facing / tilt', spec.facing + ' · ' + spec.tilt + '°'], ['Generation', spec.kwh ? Math.round(spec.kwh).toLocaleString('en-IN') + ' kWh / year' : '—']],
            what: 'Turn sunlight into DC electricity. Mono PERC / TOPCon panels with 25–30 year performance warranty.', tip: 'Placed where the shading analysis shows the least shadow through the year.' },
        structure: { title: 'Mounting structure', icon: 'bi-bricks', rows: [['Material', 'Hot-dip galvanised steel / aluminium'], ['Front height', spec.front.toFixed(1) + ' m'], ['Tilt', spec.tilt + '°']],
            what: 'Holds the panels at the right angle, anchored to the roof with chemical anchors; designed for local wind speed.', tip: 'Raised structure keeps the roof usable and allows cleaning underneath.' },
        dccable: { title: 'DC cable in conduit', icon: 'bi-bezier2', rows: [['Cable', '4 / 6 sq mm solar DC cable (UV-proof, 1.1 kV)'], ['Route length', m(spec.len.dc + 0.5) + ' (≈ ' + m(2 * (spec.len.dc + 1)) + ' of cable, + and −)'], ['Conduit', 'UV-stabilised PVC / GI conduit']],
            what: 'Carries DC power from the panels to the DCDB. Run in conduit along the parapet and down the wall.', tip: 'Short, clipped and protected cable runs mean lower loss and longer life.' },
        dcdb: { title: 'DCDB (DC distribution box)', icon: 'bi-box', rows: [['Contents', 'DC fuses / MCB, DC SPD (surge protection), isolator'], ['Rating', '1000 V DC']],
            what: 'Protects the panels and the inverter on the DC side and lets the system be switched off safely.', tip: 'Mounted close to the inverter at eye level, out of rain.' },
        inverter: { title: 'Grid-tie inverter', icon: 'bi-cpu', rows: [['Size', inv + ' kW ' + (three ? 'three-phase' : 'single-phase')], ['Type', 'On-grid string inverter with Wi-Fi monitoring'], ['DC/AC ratio', (kw / inv).toFixed(2)]],
            what: 'Converts the panels’ DC into AC synchronised with the grid. Shows live generation on the app.', tip: 'Placed on a shaded, ventilated wall so it stays cool and lasts longer.' },
        acdb: { title: 'ACDB (AC distribution box)', icon: 'bi-box', rows: [['Contents', (three ? '4-pole' : '2-pole') + ' MCB, RCCB / RCBO, AC SPD'], ['Rating', (three ? '415' : '230') + ' V AC']],
            what: 'Protects the inverter output and the house wiring; isolates solar from the grid for maintenance.', tip: '' },
        accable: { title: 'AC cable', icon: 'bi-bezier2', rows: [['Cable', acSq + ' sq mm copper, ' + (three ? '4' : '2') + ' core armoured / FRLS'], ['Route length', m(spec.len.ac + 1)]],
            what: 'Inverter → ACDB → net meter → main board.', tip: 'Sized for under 1% voltage drop.' },
        meter: { title: 'Net meter (bi-directional)', icon: 'bi-speedometer2', rows: [['Type', (three ? 'Three' : 'Single') + '-phase bi-directional meter'], ['Installed by', 'EB / DISCOM after the net-metering approval']],
            what: 'Counts units you take from the grid and units your solar sends to the grid. You pay only for the difference.', tip: 'Extra daytime units are credited in your EB bill.' },
        board: { title: 'Main distribution board', icon: 'bi-house-gear', rows: [['Existing', 'House main switch board']],
            what: 'Solar power goes first to your own loads in the house; only the extra goes to the grid.', tip: '' },
        earthing: { title: 'Earthing (3 pits)', icon: 'bi-lightning', rows: [['Pits', 'DC earth · AC earth · Lightning arrester earth'], ['Electrode', 'Copper-bonded / chemical earthing rod, 2–3 m'], ['Strip', '25 × 3 mm GI / copper strip, ≈ ' + m(spec.len.earth)], ['Target', 'Below 5 Ω (tested with earth tester)']],
            what: 'Takes fault and surge current safely into the ground, protecting people and equipment.', tip: 'Separate pits for DC, AC and lightning, with inspection chambers.' },
        la: { title: 'Lightning arrester', icon: 'bi-cloud-lightning', rows: [['Type', 'ESE / conventional lightning arrester on a 3 m GI mast'], ['Protection', 'about ' + Math.round(spec.zoneR) + ' m radius (shown with "LA zone")'], ['Down conductor', 'copper / GI, ≈ ' + m(spec.len.laDown) + ' to its own earth pit']],
            what: 'Catches a lightning strike above the roof and leads it safely to the ground, away from the panels and the house wiring.', tip: 'Placed on the highest point (the staircase room) so its shadow stays off the panels.' },
        pole: { title: 'EB supply (grid)', icon: 'bi-plug', rows: [['Connection', (three ? 'Three' : 'Single') + '-phase service line']],
            what: 'Day: extra solar power goes out to the grid. Night: the house takes power from the grid as usual.', tip: '' },
    };
}
