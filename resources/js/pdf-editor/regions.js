import {bounded, pixels} from './scan.js';
import {penKind, scanSlope, separateLines, straighten, topAt} from './lines.js';
import {flatten, localTilt, perspective} from './photo.js';

const right = box => box.x + box.w;
const bottom = box => box.y + box.h;
const centerY = box => box.y + box.h / 2;

function join(a, b) {
    const x = Math.min(a.x, b.x), y = Math.min(a.y, b.y);
    return {x, y, w:Math.max(right(a), right(b)) - x, h:Math.max(bottom(a), bottom(b)) - y};
}

function contains(box, x, y, margin = 0) {
    const top = topAt(box,x);
    return x >= box.x - margin && x <= right(box) + margin && y >= top - margin && y <= top+box.h+margin;
}

// Long, thin rules and dotted baselines join unrelated fields in a scan.
// Remove them from the analysis mask only. Keep their geometry for the output.
function separateRules(mask, width, height, scale, vertical) {
    const length = vertical ? height : width;
    const count = vertical ? width : height;
    const at = (x, y) => vertical ? x * width + y : y * width + x;
    const gap = Math.ceil((vertical ? 1 : 3.2) * scale);
    const radius = Math.max(2, Math.round(1.7 * scale));
    const rules = [];
    for (let y = radius; y < count - radius; y++) {
        let start = -1, last = -1, ink = 0, thin = 0, runs = 0, previousStart = -1;
        const periods = new Map();
        for (let x = 0; x <= length; x++) {
            if (x < length && mask[at(x, y)]) {
                if (start < 0) {
                    start = x;
                    previousStart = x;
                } else if (x > last + 1) {
                    const period = x - previousStart;
                    periods.set(period, (periods.get(period) || 0) + 1);
                    previousStart = x;
                    runs++;
                }
                last = x;
                ink++;
                if (!mask[at(x, y - radius)] && !mask[at(x, y + radius)]) thin++;
                continue;
            }
            if (start < 0 || (x < length && x - last <= gap)) continue;
            const size = last - start + 1;
            const dotted = ink < size * .75;
            // A word with aligned serifs can look like a dashed line. Dots
            // repeat at a regular interval even when handwriting crosses them.
            let regular = false;
            const isolatedDots = thin > ink * (size < 58 * scale ? .9 : .56);
            if (dotted && runs >= 14 && isolatedDots) {
                for (const [period, hits] of periods) {
                    const adjacent = (periods.get(period-1) || 0) + (periods.get(period+1) || 0);
                    if (period >= scale * 1.5 && hits + adjacent >= runs * .77) regular = true;
                }
            }
            const solid = ink >= size * .9 && thin > ink * .68;
            if (size >= 24 * scale && (dotted ? regular : solid)) {
                for (let k = start; k <= last; k++) {
                    if (mask[at(k, y - radius)] || mask[at(k, y + radius)]) continue;
                    for (let d = 1 - radius; d < radius; d++) mask[at(k, y + d)] = 0;
                }
                rules.push({vertical, dotted, start:start / scale, end:(last + 1) / scale,
                    pos:y / scale, spacing:dotted ? size / ((runs + 1) * scale) : 0});
            }
            start = -1;
            ink = thin = runs = 0;
            periods.clear();
        }
    }
    return rules;
}

