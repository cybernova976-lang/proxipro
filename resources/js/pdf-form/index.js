import {allowDownload, exampleFile} from '../tool-download.js';
import {receiveScan} from '../scanner/receive.js';
import {Reader, ConversionError, inspect} from '../pdf-word/reader.js';
import {picture, attachPen} from '../pdf-editor/artwork.js';
import {selectionLayer, selectionTools} from './selection.js';
import {checkboxAt, detect, overlaps} from './detect.js';
import {example, exportCopy, inspectFields, layout, markPath, paintThumbnail, project} from './document.js';
import {pageNavigation} from './pages.js';
import {continuousPages} from './continuous.js';
import {formDrafts} from './drafts.js';
import {BOLD, ITALIC, boxValue, editStyles, formattedValue, isBoxedDate, isBoxedPhone, layoutStyles, pickerValue, runs, toggleStyle} from './text.js';

const $ = id => document.getElementById(id);
const ui = suffix => $('pf-'+suffix);
const stack = ui('stack'), scroll = ui('scroll'), side = ui('value');
let sheet;
const today = () => new Date().toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit',year:'numeric'});
const modes = document.querySelectorAll('[data-place]');
const clamp = (n,low,high) => Math.max(low,Math.min(high,n));
const names = {text:'Texte',tick:'Case à cocher',cross:'Croix',photo:'Photo',sign:'Signature',radio:'Choix',choice:'Liste'};
const blank = () => ({values:new Map(),colors:new Map(),formats:new Map(),marks:[]});
const papers=continuousPages(scroll,stack,{
    load:loadSheet, draw:drawSheet, change:activateSheet,
    locked:()=>busy || drag || ui('sign-dialog').open,
});
const navigation=pageNavigation(ui,showPage,(index,target,base,view)=>{
    const fields=form.pages[index].filter(m=>state.values.has(m.key)).map(m=>({
        ...effective(views[index] ? m : project(m,view)),
        value:visible(m) && valueOf(m),color:colorOf(m),prefilled:!!form.initial.get(m.key),
    }));
    paintThumbnail(target,base,view,[...fields,...state.marks.filter(m=>m.page===index && m.value)]);
},papers.resize);
let file, reader, form, canvas, page = 0, count = 0, views = [], pageViews = [], hints = [], native = new Map();
let started = false, busy = false, review = false, zoom = 1, mode = 'text', selected, serial = 0;
let state = blank(), saved = state, undo = [], redo = [], merging, drag;
let previewReader, previewFile;
let replacement, textPages=[], scanWords=[];
let transferFile, transferChannel, transferTimer;
let placement, signature, pending, lastAnswer, defaultSize = 11, ink = '#172443';
const drafts=formDrafts(ui,{
    thumbnail:()=>navigation.thumbnail(page,canvas,views[page]),
    snapshot:()=>file && sheet && ({
        state,file,count,
        position:{page,zoom,serial,ink,defaultSize,selected,sideHidden:ui('side').hidden,
            guides:$('guides').checked,railHidden:ui('numbers').hidden,...papers.position()},
    }),
    resume:draft=>openFile(draft.file,draft),
    pause:()=>{reset();ui('welcome').scrollIntoView({block:'start'});},
    notify:error,
});

const view = () => views[page];
const scale = () => sheet.getBoundingClientRect().width/view().width;
function effective(m) {
    if (!m.native) return m;
    const format=state.formats.get(m.key);
    if (!format) return m;
    return {...m,...format,...(format.free ? {max:0,cells:0} : {})};
}
const answers = (index=page) => [...form.pages[index].map(effective),...state.marks.filter(m=>m.page===index)];
const original = m => m.native ? native.get(m.key) : hints[m.page].find(h=>h.id===m.guide) || m;
const valueOf = m => m.native ? (state.values.get(m.key) ?? form.initial.get(m.key)) : m.value;
const current = () => selected && answers().find(m=>m.id===selected);
const visible = m => m.type==='radio' ? valueOf(m)===m.option : !!valueOf(m);
const textField = m => m?.type==='text';
const markMode = type => type==='tick' || type==='cross';
const colorOf = m => m?.native ? state.colors.get(m.key) || (valueOf(m)?'#131313':ink) : m?.color || ink;
const swatches = document.querySelectorAll('[data-ink]');
const ids = id => Array.from(sheet.querySelectorAll('.pf-answer')).find(n=>n.dataset.id===id);
const dirty = () => saved !== state && (state.values.size || state.marks.some(m=>m.value) || saved.values.size || saved.marks.some(m=>m.value));
const element = (tag, cls, label) => {
    const node = document.createElement(tag);
    node.className = cls;
    if (label) {node.setAttribute('aria-label',label); node.title = label;}
    return node;
};

const selection=selectionTools(stack, value=>{
    setMode('text');
    lastAnswer=value;
    ui('hint').textContent='Touchez un champ ou un espace libre pour insérer le texte.';
}, (id,range)=>{
    const m=answers().find(a=>a.id===id);
    if (!textField(m)) return;
    setMode('text');
    choose(m,true);
    if (range) {
        const target=document.activeElement;
        const offset=n=>isBoxedDate(m) && side.value.length===10 ? n+Number(n>2)+Number(n>4) : n;
        target.setSelectionRange?.(offset(range.start),offset(range.end));
    }
});

function error(message='') {
    $('notice').textContent = message;
    $('notice').hidden = !message;
    if (message) $('notice').scrollIntoView({block:'nearest'});
}
function loading(text='') {
    busy = !!text;
    ui('progress').textContent = text;
    ui('progress').hidden = !busy;
    $('browse').disabled = $('sample').disabled = ui('work').inert = busy;
    if (busy) ui('progress').scrollIntoView({block:'nearest'});
    else papers.invalidate();
}
function store(next, group) {
    if (!group || group !== merging) {
        undo.push(state);
        if (undo.length>90) undo.shift();
    }
    merging = group;
    redo = [];
    state = next;
    if (drag) drafts.moved();
    else drafts.changed();
}
function replace(m, patch, group) {
    if (m.native) {
        const values = new Map(state.values);
        const colors = new Map(state.colors);
        const formats = new Map(state.formats);
        const value = patch.value ?? valueOf(m);
        const free=patch.free ?? m.free, styles=patch.styles ?? m.styles;
        if (free || styles) formats.set(m.key,{free,styles});
        else formats.delete(m.key);
        if (textField(m) && value && (patch.color || formats.has(m.key) || value!==form.initial.get(m.key))) {
            colors.set(m.key,patch.color || colors.get(m.key) || ink);
        } else colors.delete(m.key);
        if (value===form.initial.get(m.key) && !colors.has(m.key)) values.delete(m.key);
        else values.set(m.key,value);
        store({...state,values,colors,formats},group);
    } else {
        store({...state,marks:state.marks.map(a=>a.id===m.id ? {...a,...patch} : a)},group);
    }
}
function travel(from, to) {
    if (busy || !from.length) return;
    selection.clear();
    to.push(state);
    state = from.pop();
    abandonEmpty();
    selected = merging = null;
    render();
    drafts.save();
}

