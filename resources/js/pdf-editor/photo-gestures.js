// Pinch and two-finger pan share one anchor in normalized photo coordinates.
// Suppress both releases after a pinch so neither finger adds a stroke.
export function attachPhotoGestures({sheet,scroller,zoom,magnify,abort,locked}) {
    const fingers=new Map();
    let pinch;
    function geometry() {
        const [a,b]=fingers.values();
        return {x:(a.x+b.x)/2,y:(a.y+b.y)/2,length:Math.max(12,Math.hypot(a.x-b.x,a.y-b.y))};
    }
    function anchor() {
        const {x,y,length}=geometry(),b=sheet.getBoundingClientRect();
        return {u:(x-b.left)/b.width,v:(y-b.top)/b.height,length,zoom:zoom()};
    }
    function update(e) {
        if(e.pointerType!=='touch') return;
        const down=e.type==='pointerdown',move=e.type==='pointermove';
        if(down) {
            if(locked()||e.target.closest('textarea,input,button')) return;
        } else if(!fingers.has(e.pointerId)) return;
        if(down||move) fingers.set(e.pointerId,{x:e.clientX,y:e.clientY});
        else fingers.delete(e.pointerId);
        if(!pinch && fingers.size<2) return;
        e.stopImmediatePropagation();
        if(e.cancelable) e.preventDefault();
        if(!pinch) abort();
        if(down) sheet.setPointerCapture(e.pointerId);
        if(!fingers.size) pinch=null;
        else if(fingers.size>=2) {
            if(!move || !pinch) pinch=anchor();
            const p=geometry();
            magnify(pinch.zoom*p.length/pinch.length);
            const box=sheet.getBoundingClientRect();
            scroller.scrollLeft+=box.left+pinch.u*box.width-p.x;
            scroller.scrollTop+=box.top+pinch.v*box.height-p.y;
        }
    }
    for(const type of ['pointerdown','pointermove','pointerup','pointercancel']) sheet.addEventListener(type,update,true);
    // Keep ordinary single-finger page scrolling available in text mode.
    sheet.addEventListener('touchstart',e=>{
        if(pinch && e.cancelable) e.preventDefault();
    },{passive:false,capture:true});
    const reset=()=>{fingers.clear();pinch=null;};
    window.addEventListener('blur',reset);
    return reset;
}

// A small crop above the finger is enough to place a handle on a single
// pixel. Never allocate a full-resolution copy or include the loupe itself.
export function precisionLoupe(state,p,event) {
    const glass=document.getElementById('photo-precision');
    if(!p) { glass.hidden=true;return; }
    const photo=state.page.canvas,ctx=glass.getContext('2d');
    const diameter=Math.max(16,Math.min(96,photo.width/document.getElementById('sheet').clientWidth*38));
    ctx.imageSmoothingEnabled=false;
    ctx.fillStyle='#eee';ctx.fillRect(0,0,200,200);
    for(const src of [photo,state.ink]) {
        if(src.width && src.height) ctx.drawImage(src,p.x-diameter/2,p.y-diameter/2,diameter,diameter,0,0,200,200);
    }
    ctx.beginPath();
    for(const [a,b] of [[-1,0],[1,0],[0,-1],[0,1]]) {
        ctx.moveTo(100+a*7,100+b*7);ctx.lineTo(100+a*35,100+b*35);
    }
    ctx.strokeStyle='#fff';ctx.lineWidth=6;ctx.stroke();
    ctx.strokeStyle='#27236c';ctx.lineWidth=3;ctx.stroke();
    glass.hidden=false;
    glass.style.left=Math.max(5,Math.min(innerWidth-109,event.clientX-52))+'px';
    glass.style.top=(event.clientY>147?event.clientY-142:event.clientY+37)+'px';
}
