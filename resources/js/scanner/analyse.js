import { area, detect, fullPage, projection, usable } from './geometry.js';
import { textLines } from './text-slope.js';
import { formRules } from './form-rules.js';
import { orientation } from './orientation.js';
import { printFrame } from './print-frame.js';
import { paperFrame, refinePageEnds, visibleRim } from './paper-frame.js';
import { printProfile } from './profiles.js';
import { ruledPage } from './ruled.js';
import { cardFrame, looseCard, refineSheet } from './card.js';
import { cardRim } from './card-rim.js';
import { recoverSheet, recoverRim } from './edge-recovery.js';
import { findSheet } from './corners.js';
import { crossesCorners, printOutside, stillFrame } from './still-frame.js';
import { edgeEvidence } from './edge-evidence.js';

const count = 48;
const clamp = (x, lo, hi) => Math.min(hi, Math.max(lo, x));
const interpolate = (a, b, t) => a + (b - a) * t;
const line = (a, b, t) => [interpolate(a[0], b[0], t), interpolate(a[1], b[1], t)];

// Use parallel strips of pixels. A coloured edge can be strong even when the
// paper and the background have the same luminance. Average across the edge
// to ignore fine print and rule out thin lines by looking beyond the step.
function candidates(image, side, from, to, known, subtle = false, seeded = false) {
    const {width:w, height:h, data} = image;
    const horizontal = side % 2 === 0;
    const size = horizontal ? h : w, span = horizontal ? w : h;
    const inward = side === 0 || side === 3 ? 1 : -1;
    const depth = Math.ceil(size * (known ? .05 : subtle ? .45 : .32));
    const step = horizontal ? w : 1, along = horizontal ? 1 : w;
    const strip = new Float32Array(size * 3);
    return Array.from({length:count+1}, (_, i) => {
        const point = line(from, to, i / count);
        const pos = clamp(Math.round(point[horizontal ? 0 : 1] * (span-1)), 2, span-3);
        const base = point[horizontal ? 1 : 0] * (size-1);
        const lo = Math.max(2, Math.floor(base - depth)), hi = Math.min(size-3, Math.ceil(base + depth));
        for (let j = Math.max(0,lo-7); j <= Math.min(size-1,hi+7); j++) {
            for (let c = 0; c < 3; c++) {
                let v = 0;
                for (let k = -2; k <= 2; k++) v += data[4 * ((pos+k)*along + j*step) + c];
                strip[j*3+c] = v / 5;
            }
        }
        const edges = [];
        for (let j = lo; j <= hi; j++) {
            let square = 0, persistence = 0, light = 0, inner = 0;
            for (let c = 0; c < 3; c++) {
                const f = j*3+c, s = inward*3;
                const a = (strip[f+s] + strip[f+2*s]) / 2;
                const b = (strip[f-s] + strip[f-2*s]) / 2;
                const far = strip[clamp(j+inward*6,0,size-1)*3+c] - strip[clamp(j-inward*6,0,size-1)*3+c];
                square += (a-b)**2;
                persistence += (a-b)*far;
                light += a-b;
                inner += a;
            }
            if (square < 3*(subtle || seeded ? 3.5 : 14)**2 || persistence < .28*square) continue;
            const score = Math.min(1, Math.sqrt(square / 3) / (subtle || seeded ? 24 : 80)) * clamp(persistence/square,.5,1)
                * (inner < 3*80 ? .4 : 1);
            const edge = { x:i/count, y:j-base, sign:Math.sign(light), score };
            if (edges.length && j - base - edges.at(-1).y < 4) {
                if (score <= edges.at(-1).score) continue;
                edges.pop();
            }
            edges.push(edge);
        }
        if (subtle) {
            // Preserve a faint outer boundary even when print further inside
            // has higher contrast than the paper against the desk.
            if (inward < 0) edges.reverse();
            return edges.slice(0,4).map((edge,index) => ({
                ...edge, score:(.62+.38*edge.score)/(1+.28*index),
            }));
        }
        return edges.sort((a,b) => b.score - a.score).slice(0,6);
    });
}