// Connected ink islands in a downsampled bitmap. A local flood fill avoids
// joining columns by their baseline or cutting a picture into text lines.
function components(mask, width, height, scale) {
    const stack = new Int32Array(mask.length);
    const parts = [];
    for (let i = 0; i < mask.length; i++) {
        if (!mask[i]) continue;
        mask[i] = 0;
        stack[0] = i;
        let size = 1, pixels = 0, left = width, top = height, end = 0, last = 0;
        while (size) {
            const point = stack[--size];
            const x = point % width, y = Math.floor(point / width);
            pixels++;
            left = Math.min(x, left);
            end = Math.max(x, end);
            top = Math.min(y, top);
            last = Math.max(y, last);
            for (let row = Math.max(0, y - 1); row <= Math.min(height - 1, y + 1); row++) {
                for (let k = row * width + Math.max(0, x - 1); k <= row * width + Math.min(width - 1, x + 1); k++) {
                    if (!mask[k]) continue;
                    mask[k] = 0;
                    stack[size++] = k;
                }
            }
        }
        if (pixels < Math.max(2,scale*.8)) continue;
        const w = (end - left + 1) / scale, h = (last - top + 1) / scale;
        if ((h > 35 && w < 2) || (w > 35 && h < 1.8)) continue;
        parts.push({x:left / scale, y:top / scale, w, h, pixels});
        if (parts.length > 10000) break;
    }
    return parts;
}

function categorizeGraphic(part, viewport, density) {
    if (part.y < viewport.height * .32 && part.h >= 24 && part.w >= 16) {
        return (density > .63 || part.h > 95) && part.h > 55 ? 'image' : 'logo';
    }
    if (part.h >= 21 && part.w >= 10 && density < .31 && part.y > viewport.height * .55) return 'signature';
    return 'image';
}

function onRule(box, rules) {
    return rules.some(line => !line.vertical && line.dotted &&
        line.start < box.x + box.w / 2 && line.end > box.x + box.w / 2 && Math.abs(line.pos - bottom(box)) < 5);
}

// A dotted field may start directly after a colon. An accent or a pen
// stroke touching the dots shouldn't join the printed label to the entry.
function acrossField(row, part, rules) {
    return rules.some(line => !line.vertical && line.dotted &&
        row.x < line.start-3 && right(row) <= line.start+1 &&
        part.x + part.w/2 >= line.start && part.x < line.end &&
        Math.abs(bottom(row)-line.pos) < 5 && Math.abs(centerY(part)-line.pos) < 12);
}

// Fixed-pitch type can leave a full character between words. Require two
// matching spaces, a shared baseline and no column separator in either gap.
function joinSpacedWords(rows, rules) {
    const words = rows.filter(r=>r.kind === 'print' && r.w > r.h*1.6 && r.h >= 4);
    for (const first of words) {
        if (!first.w) continue;
        let last = first;
        const run = [first];
        let space;
        for (const next of words) {
            const gap = next.x-right(last);
            if (!next.w || gap <= 0 || Math.abs(bottom(first)-bottom(next)) > first.h*.2) continue;
            if (gap > Math.min(13,first.h*1.65) || gap < first.h*.7 ||
                Math.abs(first.h-next.h) > first.h*.25 || (space && Math.abs(space-gap) > space*.24)) break;
            if (rules.some(r=>r.vertical && r.pos>right(last) && r.pos<next.x &&
                r.start<bottom(first) && r.end>first.y)) break;
            space = gap;
            run.push(next);
            last = next;
        }
        if (run.length < 3) continue;
        for (const word of run.slice(1)) {
            Object.assign(first,join(first,word));
            word.w = 0;
        }
    }
}

