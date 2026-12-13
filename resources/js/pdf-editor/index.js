import {Reader, ConversionError} from '../pdf-word/reader.js';
import {paint, editedPdf} from './output.js';
import {fieldStyle, fits, inkBounds, matchStyle, prepare} from './typography.js';
import {sample, crop, handwritingCrop} from './scan.js';
import {attachSurface, position} from './surface.js';
import {analyzePage, rulesIn} from './regions.js';
import {labels, showRegions} from './markers.js';
import {picture, attachPen} from './artwork.js';
import {HandwritingReader} from './handwriting.js';

const $ = id => document.getElementById(id);
const measure = document.createElement('canvas').getContext('2d');
const handwriting = new HandwritingReader();
const history = [], redo = [];
let reader, file, count, page, index, zoom, busy = false, selection;
let edits = [], saved = edits, queue = Promise.resolve();
const mobile = () => matchMedia('(max-width:820px)').matches;
const dirty = () => saved !== edits || selection?.touched;

function message(text = '', error = false) {
    $('feedback').textContent = text;
    $('feedback').classList.toggle('error', error);
    $('feedback').hidden = !text;
    if (error) $('feedback').scrollIntoView({block:'nearest'});
}

function blocked() {
    if (busy) return true;
    if (!selection) return false;
    message('Appliquez ou annulez la correction en cours pour continuer.');
    $('settings').scrollIntoView({block:'nearest'});
    return true;
}

function controls() {
    const locked = busy || !!selection;
    $('undo').disabled = locked || !history.length;
    $('redo').disabled = locked || !redo.length;
    $('previous').disabled = locked || !index;
    $('next').disabled = locked || index + 1 >= count;
    $('download').disabled = locked || !edits.length;
    $('close').disabled = busy;
    $('browse').disabled = $('sample').disabled = busy;
    document.querySelectorAll('[data-mode]').forEach(button => button.disabled = locked);
}

function magnify(value) {
    const scroller = $('scroll');
    const old = zoom || 1;
    zoom = Math.min(4, Math.max(1, value));
    $('sheet').style.width = (zoom * 100) + '%';
    $('fit').textContent = Math.round(zoom * 100) + ' %';
    $('minus').disabled = zoom === 1;
    $('plus').disabled = zoom === 4;
    for (const [dimension, offset] of [['clientWidth','scrollLeft'], ['clientHeight','scrollTop']]) {
        const half = scroller[dimension] / 2;
        scroller[offset] = (scroller[offset] + half) * zoom / old - half;
    }
}

function focusArea(edit) {
    const scroller = $('scroll');
    const doc = $('sheet');
    scroller.scrollTop = (edit.y + edit.h / 2) / page.viewport.height * doc.offsetHeight - scroller.clientHeight / 2;
    scroller.scrollLeft = (edit.x + edit.w / 2) / page.viewport.width * doc.offsetWidth - scroller.clientWidth / 2;
}

async function display(i) {
    const next = await reader.editPage(i);
    Object.assign(next, analyzePage(next));
    if (page) page.canvas.width = page.canvas.height = 0;
    page = next;
    showRegions(page, area => {
        if (blocked()) return;
        select(area, true, null, area.kind);
        focusArea(area);
    });
    index = i;
    $('page-image').replaceChildren(page.canvas);
    $('counter').textContent = 'Page ' + (index + 1) + ' / ' + count;
    magnify(1);
    $('scroll').scrollTop = 0;
    render();
}

function describeFailure(e) {
    if (e instanceof ConversionError) return e.message;
    if (e.name === 'PasswordException' || /encrypt/i.test(e.message)) return 'Ce PDF est protégé. Ouvrez une copie non chiffrée.';
    return 'Ce document ne peut pas être ouvert. Vérifiez le PDF et réessayez.';
}

async function openFile(input) {
    if (busy || file || !input) return;
    busy = true;
    $('notice').hidden = true;
    $('browse').textContent = 'Ouverture…';
    controls();
    reader = new Reader();
    try {
        if (input === 'example') {
            const response = await fetch($('sample').dataset.url);
            if (!response.ok) throw new ConversionError('L’exemple est indisponible. Réessayez ou choisissez votre PDF.');
            input = new File([await response.blob()], 'Exemple de scan.pdf', {type:'application/pdf'});
        }
        count = await reader.open(input, {pdfOnly:true});
        await display(0);
        file = input;
        $('filename').textContent = file.name;
        $('intro-editor').hidden = true;
        $('editor').hidden = false;
        $('filename').focus({preventScroll:true});
        window.scrollTo(0, 0);
    } catch (e) {
        reader.close();
        $('notice').textContent = describeFailure(e);
        $('notice').hidden = false;
    } finally {
        busy = false;
        $('browse').textContent = 'Ouvrir mon PDF';
        controls();
    }
}

