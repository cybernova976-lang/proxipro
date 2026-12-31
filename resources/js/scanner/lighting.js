// Estimate the paper behind the print in narrow strips, in either orientation.
// Runs after perspective correction so a binding is close to horizontal or vertical.
const clamp = v => Math.max(0, Math.min(1, v));
const blocks = 16;

function strip(image, vertical, line) {
    const { width, height, data } = image;
    const stride = vertical ? width : 1, length = vertical ? height : width;
    const start = vertical ? line : line * width;
    const levels = new Uint8Array(blocks), samples = new Uint8Array(16);
    for (let b = 0; b < blocks; b++) {
        for (let j = 0; j < samples.length; j++) {
            const offset = Math.floor((b + (j + .5)/samples.length) * length / blocks);
            const p = 4 * (start + stride * offset);
            samples[j] = data[p+3] ? (data[p]+2*data[p+1]+data[p+2]) >> 2 : 0;
        }
        levels[b] = samples.sort()[10];
    }
    return levels;
}

// Require a change across the width of the document and a shadow on a
// substantial band. A single printed rule is not a fold.
function binding(image, vertical, hint) {
    const size = vertical ? image.width : image.height;
    if (size < 100) return null;
    const unit = Math.max(1, Math.round(size / 360));
    const radius = Math.round(size * .11 / unit);
    const mid = Math.floor(size / 2);
    const profiles = Array.from({length:4*radius+1}, (_,i) =>
        strip(image, vertical, mid + (i-2*radius)*unit));
    let best = null, rank = 0;
    for (let i = radius; i <= 3*radius; i++) {
        const d = Math.max(3, Math.round(radius*.2));
        const left = profiles[i-d], right = profiles[i+d], center = profiles[i];
        const from = profiles[i-radius], to = profiles[i+radius];
        let falling = 0, rising = 0, valley = 0;
        for (let j = 0; j < blocks; j++) {
            const a = left[j], b = right[j], c = center[j];
            if (Math.min(a,b,c) < 82) continue;
            const step = profiles[i+1][j] - profiles[i-1][j];
            // Without an inward bend on both edges, require a gradual change
            // as well. A flat coloured header can have two very sharp edges.
            if (b-a > 16 && step > 9 && (hint || Math.abs(profiles[i-2*d][j]-a)>5)) rising++;
            if (a-b > 16 && step < -9 && (hint || Math.abs(profiles[i+2*d][j]-b)>5)) falling++;
            const shoulder = Math.min(from[j],to[j]);
            if (shoulder-c > 25 && shoulder-Math.max(a,b) > 8 && Math.min(a,b)-c > 6 && Math.abs(a-b) < 30) valley++;
        }
        const score = Math.max(rising,falling,valley) - Math.abs(i-2*radius)/radius;
        if (score < (hint ? 6 : 10) || score <= rank) continue;
        rank = score;
        best = { vertical, line:mid+(i-2*radius)*unit, rank };
    }
    return best;
}

export function foldLight(image, curves) {
    const [top,right,bottom,left] = curves || [];
    const opposed = (a,b) => a && b && Math.min(Math.max(...a),-Math.min(...b)) > .024;
    const horizontal = binding(image,false,opposed(left,right));
    const vertical = binding(image,true,opposed(top,bottom));
    const fold = !vertical || horizontal?.rank >= vertical.rank ? horizontal : vertical;
    if (!fold) return null;
    const size = fold.vertical ? image.width : image.height;
    const radius = Math.ceil(size*.085);
    const start = fold.line-radius, end = fold.line+radius;
    const white = new Float32Array(size), weight = new Float32Array(size);
    const local = new Float32Array(size*blocks);
    for (let k=start; k<=end; k++) {
        // Keep both sides of an abrupt change separate, even close to the hinge.
        const values = strip(image,fold.vertical,k);
        local.set(values,k*blocks);
        white[k] = values.sort()[11];
        const fade = clamp((1-Math.abs(k-fold.line)/radius)*2);
        weight[k] = fade*fade*(3-2*fade);
    }
    // The thin shadow can slope across a spread. Follow it in short sections
    // instead of applying the same gain to an entire row.
    const length = fold.vertical ? image.height : image.width;
    function paper(x,y) {
        const k = fold.vertical ? x : y;
        if (!weight[k]) return 0;
        const t = Math.max(0,Math.min(blocks-1,(fold.vertical ? y : x)*blocks/length-.5));
        const a = local[k*blocks+Math.floor(t)], b = local[k*blocks+Math.ceil(t)];
        const near = a + (b-a)*(t%1);
        const influence = clamp(1.4-Math.abs(k-fold.line)/(size*.018));
        return white[k] - influence*Math.min(white[k]*.14,Math.max(0,white[k]-near));
    }
    return { vertical:fold.vertical, paper, weight };
}

// Look for a local patch of blown highlights on otherwise dimmer paper.
// Ignore a white sheet lit evenly, and reflections outside the selected page.
export function hasGlare(image,corners) {
    return !!glareSpot(image,corners);
}

export function glareSpot(image,corners) {
    return reflection(image,corners)?.spot ?? null;
}

// Keep the affected area as well as the location. A laminated card can
// have a small persistent highlight even when the rest is in focus.
export function reflection({data,width,height}, corners, card=false) {
    const n = 20, grid = new Uint8Array(n*n);
    const [[ax,ay],[bx,by],[cx,cy],[dx,dy]] = corners;
    for (let y=0; y<n; y++) {
        for (let x=0; x<n; x++) {
            let value = 0;
            for (let j=0; j<16; j++) {
                const u = (x+(j%4+.5)/4)/n, v = (y+(Math.floor(j/4)+.5)/4)/n;
                const col = ((ax*(1-u)+bx*u)*(1-v)+(dx*(1-u)+cx*u)*v)*(width-1);
                const row = ((ay*(1-u)+by*u)*(1-v)+(dy*(1-u)+cy*u)*v)*(height-1);
                const p = 4*(Math.round(row)*width + Math.round(col));
                if (data[p+3]) value += Math.min(data[p],data[p+1],data[p+2]);
            }
            grid[y*n+x] = value/16;
        }
    }
    const levels=grid.slice().sort();
    // A broad reflection can cover more than a quarter of a dark card.
    // Keep rejecting uniformly bright stock and white document backgrounds.
    if (levels[card ? 220 : 300] > 232) return null;
    // Warm indoor light can clip one channel before the other two.
    const peak=card && levels[300]<221 ? 240 : 249;
    let best=0, spot=null, area=0;
    for (let y=1; y<n-1; y++) {
        for (let x=1; x<n-1; x++) {
            const i = y*n+x;
            if (grid[i]<peak) continue;
            const count = [i-1,i+1,i-n,i+n].filter(k => grid[k] > peak-7).length;
            if (count>=2) area++;
            if (count<2 || count<=best) continue;
            best=count;
            const row = y<7 ? 'en haut' : y>12 ? 'en bas' : '';
            const col = x<7 ? 'à gauche' : x>12 ? 'à droite' : '';
            spot=[row,col].filter(Boolean).join(' ') || 'au centre';
        }
    }
    return spot ? {spot, fraction:area/(n*n)} : null;
}
