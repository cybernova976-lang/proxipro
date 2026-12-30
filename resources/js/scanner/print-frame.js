import { usable } from './geometry.js';

// On a printed sheet laid over another white page the strongest perimeter
// can belong to the backing. Look for an independent print area surrounded
// by an unbroken margin. Do not equate ordinary lines of text with a page.
function printExtents(gray, w, h, threshold) {
    const n = w*h, mask = new Uint8Array(n), queue = new Int32Array(n);
    const left = new Int32Array(h).fill(w), right = new Int32Array(h).fill(-1);
    const top = new Int32Array(w).fill(h), bottom = new Int32Array(w).fill(-1);
    let ink = 0, bands = 0;
    const fragments = [];
    for (let i=0;i<n;i++) mask[i] = gray[i]<threshold;
    for (let i=0;i<n;i++) {
        if (!mask[i]) continue;
        mask[i] = 0;
        queue[0] = i;
        let size = 1, x0 = w, x1 = 0, y0 = h, y1 = 0;
        for (let j=0;j<size;j++) {
            const p = queue[j], x = p%w, y = Math.floor(p/w);
            x0 = Math.min(x,x0); x1 = Math.max(x,x1);
            y0 = Math.min(y,y0); y1 = Math.max(y,y1);
            if (x && mask[p-1]) { mask[p-1]=0; queue[size++]=p-1; }
            if (x<w-1 && mask[p+1]) { mask[p+1]=0; queue[size++]=p+1; }
            if (mask[p-w]) { mask[p-w]=0; queue[size++]=p-w; }
            if (mask[p+w]) { mask[p+w]=0; queue[size++]=p+w; }
        }
        // Ignore the desk, thin rules, isolated lettering and small specks.
        if (!x0 || !y0 || x1===w-1 || y1===h-1 || size<4) continue;
        if (size<n*.00065 || size<(x1-x0)*(y1-y0)*.13) {
            if (size<2*(x1-x0+y1-y0) && Math.max(x1-x0,y1-y0)>Math.min(w,h)*.1) continue;
            fragments.push({ x:(x0+x1)/2, y:(y0+y1)/2, size });
            continue;
        }
        if (size>n*.012 && (x1-x0>w*.45 || y1-y0>h*.45)) bands++;
        ink += size;
        for (let j=0;j<size;j++) {
            const p = queue[j], x = p%w, y = Math.floor(p/w);
            left[y] = Math.min(left[y],x); right[y] = Math.max(right[y],x);
            top[x] = Math.min(top[x],y); bottom[x] = Math.max(bottom[x],y);
        }
    }
    if (bands<2 || ink<n*.08) return null;
    return { edges:[top,right,bottom,left], fragments };
}

const median = values => values.sort((a,b) => a-b)[Math.floor(values.length/2)];

// Fit the paper's bow only if a light rim continues across this side.
// Work in the same source coordinates as the renderer's edge profiles.
function rim(gray, w, h, start, end, side, white) {
    const axis = side%2, depth = (axis ? w : h)-1, span = (axis ? h : w)-1;
    const sign = side===0 || side===3 ? 1 : -1;
    const residuals = [];
    for (let i=3;i<46;i++) {
        const t = i/48;
        const u = Math.round((start[axis]*(1-t)+end[axis]*t)*span);
        const v = (start[1-axis]*(1-t)+end[1-axis]*t)*depth;
        const value = y => gray[axis ? u*w+y : y*w+u];
        let best = white*.28, offset;
        for (let d=-Math.ceil(depth*.007);d<=depth*.028;d++) {
            const y = Math.round(v)+sign*d;
            if (y<2 || y>depth-2) continue;
            const inner = Math.min(value(y+sign),value(y+2*sign));
            const delta = inner - Math.max(value(y-sign),value(y-2*sign));
            if (inner>white*.56 && delta>best) {
                best = delta;
                offset = sign*(y-v);
            }
        }
        // Keep the output a little inside the paper so the desk does not
        // reappear when the edge bends inwards between the corners.
        if (offset!=null) residuals.push((offset+depth*.0042)/(4*t*(1-t)));
    }
    if (residuals.length<31) return null;
    const bow = median(residuals);
    if (bow<depth*.003 || bow>depth*.032 ||
        residuals.filter(v => Math.abs(v-bow)<depth*.006).length<27) return null;
    return Array.from({length:49},(_,i) => sign*bow/depth*4*i/48*(1-i/48));
}

