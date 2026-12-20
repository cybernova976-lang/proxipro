// Only a single, high-contrast photo caption can supply shapes. Store coverage,
// never the RGB background, and never output a crop of the old text.
const median = values => values.sort((a,b)=>a-b)[values.length>>1];
const rgb = hex => [1,3,5].map(i=>parseInt(hex.slice(i,i+2),16));

// Kerning can put the foot of an R below a V. Follow the cheapest path
// through the gap near the expected advance. Refuse joins through solid ink.
function seam(alpha,w,h,center,radius) {
    const lo=Math.max(1,Math.round(center-radius)),hi=Math.min(w-1,Math.round(center+radius));
    const n=hi-lo+1;
    if(n<2) return null;
    let prev=new Float32Array(n),next=prev.slice();
    const trace=new Int8Array(n*h);
    for(let y=0;y<h;y++) {
        for(let j=0;j<n;j++) {
            const x=j+lo,i=y*w+x;
            const a=alpha[i-1],b=alpha[i];
            let shift=0;
            if(j && prev[j-1]+6<prev[j]) shift=-1;
            if(j+1<n && prev[j+1]+6<prev[j+shift]) shift=1;
            trace[y*n+j]=shift;
            next[j]=prev[j+shift]+Math.abs(shift)*6+Math.min(a,b)+(a+b)*.035+Math.abs(x-center);
        }
        [prev,next]=[next,prev];
    }
    let j=prev.indexOf(Math.min(...prev)),cuts=0;
    const path=new Int32Array(h);
    for(let y=h-1;y>=0;y--) {
        const x=path[y]=lo+j,i=y*w+x;
        if(Math.min(alpha[i-1],alpha[i])>145) cuts++;
        j+=trace[y*n+j];
    }
    return cuts>h*.14 ? null : path;
}

function splitPairs(alpha,peaks,w,h,text,ctx) {
    if(!ctx || !/^[\p{Script=Latin}0-9]{3,32}$/u.test(text)) return null;
    const left=peaks.findIndex(v=>v>110),right=peaks.findLastIndex(v=>v>110)+1;
    const m=ctx.measureText(text);
    const scale=(right-left)/(m.actualBoundingBoxLeft+m.actualBoundingBoxRight);
    if(!(scale>0 && Number.isFinite(scale))) return null;
    const breaks=[new Int32Array(h)];
    for(let i=1;i<text.length;i++) {
        const position=left+(ctx.measureText(text.slice(0,i)).width+m.actualBoundingBoxLeft)*scale;
        const path=seam(alpha,w,h,position,Math.min(h*.25,(right-left)/text.length*.37));
        if(!path) return null;
        breaks.push(path);
    }
    breaks.push(new Int32Array(h).fill(w));
    const runs=[];
    let width=0;
    for(let k=0;k<text.length;k++) {
        let start=w,end=0;
        for(let y=0;y<h;y++) {
            if(breaks[k][y]>=breaks[k+1][y]) return null;
            for(let x=breaks[k][y];x<breaks[k+1][y];x++) if(alpha[y*w+x]>95) {
                start=Math.min(start,x);
                end=Math.max(end,x+1);
            }
        }
        if(start>=end) return null;
        const x=Math.max(0,start-1);
        runs.push({start,end,x,width:Math.min(w,end+1)-x,offset:width});
        width+=runs[k].width;
    }
    const packed=new Uint8ClampedArray(width*h);
    runs.forEach((run,k)=>{
        for(let y=0;y<h;y++) {
            const x=Math.max(run.x,breaks[k][y]),end=Math.min(run.x+run.width,breaks[k+1][y]);
            if(end>x) packed.set(alpha.subarray(y*w+x,y*w+end),y*width+run.offset+x-run.x);
        }
    });
    return {runs,alpha:packed,w:width};
}

