import {recoverPattern,transplant} from './photo-pattern.js';
import {grade} from './photo-grading.js';
import {continuePattern,directionalGuide,surroundings,texture} from './photo-inpaint.js';

// Coordinates are in working pixels. Previews use the same commands scaled to
// the display canvas. History keeps the small mask and strokes, not the photo.
// A saliency model tends to fill the spaces inside lettering and handles.
// Prefer colour keying only when essentially the whole border is uniform
// and the same colour occupies a substantial part of the picture.
export function flatBackground({data,width:w,height:h}) {
    if (w<4 || h<4 || data[3]!==255) return null;
    const background=[data[0],data[1],data[2]];
    const distance=i=>Math.max(Math.abs(data[i]-background[0]),Math.abs(data[i+1]-background[1]),
        Math.abs(data[i+2]-background[2]),255-data[i+3]);
    let edges=0, matched=0;
    for (let x=0;x<w;x++) {
        if (distance(x*4)<9) matched++;
        if (distance(((h-1)*w+x)*4)<9) matched++;
        edges+=2;
    }
    for (let y=1;y<h-1;y++) {
        if (distance(y*w*4)<9) matched++;
        if (distance(((y+1)*w-1)*4)<9) matched++;
        edges+=2;
    }
    if (matched<edges*.98) return null;
    let same=0,other=0;
    const step=Math.max(1,Math.floor(Math.min(w,h)/240));
    for (let y=0;y<h;y+=step) for (let x=0;x<w;x+=step) {
        const i=(y*w+x)*4;
        if (data[i+3]<255) return null;
        if (distance(i)<9) same++;
        else other++;
    }
    return same>(same+other)*.35 && other>(same+other)*.001 ? background : null;
}

export function detectSubject(canvas,signal,forceModel=false) {
    if (!forceModel) {
        const background=flatBackground(canvas.getContext('2d').getImageData(0,0,canvas.width,canvas.height));
        if (background) return {background};
    }
    const input = document.createElement('canvas');
    input.width = input.height = 320;
    const ctx = input.getContext('2d',{willReadFrequently:true});
    ctx.fillStyle = '#fff';
    ctx.fillRect(0,0,320,320);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(canvas,0,0,320,320);
    const pixels = ctx.getImageData(0,0,320,320).data;
    return new Promise((resolve,reject) => {
        const worker = new Worker(new URL('./cutout.worker.js',import.meta.url),{type:'module'});
        const timeout = setTimeout(() => finish(null),90000);
        const cancel = () => finish(null);
        function finish(data) {
            worker.terminate();
            clearTimeout(timeout);
            signal.removeEventListener('abort',cancel);
            if (data?.mask) resolve(data.mask);
            else reject(new Error(data?.empty ? 'Aucun sujet distinct. Essayez le pinceau manuel.' :
                'Détourage automatique indisponible. Réessayez avec une connexion ou utilisez le pinceau manuel.'));
        }
        signal.addEventListener('abort',cancel,{once:true});
        worker.onerror = cancel;
        worker.onmessage = event => finish(event.data);
        worker.postMessage(pixels,[pixels.buffer]);
    });
}

function canvasOf(width,height) {
    const c = document.createElement('canvas');
    c.width = width;
    c.height = height;
    return c;
}

// A stationary tap can produce one point or several identical pointer events.
// A zero-length path is not reliably stroked, even with round caps.
export function paintStroke(ctx, points, size, smooth=false) {
    const {x,y}=points[0];
    ctx.beginPath();
    if (points.every(p=>p.x===x && p.y===y)) {
        ctx.arc(x,y,size/2,0,Math.PI*2);
        ctx.fill();
        return;
    }
    ctx.moveTo(x,y);
    if (smooth) {
        for (let i=1;i<points.length-1;i++) {
            const p=points[i], q=points[i+1];
            ctx.quadraticCurveTo(p.x,p.y,(p.x+q.x)/2,(p.y+q.y)/2);
        }
        const end=points.at(-1);
        ctx.lineTo(end.x,end.y);
    } else {
        for (let i=1;i<points.length;i++) ctx.lineTo(points[i].x,points[i].y);
    }
    ctx.stroke();
}

export function paintMask(ctx, strokes, scale, offsetX=0, offsetY=0) {
    ctx.save();
    ctx.translate(-offsetX,-offsetY);
    ctx.scale(scale,scale);
    ctx.lineJoin = ctx.lineCap = 'round';
    ctx.fillStyle = ctx.strokeStyle = '#fff';
    for (const {points,size,remove} of strokes) {
        ctx.globalCompositeOperation = remove ? 'destination-out' : 'source-over';
        ctx.lineWidth = size;
        paintStroke(ctx,points,size);
    }
    ctx.restore();
}

