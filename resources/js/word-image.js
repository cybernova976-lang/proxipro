import { encodeImage } from './image-export.js';
import { downloadCopy } from './tool-download.js';

const $ = id => document.getElementById(id);
const input = $('document-file');
const picker = $('page-number');
const preview = $('word-preview');
const progress = $('file-progress');
const drop = $('drop');
const panel = $('file-panel');
const dialog = $('preview-dialog');
const download = $('file-save');
const archive = $('save-zip');
const MB = 1024 * 1024;
const format = () => document.querySelector('input[name="format"]:checked').value;
const page = () => Number(picker.value);
const size = bytes => (bytes >= MB ? bytes / MB : bytes / 1024)
    .toLocaleString('fr-FR', {maximumFractionDigits:2}) + (bytes >= MB ? ' Mo' : ' Ko');
let doc, source, basename, currentImage, busy = false, cancelled = false;

class WordError extends Error {}

function explain(error) {
    if (error instanceof WordError) return error.message;
    if (['encrypted','invalid-password','unsupported-encryption'].includes(error.code)) {
        return 'Ce document est protégé. Choisissez une copie sans mot de passe.';
    }
    if (['ooxml-resource-limit','ooxml-decoded-image-limit'].includes(error.code)) {
        return 'Ce document est trop complexe pour cet appareil. Essayez une copie allégée.';
    }
    if (error.code === 'unsupported-content' || error.code === 'legacy-binary-format') {
        return 'Ce format Word est partiellement pris en charge. Enregistrez une copie en DOCX puis réessayez.';
    }
    return doc ? 'Impossible de créer cette image. Essayez une définition plus faible ou une autre page.'
        : 'Impossible d’ouvrir ce fichier. Vérifiez le document ou enregistrez une nouvelle copie en DOCX.';
}

const urls = new WeakMap();
function release(button) {
    if (urls.has(button)) URL.revokeObjectURL(urls.get(button));
    urls.delete(button);
    button.onclick = null;
}

function offer(button, url, name) {
    urls.set(button, url);
    button.onclick = () => downloadCopy(button, [source], doc.pageCount, url, name);
}

function clearPage() {
    preview.removeAttribute('src');
    currentImage = null;
    release(download);
    $('image-details').textContent = '';
}

function clearZip() {
    release(archive);
    archive.hidden = true;
    $('create-zip').hidden = !doc || doc.pageCount < 2;
}

function reset() {
    doc?.destroy();
    doc = null;
    source = null;
    clearPage();
    clearZip();
    picker.replaceChildren();
    $('notice').hidden = panel.hidden = true;
    drop.hidden = false;
    progress.textContent = '';
    $('file-title').textContent = $('file-details').textContent = '';
}

function controls(locked) {
    busy = locked;
    for (const control of document.querySelectorAll('.word-image :is(button,input,select):not(#cancel-zip)')) {
        control.disabled = locked;
    }
    $('expand-preview').disabled = locked || !currentImage;
    $('previous-page').disabled = locked || !page();
    $('next-page').disabled = locked || page() + 1 >= doc?.pageCount;
    $('create-zip').disabled = locked || !currentImage;
}

async function run(action, opening = false) {
    if (busy) return;
    $('notice').hidden = true;
    controls(true);
    try {
        await action();
    } catch (error) {
        const message = explain(error);
        if (opening) reset();
        $('notice').textContent = message;
        $('notice').hidden = false;
    } finally {
        progress.textContent = '';
        controls(false);
    }
}

