import { usable } from './geometry.js';
import { clippedCard, shadowCard } from './card.js';

// The live guide can wait for the next frame. On a saved photo, look for
// straight edges of either polarity, including a dark card on a pale desk.
// Vote for lines across the whole shot, even when the object is off centre.
function lines({data,width:w,height:h}, horizontal, card) {
    const span=horizontal ? w : h, depth=horizontal ? h : w;
    const stride=horizontal ? 4*w : 4;
    const step=Math.max(1,Math.round(span/144)), radius=Math.max(1,Math.round(Math.min(w,h)/300));
    const pad=4*radius+1, mid=span/2;
    const samples=[], strengths=new Float32Array(depth);
    for (let x=pad;x<span-pad;x+=step) {
        const offset=horizontal ? 4*x : 4*w*x;
        // A thin ink stroke returns to the same colour on the far side.
        // Keep only transitions that persist on both sides of the edge.
        for (let y=pad,p=offset+pad*stride;y<depth-pad;y++,p+=stride) {
            const a=p-radius*stride,b=p+radius*stride;
            const r=data[a]-data[b],g=data[a+1]-data[b+1],u=data[a+2]-data[b+2];
            const d=r*r+g*g+u*u;
            strengths[y]=0;
            if (d<100) continue;
            const l=p-4*radius*stride,q=p+4*radius*stride;
            const dot=r*(data[l]-data[q])+g*(data[l+1]-data[q+1])+u*(data[l+2]-data[q+2]);
            if (dot<.32*d) continue;
            const noise=Math.min(Math.abs(data[a]-data[l])+Math.abs(data[a+1]-data[l+1])+Math.abs(data[a+2]-data[l+2]),
                Math.abs(data[b]-data[q])+Math.abs(data[b+1]-data[q+1])+Math.abs(data[b+2]-data[q+2]));
            // Give a long, clear border more weight than the faint,
            // regularly spaced seams of a table or a tiled background.
            strengths[y]=Math.min(2.4,Math.sqrt(Math.min(d,dot))/46)/(1+noise*.025);
        }
        // Limit votes from a busy background or a dense paragraph.
        const bin=Math.max(4,Math.round(depth/26));
        for (let lo=pad;lo<depth-pad;lo+=bin) {
            let at=-1, best=.16;
            for (let y=lo;y<Math.min(lo+bin,depth-pad);y++) {
                if (strengths[y]>best && strengths[y]>=strengths[y-1] && strengths[y]>=strengths[y+1]) {
                    best=strengths[y];
                    at=y;
                }
            }
            if (at>=0) samples.push(x,at,best);
        }
    }
    const size=Math.max(2,Math.min(w,h)/130), range=Math.ceil((span+depth)/size)+4;
    const bins=new Float32Array(range), peaks=[];
    const min=span/step*.038;
    // Include diagonals up to 45 degrees in both families of card edges.
    const tilt=card ? 40 : 32;
    for (let k=-tilt;k<=tilt;k++) {
        const slope=k/40;
        bins.fill(0);
        for (let j=0;j<samples.length;j+=3) {
            const index=Math.round((samples[j+1]+(mid-samples[j])*slope+mid)/size)+1;
            bins[index]+=samples[j+2];
        }
        for (let i=1;i<range-1;i++) {
            if (bins[i]<min || bins[i]<bins[i-1] || bins[i]<bins[i+1]) continue;
            peaks.push({m:slope,b:(i-1)*size-mid,weight:bins[i]+.35*(bins[i-1]+bins[i+1])});
        }
    }
    peaks.sort((a,b)=>b.weight-a.weight);
    const results=[];
    for (const peak of peaks.slice(0,100)) {
        let {m,b}=peak;
        // A high-contrast seam can fill the shortlist with variations of
        // one line. Keep room for the opposite side and crossing edges.
        if (card && results.filter(l=>Math.abs(l.b-b)<depth*.1 && Math.abs(l.m-m)<.18).length>=3) continue;
        if (results.some(l=>Math.abs(l.m-m)*span+Math.abs(l.b-b)<size*4)) continue;
        let weight;
        for (const band of [1.35,.8]) {
            let sx=0,sy=0,xx=0,xy=0;
            weight=0;
            for (let j=0;j<samples.length;j+=3) {
                const x=samples[j],y=samples[j+1],p=samples[j+2];
                if (Math.abs(y-b-m*(x-mid))>band*size) continue;
                sx+=p*x; sy+=p*y; xx+=p*x*x; xy+=p*x*y; weight+=p;
            }
            if (weight<min) break;
            m=(xy*weight-sx*sy)/(xx*weight-sx*sx);
            b=sy/weight+m*(mid-sx/weight);
        }
        if (weight<min || !(Math.abs(m)<(card ? 1.06 : .85)) || results.some(l=>Math.abs(l.m-m)*span+Math.abs(l.b-b)<size*3)) continue;
        results.push({m,b,c:b-mid*m});
        if (results.length===9) break;
    }
    const pairs=[];
    results.sort((a,b)=>a.b-b.b);
    for (let i=0;i<results.length;i++) for (let j=i+1;j<results.length;j++) {
        const a=results[i], b=results[j];
        if (b.b-a.b<.21*depth || Math.abs(a.m-b.m)>.52 || a.b>.65*depth || b.b<.35*depth) continue;
        pairs.push([a,b]);
    }
    return pairs;
}