function cutout(ctx,{mask,edge,strokes},scale) {
    const {width,height} = ctx.canvas;
    const matte = canvasOf(width,height);
    const mc = matte.getContext('2d');
    if (mask?.background) {
        const [r,g,b]=mask.background;
        const threshold=Math.max(0,10+edge);
        for (let y=0;y<height;y+=128) {
            const rows=ctx.getImageData(0,y,width,Math.min(128,height-y));
            const data=rows.data;
            for (let i=0;i<data.length;i+=4) {
                const distance=Math.max(Math.abs(data[i]-r),Math.abs(data[i+1]-g),Math.abs(data[i+2]-b));
                data[i+3]=255*(distance-threshold)/(88+edge);
            }
            mc.putImageData(rows,0,y);
        }
    } else if (mask) {
        const small = canvasOf(320,320);
        const sm = small.getContext('2d');
        const image = sm.createImageData(320,320);
        for (let i=0;i<mask.length;i++) {
            const t = Math.max(0,Math.min(1,(mask[i]/255-.12-edge/100)/.76));
            image.data[4*i+3] = 255*t*t*(3-2*t);
        }
        sm.putImageData(image,0,0);
        mc.imageSmoothingQuality = 'high';
        mc.drawImage(small,0,0,width,height);
    } else mc.fillRect(0,0,width,height);
    paintMask(mc,strokes,scale);
    if (mask?.background) {
        // Remove the contribution of the old background at soft edges.
        // Otherwise placing a logo on a dark colour reveals a pale outline.
        for (let y=0;y<height;y+=128) {
            const rows=ctx.getImageData(0,y,width,Math.min(128,height-y));
            const alpha=mc.getImageData(0,y,width,rows.height).data;
            const data=rows.data;
            for (let i=0;i<data.length;i+=4) {
                const a=alpha[i+3]/255;
                if (a>0 && a<1) for (let k=0;k<3;k++) {
                    data[i+k]=(data[i+k]-(1-a)*mask.background[k])/a;
                }
                data[i+3]*=a;
            }
            ctx.putImageData(rows,0,y);
        }
    } else {
        ctx.save();
        ctx.globalCompositeOperation = 'destination-in';
        ctx.drawImage(matte,0,0);
        ctx.restore();
    }
    matte.width = matte.height = 0;
}

// Check every masked run before committing to a direction. A distant colour
// on one side of the object (e.g. water under a sky) should not leak across
// a straight edge that continues on both sides. Never sample a masked pixel.
function bridge(data,w,h,holes,vertical,write=false) {
    const lines=vertical ? w : h, length=vertical ? h : w;
    const stride=vertical ? 1 : w, step=vertical ? w : 1;
    let error=0, count=0;
    for (let line=0;line<lines;line++) {
        const base=line*stride;
        let t=0;
        while (t<length) {
            if (!holes[base+t*step]) { t++; continue; }
            const start=t;
            while (t<length && holes[base+t*step]) t++;
            if (!start || t===length) return Infinity;
            const a=(base+(start-1)*step)*4, b=(base+t*step)*4;
            const n=t-start;
            if (!write) {
                let delta=0;
                for (let k=0;k<4;k++) delta=Math.max(delta,Math.abs(data[a+k]-data[b+k]));
                if (delta>36) return Infinity;
                error+=delta*n;
                count+=n;
            } else {
                for (let j=1;j<=n;j++) {
                    const p=a+j*step*4, weight=j/(n+1);
                    for (let k=0;k<4;k++) data[p+k]=data[a+k]*(1-weight)+data[b+k]*weight;
                }
            }
        }
    }
    return count ? error/count : 0;
}

export function reconstruct(rgba,w,h,holes) {
    if (!holes.some(Boolean)) return true;
    if (holes.every(Boolean)) return false;
    const rows=bridge(rgba,w,h,holes,false);
    const columns=rows===0 ? Infinity : bridge(rgba,w,h,holes,true);
    const region=surroundings(rgba,w,h,holes);
    const {active,rim,textured,contrast}=region;
    if (Math.min(rows,columns)===0 || (!textured && Math.min(rows,columns)<=12)) {
        bridge(rgba,w,h,holes,columns<rows,true);
        return true;
    }
    if (continuePattern(rgba,w,h,holes,rim)) return true;
    if (textured && recoverPattern(rgba,w,h,holes,region)) return true;
    diffuse(rgba,w,h,holes);
    if (textured && contrast>7) directionalGuide(rgba,w,h,holes,active);
    if (textured) texture(rgba,w,h,holes,region);
    return true;
}

