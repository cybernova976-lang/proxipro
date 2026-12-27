// Small, sequential renders keep the first page interactive even on long scans.
// The strip and the overview share the same render of each PDF page.
export function pageNavigation(ui,showPage,paint,resize,markLabel='Avec réponse') {
    const dialog=ui('overview-dialog'), grid=ui('thumbnails'), numbers=ui('numbers');
    const scroll=ui('scroll'), toggle=ui('toggle-pages');
    let active=0, source, frame, refreshTimer, lastState;
    const previews=[];
    let lastBase;
    // Single pages and photos have no page strip. Scale the current page once
    // and reuse that small background as the user types.
    function thumbnail(index,canvas,view,items) {
        let base=previews[index]?.base;
        if (!base) {
            if (lastBase?.index!==index) {
                const scale=Math.min(1,260/Math.max(canvas.width,canvas.height));
                base=document.createElement('canvas');
                base.width=Math.max(1,Math.round(canvas.width*scale));
                base.height=Math.max(1,Math.round(canvas.height*scale));
                const ctx=base.getContext('2d');
                ctx.fillStyle='#fff';
                ctx.fillRect(0,0,base.width,base.height);
                ctx.drawImage(canvas,0,0,base.width,base.height);
                lastBase={index,base};
            } else base=lastBase.base;
        }
        const target=base.cloneNode();
        paint(index,target,base,view,items);
        return target.toDataURL('image/jpeg',.78);
    }
    function open(index) {
        if (dialog.open) dialog.close();
        showPage(index);
    }
    function reveal() {
        const button=numbers.children[active];
        if (!button || numbers.hidden) return;
        const item=button.getBoundingClientRect(), rail=numbers.getBoundingClientRect();
        if (item.top<rail.top || item.bottom>rail.bottom) numbers.scrollTop+=(item.top+item.bottom-rail.top-rail.bottom)/2;
        if (item.left<rail.left || item.right>rail.right) numbers.scrollLeft+=(item.left+item.right-rail.left-rail.right)/2;
    }
    // Outline just the visible part of the current sheet, including after zoom.
    function viewport() {
        cancelAnimationFrame(frame);
        frame=requestAnimationFrame(()=>{
            const marker=numbers.children[active]?.querySelector('.pf-window');
            if (!marker || numbers.hidden) return;
            const paper=ui('sheet').getBoundingClientRect(), area=scroll.getBoundingClientRect();
            if (!paper.width || !paper.height) return;
            const pct=n=>Math.min(100,Math.max(0,100*n))+'%';
            marker.style.inset=[
                pct((area.top-paper.top)/paper.height),
                pct((paper.right-area.left-scroll.clientWidth)/paper.width),
                pct((paper.bottom-area.top-scroll.clientHeight)/paper.height),
                pct((area.left-paper.left)/paper.width),
            ].join(' ');
        });
    }
    scroll.addEventListener('scroll',viewport,{passive:true});
    const observer=new ResizeObserver(()=>{reveal();viewport();});
    observer.observe(scroll);
    observer.observe(ui('stack'));
    function expand(expanded) {
        numbers.hidden=!expanded;
        toggle.setAttribute('aria-expanded',String(expanded));
        toggle.title=expanded ? 'Masquer les miniatures' : 'Afficher les miniatures';
        toggle.setAttribute('aria-label',toggle.title);
        if (expanded) {reveal();viewport();}
    }
    toggle.onclick=()=>resize(()=>expand(numbers.hidden));
    function repaint(index) {
        const preview=previews[index];
        if (!preview) return;
        paint(index,preview.strip,preview.base,preview.view);
        preview.grid.getContext('2d').drawImage(preview.strip,0,0);
    }
    async function thumbnails(reader,count) {
        for (let i=0;i<count && source===reader;i++) {
            try {
                const {canvas:base,view}=await reader.thumbnail(i);
                if (source!==reader) return;
                base.setAttribute('aria-hidden','true');
                const canvas=base.cloneNode();
                const copy=canvas.cloneNode();
                previews[i]={strip:canvas,grid:copy,base,view};
                repaint(i);
                grid.children[i].prepend(copy);
                const preview=numbers.children[i].firstElementChild;
                preview.style.aspectRatio=canvas.width+' / '+canvas.height;
                preview.prepend(canvas);
                if (i===active) viewport();
            } catch {
                // A failed preview must not block opening that page by number.
                if (source!==reader) return;
                numbers.children[i].firstElementChild.textContent=String(i+1);
            }
        }
    }
    function reset(reader,count=0) {
        if (dialog.open) dialog.close();
        source=reader;
        clearTimeout(refreshTimer);
        previews.length=0;
        lastBase=null;
        lastState=null;
        active=0;
        numbers.scrollTop=numbers.scrollLeft=0;
        ui('pages-bar').hidden=count<2;
        ui('overview-label').textContent=count+' pages';
        ui('overview').setAttribute('aria-label','Voir les '+count+' pages');
        grid.replaceChildren();
        numbers.replaceChildren();
        expand(count>1);
        if (count<2) return;
        for (let i=0;i<count;i++) {
            for (const container of [numbers,grid]) {
                const button=document.createElement('button');
                button.type='button';
                if (container===numbers) {
                    const preview=document.createElement('span');
                    preview.className='pf-mini';
                    preview.setAttribute('aria-hidden','true');
                    const marker=document.createElement('span');
                    marker.className='pf-window';
                    preview.append(marker);
                    button.append(preview);
                }
                button.append('Page '+(i+1));
                button.onclick=()=>open(i);
                container.append(button);
            }
        }
        thumbnails(reader,count);
    }
    function update(page,count,filled,state) {
        const changed=active!==page;
        active=page;
        for (const container of [numbers,grid]) {
            Array.from(container.children).forEach((btn,i)=>{
                const label='Page '+(i+1)+(filled.has(i)?' · '+markLabel:'');
                if (!changed && btn.title===label) return;
                btn.classList.toggle('answered',filled.has(i));
                btn.setAttribute('aria-current',i===page?'page':'false');
                btn.setAttribute('aria-label',label);
                btn.title=label;
            });
        }
        if (changed) {reveal();viewport();}
        if (count>1 && (changed || state!==lastState)) {
            lastState=state;
            clearTimeout(refreshTimer);
            refreshTimer=setTimeout(()=>previews.forEach((_,i)=>repaint(i)),140);
        }
    }
    ui('overview-close').onclick=()=>dialog.close();
    ui('overview').onclick=()=>{
        dialog.showModal();
        grid.children[active]?.focus();
    };
    return {reset,update,expand,thumbnail};
}
