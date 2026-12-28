import { Reader, ConversionError, inspect } from './pdf-word/reader.js';
import { encodeImage } from './image-export.js';
import { fitToLimit } from './compression-limit.js';
import { downloadCopy } from './tool-download.js';
import { receiveScan } from './scanner/receive.js';

const $ = id => document.getElementById(id);
const tool = document.querySelector('.file-tool').dataset.tool;
const multiple = tool === 'image-pdf';
const compression = $('compression-level');
const limitSelect = $('size-limit');
const customLimit = $('size-kb');
const slider = $('image-quality');
const rasterize = $('rasterize');
const previewPage = $('preview-page');
const dialog = $('preview-dialog');
const target = $('target-format');
const pageNumber = $('page-number');
const levels = {light:92, balanced:80, strong:55};
// Decimal limits also work on services that count one Mo as 1,000,000 bytes.
const size = n => new Intl.NumberFormat('fr-FR', {maximumFractionDigits: 2}).format(
    n >= 1000000 ? n / 1000000 : n / 1000) + (n >= 1000000 ? ' Mo' : ' Ko');
const dimensions = img => img.width + ' × ' + img.height + ' px';
const pdfOnly = ['pdf-compressor', 'pdf-image'].includes(tool);
let files = [], total = 0, pages = 0, reader, busy = false, outputUrl, outputBlob, copyReader;
let limitJob;

function preset(value = Number(slider?.value)) {
    if (!compression) return null;
    // Interpolate between the labelled presets. Keep image quality and the
    // maximum dimensions monotonic, including between preset positions.
    const interpolate = ([min, strong, balanced, light, max]) => {
        if (value <= 55) return min + (strong - min) * (value - 40) / 15;
        if (value <= 80) return strong + (balanced - strong) * (value - 55) / 25;
        if (value <= 92) return balanced + (light - balanced) * (value - 80) / 12;
        return light + (max - light) * (value - 92) / 3;
    };
    const edges = reader ? [960,1280,2400,4200,5400] : [960,1280,2000,3200,5400];
    return {original:limitSelect.value === '0' && compression.dataset.level === 'original', quality:value / 100,
        edge:Math.round(interpolate(edges)), dpi:Math.round(interpolate([80,100,170,250,300]))};
}

function chooseLevel(name) {
    if (name === 'original') rasterize.checked = false;
    else if (levels[name]) slider.value = levels[name];
    compression.dataset.level = name;
    for (const button of compression.querySelectorAll('button')) {
        button.hidden = button.dataset.level === 'original' && !reader;
        button.setAttribute('aria-pressed',String(button.dataset.level === name));
    }
    updateSettings();
}

function showVersion(copy) {
    for (const canvas of $('file-preview').querySelectorAll('canvas')) {
        canvas.hidden = (canvas.dataset.version === 'copy') !== copy;
    }
    $('view-original').setAttribute('aria-pressed',String(!copy));
    $('view-copy').setAttribute('aria-pressed',String(copy));
}

