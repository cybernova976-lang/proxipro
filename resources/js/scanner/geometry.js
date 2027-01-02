// Corners are clockwise from the top left, in fractions of the source image.
export const fullPage = () => [[0, 0], [1, 0], [1, 1], [0, 1]];
const cross = (a, b, c) => (b[0] - a[0]) * (c[1] - a[1]) - (c[0] - a[0]) * (b[1] - a[1]);
export const area = p => (cross(p[0], p[1], p[2]) + cross(p[0], p[2], p[3])) / 2;

export function usable(points) {
    return points.every((p, i) => cross(p, points[(i + 1) % 4], points[(i + 2) % 4]) > .012);
}

export function rotate(points) {
    return [3, 0, 1, 2].map(i => [1 - points[i][1], points[i][0]]);
}

export function rotateFrame({ corners, bounds, curves, mesh, rimOffsets, ...attributes }) {
    // Profiles are sampled from left to right and from top to bottom.
    const [top, right, bottom, left] = curves || [];
    return {
        ...attributes, corners: rotate(corners),
        rimOffsets: rimOffsets && [rimOffsets[3],rimOffsets[0],rimOffsets[1],rimOffsets[2]],
        bounds: bounds && rotate(bounds),
        mesh: mesh && mesh[0].map((_,x) => mesh.map(row => [1-row[x][1],row[x][0]]).reverse()),
        curves: curves && [left?.slice().reverse(), top?.map(v => -v),
            right?.slice().reverse(), bottom?.map(v => -v)],
    };
}

// Map a unit rectangle back onto the detected quadrilateral (inverse perspective).
export function projection([[ax, ay], [bx, by], [cx, cy], [dx, dy]]) {
    const sx = ax - bx + cx - dx, sy = ay - by + cy - dy;
    const det = (bx - cx) * (dy - cy) - (by - cy) * (dx - cx);
    const g = (sx * (dy - cy) - sy * (dx - cx)) / det;
    const h = (sy * (bx - cx) - sx * (by - cy)) / det;
    return [bx - ax + g * bx, dx - ax + h * dx, ax, by - ay + g * by, dy - ay + h * dy, ay, g, h];
}

// The two extrema per row suffice to build the convex hull of a component.
function quadrilateral(rows) {
    const half = points => {
        const chain = [];
        for (const p of points) {
            while (chain.length > 1 && cross(chain.at(-2), chain.at(-1), p) <= 0) chain.pop();
            chain.push(p);
        }
        chain.pop();
        return chain;
    };
    const hull = half(rows).concat(half(rows.reverse()));
    if (hull.length < 4) return null;
    while (hull.length > 4) {
        let smallest = Infinity, remove = 0;
        for (let i = 0; i < hull.length; i++) {
            const size = cross(hull.at(i - 1), hull[i], hull[(i + 1) % hull.length]);
            if (size < smallest) { smallest = size; remove = i; }
        }
        hull.splice(remove, 1);
    }
    const start = hull.reduce((best, [x, y], i) => x + y < hull[best][0] + hull[best][1] ? i : best, 0);
    return hull.slice(start).concat(hull.slice(0, start));
}

// Require contrast along the perimeter, not just a bright rectangle inside a table.
function boundary(points, gray, w, h) {
    let reliable = 0, strength = 0;
    for (let i = 0; i < 4; i++) {
        const [x, y] = points[i], [u, v] = points[(i + 1) % 4];
        const len = Math.hypot(u - x, v - y);
        const nx = (y - v) * 4 / len, ny = (u - x) * 4 / len;
        const samples = [];
        for (let j = 1; j <= 25; j++) {
            const a = x + (u - x) * j / 26, b = y + (v - y) * j / 26;
            if (a < 4 || a >= w - 4 || b < 4 || b >= h - 4) continue;
            const inside = gray[Math.floor(b + ny) * w + Math.floor(a + nx)];
            const outside = gray[Math.floor(b - ny) * w + Math.floor(a - nx)];
            samples.push(inside - outside);
        }
        if (samples.length < 9) continue;
        const median = samples.sort((a, b) => a - b)[Math.floor(samples.length / 2)];
        if (median >= 10) reliable++;
        strength += Math.max(0, Math.min(1, median / 60));
    }
    return reliable >= 3 ? strength / 4 : 0;
}

