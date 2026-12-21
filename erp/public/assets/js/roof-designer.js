/*
 * Sygma Solar Suite – 3D roof designer.
 *
 * Plan coordinates are metres: x = east, y = north (north is up on the plan).
 * three.js coordinates: x = east, y = up, z = south (z = -north).
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/OrbitControls.js';
import { buildHouse, cards as houseCards, grassTexture, plasterTexture, concreteTexture, skyTexture } from 'sygma/house-kit';

const INIT = JSON.parse(document.getElementById('rd-init').textContent);
const $ = (id) => document.getElementById(id);
const D2R = Math.PI / 180;
const R2D = 180 / Math.PI;
const DIRECT_SHARE = 0.8;          // share of yearly sunlight that is direct (shadows remove only this part)
const MONTH_START = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const DEFAULT_LAT = 13.0;          // used for the sun only until the site location is set

// ------------------------------------------------------------------ state
const saved = INIT.data || {};
const S = {
    roof: saved.roof || { pts: rectPts(12, 10), h: 6, parapet: 0.9 },
    obs: saved.obs || [],
    p: Object.assign({ itemId: INIT.panels[0] ? INIT.panels[0].id : null, watt: INIT.panels[0] ? INIT.panels[0].watt : 545,
        len: 2.278, wid: 1.134, orient: 'portrait', tilt: 10, az: 180, front: 0.6, setback: 0.6, clear: 0.5, gapAuto: true, gap: 0.8 }, saved.p || {}),
    removed: new Set(saved.removed || []),
    added: new Set(saved.added || []),  // spare spots the user clicked to use (with a system size)
    chosen: new Set(),                  // spots picked automatically for the system size
    target: saved.target !== undefined ? saved.target : (INIT.data ? null : (INIT.lead_kw || null)), // lead's kW only for a new design; // system size kW asked for; null = fill the roof
    sun: Object.assign({ month: 11, hour: 10 }, saved.sun || {}),
    panels: [],
    sim: saved.sim ? Object.assign(saved.sim, { stale: false }) : null,
    yield: null,
    selected: null,
    bg: saved.bg || null,              // top-view photo under the plan
    google: saved.google || null,      // last Google Solar roof detection (facts only)
    photos: (INIT.photos || []).slice(),
    scalePts: [],
    mode: 'select',
    drawPts: [],
    dirty: false,
    house: Object.assign({ on: true, wall: null, face: null, style: 'plain', load: 1, flow: true, labels: true, zone: false }, saved.house || {}),
};
// 3D tools (saved with the design, so the customer's link opens the way the designer left it)
S.house.tools = Object.assign({ pins: S.house.labels === false ? 'off' : 'names', wire: false, joints: false, dims: false, person: false,
    paths: true, dayPath: true, ana: false, sun: false, hide: {} }, S.house.tools || {});
let nextObsId = S.obs.reduce((m, o) => Math.max(m, o.id || 0), 0) + 1;

function rectPts(w, d) { return [[-w / 2, -d / 2], [w / 2, -d / 2], [w / 2, d / 2], [-w / 2, d / 2]]; }
function lShapePts(w, d) {
    return [[-w / 2, -d / 2], [w / 2, -d / 2], [w / 2, 0], [0, 0], [0, d / 2], [-w / 2, d / 2]];
}

// ------------------------------------------------------------------ geometry
const dot = (a, b) => a[0] * b[0] + a[1] * b[1];
function polyArea(p) { let a = 0; for (let i = 0; i < p.length; i++) { const q = p[(i + 1) % p.length]; a += p[i][0] * q[1] - q[0] * p[i][1]; } return a / 2; }
function centroid(p) { let x = 0, y = 0; p.forEach((q) => { x += q[0]; y += q[1]; }); return [x / p.length, y / p.length]; }
function inside(pt, poly) {
    let c = false;
    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
        const [xi, yi] = poly[i], [xj, yj] = poly[j];
        if ((yi > pt[1]) !== (yj > pt[1]) && pt[0] < ((xj - xi) * (pt[1] - yi)) / (yj - yi) + xi) c = !c;
    }
    return c;
}
function distSeg(p, a, b) {
    const dx = b[0] - a[0], dy = b[1] - a[1], L = dx * dx + dy * dy;
    let t = L ? ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / L : 0; t = Math.max(0, Math.min(1, t));
    return Math.hypot(p[0] - a[0] - t * dx, p[1] - a[1] - t * dy);
}
function minEdgeDist(p, poly) { let m = Infinity; for (let i = 0; i < poly.length; i++) m = Math.min(m, distSeg(p, poly[i], poly[(i + 1) % poly.length])); return m; }
/** Separating-axis test for two convex polygons. */
function overlap(A, B) {
    for (const P of [A, B]) {
        for (let i = 0; i < P.length; i++) {
            const a = P[i], b = P[(i + 1) % P.length], n = [b[1] - a[1], a[0] - b[0]];
            let minA = Infinity, maxA = -Infinity, minB = Infinity, maxB = -Infinity;
            A.forEach((q) => { const v = dot(q, n); minA = Math.min(minA, v); maxA = Math.max(maxA, v); });
            B.forEach((q) => { const v = dot(q, n); minB = Math.min(minB, v); maxB = Math.max(maxB, v); });
            if (maxA < minB - 1e-9 || maxB < minA - 1e-9) return false;
        }
    }
    return true;
}
function hull(points) {
    const p = points.slice().sort((a, b) => a[0] - b[0] || a[1] - b[1]);
    if (p.length < 3) return p;
    const cross = (o, a, b) => (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]);
    const lo = [], up = [];
    for (const q of p) { while (lo.length >= 2 && cross(lo[lo.length - 2], lo[lo.length - 1], q) <= 0) lo.pop(); lo.push(q); }
    for (const q of p.slice().reverse()) { while (up.length >= 2 && cross(up[up.length - 2], up[up.length - 1], q) <= 0) up.pop(); up.push(q); }
    return lo.slice(0, -1).concat(up.slice(0, -1));
}
function obsPoly(o) {
    if (o.type === 'shape') return o.pts;
    if (o.type === 'room') {
        const c = Math.cos((o.rot || 0) * D2R), s = Math.sin((o.rot || 0) * D2R);
        return [[-o.w / 2, -o.d / 2], [o.w / 2, -o.d / 2], [o.w / 2, o.d / 2], [-o.w / 2, o.d / 2]].map(([x, y]) => [o.x + x * c - y * s, o.y + x * s + y * c]);
    }
    const r = o.w / 2, out = [];
    for (let i = 0; i < 16; i++) { const a = (i / 16) * Math.PI * 2; out.push([o.x + r * Math.cos(a), o.y + r * Math.sin(a)]); }
    return out;
}
/** Drawn obstacle: keep its centre and size (used for labels, dragging and the quick shade estimate) in step with its corners. */
function shapeSync(o) {
    const xs = o.pts.map((q) => q[0]), ys = o.pts.map((q) => q[1]), c = polyCentroid(o.pts);
    o.x = +c[0].toFixed(2); o.y = +c[1].toFixed(2);
    o.w = +(Math.max(...xs) - Math.min(...xs)).toFixed(2); o.d = +(Math.max(...ys) - Math.min(...ys)).toFixed(2);
    return o;
}
/** Area centroid (inside for most shapes, unlike the corner average). */
function polyCentroid(p) {
    let a = 0, x = 0, y = 0;
    for (let i = 0; i < p.length; i++) { const q = p[i], r = p[(i + 1) % p.length], k = q[0] * r[1] - r[0] * q[1]; a += k; x += (q[0] + r[0]) * k; y += (q[1] + r[1]) * k; }
    return Math.abs(a) < 1e-9 ? centroid(p) : [x / (3 * a), y / (3 * a)];
}
const isConvexPoly = (p) => { let sg = 0; for (let i = 0; i < p.length; i++) { const a = p[i], b = p[(i + 1) % p.length], c = p[(i + 2) % p.length]; const cr = (b[0] - a[0]) * (c[1] - b[1]) - (b[1] - a[1]) * (c[0] - b[0]); if (Math.abs(cr) < 1e-9) continue; if (sg && Math.sign(cr) !== sg) return false; sg = Math.sign(cr); } return true; };
/** Do two polygons touch? Works for any shape (a drawn obstacle may be L-shaped). */
function polyHit(A, B) {
    if (isConvexPoly(A) && isConvexPoly(B)) return overlap(A, B);
    if (A.some((q) => inside(q, B)) || B.some((q) => inside(q, A))) return true;
    const cross = (p, q, r) => (q[0] - p[0]) * (r[1] - p[1]) - (q[1] - p[1]) * (r[0] - p[0]);
    for (let i = 0; i < A.length; i++) for (let j = 0; j < B.length; j++) {
        const a = A[i], b = A[(i + 1) % A.length], c = B[j], d = B[(j + 1) % B.length];
        if (cross(a, b, c) * cross(a, b, d) < 0 && cross(c, d, a) * cross(c, d, b) < 0) return true;
    }
    return false;
}
/** Height of an obstacle's top above the roof (trees stand on the ground). */
function obsTop(o) { return o.type === 'tree' ? o.h - S.roof.h : o.h; }

// ------------------------------------------------------------------ sun
function lat() { const v = parseFloat($('dLat').value); return Number.isFinite(v) ? v : DEFAULT_LAT; }
/** Sun altitude / azimuth (degrees; azimuth from north, clockwise) on the 21st of a month at local solar time. */
function sunPos(month, hour, latitude = lat()) { return sunPosDay(MONTH_START[month] + 21, hour, latitude); }
/** Same for any day of the year (1–365). */
function sunPosDay(n, hour, latitude = lat()) {
    const decl = 23.44 * Math.sin((2 * Math.PI * (284 + n)) / 365) * D2R;
    const H = 15 * (hour - 12) * D2R, phi = latitude * D2R;
    const alt = Math.asin(Math.sin(phi) * Math.sin(decl) + Math.cos(phi) * Math.cos(decl) * Math.cos(H));
    const az = Math.atan2(Math.sin(H), Math.cos(H) * Math.sin(phi) - Math.tan(decl) * Math.cos(phi)) + Math.PI;
    return { alt: alt * R2D, az: (az * R2D + 360) % 360 };
}
function lng() { const v = parseFloat($('dLng') ? $('dLng').value : ''); return Number.isFinite(v) ? v : 80.27; }
/** Day of the year shown: the chosen date, else the 21st of the chosen month. */
function curDay() { const d = +S.sun.day; return d >= 1 && d <= 365 ? d : MONTH_START[+S.sun.month] + 21; }
function curSun() { return sunPosDay(curDay(), +S.sun.hour); }
function monthOfDay(n) { let m = 0; while (m < 11 && MONTH_START[m + 1] < n) m++; return m; }
function dayName(n) { const m = monthOfDay(n); return (n - MONTH_START[m]) + ' ' + MONTHS[m]; }
/** Equation of time (minutes): how far sun time runs ahead of clock time through the year. */
function eot(n) { const B = (2 * Math.PI * (n - 81)) / 364; return 9.87 * Math.sin(2 * B) - 7.53 * Math.cos(B) - 1.5 * Math.sin(B); }
const IST_MERIDIAN = 82.5;           // India Standard Time is set by 82.5° E
/** Sun time (hours, 12 = sun due south) → Indian clock time, and back. */
function toClock(solar, n = curDay()) { return solar - (lng() - IST_MERIDIAN) / 15 - eot(n) / 60; }
function toSolar(clock, n = curDay()) { return clock + (lng() - IST_MERIDIAN) / 15 + eot(n) / 60; }
function hhmm(h) { h = ((h % 24) + 24) % 24; let H = Math.floor(h), m = Math.round((h - H) * 60); if (m === 60) { H++; m = 0; } return String(H).padStart(2, '0') + ':' + String(m).padStart(2, '0'); }
/** Sunrise and sunset (sun time) for a day, or null when the sun does not set / rise (far north or south). */
function sunTimes(n = curDay()) {
    const decl = 23.44 * Math.sin((2 * Math.PI * (284 + n)) / 365) * D2R, phi = lat() * D2R;
    const c = (Math.sin(-0.833 * D2R) - Math.sin(phi) * Math.sin(decl)) / (Math.cos(phi) * Math.cos(decl));
    if (c <= -1 || c >= 1) return null;
    const H0 = Math.acos(c) * R2D / 15;
    return { rise: 12 - H0, set: 12 + H0, len: 2 * H0 };
}
const POINTS16 = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
/** Unit vector towards the sun in three.js coordinates. */
function sunVec3(alt, az) { return new THREE.Vector3(Math.sin(az * D2R) * Math.cos(alt * D2R), Math.sin(alt * D2R), -Math.cos(az * D2R) * Math.cos(alt * D2R)); }
/** Horizontal shadow displacement (plan metres) per metre of height. */
function shadowStep(alt, az) { const k = 1 / Math.tan(Math.max(alt, 1) * D2R); return [-Math.sin(az * D2R) * k, -Math.cos(az * D2R) * k]; }


// ------------------------------------------------------------------ roof shapes: flat, one slope (shed), gable, hip
// A sloped roof is the lowest of a set of planes, each rising inwards from an eave edge at the roof slope:
// shed = one plane, gable = the two long sides, hip = every side. Works on any convex outline (Detect roof gives one).
const ROOF_TYPES = { flat: 'Flat (RCC terrace)', shed: 'One slope', gable: 'Gable (2 slopes)', hip: 'Hip (4 slopes)' };
function ccwRoof() { const p = S.roof.pts.slice(); return polyArea(p) < 0 ? p.reverse() : p; }
function isConvex(p) {
    let sign = 0;
    for (let i = 0; i < p.length; i++) {
        const a = p[i], b = p[(i + 1) % p.length], c = p[(i + 2) % p.length];
        const cr = (b[0] - a[0]) * (c[1] - b[1]) - (b[1] - a[1]) * (c[0] - b[0]);
        if (Math.abs(cr) < 1e-6) continue;
        if (sign && Math.sign(cr) !== sign) return false; sign = Math.sign(cr);
    }
    return true;
}
/** The roof's planes (null for a flat roof): [{n, c, az}] with height = H + k·(n·P − c). */
let roofCache = { key: '', val: null };
function roofShape() {
    const type = S.roof.type || 'flat', pitch = Math.max(0, Math.min(60, +S.roof.pitch || 0));
    const key = JSON.stringify([S.roof.pts, type, pitch, S.roof.ridge, S.roof.slopeAz, S.roof.h]);
    if (roofCache.key === key) return roofCache.val;
    let val = null;
    const P = ccwRoof();
    if (type !== 'flat' && pitch > 0.5 && P.length >= 3) {
        const k = Math.tan(pitch * D2R), planes = [];
        const edges = P.map((q, i) => { const r = P[(i + 1) % P.length], L = Math.hypot(r[0] - q[0], r[1] - q[1]); return { q, r, L, e: [(r[0] - q[0]) / (L || 1), (r[1] - q[1]) / (L || 1)] }; }).filter((x) => x.L > 0.3);
        const fromEdge = (x) => { const n = [-x.e[1], x.e[0]]; return { n, c: dot(n, x.q) }; };          // inward normal (CCW)
        if (type === 'shed' || !isConvex(P)) {
            const az = (+S.roof.slopeAz || 180) * D2R, f = [Math.sin(az), Math.cos(az)];              // slopes down towards az
            const low = Math.max(...P.map((q) => dot(q, f)));
            planes.push({ n: [-f[0], -f[1]], c: -low });
        } else if (type === 'gable') {
            const long = edges.slice().sort((a, b) => b.L - a.L)[0];
            let u = long.e; if (S.roof.ridge) u = [-u[1], u[0]];                                        // ridge along the long side, or turned 90°
            edges.filter((x) => Math.abs(x.e[0] * u[1] - x.e[1] * u[0]) < 0.42).forEach((x) => planes.push(fromEdge(x)));
            if (planes.length < 2) edges.forEach((x) => planes.push(fromEdge(x)));
        } else edges.forEach((x) => planes.push(fromEdge(x)));
        planes.forEach((pl) => { pl.az = (Math.atan2(-pl.n[0], -pl.n[1]) * R2D + 360) % 360; });
        // each plane's face: where it is the lowest
        planes.forEach((pl, i) => {
            let poly = P.slice();
            planes.forEach((o, j) => { if (j !== i && poly.length) poly = clipHalf(poly, [pl.n[0] - o.n[0], pl.n[1] - o.n[1]], pl.c - o.c); });
            pl.face = poly; pl.area = poly.length > 2 ? Math.abs(polyArea(poly)) : 0;
        });
        val = { k, pitch, planes: planes.filter((pl) => pl.area > 0.05), type: (type !== 'shed' && !isConvex(P)) ? 'shed' : type };
    }
    roofCache = { key, val };
    return val;
}
/** Keep the part of a convex polygon where a·P ≤ b. */
function clipHalf(poly, a, b) {
    const out = [], f = (q) => dot(a, q) - b;
    for (let i = 0; i < poly.length; i++) {
        const p = poly[i], q = poly[(i + 1) % poly.length], fp = f(p), fq = f(q);
        if (fp <= 1e-9) out.push(p);
        if ((fp < -1e-9 && fq > 1e-9) || (fp > 1e-9 && fq < -1e-9)) { const t = fp / (fp - fq); out.push([p[0] + (q[0] - p[0]) * t, p[1] + (q[1] - p[1]) * t]); }
    }
    return out;
}
/** Height above the eaves of the roof surface at a plan point (0 for a flat roof). */
function roofRise(P) {
    const sh = roofShape(); if (!sh) return 0;
    let m = Infinity; sh.planes.forEach((pl) => { m = Math.min(m, dot(pl.n, P) - pl.c); });
    return Math.max(0, sh.k * (Number.isFinite(m) ? m : 0));
}
/** The roof face the panels go on: the chosen one, else the one facing nearest south (north of the equator) with room. */
function panelFace() {
    const sh = roofShape(); if (!sh) return null;
    const faces = sh.planes.filter((pl) => pl.area > 2);
    if (!faces.length) return null;
    if (Number.isInteger(S.roof.face) && sh.planes[S.roof.face] && sh.planes[S.roof.face].area > 2) return sh.planes[S.roof.face];
    const sunAz = lat() >= 0 ? 180 : 0, off = (az) => Math.abs(((az - sunAz + 540) % 360) - 180);
    return faces.slice().sort((a, b) => (off(a.az) - off(b.az)) * 3 + (b.area - a.area) / 10)[0];
}
/** On a sloped roof the panels lie on the face: its slope and facing. */
function syncSlope() {
    const f = panelFace(); if (!f) return false;
    const before = S.p.tilt + '/' + S.p.az;
    S.p.tilt = Math.round(roofShape().pitch); S.p.az = Math.round(f.az); S.p.front = 0.1; S.p.gapAuto = false; S.p.gap = Math.min(+S.p.gap || 0.02, 0.05);
    if (before !== S.p.tilt + '/' + S.p.az) setTimeout(() => { fetchYield(); facingCompare(); }, 0);   // generation for the face's own slope and facing
    return true;
}
// ------------------------------------------------------------------ panel layout
function panelDims() {
    const p = S.p, portrait = p.orient === 'portrait';
    const a = portrait ? p.wid : p.len;           // along the row
    const s = portrait ? p.len : p.wid;           // up the slope
    const t = p.tilt * D2R;
    return { a, s, t, d: s * Math.cos(t), rise: s * Math.sin(t) };
}
function frame() {
    const A = S.p.az * D2R;
    return { r: [Math.cos(A), -Math.sin(A)], b: [-Math.sin(A), -Math.cos(A)], f: [Math.sin(A), Math.cos(A)] };
}
/** Row gap so the back row is not shaded 9 AM–3 PM on the shortest day. */
function autoGap(rise) {
    if (rise < 0.01) return 0.1;
    const { b } = frame();
    const month = lat() >= 0 ? 11 : 5;
    let need = 0;
    for (let h = 9; h <= 15; h += 0.5) {
        const sp = sunPos(month, h);
        if (sp.alt <= 2) continue;
        const st = shadowStep(sp.alt, sp.az);
        need = Math.max(need, rise * dot(st, b));
    }
    return Math.min(6, Math.max(0.1, need));
}
function rowGap() { const { rise } = panelDims(); return S.p.gapAuto ? autoGap(rise) : Math.max(0, +S.p.gap || 0); }

function layout() {
    let roof = S.roof.pts;
    if (roof.length < 3) { S.panels = []; return; }
    if (syncSlope()) roof = panelFace().face;
    const { a, d } = panelDims();
    const { r, b } = frame();
    const setback = Math.max(0, +S.p.setback || 0), clear = Math.max(0, +S.p.clear || 0);
    const pitch = d + rowGap(), step = a + 0.02;
    const loc = roof.map((P) => [dot(P, r), dot(P, b)]);
    const umin = Math.min(...loc.map((q) => q[0])), umax = Math.max(...loc.map((q) => q[0]));
    const vmin = Math.min(...loc.map((q) => q[1])), vmax = Math.max(...loc.map((q) => q[1]));
    const obstacles = S.obs.filter((o) => obsTop(o) > 0.05 || o.type === 'shape').map(obsPoly);   // a drawn area keeps panels off even at 0 m (walkway)
    const toW = (u, v) => [u * r[0] + v * b[0], u * r[1] + v * b[1]];
    const valid = (u0, v0) => {
        const C = [toW(u0, v0), toW(u0 + a, v0), toW(u0 + a, v0 + d), toW(u0, v0 + d)];
        for (const c of C) { if (!inside(c, roof) || minEdgeDist(c, roof) < setback - 1e-6) return null; }
        for (const q of loc) { if (q[0] > u0 - setback + 1e-6 && q[0] < u0 + a + setback - 1e-6 && q[1] > v0 - setback + 1e-6 && q[1] < v0 + d + setback - 1e-6) return null; }
        if (obstacles.length) {
            const E = [toW(u0 - clear, v0 - clear), toW(u0 + a + clear, v0 - clear), toW(u0 + a + clear, v0 + d + clear), toW(u0 - clear, v0 + d + clear)];
            for (const O of obstacles) if (polyHit(E, O)) return null;
        }
        return C;
    };
    let best = [];
    for (const ou of [0, 0.25, 0.5, 0.75]) {
        for (const ov of [0, 1 / 3, 2 / 3]) {
            const list = [];
            for (let v0 = vmin + setback + ov * pitch - pitch; v0 + d <= vmax - setback + 1e-6; v0 += pitch) {
                if (v0 < vmin + setback - 1e-6) continue;
                for (let u0 = umin + setback + ou * step - step; u0 + a <= umax - setback + 1e-6; u0 += step) {
                    if (u0 < umin + setback - 1e-6) continue;
                    const C = valid(u0, v0);
                    if (!C) continue;
                    const c = toW(u0 + a / 2, v0 + d / 2);
                    list.push({ key: c[0].toFixed(1) + ',' + c[1].toFixed(1), c, corners: C, front: v0 });
                }
            }
            if (list.length > best.length) best = list;
        }
    }
    S.fits = best.length;
    S.panels = best;
    const want = targetPanels();
    if (!want || best.length <= want) { S.chosen = new Set(best.map((p) => p.key)); return; }
    // Pick the sunniest spots: away from the shadows of tanks, rooms and trees (they fall mostly
    // to the north, and to the west / east in the morning / evening), then whole rows, left to right.
    const shade = (p) => S.obs.reduce((t, o) => {
        const h = Math.max(0, obsTop(o)); if (h < 0.05) return t;
        const dx = p.c[0] - o.x, dy = p.c[1] - o.y, reach = Math.max(o.w, o.d) / 2 + 2 * h;
        const dist = Math.hypot(dx, dy); if (dist > reach) return t;
        return t + (1 - dist / reach) * (dy > -0.5 ? 2 : 0.6);
    }, 0);
    const order = best.map((p) => ({ p, s: Math.round(shade(p) * 2) / 2 }))
        .sort((x, y) => x.s - y.s || x.p.front - y.p.front || dot(x.p.c, r) - dot(y.p.c, r));
    S.chosen = new Set(order.slice(0, want).map((x) => x.p.key));
}
/** Panels needed for the system size: kW × 1000 ÷ watt, rounded to the nearest whole panel (at least 1). */
function targetPanels() {
    const kw = +S.target, w = +S.p.watt;
    return kw > 0 && w > 0 ? Math.max(1, Math.round((kw * 1000) / w)) : 0;
}
function targetNote() {
    const el = $('pTargetNote'); if (!el) return;
    const n = targetPanels();
    if (!n) { el.innerHTML = 'Empty = fill the roof'; el.className = 'small text-muted'; return; }
    const exact = (+S.target * 1000) / +S.p.watt, short = S.fits != null && S.fits < n;
    el.innerHTML = `${(+S.target * 1000).toLocaleString('en-IN')} ÷ ${S.p.watt} W = ${exact.toFixed(2)} → <b>${n} panels</b> = ${((n * S.p.watt) / 1000).toFixed(2)} kW`
        + (short ? `<br><span class="text-danger">Roof fits only ${S.fits}</span>` : '')
        + (activePanels().length !== n && !short ? `<br><span class="text-warning-emphasis">Placed now: ${activePanels().length}</span>` : '');
    el.className = 'small';
}
/** Placed panels: the automatic pick (all spots without a system size) plus spots the user added, minus the ones removed. */
const activePanels = () => S.panels.filter((p) => (S.chosen.has(p.key) || S.added.has(p.key)) && !S.removed.has(p.key));

