import { projection } from './geometry.js';

function rectify({ data, width, height }, corners) {
    const points = corners.map(([x, y]) => [x * (width - 1), y * (height - 1)]);
    const side = i => Math.hypot(points[i][0] - points[(i + 1) % 4][0], points[i][1] - points[(i + 1) % 4][1]) + 1;
    const w = Math.round(Math.max(side(0), side(2))), h = Math.round(Math.max(side(1), side(3)));
    const [a, b, c, d, e, f, g, k] = projection(points);
    const output = new Uint8ClampedArray(w * h * 4);
    let dst = 0;
    for (let row = 0; row < h; row++) {
        const v = row / (h - 1);
        for (let col = 0; col < w; col++) {
            const u = col / (w - 1), scale = 1 / (1 + g * u + k * v);
            const x = Math.max(0, Math.min(width - 1, (a * u + b * v + c) * scale));
            const y = Math.max(0, Math.min(height - 1, (d * u + e * v + f) * scale));
            const xi = Math.floor(x), yi = Math.floor(y);
            const top = 4 * (yi * width + xi), right = xi < width - 1 ? 4 : 0;
            const bottom = top + (yi < height - 1 ? 4 * width : 0);
            const tx = x - xi, ty = y - yi;
            for (let ch = 0; ch < 3; ch++) {
                const s = top + ch, t = bottom + ch;
                output[dst++] = (1 - ty) * (data[s] * (1 - tx) + data[s + right] * tx)
                    + ty * (data[t] * (1 - tx) + data[t + right] * tx);
            }
            output[dst++] = 255;
        }
    }
    return { data: output, width: w, height: h };
}

// Estimate the local paper shade from the brightest fifth of each tile.
// Interpolate tile centres so the illumination correction has no visible seams.
function illumination(data, w, h) {
    const tile = Math.max(12, Math.ceil(Math.min(w, h) / 22));
    const cols = Math.ceil(w / tile), rows = Math.ceil(h / tile);
    const shades = new Float32Array(cols * rows), bins = new Uint32Array(256);
    for (let row = 0; row < rows; row++) {
        for (let col = 0; col < cols; col++) {
            bins.fill(0);
            const x1 = Math.min(w, (col + 1) * tile), y1 = Math.min(h, (row + 1) * tile);
            let count = 0;
            for (let y = row * tile; y < y1; y += 2) {
                for (let x = col * tile; x < x1; x += 2) {
                    const p = 4 * (y * w + x);
                    bins[(77 * data[p] + 150 * data[p + 1] + 29 * data[p + 2]) >> 8]++;
                    count++;
                }
            }
            let value = 255, target = count * .18;
            while (value > 100 && (target -= bins[value]) > 0) value--;
            shades[row * cols + col] = value;
        }
    }
    return { shades, tile, cols, rows };
}

export function render({ image, corners, mode }) {
    const output = rectify(image, corners);
    if (mode === 'original') return output;
    const { width: w, height: h, data } = output;
    const { shades, tile, cols, rows } = illumination(data, w, h);
    const color = mode === 'color';
    let i = 0;
    for (let y = 0; y < h; y++) {
        const ty = Math.min(rows - 1, Math.max(0, (y + .5) / tile - .5));
        const top = Math.floor(ty) * cols, bottom = Math.ceil(ty) * cols, dy = ty % 1;
        for (let x = 0; x < w; x++, i += 4) {
            const tx = Math.min(cols - 1, Math.max(0, (x + .5) / tile - .5));
            const left = Math.floor(tx), right = Math.ceil(tx), dx = tx % 1;
            const light = (shades[top + left] * (1 - dx) + shades[top + right] * dx) * (1 - dy)
                + (shades[bottom + left] * (1 - dx) + shades[bottom + right] * dx) * dy;
            const gain = 255 / light;
            if (mode === 'mono') {
                const gray = (data[i] * 77 + data[i + 1] * 150 + data[i + 2] * 29) / 256;
                data[i] = data[i + 1] = data[i + 2] = (gray * gain - 195) * 5 + 128;
            } else {
                const factor = color ? (1 + .56 * (gain - 1)) * 1.07 : gain * 1.21;
                const offset = color ? 10 : 42;
                for (let c = i; c < i + 3; c++) data[c] = data[c] * factor - offset;
            }
        }
    }
    return output;
}