// Require ink at both ends of all four sides. A photograph, a large
// logo or an internal table must not be enough to discard nearby text.
function sideSupport({edge,axis,sign,depth,span}, start, end) {
    const low = start[axis], high = end[axis];
    if (high-low < span*.40) return null;
    const offsets = [];
    let left = 0, right = 0, rejected = 0;
    for (let u=low;u<=high;u++) {
        const t = (u-low)/(high-low);
        const v = start[1-axis]*(1-t)+end[1-axis]*t;
        const d = sign*(edge[u]-v);
        if (d < -depth*.012) rejected++;
        if (d < -depth*.01 || d > depth*.026) continue;
        if (t<.22) left++;
        if (t>.78) right++;
        if (t>.055 && t<.945) offsets.push(d/(4*t*(1-t)));
    }
    const length = high-low;
    if (rejected>length*.026 || Math.min(left,right)<length*.03 || offsets.length<length*.085) return null;
    offsets.sort((a,b)=>a-b);
    const bend = offsets[Math.floor(offsets.length*.27)];
    return { bend, hits:offsets.filter(d => Math.abs(d-bend)<depth*.006).length/length };
}

export function printFrame({data,width:w,height:h}) {
    const gray = new Uint8Array(w*h), hist = new Uint32Array(256);
    for (let i=0;i<gray.length;i++) {
        gray[i] = (data[4*i]+2*data[4*i+1]+data[4*i+2])>>2;
        hist[gray[i]]++;
    }
    let white = 255, limit = w*h*.26;
    while (white && (limit -= hist[white])>0) white--;
    if (white<105) return null;
    // A dense poster needs at least this much ink even before rejecting
    // exterior regions. Avoid the full component map on sparse pages.
    let dark = 0;
    for (let i=0;i<white*.5;i++) dark+=hist[i];
    if (dark<w*h*.08) return null;
    const print = printExtents(gray,w,h,white*.5);
    if (!print) return null;
    const { edges, fragments } = print;
    const points = [[-1,-1],[1,-1],[1,1],[-1,1]].map(([dx,dy]) => {
        let best = -Infinity, corner;
        const row = edges[dy<0 ? 0 : 2];
        for (let x=0;x<w;x++) {
            const y = row[x];
            if (y<0 || y>=h) continue;
            const score = dx*x+dy*y;
            if (score>best) { best = score; corner = [x,y]; }
        }
        return corner;
    });
    // Measure clearance at the ink. The optional white margin can extend
    // beyond the photo even though the entire print is visible.
    const clipped = points.some(([x,y]) =>
        Math.min(x,w-1-x)<w*.007 || Math.min(y,h-1-y)<h*.007);
    const center = points.reduce(([x,y],[a,b]) => [x+a/4,y+b/4],[0,0]);
    // Leave room for light strokes outside the dark core of the print.
    const corners = points.map(([x,y]) => [
        Math.min(1,Math.max(0,(x+Math.sign(x-center[0])*w*.009)/(w-1))),
        Math.min(1,Math.max(0,(y+Math.sign(y-center[1])*h*.006)/(h-1))),
    ]);
    if (!usable(corners)) return null;
    const curves = [];
    for (const [side,[a,b]] of [[0,1],[1,2],[3,2],[0,3]].entries()) {
        const axis = side%2, depth = axis ? w : h, span = axis ? h : w;
        const sign = side===0 || side===3 ? 1 : -1;
        const support = sideSupport({edge:edges[side],axis,sign,depth,span},points[a],points[b]);
        if (support===null) return null;
        // Stop if the clearance contains isolated letters or a caption.
        let outside = 0;
        for (const fragment of fragments) {
            const u = axis ? fragment.y : fragment.x;
            const v = axis ? fragment.x : fragment.y;
            const t = (u-points[a][axis])/(points[b][axis]-points[a][axis]);
            if (t<-.04 || t>1.04) continue;
            const delta = sign*(v-points[a][1-axis]*(1-t)-points[b][1-axis]*t);
            if (delta<-depth*.006) outside += fragment.size;
        }
        if (outside>w*h*.00065) return null;
        const {bend,hits} = support;
        let curve = rim(gray,w,h,corners[a],corners[b],side,white);
        if (!curve && hits>.24 && bend/depth>.003 && bend/depth<.025) {
            curve = Array.from({length:49},(_,i) => sign*bend/depth*4*i/48*(1-i/48));
        }
        curves.push(curve);
    }
    return { corners, printed:true, clipped, curves:curves.some(Boolean) ? curves : null };
}
