import {pixels} from './scan.js';

function percentile(histogram, count, fraction) {
    let n = Math.max(1, Math.ceil(count * fraction));
    for (let i = 0; i < histogram.length; i++) {
        n -= histogram[i];
        if (n <= 0) return i;
    }
    return 0;
}

// Measure the slope across the strongest letter edges, independently on
// each axis. A broad edge has a smaller step at mid-contrast. Keep only
// numerical statistics, never a bitmap or the positions of original ink.
export function scanProfile({w,h,sx,sy,light}, reversed, noisy=false) {
    const tones = new Uint32Array(256);
    const step = Math.max(1, Math.ceil(w*h / 180000));
    let samples = 0;
    for (let i = 0; i < w*h; i += step) {
        tones[Math.round(light(i))]++;
        samples++;
    }
    reversed ??= percentile(tones, samples, .55) < 115;
    const quantile = p => percentile(tones, samples, reversed ? 1-p : p);
    const paper = quantile(.73), ink = quantile(.015);
    const contrast = Math.abs(paper - ink);
    if (contrast < 65) return null;
    const middle = (ink + paper) / 2;
    // On wide strokes the darkest specks are much darker than a typical
    // part of the letter. Use the lower quartile inside the ink, after
    // excluding the paper. Keep fine print and light lettering separate.
    const coverage = tones.slice(0,Math.round(middle)).reduce((total,n) => total+n,0) / samples;
    const inkShift = !reversed && coverage > .16 ? Math.min(22,quantile(coverage*.27)-ink) : 0;
    const horizontal = new Uint32Array(256), vertical = new Uint32Array(256);
    let nx = 0, ny = 0;
    for (let i = 0; i < w*h-w-1; i += step) {
        if (i%w === w-1) continue;
        const center = light(i), right = light(i+1), below = light(i+w);
        if ((center < middle) !== (right < middle)) {
            horizontal[Math.round(Math.abs(center-right))]++;
            nx++;
        }
        if ((center < middle) !== (below < middle)) {
            vertical[Math.round(Math.abs(center-below))]++;
            ny++;
        }
    }
    if (Math.min(nx,ny) < 20) return null;
    // The peak derivative of a Gaussian step is 1/(sqrt(2*pi)*sigma).
    // Remove the edge smoothing already supplied by canvas rasterisation.
    function softness(histogram, count, scale) {
        // On repeated copies, isolated toner dots contribute much steeper
        // edges than the letters. Prefer the median edge on noisy paper.
        const slope = percentile(histogram, count, noisy ? .5 : .85) / contrast;
        const sigma = .395 / Math.max(.15, slope);
        const softness = Math.sqrt(Math.max(0, sigma*sigma - .18)) / scale;
        return noisy ? Math.max(.2,Math.min(.33,softness)) : Math.min(.44,softness);
    }
    // Variations along a row and along a column need not be identical.
    // Estimate both from the dispersion of the strong edges, in luminance.
    function scatter(histogram, count) {
        return Math.min(25, .75*(percentile(histogram,count,.95)-percentile(histogram,count,.5)));
    }
    return {
        x:softness(horizontal,nx,sx), y:softness(vertical,ny,sy),
        across:scatter(horizontal,nx), along:scatter(vertical,ny),
        paperNoise:Math.min(reversed ? 20 : 5, Math.abs(quantile(.93)-quantile(.62)) / 1.4),
        inkShift, inkNoise:Math.min(11, Math.max(Math.abs(ink-quantile(.003))*.6, inkShift*.7)),
    };
}