// ------------------------------------------------------------------ 2D plan
const NS = 'http://www.w3.org/2000/svg';
const svg = document.createElementNS(NS, 'svg');
$('plan').appendChild(svg);
const el = (tag, attrs = {}, parent = svg) => { const e = document.createElementNS(NS, tag); for (const k in attrs) e.setAttribute(k, attrs[k]); parent.appendChild(e); return e; };
const ptsAttr = (pts) => pts.map((q) => q[0].toFixed(3) + ',' + (-q[1]).toFixed(3)).join(' ');
let view = null;

/** Fit the plan to the roof (with room around it to see the photo), or to the whole photo. */
function fitView(whole = false) {
    const all = S.roof.pts.concat(...S.obs.map(obsPoly), whole ? bgCorners() : []);
    const xs = all.map((q) => q[0]), ys = all.map((q) => q[1]), m = whole ? 3 : 6;
    const x0 = Math.min(...xs) - m, x1 = Math.max(...xs) + m, y0 = Math.min(...ys) - m, y1 = Math.max(...ys) + m;
    view = [x0, -y1, x1 - x0, y1 - y0];
    svg.setAttribute('viewBox', view.join(' '));
    svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
}
/** Zoom the plan by f around a plan point (default: the middle). */
function zoomPlan(f, at) {
    if (!view) fitView();
    const [x, y, w, h] = view, c = at ? [at[0], -at[1]] : [x + w / 2, y + h / 2];
    const nw = Math.max(4, Math.min(400, w * f)), k = nw / w;
    view = [c[0] - (c[0] - x) * k, c[1] - (c[1] - y) * k, nw, h * k];
    svg.setAttribute('viewBox', view.join(' ')); renderPlan();
}
/** Plan metres per screen pixel. */
function planScale() { const r = svg.getBoundingClientRect(); return Math.max(view[2] / (r.width || 1), view[3] / (r.height || 1)); }

function heatColour(loss) {
    if (loss == null) return null;
    const t = Math.max(0, Math.min(1, loss / 30));
    const h = 130 - 130 * t;
    return `hsl(${Math.round(h)}, 75%, 42%)`;
}

function renderPlan() {
    if (!view) fitView();
    svg.innerHTML = '';
    const [vx, vy, vw, vh] = view;
    const defs = el('defs');
    const clip = el('clipPath', { id: 'roofClip' }, defs);
    if (S.roof.pts.length >= 3) el('polygon', { points: ptsAttr(S.roof.pts) }, clip);
    // top-view photo
    const bgOn = S.bg && !S.bg.hidden && bgUrl();
    $('plan').classList.toggle('has-bg', !!bgOn);
    if (bgOn) {
        const b = S.bg;
        el('image', { href: bgUrl(), x: 0, y: 0, width: b.w, height: b.h, preserveAspectRatio: 'none', class: 'bg-photo', opacity: b.opacity ?? 0.75,
            transform: `translate(${b.cx} ${-b.cy}) rotate(${-(b.rot || 0)}) scale(${b.mpp}) translate(${-b.w / 2} ${-b.h / 2})` });
    }
    // grid (1 m, every 5 m darker)
    const g = el('g', { class: 'grid' });
    for (let x = Math.floor(vx); x <= vx + vw; x++) el('line', { x1: x, y1: vy, x2: x, y2: vy + vh, class: x % 5 ? '' : 'major' }, g);
    for (let y = Math.floor(vy); y <= vy + vh; y++) el('line', { x1: vx, y1: y, x2: vx + vw, y2: y, class: y % 5 ? '' : 'major' }, g);
    // roof
    if (S.roof.pts.length >= 3) el('polygon', { points: ptsAttr(S.roof.pts), class: 'roof' });
    const rs = S.roof.pts.length >= 3 ? roofShape() : null;
    if (rs) rs.planes.forEach((pl) => { if (pl.face.length > 2) el('polygon', { points: ptsAttr(pl.face), class: 'roof-face' + (pl === panelFace() ? ' on' : '') }); });
    // shadows at the chosen month / time
    const sp = curSun();
    if (sp.alt > 1 && S.roof.pts.length >= 3) {
        const st = shadowStep(sp.alt, sp.az);
        const sh = el('g', { 'clip-path': 'url(#roofClip)' });
        const off = (q, h) => [q[0] + st[0] * h, q[1] + st[1] * h];
        const par = +S.roof.parapet || 0;
        if (par > 0) S.roof.pts.forEach((q, i) => { const n = S.roof.pts[(i + 1) % S.roof.pts.length]; el('polygon', { points: ptsAttr(hull([q, n, off(q, par), off(n, par)])), class: 'shadow' }, sh); });
        S.obs.forEach((o) => { const top = obsTop(o); if (top <= 0) return; const P = obsPoly(o); el('polygon', { points: ptsAttr(hull(P.concat(P.map((q) => off(q, top))))), class: 'shadow' }, sh); });
        const { rise } = panelDims(), front = +S.p.front || 0;
        activePanels().forEach((p) => {
            const [c0, c1, c2, c3] = p.corners;
            el('polygon', { points: ptsAttr(hull([off(c0, front), off(c1, front), off(c2, front + rise), off(c3, front + rise)])), class: 'shadow' }, sh);
        });
    }
    // panels
    const heat = $('heatOn').checked && S.sim && !S.sim.stale;
    S.panels.forEach((p) => {
        const off = S.removed.has(p.key) || !(S.chosen.has(p.key) || S.added.has(p.key));
        const e = el('polygon', { points: ptsAttr(p.corners), class: 'panel' + (off ? ' off' : ''), 'data-panel': p.key });
        if (off) e.appendChild(document.createElementNS(NS, 'title')).textContent = 'Free spot: click to put a panel here';
        if (heat && !off) { const c = heatColour(S.sim.perPanel[p.key]); if (c) e.style.fill = c; }
    });
    // obstacles
    S.obs.forEach((o) => {
        const P = obsPoly(o), keep = o.type === 'shape' && o.kind === 'keep';
        el('polygon', { points: ptsAttr(P), class: 'obs' + (o.type === 'tree' ? ' tree' : '') + (o.type === 'shape' ? ' shape' : '') + (keep ? ' keep' : '') + (S.selected === o.id ? ' sel' : ''), 'data-obs': o.id });
        const t = el('text', { x: o.x, y: -o.y, 'text-anchor': 'middle', 'dominant-baseline': 'middle', class: 'obs-label' });
        t.textContent = o.type === 'shape' ? (keep ? 'keep free' : (SHAPE_KINDS[o.kind] || SHAPE_KINDS.other)[0].split(' (')[0] + ' ' + o.h + ' m') : o.h + ' m';
        if (o.type === 'shape' && S.selected === o.id && INIT.canEdit && S.mode !== 'draw') o.pts.forEach((q, i) => el('circle', { cx: q[0], cy: -q[1], r: 0.2, class: 'vh ovh', 'data-ov': i }));
    });
    // roof corners + edge lengths
    if (S.mode !== 'draw' && INIT.canEdit) {
        S.roof.pts.forEach((q, i) => {
            const n = S.roof.pts[(i + 1) % S.roof.pts.length];
            const L = Math.hypot(n[0] - q[0], n[1] - q[1]);
            const mid = [(q[0] + n[0]) / 2, (q[1] + n[1]) / 2], c = centroid(S.roof.pts);
            const away = [mid[0] - c[0], mid[1] - c[1]], k = 0.6 / (Math.hypot(...away) || 1);
            const t = el('text', { x: mid[0] + away[0] * k, y: -(mid[1] + away[1] * k), 'text-anchor': 'middle', 'dominant-baseline': 'middle', class: 'edge-label', 'data-edge': i });
            t.textContent = L.toFixed(2) + ' m';
        });
        S.roof.pts.forEach((q, i) => el('circle', { cx: q[0], cy: -q[1], r: 0.28, class: 'vh', 'data-vertex': i }));
    }
    // outline being drawn
    if (S.mode === 'draw' && S.drawPts.length) {
        el('polyline', { points: ptsAttr(S.drawPts), class: S.drawFor === 'obs' ? 'obs drawing' : 'roof drawing', fill: 'none' });
        S.drawPts.forEach((q) => el('circle', { cx: q[0], cy: -q[1], r: 0.18, class: 'draw-pt' }));
    }
    // scale being set on the photo
    if (S.mode === 'scale' && S.scalePts.length) {
        if (S.scalePts.length === 2) el('line', { x1: S.scalePts[0][0], y1: -S.scalePts[0][1], x2: S.scalePts[1][0], y2: -S.scalePts[1][1], class: 'scale-line' });
        S.scalePts.forEach((q) => el('circle', { cx: q[0], cy: -q[1], r: 0.2, class: 'scale-pt' }));
    }
    // north arrow + scale
    const nx = vx + vw - 1.2, ny = vy + 1.4;
    el('path', { d: `M${nx},${ny - 0.9} l0.4,1.2 l-0.4,-0.35 l-0.4,0.35z`, fill: '#ef4444' });
    const nt = el('text', { x: nx, y: ny + 0.9, 'text-anchor': 'middle', class: 'north' }); nt.textContent = 'N';
    const sx = vx + 0.8, sy = vy + vh - 0.8;
    el('line', { x1: sx, y1: sy, x2: sx + 5, y2: sy, stroke: '#475569', 'stroke-width': 0.08 });
    const sc = el('text', { x: sx + 2.5, y: sy - 0.3, 'text-anchor': 'middle', class: 'scale' }); sc.textContent = '5 m';
}

// --- plan interaction
function toPlan(evt) {
    const pt = svg.createSVGPoint(); pt.x = evt.clientX; pt.y = evt.clientY;
    const w = pt.matrixTransform(svg.getScreenCTM().inverse());
    const snap = (v) => Math.round(v / 0.05) * 0.05;
    return [snap(w.x), snap(-w.y)];
}
let drag = null, pan = null, panned = false;
svg.addEventListener('wheel', (e) => { e.preventDefault(); zoomPlan(e.deltaY > 0 ? 1.2 : 1 / 1.2, toPlan(e)); }, { passive: false });
// drag on an empty spot moves the plan (and the photo with it); a short click still works as a click
svg.addEventListener('pointerdown', (e) => {
    const t = e.target;
    if (S.mode === 'movebg' || t.dataset.vertex !== undefined || t.dataset.obs !== undefined || t.dataset.ov !== undefined) return;
    pan = { x: e.clientX, y: e.clientY, v: view.slice(), k: planScale(), id: e.pointerId }; panned = false;
});
svg.addEventListener('pointermove', (e) => {
    if (!pan || drag) return;
    const dx = e.clientX - pan.x, dy = e.clientY - pan.y;
    if (!panned && Math.hypot(dx, dy) < 5) return;
    if (!panned) { panned = true; svg.setPointerCapture(pan.id); svg.classList.add('panning'); }
    view = [pan.v[0] - dx * pan.k, pan.v[1] - dy * pan.k, pan.v[2], pan.v[3]];
    svg.setAttribute('viewBox', view.join(' ')); renderPlan();
});
const endPan = () => { if (pan) { pan = null; svg.classList.remove('panning'); if (panned) setTimeout(() => { panned = false; }, 0); } };
svg.addEventListener('pointerup', endPan); svg.addEventListener('pointercancel', endPan);
svg.addEventListener('pointerdown', (e) => {
    if (!INIT.canEdit) return;
    const t = e.target;
    if (S.mode === 'draw' || S.mode === 'scale') return;
    if (S.mode === 'movebg' && S.bg) { const p = toPlan(e); drag = { kind: 'bg', dx: S.bg.cx - p[0], dy: S.bg.cy - p[1] }; svg.setPointerCapture(e.pointerId); e.preventDefault(); return; }
    if (t.dataset.vertex !== undefined) { drag = { kind: 'v', i: +t.dataset.vertex }; svg.setPointerCapture(e.pointerId); e.preventDefault(); }
    else if (t.dataset.ov !== undefined) { drag = { kind: 'ov', o: S.obs.find((x) => x.id === S.selected), i: +t.dataset.ov }; svg.setPointerCapture(e.pointerId); e.preventDefault(); }
    else if (t.dataset.obs !== undefined) {
        const o = S.obs.find((x) => x.id === +t.dataset.obs); S.selected = o.id;
        const p = toPlan(e); drag = { kind: 'o', o, dx: o.x - p[0], dy: o.y - p[1] }; svg.setPointerCapture(e.pointerId); renderObsList(); renderPlan(); e.preventDefault();
    }
});
svg.addEventListener('pointermove', (e) => {
    if (!drag) return;
    const p = toPlan(e);
    if (drag.kind === 'bg') { S.bg.cx = +(p[0] + drag.dx).toFixed(2); S.bg.cy = +(p[1] + drag.dy).toFixed(2); S.dirty = true; renderPlan(); return; }
    if (drag.kind === 'v') S.roof.pts[drag.i] = p;
    else if (drag.kind === 'ov') { if (!drag.o) return; drag.o.pts[drag.i] = p; shapeSync(drag.o); }
    else if (drag.o.type === 'shape') {   // move the whole drawn shape
        const nx = p[0] + drag.dx, ny = p[1] + drag.dy, dx = nx - drag.o.x, dy = ny - drag.o.y;
        drag.o.pts = drag.o.pts.map((q) => [+(q[0] + dx).toFixed(2), +(q[1] + dy).toFixed(2)]); shapeSync(drag.o);
    }
    else { drag.o.x = +(p[0] + drag.dx).toFixed(2); drag.o.y = +(p[1] + drag.dy).toFixed(2); }
    changed({ geometry: true, quick: true });
});
svg.addEventListener('pointerup', () => { if (drag) { const k = drag.kind; drag = null; if (k === 'bg') { clearTimeout(rebuildTimer); rebuildTimer = setTimeout(build3d, 50); } else changed({ geometry: true }); } });
svg.addEventListener('click', (e) => {
    if (!INIT.canEdit || panned) return;
    const t = e.target;
    if (S.mode === 'scale') { scaleClick(toPlan(e)); return; }
    if (S.mode === 'draw') {
        const p = toPlan(e);
        if (S.drawPts.length >= 3 && Math.hypot(p[0] - S.drawPts[0][0], p[1] - S.drawPts[0][1]) < 0.5) return finishDraw();
        S.drawPts.push(p); renderPlan(); drawBar(); return;
    }
    if (t.dataset.panel) { // click a panel to take it away, click a free spot to put one there
        const k = t.dataset.panel, on = (S.chosen.has(k) || S.added.has(k)) && !S.removed.has(k);
        if (on) { if (S.added.has(k)) S.added.delete(k); else S.removed.add(k); }
        else if (S.removed.has(k)) S.removed.delete(k); else S.added.add(k);
        changed({ panels: true });
    }
    else if (t.dataset.edge !== undefined) {
        const i = +t.dataset.edge, P = S.roof.pts, q = P[i], n = P[(i + 1) % P.length];
        const L = Math.hypot(n[0] - q[0], n[1] - q[1]);
        const v = parseFloat(prompt('Length of this edge in metres', L.toFixed(2)));
        if (Number.isFinite(v) && v > 0.3) { P[(i + 1) % P.length] = [q[0] + ((n[0] - q[0]) / L) * v, q[1] + ((n[1] - q[1]) / L) * v]; view = null; changed({ geometry: true }); }
    } else if (t.dataset.obs === undefined && S.selected !== null) { S.selected = null; renderObsList(); renderPlan(); }
});
svg.addEventListener('dblclick', () => { if (S.mode === 'draw' && S.drawPts.length >= 3) finishDraw(); });
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && S.mode !== 'select') { S.mode = 'select'; S.drawPts = []; S.drawFor = 'roof'; S.scalePts = []; $('plan').classList.remove('move-bg'); hint(''); renderPlan(); drawBar(); }
    if (S.mode === 'draw' && e.key === 'Enter' && S.drawPts.length >= 3 && document.activeElement === document.body) { e.preventDefault(); finishDraw(); return; }
    if (S.mode === 'draw' && (e.key === 'Backspace' || (e.key === 'z' && (e.ctrlKey || e.metaKey))) && document.activeElement === document.body) { e.preventDefault(); S.drawPts.pop(); renderPlan(); drawBar(); return; }
    if ((e.key === 'Delete' || e.key === 'Backspace') && S.selected !== null && document.activeElement === document.body) { S.obs = S.obs.filter((o) => o.id !== S.selected); S.selected = null; changed({ geometry: true }); }
});
function finishDraw() {
    const pts = polyArea(S.drawPts) < 0 ? S.drawPts.slice().reverse() : S.drawPts.slice();
    if (S.drawFor === 'obs') {
        if (pts.length >= 3 && Math.abs(polyArea(pts)) > 0.04) {
            const o = shapeSync({ id: nextObsId++, type: 'shape', kind: 'other', pts: pts.map((q) => [+q[0].toFixed(2), +q[1].toFixed(2)]), h: SHAPE_KINDS.other[1], rot: 0 });
            S.obs.push(o); S.selected = o.id;
        }
        S.drawPts = []; S.mode = 'select'; S.drawFor = 'roof'; hint(''); changed({ geometry: true }); drawBar();
        return;
    }
    if (pts.length >= 3) S.roof.pts = pts;
    S.drawPts = []; S.mode = 'select'; hint(''); view = null; changed({ geometry: true }); drawBar();
}
function hint(t) { $('modeHint').textContent = t; }

// ------------------------------------------------------------------ obstacles list
const OBS_DEFAULT = { tank: { w: 1.2, d: 1.2, h: 2.0 }, room: { w: 3, d: 3, h: 2.8 }, tree: { w: 4, d: 4, h: 9 } };
const OBS_NAME = { tank: 'Water tank', room: 'Staircase room', tree: 'Tree / pole', shape: 'Drawn obstacle' };
/** What a drawn shape is, and its usual height above the roof (m). "Keep free" casts no shadow but keeps panels off (walkway, access). */
const SHAPE_KINDS = { other: ['Obstacle', 1.0], heater: ['Solar water heater', 1.6], ac: ['AC outdoor unit', 0.9], tankstand: ['Tank on a stand', 2.5], slab: ['Raised slab / headroom', 0.6],
    duct: ['Skylight / duct / vent', 0.5], dish: ['Dish antenna / mast', 1.5], keep: ['Keep-free area (walkway)', 0] };
if ($('btnDrawObs')) $('btnDrawObs').addEventListener('click', () => {
    switchView('plan'); S.mode = 'draw'; S.drawFor = 'obs'; S.drawPts = []; S.selected = null;
    renderPlan(); drawBar();
    hint('Click the corners of the obstacle, then the first corner (or Finish). Choose what it is and its height in the list.');
});
document.querySelectorAll('[data-add]').forEach((b) => b.addEventListener('click', () => {
    const type = b.dataset.add, c = centroid(S.roof.pts), d = OBS_DEFAULT[type];
    const xs = S.roof.pts.map((q) => q[0]), ys = S.roof.pts.map((q) => q[1]);
    const x0 = Math.min(...xs), x1 = Math.max(...xs), y1 = Math.max(...ys);
    // Staircase room in the north-east corner, tanks along the north edge from the west, trees beside the building.
    const n = S.obs.filter((o) => o.type === type).length;
    const pos = type === 'tree' ? [x1 + 2.5, c[1] - n * 4]
        : type === 'room' ? [x1 - d.w / 2 - 0.6 - n * (d.w + 0.5), y1 - d.d / 2 - 0.6]
        : [x0 + 1.4 + n * 1.6, y1 - 1.4];
    if (!inside(pos, S.roof.pts) && type !== 'tree') { pos[0] = c[0]; pos[1] = c[1]; }
    const o = { id: nextObsId++, type, x: +pos[0].toFixed(2), y: +pos[1].toFixed(2), w: d.w, d: d.d, h: d.h, rot: 0 };
    S.obs.push(o); S.selected = o.id; view = null; changed({ geometry: true });
}));
function renderObsList() {
    const box = $('obsList'); box.innerHTML = '';
    if (!S.obs.length) { box.innerHTML = '<div class="text-muted">Nothing added. Water tanks, staircase rooms and trees cast shadows; <b>Draw obstacle</b> for any other shape (water heater, AC unit, slab, walkway to keep free).</div>'; return; }
    const head = document.createElement('div'); head.className = 'obs-row text-muted'; head.innerHTML = '<span></span><span>W m</span><span>D m</span><span>H m</span><span></span>'; box.appendChild(head);
    S.obs.forEach((o) => {
        const row = document.createElement('div'); row.className = 'obs-row' + (S.selected === o.id ? ' sel' : '');
        const round = o.type !== 'room' && o.type !== 'shape', shape = o.type === 'shape';
        const name = shape ? `<select class="form-select form-select-sm py-0 d-inline-block w-auto" data-kind title="What is it?">${Object.entries(SHAPE_KINDS).map(([k, [n]]) => `<option value="${k}" ${o.kind === k ? 'selected' : ''}>${n}</option>`).join('')}</select>`
            : OBS_NAME[o.type] + (o.type === 'tree' ? ' <span class="text-muted">(from ground)</span>' : '');
        row.innerHTML = `<span>${name}</span>
            <input type="number" step="0.1" min="0.2" class="form-control" data-k="w" value="${o.w}" title="${shape ? 'Width (drag its corners on the plan)' : round ? 'Diameter' : 'Width'}" ${shape ? 'disabled' : ''}>
            <input type="number" step="0.1" min="0.2" class="form-control" data-k="d" value="${o.d}" ${round || shape ? 'disabled' : ''} title="Depth">
            <input type="number" step="0.1" min="${shape ? 0 : 0.1}" class="form-control" data-k="h" value="${o.h}" title="Height above the roof">
            <button type="button" class="btn btn-sm btn-link text-danger p-0" title="Remove"><i class="bi bi-x-lg"></i></button>`;
        if (shape) row.querySelector('[data-kind]').addEventListener('change', (e) => { o.kind = e.target.value; o.h = SHAPE_KINDS[o.kind][1]; changed({ geometry: true }); });
        row.querySelectorAll('input').forEach((inp) => inp.addEventListener('change', () => {
            const v = parseFloat(inp.value); if (!(v > 0) && !(shape && v === 0)) return;
            o[inp.dataset.k] = v; if (round && inp.dataset.k === 'w') o.d = v; changed({ geometry: true });
        }));
        row.querySelector('button').addEventListener('click', () => { S.obs = S.obs.filter((x) => x !== o); changed({ geometry: true }); });
        row.addEventListener('click', () => { if (S.selected !== o.id) { S.selected = o.id; renderObsList(); renderPlan(); } });
        if (!INIT.canEdit) row.querySelectorAll('input,button').forEach((x) => { x.disabled = true; });
        box.appendChild(row);
    });
}

