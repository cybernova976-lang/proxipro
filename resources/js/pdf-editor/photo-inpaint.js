// Synthesis only uses samples from outside the object. If a translation
// repeats exactly around a hole (tiles, stripes, a straight edge), follow
// that direction across the object instead of blurring the boundary.
export function surroundings(a,w,h,holes) {
    const rim=[];
    let active=0,rough=0,energy=0;
    for(let i=0;i<holes.length;i++) {
        if(holes[i]) {active++; continue;}
        const x=i%w;
        if(!((x && holes[i-1]) || (x<w-1 && holes[i+1]) || holes[i-w] || holes[i+w])) continue;
        rim.push(i);
        const j=i*4;
        let delta=0;
        for(const p of [x?i-1:i,x<w-1?i+1:i,i-w,i+w]) {
            if(p<0 || p>=holes.length || holes[p]) continue;
            const k=p*4;
            delta=Math.max(delta,Math.abs(a[k]-a[j]),Math.abs(a[k+1]-a[j+1]),Math.abs(a[k+2]-a[j+2]));
        }
        if(delta>5) rough++;
        energy+=Math.min(delta,40);
    }
    return {active,rim,textured:rough>rim.length*.12,contrast:energy/Math.max(1,rim.length)};
}

export function continuePattern(a,w,h,holes,rim) {
    if(rim.length<12) return false;
    const max=Math.min(36,Math.floor(Math.min(w,h)/3));
    const stride=Math.max(1,Math.floor(rim.length/300));
    const pixels=new Uint32Array(a.buffer,a.byteOffset,holes.length);
    let attempts=0;
    function matches(dx,dy,step) {
        let n=0;
        for(let l=0;l<rim.length;l+=step) {
            const i=rim[l],x=i%w,y=Math.floor(i/w);
            for(let sign=-1;sign<=1;sign+=2) {
                const px=x+sign*dx,py=y+sign*dy;
                if(px<0 || py<0 || px>=w || py>=h) continue;
                const j=py*w+px;
                if(holes[j]) continue;
                if(pixels[i]!==pixels[j]) return false;
                n++;
            }
        }
        return n>=rim.length*.75/step;
    }
    for(let d=1;d<=max;d++) for(let dy=0;dy<=d;dy++) for(let dx=-d;dx<=d;dx++) {
        if(Math.max(Math.abs(dx),dy)!==d || (!dy && dx<0)) continue;
        if(!matches(dx,dy,stride) || (stride>1 && !matches(dx,dy,1))) continue;
        // First verify coverage and agreement on both sides. A one-sided
        // match at a border must not overwrite an edge on the opposite side.
        if(++attempts>3) return false;
        const step=dy*w+dx;
        let valid=true;
        for(const i of rim) {
            let x=i%w+dx,y=Math.floor(i/w)+dy,j=i+step;
            if(x<0 || x>=w || y>=h || !holes[j]) continue;
            do { x+=dx; y+=dy; j+=step; } while(x>=0 && x<w && y<h && holes[j]);
            if(x>=0 && x<w && y<h && pixels[i]!==pixels[j]) {valid=false;break;}
        }
        if(!valid) continue;
        const filled=holes.slice();
        for(const sign of [1,-1]) {
            for(let i=sign===1?0:holes.length-1;i>=0 && i<holes.length;i+=sign) {
                if(!filled[i]) continue;
                const x=i%w-sign*dx,j=i-sign*step;
                if(x<0 || x>=w || j<0 || j>=holes.length || filled[j]) continue;
                pixels[i]=pixels[j];
                filled[i]=0;
            }
        }
        if(!filled.some(Boolean)) return true;
    }
    return false;
}

