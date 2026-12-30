import { components, detect, usable } from './geometry.js';

// On a desk a small card can be darker than the background, or differ
// only in colour. Estimate the background from the outer rim, not the
// centre where portraits, printing and holograms occupy most of the card.
function* silhouettes({data, width:w, height:h}) {
    const rim = [[],[],[]];
    for (let i=0;i<32;i++) {
        const x = Math.floor((i+.5)*w/32), y = Math.floor((i+.5)*h/32);
        for (const p of [x, (h-1)*w+x, y*w, (y+1)*w-1]) {
            for (let c=0;c<3;c++) rim[c].push(data[p*4+c]);
        }
    }
    const [r,g,b] = rim.map(values=>values.sort((a,b)=>a-b)[64]);
    const n = w*h, distance = new Uint8Array(n), mask = new Uint8Array(n);
    const regions = components(w,h);
    for (let i=0;i<n;i++) {
        distance[i] = Math.max(Math.abs(data[4*i]-r), Math.abs(data[4*i+1]-g), Math.abs(data[4*i+2]-b));
    }
    for (const threshold of [24, 58, 11]) {
        for (let i=0;i<n;i++) mask[i] = distance[i]>=threshold;
        for (const {points,coverage,density} of regions(mask)) {
            if (coverage<.09 || density<.52) continue;
            yield points.map(([x,y])=>[x/(w-1),y/(h-1)]);
        }
    }
}

// Fit the straight parts of the four sides, not the rounded tips. Search
// along the normal so the result works in portrait and landscape alike.
function side({data,width:w,height:h}, [x,y], [u,v], radius) {
    const length = Math.hypot(u-x,v-y);
    const nx = (y-v)/length, ny = (u-x)/length;
    const samples = [];
    for (let j=0;j<32;j++) {
        const t = .08+.84*j/31;
        const a = x+(u-x)*t, b = y+(v-y)*t;
        let best = 0, offset;
        for (let k=-radius;k<=radius;k++) {
            const cx = a+nx*k, cy = b+ny*k;
            if (cx<4 || cy<4 || cx>=w-4 || cy>=h-4) continue;
            const p = 4*(Math.round(cy+ny)*w+Math.round(cx+nx));
            const q = 4*(Math.round(cy-ny)*w+Math.round(cx-nx));
            const inside = 4*(Math.round(cy+3*ny)*w+Math.round(cx+3*nx));
            const outside = 4*(Math.round(cy-3*ny)*w+Math.round(cx-3*nx));
            let strength=0, step=0;
            for (let c=0;c<3;c++) {
                const d = data[p+c]-data[q+c];
                strength += d*d;
                step += d*(data[inside+c]-data[outside+c]);
            }
            if (strength<144 || step<strength*.36) continue;
            const score = Math.sqrt(strength)/(1+Math.abs(k)*.06);
            if (score>best) { best=score; offset=k; }
        }
        if (best) samples.push([t,offset]);
    }
    if (samples.length<21) return null;
    // A wide consensus rejects a stripe inside the card and isolated glare.
    let hits = 0, line;
    for (const [a,p] of samples) {
        if (a>.38) break;
        for (const [b,q] of samples) {
            if (b<.62) continue;
            const m = (q-p)/(b-a), c = p-m*a;
            let count=0;
            for (const [t,k] of samples) if (Math.abs(k-(c+m*t))<=1.9) count++;
            if (count>hits) { hits=count; line=[m,c]; }
        }
    }
    if (hits<21) return null;
    let sx=0, sy=0, xx=0, xy=0;
    for (const [t,k] of samples) {
        if (Math.abs(k-(line[0]*t+line[1]))>1.9) continue;
        sx+=t; sy+=k; xx+=t*t; xy+=t*k;
    }
    const slope = (hits*xy-sx*sy)/(hits*xx-sx*sx);
    const shift = (sy-slope*sx)/hits+.65;
    return [x+nx*shift,y+ny*shift,u-x+nx*slope,v-y+ny*slope];
}

function intersection([x,y,a,b],[u,v,c,d]) {
    const t = ((u-x)*d-(v-y)*c)/(a*d-b*c);
    return [x+t*a,y+t*b];
}