// For irregular backgrounds, propagate surrounding colours from coarse to
// fine, excluding the selected object from every level of the pyramid.
function diffuse(rgba,w,h,holes) {
    const W = Math.ceil(w/2), H = Math.ceil(h/2);
    const coarse = new Uint8ClampedArray(W*H*4);
    const missing = new Uint8Array(W*H);
    for (let y=0;y<h;y+=2) for (let x=0;x<w;x+=2) {
        const j = (y/2)*W+x/2;
        let n=0,r=0,g=0,b=0,a=0;
        for (let dy=0;dy<2 && dy+y<h;dy++) for (let dx=0;dx<2 && dx+x<w;dx++) {
            const i = (dy+y)*w+dx+x;
            if (holes[i]) continue;
            n++;
            r+=rgba[i*4]; g+=rgba[i*4+1]; b+=rgba[i*4+2]; a+=rgba[i*4+3];
        }
        if (!n) missing[j] = 1;
        else {
            coarse[4*j]=r/n; coarse[4*j+1]=g/n; coarse[4*j+2]=b/n; coarse[4*j+3]=a/n;
        }
    }
    if (missing.some(Boolean)) diffuse(coarse,W,H,missing);
    for (let y=0;y<h;y++) for (let x=0;x<w;x++) {
        const i=y*w+x;
        if (!holes[i]) continue;
        const j=(y>>1)*W+(x>>1);
        for (let k=0;k<4;k++) rgba[i*4+k] = coarse[j*4+k];
    }
    for (let pass=0;pass<6;pass++) {
        for (let n=0;n<w*h;n++) {
            const i = pass%2 ? w*h-1-n : n;
            if (!holes[i]) continue;
            const left = i%w ? i-1 : i, right = (i+1)%w ? i+1 : i;
            const above = i<w ? i : i-w, below = i+w >= w*h ? i : i+w;
            for (let k=0;k<4;k++) {
                rgba[4*i+k] = (rgba[4*left+k]+rgba[4*right+k]+rgba[4*above+k]+rgba[4*below+k])/4;
            }
        }
    }
}

function repair(ctx,{strokes,sample},scale,source) {
    const {width,height} = source;
    let x=width,y=height,right=0,bottom=0;
    for (const stroke of strokes) for (const p of stroke.points) {
        const pad = stroke.size*.5+Math.min(190,stroke.size*.9+26);
        x=Math.min(x,(p.x-pad)*scale);
        y=Math.min(y,(p.y-pad)*scale);
        right=Math.max(right,(p.x+pad)*scale);
        bottom=Math.max(bottom,(p.y+pad)*scale);
    }
    x=Math.max(0,Math.floor(x));
    y=Math.max(0,Math.floor(y));
    const w=Math.min(width,Math.ceil(right))-x, h=Math.min(height,Math.ceil(bottom))-y;
    if (w<1 || h<1) return;
    const mask = canvasOf(w,h);
    const brush = mask.getContext('2d');
    paintMask(brush,strokes,scale,x,y);
    // Bound the solver's work on large photos. Composite back only under
    // the original full-resolution mask, preserving every outside pixel.
    const factor = Math.min(1,Math.sqrt(1000000/(w*h)));
    const W=Math.max(1,Math.round(w*factor)), H=Math.max(1,Math.round(h*factor));
    const patch=canvasOf(W,H);
    const pc=patch.getContext('2d',{willReadFrequently:true});
    const covered=new Uint8Array(W*H);
    // Conservative reduction: a one-pixel mark must not vanish when the
    // photo is larger than the solver's budget. Select the matching nearest
    // sample so neighbouring colours cannot contain any part of the object.
    for (let row=0;row<h;row+=128) {
        const rows=Math.min(128,h-row);
        const alpha=brush.getImageData(0,row,w,rows).data;
        for(let v=0;v<rows;v++) {
            const line=Math.floor((row+v+.5)*H/h)*W;
            for(let u=0;u<w;u++) if(alpha[(v*w+u)*4+3]) covered[line+Math.floor((u+.5)*W/w)]=1;
        }
    }
    pc.imageSmoothingEnabled=false;
    pc.drawImage(source,x,y,w,h,0,0,W,H);
    const pixels=pc.getImageData(0,0,W,H);
    if(sample) {
        const first=strokes[0].points[0];
        const dx=Math.round((sample.x-first.x)*scale),dy=Math.round((sample.y-first.y)*scale);
        const sx=Math.round(dx*W/w),sy=Math.round(dy*H/h);
        for(let i=0;i<covered.length;i++) if(covered[i]) {
            const u=i%W+sx,v=Math.floor(i/W)+sy;
            if(x+dx+i%W*w/W<0 || y+dy+Math.floor(i/W)*h/H<0 ||
                x+dx+(i%W+1)*w/W>width || y+dy+(Math.floor(i/W)+1)*h/H>height ||
                (u>=0&&v>=0&&u<W&&v<H&&covered[v*W+u])) {
                mask.width=patch.width=0;
                throw new Error('Choisissez une zone de référence plus éloignée de l’objet et des bords.');
            }
        }
        pc.clearRect(0,0,W,H);
        pc.drawImage(source,x+dx,y+dy,w,h,0,0,W,H);
        transplant(pixels,pc.getImageData(0,0,W,H),W,H,covered);
    } else if (!reconstruct(pixels.data,W,H,covered)) throw new Error('Laissez un peu de fond visible autour de l’objet.');
    pc.putImageData(pixels,0,0);
    // Replace the selected alpha as well as RGB. Drawing transparent
    // neighbourhoods over the object would leave the object visible.
    ctx.save();
    ctx.scale(ctx.canvas.width/width,ctx.canvas.height/height);
    ctx.globalCompositeOperation='destination-out';
    ctx.drawImage(mask,x,y);
    brush.globalCompositeOperation = 'source-in';
    brush.drawImage(patch,0,0,w,h);
    ctx.globalCompositeOperation='lighter';
    ctx.drawImage(mask,x,y);
    ctx.restore();
    patch.width=mask.width=0;
}

