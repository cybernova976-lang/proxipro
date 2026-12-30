import { fullPage, usable } from './geometry.js';

// The brightest or largest rectangle may be a folder under the sheet.
// Learn the paper tint from the middle of the preview so warm light or
// shade need not be mistaken for a coloured support.
const median = values => values.sort((a,b) => a-b)[Math.floor(values.length/2)];
const rays = 64;
const pairs = [[0,1],[1,2],[3,2],[0,3]];

function paperTint({data,width,height}) {
    const red = [], blue = [], levels = [];
    for (let i=0;i<17;i++) for (let j=0;j<17;j++) {
        const x = Math.floor(width*(.30+i*.025)), y = Math.floor(height*(.30+j*.025));
        const p = 4*(y*width+x), g = data[p+1];
        if (g<75) continue;
        red.push(data[p]/g);
        blue.push(data[p+2]/g);
        levels.push(g);
    }
    if (levels.length<145) return null;
    const r = median(red), b = median(blue);
    if (Math.max(Math.abs(r-1),Math.abs(b-1))>.32) return null;
    return {r,b,light:median(levels)};
}

// Walk from the page towards the desk. A persistent change of chroma
// after a plain margin matters more than a second, brighter edge outside.
// Keep one observation per ray. Logos and clips are rejected by consensus.
function transitions({data,width:w,height:h}, tint, side) {
    const vertical = side%2, span = vertical ? h : w, depth = vertical ? w : h;
    const sign = side===0 || side===3 ? -1 : 1;
    const step = vertical ? 4 : 4*w, along = vertical ? 4*w : 4;
    const change = p => {
        const g = data[p+1];
        return (data[p]-g*tint.r)**2 + (data[p+2]-g*tint.b)**2;
    };
    const marks = [];
    for (let i=0;i<rays;i++) {
        const pos = Math.floor((i+.5)*span/rays);
        let paper = 0, outside = 0, strong = 0, best = null, shadow = 0;
        for (let k=Math.floor(depth/2); k>=0 && k<depth; k+=sign) {
            const p = pos*along+k*step, g = data[p+1];
            const delta = change(p);
            if (delta < Math.max(16,g*.12)**2) {
                // A dark hairline of shadow often separates paper and folder.
                if (g<tint.light*.45 && paper>=3 && !outside && shadow<2) {
                    shadow++;
                    continue;
                }
                paper = g>=tint.light*.45 ? (outside ? 1 : paper+1) : 0;
                shadow = 0;
                outside = strong = 0;
                continue;
            }
            if (paper<3) { paper = 0; continue; }
            if (delta>30**2) strong++;
            outside++;
            // Blue lettering and the horizontal rules on a form can
            // precede the real border. Prefer sustained colour after
            // neutral paper, even if the backing is only a thin strip.
            if (outside<2 || outside>6) continue;
            const start = k-sign*(outside-1+shadow);
            const far = start+sign*Math.round(depth*.026);
            const q = pos*along+far*step;
            const returns = far>=0 && far<depth && data[q+1]>tint.light*.65 && change(q)<16**2;
            const quality = Math.min(1,paper/6) + Math.min(1,strong/2) + outside/6 - (returns ? .7 : 0);
            if (!best || quality>best.quality) {
                best = {t:pos/(span-1), offset:start-sign*.5, strong:strong>=2, returns, quality};
            }
            if (quality>=3) break;
        }
        if (best) marks.push(best);
    }
    return marks;
}