function corner(y,x) {
    const u=(x.c+x.m*y.c)/(1-x.m*y.m);
    return [u,y.c+y.m*u];
}

// Check the actual stretch of each line between two intersections. A
// rectangle made by combining unrelated lines must fail on its weakest side.
function evidence({data,width:w,height:h},[x,y],[u,v],length,unit) {
    const nx=(y-v)*unit/length,ny=(u-x)*unit/length;
    const beyond=Math.min(.045,5*unit/length);
    let support=0, score=0, ends=0, continuation=0;
    for (let j=1;j<=26;j++) {
        const t=j<=20 ? j/21 : j<24 ? -(j-20)*beyond : 1+(j-23)*beyond;
        const a=x+(u-x)*t,b=y+(v-y)*t;
        if (a<5*unit || a>=w-5*unit || b<5*unit || b>=h-5*unit) continue;
        const l=4*(Math.round(b-4*ny)*w+Math.round(a-4*nx));
        const r=4*(Math.round(b+4*ny)*w+Math.round(a+4*nx));
        const p=4*(Math.round(b-1.6*ny)*w+Math.round(a-1.6*nx));
        const q=4*(Math.round(b+1.6*ny)*w+Math.round(a+1.6*nx));
        let wide=0,near=0,dot=0;
        for(let c=0;c<3;c++) {
            const d=data[r+c]-data[l+c], g=data[q+c]-data[p+c];
            wide+=d*d; near+=g*g; dot+=d*g;
        }
        if (wide<160 || near<100 || dot<Math.max(wide*.24,near*.22)) continue;
        if (j>20) {
            if (dot>.6*wide && dot>.5*near && near>300) continuation++;
            continue;
        }
        support++;
        if (j<=4 || j>=17) ends++;
        score+=Math.min(1,Math.sqrt(dot)/54);
    }
    if (continuation>=4) return -1;
    if (support<12 || ends<4) return 0;
    return (.65*support+.2*score+.375*ends)/20 - Math.max(0,continuation-1)*.067;
}

// A regular background can make a convincing outer rectangle at one
// preview resolution. Check whether the lines run past both ends on
// multiple sides before accepting that rectangle on the saved photo.
export function crossesCorners(image,corners) {
    const {width:w,height:h}=image;
    const points=corners.map(([x,y])=>[x*(w-1),y*(h-1)]);
    const unit=Math.max(1,Math.min(w,h)/320);
    let count=0;
    for (let i=0;i<4;i++) {
        const a=points[i],b=points[(i+1)%4];
        const length=Math.hypot(a[0]-b[0],a[1]-b[1]);
        if (evidence(image,a,b,length,unit)<0) count++;
    }
    return count>=2;
}

