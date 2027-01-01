import { weights } from './edge-model.js';
import { edgeEvidence } from './edge-evidence.js';
import { components } from './geometry.js';
import { rimCandidates, rimFeatures } from './rim.js';
import { rimWeights } from './rim-model.js';
import { crossesCorners, printOutside } from './still-frame.js';

// Only on an unresolved page. Cluttered surrounds and lines crossing the
// corners are unsafe even when three of the four sides look convincing.
export function recoverRim(image,detail=image) {
    let best=null;
    for (const corners of rimCandidates(image)) {
        const f=rimFeatures(image,corners);
        if (!f || f[0]<.24 || f[1]<.55 || f[6]<.65 || f[7]<.91 || f[9]<.68) continue;
        const logit=f.reduce((sum,n,i)=>sum+n*rimWeights[i+1],rimWeights[0]);
        const score=1/(1+Math.exp(-logit));
        if (score<.72 || score<=(best?.score??0)) continue;
        if (image!==detail) {
            const high=rimFeatures(detail,corners);
            if (!high || high[0]<.24 || high[1]<.52 || high[7]<.84) continue;
        }
        if (crossesCorners(detail,corners) || printOutside(detail,corners)) continue;
        const clearance=Math.min(...corners.flat().map(n=>Math.min(n,1-n)));
        best={corners,clearance,score,support:f[0],neural:true,verified:true,rim:true};
    }
    return best;
}

// Used only when ordinary page fitting fails. A printed rectangle inside
// a page often has a strong line but no persistent change across the line.
export function recoverSheet(image,seed,base) {
    const {width:w,height:h,data}=image;
    let best=null, threshold=3;
    function consider(corners) {
        const f=edgeEvidence(image,corners);
        if (!f || f[0]<.5 || f[1]<.69 || f[3]<.52 || f[7]<.62) return;
        const score=f.reduce((sum,n,i)=>sum+n*weights[i+1],weights[0]);
        if (score<=threshold) return;
        threshold=score;
        const clearance=Math.min(...corners.flat().map(n=>Math.min(n,1-n)));
        best={corners,clearance,verified:true};
    }
    consider(seed);
    consider(base);
    if (best) return best;

    // Collect multiple candidates instead of keeping only the largest
    // bright area. The weakest RGB channel suppresses colourful supports.
    const n=w*h, gray=new Uint8Array(n), hist=new Uint32Array(256);
    const regions=components(w,h,.04), mask=new Uint8Array(n);
    const tryMask=()=>{
        for (const {points,coverage,density} of regions(mask)) {
            if (coverage<.055 || density<.55 || density>1.1) continue;
            consider(points.map(([x,y])=>[(x+.5)/w,(y+.5)/h]));
        }
    };
    for (let i=0;i<n;i++) {
        const p=4*i;
        gray[i]=Math.min(data[p],data[p+1],data[p+2]);
        hist[gray[i]]++;
    }
    let sum=0, low=0, high=0;
    for (let v=0;v<256;v++) {
        sum+=hist[v];
        if (sum<n*.38) low=v;
        if (sum<n*.98) high=v;
    }
    if (high-low>=9) for (const fraction of [.45,.65,.82,.25]) {
        const cut=low+fraction*(high-low);
        for (let i=0;i<n;i++) mask[i]=gray[i]>=cut ? 1 : 0;
        tryMask();
    }
    if (best) return best;

    // On a pale desk the paper can have the same luminance but a different
    // cast. Project colour onto the change from the outer band to the centre.
    const inner=[0,0,0], outer=[0,0,0];
    let m=0, k=0;
    for (let y=0;y<h;y+=4) for (let x=0;x<w;x+=4) {
        const d=Math.max(Math.abs(x/w-.5),Math.abs(y/h-.5));
        if (d>.13 && d<.37) continue;
        const rgb=d<=.13 ? inner : outer;
        if (rgb===inner) m++; else k++;
        const p=4*(y*w+x);
        for (let c=0;c<3;c++) rgb[c]+=data[p+c];
    }
    const change=inner.map((v,c)=>v/m-outer[c]/k);
    const a=change.indexOf(Math.max(...change)), b=change.indexOf(Math.min(...change));
    if (change[a]-change[b]>8) {
        const cut=(inner[a]-inner[b])/m*.5+(outer[a]-outer[b])/k*.5;
        for (let i=0;i<n;i++) mask[i]=data[i*4+a]-data[i*4+b]>cut ? 1 : 0;
        tryMask();
    }
    return best;
}