async function openWord(files) {
    if (!files.length) return;
    const file = files[0];
    if (files.length !== 1) throw new WordError('Choisissez un seul document Word à la fois.');
    if (!/\.docx?$/i.test(file.name)) throw new WordError('Choisissez un document Word au format DOCX ou DOC.');
    if (!file.size || file.size > 20 * MB) throw new WordError('Choisissez un fichier non vide de 20 Mo maximum.');

    const bytes = await file.arrayBuffer();
    const prefix = new Uint8Array(bytes, 0, Math.min(8, bytes.byteLength));
    const binary = [0xd0,0xcf,0x11,0xe0,0xa1,0xb1,0x1a,0xe1].every((v,i) => prefix[i] === v);
    if (!binary && ![0x50,0x4b,3,4].every((v,i) => prefix[i] === v)) {
        throw new WordError('Le contenu ne correspond pas à un document Word. Essayez de le réenregistrer au format DOCX.');
    }
    progress.textContent = 'Ouverture du document…';
    drop.hidden = true;
    // Load the engine only when a file is selected. No URL or remote font source
    // is passed to the renderer. The original bytes stay inside the browser.
    const [{DocxDocument}, legacy] = await Promise.all([
        import('@silurus/ooxml/docx'),
        binary ? import('@silurus/ooxml-legacy-office/doc') : null,
    ]).catch(() => { throw new WordError('Le convertisseur n’a pas pu se charger. Actualisez la page puis réessayez.'); });
    doc = await DocxDocument.load(bytes, {
        legacyDoc:legacy?.legacyDoc, workerTimeoutMs:45000, sliceLayout:true,
        resourceLimits:{maxArchiveEntryBytes:32*MB, maxTotalInflatedBytes:80*MB, maxArchiveEntries:2048},
    });
    await doc.waitUntilLayoutComplete();
    source = file;
    if (!doc.pageCount || doc.partFailures.length) throw new WordError('Aucune page lisible. Essayez de réenregistrer le document en DOCX.');
    basename = file.name.replace(/\.docx?$/i, '').replace(/[\\/:*?"<>|\u0000-\u001f\u202a-\u202e\u2066-\u2069]/g, '_')
        .trim().slice(0, 100) || 'document';
    $('file-title').textContent = file.name;
    $('file-details').textContent = size(file.size) + ' · ' + doc.pageCount + (doc.pageCount === 1 ? ' page' : ' pages');
    $('word-pages').hidden = doc.pageCount < 2;
    $('layout-note').hidden = !binary && !doc.diagnostics.some(d => d.severity === 'error' || d.code === 'UNSUPPORTED_FEATURE');
    for (let i = 0; i < doc.pageCount; i++) picker.add(new Option('Page ' + (i+1) + ' sur ' + doc.pageCount, i));
    clearZip();
    await showPage();
    panel.hidden = false;
    $('file-title').focus({preventScroll:true});
}

function pageName(index) {
    return basename + '-page-' + String(index + 1).padStart(Math.max(2, String(doc.pageCount).length), '0') + '.' + format();
}

async function render(index) {
    const {widthPt:w, heightPt:h} = doc.pageSize(index);
    // Word expresses dimensions in points. Limit both the pixel area and longest
    // edge before allocating a canvas, including for non-standard paper sizes.
    const scale = Math.min(Number($('definition').value) / 72, 5400 / Math.max(w,h), Math.sqrt(10000000 / (w*h)));
    const width = Math.floor(w * scale);
    if (!(w > 0 && h > 0 && Number.isFinite(scale) && width >= 1 && h * scale >= 1)) {
        throw new WordError('Les dimensions de cette page ne permettent pas de créer une image.');
    }
    const canvas = document.createElement('canvas');
    try {
        await doc.renderPage(canvas, index, {width, dpr:1});
        if (doc.partFailures.length) throw new WordError('Le document contient des éléments illisibles. Enregistrez une nouvelle copie en DOCX.');
        const ctx = canvas.getContext('2d');
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        return await encodeImage(canvas, format(), .94);
    } finally {
        canvas.width = canvas.height = 0;
    }
}

async function showPage() {
    clearPage();
    progress.textContent = 'Création de l’image…';
    const index = page();
    const image = await render(index);
    const url = URL.createObjectURL(image);
    preview.alt = 'Aperçu de la page ' + (index + 1);
    preview.src = url;
    try {
        await preview.decode();
    } catch (error) {
        URL.revokeObjectURL(url);
        throw error;
    }
    currentImage = image;
    offer(download, url, pageName(index));
    download.textContent = 'Télécharger ' + (doc.pageCount > 1 ? 'la page ' + (index + 1) : 'l’image') + ' · ' + format().toUpperCase();
    $('image-details').textContent = preview.naturalWidth + ' × ' + preview.naturalHeight + ' px · ' + size(image.size);
}

// Images are already compressed. Store them in order and release each canvas
// before rendering the next page, including on mobile.
async function exportAll() {
    cancelled = false;
    const meter = $('zip-progress');
    meter.value = 0;
    meter.max = doc.pageCount;
    $('batch').hidden = false;
    try {
        const {Zip, ZipPassThrough} = await import('fflate');
        const parts = [];
        let total = 0;
        const zip = new Zip((error, chunk) => {
            if (error) throw new WordError('Impossible de créer le ZIP. Téléchargez les pages séparément.');
            total += chunk.byteLength;
            if (total > 100 * MB) throw new WordError('Le ZIP dépasse 100 Mo. Réduisez la définition ou téléchargez les pages séparément.');
            parts.push(chunk);
        });
        for (let index = 0; index < doc.pageCount; index++) {
            if (cancelled) return;
            progress.textContent = 'Préparation de la page ' + (index + 1) + ' sur ' + doc.pageCount + '…';
            const image = index === page() ? currentImage : await render(index);
            const bytes = new Uint8Array(await image.arrayBuffer());
            if (cancelled) return;
            const entry = new ZipPassThrough(pageName(index));
            zip.add(entry);
            entry.push(bytes, true);
            meter.value = index + 1;
        }
        zip.end();
        const blob = new Blob(parts, {type:'application/zip'});
        offer(archive, URL.createObjectURL(blob), basename + '-' + format() + '.zip');
        archive.textContent = 'Télécharger le ZIP · ' + size(blob.size);
        $('create-zip').hidden = true;
        archive.hidden = false;
        archive.focus();
    } finally {
        $('batch').hidden = true;
    }
}

$('browse').onclick = () => input.click();
input.onchange = () => {
    const files = Array.from(input.files);
    input.value = '';
    run(() => openWord(files), true);
};
drop.ondragover = event => {
    event.preventDefault();
    drop.classList.add('hover');
};
drop.ondragleave = () => drop.classList.remove('hover');
drop.ondrop = event => {
    event.preventDefault();
    drop.classList.remove('hover');
    run(() => openWord(event.dataTransfer.files), true);
};
$('file-reset').onclick = () => {
    reset();
    controls(false);
    $('browse').focus();
};
picker.onchange = () => run(showPage);
$('previous-page').onclick = () => { picker.selectedIndex--; run(showPage); };
$('next-page').onclick = () => { picker.selectedIndex++; run(showPage); };
for (const el of document.querySelectorAll('#definition, input[name="format"]')) {
    el.onchange = () => { clearZip(); run(showPage); };
}
$('create-zip').onclick = () => run(exportAll);
$('cancel-zip').onclick = () => { cancelled = true; };
$('expand-preview').onclick = () => {
    $('zoom-title').textContent = preview.alt;
    $('zoom-image').src = preview.src;
    dialog.showModal();
};
$('close-preview').onclick = () => dialog.close();
dialog.onclose = () => $('zoom-image').removeAttribute('src');
controls(false);