function showColor(color) {
    ui('color').value=color;
    for (const button of swatches) button.setAttribute('aria-pressed',String(color===button.dataset.ink));
    const custom=ui('color').parentElement;
    custom.classList.toggle('active',!Array.from(swatches).some(b=>b.dataset.ink===color));
    custom.style.setProperty('--picked',color);
}
function pickColor(color) {
    const m=current();
    ink=color;
    if (textField(m) && (!m.native || valueOf(m)) && colorOf(m)!==color) {
        replace(m,{color},'color-'+m.id);
        for (const field of answers().filter(a=>a.id===m.id || (m.native && a.key===m.key))) {
            styleText(ids(field.id),field);
        }
        redrawLinked(m);
        controls();
    }
    showColor(color);
}
function nudge(amount) {
    const m = current();
    if (!textField(m) || m.native) return;
    replace(m,{y:clamp(m.y+amount,0,view().height-m.h)});
    box(ids(m.id),current());
    controls();
}
function controls() {
    ui('undo').disabled = !undo.length || review;
    ui('redo').disabled = !redo.length || review;
    ui('prev').disabled = page===0;
    ui('next').disabled = page===count-1;
    ui('page').value = page;
    const filled=new Set(state.marks.filter(m=>m.value).map(m=>m.page));
    for (const [i,fields] of form.pages.entries()) {
        if (fields.some(visible)) filled.add(i);
    }
    navigation.update(page,count,filled,state);
    ui('in').disabled = zoom>=4;
    ui('out').disabled = zoom<=1;
    ui('zoom').textContent = Math.round(zoom*100)+' %';
    ui('review').setAttribute('aria-pressed',String(review));
    ui('work').classList.toggle('pf-review',review);
    $('guides').disabled = review || mode==='select';
    ui('selection').hidden = mode!=='select';
    ui('read').hidden = !!scanWords[page]?.length || !!textPages[page]?.length;
    stack.classList.toggle('pf-selecting',mode==='select');
    for (const button of modes) {
        button.setAttribute('aria-pressed',String(mode===button.dataset.place && !review));
    }
    const total = state.values.size + state.marks.filter(m=>m.value).length;
    ui('total').textContent = total+' réponse'+(total>1?'s':'');
    if ($('download').disabled !== !total) $('download').disabled = !total;
    if (total && !started) {
        started=true;
        $('pdf-form').dispatchEvent(new Event('form-start'));
    }
    const available = activeHints();
    ui('jump').hidden = review || mode==='select' || !available.some(guided);
    const msg = ui('hint'), active=current();
    if (review) msg.textContent = 'Vérifiez votre PDF avant de le télécharger. Touchez « Aperçu » à nouveau pour continuer à remplir.';
    else if (mode==='select') msg.textContent = textPages[page]?.length || scanWords[page]?.length
        ? 'Surlignez du texte ou touchez une ligne pour la copier. Vous pouvez aussi corriger une réponse.'
        : 'Pour copier du texte imprimé sur cette image, lancez la lecture du scan. Vérifiez le résultat avant de l’utiliser.';
    else if (pending) msg.textContent = 'Touchez le document pour placer '+(mode==='photo'?'la photo.':'votre signature.');
    else if (markMode(mode)) msg.textContent = 'Touchez les cases à remplir. Touchez à nouveau une case pour la vider.';
    else if (mode==='date') msg.textContent = 'Touchez le document pour placer la date du jour.';
    else if (active?.type==='photo') msg.textContent='Changez la photo ici, ou déposez une nouvelle image sur celle-ci.';
    else if (active?.pattern && active.cells) msg.textContent = active.pattern==='date'
        ? 'Tapez la date en une fois ou choisissez-la dans le calendrier.'
        : 'Tapez l’heure en une fois ou choisissez-la dans le sélecteur.';
    else if (textField(active) && !active.pattern && hints[page]?.some(g=>g.pattern && overlaps(g,active)))
        msg.textContent='Ce brouillon conserve vos anciennes réponses. Pour remplir cette zone en une fois, effacez les réponses sur ces pointillés, puis touchez le repère.';
    else if (textField(active)) msg.textContent = active.cells
        ? 'Écrivez directement sur la page. Les caractères se répartissent dans les cases quand vous quittez le champ.'
        : 'Écrivez sur la page. Sélectionnez quelques mots pour les mettre en gras ou en italique.';
    else if (active) msg.textContent = active.native ? 'Ce champ du PDF reste modifiable.' : 'Déplacez la réponse avec la poignée de gauche et ajustez sa taille à droite.';
    else msg.textContent = (available.length && $('guides').checked ? available.length+' zone'+(available.length>1?'s':'')+' sur cette page. Touchez un repère ou ' : 'Touchez ' )+'un espace libre pour écrire.';
    if (!review && mode==='text' && !active && unused().some(g=>g.type==='photo') && $('guides').checked)
        msg.textContent+=' Touchez « + Photo » pour ajouter une image dans un cadre.';
    if (!review && mode==='text' && !active && $('guides').checked && hints[page]?.some(g=>g.optionGroup))
        msg.textContent+=' Touchez un choix imprimé pour le souligner ou le désélectionner.';
    const notes = [];
    if (review) {
        const missing = [...native.values()].filter(m=>m.required && !valueOf(m)).length;
        if (missing) notes.push(missing===1 ? 'Un champ obligatoire est encore vide.' : missing+' champs obligatoires sont encore vides.');
    }
    if (form.unsupported) notes.push('Certains champs spéciaux restent en lecture seule.');
    ui('warning').hidden = !notes.length;
    ui('warning').textContent = notes.join(' ');
}
// Keyboard navigation must never tick a consent box or invoke the file chooser.
function guided(m) {
    return textField(m) && (m.native || $('guides').checked);
}
function activeHints() {
    return [...form.pages[page].map(effective),...hints[page].filter(g=>!g.reserved)].sort((a,b)=>Math.abs(a.y-b.y)<5 ? a.x-b.x : a.y-b.y);
}
function unused(index=page) {
    const items = state.marks.filter(a=>a.page===index);
    return hints[index].filter(g=>!g.reserved && !items.some(m=>m.guide===g.id || overlaps(g,m)));
}
function box(node,m,v=view()) {
    Object.assign(node.style, {left:100*m.x/v.width+'%',top:100*m.y/v.height+'%',
        width:100*m.w/v.width+'%',height:100*m.h/v.height+'%',transform:'rotate('+m.angle+'deg)'});
}
function setTypeface(node,style) {
    node.style.fontWeight=style & BOLD ? '700' : '400';
    node.style.fontStyle=style & ITALIC ? 'italic' : 'normal';
}
function styledPrint(node,value,styles) {
    node.replaceChildren(...runs(value,styles).map(part=>{
        const span=element('span','');
        setTypeface(span,part.style);
        span.textContent=part.text;
        return span;
    }));
}
function styleText(node,m,ratio=scale()) {
    const text = valueOf(m), fit = layout(m,text);
    node.style.color = colorOf(m);
    node.style.fontSize = fit.size*ratio+'px';
    node.style.setProperty('--edge-inset',ratio+'px');
    node.classList.toggle('pf-draft',!m.native && !m.guide && !text);
    node.classList.toggle('invalid',!fit.fits && (!m.native || m.free) && !review);
    const input = node.querySelector('.pf-input');
    if (m.cells && mode!=='select') {
        const glyphs = Array.from(text);
        node.querySelectorAll('.pf-cells i').forEach((cell,i)=>{
            cell.textContent=glyphs[i] || '';
            setTypeface(cell,m.styles?.[i]);
        });
    }
    if (input) {
        input.style.height = (m.multiline && m.native ? '100%' : (1.16*fit.lines.length)+'em');
        input.style.textAlign = m.align || 'left';
        const mixed=!m.cells && m.styles && new Set(m.styles).size>1;
        setTypeface(input,mixed ? 0 : m.styles?.[0]);
        const mirror=node.querySelector('.pf-styled');
        if (mixed) {
            const print=mirror || element('div','pf-print pf-styled');
            print.setAttribute('aria-hidden','true');
            print.style.textAlign=input.style.textAlign;
            styledPrint(print,text,m.styles);
            if (!mirror) node.append(print);
        } else mirror?.remove();
    }
    if (selected === m.id) {
        if (m.pattern && m.cells) {
            const picker=ui('picker');
            const valid=pickerValue(text,m);
            if (picker.value!==valid && picker!==document.activeElement) picker.value=valid;
            if (text && !valid && text.length>=m.cells) {
                ui('fit').textContent=m.pattern==='date' ? 'Vérifiez la date (JJ/MM/AAAA).' : 'Vérifiez l’heure (HH:MM).';
                ui('fit').hidden=false;
                return;
            }
        }
        ui('fit').hidden = (m.native && !m.free) || !text || (fit.fits && fit.size >= m.size-.2);
        ui('fit').textContent = fit.fits ? 'Taille ajustée à '+fit.size.toLocaleString('fr-FR')+' pt.' :
            m.native ? 'Texte trop long pour ce champ. Raccourcissez la réponse.' : 'Texte trop long. Élargissez la zone ou raccourcissez la réponse.';
    }
}
function reuse() {
    const prior = new Set();
    for (const item of state.marks) if (item.type==='text' && item.value && item.id!==selected) prior.add(displayValue(item));
    for (const [k,v] of state.values) if (native.get(k)?.type==='text' && v && k!==current()?.key) prior.add(v);
    ui('values').replaceChildren();
    ui('reuse').hidden = review || mode==='select' || !prior.size;
    for (const value of [...prior].reverse()) {
        const button = element('button','',value);
        button.textContent = value;
        button.onclick = ()=>{
            const m = current();
            if (textField(m)) {
                updateText(value);
                render();
            } else {
                setMode('text');
                lastAnswer = value;
                ui('hint').textContent = 'Touchez la zone où réutiliser cette réponse.';
            }
        };
        ui('values').append(button);
    }
}
const displayValue=m=>formattedValue(valueOf(m),m);
function configureInput(input,m) {
    input.inputMode=isBoxedDate(m) || (m.cells && m.pattern==='time') ? 'numeric' : isBoxedPhone(m) ? 'tel' : 'text';
    // Let separators through before normalizing, including pasted dates and phones.
    input.maxLength=m.pattern || m.cells===8 || isBoxedPhone(m) ? 3000 : m.max || 3000;
}
function fieldOptions(m) {
    const source=original(m);
    const limit=source.max || source.cells;
    const boxedDate=isBoxedDate(source);
    const time=source.pattern==='time';
    const picker=ui('picker');
    picker.hidden=!m.pattern || !m.cells;
    picker.type=time ? 'time' : 'date';
    picker.setAttribute('aria-label',time ? 'Choisir l’heure' : 'Choisir la date');
    ui('date').hidden=time && !m.free;
    ui('layout').hidden=!limit;
    ui('original').textContent=source.pattern ? (time ? 'HH:MM' : 'JJ/MM/AAAA') : source.cells ? 'En cases' : 'Format PDF';
    ui('original').setAttribute('aria-pressed',String(!m.free));
    ui('free').setAttribute('aria-pressed',String(!!m.free));
    ui('inline-free').disabled=!limit;
    ui('inline-free').setAttribute('aria-pressed',String(!!m.free));
    ui('inline-free').title=m.free ? 'Revenir au format du PDF' : 'Écrire sans cases dans le champ sélectionné';
    ui('rule').textContent=m.free
        ? 'Écriture continue dans la copie. Vérifiez le format demandé avant l’envoi.'
        : source.pattern ? (time ? 'Exemple : 08:30 ou 0830.' : 'Exemple : 15/04/2027 ou 15042027.')
        : boxedDate ? 'Saisissez JJ/MM/AAAA ou JJ-MM-AAAA. Seuls les 8 chiffres vont dans les cases.'
        : source.cells ? limit+' cases · Un caractère par case.' : limit+' caractères maximum dans le PDF.';
    side.placeholder=boxedDate ? 'JJ/MM/AAAA' : time ? 'HH:MM' : 'Écrivez ici';
    configureInput(side,m);
}
let lastInput;
document.addEventListener('focusin',e=>{
    if (e.target===side || e.target.matches('.pf-input')) lastInput=e.target;
});
function selectedRange(m) {
    const target=lastInput?.isConnected && lastInput.closest('.pf-answer')?.dataset.id===m.id ? lastInput : side;
    const {selectionStart:start,selectionEnd:end}=target;
    const index=n=>boxValue(target.value.slice(0,n),m).length;
    return start===end ? [0,valueOf(m).length] : [index(start),index(end)];
}
function formatButtons(m) {
    const [start,end]=selectedRange(m);
    for (const [id,flag] of [['bold',BOLD],['italic',ITALIC]]) {
        const selectedStyles=m.styles?.slice(start,end);
        for (const button of [ui(id),ui('inline-'+id)]) {
            button.disabled=!valueOf(m);
            button.setAttribute('aria-pressed',String(!!selectedStyles && [...selectedStyles].every(s=>s & flag)));
        }
    }
}
function formatText(flag) {
    const m=current();
    if (!textField(m) || !valueOf(m) || busy || review) return;
    const [start,end]=selectedRange(m);
    if (start>=end) return;
    replace(m,{styles:toggleStyle(m.styles,valueOf(m).length,start,end,flag)});
    for (const field of answers().filter(a=>a.id===m.id || (m.native && a.key===m.key))) {
        styleText(ids(field.id),field);
    }
    redrawLinked(m);
    // Keep the selection in the originating input for subsequent commands.
    formatButtons(current());
    controls();
}
function changeLayout(free) {
    const m=current();
    if (!textField(m) || !!m.free===free) return;
    const source=original(m);
    const before=valueOf(m);
    let value=before;
    if (free && m.cells && boxValue(side.value,m)===before) value=side.value;
    if (free) value=formattedValue(value,source);
    if (!free) {
        value=boxValue(value,source);
        if (value.length>(source.max || source.cells) || (source.cells && /[\r\n]/.test(value)) || (source.pattern && /\D/.test(value))) {
            return error('La réponse ne tient pas dans le format d’origine. Raccourcissez-la ou gardez le texte libre.');
        }
    }
    error();
    const patch={free,value,styles:layoutStyles(m.styles,before,value)};
    if (!m.native) {
        patch.cells=free ? 0 : source.cells;
        patch.max=patch.cells;
    }
    replace(m,patch);
    render();
    choose(current(),true);
}
function panel() {
    const m = current(), isText = textField(m);
    ui('panel').hidden = !m;
    if (!isText) for (const button of ui('inline').children) {
        button.disabled=true;
        button.setAttribute('aria-pressed','false');
    }
    ui('ink').hidden = review || mode==='select';
    showColor(isText ? colorOf(m) : ink);
    if (m) {
        ui('label').textContent = (m.label || names[m.type]) + (m.required?' *':'');
        side.hidden = ui('writing').hidden = ui('layout').hidden = ui('format').hidden = !isText;
        ui('new-photo').hidden = m.type!=='photo';
        ui('style').hidden = !isText || !!m.native;
        ui('fit').hidden = true;
        ui('remove').textContent = m.native ? 'Vider le champ' : m.type==='photo' ? 'Retirer la photo' : 'Effacer la réponse';
        if (isText) {
            fieldOptions(m);
            side.value=displayValue(m);
            formatButtons(m);
            ui('size').value = m.size;
            styleText(ids(m.id),m);
        }
    }
    controls();
    reuse();
}
function redrawLinked(m) {
    if (m.native) papers.redraw(i=>i!==page && form.pages[i].some(f=>f.key===m.key));
}
function updateText(value,origin=null) {
    const m = current();
    if (!textField(m)) return;
    const typed=value;
    value=boxValue(value,m);
    if ((!m.multiline && m.native) || m.cells) value = value.replace(/[\r\n]+/g,' ');
    if (m.pattern && m.cells && (value.length>m.cells || /\D/.test(value))) {
        if (origin) origin.value=displayValue(m);
        ui('fit').textContent=m.pattern==='date' ? 'Saisissez la date au format JJ/MM/AAAA.' : 'Saisissez l’heure au format HH:MM.';
        ui('fit').hidden=false;
        return;
    }
    if (m.max && value.length>m.max) {
        if (origin) origin.value=displayValue(m);
        ui('fit').textContent='Ce champ accepte '+m.max+' caractères. Activez « Texte libre » pour en saisir davantage.';
        ui('fit').hidden=false;
        return;
    }
    error();
    if (value !== valueOf(m)) {
        selection.feedback();
        const patch = {value,styles:editStyles(m.styles,valueOf(m),value)};
        if (!m.native && !m.cells) {
            patch.h = Math.min(view().height-m.y,Math.max(m.baseH,m.size*1.2*value.split('\n').length));
            if (!m.guide) {
                const ctx = canvas.getContext('2d');
                ctx.font = m.size+'px Arial';
                const needed = Math.max(...value.split('\n').map(l=>ctx.measureText(l).width))+5;
                patch.w = Math.min(view().width-m.x,Math.max(m.w,needed));
            }
        }
        replace(m, patch, 'type-'+m.id);
    }
    // Keep the caret and separators while editing. Only the normalized value
    // is stored for the PDF, including other widgets sharing the same field.
    const formatted=origin && m.cells ? typed.replace(/[\r\n]+/g,' ') : displayValue(current());
    if (side.value!==formatted) side.value=formatted;
    for (const field of answers().filter(a=>a.id===m.id || (m.native && a.key===m.key))) {
        const node = ids(field.id);
        const input = node.querySelector('.pf-input');
        if (input && input.value!==formatted) input.value=formatted;
        box(node,field);
        styleText(node,field);
    }
    redrawLinked(m);
    formatButtons(current());
    controls();
}
function handle(node,m,move) {
    const b = element('button',move?'pf-move':'pf-grip',move?'Déplacer la réponse':'Redimensionner');
    if (move ? m.x*scale()<35 : (view().width-m.x-m.w)*scale()<35) b.classList.add('inside');
    b.textContent = move?'⠿':'↔';
    b.onpointerdown = e=>{
        if (!e.isPrimary || e.button!==0) return;
        e.preventDefault();
        b.setPointerCapture(e.pointerId);
        drag={id:e.pointerId,x:e.clientX,y:e.clientY,m:current()};
        merging = null;
    };
    b.onpointermove = e=>{
        if (!drag || drag.id!==e.pointerId) return;
        const start = drag.m;
        const dx = (e.clientX-drag.x)/scale(), dy = (e.clientY-drag.y)/scale();
        const patch = {};
        if (move) {
            patch.x=clamp(start.x+dx,0,view().width-start.w);
            patch.y=clamp(start.y+dy,0,view().height-start.h);
        } else {
            const ratio = start.h/start.w;
            patch.w=clamp(start.w+dx,Math.min(8,view().width-start.x),view().width-start.x);
            if (!textField(m)) {
                patch.w=Math.min(patch.w,(view().height-start.y)/ratio);
                patch.h=patch.w*ratio;
            }
        }
        replace(start,patch,'move');
        box(node,current());
        if (textField(m)) styleText(node,current());
    };
    b.onlostpointercapture=()=>{if (drag) {drag=merging=null;render();drafts.save();}};
    node.append(b);
}
function choose(m,focus=false) {
    if (selected!==m.id && lastInput===side) lastInput=null;
    selected = m.id;
    merging = null;
    selection.feedback();
    for (const node of sheet.querySelectorAll('.active')) {
        node.classList.remove('active');
        node.querySelectorAll('.pf-move,.pf-grip').forEach(b=>b.remove());
    }
    const node = ids(m.id);
    node.classList.add('active');
    if (!m.native) {handle(node,m,true);handle(node,m,false);}
    panel();
    drafts.moved();
    if (focus && textField(m)) {
        const target = node.querySelector('.pf-input');
        target.focus({preventScroll:true});
        target.select();
    }
}
function nextField(tab=false) {
    const remaining = new Set(unused().map(a=>a.id));
    const available = activeHints().filter(g=>guided(g) &&
        (g.native || remaining.has(g.id) || state.marks.some(a=>a.guide===g.id)));
    const m = current();
    const idx = available.findIndex(a=>a.id===(m?.guide || m?.id));
    if (tab && (idx<0 || idx+1>=available.length)) return false;
    const following = [...available.slice(idx+1),...available.slice(0,idx+1)];
    const g = tab ? following[0] : following.find(a=>a.native?!visible(a):remaining.has(a.id)) || following[0];
    if (!g) return false;
    const filled = state.marks.find(a=>a.guide===g.id);
    const target = filled || g;
    const center = (target.y + target.h/2)*scale();
    scroll.scrollTop += sheet.getBoundingClientRect().top-scroll.getBoundingClientRect().top+center-scroll.clientHeight/2;
    scroll.scrollLeft = target.x*scale()-scroll.clientWidth*.25;
    if (filled) choose(filled,true);
    else if (g.native) choose(g,true);
    else {
        setMode('text');
        place(g);
    }
    return true;
}
function answerNode(m,v,ratio) {
    const text = textField(m), choice = m.type==='choice';
    const node = element(text || choice ? 'div':'button','pf-target pf-answer',m.label || names[m.type]);
    node.dataset.id = m.id;
    node.dataset.type = m.type;
    if (m.native) {
        node.classList.add('pf-native');
        if (!review && $('guides').checked) node.classList.add('reveal');
    }
    box(node,m,v);
    if (text) {
        const value = valueOf(m);
        if (mode==='select') {
            const print=element('div','pf-print');
            print.style.textAlign=m.align || 'left';
            styledPrint(print,displayValue(m),m.styles);
            node.append(print);
        } else {
            const input = element(m.cells || (m.native && !m.multiline)?'input':'textarea','pf-input',m.label || 'Votre réponse');
            input.value=displayValue(m);
            input.spellcheck = false;
            input.autocomplete = 'off';
            configureInput(input,m);
            if (m.x+m.w/2>v.width/2) input.classList.add('pf-right');
            if (input.tagName==='TEXTAREA') input.wrap = 'off';
            input.onfocus = ()=>{if (selected!==m.id) choose(m);};
            input.oninput = ()=>updateText(input.value,input);
            node.append(input);
            if (m.cells) {
                node.classList.add('pf-boxed');
                if (isBoxedDate(m)) input.placeholder='JJ/MM/AAAA';
                if (m.pattern==='time') input.placeholder='HH:MM';
                const print=element('div','pf-print pf-cells');
                print.setAttribute('aria-hidden','true');
                if (m.centers) print.classList.add('pf-segments');
                for (let i=0;i<m.cells;i++) {
                    const cell=element('i','');
                    if (m.centers) cell.style.left=m.centers[i]*100+'%';
                    print.append(cell);
                }
                node.append(print);
            }
        }
        styleText(node,m,ratio);
    } else if (choice) {
        const select = element('select','',m.label);
        const options = m.options.slice();
        if (!options.some(o=>o.value==='')) options.unshift({value:'',label:' '});
        for (const opt of options) select.add(new Option(opt.label,opt.value));
        select.value = valueOf(m);
        select.style.fontSize = ratio*m.size+'px';
        select.disabled = review || mode==='select';
        select.onchange=()=>{replace(m,{value:select.value});selected=m.id;render();};
        select.onfocus=()=>choose(m);
        node.append(select);
    } else if (m.type==='photo' || m.type==='sign') {
        node.append(m.value);
        if (m.type==='photo') photoTarget(node,m);
    } else {
        if (m.optionGroup) {
            node.classList.add('pf-option');
            node.style.color=m.color;
            node.setAttribute('aria-label','Retirer le soulignement de '+m.label);
        } else if (visible(m)) {
            const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
            svg.setAttribute('viewBox','0 0 24 24');
            const path = document.createElementNS(svg.namespaceURI,'path');
            path.setAttribute('d',m.type==='radio'?'M12 6a6 6 0 1 1-.01 0Z':markPath(m));
            if (m.type==='radio') path.setAttribute('fill','currentColor');
            svg.append(path);
            svg.style.color=m.color || '#15203c';
            node.append(svg);
        }
        if (m.guide && markMode(m.type)) node.classList.add('pf-checked');
        node.setAttribute('aria-pressed',String(visible(m)));
    }
    node.onclick=e=>{
        if (review || mode==='select' || e.target.closest('.pf-grip,.pf-move')) return;
        if (m.native && ['tick','radio'].includes(m.type)) {
            replace(m,{value:m.type==='radio'?m.option:!valueOf(m)});
            selected=m.id;
            render();
        } else if (m.guide && markMode(m.type)) {
            toggleBox(m);
        } else if (text && (lastAnswer || mode==='date')) {
            const value=lastAnswer || today();
            mode='text';
            lastAnswer=null;
            choose(m);
            updateText(value);
        } else if (text && e.target===node) choose(current()?.id===m.id?current():m,true);
        else if (selected!==m.id) choose(m);
        else if (['tick','cross'].includes(m.type)) remove();
    };
    return node;
}
function drawSheet({node,index,canvas,preview}) {
    const v=views[index], ratio=node.getBoundingClientRect().width/v.width;
    node.style.setProperty('--edge-inset',ratio+'px');
    node.replaceChildren(review ? preview : canvas);
    if (review) return;
    if (mode==='select') node.append(selectionLayer(scanWords[index] || textPages[index],v,ratio));
    else if ($('guides').checked) for (const m of unused(index)) {
        const btn = element('button','pf-target pf-guide',m.label || names[m.type]);
        btn.dataset.type = m.type;
        if (m.optionGroup) {
            btn.classList.add('pf-option');
            btn.setAttribute('aria-label','Souligner '+m.label);
            btn.setAttribute('aria-pressed','false');
        }
        if (m.pattern) btn.dataset.pattern=m.pattern;
        box(btn,m,v);
        if (m.type==='sign') btn.textContent='Signer';
        if (m.type==='photo') {
            const plus=element('span','');
            plus.textContent='+ Photo';
            btn.append(plus);
            btn.setAttribute('aria-label','Ajouter une image · '+(m.label || 'Photo'));
            photoTarget(btn,m);
        }
        btn.onclick=()=>place(m);
        node.append(btn);
    }
    for (const m of answers(index)) node.append(answerNode(m,v,ratio));
}
function render() {
    lastWidth=stack.clientWidth;
    papers.redraw();
    if (current()) choose(current());
    else panel();
}

