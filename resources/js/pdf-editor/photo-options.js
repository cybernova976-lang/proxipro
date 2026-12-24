// Keep one set of controls (and one focus order) in both layouts.
export function attachOptions(panel) {
    const editor=panel.closest('#editor');
    const inspector=panel.closest('#photo-panel');
    const toggle=panel.querySelector('#art-detach');
    const heading=panel.querySelector('#art-heading');
    const narrow=matchMedia('(max-width:820px)');
    let drag;
    const floating=()=>editor.classList.contains('art-floating');
    function move(x,y) {
        const {offsetWidth:w,offsetHeight:h}=inspector;
        if(!w||!h) return;
        inspector.style.setProperty('--art-x',Math.max(8,Math.min(x,innerWidth-w-12))+'px');
        inspector.style.setProperty('--art-y',Math.max(8,Math.min(y,innerHeight-h-12))+'px');
    }
    function dock(detach=false) {
        drag=null;
        editor.classList.toggle('art-floating',detach);
        toggle.setAttribute('aria-pressed',String(detach));
        toggle.title=detach?'Rattacher au volet droit':'Détacher les réglages';
        toggle.setAttribute('aria-label',toggle.title);
        heading.title=detach?'Glisser pour déplacer les réglages':'';
        if(detach) {
            const box=editor.querySelector('#scroll').getBoundingClientRect();
            const grips=Array.from(editor.querySelectorAll('#art-handles [data-grip]'),el=>el.getBoundingClientRect());
            const left=Math.min(box.right,...grips.map(g=>g.left));
            const right=Math.max(box.left,...grips.map(g=>g.right));
            // Use the freer side of the canvas and leave the toolbar reachable.
            const onLeft=grips.length && left-box.left>box.right-right;
            move(onLeft?box.left+10:box.right-inspector.offsetWidth-10,Math.max(12,box.top+10));
        }
    }
    toggle.onclick=()=>dock(!floating()&&!narrow.matches);
    heading.onpointerdown=e=>{
        if(!floating()||e.button!==0||e.target.closest('button')) return;
        e.preventDefault();
        heading.setPointerCapture(e.pointerId);
        const box=inspector.getBoundingClientRect();
        drag={id:e.pointerId,x:e.clientX-box.left,y:e.clientY-box.top};
    };
    heading.onpointermove=e=>{
        if(drag?.id===e.pointerId) move(e.clientX-drag.x,e.clientY-drag.y);
    };
    heading.onlostpointercapture=()=>{drag=null;};
    function fit() {
        if(!floating()) return;
        if(narrow.matches) return dock();
        const box=inspector.getBoundingClientRect();
        move(box.left,box.top);
    }
    window.addEventListener('resize',fit);
    new ResizeObserver(fit).observe(inspector);
    for(const button of panel.querySelectorAll('[data-adjust]')) {
        const field=button.parentElement.querySelector('input');
        button.onclick=()=>{
            const old=field.value;
            field.stepUp(Number(button.dataset.adjust));
            if(field.value!==old) field.dispatchEvent(new Event('change',{bubbles:true}));
        };
    }
    return {dock};
}