function groupLines(parts, rules, scale, viewport, {photo=false, reversed=false}={}) {
    const graphics = [], letters = [], dots = [];
    const backdrops = new Set();
    for (const part of parts.sort((a,b) => b.h - a.h)) {
        const {x,y,w,h,pixels} = part;
        if (pixels < scale*1.4) {
            dots.push(part);
            continue;
        }
        if (graphics.some(g => !backdrops.has(g) && contains(g, x + w / 2, y + h / 2, 1))) continue;
        const density = pixels / (w * h * scale * scale);
        const kind = categorizeGraphic(part, viewport, density);
        // Large type in headings forms a sequence of similarly sized
        // components on one baseline. Avoid labelling each letter as a logo.
        const largeType = h >= 23 && h < 56 && w < h * 1.7 && parts.some(other =>
            other !== part && Math.abs(other.h - h) < h * .14 && Math.abs(other.y - y) < h * .18 &&
            Math.min(Math.abs(right(other) - x), Math.abs(right(part) - other.x)) < h * .3);
        const icon = photo && h > 13 && w > h*.68 && w < h*1.45 && density > .2 &&
            parts.some(p=>p.x>right(part) && p.x-right(part)<h && p.h<h*.48 &&
                p.h>h*.17 && Math.abs(centerY(p)-centerY(part)) < h*.5);
        const banner = photo && w > h*3 && h > 8 && density > .55;
        if (!largeType && (h >= 23 || kind === 'signature' || icon || banner)) {
            if (h < viewport.height * .65 && w < viewport.width * .93 && w > 5) {
                const graphic = {x, y, w, h, kind};
                graphics.push(graphic);
                // A loose outline can surround several independent columns.
                // A solid strip instead encloses the counters of light glyphs.
                if (photo && w > viewport.width*.32 && h > 45 && density < .6) backdrops.add(graphic);
            }
        } else letters.push(part);
    }

    // Attach accents, dots and punctuation after larger letters.
    const rows = [];
    const active = new Set();
    for (const part of letters.sort((a,b) => a.x - b.x)) {
        const small = part.h < 3;
        let best, distance = Infinity;
        for (const row of active) {
            const gap = part.x - right(row);
            if (gap > 12) {
                active.delete(row);
                continue;
            }
            if (gap > Math.min(12, Math.max(4, row.h * .88, part.h * .8))) continue;
            const dy = Math.abs(centerY(row) - centerY(part));
            // Reflections may sit just above the baseline or leave a
            // small speck at the far end of a word. Keep nearby stops.
            if (reversed && part.h < row.h*.48) {
                if (gap > Math.max(3,row.h*.5) && part.h < row.h*.32) continue;
                if (gap>1 && part.h>2 && part.w>part.h*2 && bottom(part)<bottom(row)-row.h*.3) continue;
            }
            if (photo && gap > 2 && Math.max(part.h,row.h) > 2*Math.min(part.h,row.h) &&
                Math.max(part.h,row.h) > 10 && Math.min(part.h,row.h)>3) continue;
            const tolerance = Math.max(row.h, part.h) * .55 + (small || row.h < 3 ? 1.6 : 0);
            if (dy > tolerance || dy + Math.max(0,gap) >= distance) continue;
            if (acrossField(row, part, rules)) continue;
            if (row.h > 4 && part.h > 4 && gap > 2 && onRule(row, rules) !== onRule(part, rules)) continue;
            best = row;
            distance = dy + Math.max(0,gap);
        }
        if (best) Object.assign(best, join(best, part));
        else {
            rows.push(part);
            active.add(part);
        }
    }

    // Merge detached pen strokes and elements of the same symbol. Leave
    // adjacent printed captions and neighbouring ID photos independent.
    const text = [];
    for (const row of rows) {
        const nearby = graphics.find(g => !backdrops.has(g) && (contains(g, row.x + row.w / 2, centerY(row), 3) ||
            (g.kind === 'signature' && row.h > 4 && row.w < 36 && centerY(row) >= g.y &&
                centerY(row) <= bottom(g) && right(row) > g.x - 5 && row.x < right(g) + 5)));
        if (nearby) Object.assign(nearby, join(nearby, row));
        else if (row.h >= 3 && row.w >= 2.5) {
            text.push({...row, kind:onRule(row,rules) ? 'handwriting' : 'print'});
        }
    }
    joinSpacedWords(text,rules);
    // Let a tiny final stop extend a word, never start a second row or
    // bridge two words. OCR still decides whether it really is punctuation.
    for (const row of text) {
        if (row.kind !== 'print' || row.w < row.h*2) continue;
        const dot = dots.find(d=>d.x>=right(row) && d.x-right(row)<2.7 &&
            Math.abs(bottom(row)-bottom(d)) < Math.min(3.2,row.h*.36));
        if (dot) row.w = right(dot)-row.x;
    }
    return [...graphics, ...text.filter(r=>r.w)].sort((a,b) => a.y - b.y || a.x - b.x).slice(0, 500)
        .map(({x,y,w,h,kind}) => ({...bounded({x:x-1.3, y:y-1.3, w:w+2.6, h:h+2.6},viewport), kind}));
}