function remove() {
    const m = current();
    if (!m) return;
    if (m.native) replace(m,{value:m.type==='tick'?false:'',styles:'',free:false});
    else store({...state,marks:state.marks.filter(a=>a.id!==selected)});
    selected=null;
    render();
}
function abandonEmpty() {
    if (!state.marks.some(m=>!m.value)) return;
    state = {...state,marks:state.marks.filter(m=>m.value)};
    drafts.moved();
}
function deselect() {
    selection.clear();
    selected = merging = lastAnswer = pending = null;
    mode = 'text';
    abandonEmpty();
}
function closePreview() {
    if (review) papers.review(null);
    previewReader?.close();
    previewReader=previewFile=null;
    review=false;
}
function setMode(type) {
    closePreview();
    deselect();
    mode = type;
    render();
}
function pick(type,target) {
    placement = target;
    if (type==='sign') {
        ui('sign-dialog').showModal();
    } else {
        ui('picture').value='';
        ui('picture').click();
    }
}
function photoTarget(node,target) {
    node.ondragover=e=>{
        if (!e.dataTransfer.types.includes('Files') || mode==='select') return;
        e.preventDefault();
        node.classList.add('pf-drop-target');
    };
    node.ondragleave=()=>node.classList.remove('pf-drop-target');
    node.ondrop=e=>{
        e.preventDefault();
        node.classList.remove('pf-drop-target');
        if (e.dataTransfer.files.length!==1) return error('Déposez une seule photo à la fois.');
        addPhoto(e.dataTransfer.files[0],target);
    };
}
function croppedImage(image,w,h) {
    const c=document.createElement('canvas');
    const factor=Math.min(6,1400/Math.max(w,h));
    c.width=Math.max(1,Math.round(w*factor));
    c.height=Math.max(1,Math.round(h*factor));
    const ratio=Math.max(c.width/image.width,c.height/image.height);
    c.getContext('2d').drawImage(image,(c.width-image.width*ratio)/2,(c.height-image.height*ratio)/2,image.width*ratio,image.height*ratio);
    return c;
}
async function addPhoto(input,target) {
    if (!input || busy || review || mode==='select') return;
    loading('Préparation de la photo…');
    try {
        const img=await picture(input);
        loading();
        error();
        if (target && state.marks.some(m=>m.id===target.id)) {
            const m=state.marks.find(a=>a.id===target.id);
            replace(m,{value:croppedImage(img,m.w,m.h)});
            selected=m.id;
            pending=placement=null;
            mode='text';
            render();
        } else {
            placement=target;
            pictureReady('photo',img);
        }
    } catch (e) {loading();error(e.message);}
}
function pictureReady(type,img) {
    setMode(type);
    pending = img;
    if (placement) place(placement);
    else controls();
    placement = null;
}
// A fitted mark belongs to its printed box. One click toggles it, or replaces
// the symbol if the user explicitly switched between a tick and a cross.
function toggleBox(target) {
    const guide = target.guide || target.id;
    const before = state.marks.find(m=>m.guide===guide);
    const tool = mode;
    error();
    deselect();
    if (markMode(tool)) mode=tool;
    if (before) {
        if (!target.optionGroup && markMode(tool) && before.type!==tool) replace(before,{type:tool,color:ink});
        else store({...state,marks:state.marks.filter(m=>m!==before)});
    } else {
        const mark = {...target,id:'add-'+(++serial),guide,page,value:true,color:ink,type:mode==='cross'?'cross':'tick'};
        const marks=target.optionGroup
            ? state.marks.filter(m=>m.page!==page || m.optionGroup!==target.optionGroup)
            : state.marks;
        store({...state,marks:[...marks,mark]});
    }
    render();
}
function place(target) {
    if (busy || review) return;
    const guide = !!target.id;
    if (guide && ['photo','sign'].includes(target.type) && !pending) return pick(target.type,target);
    const v = view();
    const type = mode==='text' && !lastAnswer ? (target.type || 'text') : mode==='date' ? 'text' : mode;
    if (guide && target.type==='tick' && markMode(type)) return toggleBox(target);
    const text = type==='text', image = type==='sign' || type==='photo';
    const isSlot = guide && target.type===type;
    let size = guide ? Math.min(defaultSize,Math.round(target.h*.81)) : defaultSize;
    size = clamp(size,5,72);
    let w = isSlot ? target.w : (text ? Math.min(162,v.width*.38) : 13);
    let h = isSlot ? target.h : (text ? size*1.25 : 13);
    let x = target.x, y = target.y;
    if (image) {
        if (!pending) return pick(type,target);
        if (!isSlot) {
            w = Math.min(type==='sign'?118:86,v.width*.34);
            h = Math.min(v.height*.36,w*pending.height/pending.width);
            w = h*pending.width/pending.height;
        } else if (type==='sign') {
            w = Math.min(w,h*pending.width/pending.height);
            h = w*pending.height/pending.width;
            y += target.h-h;
        }
    }
    if (!isSlot) {
        if (text) {
            if (!guide) y-=h*.7;
            w=Math.min(w,Math.max(28,v.width-x));
        } else {x-=w/2; y-=h/2;}
    }
    x=clamp(x,0,v.width-w);
    y=clamp(y,0,v.height-h);
    let value = text ? (lastAnswer || (mode==='date'?today():'')) : true;
    if (image) value=croppedImage(pending,w,h);
    if (text) value=boxValue(value,target);
    if (text && target.pattern && (value.length>target.cells || /\D/.test(value)))
        return error(target.pattern==='time' ? 'Choisissez une heure au format HH:MM.' : 'Choisissez une date au format JJ/MM/AAAA.');
    if (text && target.cells && value.length>target.cells) return error('La réponse dépasse le nombre de cases.');
    const m = {id:'add-'+(++serial), page, type, value, x,y,w,h,baseH:h,angle:target.angle || 0, size,color:ink,
        guide:isSlot ? target.id : undefined, label:target.label, max:target.cells, cells:target.cells};
    if (isSlot && text && target.pattern) Object.assign(m,{pattern:target.pattern,centers:target.centers,pitch:target.pitch});
    error();
    deselect();
    selected = m.id;
    const next = {...state,marks:[...state.marks,m]};
    if (text && !value) state=next;
    else store(next);
    render();
    if (text) choose(m,true);
}
function sheetPoint(e,paper=sheet) {
    const rect=paper.getBoundingClientRect(), ratio=rect.width/views[paper.dataset.index].width;
    return {x:(e.clientX-rect.left)/ratio,y:(e.clientY-rect.top)/ratio};
}