// ------------------------------------------------------------------ settings form
const sel = $('pSel');
INIT.panels.forEach((p) => { const o = new Option(`${p.name}`, p.id); o.dataset.watt = p.watt; sel.add(o); });
sel.add(new Option('Custom panel…', ''));
function dimsForWatt(w) { return w >= 500 ? [2.278, 1.134] : w >= 400 ? [1.722, 1.134] : [1.65, 0.992]; }
function loadForm(first = false) {
    if (first) { $('dLat').value = INIT.latitude ?? ''; $('dLng').value = INIT.longitude ?? ''; }
    $('rH').value = S.roof.h; $('rPar').value = S.roof.parapet; showFloors(); if (typeof showRoofType === 'function' && $('rType')) showRoofType();
    sel.value = S.p.itemId ? String(S.p.itemId) : '';
    $('pTarget').value = S.target || '';
    $('pWatt').value = S.p.watt; $('pLen').value = S.p.len; $('pWid').value = S.p.wid; $('pOrient').value = S.p.orient;
    $('pTilt').value = S.p.tilt; $('pFront').value = S.p.front; $('pSetback').value = S.p.setback; $('pClear').value = S.p.clear;
    $('pGapAuto').checked = !!S.p.gapAuto; $('pGap').value = (+rowGap()).toFixed(2); $('pGap').disabled = !!S.p.gapAuto;
    const az = $('pAz'); if (![...az.options].some((o) => +o.value === +S.p.az)) az.add(new Option(S.p.az + '°', S.p.az)); az.value = String(S.p.az);
    $('sunMonth').value = S.sun.month; $('sunHour').value = S.sun.hour;
}
sel.addEventListener('change', () => {
    const o = sel.selectedOptions[0];
    S.p.itemId = sel.value ? +sel.value : null;
    if (o && o.dataset.watt) { S.p.watt = +o.dataset.watt; [S.p.len, S.p.wid] = dimsForWatt(S.p.watt); $('pWatt').value = S.p.watt; $('pLen').value = S.p.len; $('pWid').value = S.p.wid; }
    changed({ geometry: true });
});
const num = (id, fn) => $(id).addEventListener('change', () => { const v = parseFloat($(id).value); if (Number.isFinite(v) && fn(v) !== false) changed({ geometry: true }); });
$('pTarget').addEventListener('change', () => {
    let v = parseFloat($('pTarget').value);
    if ($('pTarget').value !== '' && v > 100 && v <= 500000) { $('pTarget').value = v = v / 1000; } // typed watts (3000) → 3 kW
    S.target = Number.isFinite(v) && v > 0 ? v : null; S.removed.clear(); S.added.clear(); changed({ geometry: true });
});
num('rH', (v) => { S.roof.h = Math.max(2, v); showFloors(); });
/** Floors follow the height (about 3.1 m a floor, as the 3D house draws them); choosing floors sets the height. */
function showFloors() { const f = Math.min(5, Math.max(1, Math.round((+S.roof.h || 6) / 3.1))); const s = $('rFloors'); if (s) s.value = String(f); }
if ($('rFloors')) $('rFloors').addEventListener('change', () => { S.roof.h = +(+$('rFloors').value * 3.2).toFixed(1); $('rH').value = S.roof.h; changed({ geometry: true }); });
num('rPar', (v) => { S.roof.parapet = Math.max(0, v); });
// roof shape
function showRoofType() {
    const t = S.roof.type || 'flat', sh = roofShape();
    if (!$('rType')) return;
    $('rType').value = t; $('rPitch').value = S.roof.pitch || 15;
    $('rSlopeRow').hidden = t === 'flat';
    $('rRidge').hidden = t !== 'gable'; $('rSlopeAz').closest('div').hidden = t !== 'shed';
    $('rSlopeAz').value = String(Math.round(((+S.roof.slopeAz || 180) % 360) / 45) * 45 % 360);
    const f = $('rFace'); f.innerHTML = '<option value="">Best for the sun</option>' + (sh ? sh.planes.map((pl, i) => pl.area > 2 ? `<option value="${i}">${COMPASS8[Math.round(pl.az / 45) % 8]} face · ${pl.area.toFixed(0)} m²</option>` : '').join('') : '');
    f.value = Number.isInteger(S.roof.face) ? String(S.roof.face) : '';
    $('rNote').textContent = t !== 'flat' && sh && sh.type !== t ? 'This outline is not a simple shape, so it is shown with one slope. Use a 4-sided outline for gable / hip.' : '';
    ['pTilt', 'pAz', 'pFront'].forEach((id) => { $(id).disabled = !!sh; });
    $('rPar').disabled = !!sh;
}
const COMPASS8 = ['North', 'North-east', 'East', 'South-east', 'South', 'South-west', 'West', 'North-west'];
if ($('rType')) {
    $('rType').addEventListener('change', () => { S.roof.type = $('rType').value; if (S.roof.type !== 'flat') { S.roof.pitch = S.roof.pitch || 15; S.roof.parapet = 0; $('rPar').value = 0; } else { S.p.front = 0.6; S.p.gapAuto = true; } S.roof.face = null; S.removed.clear(); S.added.clear(); changed({ geometry: true }); loadForm(); showRoofType(); });
    num('rPitch', (v) => { S.roof.pitch = Math.max(1, Math.min(45, v)); setTimeout(() => loadForm(), 0); });
    $('rSlopeAz').addEventListener('change', () => { S.roof.slopeAz = +$('rSlopeAz').value; S.roof.face = null; changed({ geometry: true }); loadForm(); showRoofType(); });
    $('rRidge').addEventListener('click', () => { S.roof.ridge = !S.roof.ridge; S.roof.face = null; changed({ geometry: true }); loadForm(); showRoofType(); });
    $('rFace').addEventListener('change', () => { S.roof.face = $('rFace').value === '' ? null : +$('rFace').value; S.removed.clear(); S.added.clear(); changed({ geometry: true }); loadForm(); });
}
num('pWatt', (v) => {
    if (v < 50 || v > 1000) { // someone typed the system size (e.g. 5 for 5 kW) instead of one panel's watts
        alert('Watt is the rating of ONE panel, for example 545 or 630 – not the system size.\n\nThe system size is worked out for you: panels × watt ÷ 1000 (e.g. 30 × 630 W = 18.9 kW). To make a smaller system, remove panels on the plan or draw a smaller area.');
        $('pWatt').value = S.p.watt; return false;
    }
    S.p.watt = v;
});
num('pLen', (v) => { S.p.len = Math.max(0.5, v); });
num('pWid', (v) => { S.p.wid = Math.max(0.5, v); });
num('pTilt', (v) => { S.p.tilt = Math.max(0, Math.min(60, v)); fetchYield(); facingCompare(); });
num('pFront', (v) => { S.p.front = Math.max(0, v); });
num('pSetback', (v) => { S.p.setback = Math.max(0, v); });
num('pClear', (v) => { S.p.clear = Math.max(0, v); });
num('pGap', (v) => { S.p.gap = Math.max(0, v); });
$('pOrient').addEventListener('change', () => { S.p.orient = $('pOrient').value; changed({ geometry: true }); });
$('pAz').addEventListener('change', () => { S.p.az = +$('pAz').value; fetchYield(); changed({ geometry: true }); facingCompare(); });
$('pGapAuto').addEventListener('change', () => { S.p.gapAuto = $('pGapAuto').checked; $('pGap').disabled = S.p.gapAuto; changed({ geometry: true }); });
$('btnRefill').addEventListener('click', () => { S.removed.clear(); S.added.clear(); changed({ geometry: true }); });
['dLat', 'dLng'].forEach((id) => $(id).addEventListener('change', () => { fetchYield(); changed({ geometry: true }); }));
$('shapeRect').addEventListener('click', () => { S.roof.pts = rectPts(+$('rW').value || 12, +$('rD').value || 10); view = null; changed({ geometry: true }); });
$('shapeL').addEventListener('click', () => { S.roof.pts = lShapePts(+$('rW').value || 12, +$('rD').value || 10); view = null; changed({ geometry: true }); });
$('btnDraw').addEventListener('click', () => {
    switchView('plan'); S.mode = 'draw'; S.drawFor = 'roof'; S.drawPts = [];
    fitView(); renderPlan(); drawBar();
    hint('Click the roof corners, then the first corner (or Finish). Drag to move the photo, wheel or + / − to zoom.');
});
/** Buttons on the plan while drawing: undo the last corner, start again, finish, cancel. */
function drawBar() {
    const bar = $('drawBar'); if (!bar) return;
    bar.hidden = S.mode !== 'draw';
    $('drawUndo').disabled = !S.drawPts.length; $('drawReset').disabled = !S.drawPts.length; $('drawDone').disabled = S.drawPts.length < 3;
}
if ($('drawBar')) {
    $('drawUndo').addEventListener('click', () => { S.drawPts.pop(); renderPlan(); drawBar(); });
    $('drawReset').addEventListener('click', () => { S.drawPts = []; renderPlan(); drawBar(); });
    $('drawDone').addEventListener('click', () => finishDraw());
    $('drawCancel').addEventListener('click', () => { S.mode = 'select'; S.drawFor = 'roof'; S.drawPts = []; hint(''); renderPlan(); drawBar(); });
}
if ($('zoomBar')) {
    $('zoomIn').addEventListener('click', () => zoomPlan(1 / 1.4));
    $('zoomOut').addEventListener('click', () => zoomPlan(1.4));
    $('zoomRoof').addEventListener('click', () => { fitView(); renderPlan(); });
    $('zoomAll').addEventListener('click', () => { fitView(true); renderPlan(); });
}
const rotate = (deg) => {
    const c = centroid(S.roof.pts), k = Math.cos(deg * D2R), s = Math.sin(deg * D2R);
    const rot = ([x, y]) => [c[0] + (x - c[0]) * k - (y - c[1]) * s, c[1] + (x - c[0]) * s + (y - c[1]) * k];
    S.roof.pts = S.roof.pts.map(rot);
    S.obs.forEach((o) => { if (o.type === 'shape') { o.pts = o.pts.map(rot); shapeSync(o); return; } [o.x, o.y] = rot([o.x, o.y]); o.rot = ((o.rot || 0) + deg) % 360; });
    view = null; changed({ geometry: true });
};
$('btnRotL').addEventListener('click', () => rotate(1));
$('btnRotR').addEventListener('click', () => rotate(-1));
$('btnLocate').addEventListener('click', () => {
    if (!navigator.geolocation) return alert('This browser cannot share its location.');
    $('btnLocate').disabled = true;
    navigator.geolocation.getCurrentPosition((pos) => {
        $('dLat').value = pos.coords.latitude.toFixed(6); $('dLng').value = pos.coords.longitude.toFixed(6);
        $('btnLocate').disabled = false; fetchYield(); changed({ geometry: true });
    }, (err) => { $('btnLocate').disabled = false; alert('Location not available: ' + err.message); }, { enableHighAccuracy: true, timeout: 15000 });
});
$('heatOn').addEventListener('change', () => { renderPlan(); build3d(); });

// sun controls
function sunLabel() {
    const sp = curSun();
    $('sunLabel').textContent = `${dayName(curDay())} · ${hhmm(toClock(+S.sun.hour))} IST · sun ${sp.alt > 0 ? Math.round(sp.alt) + '° high' : 'below horizon'}`;
}
$('sunMonth').addEventListener('change', () => { S.sun.month = +$('sunMonth').value; S.sun.day = MONTH_START[S.sun.month] + 21; sunLabel(); renderPlan(); updateSun(); });
if ($('sunPathChk')) { $('sunPathChk').checked = S.house.tools.paths; $('sunPathChk').addEventListener('change', () => { S.house.tools.paths = $('sunPathChk').checked; updateSun(); }); }
$('sunHour').addEventListener('input', () => { S.sun.hour = +$('sunHour').value; sunLabel(); renderPlan(); updateSun(); });
let playTimer = null;
$('btnPlay').addEventListener('click', () => {
    if (playTimer) { clearInterval(playTimer); playTimer = null; $('btnPlay').innerHTML = '<i class="bi bi-play-fill"></i> Play day'; return; }
    $('btnPlay').innerHTML = '<i class="bi bi-pause-fill"></i> Pause';
    if (+S.sun.hour >= 18.4) S.sun.hour = 5.6;
    playTimer = setInterval(() => {                       // smooth: sunrise to sunset in about 15 seconds
        S.sun.hour = +S.sun.hour + 0.05; if (S.sun.hour > 18.6) S.sun.hour = 5.6;
        $('sunHour').value = S.sun.hour; sunLabel(); if (!$('view3d') || $('view3d').hidden) renderPlan(); updateSun();
    }, 60);
});

// ------------------------------------------------------------------ change handling
let rebuildTimer = null;
function changed({ geometry = false, panels = false, quick = false } = {}) {
    S.dirty = true;
    if (geometry) layout();
    if (geometry || panels) { if (S.sim) S.sim.stale = true; }
    if (!S.p.gapAuto) { /* keep */ } else $('pGap').value = rowGap().toFixed(2);
    renderPlan();
    if (!quick) { renderObsList(); results(); }
    clearTimeout(rebuildTimer); rebuildTimer = setTimeout(build3d, quick ? 250 : 50);
}

