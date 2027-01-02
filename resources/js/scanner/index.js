import { ConversionError } from '../pdf-word/reader.js';
import { fullPage, rotate, rotateFrame, usable } from './geometry.js';
import { pageFrom, paint, exportPages, identify, previewSheet } from './images.js';
import { example } from './example.js';
import { manualCamera } from './camera.js';
import { nativeCamera, isMobileDevice } from './native-camera.js';
import { sortable, thumbnail } from './gallery.js';
import { cropFrame, edgeIssue, includesBorder } from './framing.js';
import { availableProfile, profileLabels } from './profiles.js';

const $ = id => document.getElementById(id);
const all = selector => $('scanner').querySelectorAll(selector);
const pages = [];
const strip = $('scan-strip');
let index = 0, view = 'result', busy = false, output = null, drag = null;
const current = () => pages[index];
const canvas = $('scan-canvas'), outline = $('scan-outline');
const handles = all('.scan-handle');
const cropHelp = $('scan-help').textContent;
const removeIcon = $('scan-remove').querySelector('svg');
const preparation = 'Veuillez patienter, préparation de la page en cours…';
const faces = ['Recto','Verso'];
const intro = $('scan-intro');
const defaultIntro = intro.textContent;
let identity = false, firstFace = 'Recto', useScanner = false;
const missing = () => (firstFace==='Verso' ? ['Verso','Recto'] : faces).filter(face=>!pages.some(p=>p.face===face));
const usePhone = isMobileDevice();
const canShootHere = !!navigator.mediaDevices?.getUserMedia && !!$('scan-guide').showModal;
// Keep the scanner alive on Android and in installed web apps. The user
// can still deliberately launch the external camera from the viewfinder.
const captureInPage = usePhone && canShootHere && (
    /Android/i.test(navigator.userAgent) || navigator.userAgentData?.platform === 'Android'
    || matchMedia('(display-mode:standalone)').matches || navigator.standalone === true
);
const canShootSeries = usePhone && canShootHere;
$('scan-batch').hidden = !canShootSeries;

function chooseLayout(card, first = 'Recto') {
    identity = card;
    firstFace = first;
    $('scanner').classList.toggle('is-card',card);
    $('document-file').multiple = !card || !pages.length;
    $('scan-heading').hidden = card;
    $(card ? 'scan-faces' : 'scan-heading').prepend($('scan-title'));
    $('scan-document').setAttribute('aria-pressed',String(!card));
    $('scan-identity').setAttribute('aria-pressed',String(card));
    $('scan-steps').hidden = $('scan-demo').hidden = card;
    $('scan-batch').hidden = card || !canShootSeries;
    $('scan-id-steps').hidden = !card;
    $('scan-start').querySelector('[data-gallery] span').textContent = card ? 'Importer le '+firstFace.toLowerCase() : 'Importer des photos';
    const settings = $('scan-settings');
    settings.open = !card;
    if (card) $('scan-sheet-jpg').after(settings);
    else $('file-save').before(settings);
    $('scan-name').placeholder = card ? 'recto-verso-a4' : 'document-scanne';
    $('scan-start').querySelector('[data-capture] span').textContent = card ? 'Photographier le '+firstFace.toLowerCase() : 'Prendre une photo';
    intro.textContent = card ? 'Photographiez ou importez le recto et le verso. Téléchargez les deux faces sur une seule feuille A4 en PDF ou en JPG.' : defaultIntro;
    $('scan-limits').textContent = 'JPG, PNG ou WebP · '+(card ? '2 photos' : '10 pages')+' · 20 Mo par photo';
}
$('scan-document').onclick = () => { if (!busy) { phone.cancel(); notice(); chooseLayout(false); } };
$('scan-identity').onclick = () => { if (!busy) { phone.cancel(); notice(); chooseLayout(true); } };