// Out-of-focus lights on a dark photo can line up like a short word.
// Letters have narrower strokes between the solid horizontal bars. Check
// the unpadded ink instead of treating every small bright cluster as text.
function lightStrokes(mask, width, row, scale) {
    const height = (row.h-2.6)*scale;
    if (row.h > 8) return true;
    const left = Math.round((row.x+1.3)*scale), end = Math.round((right(row)-1.3)*scale);
    const top = Math.round((row.y+1.3)*scale), last = Math.round((bottom(row)-1.3)*scale);
    let ink = 0, narrow = 0;
    for (let y=top; y<last; y++) {
        let run = 0;
        for (let x=left; x<=end; x++) {
            if (x<end && mask[y*width+x]) {
                run++;
            } else if (run) {
                ink += run;
                if (run <= height*.5) narrow += run;
                run = 0;
            }
        }
    }
    return narrow >= ink*.2 && ink>0;
}

export function analyzePixels(data, width, height, scale, viewport) {
    let mask = new Uint8Array(width * height);
    const model = perspective(data,width,height);
    let midtones = 0;
    for (let i=0; i<mask.length; i+=17) {
        const v = data[i*4+1];
        if (v>120 && v<232) midtones++;
    }
    const photo = !!model || midtones*17 > mask.length*.36;
    for (let i = 0; i < mask.length; i++) {
        const p = i * 4;
        // Thin ruling dots become lighter than neighbouring letters during
        // downsampling. Use them to find the start of a field, but don't
        // leave faint paper noise in the connected components.
        const value = data[p] * .3 + data[p+1] * .6 + data[p+2] * .1;
        mask[i] = photo ? Number(value < 145) : value < 177 ? 1 : value < 196 ? 2 : 0;
    }
    const slope = model ? model.slope : scanSlope(mask,width,height);
    const rectify = input => model ? flatten(input,width,height,model) : straighten(input,width,height,slope);
    mask = rectify(mask);
    const rules = [
        ...separateRules(mask, width, height, scale, false),
        ...separateRules(mask, width, height, scale, true),
    ];
    for (let i = 0; i < mask.length; i++) if (mask[i] === 2) mask[i] = 0;
    // Break the contact between a pen stroke and a solid footer or banner.
    let previous = 0;
    for (let y = 0; y < height; y++) {
        let pixels = 0;
        for (let x = 0; x < width; x++) pixels += mask[y * width + x];
        if (pixels > width * .52 && previous < width * .35) mask.fill(0, y * width, (y + 1) * width);
        previous = pixels;
    }
    const parts = components(mask, width, height, scale);
    const noisy = parts.filter(p=>p.pixels < scale*2).length > Math.max(parts.length*.28,width*height*.00015);
    const regions = groupLines(parts, rules, scale, viewport,{photo});
    if (photo) {
        // A coloured banner can be connected to the rest of the artwork.
        // Find its light letters even when there is no isolated parent.
        // components consumes its mask. Keep a copy to verify the local
        // contrast even when no rotation was needed.
        for (let i=0; i<mask.length; i++) mask[i] = data[4*i+1] > 130;
        const inverse = rectify(mask);
        const light = components(inverse.slice(),width,height,scale)
            .filter(r=>r.h<35 && r.w<r.h*6 && r.x>0 && r.y>0);
        for (const row of groupLines(light,[],scale,viewport,{photo,reversed:true})) {
            if (row.kind !== 'print' || row.w < row.h*1.6 || row.h < 5) continue;
            const x = Math.floor(row.x*scale), end = Math.floor(right(row)*scale);
            let dark = 0, total = 0;
            for (let col=x; col<end; col+=2) {
                for (let y=Math.floor(row.y*scale); y<bottom(row)*scale; y+=2) {
                    if (!inverse[y*width+col]) dark++;
                    total++;
                }
            }
            if (dark>total*.5 && dark<total*.94 && lightStrokes(inverse,width,row,scale)) {
                regions.push({...row,embedded:true});
            }
        }
    }
    separateLines(regions);
    if (slope || model) {
        const angle = y => slope+(model?.change || 0)*y*scale;
        for (const box of regions) {
            const local = angle(centerY(box));
            const delta = local*box.w;
            const dx = box.x-width/(2*scale);
            const h = box.h*(1+(model?.change || 0)*scale*(dx+box.w/2));
            const y = centerY(box)+local*dx-h/2;
            if (y+Math.min(0,delta) < 0 || y+h+Math.max(0,delta) > viewport.height) {
                Object.assign(box,bounded({...box,y:y+Math.min(0,delta),h:h+Math.abs(delta)},viewport));
            } else Object.assign(box,{y,h,slope:local});
        }
        for (const rule of rules) {
            rule.slope = angle(rule.vertical ? (rule.start+rule.end)/2 : rule.pos);
            rule.offset = -rule.slope*width/(2*scale);
        }
    }
    return {regions,rules,slope,photo,noisy,perspective:!!model};
}