// ------------------------------------------------------------------ yield
let yieldTimer = null;
function fetchYield() {
    clearTimeout(yieldTimer);
    yieldTimer = setTimeout(async () => {
        const q = new URLSearchParams({ lat: $('dLat').value, lng: $('dLng').value, tilt: S.p.tilt, azimuth: S.p.az });
        try {
            const r = await fetch(INIT.urls.yield + '?' + q, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            S.yield = await r.json();
        } catch (e) { S.yield = null; }
        results();
    }, 400);
}

// ------------------------------------------------------------------ results
function computeEnergy() {
    const n = activePanels().length, kw = (n * (+S.p.watt || 0)) / 1000;
    if (!S.yield) return { n, kw, kwh: null };
    const simOk = S.sim && !S.sim.stale;
    const monthly = S.yield.monthly.map((m, i) => kw * m * (1 - (simOk ? S.sim.monthlyLoss[i] : 0) / 100));
    const kwh = monthly.reduce((a, b) => a + b, 0);
    const ideal = kw * S.yield.monthly.reduce((a, b) => a + b, 0);
    return { n, kw, kwh, monthly, loss: simOk && ideal > 0 ? (1 - kwh / ideal) * 100 : null };
}
function results() {
    const e = computeEnergy();
    $('resPanels').textContent = e.n;
    $('resKw').textContent = e.kw.toFixed(2) + ' kW';
    $('resLoss').textContent = e.loss == null ? '—' : e.loss.toFixed(1) + '%';
    $('resKwh').textContent = e.kwh == null ? '—' : Math.round(e.kwh).toLocaleString('en-IN') + ' kWh';
    $('resPerDay').innerHTML = e.kwh == null || !e.kwh ? '' : `≈ <b>${(e.kwh / 365).toFixed(1)}</b> units a day · <b>${Math.round(e.kwh / 12).toLocaleString('en-IN')}</b> units a month (1 unit = 1 kWh)`;
    targetNote();
    const y = S.yield;
    $('resYield').innerHTML = y ? `${Math.round(y.kwh_per_kwp).toLocaleString('en-IN')} kWh per kW per year · ${y.source === 'pvgis' ? 'PVGIS solar data for this location' : 'estimate from Settings (set the location for real solar data)'}` : 'Loading solar data…';
    $('simNote').textContent = S.sim && !S.sim.stale ? 'Shading analysis is up to date.' : S.sim ? 'The layout changed: run the shading analysis again (Save also runs it).' : 'Year-round sun path: shadows from tanks, rooms, trees, the parapet and other rows.';
    // monthly chart
    const box = $('resMonthly');
    if (!e.monthly) { box.innerHTML = ''; return; }
    const max = Math.max(...e.monthly, 1), W = 240, H = 90, bw = W / 12;
    box.innerHTML = `<svg class="rd-month-chart" viewBox="0 0 ${W} ${H + 14}" width="100%">${e.monthly.map((m, i) => {
        const h = (m / max) * H;
        return `<rect x="${i * bw + 2}" y="${H - h}" width="${bw - 4}" height="${h}" rx="2"><title>${MONTHS[i]}: ${Math.round(m)} kWh</title></rect><text x="${i * bw + bw / 2}" y="${H + 11}" text-anchor="middle">${MONTHS[i][0]}</text>`;
    }).join('')}</svg>`;
}

// ------------------------------------------------------------------ 3D
let R = null; // { renderer, scene, camera, controls, sun, model, casters, panelMeshes, target }
function init3d() {
    if (R) return R;
    const box = $('view3d');
    const renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.shadowMap.enabled = true; renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.toneMapping = THREE.ACESFilmicToneMapping; renderer.toneMappingExposure = 1.05;
    box.appendChild(renderer.domElement);
    const scene = new THREE.Scene();
    scene.background = skyTexture();
    scene.fog = new THREE.Fog(0xe3edf5, 140, 520);
    const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 2000);
    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = false; controls.maxPolarAngle = Math.PI * 0.49;
    const hemi = new THREE.HemisphereLight(0xdbeafe, 0x8a8468, 1.15); scene.add(hemi);
    const sun = new THREE.DirectionalLight(0xfff4e0, 2.4);
    sun.castShadow = true; sun.shadow.mapSize.set(2048, 2048); sun.shadow.bias = -0.0004; sun.shadow.normalBias = 0.02;
    scene.add(sun); scene.add(sun.target);
    const grass = grassTexture(); grass.repeat.set(300, 300);
    const ground = new THREE.Mesh(new THREE.PlaneGeometry(1200, 1200), new THREE.MeshStandardMaterial({ map: grass, roughness: 1 }));
    ground.rotation.x = -Math.PI / 2; ground.receiveShadow = true; scene.add(ground);
    const model = new THREE.Group(); scene.add(model);
    R = { renderer, scene, camera, controls, sun, hemi, model, ground, casters: [], panelMeshes: new Map(), target: new THREE.Vector3(), box, marks: [] };
    controls.addEventListener('change', render3d);
    new ResizeObserver(resize3d).observe(box);
    pickSetup();
    return R;
}
function resize3d() {
    if (!R) return;
    const w = R.box.clientWidth, h = R.box.clientHeight;
    if (!w || !h) return;
    R.renderer.setSize(w, h, false); R.camera.aspect = w / h; R.camera.updateProjectionMatrix(); render3d();
}
function render3d() { if (R) { R.renderer.render(R.scene, R.camera); placeMarks(); } }
/** Wall and roof UVs are in metres: repeat 0.5 = one texture tile every 2 m. */
function rep(t, r) { const c = t.clone(); c.repeat.set(r, r); c.needsUpdate = true; return c; }
const MAT = {
    wall: new THREE.MeshStandardMaterial({ map: rep(plasterTexture(), 0.5), roughness: 0.92 }),
    top: new THREE.MeshStandardMaterial({ map: rep(concreteTexture(), 0.35), roughness: 0.95 }),
    parapet: new THREE.MeshStandardMaterial({ color: 0xf3ecdd, roughness: 0.9 }),
    room: new THREE.MeshStandardMaterial({ map: rep(plasterTexture(), 0.5), roughness: 0.92 }),
    plinth: new THREE.MeshStandardMaterial({ color: 0x8b8378, roughness: 0.95 }),
    coping: new THREE.MeshStandardMaterial({ color: 0xd8cfbd, roughness: 0.85 }),
    tank: new THREE.MeshStandardMaterial({ color: 0x1c1f24, roughness: 0.55 }),
    trunk: new THREE.MeshStandardMaterial({ color: 0x7c5a3a, roughness: 1 }),
    leaf: new THREE.MeshStandardMaterial({ color: 0x3f7d3a, roughness: 1 }),
    panel: new THREE.MeshStandardMaterial({ color: 0x1e3a8a, roughness: 0.35, metalness: 0.25 }),
    slope: new THREE.MeshStandardMaterial({ color: 0x6b7078, roughness: 0.8, side: THREE.DoubleSide }),
    ridge: new THREE.LineBasicMaterial({ color: 0x2b2f36 }),
    plainWall: new THREE.MeshStandardMaterial({ color: 0xd9dcdf, roughness: 0.9 }),
    frame: new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.5, metalness: 0.5 }),
    keep: new THREE.MeshBasicMaterial({ color: 0x22c55e, transparent: true, opacity: 0.35, depthWrite: false }),
    obs_heater: new THREE.MeshStandardMaterial({ color: 0xe5e7eb, roughness: 0.35, metalness: 0.6 }),
    obs_ac: new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.5, metalness: 0.2 }),
    obs_tankstand: new THREE.MeshStandardMaterial({ color: 0x1c1f24, roughness: 0.55 }),
    obs_dish: new THREE.MeshStandardMaterial({ color: 0x9ca3af, roughness: 0.4, metalness: 0.6 }),
    obs_duct: new THREE.MeshStandardMaterial({ color: 0x93c5fd, roughness: 0.2, metalness: 0.3 }),
};
const v3 = (x, y, h) => new THREE.Vector3(x, h, -y);
/** Sloped roof in 3D: one mesh per face (satellite photo on it when shown), wall infill up to the roof, dark edge lines. */
function addSlopedRoof(model, ccw, H, shape, tex) {
    const z = (P) => H + roofRise(P);
    const b = S.bg, Wm = b ? b.w * b.mpp : 1, Hm = b ? b.h * b.mpp : 1, r = b ? -(b.rot || 0) * D2R : 0;
    const uvOf = (P) => {
        if (!tex) return [P[0] * 0.35, P[1] * 0.35];
        const dx = P[0] - b.cx, dy = P[1] - b.cy;
        return [(dx * Math.cos(r) - dy * Math.sin(r)) / Wm + 0.5, (dx * Math.sin(r) + dy * Math.cos(r)) / Hm + 0.5];
    };
    const mat = tex ? new THREE.MeshStandardMaterial({ map: tex, roughness: 0.95, side: THREE.DoubleSide }) : MAT.slope;
    if (tex) mat.userData.own = true;
    const lines = [];
    shape.planes.forEach((pl) => {
        const F = pl.face; if (F.length < 3) return;
        const pos = [], uv = [];
        for (let i = 1; i < F.length - 1; i++) [F[0], F[i], F[i + 1]].forEach((P) => { const v = v3(P[0], P[1], z(P) + 0.01); pos.push(v.x, v.y, v.z); uv.push(...uvOf(P)); });
        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); g.computeVertexNormals();
        const m = new THREE.Mesh(g, mat); m.castShadow = true; m.receiveShadow = true; model.add(m); R.casters.push(m);
        F.forEach((P, i) => { const Q = F[(i + 1) % F.length]; const a = v3(P[0], P[1], z(P) + 0.03), c = v3(Q[0], Q[1], z(Q) + 0.03); lines.push(a.x, a.y, a.z, c.x, c.y, c.z); });
    });
    const lg = new THREE.BufferGeometry(); lg.setAttribute('position', new THREE.Float32BufferAttribute(lines, 3));
    model.add(new THREE.LineSegments(lg, MAT.ridge));
    // walls under the roof on the sides that are not eaves (gable ends, the high side of a one-slope roof)
    ccw.forEach((q, i) => {
        const n = ccw[(i + 1) % ccw.length], L = Math.hypot(n[0] - q[0], n[1] - q[1]); if (L < 0.05) return;
        const N = 48, pts = []; let top = 0;
        for (let j = 0; j <= N; j++) { const P = [q[0] + (n[0] - q[0]) * j / N, q[1] + (n[1] - q[1]) * j / N], h = roofRise(P); top = Math.max(top, h); pts.push([P, h]); }
        if (top < 0.03) return;
        const pos = [], uv = [];
        for (let j = 0; j < N; j++) {
            const [P0, h0] = pts[j], [P1, h1] = pts[j + 1], s0 = L * j / N, s1 = L * (j + 1) / N;
            const A = v3(P0[0], P0[1], H), B = v3(P1[0], P1[1], H), C = v3(P1[0], P1[1], H + h1), D = v3(P0[0], P0[1], H + h0);
            [[A, s0, 0], [B, s1, 0], [C, s1, h1], [A, s0, 0], [C, s1, h1], [D, s0, h0]].forEach(([v, a, c]) => { pos.push(v.x, v.y, v.z); uv.push(a * 0.5, (H + c) * 0.5); });
        }
        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); g.computeVertexNormals();
        const m = new THREE.Mesh(g, S.house.style === 'home' ? MAT.wall : MAT.plainWall); m.material.side = THREE.DoubleSide; m.castShadow = true; m.receiveShadow = true; model.add(m);
    });
}
function build3d() {
    init3d();
    const { model } = R;
    model.traverse((o) => { if (o.geometry) o.geometry.dispose(); if (o.material && o.material.userData && o.material.userData.own) o.material.dispose(); if (o.isSprite) { o.material.map && o.material.map.dispose(); o.material.dispose(); } });
    R.house = null; R.dots = []; R.structPick = [];
    model.clear(); R.casters = []; R.panelMeshes.clear();
    const H = +S.roof.h || 6, pts = S.roof.pts;
    if (pts.length < 3) { render3d(); return; }
    const ccw = polyArea(pts) > 0 ? pts : pts.slice().reverse();
    // building
    const outline = new THREE.Shape(ccw.map(([x, y]) => new THREE.Vector2(x, y)));
    const bg = new THREE.ExtrudeGeometry(outline, { depth: H, bevelEnabled: false });
    bg.rotateX(-Math.PI / 2);
    const building = new THREE.Mesh(bg, [MAT.top, S.house.style === 'home' ? MAT.wall : MAT.plainWall]);
    building.castShadow = true; building.receiveShadow = true; model.add(building);
    // top-view photo on the ground and on the roof (Google imagery is shown live only, never saved in the picture)
    const tex = bgTexture();
    if (tex) {
        const b = S.bg, Wm = b.w * b.mpp, Hm = b.h * b.mpp;
        const gmesh = new THREE.Mesh(new THREE.PlaneGeometry(Wm, Hm), new THREE.MeshStandardMaterial({ map: tex, roughness: 1 }));
        gmesh.rotation.set(-Math.PI / 2, 0, 0); gmesh.rotateOnWorldAxis(new THREE.Vector3(0, 1, 0), (b.rot || 0) * D2R);
        gmesh.position.copy(v3(b.cx, b.cy, 0.03)); gmesh.receiveShadow = true; model.add(gmesh);
        const rg = new THREE.ShapeGeometry(new THREE.Shape(ccw.map(([x, y]) => new THREE.Vector2(x, y))));
        const pos = rg.attributes.position, uv = rg.attributes.uv, r = -(b.rot || 0) * D2R;
        for (let i = 0; i < pos.count; i++) {
            const dx = pos.getX(i) - b.cx, dy = pos.getY(i) - b.cy;
            const lx = dx * Math.cos(r) - dy * Math.sin(r), ly = dx * Math.sin(r) + dy * Math.cos(r);
            uv.setXY(i, lx / Wm + 0.5, ly / Hm + 0.5);
        }
        rg.rotateX(-Math.PI / 2);
        const rmesh = new THREE.Mesh(rg, new THREE.MeshStandardMaterial({ map: tex, roughness: 1 }));
        rmesh.position.y = H + 0.012; rmesh.receiveShadow = true; if (!roofShape()) model.add(rmesh); else rg.dispose();
    }
    // sloped roof: the faces, the gable / shed walls under them and the ridge and hip lines
    const shape = roofShape();
    if (shape) addSlopedRoof(model, ccw, H, shape, tex);
    // parapet walls (outside the roof edge); a sloped roof has none
    const par = shape ? 0 : +S.roof.parapet || 0, thk = 0.23;
    if (par > 0.01) {
        ccw.forEach((q, i) => {
            const n = ccw[(i + 1) % ccw.length], dx = n[0] - q[0], dy = n[1] - q[1], L = Math.hypot(dx, dy);
            if (L < 0.05) return;
            const out = [dy / L, -dx / L];
            const m = new THREE.Mesh(new THREE.BoxGeometry(L + thk, par, thk), MAT.parapet);
            m.position.copy(v3((q[0] + n[0]) / 2 + (out[0] * thk) / 2, (q[1] + n[1]) / 2 + (out[1] * thk) / 2, H + par / 2));
            m.rotation.y = Math.atan2(dy, dx);
            m.castShadow = true; m.receiveShadow = true; model.add(m); R.casters.push(m);
            const cap = new THREE.Mesh(new THREE.BoxGeometry(L + thk + 0.1, 0.06, thk + 0.1), MAT.coping); // coping on top
            cap.position.copy(m.position); cap.position.y = H + par + 0.03; cap.rotation.y = m.rotation.y; cap.castShadow = true; model.add(cap);
            m.userData.obs = cap.userData.obs = 'parapet';
        });
    }
    // plinth: darker base band round the building
    ccw.forEach((q, i) => {
        const n = ccw[(i + 1) % ccw.length], dx = n[0] - q[0], dy = n[1] - q[1], L = Math.hypot(dx, dy);
        if (L < 0.05) return;
        const out = [dy / L, -dx / L];
        const m = new THREE.Mesh(new THREE.BoxGeometry(L + 0.1, 0.45, 0.05), MAT.plinth);
        m.position.copy(v3((q[0] + n[0]) / 2 + out[0] * 0.025, (q[1] + n[1]) / 2 + out[1] * 0.025, 0.225));
        m.rotation.y = Math.atan2(dy, dx); m.receiveShadow = true; model.add(m);
    });
    // obstacles
    S.obs.forEach((o) => {
        let m;
        if (o.type === 'shape') {
            const base = H + roofRise([o.x, o.y]);
            if (o.kind === 'keep' || !(o.h > 0.02)) {   // keep-free area: a marked patch on the roof, no shadow
                const g = new THREE.ShapeGeometry(new THREE.Shape(o.pts.map(([x, y]) => new THREE.Vector2(x, y)))); g.rotateX(-Math.PI / 2);
                const k = new THREE.Mesh(g, MAT.keep); k.position.y = base + 0.02; k.userData.obs = 'shape'; model.add(k);
                return;
            }
            const g = new THREE.ExtrudeGeometry(new THREE.Shape(o.pts.map(([x, y]) => new THREE.Vector2(x, y))), { depth: o.h, bevelEnabled: false }); g.rotateX(-Math.PI / 2);
            m = new THREE.Mesh(g, MAT['obs_' + o.kind] || MAT.room); m.position.y = base;
        } else if (o.type === 'room') {
            m = new THREE.Mesh(new THREE.BoxGeometry(o.w, o.h, o.d), MAT.room);
            m.position.copy(v3(o.x, o.y, H + roofRise([o.x, o.y]) + o.h / 2)); m.rotation.y = (o.rot || 0) * D2R;
        } else if (o.type === 'tank') {
            m = new THREE.Mesh(new THREE.CylinderGeometry(o.w / 2, o.w / 2, o.h, 24), MAT.tank);
            m.position.copy(v3(o.x, o.y, H + roofRise([o.x, o.y]) + o.h / 2));
        } else {
            const g = new THREE.Group();
            const trunkH = o.h * 0.45;
            const trunk = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.25, trunkH, 10), MAT.trunk);
            trunk.position.y = trunkH / 2; trunk.castShadow = true; g.add(trunk); R.casters.push(trunk);
            const crown = new THREE.Mesh(new THREE.SphereGeometry(o.w / 2, 18, 14), MAT.leaf);
            crown.scale.y = Math.max(0.6, (o.h - trunkH) / o.w); crown.position.y = trunkH + ((o.h - trunkH) / 2);
            crown.castShadow = true; g.add(crown); R.casters.push(crown);
            g.position.copy(v3(o.x, o.y, 0)); g.userData.obs = 'tree'; model.add(g);
            return;
        }
        m.userData.obs = o.type;
        m.castShadow = true; m.receiveShadow = true; model.add(m); R.casters.push(m);
    });
    // panels on the structure
    const { a, s, t, rise } = panelDims();
    const front = +S.p.front || 0, A = S.p.az * D2R, { b } = frame();
    const heat = !R.plain && $('heatOn').checked && S.sim && !S.sim.stale;
    const geo = new THREE.BoxGeometry(a, 0.04, s), postGeo = new THREE.BoxGeometry(0.05, 1, 0.05);
    const raised = !shape && front >= 1.2;   // walk-under structure: heavier columns, base plates and a brace
    const colGeo = new THREE.BoxGeometry(0.09, 1, 0.09), plateGeo = new THREE.BoxGeometry(0.24, 0.02, 0.24);
    activePanels().forEach((p) => {
        let mat = MAT.panel;
        if (heat && S.sim.perPanel[p.key] != null) { mat = MAT.panel.clone(); mat.color = new THREE.Color(heatColour(S.sim.perPanel[p.key])); mat.userData.own = true; }
        const m = new THREE.Mesh(geo, mat);
        m.position.copy(shape ? v3(p.c[0], p.c[1], H + roofRise(p.c) + 0.12) : v3(p.c[0], p.c[1], H + front + rise / 2 + 0.02));
        m.rotation.set(t, Math.PI - A, 0, 'YXZ');
        m.castShadow = true; m.receiveShadow = true; m.userData.key = p.key; m.userData.card = 'panels';
        model.add(m); R.casters.push(m); R.panelMeshes.set(p.key, m);
        // two posts: low edge and high edge
        const legs = [];
        [[-1, front], [1, front + rise]].forEach(([side, hgt]) => {
            if (hgt < 0.05 || shape) return;     // on a sloped roof the panels are clamped flush, no legs
            const off = (side * (s * Math.cos(t))) / 2 * 0.85;
            const post = new THREE.Mesh(raised ? colGeo : postGeo, MAT.frame);
            post.scale.y = hgt; post.position.copy(v3(p.c[0] + b[0] * off, p.c[1] + b[1] * off, H + hgt / 2));
            post.userData.card = 'structure'; post.userData.leg = side < 0 ? 'front' : 'back'; post.userData.key = p.key; R.structPick.push(post);
            if (raised) { post.castShadow = true; const pl = new THREE.Mesh(plateGeo, MAT.frame); pl.position.copy(post.position).setY(H + 0.01); pl.rotation.y = Math.PI - A; model.add(pl); }
            model.add(post); legs.push(post);
        });
        if (raised && legs.length === 2) {   // diagonal brace from the foot of the front column to high on the back column
            const f0 = legs[0].position.clone().setY(H + 0.15), b1 = legs[1].position.clone().setY(H + (front + rise) * 0.75);
            model.add(beam(f0, b1, 0.025, MAT.frame));
        }
    });
    // the whole house: equipment, cables, earthing, lightning arrester, EB pole
    if (S.house.on && activePanels().length) {
        R.house = buildHouse({ pts: ccw, H, parapet: par, panels: activePanels(), front, obs: S.obs, az: +S.p.az, wall: S.house.wall, plain: !!R.plain, real: !!tex, face: S.house.face, bare: S.house.style !== 'home', rise: shape ? roofRise : null });
        model.add(R.house.group);
        R.house.labels.forEach((l) => { l.visible = false; });   // the numbered labels (HTML, sharp at any zoom) replace these
        R.house.zone.visible = S.house.zone && !R.plain;
        if (!R.plain) makeDots();
    }
    // camera target / framing
    const c = centroid(pts), ext = Math.max(...pts.map((q) => Math.hypot(q[0] - c[0], q[1] - c[1]))) + 4;
    R.target.copy(v3(c[0], c[1], H));
    if (!R.framed) { R.camera.position.copy(R.target).add(new THREE.Vector3(ext * 1.1, ext * 1.25, ext * 1.6)); R.controls.target.copy(R.target); R.controls.update(); R.framed = true; R.aimHouse = true; }
    R.ext = ext;
    if (R.house && !R.plain && R.aimHouse) aimHouse();
    const sc = R.sun.shadow.camera; sc.left = -ext * 1.8; sc.right = ext * 1.8; sc.top = ext * 1.8; sc.bottom = -ext * 1.8; sc.near = 1; sc.far = 400; sc.updateProjectionMatrix();
    R.sunPathKey = null;
    afterBuild();
    updateSun();
}
/** A round bar between two points (braces, dimension ticks). */
function beam(p1, p2, r, mat) {
    const d = p2.clone().sub(p1), L = d.length();
    const m = new THREE.Mesh(new THREE.CylinderGeometry(r, r, L, 8), mat);
    m.position.copy(p1).addScaledVector(d, 0.5); m.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), d.normalize());
    return m;
}
/** Small round number tag in the sky (hours on the sun paths). */
function numSprite(text, bg, size) {
    const c = document.createElement('canvas'); c.width = c.height = 64; const x = c.getContext('2d');
    x.fillStyle = bg; x.beginPath(); x.arc(32, 32, 28, 0, 7); x.fill();
    x.fillStyle = '#fff'; x.font = 'bold ' + (text.length > 2 ? 24 : 30) + 'px sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(text, 32, 34);
    const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(c), depthTest: false, transparent: true, fog: false }));
    sp.scale.set(size, size, 1); sp.renderOrder = 12;
    return sp;
}
/**
 * Sun paths around the building: 21 Jun, 21 Mar/Sep and 21 Dec arcs, the chosen day's path with clock hours,
 * and (on request) the hour figures – where the sun stands at each clock hour through the year (analemma).
 * Redrawn only when the day, place or switches change, not every step of Play.
 */
function drawSunPath() {
    if (!R) return;
    const T = S.house.tools, rad = sunRadius(), n0 = curDay();
    const key = [n0, lat(), lng(), T.paths, T.dayPath, T.ana, rad, R.target.x, R.target.y, R.target.z].join('|');
    if (R.sunPathKey === key) return;
    R.sunPathKey = key;
    if (R.sunPath) { R.scene.remove(R.sunPath); R.sunPath.traverse((o) => { if (o.geometry) o.geometry.dispose(); if (o.isSprite) { o.material.map.dispose(); o.material.dispose(); } }); R.sunPath = null; }
    if (!T.paths && !T.dayPath && !T.ana) return;
    const g = new THREE.Group(), at = (sp) => R.target.clone().addScaledVector(sunVec3(sp.alt, sp.az), rad);
    const line = (pts, col, opts = {}) => {
        if (pts.length < 2) return;
        const geo = new THREE.BufferGeometry().setFromPoints(pts);
        const mat = opts.dash ? new THREE.LineDashedMaterial({ color: col, dashSize: rad * 0.03, gapSize: rad * 0.02, transparent: true, opacity: opts.op || 1 }) : new THREE.LineBasicMaterial({ color: col, transparent: !!opts.op, opacity: opts.op || 1 });
        const l = new THREE.Line(geo, mat); if (opts.dash) l.computeLineDistances(); g.add(l);
    };
    if (T.paths) {
        [[172, 0xf97316], [80, 0xfacc15], [355, 0x3b82f6]].forEach(([n, col]) => {
            const pts = [];
            for (let h = 4; h <= 20; h += 0.25) { const sp = sunPosDay(n, h); if (sp.alt > 0) pts.push(at(sp)); }
            line(pts, col);
            for (let h = 6; h <= 18; h += 3) { const sp = sunPosDay(n, h); if (sp.alt > 0) { const d = new THREE.Mesh(new THREE.SphereGeometry(rad * 0.012, 10, 8), new THREE.MeshBasicMaterial({ color: col })); d.position.copy(at(sp)); g.add(d); } }
        });
    }
    if (T.dayPath) {   // the chosen day: dashed white path, a number at every clock hour (IST)
        const pts = [];
        for (let h = 4; h <= 20; h += 0.2) { const sp = sunPosDay(n0, h); if (sp.alt > 0) pts.push(at(sp)); }
        line(pts, 0xffffff, { dash: true });
        for (let c = 5; c <= 19; c++) { const sp = sunPosDay(n0, toSolar(c, n0)); if (sp.alt > 1) { const t = numSprite(String(c), 'rgba(15,23,42,.78)', rad * 0.05); t.position.copy(at(sp)); g.add(t); } }
    }
    if (T.ana) {       // hour figures: the sun at the same clock time every few days of the year
        for (let c = 7; c <= 17; c++) {
            const pts = []; let top = null;
            for (let n = 1; n <= 366; n += 4) { const sp = sunPosDay(Math.min(n, 365), toSolar(c, n)); if (sp.alt > 0) { const v = at(sp); pts.push(v); if (!top || v.y > top.y) top = v; } }
            line(pts, 0xe0e7ff, { op: 0.75 });
            if (top) { const t = numSprite(String(c), 'rgba(79,70,229,.85)', rad * 0.045); t.position.copy(top).add(new THREE.Vector3(0, rad * 0.04, 0)); g.add(t); }
        }
    }
    // N/E/S/W letters on the ground
    [['N', 0], ['E', 90], ['S', 180], ['W', 270]].forEach(([t, az]) => {
        const c = document.createElement('canvas'); c.width = c.height = 64; const x = c.getContext('2d'); x.fillStyle = t === 'N' ? '#dc2626' : '#334155'; x.font = 'bold 44px sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(t, 32, 34);
        const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(c) })); s.scale.set(rad * 0.08, rad * 0.08, 1);
        s.position.copy(R.target).addScaledVector(sunVec3(0, az), rad + 2); s.position.y = 0.6; g.add(s);
    });
    R.sunPath = g; R.scene.add(g);
}
/** Sun path size: just outside the building (not the whole scene with the pole and the hidden lightning zone), so house, shadow and sun fit in one view. */
function sunRadius() { return Math.max(9, (R.ext || 10) * 1.35); }
function glowTexture() {
    const c = document.createElement('canvas'); c.width = c.height = 128; const x = c.getContext('2d');
    const gr = x.createRadialGradient(64, 64, 0, 64, 64, 64);
    gr.addColorStop(0, 'rgba(255,255,240,1)'); gr.addColorStop(0.18, 'rgba(255,240,170,0.95)'); gr.addColorStop(0.4, 'rgba(255,200,90,0.35)'); gr.addColorStop(1, 'rgba(255,170,60,0)');
    x.fillStyle = gr; x.fillRect(0, 0, 128, 128);
    const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}
