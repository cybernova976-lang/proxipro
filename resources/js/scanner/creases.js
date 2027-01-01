import { offsets, bias, neurons } from './crease-model.js';

// Estimate the shadow in grey levels, independently across and down the page.
// The model sees only the surrounding paper tones, never text or coordinates.
function predict(tones, i, stride, before, after, profile) {
    const centre = tones[i];
    let low = centre, high = centre;
    for (let j=0;j<offsets.length;j++) {
        const d = Math.max(-before,Math.min(after,offsets[j]));
        const sample = tones[i+d*stride];
        const tone = sample===255 ? centre : sample;
        profile[j] = tone;
        low = Math.min(low,tone);
        high = Math.max(high,tone);
    }
    // A flat panel ending at a hard edge has no intermediate paper tones.
    if (high-low<9) return 0;
    let ramp = false;
    for (let j=0;j<profile.length;j++) {
        if (profile[j]>low+3 && profile[j]<high-3) ramp=true;
    }
    if (!ramp) return 0;
    // The light can come from either side. Match the ordering and scale
    // used for training, keeping the input and activation in grey levels.
    for (let j=1;j<profile.length;j+=2) {
        const a=profile[j], b=profile[j+1];
        profile[j]=Math.min(a,b);
        profile[j+1]=Math.max(a,b);
    }
    let lift = 100*bias;
    for (const row of neurons) {
        let z = 100*row[0];
        for (let j=0;j<profile.length;j++) z+=row[j+1]*profile[j];
        if (z>0) lift+=z*row[profile.length+1];
    }
    return Math.max(0,Math.min(centre,lift));
}

// Mask ink before measuring the brightness of a patch. Keep the full
// resolution grey plane for stroke protection when applying the correction.
function samplePaper({data,width:w,height:h}, step, tones, gray) {
    const samples = new Uint8Array(step*step);
    let cell=0;
    for (let y=0;y<h;y+=step) {
        for (let x=0;x<w;x+=step) {
            const bottom = Math.min(h,y+step), right = Math.min(w,x+step);
            let sum=0, count=0, dark=255, pale=0;
            for (let a=y;a<bottom;a++) {
                for (let b=x;b<right;b++) {
                    const i=a*w+b, p=i*4;
                    const r=data[p], g=data[p+1], blue=data[p+2];
                    const value=(r+2*g+blue)>>2;
                    gray[i]=value;
                    if (value<120 || Math.max(r,g,blue)-Math.min(r,g,blue)>30) continue;
                    dark=Math.min(dark,value);
                    pale=Math.max(pale,value);
                    samples[count++]=255-value;
                    sum+=255-value;
                }
            }
            // Averaging a hard boundary between white paper and a printed
            // block invents a gradient that looks like a fold at HD sizes.
            if (count*2<(bottom-y)*(right-x)) {
                tones[cell++]=255;
                continue;
            }
            const mean=Math.round(sum/count);
            let tone=mean;
            if (pale-dark>7) {
                // Pick the actual sample nearest the mean on textured paper.
                tone=255-pale;
                for (let k=0;k<count;k++) {
                    const d=samples[k];
                    if (Math.abs(d-mean)<Math.abs(tone-mean)) tone=d;
                }
            }
            tones[cell++]=tone;
        }
    }
}

// A broad crumple can look nearly flat at the normal sampling distance.
// Reuse the regressor at a wider scale only when paper gets lighter on
// both sides, through intermediate tones. A ruled line or a flat panel
// ending at a hard boundary must never qualify by itself.
function broadShadow(tones,i,d,before,after,profile) {
    if (before<32 || after<32) return 0;
    const centre=tones[i];
    let depth=centre, slope=false;
    // Wide, softly lit folds can extend past the first shoulder. Estimate
    // their base from both sides only if the transition is gradual. Avoid
    // evaluating another network on a flat fill or a hard printed edge.
    if (before>=64 && after>=64 && centre>=16) {
        const left=tones[i-64*d],right=tones[i+64*d];
        const base=Math.max(left,right);
        if (base<centre-10 && Math.abs(left-right)<18) {
            let rising=0,falling=0,previous=left;
            for (let u=-56;u<=64;u+=8) {
                const next=tones[i+u*d],delta=next-previous;
                if (next===255 || Math.abs(delta)>(centre-base)*.54+4) {rising=0;break;}
                if (delta>2) rising++;
                if (delta< -2) falling++;
                previous=next;
            }
            if (rising>=3 && falling>=3) return .82*(centre-base);
        }
    }
    for (const sign of [-1,1]) {
        const near=tones[i+sign*d*8], mid=tones[i+sign*d*16], far=tones[i+sign*d*32];
        if (near===255 || mid===255 || far>centre-10) return 0;
        if (near<=centre-2 && mid<=near-2 && far<=mid-2) slope=true;
        depth=Math.min(depth,centre-far);
    }
    if (!slope) return 0;
    return Math.min(depth,predict(tones,i,d*4,Math.floor(before/4),Math.floor(after/4),profile));
}