// A line must be supported across most of the sheet. Use independent sides
// when the photograph clips a corner or the full outline is not available.
function fitLine(rows, lo, hi, known, maxSlope = known ? 45 : 148) {
    let best = null, rank = 0;
    const length = hi - lo;
    for (let i = lo; i <= lo + length * .38; i += 2) {
        for (let j = hi; j >= hi - length * .38; j -= 2) {
            for (const a of rows[i]) for (const b of rows[j]) {
                if (b.sign !== a.sign) continue;
                const m = (b.y - a.y) / (b.x - a.x);
                if (Math.abs(m) > maxSlope) continue;
                const c = a.y - m * a.x, sign = a.sign;
                let score = 0, hits = 0;
                const penalty = 1+Math.abs(c+m*.5)*(known ? .12 : .002);
                const required = rank*penalty*(length+1);
                for (let k = lo; k <= hi; k++) {
                    if (score+hi-k+1<required || hits+hi-k+1<length*.51) break;
                    const value = m * k/count + c;
                    for (const edge of rows[k]) {
                        const dist = Math.abs(edge.y - value);
                        if (dist > 3.8 || edge.sign !== sign) continue;
                        score += (.25 + .75 * edge.score) * (1 - dist * .1);
                        hits++;
                        break;
                    }
                }
                if (hits < length * .51) continue;
                score /= length+1;
                const weight = score / penalty;
                if (weight > rank) {
                    rank = weight;
                    best = { m, c, score, sign, hits };
                }
            }
        }
    }
    return best;
}

// Inset from the outside colour by a small amount. Only interpolate short
// interruptions in a measured boundary, e.g. shadows or a crease.
function trace(rows, model, fold) {
    const points = rows.map((row,i) => {
        const {m,c,sign} = model(i);
        const estimate = m * i/count + c;
        let best = null, score = 0;
        for (const p of row) {
            const d = Math.abs(p.y-estimate);
            if (d > (fold ? 8 : 6) || (p.sign !== sign && !fold)) continue;
            const weight = (.2+p.score)/(1+d*d*.12);
            if (weight > score) { score = weight; best = p.y; }
        }
        return best;
    });
    const curve = points.map((v, i) => {
        const {m,c} = model(i);
        const estimate = m * i/count + c;
        const residuals = [];
        for (let k = Math.max(0,i-3); k <= Math.min(count,i+3); k++) {
            if (points[k] === null) continue;
            const local = model(k);
            residuals.push(points[k] - (local.m * k/count + local.c));
        }
        residuals.sort((a,b) => a-b);
        const trim = residuals.length > 4 ? 1 : 0;
        return estimate + (residuals.length >= 2 ? residuals.slice(trim,residuals.length-trim)
            .reduce((a,b) => a+b,0)/(residuals.length-2*trim) : 0);
    });
    return curve;
}

const at = (values,t) => {
    const i = clamp(t,0,1)*count;
    return interpolate(values[Math.floor(i)],values[Math.ceil(i)],i%1);
};

function sideTrack(image, side, base, seeded = false) {
    const axis = 1 - side%2, dim = axis ? image.height-1 : image.width-1;
    const sign = side === 0 || side === 3 ? 1 : -1;
    const [a,b] = [[0,1],[1,2],[3,2],[0,3]][side];
    const known = base && [base[a],base[b]].some(v => Math.min(v[axis],1-v[axis]) > .032);
    const guide = known ? base : fullPage(), from = guide[a], to = guide[b];
    if (seeded && !known) return null;
    const rows = candidates(image, side, from, to, known, false, seeded);
    const straight = fitLine(rows,0,count,known);
    // Unlike a manual or measured guide, a mask alone is never evidence
    // of an edge. Require long, consistent steps on this exact image.
    if (seeded && (!straight || straight.hits<count*.63 || straight.score<.32)) return null;
    const first = fitLine(rows,0,count/2,known), last = fitLine(rows,count/2,count,known);
    const opposed = first && last && first.m * last.m < 0 && Math.abs(first.m-last.m) > dim*.12;
    const middle = f => f.c+f.m/2;
    const bent = opposed && Math.abs(middle(first)-middle(last)) < dim*.043
        && Math.min(first.score,last.score) > .27 && Math.max(first.score,last.score) > .32
        && Math.max(Math.abs(first.c), Math.abs(last.c+last.m),Math.abs(middle(first))) < dim*.23
        && (!straight || straight.score < (first.score+last.score)*.45);
    // A cut-off side can leave just a narrow strip of background in a
    // corner. Clip only to an observed transition, never to an internal rule.
    const sliver = !known && !straight && [first,last].find(f => f && f.sign > 0 && f.score > .4
        && Math.max(Math.abs(f.c), Math.abs(f.c+f.m)) < .035*dim
        && (f.c * (f.c+f.m) < 0));
    const edge = straight && (known || straight.score > .48 ||
        (straight.hits >= .5*count && straight.score > .29 && Math.abs(middle(straight)) < dim*.088));
    let samples = null;
    if (bent) {
        const peak = (middle(first)+middle(last))/2;
        const left = {...first,m:2*(peak-first.c)};
        const right = {...last,m:2*(last.m+last.c-peak),c:2*peak-last.m-last.c};
        samples = trace(rows,i => i<count/2 ? left : right,true);
    } else if (edge) samples = trace(rows,() => straight,false);

    if (!samples && sliver) {
        return {position:t => clamp(from[axis]+(sliver.c+sliver.m*t)/dim,0,1),
            detected:true, clipped:true, dim, rows, score:sliver.score};
    }
    const inset = sign * (known ? 2.3 : 2);
    function position(t) {
        if (!samples) return interpolate(from[axis],to[axis],t);
        const d = clamp((t-from[1-axis])/(to[1-axis]-from[1-axis]),0,1);
        return clamp(interpolate(from[axis],to[axis],d)+(at(samples,d)+inset)/dim,0,1);
    }
    return { position, dim, bent, detected:!!samples || !!known, score:straight?.score || 0, rows };
}