function notice(text = '') {
    $('notice').textContent = text;
    $('notice').hidden = !text;
    if (text) $('notice').scrollIntoView({ block:'nearest' });
}
function progress(text) {
    if ($('scan-progress').textContent === text) return;
    $('scan-progress').textContent = text;
    $('scan-progress').hidden = !text;
}
function showIncomingPhoto(thumb) {
    const status = $('scan-progress');
    status.querySelector('canvas')?.remove();
    thumb.setAttribute('aria-hidden','true');
    status.prepend(thumb);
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
function visibleCorners(crop=cropFrame(current())) {
    const mesh = current().flatten && crop.mesh;
    if (!mesh) return crop.corners;
    return [mesh[0][0],mesh[0].at(-1),mesh.at(-1).at(-1),mesh.at(-1)[0]]
        .map(pair => pair.map(clamp));
}
function cropOverlay() {
    const crop=cropFrame(current());
    const points = visibleCorners(crop), mesh = current().flatten && crop.mesh;
    $('scan-border-option').hidden = current().framing!=='auto';
    $('scan-border').checked = includesBorder(current());
    $('scan-border-label').textContent = current().found?.rimOffsets ?
        'Inclure le bord extérieur détecté' : 'Élargir légèrement le cadre';
    const edge = mesh ? [...mesh[0],...mesh.map(row => row.at(-1)),
        ...mesh.at(-1).slice().reverse(),...mesh.map(row => row[0]).reverse()] : points;
    outline.querySelector('path').setAttribute('d', 'M0 0H1V1H0Z M' + edge.join(' L') + 'Z');
    outline.querySelector('polygon').setAttribute('points', edge.join(' '));
    handles.forEach((handle, i) => {
        handle.style.left = points[i][0] * 100 + '%';
        handle.style.top = points[i][1] * 100 + '%';
    });
}
const needsReview = p => p.partial || p.framing==='review' || (p.framing==='auto' && !!p.found?.checkEdges);

function info() {
    const note = $('scan-info'), p = current();
    const actions = [({
        auto:p.partial ? 'Cadrage partiel.' : p.found?.printed ? 'Zone imprimée détectée.' : 'Bords détectés.',
        manual:'Cadrage personnalisé.',
        full:'Photo entière conservée.',
        review:'Bords incertains. Photo entière conservée.',
    })[p.framing]];
    const tight = p.framing==='auto' && p.found.tight;
    if (tight) actions[0] = 'Cadrage serré. '+edgeIssue(p.found).detail;
    if (p.framing==='auto' && p.found.checkEdges) {
        actions[0] = 'Contour incertain. Vérifiez les quatre coins dans Cadrage.';
    }
    if (identity && p.framing==='auto') actions[0] = 'Bords de la carte détectés.';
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
    const profile = view==='result' && availableProfile(p);
    $('scan-stock').hidden = !profile;
    $('scan-profile').textContent = profileLabels[profile] || '';
    $('scan-paper').checked = p.restorePaper !== false;
    const sparse = profile==='text' && p.restorePaper!==false && !p.found?.curves;
    $('scan-surface-option').hidden = !(sparse || (print && (!p.rules || p.restorePaper !== false)));
    $('scan-surface').checked = p.surface !== false;
    $('scan-clarity').hidden = !print;
    $('scan-sharpen').checked = p.sharpen !== false;
    if (view === 'result' && p.glare) actions.push('Reflet possible. Si du texte est illisible, reprenez la photo sans flash, loin de la lumière directe.');
    if (identity && p.partial) actions.push('Vérifiez les quatre coins de la carte dans Cadrage.');
    else if (p.partial) actions.push(activeMesh(p)
        ? 'La photo ne montre pas toute la page. Vérifiez que toutes vos notes sont visibles.'
        : 'Une partie de la feuille peut manquer. '+(p.framing==='auto'
            ? edgeIssue(p.found).detail : 'Vérifiez les quatre coins avant de télécharger.'));
    note.textContent = actions.join(' ');
    $('scan-type').hidden = p.example || view!=='result';
    $('scan-kind').textContent = p.kind === undefined ? 'Lecture facultative du texte sur cet appareil.' :
        p.kind ? 'Type probable · '+p.kind : 'Type indéterminé. Vérifiez le cadrage et le sens du texte. Le téléchargement reste possible.';
    note.classList.toggle('review', !!tight || needsReview(p) || (view === 'result' && !!p.glare));
}
function faceControls(demo) {
    const need = missing()[0];
    const complete = identity && !need;
    $('scan-more').hidden = identity;
    $('scan-faces').hidden = !identity;
    $('scan-face').hidden = complete;
    $('scan-swap').hidden = !complete;
    $('scan-switch').hidden = demo || pages.length>2;
    $('scan-switch').textContent = identity ? 'Passer au PDF multipage' : 'Réunir recto et verso sur A4';
    $('scan-second').hidden = !identity || !need;
    $('scan-remove').replaceChildren(removeIcon,identity ? 'Retirer le '+current().face.toLowerCase() : 'Retirer la page');
    $('scan-jpg').hidden = identity;
    $('scan-layout').hidden = $('scan-sheet-view').hidden = $('scan-sheet-jpg').hidden = !complete;
    $('file-save').disabled = $('scan-sheet-jpg').disabled = identity && !!need;
    $('scanner').querySelector('.scan-exports').hidden = identity && !!need;
    $('scanner').classList.toggle('needs-face',identity && !!need);
    if (!complete) $('scan-sheet-canvas').width = 0;
    if (identity) {
        $('scan-face').textContent = need ? 'Ajoutez le '+need.toLowerCase() : 'Les deux faces';
        if (need) {
            $('scan-second').classList.toggle('first',need==='Recto');
            $('scan-second').querySelector('[data-capture] span').textContent = 'Photographier le '+need.toLowerCase();
            $('scan-second').querySelector('[data-gallery] span').textContent = 'Importer le '+need.toLowerCase();
        }
    }
    $('scan-duplicate').hidden = !complete || pages[0].thumb!==pages[1].thumb;
}
function updateStrip() {
    const demo = pages[0].example;
    const count = pages.length + (identity ? ' face' : ' page') + (pages.length > 1 ? 's' : '');
    $('scan-count').textContent = count;
    $('scan-summary').textContent = identity ? '1 page A4' : count;
    $('scan-title').textContent = demo ? 'Exemple' : identity ? 'Pièce d’identité' : 'Mon document';
    $('scan-reset').textContent = demo ? 'Quitter l’exemple' : 'Recommencer';
    $('scan-remove').hidden = demo;
    $('scan-position').textContent = demo ? 'Scanner votre document' : identity ? current().face : 'Page ' + (index + 1) + ' sur ' + pages.length;
    strip.hidden = $('scan-back').hidden = demo;
    $('scan-edit-hint').hidden = demo || (!identity && pages.length>1);
    $('scan-instructions').hidden = demo || identity || pages.length < 2;
    $('scan-example-info').hidden = !demo;
    $('scan-more').querySelector('[data-gallery] span').textContent = demo ? 'Importer mes photos' : 'Ajouter des photos';
    $('scan-jump').hidden = identity;
    faceControls(demo);
    strip.replaceChildren();
    pages.forEach((page,i) => {
        const tile = $('scan-tile').content.firstElementChild.cloneNode(true);
        const button = tile.querySelector('.scan-open-page');
        const label = page.face || 'Page ' + (i + 1);
        const partial = needsReview(page);
        tile.querySelector('img').src = page.preview || page.thumb;
        tile.querySelector('.scan-number').textContent = label;
        button.setAttribute('aria-pressed', String(i === index));
        button.classList.toggle('review', partial);
        button.setAttribute('aria-label', 'Modifier · ' + label + (partial ? ', cadrage à vérifier' : ''));
        button.onclick = () => run(() => selectPage(i, 'editor'));
        tile.querySelector('.scan-grip').hidden = identity || pages.length < 2;
        const replace = tile.querySelector('.scan-replace');
        replace.hidden = !identity;
        if (identity) {
            replace.setAttribute('aria-label','Remplacer le '+label.toLowerCase());
            replace.onclick = () => replaceFace(page);
        }
        strip.append(tile);
    });
    const review = pages.map((p,i) => needsReview(p) ? i+1 : null).filter(Boolean);
    $('scan-review').hidden = !review.length;
    $('scan-review').textContent = (review.length === 1 ? 'Vérifier la page ' : 'Vérifier les pages ') + review.join(', ');
    if (identity && review.length) $('scan-review').textContent = 'Cadrage à vérifier · '+review.map(i=>pages[i-1].face).join(', ');
    $('scan-order').hidden = identity || pages.length < 2;
    $('scan-prev').disabled = index === 0;
    $('scan-next').disabled = index === pages.length - 1;
    all('.scan-add button').forEach(button => button.disabled = pages.length >= 10);
}
async function prepareTiles() {
    const small = document.createElement('canvas');
    for (const page of pages) {
        if (page.preview || page.example) continue;
        // The worker is shared with the editor. Render missing previews in sequence.
        progress(preparation);
        // Use the editor resolution for both faces, even on a two-photo import.
        await paint({...page}, small, true, identity ? 1100 : 480);
        page.preview = thumbnail(small);
        small.width = 0;
    }
    if (identity && pages.length===2) await previewSheet(pages,$('scan-sheet-canvas'),Number($('scan-size').value));
}
async function preview(next = 'result') {
    progress(preparation);
    await paint(current(), canvas, next === 'result', 1100, next === 'source');
    view = next;
    if (view === 'result' && !current().example) {
        current().preview = thumbnail(canvas);
        const image = strip.children[index]?.querySelector('img');
        if (image) image.src = current().preview;
    }
    $('scan-frame').style.setProperty('--aspect', canvas.width / canvas.height);
    outline.hidden = $('scan-crop').hidden = view !== 'crop';
    if (!outline.hidden) {
        $('scan-help').textContent = identity ? 'Placez les points à l’intersection des côtés de la carte, même si ses coins sont arrondis.' : cropHelp;
        cropOverlay();
    }
    all('[data-view]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.view === view)));
    all('[data-mode]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.mode === current().mode)));
    info();
}
function showPage() {
    $('scan-editor').hidden = false;
    $('scan-studio').classList.toggle('editing', !current().example);
    $('scan-editor').scrollIntoView({ block:'start' });
}
function showGallery() {
    $('scan-editor').hidden = true;
    $('scan-studio').classList.remove('editing');
    $('scan-title').focus({preventScroll:true});
    $('scan-studio').scrollIntoView({block:'start'});
    if (identity && pages.length===2 && window.innerWidth<=850) {
        // Keep both downloads in view on small screens, without hiding
        // a warning that the same face may have been imported twice.
        if ($('scan-duplicate').hidden) $('scan-sheet-jpg').scrollIntoView({block:'nearest'});
    }
}
$('scan-back').onclick = () => run(async () => {
    await prepareTiles();
    updateStrip();
    showGallery();
});
async function selectPage(i, focus = 'gallery') {
    index = i;
    const editing = focus === 'editor' || current().example;
    await preview(current().framing === 'review' && editing ? 'crop' : 'result');
    if (!editing) await prepareTiles();
    $('scan-start').hidden = true;
    $('scan-studio').hidden = false;
    updateStrip();
    if (editing) {
        showPage();
        $('scan-position').focus({preventScroll:true});
    } else showGallery();
}
const source = $('scan-source');
function replaceFace(page) {
    if (busy || !identity) return;
    phone.cancel();
    $('scan-source-title').textContent = 'Remplacer le '+page.face.toLowerCase();
    source.dataset.face = page.face;
    source.showModal();
}
$('scan-source-cancel').onclick = () => source.close();
function chooseReplacement(action) {
    const page = pages.find(p=>p.face===source.dataset.face);
    source.close();
    if (page && identity) action(page);
}
$('scan-replace-gallery').onclick = () => chooseReplacement(replaceFromGallery);
$('scan-replace-camera').onclick = () => chooseReplacement(takePhoto);

// A separate, single-file picker cannot turn a cancelled replacement into
// a subsequent add. The original remains in place until the new scan is valid.
function replaceFromGallery(page) {
    const picker = $('scan-replacement');
    picker.value = '';
    picker.oncancel = () => { picker.onchange = null; };
    picker.onchange = () => {
        const files = Array.from(picker.files);
        picker.value = '';
        picker.onchange = null;
        if (files.length && identity && pages.includes(page)) run(() => add(files,false,page));
    };
    picker.click();
}
async function add(files, demo = false, replacing = null) {
    if (!files.length || (replacing && (!identity || !pages.includes(replacing)))) return;
    const existing = pages[0]?.example ? [] : pages;
    const slots = replacing ? [replacing.face] : missing();
    if (identity && files.length>slots.length) throw new ConversionError('Deux photos maximum. Utilisez « Remplacer » sous la face à changer.');
    if (existing.length + files.length > 10) throw new ConversionError('Un document peut contenir jusqu’à 10 pages. Sélectionnez moins de photos.');
    if (existing.reduce((n, p) => n + p.file.size, 0) + files.reduce((n, f) => n + f.size, 0) > 80 * 1024 * 1024) {
        throw new ConversionError('Le total dépasse 80 Mo. Retirez des pages ou réduisez la taille de vos photos.');
    }
    const batch = [];
    for (const [i, file] of files.entries()) {
        progress(preparation);
        try {
            const page = await pageFrom(file,null,identity,false,showIncomingPhoto);
            batch.push({ ...page, example:demo, face:identity ? slots[i] : null });
        }
        catch (error) {
            const message = error instanceof ConversionError ? error.message : 'Impossible de lire la photo.';
            throw new ConversionError('Photo ' + (i + 1) + ' sur ' + files.length + '. ' + message + ' Aucun ajout effectué.');
        }
    }
    // Never mix the demonstration with a visitor's own pages.
    const previous = index;
    const first = replacing ? pages.indexOf(replacing) : identity && slots[0]==='Recto' ? 0 : existing.length;
    const replaced = pages.splice(first, (replacing || pages[0]?.example) ? 1 : 0, ...batch);
    try {
        await selectPage(first);
        invalidate();
    } catch (e) {
        pages.splice(first, batch.length, ...replaced);
        index = previous;
        throw e;
    }
}
const recovery = $('scan-recovery');
const phone = nativeCamera($('scan-camera'), {
    snapshot: () => ({ face:identity ? missing()[0] : null, previous:!!pages.length && !pages[0].example }),
    // Keep the intended side for every way of recovering a lost handoff.
    restore: face => chooseLayout(!!face,face || 'Recto'),
    available: () => !busy && !drag && !source.open && !$('scan-guide').open,
    accept: (file,replacing) => add([file],false,replacing),
    waiting: active => {
        recovery.hidden = true;
        $('scan-retake').onclick = $('scan-pick').onclick = null;
        progress(active ? preparation : '');
    },
    recover: (face,replacing,lostPrevious) => {
        $('scan-wait-title').textContent = face ? 'En attente du '+face.toLowerCase() : 'En attente de la photo';
        $('scan-wait-message').textContent = 'La photo sera ajoutée dès réception.' +
            (lostPrevious ? ' Le scanner a redémarré. Ajoutez de nouveau les photos précédentes.' : '');
        $('scan-retake').hidden = !canShootHere;
        $('scan-retake').onclick = () => {
            if (busy) return;
            useScanner = true;
            takePhoto(replacing);
        };
        $('scan-pick').onclick = () => {
            if (busy) return;
            phone.cancel();
            if (replacing) replaceFromGallery(replacing);
            else openGallery();
        };
        recovery.hidden = false;
        recovery.scrollIntoView({block:'nearest'});
    },
    notice, run,
});
$('scan-dismiss').onclick = () => phone.cancel();
function openGallery() {
    if (!busy) {
        phone.cancel();
        $('document-file').multiple = !identity || !pages.length;
        $('document-file').click();
    }
}
const openCamera = manualCamera($('scan-guide'));
function takePhoto(replacing = null, series = false) {
    if (busy || (identity && !replacing && pages.length >= 2)) return;
    if (pages.length >= 10) return notice('Limite de 10 pages atteinte. Téléchargez votre PDF ou retirez une page.');
    phone.cancel();
    notice();
    // Keep external file pickers in the original click handler.
    if (usePhone && !series && !useScanner && !captureInPage) return phone.open(replacing);
    const existing = pages.filter(p=>!p.example && p!==replacing);
    openCamera({
        series,
        mobile: usePhone,
        preferStill: usePhone && !series,
        face: replacing?.face || (identity ? missing()[0] : null),
        slots: identity ? 1 : 10 - existing.length,
        bytes: 80*1024*1024 - existing.reduce((n,p) => n+p.file.size,0),
        native: () => { useScanner = false; phone.open(replacing); },
        gallery: () => replacing ? replaceFromGallery(replacing) : openGallery(),
        accept: files => run(() => add(files,false,replacing)),
    });
}
all('[data-gallery]').forEach(button => button.onclick = openGallery);
all('[data-capture]').forEach(button => button.onclick = () => takePhoto());
$('scan-batch').onclick = () => {
    if (!identity) takePhoto(null,true);
};
$('document-file').onchange = ({target}) => {
    const files = Array.from(target.files);
    target.value = '';
    run(() => add(files));
};
$('scan-demo').onclick = () => run(async () => {
    phone.cancel();
    await add([await example()], true);
});
document.addEventListener('paste', event => {
    if (!busy && event.clipboardData?.files.length && !document.querySelector('dialog[open]')) {
        event.preventDefault();
        phone.cancel();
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
    if (busy || document.querySelector('dialog[open]')) return;
    phone.cancel();
    run(() => add(Array.from(event.dataTransfer.files)));
});

function adjust(corners, framing) {
    if (!usable(corners)) return;
    const review=needsReview(current());
    Object.assign(current(), { corners, framing, kind:undefined, preview:null });
    if (review!==needsReview(current())) updateStrip();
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
$('scan-auto').onclick = () => run(async () => {
    const p=current();
    // Undoing a deliberate full-photo view restores the original result.
    // A second click while in auto mode always performs a fresh measurement.
    if (p.framing==='full' && p.found) return adjust(p.found.corners,'auto');
    progress('Nouvelle recherche des bords…');
    $('scan-help').textContent = 'Nouvelle recherche des bords…';
    const retry=await pageFrom(p.file,null,identity,true);
    if (!retry.found || (retry.partial && p.found && !p.partial)) {
        $('scan-help').textContent = 'Aucun contour plus fiable après la nouvelle recherche. Cadrage conservé.';
        return;
    }
    // Preserve the user's rotation relative to automatic orientation, face,
    // layout and filter. Never replace a manual crop with an empty result.
    const rotation=(p.turns-p.autoTurns+4)%4;
    let found=retry.found;
    for (let i=0;i<rotation;i++) found=rotateFrame(found);
    const {autoTurns,partial,profile,lines,rules,flatten}=retry;
    Object.assign(p,{found,autoTurns,turns:(autoTurns+rotation)%4,partial,profile,lines,rules,flatten});
    adjust(found.corners,'auto');
    await preview('crop');
    updateStrip();
});
$('scan-full').onclick = () => run(() => adjust(fullPage(), 'full'));
$('scan-border').onchange = () => {
    current().includeBorder = $('scan-border').checked;
    current().kind = undefined;
    current().preview = null;
    invalidate();
    cropOverlay();
};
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
    const next = pages.findIndex((p,i) => i > index && needsReview(p));
    const target = next < 0 ? pages.findIndex(needsReview) : next;
    if (target>=0) return selectPage(target, 'editor');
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
    p.kind = undefined;
    p.preview = null;
    invalidate();
    await preview(view === 'source' ? 'result' : view);
    updateStrip();
});
function reorder(from, dest) {
    if (identity || !pages[from] || !pages[dest] || from===dest) return;
    const selected = current();
    const [page] = pages.splice(from, 1);
    pages.splice(dest, 0, page);
    index = pages.indexOf(selected);
    invalidate();
    updateStrip();
}
sortable(strip, () => !busy && !drag && !identity && pages.length>1, (from,to) => run(() => reorder(from,to)));
$('scan-prev').onclick = () => run(() => reorder(index, index-1));
$('scan-next').onclick = () => run(() => reorder(index, index+1));
$('scan-swap').onclick = () => run(async () => {
    if (!identity || pages.length!==2) return;
    phone.cancel();
    pages.reverse();
    pages.forEach((p,i)=>p.face=faces[i]);
    index = 1-index;
    await prepareTiles();
    invalidate();
    updateStrip();
});

// Keep both sets of edits when switching layouts. File and thumbnail
// references are cheap. No second full-size image is kept in memory.
$('scan-switch').onclick = () => run(async () => {
    if (pages.length>2 || pages[0].example) return;
    phone.cancel();
    const previous = pages.slice();
    const next = [];
    for (const [i,p] of pages.entries()) {
        progress(preparation);
        const {alternate, ...rest} = p;
        const page = alternate || await pageFrom(p.file,null,!identity);
        next.push({ ...page, alternate:rest, face:identity ? null : faces[i] });
    }
    chooseLayout(!identity);
    pages.splice(0,pages.length,...next);
    try {
        await selectPage(index);
        invalidate();
    } catch (e) {
        chooseLayout(!identity);
        pages.splice(0,pages.length,...previous);
        throw e;
    }
});
$('scan-read').onclick = () => run(async () => {
    const button=$('scan-read'), status=$('scan-kind');
    button.disabled=true;
    status.textContent='Préparation de la lecture sur cet appareil…';
    try {
        current().kind = await identify(current(),(n,second)=>{
            status.textContent=(second ? 'Vérification de la page entière' : 'Lecture du texte')+' · '+Math.round(100*n)+' %';
        });
        info();
    } catch (error) {
        status.textContent=error instanceof ConversionError ? error.message : 'Lecture interrompue. Réessayez.';
    } finally { button.disabled=false; }
});
$('scan-size').onchange = () => run(async () => {
    invalidate();
    await prepareTiles();
});
function reset() {
    phone.cancel();
    useScanner = false;
    invalidate();
    $('scan-sheet-canvas').width = 0;
    $('scan-replacement').onchange = null;
    $('scan-editor').hidden = true;
    $('scan-studio').classList.remove('editing');
    pages.length = 0;
    index = 0;
    canvas.width = 0;
    $('scan-strip').replaceChildren();
    $('scan-hd').checked = $('scan-ocr').checked = false;
    $('scan-ocr-help').hidden = true;
    $('scan-name').value = '';
    $('scan-size').selectedIndex = 0;
    chooseLayout(false);
    $('scan-studio').hidden = true;
    $('scan-start').hidden = false;
    $('scanner').scrollIntoView({ block:'start' });
}
async function removePage(i) {
    if (!window.confirm(identity ? 'Retirer le '+current().face.toLowerCase()+' ?' : 'Retirer la page ' + (i + 1) + ' du document ?')) return;
    phone.cancel();
    if (pages.length === 1) return reset();
    pages.splice(i, 1);
    invalidate();
    await selectPage(i < index ? index - 1 : Math.min(index, pages.length - 1));
}
$('scan-remove').onclick = () => run(() => removePage(index));
$('scan-reset').onclick = () => run(() => {
    if (current().example || window.confirm('Effacer les pages de ce document et recommencer ?')) reset();
});
$('scan-hd').onchange = $('scan-name').oninput = invalidate;
$('scan-ocr').onchange = () => {
    $('scan-ocr-help').hidden = !$('scan-ocr').checked;
    invalidate();
};

async function save(pdf) {
    const items = pdf || identity ? pages : [current()];
    const hd = $('scan-hd').checked;
    $('scan-hd').disabled = $('scan-ocr').disabled = $('scan-size').disabled = true;
    try {
        const { blob, unreadable } = await exportPages(items, pdf, hd, (n,ratio) => {
            const page = identity ? items[n-1].face : 'Page '+n+' sur '+items.length;
            progress(ratio == null ? page+' · Préparation…' :
                'Lecture du texte · ' + page + ' · ' + Math.round(100*ratio) + ' %');
        }, $('scan-ocr').checked, identity ? Number($('scan-size').value) : 0);
        if (pdf && $('scan-ocr').checked) info();
        invalidate();
        const base = $('scan-name').value.trim().replace(/\.(pdf|jpe?g)$/i, '').replace(/[\\/:*?"<>|]/g, '-').replace(/[. ]+$/, '');
        const name = pdf || identity ? (base || $('scan-name').placeholder) + (pdf ? '.pdf' : '.jpg') :
            'page-' + (index + 1) + '.jpg';
        output = new File([blob],name,{ type:blob.type });
        const link = $('scan-file');
        link.href = URL.createObjectURL(output);
        link.download = output.name;
        $('scan-saved').textContent = (pdf ? 'PDF prêt' : 'JPG prêt') + ' · ' + Math.ceil(output.size / 1024).toLocaleString('fr-FR') + ' Ko';
        if (identity && unreadable.length) $('scan-saved').textContent += ' · Texte non reconnu · '+unreadable.map(i=>pages[i-1].face).join(', ');
        else if (unreadable.length) $('scan-saved').textContent += ' · Texte non reconnu sur ' +
            (unreadable.length === 1 ? 'la page ' : 'les pages ') + unreadable.join(', ') + '.';
        $('scan-share').hidden = !navigator.canShare?.({ files:[output] });
        $('scan-continue').hidden = !pdf || !window.BroadcastChannel || !crypto.randomUUID || output.size > 20 * 1024 * 1024;
        $('result').hidden = false;
        link.click();
        $('result').scrollIntoView({ block:'nearest' });
    } finally { $('scan-hd').disabled = $('scan-ocr').disabled = $('scan-size').disabled = false; }
}
$('file-save').onclick = () => run(() => save(true));
$('scan-sheet-jpg').onclick = $('scan-jpg').onclick = () => run(() => save(false));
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