// A grey or coloured strip looks like one solid object in the page mask.
// Inspect its light components at scan resolution, leaving the parent
// selectable in Image mode. Exclude the white page surrounding the strip.
export function embeddedLines({w,h,light,sx,sy,left,top}, viewport) {
    const histogram = new Uint32Array(256);
    const step = Math.max(1, Math.ceil(w*h / 12000));
    for (let i = 0; i < w*h; i += step) histogram[Math.round(light(i))]++;
    const tone = fraction => {
        let count = Math.ceil(w*h / step) * fraction;
        return histogram.findIndex(n => (count -= n) <= 0);
    };
    const bg = tone(.5);
    if (bg > 178 || tone(.75) - tone(.25) > 52) return [];
    const limit = bg + Math.max(44, (255-bg)*.39);
    if (tone(.985) < limit) return [];
    const mask = new Uint8Array(w*h);
    for (let i = 0; i < mask.length; i++) mask[i] = light(i) > limit;
    const letters = components(mask,w,h,sx).filter(p =>
        p.y > 0 && bottom(p)*sx < h && p.x > 0 && right(p)*sx < w &&
        p.h < .8*h/sx && p.w < Math.min(.5*w/sx, p.h*5) && p.pixels >= Math.max(3, sx*sy*.35));
    if (letters.length < 2) return [];

    // First group by baseline, then split distant columns such as a page
    // number. A single punctuation mark must not bridge two distinct lines.
    const rows = [];
    for (const p of letters.sort((a,b) => b.h-a.h)) {
        const row = rows.find(r => Math.abs(r.center-centerY(p)) <= r.height*.56);
        if (row) row.parts.push(p);
        else if (p.h >= 2.5) rows.push({center:centerY(p), height:p.h, parts:[p]});
    }
    const lines = [];
    for (const {parts,height} of rows) {
        let group = [];
        function append() {
            if (group.length < 2) return;
            const r = group.reduce(join);
            if (r.w < r.h || r.h < 3 || r.h > height*1.6) return;
            const density = group.reduce((n,p) => n+p.pixels,0)/(r.w*r.h*sx*sx);
            if (density < .055 || density > .68) return;
            const pad = Math.min(1.2, height*.14);
            const line = {...bounded({
                x:left/sx + r.x-pad, y:(top+(r.y-pad)*sx)/sy,
                w:r.w+2*pad, h:(r.h+2*pad)*sx/sy,
            },viewport), kind:'print', embedded:true};
            // A cut-off first letter can touch the white page and be lost
            // with its margin. Estimate the strip edge above and below the
            // line, so the erasure also covers this fragment on a slant.
            if (r.x < 1.6*height) {
                const edge = y => {
                    let x = 0;
                    while (x < r.x*sx && light(y*w+x) > limit) x++;
                    return (left+x)/sx;
                };
                const a = edge(Math.max(0, Math.floor((r.y-pad)*sx)));
                const b = edge(Math.min(h-1, Math.ceil((bottom(r)+pad)*sx)));
                const x = Math.min(a,b);
                if (x > left/sx && line.x-x > .5 && line.x-x < height && Math.abs(a-b) < .45*height) {
                    line.w += line.x-x;
                    line.x = x;
                    line.edge = [a,b];
                }
            }
            lines.push(line);
        }
        let end = -Infinity;
        parts.sort((a,b) => a.x-b.x);
        for (const [i,p] of parts.entries()) {
            // A small isolated bullet between two wide spaces separates
            // independent entries. Leave it and the neighbouring text intact.
            const separator = p.h < height*.32 && p.w < height*.34 &&
                p.x-end > height*.48 && parts[i+1]?.x-right(p) > height*.48;
            if (separator || p.x-end > Math.max(4, height*.95)) {
                append();
                group = [];
            }
            if (!separator) group.push(p);
            end = Math.max(end,right(p));
        }
        append();
    }
    return lines;
}