/** The sun itself: a bright disc with a soft glow, on its path in the sky for the chosen month and time. */
function placeSun(sp) {
    if (!R.sunObj) {
        const g = new THREE.Group();
        const disc = new THREE.Mesh(new THREE.SphereGeometry(1, 24, 16), new THREE.MeshBasicMaterial({ color: 0xfff6d5, fog: false, toneMapped: false }));
        const glow = new THREE.Sprite(new THREE.SpriteMaterial({ map: glowTexture(), blending: THREE.AdditiveBlending, depthWrite: false, fog: false, toneMapped: false, transparent: true }));
        glow.scale.set(9, 9, 1); g.add(glow); g.add(disc); g.userData.glow = glow; g.userData.disc = disc;
        R.sunObj = g; R.scene.add(g);
    }
    const rad = sunRadius(), o = R.sunObj;
    o.visible = sp.alt > -2;
    o.position.copy(R.target).addScaledVector(sunVec3(sp.alt, sp.az), rad);
    o.scale.setScalar(rad * 0.05);
    const low = Math.max(0, Math.min(1, sp.alt / 25));                    // 0 at sunrise/sunset, 1 by mid-morning
    o.userData.disc.material.color.setRGB(1, 0.72 + 0.26 * low, 0.45 + 0.4 * low);
    o.userData.glow.material.color.setRGB(1, 0.75 + 0.25 * low, 0.55 + 0.45 * low);
}
/** Sky and light colour follow the sun: warm at sunrise and sunset, blue at midday, dusk below the horizon. */
const SKY = { day: [[0.36, 0.61, 0.88], [0.66, 0.80, 0.94], [0.91, 0.95, 0.97]], dawn: [[0.33, 0.45, 0.72], [0.93, 0.66, 0.48], [1.0, 0.82, 0.58]], night: [[0.06, 0.09, 0.2], [0.16, 0.2, 0.34], [0.3, 0.3, 0.4]] };
function skyFor(alt) {
    const mix = (a, b, t) => a.map((c, i) => c.map((v, j) => v + (b[i][j] - v) * t));
    const cols = alt <= 0 ? mix(SKY.dawn, SKY.night, Math.min(1, -alt / 8)) : mix(SKY.dawn, SKY.day, Math.min(1, alt / 20));
    if (!R.skyCanvas) { R.skyCanvas = document.createElement('canvas'); R.skyCanvas.width = 4; R.skyCanvas.height = 256; R.skyTex = new THREE.CanvasTexture(R.skyCanvas); R.skyTex.colorSpace = THREE.SRGBColorSpace; R.scene.background = R.skyTex; }
    const x = R.skyCanvas.getContext('2d'), gr = x.createLinearGradient(0, 0, 0, 256), css = (c) => `rgb(${c.map((v) => Math.round(v * 255)).join(',')})`;
    gr.addColorStop(0, css(cols[0])); gr.addColorStop(0.55, css(cols[1])); gr.addColorStop(1, css(cols[2]));
    x.fillStyle = gr; x.fillRect(0, 0, 4, 256); R.skyTex.needsUpdate = true;
    R.scene.fog.color.setRGB(cols[2][0], cols[2][1], cols[2][2], THREE.SRGBColorSpace);
}
/** Yearly sunlight on a panel facing az (degrees from north) at tilt (degrees), simple clear-sky model, relative units. */
function sunScore(az, tiltDeg) {
    const tilt = tiltDeg * D2R, n = [Math.cos(az * D2R) * Math.sin(tilt), Math.cos(tilt)], e = Math.sin(az * D2R) * Math.sin(tilt);
    let t = 0;
    for (let mo = 0; mo < 12; mo++) for (let h = 5; h <= 19; h += 0.5) { const sp = sunPos(mo, h); if (sp.alt <= 0) continue;
        const v = sunVec3(sp.alt, sp.az); const c = e * v.x + n[1] * v.y + n[0] * -v.z; if (c > 0) t += c * Math.pow(Math.sin(sp.alt * D2R), 0.3); }
    return t;
}
/** Relative yearly sunlight on the panels for each facing at the chosen tilt (simple clear-sky model, 100% = best). */
function facingCompare() {
    const box = $('facingCompare');
    if (!box) return;
    const opts = [['South', 180], ['South-east', 150], ['South-west', 210], ['East', 90], ['West', 270], ['North', 0]];
    const res = opts.map(([name, az]) => [name, az, sunScore(az, +S.p.tilt || 0)]); const best = Math.max(...res.map((r) => r[2])) || 1;
    box.innerHTML = '<b>Facing at ' + (+S.p.tilt || 0) + '° tilt:</b> ' + res.map(([name, az, s]) => `<span class="${+S.p.az === az ? 'fw-bold text-dark' : ''}">${name} ${Math.round((s / best) * 100)}%</span>`).join(' · ') + ' <span class="text-muted">(sunlight on the panels over a year, best = 100%)</span>';
}
/** Best facing and tilt for this location from the sun's path over the year (flat roofs; sloped roofs keep the roof's angle). */
const LOW_TILT = 15;   // above this, more wind load and wider row gaps
function bestAngle() {
    const box = $('bestAngleBox');
    if (roofShape()) { box.innerHTML = '<span class="text-muted">Sloped roof: the panels lie on the roof, so they keep the roof\'s own facing and slope.</span>'; return; }
    let best = null, low = null;
    for (let az = 90; az <= 270; az += 5) for (let t = 0; t <= 40; t += 1) {
        const s = sunScore(az, t);
        if (!best || s > best.s) best = { az, t, s };
        if (t <= LOW_TILT && (!low || s > low.s)) low = { az, t, s };
    }
    const now = sunScore(+S.p.az || 0, +S.p.tilt || 0), pct = (x) => Math.round((x / best.s) * 100);
    const name = (az) => (FACING[az] || az + '°');
    const btn = (o, label) => `<button type="button" class="btn btn-sm btn-success py-0 px-2 ms-1" data-best="${o.az},${o.t}">${label}</button>`;
    let html = `<b>Best for ${lat().toFixed(2)}° latitude:</b> ${name(best.az)} (${best.az}°), ${best.t}° tilt = 100%. Now (${+S.p.az}°, ${+S.p.tilt}°): ${pct(now)}%.` + btn(best, 'Use best');
    if (best.t > LOW_TILT) html += `<br>At ${low.t}° tilt (less wind on the panels, closer rows, more panels fit): ${pct(low.s)}%.` + btn(low, 'Use ' + low.t + '°');
    box.innerHTML = '<div class="alert alert-light border py-1 px-2 mb-0 mt-1">' + html + '<div class="text-muted">From the sun\'s path over the year; the kWh figure (PVGIS, with local weather) updates after you choose.</div></div>';
}
function updateSun() {
    drawSunPath();
    if (!R) return;
    const sp = curSun();
    const dir = sunVec3(Math.max(sp.alt, 0.5), sp.az);
    R.sun.position.copy(R.target).addScaledVector(dir, 150);
    R.sun.target.position.copy(R.target);
    const low = Math.max(0, Math.min(1, sp.alt / 25));
    R.sun.intensity = sp.alt > 0 ? 1.2 + 1.2 * low : 0.05;
    R.sun.color.setRGB(1, 0.78 + 0.18 * low, 0.6 + 0.28 * low);
    if (R.hemi) R.hemi.intensity = sp.alt > 0 ? 0.85 + 0.3 * low : 0.4;
    placeSun(sp); skyFor(sp.alt);
    flowInfo(); sunPanelSync();
    render3d();
}

// ------------------------------------------------------------------ house: cards, power flow, presentation
const INV_SIZES = [1, 2, 3, 3.3, 4, 5, 6, 8, 10, 12, 15, 20, 25, 30, 40, 50, 60, 80, 100];
const FACING = { 180: 'South', 150: 'South-east', 210: 'South-west', 90: 'East', 270: 'West', 0: 'North' };
function houseSpec() {
    const e = computeEnergy(), l = (R && R.house && R.house.lengths) || {};
    return { n: e.n, watt: +S.p.watt, kw: e.kw, kwh: e.kwh, inverterKw: INV_SIZES.find((s) => s >= e.kw / 1.15) || Math.ceil(e.kw), facing: FACING[+S.p.az] || S.p.az + '°',
        tilt: +S.p.tilt, front: +S.p.front || 0, zoneR: R && R.house ? R.house.zoneR : 30,
        len: { dc: l.dc || 0, ac: l.ac || 0, earth: (l.earthDc || 0) + (l.earthAc || 0) + 4, laDown: l.laDown || 0 } };
}
/** Power now: panels' output at this sun position (clear sky) and the house load. */
function powerNow() {
    const kw = computeEnergy().kw, sp = curSun();
    if (sp.alt <= 0 || !kw) return { gen: 0, load: +S.house.load || 0, alt: sp.alt };
    const t = (+S.p.tilt || 0) * D2R, a = (+S.p.az || 0) * D2R, v = sunVec3(sp.alt, sp.az);
    const cos = Math.sin(a) * Math.sin(t) * v.x + Math.cos(t) * v.y + Math.cos(a) * Math.sin(t) * -v.z;
    return { gen: kw * 0.8 * Math.max(0, cos) * Math.pow(Math.sin(sp.alt * D2R), 0.3), load: +S.house.load || 0, alt: sp.alt };
}
function overlay() {
    if (!R) return null;
    if (!R.ov) {
        R.box.style.position = 'absolute';
        const card = document.createElement('div'); card.className = 'rd-card'; card.hidden = true; R.box.appendChild(card);
        const info = document.createElement('div'); info.className = 'rd-flow'; R.box.appendChild(info);
        const exit = document.createElement('button'); exit.type = 'button'; exit.className = 'btn btn-sm btn-light rd-exit'; exit.innerHTML = '<i class="bi bi-fullscreen-exit"></i> Exit'; exit.hidden = true;
        exit.addEventListener('click', () => document.exitFullscreen && document.exitFullscreen()); R.box.appendChild(exit);
        R.ov = { card, info, exit };
        toolsUi(R.ov);
    }
    return R.ov;
}
function showCard(key) {
    const ov = overlay(), c = key ? houseCards(houseSpec())[key] : null;
    if (!c) { ov.card.hidden = true; return; }
    ov.card.innerHTML = `<button type="button" class="btn-close float-end" aria-label="Close"></button><div class="fw-semibold mb-1"><i class="bi ${c.icon} text-warning"></i> ${c.title}</div>
        <table class="table table-sm mb-1">${c.rows.map(([k, v]) => `<tr><th class="text-muted fw-normal">${k}</th><td>${v}</td></tr>`).join('')}</table>
        <div>${c.what}</div>${c.tip ? `<div class="text-success mt-1"><i class="bi bi-check2-circle"></i> ${c.tip}</div>` : ''}`;
    ov.card.querySelector('.btn-close').addEventListener('click', () => { ov.card.hidden = true; });
    ov.card.hidden = false;
}
/** Camera in front of the equipment wall, a little to the side and above. */
function aimHouse() {
    R.aimHouse = false;
    const h = R.house, d = Math.max(9, (R.ext || 10) * 1.1);
    const side = new THREE.Vector3(-h.outDir.z, 0, h.outDir.x);
    R.controls.target.copy(h.wallMid).setY(Math.max(1.5, R.target.y * 0.5));
    R.camera.position.copy(h.wallMid).addScaledVector(h.outDir, d).addScaledVector(side, d * 0.45).setY(R.target.y * 0.6 + d * 0.45);
    R.controls.update();
}
function makeDots() {
    const f = R.house.flows, G = new THREE.SphereGeometry(0.07, 10, 8);
    const mats = { dc: new THREE.MeshBasicMaterial({ color: 0xfb923c }), ac: new THREE.MeshBasicMaterial({ color: 0xfde047 }), grid: new THREE.MeshBasicMaterial({ color: 0x22c55e }) };
    Object.values(mats).forEach((m) => { m.userData.own = true; });
    const add = (name, kind) => {
        const t = f[name]; if (!t) return;
        const k = Math.max(3, Math.ceil(t.length / 0.8));
        for (let i = 0; i < k; i++) { const m = new THREE.Mesh(G, mats[kind]); m.visible = false; m.userData.dot = true; R.model.add(m); R.dots.push({ m, t, kind, name, off: i / k }); }
    };
    ['dc', 'dc2'].forEach((n) => add(n, 'dc')); ['ac1', 'ac2', 'home'].forEach((n) => add(n, 'ac')); add('grid', 'grid');
    R.dotMats = mats;
}
function flowInfo() {
    const ov = overlay(); if (!ov) return;
    const show = S.house.on && R.house && !R.plain;
    ov.info.hidden = !show; if (!show) return;
    const p = powerNow(), net = p.gen - p.load, f = (x) => x.toFixed(1) + ' kW';
    const msg = p.alt <= 0 ? 'Night: no solar. The house takes ' + f(p.load) + ' from the grid.'
        : `Panels make <b>${f(p.gen)}</b> now · house uses <b>${f(p.load)}</b> · ` + (net >= 0 ? `<b class="text-success">${f(net)} goes to the grid</b> (meter runs backwards)` : `<b class="text-danger">${f(-net)} from the grid</b>`);
    ov.info.innerHTML = `<i class="bi bi-lightning-charge-fill text-warning"></i> ${msg}
        <span class="ms-2 text-nowrap">House load <input type="number" min="0" max="100" step="0.5" value="${S.house.load}" class="form-control form-control-sm d-inline-block rd-load"> kW</span>
        <span class="ms-2 text-white-50 text-nowrap"><i class="bi bi-hand-index"></i> Click any part for details</span>`;
    ov.info.querySelector('.rd-load').addEventListener('change', (e) => { S.house.load = Math.max(0, +e.target.value || 0); S.dirty = true; flowInfo(); startLoop(); });
}
function tick(now) {
    if (!R || R.box.hidden || !R.house || !(S.house.flow || R.controls.autoRotate)) { R && (R.looping = false); return; }
    const p = powerNow(), net = p.gen - p.load, kw = computeEnergy().kw || 1, sec = now / 1000;
    R.dots.forEach((d) => {
        let on = S.house.flow, speed = 0, dir = 1;
        if (d.kind === 'dc' || d.name === 'ac1' || d.name === 'ac2') { on = on && p.gen > 0.02; speed = 0.4 + 1.6 * (p.gen / kw); }
        else if (d.name === 'home') { on = on && p.load > 0; speed = 0.5 + 0.3 * Math.min(p.load, 5); }
        else if (d.name === 'grid') { on = on && Math.abs(net) > 0.02; speed = 0.5 + 1.5 * Math.min(1, Math.abs(net) / kw); dir = net > 0 ? -1 : 1; d.m.material = net > 0 ? R.dotMats.grid : R.dotMats.dc; }
        d.m.visible = on;
        if (!on) return;
        let u = (d.off + (sec * speed) / d.t.length) % 1;
        if (dir < 0) u = 1 - u;
        d.m.position.copy(d.t.path.getPointAt(u));
    });
    if (R.controls.autoRotate) R.controls.update();
    render3d();
    requestAnimationFrame(tick);
}
function startLoop() { if (R && !R.looping && R.house && (S.house.flow || R.controls.autoRotate) && !R.box.hidden) { R.looping = true; requestAnimationFrame(tick); } }
function houseControls() {
    const sync = () => {
        ['flowOn', 'labelsOn', 'zoneOn', 'btnWall', 'btnPresent'].forEach((id) => { const e = $(id); if (e) (e.closest('.form-check') || e).classList.toggle('d-none', !S.house.on); });
    };
    const bind = (id, key, fn) => { const e = $(id); if (!e) return; e.checked = !!S.house[key]; e.addEventListener('change', () => { S.house[key] = e.checked; S.dirty = true; fn(); sync(); }); };
    bind('houseOn', 'on', () => { R.aimHouse = S.house.on; build3d(); flowInfo(); startLoop(); if (!S.house.on) showCard(null); });
    bind('flowOn', 'flow', () => { R.dots.forEach((d) => { d.m.visible = false; }); render3d(); startLoop(); });
    bind('labelsOn', 'labels', () => { S.house.tools.pins = S.house.labels ? 'names' : 'off'; afterBuild(); render3d(); });
    bind('zoneOn', 'zone', () => { if (R.house) R.house.zone.visible = S.house.zone; render3d(); });
    if ($('houseStyle')) {
        $('houseStyle').value = S.house.style === 'home' ? 'home' : 'plain';
        $('houseStyle').addEventListener('change', () => { S.house.style = $('houseStyle').value; S.dirty = true; build3d(); startLoop(); });
    }
    if ($('houseFace')) {
        $('houseFace').value = S.house.face === null || S.house.face === undefined ? '' : String(S.house.face);
        $('houseFace').addEventListener('change', () => { const v = $('houseFace').value; S.house.face = v === '' ? null : +v; S.house.wall = null; S.dirty = true; build3d(); startLoop(); });
    }
    if ($('btnWall')) $('btnWall').addEventListener('click', () => { if (!R.house) return; S.house.wall = (R.house.wall + 1) % S.roof.pts.length; S.dirty = true; R.aimHouse = true; build3d(); startLoop(); });
    if ($('btnPresent')) $('btnPresent').addEventListener('click', () => { init3d(); if (R.box.requestFullscreen) R.box.requestFullscreen(); R.controls.autoRotate = true; R.controls.autoRotateSpeed = 0.7; startLoop(); });
    document.addEventListener('fullscreenchange', () => { if (!R) return; const fs = document.fullscreenElement === R.box; overlay().exit.hidden = !fs; if (!fs) { R.controls.autoRotate = false; } });
    sync();
}
function pickSetup() {
    const cv = R.renderer.domElement, ray = new THREE.Raycaster(), ptr = new THREE.Vector2();
    let down = null;
    cv.addEventListener('pointerdown', (e) => { down = [e.clientX, e.clientY]; R.controls.autoRotate = false; stopTour(true); });
    cv.addEventListener('pointerup', (e) => {
        if (!down || Math.hypot(e.clientX - down[0], e.clientY - down[1]) > 6) return;
        const r = cv.getBoundingClientRect();
        ptr.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
        ray.setFromCamera(ptr, R.camera);
        if (R.measure) { measureClick(ray); return; }
        const list = [...(R.house ? R.house.pick : []), ...R.panelMeshes.values(), ...(R.structPick || [])];
        const hit = ray.intersectObjects(list.filter((o) => o.visible), true).find((h) => h.object.userData.card);
        showCard(hit ? hit.object.userData.card : null);
    });
}

// ------------------------------------------------------------------ 3D tools
// Numbered part labels, sun study, wiring and joints, sizes, a person for scale, compass, top view,
// obstacle switches, summary line, guided tour, measuring tape and "save picture". All drawn here, no paid service.
const ftin = (m) => { const i = Math.round(m / 0.0254), f = Math.floor(i / 12); return `${f}' ${i % 12}"`; };
const mft = (m) => `${m.toFixed(m < 10 ? 2 : 1)} m (${ftin(m)})`;
const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const PARTS = [['panels', 'Solar panels'], ['structure', 'Mounting structure'], ['la', 'Lightning arrester'], ['dcdb', 'DCDB'], ['inverter', 'Inverter'],
    ['acdb', 'ACDB'], ['meter', 'Net meter'], ['board', 'Main board'], ['pole', 'EB grid supply'], ['earthing', 'Earth pits']];
const WIRE = { dc: [0xf97316, 'DC cable (panels → DCDB → inverter)'], ac: [0x2563eb, 'AC cable (inverter → ACDB → meter → board)'], earth: [0x16a34a, 'Earthing strips'], la: [0xb45309, 'Lightning down conductor'], grid: [0x7c3aed, 'EB service wire'] };
const JOINT = { mc4: [0xfacc15, 'MC4 connectors'], gland: [0x38bdf8, 'Cable glands'], bend: [0xf43f5e, 'Bends / couplers'], clamp: [0xffffff, 'Saddle clamps (every 1 m)'] };
const GHOST = new THREE.MeshStandardMaterial({ color: 0xcbd5e1, transparent: true, opacity: 0.14, depthWrite: false, roughness: 1 });
const GHOST_PANEL = new THREE.MeshStandardMaterial({ color: 0x1e3a8a, transparent: true, opacity: 0.35, depthWrite: false });
const wireMats = {}; Object.entries(WIRE).forEach(([k, [c]]) => { wireMats[k] = new THREE.MeshBasicMaterial({ color: c }); });

function toolsUi(ov) {
    const T = S.house.tools, box = R.box;
    const div = (cls, html) => { const d = document.createElement('div'); d.className = cls; if (html) d.innerHTML = html; box.appendChild(d); return d; };
    ov.layer = div('rd-layer');
    ov.sum = div('rd-sum');
    ov.compass = div('rd-compass', '<svg viewBox="-30 -30 60 60" width="56" height="56"><circle r="27" fill="rgba(255,255,255,.92)" stroke="#cbd5e1"/><g class="rose"><path d="M0-22 6 0H-6z" fill="#dc2626"/><path d="M0 22 6 0H-6z" fill="#94a3b8"/><text y="-12" text-anchor="middle" font-size="9" font-weight="700" fill="#fff">N</text></g></svg>');
    ov.compass.title = 'Compass – click to look north';
    ov.legend = div('rd-legend'); ov.legend.hidden = true;
    ov.tour = div('rd-tourbar'); ov.tour.hidden = true;
    ov.sunp = div('rd-sun'); ov.sunp.hidden = true;
    const B = [
        ['tour', 'bi-signpost-2', 'Tour', 'Guided tour: every part, one by one'],
        ['pins', 'bi-123', 'Labels', 'Part labels: names → numbers → off'],
        ['sun', 'bi-brightness-alt-high', 'Sun', 'Sun study: any date and time, sunrise and sunset, sun on the panels'],
        ['wire', 'bi-diagram-3', 'Wiring', 'Wiring view: cables in colour, the house see-through'],
        ['joints', 'bi-nut', 'Joints', 'MC4 connectors, glands, bends and clamps'],
        ['dims', 'bi-rulers', 'Sizes', 'Array size, leg heights, space under the panels'],
        ['person', 'bi-person-standing', 'Person', 'A 1.7 m person for scale'],
        ['hide', 'bi-eye-slash', 'Hide', 'Hide the water tank, staircase room, trees or parapet'],
        ['top', 'bi-arrow-down-square', 'Top', 'Top view / 3D view'],
        ['reset', 'bi-arrow-counterclockwise', 'Reset', 'Back to the starting view'],
        ['measure', 'bi-arrows-angle-expand', 'Measure', 'Click two points to measure'],
        ['photo', 'bi-camera', 'Picture', 'Save this view as a picture'],
    ];
    ov.rail = div('rd-rail', B.map(([k, i, t, tip]) => `<button type="button" data-tool="${k}" title="${tip}"><i class="bi ${i}"></i><span>${t}</span></button>`).join(''));
    ov.hideMenu = div('rd-menu'); ov.hideMenu.hidden = true;
    ov.rail.addEventListener('click', (e) => { const b = e.target.closest('[data-tool]'); if (b) tool(b.dataset.tool); });
    ov.compass.addEventListener('click', () => { const d = Math.max(9, R.ext * 1.6); flyTo(R.target.clone().add(new THREE.Vector3(0, d * 0.6, d)), R.target.clone()); });
    ov.layer.addEventListener('click', (e) => { const p = e.target.closest('[data-card]'); if (p) { stopTour(true); showCard(p.dataset.card); } });
    sunPanel(ov);
    railState();
}
function railState() {
    const ov = R && R.ov; if (!ov || !ov.rail) return;
    const T = S.house.tools, on = { pins: T.pins !== 'off', sun: T.sun, wire: T.wire, joints: T.joints, dims: T.dims, person: T.person, hide: Object.values(T.hide).some(Boolean), top: !!R.topFrom, measure: !!R.measure, tour: !!R.tourOn };
    ov.rail.querySelectorAll('[data-tool]').forEach((b) => {
        const k = b.dataset.tool; b.classList.toggle('on', !!on[k]);
        if (k === 'pins') b.querySelector('span').textContent = T.pins === 'numbers' ? 'Numbers' : 'Labels';
        if (k === 'top') b.querySelector('span').textContent = R.topFrom ? '3D' : 'Top';
        if (['tour', 'wire', 'joints'].includes(k)) b.hidden = !R.house;
    });
    ov.sunp.hidden = !T.sun;
}
function tool(k) {
    const T = S.house.tools;
    if (k === 'pins') { T.pins = { names: 'numbers', numbers: 'off', off: 'names' }[T.pins] || 'names'; S.house.labels = T.pins !== 'off'; if ($('labelsOn')) $('labelsOn').checked = S.house.labels; }
    else if (k === 'sun') { T.sun = !T.sun; R.sunPathKey = null; }
    else if (['wire', 'joints', 'dims', 'person'].includes(k)) { T[k] = !T[k]; if (k === 'wire' && !T.wire) { S.dirty = true; build3d(); startLoop(); railState(); return; } }
    else if (k === 'hide') { hideMenu(); return; }
    else if (k === 'top') { topView(); }
    else if (k === 'reset') { R.topFrom = null; resetView(); }
    else if (k === 'measure') { R.measure = R.measure ? null : { pts: [] }; clearMeasure(); if (R.measure) toast('Click two points on the house or the ground to measure.'); }
    else if (k === 'photo') { savePicture(); return; }
    else if (k === 'tour') { R.tourOn ? stopTour() : startTour(); railState(); return; }
    S.dirty = true;
    afterBuild(); railState(); sunPanelSync(); updateSun();
}
function toast(t) {
    const ov = overlay(); if (!ov.toast) { ov.toast = document.createElement('div'); ov.toast.className = 'rd-toast'; R.box.appendChild(ov.toast); }
    ov.toast.textContent = t; ov.toast.hidden = false; clearTimeout(ov.toastT); ov.toastT = setTimeout(() => { ov.toast.hidden = true; }, 3500);
}

