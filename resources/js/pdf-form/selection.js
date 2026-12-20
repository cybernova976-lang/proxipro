// Transparent, selectable type over the page. It never becomes part of the PDF.
export function selectionLayer(rows, viewport, scale) {
    const layer=document.createElement('div');
    layer.className='pf-text-layer';
    const measure=document.createElement('canvas').getContext('2d');
    for (const row of rows) {
        const font=row.serif ? 'Georgia, serif' : 'Arial, sans-serif';
        const ascent=row.ascent>0 && row.ascent<=1.2 ? row.ascent : .85;
        measure.font='100px '+font;
        const width=measure.measureText(row.text).width*row.h/100;
        if (!(width>0 && row.w>0 && row.h>0)) continue;
        const span=document.createElement('span');
        span.dir='auto';
        span.textContent=row.text;
        Object.assign(span.style,{
            left:row.x/viewport.width*100+'%', top:row.y/viewport.height*100+'%',
            fontFamily:font,fontSize:row.h*scale+'px',
            transform:'rotate('+row.angle+'deg) translateY(-'+ascent*100+'%) scaleX('+row.w/width+')',
        });
        layer.append(span,document.createTextNode(' '));
    }
    return layer;
}

export function selectionTools(sheet,insert,edit) {
    const ui=id=>document.getElementById('pf-'+id);
    const extract=ui('extract'), side=ui('value');
    let activeInput, answer, range;
    function feedback(message='') {
        ui('feedback').hidden=!message;
        ui('feedback').textContent=message;
    }
    function sync() {
        const empty=!extract.value.trim();
        ui('copy').disabled=ui('insert').disabled=empty;
        ui('edit-answer').hidden=!answer;
        feedback();
    }
    function clear() {
        activeInput=answer=range=null;
        extract.value='';
        sync();
    }
    function remember() {
        if (!sheet.classList.contains('pf-selecting')) return;
        const selection=window.getSelection();
        if (!selection?.rangeCount || selection.isCollapsed ||
            !sheet.contains(selection.anchorNode) || !sheet.contains(selection.focusNode)) return;
        const text=selection.toString().trim();
        if (!text) return;
        const node=selection.getRangeAt(0).commonAncestorContainer;
        const target=(node.nodeType===Node.ELEMENT_NODE ? node : node.parentElement)?.closest('.pf-answer');
        answer=target?.dataset.id;
        range=null;
        if (target) {
            const print=target.querySelector('.pf-print');
            const selected=selection.getRangeAt(0);
            if (print?.contains(selected.startContainer) && print.contains(selected.endContainer)) {
                const prefix=document.createRange();
                prefix.selectNodeContents(print);
                prefix.setEnd(selected.startContainer,selected.startOffset);
                const start=prefix.toString().length;
                range={start,end:start+selected.toString().length};
            }
        }
        extract.value=text;
        sync();
    }
    document.addEventListener('selectionchange',remember);
    document.addEventListener('focusin',event=>{
        if (event.target===side || event.target.matches('.pf-input')) activeInput=event.target;
    });
    sheet.addEventListener('click',event=>{
        if (!sheet.classList.contains('pf-selecting') || !window.getSelection().isCollapsed) return;
        const node=event.target.closest('.pf-text-layer span,.pf-print');
        if (!node) return;
        window.getSelection().selectAllChildren(node);
        remember();
    });
    async function copy(input) {
        const {selectionStart:start,selectionEnd:end}=input;
        const value=start===end ? input.value : input.value.slice(start,end);
        if (!value) return feedback('Sélectionnez un texte à copier.');
        try {
            await navigator.clipboard.writeText(value);
            feedback('Texte copié.');
        } catch {
            // Browsers can disable the clipboard API. Leave the exact range selected.
            input.focus();
            if (start===end) input.select();
            else input.setSelectionRange(start,end);
            feedback(document.execCommand?.('copy') ? 'Texte copié.' : 'Utilisez la commande Copier de votre appareil.');
        }
    }
    ui('select-all').onclick=()=>{side.focus();side.select();};
    ui('copy-value').onclick=()=>copy(activeInput?.isConnected && activeInput.value===side.value ? activeInput : side);
    ui('copy').onclick=()=>copy(extract);
    ui('insert').onclick=()=>insert(extract.value);
    ui('edit-answer').onclick=()=>edit(answer,range);
    extract.oninput=sync;
    clear();
    return {clear,feedback};
}