// If a printed sheet lies on another, a clear margin just inside the
// outer edge separates it from the surrounding material. Look for an
// uninterrupted bright gutter only on the partially visible edge.
function margin(image, side, f, lo, hi) {
    const {width:w, height:h, data} = image;
    const horizontal = side%2 === 0;
    const dim = horizontal ? h : w, len = horizontal ? w : h;
    const sign = side === 0 || side === 3 ? 1 : -1;
    const scores = [];
    for (let d=1; d<dim*.075; d++) {
        let n=0, clear=0;
        for (let s=lo*4; s<hi*4; s++) {
            const t = s/(count*4), u = Math.round(t*(len-1)), v = Math.round(f(t)*(dim-1)+sign*d);
            if (v<0 || v>=dim) continue;
            const p = 4*(horizontal ? v*w+u : u*w+v);
            const l = (data[p]+2*data[p+1]+data[p+2])/4;
            n++;
            if (l > 105 && Math.abs(data[p]-data[p+2]) < 26) clear++;
        }
        scores.push(n > (hi-lo)*2.5 ? clear/n : 0);
    }
    const first = scores.findIndex((v,i) => v>=.984 && scores[i+1]>=.984 && scores[i+2]>=.984);
    if (first < dim*.018 || Math.min(...scores.slice(0,first)) > .90) return 0;
    let end = first+2;
    while (scores[end+1] >= .984) end++;
    return sign*((first+end)/2 + 1)/dim;
}

// With a sheet laid on a notebook, an outer boundary can continue outside
// the picture. Restrict the search to the span between two known ends.
// A bright line inside a table must not be used as a replacement edge.
function completeSides(tracks,image) {
    for (const [a,b] of [[0,2],[1,3]]) {
        const first = tracks[a], last = tracks[b];
        if (!first.detected || !last.detected || first.bent || last.bent) continue;
        for (const side of [(a+1)%4,(a+3)%4]) {
            const track = tracks[side];
            if (track.detected) continue;
            const start = side === 0 || side === 3 ? 0 : 1;
            const lo = Math.ceil(first.position(start)*count);
            const hi = Math.floor(last.position(start)*count);
            if (hi-lo < 18) continue;
            const positive = track.rows.map(row => row.filter(e => e.sign > 0));
            const fit = fitLine(positive,lo,hi,false);
            const mid = Math.floor((lo+hi)/2);
            const partial = fitLine(positive,lo,mid,false) || fitLine(positive,mid,hi,false);
            const model = fit && fit.score > .24 && fit.hits >= .56*(hi-lo) ? fit :
                partial && partial.score > .63 ? partial : null;
            if (!model) continue;
            const f = t => start+(model.m*t+model.c)/track.dim;
            // Trust half a line only if it actually exits through the frame.
            if (model === partial && [lo,hi].every(k => Math.abs(f(k/count)-start) > .016 &&
                f(k/count) > 0 && f(k/count) < 1)) continue;
            track.clipped = model === partial;
            const inset = track.clipped ? margin(image,side,f,lo,hi) : 0;
            track.position = t => clamp(f(t)+inset,0,1);
            track.detected = true;
        }
    }
}

