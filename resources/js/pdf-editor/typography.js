import {pixels} from './scan.js';

const fonts = {
    sans: 'Arial, sans-serif',
    serif: '"Times New Roman", serif',
    mono: '"Courier New", monospace',
    calibri: 'Calibri, sans-serif',
    verdana: 'Verdana, sans-serif',
    georgia: 'Georgia, serif',
    tahoma: 'Tahoma, sans-serif',
    script: '"Segoe Print", "Comic Sans MS", cursive',
};

export function cssFont({family, bold, italic}, size) {
    return (italic ? 'italic ' : '') + (bold ? 'bold ' : '') + size + 'px ' + fonts[family];
}

// Find the actual ink, ignoring the margin of the selection and form rules.
// A dark background reverses the polarity of the sample.
export function inkBounds(page, box, rules, paper) {
    const {w,h,left,top,sx,sy,light} = pixels(page, box);
    const dark = parseInt(paper.slice(3,5), 16) < 115;
    const skipRows = new Set(), skipCols = new Set();
    for (const {vertical, pos} of rules) {
        const axis = vertical ? skipCols : skipRows;
        const center = vertical ? pos*sx-left : pos*sy-top;
        const radius = (vertical ? sx : sy) * .9;
        for (let k = Math.floor(center-radius); k <= center+radius; k++) axis.add(k);
    }
    let x0 = w, y0 = h, x1 = -1, y1 = -1;
    const last = new Int32Array(w).fill(-1);
    for (let y = 0; y < h; y++) {
        if (skipRows.has(y)) continue;
        for (let x = 0; x < w; x++) {
            if (skipCols.has(x)) continue;
            const value = light(y*w+x);
            if (dark ? value < 155 : value > 158) continue;
            last[x] = y;
            x0 = Math.min(x0,x);
            x1 = Math.max(x1,x);
            y0 = Math.min(y0,y);
            y1 = Math.max(y1,y);
        }
    }
    if (x1 < x0 || y1 < y0) return null;
    // The bottom of most strokes marks the baseline. A g, p or j descends
    // below it and must not pull the whole replacement down.
    const ends = new Uint32Array(h);
    for (const y of last) if (y >= 0) ends[y]++;
    let row = y1;
    for (let y = y1-1; y > y0 + (y1-y0)*.57; y--) if (ends[y] > ends[row]) row = y;
    const baseline = ends[row] > .1*(x1-x0+1) ? (row+1+top)/sy : null;
    return {x:(x0+left)/sx, y:(y0+top)/sy, w:(x1-x0+1)/sx, h:(y1-y0+1)/sy, dark, baseline};
}

function dottedBaseline(box, rules) {
    return rules.find(r => !r.vertical && r.dotted && r.pos > box.y + box.h * .35);
}

// Estimate the point size of a blank field from its printed caption. The
// height of a box drawn around dots alone says nothing about the font size.
export function fieldStyle(page, box, rules) {
    const line = dottedBaseline(box, rules);
    if (!line) return null;
    const caption = page.regions.filter(r => r.kind === 'print' && r.w > 18 &&
        r.x + r.w <= box.x + 3 && Math.abs(r.y + r.h - line.pos) <= 5 && r.h < 25)
        .sort((a,b) => b.x+b.w-a.x-a.w)[0];
    const size = caption ? Math.round((caption.h - 2.6) * 1.04 * 2) / 2 : 11;
    return {size:Math.max(7, size), color:'#202027', bold:false};
}