// For each scan direction join the two sides of a masked run. A pair
// of similar colours carries more information than an unrelated edge.
// This provides an edge-aware guide, including for non-axis-aligned lines.
export function directionalGuide(a,w,h,holes,area) {
    if(area>220000 || area<24) return;
    const sums=new Float32Array(w*h*5);
    const directions=area>45000?8:16;
    for(let k=0;k<directions;k++) {
        const angle=Math.PI*k/directions;
        const vertical=Math.abs(Math.sin(angle))>Math.abs(Math.cos(angle));
        const slope=vertical ? Math.cos(angle)/Math.sin(angle) : Math.tan(angle);
        const length=vertical?h:w,lines=vertical?w:h;
        const delta=Math.round((length-1)*slope);
        const shifts=new Int32Array(length);
        for(let x=0;x<length;x++) shifts[x]=Math.round(x*slope);
        for(let line=Math.min(0,-delta);line<lines+Math.max(0,-delta);line++) {
            let prev=-1,start=-1;
            for(let t=0;t<length;t++) {
                const other=line+shifts[t];
                if(other<0 || other>=lines) continue;
                const i=vertical?t*w+other:other*w+t;
                if(holes[i]) {if(start<0) start=t; continue;}
                if(start>=0 && prev>=0) {
                    const left=prev*4,right=i*4;
                    const d=Math.max(Math.abs(a[left]-a[right]),Math.abs(a[left+1]-a[right+1]),
                        Math.abs(a[left+2]-a[right+2]),Math.abs(a[left+3]-a[right+3]));
                    const weight=1/((100+d*d)*(t-start+1));
                    for(let u=start;u<t;u++) {
                        const row=line+shifts[u];
                        const index=(vertical?u*w+row:row*w+u)*5;
                        const f=(u-start+1)/(t-start+1);
                        sums[index+4]+=weight;
                        for(let c=0;c<4;c++) sums[index+c]+=weight*((1-f)*a[left+c]+f*a[right+c]);
                    }
                }
                prev=i;
                start=-1;
            }
        }
    }
    for(let i=0;i<holes.length;i++) if(holes[i] && sums[i*5+4]) {
        for(let c=0;c<4;c++) a[i*4+c]=a[i*4+c]*.24+.76*sums[i*5+c]/sums[i*5+4];
    }
}

// A summed-area table makes a complete source-patch exclusion check constant
// time, even where an object contains isolated brush marks or thin branches.
function integral(mask,w,h) {
    const table=new Uint32Array((w+1)*(h+1));
    for(let y=0;y<h;y++) {
        let row=0;
        for(let x=0;x<w;x++) {
            row+=mask[y*w+x];
            table[(y+1)*(w+1)+x+1]=row+table[y*(w+1)+x+1];
        }
    }
    return (x,y,r,b)=>table[b*(w+1)+r]-table[b*(w+1)+x]-table[y*(w+1)+r]+table[y*(w+1)+x];
}