// Each residual profile is expressed in source coordinates relative to the
// straight chord. The original photograph is always available for manual edits.
function shape(tracks) {
    const points = fullPage().map(([x,y],i) => {
        const vertical = tracks[x ? 1 : 3], horizontal = tracks[y ? 2 : 0];
        for (let j = 0; j < 4; j++) {
            x = vertical.position(y);
            y = horizontal.position(x);
        }
        return [x,y];
    });
    if (!usable(points)) return null;
    const curves = [[0,1],[1,2],[3,2],[0,3]].map(([a,b], side) => {
        const track = tracks[side], axis = 1 - side%2;
        const offsets = Array.from({length:count+1},(_,i) => {
            const p = line(points[a],points[b],i/count);
            return track.position(p[1-axis]) - p[axis];
        });
        const peak = Math.max(...offsets.map(Math.abs));
        if (peak < .005 || peak > .16 || track.clipped) return null;
        return offsets;
    });
    return {corners:points, curves:curves.some(Boolean) ? curves : null};
}

// A banner inside the page can look like a long paper edge. When only
// one edge is visible, check that the material outside it stays different.
function outsideChanged(image, track, side) {
    const {width:w, height:h, data} = image;
    const horizontal = side%2 === 0;
    const boundary = side === 0 || side === 3 ? 0 : 1;
    const sign = boundary ? -1 : 1;
    let valid = 0;
    for (let i=1; i<count; i++) {
        const t = i/count, edge = track.position(t);
        const sample = (d) => {
            const x = Math.round((horizontal ? t : d)*(w-1));
            const y = Math.round((horizontal ? d : t)*(h-1));
            const p = 4*(y*w+x);
            return (data[p]+2*data[p+1]+data[p+2])/4;
        };
        const inside = sample(edge+.018*sign);
        const near = inside-sample(interpolate(edge,boundary,.24));
        const far = inside-sample(interpolate(edge,boundary,.8));
        const core = sample(edge+.105*sign)-sample(interpolate(edge,boundary,.65));
        if (near*far > 22**2 && Math.abs(far)>15 && far*core>16**2) valid++;
    }
    return valid > count*.47;
}

// Another sheet or a pale strip beyond the desk can invalidate the distant
// samples in outsideChanged. Only override that veto for a complete page
// with a continuous darker surround immediately outside all four sides.
function separatePage(image,tracks) {
    if (tracks.some(t=>t.bent || t.clipped)) return null;
    // Reuse the sampled transitions. Ignore the ends where folded corners
    // interrupt the lines, and scale the allowed rise with the resolution
    // so the larger retry preview can still follow a steep side.
    const sides=[];
    for (const [i,{rows,dim}] of tracks.entries()) {
        const positive=rows.map(row=>row.filter(e=>e.sign>0));
        const fit=fitLine(positive,8,count-8,false,dim*.58);
        if (!fit || fit.score<.5 || fit.hits<20) return null;
        const start=i===0 || i===3;
        const origin=start ? .0035 : .9965;
        sides.push({position:t=>origin+(fit.c+fit.m*t)/dim});
    }
    const frame=shape(sides);
    if (!frame) return null;
    const {corners}=frame;
    const evidence=edgeEvidence(image,corners,null,.006);
    if (!evidence) return null;
    const [weakest,mean,bright,,,contrast,,balance]=evidence;
    if (weakest<.5 || mean<.76 || bright<.72 || contrast<.55 || balance<.62) return null;
    // At a fold some samples miss the exact edge. Require stronger overall
    // support and a brighter interior on every side before accepting it.
    if (weakest<.6 && (mean<.8 || bright<.8)) return null;
    if (!supportedRectangle(image,corners,true) || crossesCorners(image,corners) ||
        printOutside(image,corners)) return null;
    return {corners,verified:true,separate:true};
}

