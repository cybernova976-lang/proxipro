import {removeBand} from './photo-canvas.js';
import {anchored,point,local,paintObject} from './photo-vectors.js';

// Layer geometry is relative to the photo, independent of CSS and zoom.
// Each command in history contains just the delta or the imported image.
const identity = [1,0,0,1,0,0];
const list = ({a,b,c,d,e,f}) => [a,b,c,d,e,f];

export function bounds(layer) {
    const {w,h,matrix:[a,b,c,d,x,y]}=layer;
    const dx=a*w+c*h, dy=b*w+d*h;
    return {x:x+Math.min(0,dx),y:y+Math.min(0,dy),w:Math.abs(dx),h:Math.abs(dy)};
}

function geometry(change,w,h) {
    const m = new DOMMatrix();
    switch (change.type) {
        case 'left': return m.translate(0,w).rotate(-90);
        case 'right': return m.translate(h,0).rotate(90);
        case 'flipX': return m.translate(w,0).scale(-1,1);
        case 'flipY': return m.translate(0,h).scale(1,-1);
        case 'resize': return m.scale(change.width/w,change.height/h);
        case 'frame': return m.translate(change.pad,change.pad);
        case 'crop': return m.translate(-change.box.x,-change.box.y);
        default: throw new Error('Transformation inconnue');
    }
}

export function paintLayer(ctx,layer,base) {
    if (!layer.visible || !layer.opacity) return;
    ctx.save();
    ctx.transform(...layer.matrix);
    ctx.globalAlpha=layer.opacity;
    const {w,h}=layer;
    if (layer.kind==='annotation') paintObject(ctx,layer,base);
    else if (layer.kind === 'label') {
        const lines=layer.text.split('\n');
        const font = size => (layer.bold ? 'bold ' : '')+size+'px Arial, sans-serif';
        // Fit all lines uniformly. Canvas's maxWidth alone would stretch
        // individual letters when the user replaces a short title.
        ctx.font=font(100);
        const widest=Math.max(1,...lines.map(line=>ctx.measureText(line).width));
        ctx.font=font(Math.max(1,Math.min(h/lines.length*.8,w*100/widest)));
        ctx.fillStyle=layer.color;
        ctx.textBaseline='middle';
        ctx.textAlign=layer.align || 'center';
        const x=ctx.textAlign==='left' ? 0 : w/2;
        lines.forEach((text,i) => ctx.fillText(text,x,(i+.5)*h/lines.length,w));
    } else if (layer.image) {
        ctx.imageSmoothingQuality='high';
        ctx.drawImage(layer.image,0,0,w,h);
    }
    ctx.restore();
}

export const placedLayer = (kind,x,y,w,h,props={}) => ({
    kind,w,h,visible:true,opacity:1,scale:100,matrix:[1,0,0,1,x,y],...props,
});

