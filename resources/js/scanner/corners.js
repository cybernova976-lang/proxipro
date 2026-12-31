import { cornerFeatures } from './corner-features.js';
import { model } from './corner-model.js';
import { edgeEvidence } from './edge-evidence.js';
import { usable } from './geometry.js';

// Sweep a sparse set of rows/columns. Retain a few transitions per scan line,
// so high contrast type cannot dominate the vote for the page boundary.
function sides({width:w,height:h,data},horizontal) {
    const span=horizontal ? w : h, depth=horizontal ? h : w;
    const stride=horizontal ? 4*w : 4;
    const short=Math.min(w,h), step=Math.max(2,Math.round(span/92));
    const radius=Math.max(1,Math.round(short/220)), pad=4*radius+1;
    const left=[],right=[];
    for (let x=pad;x<span-pad;x+=step) {
        const base=horizontal ? 4*x : 4*w*x;
        let lo=0,hi=0,near,far, start=0,end=0,first,last, softL=0,softR=0,lpos,rpos;
        for (let y=pad,p=base+pad*stride;y<depth-pad;y+=radius,p+=radius*stride) {
            const l=p-radius*stride, r=p+radius*stride;
            const g=data[r+1]-data[l+1], b=data[r+2]-data[l+2], a=data[r]-data[l];
            const gradient=g*g+b*b+a*a;
            if (gradient<60) continue;
            const u=p-4*radius*stride,v=p+4*radius*stride;
            const red=data[v]-data[u],green=data[v+1]-data[u+1],blue=data[v+2]-data[u+2];
            const d=red*red+green*green+blue*blue;
            if (d<160 || red*a+green*g+blue*b<.29*d) continue;
            // Subtle colour transitions can separate a sheet from a desk of the
            // same brightness. Prefer changes between two smooth regions.
            const chroma=Math.max(red,green,blue)-Math.min(red,green,blue);
            if (chroma>11 && Math.min(data[l+1],data[r+1])>82) {
                const rough=Math.abs(data[l]-data[u])+Math.abs(data[l+1]-data[u+1])+Math.abs(data[l+2]-data[u+2])+
                    Math.abs(data[r]-data[v])+Math.abs(data[r+1]-data[v+1])+Math.abs(data[r+2]-data[v+2]);
                const smooth=Math.min(1,chroma/32)*Math.min(1,Math.sqrt(gradient/d))*(1-rough/90);
                if (y<depth*.55 && smooth>softL) {softL=smooth; lpos=y;}
                if (y>depth*.45 && smooth>softR) {softR=smooth; rpos=y;}
            }
            const rising=red+green+blue>0;
            const inside=rising ? r : l, deeper=rising ? v : u;
            const paper=Math.min(data[inside],data[inside+1],data[inside+2]);
            const noise=Math.abs(data[inside]-data[deeper])+Math.abs(data[inside+1]-data[deeper+1])+
                Math.abs(data[inside+2]-data[deeper+2]);
            // Give coloured covers, shadows and pale supports a second vote.
            // Unlike text, a real page edge persists outside the transition.
            const across=Math.min(1,Math.sqrt(gradient)/39)*Math.min(1,d/800);
            const balance=across*(1-Math.min(1,noise/235)*.68);
            if (y<depth*.55 && balance*(1-y/depth)>start) {
                start=balance*(1-y/depth);
                first=y;
            }
            if (y>depth*.45 && balance*y/depth>end) {
                end=balance*y/depth;
                last=y;
            }
            if (paper<60 || noise>76) continue;
            const strength=(.25+paper/255)*Math.min(1,Math.sqrt(gradient)/62)*(1-noise/90);
            if (rising && y<depth*.64 && strength*(1-y/depth)>lo) {
                lo=strength*(1-y/depth);
                near=y;
            }
            if (!rising && y>depth*.36 && strength*y/depth>hi) {
                hi=strength*y/depth;
                far=y;
            }
        }
        if (softL>.15) left.push([x,lpos,softL*.85]);
        if (softR>.15) right.push([x,rpos,softR*.85]);
        if (lo>.035) left.push([x,near,lo]);
        if (hi>.035) right.push([x,far,hi]);
        if (start>.08 && (!lo || Math.abs(near-first)>pad)) left.push([x,first,.73*start]);
        if (end>.08 && (!hi || Math.abs(last-far)>pad)) right.push([x,last,.73*end]);
    }
    return [left,right].map(points=>lines(points,span,depth,short));
}