function shadowField(tones,cols,rows) {
    const profile = new Uint8Array(offsets.length);
    const shadows = new Uint8Array(tones.length);
    for (let y=0;y<rows;y++) {
        for (let x=0;x<cols;x++) {
            const i = y*cols+x;
            if (tones[i]<6 || tones[i]===255) continue;
            shadows[i] = Math.max(predict(tones,i,1,x,cols-x-1,profile),
                predict(tones,i,cols,y,rows-y-1,profile));
            if (tones[i]>=12 && shadows[i]<tones[i]*.85) {
                shadows[i]=Math.max(shadows[i],
                    broadShadow(tones,i,1,x,cols-x-1,profile),
                    broadShadow(tones,i,cols,y,rows-y-1,profile));
            }
        }
    }
    // Require spatial support. An isolated speck or a one-cell line must
    // neither activate the option nor cause whitening of the adjacent paper.
    const field = new Uint8Array(tones.length);
    let count=0;
    for (let y=1;y<rows-1;y++) {
        for (let x=1;x<cols-1;x++) {
            const i=y*cols+x;
            let peak=0, sum=0;
            for (let j=i-cols;j<=i+cols;j+=cols) {
                for (let k=j-1;k<=j+1;k++) {
                    peak=Math.max(peak,shadows[k]);
                    sum+=shadows[k];
                }
            }
            if (sum<peak*3.2 || peak<8) continue;
            field[i]=Math.min(135,peak*.7+sum/11);
            if (sum>112) count++;
        }
    }
    return count<Math.max(14,tones.length*.00008) ? null : field;
}

// A tight crease can have a bright lip on one side and a long, fading
// shadow on the other. Require both in a region supported by the model.
// A pencil stroke against uniform paper has no such shoulder.
function shoulder(gray,i,d) {
    const sign=gray[i+d]>gray[i-d] ? -d : d;
    const lip=gray[i-sign], near=gray[i+sign], far=gray[i+3*sign];
    if (lip<238 || near<146 || near>226 || far<near+5 || near<gray[i]-9) return 0;
    const middle=gray[i+2*sign];
    if (middle<near-8 || middle>far+8 || middle>=lip-3) return 0;
    // Cap the lift at the first shadow sample. A pencil stroke sitting
    // on that slope must retain its contrast against the surrounding paper.
    const inner=gray[i+sign/2];
    if (inner>near+6 || inner<gray[i]-9) return 0;
    return (lip-inner)*Math.min(1,(far-near)/12,(lip-230)/12);
}

// Complete the flanks of a broad model-detected fold. A fixed radius
// leaves two dark bands on a wide valley. Trace each flank until it
// becomes flat, stopping at ink, a hard panel edge or another valley.
function flanks(tones,field,start,stride,length) {
    for (let x=10;x<length-10;x++) {
        const i=start+x*stride, peak=tones[i];
        if (peak===255 || peak<22 || field[i]<9 ||
            peak<tones[i-4*stride] || peak<=tones[i+4*stride]) continue;
        let left=0,right=0;
        for (const sign of [-1,1]) {
            const step=sign*stride, reach=Math.min(108,sign===1 ? length-1-x : x);
            let best=peak, at=0, drops=0, prev=peak;
            for (let k=1;k<=reach;k++) {
                const v=tones[i+k*step];
                if (v>best+4 || prev-v>Math.max(7,peak*.18) || k-at>12) break;
                if (v<best) {
                    if (best-v<=6) drops++;
                    best=v;
                    at=k;
                }
                prev=v;
            }
            if (drops<8 || at<10 || peak-best<16) break;
            if (sign<0) left=at;
            else right=at;
        }
        if (!left || !right) continue;
        const a=tones[i-left*stride],b=tones[i+right*stride];
        if (Math.abs(a-b)>11 || Math.min(left,right)*3<Math.max(left,right)) continue;
        for (let j=-left;j<=right;j++) {
            const k=i+j*stride;
            const base=a+(b-a)*(j+left)/(left+right);
            const lift=(tones[k]-base)*.84;
            if (lift>field[k]) field[k]=lift;
        }
        x+=right-1;
    }
}