export function analyzePage({canvas, viewport}) {
    const thumb = document.createElement('canvas');
    const scale = Math.min(2.4, 2100 / Math.max(viewport.width, viewport.height));
    thumb.width = Math.max(1, Math.round(viewport.width * scale));
    thumb.height = Math.max(1, Math.round(viewport.height * scale));
    const ctx = thumb.getContext('2d');
    ctx.drawImage(canvas, 0, 0, thumb.width, thumb.height);
    const {data} = ctx.getImageData(0, 0, thumb.width, thumb.height);
    const result = analyzePixels(data, thumb.width, thumb.height, scale, viewport);
    for (const region of [...result.regions]) {
        if (result.photo && !result.perspective && region.kind === 'print' && region.w>=36) {
            const delta = localTilt(pixels({canvas:thumb,viewport},region),region.embedded);
            if (delta) {
                const slope = (region.slope||0)+delta;
                const y = region.y-delta*region.w/2;
                const end = y+slope*region.w;
                if (Math.min(y,end)>=0 && Math.max(y,end)+region.h<=viewport.height) Object.assign(region,{slope,y});
            }
        }
        if (region.embedded) continue;
        if (region.kind === 'print' && region.h >= 11 && region.h <= 48 && region.w >= 15) {
            region.kind = penKind(pixels({canvas:thumb,viewport},region),region,viewport);
        }
        if (region.w < 24 || region.h < 10 || region.kind === 'signature' || region.kind === 'handwriting') continue;
        if (region.kind === 'print' && region.w < region.h*2) continue;
        const lines = embeddedLines(pixels({canvas,viewport}, region), viewport);
        if (!lines.length) continue;
        if (region.kind === 'print') region.kind = 'image';
        if (region.slope) for (const line of lines) {
            line.y += region.slope*(line.x-region.x);
            line.slope = region.slope;
        }
        for (const line of lines) {
            const existing = result.photo && regionAt(result.regions,{x:line.x+line.w/2,y:topAt(line,line.x+line.w/2)+line.h/2});
            if (!existing?.embedded) result.regions.push(line);
        }
    }
    return result;
}

export function regionAt(regions, point, graphic = false) {
    return regions.filter(box => (!graphic || !box.embedded) && contains(box, point.x, point.y, 1))
        .sort((a,b) => a.w * a.h - b.w * b.h)[0];
}

export function rulesIn(box, rules) {
    return rules.map(rule => {
        if (!rule.slope) return rule;
        const dy = rule.offset + rule.slope*box.x;
        return rule.vertical ? {...rule,start:rule.start+dy,end:rule.end+dy} : {...rule,pos:rule.pos+dy};
    }).filter(({vertical, start, end, pos}) => vertical ?
        pos >= box.x && pos <= right(box) && start < bottom(box) && end > box.y :
        pos >= box.y && pos <= bottom(box) && start < right(box) && end > box.x);
}
