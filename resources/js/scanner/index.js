import { ConversionError } from '../pdf-word/reader.js';
import { fullPage, rotate, rotateFrame, usable } from './geometry.js';
import { pageFrom, paint, exportPages } from './images.js';
import { example } from './example.js';
import { cameraGuide } from './camera.js';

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
function activeMesh(p) {
    return p.framing === 'auto' && p.flatten && p.found.mesh;
}
function visibleCorners() {
    const mesh = activeMesh(current());
    if (!mesh) return current().corners;
    return [mesh[0][0],mesh[0].at(-1),mesh.at(-1).at(-1),mesh.at(-1)[0]]
        .map(pair => pair.map(clamp));
}
function cropOverlay() {
    const points = visibleCorners(), mesh = activeMesh(current());
    const edge = mesh ? [...mesh[0],...mesh.map(row => row.at(-1)),
        ...mesh.at(-1).slice().reverse(),...mesh.map(row => row[0]).reverse()] : points;
    outline.querySelector('path').setAttribute('d', 'M0 0H1V1H0Z M' + edge.join(' L') + 'Z');
    outline.querySelector('polygon').setAttribute('points', edge.join(' '));
    handles.forEach((handle, i) => {
        handle.style.left = points[i][0] * 100 + '%';
        handle.style.top = points[i][1] * 100 + '%';
    });
}
function info() {
    const note = $('scan-info'), p = current();
    const actions = [({
        auto:p.partial ? 'Cadrage partiel.' : p.found?.printed ? 'Zone imprimée détectée.' : 'Bords détectés.',
        manual:'Cadrage personnalisé.',
        full:'Photo entière conservée.',
        review:'Bords incertains. Photo entière conservée.',
    })[p.framing]];
    if (p.framing==='auto' && p.found?.assisted) actions.push('Feuille repérée par l’IA sur cet appareil.');
    if (p.turns && p.turns === p.autoTurns) actions.push('Rotation automatique de ' + p.turns*90 + '°.');
    const print = view === 'result' && p.mode === 'document' && p.framing === 'auto'
        && p.turns === p.autoTurns && p.lines;
    const text = print && (p.rules || p.lines.some(line => line.rise || line.bow));
    const curved = p.framing === 'auto' && (p.found.curves || p.found.mesh || text);
    $('scan-curve').hidden = !curved;
    $('scan-curve-label').textContent = text ? 'Redresser les lignes de texte'
        : p.found?.mesh ? 'Redresser les lignes du cahier' : 'Atténuer la courbure du papier';
    $('scan-flatten').checked = p.flatten;
    if (curved && p.flatten) actions.push(text ? 'Lignes de texte redressées.'
        : p.found.mesh ? 'Lignes du cahier redressées.' : 'Courbure atténuée.');
    if (p.framing === 'auto' && p.found.stacked) actions.push('Feuille du dessus repérée.');
    $('scan-binding').hidden = !(p.fold || p.crease) || view !== 'result';
    $('scan-fold-label').textContent = p.crease ? 'Atténuer les traces de plis par IA' : 'Atténuer la pliure centrale';
    $('scan-fold').checked = p.reduceFold !== false;
    $('scan-stock').hidden = !(print && p.rules);
    $('scan-paper').checked = p.restorePaper !== false;
    $('scan-surface-option').hidden = !(print && (!p.rules || p.restorePaper !== false));
    $('scan-surface').checked = p.surface !== false;
    $('scan-clarity').hidden = !print;
    $('scan-sharpen').checked = p.sharpen !== false;
    if (view === 'result' && p.glare) actions.push('Reflet possible. Si du texte est illisible, reprenez la photo sans flash, loin de la lumière directe.');
    if (p.partial) actions.push(activeMesh(p)
        ? 'La photo ne montre pas toute la page. Vérifiez que toutes vos notes sont visibles.'
        : 'Une partie de la feuille peut manquer. Vérifiez les quatre coins avant de télécharger.');
    note.textContent = actions.join(' ');
    note.classList.toggle('review', p.partial || (view === 'result' && !!p.glare));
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
    pages.forEach(({ thumb, turns, partial }, i) => {
        const button = document.createElement('button');
        const image = new Image();
        image.src = thumb;
        image.alt = '';
        image.style.transform = 'rotate(' + turns * 90 + 'deg)';
        const num = document.createElement('span');
        num.textContent = i + 1;
        button.append(image, num);
        button.setAttribute('aria-pressed', String(i === index));
        button.classList.toggle('review', partial);
        button.setAttribute('aria-label', 'Page ' + (i + 1) + (partial ? ', cadrage à vérifier' : ''));
        button.onclick = () => run(() => selectPage(i));
        strip.append(button);
    });
    const review = pages.map((p,i) => p.partial ? i+1 : null).filter(Boolean);
    $('scan-review').hidden = !review.length;
    $('scan-review').textContent = (review.length === 1 ? 'Vérifier la page ' : 'Vérifier les pages ') + review.join(', ');
    const button = strip.children[index];
    strip.scrollLeft = button.offsetLeft - strip.firstChild.offsetLeft - (strip.clientWidth - button.clientWidth) / 2;
    $('scan-order').hidden = pages.length < 2;
    $('scan-prev').disabled = index === 0;
    $('scan-next').disabled = index === pages.length - 1;
    all('.scan-add button').forEach(button => button.disabled = pages.length >= 10);
}
async function preview(next = 'result') {
    progress('Préparation de la page…');
    await paint(current(), canvas, next === 'result', 1100, next === 'source');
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
async function add(files, demo = false, hints = []) {
    if (!files.length) return;
    const existing = pages[0]?.example ? [] : pages;
    if (existing.length + files.length > 10) throw new ConversionError('Un document peut contenir jusqu’à 10 pages. Sélectionnez moins de photos.');
    if (existing.reduce((n, p) => n + p.file.size, 0) + files.reduce((n, f) => n + f.size, 0) > 80 * 1024 * 1024) {
        throw new ConversionError('Le total dépasse 80 Mo. Retirez des pages ou réduisez la taille de vos photos.');
    }
    const batch = [];
    for (const [i, file] of files.entries()) {
        progress('Analyse de la photo ' + (i + 1) + ' sur ' + files.length + '…');
        try { batch.push({ ...await pageFrom(file,hints[i]), example:demo }); }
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
const guidedPhoto = cameraGuide($('scan-guide'), () => $('scan-camera').click(),
    (files,hints) => run(() => add(files,false,hints)), () => {
        const existing = pages[0]?.example ? [] : pages;
        return { slots:10-existing.length, bytes:80*1024*1024-existing.reduce((n,p) => n+p.file.size,0) };
    });
all('[data-gallery]').forEach(button => button.onclick = () => { if (!busy) $('document-file').click(); });
all('[data-camera]').forEach(button => button.onclick = () => {
    if (busy) return;
    if (pages.length >= 10) return notice('Limite de 10 pages atteinte. Téléchargez votre PDF ou retirez une page.');
    guidedPhoto();
});
for (const input of [$('document-file'), $('scan-camera')]) {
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
    if (document.querySelector('dialog[open]')) return;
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
        const corners = visibleCorners().slice();
        corners[i] = [clamp(x), clamp(y)];
        adjust(corners, 'manual');
    }
    handle.onpointerdown = event => {
        if (busy || drag || event.button !== 0) return;
        event.preventDefault();
        handle.setPointerCapture(event.pointerId);
        drag = {
            id:event.pointerId, rect:outline.getBoundingClientRect(), start:visibleCorners()[i],
            x:event.clientX, y:event.clientY,
        };
    };
    handle.onpointermove = event => {
        if (drag?.id !== event.pointerId) return;
        // A tap on a corner should not disable the automatic correction.
        if (!drag.moving && Math.hypot(event.clientX-drag.x,event.clientY-drag.y)<3) return;
        drag.moving = true;
        move(drag.start[0] + (event.clientX - drag.x) / drag.rect.width,
            drag.start[1] + (event.clientY - drag.y) / drag.rect.height);
    };
    handle.onlostpointercapture = () => { drag = null; };
    handle.onkeydown = event => {
        const step = event.shiftKey ? .02 : .003;
        const delta = { ArrowLeft:[-step,0], ArrowRight:[step,0], ArrowUp:[0,-step], ArrowDown:[0,step] }[event.key];
        if (!delta || busy) return;
        event.preventDefault();
        const [x,y] = visibleCorners()[i];
        move(x + delta[0], y + delta[1]);
    };
});
$('scan-auto').onclick = () => run(() => {
    if (current().found) adjust(current().found.corners, 'auto');
    else $('scan-help').textContent = 'Bords introuvables. Ajustez les quatre points à la main ou gardez la photo entière.';
});
$('scan-full').onclick = () => run(() => adjust(fullPage(), 'full'));
$('scan-flatten').onchange = () => run(async () => {
    current().flatten = $('scan-flatten').checked;
    invalidate();
    await preview();
});
$('scan-fold').onchange = () => run(async () => {
    current().reduceFold = $('scan-fold').checked;
    invalidate();
    await preview();
});
$('scan-paper').onchange = () => run(async () => {
    current().restorePaper = $('scan-paper').checked;
    invalidate();
    await preview();
});
$('scan-surface').onchange = () => run(async () => {
    current().surface = $('scan-surface').checked;
    invalidate();
    await preview();
});
$('scan-sharpen').onchange = () => run(async () => {
    current().sharpen = $('scan-sharpen').checked;
    invalidate();
    await preview();
});
$('scan-review').onclick = () => run(() => {
    const next = pages.findIndex((p,i) => i > index && p.partial);
    return selectPage(next < 0 ? pages.findIndex(p => p.partial) : next);
});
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
    if (p.found) p.found = rotateFrame(p.found);
    p.turns = (p.turns + 1) % 4;
    invalidate();
    await preview(view === 'source' ? 'result' : view);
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
    $('scan-hd').checked = $('scan-ocr').checked = false;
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
$('scan-hd').onchange = $('scan-ocr').onchange = invalidate;

async function save(pdf) {
    const items = pdf ? pages : [current()];
    const hd = $('scan-hd').checked;
    $('scan-hd').disabled = $('scan-ocr').disabled = true;
    try {
        const { blob, unreadable } = await exportPages(items, pdf, hd, (n,ratio) => {
            const page = n + ' sur ' + items.length;
            progress(ratio == null ? 'Création de la page ' + page + '…' :
                'Lecture du texte · page ' + page + ' · ' + Math.round(100*ratio) + ' %');
        }, $('scan-ocr').checked);
        invalidate();
        output = new File([blob], pdf ? 'document-scanne.pdf' : 'page-' + (index + 1) + '.jpg', { type:blob.type });
        const link = $('scan-file');
        link.href = URL.createObjectURL(output);
        link.download = output.name;
        $('scan-saved').textContent = (pdf ? 'PDF prêt' : 'JPG prêt') + ' · ' + Math.ceil(output.size / 1024).toLocaleString('fr-FR') + ' Ko';
        if (unreadable.length) $('scan-saved').textContent += ' · Texte non reconnu sur ' +
            (unreadable.length === 1 ? 'la page ' : 'les pages ') + unreadable.join(', ') + '.';
        $('scan-share').hidden = !navigator.canShare?.({ files:[output] });
        $('scan-continue').hidden = !pdf || !window.BroadcastChannel || !crypto.randomUUID || output.size > 20 * 1024 * 1024;
        $('result').hidden = false;
        link.click();
        $('result').scrollIntoView({ block:'nearest' });
    } finally { $('scan-hd').disabled = $('scan-ocr').disabled = false; }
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
