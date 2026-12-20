// The fixed workspace remains usable on devices without Element.requestFullscreen.
export function attachWorkspace(editor) {
    const $=id=>document.getElementById(id);
    const button=$('photo-full'),bar=$('workspace-controls'),scroll=$('scroll');
    const rail=$('workspace-rail'),settings=$('workspace-panel'),focus=$('workspace-focus');
    const active=()=>editor.classList.contains('immersive');
    const mobile=()=>matchMedia('(max-width:820px)').matches;
    const narrow=()=>matchMedia('(max-height:520px)').matches;
    function pane(btn,name,visible) {
        editor.classList.toggle(name,!visible);
        btn.setAttribute('aria-pressed',String(visible));
    }
    function togglePane(btn,name) {
        pane(btn,name,editor.classList.contains(name));
    }
    function compact(value) {
        editor.classList.toggle('canvas-only',value);
        focus.setAttribute('aria-pressed',String(value));
        focus.textContent=value?'Afficher les outils':'Photo seule';
    }
    function display(value) {
        editor.classList.toggle('immersive',value);
        bar.hidden=!value;
        button.setAttribute('aria-pressed',String(value));
        button.querySelector('span').textContent=value?'Quitter':'Plein écran';
        button.title=value?'Quitter le plein écran (Échap)':'Plein écran (F)';
        pane(rail,'no-rail',!value||!mobile());
        pane(settings,'no-panel',!value||!mobile());
        compact(false);
        if(!value) scroll.style.removeProperty('--available');
        editor.scrollTop=0;
    }
    function exit() {
        if(!active()) return;
        display(false);
        if(document.fullscreenElement===editor) document.exitFullscreen().catch(()=>{});
    }
    button.onclick=async()=>{
        if(active()) return exit();
        display(true);
        if(document.fullscreenEnabled && editor.requestFullscreen) {
            try { await editor.requestFullscreen({navigationUI:'hide'}); }
            catch { /* The in-page workspace already fills the viewport. */ }
        }
    };
    document.addEventListener('fullscreenchange',()=>{
        if(document.fullscreenElement!==editor && active()) display(false);
    });
    rail.onclick=()=>{
        togglePane(rail,'no-rail');
        if(mobile()&&!editor.classList.contains('no-rail')) pane(settings,'no-panel',false);
    };
    settings.onclick=()=>{
        togglePane(settings,'no-panel');
        if(mobile()&&!editor.classList.contains('no-panel')) {
            pane(rail,'no-rail',false);
            if(editor.dataset.studio==='annotate' && !$('art-properties').disabled && !$('annotation-settings').classList.contains('expanded'))
                $('art-properties').click();
        }
    };
    focus.onclick=()=>compact(!editor.classList.contains('canvas-only'));
    editor.addEventListener('click',e=>{
        if(!active() || !mobile()) return;
        if(e.target.closest('[data-annotation]')) pane(rail,'no-rail',false);
        if(e.target.closest('#art-properties,#art-done')) {
            const open=$('annotation-settings').classList.contains('expanded');
            pane(settings,'no-panel',open);
            if(open) pane(rail,'no-rail',false);
        }
    });
    // A clean preview should never paint a stroke, even if a brush is selected.
    const sheet=$('sheet');
    let drag;
    sheet.addEventListener('pointerdown',e=>{
        if(!editor.classList.contains('canvas-only')) return;
        e.stopImmediatePropagation();
        if(e.pointerType!=='touch' && e.button===0) {
            drag={id:e.pointerId,x:e.clientX+scroll.scrollLeft,y:e.clientY+scroll.scrollTop};
            sheet.setPointerCapture(e.pointerId);
        }
    },true);
    sheet.addEventListener('pointermove',e=>{
        if(drag?.id!==e.pointerId) return;
        scroll.scrollLeft=drag.x-e.clientX;
        scroll.scrollTop=drag.y-e.clientY;
    });
    sheet.addEventListener('lostpointercapture',()=>{drag=null;});
    document.addEventListener('keydown',e=>{
        if(editor.hidden || e.defaultPrevented || e.ctrlKey || e.altKey || e.metaKey || e.isComposing ||
            document.querySelector('dialog[open]')) return;
        if(e.key==='Escape' && active()) {
            e.preventDefault();
            e.stopPropagation();
            exit();
        } else if(!e.repeat && e.key.toLowerCase()==='f' && !e.target.closest('input,textarea,select,[contenteditable=true]')) {
            e.preventDefault();
            button.click();
        }
    });
    // Grid allocates the remaining height after toolbars and panels. Fitting the
    // sheet to the actual scrollport also handles wrapping, rotation and zoom.
    new ResizeObserver(()=>{
        if(!active()) return;
        const padding=Number.parseFloat(getComputedStyle(scroll).paddingTop)||0;
        scroll.style.setProperty('--available',Math.max(1,scroll.clientHeight-2*padding)+'px');
    }).observe(scroll);
    window.addEventListener('resize',()=>{
        if(active() && narrow() && mobile()) pane(settings,'no-panel',false);
    });
    return {exit};
}
