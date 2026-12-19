// All editor coordinates are in the visible page's coordinate system (top left, scale 1).
const clamp = (n, low, high) => Math.min(high, Math.max(low, n));

export function bounded(box, {width, height}) {
    const w = clamp(box.w, Math.min(4, width), width);
    const h = clamp(box.h, Math.min(4, height), height);
    const slope = box.slope || 0, delta = slope*w;
    if (slope && h+Math.abs(delta) <= height) {
        return {x:clamp(box.x,0,width-w), y:clamp(box.y,-Math.min(0,delta),height-h-Math.max(0,delta)),w,h,slope};
    }
    return {x: clamp(box.x, 0, width - w), y: clamp(box.y, 0, height - h), w, h};
}

export function between(a, b) {
    return {x: Math.min(a.x, b.x), y: Math.min(a.y, b.y), w: Math.abs(a.x - b.x), h: Math.abs(a.y - b.y)};
}

// Read a tilted strip straight into the target. No full-size rotated copy
// of the page, and no new sampling outside the selected strip on export.
export function readStrip(ctx, page, box, left, top, w, h, dx=0, dy=0, dw=w, dh=h) {
    const {canvas,viewport} = page;
    if (!box.slope) {
        ctx.drawImage(canvas,left,top,w,h,dx,dy,dw,dh);
        return;
    }
    const sx = canvas.width/viewport.width, sy = canvas.height/viewport.height;
    const slope = box.slope*sy/sx;
    ctx.save();
    ctx.beginPath();
    ctx.rect(dx,dy,dw,dh);
    ctx.clip();
    ctx.translate(dx,dy);
    ctx.scale(dw/w,dh/h);
    ctx.transform(1,-slope,0,1,-left,slope*box.x*sx-top);
    ctx.drawImage(canvas,0,0);
    ctx.restore();
}

export function pixels({canvas, viewport}, box) {
    const sx = canvas.width / viewport.width, sy = canvas.height / viewport.height;
    const left = Math.floor(box.x * sx), top = Math.floor(box.y * sy);
    const w = Math.max(1, Math.min(canvas.width, Math.ceil((box.x + box.w) * sx)) - left);
    const h = Math.max(1, Math.min(canvas.height, Math.ceil((box.y + box.h) * sy)) - top);
    let data;
    if (box.slope) {
        const strip = document.createElement('canvas');
        strip.width = w;
        strip.height = h;
        const ctx = strip.getContext('2d',{willReadFrequently:true});
        ctx.fillStyle = '#fff';
        ctx.fillRect(0,0,w,h);
        readStrip(ctx,{canvas,viewport},box,left,top,w,h);
        data = ctx.getImageData(0,0,w,h).data;
        strip.width = strip.height = 0;
    } else data = canvas.getContext('2d').getImageData(left, top, w, h).data;
    const light = i => (data[i * 4] * 3 + data[i * 4 + 1] * 6 + data[i * 4 + 2]) / 10;
    return {data, light, left, top, w, h, sx, sy};
}