// Fit each side independently. Refit on all inliers to avoid amplifying
// one pixel of jitter into a large change at the corners of a trapezoid.
function fit(marks, depth) {
    if (marks.length<16) return null;
    const tolerance = Math.max(2,depth*.015);
    let best = 0, slope, start;
    for (let i=0;i<marks.length;i+=2) {
        const a = marks[i];
        for (let j=marks.length-1;j>i;j-=2) {
            const b = marks[j];
            if (b.t-a.t<.18) break;
            const m = (b.offset-a.offset)/(b.t-a.t);
            if (Math.abs(m)>depth*.7) continue;
            const c = a.offset-a.t*m;
            let score = 0;
            for (const p of marks) {
                const d = Math.abs(p.offset-c-p.t*m);
                if (d<tolerance) score += 1-.5*d/tolerance;
            }
            if (score>best) { best=score; slope=m; start=c; }
        }
    }
    if (best<13) return null;
    const hits = marks.filter(p => Math.abs(p.offset-start-p.t*slope)<tolerance);
    let x = 0, y = 0, xx = 0, xy = 0;
    for (const p of hits) {
        x+=p.t; y+=p.offset; xx+=p.t*p.t; xy+=p.t*p.offset;
    }
    const n = hits.length, m = (n*xy-x*y)/(n*xx-x*x);
    const at = t => (m*(t-x/n)+y/n)/(depth-1);
    // On a slightly bowed page the straight fit can pass outside the
    // sheet at the ends. Only adjust an end if nearby rays agree there.
    function end(t) {
        const near = marks.filter(p => Math.abs(p.t-t)<.1 &&
            Math.abs(p.offset/(depth-1)-at(p.t))<.027);
        if (near.length<4 || !near.some(p=>Math.abs(p.t-t)<.035)) return at(t);
        const delta = median(near.map(p=>p.offset/(depth-1)-at(p.t)));
        return at(t)+Math.max(-.018,Math.min(.018,delta));
    }
    return { at, hits, end };
}

// A narrow backing can disappear behind the far edge. The ends of two
// neighbouring coloured sides give a search region, never a fourth edge
// by themselves. Require a real step from paper to background across it.
function missingEdge({data,width:w,height:h},edges,side,colourMarks) {
    const vertical = side%2, span = vertical ? h : w, depth = vertical ? w : h;
    const start = side===0 || side===3;
    const ends = (vertical ? [0,2] : [3,1]).map(i => {
        const edge = edges[i];
        if (!edge || edge.hits.filter(p => p.strong).length<16) return null;
        const hits = start ? edge.hits : edge.hits.slice().reverse();
        const hit = hits.find((p,k) => k+2<hits.length && Math.abs(p.t-hits[k+2].t)<.052);
        return hit && {t:edge.at(hit.t), offset:hit.t};
    });
    const [a,b] = ends;
    if (!a || !b || b.t-a.t<.32 || Math.abs(a.offset-b.offset)>.27) return null;
    const marks = [], step = (vertical ? 4 : 4*w)*(start ? 1 : -1);
    const radius = Math.round(.066*depth);
    for (let i=0;i<rays;i++) {
        const pos = Math.floor((i+.5)*span/rays), t = pos/(span-1);
        if (t<a.t || t>b.t) continue;
        const base = (a.offset+(b.offset-a.offset)*(t-a.t)/(b.t-a.t))*(depth-1);
        let best = 0, offset;
        for (let k=Math.max(4,Math.round(base)-radius);k<=Math.min(depth-5,base+radius);k++) {
            const p = 4*(vertical ? pos*w+k : k*w+pos)+1;
            const inside = Math.min(data[p+step],data[p+step*3]);
            const drop = inside-(data[p-step]+data[p-step*2])/2;
            if (inside<75 || drop<14 || inside-data[p-step*4]<8) continue;
            const score = Math.min(60,drop)/(1+Math.abs(k-base)/radius);
            if (score>best) { best=score; offset=k; }
        }
        if (best) marks.push({t,offset});
    }
    const edge = fit(marks,depth);
    if (!edge) return null;
    // A shadow may hide the colour on one end, while a reflection
    // conceals the light step on the other. Count each ray only once.
    const seen = new Set(edge.hits.map(p=>p.t));
    for (const p of colourMarks) {
        if (p.t<a.t || p.t>b.t || seen.has(p.t)) continue;
        if (Math.abs(p.offset/(depth-1)-edge.at(p.t))<.012) edge.hits.push(p);
    }
    edge.hits.sort((p,q)=>p.t-q.t);
    return edge;
}

