import { Reader, ConversionError } from './pdf-word/reader.js';
import { purchaseFields } from './purchase-fields.js';

const form = document.getElementById('purchase-import');
if (form) init(form);

function init(form) {
    const find = sel=>form.querySelector(sel);
    const file = form.elements.pdf, panel=find('.purchase-read'), summary=find('[role=status]');
    const details=find('details'), preview=find('[data-preview]'), stop=find('[data-stop]'), scan=find('[data-scan]');
    let reader, pages, page, reading=false, ticket=0, selectedFile=false;
    const vat=()=>{
        const val=name=>Math.round(Number(form.elements[name].value.replace(',','.'))*100);
        const diff=val('total')-val('net');
        find('[data-vat]').textContent = form.elements.net.value && form.elements.total.value && Number.isFinite(diff)
            ? (diff<0?'Vérifiez les montants.':'TVA calculée · '+(diff/100).toLocaleString('fr-FR',{style:'currency',currency:'EUR'})) : '';
    };
    form.addEventListener('input',e=>{delete e.target.dataset.suggested;vat()});
    const busy=value=>{
        reading=value;
        stop.hidden=!value;
        scan.hidden=value || !file.files.length || file.files[0].size>5242880;
        form.querySelector('button:not([type=button])').disabled=value;
    };
    const close=()=>{
        ticket++;
        reader?.close();
        reader=null;
        preview.replaceChildren();
        details.open=false;
        details.hidden=true;
        busy(false);
    };
    async function show(index) {
        if (!details.open || !reader || index<0 || index>=pages) return;
        const id=++ticket;
        page=index;
        find('[data-prev]').disabled=!page;
        find('[data-next]').disabled=page===pages-1;
        find('[data-page]').textContent='Page '+(page+1)+' / '+pages;
        preview.textContent='Chargement…';
        try {
            const canvas=await reader.preview(index);
            if (id===ticket) { preview.replaceChildren(canvas); preview.scrollTop=0; }
        } catch { if(id===ticket) preview.textContent='Aperçu indisponible.'; }
    }
    const clearSuggestions=()=>{
        for (const field of form.querySelectorAll('[data-suggested]')) {
            field.value=field.name==='kind'?'380':'';
            delete field.dataset.suggested;
        }
        vat();
    };
    async function read(force) {
        close();
        clearSuggestions();
        const pdf=file.files[0];
        panel.hidden=!pdf;
        if (!pdf) return;
        if (pdf.size>5242880) { summary.textContent='Ce fichier dépasse 5 Mo.';return; }
        busy(true);
        summary.textContent='Ouverture du PDF…';
        const source=reader=new Reader();
        page=0;
        try {
            const count=await source.open(pdf);
            if (reader!==source) return;
            pages=count;
            const selected=count>3?[0,1,count-1]:Array.from({length:count},(_,i)=>i);
            let text='', ocr=false;
            for (const i of selected) {
                const status=(p='')=>{if(reader===source) summary.textContent='Lecture locale · page '+(i+1)+' sur '+count+p};
                status();
                const data=await source.read(i,'fra',force,p=>status(' · scan '+Math.round(p*100)+' %'));
                if(reader!==source) return;
                text+=data.text+'\n';
                ocr ||= !data.native;
            }
            source.stopOcr();
            const {out,notices}=purchaseFields(text);
            let filled=0;
            for(const [key,value] of Object.entries(out)) {
                const field=form.elements[key];
                if (!value || (field.value && key!=='kind') || (key==='kind' && field.matches('[data-user]'))) continue;
                field.value=value;
                field.dataset.suggested='1';
                filled++;
            }
            vat();
            details.hidden=false;
            summary.textContent=[ocr?'Scan lu.':'PDF lu.',count>3?'Pages 1, 2 et dernière analysées.':'',
                filled===1?'1 champ en vert à vérifier.':filled?filled+' champs en vert à vérifier.':'Complétez les champs manuellement.',...notices].join(' ');
        } catch (e) {
            if (reader===source) {
                close();
                summary.textContent=(e instanceof ConversionError?e.message:'Lecture impossible.')+' La saisie manuelle reste disponible.';
            }
        } finally { if (reader===source) busy(false); }
    }
    form.elements.kind.onchange=()=>form.elements.kind.dataset.user='1';
    file.onchange=()=>{
        // Never attach a different PDF to the previously reviewed values or its reminder.
        // A forced OCR retry on the same document, on the other hand, keeps manual edits.
        if (selectedFile) {
            for (const key of ['supplier','number','issued','due','net','total','balance']) form.elements[key].value='';
            for (const key of ['kind','group','alert_days']) form.elements[key].selectedIndex=0;
            delete form.elements.kind.dataset.user;
        }
        selectedFile=!!file.files.length;
        read(false);
    };
    scan.onclick=()=>read(true);
    stop.onclick=()=>{close();summary.textContent='Lecture arrêtée. Complétez les champs manuellement.'};
    details.ontoggle=()=>show(page);
    find('[data-prev]').onclick=()=>show(page-1);
    find('[data-next]').onclick=()=>show(page+1);
    form.addEventListener('submit',e=>{if(reading) e.preventDefault()});
    window.addEventListener('pagehide',close);
    vat();
}