/** Re-applies every tool to a freshly built model (build3d calls this). */
function afterBuild() {
    if (!R) return;
    const ov = overlay(); if (!ov || !ov.layer) return;
    if (R.tools) { R.model.remove(R.tools); R.tools.traverse((o) => { if (o.geometry) o.geometry.dispose(); }); }
    R.tools = new THREE.Group(); R.model.add(R.tools);
    R.marks = []; ov.layer.innerHTML = ''; R.dayWin = null;
    if (R.plain) return;
    applyHide(); applyWiring(); addJoints(); addDims(); addPerson(); addPins(); summary(); legend();
    if (R.measure) drawMeasure();
    railState();
}
function mark(html, p, cls, data) {
    const el = document.createElement('div'); el.className = cls; el.innerHTML = cls.startsWith('rd-dim') ? `<span class="rd-dim-tag">${html}</span>` : html;
    if (data) el.dataset.card = data;
    R.ov.layer.appendChild(el); const m = { el, p: p.clone() }; R.marks.push(m); return m;
}
/** Keeps the HTML labels on their 3D points (after every render). */
function placeMarks() {
    if (!R || !R.ov || !R.ov.layer) return;
    const w = R.box.clientWidth, h = R.box.clientHeight, v = new THREE.Vector3(), boxes = [], numbers = S.house.tools.pins === 'numbers';
    R.marks.forEach((m) => {
        v.copy(m.p).project(R.camera);
        const off = v.z > 1 || Math.abs(v.x) > 1.1 || Math.abs(v.y) > 1.1;
        m.el.style.display = off ? 'none' : '';
        if (off) return;
        const x = ((v.x + 1) / 2) * w, y = ((1 - v.y) / 2) * h;
        m.el.style.transform = `translate(${x.toFixed(1)}px,${y.toFixed(1)}px)`;
        if (!m.pin) return;
        // a name that would cover an earlier label shrinks to its number (hover still shows the name)
        const top = y - (m.tall ? 60 : 32) - 24, box = (bw) => [x - bw / 2, top, x + bw / 2, top + 24];
        let b = box(numbers ? 24 : m.w);
        const hit = !numbers && boxes.some((q) => b[0] < q[2] && b[2] > q[0] && b[1] < q[3] && b[3] > q[1]);
        if (hit) b = box(24);
        m.el.classList.toggle('num', numbers || hit); boxes.push(b);
    });
    const d = R.controls.target.clone().sub(R.camera.position), head = Math.atan2(d.x, -d.z) * R2D;
    const rose = R.ov.compass.querySelector('.rose'); if (rose) rose.setAttribute('transform', `rotate(${(-head).toFixed(1)})`);
}

// ---- numbered labels
function partAnchors() {
    const out = {}, ms = [...R.panelMeshes.values()];
    if (ms.length) {
        const c = new THREE.Vector3(); ms.forEach((m) => c.add(m.position)); c.divideScalar(ms.length);
        const near = ms.reduce((a, m) => (m.position.distanceTo(c) < a.position.distanceTo(c) ? m : a), ms[0]);
        out.panels = near.position.clone().add(new THREE.Vector3(0, 0.15, 0));
    }
    const legs = R.structPick || [];
    if (legs.length) { const L = legs.reduce((a, p) => (p.position.distanceTo(R.camera.position) < a.position.distanceTo(R.camera.position) ? p : a), legs[0]); out.structure = L.position.clone(); }
    else if (ms.length) out.structure = ms[ms.length - 1].position.clone().add(new THREE.Vector3(0, -0.08, 0));
    const a = R.house && R.house.anchors;
    if (a) { ['la', 'dcdb', 'inverter', 'acdb', 'meter', 'board', 'pole'].forEach((k) => { if (a[k]) out[k] = a[k]; }); if (a.pits.length) out.earthing = a.pits[Math.min(1, a.pits.length - 1)]; }
    return out;
}
function addPins() {
    const T = S.house.tools; R.pinList = [];
    const at = partAnchors();
    PARTS.forEach(([k, name], i) => {
        if (!at[k]) return;
        const num = R.pinList.length + 1;
        R.pinList.push({ k, name, p: at[k], num });
        if (T.pins === 'off') return;
        const m = mark(`<span class="rd-pin-tag"><b>${num}</b><span>${esc(name)}</span></span>`, at[k], 'rd-pin' + (T.pins === 'numbers' ? ' num' : '') + (i % 2 ? ' tall' : ''), k);
        m.el.title = name + ' – click for details'; m.pin = true; m.tall = i % 2 === 1; m.w = name.length * 6.8 + 38;
    });
}
function legend() {
    const ov = R.ov, T = S.house.tools, rows = [];
    if (T.pins === 'numbers' && R.pinList.length) rows.push('<div class="fw-semibold">Parts</div>' + R.pinList.map((p) => `<div class="rd-lg" data-card="${p.k}"><b class="rd-n">${p.num}</b> ${esc(p.name)}</div>`).join(''));
    if (T.wire && R.house) {
        const len = {}; R.house.wires.forEach(({ kind, t }) => { len[kind] = (len[kind] || 0) + t.length; });
        rows.push('<div class="fw-semibold">Wiring</div>' + Object.entries(WIRE).filter(([k]) => len[k]).map(([k, [c, name]]) => `<div class="rd-lg"><i style="background:#${c.toString(16).padStart(6, '0')}"></i> ${name} · ${Math.ceil(len[k])} m</div>`).join(''));
    }
    if (T.joints && R.jointCount) rows.push('<div class="fw-semibold">Joints</div>' + Object.entries(JOINT).filter(([k]) => R.jointCount[k]).map(([k, [c, name]]) => `<div class="rd-lg"><i class="dot" style="background:#${c.toString(16).padStart(6, '0')}"></i> ${name}: ${R.jointCount[k]}</div>`).join(''));
    ov.legend.innerHTML = rows.join('<hr class="my-1">'); ov.legend.hidden = !rows.length;
    ov.legend.querySelectorAll('[data-card]').forEach((d) => d.addEventListener('click', () => showCard(d.dataset.card)));
}

// ---- wiring view and joints
function applyWiring() {
    if (!S.house.tools.wire || !R.house) return;
    const keep = new Set(['dcdb', 'inverter', 'acdb', 'meter', 'board', 'la', 'pole']), panels = new Set(R.panelMeshes.values());
    R.model.traverse((o) => {
        if (!o.isMesh || o.userData.wire || o.userData.dot || keep.has(o.userData.card) || o.parent === R.tools) return;
        o.material = panels.has(o) ? GHOST_PANEL : GHOST; o.castShadow = false;
    });
    R.house.wires.forEach(({ kind, t }) => { t.mesh.material = wireMats[kind]; t.mesh.visible = true; });
}
function addJoints() {
    R.jointCount = null;
    if (!S.house.tools.joints || !R.house) return;
    const geo = { mc4: new THREE.BoxGeometry(0.16, 0.07, 0.07), gland: new THREE.CylinderGeometry(0.05, 0.05, 0.07, 12), bend: new THREE.SphereGeometry(0.075, 12, 8), clamp: new THREE.BoxGeometry(0.12, 0.035, 0.12) };
    const mats = {}; Object.entries(JOINT).forEach(([k, [c]]) => { mats[k] = new THREE.MeshBasicMaterial({ color: c }); });
    const count = {}, put = (p, k) => { const m = new THREE.Mesh(geo[k], mats[k]); m.position.copy(p); R.tools.add(m); count[k] = (count[k] || 0) + 1; };
    R.house.joints.forEach((j) => put(j.p, j.kind));
    R.panelMeshes.forEach((m) => put(m.localToWorld(new THREE.Vector3(0, -0.06, 0)), 'mc4'));   // junction box and MC4 pair under every panel
    R.house.wires.forEach(({ kind, t }) => {
        if (kind === 'grid' || kind === 'ac') return;      // overhead wire / short runs between the boxes
        const L = t.length;
        for (let d = 0.8; d < L - 0.4; d += 1) put(t.path.getPointAt(d / L), 'clamp');
    });
    R.jointCount = count;
}

// ---- sizes
function addDims() {
    if (!S.house.tools.dims) return;
    const list = activePanels(); if (!list.length) return;
    const { r, b } = frame(), { s, t, rise } = panelDims(), shape = roofShape(), H = +S.roof.h || 6, front = +S.p.front || 0;
    const corners = list.flatMap((p) => p.corners);
    const us = corners.map((c) => dot(c, r)), vs = corners.map((c) => dot(c, b));
    const u0 = Math.min(...us), u1 = Math.max(...us), w0 = Math.min(...vs), w1 = Math.max(...vs);
    const P = (u, v, h) => v3(u * r[0] + v * b[0], u * r[1] + v * b[1], h);
    const mat = new THREE.LineBasicMaterial({ color: 0xfacc15, depthTest: false });
    const seg = (A, B2, tick) => {
        const pts = [A, B2]; const g = new THREE.BufferGeometry().setFromPoints(pts); const l = new THREE.Line(g, mat); l.renderOrder = 11; R.tools.add(l);
        if (tick) [A, B2].forEach((q) => { const tg = new THREE.BufferGeometry().setFromPoints([q.clone().add(tick), q.clone().sub(tick)]); const tl = new THREE.Line(tg, mat); tl.renderOrder = 11; R.tools.add(tl); });
    };
    const roofAt = (u, v) => H + (shape ? roofRise([u * r[0] + v * b[0], u * r[1] + v * b[1]]) : 0) + 0.06;
    const hw = roofAt((u0 + u1) / 2, w0 - 0.4), hd = roofAt(u1 + 0.4, (w0 + w1) / 2);
    seg(P(u0, w0 - 0.4, hw), P(u1, w0 - 0.4, hw), P(0, 0.15, 0).sub(P(0, 0, 0)));
    mark(`Array width ${mft(u1 - u0)}`, P((u0 + u1) / 2, w0 - 0.4, hw), 'rd-dim');
    seg(P(u1 + 0.4, w0, hd), P(u1 + 0.4, w1, hd), P(0.15, 0, 0).sub(P(0, 0, 0)));
    mark(`Array depth ${mft(w1 - w0)}`, P(u1 + 0.4, (w0 + w1) / 2, hd), 'rd-dim');
    if (shape) mark('Panels clamped flush on the roof', P((u0 + u1) / 2, (w0 + w1) / 2, roofAt((u0 + u1) / 2, (w0 + w1) / 2) + 0.4), 'rd-dim');
    else if (front > 0.05) {
        // legs of the corner panel nearest the front-right corner
        const c = list.reduce((a, p) => (dot(p.c, r) - dot(p.c, b) > dot(a.c, r) - dot(a.c, b) ? p : a), list[0]);
        const half = (s * Math.cos(t)) / 2 * 0.85, cu = dot(c.c, r) + 0.35, cv = dot(c.c, b);
        [['Front leg', -half, front], ['Back leg', half, front + rise]].forEach(([name, off, hgt]) => {
            seg(P(cu, cv + off, H), P(cu, cv + off, H + hgt), P(0.08, 0, 0).sub(P(0, 0, 0)));
            mark(`${name} ${mft(hgt)}`, P(cu, cv + off, H + hgt / 2), 'rd-dim');
        });
        if (front >= 1.5) {   // raised structure: the space under the panels can be used
            const box = new THREE.Mesh(new THREE.BoxGeometry(u1 - u0, front - 0.05, w1 - w0), new THREE.MeshBasicMaterial({ color: 0x22c55e, transparent: true, opacity: 0.12, depthWrite: false }));
            box.position.copy(P((u0 + u1) / 2, (w0 + w1) / 2, H + (front - 0.05) / 2)); box.rotation.y = Math.atan2(r[1], r[0]); R.tools.add(box);
            mark(`<i class="bi bi-box-seam"></i> Usable space under the panels · ${ftin(front)} clear · ${Math.round((u1 - u0) * (w1 - w0))} m² (${Math.round((u1 - u0) * (w1 - w0) * 10.764)} sq ft)`, P((u0 + u1) / 2, (w0 + w1) / 2, H + 0.6), 'rd-dim green');
        }
    }
    // building height at the corner nearest the camera
    const q = S.roof.pts.reduce((a, p) => (v3(p[0], p[1], 0).distanceTo(R.camera.position) < v3(a[0], a[1], 0).distanceTo(R.camera.position) ? p : a), S.roof.pts[0]);
    const cn = centroid(S.roof.pts), dl = Math.hypot(q[0] - cn[0], q[1] - cn[1]) || 1, o = [q[0] + ((q[0] - cn[0]) / dl) * 0.5, q[1] + ((q[1] - cn[1]) / dl) * 0.5];
    seg(v3(o[0], o[1], 0), v3(o[0], o[1], H), new THREE.Vector3(0.15, 0, 0));
    mark(`Building ${mft(H)}`, v3(o[0], o[1], H / 2), 'rd-dim');
}

// ---- person for scale
function addPerson() {
    if (!S.house.tools.person) return;
    const roof = S.roof.pts, list = activePanels(), H = +S.roof.h || 6, shape = roofShape();
    const xs = roof.map((p) => p[0]), ys = roof.map((p) => p[1]);
    let best = null;
    for (let x = Math.min(...xs) + 0.6; x <= Math.max(...xs) - 0.6; x += 0.4) for (let y = Math.min(...ys) + 0.6; y <= Math.max(...ys) - 0.6; y += 0.4) {
        const q = [x, y]; if (!inside(q, roof) || minEdgeDist(q, roof) < 0.6) continue;
        if (S.obs.some((o) => o.type !== 'tree' && inside(q, obsPoly(o)))) continue;
        const dp = list.length ? Math.min(...list.map((p) => Math.hypot(p.c[0] - x, p.c[1] - y))) : 2;
        if (dp < 1.3) continue;
        const sc = Math.abs(dp - 1.8); if (!best || sc < best.sc) best = { q, sc };
    }
    const g = new THREE.Group();
    const skin = new THREE.MeshStandardMaterial({ color: 0xb97a4a, roughness: 0.8 }), shirt = new THREE.MeshStandardMaterial({ color: 0xf59e0b, roughness: 0.8 }), pant = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.9 });
    const part = (geo, m, x, y) => { const p = new THREE.Mesh(geo, m); p.position.set(x, y, 0); p.castShadow = true; g.add(p); return p; };
    [-0.1, 0.1].forEach((x) => part(new THREE.CylinderGeometry(0.075, 0.065, 0.86, 10), pant, x, 0.43));
    part(new THREE.CylinderGeometry(0.2, 0.17, 0.6, 12), shirt, 0, 1.15).scale.z = 0.6;
    [-0.26, 0.26].forEach((x) => { const a = part(new THREE.CylinderGeometry(0.05, 0.045, 0.62, 8), shirt, x, 1.12); a.rotation.z = x > 0 ? 0.08 : -0.08; });
    part(new THREE.SphereGeometry(0.115, 16, 12), skin, 0, 1.585);
    let base;
    if (best) base = v3(best.q[0], best.q[1], H + (shape ? roofRise(best.q) : 0));
    else base = R.house ? R.house.wallMid.clone().addScaledVector(R.house.outDir, 2.6).setY(0) : R.target.clone().setY(0).add(new THREE.Vector3(R.ext, 0, 0));
    g.position.copy(base);
    const look = R.panelMeshes.size ? [...R.panelMeshes.values()][0].position : R.target; g.rotation.y = Math.atan2(look.x - base.x, look.z - base.z);
    R.tools.add(g);
    mark(`<i class="bi bi-person-standing"></i> 1.7 m (5' 7")`, base.clone().add(new THREE.Vector3(0, 1.95, 0)), 'rd-dim');
}

// ---- obstacles on / off (view only)
function hideMenu() {
    const ov = R.ov, T = S.house.tools, types = [];
    const have = new Set(S.obs.map((o) => o.type));
    [['tank', 'Water tanks'], ['room', 'Staircase room (mumty)'], ['tree', 'Trees'], ['shape', 'Drawn obstacles']].forEach(([k, n]) => { if (have.has(k)) types.push([k, n]); });
    if (!roofShape() && (+S.roof.parapet || 0) > 0.01) types.push(['parapet', 'Parapet wall']);
    ov.hideMenu.innerHTML = '<div class="fw-semibold mb-1">Show on the roof</div>' + (types.length ? types.map(([k, n]) => `<label class="d-flex align-items-center gap-2"><input type="checkbox" class="form-check-input mt-0" data-k="${k}" ${T.hide[k] ? '' : 'checked'}> ${n}</label>`).join('') : '<div class="text-muted">No tanks, rooms, trees or parapet on this roof.</div>')
        + '<div class="text-muted mt-1" style="font-size:.7rem">Only hides them in the picture; their shadows still count.</div>';
    ov.hideMenu.hidden = !ov.hideMenu.hidden;
    ov.hideMenu.querySelectorAll('[data-k]').forEach((c) => c.addEventListener('change', () => { T.hide[c.dataset.k] = !c.checked; S.dirty = true; build3d(); startLoop(); }));
}
function applyHide() {
    const h = S.house.tools.hide;
    R.model.traverse((o) => { if (o.userData.obs) o.visible = !h[o.userData.obs]; });
}

// ---- summary line
function summary() {
    const ov = R.ov, e = computeEnergy(), hs = houseSpec(), l = hs.len;
    const shape = roofShape(), type = { flat: 'Flat RCC roof', shed: 'One-slope roof', gable: 'Gable roof', hip: 'Hip roof' }[S.roof.type || 'flat'] || 'Roof';
    const raised = !shape && (+S.p.front || 0) >= 1.5 ? ' (raised)' : '';
    const bits = [`<i class="bi bi-house"></i> ${type}${raised}`, `${hs.facing}-facing, ${hs.tilt}°`, `<b>${e.kw.toFixed(2)} kW</b> · ${e.n} × ${hs.watt} W panels`];
    if (R.house) bits.push(`${hs.inverterKw} kW inverter`, `Cable ≈ ${Math.ceil(l.dc + l.ac)} m + earthing ${Math.ceil(l.earth)} m`);
    if (e.kwh) bits.push(`≈ ${Math.round(e.kwh / 12).toLocaleString('en-IN')} units / month`);
    ov.sum.innerHTML = '<span>' + bits.join('<span class="sep">·</span>') + '</span>';
    R.sumText = bits.map((t) => t.replace(/<[^>]+>/g, '').trim()).join('  ·  ');
    ov.sum.firstChild.title = R.sumText;
}

// ---- camera: fly, top, reset
function flyTo(pos, tgt, ms = 900) {
    const p0 = R.camera.position.clone(), t0 = R.controls.target.clone(), start = performance.now();
    R.flying = true;
    const step = (now) => {
        const k = Math.min(1, (now - start) / ms), e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2;
        R.camera.position.lerpVectors(p0, pos, e); R.controls.target.lerpVectors(t0, tgt, e); R.controls.update(); render3d();
        if (k < 1) requestAnimationFrame(step); else R.flying = false;
    };
    requestAnimationFrame(step);
}
function topView() {
    if (R.topFrom) { const f = R.topFrom; R.topFrom = null; flyTo(f.pos, f.tgt); return; }
    R.topFrom = { pos: R.camera.position.clone(), tgt: R.controls.target.clone() };
    flyTo(R.target.clone().add(new THREE.Vector3(0, Math.max(14, R.ext * 2.4), 0.01)), R.target.clone());
}
function resetView() {
    if (R.house) {
        const h = R.house, d = Math.max(9, (R.ext || 10) * 1.1), side = new THREE.Vector3(-h.outDir.z, 0, h.outDir.x);
        flyTo(h.wallMid.clone().addScaledVector(h.outDir, d).addScaledVector(side, d * 0.45).setY(R.target.y * 0.6 + d * 0.45), h.wallMid.clone().setY(Math.max(1.5, R.target.y * 0.5)));
    } else flyTo(R.target.clone().add(new THREE.Vector3(R.ext * 1.1, R.ext * 1.25, R.ext * 1.6)), R.target.clone());
}

// ---- guided tour
function startTour() {
    if (!R.pinList || !R.pinList.length) return;
    R.tourOn = { i: 0, auto: true }; tourStep();
}
function stopTour(userMoved) {
    if (!R || !R.tourOn) return;
    if (userMoved) { R.tourOn.auto = false; clearTimeout(R.tourT); tourBar(); return; }
    clearTimeout(R.tourT); R.tourOn = null; R.ov.tour.hidden = true; showCard(null);
    R.ov.layer.querySelectorAll('.rd-pin.hot').forEach((e) => e.classList.remove('hot')); railState();
}
function tourStep() {
    const T = R.tourOn; if (!T) return;
    const st = R.pinList[T.i], dist = ['panels', 'la', 'pole'].includes(st.k) ? Math.max(8, R.ext * 0.9) : st.k === 'structure' ? 5 : 4.2;
    const dir = R.camera.position.clone().sub(R.controls.target).normalize();
    if (R.house && ['dcdb', 'inverter', 'acdb', 'meter', 'board', 'earthing'].includes(st.k)) dir.copy(R.house.outDir).add(new THREE.Vector3(0, 0.35, 0)).normalize();
    if (dir.y < 0.25) { dir.y = 0.25; dir.normalize(); }
    flyTo(st.p.clone().addScaledVector(dir, dist), st.p.clone());
    showCard(st.k);
    R.ov.layer.querySelectorAll('.rd-pin').forEach((e) => e.classList.toggle('hot', e.dataset.card === st.k));
    tourBar();
    clearTimeout(R.tourT);
    if (T.auto) R.tourT = setTimeout(() => { if (!R.tourOn) return; if (T.i < R.pinList.length - 1) { T.i++; tourStep(); } else stopTour(); }, 5500);
}
function tourBar() {
    const T = R.tourOn, bar = R.ov.tour; if (!T) return;
    const st = R.pinList[T.i];
    bar.innerHTML = `<button type="button" data-t="prev" title="Back"><i class="bi bi-chevron-left"></i></button><span><b>${st.num}/${R.pinList.length}</b> ${esc(st.name)}</span>
        <button type="button" data-t="auto" title="${T.auto ? 'Pause' : 'Play'}"><i class="bi ${T.auto ? 'bi-pause-fill' : 'bi-play-fill'}"></i></button><button type="button" data-t="next" title="Next"><i class="bi bi-chevron-right"></i></button><button type="button" data-t="stop" title="End the tour"><i class="bi bi-x-lg"></i></button>`;
    bar.hidden = false;
    bar.querySelectorAll('[data-t]').forEach((b) => b.addEventListener('click', () => {
        const a = b.dataset.t;
        if (a === 'stop') return stopTour();
        if (a === 'auto') T.auto = !T.auto;
        if (a === 'prev') { T.i = Math.max(0, T.i - 1); T.auto = false; }
        if (a === 'next') { T.i = Math.min(R.pinList.length - 1, T.i + 1); T.auto = false; }
        tourStep();
    }));
}

