// The paper sizes remain in the document. Only the visible pages and their
// immediate neighbours need a full resolution bitmap and interactive controls.
export function continuousPages(scroll,stack,{load,draw,change,locked,canActivate=()=>true,preload=true}) {
    let pages=[], active, preview, frame, target, rendering, anchor;
    const ready=p=>p?.canvas && (!preview || p.preview);
    function placeholder(p) {
        const label=document.createElement('span');
        label.className='pf-loading';
        label.textContent='Chargement de la page '+(p.index+1)+'…';
        p.node.setAttribute('aria-busy','true');
        p.node.replaceChildren(label);
    }
    function paint(p) {
        p.node.removeAttribute('aria-busy');
        draw(p);
    }
    function activate(p) {
        if (p===active || !ready(p) || locked() || !canActivate()) return;
        const previous=active;
        previous.node.removeAttribute('id');
        active=p;
        p.node.id='pf-sheet';
        change(p);
        if (!preview) paint(previous);
    }
    // A user can edit the top of the next page while the previous one still
    // occupies most of the viewport. Switch contexts before the field handler.
    function interact(event) {
        const paper=event.target.closest('.pf-page');
        if (!paper) return;
        const p=pages[Number(paper.dataset.index)];
        if (!ready(p)) return;
        target=null;
        activate(p);
        if (active!==p) event.stopPropagation();
    }
    for (const event of ['focus','click','drop']) stack.addEventListener(event,interact,true);

    function invalidate() {
        cancelAnimationFrame(frame);
        frame=requestAnimationFrame(update);
    }
    function reset(sizes=[],first,position) {
        cancelAnimationFrame(frame);
        rendering=target=preview=anchor=null;
        const index=position?.page || 0;
        stack.style.width=100*(position?.zoom || 1)+'%';
        pages=sizes.map(({width,height},index)=>{
            const node=document.createElement('div');
            node.className='pf-page';
            node.dataset.index=index;
            node.style.aspectRatio=width+' / '+height;
            node.setAttribute('role','group');
            node.setAttribute('aria-label','Page '+(index+1)+' sur '+sizes.length);
            const p={node,index};
            if (index!==(position?.page || 0)) placeholder(p);
            return p;
        });
        stack.replaceChildren(...pages.map(p=>p.node));
        scroll.scrollTo(0,0);
        active=pages[index];
        if (!active) return;
        active.node.id='pf-sheet';
        active.canvas=first;
        change(active);
        paint(active);
        if (position) {
            const rect=active.node.getBoundingClientRect();
            scroll.scrollTo(position.x*rect.width,active.node.offsetTop-pages[0].node.offsetTop+position.y*rect.height);
        }
        invalidate();
    }

    async function ensure(p) {
        if (ready(p)) return true;
        if (p.pending) return p.pending;
        const source=preview;
        const current=()=>pages[p.index]===p && p.pending===request;
        const request=(async()=>{
            try {
                const result=await load(p,source);
                if (!current()) return false;
                Object.assign(p,result);
                paint(p);
                return true;
            } catch {
                if (!current()) return false;
                p.failed=true;
                const retry=document.createElement('button');
                retry.type='button';
                retry.className='secondary';
                retry.textContent='Réessayer la page '+(p.index+1);
                retry.onclick=()=>go(p.index);
                p.node.removeAttribute('aria-busy');
                p.node.replaceChildren(retry);
                return false;
            } finally {
                if (current()) p.pending=null;
            }
        })();
        p.pending=request;
        return request;
    }
    // Jump immediately. A later scroll or jump supersedes a slow PDF render.
    async function go(index) {
        const p=pages[index];
        if (!p) return;
        target=p;
        anchor=null;
        if (p.failed) {p.failed=false;placeholder(p);}
        scroll.scrollTo(0,p.node.offsetTop-pages[0].node.offsetTop);
        const ok=await ensure(p);
        if (target!==p) return invalidate();
        if (ok) activate(p);
        else target=null;
        invalidate();
        return ok;
    }
    function update() {
        if (!active || locked()) return;
        const top=scroll.getBoundingClientRect().top, bottom=top+scroll.clientHeight;
        // A phone rotation or a resized browser changes the height of every
        // preceding page. Keep the same point on the form in view.
        if (anchor?.paper===active && anchor.width!==stack.clientWidth && !anchor.start) {
            const rect=active.node.getBoundingClientRect();
            scroll.scrollTop+=rect.top+rect.height*anchor.y-(top+bottom)/2;
        }
        const visible=pages.filter(({node})=>{
            const rect=node.getBoundingClientRect();
            return rect.bottom>top && rect.top<bottom;
        });
        if (!visible.length) return;
        const distance=p=>{
            const rect=p.node.getBoundingClientRect();
            return Math.max(rect.top-(top+bottom)/2,(top+bottom)/2-rect.bottom,0);
        };
        if (target && Math.abs(scroll.scrollTop-Math.min(scroll.scrollHeight-scroll.clientHeight,
            target.node.offsetTop-pages[0].node.offsetTop))>2) target=null;
        const focus=active.node.contains(document.activeElement) && document.activeElement.getBoundingClientRect();
        const typing=focus && focus.bottom>top && focus.top<bottom;
        const atEnd=scroll.scrollTop>0 && scroll.scrollHeight-scroll.scrollTop-scroll.clientHeight<1;
        const nearest=target || (typing ? active : atEnd ? pages.at(-1) : visible.reduce((a,b)=>distance(a)<=distance(b)?a:b));
        activate(nearest);
        const paper=active.node.getBoundingClientRect();
        anchor={paper:active,width:stack.clientWidth,start:scroll.scrollTop===0,y:((top+bottom)/2-paper.top)/paper.height};

        const keep=new Set([nearest,...visible]);
        if (preload) {
            keep.add(pages[visible[0].index-1]);
            keep.add(pages[visible.at(-1).index+1]);
        }
        for (const p of pages) {
            if (p===active || keep.has(p) || !p.canvas) continue;
            placeholder(p);
            p.canvas=p.preview=null;
        }
        // Decode sequentially so a quick swipe cannot launch a full PDF worth
        // of image renders. Recompute the queue after each page.
        if (rendering) return;
        const next=[...keep].find(p=>p && !ready(p) && !p.failed);
        if (!next) return;
        rendering=next;
        ensure(next).finally(()=>{
            if (rendering===next) {rendering=null;invalidate();}
        });
    }
    function review(reader,canvas) {
        preview=reader;
        rendering=null;
        for (const p of pages) {
            p.pending=p.preview=null;
            p.failed=false;
            if (p===active) p.preview=canvas;
            else if (!ready(p)) placeholder(p);
        }
        invalidate();
    }
    function redraw(filter=()=>true) {
        for (const p of pages) if (ready(p) && filter(p.index)) paint(p);
    }
    function resize(action) {
        if (!active) return action();
        anchor=null;
        const paper=active.node, before=paper.getBoundingClientRect(), area=scroll.getBoundingClientRect();
        const x=(area.left+scroll.clientWidth/2-before.left)/before.width;
        const y=(area.top+scroll.clientHeight/2-before.top)/before.height;
        const atStart=scroll.scrollTop===0;
        const field=paper.contains(document.activeElement) && document.activeElement;
        const rect=field && field.getBoundingClientRect();
        const focused=rect && rect.bottom>area.top && rect.top<area.top+scroll.clientHeight;
        action();
        const after=paper.getBoundingClientRect(), box=scroll.getBoundingClientRect();
        scroll.scrollLeft+=after.left+x*after.width-box.left-scroll.clientWidth/2;
        if (!atStart) scroll.scrollTop+=after.top+y*after.height-box.top-scroll.clientHeight/2;
        if (focused) {
            const input=field.getBoundingClientRect();
            if (input.top<box.top) scroll.scrollTop+=input.top-box.top-8;
            else if (input.bottom>box.top+scroll.clientHeight) scroll.scrollTop+=input.bottom-box.top-scroll.clientHeight+8;
        }
        invalidate();
    }
    scroll.addEventListener('scroll',invalidate,{passive:true});
    new ResizeObserver(invalidate).observe(scroll);
    function position() {
        const rect=active.node.getBoundingClientRect();
        return {x:scroll.scrollLeft/rect.width,y:(scroll.scrollTop-active.node.offsetTop+pages[0].node.offsetTop)/rect.height};
    }
    return {reset,go,redraw,resize,review,invalidate,position};
}