// Reuse the same connected components and convex hull for brightness
// thresholds and model probabilities. The input mask is consumed in place.
export function components(w,h,minimum=.075) {
    const n = w*h;
    // Queue one seed per run instead of every pixel. A sheet covering
    // most of a large preview needs only a few rows of scratch memory.
    let stack = new Int32Array(2*(w+h));
    const left = new Int32Array(h), right = new Int32Array(h), tag=new Int32Array(h);
    return function* regions(mask) {
        mask.fill(0, 0, w);
        mask.fill(0, n - w);
        tag.fill(0);
        for (let i = 0; i < n; i += w) { mask[i] = 0; mask[i + w - 1] = 0; }
        for (let start = w; start < n - w; start++) {
            if (!mask[start]) continue;
            let size=0, pending=1;
            stack[0]=start;
            while (pending) {
                let first=stack[--pending];
                if (!mask[first]) continue;
                while (mask[first-1]) first--;
                const y=Math.floor(first/w);
                let end=first, above=false, below=false;
                while (mask[end]) {
                    mask[end]=0;
                    const up=mask[end-w],down=mask[end+w];
                    if (pending+2>stack.length) {
                        const next=new Int32Array(stack.length*2);
                        next.set(stack);
                        stack=next;
                    }
                    if (up && !above) stack[pending++]=end-w;
                    if (down && !below) stack[pending++]=end+w;
                    above=up;
                    below=down;
                    end++;
                }
                size+=end-first;
                const x=first-y*w, last=end-y*w-1;
                if (tag[y]!==start) {
                    tag[y]=start;
                    left[y]=x;
                    right[y]=last;
                } else {
                    left[y]=Math.min(left[y],x);
                    right[y]=Math.max(right[y],last);
                }
            }
            if (size < n * minimum || size > n * .965) continue;
            const rows = [];
            for (let y = 0; y < h; y++) {
                if (tag[y]===start) rows.push([left[y], y], [right[y], y]);
            }
            const points = quadrilateral(rows);
            if (!points) continue;
            const coverage = area(points) / n, density = size / (coverage * n);
            yield { points, coverage, density, size };
        }
    };
}

// Run only on a small preview. Try several exposure levels to cope with shadows.
export function detect({ data, width: w, height: h }, onCandidate) {
    const n = w * h, gray = new Uint8Array(n), histogram = new Uint32Array(256);
    for (let i = 0; i < n; i++) {
        gray[i] = (data[i * 4] * 77 + data[i * 4 + 1] * 150 + data[i * 4 + 2] * 29) >> 8;
        histogram[gray[i]]++;
    }
    function percentile(fraction) {
        let count = 0;
        for (let i = 0; i < 256; i++) if ((count += histogram[i]) >= n * fraction) return i;
        return 255;
    }
    const low = percentile(.06), high = percentile(.94);
    if (high - low < 10) return null;
    const regions = components(w,h), mask = new Uint8Array(n);
    let best = null, score = 0;
    for (const fraction of [.24, .42, .6, .76, .9, .96]) {
        const threshold = low + (high - low) * fraction;
        // A one-pixel inactive border makes the four neighbour reads safe.
        for (let i = 0; i < n; i++) mask[i] = gray[i] >= threshold ? 1 : 0;
        for (const {points,coverage,density} of regions(mask)) {
            if (coverage < .12 || density < .48 || density > 1.12) continue;
            const edges = boundary(points, gray, w, h);
            const rank = coverage * (.6 + .4 * edges) * Math.min(1, density / .75);
            const better=edges && rank>score;
            if (!better && !onCandidate) continue;
            // Preview pixels straddle paper and desk. Stay one sample inside each
            // detected edge so its mixed colour is not magnified on high-res scans.
            const normalized = points.map(([x, y], i) => {
                let cx = x + .5, cy = y + .5;
                for (const [u, v] of [points.at(i - 1), points[(i + 1) % 4]]) {
                    const length = Math.hypot(u - x, v - y);
                    cx += (u - x) / length;
                    cy += (v - y) / length;
                }
                return [cx / w, cy / h];
            });
            if (!usable(normalized)) continue;
            // A card can have print right against its edge. Let the card
            // detector recheck the shape on the full-resolution exposure.
            onCandidate?.(normalized);
            if (!better) continue;
            best = normalized;
            score = rank;
        }
    }
    return best;
}