// Locate an ink run near the pointer, then stop at paragraph/column gaps. OCR is
// independent of this geometry and can fail without blocking the correction.
export function lineAt(page, point, lightInk=false) {
    const {width, height} = page.viewport;
    const area = bounded({x: 0, y: point.y - 48, w: width, h: 96}, page.viewport);
    const {light:luma, data, w, h, top, sx, sy} = pixels(page, area);
    // On a poster, isolate light lettering from saturated strokes (for
    // example a yellow underline). The ordinary document path stays intact.
    const light=lightInk ? i=>255-Math.min(data[4*i],data[4*i+1],data[4*i+2]) : luma;
    const px = Math.round(point.x * sx), py = Math.round(point.y * sy - top);
    const radius = Math.max(2, Math.round(16 * sx));
    const lo = Math.max(0, px - radius), hi = Math.min(w, px + radius);
    const rows = new Uint32Array(h);
    let pivot = -1, distance = Infinity;
    for (let y = 0; y < h; y++) {
        for (let x = lo; x < hi; x++) {
            if (light(y * w + x) < 155) rows[y]++;
        }
        if (rows[y] >= 2 && Math.abs(y - py) < distance) {
            pivot = y;
            distance = Math.abs(y - py);
        }
    }
    if (pivot < 0 || distance > 6 * sy) return null;
    let a = pivot, b = pivot;
    while (a > 0 && rows[a - 1]) a--;
    while (b < h - 1 && rows[b + 1]) b++;
    const inkHeight = b - a + 1;
    if (inkHeight < 2 * sy || inkHeight > Math.min(height, 65) * sy) return null;

    // Include ascenders and accents even when the touched word has none.
    const extra = Math.ceil(inkHeight * (lightInk ? .09 : .17));
    const columns = new Uint32Array(w);
    const first = Math.max(0, a - extra), last = Math.min(h - 1, b + extra);
    for (let y = first; y <= last; y++) {
        for (let x = 0; x < w; x++) {
            if (light(y * w + x) < 155) columns[x]++;
        }
    }
    let start = -1;
    for (let x = lo; x < hi; x++) {
        if (columns[x] && (start < 0 || Math.abs(px - x) < Math.abs(px - start))) start = x;
    }
    if (start < 0) return null;
    const gap = Math.max(4 * sx, (lightInk ? .55 : .88) * inkHeight);
    let left = start, right = start;
    for (let x = start; x >= 0 && left - x < gap; x--) if (columns[x]) left = x;
    for (let x = start; x < w && x - right < gap; x++) if (columns[x]) right = x;
    // The local word may consist entirely of short letters. Recheck the
    // complete run for capitals, accents and descenders before bounding it.
    const rowHasInk = y => {
        for (let x = left; x <= right; x++) {
            if (light(y * w + x) < 170) return true;
        }
        return false;
    };
    const limit = Math.max(2, Math.round(inkHeight * .8));
    for (let y = a - 1, min = Math.max(0, a - limit); y >= min && a - y <= extra; y--) {
        if (rowHasInk(y)) a = y;
    }
    for (let y = b + 1, max = Math.min(h - 1, b + limit); y <= max && y - b <= extra; y++) {
        if (rowHasInk(y)) b = y;
    }
    return bounded({x: left / sx - 1.5, y: (a + top) / sy - 1.3,
        w: (right - left + 1) / sx + 3, h: (b - a + 1) / sy + 2.6}, page.viewport);
}

export function sample(page, box, graphic = false) {
    const {data, light, w, h} = pixels(page, box);
    const values = [];
    const step = Math.max(1, Math.floor(w * h / 18000));
    for (let i = 0; i < w * h; i += step) values.push(i);
    values.sort((a, b) => light(a) - light(b));
    const at = p => values[Math.floor((values.length - 1) * p)];
    // Average several pixels of similar brightness to suppress individual
    // JPEG colour fringes, especially on neutral grey backgrounds.
    const hex = (p,radius) => {
        const from = Math.floor((p-radius)*(values.length-1)), to = Math.ceil((p+radius)*(values.length-1));
        const rgb = [0,0,0];
        for (let i=from; i<=to; i++) for (let c=0; c<3; c++) rgb[c] += data[4*values[i]+c];
        return '#' + rgb.map(v => Math.round(v/(to-from+1)).toString(16).padStart(2, '0')).join('');
    };
    const dark = !graphic && (box.embedded || light(at(.55)) < 115 ||
        (light(at(.5)) < 175 && light(at(.985)) - light(at(.5)) > 60 && light(at(.5)) - light(at(.015)) < 60));
    const ink = dark ? .995 : .015;
    return {
        paper: graphic ? marginColor(page, box) : hex(dark ? .4 : .73,.04),
        color: Math.abs(light(at(ink)) - light(at(.55))) > 65 ? hex(ink,.004) : dark ? '#ffffff' : '#101820',
        bold: dark ? light(at(.78)) > light(at(.4))+55 : light(at(.22)) < 125,
        reversed: dark,
        size: clamp(Math.round((box.h - 2.6) * 1.18), 6, 72),
    };
}

export function brightness(hex) {
    const rgb = parseInt(hex.slice(1),16);
    return .3*(rgb>>16) + .6*((rgb>>8)&255) + .1*(rgb&255);
}