// Separable running sums avoid browser-specific Canvas filter support.
function blurAxis(src,dst,length,lines,step,stride,radius) {
    for (let line=0;line<lines;line++) for (let c=0;c<4;c++) {
        const base=line*stride+c;
        let sum=src[base]*radius;
        for (let t=0;t<=radius;t++) sum+=src[base+Math.min(t,length-1)*step];
        for (let t=0;t<length;t++) {
            dst[base+t*step]=sum/(2*radius+1);
            sum+=src[base+Math.min(t+radius+1,length-1)*step]-src[base+Math.max(t-radius,0)*step];
        }
    }
}

export function obscure({data,width:w,height:h},amount,pixelate) {
    if (!pixelate) {
        const tmp=new Uint8ClampedArray(data.length);
        for (let pass=0;pass<2;pass++) {
            blurAxis(data,tmp,w,h,4,w*4,amount);
            blurAxis(tmp,data,h,w,w*4,4,amount);
        }
        return;
    }
    for (let y=0;y<h;y+=amount) for (let x=0;x<w;x+=amount) {
        const right=Math.min(x+amount,w), bottom=Math.min(y+amount,h);
        let r=0,g=0,b=0,a=0;
        for (let row=y;row<bottom;row++) for (let col=x;col<right;col++) {
            const i=4*(row*w+col);
            r+=data[i]; g+=data[i+1]; b+=data[i+2]; a+=data[i+3];
        }
        const n=(bottom-y)*(right-x);
        for (let row=y;row<bottom;row++) for (let col=x;col<right;col++) {
            const i=4*(row*w+col);
            data[i]=r/n; data[i+1]=g/n; data[i+2]=b/n; data[i+3]=a/n;
        }
    }
}

export function adjust(data,{light,contrast,saturation}) {
    const gain=1+contrast/100, chroma=1+saturation/100;
    for (let i=0;i<data.length;i+=4) {
        const gray=.2126*data[i]+.7152*data[i+1]+.0722*data[i+2];
        for (let k=i;k<i+3;k++) {
            data[k]=(gray+(data[k]-gray)*chroma-127.5)*gain+127.5+light*1.275;
        }
    }
}

export function applyEffect(canvas,edit,source=canvas) {
    const ctx = canvas.getContext('2d',{willReadFrequently:true});
    const scale=canvas.width/edit.width;
    if (edit.type === 'cutout') cutout(ctx,edit,scale);
    else if (edit.type === 'repair') repair(ctx,edit,source.width/edit.width,source);
    else if (edit.type === 'adjust') {
        grade(ctx,edit,adjust);
    } else {
        const x=Math.floor(edit.box.x*scale),y=Math.floor(edit.box.y*scale);
        const w=Math.min(canvas.width-x,Math.max(1,Math.round(edit.box.w*scale)));
        const h=Math.min(canvas.height-y,Math.max(1,Math.round(edit.box.h*scale)));
        if (w<1 || h<1) return;
        const pixels=ctx.getImageData(x,y,w,h);
        obscure(pixels,Math.max(2,Math.round(edit.strength*scale)),edit.type==='mosaic');
        ctx.putImageData(pixels,x,y);
    }
}