// Mobile browsers can retarget a tap to a neighbouring button, including a
// previously filled box. Use the original tap, but only commit on a real click.
let touchPoint;
stack.onpointerdown = e=>{
    const paper=e.target.closest('.pf-page:not([aria-busy])');
    touchPoint=paper && views[paper.dataset.index] && e.isPrimary && e.pointerType==='touch' ? sheetPoint(e,paper) : null;
};
stack.onpointercancel = ()=>{touchPoint=null;};
stack.addEventListener('click',e=>{
    const tap=touchPoint;
    touchPoint=null;
    if (busy || review || drag || !e.detail || (e.target!==sheet && !e.target.closest('.pf-checked,.pf-guide[data-type=tick]'))) return;
    const explicit = markMode(mode);
    if (!explicit && (mode!=='text' || lastAnswer || !$('guides').checked)) return;
    // Reserved fields remain excluded from automatic suggestions and Tab.
    const {x,y}=tap || sheetPoint(e);
    const square=checkboxAt(hints[page],x,y,explicit ? (tap?9:5)/scale() : 0);
    if (!square) return;
    e.stopImmediatePropagation();
    toggleBox(square);
},true);
stack.onclick = e=>{
    if (busy || review || mode==='select' || drag || e.target!==sheet) return;
    const {x,y} = sheetPoint(e);
    const snap = $('guides').checked && unused().find(m=>x>=m.x-2 && x<=m.x+m.w+2 && y>=m.y-2 && y<=m.y+m.h+3);
    place(snap || {x,y});
};
function zoomTo(amount) {
    if (!canvas || !view()) return;
    zoom = clamp(amount,1,4);
    papers.resize(()=>{stack.style.width = (100*zoom)+'%';});
    controls();
    drafts.moved();
}
async function readPage(source,documentForm,index,known=false) {
    const {canvas,viewport} = await source.editPage(index,false,180);
    const fields=documentForm.pages[index];
    const projected=known ? fields : fields.map(f=>project(f,viewport));
    const populated=projected.filter(m=>m.cells && documentForm.initial.get(m.key));
    if (populated.length) await source.clearFieldPixels(index,canvas,viewport,populated);
    if (known) return {canvas};
    const labels = await source.formLabels(index,viewport).catch(()=>[]);
    const list = detect(canvas,viewport.width,viewport.height,labels,projected);
    return {canvas,viewport,labels,projected,list};
}