export function layerStack(ink,paintMark,corrected,proxy) {
    let layers=[];
    const drawing = id => layers.find(l => l.id===id && l.kind==='draw');
    function release(layer) {
        if (layer.kind === 'draw' && layer.image) {
            layer.image.width=layer.image.height=0;
            layer.image=null;
        }
    }
    function reset(source) {
        layers.forEach(release);
        layers=[placedLayer('draw',0,0,source.width,source.height,{id:0,name:'Dessin'})];
        ink.hidden=true;
        ink.width=ink.height=0;
    }
    let reduced=false;
    function compose(source,preview) {
        // Only transient gestures use the proxy. The saved stack, picker,
        // comparison and export always consume the native-resolution ink.
        const small=proxy && preview && source.width*source.height>3000000;
        if(!small && reduced) {
            proxy.hidden=true;
            proxy.width=proxy.height=0;
            ink.style.visibility='';
            reduced=false;
        }
        if (!preview && !layers.some(l => l.kind!=='draw' || l.image)) {
            if (ink.width) ink.getContext('2d').clearRect(0,0,ink.width,ink.height);
            ink.hidden=true;
            return;
        }
        const dest=small?proxy:ink;
        const ratio=small?Math.min(1,1800/Math.max(source.width,source.height)):1;
        const w=Math.max(1,Math.round(source.width*ratio)),h=Math.max(1,Math.round(source.height*ratio));
        if(dest.width!==w || dest.height!==h) {
            dest.width=w;
            dest.height=h;
        }
        if(small) {
            reduced=true;
            ink.style.visibility='hidden';
        }
        // Keep compositing stable when inspecting pixels (picker, export,
        // save) would otherwise switch the canvas between GPU and CPU.
        const ctx=dest.getContext('2d',{willReadFrequently:true});
        ctx.save();
        ctx.clearRect(0,0,w,h);
        ctx.scale(w/source.width,h/source.height);
        let photo;
        const paint=item=>{
            if(item.art?.tool!=='lens' || !item.visible) return paintLayer(ctx,item);
            photo ??= corrected?.() || source;
            // "below" is sampled before any pixels of this loupe are drawn.
            paintLayer(ctx,item,{photo,below:dest});
        };
        const set=Array.isArray(preview)?new Map(preview.map(l=>[l.id,l])):null;
        for (const layer of layers) paint(set?.get(layer.id) || (preview?.id===layer.id ? preview : layer));
        if(preview?.id===-1) paint(preview);
        if(photo && photo!==source) photo.width=photo.height=0;
        ctx.restore();
        dest.hidden=false;
    }
    function change({add,template,restore,id,patch,remove,shift,batch}) {
        if(batch) {
            for(const step of batch) change(step);
            return;
        }
        if (restore) {
            // The baseline in history is immutable. A brush stroke, clear,
            // transform or undo may mutate a drawing but never the snapshot.
            layers.forEach(release);
            layers=restore.map(item=>{
                if (item.kind!=='draw' || !item.image) return {...item};
                const image=document.createElement('canvas');
                image.width=item.image.width;
                image.height=item.image.height;
                image.getContext('2d').drawImage(item.image,0,0);
                return {...item,image};
            });
            return;
        }
        if (add) {
            for (const layer of add) layers.push({...layer});
            // Keep the default drawing surface above template photography.
            if (template) layers.push(layers.shift());
            return;
        }
        const index=layers.findIndex(l=>l.id===id);
        if (index<0) return;
        if (remove) release(layers.splice(index,1)[0]);
        else if (shift) layers.splice(index+shift,0,layers.splice(index,1)[0]);
        else layers[index]={...layers[index],...patch};
    }
    function applyMark(mark,source) {
        const layer=drawing(mark.layerId ?? 0);
        if (mark.tool==='clear') { release(layer); return; }
        // Rebase a moved drawing before appending marks in the new coordinates.
        if (!layer.image || layer.matrix.some((n,i)=>n!==identity[i])) {
            const canvas=document.createElement('canvas');
            canvas.width=source.width;
            canvas.height=source.height;
            if (layer.image) {
                paintLayer(canvas.getContext('2d'),{...layer,visible:true,opacity:1});
                release(layer);
            }
            Object.assign(layer,{image:canvas,w:canvas.width,h:canvas.height,matrix:identity,scale:100});
        }
        layer.visible=true;
        if (!layer.opacity) layer.opacity=1;
        paintMark(layer.image.getContext('2d'),mark);
    }
    function transform(change,source) {
        if(change.type==='band') {
            const {axis,pos,count,width,height}=change;
            const slide=new DOMMatrix().translate(axis==='x'?-count:0,axis==='y'?-count:0);
            for(const layer of layers) {
                if(layer.kind==='draw') {
                    if(layer.image) {
                        const full=document.createElement('canvas'),image=document.createElement('canvas');
                        full.width=source.width;full.height=source.height;
                        paintLayer(full.getContext('2d'),{...layer,visible:true,opacity:1});
                        image.width=width;image.height=height;
                        removeBand(image.getContext('2d'),full,change);
                        full.width=full.height=0;
                        release(layer);
                        layer.image=image;
                    }
                    Object.assign(layer,{matrix:identity,w:width,h:height,scale:100});
                } else {
                    const pin=layer.art && anchored(layer.art.tool)?point(layer.matrix,layer.art.points[0]):null;
                    if(bounds(layer)[axis]>=pos+count) layer.matrix=list(slide.multiply(new DOMMatrix(layer.matrix)));
                    if(pin) {
                        if(pin[axis]>=pos+count) pin[axis]-=count;
                        const {x,y}=local(layer,pin);
                        layer.art={...layer.art,points:[{x,y}]};
                    }
                }
            }
            return;
        }
        const m=geometry(change,source.width,source.height);
        for (const layer of layers) layer.matrix=list(m.multiply(new DOMMatrix(layer.matrix)));
    }
    return {reset,compose,change,applyMark,transform,drawing,
        get items() { return layers; }};
}