// A curled end can turn back towards the page while an extrapolated line
// continues onto the folder. Only move inward when the mask AND several
// successive paper-to-colour transitions support the shorter corner.
export function refinePageEnds(image,corners,seed) {
    const tint = paperTint(image);
    if (!tint) return corners;
    const refined = corners.map(p=>p.slice());
    for (const [side,pair] of pairs.entries()) {
        const axis = side%2, k = 1-axis;
        const dim = (axis ? image.width : image.height)-1;
        const inward = side===0 || side===3 ? 1 : -1;
        let marks;
        for (const id of pair) {
            const end = corners[id], other = corners[pair[0]===id ? pair[1] : pair[0]];
            const delta = other[axis]-end[axis];
            const gap = (seed[id][k]-end[k])*inward;
            if (gap<.014 || Math.abs(delta)<.42) continue;
            marks ??= transitions(image,tint,side);
            const shifts = [];
            for (const p of marks) {
                const u = (p.t-end[axis])/delta;
                if (!p.strong || p.returns || u<.01 || u>.14) continue;
                const at = end[k]+u*(other[k]-end[k]);
                shifts.push((p.offset/dim-at)*inward);
            }
            if (shifts.length<4) continue;
            const shift = median(shifts);
            if (shift<.012 || shift>.04 || Math.abs(shift-gap)>.018 ||
                shifts.filter(v=>Math.abs(v-shift)<.01).length<4) continue;
            refined[id][k] += inward*(shift+1/dim);
        }
    }
    return usable(refined) ? refined : corners;
}

export function paperFrame(image) {
    const {width:w,height:h} = image;
    if (Math.min(w,h)<120) return null;
    const tint = paperTint(image);
    if (!tint) return null;
    const marks = pairs.map((_,i) => transitions(image,tint,i));
    const edges = marks.map((points,i) => fit(points,i%2 ? w : h));
    const found = edges.filter(Boolean).length;
    if (found<3) return null;
    const paper = found===4 && fromEdges(edges,w,h);
    // At most one side may depend on light alone. Preserve the independent
    // colour measurements on the other three, including their end points.
    const votes = edges.map(edge => edge ? edge.hits.filter(p => p.strong).length : -1);
    const i = votes.indexOf(Math.min(...votes));
    if (paper && votes[i]>=edges[i].hits.length*.55) return paper;
    const opposite = edges[(i+2)%4];
    const aligned = e => Math.abs(e.at(1)-e.at(0)-opposite.at(1)+opposite.at(0))<.18;
    const step = missingEdge(image,edges,i,marks[i]);
    const original = edges[i];
    if (step && aligned(step)) {
        edges[i] = step;
        const recovered = fromEdges(edges,w,h,i);
        if (recovered) return recovered;
    }
    return paper && aligned(original) ? paper : null;
}