function rememberPage(index,result) {
    if (!views[index]) {
        // New date/time guides change the sort order. Match older drafts by
        // position instead of hiding an unrelated field at the old index.
        const saved=state.marks.filter(m=>m.page===index && m.guide);
        hints[index]=result.list.map(m=>{
            const pos=saved.findIndex(a=>a.pattern===m.pattern && a.optionGroup===m.optionGroup &&
                (a.type===m.type || (a.type==='cross' && m.type==='tick')) && overlaps(a,m));
            const match=pos<0 ? null : saved.splice(pos,1)[0];
            const id=match?.guide || ['slot',index,m.type,m.x.toFixed(1),m.y.toFixed(1)].join('-');
            return {...m,id};
        });
        form.pages[index]=result.projected;
        views[index]=pageViews[index]=result.viewport;
        textPages[index]=result.labels;
    }
}
async function loadSheet(p,preview) {
    const source=reader, index=p.index;
    let base=p.canvas;
    if (!base) {
        const result=await readPage(source,form,index,!!views[index]);
        if (reader!==source) return;
        rememberPage(index,result);
        base=result.canvas;
    }
    return {canvas:base,preview:preview && (await preview.editPage(index,false,145)).canvas};
}
function activateSheet(p) {
    selection.clear();
    selected=merging=lastInput=null;
    abandonEmpty();
    sheet=p.node;
    page=p.index;
    canvas=p.canvas;
    panel();
    drafts.save();
}

