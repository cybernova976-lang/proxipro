import { usable } from './geometry.js';

// Compare bands on both sides of each proposed edge. All distances are
// relative to the preview, independent of the page's orientation or position.
export function edgeEvidence({width:w,height:h,data},corners,curves=null,clearance=.008) {
    if (!corners || !usable(corners) || corners.flat().some(p=>!(p>clearance && p<1-clearance))) return null;
    const px=corners.map(([x,y])=>[x*(w-1),y*(h-1)]);
    const scale=Math.max(1,Math.min(w,h)/240);
    const lengths=[], edges=[], bright=[], smooth=[], step=[];
    for (let i=0;i<4;i++) {
        const [x,y]=px[i], [u,v]=px[(i+1)%4];
        const length=Math.hypot(u-x,v-y);
        if (length<.19*Math.min(w,h)) return null;
        lengths.push(length);
        const nx=(y-v)*scale/length, ny=(u-x)*scale/length;
        let support=0, light=0, even=0, jump=0, count=0;
        for (let j=1;j<=24;j++) {
            let a=x+(u-x)*j/25, b=y+(v-y)*j/25;
            // Curve samples run left-to-right and top-to-bottom, unlike
            // the clockwise traversal of the corners.
            const curve=curves?.[i];
            if (curve) {
                const t=(i<2 ? j : 25-j)*(curve.length-1)/25, k=Math.floor(t);
                const offset=curve[k]+(curve[k+1]-curve[k])*(t-k);
                if (i%2) a+=offset*(w-1);
                else b+=offset*(h-1);
            }
            const at=k=>4*(Math.round(b+k*ny)*w+Math.round(a+k*nx));
            if (a<5*scale || a>=w-5*scale || b<5*scale || b>=h-5*scale) continue;
            const l=at(-4), r=at(4), p=at(-2), q=at(2);
            let d=0, change=0, inner=0, lift=0;
            for (let c=0;c<3;c++) {
                const wide=data[r+c]-data[l+c], near=data[q+c]-data[p+c];
                d+=wide*wide;
                change+=wide*near;
                inner+=Math.abs(data[q+c]-data[r+c]);
                lift+=wide;
            }
            if (d>=3*7**2 && change>d*.3) support++;
            if (lift>21) light++;
            if (inner<32) even++;
            jump+=Math.min(1,Math.sqrt(d/3)/75);
            count++;
        }
        if (count<16) return null;
        edges.push(support/count);
        bright.push(light/count);
        smooth.push(even/count);
        step.push(jump/count);
    }
    const ratio=(a,b)=>Math.min(a/b,b/a);
    const mean=a=>(a[0]+a[1]+a[2]+a[3])/4;
    return [Math.min(...edges),mean(edges),Math.min(...bright),mean(bright),mean(smooth),
        Math.min(...step),mean(step),Math.min(ratio(lengths[0],lengths[2]),ratio(lengths[1],lengths[3]))];
}