// A sheet placed on a notebook may have almost the same white as the
// backing. Probe for parallel rulings ending together in a clear margin.
function paperEdge(image, frame, side) {
    const { width, height, data } = image;
    const axis = side%2, span = (axis ? height : width)-1, depth = (axis ? width : height)-1;
    const [a,b] = [[0,1],[1,2],[3,2],[0,3]][side];
    const start = frame.corners[a], end = frame.corners[b];
    const low = Math.round(start[axis]*span), high = Math.round(end[axis]*span);
    if (high-low < 120) return null;
    const inward = side === 0 || side === 3 ? 1 : -1;
    const n = Math.round(depth*.075);
    const series = frame.curves?.[side];
    const marks = [];
    const sample = (u,v) => {
        const p = 4*(axis ? u*width+v : v*width+u);
        return (data[p]+2*data[p+1]+data[p+2]) >> 2;
    };
    for (let u=low+6; u<=high-6; u++) {
        const t = (u-low)/(high-low);
        const base = start[1-axis]*(1-t)+end[1-axis]*t;
        const edge = Math.round((base+(series ? at(series,t) : 0))*depth);
        let hit = 0, gap = 0, last = 0;
        for (let d=0; d<n; d++) {
            const v = edge+inward*d;
            const y = sample(u,v);
            const left = sample(u-2,v), right = sample(u+2,v);
            if (Math.min(left,right)<88 || y<68) break;
            const valley = Math.min(left,right)-y;
            if (valley>5 && valley<70) {
                hit++; gap = 0; last = d;
            } else if (++gap===4) {
                if (hit>=4 && hit >= last*.53 && Math.abs(left-right)<10) {
                    const mark = {x:t,y:inward*(v-base*depth),u,hit};
                    if (u - (marks.at(-1)?.u ?? -10) < 4) {
                        if (hit <= marks.at(-1).hit) break;
                        marks.pop();
                    }
                    marks.push(mark);
                }
                break;
            }
        }
    }
    if (marks.length < 8 || marks.at(-1).x - marks[0].x < .48) return null;
    const median = values => values.sort((a,b) => a-b)[Math.floor(values.length/2)];
    const gaps = marks.slice(1).map((mark,i) => mark.u-marks[i].u);
    const step = median(gaps);
    // Handwriting, small print and perforations can look like short strokes.
    // Require a regular ruling and ample evidence across the side.
    if (gaps.filter(v => Math.abs(v-step) <= step*.2).length < .74*gaps.length) return null;
    const groups = [0,1,2].map(i => {
        const part = marks.slice(Math.floor(marks.length*i/3),Math.floor(marks.length*(i+1)/3));
        return { x:median(part.map(m => m.x)), y:median(part.map(m => m.y)) };
    });
    const [p,q,r] = groups;
    const linear = (r.y-p.y)/(r.x-p.x);
    const bend = (q.y-p.y-linear*(q.x-p.x))/((q.x-p.x)*(q.x-r.x));
    const estimate = t => p.y+linear*(t-p.x)+bend*(t-p.x)*(t-r.x);
    if (Math.abs(bend)>depth*.16 || marks.filter(m => Math.abs(m.y-estimate(m.x))>4).length > .3*marks.length) return null;
    return t => {
        const x = clamp((t-start[axis])/(end[axis]-start[axis]),0,1);
        const outer = series ? inward*at(series,x)*depth : 0;
        const depthAtPoint = clamp(estimate(x),Math.min(p.y,q.y,r.y)-2,Math.max(p.y,q.y,r.y)+2);
        const inset = clamp(depthAtPoint-2,outer,outer+n);
        return clamp(start[1-axis]*(1-x)+end[1-axis]*x+inward*inset/depth,0,1);
    };
}

// The bright-region detector misses grey documents, pale desks and sheets
// under uneven illumination. Fit four colour transitions independently of
// their polarity. Require the transitions to persist beyond a printed line.
function paperRectangle(image) {
    const edges = [], full = fullPage();
    for (const [side,[a,b]] of [[0,1],[1,2],[3,2],[0,3]].entries()) {
        const dim = (side%2 ? image.width : image.height)-1;
        const rows = candidates(image,side,full[a],full[b],false,true);
        const model = fitLine(rows,9,count-9,false,dim*.58);
        if (!model || model.hits < 18) return null;
        const origin = full[a][1-side%2];
        const inset = origin ? -1.5 : 1.5;
        edges.push(t => origin+(model.c+model.m*t+inset)/dim);
    }
    const corners = full.map(([x,y]) => {
        const vertical = edges[x ? 1 : 3], horizontal = edges[y ? 2 : 0];
        for (let k=0;k<6;k++) {
            x = vertical(y);
            y = horizontal(x);
        }
        return [x,y];
    });
    if (!usable(corners) || corners.flat().some(p => p<0 || p>1)) return null;
    return supportedRectangle(image,corners) ? corners : null;
}

function supportedRectangle({data,width:w,height:h},corners,checkSlope = false,visibleOnly = false) {
    const color = (x,y) => 4*(Math.round(y*(h-1))*w+Math.round(x*(w-1)));
    const middle = line(corners[0],corners[2],.5);
    for (let i=0;i<4;i++) {
        let hits = 0, visible = 0;
        for (let j=1;j<=24;j++) {
            const p = line(corners[i],corners[(i+1)%4],j/25);
            const outside = line(p,middle,-.044);
            if (outside.some(v => v<0 || v>1)) continue;
            visible++;
            const outer = color(...outside), inner = color(...line(p,middle,.022));
            const deep = color(...line(p,middle,.068));
            const close = color(...line(p,middle,-.024));
            let delta = 0, persist = 0, near = 0;
            for (let c=0;c<3;c++) {
                const change = data[inner+c]-data[outer+c];
                delta += change*change;
                persist += change*(data[deep+c]-data[outer+c]);
                near += change*(data[inner+c]-data[close+c]);
            }
            if (delta>=3*4**2 && persist>delta*.28 && (!checkSlope || delta>3*35**2 || near>delta*.78)) hits++;
        }
        if (visibleOnly && visible<12) continue;
        if (hits<(visibleOnly ? visible*.55 : 14)) return false;
    }
    return true;
}

