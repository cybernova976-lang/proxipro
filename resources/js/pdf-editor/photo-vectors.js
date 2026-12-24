// Coordinates are in the layer's local image pixels. A resize, crop or mirror
// of the document changes the parent matrix, never the editable vertices.
export const tools={
    arrow:'Flèche',line:'Trait',rect:'Cadre',ellipse:'Ellipse',triangle:'Triangle',
    polygon:'Polygone',brace:'Accolade',highlight:'Surlignage',bubble:'Bulle',step:'Étape',lens:'Loupe'
};
export const fonts={sans:'Arial',serif:'Georgia',round:'Trebuchet MS',mono:'Courier New',script:'Segoe Print'};
export const segmented=tool=>['arrow','line','polygon'].includes(tool);
export const anchored=tool=>['bubble','lens'].includes(tool);
export const closed=tool=>['rect','ellipse','triangle','polygon'].includes(tool);
export const variants={
    arrow:{taper:'Effilée',solid:'Pleine',open:'Simple',double:'Double',curve:'Courbe',fade:'Dégradée'},
    line:{plain:'Continue',dash:'Pointillée'},
    rect:{plain:'Droit',round:'Arrondi',dash:'Pointillé'},
    bubble:{round:'Arrondie',plain:'Carrée',outline:'Contour',label:'Étiquette'},
    step:{round:'Ronde',plain:'Carrée',pin:'Repère'},
    lens:{round:'Ronde',plain:'Rectangle'},
    brace:{plain:'Gauche',right:'Droite',up:'Haut',down:'Bas'},
};
export const variantNames=tool=>variants[tool]||{plain:'Continu',dash:'Pointillé'};
// Older projects encoded the dash pattern as an arrow shape.
export const arrowStyle=art=>art.variant==='dash'?{variant:'open',pattern:'dash'}:{variant:art.variant,pattern:art.pattern??'solid'};
export const point=(m,p)=>new DOMMatrix(m).transformPoint(p);
export const local=(layer,p)=>new DOMMatrix(layer.matrix).inverse().transformPoint(p);
export const matrix=({a,b,c,d,e,f})=>[a,b,c,d,e,f];
const shift=(l,x,y)=>matrix(new DOMMatrix(l.matrix).translate(x,y));
export function boxFor(points) {
    const x=points.map(p=>p.x),y=points.map(p=>p.y);
    const left=Math.min(...x),top=Math.min(...y);
    return {x:left,y:top,w:Math.max(1,Math.max(...x)-left),h:Math.max(1,Math.max(...y)-top)};
}
export function geometry(layer,points) {
    const {x,y,w,h}=boxFor(points);
    const vertices=points.map(p=>({x:p.x-x,y:p.y-y}));
    return {matrix:shift(layer,x,y),w,h,art:{...layer.art,points:vertices}};
}
export function translateObject(layer,dx,dy,fixed=true) {
    const m=matrix(new DOMMatrix().translate(dx,dy).multiply(new DOMMatrix(layer.matrix)));
    if(!fixed || !anchored(layer.art.tool)) return {matrix:m};
    const p=local({matrix:m},point(layer.matrix,layer.art.points[0]));
    return {matrix:m,art:{...layer.art,points:[{x:p.x,y:p.y}]}};
}
export function handles({w,h,art:{tool,points,variant}}) {
    if(segmented(tool)) return points.map((p,i)=>({...p,key:String(i)}));
    const a=tool==='step' ? [{x:w,y:h,key:'se'}] : [
        {x:0,y:0,key:'nw'},{x:w,y:0,key:'ne'},{x:0,y:h,key:'sw'},{x:w,y:h,key:'se'}];
    if(tool==='bubble') a.push({x:w/2,y:0,key:'n'},{x:w/2,y:h,key:'s'},
        {x:0,y:h/2,key:'w'},{x:w,y:h/2,key:'e'});
    if(anchored(tool) && variant!=='label') a.push({...points[0],key:'pin'});
    return a;
}
export function resizeObject(layer,key,p) {
    const q=local(layer,p),{art,w,h}=layer;
    if(key==='pin') return {art:{...art,points:[{x:q.x,y:q.y}]}};
    if(segmented(art.tool)) return geometry(layer,art.points.map((v,i)=>String(i)===key?q:v));
    const west=key.includes('w'),north=key.includes('n');
    const width=key==='n'||key==='s'?w:Math.min(8192,Math.max(8,west?w-q.x:q.x));
    const height=key==='w'||key==='e'?h:Math.min(8192,Math.max(8,north?h-q.y:q.y));
    if(art.tool==='step' && !layer.text) {
        const side=Math.max(width,height);
        return {w:side,h:side};
    }
    const x=west?w-width:0,y=north?h-height:0;
    const patch={w:width,h:height,matrix:shift(layer,x,y)};
    if(anchored(art.tool)) patch.art={...art,points:[{x:art.points[0].x-x,y:art.points[0].y-y}]};
    return patch;
}
export function makeObject(art,a,b,vertices,unit=1) {
    const layer={kind:'annotation',w:1,h:1,scale:100,opacity:1,visible:true,matrix:[1,0,0,1,0,0],
        name:tools[art.tool],text:'',art:{...art,points:[]}};
    if(segmented(art.tool)) return {...layer,...geometry(layer,vertices||[a,b])};
    const {x,y,w,h}=boxFor([a,b]);
    Object.assign(layer,{matrix:[1,0,0,1,x,y],w,h});
    if(anchored(art.tool)) layer.art.points=[{x:w*.77,y:h+unit*55}];
    return layer;
}
function arrowPath(path,art,tips=path) {
    const {points:[a,b],variant,size}=art;
    const dx=b.x-a.x,dy=b.y-a.y,len=Math.hypot(dx,dy);
    if(len<.1) return;
    const angle=Math.atan2(dy,dx),head=Math.min(len*.32,size*4.4);
    if(['taper','fade','solid'].includes(variant)) {
        const half=variant==='solid'?size*.62:0;
        const neck=Math.min(head*.22,size);
        const base=len-head,join=variant==='taper'?base+head*.2:base;
        const shape=new Path2D();
        shape.moveTo(0,-half);
        shape.lineTo(join,-neck);
        shape.lineTo(base,-head*.52);
        shape.lineTo(len,0);
        shape.lineTo(base,head*.52);
        shape.lineTo(join,neck);
        shape.lineTo(0,half);
        shape.closePath();
        path.addPath(shape,new DOMMatrix().translate(a.x,a.y).rotate(angle*180/Math.PI));
        return;
    }
    const mid={x:(a.x+b.x)/2+dy*.32,y:(a.y+b.y)/2-dx*.32};
    path.moveTo(a.x,a.y);
    if(variant==='curve') path.quadraticCurveTo(mid.x,mid.y,b.x,b.y);
    else path.lineTo(b.x,b.y);
    const tip=(p,t)=> {
        for(const sign of [-1,1]) {
            tips.moveTo(p.x,p.y);
            tips.lineTo(p.x-head*Math.cos(t+sign*.55),p.y-head*Math.sin(t+sign*.55));
        }
    };
    tip(b,variant==='curve'?Math.atan2(b.y-mid.y,b.x-mid.x):angle);
    if(variant==='double') tip(a,angle+Math.PI);
}
// The arrowhead stays continuous even on a dashed or dotted shaft.
function paintArrow(ctx,path,art) {
    const {pattern,variant}=arrowStyle(art);
    const {size,points:[a,b]}=art;
    const filled=['taper','solid','fade'].includes(variant);
    if(pattern==='solid') return filled?ctx.fill(path):ctx.stroke(path);
    if(!filled) {
        const shaft=new Path2D(),tips=new Path2D();
        arrowPath(shaft,art,tips);
        ctx.setLineDash(pattern==='dot'?[0,size*2.15]:[size*2.7,size*2.2]);
        ctx.stroke(shaft);
        ctx.setLineDash([]);
        ctx.stroke(tips);
        return;
    }
    const length=Math.hypot(b.x-a.x,b.y-a.y);
    const head=Math.min(length*.32,size*4.4),end=length-head;
    if(end<2*size) return ctx.fill(path);
    const mask=new Path2D();
    const spacing=Math.max(size*(pattern==='dot'?2.7:5),end/1024);
    for(let x=end-spacing;x>=0;x-=spacing) {
        if(pattern==='dot') { mask.moveTo(x+2*size,0);mask.arc(x+size,0,size,0,Math.PI*2); }
        else mask.rect(x,-size,size*3,2*size);
        mask.closePath();
    }
    mask.rect(end-size,-head,head+size*2,2*head);
    const clip=new Path2D();
    clip.addPath(mask,new DOMMatrix().translate(a.x,a.y).rotate(Math.atan2(b.y-a.y,b.x-a.x)*180/Math.PI));
    ctx.save();
    ctx.clip(clip);
    ctx.fill(path);
    ctx.restore();
}