function closeFile() {
    if (busy || (dirty() && !window.confirm('Fermer sans télécharger les dernières modifications ?'))) return;
    reader.close();
    handwriting.close();
    queue = Promise.resolve();
    resetSurface();
    clearSelection();
    page.canvas.width = page.canvas.height = 0;
    page = reader = file = null;
    $('page-image').replaceChildren();
    $('patches').replaceChildren();
    $('regions').replaceChildren();
    $('breakdown').replaceChildren();
    $('history').replaceChildren();
    history.length = redo.length = 0;
    edits = saved = [];
    $('filename').textContent = '';
    $('editor').hidden = true;
    $('intro-editor').hidden = false;
    $('browse').focus();
    message();
}

async function navigate(i, edit = null) {
    if (blocked() || i < 0 || i >= count) return;
    message();
    busy = true;
    controls();
    try {
        if (i !== index) await display(i);
        if (edit) {
            select(edit, edit.cover, edit, edit.kind);
            focusArea(edit);
        } else $('scroll').scrollIntoView({block:'nearest'});
    } catch {
        message('Impossible d’afficher cette page. Vos autres modifications sont conservées.', true);
    } finally {
        busy = false;
        controls();
    }
}

function render() {
    $('patches').replaceChildren();
    $('history').replaceChildren();
    $('guide').hidden = edits.length > 0;
    edits.forEach((edit, i) => {
        const item = document.createElement('button');
        const label = document.createElement('small');
        label.textContent = 'Page ' + (edit.page + 1) + ' · ' + labels[edit.kind];
        item.append(label, edit.text || (edit.graphic ? 'Élément modifié' : 'Zone effacée'));
        item.onclick = () => navigate(edit.page, edit);
        $('history').append(item);
        if (edit.page !== index || selection?.previous === edit) return;
        if (edit.source) {
            const mask = document.createElement('canvas');
            paint(mask, edit.source);
            position(mask, edit.source, page.viewport);
            $('patches').append(mask);
        }
        const patch = document.createElement('button');
        patch.setAttribute('aria-label', 'Modifier la correction ' + (i + 1));
        const canvas = document.createElement('canvas');
        paint(canvas, edit);
        patch.append(canvas);
        position(patch, edit.layout?.frame || edit, page.viewport);
        patch.onclick = () => navigate(index, edit);
        $('patches').append(patch);
    });
    controls();
}

function record(next) {
    history.push(edits);
    if (history.length > 100) history.shift();
    edits = next;
    redo.length = 0;
    finish();
}

function undoOrRedo(from, to) {
    if (blocked() || !from.length) return;
    const before = edits;
    to.push(before);
    edits = from.pop();
    const pos = before.findIndex((e, i) => edits[i] !== e);
    const changed = before[pos < 0 ? before.length : pos] || edits.at(-1);
    render();
    if (changed && changed.page !== index) navigate(changed.page);
    else if (changed) focusArea(changed);
    message();
}

function clearSelection() {
    selection = null;
    clearDrawing();
    $('source-mask').width = 0;
    $('source-mask').hidden = true;
    $('regions').hidden = false;
    $('idle').hidden = false;
    $('settings').hidden = $('frame').hidden = $('draft').hidden = $('after').hidden = true;
    $('original').replaceChildren();
    $('draft').width = $('proof').width = 0;
    $('text').value = $('recognition').textContent = $('fit-message').textContent = $('style-info').textContent = '';
    $('readings').replaceChildren();
}

function finish() {
    const box = selection.box;
    clearSelection();
    message();
    render();
    focusArea(box);
    if (mobile()) $('scroll').scrollIntoView({block:'nearest'});
}

function isGraphic(kind) {
    return ['logo','signature','image'].includes(kind);
}

function showFields() {
    const {kind, cover, drawing, source} = selection;
    const art = isGraphic(kind);
    const erase = cover && $('erase').checked;
    $('editing').textContent = (cover ? 'Modifier' : 'Ajouter') + (art ? ' un élément' : ' du texte');
    $('text-entry').hidden = $('typography').hidden = art || drawing || erase;
    $('style-info').hidden = $('typography').hidden;
    $('artwork').hidden = !art || erase || drawing;
    $('picture').disabled = !!selection.loading;
    $('ink-control').hidden = erase || (art && !drawing);
    $('paper-control').hidden = !cover;
    $('move').hidden = !cover || !!source;
    $('erase').parentElement.hidden = !cover || (!!source && art);
    $('kind').disabled = !!source;
    $('draw').hidden = erase || (!art && kind !== 'handwriting');
    $('draw').textContent = drawing ? (art ? 'Revenir à l’image' : 'Revenir au texte') :
        kind === 'signature' ? 'Tracer ma signature' : 'Dessiner';
    $('pen').hidden = !drawing || erase;
    $('keep-lines').parentElement.hidden = !cover || !selection.rules.length;
}

