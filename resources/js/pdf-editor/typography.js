import {brightness, pixels, readStrip} from './scan.js';
import {overlaps, topAt} from './lines.js';
import {photoCandidates,photoFamily} from './photo-fonts.js';
import {setLetters} from './photo-letters.js';

const fonts = {
    sans: 'Arial, sans-serif',
    serif: '"Times New Roman", serif',
    mono: '"Courier New", monospace',
    calibri: 'Calibri, sans-serif',
    light: '"Segoe UI", "Helvetica Neue", sans-serif',
    calibriLight: 'Calibri, sans-serif',
    verdana: 'Verdana, sans-serif',
    georgia: 'Georgia, serif',
    tahoma: 'Tahoma, sans-serif',
    script: '"Segoe Print", "Comic Sans MS", cursive',
};

export function cssFont({family, bold, italic}, size) {
    const thin = family === 'light' || family === 'calibriLight';
    return (italic ? 'italic ' : '') + (bold ? 'bold ' : thin ? '300 ' : '') + size + 'px ' +
        (photoFamily(family) || fonts[family] || fonts.sans);
}

// Check the tilt of the stems independently of OCR spelling and letter
// spacing. Straightening a slanted stroke aligns its two edges across rows
// and gives a sharper horizontal projection. Ignore weak or ambiguous peaks.
export function detectItalic(w, h, shade) {
    if (h < 9 || h > 180 || w < h*1.6) return null;
    const width = Math.min(w,1200);
    const ink = new Float32Array(width*h);
    for (let y=0; y<h; y++) for (let x=0; x<width; x++) ink[y*width+x] = shade(x,y);
    const columns = new Float32Array(width + Math.ceil(h*.34) + 2);
    function sharpness(slope) {
        columns.fill(0);
        for (let y=0; y<h; y++) {
            const shift = y*slope, offset = Math.floor(shift), f = shift-offset;
            for (let x=0; x<width; x++) {
                const v = ink[y*width+x];
                columns[x+offset] += (1-f)*v;
                columns[x+offset+1] += f*v;
            }
        }
        let score = 0;
        for (let i=1; i<columns.length; i++) score += (columns[i]-columns[i-1])**2;
        return score;
    }
    const straight = Math.max(sharpness(0),sharpness(.04));
    let peak = 0;
    for (let slope=.12; slope<=.32; slope+=.02) peak = Math.max(peak,sharpness(slope));
    if (peak > straight*1.18) return true;
    if (straight > peak*1.15) return false;
    return null;
}