function clearResult() {
    if (outputUrl) URL.revokeObjectURL(outputUrl);
    outputUrl = outputBlob = null;
    copyReader?.close();
    copyReader = null;
    if (compression) {
        $('size-outcome').hidden = true;
        $('file-preview').querySelector('[data-version="copy"]')?.remove();
        $('view-copy').hidden = true;
        showVersion(false);
    }
    $('file-save').removeAttribute('href');
    $('file-save').onclick = null;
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

async function run(operation, {opening = false, keepResult = false} = {}) {
    if (busy) return;
    busy = true;
    if (!keepResult) clearResult();
    else $('notice').hidden = true;
    const controls = document.querySelectorAll('.file-tool button:not(.order, #cancel-size), .file-tool select, .file-tool input');
    controls.forEach(el => { el.disabled = true; });
    if (multiple) $('image-list').inert = true;
    try {
        await operation();
    } catch (error) {
        if (limitJob?.signal.aborted) {
            clearResult();
            $('file-progress').textContent = 'Compression arrêtée. Votre original est intact.';
            return;
        }
        if (opening) reset();
        $('file-progress').textContent = '';
        $('notice').textContent = error instanceof ConversionError ? error.message :
            error.name === 'PasswordException' ? 'Ce PDF est protégé. Choisissez une copie non chiffrée.' :
            'Traitement impossible. Vérifiez le fichier ou essayez un autre format de sortie.';
        $('notice').hidden = false;
        $('notice').scrollIntoView({block:'nearest'});
    } finally {
        if (limitJob) {
            $('cancel-size').hidden = true;
            limitJob = null;
        }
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

async function previewCanvas(copy) {
    const index = Number(pageNumber?.value || previewPage?.value || 0);
    const source = copy ? copyReader : reader;
    const canvas = source ? (await source.editPage(index, true, dialog?.open ? 250 : 96)).canvas
        : await photoCanvas(copy ? outputBlob : files[0], dialog?.open ? 4200 : 1024, false);
    canvas.dataset.version = copy ? 'copy' : 'original';
    if (source) canvas.dataset.document = '';
    canvas.setAttribute('aria-label', (copy ? 'Copie' : 'Original') + (source ? ' · page ' + (index + 1) : ''));
    return canvas;
}

async function preview() {
    const showCopy = outputBlob && $('view-copy').getAttribute('aria-pressed') === 'true';
    const original = await previewCanvas(false);
    const copy = outputBlob ? await previewCanvas(true) : null;
    $('file-preview').replaceChildren(original);
    if (copy) $('file-preview').append(copy);
    if (compression) showVersion(!!showCopy);
    $('file-preview').scrollTo(0,0);
}

async function previewResult(blob) {
    outputBlob = blob;
    if (reader) {
        copyReader = new Reader();
        if (await copyReader.open(blob) !== pages) throw new ConversionError('Le nombre de pages a changé. Gardez votre original.');
    }
    $('file-preview').append(await previewCanvas(true));
    $('view-copy').hidden = false;
    showVersion(true);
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
        const auto = limitSelect.value !== '0';
        $('manual-settings').hidden = auto;
        $('size-custom').hidden = limitSelect.value !== 'custom';
        $('size-hint').hidden = !auto;
        $('size-hint').textContent = 'Nous essayons plusieurs réglages à partir de l’original. 1 Mo = 1 000 Ko.';
        const {original, edge, dpi} = preset();
        if (original) rasterize.checked = false;
        $('custom-level').hidden = compression.dataset.level !== 'custom';
        $('quality-control').hidden = original;
        $('quality-value').textContent = slider.value + ' / 100';
        slider.setAttribute('aria-valuetext', slider.value + ' sur 100');
        $('pdf-options').hidden = !reader;
        $('image-mode').hidden = $('pdf-advice').hidden = original;
        $('pdf-summary').textContent = rasterize.checked ? 'Copie en images · texte non sélectionnable' : 'Options PDF · Texte et liens conservés';
        $('level-details').textContent = original ? 'Les images restent intactes. Seule la structure du PDF est optimisée.'
            : reader ? (rasterize.checked ? 'Résolution maximale de la copie · ' + dpi + ' ppp' : '')
            : 'Grand côté limité à ' + edge.toLocaleString('fr-FR') + ' pixels';
        $('level-details').hidden = !$('level-details').textContent;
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
        if (selection.length > (multiple ? 40 : 1)) {
            throw new ConversionError(multiple ? 'Choisissez 40 images maximum.' : 'Choisissez un seul fichier à la fois.');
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
            pages = await reader.open(files[0], compression ? 20 : 40);
            const pageSelect = pageNumber || previewPage;
            if (pageSelect) {
                pageSelect.replaceChildren(...Array.from({length: pages}, (_, i) =>
                    new Option('Page ' + (i + 1) + ' sur ' + pages, i)));
            }
        }
        if (compression) {
            limitSelect.value = '0';
            customLimit.value = '';
            previewPage.hidden = !reader || pages < 2;
            if (!reader) previewPage.replaceChildren();
            $('pdf-options').open = false;
            rasterize.checked = false;
        }
        if (target) {
            for (const option of target.options) {
                option.disabled = tool === 'image-converter' && option.value === formats[0];
            }
            target.value = [...target.options].find(option => !option.disabled).value;
        }
        if (compression) chooseLevel('balanced');
        if (multiple) listImages();
        else await preview();
        $('file-title').textContent = multiple ? files.length + (files.length === 1 ? ' image' : ' images') : files[0].name;
        $('file-details').textContent = size(total) + (reader ? ' · ' + pages + (pages === 1 ? ' page' : ' pages') : '');
        $('drop').hidden = true;
        $('file-panel').hidden = false;
        if (!compression) updateSettings();
        $('file-title').focus({preventScroll:true});
    }, {opening:true});
}

async function makePdf(settings, progress) {
    const { PDFDocument } = await import('pdf-lib');
    const pdf = await PDFDocument.create();
    const count = reader ? pages : files.length;
    for (let i = 0; i < count; i++) {
        progress('Création du PDF · Page ' + (i + 1) + ' sur ' + count);
        const {canvas, viewport} = reader ? await reader.editPage(i, true, settings.dpi)
            : {canvas: await photoCanvas(files[i], 5400, true)};
        try {
            const scale = Math.min(1, 842 / Math.max(canvas.width, canvas.height));
            const width = viewport?.width ?? canvas.width * scale;
            const height = viewport?.height ?? canvas.height * scale;
            const blob = await encodeImage(canvas, 'jpg', settings?.quality ?? .94);
            const image = await pdf.embedJpg(await blob.arrayBuffer());
            pdf.addPage([width, height]).drawImage(image, {x:0, y:0, width, height});
        } finally {
            canvas.width = canvas.height = 0;
        }
    }
    return new Blob([await pdf.save()], {type:'application/pdf'});
}

async function renderCopy(format, nativePdf, settings, progress) {
    if (nativePdf) {
        const {optimizePdf} = await import('./pdf-compression.js');
        try {
            return await optimizePdf(files[0], settings, (i,count) => {
                progress('Optimisation des images · ' + i + ' sur ' + count);
            });
        } catch (error) {
            if (error instanceof ConversionError) throw error;
            throw new ConversionError('Ce PDF ne peut pas être optimisé directement. Essayez la copie en images dans les options PDF.');
        }
    }
    if (format === 'pdf') return {blob:await makePdf(settings, progress)};
    const canvas = reader ? (await reader.editPage(Number(pageNumber.value), true)).canvas
        : await photoCanvas(files[0], settings?.edge ?? 5400, format === 'jpg');
    try {
        return {blob:await encodeImage(canvas, format, settings?.quality), details:' · ' + dimensions(canvas)};
    } finally {
        canvas.width = canvas.height = 0;
    }
}

function showLimit(status, text) {
    const outcome = $('size-outcome');
    outcome.textContent = text;
    outcome.dataset.status = status;
    outcome.hidden = false;
    outcome.dispatchEvent(new Event('size-' + status));
}

async function processFile() {
    const format = multiple || (reader && compression) ? 'pdf' : target.value;
    const nativePdf = reader && compression && !rasterize.checked;
    const limit = compression ? Number(limitSelect.value === 'custom' ? customLimit.value : limitSelect.value) * 1000 : 0;
    if (limit && total <= limit) {
        showLimit('already', 'Votre original respecte déjà la limite de ' + size(limit) + '. Vous pouvez l’envoyer tel quel.');
        $('size-outcome').scrollIntoView({block:'nearest'});
        return;
    }

    let attempt = 0;
    const render = async quality => {
        const settings = quality === null ? {original:true} : preset(quality);
        const prefix = limit ? 'Essai ' + (++attempt) + ' · ' : '';
        const progress = text => {
            limitJob?.signal.throwIfAborted();
            $('file-progress').textContent = prefix + text;
        };
        progress('Préparation de la copie…');
        const copy = await renderCopy(format, nativePdf, settings, progress);
        limitJob?.signal.throwIfAborted();
        return {...copy, settings};
    };
    if (limit) {
        limitJob = new AbortController();
        $('cancel-size').hidden = false;
    }
    const {blob, details = '', changed, settings} = limit
        ? await fitToLimit(limit, render, nativePdf) : await render();
    const gain = (1 - blob.size / total) * 100;
    const noGain = compression && blob.size >= total;
    if (compression && !noGain) {
        try {
            await previewResult(blob);
            limitJob?.signal.throwIfAborted();
        }
        catch (error) {
            clearResult();
            throw error;
        }
    }
    $('file-comparison').textContent = size(total) + ' → ' + size(blob.size) + details
        + (compression && !noGain ? ' · ' + (gain >= 1 ? '−' + gain.toLocaleString('fr-FR',{maximumFractionDigits:1}) + ' %' : size(total - blob.size) + ' de moins') : '');
    $('file-progress').textContent = noGain
        ? 'La copie ne serait pas plus légère. Essayez un autre réglage ou gardez le fichier original.'
        : compression ? 'Comparez l’original et la copie avant de télécharger.' : 'Votre fichier ' + format.toUpperCase() + ' est prêt.';
    if (limit) {
        const achieved = blob.size <= limit;
        const quality = settings.original ? 'Images d’origine conservées.' : 'Qualité retenue · ' + Math.round(settings.quality * 100) + ' / 100.';
        showLimit(achieved ? 'met' : 'miss', achieved
            ? 'Limite de ' + size(limit) + ' respectée. ' + quality
            : 'Limite de ' + size(limit) + ' dépassée. ' + (noGain ? 'L’original reste le plus léger.'
                : 'Il reste ' + (blob.size - limit).toLocaleString('fr-FR') + ' octets à retirer. La copie reste disponible.'));
        if (!achieved && nativePdf) {
            $('pdf-options').open = true;
            $('file-progress').textContent += ' Pour un scan, vous pouvez essayer la copie en images dans les options PDF.';
        }
    } else if (nativePdf && !changed && !settings.original) {
        $('file-progress').textContent += ' Aucune image à alléger. Pour un scan, vous pouvez essayer la copie en images.';
        $('pdf-options').open = true;
    }
    $('file-save').hidden = !!noGain;
    if (!noGain) {
        const suffix = compression ? '-compresse' : pageNumber ? '-page-' + (Number(pageNumber.value) + 1) : '-converti';
        const stem = files.length > 1 ? 'photos' : files[0].name.replace(/\.[^.]+$/, '');
        outputUrl = URL.createObjectURL(blob);
        const name = stem + suffix + '.' + format;
        if (compression) {
            $('file-save').href = outputUrl;
            $('file-save').download = name;
        } else {
            $('file-save').onclick = () => downloadCopy($('file-save'), files, reader ? pages : files.length, outputUrl, name);
        }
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
$('process-file').onclick = () => {
    if (limitSelect?.value === 'custom' && !customLimit.reportValidity()) return;
    run(processFile);
};
if (compression) {
    limitSelect.onchange = updateSettings;
    customLimit.oninput = clearResult;
    $('cancel-size').onclick = () => limitJob?.abort();
    for (const button of compression.querySelectorAll('button')) {
        button.onclick = () => chooseLevel(button.dataset.level);
    }
    slider.oninput = () => chooseLevel(Object.keys(levels).find(key => levels[key] === Number(slider.value)) || 'custom');
    rasterize.onchange = updateSettings;
    $('view-original').onclick = () => showVersion(false);
    $('view-copy').onclick = () => showVersion(true);
    const refresh = () => run(preview, {keepResult:true});
    previewPage.onchange = refresh;
    $('expand-preview').onclick = () => {
        if (dialog.open) return dialog.close();
        dialog.append($('comparison-viewer'));
        $('expand-preview').textContent = 'Fermer';
        dialog.showModal();
        refresh();
    };
    dialog.oncancel = event => { if (busy) event.preventDefault(); };
    dialog.onclose = async () => {
        $('preview-host').append($('comparison-viewer'));
        $('expand-preview').textContent = 'Agrandir';
        await refresh();
        $('expand-preview').focus({preventScroll:true});
    };
}
if (target) target.onchange = updateSettings;
if (pageNumber) pageNumber.onchange = () => run(preview);
if (tool === 'pdf-compressor') {
    receiveScan(scan => openFiles([scan]), message => {
        if (files.length || busy) return;
        $('notice').textContent = message;
        $('notice').hidden = false;
    });
}
