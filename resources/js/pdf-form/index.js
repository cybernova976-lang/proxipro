import {Reader, ConversionError, inspect} from '../pdf-word/reader.js';
import {picture, attachPen} from '../pdf-editor/artwork.js';
import {detect, overlaps} from './detect.js';
import {example, exportCopy, inspectFields, layout, project} from './document.js';

const $ = id => document.getElementById(id);
const ui = suffix => $('pf-'+suffix);
const sheet = ui('sheet'), scroll = ui('scroll'), side = ui('value');
const today = () => new Date().toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit',year:'numeric'});
const modes = document.querySelectorAll('[data-place]');
const mobile = () => matchMedia('(max-width:800px)').matches;
const clamp = (n,low,high) => Math.max(low,Math.min(high,n));
const names = {text:'Texte',tick:'Case à cocher',cross:'Croix',photo:'Photo',sign:'Signature',radio:'Choix',choice:'Liste'};
const blank = () => ({values:new Map(),marks:[]});
let file, reader, form, canvas, page = 0, count = 0, views = [], hints = [], native = new Map();
let started = false, busy = false, review = false, zoom = 1, mode = 'text', selected, serial = 0;
let state = blank(), saved = state, undo = [], redo = [], merging, drag;
let previewReader, previewPage, previewFile;
let placement, signature, pending, lastAnswer, defaultSize = 11, ink = '#172443';

const view = () => views[page];
const scale = () => sheet.getBoundingClientRect().width/view().width;
const answers = () => [...form.pages[page],...state.marks.filter(m=>m.page===page)];
const valueOf = m => m.native ? (state.values.get(m.key) ?? form.initial.get(m.key)) : m.value;
const current = () => selected && answers().find(m=>m.id===selected);
const visible = m => m.type==='radio' ? valueOf(m)===m.option : !!valueOf(m);
const textField = m => m?.type==='text';
const ids = id => Array.from(sheet.querySelectorAll('.pf-answer')).find(n=>n.dataset.id===id);
const dirty = () => saved !== state && (state.values.size || state.marks.some(m=>m.value) || saved.values.size || saved.marks.some(m=>m.value));
const element = (tag, cls, label) => {
    const node = document.createElement(tag);
    node.className = cls;
    if (label) {node.setAttribute('aria-label',label); node.title = label;}
    return node;
};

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
}
function store(next, group) {
    if (!group || group !== merging) {
        undo.push(state);
        if (undo.length>90) undo.shift();
    }
    merging = group;
    redo = [];
    state = next;
}
function replace(m, patch, group) {
    if (m.native) {
        const values = new Map(state.values);
        if (patch.value===form.initial.get(m.key)) values.delete(m.key);
        else values.set(m.key,patch.value);
        store({...state,values},group);
    } else {
        store({...state,marks:state.marks.map(a=>a.id===m.id ? {...a,...patch} : a)},group);
    }
}
function travel(from, to) {
    if (busy || !from.length) return;
    to.push(state);
    state = from.pop();
    abandonEmpty();
    selected = merging = null;
    render();
}