// Compare all four corners, not just the centre. Rounded corners in the
// 144 x 192 mask may be slightly inside the real page.
function agrees(points,seed) {
    const gaps = points.map(([x,y],i) => Math.hypot(x-seed[i][0],y-seed[i][1]));
    return Math.max(...gaps)<.085 && gaps.reduce((a,b)=>a+b,0)<.16;
}

function measuredMask(image,seed) {
    if (seed.flat().some(v=>v<.012 || v>.988)) return null;
    const tracks = [0,1,2,3].map(i=>sideTrack(image,i,seed,true));
    if (tracks.some(t=>!t || t.bent)) return null;
    const frame = shape(tracks);
    if (!frame || !agrees(frame.corners,seed)) return null;
    const refined = refinePageEnds(image,frame.corners,seed);
    if (!supportedRectangle(image,refined,true) && !supportedRectangle(image,frame.corners,true)) return null;
    frame.corners = refined;
    return {tracks,frame};
}

export function outline(image, hint = null, seed = null, detail = null) {
    // This frame was measured on the frozen still before JPEG encoding.
    if ((hint?.printed || hint?.assisted || hint?.verified) && usable(hint.corners)) {
        return { frame:hint, detected:4, partial:hint.printed ? hint.clipped : hint.clearance<.006 };
    }
    const paper = hint?.onColour && usable(hint.corners) ? {...hint} : paperFrame(image);
    if (paper && seed && agrees(paper.corners,seed)) {
        if (paper.clearance>.012) paper.corners = refinePageEnds(image,paper.corners,seed);
        paper.assisted = true;
    }
    if (paper) return { frame:paper, detected:4, partial:paper.clearance<.006 };
    // Let a confirmed outline bypass the expensive profile scans. Never
    // replace a frozen camera crop or contradict an independent mask.
    // Keep the frame confirmed on the actual still, provided its edges
    // are still supported after JPEG compression and resizing.
    const guided = Array.isArray(hint) && usable(hint) && supportedRectangle(image,hint);
    const measured = !guided && seed && measuredMask(image,seed);
    const sheet=!hint && !measured && findSheet(image);
    const confident=sheet && sheet.score>=.84 && sheet.support>=.70 && (!seed || agrees(sheet.corners,seed));
    // At close range keep the high resolution stack and curve checks.
    if (confident && sheet.area<.32) return {frame:sheet,detected:4,partial:false};
    let base = guided ? hint : measured ? seed : confident ? sheet.corners : detect(image);
    if (!guided && !measured && (!base || !supportedRectangle(image,base,true))) {
        base = paperRectangle(image) || base;
    }
    const tracks = measured?.tracks || [0,1,2,3].map(side => sideTrack(image,side,base));
    if (!base) {
        tracks.forEach((track,i) => {
            // A narrow strip of desk may be too small to sample three times.
            const boundary = i===0 || i===3 ? 0 : 1;
            const rim = track.score>.6 && Math.abs(track.position(.5)-boundary)<.08;
            if (!rim && track.detected && !track.bent && !track.clipped && track.score>.46 &&
                !outsideChanged(image,track,i)) {
                tracks[i] = { ...track, position:() => i===0 || i===3 ? 0 : 1, detected:false, score:0 };
            }
        });
        if (tracks.some(t=>t.detected) && tracks.some(t=>!t.detected)) {
            const page=separatePage(detail || image,tracks);
            if (page) return {frame:page,detected:4,partial:false};
        }
        completeSides(tracks,image);
    }
    const detected = tracks.filter(t => t.detected).length;
    const supported = base || tracks.some(t => t.score > .51 || t.bent) ||
        tracks.filter(t => t.clipped).length >= 2;
    const side = tracks.findIndex(t => t.detected);
    let frame = measured?.frame || (detected && supported && (detected > 1 || outsideChanged(image,tracks[side],side))
        ? shape(tracks) : null);
    if (frame && detected >= 3 && !tracks.some(t => t.bent)) {
        const inner = tracks.map((track,i) => track.detected && paperEdge(image,frame,i));
        if (inner.some(Boolean)) {
            const sheet = shape(tracks.map((t,i) => inner[i] ? {...t, position:inner[i], clipped:false} : t));
            if (sheet) frame = {...sheet, stacked:true};
        }
    }
    // A single visible edge is enough to level a close-up. Extend the
    // opposite, missing side outwards (white padding, never trim the text).
    if (frame && detected === 1) {
        const s = side;
        const [a,b,c,d] = [[0,1,3,2],[1,2,0,3],[3,2,0,1],[0,3,1,2]][s];
        const k = 1 - s%2;
        const delta = frame.corners[b][k]-frame.corners[a][k];
        if (Math.abs(delta) < .09 && !tracks[s].bent) {
            const start = frame.corners[c][k];
            const t = start === 0 ? Math.min(0,-delta) : Math.max(0,-delta);
            frame.bounds = frame.corners.map(p => p.slice());
            frame.bounds[c][k] = start+t;
            frame.bounds[d][k] = start+t+delta;
        }
    }
    const clearance = frame ? Math.min(...frame.corners.flat().map(n => Math.min(n,1-n))) : 0;
    if (frame && !frame.stacked && (measured || (guided && seed && agrees(frame.corners,seed)))) {
        frame.assisted = true;
        frame.clearance = clearance;
    }
    const partial = !frame || detected < 4 || clearance<.006;
    const print = printFrame(image);
    if (print) {
        // Even a complete outline can belong to a larger notebook. Prefer
        // the print if one corner agrees but an opposite edge extends away.
        // Keep ordinary pages with consistent white margins intact.
        const gaps = frame?.corners.map(([x,y],i) =>
            Math.hypot(x-print.corners[i][0],y-print.corners[i][1]));
        const backing = gaps && Math.min(...gaps)<.04 && Math.max(...gaps)>.09;
        if (partial || frame.stacked || clearance<.016 || backing) {
            return { frame:print, detected:4, partial:print.clipped };
        }
    }
    // A shadow can break the bright component diagonally in half. If the
    // resulting trapezoid is very uneven, verify an actual boundary on
    // each visible side before permanently dropping the rest of the page.
    if (frame && detected===4 && !frame.stacked) {
        const lengths = frame.corners.map(([x,y],i) => {
            const [u,v] = frame.corners[(i+1)%4];
            return Math.hypot((u-x)*image.width,(v-y)*image.height);
        });
        if (lengths.some((d,i)=>d>1.45*lengths[(i+2)%4]) &&
            !supportedRectangle(image,frame.corners,true,true)) {
            return { frame:null, detected:0, partial:true };
        }
    }
    // Keep book curvature, the upper page of a stack, and clipped pages.
    // Recover a complete rectangle only when normal fitting was inconclusive.
    if (partial && !frame?.bounds && !frame?.curves && !frame?.stacked && !guided) {
        if (confident) return {frame:sheet,detected:4,partial:false};
        const recovered = recoverSheet(image,seed,base);
        if (recovered) return { frame:recovered, detected:4, partial:false };
    }
    if (!frame && !detected) {
        const small = looseCard(image);
        if (small) return { frame:small, detected:4, partial:false };
    }
    if (partial && !frame?.curves && !frame?.stacked && !frame?.bounds && !guided) {
        const rim=recoverRim(image,detail || image);
        if (rim && !cutsPage(rim.corners,seed) && !cutsPage(rim.corners,sheet?.corners)) {
            return {frame:rim,detected:4,partial:false};
        }
    }
    return { frame, detected, partial, proposal:sheet };
}

