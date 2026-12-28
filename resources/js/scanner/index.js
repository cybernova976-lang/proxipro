import { ConversionError } from '../pdf-word/reader.js';
import { fullPage, rotate, usable } from './geometry.js';
import { pageFrom, paint, exportPages } from './images.js';
import { example } from './example.js';

const $ = id => document.getElementById(id);
const all = selector => $('scanner').querySelectorAll(selector);
const pages = [];
let index = 0, view = 'result', busy = false, output = null, drag = null;
const current = () => pages[index];
const canvas = $('scan-canvas'), outline = $('scan-outline');
const handles = all('.scan-handle');
const cropHelp = $('scan-help').textContent;

function notice(text = '') {
    $('notice').textContent = text;
    $('notice').hidden = !text;
    if (text) $('notice').scrollIntoView({ block:'nearest' });
}
function progress(text) {
    $('scan-progress').textContent = text;
    $('scan-progress').hidden = !text;
}
async function run(action) {
    if (busy || drag) return;
    busy = true;
    notice();
    $('scanner').setAttribute('aria-busy', 'true');
    try {
        await action();
    } catch (e) {
        notice(e instanceof ConversionError ? e.message : 'Traitement interrompu. Essayez une photo plus légère ou désactivez la haute définition.');
    } finally {
        progress('');
        $('scanner').removeAttribute('aria-busy');
        busy = false;
    }
}
function invalidate() {
    if (!output) return;
    URL.revokeObjectURL($('scan-file').href);
    $('scan-file').removeAttribute('href');
    $('result').hidden = true;
    output = null;
}
function cropOverlay() {
    const points = current().corners;
    outline.querySelector('path').setAttribute('d', 'M0 0H1V1H0Z M' + points.join(' L') + 'Z');
    outline.querySelector('polygon').setAttribute('points', points.join(' '));
    handles.forEach((handle, i) => {
        handle.style.left = points[i][0] * 100 + '%';
        handle.style.top = points[i][1] * 100 + '%';
    });
}
function info() {
    const note = $('scan-info');
    note.textContent = ({
        auto:'Bords détectés. Vérifiez le cadrage.',
        manual:'Cadrage personnalisé.',
        full:'Photo entière conservée.',
        review:'Bords incertains. Photo entière conservée. Ajustez les quatre coins dans « Cadrage ».',
    })[current().framing];
    note.classList.toggle('review', current().framing === 'review');
}
function updateStrip() {
    const strip = $('scan-strip');
    const demo = pages[0].example;
    $('scan-title').textContent = demo ? 'Exemple' : 'Mon document';
    $('scan-reset').textContent = demo ? 'Quitter l’exemple' : 'Recommencer';
    $('scan-remove').hidden = demo;
    $('scan-position').textContent = demo ? 'Scanner votre document' : 'Page ' + (index + 1) + ' sur ' + pages.length;
    strip.hidden = demo;
    $('scan-example-info').hidden = !demo;
    $('scan-studio').querySelector('[data-gallery]').textContent = demo ? 'Importer mes photos' : '+ Ajouter une page';
    strip.replaceChildren();
    pages.forEach(({ thumb, turns, framing }, i) => {
        const button = document.createElement('button');
        const image = new Image();
        image.src = thumb;
        image.alt = '';
        image.style.transform = 'rotate(' + turns * 90 + 'deg)';
        const num = document.createElement('span');
        num.textContent = i + 1;
        button.append(image, num);
        button.setAttribute('aria-pressed', String(i === index));
        button.setAttribute('aria-label', 'Page ' + (i + 1) + (framing === 'review' ? ', cadrage à vérifier' : ''));
        button.onclick = () => run(() => selectPage(i));
        strip.append(button);
    });
    const button = strip.children[index];
    strip.scrollLeft = button.offsetLeft - strip.firstChild.offsetLeft - (strip.clientWidth - button.clientWidth) / 2;
    $('scan-order').hidden = pages.length < 2;
    $('scan-prev').disabled = index === 0;
    $('scan-next').disabled = index === pages.length - 1;
    all('.scan-add button').forEach(button => button.disabled = pages.length >= 10);
}
async function preview(next = 'result') {
    progress('Préparation de la page…');
    await paint(current(), canvas, next === 'result');
    view = next;
    $('scan-frame').style.setProperty('--aspect', canvas.width / canvas.height);
    outline.hidden = $('scan-crop').hidden = view !== 'crop';
    if (!outline.hidden) {
        $('scan-help').textContent = cropHelp;
        cropOverlay();
    }
    all('[data-view]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.view === view)));
    all('[data-mode]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.mode === current().mode)));
    info();
}
function showPage() {
    $('scan-studio').scrollIntoView({ block:'start' });
}
async function selectPage(i, focus = true) {
    index = i;
    await preview(current().framing === 'review' ? 'crop' : 'result');
    $('scan-start').hidden = true;
    $('scan-studio').hidden = false;
    updateStrip();
    if (focus) showPage();
}
async function add(files, demo = false) {
    if (!files.length) return;
    const existing = pages[0]?.example ? [] : pages;
    if (existing.length + files.length > 10) throw new ConversionError('Un document peut contenir jusqu’à 10 pages. Sélectionnez moins de photos.');
    if (existing.reduce((n, p) => n + p.file.size, 0) + files.reduce((n, f) => n + f.size, 0) > 80 * 1024 * 1024) {
        throw new ConversionError('Le total dépasse 80 Mo. Retirez des pages ou réduisez la taille de vos photos.');
    }
    const batch = [];
    for (const [i, file] of files.entries()) {
        progress('Analyse de la photo ' + (i + 1) + ' sur ' + files.length + '…');
        try { batch.push({ ...await pageFrom(file), example:demo }); }
        catch (error) {
            const message = error instanceof ConversionError ? error.message : 'Impossible de lire la photo.';
            throw new ConversionError('Photo ' + (i + 1) + ' sur ' + files.length + '. ' + message + ' Aucun ajout effectué.');
        }
    }
    // Never mix the demonstration with a visitor's own pages.
    const first = existing.length, previous = index;
    const replaced = pages.splice(first, pages.length - first, ...batch);
    try {
        await selectPage(first);
        invalidate();
    } catch (e) {
        pages.splice(first, batch.length, ...replaced);
        index = previous;
        throw e;
    }
}
for (const [selector, input] of [['[data-gallery]', $('document-file')], ['[data-camera]', $('scan-camera')]]) {
    all(selector).forEach(button => button.onclick = () => { if (!busy) input.click(); });
    input.onchange = () => {
        const files = Array.from(input.files);
        input.value = '';
        run(() => add(files));
    };
}
$('scan-demo').onclick = () => run(async () => add([await example()], true));
document.addEventListener('paste', event => {
    if (event.clipboardData?.files.length && !document.querySelector('dialog[open]')) {
        event.preventDefault();
        run(() => add(Array.from(event.clipboardData.files)));
    }
});
document.addEventListener('dragover', event => {
    event.preventDefault();
    $('scanner').classList.add('dragging');
});
document.addEventListener('dragleave', () => $('scanner').classList.remove('dragging'));
document.addEventListener('drop', event => {
    event.preventDefault();
    $('scanner').classList.remove('dragging');
    run(() => add(Array.from(event.dataTransfer.files)));
});

function adjust(corners, framing) {
    if (!usable(corners)) return;
    Object.assign(current(), { corners, framing });
    invalidate();
    cropOverlay();
    info();
}
const clamp = x => Math.max(0, Math.min(1, x));
handles.forEach((handle, i) => {
    function move(x, y) {
        const corners = current().corners.slice();
        corners[i] = [clamp(x), clamp(y)];
        adjust(corners, 'manual');
    }
    handle.onpointerdown = event => {
        if (busy || drag || event.button !== 0) return;
        event.preventDefault();
        handle.setPointerCapture(event.pointerId);
        drag = {
            id:event.pointerId, rect:outline.getBoundingClientRect(), start:current().corners[i],
            x:event.clientX, y:event.clientY,
        };
    };
    handle.onpointermove = event => {
        if (drag?.id !== event.pointerId) return;
        move(drag.start[0] + (event.clientX - drag.x) / drag.rect.width,
            drag.start[1] + (event.clientY - drag.y) / drag.rect.height);
    };
    handle.onlostpointercapture = () => { drag = null; };
    handle.onkeydown = event => {
        const step = event.shiftKey ? .02 : .003;
        const delta = { ArrowLeft:[-step,0], ArrowRight:[step,0], ArrowUp:[0,-step], ArrowDown:[0,step] }[event.key];
        if (!delta || busy) return;
        event.preventDefault();
        move(current().corners[i][0] + delta[0], current().corners[i][1] + delta[1]);
    };
});
$('scan-auto').onclick = () => run(() => {
    if (current().found) adjust(current().found, 'auto');
    else $('scan-help').textContent = 'Bords introuvables. Ajustez les quatre points à la main ou gardez la photo entière.';
});
$('scan-full').onclick = () => run(() => adjust(fullPage(), 'full'));
$('process-file').onclick = () => run(async () => {
    if (current().framing === 'review') current().framing = 'full';
    await preview();
    updateStrip();
    showPage();
});
all('[data-view]').forEach(button => button.onclick = () => run(() => preview(button.dataset.view)));
all('[data-mode]').forEach(button => button.onclick = () => run(async () => {
    current().mode = button.dataset.mode;
    invalidate();
    await preview();
    if (window.innerWidth <= 780) showPage();
}));
$('scan-rotate').onclick = () => run(async () => {
    const p = current();
    p.corners = rotate(p.corners);
    if (p.found) p.found = rotate(p.found);
    p.turns = (p.turns + 1) % 4;
    invalidate();
    await preview(view);
    updateStrip();
});
function reorder(delta) {
    const dest = index + delta;
    if (!pages[dest]) return;
    [pages[index], pages[dest]] = [pages[dest], pages[index]];
    index = dest;
    invalidate();
    updateStrip();
}
$('scan-prev').onclick = () => run(() => reorder(-1));
$('scan-next').onclick = () => run(() => reorder(1));
function reset() {
    invalidate();
    pages.length = 0;
    index = 0;
    canvas.width = 0;
    $('scan-strip').replaceChildren();
    $('scan-hd').checked = false;
    $('scan-studio').hidden = true;
    $('scan-start').hidden = false;
    $('scanner').scrollIntoView({ block:'start' });
}
$('scan-remove').onclick = () => run(async () => {
    if (!window.confirm('Retirer la page ' + (index + 1) + ' du document ?')) return;
    if (pages.length === 1) return reset();
    pages.splice(index, 1);
    invalidate();
    await selectPage(Math.min(index, pages.length - 1), false);
});
$('scan-reset').onclick = () => run(() => {
    if (current().example || window.confirm('Effacer les pages de ce document et recommencer ?')) reset();
});
$('scan-hd').onchange = invalidate;

async function save(pdf) {
    const items = pdf ? pages : [current()];
    const hd = $('scan-hd').checked;
    $('scan-hd').disabled = true;
    try {
        const blob = await exportPages(items, pdf, hd, n => progress('Création de la page ' + n + ' sur ' + items.length + '…'));
        invalidate();
        output = new File([blob], pdf ? 'document-scanne.pdf' : 'page-' + (index + 1) + '.jpg', { type:blob.type });
        const link = $('scan-file');
        link.href = URL.createObjectURL(output);
        link.download = output.name;
        $('scan-saved').textContent = (pdf ? 'PDF prêt' : 'JPG prêt') + ' · ' + Math.ceil(output.size / 1024).toLocaleString('fr-FR') + ' Ko';
        $('scan-share').hidden = !navigator.canShare?.({ files:[output] });
        $('scan-continue').hidden = !pdf || !window.BroadcastChannel || !crypto.randomUUID || output.size > 20 * 1024 * 1024;
        $('result').hidden = false;
        link.click();
        $('result').scrollIntoView({ block:'nearest' });
    } finally { $('scan-hd').disabled = false; }
}
$('file-save').onclick = () => run(() => save(true));
$('scan-jpg').onclick = () => run(() => save(false));
$('scan-share').onclick = () => run(async () => {
    try { await navigator.share({ files:[output] }); }
    catch (error) {
        if (error.name !== 'AbortError') notice('Partage indisponible sur cet appareil. Utilisez le fichier téléchargé.');
    }
});

for (const [id, prefix] of [['scan-sign','scan-copy-'], ['scan-edit','form-copy-'], ['scan-compress','scan-copy-']]) {
    const link = $(id);
    link.onclick = event => {
        if (busy || !output) return event.preventDefault();
        const token = prefix + crypto.randomUUID();
        link.hash = token;
        const file = output;
        const channel = new BroadcastChannel(token);
        const timer = setTimeout(() => channel.close(), 30000);
        channel.onmessage = ({ data }) => {
            if (data !== 'ready') return;
            channel.postMessage({ file, page:0 });
            clearTimeout(timer);
            channel.close();
        };
    };
}
