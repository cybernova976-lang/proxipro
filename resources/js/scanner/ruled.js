// The outside of a close-up can be missing. Measure the ruling itself in
// small patches, using narrow dark strokes and discounting heavy handwriting.
function ruling(gray,w,x0,x1,y0,y1) {
    const span = x1-x0, depth = y1-y0;
    const stride = Math.max(1,Math.floor(span/60)), limit = Math.ceil(span*.16);
    const rows = [], positions = [], weights = [];
    for (let x=0;x<span;x+=stride) {
        for (let y=0;y<depth;y++) {
            const p = (y0+y)*w+x0+x;
            const score = Math.min(gray[p-2*w],gray[p+2*w])-gray[p];
            if (score<5) continue;
            rows.push(y+limit);
            positions.push(x/span-.5);
            weights.push(Math.min(1,score/21)*stride/span);
        }
    }
    if (rows.length<1.6*span/stride) return null;
    // At the right angle, projecting the ink onto rows gives sharp peaks.
    const bins = new Float32Array(depth+2*limit+2);
    const best = new Float32Array(bins.length);
    let max = 0, slope = 0;
    for (let d=-limit;d<=limit;d++) {
        bins.fill(0);
        for (let i=0;i<rows.length;i++) {
            const py = rows[i]-d*positions[i], k = Math.floor(py), dy = py-k;
            bins[k] += (1-dy)*weights[i];
            bins[k+1] += dy*weights[i];
        }
        let energy = 0;
        for (let i=limit;i<depth+limit;i++) energy += bins[i]*bins[i];
        if (energy>max) { max=energy; slope=d/span; best.set(bins); }
    }
    const gaps = [], peaks = new Uint8Array(bins.length);
    let last = -Infinity;
    for (let i=limit;i<depth+limit;i++) {
        const a = best[i-1], b = best[i], c = best[i+1];
        if (b<=a || b<c || b+.5*(a+c)<.32) continue;
        peaks[i] = 1;
        if (i-last>3 && last>=0) gaps.push(i-last);
        last=i;
    }
    if (gaps.length<7) return null;
    const typical = median(gaps);
    const valid = gaps.filter(n => Math.abs(n-typical)<=Math.max(1,typical*.14));
    const total = valid.reduce((a,b) => a+b,0);
    if (total<depth*.55 || valid.length<6) return null;
    // Refine the integer displacement from the actual stroke positions.
    // A half-pixel bias per patch would accumulate across the page.
    let xx = 0, xy = 0;
    for (let i=0;i<rows.length;i++) {
        const x = positions[i], y = rows[i]-slope*span*x, k = Math.round(y);
        const line = peaks[k] ? k : peaks[k-1] ? k-1 : peaks[k+1] ? k+1 : null;
        if (line===null) continue;
        xx += weights[i]*x*x;
        xy += weights[i]*x*(y-line);
    }
    if (xx) slope += Math.max(-1,Math.min(1,xy/xx))/span;
    return { slope, pitch:total/valid.length };
}

const median = a => a.sort((a,b)=>a-b)[a.length>>1];
const clamp = x => Math.max(0,Math.min(1,x));
function at(array,p) {
    const i = clamp(p)*(array.length-1), j = Math.floor(i);
    return array[j]+(i-j)*(array[Math.ceil(i)]-array[j]);
}

function measure(gray,w,h,top,base) {
    const bands = [];
    for (let j=0;j<5;j++) {
        const y = top+(.13+.185*j)*(base-top);
        const dy = (base-top)*.099;
        const cells = Array.from({length:7},(_,i) => ruling(gray,w,
            Math.round(w*(i+.02)/7),Math.round(w*(i+.98)/7),
            Math.round(h*(y-dy)), Math.round(h*(y+dy))));
        const hits = cells.filter(Boolean);
        if (hits.length<5) return null;
        const pitch = median(hits.map(c => c.pitch));
        const strong = cells.map(c => c && Math.abs(1-c.pitch/pitch)<.15 ? c.slope : null);
        if (strong.filter(s => s!==null).length<5) return null;
        // Interpolate across small interruptions such as a signature.
        const slopes = strong.map((s,i) => {
            if (s!==null) return s;
            const a = strong.slice(0,i).reverse().find(x => x!==null);
            const b = strong.slice(i+1).find(x => x!==null);
            return a==null ? b : b==null ? a : (a+b)/2;
        });
        if (slopes.some((s,i) => i>0 && Math.abs(s-slopes[i-1])>.09)) return null;
        bands.push({pitch,slopes,y});
    }
    if (bands.some(({pitch},i) => i>0 && Math.abs(1-pitch/bands[i-1].pitch)>.25)) return null;
    return bands;
}

// A coloured cover can be visible along just part of the left edge.
// Only use a sustained dark-to-paper transition that leaves the frame.
function cover(gray,w,h,top,base) {
    const points = [];
    for (let i=1;i<40;i++) {
        const y = top+(base-top)*i/40, row = Math.round(y*(h-1))*w;
        let level = 0;
        for (let k=0;k<19;k++) level += gray[row+Math.round(w*(.09+.004*k))]/19;
        if (level<94) continue;
        let x=0;
        while (x<w*.09 && gray[row+x]<level*.66) x++;
        if (x<2 || x>=w*.09) continue;
        let light=0;
        for(let k=x;k<x+10;k++) if(gray[row+k]>.78*level) light++;
        if (light>=8) points.push([y,x/w]);
    }
    if (points.length<10) return null;
    const slopes = [];
    for (const [y,x] of points) for (const [v,u] of points) if (v-y>.10) slopes.push((u-x)/(v-y));
    if (!slopes.length) return null;
    const m = median(slopes), b = median(points.map(([y,x]) => x-m*y));
    const fit = y => b+m*y;
    if (Math.abs(m)>.18 || Math.min(fit(top),fit(base))>.01 || Math.max(fit(top),fit(base))>.09 ||
        points.filter(([y,x]) => Math.abs(fit(y)-x)<.008).length<points.length*.85) return null;
    return fit;
}