function fit(image,points,precise=false,sheet=false) {
    if (!points || !usable(points)) return null;
    const {width:w, height:h} = image;
    const px = points.map(([x,y])=>[x*(w-1),y*(h-1)]);
    const radius = Math.max(4,Math.round(Math.min(w,h)*(precise ? .009 : .038)));
    const sides = px.map((a,i)=>side(image,a,px[(i+1)%4],radius));
    if (sides.some(s=>!s)) return null;
    const actual = sides.map((s,i)=>intersection(sides.at(i-1),s));
    if (sheet) {
        // A little clearance prevents a coloured fringe at export resolution.
        for (const [i,p] of actual.entries()) {
            const [x,y] = actual[(i+2)%4], length = Math.hypot(x-p[0],y-p[1]);
            p[0]+=(x-p[0])*.85/length;
            p[1]+=(y-p[1])*.85/length;
        }
    }
    const corners = actual.map(([x,y])=>[x/(w-1),y/(h-1)]);
    if (!usable(corners) || corners.flat().some(p=>!Number.isFinite(p) || p<0 || p>1)) return null;
    if (sheet) return corners;
    const lengths = actual.map(([x,y],i)=>Math.hypot(x-actual.at(i-1)[0],y-actual.at(i-1)[1]));
    if (lengths.some((s,i)=>s>lengths[(i+2)%4]*1.48)) return null;
    const ratio = Math.sqrt(lengths[1]*lengths[3]/(lengths[0]*lengths[2]));
    const aspect = Math.max(ratio,1/ratio);
    if (aspect<1.17 || aspect>2.05) return null;
    const clearance = Math.min(...corners.flat().map(n=>Math.min(n,1-n)));
    return { corners, clearance, card:true, portrait:ratio<1 };
}

// Refine an already complete, flat page on the detail image. Never let
// an interior line replace an outer edge, or invent an occluded corner.
export function refineSheet(detail,points) {
    const measured = fit(detail,points,true,true);
    if (!measured) return points;
    const {width:w,height:h} = detail;
    for (let i=0;i<4;i++) {
        const [x,y]=points[i], [u,v]=measured[i];
        const [a,b]=points[(i+2)%4];
        const dx=(a-x)*w, dy=(b-y)*h;
        if (Math.hypot((u-x)*w,(v-y)*h)>.018*Math.min(w,h) ||
            ((u-x)*w*dx+(v-y)*h*dy)/Math.hypot(dx,dy)>1.5) return points;
    }
    return measured;
}

export function cardFrame(image, hint, detail) {
    if (Math.min(image.width,image.height)<48) return null;
    let frame = hint?.card ? fit(image,hint.corners) : null;
    if (!frame) {
        for (const points of silhouettes(image)) {
            frame = fit(image,points);
            if (frame) break;
        }
    }
    if (!frame) frame = fit(image,detect(image));
    if (frame && detail) return fit(detail,frame.corners,true) || frame;
    return frame;
}

// Remove only the tiny patches of desk outside rounded corners. Sample
// the real background on the original shot. A square card, a single dark
// logo or an ambiguous colour must leave the pixels untouched.
export function trimCardBackground(source,output,corners) {
    const {data,width:w,height:h} = output;
    const limit = Math.floor(Math.min(w,h)*.044);
    if (limit<6) return;
    const patches = [];
    for (const [i,[x,y]] of corners.entries()) {
        const [u,v] = corners[(i+2)%4];
        const sx = Math.round((x+.014*(x-u))*(source.width-1));
        const sy = Math.round((y+.014*(y-v))*(source.height-1));
        if (sx<0 || sy<0 || sx>=source.width || sy>=source.height) continue;
        const outside = 4*(sy*source.width+sx);
        const at = (col,row)=>4*((i<2 ? row : h-1-row)*w+(i===0 || i===3 ? col : w-1-col));
        const inside = at(limit,limit);
        const difference = p=>Math.hypot(data[p]-source.data[outside],
            data[p+1]-source.data[outside+1],data[p+2]-source.data[outside+2]);
        const contrast = difference(inside);
        if (contrast<26 || difference(at(0,0))>contrast*.35) continue;
        const pixels = [];
        let last = limit;
        for (let row=0;row<limit;row++) {
            let col=0;
            while (col<last && difference(at(col,row))<contrast*.72) pixels.push(at(col++,row));
            if (col===0) break;
            last=col;
        }
        if (pixels.length>limit*limit*.025 && pixels.length<limit*limit*.72) patches.push(pixels);
    }
    if (patches.length>=3) for (const patch of patches) for (const p of patch) data.fill(255,p,p+3);
}
