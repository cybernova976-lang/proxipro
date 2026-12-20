import {bounds} from './photo-stack.js';

// Work in source pixels throughout. Only the magnetic radius depends on zoom.
export function envelope(items) {
    const boxes=items.map(bounds);
    const x=Math.min(...boxes.map(b=>b.x)), y=Math.min(...boxes.map(b=>b.y));
    return {x,y,w:Math.max(...boxes.map(b=>b.x+b.w))-x,h:Math.max(...boxes.map(b=>b.y+b.h))-y};
}
function axis(start,size,extent,others,limit) {
    let best;
    const offer=(adjust,lines,gap)=>{
        if(Math.abs(adjust)<=limit && (!best || Math.abs(adjust)<Math.abs(best.adjust))) best={adjust,lines,gap};
    };
    for(const f of [0,.5,1]) offer((extent-size)*f-start,[extent*f]);
    const aligned=others.filter(o=>o.overlap);
    for(const a of aligned) for(const b of aligned) {
        if(a.end>=b.start) continue;
        const space=b.start-a.end;
        // Insert between two neighbours or repeat their spacing.
        if(space>size) {
            const gap=(space-size)/2;
            offer(a.end+gap-start,[a.end,a.end+gap,b.start-gap,b.start],gap);
        }
        if(b.end+space+size<=extent) offer(b.end+space-start,[a.end,b.start,b.end,b.end+space],space);
        if(a.start-space-size>=0) offer(a.start-space-size-start,[a.start-space,a.start,a.end,b.start],space);
    }
    for(const box of others) {
        const mid=(box.start+box.end)/2;
        offer(mid-(start+size/2),[mid]);
        for(const target of [box.start,box.end]) {
            offer(target-start,[target]);
            offer(target-start-size,[target]);
        }
    }
    return best;
}
export function alignment(moving,others,{width,height},radius) {
    const {x,y,w,h}=moving;
    const ax=axis(x,w,width,others.map(b=>({start:b.x,end:b.x+b.w,overlap:b.y<y+h&&b.y+b.h>y})),radius);
    const ay=axis(y,h,height,others.map(b=>({start:b.y,end:b.y+b.h,overlap:b.x<x+w&&b.x+b.w>x})),radius);
    return {x:ax?.adjust||0,y:ay?.adjust||0,vertical:ax,horizontal:ay};
}
export function attachGuides(current) {
    const root=document.getElementById('photo-guides');
    const toggle=document.getElementById('photo-magnet');
    const clear=()=>root.replaceChildren();
    toggle.onclick=()=>{
        toggle.setAttribute('aria-pressed',String(toggle.getAttribute('aria-pressed')!=='true'));
        clear();
    };
    function snap(selected,dx,dy,free=false) {
        clear();
        if(free || toggle.getAttribute('aria-pressed')!=='true') return {dx,dy};
        const {page:{canvas},stack}=current();
        const moving=envelope(selected);
        moving.x+=dx; moving.y+=dy;
        const others=stack.items.filter(l=>l.visible && l.opacity && l.kind!=='draw' && !selected.includes(l))
            .map(bounds).filter(b=>b.x<canvas.width && b.x+b.w>0 && b.y<canvas.height && b.y+b.h>0);
        const ratio=canvas.width/Math.max(1,root.getBoundingClientRect().width);
        const result=alignment(moving,others,canvas,Math.min(5*ratio,Math.min(canvas.width,canvas.height)*.025));
        for(const [dir,side,extent] of [['vertical','left',canvas.width],['horizontal','top',canvas.height]]) {
            const hit=result[dir];
            if(!hit) continue;
            for(const pos of hit.lines) {
                const line=document.createElement('i');
                line.className=dir;
                line.style[side]=pos/extent*100+'%';
                root.append(line);
            }
            if(hit.gap!=null) {
                const label=document.createElement('b');
                label.textContent='↔ '+Math.round(hit.gap)+' px';
                if(dir==='horizontal') label.textContent='↕ '+Math.round(hit.gap)+' px';
                root.append(label);
            }
        }
        return {dx:dx+result.x,dy:dy+result.y};
    }
    return {snap,clear};
}