function preview() {
    if (!selection) return;
    const {kind, cover, drawing, source} = selection;
    const erase = cover && $('erase').checked;
    const art = isGraphic(kind) || drawing;
    const text = erase || art ? '' : $('text').value;
    const graphic = !erase && art ? (drawing ? selection.stroke : selection.graphic) : null;
    const rules = $('keep-lines').checked ? selection.rules : [];
    const edit = {
        ...selection.box, page:index, text, cover, kind, graphic, rules, family:$('family').value,
        bold:$('bold').getAttribute('aria-pressed') === 'true', italic:$('italic').getAttribute('aria-pressed') === 'true',
        anchor:selection.anchor,
        size:$('size').valueAsNumber, color:$('ink').value, paper:$('paper').value,
    };
    if (source && !erase) edit.source = {...source, cover:true, paper:edit.paper, rules};
    if (source && erase) Object.assign(edit, {x:source.x, y:source.y, w:source.w, h:source.h});
    const valid = erase || !!graphic || (text.trim().length && edit.size >= 3 && edit.size <= 144);
    const layout = valid && text ? prepare(edit, measure) : null;
    const frame = layout?.frame || edit;
    const others = edits.filter(e => e.page === index && e !== selection.previous).map(e => e.layout?.frame || e);
    const collision = layout && !fits(page, edit, frame, others);
    $('fit-message').textContent = collision && selection.touched
        ? 'À ' + edit.size.toLocaleString('fr-FR') + ' pt, le texte dépasserait la place libre. Raccourcissez-le ou choisissez une taille plus petite.' : '';
    $('apply').disabled = !valid || collision || !selection.touched || selection.loading;
    $('after').hidden = $('draft').hidden = !valid || collision || (!selection.touched && !selection.previous);
    selection.frame = $('draft').hidden ? selection.box : frame;
    position($('frame'), selection.frame, page.viewport);
    const mask = $('source-mask');
    mask.hidden = !edit.source || $('draft').hidden;
    if ($('draft').hidden) return;
    if (edit.source) {
        position(mask, edit.source, page.viewport);
        paint(mask, edit.source);
    }
    selection.edit = {...edit, layout};
    paint($('draft'), selection.edit);
    const proof = $('proof');
    proof.width = $('draft').width;
    proof.height = $('draft').height;
    const {canvas, viewport} = page;
    const sx = canvas.width / viewport.width, sy = canvas.height / viewport.height;
    const ctx = proof.getContext('2d');
    ctx.drawImage(canvas, frame.x * sx, frame.y * sy, frame.w * sx, frame.h * sy, 0, 0, proof.width, proof.height);
    if (edit.source) {
        const rx = proof.width/frame.w, ry = proof.height/frame.h;
        ctx.drawImage(mask, (source.x-frame.x)*rx, (source.y-frame.y)*ry, source.w*rx, source.h*ry);
    }
    ctx.drawImage($('draft'), 0, 0);
}

function touched() {
    selection.touched = true;
    $('recognition').textContent = '';
    $('readings').replaceChildren();
    preview();
}

function changeStyle() {
    if (selection.anchor) selection.anchor = {...selection.anchor, spread:0};
    $('style-info').textContent = '';
    touched();
}

function applyStyle(style, label = '') {
    selection.anchor = style.anchor;
    $('size').value = style.size;
    $('family').value = style.family || 'sans';
    $('bold').setAttribute('aria-pressed', String(!!style.bold));
    $('italic').setAttribute('aria-pressed', String(!!style.italic));
    $('style-info').textContent = label;
}

