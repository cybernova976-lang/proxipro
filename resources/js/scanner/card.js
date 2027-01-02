import { components, detect, usable } from './geometry.js';
import { shadowEdge, shadowRegions } from './card-shadow.js';
import { cardRim } from './card-rim.js';

// On a desk a small card can be darker than the background, or differ
// only in colour. Estimate the background from the outer rim, not the
// centre where portraits, printing and holograms occupy most of the card.
function rimColour({data, width:w, height:h}, inset=0) {
    const rim = [[],[],[]];
    const pad = Math.round(Math.min(w,h)*inset);
    for (let i=0;i<32;i++) {
        const x = Math.floor((i+.5)*w/32), y = Math.floor((i+.5)*h/32);
        for (const p of [pad*w+x, (h-1-pad)*w+x, y*w+pad, (y+1)*w-1-pad]) {
            for (let c=0;c<3;c++) rim[c].push(data[p*4+c]);
        }
    }
    for (const channel of rim) channel.sort((a,b)=>a-b);
    return {
        rgb:rim.map(channel=>channel[64]),
        uneven:rim.some(channel=>channel[108]-channel[20]>24),
    };
}

function* silhouettes({data,width:w,height:h},[r,g,b],regions) {
    const n = w*h, distance = new Uint8Array(n), mask = new Uint8Array(n);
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

// On tinted desks the card can be almost as bright as the desk, with a
// transparent sleeve or a shadow around it. Subtract the colour of the
// rim, then ignore a common shift of all three channels (lighting).
function colourDistance(image) {
    const {data,width,height}=image;
    const [r,g,b]=rimColour(image,.024).rgb;
    const distance = new Uint8ClampedArray(width*height);
    for (let i=0;i<distance.length;i++) {
        const x=data[4*i]-r, y=data[4*i+1]-g, z=data[4*i+2]-b;
        distance[i]=Math.max(x,y,z)-Math.min(x,y,z);
    }
    return distance;
}

function colourFrame(image,regions,proposals) {
    const {width:w,height:h}=image;
    const distance=colourDistance(image);
    const mask=new Uint8Array(w*h);
    // At low exposure the colour difference can fall below the normal
    // cutoffs. The weakest mask is only used to locate candidate edges.
    const thresholds=[36,18,60];
    if (proposals?.weak) thresholds.push(proposals.weak);
    for (const threshold of thresholds) {
        let count=0;
        for (let i=0;i<mask.length;i++) {
            mask[i]=distance[i]>=threshold;
            count+=mask[i];
        }
        if (count<mask.length*.075) continue;
        regions ??= components(w,h);
        for (const {points,coverage,density} of regions(mask)) {
            if (coverage<.09 || density<.6) continue;
            const corners=points.map(([x,y])=>[x/(w-1),y/(h-1)]);
            const frame=threshold>=18 && fit(image,corners,{colour:{distance,threshold}});
            if (frame) return frame;
            if (proposals && density>=.72 && proposals.list.length<4) proposals.list.push(corners);
        }
    }
    return null;
}

// In the general scanner a small rectangle could also be a photo or logo
// printed on a sheet. Only accept a centred, card-shaped object when no
// page boundary was found and the colour change is supported on all sides.
export function looseCard(image) {
    const frame=colourFrame(image);
    if (!frame || frame.clearance<.018) return null;
    const {corners,clearance}=frame;
    const lengths=corners.map(([x,y],i)=>{
        const [u,v]=corners[(i+1)%4];
        return Math.hypot((u-x)*image.width,(v-y)*image.height);
    });
    const a=lengths[0]+lengths[2], b=lengths[1]+lengths[3];
    const aspect=Math.max(a/b,b/a);
    if (aspect<1.42 || aspect>1.8 || Math.max(a,b)<1.24*Math.min(image.width,image.height)) return null;
    if ([0,1].some(k=>Math.abs(corners.reduce((s,p)=>s+p[k]/4,0)-.5)>.18)) return null;
    return {corners,clearance,onColour:true,cardFormat:true};
}

// Fit the straight parts of the four sides, not the rounded tips. Search
// along the normal so the result works in portrait and landscape alike.
function side({data,width:w,height:h}, [x,y], [u,v], radius, colour, inner=false, outward=false) {
    const length = Math.hypot(u-x,v-y);
    if (!Number.isFinite(length) || length<3) return null;
    const nx = (y-v)/length, ny = (u-x)/length;
    // A brightness mask sits just inside the card. Searching further in
    // lets the printed rows or chip outvote the edge on a tilted back.
    const samples = [], end = outward ? 0 : radius, depth = outward ? 2 : 3;
    for (let j=0;j<32;j++) {
        const t = .08+.84*j/31;
        const a = x+(u-x)*t, b = y+(v-y)*t;
        let best = 0, offset;
        for (let k=-radius;k<=end;k++) {
            const cx = a+nx*k, cy = b+ny*k;
            if (cx<4 || cy<4 || cx>=w-4 || cy>=h-4) continue;
            const p = 4*(Math.round(cy+ny)*w+Math.round(cx+nx));
            const q = 4*(Math.round(cy-ny)*w+Math.round(cx-nx));
            const inside = 4*(Math.round(cy+depth*ny)*w+Math.round(cx+depth*nx));
            const outside = 4*(Math.round(cy-3*ny)*w+Math.round(cx-3*nx));
            if (colour) {
                // Follow a sustained transition from the support into the
                // card. A stronger printed line further in is not its edge.
                const {distance:d,threshold:t}=colour;
                if (d[outside/4]>t-4 || d[inside/4]<t+4 || d[q/4]>=t || d[p/4]<t) continue;
                const score=(d[p/4]-d[q/4])/(1+Math.abs(k)*.06);
                if (score>best) { best=score; offset=k; }
                continue;
            }
            // Inside a transparent rim the transition back onto the card
            // has the opposite polarity to the outer shadow.
            if (inner && data[p]+data[p+1]+data[p+2]-data[q]-data[q+1]-data[q+2]<18) continue;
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

// A pale header can end the colour mask at the first line of print.
// Three measured sides locate a narrow band to search for the fourth.
// The card ratio only centres the search. Never return an inferred edge.
function findHeaderEdge(image,px,sides,i,shadow) {
    const before=sides[(i+3)%4],after=sides[(i+1)%4],opposite=sides[(i+2)%4];
    if (!before || !after || !opposite) return null;
    const [x,y]=intersection(opposite,before),[u,v]=intersection(opposite,after);
    const dx=u-x,dy=v-y,length=Math.hypot(dx,dy);
    let depth=1/1.6;
    if (shadow) {
        // A connected shadow supplies a better search centre on tilted
        // cards. Project its midpoint onto the normal of the opposite side.
        const a=px[i],b=px[(i+1)%4];
        depth=((y-(a[1]+b[1])/2)*dx-(x-(a[0]+b[0])/2)*dy)/(length*length);
        if (!(depth>=.46 && depth<=.78)) return null;
    }
    const band=[x+dy*depth,y-dx*depth,dx,dy];
    const a=intersection(before,band),b=intersection(after,band);
    if (shadow) return shadowEdge(image,a,b,length,shadow);
    const near=([x,y],[u,v])=>Math.hypot(x-u,y-v)<.11*length;
    if (!near(a,px[i]) || !near(b,px[(i+1)%4])) return null;
    return side(image,a,b,Math.max(3,Math.round(.029*length)),null,true);
}

// A solid stripe can pass both the colour and the intensity tests.
// only expand a short crop if exactly one end has a second real edge
// and both adjoining sides continue into the newly included strip.
function extendHeader(image,actual,sides,first) {
    const ends=[first,first+2].map(i=>findHeaderEdge(image,actual,sides,i));
    if (!!ends[0]===!!ends[1]) return null;
    const i=ends[0] ? first : first+2,edge=ends[0] || ends[1];
    const a=intersection(sides.at(i-1),edge),b=intersection(edge,sides[(i+1)%4]);
    if (!side(image,actual[i],a,3,null,true) || !side(image,b,actual[(i+1)%4],3,null,true)) return null;
    const expanded=actual.slice();
    expanded[i]=a;
    expanded[(i+1)%4]=b;
    return expanded.map(([x,y])=>[x/(image.width-1),y/(image.height-1)]);
}

// A band across a cropped card may resemble its missing end. Check for
// two adjacent edges extending well past that band, beyond a sleeve.
export function clippedCard(image,points,first) {
    const continues=(i,j)=>{
        const [x,y]=points[i%4],[u,v]=points[j%4];
        const beyond=t=>[x+t*(x-u),y+t*(y-v)];
        const radius=Math.max(3,Math.round(.032*Math.hypot(x-u,y-v)));
        const a=beyond(.09), b=beyond(.34);
        const line=side(image,a,b,radius);
        if (!line) return false;
        // A nearby stripe on the desk can cross the search band. It
        // must continue in the same direction as the measured side.
        const dx=b[0]-a[0],dy=b[1]-a[1];
        return Math.hypot(line[2]-dx,line[3]-dy)<=.6+.05*Math.hypot(dx,dy);
    };
    return [first,first+2].some(i=>continues(i,i+3) && continues(i+1,i+2));
}

function fit(image,points,{precise=false,sheet=false,colour=null,sleeve=false,shadow=null,outward=false}={}) {
    if (!points || !usable(points)) return null;
    const {width:w, height:h} = image;
    const px = points.map(([x,y])=>[x*(w-1),y*(h-1)]);
    // At low resolution an interior printed rule can be stronger than the
    // colour transition at the edge. Keep RGB refinement near its seed.
    const smallCard = !sheet && !colour && Math.max(w,h)<=384;
    const reach=shadow ? (precise ? .012 : .042) : (precise ? .009 : smallCard ? .032 : .038);
    const radius = Math.max(4,Math.round(Math.min(w,h)*reach));
    const sides = px.map((a,i)=>i===shadow?.edge ? null : side(image,a,px[(i+1)%4],radius,colour,sleeve,outward));
    if (sleeve) {
        const missing=sides.indexOf(null);
        if (shadow && missing===-1) return null;
        if (missing!==-1) {
            if (shadow) shadow={light:shadow.light,edge:missing};
            sides[missing]=findHeaderEdge(image,px,sides,missing,shadow);
        }
    }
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
    // A tilted card appears wider. Allow the extra foreshortening only
    // when the outer rim and the inner edge have both been measured.
    if (sleeve && (aspect<1.46 || aspect>(shadow ? 1.82 : 1.68))) return null;
    if (shadow && (shadow.narrow || aspect>1.73)) shadow.checkRim=true;
    if (aspect<1.17 || aspect>2.05) return null;
    if (!sleeve && (precise || !colour) && aspect>1.74 && aspect<1.92) {
        const expanded=extendHeader(image,actual,sides,ratio>1 ? 0 : 1);
        const extended=expanded && fit(image,expanded,{precise:true,sleeve:true});
        if (extended) return extended;
    }
    const clearance = Math.min(...corners.flat().map(n=>Math.min(n,1-n)));
    return { corners, clearance, card:true, portrait:ratio<1, colourThreshold:colour?.threshold, sleeve, shadow };
}

// A weak inner boundary or strong foreshortening is only admissible if
// the four outer edges also agree on this exposure, including live hints.
function confirmRim(image,frame) {
    if (!frame?.shadow?.checkRim) return frame;
    const rimOffsets=cardRim(image,frame.corners,true);
    return rimOffsets ? {...frame,rimOffsets} : null;
}

// Last resort for an ID on a ruled or textured support. Never promote
// the mask itself to a crop, even when it has the right proportions.
export function shadowCard(source) {
    for (const {image,corners,light} of shadowRegions(source)) {
        const frame=fit(image,corners,{sleeve:true,shadow:{light}});
        if (!frame || frame.clearance<.016) continue;
        if (image!==source) {
            const fine=fit(source,frame.corners,{precise:true,sleeve:true,shadow:frame.shadow});
            if (fine && fine.corners.every(([x,y],i)=>Math.hypot(x-frame.corners[i][0],y-frame.corners[i][1])<.018)) {
                const checked=confirmRim(source,fine);
                if (checked) return checked;
            }
        }
        const checked=confirmRim(source,frame);
        if (checked) return checked;
    }
    return null;
}

// Refine an already complete, flat page on the detail image. Never let
// an interior line replace an outer edge, or invent an occluded corner.
export function refineSheet(detail,points) {
    const measured = fit(detail,points,{precise:true,sheet:true});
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

export function cardFrame(image, hint, detail, seed) {
    if (Math.min(image.width,image.height)<48) return null;
    const refine=(photo,frame,precise)=>confirmRim(photo,fit(photo,frame.corners,{
        precise, sleeve:frame.sleeve, shadow:frame.shadow,
        colour:frame.colourThreshold ? {distance:colourDistance(photo),threshold:frame.colourThreshold} : null,
    }));
    // Track cheaply in the viewfinder. On the saved still, find the whole
    // silhouette first: a low-resolution hint can hug a printed stripe and
    // keep the true edge outside the narrow refinement band.
    const candidates=[];
    function remember(points) {
        if (candidates.length>=6 || points.some(([x,y])=>Math.min(x,y,1-x,1-y)<.01)) return;
        candidates.push(points);
    }
    let frame = !detail && hint?.card ? refine(image,hint,false) : null;
    if (!frame) {
        const regions=components(image.width,image.height);
        const {rgb,uneven}=rimColour(image);
        const enoughDetail=detail || Math.max(image.width,image.height)>=360;
        const proposals=enoughDetail ? {weak:rgb[1]<105 ? 12 : detail ? 14 : 0,list:[]} : null;
        // Prefer the lighting-independent boundary on shaded backgrounds
        // before a highlight or an interior ink band can win the RGB fit.
        if (uneven) frame=colourFrame(image,regions,proposals);
        if (!frame) {
            for (const points of silhouettes(image,rgb,regions)) {
                frame = fit(image,points);
                if (frame) break;
                remember(points);
            }
        }
        if (!frame && !uneven) frame=colourFrame(image,regions,proposals);
        if (!frame && proposals) {
            for (const corners of proposals.list) {
                frame=fit(detail || image,corners,{sleeve:true});
                if (frame) break;
            }
        }
    }
    if (!frame) {
        // Use the normal of each candidate side, regardless of rotation.
        // All four sides need a measured transition into the lighter face.
        // Reuse the RGB masks if the brightness mask merged with the desk.
        const outward={sleeve:true,outward:true};
        const mask=detect(image,remember);
        frame=fit(image,mask,outward) || fit(image,mask);
        // If a clear live mask failed its edge check, leave the decision
        // to the independent line search. A still has more pixels to check.
        if (!frame && (detail || !mask)) {
            for (const points of candidates) {
                frame=fit(detail || image,points,outward);
                if (frame) break;
            }
        }
    }
    if (!frame && detail && hint?.card) frame=refine(image,hint,false);
    if (!frame && seed) frame = fit(image,seed);
    if (frame && detail) return refine(detail,frame,true) || confirmRim(detail,frame);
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