// Two outlines can share one corner while a line across a heading
// truncates the other side. Respect the wider alternative in that case.
function cutsPage(points,alternative) {
    if (!alternative) return false;
    if (area(points)>=.82*area(alternative)) return false;
    return points.some(([x,y],i)=>Math.hypot(x-alternative[i][0],y-alternative[i][1])<.045);
}

// A guide can be several frames behind on a phone. Always measure the
// saved pixels first. A previous outline may only rescue a failed search
// when all four sides can also be found on this photograph.
function savedPage(image, detail, hint, seed) {
    const result=outline(image,null,seed,detail);
    const {frame,partial,proposal}=result;
    if (frame?.onColour || frame?.printed || frame?.stacked) return result;
    if (!partial) {
        if (frame.verified || frame.assisted) return result;
        const old=edgeEvidence(detail,frame.corners);
        if (old && old[0]>.4 && old[1]>.8 && !crossesCorners(detail,frame.corners)) return result;
    }
    if (partial && hint) {
        const points=hint.corners || hint;
        const support=Array.isArray(points) && points.length===4 && edgeEvidence(detail,points);
        if (support && support[0]>=.7 && support[1]>=.85 && support[7]>=.65) {
            return {frame:{corners:points,verified:true},partial:false};
        }
    }
    // Reconsider a proposal from the thumbnail only after all regular
    // checks have failed. Confirm its weakest side on the saved photo.
    if (partial && proposal?.score>=.8 && proposal.support>=.5 && (!seed || agrees(proposal.corners,seed))) {
        const support=edgeEvidence(detail,proposal.corners);
        if (support && support[0]>=.5 && support[1]>=.81 && support[7]>=.8) {
            return {frame:proposal,partial:false};
        }
    }
    // At high resolution, a continuous edge can be distinguished from
    // lettering, shadows and the texture of the support. Do not straighten
    // a real curve unless a separate, well-supported border surrounds it.
    const candidate=stillFrame(detail);
    if (!candidate || cutsPage(candidate.corners,seed) || cutsPage(candidate.corners,proposal?.corners)) return result;
    if (!partial && (candidate.score<.92 || agrees(frame.corners,candidate.corners))) return result;
    if (frame?.curves && candidate.score<.88) return result;
    return {frame:candidate,partial:false};
}