// Tesseract expects dark letters on light paper. Leave the comparison
// canvas untouched and suppress grey halftone noise on the OCR copy only.
export function invertedCrop(area, paper, box) {
    const canvas = document.createElement('canvas');
    canvas.width = area.width;
    canvas.height = area.height;
    const ctx = canvas.getContext('2d');
    const pad = 12;
    const image = area.getContext('2d').getImageData(pad,pad,area.width-pad*2,area.height-pad*2);
    const bg = brightness(paper);
    const low = bg + (255-bg)*.17, gain = 255 / Math.max(15, (255-bg)*.64);
    const {data,width,height} = image;
    for (let i=0; i<data.length; i+=4) {
        const value = .3*data[i]+.6*data[i+1]+.1*data[i+2];
        const margin = box.edge && (i/4%width)*box.w/width <
            box.edge[0]-box.x + (box.edge[1]-box.edge[0])*Math.floor(i/4/width)/height + .25;
        data[i] = data[i+1] = data[i+2] = margin ? 255 : 255-(value-low)*gain;
    }
    ctx.fillStyle = '#fff';
    ctx.fillRect(0,0,canvas.width,canvas.height);
    ctx.putImageData(image,pad,pad);
    return canvas;
}

// For a photograph or a dark logo the dominant colour inside the selection
// often belongs to the picture itself. Sample the surrounding paper instead.
function marginColor(page, box) {
    const outer = bounded({x:box.x-2, y:box.y-2, w:box.w+4, h:box.h+4}, page.viewport);
    const {data, light, w, h} = pixels(page, outer);
    const border = [];
    for (let x = 0; x < w; x++) border.push(x, (h - 1) * w + x);
    for (let y = 0; y < h; y++) border.push(y * w, (y + 1) * w - 1);
    border.sort((a,b) => light(a) - light(b));
    const start = border[Math.floor(border.length * .65)] * 4;
    return '#' + [...data.subarray(start, start+3)].map(c => c.toString(16).padStart(2, '0')).join('');
}

export function crop(page, box, padding = 12) {
    const {canvas, viewport} = page;
    const sx = canvas.width / viewport.width, sy = canvas.height / viewport.height;
    const out = document.createElement('canvas');
    const scale = Math.min(6, 2300 / box.w, 1350 / box.h);
    const w = Math.max(1, Math.round(box.w * scale)), h = Math.max(1, Math.round(box.h * scale));
    out.width = w + 2 * padding;
    out.height = h + 2 * padding;
    const ctx = out.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, out.width, out.height);
    readStrip(ctx,page,box,box.x*sx,box.y*sy,box.w*sx,box.h*sy,padding,padding,w,h);
    return out;
}

// Scattered toner and JPEG blocks can look like strokes on enlarged
// letters. Retry at a smaller scale on a disposable copy. Keep readings
// whole, including numbers and punctuation, without dictionary guesses.
export async function printedReadings(reader, input, box, active) {
    const multi = box.h > 35, single = box.w < box.h*1.15;
    const first = await reader.suggest(input,multi,single);
    const readings = [first.text];
    const uncertain = first.confidence < 85;
    if (!active() || multi || single || !uncertain || input.width < 100) return {readings,uncertain};
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(input.width*.7);
    canvas.height = Math.floor(input.height*.7);
    const ctx = canvas.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(input,0,0,canvas.width,canvas.height);
    try {
        const second = await reader.suggest(canvas,false,false);
        if (second.text && second.text !== first.text) {
            if (!first.text || (second.confidence > first.confidence+5 && second.text.length >= first.text.length*.82)) {
                readings.unshift(second.text);
            } else readings.push(second.text);
        }
    } catch {
        // A failed retry must not discard the first proposal.
    } finally {
        canvas.width = canvas.height = 0;
    }
    return {readings,uncertain};
}

// Remove isolated ruling dots from a transcription copy, never from the scan.
export function handwritingCrop(page, box, rules) {
    const canvas = crop(page, box, 0);
    const {width, height} = canvas;
    const ctx = canvas.getContext('2d');
    const image = ctx.getImageData(0, 0, width, height);
    const data = image.data;
    const sy = height / box.h;
    for (const rule of rules) {
        if (rule.vertical) continue;
        const row = Math.round((rule.pos - box.y) * sy);
        const radius = Math.max(1, Math.round(1.35 * sy));
        const start = Math.max(0, row - radius), stop = Math.min(row + radius, height - 1);
        for (let x = 0; x < width; x++) {
            if (data[(start * width + x) * 4 + 1] < 170 || data[(stop * width + x) * 4 + 1] < 170) continue;
            for (let y = start; y <= stop; y++) {
                const offset = (y * width + x) * 4;
                data.fill(255, offset, offset + 3);
            }
        }
    }
    ctx.putImageData(image, 0, 0);
    return canvas;
}