function original() {
    const target = selection;
    const box = target.source || target.box;
    target.rules = rulesIn(box, page.rules);
    showFields();
    const area = crop(page, box);
    $('original').replaceChildren(area);
    $('readings').replaceChildren();
    if (!target.cover || target.touched || target.previous || target.drawing || isGraphic(target.kind)) return;
    $('text').value = '';
    const manual = target.kind === 'handwriting';
    const ink = inkBounds(page, box, target.rules, $('paper').value);
    const field = fieldStyle(page, box, target.rules);
    if (field && (!ink || ink.h < 2)) {
        applyStyle(field, 'Taille estimée à partir du formulaire.');
        $('ink').value = field.color;
        $('recognition').textContent = 'Champ vide. Saisissez votre texte au-dessus des pointillés.';
        return;
    }
    $('recognition').textContent = manual ? 'Lecture manuscrite sur cet appareil…' : 'Lecture de la sélection… Vous pouvez déjà écrire.';
    // A completed OCR job must never replace a manual input or a later selection.
    const active = () => target === selection && !target.touched && area === $('original').firstChild;
    queue = queue.then(async () => {
        if (!active()) return;
        let readings = [];
        try {
            if (manual) {
                readings = await handwriting.read(crop(page, box, 0), handwritingCrop(page, box, target.rules), active);
            } else {
                readings = [await reader.suggest(area, box.h > 35, box.w < box.h * 1.15)];
            }
        } catch {
            if (active()) $('recognition').textContent = 'Lecture indisponible. Vous pouvez saisir votre texte ou réessayer.';
            return;
        }
        if (!active()) return;
        const [result, ...others] = readings.filter(text => text && text.length <= $('text').maxLength);
        if (result) {
            if (!manual && !field) {
                const match = matchStyle(page, box, ink, result);
                if (match) applyStyle(match, 'Police et taille estimées sur le scan.');
            }
            $('text').value = result;
            $('recognition').textContent = manual ? 'Lecture proposée. Vérifiez chaque caractère, surtout les chiffres.' :
                'Texte proposé. Vérifiez-le et modifiez-le avant d’appliquer.';
            if (others.length) {
                $('readings').append('Autres lectures');
                for (const value of others) {
                    const button = document.createElement('button');
                    button.textContent = value;
                    button.onclick = () => {
                        $('text').value = value;
                        selection.typed = true;
                        $('text').focus();
                        $('text').select();
                        selection.touched = true;
                        preview();
                    };
                    $('readings').append(button);
                }
            }
            if (document.activeElement === $('text')) $('text').select();
        } else {
            $('recognition').textContent = 'Lecture incertaine. Saisissez votre correction ou ajustez le cadre.';
        }
    });
}

function select(box, cover, previous = null, kind = 'print') {
    message();
    const {x, y, w, h} = box;
    selection = {box:{x,y,w,h}, cover, kind, previous, touched:false, drawing:!!previous?.graphic && kind === 'handwriting',
        stroke:previous?.graphic, graphic:previous?.graphic, source:previous?.source};
    const values = previous || (cover ? sample(page, box, isGraphic(kind)) : {color:'#101820', size:12, paper:'#ffffff'});
    $('kind').value = kind;
    $('text').value = previous?.text || '';
    $('erase').checked = !!previous && !previous.text && !previous.graphic;
    $('keep-lines').checked = previous ? previous.rules.length > 0 : true;
    $('ink').value = values.color;
    $('paper').value = values.paper;
    applyStyle(values);
    $('idle').hidden = $('regions').hidden = true;
    $('settings').hidden = $('frame').hidden = false;
    $('remove').hidden = !previous;
    position($('frame'), box, page.viewport);
    original();
    preview();
    if (previous) render();
    else controls();
    if (mobile()) {
        focusArea(box);
        $('settings').scrollIntoView({block:'end'});
    } else if (!$('text-entry').hidden) {
        $('text').focus({preventScroll:true});
        $('text').select();
    } else $('kind').focus({preventScroll:true});
}

const clearDrawing = attachPen($('drawing'), $('ink'), stroke => {
    selection.stroke = stroke;
    touched();
});

$('draw').onclick = () => {
    selection.drawing = !selection.drawing;
    showFields();
    touched();
};

$('clear-drawing').onclick = () => {
    clearDrawing();
    selection.stroke = null;
    touched();
};

$('picture').onclick = () => $('picture-file').click();
$('picture-file').onchange = async e => {
    const input = e.target.files[0];
    e.target.value = '';
    if (!input || !selection || selection.loading) return;
    const target = selection;
    target.loading = true;
    $('picture').disabled = true;
    preview();
    try {
        const image = await picture(input);
        if (selection !== target) return;
        target.graphic = image;
        touched();
    } catch (error) {
        if (selection === target) $('recognition').textContent = error.message;
    } finally {
        target.loading = false;
        if (selection === target) {
            $('picture').disabled = false;
            preview();
        }
    }
};