async function showPage(index) {
    if (busy || index<0 || index>=count) return;
    error();
    if (await papers.go(index)===false) {
        ui('page').value=page;
        error('Impossible d’afficher cette page. Vos autres réponses sont conservées.');
    }
}

function reset() {
    drafts.stop();
    endTransfer();
    closePreview();
    navigation.reset();
    reader?.close();
    file = reader = form = canvas = drag = placement = signature = null;
    native = new Map();
    undo=[]; redo=[]; views=[]; pageViews=[]; hints=[]; textPages=[]; scanWords=[];
    replacement=null;
    selection.clear();
    saved=state=blank();
    selected=merging=pending=lastAnswer=null;
    page=0; count=0; serial=0;
    review=false; mode='text'; zoom=1; started=false;
    defaultSize=11; ink='#172443';
    $('guides').checked=true;
    side.value='';
    ui('color').value=ink;
    ui('name').textContent=ui('label').textContent='';
    ui('values').replaceChildren();
    ui('picture').value=$('document-file').value='';
    ui('sign-ok').disabled=true;
    clearSignature();
    stack.classList.remove('pf-selecting');
    papers.reset();
    sheet=null;
    ui('welcome').hidden=false;
    ui('work').hidden=true;
    loading();
    error();
}
function requestChange(input=null) {
    if (busy) return;
    if (!dirty() && !drafts.active()) return input ? openFile(input) : reset();
    replacement=input;
    ui('unsaved-title').textContent=input ? 'Remplacer le document ?' : 'Retirer le document ?';
    ui('unsaved-info').textContent=drafts.online()
        ? 'Cette action supprime le brouillon du compte sur tous vos appareils. Pour le conserver, choisissez « Continuer à remplir » puis « Pause ».'
        : drafts.active()
        ? 'Cette action efface le brouillon de ce document. Pour le retrouver plus tard, choisissez « Continuer à remplir » puis « Pause ». Votre fichier d’origine restera intact.'
        : 'Les réponses non téléchargées seront perdues. Votre fichier d’origine restera intact.';
    ui('discard').textContent=input ? 'Remplacer' : 'Retirer';
    ui('unsaved').showModal();
}
async function openFile(input,draft) {
    if (busy || !input) return;
    loading('Lecture du formulaire sur votre appareil…');
    error();
    // Keep the entire session until the replacement has been parsed and rendered.
    const source=new Reader();
    try {
        const nextFile=input==='sample' ? exampleFile(await example()) : input;
        const type=await inspect(nextFile);
        const pages=await source.open(nextFile);
        const nextForm=type==='pdf' ? await inspectFields(nextFile,pages) : {pages:[[]],initial:new Map(),photo:true};
        const position=draft?.row;
        const initial=position?.page || 0;
        const first=await readPage(source,nextForm,initial);
        const sizes=await Promise.all(nextForm.pages.map((_,i)=>i!==initial ? source.pageView(i).catch(()=>null) : first.viewport));
        if (draft?.state.marks.some(m=>!sizes[m.page])) throw new ConversionError('Impossible de restaurer les pages annotées. Le brouillon est conservé.');
        if (file) await drafts.discard().catch(()=>{throw new ConversionError('Impossible de retirer le brouillon. Vérifiez les autres onglets.');});
        reset();
        file=nextFile;
        reader=source;
        form=nextForm;
        count=pages;
        pageViews=sizes;
        if (draft) {
            state=draft.state;
            ({zoom,serial,ink,defaultSize}=position);
            $('guides').checked=position.guides;
            setSideHidden(position.sideHidden);
        }
        for (const m of form.pages.flat()) native.set(m.key,m);
        ui('name').textContent=file.name;
        ui('page').replaceChildren(...Array.from({length:count},(_,i)=>new Option('Page '+(i+1),i)));
        ui('count').textContent='sur '+count;
        ui('work').hidden=false;
        ui('welcome').hidden=true;
        navigation.reset(reader,count);
        if (position?.railHidden) navigation.expand(false);
        rememberPage(initial,first);
        papers.reset(sizes.map(v=>v || first.viewport),first.canvas,position);
        if (position?.selected) {
            const field=answers().find(m=>m.id===position.selected);
            if (field) choose(field);
        }
        drafts.start(draft);
        ui('work').scrollIntoView({block:'start'});
    } catch (e) {
        if (source===reader) reset();
        else source.close();
        const reason=e instanceof ConversionError ? e.message : ['PasswordException','EncryptedPDFError'].includes(e.name)
            ? 'Ce PDF est protégé. Choisissez une copie non chiffrée.'
            : 'Formulaire illisible. Choisissez un PDF, une photo JPG ou PNG lisible.';
        error(reason+(file ? ' Votre document actuel est conservé.' : ''));
    } finally { loading(); }
}
// The hand-off to the editor stays local, including for a synced draft.
function endTransfer() {
    clearTimeout(transferTimer);
    transferChannel?.close();
    transferChannel=transferFile=null;
}
ui('correct').onclick=()=>prepare(false,true);
ui('cancel-transfer').onclick=()=>ui('transfer').close();
ui('transfer').onclose=()=>{if (!transferChannel) transferFile=null;};
ui('editor').onclick=e=>{
    if (!transferFile || !window.BroadcastChannel || !window.crypto?.randomUUID) {
        e.preventDefault();
        ui('transfer').close();
        return error('Ce navigateur ne permet pas le transfert entre onglets. Téléchargez la copie et ouvrez-la dans l’éditeur PDF.');
    }
    const token='form-copy-'+crypto.randomUUID();
    ui('editor').hash=token;
    const channel=transferChannel=new BroadcastChannel(token);
    const index=page;
    channel.onmessage=event=>{
        if (event.data!=='ready' || channel!==transferChannel) return;
        channel.postMessage({file:transferFile,page:index});
        endTransfer();
    };
    transferTimer=setTimeout(()=>{
        endTransfer();
        selection.feedback('Transfert expiré. Vérifiez que le nouvel onglet a pu s’ouvrir.');
    },60000);
    ui('transfer').close();
};
async function prepare(preview=false,transfer=false) {
    if (busy) return;
    error();
    const bad=state.marks.find(m=>textField(m) && m.value && !layout(m,m.value).fits) ||
        form.pages.flat().filter(m=>state.formats.get(m.key)?.free && pageViews[m.page])
            .map(m=>effective(views[m.page] ? m : project(m,pageViews[m.page])))
            .find(m=>valueOf(m) && !layout(m,valueOf(m)).fits);
    if (bad) {
        closePreview();
        if (page!==bad.page) await showPage(bad.page);
        if (page===bad.page) {
            selected=bad.id;
            render();
            ids(bad.id).scrollIntoView({block:'center'});
        }
        return error('Une réponse dépasse sa zone sur la page '+(bad.page+1)+'. '+(bad.native?'Raccourcissez le texte.':'Élargissez-la ou raccourcissez le texte.'));
    }
    loading(preview ? 'Préparation de l’aperçu…' : 'Préparation de votre copie PDF…');
    try {
        // Preview the exact PDF that will be downloaded, including native widget appearances.
        if (!previewFile && started) $('pdf-form').dispatchEvent(new Event('form-process'));
        const output=previewFile || new File([
            await exportCopy(file,form.photo ? canvas : null,pageViews,native,state)
        ],'copie.pdf',{type:'application/pdf'});
        if (!previewFile && started) $('pdf-form').dispatchEvent(new Event('form-ready'));
        if (transfer) {
            if (output.size>20*1024*1024) return error('Cette copie dépasse la limite de 20 Mo de l’éditeur.');
            endTransfer();
            transferFile=new File([output],file.name.replace(/\.[^.]+$/,'')+'-copie.pdf',{type:'application/pdf'});
            ui('transfer').showModal();
            return;
        }
        if (preview) {
            deselect();
            previewReader=new Reader();
            await previewReader.open(output);
            const previewPage=(await previewReader.editPage(page,false,145)).canvas;
            previewFile=output;
            review=true;
            papers.review(previewReader,previewPage);
            render();
            return;
        }
        if (!await allowDownload([file], count)) return;
        const link=document.createElement('a');
        const url=URL.createObjectURL(output);
        link.href=url;
        link.download=file.name.replace(/\.[^.]+$/,'')+'-rempli.pdf';
        link.click();
        setTimeout(()=>URL.revokeObjectURL(url),60000);
        saved=state;
        ui('hint').textContent='Copie préparée. Vous pouvez encore modifier vos réponses ici.';
    } catch (e) {
        if (preview) {closePreview();render();}
        error(e instanceof ConversionError ? e.message : 'La copie n’a pas pu être créée. Vérifiez le format des champs ou réduisez la taille du document.');
    } finally {loading();}
}