function controls() {
    ui('undo').disabled = !undo.length || review;
    ui('redo').disabled = !redo.length || review;
    ui('prev').disabled = page===0;
    ui('next').disabled = page===count-1;
    ui('page').value = page;
    ui('in').disabled = zoom>=4;
    ui('out').disabled = zoom<=1;
    ui('zoom').textContent = Math.round(zoom*100)+' %';
    ui('review').setAttribute('aria-pressed',String(review));
    ui('work').classList.toggle('pf-review',review);
    $('guides').disabled = review;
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
    ui('jump').hidden = review || !available.some(guided);
    const msg = ui('hint');
    if (review) msg.textContent = 'Vérifiez votre PDF avant de le télécharger. Touchez « Aperçu » à nouveau pour continuer à remplir.';
    else if (pending) msg.textContent = 'Touchez le document pour placer '+(mode==='photo'?'la photo.':'votre signature.');
    else if (mode!=='text') msg.textContent = 'Touchez le document pour placer '+({tick:'une coche.',cross:'une croix.',date:'la date du jour.'})[mode];
    else if (current()) msg.textContent = current().native ? 'Ce champ du PDF reste modifiable.' : 'Déplacez la réponse avec la poignée de gauche et ajustez sa taille à droite.';
    else msg.textContent = (available.length && $('guides').checked ? available.length+' zone'+(available.length>1?'s':'')+' sur cette page. Touchez un repère ou ' : 'Touchez ' )+'un espace libre pour écrire.';
    const notes = [];
    if (hints[page].some(g=>g.reserved)) notes.push('Les zones réservées à l’administration sont ignorées par le guide.');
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
    return [...form.pages[page],...hints[page].filter(g=>!g.reserved)].sort((a,b)=>Math.abs(a.y-b.y)<5 ? a.x-b.x : a.y-b.y);
}
function unused() {
    const items = state.marks.filter(a=>a.page===page);
    return hints[page].filter(g=>!g.reserved && !items.some(m=>m.guide===g.id || overlaps(g,m)));
}
function box(node,m) {
    const v = view();
    Object.assign(node.style, {left:100*m.x/v.width+'%',top:100*m.y/v.height+'%',
        width:100*m.w/v.width+'%',height:100*m.h/v.height+'%',transform:'rotate('+m.angle+'deg)'});
}
function styleText(node,m) {
    const text = valueOf(m), fit = layout(m,text);
    const ratio = scale();
    node.style.color = m.color || '#121827';
    node.style.fontSize = fit.size*ratio+'px';
    node.style.setProperty('--edge-inset',ratio+'px');
    node.classList.toggle('invalid',!fit.fits && !m.native && !review);
    const input = node.querySelector('.pf-input');
    if (m.cells) {
        const glyphs = Array.from(text);
        node.querySelectorAll('.pf-cells i').forEach((cell,i)=>cell.textContent=glyphs[i] || '');
    }
    if (input) {
        input.style.height = (m.multiline && m.native ? '100%' : (1.16*fit.lines.length)+'em');
        input.style.textAlign = m.align || 'left';
    }
    if (selected === m.id) {
        ui('fit').hidden = m.native || !text || (fit.fits && fit.size >= m.size-.2);
        ui('fit').textContent = fit.fits ? 'Taille ajustée à '+fit.size.toLocaleString('fr-FR')+' pt.' : 'Texte trop long. Élargissez la zone ou raccourcissez la réponse.';
    }
}
function reuse() {
    const prior = new Set();
    for (const item of state.marks) if (item.type==='text' && item.value && item.id!==selected) prior.add(item.value);
    for (const [k,v] of state.values) if (native.get(k)?.type==='text' && v && k!==current()?.key) prior.add(v);
    ui('values').replaceChildren();
    ui('reuse').hidden = review || !prior.size;
    for (const value of [...prior].reverse()) {
        const button = element('button','',value);
        button.textContent = value;
        button.onclick = ()=>{
            const m = current();
            if (textField(m)) {
                if (m.max && value.length>m.max) return error('Cette réponse dépasse la limite de '+m.max+' caractères.');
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
function panel() {
    const m = current(), isText = textField(m);
    ui('panel').hidden = !m;
    if (m) {
        ui('label').textContent = (m.label || names[m.type]) + (m.required?' *':'');
        side.hidden = ui('date').hidden = !isText;
        ui('style').hidden = !isText || !!m.native;
        ui('fit').hidden = true;
        ui('remove').textContent = m.native ? 'Vider' : 'Retirer';
        if (isText) {
            side.maxLength = m.max || 3000;
            side.value = valueOf(m);
            ui('color').value = m.color || ink;
            ui('size').value = m.size;
            styleText(ids(m.id),m);
        }
    }
    controls();
    reuse();
}
function updateText(value) {
    const m = current();
    if (!textField(m)) return;
    if ((!m.multiline && m.native) || m.cells) value = value.replace(/[\r\n]+/g,' ');
    if (m.max && value.length>m.max) return error('Cette réponse dépasse la limite de '+m.max+' caractères.');
    if (value !== valueOf(m)) {
        const patch = {value};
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
    if (side.value!==value) side.value=value;
    for (const field of answers().filter(a=>a.id===m.id || (m.native && a.key===m.key))) {
        const node = ids(field.id);
        const input = node.querySelector('.pf-input');
        if (input && input.value!==value) input.value=value;
        box(node,field);
        styleText(node,field);
    }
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
    b.onlostpointercapture=()=>{if (drag) {drag=merging=null;render();}};
    node.append(b);
}
function choose(m,focus=false) {
    selected = m.id;
    merging = null;
    for (const node of sheet.querySelectorAll('.active')) {
        node.classList.remove('active');
        node.querySelectorAll('.pf-move,.pf-grip').forEach(b=>b.remove());
    }
    const node = ids(m.id);
    node.classList.add('active');
    if (!m.native) {handle(node,m,true);handle(node,m,false);}
    panel();
    if (focus && textField(m)) {
        const target = mobile() || m.cells ? side : node.querySelector('.pf-input');
        target.focus({preventScroll:true});
        target.select();
        if (target===side) side.scrollIntoView({block:'nearest'});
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
    scroll.scrollTop = center-scroll.clientHeight/2;
    scroll.scrollLeft = target.x*scale()-scroll.clientWidth*.25;
    if (filled) choose(filled,true);
    else if (g.native) choose(g,true);
    else {
        setMode('text');
        place(g);
    }
    return true;
}
function answerNode(m) {
    const text = textField(m), choice = m.type==='choice';
    const node = element(text || choice ? 'div':'button','pf-target pf-answer',m.label || names[m.type]);
    node.dataset.id = m.id;
    node.dataset.type = m.type;
    if (m.native) {
        node.classList.add('pf-native');
        if (!review && $('guides').checked) node.classList.add('reveal');
    }
    box(node,m);
    if (text) {
        const value = valueOf(m);
        if (m.cells) {
            const print = element('div','pf-print pf-cells');
            for (let i=0;i<m.cells;i++) print.append(element('i',''));
            node.append(print);
        } else {
            const input = element(m.native && !m.multiline?'input':'textarea','pf-input',m.label || 'Votre réponse');
            input.value = value;
            input.spellcheck = false;
            input.autocomplete = 'off';
            input.maxLength = m.max || 3000;
            if (input.tagName==='TEXTAREA') input.wrap = 'off';
            input.onfocus = ()=>{if (selected!==m.id) choose(m);};
            input.oninput = ()=>updateText(input.value);
            node.append(input);
        }
        styleText(node,m);
    } else if (choice) {
        const select = element('select','',m.label);
        const options = m.options.slice();
        if (!options.some(o=>o.value==='')) options.unshift({value:'',label:' '});
        for (const opt of options) select.add(new Option(opt.label,opt.value));
        select.value = valueOf(m);
        select.style.fontSize = scale()*m.size+'px';
        select.disabled = review;
        select.onchange=()=>{replace(m,{value:select.value});selected=m.id;render();};
        select.onfocus=()=>choose(m);
        node.append(select);
    } else if (m.type==='photo' || m.type==='sign') {
        node.append(m.value);
    } else {
        if (visible(m)) {
            const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
            svg.setAttribute('viewBox','0 0 24 24');
            const path = document.createElementNS(svg.namespaceURI,'path');
            path.setAttribute('d',m.type==='tick'?'M3 12l7 7L22 4':m.type==='cross'?'M5 5l14 14M5 19 19 5':'M12 6a6 6 0 1 1-.01 0Z');
            if (m.type==='radio') path.setAttribute('fill','currentColor');
            svg.append(path);
            svg.style.color=m.color || '#15203c';
            node.append(svg);
        }
        node.setAttribute('aria-pressed',String(visible(m)));
    }
    node.onclick=e=>{
        if (review || e.target.closest('.pf-grip,.pf-move')) return;
        if (m.native && ['tick','radio'].includes(m.type)) {
            replace(m,{value:m.type==='radio'?m.option:!valueOf(m)});
            selected=m.id;
            render();
        } else if (text && (lastAnswer || mode==='date')) {
            const value=lastAnswer || today();
            if (m.max && value.length>m.max) return error('La réponse dépasse la limite de '+m.max+' caractères.');
            mode='text';
            lastAnswer=null;
            choose(m);
            updateText(value);
        } else if (text && (mobile() || m.cells || e.target===node)) choose(current()?.id===m.id?current():m,true);
        else if (selected!==m.id) choose(m);
        else if (['tick','cross'].includes(m.type)) remove();
    };
    return node;
}
function render() {
    const ratio = scale();
    sheet.style.setProperty('--edge-inset',ratio+'px');
    sheet.replaceChildren(review ? previewPage : canvas);
    if (review) return panel();
    if ($('guides').checked) for (const m of unused()) {
        const btn = element('button','pf-target pf-guide',m.label || names[m.type]);
        btn.dataset.type = m.type;
        box(btn,m);
        if (m.type==='sign') btn.textContent='Signer';
        btn.onclick=()=>place(m);
        sheet.append(btn);
    }
    for (const m of answers()) sheet.append(answerNode(m));
    if (current()) choose(current());
    else panel();
}

function remove() {
    const m = current();
    if (!m) return;
    if (m.native) replace(m,{value:m.type==='tick'?false:''});
    else store({...state,marks:state.marks.filter(a=>a.id!==selected)});
    selected=null;
    render();
}
function abandonEmpty() {
    if (!state.marks.some(m=>!m.value)) return;
    state = {...state,marks:state.marks.filter(m=>m.value)};
}
function deselect() {
    selected = merging = lastAnswer = pending = null;
    mode = 'text';
    abandonEmpty();
}
function closePreview() {
    previewReader?.close();
    previewReader=previewPage=previewFile=null;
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
function pictureReady(type,img) {
    setMode(type);
    pending = img;
    if (placement) place(placement);
    else controls();
    placement = null;
}
function place(target) {
    if (busy || review) return;
    const guide = !!target.id;
    if (guide && ['photo','sign'].includes(target.type) && !pending) return pick(target.type,target);
    const v = view();
    const type = mode==='text' && !lastAnswer ? (target.type || 'text') : mode==='date' ? 'text' : mode;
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
        if (guide && target.type==='tick') {
            w=h=Math.min(target.w,target.h);
        } else if (text) {
            if (!guide) y-=h*.7;
            w=Math.min(w,Math.max(28,v.width-x));
        } else {x-=w/2; y-=h/2;}
    }
    x=clamp(x,0,v.width-w);
    y=clamp(y,0,v.height-h);
    let value = text ? (lastAnswer || (mode==='date'?today():'')) : true;
    if (image) {
        const c = document.createElement('canvas');
        const factor = Math.min(6,1400/Math.max(w,h));
        c.width = Math.max(1,Math.round(w*factor));
        c.height = Math.max(1,Math.round(h*factor));
        const ratio = Math.max(c.width/pending.width,c.height/pending.height);
        c.getContext('2d').drawImage(pending,(c.width-pending.width*ratio)/2,(c.height-pending.height*ratio)/2,pending.width*ratio,pending.height*ratio);
        value = c;
    }
    if (target.cells===8 && mode==='date') value=value.replaceAll('/','');
    if (target.cells && value.length>target.cells) return error('La réponse dépasse le nombre de cases.');
    const m = {id:'add-'+(++serial), page, type, value, x,y,w,h,baseH:h,angle:target.angle || 0, size,color:ink,
        guide:target.id, label:target.label, max:target.cells, cells:target.cells};
    error();
    deselect();
    selected = m.id;
    const next = {...state,marks:[...state.marks,m]};
    if (text && !value) state=next;
    else store(next);
    render();
    if (text) choose(m,true);
}
sheet.onclick = e=>{
    if (busy || review || drag || e.target!==sheet) return;
    const rect = sheet.getBoundingClientRect();
    const x = (e.clientX-rect.left)/scale(), y = (e.clientY-rect.top)/scale();
    const snap = $('guides').checked && unused().find(m=>x>=m.x-2 && x<=m.x+m.w+2 && y>=m.y-2 && y<=m.y+m.h+3);
    place(snap || {x,y});
};
function zoomTo(amount) {
    if (!canvas || !view()) return;
    const old = zoom;
    zoom = clamp(amount,1,4);
    const x = (scroll.scrollLeft+scroll.clientWidth/2)/old;
    const y = (scroll.scrollTop+scroll.clientHeight/2)/old;
    sheet.style.width = (100*zoom)+'%';
    render();
    scroll.scrollLeft = zoom*x-scroll.clientWidth/2;
    scroll.scrollTop = zoom*y-scroll.clientHeight/2;
}
async function showPage(index) {
    if (busy || index<0 || index>=count) return;
    error();
    loading('Ouverture de la page '+(index+1)+'…');
    try {
        const result = await reader.editPage(index,false,180);
        const v = result.viewport;
        if (!views[index]) {
            const labels = await reader.formLabels(index,v).catch(()=>[]);
            const fields = form.pages[index].map(f=>project(f,v));
            const list = detect(result.canvas,v.width,v.height,labels,fields);
            hints[index]=list.map((m,i)=>({...m,id:'guide-'+index+'-'+i}));
            form.pages[index]=fields;
            views[index]=v;
        }
        if (review) previewPage = (await previewReader.editPage(index,false,145)).canvas;
        page = index;
        canvas=result.canvas;
        deselect();
        ui('work').hidden=false;
        ui('welcome').hidden=true;
        sheet.style.width=100*zoom+'%';
        render();
        scroll.scrollTo(0,0);
    } catch (e) {
        if (!canvas) throw e;
        ui('page').value=page;
        error('Impossible d’afficher cette page. Vos autres réponses sont conservées.');
    } finally { loading(); }
}

function reset() {
    closePreview();
    reader?.close();
    file = reader = form = canvas = drag = placement = signature = null;
    native = new Map();
    undo=[]; redo=[]; views=[]; hints=[];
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
    sheet.replaceChildren();
    ui('welcome').hidden=false;
    ui('work').hidden=true;
    loading();
    error();
}
async function openFile(input) {
    if (busy || file || !input) return;
    loading('Lecture du formulaire sur votre appareil…');
    error();
    try {
        file = input==='sample' ? await example() : input;
        const type = await inspect(file);
        reader = new Reader();
        count = await reader.open(file);
        form = type==='pdf' ? await inspectFields(file,count) : {pages:[[]],initial:new Map(),photo:true};
        for (const m of form.pages.flat()) native.set(m.key,m);
        ui('name').textContent=file.name;
        ui('page').replaceChildren(...Array.from({length:count},(_,i)=>new Option('Page '+(i+1),i)));
        ui('count').textContent='/ '+count;
        zoom=1;
        loading();
        await showPage(0);
        ui('work').scrollIntoView({block:'start'});
    } catch (e) {
        reset();
        error(e instanceof ConversionError ? e.message : ['PasswordException','EncryptedPDFError'].includes(e.name)
            ? 'Ce PDF est protégé. Choisissez une copie non chiffrée.'
            : 'Formulaire illisible. Choisissez un PDF, une photo JPG ou PNG lisible.');
    }
}
async function prepare(preview=false) {
    if (busy) return;
    error();
    const bad=state.marks.find(m=>textField(m) && m.value && !layout(m,m.value).fits);
    if (bad) {
        closePreview();
        if (page!==bad.page) await showPage(bad.page);
        if (page===bad.page) {
            selected=bad.id;
            render();
            ids(bad.id).scrollIntoView({block:'center'});
        }
        return error('Une réponse dépasse sa zone sur la page '+(bad.page+1)+'. Élargissez-la ou raccourcissez le texte.');
    }
    loading(preview ? 'Préparation de l’aperçu…' : 'Préparation de votre copie PDF…');
    try {
        // Preview the exact PDF that will be downloaded, including native widget appearances.
        if (!previewFile && started) $('pdf-form').dispatchEvent(new Event('form-process'));
        const output=previewFile || new File([
            await exportCopy(file,form.photo ? canvas : null,views,native,state)
        ],'copie.pdf',{type:'application/pdf'});
        if (!previewFile && started) $('pdf-form').dispatchEvent(new Event('form-ready'));
        if (preview) {
            deselect();
            previewReader=new Reader();
            await previewReader.open(output);
            previewPage=(await previewReader.editPage(page,false,145)).canvas;
            previewFile=output;
            review=true;
            render();
            return;
        }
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
ui('picture').onchange=async e=>{
    const f=e.target.files[0];
    if (!f) return;
    loading('Préparation de la photo…');
    try {
        const img=await picture(f);
        loading();
        pictureReady('photo',img);
    } catch (e) {loading();error(e.message);}
};
modes.forEach(button=>button.onclick=()=>{
    const type=button.dataset.place;
    const was=mode;
    setMode('text');
    if (was===type && type!=='text') return;
    if (type==='sign' || type==='photo') pick(type);
    else setMode(type);
});
ui('date').onclick=()=>{updateText(current()?.cells===8 ? today().replaceAll('/','') : today());render();};
ui('jump').onclick=()=>nextField();
ui('remove').onclick=remove;
ui('done').onclick=()=>{deselect();render();};
$('guides').onchange=()=>{deselect();render();};
ui('review').onclick=()=>review ? setMode('text') : prepare(true);
side.oninput=()=>updateText(side.value);
ui('size').onchange=()=>{
    const m=current();
    if (!m || m.native) return;
    defaultSize=clamp(Math.round(+ui('size').value || 11),5,72);
    const height=Math.min(view().height-m.y,Math.max(m.baseH,defaultSize*1.2*m.value.split('\n').length));
    replace(m,{size:defaultSize,h:height});
    render();
};
ui('color').oninput=()=>{
    ink=ui('color').value;
    if (current()) {replace(current(),{color:ink},'color');render();}
};
ui('page').onchange=e=>showPage(Number(e.target.value));
ui('prev').onclick=()=>showPage(page-1);
ui('next').onclick=()=>showPage(page+1);
ui('in').onclick=()=>zoomTo(zoom+.25);
ui('out').onclick=()=>zoomTo(zoom-.25);
ui('zoom').onclick=()=>zoomTo(1);
ui('undo').onclick=()=>travel(undo,redo);
ui('redo').onclick=()=>travel(redo,undo);
ui('close').onclick=()=>dirty()?ui('unsaved').showModal():reset();
ui('stay').onclick=()=>ui('unsaved').close();
ui('discard').onclick=()=>{ui('unsaved').close();reset();};
$('browse').onclick=()=>$('document-file').click();
$('document-file').onchange=e=>openFile(e.target.files[0]);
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
window.addEventListener('beforeunload',event=>{if (dirty()) {event.preventDefault();event.returnValue=true;}});
window.addEventListener('keydown',e=>{
    if (!file || busy || review || e.isComposing || document.querySelector('.pf dialog[open]')) return;
    const editing=e.target.matches('input,textarea,select');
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
    if (canvas && sheet.clientWidth && lastWidth!==sheet.clientWidth) {
        lastWidth=sheet.clientWidth;
        render();
    }
}).observe(sheet);
loading();
