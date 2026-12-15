import { Reader, ConversionError, inspect } from './pdf-word/reader.js';
import { encodeImage } from './image-export.js';

const $ = id => document.getElementById(id);
const tool = document.querySelector('.file-tool').dataset.tool;
const multiple = tool === 'image-pdf';
const compression = $('compression-level');
const target = $('target-format');
const pageNumber = $('page-number');
const levels = {
    light: {quality: .88, edge: 3200, dpi: 200},
    balanced: {quality: .74, edge: 2000, dpi: 150},
    strong: {quality: .53, edge: 1280, dpi: 100},
};
const size = n => new Intl.NumberFormat('fr-FR', {maximumFractionDigits: 2}).format(
    n > 1048576 ? n / 1048576 : n / 1024) + (n > 1048576 ? ' Mo' : ' Ko');
const dimensions = img => img.width + ' × ' + img.height + ' px';
const preset = () => levels[compression?.value];
const pdfOnly = ['pdf-compressor', 'pdf-image'].includes(tool);
let files = [], total = 0, pages = 0, reader, busy = false, outputUrl;

function clearResult() {
    if (outputUrl) URL.revokeObjectURL(outputUrl);
    outputUrl = null;
    $('file-save').removeAttribute('href');
    $('file-result').hidden = true;
    $('notice').hidden = true;
    $('file-progress').textContent = '';
}

function reset() {
    clearResult();
    reader?.close();
    reader = null;
    files = [];
    if ($('file-preview')) $('file-preview').replaceChildren();
    if ($('image-list')) $('image-list').replaceChildren();
    $('file-panel').hidden = true;
    $('drop').hidden = false;
}

async function run(operation, opening = false) {
    if (busy) return;
    busy = true;
    clearResult();
    const controls = document.querySelectorAll('.file-tool button:not(.order), .file-tool select');
    controls.forEach(el => { el.disabled = true; });
    if (multiple) $('image-list').inert = true;
    try {
        await operation();
    } catch (error) {
        if (opening) reset();
        $('file-progress').textContent = '';
        $('notice').textContent = error instanceof ConversionError ? error.message :
            error.name === 'PasswordException' ? 'Ce PDF est protégé. Choisissez une copie non chiffrée.' :
            'Traitement impossible. Vérifiez le fichier ou essayez un autre format de sortie.';
        $('notice').hidden = false;
        $('notice').scrollIntoView({block:'nearest'});
    } finally {
        controls.forEach(el => { el.disabled = false; });
        if (multiple) $('image-list').inert = false;
        busy = false;
    }
}

async function photoCanvas(file, edge, white) {
    const image = await createImageBitmap(file);
    try {
        const pixels = image.width * image.height;
        if (!pixels || pixels > 40000000) throw new ConversionError('Choisissez une image de 40 mégapixels maximum.');
        const scale = Math.min(1, edge / Math.max(image.width, image.height), Math.sqrt(10000000 / pixels));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.width * scale));
        canvas.height = Math.max(1, Math.round(image.height * scale));
        const ctx = canvas.getContext('2d');
        if (white) {
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
        }
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
        return canvas;
    } finally {
        image.close();
    }
}

async function preview() {
    const index = Number(pageNumber?.value || 0);
    $('file-preview').replaceChildren();
    const canvas = reader ? (await reader.editPage(index, true, 96)).canvas
        : await photoCanvas(files[0], 1024, false);
    canvas.setAttribute('aria-label', reader ? 'Aperçu de la page ' + (index + 1) : 'Aperçu de la photo');
    $('file-preview').replaceChildren(canvas);
}

function listImages() {
    const list = $('image-list');
    list.replaceChildren();
    files.forEach((file, i) => {
        const item = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = (i + 1) + '. ' + file.name;
        item.append(name);
        for (const step of [-1, 1]) {
            const button = document.createElement('button');
            const to = i + step;
            button.type = 'button';
            button.className = 'order secondary';
            button.textContent = step < 0 ? '↑' : '↓';
            button.setAttribute('aria-label', (step < 0 ? 'Monter ' : 'Descendre ') + file.name);
            button.disabled = !files[to];
            button.onclick = () => {
                if (busy) return;
                clearResult();
                [files[i], files[to]] = [files[to], files[i]];
                listImages();
                const buttons = list.children[to].querySelectorAll('button');
                const direction = step < 0 ? 0 : 1;
                (buttons[direction].disabled ? buttons[1 - direction] : buttons[direction]).focus();
            };
            item.append(button);
        }
        list.append(item);
    });
}

function updateSettings() {
    clearResult();
    if (compression) {
        $('flatten-warning').hidden = !reader;
        $('level-details').textContent = reader ? 'PDF en images · jusqu’à ' + preset().dpi + ' ppp'
            : 'Grand côté limité à ' + preset().edge + ' pixels';
    }
    if (target) {
        $('format-control').hidden = !!reader && !!compression;
        $('format-note').textContent = reader ? 'La page sera enregistrée en image.' :
            target.value === 'jpg' ? 'Les zones transparentes deviendront blanches.' : 'La transparence sera conservée.';
    }
}