// Estimate the illumination across a photographed line from paper tones
// in equal-width strips. Save only the RGB coefficients. Reject busy artwork
// and abrupt colour changes instead of stretching them over the text.
export function paperGradient({data,light,w,h}, reversed) {
    if (w < 80 || w < h*2 || w*h > 1000000) return null;
    const bins = 8, samples = [];
    for (let b=0; b<bins; b++) {
        const from = Math.floor(b*w/bins), end = Math.floor((b+1)*w/bins);
        const hist = new Uint32Array(256);
        for (let y=0; y<h; y++) for (let x=from; x<end; x++) hist[Math.round(light(y*w+x))]++;
        const tone = percentile(hist,(end-from)*h,reversed ? .18 : .82);
        const sum = [0,0,0];
        let count = 0;
        for (let y=0; y<h; y++) for (let x=from; x<end; x++) {
            const i = y*w+x;
            if (Math.abs(light(i)-tone)>4) continue;
            for (let c=0; c<3; c++) sum[c] += data[4*i+c];
            count++;
        }
        if (count < (end-from)*h*.07) return null;
        samples.push(sum.map(value=>value/count));
    }
    // Fit a quadratic in centred coordinates. A window reflection in the
    // middle of the sheet can make both ends darker than the centre.
    const start = [], delta = [], curve = [];
    const variance = (1-1/(bins*bins))/12;
    for (let c=0; c<3; c++) {
        let mean=0, xy=0, qy=0, qq=0;
        for (const [i,rgb] of samples.entries()) {
            const x = (i+.5)/bins-.5, q=x*x-variance;
            mean += rgb[c]/bins;
            xy += rgb[c]*x;
            qy += rgb[c]*q;
            qq += q*q;
        }
        const slope = xy/(bins*variance), bend = qy/qq;
        if (Math.abs(slope)>62 || Math.abs(bend)>80 || samples.some((rgb,i)=>{
            const x = (i+.5)/bins-.5;
            return Math.abs(rgb[c]-mean-slope*x-bend*(x*x-variance))>6;
        })) return null;
        start.push(mean-slope/2+bend*(.25-variance));
        delta.push(slope);
        curve.push(bend);
    }
    return delta.some((v,c)=>Math.abs(v)>=3 || Math.abs(curve[c])>=10) ? {start,delta,curve} : null;
}

// For a short entry or a blank field, prefer the nearby printed caption.
export function localProfile(page, box, kind, reversed) {
    if (kind === 'print' && (box.w > 16 || reversed) && box.h < 85) {
        const source = pixels(page,box);
        const profile = scanProfile(source,reversed,page.noisy);
        if (profile && page.photo) {
            profile.gradient = paperGradient(source,reversed);
            if (profile.gradient) profile.paperNoise = Math.min(profile.paperNoise,2);
        }
        if (profile) return profile;
    }
    const rows = page.regions.filter(r => r.kind === 'print' && !!r.embedded === !!reversed && r.w >= 35 && r.h > 6 && r.h < 30);
    const distance = r => Math.abs(r.y-box.y)*3 + Math.min(Math.abs(r.x-box.x), Math.abs(r.x+r.w-box.x));
    rows.sort((a,b) => distance(a)-distance(b));
    for (const row of rows.slice(0,3)) {
        const profile = scanProfile(pixels(page, row),reversed);
        if (profile) return profile;
    }
    return {x:.17, y:.17, paperNoise:0, inkNoise:0};
}

// Separable filtering on the alpha mask only. Transparent pixels remain
// transparent outside the line. Never filter the document or a saved edit.
function smooth(source, width, height, sigma, vertical) {
    if (sigma < .25) return source;
    const radius = Math.ceil(3 * sigma);
    const weights = new Float32Array(radius+1);
    let sum = 0;
    for (let n = 0; n <= radius; n++) {
        weights[n] = Math.exp(-.5 * (n/sigma)**2);
        sum += weights[n] * (n ? 2 : 1);
    }
    const stride = vertical ? width : 1, length = vertical ? height : width;
    const result = new Float32Array(source.length);
    for (let i = 0; i < source.length; i++) {
        const pos = vertical ? Math.floor(i / width) : i % width;
        let value = source[i];
        for (let n = 1; n <= radius; n++) {
            if (n <= pos) value += source[i-stride*n] * weights[n];
            if (pos+n < length) value += source[i+stride*n] * weights[n];
        }
        result[i] = value / sum;
    }
    return result;
}

const channels = color => color.slice(1).match(/../g).map(s => parseInt(s,16));

