// Measure residual tilt and bow after perspective correction. The page is
// sampled at a fixed scale, once, so preview and export use the same model.
const rows = 960, bandHeight = 128, step = 96;
const maxRise = 34, maxBow = 12;

function fit(ink, pos, arc) {
    // Skip sparse marks and dense photographs.
    if (ink.length<800 || ink.length>9800) return null;
    const bins = new Float32Array(bandHeight+48);
    function project(rise, bow) {
        bins.fill(0);
        for (let i=0;i<ink.length;i++) {
            const row = ink[i]-rise*pos[i]-bow*arc[i], n = Math.floor(row);
            bins[n] += 1-(row-n);
            bins[n+1] += row-n;
        }
        // Aligned strokes project into narrow peaks. A single prominent
        // rule should not outweigh the rest of the paragraph.
        let energy = 0, last = -8, lines = 0;
        for (let i=1;i<bins.length-1;i++) {
            const v = bins[i];
            energy += v*(v+bins[i-1])-2*Math.max(0,v-180)**2;
            if (v>26 && v>=bins[i-1] && v>bins[i+1] && i-last>7) {
                lines++;
                last=i;
            }
        }
        return {energy,lines,rise,bow};
    }
    const flat = project(0,0);
    let best = flat;
    function consider(rise,bow) {
        const trial = project(rise,bow);
        if (trial.energy>best.energy) best = trial;
    }
    // Alternate axes instead of testing every combination on a phone.
    for (let r=-maxRise;r<=maxRise;r++) consider(r,0);
    const linear = best;
    for (let b=-maxBow;b<=maxBow;b++) consider(linear.rise,b);
    const {rise,bow} = best;
    for (let r=rise-2;r<=rise+2;r+=.5) consider(r,bow);
    for (let b=bow-2;b<=bow+2;b+=.5) consider(best.rise,b);
    if (best.lines<4 || Math.abs(best.rise)>=maxRise || Math.abs(best.bow)>=maxBow) return null;
    // Noise can make peaks too. Require a stronger concentration of ink
    // than a uniform field with the same number of samples.
    if (best.energy < 1.65*2*ink.length**2/bandHeight) return null;
    return {rise:best.rise, bow:best.bow, gain:best.energy/flat.energy, curve:best.energy/linear.energy};
}

export function textLines({data,width,height}, [a,b,c,d,e,f,g,k]) {
    if (Math.min(width,height)<320) return null;
    const dy = 4*width*Math.max(1,Math.round(height/640));
    const dx = 4*Math.max(1,Math.round(width/640));
    const bands = [];
    // Overlap adjacent measurements by a quarter of a band. The text
    // inside one paragraph may arch while its title stays straight.
    for (let center=2*step;center<=rows-2*step;center+=step) {
        const pos = [], arc = [], ink = [];
        for (let i=0;i<320;i++) {
            // Stagger the sampling rows to avoid favouring a zero slope.
            const u = .08+i*.84/319, phase = i*.618034%1;
            for (let j=0;j<bandHeight;j++) {
                const v = (center-bandHeight/2+j+phase)/rows, scale = 1/(1+g*u+k*v);
                const x = Math.round((a*u+b*v+c)*scale), y = Math.round((d*u+e*v+f)*scale);
                const p = 4*(y*width+x)+1;
                if (x<dx/4 || x>=width-dx/4 || p<dy || p+dy>=data.length) continue;
                if (Math.max(data[p-dx],data[p+dx],data[p-dy],data[p+dy])-data[p]<34) continue;
                ink.push(j+24+phase);
                pos.push(u-.5);
                arc.push(4*(u-.5)**2-.25);
            }
        }
        const model = fit(ink,pos,arc);
        if (model) bands.push({...model,v:center/rows});
    }
    // Require agreement locally. A single arched heading is not enough to
    // bend the rest of the document, and two bends may have opposite signs.
    const lines = [];
    for (const b of bands) {
        const nearby = bands.filter(other=>other!==b && Math.abs(other.v-b.v)<.21
            && Math.abs(other.rise-b.rise)<=5 && Math.abs(other.bow-b.bow)<=6);
        if (!nearby.length) continue;
        const confirmed = (key,measure,threshold) => b[measure]>threshold && Math.abs(b[key])>=1.5
            && nearby.some(other=>other[measure]>threshold && other[key]*b[key]>0 && Math.abs(other[key])>=1.5);
        lines.push({
            v:b.v, rise:confirmed('rise','gain',1.045) ? b.rise/rows : 0,
            bow:confirmed('bow','curve',1.012) ? b.bow/rows : 0,
        });
    }
    return lines.length>=2 ? lines : null;
}