// Find the actual ink, ignoring the margin of the selection and form rules.
// A dark background reverses the polarity of the sample.
export function inkBounds(page, box, rules, paper, dark = box.embedded || brightness(paper) < 115) {
    const {w,h,left,top,sx,sy,light} = pixels(page, box);
    const bg = brightness(paper);
    const cutoff = dark ? bg + (255-bg)*.38 : Math.min(158,bg-60);
    const skipRows = new Set(), skipCols = new Set();
    if (box.edge) {
        const start = (Math.max(...box.edge)+.5)*sx-left;
        for (let x=0; x<start; x++) skipCols.add(x);
    }
    for (const {vertical, pos} of rules) {
        const axis = vertical ? skipCols : skipRows;
        const center = vertical ? pos*sx-left : pos*sy-top;
        const radius = (vertical ? sx : sy) * .9;
        for (let k = Math.floor(center-radius); k <= center+radius; k++) axis.add(k);
    }
    let x0 = w, y0 = h, x1 = -1, y1 = -1;
    const last = new Int32Array(w).fill(-1);
    const columns = new Uint32Array(w);
    const density = new Uint32Array(h);
    for (let y = 0; y < h; y++) {
        if (skipRows.has(y)) continue;
        for (let x = 0; x < w; x++) {
            if (skipCols.has(x)) continue;
            const value = light(y*w+x);
            if (dark ? value < cutoff : value > cutoff) continue;
            if (dark && value < bg + (255-bg)*.7 && !(x && light(y*w+x-1) >= cutoff) &&
                !(x+1 < w && light(y*w+x+1) >= cutoff) && !(y && light((y-1)*w+x) >= cutoff) &&
                !(y+1 < h && light((y+1)*w+x) >= cutoff)) continue;
            last[x] = y;
            columns[x]++;
            density[y]++;
            x0 = Math.min(x0,x);
            x1 = Math.max(x1,x);
            y0 = Math.min(y0,y);
            y1 = Math.max(y1,y);
        }
    }
    if (x1 < x0 || y1 < y0) return null;
    if (page.noisy && x1-x0 > h*3) {
        // A few toner flecks can be several points above the tallest
        // letter. Limit only the font measurement, never the erased area.
        const minimum = density.reduce((a,b)=>Math.max(a,b),0)*.026;
        const start = density.findIndex(n=>n>=minimum), end = density.findLastIndex(n=>n>=minimum);
        const leftEdge = columns.findIndex(n=>n>=h*.09), rightEdge = columns.findLastIndex(n=>n>=h*.09);
        if (end-start > h*.4 && rightEdge-leftEdge > w*.85) {
            y0=start; y1=end; x0=leftEdge; x1=rightEdge;
        }
    }
    // The bottom of most strokes marks the baseline. A g, p or j descends
    // below it and must not pull the whole replacement down.
    const ends = new Uint32Array(h);
    for (const y of last) if (y >= 0) ends[y]++;
    let row = y1;
    for (let y = y1-1; y > y0 + (y1-y0)*.57; y--) if (ends[y] > ends[row]) row = y;
    const baseline = ends[row] > .1*(x1-x0+1) ? (row+1+top)/sy : null;
    const italic = detectItalic(x1-x0+1, y1-y0+1, (x,y) => {
        const value = light((y+y0)*w+x+x0);
        return Math.max(0, dark ? value-bg : bg-value);
    });
    // Measure the solid band separately. On capitals an accent or a single
    // descending Q can increase the bounding height by more than a third.
    const core = density.reduce((a,b)=>Math.max(a,b),0)*.18;
    const first = density.findIndex(n=>n>=core), end = density.findLastIndex(n=>n>=core);
    const gaps = [];
    for (let x=x0; x<x1; x++) {
        if (last[x] >= 0) continue;
        const start = x;
        while (x<x1 && last[x]<0) x++;
        if (x-start >= 1.2*sx) gaps.push({pos:start-x0,width:x-start});
    }
    return {x:(x0+left)/sx, y:(y0+top)/sy, w:(x1-x0+1)/sx, h:(y1-y0+1)/sy, dark, bg, baseline, italic,
        band:{y:(first+top)/sy,h:(end-first+1)/sy}, gaps};
}