// A poster or illustration printed on another page can itself have four
// perfect edges. Rows of dark strokes on pale paper beyond such an edge
// are a reason to keep the wider view rather than discard printed text.
export function printOutside({data,width:w,height:h},corners) {
    const unit=Math.max(1,Math.min(w,h)/300);
    for (let i=0;i<4;i++) {
        const [x,y]=corners[i], [u,v]=corners[(i+1)%4];
        const dx=(u-x)*w,dy=(v-y)*h,length=Math.hypot(dx,dy);
        for (let d=6;d<48;d+=2) {
            let paper=0,strokes=0,previous=0;
            const a=x*w+dy*unit*d/length,b=y*h-dx*unit*d/length;
            for (let j=0;j<96;j++) {
                const px=Math.floor(a+dx*j/96),py=Math.floor(b+dy*j/96);
                if (px<0 || px>=w || py<0 || py>=h) continue;
                const p=(py*w+px)*4;
                const l=(data[p]+2*data[p+1]+data[p+2])/4;
                if (l>198) paper++;
                if (previous>198 && l<118) strokes++;
                previous=l;
            }
            if (paper>46 && strokes>=7) return true;
        }
    }
    return false;
}

export function stillFrame(image,card=false) {
    const {width:w,height:h}=image,short=Math.min(w,h);
    if (short<120) return null;
    if (card) {
        const shadow=shadowCard(image);
        if (shadow && !crossesCorners(image,shadow.corners) && !printOutside(image,shadow.corners)) return shadow;
    }
    const rows=lines(image,true,card);
    if (!rows.length) return null;
    const cols=lines(image,false,card);
    const unit=Math.max(1,short/320);
    let winner=null;
    for (const [top,bottom] of rows) for (const [left,right] of cols) {
        if (Math.max(Math.abs(top.m+left.m),Math.abs(bottom.m+right.m))>.76) continue;
        const v=[corner(top,left),corner(top,right),corner(bottom,right),corner(bottom,left)];
        if (v.some(([x,y])=>x<3 || x>w-4 || y<3 || y>h-4)) continue;
        const lengths=v.map(([x,y],i)=>Math.hypot(x-v[(i+1)%4][0],y-v[(i+1)%4][1]));
        if (lengths.some((n,i)=>n<short*.18 || n>lengths[(i+2)%4]*1.55)) continue;
        const ratio=Math.sqrt(lengths[0]*lengths[2]/(lengths[1]*lengths[3]));
        const extent=Math.sqrt(lengths[0]*lengths[1]*lengths[2]*lengths[3])/(w*h);
        const aspect=Math.max(ratio,1/ratio);
        if (extent<(card ? .048 : .063) || (card ? aspect<1.24 || aspect>1.95 : aspect>3.1)) continue;
        let total=0,weakest=1;
        for (let i=0;i<4;i++) {
            const q=evidence(image,v[i],v[(i+1)%4],lengths[i],unit);
            if (q<=0) {weakest=0;break;}
            weakest=Math.min(weakest,q);
            total+=q;
        }
        if (!weakest) continue;
        const score=.7*total/4+.3*weakest;
        const priority=score+.17*Math.log(extent);
        if (score<.80 || priority<=(winner?.priority??-Infinity)) continue;
        // Move the sampling footprint one pixel inside each line so
        // interpolation at the edge cannot bring the desk back in.
        const corners=v.map(([x,y],i)=>{
            const [a,b]=v[(i+1)%4], [c,d]=v[(i+3)%4];
            const next=1.2/lengths[i],prev=1.2/lengths[(i+3)%4];
            return [(x+.5+(a-x)*next+(c-x)*prev)/w,(y+.5+(b-y)*next+(d-y)*prev)/h];
        });
        if (!usable(corners)) continue;
        // A row of ink across a clipped card can give the remaining
        // rectangle ordinary proportions. Check both ends at every angle.
        if (card && clippedCard(image,v,ratio>1 ? 0 : 1)) continue;
        const clearance=Math.min(...corners.flat().map(n=>Math.min(n,1-n)));
        winner={corners,clearance,score,priority,recovered:true,verified:true,card,portrait:ratio<1};
    }
    if (winner && printOutside(image,winner.corners)) return null;
    return winner;
}
