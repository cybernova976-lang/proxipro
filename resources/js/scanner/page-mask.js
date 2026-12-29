import { components, usable } from './geometry.js';

// Flattener region-context-unet-2.0. RGB planes in [0,1], no padding.
export const width = 144, height = 192;
const size = width*height;

export function modelInput({data,width:w,height:h}) {
    const tensor = new Float32Array(3*size);
    for (let y=0;y<height;y++) {
        const y0 = Math.floor(y*h/height), y1 = Math.max(y0+1,Math.floor((y+1)*h/height));
        for (let x=0;x<width;x++) {
            const x0 = Math.floor(x*w/width), x1 = Math.max(x0+1,Math.floor((x+1)*w/width));
            let r=0, g=0, b=0;
            for (let row=y0;row<y1;row++) for (let col=x0;col<x1;col++) {
                const p = 4*(row*w+col);
                r+=data[p]; g+=data[p+1]; b+=data[p+2];
            }
            const i = y*width+x, scale = 1/(255*(x1-x0)*(y1-y0));
            tensor[i]=r*scale;
            tensor[i+size]=g*scale;
            tensor[i+2*size]=b*scale;
        }
    }
    return tensor;
}

// A split spread, a full screen of paper and a fuzzy blob are not a
// four-sided page. Return a seed only. Pixel edges still have to agree.
export function pageSeed(probability) {
    if (probability.length!==size) return null;
    const mask = new Uint8Array(size);
    let count=0, confidence=0;
    for (let i=0;i<size;i++) {
        const p = probability[i];
        if (!Number.isFinite(p) || p<0 || p>1) return null;
        if (p>=.5) { mask[i]=1; count++; confidence+=p; }
    }
    if (count<size*.14 || count>size*.96 || confidence<count*.84) return null;
    for (const region of components(width,height)(mask)) {
        if (region.size<count*.84 || region.density<.8 || region.density>1.16) continue;
        const points = region.points.map(([x,y])=>[(x+.5)/width,(y+.5)/height]);
        if (usable(points)) return points;
    }
    return null;
}
