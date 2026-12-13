import {Reader, ConversionError} from '../pdf-word/reader.js';
import {initializeFonts, prepare, paint, editedPdf} from './output.js';
import {sample, crop} from './scan.js';
import {attachSurface, position} from './surface.js';

const $ = id => document.getElementById(id);
const viewports = new Map();
const measure = document.createElement('canvas').getContext('2d');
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
    $('recognition').textContent = 'Appliquez ou annulez la correction en cours pour continuer.';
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
    if (page) page.canvas.width = page.canvas.height = 0;
    page = next;
    index = i;
    viewports.set(i, next.viewport);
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
        await initializeFonts();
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
    queue = Promise.resolve();
    resetSurface();
    clearSelection();
    page.canvas.width = page.canvas.height = 0;
    page = reader = file = null;
    $('page-image').replaceChildren();
    $('patches').replaceChildren();
    $('history').replaceChildren();
    history.length = redo.length = 0;
    edits = saved = [];
    viewports.clear();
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
            select(edit, edit.cover, edit);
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
        label.textContent = 'Page ' + (edit.page + 1) + ' · ' + (edit.cover ? 'Correction' : 'Ajout');
        item.append(label, edit.text || 'Zone effacée');
        item.onclick = () => navigate(edit.page, edit);
        $('history').append(item);
        if (edit.page !== index || selection?.previous === edit) return;
        const patch = document.createElement('button');
        patch.setAttribute('aria-label', 'Modifier la correction ' + (i + 1));
        const canvas = document.createElement('canvas');
        paint(canvas, edit, edit.layout);
        patch.append(canvas);
        position(patch, edit, page.viewport);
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
    $('idle').hidden = false;
    $('settings').hidden = $('frame').hidden = $('draft').hidden = $('after').hidden = true;
    $('original').replaceChildren();
    $('draft').width = $('proof').width = 0;
    $('text').value = $('recognition').textContent = $('fit-message').textContent = '';
}

function finish() {
    const box = selection.box;
    clearSelection();
    render();
    focusArea(box);
    if (mobile()) $('scroll').scrollIntoView({block:'nearest'});
}

function preview() {
    if (!selection) return;
    const erase = selection.cover && $('erase').checked;
    const text = erase ? '' : $('text').value;
    const edit = {
        ...selection.box, page:index, text, cover:selection.cover, family:$('family').value,
        bold:$('bold').getAttribute('aria-pressed') === 'true',
        size:$('size').valueAsNumber, color:$('ink').value, paper:$('paper').value,
    };
    const valid = (erase || text.trim().length) && edit.size >= 3 && edit.size <= 144;
    const layout = valid && prepare(edit, measure);
    const tooSmall = valid && layout.size < 3;
    $('fit-message').textContent = '';
    if (tooSmall) $('fit-message').textContent = 'Agrandissez le cadre ou raccourcissez le texte pour le rendre lisible.';
    else if (valid && layout.size < edit.size - .3) {
        $('fit-message').textContent = 'Taille ajustée à ' + layout.size.toFixed(1).replace('.', ',') + ' pt pour tenir dans le cadre.';
    }
    $('apply').disabled = !valid || tooSmall || !selection.touched;
    $('after').hidden = $('draft').hidden = !valid || tooSmall || (!selection.touched && !selection.previous);
    if ($('draft').hidden) return;
    selection.edit = {...edit, layout};
    paint($('draft'), edit, layout);
    const proof = $('proof');
    proof.width = $('draft').width;
    proof.height = $('draft').height;
    if (!edit.cover) {
        const {canvas, viewport} = page;
        const sx = canvas.width / viewport.width, sy = canvas.height / viewport.height;
        proof.getContext('2d').drawImage(canvas, edit.x * sx, edit.y * sy, edit.w * sx, edit.h * sy, 0, 0, proof.width, proof.height);
    }
    proof.getContext('2d').drawImage($('draft'), 0, 0);
}

function touched() {
    selection.touched = true;
    $('recognition').textContent = '';
    preview();
}

function original() {
    const target = selection;
    const area = crop(page, target.box);
    $('original').replaceChildren(area);
    if (!target.cover || target.touched || target.previous) return;
    $('text').value = '';
    $('recognition').textContent = 'Lecture de la sélection… Vous pouvez déjà écrire.';
    // A completed OCR job must never replace a manual input or a later selection.
    const active = () => target === selection && !target.touched && area === $('original').firstChild;
    queue = queue.then(async () => {
        if (!active()) return;
        let result = '';
        try {
            result = await reader.suggest(area, target.box.h > 35);
        } catch { /* The scan and the manual editor still work offline. */ }
        if (!active()) return;
        if (result && result.length <= $('text').maxLength) {
            $('text').value = result;
            $('recognition').textContent = 'Texte proposé. Vérifiez-le et modifiez-le avant d’appliquer.';
            if (document.activeElement === $('text')) $('text').select();
        } else {
            $('recognition').textContent = 'Lecture incertaine. Saisissez votre correction.';
        }
    });
}

function select(box, cover, previous = null) {
    message();
    selection = {box, cover, previous, touched:false};
    const values = previous || (cover ? sample(page, box) : {color:'#101820', size:12, paper:'#ffffff'});
    $('editing').textContent = cover ? 'Modifier le texte' : 'Ajouter du texte';
    $('text').value = previous?.text || '';
    $('erase').parentElement.hidden = !cover;
    $('text').disabled = $('erase').checked = previous?.text === '';
    $('size').value = values.size;
    $('ink').value = values.color;
    $('paper').value = values.paper;
    $('family').value = values.family || 'sans';
    $('bold').setAttribute('aria-pressed', String(!!values.bold));
    $('paper-control').hidden = !cover;
    $('idle').hidden = true;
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
    } else {
        $('text').focus({preventScroll:true});
        $('text').select();
    }
}

const resetSurface = attachSurface({
    current:() => page, selected:() => selection?.box, select, blocked,
    adjust(box) {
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
        const bytes = await editedPdf(await file.arrayBuffer(), edits, viewports);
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
    $('text').disabled = $('erase').checked;
    touched();
};
$('bold').onclick = () => {
    $('bold').setAttribute('aria-pressed', String($('bold').getAttribute('aria-pressed') !== 'true'));
    touched();
};
for (const id of ['text','size','family','ink','paper']) $(id).oninput = touched;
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
