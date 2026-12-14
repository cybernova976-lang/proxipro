import {brightness, pixels} from './scan.js';
import {prepare} from './typography.js';
import {paint} from './output.js';

const clamp = (n,low,high) => Math.min(high,Math.max(low,n));

// Only aggregate measurements survive the comparison. The replacement is
// always rendered from the current text, never from a crop of the old text.
export function printMetrics({w,h,light}, threshold) {
    const ink = new Uint32Array(256);
    let count = 0, edges = 0, contrast = 0;
    for (let y=0; y<h; y++) for (let x=0; x<w; x++) {
        const i = y*w+x, value = light(i);
        const inside = value < threshold;
        if (inside) {
            ink[Math.round(value)]++;
            count++;
        }
        if (x && inside !== (light(i-1) < threshold)) {
            edges++;
            contrast += Math.abs(value-light(i-1));
        }
        if (y && inside !== (light(i-w) < threshold)) {
            edges++;
            contrast += Math.abs(value-light(i-w));
        }
    }
    if (count < 70 || edges < 60 || count > w*h*.6) return null;
    let rank = count*.25;
    const tone = ink.findIndex(n => (rank -= n) <= 0);
    return {tone,count,edges,contrast:contrast/edges};
}

// Check the estimated face against a trial print of the OCR reading at
// export resolution. Different fonts can have similar outlines but print
// at different weights. Limit adjustments when OCR or spacing is uncertain.
export function tunePrint(original, trial, em, spread) {
    if (!original || !trial || em < 15) return null;
    const area = original.count/trial.count, outline = original.edges/trial.edges;
    if (area < .7 || area > 1.4 || outline < .75 || outline > 1.3) return null;
    const tone = clamp(original.tone-trial.tone,-22,22);
    // Expanding a stroke on both sides increases its area by approximately
    // half the added width times its perimeter. Darkening also widens it.
    const delta = 2*(original.count-trial.count)/trial.edges + tone*.009;
    const weight = clamp(spread + clamp(100*delta/em,-1,1),0,1.8);
    const softness = clamp((trial.contrast/original.contrast)*(1-tone/200),.88,1.15);
    return {tone,weight,softness};
}

export function calibratePrint(page, box, text, match, profile, paper) {
    if (!profile || box.w*profile.sx*box.h*profile.sy > 250000 || box.w < 18) return null;
    const threshold = (brightness(paper)+brightness(profile.sampledColor))/2;
    const source = pixels(page,box);
    const original = printMetrics(source,threshold);
    if (!original) return null;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d',{willReadFrequently:true});
    const edit = {...box,...match,text,profile,paper,cover:true,texture:100,color:profile.sampledColor};
    const layout = prepare(edit,ctx);
    paint(canvas,{...edit,layout:{...layout,frame:box}});
    const {width:w,height:h} = canvas;
    if (w !== source.w || h !== source.h) return null;
    const {data} = ctx.getImageData(0,0,w,h);
    const trial = printMetrics({w,h,light:i=>(3*data[4*i]+6*data[4*i+1]+data[4*i+2])/10},threshold);
    return tunePrint(original,trial,match.size*profile.sx,match.anchor.spread);
}
