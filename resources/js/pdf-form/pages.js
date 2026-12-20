// All numbers are immediately available. Only render the small previews on
// demand, one at a time, and discard them on document replacement.
export function pageNavigation(ui,showPage) {
    const dialog=ui('overview-dialog'), grid=ui('thumbnails'), numbers=ui('numbers');
    let active=0, source, rendering=false;
    function open(index) {
        if (dialog.open) dialog.close();
        if (index!==active) showPage(index);
    }
    function reset(reader,count=0) {
        if (dialog.open) dialog.close();
        source=reader;
        rendering=false;
        ui('pages-bar').hidden=count<2;
        ui('overview-label').textContent='Voir les '+count+' pages';
        grid.replaceChildren();
        numbers.replaceChildren();
        for (let i=0;i<count && count>1;i++) {
            for (const container of [numbers,grid]) {
                const button=document.createElement('button');
                button.type='button';
                button.textContent=(container===grid ? 'Page ' : '')+(i+1);
                button.onclick=()=>open(i);
                container.append(button);
            }
        }
    }
    function update(page,count,filled) {
        active=page;
        ui('continue').hidden=page+1>=count;
        ui('continue').textContent='Continuer à la page '+(page+2)+' sur '+count+' →';
        for (const container of [numbers,grid]) {
            Array.from(container.children).forEach((btn,i)=>{
                const label='Page '+(i+1)+(filled.has(i)?' · Avec réponse':'');
                btn.classList.toggle('answered',filled.has(i));
                btn.setAttribute('aria-current',i===page?'page':'false');
                btn.setAttribute('aria-label',label);
                btn.title=label;
            });
        }
    }
    ui('continue').onclick=()=>open(active+1);
    ui('overview-close').onclick=()=>dialog.close();
    ui('overview').onclick=async()=>{
        dialog.showModal();
        grid.children[active]?.focus();
        if (rendering) return;
        rendering=true;
        const reader=source;
        for (const [index,button] of Array.from(grid.children).entries()) {
            if (source!==reader || !dialog.open) break;
            if (button.firstElementChild) continue;
            try {
                const canvas=await reader.thumbnail(index);
                if (source!==reader) break;
                canvas.setAttribute('aria-hidden','true');
                button.prepend(canvas);
            } catch { /* The page number still works without a thumbnail. */ }
        }
        if (source===reader) rendering=false;
    };
    return {reset,update};
}