function openFiles(selection) {
    if (!selection.length || busy || files.length) return;
    run(async () => {
        $('file-progress').textContent = 'Ouverture…';
        if (selection.length > (multiple ? 20 : 1)) {
            throw new ConversionError(multiple ? 'Choisissez 20 images maximum.' : 'Choisissez un seul fichier à la fois.');
        }
        total = selection.reduce((sum, file) => sum + file.size, 0);
        if (total > 20 * 1024 * 1024) throw new ConversionError('Choisissez 20 Mo au maximum au total.');
        const formats = await Promise.all(selection.map(async file => {
            try { return await inspect(file, true); }
            catch { throw new ConversionError('Fichier vide ou format non pris en charge. Vérifiez les formats indiqués.'); }
        }));
        if (pdfOnly && formats[0] !== 'pdf') throw new ConversionError('Choisissez un fichier PDF.');
        if (!pdfOnly && tool !== 'compress' && formats.includes('pdf')) {
            throw new ConversionError('Choisissez des images JPG, PNG ou WebP.');
        }
        files = selection;
        if (formats[0] === 'pdf') {
            reader = new Reader();
            pages = await reader.open(files[0]);
            if (pageNumber) {
                pageNumber.replaceChildren(...Array.from({length: pages}, (_, i) =>
                    new Option('Page ' + (i + 1) + ' sur ' + pages, i)));
            }
        }
        if (target) {
            for (const option of target.options) {
                option.disabled = tool === 'image-converter' && option.value === formats[0];
            }
            target.value = [...target.options].find(option => !option.disabled).value;
        }
        if (multiple) listImages();
        else await preview();
        $('file-title').textContent = multiple ? files.length + (files.length === 1 ? ' image' : ' images') : files[0].name;
        $('file-details').textContent = size(total) + (reader ? ' · ' + pages + (pages === 1 ? ' page' : ' pages') : '');
        $('drop').hidden = true;
        $('file-panel').hidden = false;
        updateSettings();
        $('file-title').focus({preventScroll:true});
    }, true);
}

async function makePdf() {
    const { PDFDocument } = await import('pdf-lib');
    const pdf = await PDFDocument.create();
    const count = reader ? pages : files.length;
    for (let i = 0; i < count; i++) {
        $('file-progress').textContent = 'Création du PDF · Page ' + (i + 1) + ' sur ' + count;
        const {canvas, viewport} = reader ? await reader.editPage(i, true, preset().dpi)
            : {canvas: await photoCanvas(files[i], 5400, true)};
        try {
            const scale = Math.min(1, 842 / Math.max(canvas.width, canvas.height));
            const width = viewport?.width ?? canvas.width * scale;
            const height = viewport?.height ?? canvas.height * scale;
            const blob = await encodeImage(canvas, 'jpg', preset()?.quality ?? .94);
            const image = await pdf.embedJpg(await blob.arrayBuffer());
            pdf.addPage([width, height]).drawImage(image, {x:0, y:0, width, height});
        } finally {
            canvas.width = canvas.height = 0;
        }
    }
    return new Blob([await pdf.save()], {type:'application/pdf'});
}

async function processFile() {
    $('file-progress').textContent = 'Préparation de la copie…';
    const format = multiple || (reader && compression) ? 'pdf' : target.value;
    let blob, details = '';
    if (format === 'pdf') {
        blob = await makePdf();
    } else {
        const canvas = reader ? (await reader.editPage(Number(pageNumber.value), true)).canvas
            : await photoCanvas(files[0], preset()?.edge ?? 5400, format === 'jpg');
        try {
            blob = await encodeImage(canvas, format, preset()?.quality);
            details = ' · ' + dimensions(canvas);
        } finally {
            canvas.width = canvas.height = 0;
        }
    }
    const gain = Math.floor((1 - blob.size / total) * 100);
    $('file-comparison').textContent = size(total) + ' → ' + size(blob.size) + details
        + (compression && gain > 0 ? ' · ' + gain + ' % de réduction' : '');
    const noGain = compression && blob.size >= total;
    $('file-progress').textContent = noGain
        ? 'La copie ne serait pas plus légère. Essayez un autre réglage ou gardez le fichier original.'
        : 'Votre fichier ' + format.toUpperCase() + ' est prêt.';
    $('file-save').hidden = !!noGain;
    if (!noGain) {
        const suffix = compression ? '-compresse' : pageNumber ? '-page-' + (Number(pageNumber.value) + 1) : '-converti';
        const stem = files.length > 1 ? 'photos' : files[0].name.replace(/\.[^.]+$/, '');
        outputUrl = URL.createObjectURL(blob);
        $('file-save').href = outputUrl;
        $('file-save').download = stem + suffix + '.' + format;
        $('file-save').textContent = 'Télécharger le ' + format.toUpperCase();
    }
    $('file-result').hidden = false;
    $('file-progress').scrollIntoView({block:'nearest'});
}

$('browse').disabled = false;
$('browse').onclick = () => $('document-file').click();
$('document-file').onchange = event => {
    openFiles([...event.target.files]);
    event.target.value = '';
};
$('drop').ondragover = event => {
    event.preventDefault();
    $('drop').classList.add('hover');
};
$('drop').ondragleave = () => $('drop').classList.remove('hover');
$('drop').ondrop = event => {
    event.preventDefault();
    $('drop').classList.remove('hover');
    openFiles([...event.dataTransfer.files]);
};
$('file-reset').onclick = () => {
    reset();
    $('browse').focus();
};
$('process-file').onclick = () => run(processFile);
if (compression) compression.onchange = updateSettings;
if (target) target.onchange = updateSettings;
if (pageNumber) pageNumber.onchange = () => run(preview);
