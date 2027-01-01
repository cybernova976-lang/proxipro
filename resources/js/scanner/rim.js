import { components, usable } from './geometry.js';

// Keep the two most distinct colour channels between the central patch and
// the surround. Subtraction cancels a broad light gradient on a pale desk.
export function* rimCandidates({width:w,height:h,data}) {
    const short=Math.min(w,h);
    if (short<120) return;
    const inside=[0,0,0],outside=[0,0,0];
    let m=0,n=0;
    const step=Math.max(2,Math.floor(short/48));
    for (let y=1;y<h;y+=step) for (let x=1;x<w;x+=step) {
        const d=Math.max(Math.abs(x/w-.5),Math.abs(y/h-.5));
        if (d>.14 && d<.4) continue;
        const i=4*(y*w+x);
        if (data[i+1]<90) continue;
        const a=d<=.14 ? inside : outside;
        if (a===inside) m++; else n++;
        for (let k=0;k<3;k++) a[k]+=data[i+k];
    }
    if (m<24 || n<90) return;
    const delta=inside.map((v,k)=>v/m-outside[k]/n);
    let a=delta.indexOf(Math.max(...delta)),b=delta.indexOf(Math.min(...delta));
    const colour=delta[a]-delta[b]>=7;
    if (!colour) {
        if (Math.abs(delta[1])<4 || Math.abs(delta[1])>32) return;
        a=b=1;
    }
    const sign=colour || delta[1]>0 ? 1 : -1;
    const contrast=v=>sign*(colour ? v[a]-v[b] : v[a]);
    const cut=.5*(contrast(inside)/m+contrast(outside)/n);
    const mask=new Uint8Array(w*h);
    for (let i=0,p=0;i<mask.length;i++,p+=4) {
        mask[i]=sign*(colour ? data[p+a]-data[p+b] : data[p+a])>cut ? 1 : 0;
    }
    for (const {points,coverage,density} of components(w,h,.04)(mask)) {
        if (density<.58 || density>1.06 || coverage<.065 || coverage>.88) continue;
        const corners=points.map(([x,y])=>[(x+.5)/w,(y+.5)/h]);
        if (usable(corners) && corners.flat().every(p=>p>.018 && p<.982)) yield corners;
    }
}

// A sheet has a consistent transition along each side, even where an
// illustration changes the paper tone a few pixels inside the perimeter.
export function rimFeatures({data,width:w,height:h},corners) {
    const step=Math.max(1,Math.min(w,h)/300);
    const ends=[], bands=[], tight=[], lengths=[], flat=[], clean=[];
    for (let side=0;side<4;side++) {
        const [x,y]=corners[side],[u,v]=corners[(side+1)%4];
        const dx=(u-x)*w,dy=(v-y)*h,len=Math.hypot(dx,dy);
        if (len<.2*Math.min(w,h)) return null;
        lengths.push(len);
        let both=0, supported=0, nearby=0, smooth=0, clear=0;
        for (let j=1;j<=24;j++) {
            const px=x*w-.5+dx*j/25, py=y*h-.5+dy*j/25;
            if (px<6*step || py<6*step || px>=w-6*step || py>=h-6*step) return null;
            const at=d=>4*(Math.round(py+dx*d*step/len)*w+Math.round(px-dy*d*step/len));
            const a=at(-4),b=at(-1.6),c=at(1.6),d=at(4),e=at(-5.5);
            let near=0,far=0,dot=0,noise=0,outer=0;
            for(let k=0;k<3;k++) {
                const r=data[c+k]-data[b+k],s=data[d+k]-data[a+k];
                near+=r*r; far+=s*s; dot+=r*s;
                noise+=Math.abs(data[b+k]-data[e+k]);
                outer+=Math.abs(data[a+k]-data[e+k]);
            }
            if (outer<21) smooth++;
            if (noise<32) clear++;
            if (near>=54 && dot>.18*far && dot>.16*near) nearby++;
            if (far<75 || near<42 || dot<Math.max(near,far)*.18) continue;
            supported++;
            if (j<=5 || j>19) both++;
        }
        bands.push(supported/24); tight.push(nearby/24); ends.push(both/10);
        flat.push(smooth/24); clean.push(clear/24);
    }
    const mean=a=>(a[0]+a[1]+a[2]+a[3])/4;
    const ratio=(a,b)=>Math.min(a/b,b/a);
    return [Math.min(...bands),mean(bands),Math.min(...ends),mean(ends),
        Math.min(...tight),mean(tight),Math.min(...flat),mean(flat),mean(clean),
        Math.min(ratio(lengths[0],lengths[2]),ratio(lengths[1],lengths[3]))];
}