// The same scan coordinates always produce the same grain, even after undo,
// reselection, zooming and re-export. No part of the old text is sampled.
function grain(x, y) {
    let seed = Math.imul(x,0x1f1f1f1f) ^ Math.imul(y,0x35de1713);
    seed = Math.imul(seed ^ (seed >>> 16),0x45d9f3b);
    seed = Math.imul(seed ^ (seed >>> 16),0x45d9f3b);
    return (seed >>> 0) / 2147483648 - 1;
}

export function textureMask(image, edit, sx, sy, left, top) {
    const {width,height,data} = image;
    const {profile,texture} = edit;
    const amount = texture/100;
    const mask = new Float32Array(width * height);
    for (let i = 0; i < mask.length; i++) mask[i] = data[4*i+3];
    const calibration = edit.anchor?.calibration;
    const blur = (axis, scale) => Math.min(5, scale * (axis * amount * (calibration?.softness ?? 1) + Math.max(0,amount-1)*.12));
    const x = smooth(mask,width,height,blur(profile.x,sx),false);
    const alpha = smooth(x,width,height,blur(profile.y,sy),true);
    const [red,green,blue] = channels(edit.color);
    // Thin strokes lighten when the mask is softened. Compensate only for
    // sampled ink and leave explicit colour choices under user control.
    const tone = edit.color === profile.sampledColor ? Math.sign(green - channels(edit.paper)[1]) : 0;
    const strength = Math.min(amount,1.4);
    const variation = profile.inkNoise * strength;
    const bias = tone < 0 && (profile.inkShift || calibration)
        ? ((profile.inkShift || -profile.inkNoise) + (calibration?.tone ?? 0)) * Math.min(strength,1)
        : tone * variation;
    const across = (profile.across || 0)*strength, along = (profile.along || 0)*strength;
    for (let i = 0; i < alpha.length; i++) {
        const value = alpha[i];
        if (value < .5) {
            data[i*4+3] = 0;
            continue;
        }
        const px = left + i%width, py = top + Math.floor(i/width);
        const noise = (1.45*grain(px,py) + .85*grain(px>>1,py>>1)) * variation + bias;
        data[i*4] = red + noise;
        data[i*4+1] = green + noise;
        data[i*4+2] = blue + noise;
        const edge = 4*(value/255)*(1-value/255);
        const irregularity = across*grain(px+43,py>>2) + along*grain(px>>2,py+23);
        data[i*4+3] = value + edge * irregularity;
    }
}

export function paperTexture(ctx, box, left, top, width, height) {
    const gradient = box.paper === box.profile?.sampledPaper && box.profile?.gradient;
    if ((!box.profile?.paperNoise && !gradient) || !box.texture || width*height > 1000000) return;
    const tile = document.createElement('canvas');
    tile.width = width;
    tile.height = height;
    const layer = tile.getContext('2d');
    const image = layer.createImageData(width,height);
    const [red,green,blue] = gradient ? gradient.start : channels(box.paper);
    const [dr,dg,db] = gradient ? gradient.delta : [0,0,0];
    const [cr,cg,cb] = gradient ? gradient.curve : [0,0,0];
    const amplitude = box.profile.paperNoise * box.texture/100;
    for (let i = 0; i < width*height; i++) {
        const x = left+i%width, y = top+Math.floor(i/width);
        const noise = amplitude * (box.reversed
            ? .55*(grain(x,y)+grain(x+1,y)) + 1.1*grain(x>>2,y)
            : grain(x,y) + 1.3*grain(x>>2,y>>2));
        const t = (x-left+.5)/width, q = t*(t-1);
        image.data[i*4] = red + dr*t + cr*q + noise;
        image.data[i*4+1] = green + dg*t + cg*q + noise;
        image.data[i*4+2] = blue + db*t + cb*q + noise;
        image.data[i*4+3] = 255;
    }
    layer.putImageData(image,0,0);
    ctx.drawImage(tile,left,top);
    tile.width = tile.height = 0;
}