// ---- measuring tape
function measureClick(ray) {
    const list = []; R.model.traverse((o) => { if (o.isMesh && o.visible && !o.userData.dot) list.push(o); }); list.push(R.ground);
    const hit = ray.intersectObjects(list, false)[0]; if (!hit) return;
    if (R.measure.pts.length >= 2) R.measure.pts = [];
    R.measure.pts.push(hit.point.clone());
    afterBuild(); render3d();
}
function clearMeasure() { if (R.measure) R.measure.pts = []; afterBuild(); render3d(); }
function drawMeasure() {
    const P = R.measure.pts, mat = new THREE.MeshBasicMaterial({ color: 0xef4444, depthTest: false });
    P.forEach((p) => { const s = new THREE.Mesh(new THREE.SphereGeometry(0.09, 12, 8), mat); s.position.copy(p); s.renderOrder = 13; R.tools.add(s); });
    if (P.length === 2) {
        const l = new THREE.Line(new THREE.BufferGeometry().setFromPoints(P), new THREE.LineBasicMaterial({ color: 0xef4444, depthTest: false })); l.renderOrder = 13; R.tools.add(l);
        const d = P[0].distanceTo(P[1]), flat = Math.hypot(P[0].x - P[1].x, P[0].z - P[1].z), up = Math.abs(P[0].y - P[1].y);
        mark(`<b>${mft(d)}</b><br><small>across ${flat.toFixed(2)} m · height ${up.toFixed(2)} m</small>`, P[0].clone().lerp(P[1], 0.5), 'rd-dim red');
    }
}

// ---- save the view as a picture (with the labels and the summary line drawn in)
function savePicture() {
    render3d();
    const src = R.renderer.domElement, W = src.width, Hh = src.height, k = W / R.box.clientWidth, foot = Math.round(46 * k);
    const c = document.createElement('canvas'); c.width = W; c.height = Hh + foot; const x = c.getContext('2d');
    x.drawImage(src, 0, 0);
    x.font = `600 ${Math.round(12 * k)}px system-ui, sans-serif`; x.textBaseline = 'middle';
    R.marks.forEach((m) => {
        if (m.el.style.display === 'none') return;
        const tr = /translate\(([-\d.]+)px,\s*([-\d.]+)px\)/.exec(m.el.style.transform); if (!tr) return;
        if (!m.el.classList.contains('rd-pin')) {   // sizes and measurements: yellow / green / red tags
            const tg = m.el.firstChild, bg = getComputedStyle(tg).backgroundColor, lines = tg.innerText.split('\n').filter(Boolean);
            const lw = Math.max(...lines.map((l) => x.measureText(l).width)) + 14 * k, lh = 15 * k * lines.length + 6 * k;
            const cx = +tr[1] * k, cy = +tr[2] * k;
            x.fillStyle = bg; x.beginPath(); x.roundRect(cx - lw / 2, cy - lh / 2, lw, lh, 6 * k); x.fill();
            x.fillStyle = '#111'; x.textAlign = 'center'; lines.forEach((l, i) => x.fillText(l, cx, cy - lh / 2 + 3 * k + 15 * k * (i + 0.55)));
            return;
        }
        const px = +tr[1] * k, py = +tr[2] * k, stem = (m.el.classList.contains('tall') ? 60 : 32) * k;
        const txt = m.el.textContent.replace(/^\d+/, '').trim(), num = m.el.querySelector('b').textContent;
        const tw = m.el.classList.contains('num') ? 0 : x.measureText(txt).width + 12 * k, bw = 24 * k + tw, by = py - stem - 12 * k;
        x.strokeStyle = 'rgba(255,255,255,.9)'; x.lineWidth = 2 * k; x.beginPath(); x.moveTo(px, py); x.lineTo(px, by + 12 * k); x.stroke();
        x.fillStyle = 'rgba(15,23,42,.86)'; x.beginPath(); x.roundRect(px - bw / 2, by, bw, 24 * k, 12 * k); x.fill();
        x.fillStyle = '#f59e0b'; x.beginPath(); x.arc(px - bw / 2 + 12 * k, by + 12 * k, 9 * k, 0, 7); x.fill();
        x.fillStyle = '#111'; x.textAlign = 'center'; x.fillText(num, px - bw / 2 + 12 * k, by + 12.5 * k);
        if (tw) { x.fillStyle = '#fff'; x.textAlign = 'left'; x.fillText(txt, px - bw / 2 + 26 * k, by + 12.5 * k); }
    });
    x.fillStyle = '#0f172a'; x.fillRect(0, Hh, W, foot);
    x.fillStyle = '#fff'; x.textAlign = 'left'; x.font = `500 ${Math.round(13 * k)}px system-ui, sans-serif`;
    x.fillText(R.sumText || '', 12 * k, Hh + foot / 2, W - 24 * k);
    const a = document.createElement('a'); a.download = 'solar-design-' + ((INIT.data && INIT.name) || 'view').replace(/[^\w-]+/g, '-').slice(0, 40) + '.png';
    a.href = c.toDataURL('image/png'); document.body.appendChild(a); a.click(); a.remove();
}

// ---- sun study panel
function sunPanel(ov) {
    const T = S.house.tools, p = ov.sunp;
    p.innerHTML = `<div class="d-flex justify-content-between align-items-center mb-1"><b><i class="bi bi-brightness-alt-high text-warning"></i> Sun study</b><button type="button" class="btn-close btn-close-white" data-x aria-label="Close"></button></div>
        <div class="rd-row"><span>Date</span><b data-date></b></div><input type="range" class="form-range" min="1" max="365" step="1" data-day>
        <div class="rd-row"><span>Time (IST)</span><b data-time></b></div>
        <div class="d-flex gap-1 align-items-center"><input type="range" class="form-range" min="5" max="19" step="0.05" data-hour><button type="button" class="btn btn-sm btn-warning py-0 px-2" data-play title="Play the day"><i class="bi bi-play-fill"></i></button></div>
        <div class="d-flex flex-wrap gap-1 my-1"><button type="button" class="btn btn-sm btn-outline-light py-0" data-q="172">21 Jun noon</button><button type="button" class="btn btn-sm btn-outline-light py-0" data-q="355">21 Dec noon</button><button type="button" class="btn btn-sm btn-outline-light py-0" data-q="now">Now</button></div>
        <div data-facts class="rd-facts"></div>
        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" data-t="dayPath"> This day's path, with clock hours</label>
        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" data-t="paths"> 21 Jun · 21 Mar/Sep · 21 Dec paths</label>
        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" data-t="ana"> Hour figures through the year</label>`;
    const q = (s) => p.querySelector(s);
    q('[data-x]').addEventListener('click', () => tool('sun'));
    q('[data-day]').addEventListener('input', (e) => { S.sun.day = +e.target.value; S.sun.month = monthOfDay(S.sun.day); $('sunMonth').value = S.sun.month; S.dirty = true; sunLabel(); renderPlan(); updateSun(); dayWindowLater(); });
    q('[data-hour]').addEventListener('input', (e) => { S.sun.hour = toSolar(+e.target.value); $('sunHour').value = S.sun.hour; sunLabel(); renderPlan(); updateSun(); });
    q('[data-play]').addEventListener('click', () => $('btnPlay').click());
    p.querySelectorAll('[data-q]').forEach((b) => b.addEventListener('click', () => {
        const now = new Date(), ist = new Date(now.getTime() + (now.getTimezoneOffset() + 330) * 60000);
        const n = b.dataset.q === 'now' ? Math.min(365, Math.floor((ist - new Date(ist.getFullYear(), 0, 0)) / 864e5)) : +b.dataset.q;
        S.sun.day = n; S.sun.month = monthOfDay(n); $('sunMonth').value = S.sun.month;
        S.sun.hour = b.dataset.q === 'now' ? toSolar(ist.getHours() + ist.getMinutes() / 60, n) : 12;
        $('sunHour').value = S.sun.hour; S.dirty = true; sunLabel(); renderPlan(); updateSun(); dayWindowLater();
    }));
    p.querySelectorAll('[data-t]').forEach((c) => { c.checked = !!T[c.dataset.t]; c.addEventListener('change', () => { T[c.dataset.t] = c.checked; if (c.dataset.t === 'paths' && $('sunPathChk')) $('sunPathChk').checked = c.checked; S.dirty = true; updateSun(); }); });
}
/** Panels in direct sun at this sun position (a ray from each panel towards the sun). */
function panelsInSun(sp) {
    const ms = [...R.panelMeshes.values()]; if (!ms.length || sp.alt <= 0) return { lit: 0, n: ms.length };
    R.model.updateMatrixWorld(true);
    const ray = new THREE.Raycaster(), dir = sunVec3(sp.alt, sp.az); ray.far = 200;
    let lit = 0;
    ms.forEach((m) => {
        const nrm = new THREE.Vector3(0, 1, 0).applyQuaternion(m.quaternion);
        if (nrm.dot(dir) <= 0) return;
        ray.set(m.position.clone().addScaledVector(nrm, 0.05), dir);
        if (!ray.intersectObjects(R.casters, false).some((h) => h.object !== m)) lit++;
    });
    return { lit, n: ms.length };
}
let dayWinTimer = null;
function dayWindowLater() { clearTimeout(dayWinTimer); dayWinTimer = setTimeout(() => { dayWinTimer = null; if (R) { R.dayWin = dayWindow(); sunPanelSync(); } }, 350); }
/** On the chosen day: from when to when every panel is in full sun. */
function dayWindow() {
    const n = curDay(), st = sunTimes(n); if (!st || !R.panelMeshes.size) return null;
    let from = null, to = null;
    for (let h = st.rise + 0.25; h < st.set; h += 0.25) { const r = panelsInSun(sunPosDay(n, h)); if (r.n && r.lit === r.n) { if (from === null) from = h; to = h; } }
    return { n, from, to };
}
function sunPanelSync() {
    if (!R || !R.ov || !R.ov.sunp || R.ov.sunp.hidden) return;
    const p = R.ov.sunp, q = (s) => p.querySelector(s), n = curDay(), sp = curSun(), st = sunTimes(n), clock = toClock(+S.sun.hour);
    q('[data-day]').value = n; q('[data-date]').textContent = dayName(n);
    q('[data-hour]').value = clock.toFixed(2); q('[data-time]').textContent = hhmm(clock);
    q('[data-play] i').className = 'bi ' + (playTimer ? 'bi-pause-fill' : 'bi-play-fill');
    const now = panelsInSun(sp), dw = R.dayWin && R.dayWin.n === n ? R.dayWin : null;
    if (!dw && !dayWinTimer) dayWindowLater();
    const rows = [];
    if (st) rows.push(`<div class="rd-row"><span><i class="bi bi-sunrise"></i> Sunrise</span><b>${hhmm(toClock(st.rise, n))}</b></div><div class="rd-row"><span><i class="bi bi-sunset"></i> Sunset</span><b>${hhmm(toClock(st.set, n))}</b></div><div class="rd-row"><span>Daylight</span><b>${Math.floor(st.len)} h ${Math.round((st.len % 1) * 60)} min</b></div>`);
    rows.push(`<div class="rd-row"><span>Sun now</span><b>${sp.alt > 0 ? Math.round(sp.alt) + '° high, ' + POINTS16[Math.round(sp.az / 22.5) % 16] : 'below the horizon'}</b></div>`);
    rows.push(`<div class="rd-row"><span>Solar noon</span><b>${hhmm(toClock(12, n))}</b></div>`);
    if (now.n) rows.push(`<div class="rd-row"><span>Panels in full sun</span><b class="${now.lit === now.n ? 'text-success' : 'text-warning'}">${now.lit} of ${now.n}</b></div>`);
    if (dw) rows.push(`<div class="rd-row"><span>No shade on any panel</span><b>${dw.from === null ? '—' : hhmm(toClock(dw.from, n)) + '–' + hhmm(toClock(dw.to, n))}</b></div>`);
    q('[data-facts]').innerHTML = rows.join('');
}

document.querySelectorAll('[data-front]').forEach((b) => b.addEventListener('click', () => {
    if (roofShape()) return alert('Sloped roof: the panels are clamped flush on the roof, no legs.');
    S.p.front = +b.dataset.front; $('pFront').value = S.p.front; changed({ geometry: true });
}));
// view switching
function switchView(v) {
    document.querySelectorAll('[data-view]').forEach((b) => b.classList.toggle('active', b.dataset.view === v));
    $('plan').hidden = v !== 'plan'; $('view3d').hidden = v !== '3d';
    if ($('zoomBar')) $('zoomBar').hidden = v !== 'plan';
    if ($('drawBar')) $('drawBar').hidden = v !== 'plan' || S.mode !== 'draw';
    $('houseBar') && $('houseBar').classList.toggle('d-none', v !== '3d');
    if (v === '3d') { init3d(); build3d(); resize3d(); startLoop(); }
}
document.querySelectorAll('[data-view]').forEach((b) => b.addEventListener('click', () => switchView(b.dataset.view)));

// ------------------------------------------------------------------ shading simulation
async function simulate() {
    init3d(); build3d();
    R.model.updateMatrixWorld(true);
    const list = activePanels();
    $('simProgWrap').hidden = false; $('btnSimulate').disabled = true;
    const ray = new THREE.Raycaster(); ray.far = 200;
    const { a, s } = panelDims();
    const samples = [];
    for (const fu of [-1 / 3, 0, 1 / 3]) for (const fs of [-0.3, 0.3]) samples.push(new THREE.Vector3(fu * a, 0.03, fs * s));
    const per = new Map(list.map((p) => [p.key, { sh: 0, tot: 0 }]));
    const monthSh = new Array(12).fill(0), monthTot = new Array(12).fill(0);
    const pts = new Map(), normals = new Map();
    list.forEach((p) => {
        const m = R.panelMeshes.get(p.key); if (!m) return;
        pts.set(p.key, samples.map((v) => v.clone().applyMatrix4(m.matrixWorld)));
        normals.set(p.key, new THREE.Vector3(0, 1, 0).applyQuaternion(m.getWorldQuaternion(new THREE.Quaternion())));
    });
    for (let mo = 0; mo < 12; mo++) {
        for (let h = 6; h <= 18; h += 0.5) {
            const sp = sunPos(mo, h);
            if (sp.alt < 2) continue;
            const dir = sunVec3(sp.alt, sp.az), strength = Math.pow(Math.sin(sp.alt * D2R), 0.5);
            list.forEach((p) => {
                const m = R.panelMeshes.get(p.key), P = pts.get(p.key); if (!m) return;
                const w = Math.max(0, normals.get(p.key).dot(dir)) * strength;
                if (w <= 0) return;
                let blocked = 0;
                for (const o of P) {
                    ray.set(o, dir);
                    const hits = ray.intersectObjects(R.casters, false);
                    if (hits.some((x) => x.object !== m && x.distance > 0.02)) blocked++;
                }
                const frac = blocked / P.length, rec = per.get(p.key);
                rec.sh += w * frac; rec.tot += w; monthSh[mo] += w * frac; monthTot[mo] += w;
            });
        }
        $('simProg').style.width = ((mo + 1) / 12) * 100 + '%';
        await new Promise((r) => setTimeout(r, 0));
    }
    const perPanel = {};
    per.forEach((v, k) => { perPanel[k] = v.tot ? +(DIRECT_SHARE * (v.sh / v.tot) * 100).toFixed(2) : 0; });
    S.sim = { perPanel, monthlyLoss: monthTot.map((t, i) => (t ? +(DIRECT_SHARE * (monthSh[i] / t) * 100).toFixed(2) : 0)), stale: false };
    $('simProgWrap').hidden = true; $('btnSimulate').disabled = false;
    results(); renderPlan(); if ($('heatOn').checked) build3d();
}
$('btnSimulate').addEventListener('click', () => { if (!activePanels().length) return alert('Place some panels first.'); simulate(); });

