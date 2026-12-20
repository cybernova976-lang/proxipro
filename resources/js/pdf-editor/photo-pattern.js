// Noisy repetitions on a photographed or JPEG-compressed surface. Validate
// shifts on an outer ring as well as the immediate edge. Never learn from
// painted pixels, and decline a match rather than extend a one-sided edge.
export function recoverPattern(data,w,h,holes,{rim,active,contrast}) {
    if(active<30 || active>160000 || contrast<8 || rim.length<20) return false;
    const ring=[];
    for(let k=0;k<rim.length;k+=Math.ceil(rim.length/100)) {
        const i=rim[k],x=i%w;
        ring.push(i);
        for(const offset of [w*4,-w*4,x>=4?-4:0,x<w-4?4:0]) {
            const j=i+offset;
            if(offset && j>=0 && j<holes.length && !holes[j]) ring.push(j);
        }
    }
    const max=Math.min(40,Math.floor(Math.min(w,h)/3));
    let best=Math.min(11,contrast*.42),vx,vy;
    for(let dy=0;dy<=max;dy++) for(let dx=dy?-max:1;dx<=max;dx++) {
        const length=Math.hypot(dx,dy);
        if(length<2 || length>max) continue;
        let error=0,n=0;
        for(const i of ring) {
            for(const sign of [-1,1]) {
                const x=i%w+dx*sign,j=i+(dy*w+dx)*sign;
                if(x<0 || x>=w || j<0 || j>=holes.length || holes[j]) continue;
                if(data[i*4+3]!==255 || data[j*4+3]!==255) return false;
                for(let c=0;c<3;c++) error+=Math.abs(data[i*4+c]-data[j*4+c]);
                n+=3;
            }
            if(error>best*ring.length*6) break;
        }
        const cost=error/n+length*.055;
        if(n>=ring.length*2.7 && cost<best) { best=cost;vx=dx;vy=dy; }
    }
    if(vx===undefined) return false;
    // Solve each run in a single pass from the two observed endpoints.
    const delta=vy*w+vx,spans=[];
    const valid=(x,i)=>x>=0 && x<w && i>=0 && i<holes.length;
    let disagreement=0,count=0;
    for(let i=0;i<holes.length;i++) if(holes[i]) {
        const x=i%w;
        if(!valid(x-vx,i-delta)) return false;
        if(holes[i-delta]) continue;
        let end=i,u=x,n=0;
        while(valid(u,end) && holes[end]) {u+=vx;end+=delta;n++;}
        if(!valid(u,end)) return false;
        const start=i-delta;
        if(data[start*4+3]!==255 || data[end*4+3]!==255) return false;
        for(let c=0;c<3;c++) disagreement+=n*Math.abs(data[start*4+c]-data[end*4+c]);
        count+=n;
        spans.push([start,end,n]);
    }
    if(count!==active || disagreement>count*3*Math.min(20,contrast*.65)) return false;
    for(const [a,b,n] of spans) for(let j=1;j<=n;j++) {
        const pos=(a+delta*j)*4;
        for(let c=0;c<3;c++) data[pos+c]=data[4*a+c]+(data[4*b+c]-data[4*a+c])*j/(n+1);
        data[pos+3]=255;
    }
    return true;
}

// The user may point at a clean patch outside the automatic search area.
// Match the brightness and colour of its rim without blurring the texture.
export function transplant(target,sample,w,h,mask) {
    const {data:a}=target,{data:b}=sample;
    const bias=[0,0,0];
    let count=0;
    for(let i=0;i<mask.length;i++) {
        if(mask[i] || !b[i*4+3] || !a[i*4+3]) continue;
        if(!(mask[i-w]||mask[i+w]||(i%w && mask[i-1])||(i%w<w-1 && mask[i+1]))) continue;
        for(let c=0;c<3;c++) bias[c]+=a[i*4+c]-b[i*4+c];
        count++;
    }
    for(let c=0;c<3;c++) bias[c]=Math.max(-32,Math.min(32,bias[c]/(count||1)));
    for(let i=0;i<w*h;i++) if(mask[i]) {
        for(let c=0;c<3;c++) a[i*4+c]=b[i*4+c]+bias[c];
        a[i*4+3]=b[i*4+3];
    }
}