$('move').onclick = () => {
    selection.source = {...selection.box};
    selection.graphic ??= crop(page, selection.box, 0);
    showFields();
    touched();
    $('recognition').textContent = 'Déplacez le cadre ou tirez ses coins. La zone de départ sera effacée.';
    $('sheet').focus({preventScroll:true});
    if (mobile()) $('scroll').scrollIntoView({block:'nearest'});
};

$('kind').onchange = () => {
    const kind = $('kind').value;
    if (selection.cover && isGraphic(kind) !== isGraphic(selection.kind)) {
        $('paper').value = sample(page, selection.box, isGraphic(kind)).paper;
    }
    // Supersede any pending file decode or transcription. Preserve a manual
    // correction when switching back from the image inspector.
    selection = {...selection, kind, drawing:false, loading:false,
        touched:isGraphic(kind) ? !!selection.graphic : !!selection.typed};
    $('erase').checked = false;
    $('recognition').textContent = '';
    original();
    preview();
};

const resetSurface = attachSurface({
    current:() => page, selected:() => selection?.frame, select, blocked,
    adjust(box, moving) {
        if (selection.cover && selection.edit?.text && !selection.source) {
            const {x,y,w,h} = selection.box;
            // After typing, shrinking or moving the frame must not uncover
            // part of the old line. Keep the original erasure area fixed.
            if (moving || box.x > x || box.y > y || box.x+box.w < x+w || box.y+box.h < y+h) {
                selection.source = {x,y,w,h};
            }
        }
        selection.box = box;
        if (selection.previous) selection.touched = true;
        original();
        preview();
    },
});

async function download() {
    if (!file || blocked() || !edits.length) return;
    busy = true;
    controls();
    message('Préparation de votre PDF…');
    try {
        const bytes = await editedPdf(reader, count, edits,
            (number,total) => message('Création de la copie · Page ' + number + ' sur ' + total));
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([bytes], {type:'application/pdf'}));
        link.download = file.name.replace(/\.pdf$/i, '') + '-modifie.pdf';
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        saved = edits;
        message('Copie PDF prête. Votre fichier d’origine est inchangé.');
    } catch (error) {
        message(/encrypt/i.test(error.message) ? 'PDF protégé. Ouvrez une copie non chiffrée.' :
            'Impossible de créer la copie PDF. Les corrections restent disponibles sur cette page.', true);
    } finally {
        busy = false;
        controls();
    }
}

$('apply').onclick = () => {
    const {previous, edit} = selection;
    if (!edit || $('apply').disabled) return;
    record(previous ? edits.map(item => item === previous ? edit : item) : [...edits, edit]);
};
$('remove').onclick = () => record(edits.filter(item => item !== selection.previous));
$('cancel').onclick = finish;
$('close').onclick = closeFile;
$('download').onclick = download;
$('undo').onclick = () => undoOrRedo(history, redo);
$('redo').onclick = () => undoOrRedo(redo, history);
$('previous').onclick = () => navigate(index - 1);
$('next').onclick = () => navigate(index + 1);
$('minus').onclick = () => magnify(zoom - .25);
$('plus').onclick = () => magnify(zoom + .25);
$('fit').onclick = () => magnify(1);
$('erase').onchange = () => {
    showFields();
    touched();
};
for (const id of ['bold','italic']) $(id).onclick = () => {
    $(id).setAttribute('aria-pressed', String($(id).getAttribute('aria-pressed') !== 'true'));
    changeStyle();
};
$('text').oninput = () => {
    selection.typed = true;
    touched();
};
for (const id of ['size','family']) $(id).oninput = changeStyle;
for (const id of ['ink','paper','keep-lines']) $(id).oninput = touched;
$('browse').onclick = () => $('document-file').click();
$('sample').onclick = () => openFile('example');
$('document-file').onchange = e => {
    openFile(e.target.files[0]);
    e.target.value = '';
};
$('drop').ondragover = e => { e.preventDefault(); $('drop').classList.add('hover'); };
$('drop').ondragleave = () => $('drop').classList.remove('hover');
$('drop').ondrop = e => {
    e.preventDefault();
    $('drop').classList.remove('hover');
    openFile(e.dataTransfer.files[0]);
};
window.addEventListener('beforeunload', e => {
    if (dirty()) { e.preventDefault(); e.returnValue = true; }
});
window.addEventListener('keydown', e => {
    if (!file || busy) return;
    if (e.key === 'Escape' && selection) finish();
    else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && selection) $('apply').click();
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !selection) {
        e.preventDefault();
        $(e.shiftKey ? 'redo' : 'undo').click();
    }
});
controls();