// OCR collapses repeated spaces. Restore a wider break only when the gaps
// between words are cleanly separated from all inter-letter gaps.
export function readingText(text, ink) {
    text = text.replace(/(\p{L})(?:’'|'’)(?=\p{L})/gu,'$1’');
    const words = text.split(' '), count = words.length-1;
    if (!ink || count < 3 || count > 60 || words.includes('') || /[\r\n]/.test(text)) return text;
    const gaps = ink.gaps.slice().sort((a,b)=>b.width-a.width);
    if (gaps.length < count || gaps[count-1].width < 1.45*(gaps[count]?.width || 0)) return text;
    const middle = gaps[Math.floor(count/2)].width;
    if (gaps[count-1].width < middle*.65 || gaps[0].width <= middle*1.6 || gaps[0].width > middle*2.6) return text;
    const breaks = gaps.slice(0,count).sort((a,b)=>a.pos-b.pos);
    return words.map((word,i)=>i && breaks[i-1].width > middle*1.6 ? ' '+word : word).join(' ');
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

// The spacing of an otherwise correct typeface can drift by several pixels
// in the middle of a line. Compare columns in order within a narrow band,
// charging for each expansion or contraction so no stroke is skipped.
export function alignedError(target, bitmap, width, height) {
    const radius = Math.min(14,Math.max(3,Math.round(width*.035)));
    let previous = new Float64Array(width+1).fill(Infinity);
    let current = previous.slice();
    previous[0] = 0;
    for (let x=1; x<=width; x++) {
        const from = Math.max(1,x-radius), to = Math.min(width,x+radius);
        current[from-1] = Infinity;
        if (to < width) current[to+1] = Infinity;
        for (let cx=from; cx<=to; cx++) {
            let cost = 0;
            for (let y=0; y<height; y++) {
                const delta = target[y*width+x-1] - bitmap[(y*width+cx-1)*4+3]/255;
                cost += delta*delta;
            }
            current[cx] = cost / height + Math.min(previous[cx-1], Math.min(previous[cx],current[cx-1])+.045);
        }
        [current,previous] = [previous,current];
    }
    return previous[width]/width;
}

// Compare the OCR line with rasterized candidate faces. Normalising both to
// the same ink rectangle keeps the comparison independent of point size.
export function matchStyle(page, box, ink, text, alternatives=null) {
    if (!ink || ink.h < 3 || ink.w < 3 || text.length > 200 || /[\r\n]/.test(text)) return null;
    const capitals = /^[\p{Lu}\p{N}\p{P} ]+$/u.test(text) && (text.match(/\p{Lu}/gu)?.length || 0) >= 5;
    const caps = capitals && ink.band?.h > ink.h*.48 && !ink.dark;
    if (caps) ink = {...ink,...ink.band,baseline:ink.band.y+ink.band.h};
    const canvas = document.createElement('canvas');
    const height = 28, width = Math.min(1400, Math.max(12, Math.round(height * ink.w/ink.h)));
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d', {willReadFrequently:true});
    const sx = page.canvas.width/page.viewport.width, sy = page.canvas.height/page.viewport.height;
    readStrip(ctx,page,box,ink.x*sx,ink.y*sy,ink.w*sx,ink.h*sy,0,0,width,height);
    const sample = ctx.getImageData(0,0,width,height).data;
    const target = new Float32Array(width * height);
    let coverage = 0;
    const photo = page.photo && !page.perspective;
    // Compare with the same luminance used for the paper. Green alone
    // understates the contrast of light text on red or blue stripes.
    const tone = i => photo ? Math.round((3*sample[4*i]+6*sample[4*i+1]+sample[4*i+2])/10) : sample[4*i+1];
    let contrast;
    if (photo) {
        const tones = new Uint32Array(256);
        for (let i=0; i<target.length; i++) tones[tone(i)]++;
        let rank = target.length*(ink.dark ? .98 : .02);
        const stroke = tones.findIndex(n=>(rank-=n)<=0);
        contrast = Math.max(50,Math.abs(stroke-ink.bg));
    }
    for (let i = 0; i < target.length; i++) {
        const value = tone(i);
        const alpha = photo ? ((ink.dark ? value-ink.bg : ink.bg-value)-8)/(contrast*.88) :
            ink.dark ? (value-ink.bg)/Math.max(1,255-ink.bg) :
            (Math.min(230,ink.bg-12)-value)/Math.min(155,Math.max(65,ink.bg*.7));
        target[i] = Math.max(0, Math.min(1, alpha));
        coverage += target[i];
    }
    // Longer samples contain enough letters for the global spacing to
    // carry more weight. On reverse print the texture of the dark band
    // makes local edge alignment unreliable, so keep the full-line score.
    const unreliable = page.photo || page.noisy;
    const globalWeight = photo ? .08 : ink.dark ? 1 :
        Math.max(unreliable ? .08 : .2,Math.min(caps ? .2 : .4,(width-240)/800));
    const densityWeight = photo ? 5 : ink.dark || caps ? 10 : unreliable ? 2 : 3.5;
    const aspectWeight = photo ? .18 : unreliable ? .55 : 1;
    let best;
    for (const family of [...Object.keys(fonts),...photoCandidates()]) {
        if (family === 'script') continue;
        for (const bold of [false,true]) for (const italic of [false,true]) {
            if (bold && (family === 'light' || family === 'calibriLight')) continue;
            if (ink.italic != null && italic !== ink.italic) continue;
            const style = {family,bold,italic};
            ctx.font = cssFont(style, 100);
            const m = ctx.measureText(text);
            const w = m.actualBoundingBoxLeft + m.actualBoundingBoxRight;
            const cap = caps ? ctx.measureText('H') : m;
            const h = cap.actualBoundingBoxAscent + cap.actualBoundingBoxDescent;
            if (!(w > 0 && h > 0)) continue;
            const ratio = (ink.w / ink.h) / (w / h);
            if (ratio < .67 || ratio > 1.48) continue;
            ctx.clearRect(0,0,width,height);
            ctx.save();
            ctx.scale(width / w, height / h);
            ctx.fillText(text, m.actualBoundingBoxLeft, cap.actualBoundingBoxAscent);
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
            const density = (inkSum - coverage * (caps || (photo && ink.dark) ? 1 : .94)) / target.length;
            // Thin stems can disappear in a photocopy. Give the proportions
            // and strokes of short samples more weight than the total ink.
            const fixed = globalWeight*error/target.length + densityWeight*density**2 +
                aspectWeight*Math.log(ratio)**2 + (italic ? .008 : 0);
            if (best && fixed >= best.score && (!alternatives || fixed>.27)) continue;
            const score = fixed + (globalWeight === 1 ? 0 : (1-globalWeight)*alignedError(target,bitmap,width,height));
            if(alternatives && score<=.27) {
                // Several installed aliases can map to the same actual face.
                // Keep one candidate per distinct ink pattern.
                const key=Math.round(inkSum*16)+'/'+Math.round(error*16);
                if(!alternatives.some(a=>a.key===key)) alternatives.push({key,style,score});
            }
            if (!best || score < best.score) best = {style,score,m:cap,w,h,inkSum};
        }
    }
    if (!best || best.score > .235) return null;
    const {style,m,w,h} = best;
    // The width of a whole line is more precise than its pixel-rounded height.
    const weight = text.length >= 5 ? .92 : .35;
    const size = Math.round(1000 * (weight * ink.w/w + (1-weight) * ink.h/h)) / 10;
    if (size < 3 || size > 144) return null;
    // Narrow display capitals often have no exact installed counterpart.
    // Preserve their measured height without widening the replacement.
    const capScale = photo && capitals && best.score < .14 ? Math.min(1.2,Math.max(1,100*ink.h/(size*h))) : 1;
    const center = ink.y + (ink.h + capScale*size*(m.actualBoundingBoxAscent - m.actualBoundingBoxDescent)/100)/2;
    const baseline = ink.baseline !== null && Math.abs(ink.baseline-center) < size*.08 ? ink.baseline : center;
    // Optical spread is relative to the 100 px reference font. Cap it well
    // below a bold stroke and leave low-confidence matches unadjusted.
    const spread = best.score < .17 ? Math.max(0, Math.min(1.25, 8 * (coverage / best.inkSum - 1.035))) : 0;
    const anchor = {left:ink.x - box.x, baseline:baseline - box.y, spread,capScale};
    return {...style, size, anchor, confident:best.score < .115 && capScale<1.15 && !page.noisy};
}

// Keep the original baseline and point size. The frame may grow into empty
// space, but the erased rectangle never grows along with it.
export function prepare(edit, ctx) {
    const lines = edit.text.replace(/\t/g, '    ').split(/\r?\n/);
    const {size,anchor} = edit;
    const scale = size/100;
    const horizontal=scale*(edit.widthFactor||1);
    const capScale = lines.length === 1 ? anchor?.capScale || 1 : 1;
    ctx.font = cssFont(edit, 100);
    if('letterSpacing' in ctx) ctx.letterSpacing=(edit.tracking||0)+'px';
    if (edit.anchor?.letters) {
        const layout=setLetters(edit,ctx);
        if (layout) return layout;
    }
    let left = 0, right = 0, up = 0, down = 0;
    for (const line of lines) {
        const m = ctx.measureText(line);
        up = Math.max(up, m.actualBoundingBoxAscent * scale * capScale);
        down = Math.max(down, m.actualBoundingBoxDescent * scale * capScale);
        left = Math.max(left, (m.actualBoundingBoxLeft || 0) * horizontal);
        right = Math.max(right, (m.actualBoundingBoxRight || m.width) * horizontal);
    }
    const first = ctx.measureText(lines[0]);
    const height = up + down + (lines.length - 1) * size * 1.18;
    const rule = dottedBaseline(edit, edit.rules || []);
    const start = edit.x + (anchor?.left ?? 1.2) + (first.actualBoundingBoxLeft || 0) * horizontal;
    const baseline = rule ? rule.pos - .85 - down - (lines.length - 1) * size * 1.18
        : edit.y + (anchor?.baseline ?? ((edit.h - height) / 2 + up));
    const x = Math.min(edit.x, start-left-.45), y = Math.min(edit.y, baseline-up-.45);
    let continuation;
    if (!edit.tracking && (!edit.widthFactor || edit.widthFactor===1) && edit.cover && !edit.source && edit.prefix && lines.length === 1 && lines[0].startsWith(edit.prefix+' ')) {
        const tail = lines[0].slice(edit.prefix.length);
        const offset = ctx.measureText(edit.prefix).width;
        const metrics = ctx.measureText(tail);
        // A whole unchanged line followed by a space is unambiguous. Never
        // reuse any source pixels underneath a changed word or a tight join.
        if (start+(offset-metrics.actualBoundingBoxLeft)*scale >= edit.x+edit.w) {
            continuation = {offset,tail};
            right = Math.max(right,(offset+metrics.actualBoundingBoxRight)*scale);
        }
    }
    const w = Math.max(edit.x+edit.w, start+right+.45)-x;
    const h = Math.max(edit.y+edit.h, baseline+height-up+.45)-y;
    const frame = {x,y,w,h};
    if (edit.slope) {
        frame.slope = edit.slope;
        frame.y += edit.slope*(x-edit.x);
    }
    return {size, lines, start, baseline, continuation, frame, capScale};
}

// Check the extra space for neighbouring text, checkboxes, rules and edits.
// Ignore isolated scanner speckles, but never silently overwrite another word.
export function fits(page, box, frame, others, extensionInk) {
    const {width,height} = page.viewport;
    const endY = topAt(frame,frame.x+frame.w);
    if (frame.x < -.001 || Math.min(frame.y,endY) < -.001 || frame.x+frame.w > width+.001 ||
        Math.max(frame.y,endY)+frame.h > height+.001) return false;
    const left = box.x-frame.x, top = box.y-topAt(frame,box.x);
    const right = frame.w-box.w-left, bottom = frame.h-box.h-top;
    if (Math.max(left,top,right,bottom) < .001) return true;
    const strips = [
        {x:frame.x,y:frame.y,w:left,h:frame.h},
        {x:box.x+box.w,y:topAt(frame,box.x+box.w),w:right,h:frame.h},
        {x:box.x,y:topAt(frame,box.x),w:box.w,h:top},
        {x:box.x,y:box.y+box.h,w:box.w,h:bottom},
    ];
    const paper = box.reversed ? brightness(box.paper) : null;
    for (const strip of strips) {
        if (strip.w < .001 || strip.h < .001) continue;
        strip.slope = frame.slope;
        if (others.some(r => overlaps(r,strip))) return false;
        const sample = pixels(page, strip);
        const {light, w, h, sx, sy} = sample;
        const limit = Math.max(2, sx * sy * .22);
        let count = 0;
        let ink;
        for (let i = 0; i < w*h; i++) {
            const occupied = box.reversed ? Math.abs(light(i)-paper) > 50 : light(i) < 174;
            if (!occupied) continue;
            if (ink === undefined && page.photo && box.reversed && box.profile && extensionInk) {
                ink = extensionInk(strip,sample);
            }
            if ((!ink || ink[4*i+3]>8) && ++count>limit) return false;
        }
    }
    return true;
}