// Compare the OCR line with rasterized candidate faces. Normalising both to
// the same ink rectangle keeps the comparison independent of point size.
export function matchStyle(page, box, ink, text) {
    if (!ink || ink.h < 3 || ink.w < 3 || text.length > 200 || /[\r\n]/.test(text)) return null;
    const canvas = document.createElement('canvas');
    const height = 28, width = Math.min(1400, Math.max(12, Math.round(height * ink.w/ink.h)));
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d', {willReadFrequently:true});
    const sx = page.canvas.width/page.viewport.width, sy = page.canvas.height/page.viewport.height;
    ctx.drawImage(page.canvas, ink.x*sx, ink.y*sy, ink.w*sx, ink.h*sy, 0,0,width,height);
    const sample = ctx.getImageData(0,0,width,height).data;
    const target = new Float32Array(width * height);
    let coverage = 0;
    for (let i = 0; i < target.length; i++) {
        const value = sample[4*i+1];
        target[i] = Math.max(0, Math.min(1, ((ink.dark ? value : 255-value) - 25)/155));
        coverage += target[i];
    }
    let best;
    for (const family of Object.keys(fonts)) {
        if (family === 'script') continue;
        for (const bold of [false,true]) for (const italic of [false,true]) {
            const style = {family,bold,italic};
            ctx.font = cssFont(style, 100);
            const m = ctx.measureText(text);
            const w = m.actualBoundingBoxLeft + m.actualBoundingBoxRight;
            const h = m.actualBoundingBoxAscent + m.actualBoundingBoxDescent;
            if (!(w > 0 && h > 0)) continue;
            const ratio = (ink.w / ink.h) / (w / h);
            if (ratio < .67 || ratio > 1.48) continue;
            ctx.clearRect(0,0,width,height);
            ctx.save();
            ctx.scale(width / w, height / h);
            ctx.fillText(text, m.actualBoundingBoxLeft, m.actualBoundingBoxAscent);
            ctx.restore();
            const bitmap = ctx.getImageData(0,0,width,height).data;
            // A slightly blurred scan can match a bold outline even when
            // its strokes are thin. Also compare total ink coverage.
            let error = 0, inkSum = 0;
            for (let i = 0; i < target.length; i++) {
                const alpha = bitmap[i*4+3]/255;
                inkSum += alpha;
                error += (alpha - target[i]) ** 2;
            }
            const density = (inkSum - coverage * .94) / target.length;
            const score = error / target.length + 10 * density ** 2 + Math.log(ratio) ** 2 + (italic ? .008 : 0);
            if (!best || score < best.score) best = {style,score,m,w,h,inkSum};
        }
    }
    if (!best || best.score > .235) return null;
    const {style,m,w,h} = best;
    // The width of a whole line is more precise than its pixel-rounded height.
    const weight = text.length >= 5 ? .92 : .35;
    const size = Math.round(1000 * (weight * ink.w/w + (1-weight) * ink.h/h)) / 10;
    if (size < 3 || size > 144) return null;
    const center = ink.y + (ink.h + size * (m.actualBoundingBoxAscent - m.actualBoundingBoxDescent)/100)/2;
    const baseline = ink.baseline !== null && Math.abs(ink.baseline-center) < size*.08 ? ink.baseline : center;
    // Optical spread is relative to the 100 px reference font. Cap it well
    // below a bold stroke and leave low-confidence matches unadjusted.
    const spread = best.score < .16 ? Math.max(0, Math.min(1.25, 8 * (coverage / best.inkSum - 1.035))) : 0;
    const anchor = {left:ink.x - box.x, baseline:baseline - box.y, spread};
    return {...style, size, anchor};
}

// Keep the original baseline and point size. The frame may grow into empty
// space, but the erased rectangle never grows along with it.
export function prepare(edit, ctx) {
    const lines = edit.text.replace(/\t/g, '    ').split(/\r?\n/);
    const {size,anchor} = edit;
    const scale = size/100;
    ctx.font = cssFont(edit, 100);
    let left = 0, right = 0, up = 0, down = 0;
    for (const line of lines) {
        const m = ctx.measureText(line);
        up = Math.max(up, m.actualBoundingBoxAscent * scale);
        down = Math.max(down, m.actualBoundingBoxDescent * scale);
        left = Math.max(left, (m.actualBoundingBoxLeft || 0) * scale);
        right = Math.max(right, (m.actualBoundingBoxRight || m.width) * scale);
    }
    const first = ctx.measureText(lines[0]);
    const height = up + down + (lines.length - 1) * size * 1.18;
    const rule = dottedBaseline(edit, edit.rules || []);
    const start = edit.x + (anchor?.left ?? 1.2) + (first.actualBoundingBoxLeft || 0) * scale;
    const baseline = rule ? rule.pos - .85 - down - (lines.length - 1) * size * 1.18
        : edit.y + (anchor?.baseline ?? ((edit.h - height) / 2 + up));
    const x = Math.min(edit.x, start-left-.45), y = Math.min(edit.y, baseline-up-.45);
    const w = Math.max(edit.x+edit.w, start+right+.45)-x;
    const h = Math.max(edit.y+edit.h, baseline+height-up+.45)-y;
    return {size, lines, start, baseline, frame:{x,y,w,h}};
}

// Check the extra space for neighbouring text, checkboxes, rules and edits.
// Ignore isolated scanner speckles, but never silently overwrite another word.
export function fits(page, box, frame, others) {
    const {width,height} = page.viewport;
    if (frame.x < -.001 || frame.y < -.001 || frame.x+frame.w > width+.001 || frame.y+frame.h > height+.001) return false;
    const left = box.x-frame.x, top = box.y-frame.y;
    const right = frame.w-box.w-left, bottom = frame.h-box.h-top;
    if (Math.max(left,top,right,bottom) < .001) return true;
    const strips = [
        {x:frame.x,y:frame.y,w:left,h:frame.h},
        {x:box.x+box.w,y:frame.y,w:right,h:frame.h},
        {x:box.x,y:frame.y,w:box.w,h:top},
        {x:box.x,y:box.y+box.h,w:box.w,h:bottom},
    ];
    for (const strip of strips) {
        if (strip.w < .001 || strip.h < .001) continue;
        if (others.some(r => r.x < strip.x+strip.w && r.x+r.w > strip.x &&
            r.y < strip.y+strip.h && r.y+r.h > strip.y)) return false;
        const {light, w, h, sx, sy} = pixels(page, strip);
        let count = 0;
        for (let i = 0; i < w*h; i++) {
            if (light(i) < 174 && ++count > Math.max(2, sx * sy * .22)) return false;
        }
    }
    return true;
}
