import { components } from './geometry.js';

// Keep the shadow search small and average out individual ink strokes.
// The original pixels remain available for the final fit and the export.
function compact(image,stride) {
    const {width:w,height:h,data}=image;
    if (stride===1) return image;
    const width=Math.floor(w/stride),height=Math.floor(h/stride);
    const rgb=new Uint8ClampedArray(width*height*4),count=stride*stride;
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) {
        let r=0,g=0,b=0;
        for (let j=0;j<stride;j++) {
            let p=4*((y*stride+j)*w+x*stride);
            for (let i=0;i<stride;i++,p+=4) {
                r+=data[p]; g+=data[p+1]; b+=data[p+2];
            }
        }
        const k=4*(y*width+x);
        rgb[k]=r/count; rgb[k+1]=g/count; rgb[k+2]=b/count;
    }
    return {width,height,data:rgb};
}

// A notebook line darkens only part of a small block. A card and its
// shadow darken whole blocks. The mask only proposes search locations.
export function* shadowRegions(source) {
    const short=Math.min(source.width,source.height);
    const stride=Math.max(1,Math.round(short/256));
    let seen=false;
    for (const region of regionsAtScale(compact(source,stride))) {
        seen=true;
        yield region;
    }
    // At some angles a grid line merges with a corner during averaging.
    // Try a finer grid only on a large still with rejected proposals.
    const finer=Math.round(short/336);
    if (seen && short>=750 && finer<stride) yield* regionsAtScale(compact(source,finer));
}

function* regionsAtScale(image) {
    const {width:w,height:h,data}=image;
    const size=Math.max(2,Math.round(Math.min(w,h)/180));
    const cols=Math.floor(w/size),rows=Math.floor(h/size);
    const peaks=new Uint8Array(cols*rows),histogram=new Uint32Array(256);
    let rim=0;
    for (let y=0;y<rows;y++) for (let x=0;x<cols;x++) {
        let peak=0;
        for (let j=0;j<size;j++) {
            let p=4*((y*size+j)*w+x*size);
            for (let i=0;i<size;i++,p+=4) {
                peak=Math.max(peak,(data[p]+2*data[p+1]+data[p+2]+2)>>2);
            }
        }
        peaks[y*cols+x]=peak;
        if (x<cols*.1 || x>=cols*.9 || y<rows*.1 || y>=rows*.9) {
            histogram[peak]++;
            rim++;
        }
    }
    let light=0,count=0;
    while (light<255 && (count+=histogram[light])<=rim/2) light++;
    if (light<90) return;
    const mask=new Uint8Array(peaks.length),regions=components(cols,rows);
    for (const fraction of [.9,.925,.94,.955]) {
        for (let i=0;i<mask.length;i++) mask[i]=peaks[i]<light*fraction;
        for (const {points,coverage,density} of regions(mask)) {
            if (coverage<.1 || coverage>.6 || density<.54) continue;
            const corners=points.map(([x,y])=>[(x+.5)*size/(w-1),(y+.5)*size/(h-1)]);
            yield {image,corners,light};
        }
    }
}

// With three sides already confirmed, sample strips across the last one.
// Pool the green channel along the edge to dilute thin crossing lines.
// Look for a drop from the light desk into the rim and a separate
// rise onto the card. A narrow shadow needs an independent rim check.
export function shadowEdge({width:w,height:h,data},p,q,length,shadow) {
    const {light}=shadow;
    const dx=q[0]-p[0],dy=q[1]-p[1],span=Math.hypot(dx,dy);
    if (!(length>50 && span>.68*length && span<1.48*length)) return null;
    const nx=-dy/span,ny=dx/span,step=Math.max(1,length/220);
    const radius=Math.round(length*.11/step),profiles=[];
    for (let j=0;j<16;j++) {
        const samples=new Float32Array(2*radius+1);
        for (let k=-radius;k<=radius;k++) {
            let sum=0;
            for (let s=0;s<11;s++) {
                const t=.1+.8*(j+(s+.5)/11)/16;
                const col=Math.round(p[0]+dx*t+nx*k*step);
                const row=Math.round(p[1]+dy*t+ny*k*step);
                if (!(col>=0 && col<w && row>=0 && row<h)) return null;
                sum+=data[4*(row*w+col)+1];
            }
            samples[k+radius]=sum/11;
        }
        profiles.push(samples);
    }
    function seek(from,to,sign,slope,range,limit) {
        let best=0,line;
        for (let m=slope-range;m<=slope+range;m+=2) for (let k=from;k<=to;k++) {
            let score=0,hits=0,quarters=0;
            for (let j=0;j<16;j++) {
                const r=profiles[j],n=radius+Math.round(k+m*((j+.5)/16-.5));
                if (n<4 || n>r.length-3) continue;
                if (sign<0 && r[n-2]+r[n-3]+r[n-4]<light*2.8) continue;
                const near=(r[n+1]-r[n-1])*sign,far=(r[n+2]-r[n-2])*sign;
                const change=Math.min(near,far*1.35);
                if (change<=limit) continue;
                score+=Math.min(2,change/limit);
                hits++;
                quarters|=1<<(j>>2);
            }
            // The outer shadow must span all four quarters. Allow one
            // quarter of the weaker inner edge to be obscured by print.
            const supported=sign<0 ? hits>=10 && quarters===15 :
                hits>=6 && [7,11,13,14,15].includes(quarters);
            // Search from the background inward. A printed header can
            // otherwise outvote the equally continuous outer shadow.
            if (sign<0) score/=1+.09*(radius+k);
            if (supported && score>best) { best=score; line={m,k}; }
        }
        return line;
    }
    const outer=seek(-radius+3,radius-6,-1,0,10,Math.max(4,light*.033));
    if (!outer) return null;
    let inner=seek(outer.k+2,outer.k+Math.round(.044*length/step),1,outer.m,2,Math.max(1.2,light*.011));
    if (!inner || inner.k-outer.k<.018*length/step) {
        // Clear plastic over pale paper can leave just a narrow trough.
        // Confirm the rebound across the whole side. The inset only seeds
        // the search for four measured outer edges on the original image.
        let hits=0,quarters=0;
        for (let j=0;j<profiles.length;j++) {
            const r=profiles[j],n=radius+Math.round(outer.k+outer.m*((j+.5)/16-.5));
            if (n<0 || n+3>=r.length) continue;
            if (Math.max(r[n+2],r[n+3])-Math.min(r[n],r[n+1])>light*.022) {
                hits++;
                quarters|=1<<(j>>2);
            }
        }
        if (hits>=9 && quarters===15) {
            shadow.narrow=true;
            inner={k:outer.k+.024*length/step,m:outer.m};
        }
    }
    if (!inner) return null;
    // Extrapolate the fitted line from the central 80% to the two sides.
    const tilt=inner.m*step/.8,shift=inner.k*step-tilt/2;
    return [p[0]+nx*shift,p[1]+ny*shift,dx+nx*tilt,dy+ny*tilt];
}
