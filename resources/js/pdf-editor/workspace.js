import {continuousPages} from '../pdf-form/continuous.js';
import {pageNavigation} from '../pdf-form/pages.js';
import {renderEdits} from './output.js';

export function pdfWorkspace({navigate, display, locked, canActivate, leaveSelection, tap, beforeReview, controls}) {
    const $ = id => document.getElementById(id);
    const ui = key => $(['sheet','scroll'].includes(key) ? key : 'pf-'+key);
    const editor=$('editor'), sheet=$('sheet'), scroll=$('scroll'), stack=ui('stack');
    const side=ui('side'), toggle=ui('toggle-side'), review=ui('review');
    let reader, views, current, edits, preview=false, jumping=false;

    // Scrolling alone must never validate a correction. A tap on another
    // sheet, like a tap on another line, can finish it or leave a draft.
    stack.addEventListener('click', event => {
        if (event.target.matches('.pf-page:not(#pf-sheet)') && !preview && !leaveSelection()) {
            event.stopImmediatePropagation();
        }
    },true);

    function paintCopy(index, canvas, base, view, items=edits) {
        canvas.getContext('2d').drawImage(base,0,0,canvas.width,canvas.height);
        renderEdits(canvas,view,items.filter(edit=>!edit.unfinished),index);
    }

    const pages=continuousPages(scroll,stack,{
        // Editing needs the original scan at high resolution. Do not retain
        // full-size neighbouring pages outside the viewport.
        preload:false,
        locked:()=>!reader || (locked() && !jumping),
        canActivate,
        load:p=>reader.editPage(p.index),
        change(p) {
            current=p.index;
            p.node.replaceChildren(sheet);
            display(current,{canvas:p.canvas,viewport:views[current]});
        },
        draw(p) {
            if (p.index===current) return;
            if (!edits.some(edit=>edit.page===p.index && !edit.unfinished)) {
                p.node.replaceChildren(p.canvas);
                return;
            }
            // Never bake corrections into the bitmap used for OCR or undo.
            const copy=document.createElement('canvas');
            const scale=Math.min(1,1600/Math.max(p.canvas.width,p.canvas.height));
            copy.width=Math.max(1,Math.round(p.canvas.width*scale));
            copy.height=Math.max(1,Math.round(p.canvas.height*scale));
            paintCopy(p.index,copy,p.canvas,views[p.index]);
            p.node.replaceChildren(copy);
        },
    });
    stack.addEventListener('click', event => {
        if (!preview && event.target.id==='pf-sheet') tap(event);
    });
    const navigation=pageNavigation(ui,navigate,paintCopy,pages.resize,'Avec modification');
    ui('page').onchange=event=>navigate(Number(event.target.value));
    ui('replace').onclick=()=>$('document-file').click();

    function panel(open) {
        side.hidden=!open;
        toggle.setAttribute('aria-expanded',String(open));
        toggle.title=toggle.querySelector('span').textContent=open?'Masquer le panneau':'Afficher le panneau';
        toggle.setAttribute('aria-label',toggle.title);
    }
    toggle.onclick=()=>pages.resize(()=>panel(side.hidden));
    function setReview(value) {
        preview=value;
        editor.classList.toggle('pf-review',value);
        sheet.inert=value;
        toggle.hidden=value;
        review.setAttribute('aria-pressed',String(value));
        review.querySelector('span').textContent=value?'Modifier':'Aperçu';
        review.title=value?'Revenir à la modification':'Afficher le résultat sans les repères';
    }
    review.onclick=()=>{
        if (!preview && !beforeReview()) return;
        pages.resize(()=>setReview(!preview));
        controls();
    };

    return {
        thumbnail:navigation.thumbnail,
        position() {
            const {x,y}=pages.position();
            return {x:Math.max(0,Math.min(1,x || 0)),y:Math.max(-100,Math.min(100,y || 0)),
                sideHidden:side.hidden,railHidden:ui('numbers').hidden};
        },
        open(source,sizes,canvas,index,position) {
            reader=source;
            views=sizes;
            edits=[];
            ui('page').replaceChildren(...views.map((_,i)=>new Option(String(i+1),String(i))));
            $('counter').textContent='sur '+views.length;
            navigation.reset(source,views.length);
            if (position) {
                panel(!position.sideHidden);
                navigation.expand(!position.railHidden && views.length>1);
            } else if (matchMedia('(max-width: 800px)').matches) navigation.expand(false);
            pages.reset(views,canvas,position || {page:index,x:0,y:0,zoom:1});
        },
        reset() {
            scroll.append(sheet);
            pages.reset();
            navigation.reset();
            setReview(false);
            panel(true);
            reader=views=edits=current=null;
        },
        update(next) {
            if (!reader) return;
            const changed=edits!==next;
            edits=next;
            ui('page').value=String(current);
            $('pe-total').textContent=edits.length+' modification'+(edits.length>1?'s':'');
            $('pe-review-title').textContent='Aperçu du PDF'+(edits.length?' · '+$('pe-total').textContent:'');
            navigation.update(current,views.length,new Set(edits.map(e=>e.page)),edits);
            if (changed) pages.redraw(i=>i!==current);
        },
        async go(index) {
            jumping=true;
            try {
                return await pages.go(index) && index===current;
            } finally {
                jumping=false;
                ui('page').value=String(current);
            }
        },
        get reviewing() {return preview;},
        showPanel() {
            if (side.hidden) pages.resize(()=>panel(true));
            side.scrollTop=0;
        },
        zoom(value) {pages.resize(()=>{stack.style.width=value*100+'%';});},
        pageOffset() {return sheet.parentElement.offsetTop-stack.firstElementChild.offsetTop;},
        sync(disabled) {
            for (const key of ['page','overview','replace','review','toggle-side','numbers']) ui(key).inert=disabled;
            if (!disabled && reader) pages.invalidate();
        },
    };
}
