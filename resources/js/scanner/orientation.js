// Estimate the reading direction from small connected strokes, without OCR.
// Only relative positions and shapes are retained while a page is analysed.
function components(data, w, h) {
    const stride = w + 1, sums = new Uint32Array(stride * (h + 1));
    const ink = new Uint8Array(w * h);
    for (let y = 0, i = 0; y < h; y++) {
        let row = 0;
        for (let x = 0; x < w; x++, i++) {
            row += data[i];
            sums[(y + 1) * stride + x + 1] = row + sums[y * stride + x + 1];
        }
    }
    const r = Math.max(4, Math.round(Math.max(w, h) / 160)), size = (2 * r + 1) ** 2;
    for (let y = r; y < h - r; y++) {
        let a = (y - r) * stride, b = (y + r + 1) * stride;
        for (let x = r; x < w - r; x++, a++, b++) {
            const mean = (sums[b + 2 * r + 1] - sums[b] - sums[a + 2 * r + 1] + sums[a]) / size;
            if (data[y * w + x] < mean - Math.max(14, mean * .135)) ink[y * w + x] = 1;
        }
    }
    const queue = new Int32Array(w * h), marks = [];
    for (let i = 0; i < ink.length; i++) {
        if (!ink[i]) continue;
        ink[i] = 0;
        queue[0] = i;
        let size = 1, l = w, t = h, r = 0, b = 0, sx = 0, sy = 0;
        for (let j = 0; j < size; j++) {
            const k = queue[j], x = k % w, y = Math.floor(k / w);
            l = Math.min(l, x); t = Math.min(t, y);
            r = Math.max(r, x); b = Math.max(b, y);
            sx += x; sy += y;
            for (let a = k - w; a <= k + w; a += w) {
                for (let p = a - 1; p <= a + 1; p++) {
                    if (ink[p]) { ink[p] = 0; queue[size++] = p; }
                }
            }
        }
        const dx = r - l + 1, dy = b - t + 1, ratio = size / (dx * dy);
        if (size < 9 || Math.max(dx,dy) > 40 || Math.max(dx,dy) < 6
            || Math.min(dx,dy) < 2 || ratio < .16 || ratio > .92) continue;
        marks.push({l, t, r, b, dx, dy, mx:(sx/size - (l+r)/2)/dx, my:(sy/size - (t+b)/2)/dy});
    }
    return marks;
}

// In printed Latin text neighbouring letters share a baseline more frequently
// than a top edge. A left-heavy stem is a secondary vote, never sufficient alone.
function votes(marks, vertical) {
    const axis = vertical ? marks.map(p => ({
        l:p.t, r:p.b, t:-p.r, b:-p.l, dx:p.dy, dy:p.dx, mx:p.my,
    })) : marks;
    const pos = axis.filter(p => p.dx < p.dy * 1.35 && p.dx > 2).sort((a,b) => a.l - b.l);
    let aligned = 0, up = 0, down = 0, weight = 0;
    for (let i = 0; i < pos.length; i++) {
        const p = pos[i];
        weight -= p.mx;
        for (let j = i + 1; j < pos.length; j++) {
            const q = pos[j];
            if (q.l - p.r > p.dy * .85) break;
            if (q.l < p.r - 1 || Math.abs(q.dy - p.dy) > .4 * Math.max(q.dy,p.dy)) continue;
            const t = Math.abs(q.t - p.t), b = Math.abs(q.b - p.b);
            if (Math.min(t,b) > 1 + .1 * p.dy) continue;
            aligned++;
            if (t - b > 1) up++;
            if (b - t > 1) down++;
        }
    }
    const margin = Math.max(6, Math.sqrt(up + down) * 1.35);
    const balance = weight / Math.max(1, pos.length);
    const vote = up - down;
    const clear = Math.abs(vote) > margin && (balance * vote > 0 || Math.abs(vote) > 2.5 * margin);
    return { aligned, direction: clear ? Math.sign(vote) : 0 };
}

export function orientation(gray, w, h) {
    const marks = components(gray, w, h);
    const x = votes(marks, false), y = votes(marks, true);
    // Don't guess from a short heading, graphics or evenly spaced grids.
    if (x.aligned >= 36 && x.aligned > y.aligned * 1.8 && x.direction < 0) return 2;
    if (y.aligned >= 36 && y.aligned > x.aligned * 1.8 && y.direction) return y.direction > 0 ? 3 : 1;
    return 0;
}