// Trace a single perimeter, including the pointer. An outline or translucent
// fill must have no seam across the base, whichever edge the pointer crosses.
function bubblePath(path,w,h,art) {
    const p=art.points[0],x=p.x-w/2,y=p.y-h/2;
    const radius=art.variant==='round'?Math.min(w,h)*.18:0;
    if(art.variant==='label'||(Math.abs(x)<=w/2&&Math.abs(y)<=h/2)) {
        path.roundRect(0,0,w,h,radius);
        return;
    }
    const vertical=Math.abs(x)*h>Math.abs(y)*w;
    const edge=vertical?(x>0?1:3):(y>0?2:0);
    const k=vertical?w/(2*Math.abs(x)):h/(2*Math.abs(y));
    const length=vertical?h:w,half=Math.min(length*.11,Math.min(w,h)*.25);
    const center=Math.max(radius+half,Math.min(length-radius-half,length/2+(vertical?y:x)*k));
    const corners=[[0,0],[w,0],[w,h],[0,h]];
    path.moveTo(radius,0);
    for(let i=0;i<4;i++) {
        const [cx,cy]=corners[(i+1)%4],[nx,ny]=corners[(i+2)%4];
        if(edge===i) {
            const d=i<2?half:-half;
            path.lineTo(vertical?cx:center-d,vertical?center-d:cy);
            path.lineTo(p.x,p.y);
            path.lineTo(vertical?cx:center+d,vertical?center+d:cy);
        }
        path.arcTo(cx,cy,nx,ny,radius);
    }
    path.closePath();
}
export function outline({w,h,art}) {
    const path=new Path2D(),{points,tool,variant}=art;
    if(tool==='arrow') arrowPath(path,art);
    else if(tool==='bubble') bubblePath(path,w,h,art);
    else if(tool==='line'||tool==='polygon') {
        for(const p of points) path.lineTo(p.x,p.y);
        if(tool==='polygon') path.closePath();
    } else if(tool==='brace') {
        const horizontal=['up','down'].includes(variant);
        const W=horizontal?h:w,H=horizontal?w:h;
        const curve=new Path2D();
        curve.moveTo(W,0);
        curve.bezierCurveTo(0,0,W,H*.48,0,H*.5);
        curve.bezierCurveTo(W,H*.52,0,H,W,H);
        const tr=horizontal?new DOMMatrix([0,1,1,0,0,0]):new DOMMatrix();
        if(['right','down'].includes(variant)) tr.translateSelf(W,0).scaleSelf(-1,1);
        path.addPath(curve,tr);
    } else if(tool==='triangle') {
        path.moveTo(w/2,0);path.lineTo(w,h);path.lineTo(0,h);path.closePath();
    } else if(tool==='ellipse'||(tool==='lens'&&variant==='round')) path.ellipse(w/2,h/2,w/2,h/2,0,0,Math.PI*2);
    else path.roundRect(0,0,w,h,variant==='round'?Math.min(w,h)*.18:0);
    return path;
}
export function hitObject(ctx,layer,p,tolerance) {
    if(!layer.visible || !layer.opacity) return false;
    const q=local(layer,p),{w,h,art,matrix:[a,b,c,d]}=layer;
    if(!Number.isFinite(q.x+q.y)) return false;
    const path=outline(layer);
    ctx.save();
    ctx.resetTransform();
    ctx.lineWidth=art.size+2*tolerance/Math.max(.01,Math.min(Math.hypot(a,b),Math.hypot(c,d)));
    ctx.lineCap=ctx.lineJoin='round';
    const hit=ctx.isPointInStroke(path,q.x,q.y) ||
        ((art.fill || ['step','lens','bubble','highlight','arrow'].includes(art.tool)) && ctx.isPointInPath(path,q.x,q.y));
    ctx.restore();
    return hit;
}

