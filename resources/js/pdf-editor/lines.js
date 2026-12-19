// Coordinates stay in page units. For a tilted box y is the top at its
// left edge. Only the analysis bitmap and the selected line are rectified.
export const topAt = (box, x) => box.y + (box.slope || 0)*(x-box.x);

export function overlaps(a, b, margin = 0) {
    const left = Math.max(a.x,b.x), right = Math.min(a.x+a.w,b.x+b.w);
    if (right-left <= margin) return false;
    const d0 = topAt(a,left)-topAt(b,left), d1 = topAt(a,right)-topAt(b,right);
    return Math.max(d0,d1) > margin-a.h && Math.min(d0,d1) < b.h-margin;
}

// Ignore only the padding used for selecting a line. A manually drawn
// rectangle is subject to the same checks as a detected line.
export function reviewArea(regions, frame, source, kind, singleLine=null) {
    if (kind === 'signature') return 'pen';
    const resizing = source && overlaps(source,frame);
    let rows = 0, countedLine = false;
    for (const r of regions) {
        const margin = Math.min(1.7,r.h*.2,r.w*.2);
        if (!overlaps(frame,r,margin) && !(source && overlaps(source,r,margin))) continue;
        if (r.kind === 'signature' || r.kind === 'handwriting') return 'pen';
        if (kind !== 'print' || r.kind !== 'print' || r.w<=10 ||
            (source && !resizing && !overlaps(source,r,margin))) continue;
        // Holes inside large reversed letters can be detected as individual
        // words. Only group fragments contained in a measured single line.
        if (singleLine && r.x>=singleLine.x-margin && r.x+r.w<=singleLine.x+singleLine.w+margin &&
            r.y>=singleLine.y-margin && r.y+r.h<=singleLine.y+singleLine.h+margin) {
            if (countedLine) continue;
            countedLine=true;
        }
        rows++;
    }
    return rows > 1 ? 'multiple' : '';
}

// Project the lower edges of strokes onto trial baselines. Well supported
// angles concentrate the votes across many different words. Cap the sample
// and reject weak peaks (photos, sparse pages, paper noise).
export function scanSlope(mask, width, height) {
    const xs = [], ys = [];
    const step = Math.max(1,Math.floor(width/450));
    for (let x=step; x<width-step; x+=step) {
        for (let i=width+x; i<mask.length-width; i+=width) {
            if (mask[i] !== 1 || mask[i+width] || !mask[i-width]) continue;
            xs.push(x-width/2);
            ys.push(Math.floor(i/width));
        }
    }
    if (xs.length < 110 || xs.at(-1)-xs[0] < width*.19) return 0;
    const stride = Math.ceil(xs.length/12000);
    const pad = Math.ceil(width*.05)+3;
    const rows = new Float32Array(height+2*pad);
    function score(slope) {
        rows.fill(0);
        for (let i=0; i<xs.length; i+=stride) {
            const y = ys[i]+pad-xs[i]*slope;
            const row = Math.floor(y);
            rows[row] += 1-(y-row);
            rows[row+1] += y-row;
        }
        let sum = 0;
        for (let i=1; i<rows.length; i++) sum += rows[i]*(rows[i]+rows[i-1]);
        return sum;
    }
    const flat = score(0);
    let angle = 0, best = flat;
    const search = (center, step, radius) => {
        for (let k=-radius; k<=radius; k++) {
            const value = center + k*step, s = score(value);
            if (s > best) { angle = value; best = s; }
        }
    };
    search(0,.002,42);
    search(angle,.0002,10);
    return Math.abs(angle) >= .0014 && best > flat*1.065 ? angle : 0;
}

// A discrete shift avoids interpolating the binary mask and joining letters.
export function straighten(mask, width, height, slope) {
    if (!slope) return mask;
    const out = new Uint8Array(mask.length);
    for (let x=0; x<width; x++) {
        const shift = Math.round(slope*(x-width/2));
        for (let y=Math.max(0,-shift); y<Math.min(height,height-shift); y++) {
            out[y*width+x] = mask[(y+shift)*width+x];
        }
    }
    return out;
}

// Adjacent lines share the blank gap. Never use a fixed margin when it
// reaches into another line's descenders, even on a horizontal page.
export function separateLines(regions) {
    const rows = regions.filter(r => (r.kind === 'print' || r.kind === 'handwriting') && r.h > 5 && r.w > 7);
    // A long title may sit above several columns. Compute the tightest
    // padding once per edge, independent of the order of those columns.
    const margins = new Map(rows.map(r => [r,{top:0,bottom:0}]));
    for (const a of rows) {
        for (const b of rows) {
            const gap = b.y - a.y - a.h;
            if (gap >= .35 || gap < -2.6 || a.x >= b.x+b.w || b.x >= a.x+a.w) continue;
            const trim = Math.min(1.05,(.35-gap)/2);
            const upper = margins.get(a), lower = margins.get(b);
            upper.bottom = Math.max(upper.bottom,trim);
            lower.top = Math.max(lower.top,trim);
        }
    }
    for (const [box,{top,bottom}] of margins) {
        if (box.kind !== 'print' || box.h-top-bottom < 4) continue;
        box.y += top;
        box.h -= top+bottom;
    }
}

// Blue ink alone is not evidence of handwriting. Printed blue headings
// usually have a stable baseline, unlike freehand strokes and initials.
export function penKind({data,w,h}, region, viewport) {
    const ends = new Uint32Array(h);
    let ink = 0, blue = 0, columns = 0;
    for (let x=0; x<w; x++) {
        let last = -1;
        for (let y=0; y<h; y++) {
            const i = 4*(y*w+x);
            if (data[i]+data[i+1]+data[i+2] > 555) continue;
            ink++;
            if (data[i+2]-data[i] > 30 && data[i+2]-data[i+1] > 15) blue++;
            last = y;
        }
        if (last >= 0) { ends[last]++; columns++; }
    }
    if (ink < 40 || blue < ink*.58 || columns < w*.25 || ink > w*h*.38) return 'print';
    const window = Math.max(2,Math.ceil(h*.105));
    let peak = 0, sum = 0;
    for (let i=0; i<h; i++) {
        sum += ends[i] - (i >= window ? ends[i-window] : 0);
        peak = Math.max(peak,sum);
    }
    if (peak > columns*.68) return 'print';
    return region.y > viewport.height*.52 && region.w < 7*region.h ? 'signature' : 'handwriting';
}