// Vote on intercept at the image centre, then refit to the original samples.
function lines(points,span,depth,short) {
    const minCount=Math.max(6,Math.floor(short/span*10));
    if (points.length<minCount) return [];
    const size=Math.max(3,short/62), centre=span*.5, range=Math.ceil((span+depth)/size)+4;
    const bins=new Float32Array(range);
    const out=[];
    for (let attempt=0;attempt<2;attempt++) {
        let best=0,m=0,c=0;
        for (let k=-16;k<=16;k++) {
            const slope=k/23;
            bins.fill(0);
            for (let j=0;j<points.length;j++) {
                const p=points[j];
                const b=Math.round((p[1]-(p[0]-centre)*slope+centre)/size)+1;
                bins[b]+=p[2];
            }
            for (let b=1;b<range-1;b++) {
                const value=bins[b]+.42*(bins[b-1]+bins[b+1]);
                if (value<=best) continue;
                best=value;
                c=(b-1)*size-centre;
                m=slope;
            }
        }
        let count=0;
        for (const radius of [1.32,.72]) {
            let x=0,y=0,xx=0,xy=0;
            count=0;
            for (let j=0;j<points.length;j++) {
                const u=points[j][0], v=points[j][1];
                if (Math.abs(v-c-(u-centre)*m)>radius*size) continue;
                x+=u; y+=v; xx+=u*u; xy+=u*v; count++;
            }
            if (count<minCount) break;
            m=(count*xy-x*y)/(count*xx-x*x);
            c=(y-m*x)/count+centre*m;
        }
        if (count<minCount || !Number.isFinite(m) || Math.abs(m)>.85) break;
        out.push({m,c:c-centre*m});
        points=points.filter(([u,v])=>Math.abs(v-c-(u-centre)*m)>1.4*size);
        if (points.length<minCount) break;
    }
    return out;
}

function vertex(y,x) {
    const u=(x.c+x.m*y.c)/(1-x.m*y.m);
    return [u,y.c+y.m*u];
}

function response(features) {
    let z=model.bias;
    for (const row of model.rows) {
        let a=row[0];
        for (let j=0;j<features.length;j++) a+=features[j]*row[j+1];
        z+=Math.tanh(a)*row[features.length+1];
    }
    return 1/(1+Math.exp(-z));
}

// The four labels share the same learned corner detector. The weakest
// vertex matters as well as the sum: prefer a whole sheet over three
// corners of an object that continues beyond the viewfinder.
export function findSheet(image) {
    const {width:w,height:h}=image;
    if (Math.min(w,h)<120) return null;
    const [top,bottom]=sides(image,true);
    if (!top.length || !bottom.length) return null;
    const [left,right]=sides(image,false);
    let winner=null;
    for (const a of top) for (const b of bottom) for (const c of left) for (const d of right) {
        const v=[vertex(a,c),vertex(a,d),vertex(b,d),vertex(b,c)];
        const corners=v.map(([x,y])=>[(x+.5)/w,(y+.5)/h]);
        if (!usable(corners) || corners[0][0]>=corners[1][0] || corners[0][1]>=corners[3][1]) continue;
        const f=edgeEvidence(image,corners);
        if (!f || f[0]<.46 || f[1]<.69 || f[3]<.36 || f[7]<.52) continue;
        const votes=v.map((_,i)=>response(cornerFeatures(image,v,i)));
        const length=v.map(([x,y],i)=>Math.hypot(x-v[(i+1)%4][0],y-v[(i+1)%4][1]));
        const extent=Math.sqrt(length[0]*length[1]*length[2]*length[3])/(w*h);
        const score=.43*f[1]+.19*Math.min(...votes)+.23*votes.reduce((s,n)=>s+n,0)/4+.15*f[0];
        const priority=score+.25*Math.log(extent);
        if (score<.63 || priority<=(winner?.priority??-Infinity)) continue;
        const clearance=Math.min(...corners.flat().map(n=>Math.min(n,1-n)));
        winner={corners,clearance,verified:true,neural:true,score,priority,support:f[0],area:extent};
    }
    return winner;
}