// Keep line breaks and fit the whole caption, including long unbroken words.
export function caption(ctx,text,art,w,h) {
    const {bold,italic,font,fontSize,align}=art;
    const family='"'+fonts[font]+'", sans-serif';
    const weight=bold?'700':'400',style=italic?'italic':'normal';
    const pad=Math.min(w*.1,h*.14,Math.max(3,fontSize*.4)),room=Math.max(1,w-2*pad);
    let lines,size=fontSize;
    for(;;) {
        ctx.font=style+' '+weight+' '+size+'px '+family;
        lines=[];
        for(const row of text.split('\n')) {
            let line='';
            for(const word of row.split(/(\s+)/)) {
                if(line && ctx.measureText(line+word).width>room) {
                    lines.push(line.trimEnd());
                    line='';
                }
                if(ctx.measureText(word).width>room) {
                    for(const ch of word) {
                        if(line && ctx.measureText(line+ch).width>room) {
                            lines.push(line);
                            line='';
                        }
                        line+=ch;
                    }
                } else line+=line ? word : word.trimStart();
            }
            lines.push(line);
        }
        if(size<=1 || lines.length*size*1.22<=h-2*pad) break;
        size=Math.max(1,Math.floor(size*.91));
    }
    const leading=size*1.22;
    return {size,lines,leading,align,style,family,weight,pad};
}
function write(ctx,text,art,w,h) {
    if(!text) return;
    const {lines,size,leading,pad,align}=caption(ctx,text,art,w,h);
    ctx.textAlign=align;
    ctx.textBaseline='middle';
    ctx.fillStyle=art.ink;
    const x=align==='left'?pad:align==='right'?w-pad:w/2;
    ctx.save();
    ctx.beginPath();ctx.rect(0,0,w,h);ctx.clip();
    if(art.glow) {ctx.shadowColor=art.glowColor;ctx.shadowBlur=art.glow;}
    lines.forEach((s,i)=>{
        const y=h/2+(i-(lines.length-1)/2)*leading;
        if(art.halo) {
            ctx.lineWidth=2*art.halo;
            ctx.strokeStyle=art.glowColor;
            ctx.strokeText(s,x,y);
        }
        ctx.fillText(s,x,y);
        if(art.underline) {
            const len=ctx.measureText(s).width;
            ctx.fillRect(x-(align==='center'?len/2:align==='right'?len:0),y+size*.43,len,Math.max(1,size*.06));
        }
    });
    ctx.restore();
}
function bubble(ctx,{w,h,art,text},path) {
    const border=art.variant==='outline';
    ctx.save();
    ctx.fillStyle=border?'#ffffff':art.color;
    ctx.globalAlpha*=(art.fillOpacity??100)/100;
    ctx.fill(path);
    ctx.restore();
    ctx.shadowColor='transparent';
    if(border) ctx.stroke(path);
    write(ctx,text,art,w,h);
}
function step(ctx,{w,h,art,text}) {
    const side=Math.min(w,h),r=side*.47;
    ctx.beginPath();
    if(art.variant==='plain') ctx.roundRect(0,0,side,side,r*.3);
    else {
        ctx.arc(side/2,h/2,r,0,Math.PI*2);
        if(art.variant==='pin') {
            ctx.moveTo(side*.2,h/2+r*.6);ctx.lineTo(side/2,h/2+r*1.35);ctx.lineTo(side*.8,h/2+r*.6);
        }
    }
    ctx.fill();
    ctx.shadowColor='transparent';
    write(ctx,String(art.number),{...art,fontSize:Math.min(480,side*.54),align:'center',bold:true},side,h);
    if(text && w>side) {
        ctx.translate(side*.97,0);
        ctx.beginPath();ctx.roundRect(0,h*.09,w-side,h*.82,r*.22);
        ctx.fillStyle=art.color;ctx.fill();
        write(ctx,text,art,w-side,h);
    }
}
function lens(ctx,layer,path,base) {
    const {art,w,h}=layer,p=art.points[0];
    const x=w/2,y=h/2;
    if(base) {
        // Copy only the already rendered lower layers. Reading the destination
        // after drawing the rim would recursively magnify the loupe itself.
        ctx.save();
        ctx.clip(path);
        const inv=new DOMMatrix(layer.matrix).inverse();
        ctx.translate(x,y);ctx.scale(art.zoom,art.zoom);ctx.translate(-p.x,-p.y);
        ctx.transform(...matrix(inv));
        ctx.drawImage(base.photo,0,0);
        if(base.below) ctx.drawImage(base.below,0,0,base.photo.width,base.photo.height);
        ctx.restore();
    }
    // Clip the connector to the exterior of the lens.
    const outside=new Path2D(path);
    outside.rect(-1e7,-1e7,2e7,2e7);
    ctx.save();ctx.clip(outside,'evenodd');
    ctx.beginPath();ctx.moveTo(p.x,p.y);ctx.lineTo(x,y);ctx.stroke();
    ctx.beginPath();ctx.arc(p.x,p.y,Math.max(3,art.size),0,Math.PI*2);ctx.fill();
    ctx.restore();
    ctx.stroke(path);
}
export function paintObject(ctx,layer,base) {
    const {art}=layer,{tool,variant,color,size,shadow}=art,path=outline(layer);
    ctx.lineJoin=ctx.lineCap='round';
    ctx.lineWidth=size;ctx.strokeStyle=ctx.fillStyle=color;
    if(art.focus && (tool==='rect'||tool==='ellipse')) {
        const mask=new Path2D(path);
        mask.rect(-1e7,-1e7,2e7,2e7);
        ctx.save();
        ctx.fillStyle='#070d1d';
        ctx.globalAlpha*=art.focus/100;
        ctx.fill(mask,'evenodd');
        ctx.restore();
    }
    const fade=tool==='arrow'&&variant==='fade';
    if(art.gradient || fade) {
        const [a,b]=['arrow','line'].includes(tool)?art.points:[{x:0,y:0},{x:layer.w,y:layer.h}];
        const gradient=ctx.createLinearGradient(a.x,a.y,b.x,b.y);
        gradient.addColorStop(0,fade?color+'22':color);
        gradient.addColorStop(fade ? .82:1,art.gradient?art.endColor:color);
        ctx.strokeStyle=ctx.fillStyle=gradient;
    }
    if(shadow) {
        ctx.shadowBlur=shadow;ctx.shadowOffsetY=shadow*.36;ctx.shadowColor='rgba(15,23,42,.48)';
    }
    if(tool==='arrow') return paintArrow(ctx,path,art);
    if(variant==='dash') ctx.setLineDash([size*2.7,size*2.2]);
    if(tool==='bubble') return bubble(ctx,layer,path);
    if(tool==='step') return step(ctx,layer);
    if(tool==='lens') return lens(ctx,layer,path,base);
    if(tool==='highlight'||(closed(tool)&&art.fill)) ctx.fill(path);
    else ctx.stroke(path);
}