export function liftCreases(image, enabled, form=false) {
    const {data,width:w,height:h}=image;
    // Limit inference to a small grid even for multi-megapixel exports.
    const step = Math.max(1,Math.ceil(Math.min(w,h)/720),Math.ceil(Math.sqrt(w*h/900000)));
    const cols = Math.ceil(w/step), rows = Math.ceil(h/step);
    const tones = new Uint8Array(cols*rows);
    const gray = new Uint8Array(w*h);
    samplePaper(image,step,tones,gray);
    // Printed form stock and pale fields have their own tone. Estimate
    // shadow below that tone, leaving headroom for the original fill.
    if (form) {
        for (let i=0;i<tones.length;i++) if (tones[i]!==255) tones[i]=Math.max(0,tones[i]-12);
    }
    const field = shadowField(tones,cols,rows);
    if (!enabled || !field) return !!field;
    for (let y=0;y<rows;y++) flanks(tones,field,y*cols,1,cols);
    for (let x=0;x<cols;x++) flanks(tones,field,x,cols,rows);

    const reach=step*6;
    // Apply only an exposure lift, never copy or redraw neighbouring marks.
    for (let y=step;y<h-step;y++) {
        const ty=(y+.5)/step-.5, top=Math.floor(ty)*cols, dy=ty%1;
        for (let x=step;x<w-step;x++) {
            const i=y*w+x, p=i*4, value=gray[i];
            if (value>=(form ? 239 : 252) || value<106) continue;
            const tx=(x+.5)/step-.5, j=top+Math.floor(tx), dx=tx%1;
            const light = (field[j]*(1-dx)+field[j+1]*dx)*(1-dy)
                +(field[j+cols]*(1-dx)+field[j+cols+1]*dx)*dy;
            if (light<4) continue;
            const chroma=Math.max(data[p],data[p+1],data[p+2])-Math.min(data[p],data[p+1],data[p+2]);
            if (chroma>=26) continue;
            // Keep the excess darkness of narrow strokes. At most lift the
            // shadow shared with the paper on one side of the ridge.
            const surround=Math.max(Math.min(gray[i-step],gray[i+step]),
                Math.min(gray[i-w*step],gray[i+w*step]));
            const ridge=surround-value;
            const shade=ridge>12 ? 255-surround : 255-value;
            const narrow=ridge>15 && (shade<35 || light<28);
            let amount=shade<5 || ridge>80 || narrow ? 0 : Math.min(shade,light*1.22);
            if (value<224 && chroma<=18 && x>=reach && x<w-reach && y>=reach && y<h-reach) {
                const d=step*2;
                const micro=Math.max(shoulder(gray,i,d),shoulder(gray,i,d*w),
                    shoulder(gray,i,d*(w-1)),shoulder(gray,i,d*(w+1)));
                if (micro>0) {
                    // A sharp lip may be between grid cells. A matching
                    // shoulder may draw on the nearest supported cell.
                    const peak=Math.max(field[j],field[j+1],field[j+cols],field[j+cols+1]);
                    amount=Math.max(amount,Math.min(micro,Math.max(light*2.2,peak*1.4)));
                }
            }
            // Keep pale blue backgrounds and avoid clipping coloured print.
            const weight=Math.min(1,(26-chroma)/11,(value-106)/24);
            const limit=(form ? 243 : 255)-value-chroma*.6;
            const lift=Math.min(limit,amount)*weight*(form ? .93 : 1);
            if (lift<=0) continue;
            data[p]+=lift;
            data[p+1]+=lift;
            data[p+2]+=lift;
        }
    }
    return true;
}