function offsets({slopes},w,h) {
    const z=[0];
    for (let i=0;i<56;i++) z.push(z[i]+at(slopes,((i+.5)/8-.5)/6)*w/h/56);
    return z.map(n => n-z[28]);
}

// Integrate the measured direction of the rules across each band. Map
// equal line spacings to equal distances, including between the samples.
function grid(bands,top,base,edge,frame,gray,{width:w,height:h,data}) {
    const profiles = bands.map(b => offsets(b,w,h));
    const p0 = bands[0].pitch, p1 = bands.at(-1).pitch;
    // In a perspective projection the apparent line spacing varies as
    // the square of the scale. Avoid extreme corrections on clipped pages.
    const tilt = Math.max(-.32,Math.min(.48,(Math.sqrt(p1/p0)-1)/.74));
    const offset = (x,y) => {
        const pos = (y-bands[0].y)/(bands[1].y-bands[0].y);
        const i = Math.max(0,Math.min(3,Math.floor(pos)));
        const a = at(profiles[i],x), b = at(profiles[i+1],x);
        return a+(b-a)*Math.max(-.5,Math.min(1.5,pos-i));
    };
    // First fit a rectangle to the area shared by the visible rows.
    const [a,b,c,d] = frame.corners;
    let start = top, end = base;
    for (let i=0;i<=24;i++) {
        const x=i/24;
        const upper = a[1]*(1-x)+b[1]*x+(frame.curves?.[0] ? at(frame.curves[0],x) : 0);
        const lower = d[1]*(1-x)+c[1]*x+(frame.curves?.[2] ? at(frame.curves[2],x) : 0);
        start = Math.max(start,upper-offset(x,top));
        end = Math.min(end,lower-offset(x,base));
    }
    const left = y => edge ? edge(y)+.007 : 0;
    if (edge) start += .004;
    const spread = y => 1+(y-start)/(base-start)*tilt;
    let width = Math.min(1-left(start),(1-left(base))/spread(base));

    // Extend it where a pen stroke crosses the common area. Count clusters
    // rather than one-pixel intersections of the printed grid.
    for (let i=Math.max(2,Math.round(start*h));i<Math.floor(base*h)-2;i++) {
        const y = i/h;
        const x0 = y>base-.1 ? 2 : Math.max(2,Math.floor(w*(left(y)+width*spread(y)-.05)));
        for (let x=x0;x<w-2;x++) {
            const p = i*w+x;
            const bright = Math.max(gray[p-2],gray[p+2],gray[p+2*w],gray[p-2*w]);
            if (gray[p]>bright*.85) continue;
            let dark = 0, color = 0;
            for (let dy=-2;dy<=2;dy++) for (let dx=-2;dx<=2;dx++) {
                const q = p+dy*w+dx, j = q*4;
                if (gray[q]<bright*.70) dark++;
                const tint = Math.max(data[j]-data[j+1],data[j+2]-data[j+1],data[j+1]-(data[j]+data[j+2])*.5);
                if (gray[q]<bright*.90 && tint>18) color++;
            }
            if (dark<18 && color<5) continue;
            const v = y-offset(x/w,y);
            end = Math.max(end,Math.min(base+.07,v+.016));
            width = Math.max(width,(x/w+.03-left(v))/spread(v));
        }
    }

    return Array.from({length:33},(_,i) => {
        const v = i/32, fraction = v/(1+tilt*(1-v));
        const y = start+(end-start)*fraction;
        const x0 = left(y), x1 = x0+width*spread(y);
        return Array.from({length:25},(_,j) => {
            const u = j/24;
            const x = x0+(x1-x0)*u + Math.max(0,-x0)*(1-u)**5 - Math.min(.10,Math.max(0,x1-1))*u**5;
            return [x,y+offset(x,y)];
        });
    });
}

export function ruledPage(gray,detail,frame) {
    const {width:w,height:h} = detail;
    if (w<250 || h<490 || w>h || !frame || frame.printed || frame.stacked) return null;
    const [a,b,c,d] = frame.corners;
    if (Math.max(a[0],d[0],1-b[0],1-c[0])>.065) return null;
    const top = (a[1]+b[1])/2, base = (c[1]+d[1])/2;
    if (base-top<.62 || top<.025 || base<.96) return null;
    const bands = measure(gray,w,h,top,base);
    if (!bands) return null;
    const edge = cover(gray,w,h,top,base);
    const mesh = grid(bands,top,base,edge,frame,gray,detail);
    // Keep the original framing if the measurements would fold a cell
    // back onto the previous one or require large areas of blank paper.
    for (const [i,row] of mesh.entries()) {
        for (const [j,[x,y]] of row.entries()) {
            if (x<-.04 || x>1.08 || y<-.04 || y>1.08) return null;
            if (i && y<=mesh[i-1][j][1] || j && x<=row[j-1][0]) return null;
        }
    }
    return mesh;
}