function fromEdges(edges,w,h,lightSide = -1) {
    const corners = fullPage().map(([x,y]) => {
        const vertical = edges[x ? 1 : 3], horizontal = edges[y ? 2 : 0];
        for (let i=0;i<6;i++) {
            x = vertical.at(y);
            y = horizontal.at(x);
        }
        return [vertical.end(y),horizontal.end(x)];
    });
    if (!usable(corners) || corners.flat().some(p => p<-.09 || p>1.09)) return null;
    let colour = 0, samePaper = 0;
    for (const [side,[a,b]] of pairs.entries()) {
        const {at} = edges[side];
        const from = corners[a][side%2], to = corners[b][side%2];
        let lo = Math.max(0,from), hi = Math.min(1,to);
        // Measure support only where the line actually crosses the image.
        // Its extrapolated corner is retained for perspective and clipping.
        const slope = at(1)-at(0);
        if (slope) {
            const start = -at(0)/slope, end = (1-at(0))/slope;
            lo = Math.max(lo,Math.min(start,end));
            hi = Math.min(hi,Math.max(start,end));
        }
        const support = edges[side].hits.filter(p => p.t>=lo && p.t<=hi);
        if (hi-lo<.31 || support.length<(hi-lo)*rays*.54 ||
            support[0].t>lo+.28*(hi-lo) || support.at(-1).t<hi-.28*(hi-lo)) return null;
        // A side that continues well past a proposed corner is evidence
        // that the neighbouring "edge" cuts across the page.
        const beyond = edges[side].hits.filter(p => p.strong && (p.t<from-.025 || p.t>to+.025));
        if (beyond.length>=4) return null;
        const fraction = support.filter(p => p.strong).length/support.length;
        if (lightSide!==-1 && side!==lightSide && fraction<.55) return null;
        if (side!==lightSide) colour += fraction;
        samePaper += support.filter(p => p.returns).length/support.length;
    }
    // The light-only side contributes no colour votes.
    if (colour<(lightSide===-1 ? 2.6 : 2.2) || samePaper>1.8) return null;
    // Keep mixed edge pixels off the scan, but measure clearance before
    // this small inset. A corner outside the shot must still block capture.
    const clearance = Math.min(...corners.flat().map(n => Math.min(n,1-n)));
    const bounds = corners.map(([x,y],i) => [
        x+(i===0 || i===3 ? 1 : -1)*Math.min(3,w*.006)/(w-1),
        y+(i<2 ? 1 : -1)*Math.min(3,h*.006)/(h-1),
    ]);
    const inset = bounds.map(p => p.map(n => Math.min(1,Math.max(0,n))));
    return { corners:inset, onColour:true, clearance, bounds:clearance<0 ? bounds : undefined };
}

// Distinguish a very narrow but visible border from a projected corner
// outside the image. Require a continuous band of coloured backing and a
// real transition to paper along BOTH sides of that corner. Never promote
// a missing edge or trust an extrapolation on a neutral background.
export function visibleRim({data,width:w,height:h},frame) {
    if (Math.min(w,h)<600 || frame.clearance<-.008) return false;
    const gaps = frame.corners.map(p=>Math.min(...p,...p.map(n=>1-n)));
    const id = gaps.indexOf(Math.min(...gaps));
    if (gaps.some((n,i)=>i!==id && n<.01)) return false;
    const [x,y] = frame.corners[id];
    for (const other of [frame.corners.at(id-1),frame.corners[(id+1)%4]]) {
        const vertical = Math.abs(x-other[0])<Math.abs(y-other[1]);
        const depth = vertical ? w : h;
        const sign = (vertical ? x : y)>.5 ? 1 : -1;
        const stride = 4*(vertical ? 1 : w)*sign;
        const tint = p=>Math.max(Math.abs(data[p]-data[p+1]),Math.abs(data[p+2]-data[p+1]));
        let confirmed=0;
        for (let i=0;i<24;i++) {
            const t=.014+i*.007;
            const a = Math.round((x+(other[0]-x)*t)*(w-1));
            const b = Math.round((y+(other[1]-y)*t)*(h-1));
            const pos = (vertical ? a : b);
            const end = sign===1 ? depth-1-pos : pos;
            const p = 4*(b*w+a);
            const inside = p-Math.round(.012*depth)*stride;
            if (data[inside+1]<64 || tint(inside)>24) continue;
            const limit = Math.min(end,Math.round(.027*depth));
            let hit=false;
            for (let k=-Math.round(.005*depth);k<limit;k++) {
                const q = p+stride*k;
                if (tint(q)>35 && tint(q+stride)>35 && Math.abs(data[q+1]-data[inside+1])>20) {hit=true;break;}
            }
            if (!hit) return false;
            confirmed++;
        }
        if (confirmed<21) return false;
    }
    return true;
}