export function readLetters({data,w,h,sx,sy,left,top},caption,text,ctx) {
    if (w*h>420000 || h<15 || text.length>72 || !/^[\p{Script=Latin}0-9 .?!,’'-]+$/u.test(text)) return null;
    const chars=[...text.replaceAll(' ','')];
    if (chars.length<3) return null;
    const paper=rgb(caption.style.paper), ink=rgb(caption.style.color);
    const vector=ink.map((v,c)=>v-paper[c]);
    const length=vector.reduce((s,n)=>s+n*n,0);
    if (length<100**2) return null;
    let alpha=new Uint8ClampedArray(w*h);
    const peaks=new Uint8Array(w);
    for(let i=0;i<alpha.length;i++) {
        const r=data[4*i]-paper[0],g=data[4*i+1]-paper[1],b=data[4*i+2]-paper[2];
        const a=(r*vector[0]+g*vector[1]+b*vector[2])/length;
        if(a<.055 || r*r+g*g+b*b-a*a*length>55*55) continue;
        alpha[i]=255*a;
        peaks[i%w]=Math.max(peaks[i%w],alpha[i]);
    }
    // A neighbouring pair can share a few antialiased columns. Accept a split
    // only when the number of isolated runs agrees with the complete reading.
    let runs;
    for(const level of [80,140,188,220]) {
        runs=[];
        for(let x=0;x<w;) {
            if(peaks[x]<level) { x++; continue; }
            const start=x;
            while(x<w && peaks[x]>=level) x++;
            runs.push({start,end:x});
        }
        if(runs.length===chars.length) break;
    }
    if(runs.length!==chars.length) {
        const pieces=splitPairs(alpha,peaks,w,h,text,ctx);
        if(!pieces) return null;
        ({runs,alpha,w}=pieces);
    }
    const height=caption.glyphs.h*sy, spaces=[], gaps=[];
    let i=0,space=false;
    for(const ch of text) {
        if(ch===' ') { space=true; continue; }
        const run=runs[i], prev=runs[i-1];
        run.ch=ch;
        if(prev) (space?spaces:gaps).push(run.start-prev.end);
        space=false;
        const span=run.end-run.start;
        if(span>height*1.65 || (span<height*.12 && !/[ilIj1.!’,']/u.test(ch))) return null;
        if(run.offset==null) {
            const mid=prev ? Math.floor((prev.end+run.start)/2) : 0;
            run.x=run.offset=Math.max(mid,run.start-2);
            run.width=Math.min(runs[i+1]?Math.floor((run.end+runs[i+1].start)/2):w,run.end+2)-run.x;
        }
        let first=h,last=-1;
        for(let y=0;y<h;y++) for(let x=run.offset;x<run.offset+run.width;x++) {
            if(alpha[y*w+x]>95) { first=Math.min(first,y);last=y;break; }
        }
        if(/[\p{L}0-9]/u.test(ch) && last-first+1<height*.36) return null;
        i++;
    }
    const gap=Math.max(1,median(gaps) ?? Math.round(height*.08));
    if(gap>height*.32 || spaces.some(n=>n<gap+height*.055)) return null;
    return {runs,alpha,w,h,sx,sy,left:left/sx-caption.box.x,top:top/sy-caption.box.y,
        gap,space:median(spaces) ?? Math.round(height*.34),text};
}

// Use the original distance between unchanged neighbours. New combinations
// receive the median gap. Missing letters are drawn with the matching face.
export function setLetters(edit,ctx) {
    const source=edit.anchor?.letters;
    if(!source || edit.useLetters===false || edit.source || edit.kind!=='print' ||
        edit.text.length>120 || !/^[\p{Script=Latin}0-9 .?!,’'-]+$/u.test(edit.text)) return null;
    const {runs,sx,sy}=source;
    const chars=[...edit.text], parts=[];
    const scale=edit.size/100, capScale=edit.anchor.capScale || 1;
    // Infer a width correction for missing glyphs from the actual word.
    // Use the median so accents and very narrow stems cannot stretch the line.
    const ratios=[];
    for(const run of runs) {
        if(!/[\p{L}\p{N}]/u.test(run.ch)) continue;
        const m=ctx.measureText(run.ch);
        const w=(m.actualBoundingBoxLeft+m.actualBoundingBoxRight)*scale*sx;
        if(w>=4) ratios.push((run.end-run.start)/w);
    }
    const ratio=median(ratios);
    const optical=ratios.length>=3 && median(ratios.map(n=>Math.abs(n-ratio)))<.16
        ? Math.max(.74,Math.min(1.3,ratio)):1;
    const start=edit.x+source.left,baseline=edit.y+edit.anchor.baseline;
    let x=runs[0].start,spaces=0,matched=0,previous;
    let top=edit.y,bottom=edit.y+edit.h;
    for(const ch of chars) {
        if(ch===' ') { spaces++;continue; }
        const next=previous && runs[previous.index+1];
        const index=next?.ch===ch ? previous.index+1 : runs.findIndex(r=>r.ch===ch);
        const run=runs[index];
        if(spaces) x+=source.space*spaces;
        else if(previous) x+=next && next===run && next.start-previous.end<source.space ?
            next.start-previous.end : source.gap;
        spaces=0;
        if(run) {
            parts.push({run,x:(x+run.x-run.start)/sx});
            x+=run.end-run.start;
            previous={index,end:run.end};
            matched++;
        } else {
            const m=ctx.measureText(ch);
            const width=(m.actualBoundingBoxLeft+m.actualBoundingBoxRight)*scale*optical;
            if(!(width>0)) return null;
            parts.push({ch,optical,x:x/sx+m.actualBoundingBoxLeft*scale*optical});
            x+=Math.round(width*sx);
            top=Math.min(top,baseline-m.actualBoundingBoxAscent*scale*capScale-.45);
            bottom=Math.max(bottom,baseline+m.actualBoundingBoxDescent*scale*capScale+.45);
            previous={index:-2};
        }
    }
    if(!matched || matched<parts.length*.4) return null;
    const right=Math.max(edit.x+edit.w,start+(x+2)/sx);
    return {size:edit.size,capScale,start,baseline,lines:[edit.text],letters:{parts,matched},
        frame:{x:edit.x,y:top,w:right-edit.x,h:bottom-top}};
}

const cache=new WeakMap();
function coloured(source,colour) {
    const cached=cache.get(source);
    if(cached?.colour===colour) return cached.canvas;
    const canvas=document.createElement('canvas');
    canvas.width=source.w; canvas.height=source.h;
    const ctx=canvas.getContext('2d'),image=ctx.createImageData(canvas.width,canvas.height);
    const [r,g,b]=rgb(colour);
    for(let i=0;i<source.alpha.length;i++) {
        image.data[4*i]=r;
        image.data[4*i+1]=g;
        image.data[4*i+2]=b;
        image.data[4*i+3]=source.alpha[i];
    }
    ctx.putImageData(image,0,0);
    cache.set(source,{colour,canvas});
    return canvas;
}

export function printLetters(ctx,edit) {
    const source=edit.anchor.letters, atlas=coloured(source,edit.color);
    const {letters,start,baseline,size,capScale}=edit.layout;
    for(const {run,ch,x,optical=1} of letters.parts) {
        if(run) {
            ctx.drawImage(atlas,run.offset,0,run.width,source.h,start+x,edit.y+source.top,run.width/source.sx,source.h/source.sy);
        } else {
            ctx.save();
            ctx.translate(start+x,baseline);
            ctx.scale(size*optical/100,size*capScale/100);
            if(edit.anchor.spread) {
                ctx.lineJoin='round';
                ctx.lineWidth=edit.anchor.spread;
                ctx.strokeStyle=edit.color;
                ctx.strokeText(ch,0,0);
            }
            ctx.fillText(ch,0,0);
            ctx.restore();
        }
    }
}