// ------------------------------------------------------------------ snapshot, save, quotation
function snapshot() {
    init3d(); R.plain = true; build3d(); R.plain = false;
    const { renderer, camera } = R;
    const prevSize = renderer.getSize(new THREE.Vector2()), prevPos = camera.position.clone(), prevAspect = camera.aspect, prevRatio = renderer.getPixelRatio();
    renderer.setPixelRatio(1); renderer.setSize(1200, 760, false);
    camera.aspect = 1200 / 760; camera.updateProjectionMatrix();
    camera.position.copy(R.target).add(new THREE.Vector3(R.ext * 1.0, R.ext * 1.15, R.ext * 1.5)); camera.lookAt(R.target);
    const keep = { month: S.sun.month, hour: S.sun.hour, day: S.sun.day };
    S.sun.month = 2; S.sun.day = null; S.sun.hour = 10.5; updateSun();
    renderer.render(R.scene, camera);
    const url = renderer.domElement.toDataURL('image/png');
    S.sun.month = keep.month; S.sun.hour = keep.hour; S.sun.day = keep.day;
    camera.position.copy(prevPos); camera.lookAt(R.controls.target); renderer.setPixelRatio(prevRatio);
    renderer.setSize(prevSize.x || 1, prevSize.y || 1, false); camera.aspect = prevAspect; camera.updateProjectionMatrix();
    R.controls.update(); build3d();
    return url;
}
async function save() {
    const name = $('dName').value.trim();
    if (!name) { $('dName').focus(); msg('Give the design a name.', true); return false; }
    $('btnSave') && ($('btnSave').disabled = true);
    try {
        if (activePanels().length && (!S.sim || S.sim.stale)) { msg('Running shading analysis…'); await simulate(); }
        if (!S.yield) { await new Promise((r) => { fetchYield(); setTimeout(r, 1500); }); }
        const e = computeEnergy();
        const body = {
            name, lead_id: $('dLead').value || null,
            latitude: $('dLat').value || null, longitude: $('dLng').value || null,
            data: { version: 1, roof: S.roof, obs: S.obs, p: S.p, removed: [...S.removed], added: [...S.added], target: S.target, sun: S.sun, sim: S.sim ? { perPanel: S.sim.perPanel, monthlyLoss: S.sim.monthlyLoss } : null,
                bg: S.bg ? Object.fromEntries(Object.entries(S.bg).filter(([k]) => k !== 'url')) : null, google: S.google, house: S.house },
            photo_ids: S.photos.map((p) => p.id),
            panel_item_id: S.p.itemId, panel_watt: S.p.watt, panel_count: e.n,
            kwh_per_kwp: S.yield ? S.yield.kwh_per_kwp : 0, shading_loss: e.loss || 0,
            monthly_kwh: e.monthly ? e.monthly.map((m) => +m.toFixed(1)) : [], yield_source: S.yield ? S.yield.source : null,
            snapshot: snapshot(),
        };
        msg('Saving…');
        const r = await fetch(INIT.urls.save, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': INIT.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) });
        const res = await r.json().catch(() => ({ ok: false, error: 'Unexpected reply from the server (HTTP ' + r.status + ').' }));
        if (!res.ok) { msg(res.error || 'Could not save.', true); return false; }
        S.dirty = false;
        if (!INIT.id) { location.href = res.url; return true; }
        msg(`Saved ${res.design_no} · ${res.capacity_kw} kW · ${Math.round(res.kwh_year).toLocaleString('en-IN')} kWh/year · ${new Date().toLocaleTimeString()}`);
        return true;
    } catch (err) { msg('Could not save: ' + err.message, true); return false; }
    finally { $('btnSave') && ($('btnSave').disabled = false); }
}
function msg(t, bad) { const m = $('saveMsg'); m.textContent = t; m.className = bad ? 'text-danger' : 'text-muted'; }
if ($('btnSave')) $('btnSave').addEventListener('click', save);
if ($('btnQuote')) $('btnQuote').addEventListener('click', async () => {
    if (!INIT.urls.quotation) return;
    if (S.dirty && INIT.canEdit && !(await save())) return;
    location.href = INIT.urls.quotation;
});
window.addEventListener('beforeunload', (e) => { if (S.dirty && INIT.canEdit) { e.preventDefault(); e.returnValue = ''; } });
['dName', 'dLead'].forEach((id) => $(id).addEventListener('change', () => { S.dirty = true; }));

// ------------------------------------------------------------------ photos
const csrfHeaders = { 'X-CSRF-TOKEN': INIT.csrf, 'X-Requested-With': 'XMLHttpRequest' };
function bgUrl() {
    if (!S.bg) return null;
    if (S.bg.source === 'google') return googleStaticUrl();
    return INIT.urls.photoBase + S.bg.photoId;
}
function bgCorners() {
    if (!S.bg || S.bg.hidden) return [];
    const b = S.bg, hw = (b.w * b.mpp) / 2, hh = (b.h * b.mpp) / 2, r = (b.rot || 0) * D2R;
    return [[-hw, -hh], [hw, -hh], [hw, hh], [-hw, hh]].map(([x, y]) => [b.cx + x * Math.cos(r) - y * Math.sin(r), b.cy + x * Math.sin(r) + y * Math.cos(r)]);
}
const texCache = new Map();
function bgTexture() {
    if (!S.bg || S.bg.hidden || !R) return null;
    if (S.bg.source === 'google' && R.plain) return null;
    const url = bgUrl(); if (!url) return null;
    if (texCache.has(url)) return texCache.get(url) || null;
    texCache.set(url, null);
    const loader = new THREE.TextureLoader(); loader.setCrossOrigin('anonymous');
    loader.load(url, (t) => { t.colorSpace = THREE.SRGBColorSpace; texCache.set(url, t); build3d(); }, undefined, () => texCache.set(url, false));
    return null;
}
async function upload(file, kind) {
    const fd = new FormData(); fd.append('photo', file); fd.append('kind', kind); if (INIT.id) fd.append('design_id', INIT.id);
    const r = await fetch(INIT.urls.photoUpload, { method: 'POST', headers: csrfHeaders, body: fd });
    const res = await r.json().catch(() => ({ ok: false, error: 'Upload failed (HTTP ' + r.status + ').' }));
    if (!res.ok) throw new Error(res.error || 'Upload failed.');
    return res;
}
function maybeUseGps(ph) {
    if (ph.lat == null || $('dLat').value) return;
    if (confirm(`This photo has a GPS position (${ph.lat}, ${ph.lng}). Use it as the site location?`)) {
        $('dLat').value = ph.lat; $('dLng').value = ph.lng; fetchYield(); changed({ geometry: true });
    }
}
function showBgCtl() {
    const b = S.bg;
    $('bgCtl').hidden = !b;
    if (!b) return;
    $('bgUploadCtl').hidden = b.source === 'google';
    $('bgOpacity').value = b.opacity ?? 0.75; $('bgRot').value = b.rot || 0; $('bgRotVal').textContent = (b.rot || 0) + '°';
    $('bgHide').innerHTML = b.hidden ? '<i class="bi bi-eye"></i> Show' : '<i class="bi bi-eye-slash"></i> Hide';
    $('bgInfo').textContent = b.source === 'google'
        ? `Google satellite · ${Math.round(b.w * b.mpp)} × ${Math.round(b.h * b.mpp)} m · shown live, not saved`
        : `Photo covers ${(b.w * b.mpp).toFixed(1)} × ${(b.h * b.mpp).toFixed(1)} m${b.calibrated ? '' : ' · set the scale!'}`;
}
$('bgFile').addEventListener('change', async () => {
    const f = $('bgFile').files[0]; $('bgFile').value = ''; if (!f) return;
    try {
        hint('Uploading photo…');
        const ph = await upload(f, 'plan');
        S.photos.push(ph);
        const c = centroid(S.roof.pts), ext = Math.max(...S.roof.pts.map((q) => Math.hypot(q[0] - c[0], q[1] - c[1]))) * 2 + 8;
        S.bg = { source: 'upload', photoId: ph.id, w: ph.w, h: ph.h, mpp: ext / Math.max(ph.w, ph.h), rot: 0, cx: c[0], cy: c[1], opacity: 0.75, calibrated: false };
        view = null; S.dirty = true; showBgCtl(); renderPlan(); build3d(); renderPhotos();
        hint('Now click "Set scale": click two points on the photo you know the distance between.');
        maybeUseGps(ph);
    } catch (e) { hint(''); alert(e.message); }
});
$('bgOpacity').addEventListener('input', () => { if (!S.bg) return; S.bg.opacity = +$('bgOpacity').value; S.dirty = true; renderPlan(); });
$('bgRot').addEventListener('input', () => { if (!S.bg) return; S.bg.rot = +$('bgRot').value; $('bgRotVal').textContent = S.bg.rot + '°'; S.dirty = true; renderPlan(); clearTimeout(rebuildTimer); rebuildTimer = setTimeout(build3d, 200); });
$('bgScale').addEventListener('click', () => { switchView('plan'); S.mode = 'scale'; S.scalePts = []; hint('Click two points on the photo whose real distance you know (e.g. the two ends of a wall). Esc cancels.'); renderPlan(); });
function scaleClick(p) {
    S.scalePts.push(p); renderPlan();
    if (S.scalePts.length < 2) return;
    const [a, b] = S.scalePts, d = Math.hypot(b[0] - a[0], b[1] - a[1]);
    setTimeout(() => {
        const real = parseFloat(prompt('Real distance between the two points, in metres', ''));
        if (Number.isFinite(real) && real > 0.2 && d > 0.05 && S.bg) {
            const k = real / d;
            S.bg.mpp *= k; S.bg.cx = a[0] + (S.bg.cx - a[0]) * k; S.bg.cy = a[1] + (S.bg.cy - a[1]) * k; S.bg.calibrated = true;
            view = null; S.dirty = true; showBgCtl(); build3d();
            hint('Scale set. Turn the photo so north is up, then trace the roof (Draw outline) over it.');
        } else hint('');
        S.mode = 'select'; S.scalePts = []; renderPlan();
    }, 30);
}
$('bgMove').addEventListener('click', () => {
    const on = S.mode !== 'movebg'; S.mode = on ? 'movebg' : 'select';
    $('plan').classList.toggle('move-bg', on); $('bgMove').classList.toggle('active', on);
    hint(on ? 'Drag the photo to line it up with the roof outline. Click "Move photo" again when done.' : '');
});
$('bgHide').addEventListener('click', () => { if (!S.bg) return; S.bg.hidden = !S.bg.hidden; S.dirty = true; showBgCtl(); renderPlan(); build3d(); });
$('bgRemove').addEventListener('click', () => { if (!S.bg || !confirm('Remove the background photo from this design?')) return; S.bg = null; view = null; S.dirty = true; showBgCtl(); renderPlan(); build3d(); });

// site photos
function renderPhotos() {
    const g = $('siteGrid'); g.innerHTML = '';
    S.photos.filter((p) => p.kind === 'site').forEach((ph) => {
        const d = document.createElement('div'); d.className = 'ph';
        d.innerHTML = `<img src="${ph.url}" alt="" loading="lazy" title="${(ph.caption || '').replace(/"/g, '&quot;')}">` + (INIT.canEdit ? '<button type="button" title="Delete">×</button>' : '');
        d.querySelector('img').addEventListener('click', () => window.open(ph.url, '_blank'));
        const del = d.querySelector('button');
        if (del) del.addEventListener('click', async () => {
            if (!confirm('Delete this photo?')) return;
            const r = await fetch(INIT.urls.photoBase + ph.id + '/delete', { method: 'POST', headers: csrfHeaders });
            const res = await r.json().catch(() => ({}));
            if (res.ok) { S.photos = S.photos.filter((x) => x !== ph); renderPhotos(); } else alert(res.error || 'Could not delete.');
        });
        g.appendChild(d);
    });
    if (!g.children.length) g.innerHTML = '<div class="small text-muted" style="grid-column:1/-1">Roof, tank, staircase, EB meter, the view south… anything useful for the team.</div>';
}
$('siteFiles').addEventListener('change', async () => {
    const files = [...$('siteFiles').files]; $('siteFiles').value = '';
    $('upProgWrap').hidden = false;
    for (let i = 0; i < files.length; i++) {
        try { const ph = await upload(files[i], 'site'); S.photos.push(ph); S.dirty = true; renderPhotos(); maybeUseGps(ph); } catch (e) { alert(files[i].name + ': ' + e.message); }
        $('upProg').style.width = ((i + 1) / files.length) * 100 + '%';
    }
    $('upProgWrap').hidden = true; $('upProg').style.width = '0%';
});

// ------------------------------------------------------------------ Google (needs a key in Settings)
const KEY = INIT.mapsKey;
function needKey() {
    alert('Google maps features need a Google Maps API key.\n\nAdministration → Settings → "Google Maps (3D roof design)", or google.mapsKey in .env.\nSee the User Manual (3D roof design) for how to get the key.');
    return false;
}
function siteLatLng() { const la = parseFloat($('dLat').value), ln = parseFloat($('dLng').value); return Number.isFinite(la) && Number.isFinite(ln) ? [la, ln] : null; }
/** metres per pixel of a Google static map at this zoom (scale=2 image). */
const mppAt = (latDeg, zoom) => (156543.03392 * Math.cos(latDeg * D2R)) / 2 ** zoom / 2;
function googleStaticUrl() {
    const ll = siteLatLng(); if (!KEY || !ll || !S.bg) return null;
    return `https://maps.googleapis.com/maps/api/staticmap?center=${ll[0]},${ll[1]}&zoom=${S.bg.zoom || 20}&size=640x640&scale=2&maptype=satellite&key=${encodeURIComponent(KEY)}`;
}
$('bgGoogle').addEventListener('click', () => {
    if (!KEY) return needKey();
    const ll = siteLatLng(); if (!ll) { alert('Set the site location first (Find on map, or type latitude / longitude).'); return; }
    const c = centroid(S.roof.pts), ext = Math.max(...S.roof.pts.map((q) => Math.hypot(q[0] - c[0], q[1] - c[1])));
    const zoom = ext > 35 ? 19 : 20;
    // The plan's (0,0) is the site location, so the map is centred on 0,0 and north-up; scale comes from the zoom.
    S.bg = { source: 'google', zoom, w: 1280, h: 1280, mpp: mppAt(ll[0], zoom), rot: 0, cx: 0, cy: 0, opacity: 0.9, calibrated: true };
    view = null; S.dirty = true; showBgCtl(); renderPlan(); build3d();
    hint('Satellite photo of the site. Drag the roof corners onto the real roof, or click "Detect roof".');
});

let mapsReady = null;
function loadMaps() {
    if (!KEY) return Promise.reject(new Error('no key'));
    if (mapsReady) return mapsReady;
    mapsReady = new Promise((resolve, reject) => {
        window.__rdMapsReady = () => resolve(window.google.maps);
        const s = document.createElement('script');
        s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(KEY)}&libraries=places,geocoding&v=weekly&loading=async&callback=__rdMapsReady`;
        s.async = true; s.onerror = () => reject(new Error('Google Maps could not load (check the key and its allowed websites).'));
        document.head.appendChild(s);
    });
    return mapsReady;
}
let gmap = null;
/** Google Maps reports key / billing problems only in the console: catch the error name and say what to fix. */
(() => {
    const FIX = {
        BillingNotEnabledMapError: 'billing is not active on the key\'s Google Cloud project (check that its billing account is open, not closed).',
        RefererNotAllowedMapError: 'the key does not allow this website. Credentials → your key → Websites: add ' + location.origin + '/*',
        ApiTargetBlockedMapError: 'the key is not allowed to use the Maps JavaScript API. Credentials → your key → API restrictions: tick it.',
        ApiNotActivatedMapError: 'the Maps JavaScript API is not enabled. APIs & Services → Library → Maps JavaScript API → Enable.',
        InvalidKeyMapError: 'the key is not valid. Copy it again from Google Cloud → Credentials (Show key).',
        ExpiredKeyMapError: 'the key is not valid. Copy it again from Google Cloud → Credentials (Show key).',
    };
    const orig = console.error.bind(console);
    console.error = (...a) => {
        const m = String(a[0] || '').match(/Google Maps JavaScript API error: (\w+)/);
        if (m && $('mapMsg')) $('mapMsg').className = 'small text-danger fw-semibold mt-1', $('mapMsg').textContent = 'Google Maps refused the key: ' + (FIX[m[1]] || m[1]) + ' Changes take a few minutes.';
        orig(...a);
    };
})();
$('btnMap').addEventListener('click', async () => {
    if (!KEY) return needKey();
    const modal = window.bootstrap.Modal.getOrCreateInstance($('mapModal'));
    modal.show();
    try {
        const maps = await loadMaps();
        const ll = siteLatLng();
        if (!gmap) {
            gmap = new maps.Map($('mapCanvas'), { center: ll ? { lat: ll[0], lng: ll[1] } : { lat: 11.0, lng: 78.0 }, zoom: ll ? 20 : 6, mapTypeId: 'satellite', tilt: 0, rotateControl: false, streetViewControl: false, fullscreenControl: false });
            await initSearch(maps);
        } else if (ll) { gmap.setCenter({ lat: ll[0], lng: ll[1] }); }
    } catch (e) { $('mapMsg').textContent = e.message; }
});
async function initSearch(maps) {
    const box = $('mapSearchBox');
    const goTo = (loc, vp) => { if (vp) gmap.fitBounds(vp); else { gmap.setCenter(loc); gmap.setZoom(20); } };
    try {
        const { PlaceAutocompleteElement } = await maps.importLibrary('places');
        const pac = new PlaceAutocompleteElement({ includedRegionCodes: ['in'] });
        box.appendChild(pac);
        const onPick = async (place) => { await place.fetchFields({ fields: ['location', 'viewport', 'formattedAddress'] }); goTo(place.location, place.viewport); gmap.setZoom(Math.max(gmap.getZoom(), 19)); $('mapMsg').textContent = place.formattedAddress + ' — drag so the cross is on the roof.'; };
        pac.addEventListener('gmp-select', (ev) => onPick(ev.placePrediction.toPlace()));
        pac.addEventListener('gmp-placeselect', (ev) => onPick(ev.place));
    } catch (e) {
        // fallback: plain box + Geocoding API
        const inp = document.createElement('input'); inp.className = 'form-control form-control-sm'; inp.placeholder = 'Address, area or landmark – press Enter'; box.appendChild(inp);
        inp.addEventListener('keydown', async (ev) => {
            if (ev.key !== 'Enter') return; ev.preventDefault();
            const { Geocoder } = await maps.importLibrary('geocoding');
            new Geocoder().geocode({ address: inp.value, region: 'in' }, (res, st) => { if (st === 'OK' && res[0]) goTo(res[0].geometry.location, res[0].geometry.viewport); else $('mapMsg').textContent = 'Not found: ' + st; });
        });
    }
}
$('mapUse').addEventListener('click', () => {
    if (!gmap) return;
    const c = gmap.getCenter();
    $('dLat').value = c.lat().toFixed(6); $('dLng').value = c.lng().toFixed(6);
    window.bootstrap.Modal.getOrCreateInstance($('mapModal')).hide();
    fetchYield();
    if (!S.bg || S.bg.source === 'google') $('bgGoogle').click(); else changed({ geometry: true });
});

/** Google Solar API: roof outline (approx.), pitch and facing from the building under the site location. */
$('btnDetect').addEventListener('click', async () => {
    if (!KEY) return needKey();
    const ll = siteLatLng(); if (!ll) { alert('Set the site location on the roof first (Find on map).'); return; }
    $('btnDetect').disabled = true; hint('Asking Google Solar about this building…');
    try {
        const u = `https://solar.googleapis.com/v1/buildingInsights:findClosest?location.latitude=${ll[0]}&location.longitude=${ll[1]}&requiredQuality=BASE&key=${encodeURIComponent(KEY)}`;
        const r = await fetch(u); const j = await r.json();
        if (!r.ok) throw new Error(solarError(r.status, j.error || {}));
        applyBuildingInsights(j);
    } catch (e) { hint(''); alert('Google Solar could not detect this roof: ' + e.message + '\n\nYou can still trace it over the satellite photo.'); }
    finally { $('btnDetect').disabled = false; }
});
/** Google's error reason → what to change in Google Cloud, in plain words. */
function solarError(status, e) {
    const reason = ((e.details || []).find((d) => d.reason) || {}).reason || '';
    const fix = {
        API_KEY_SERVICE_BLOCKED: 'the key is not allowed to use the Solar API. Google Cloud → Credentials → your key → API restrictions: tick "Solar API" and save.',
        SERVICE_DISABLED: 'the Solar API is not switched on in the key\'s project. Google Cloud → APIs & Services → Library → Solar API → Enable.',
        BILLING_DISABLED: 'billing is not active on the key\'s project. Google Cloud → Billing: link an active billing account to the project.',
        API_KEY_HTTP_REFERRER_BLOCKED: 'the key does not allow this website. Google Cloud → Credentials → your key → Websites: add ' + location.origin + '/*',
        API_KEY_INVALID: 'the key is not valid. Copy it again from Google Cloud → Credentials (Show key).',
    }[reason];
    if (fix) return fix + ' Changes take a few minutes.';
    if (status === 404) return 'Google has no roof data for this building yet (coverage in India is partial).';
    return (e.message || 'HTTP ' + status) + (reason ? ' (' + reason + ')' : '');
}
/**
 * Google sometimes joins a neighbour's roof to this building. Keep the roof part under the site spot (0,0),
 * or the nearest one, and the parts that overlap it by more than 1 m; a part that only touches it is the next house.
 */
function ownBuilding(segs) {
    if (segs.length < 2) return segs;
    const over = (p, q) => Math.min(p[1][0] - q[0][0], q[1][0] - p[0][0]) > 1 && Math.min(p[2][1] - q[0][1], q[2][1] - p[0][1]) > 1;
    const dist = (b) => Math.hypot(Math.max(b[0][0], 0, -b[1][0]), Math.max(b[0][1], 0, -b[2][1]));   // 0 when the spot is inside
    const keep = [segs.slice().sort((a, b) => dist(a.bx) - dist(b.bx))[0]];
    let grew = true;
    while (grew) { grew = false; for (const s of segs) if (!keep.includes(s) && keep.some((k) => over(k.bx, s.bx))) { keep.push(s); grew = true; } }
    return keep;
}
/**
 * Google gives each roof part only as a north-up box, which is too big for a building that sits at an angle.
 * The part's facing tells the angle of the building; from the box and that angle we get the real rectangle,
 * kept only when its area matches Google's measured ground area of the part (else the box is used).
 */
function fitRect(bx, seg) {
    const W = bx[1][0] - bx[0][0], H = bx[2][1] - bx[1][1], cx = bx[0][0] + W / 2, cy = bx[0][1] + H / 2;
    const A = seg.stats?.groundAreaMeters2 || 0, az = +seg.azimuthDegrees;
    if (!A || !isFinite(az) || W <= 0 || H <= 0) return bx;
    let th = ((90 - az) % 90 + 90) % 90; if (th > 45) th -= 90;              // building angle from east, −45…45°
    const t = Math.abs(th) * D2R, c2 = Math.cos(2 * t);
    if (Math.abs(th) < 1) return bx;
    let a, b;
    if (c2 >= 0.2) { a = (W * Math.cos(t) - H * Math.sin(t)) / c2; b = (H * Math.cos(t) - W * Math.sin(t)) / c2; }
    else {   // near 45° the box hardly tells the sides apart: use the measured area (a + b from the box, a × b = area)
        const sum = (W + H) / (Math.cos(t) + Math.sin(t)), d = sum * sum - 4 * A;
        if (d < 0) return bx;
        a = (sum + Math.sqrt(d)) / 2; b = (sum - Math.sqrt(d)) / 2; if (W < H) [a, b] = [b, a];
    }
    if (a <= 0.5 || b <= 0.5) return bx;
    const fit = Math.abs(a * b - A) / A, boxFit = Math.abs(W * H - A) / A;
    if (fit > 0.25 || fit >= boxFit) return bx;
    const r = th * D2R, k = Math.cos(r), sn = Math.sin(r);
    return [[-1, -1], [1, -1], [1, 1], [-1, 1]].map(([u, v]) => { const x = u * a / 2, y = v * b / 2; return [cx + x * k - y * sn, cy + x * sn + y * k]; });
}
function applyBuildingInsights(j) {
    const ll = siteLatLng() || [j.center.latitude, j.center.longitude];
    const toXY = (p) => [(p.longitude - ll[1]) * 111320 * Math.cos(ll[0] * D2R), (p.latitude - ll[0]) * 110540];
    const sp = j.solarPotential || {};
    const box = (bb) => { const a = toXY(bb.sw), b = toXY(bb.ne); return [[a[0], a[1]], [b[0], a[1]], [b[0], b[1]], [a[0], b[1]]]; };
    const segs = ownBuilding((sp.roofSegmentStats || []).filter((s) => s.boundingBox).map((s) => Object.assign({}, s, { bx: box(s.boundingBox) })));
    let pts = segs.length ? hull(segs.flatMap((s) => fitRect(s.bx, s))) : (j.boundingBox ? box(j.boundingBox) : null);
    if (!pts || pts.length < 3) throw new Error('no roof outline in the answer');
    pts = pts.map(([x, y]) => [+x.toFixed(2), +y.toFixed(2)]);
    if (polyArea(pts) < 0) pts.reverse();
    S.roof.pts = pts;
    const main = segs.slice().sort((a, b) => (b.stats?.areaMeters2 || 0) - (a.stats?.areaMeters2 || 0))[0];
    const pitch = main ? main.pitchDegrees || 0 : 0;
    // roof shape from Google: one sloped part = one slope, two = gable, more = hip; flat otherwise
    if (main && pitch > 8) {
        S.roof.type = segs.length === 1 ? 'shed' : segs.length === 2 ? 'gable' : 'hip';
        S.roof.pitch = Math.round(pitch); S.roof.slopeAz = Math.round(main.azimuthDegrees || 180); S.roof.face = null; S.roof.ridge = false;
        S.roof.parapet = 0; S.p.gap = 0.02;
    } else S.roof.type = 'flat';
    if (sp.panelHeightMeters && sp.panelWidthMeters && !S.p.itemId) { S.p.len = sp.panelHeightMeters; S.p.wid = sp.panelWidthMeters; }
    const cfg = (sp.solarPanelConfigs || []).slice(-1)[0];
    S.google = {
        date: j.imageryDate ? `${j.imageryDate.day}-${j.imageryDate.month}-${j.imageryDate.year}` : null, quality: j.imageryQuality || null,
        roofArea: sp.wholeRoofStats ? Math.round(sp.wholeRoofStats.areaMeters2) : null, maxPanels: sp.maxArrayPanelsCount || null,
        panelW: sp.panelCapacityWatts || null, maxKwh: cfg ? Math.round(cfg.yearlyEnergyDcKwh) : null, pitch: Math.round(pitch), segments: segs.length,
    };
    showGoogle();
    if (!S.bg && KEY) $('bgGoogle').click();
    S.removed.clear(); S.added.clear(); view = null; loadForm(); changed({ geometry: true });
    hint(pitch > 8 ? `Sloped roof (${Math.round(pitch)}°): panels set flush to the slope. Check the outline on the photo; drag the corners or use Draw outline if it is off.` : 'Roof detected (Google gives it roughly). Check it on the photo: drag the corners onto the real walls, turn it 1° at a time with the rotate buttons, or click Draw outline and click the 4 corners of the house. Then add the tank and staircase room.');
}
function showGoogle() {
    const g = S.google, box = $('googleInfo');
    if (!g) { box.hidden = true; return; }
    box.hidden = false;
    box.innerHTML = `<div class="alert alert-success py-1 px-2 mb-0"><b>Google Solar</b>: roof ${g.roofArea ?? '?'} m² in ${g.segments} part(s), ${g.pitch > 8 ? `sloped ${g.pitch}°` : 'flat roof'}.
        ${g.maxPanels ? `Google's own estimate: up to ${g.maxPanels} panels of ${g.panelW} W${g.maxKwh ? ` ≈ ${g.maxKwh.toLocaleString('en-IN')} kWh/yr` : ''}.` : ''}
        <span class="text-muted">Imagery ${g.date || ''} (${(g.quality || '').toLowerCase()}).</span></div>`;
}
if (!KEY) { ['btnMap', 'bgGoogle', 'btnDetect'].forEach((id) => { $(id).title = 'Needs a Google Maps key in Settings'; $(id).classList.add('opacity-50'); }); }
if (!INIT.canEdit) ['bgGoogle', 'btnDetect', 'bgScale', 'bgMove', 'bgRemove'].forEach((id) => { $(id).disabled = true; });

// ------------------------------------------------------------------ start
if (!INIT.canEdit) {
    document.querySelectorAll('.rd-side input, .rd-side select, .rd-side button, #dName, #dLead, #dLat, #dLng, #btnLocate').forEach((x) => { x.disabled = true; });
}
loadForm(true);
layout();
renderPlan();
renderObsList();
facingCompare();
if ($('btnBest')) {
    $('btnBest').addEventListener('click', bestAngle);
    $('bestAngleBox').addEventListener('click', (e) => {
        const b = e.target.closest('[data-best]'); if (!b) return;
        const [az, t] = b.dataset.best.split(',').map(Number);
        S.p.az = az; S.p.tilt = t; loadForm(); fetchYield(); changed({ geometry: true }); facingCompare(); bestAngle();
    });
}
houseControls();
sunLabel();
fetchYield();
results();
showBgCtl();
showGoogle();
renderPhotos();
if (INIT.viewer) switchView('3d'); // the customer's link opens on the 3D house
window.__rd = { S, layout, simulate, snapshot, computeEnergy, applyBuildingInsights, renderPlan, mppAt }; // for testing