// Rebuild small neighbourhoods from the rim inwards. Diffusion supplies
// the low-frequency colour guide. Real nearby samples supply fine detail.
// No randomness: replay, undo and export must select the same neighbours.
export function texture(a,w,h,holes,area,contrast) {
    if(area<12 || Math.min(w,h)<12) return;
    const contains=integral(holes,w,h);
    const step=Math.min(16,Math.max(6,Math.ceil(Math.sqrt(area/2400))));
    const cols=Math.ceil(w/step), rows=Math.ceil(h/step);
    const depth=new Uint16Array(cols*rows).fill(65535);
    const queue=[],order=[];
    for(let i=0;i<depth.length;i++) {
        const x=i%cols*step,y=Math.floor(i/cols)*step;
        const x1=Math.min(w,x+step),y1=Math.min(h,y+step);
        const inside=contains(x,y,x1,y1);
        if(inside<(x1-x)*(y1-y)) {
            depth[i]=0;
            queue.push(i);
            if(inside) order.push(i);
        }
    }
    for(let k=0;k<queue.length;k++) {
        const i=queue[k],x=i%cols;
        for(const j of [i-cols,i+cols,x?i-1:i,x+1<cols?i+1:i]) {
            if(depth[j]!==65535) continue;
            depth[j]=depth[i]+1;
            queue.push(j);
            order.push(j);
        }
    }
    const done=holes.slice();
    const offsets=new Int32Array(depth.length);
    const guide=a.slice();
    const stride=Math.max(1,Math.floor(step/4));
    const radius=Math.min(140,Math.max(step*5,Math.round(Math.sqrt(area)*1.1)));
    const hop=Math.max(2,Math.ceil(radius/(order.length>1600?6:9)));
    for(const i of order) {
        const x=i%cols*step,y=Math.floor(i/cols)*step;
        const x1=Math.min(w,x+step),y1=Math.min(h,y+step);
        const left=Math.max(0,x-2),top=Math.max(0,y-2);
        const right=Math.min(w,x1+2),bottom=Math.min(h,y1+2);
        const samples=[],weights=[];
        let total=0;
        for(let v=top;v<bottom;v+=stride) for(let u=left;u<right;u+=stride) {
            const j=v*w+u;
            // Trust the untouched photo most, then already filled seams.
            const weight=!holes[j]?6:!done[j]?3:1;
            samples.push(4*j);
            weights.push(weight);
            total+=weight;
        }
        let best=Infinity,dx=0,dy=0;
        function test(mx,my) {
            if(left+mx<0 || top+my<0 || right+mx>w || bottom+my>h ||
                contains(left+mx,top+my,right+mx,bottom+my)) return;
            const delta=(my*w+mx)*4;
            let score=.01*total*(mx*mx+my*my);
            for(let k=0;k<samples.length;k++) {
                const b=samples[k],c=b+delta;
                const dr=a[b]-a[c],dg=a[b+1]-a[c+1],db=a[b+2]-a[c+2],da=a[b+3]-a[c+3];
                score+=weights[k]*(dr*dr+2*dg*dg+db*db+da*da);
                if(score>=best) return;
            }
            best=score; dx=mx;dy=my;
        }
        // Try coherent translations before the coarse search.
        for(const k of [i-1,i+1,i-cols,i+cols]) {
            const offset=offsets[k];
            if(!offset) continue;
            const row=Math.round(offset/w);
            test(offset-row*w,row);
        }
        for(let my=-radius;my<=radius;my+=hop)
            for(let mx=-radius;mx<=radius;mx+=hop) test(mx,my);
        if(!Number.isFinite(best)) continue;
        for(let delta=Math.ceil(hop/2);delta>=1;delta=Math.floor(delta/2)) {
            const u=dx,v=dy;
            for(let p=-1;p<=1;p++) for(let q=-1;q<=1;q++) test(u+p*delta,v+q*delta);
        }
        const offset=offsets[i]=dy*w+dx;
        // Correct a local lighting difference without flattening the texture.
        const bias=[0,0,0,0];
        for(let k=0;k<samples.length;k++) {
            const b=samples[k],c=b+offset*4;
            for(let s=0;s<4;s++) bias[s]+=(a[b+s]-a[c+s])*weights[k]/total;
        }
        for(let v=top;v<bottom;v++) for(let u=left;u<right;u++) {
            const j=v*w+u;
            if(!holes[j]) continue;
            const inside=u>=x && u<x1 && v>=y && v<y1;
            if(!inside && done[j]) continue;
            const blend=inside?1:.16;
            for(let k=0;k<4;k++) {
                const b=j*4+k,c=b+offset*4;
                const candidate=a[c]+bias[k];
                const value=guide[b]+Math.max(-90,Math.min(90,candidate-guide[b]));
                a[b]+=blend*(value-a[b]);
            }
            done[j]=0;
        }
    }
    // Ease the seam over the first two pixels only. Retain the variations
    // in the interior, where the smooth guide alone would look out of focus.
    function nearBorder(i,x,d) {
        return (x>=d && !holes[i-d]) || (x+d<w && !holes[i+d]) ||
            (i>=w*d && !holes[i-w*d]) || (i+w*d<holes.length && !holes[i+w*d]);
    }
    for(let i=0;i<holes.length;i++) if(holes[i]) {
        const x=i%w;
        const amount=nearBorder(i,x,1) ? .24 : nearBorder(i,x,2) ? .68 : contrast>9 ? 1.15 : 1.04;
        for(let c=0;c<3;c++) {
            const j=i*4+c;
            a[j]=guide[j]+(a[j]-guide[j])*amount;
        }
    }
}
