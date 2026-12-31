// Both arms of a corner, sampled from its vertex towards the adjacent vertices.
// Normalise distances, not colours. A thin printed box has little persistent
// contrast between the outside and the paper a few pixels inside the box.
export function cornerFeatures({width,height,data},points,i) {
    const [x,y]=points[i], scale=Math.max(1,Math.min(width,height)/220);
    const features=[];
    for (const sign of [-1,1]) {
        const [u,v]=points[(i+sign+4)%4];
        const dx=u-x, dy=v-y, length=Math.hypot(dx,dy);
        const nx=-sign*dy*scale/length, ny=sign*dx*scale/length;
        let inside=0, matched=0, jump=0, lift=0, even=0, extension=0;
        for (let j=-3;j<=8;j++) {
            const t=j*Math.min(.053,7*scale/length);
            const a=x+t*dx, b=y+t*dy;
            if (a<5*scale || a>=width-5*scale || b<5*scale || b>=height-5*scale) continue;
            const at=k=>4*(Math.round(b+k*ny)*width+Math.round(a+k*nx));
            const l=at(-4),r=at(4),p=at(-1.6),q=at(1.6);
            let d=0, dot=0, tone=0, noise=0, sum=0;
            for (let c=0;c<3;c++) {
                const delta=data[r+c]-data[l+c];
                d+=delta*delta;
                dot+=delta*(data[q+c]-data[p+c]);
                tone+=delta;
                sum+=data[q+c];
                noise+=Math.abs(data[q+c]-data[r+c]);
            }
            const edge=d>108 && dot>.31*d;
            if (j<=0) {
                if (edge) extension++;
                continue;
            }
            matched+=Number(edge);
            jump+=Math.min(1,Math.sqrt(d)/90);
            inside+=sum/765;
            even+=Math.max(0,1-noise/60);
            lift+=Math.max(-1,Math.min(1,tone/80));
        }
        features.push(matched/8,jump/8,inside/8,even/8,lift/8,extension/4);
    }
    return features;
}