export function analyse(image, detail, hint, seed, card = false) {
    if (card) {
        const frame = cardFrame(image,hint,detail,seed) || stillFrame(detail,true);
        if (frame) frame.rimOffsets ??= cardRim(detail,frame.corners,frame.sleeve);
        // Never apply page dewarping or text-driven rotations to a portrait.
        // Keep the entire photograph when even a single edge is in doubt.
        return { frame, turns:frame?.portrait ? 1 : 0, partial:!frame || frame.clearance<.012 };
    }
    const gray = new Uint8Array(detail.width * detail.height);
    let dark = 0, light = 0;
    for (let i = 0; i < gray.length; i++) {
        const j = 4*i;
        const v = (detail.data[j]+2*detail.data[j+1]+detail.data[j+2]) >> 2;
        gray[i] = v;
        if (v < 120) dark++;
        if (v > 145) light++;
    }
    const turns = orientation(gray, detail.width, detail.height);
    const { frame, partial:uncertain } = savedPage(image,detail,hint,seed);
    // This second check is for imported stills only. Leave more safety
    // room in the viewfinder, where the photographer may still move.
    const tight = uncertain && frame?.onColour && visibleRim(detail,frame);
    const partial = uncertain && !tight;
    if (tight) frame.tight = true;
    if (frame && !uncertain && !frame.curves && !frame.bounds && !frame.printed && !frame.stacked &&
        detail.width>image.width && detail.height>image.height) {
        frame.corners = refineSheet(detail,frame.corners);
    }
    // Measure fine ruling on the still, never on every live video frame.
    // This does not mark a page with missing edges as complete.
    if (frame && partial) frame.mesh = ruledPage(gray,detail,frame);
    // Measure print only on a single, well-defined sheet. Reorder the
    // source corners to read the upright page without rotating its pixels.
    let lines = null, rules = null;
    if (frame && (frame.onColour || !partial) && !frame.mesh && !frame.curves && !frame.printed) {
        const points = (frame.bounds || frame.corners).map(([x,y])=>[x*(detail.width-1),y*(detail.height-1)]);
        for (let i=0;i<turns;i++) points.unshift(points.pop());
        const matrix = projection(points);
        lines = textLines(detail,matrix);
        if (lines) rules = formRules(detail,matrix,lines);
    }
    // Keep an editable suggestion when the mask and the physical edges
    // disagree. Never describe a speculative crop as confirmed.
    if (frame && !partial && !frame.onColour && !frame.stacked && !frame.printed &&
        (!seed || !agrees(frame.corners,seed))) {
        if (frame.curves) {
            const evidence=edgeEvidence(detail,frame.corners,frame.curves);
            if (!evidence || evidence[0]<.35 || evidence[1]<.65) frame.checkEdges=true;
        } else if (frame.neural && frame.score<.9 && frame.support<.75) frame.checkEdges=true;
    }
    if (frame?.cardFormat) frame.rimOffsets=cardRim(detail,frame.corners);
    const profile = printProfile(detail,frame,lines,rules);
    return { frame, partial, turns, lines, rules, profile, contrast: Math.min(dark,light) > gray.length*.002 };
}