const clearSignature=attachPen($('signature-pad'),ui('color'),img=>{
    signature=img;
    ui('sign-ok').disabled=false;
});
ui('erase').onclick=()=>{clearSignature();signature=null;ui('sign-ok').disabled=true;};
ui('cancel').onclick=()=>ui('sign-dialog').close();
ui('sign-ok').onclick=()=>{ui('sign-dialog').close();pictureReady('sign',signature);};
ui('picture').onchange=e=>addPhoto(e.target.files[0],placement);
ui('new-photo').onclick=()=>pick('photo',current());
window.addEventListener('paste',e=>{
    if (!file || busy || review || mode==='select' || document.querySelector('.pf dialog[open]')) return;
    const image=Array.from(e.clipboardData?.files || []).find(f=>/^image\/(png|jpeg)$/.test(f.type));
    if (!image || e.clipboardData.getData('text/plain')) return;
    e.preventDefault();
    addPhoto(image,current()?.type==='photo' ? current() : undefined);
});
modes.forEach(button=>button.onclick=()=>{
    const type=button.dataset.place;
    const was=mode;
    setMode('text');
    if (was===type && type!=='text') return;
    if (type==='sign' || type==='photo') pick(type);
    else setMode(type);
});
ui('back').onclick=()=>setMode('text');
ui('read').onclick=async()=>{
    if (busy || mode!=='select') return;
    loading('Lecture du texte sur votre appareil…');
    try {
        const words=await reader.formWords(canvas,view(),n=>{
            ui('progress').textContent='Lecture du texte… '+Math.round(n*100)+' %';
        });
        if (!words.length) return selection.feedback('Aucun texte lisible détecté. Essayez une image plus nette.');
        scanWords[page]=words;
        render();
        selection.feedback('Texte reconnu. Vérifiez les mots et les chiffres avant de les réutiliser.');
    } catch { selection.feedback('Lecture impossible. Réessayez avec un scan plus net.'); }
    finally { loading(); }
};
ui('date').onclick=()=>{updateText(today());render();};
ui('picker').onchange=event=>{
    const m=current();
    if (!m?.pattern || !m.cells) return;
    updateText(event.target.value);
};
ui('free').onclick=()=>changeLayout(true);
ui('original').onclick=()=>changeLayout(false);
ui('inline-free').onclick=()=>changeLayout(!current()?.free);
ui('bold').onclick=ui('inline-bold').onclick=()=>formatText(BOLD);
ui('italic').onclick=ui('inline-italic').onclick=()=>formatText(ITALIC);
document.addEventListener('selectionchange',()=>{
    if (document.activeElement===side || document.activeElement?.matches('.pf-input')) {
        const m=current();
        if (textField(m)) formatButtons(m);
    }
});
ui('jump').onclick=()=>nextField();
ui('remove').onclick=remove;
ui('done').onclick=()=>{deselect();render();};
$('guides').onchange=()=>{deselect();render();drafts.moved();};
ui('review').onclick=()=>review ? setMode('text') : prepare(true);
side.oninput=()=>updateText(side.value,side);
ui('size').onchange=()=>{
    const m=current();
    if (!m || m.native) return;
    defaultSize=clamp(Math.round(+ui('size').value || 11),5,72);
    const height=Math.min(view().height-m.y,Math.max(m.baseH,defaultSize*1.2*m.value.split('\n').length));
    replace(m,{size:defaultSize,h:height});
    render();
};
ui('color').oninput=()=>pickColor(ui('color').value);
for (const button of swatches) button.onclick=()=>pickColor(button.dataset.ink);
ui('up').onclick=()=>nudge(-.5);
ui('down').onclick=()=>nudge(.5);
ui('page').onchange=e=>showPage(Number(e.target.value));
ui('prev').onclick=()=>showPage(page-1);
ui('next').onclick=()=>showPage(page+1);
const sideToggle=ui('toggle-side');
sideToggle.onmousedown=e=>{if (e.button===0) e.preventDefault();};
function setSideHidden(hidden) {
    const aside=ui('side');
    aside.hidden=hidden;
    sideToggle.title=aside.hidden ? 'Afficher le panneau' : 'Masquer le panneau';
    sideToggle.querySelector('span').textContent=sideToggle.title;
    sideToggle.setAttribute('aria-label',sideToggle.title);
    sideToggle.setAttribute('aria-expanded',String(!aside.hidden));
}
sideToggle.onclick=()=>papers.resize(()=>{setSideHidden(!ui('side').hidden);drafts.moved();});
ui('toggle-pages').addEventListener('click',drafts.moved);
ui('in').onclick=()=>zoomTo(zoom+.25);
ui('out').onclick=()=>zoomTo(zoom-.25);
ui('zoom').onclick=()=>zoomTo(1);
ui('undo').onclick=()=>travel(undo,redo);
ui('redo').onclick=()=>travel(redo,undo);
ui('close').onclick=()=>requestChange();
ui('replace').onclick=()=>$('document-file').click();
ui('stay').onclick=()=>ui('unsaved').close();
ui('unsaved').onclose=()=>{replacement=null;};
ui('discard').onclick=async()=>{
    const input=replacement;
    ui('unsaved').close();
    if (input) openFile(input);
    else {
        loading('Retrait du document…');
        try {await drafts.discard();reset();}
        catch {loading();error('Impossible de retirer le brouillon. Vérifiez les autres onglets.');}
    }
};
$('browse').onclick=()=>$('document-file').click();
$('document-file').onchange=e=>{
    const input=e.target.files[0];
    e.target.value='';
    if (input) requestChange(input);
};
$('sample').onclick=()=>openFile('sample');
$('download').onclick=()=>prepare();
$('drop').ondragover=e=>{e.preventDefault();$('drop').classList.add('hover');};
$('drop').ondragleave=()=>$('drop').classList.remove('hover');
$('drop').ondrop=e=>{
    e.preventDefault();
    $('drop').classList.remove('hover');
    if (e.dataTransfer.files.length!==1) return error('Ouvrez un seul formulaire à la fois.');
    openFile(e.dataTransfer.files[0]);
};
window.addEventListener('beforeunload',event=>{if (dirty() && !drafts.saved(state)) {event.preventDefault();event.returnValue=true;}});
window.addEventListener('keydown',e=>{
    if (!file || busy || review || e.isComposing || document.querySelector('.pf dialog[open]')) return;
    const editing=e.target.matches('input,textarea,select');
    if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.target===side || e.target.matches('.pf-input')) && /^[bi]$/i.test(e.key)) {
        e.preventDefault();
        formatText(e.key.toLowerCase()==='b' ? BOLD : ITALIC);
    }
    if (e.key==='Escape') {deselect();render();}
    if (e.key==='Tab' && !e.shiftKey && (e.target===side || e.target.matches('.pf-input')) && nextField(true)) e.preventDefault();
    if (!editing && (e.ctrlKey || e.metaKey)) {
        if (e.key==='z') {e.preventDefault();travel(undo,redo);}
        if (e.key==='y') {e.preventDefault();travel(redo,undo);}
    }
    if (!editing && selected && e.key==='Delete') remove();
});
let lastWidth=0;
new ResizeObserver(()=>{
    if (canvas && stack.clientWidth && lastWidth!==stack.clientWidth) {
        lastWidth=stack.clientWidth;
        if (mode==='select') return render();
        if (review) return;
        papers.redraw(index=>index!==page);
        // A responsive layout change must not destroy the live input or its caret.
        const ratio=scale();
        sheet.style.setProperty('--edge-inset',ratio+'px');
        for (const field of answers()) {
            const node=ids(field.id);
            if (textField(field)) styleText(node,field);
            if (field.type==='choice') node.querySelector('select').style.fontSize=ratio*field.size+'px';
        }
    }
}).observe(stack);
loading();

receiveScan(
    scan => { if (!file && !busy) requestChange(scan); },
    message => { if (!file && !busy) error(message); }
);
