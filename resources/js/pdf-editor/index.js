import {allowDownload, exampleFile} from '../tool-download.js';
import {attachWorkspace} from './photo-workspace.js';
import {guidedLayout,scanFields,separateFields,touchesCheckbox} from './form-fields.js';
import {editorDrafts,restoreEdits} from './drafts.js';
import {pdfWorkspace} from './workspace.js';
import {Reader, ConversionError, inspect} from '../pdf-word/reader.js';
import {paint, editedPhoto, editedPdf, extensionInk} from './output.js';
import {attachPhotoGestures} from './photo-gestures.js';
import {attachStudio} from './photo-studio.js';
import {attachStart} from './photo-start.js';
import {attachProjects} from './photo-projects.js';
import {photoCaption,captionStyle,captionAt} from './photo-caption.js';
import {readLetters} from './photo-letters.js';
import {attachPhotoFonts} from './photo-fonts.js';
import {encodeImage} from '../image-export.js';
import {cssFont, fieldStyle, fits, inkBounds, matchStyle, prepare, readingText} from './typography.js';
import {localProfile} from './texture.js';
import {calibratePrint} from './calibration.js';
import {sample, crop, handwritingCrop, invertedCrop, readStrip, printedReadings, pixels} from './scan.js';
import {attachSurface, position} from './surface.js';
import {attachInline} from './inline.js';
import {analyzePage, rulesIn} from './regions.js';
import {overlaps, reviewArea} from './lines.js';
import {labels, showRegions} from './markers.js';
import {picture, attachPen} from './artwork.js';
import {HandwritingReader} from './handwriting.js';

const $ = id => document.getElementById(id);
const photoFormat = $('photo-format');
const browseLabel = $('browse-label').textContent;
const measure = document.createElement('canvas').getContext('2d');
const handwriting = new HandwritingReader();
const history = [], redo = [];
const paintCache = new Map();
let reader, file, count, page, index, zoom, busy = false, selection;
let edits = [], saved = edits, queue = Promise.resolve();
let corrections = edits;
const mobile = () => matchMedia('(max-width:820px)').matches;
const dirty = () => saved !== edits || selection?.touched || studio?.pending;
const inline = attachInline($('text'), typeText, () => $('apply').click());
const releaseFonts = photoFormat && attachPhotoFonts({current:()=>selection,choose:changeStyle});

function message(text = '', error = false) {
    $('feedback').textContent = text;
    $('feedback').classList.toggle('error', error);
    $('feedback').hidden = !text;
    if (error) $('feedback').scrollIntoView({block:'nearest'});
}

// Switch on activation, never on pointerdown. A touch scroll or a cancelled
// gesture must not commit an edit. Incomplete text stays editable as a draft.
function leaveSelection() {
    if (busy || selection?.loading) return false;
    if (!selection) return true;
    if (selection.touched && !$('apply').disabled) saveSelection(false);
    else if (selection.touched && selection.draft) saveSelection(false, selection.draft);
    else finish(false);
    return true;
}

function controls() {
    const locked = busy || !!selection?.loading;
    const readOnly = locked || pdfDesk?.reviewing;
    pdfDesk?.sync(locked);
    if (pdfDesk) {
        for (const id of ['pf-sync','pf-pause','pf-storage-options']) $(id).disabled=locked;
    }
    if (photoFormat) photoFormat.disabled = locked;
    $('undo').disabled = readOnly || (!studio?.ready && (studio?.pending || !history.length));
    $('redo').disabled = readOnly || studio?.pending || !redo.length || !!selection?.touched;
    $('previous').disabled = locked || !index;
    $('next').disabled = locked || index + 1 >= count;
    $('download').disabled = locked || (!studio?.created && !studio?.ready && !edits.length && (!selection || $('apply').disabled));
    $('close').disabled = busy;
    $('browse').disabled = $('sample').disabled = busy;
    document.querySelectorAll('[data-mode]').forEach(button => button.disabled = readOnly);
    if (studio) {
        $('photo-copy').disabled = $('photo-open').disabled = $('save-project').disabled = $('publish-project').disabled = locked;
        document.querySelectorAll('[data-studio-mode]').forEach(button => button.disabled = locked);
        for (const id of ['photo-tools','photo-crop','photo-draw-settings','photo-format-settings','retouch-tools',
            'retouch-settings','layer-tools','layer-settings','annotation-settings','annotation-actions','annotation-tools']) $(id).inert = locked;
    }
}

function magnify(value) {
    const scroller = $('scroll');
    const old = zoom || 1;
    const maximum=photoFormat?8:4;
    zoom = Math.min(maximum, Math.max(1, value));
    $('fit').textContent = Math.round(zoom * 100) + ' %';
    $('minus').disabled = zoom === 1;
    $('plus').disabled = zoom === maximum;
    if (pdfDesk) {
        pdfDesk.zoom(zoom);
        if (!busy) pdfDrafts.moved();
        return;
    }
    $('sheet').style.width = (zoom * 100) + '%';
    $('sheet').style.setProperty('--photo-zoom',zoom);
    for (const [dimension, offset] of [['clientWidth','scrollLeft'], ['clientHeight','scrollTop']]) {
        const half = scroller[dimension] / 2;
        scroller[offset] = (scroller[offset] + half) * zoom / old - half;
    }
}

function focusArea(edit) {
    const scroller = $('scroll');
    const doc = $('sheet');
    const top = (edit.y + edit.h / 2) / page.viewport.height * doc.offsetHeight - scroller.clientHeight / 2;
    scroller.scrollTop = (pdfDesk?.pageOffset() || 0) + Math.max(0,top);
    scroller.scrollLeft = (edit.x + edit.w / 2) / page.viewport.width * doc.offsetWidth - scroller.clientWidth / 2;
}

function showPage(next, deferText=false) {
    page = next;
    $('page-image').replaceChildren(page.canvas);
    // Text analysis is expensive on phone pictures. Wait until text tools
    // are visible before running it again after a crop or rotation.
    if (studio?.active || deferText) return;
    if (!page.regions) {
        Object.assign(page, analyzePage(page));
        if (pdfDesk) {
            page.fields=scanFields(page);
            page.regions=page.regions.flatMap(box=>separateFields(box,page.fields));
        }
    }
    showRegions(page, area => {
        if (!leaveSelection()) return;
        select(area, true, null, area.kind);
        focusArea(area);
    });
}

async function displayPhoto(deferText) {
    const next = await reader.editPhoto($('photo-hd').checked);
    if (page) page.canvas.width = page.canvas.height = 0;
    index = 0;
    showPage(next,deferText);
    studio.open(page);
    magnify(1);
    $('scroll').scrollTop = 0;
    render();
}

function describeFailure(e) {
    if (e instanceof ConversionError) return e.message;
    if (e.name === 'PasswordException' || /encrypt/i.test(e.message)) return 'Ce PDF est protégé. Ouvrez une copie non chiffrée.';
    return 'Ce document ne peut pas être ouvert. Vérifiez le fichier et réessayez.';
}

async function examplePhoto() {
    const canvas = document.createElement('canvas');
    canvas.width = 1200;
    canvas.height = 800;
    const ctx = canvas.getContext('2d');
    const sky = ctx.createLinearGradient(0, 0, 0, 800);
    sky.addColorStop(0, '#d7eaff');
    sky.addColorStop(.64, '#ffebc5');
    sky.addColorStop(1, '#ffc296');
    ctx.fillStyle = sky;
    ctx.fillRect(0, 0, 1200, 800);
    ctx.fillStyle = '#ffae55';
    ctx.beginPath();
    ctx.arc(895, 427, 85, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = '#068092';
    ctx.fillRect(0, 500, 1200, 300);
    ctx.fillStyle = '#185863';
    ctx.fill(new Path2D('M0 400L180 325 360 460 430 422 610 550 0 550Z'));
    ctx.font = 'bold 76px Arial';
    ctx.fillStyle = '#163057';
    ctx.fillText('Souvenirs de voyage', 90, 195);
    ctx.font = '48px Arial';
    ctx.fillStyle = '#fff';
    ctx.fillText('Un soir au bord du lagon', 90, 690);
    return new File([await encodeImage(canvas, 'jpg')], 'Exemple voyage.jpg', {type:'image/jpeg'});
}

async function openFile(input, startPage=0, deferText=false, draft=null) {
    if (busy || !input || (file && studio)) return;
    if (file && !pdfDrafts?.active() && dirty() && !window.confirm('Remplacer ce PDF sans conserver les dernières modifications ?')) return;
    busy = true;
    $('notice').hidden = true;
    $('browse-label').textContent = 'Ouverture…';
    controls();
    const candidate = new Reader();
    try {
        if (input === 'example' && photoFormat) input = await examplePhoto();
        if (input === 'example') {
            const response = await fetch($('sample').dataset.url);
            if (!response.ok) throw new ConversionError('L’exemple est indisponible. Réessayez ou choisissez votre PDF.');
            input = exampleFile(new File([await response.blob()], 'Exemple de scan.pdf', {type:'application/pdf'}));
        }
        const format = await inspect(input);
        if (photoFormat && format === 'pdf') throw new ConversionError('Pour un PDF, choisissez « Modifier un PDF scanné ».');
        if (!photoFormat && format !== 'pdf') throw new ConversionError('Pour une image JPG ou PNG, choisissez « Modifier une photo ».');
        if (photoFormat) photoFormat.value = format;
        const total = await candidate.open(input);
        const first = Number.isInteger(startPage) && startPage>=0 && startPage<total ? startPage : 0;
        // Validate a replacement before releasing the user's current document.
        const views = pdfDesk && await Promise.all(Array.from({length:total},(_,i)=>candidate.pageView(i)));
        const initial = pdfDesk && await candidate.editPage(first);
        const restored=draft && restoreEdits(draft.state,views);
        if (file && pdfDrafts?.active() && !await pdfDrafts.flush()) {
            candidate.close();
            return message('Le brouillon n’est pas enregistré. Vérifiez la sauvegarde avant de changer de PDF.',true);
        }
        if (file) disposeFile();
        reader = candidate;
        count = total;
        if (studio) await displayPhoto(deferText);
        file = input;
        $('filename').textContent = file.name;
        $('intro-editor').hidden = true;
        $('editor').hidden = false;
        if (pdfDesk) {
            if (restored) edits=corrections=restored;
            pdfDesk.open(reader, views, initial.canvas, first, draft?.row);
            magnify(draft?.row.zoom || 1);
            pdfDrafts.start(edits,draft);
        }
        $('filename').focus({preventScroll:true});
        if (pdfDesk) $('editor').scrollIntoView({block:'start'});
        else window.scrollTo(0, 0);
        return true;
    } catch (e) {
        if (file && candidate===reader) disposeFile();
        else candidate.close();
        if (file) return message(describeFailure(e),true);
        $('notice').textContent = describeFailure(e);
        $('notice').hidden = false;
    } finally {
        busy = false;
        $('browse-label').textContent = browseLabel;
        controls();
    }
}

function pauseFile() {
    disposeFile();
    $('browse').focus({preventScroll:true});
    $('intro-editor').scrollIntoView({block:'start'});
}

async function closeFile() {
    if (busy) return;
    if (pdfDrafts?.active()) {
        busy=true;
        controls();
        const ready=await pdfDrafts.flush();
        busy=false;
        controls();
        if (!ready) return message('Votre travail reste ouvert. Vérifiez la sauvegarde avant de fermer.',true);
    } else if (dirty() && !window.confirm('Fermer sans conserver les dernières modifications ?')) return;
    pauseFile();
}

function disposeFile() {
    pdfDrafts?.stop();
    workspace?.exit();
    projects?.close();
    pdfDesk?.reset();
    reader.close();
    handwriting.close();
    queue = Promise.resolve();
    resetSurface();
    clearSelection();
    if (studio) { resetGestures(); studio.close(); }
    else if (page) page.canvas.width = page.canvas.height = 0;
    page = reader = file = null;
    $('page-image').replaceChildren();
    $('patches').replaceChildren();
    paintCache.clear();
    $('regions').replaceChildren();
    releaseFonts?.();
    $('breakdown').replaceChildren();
    $('history').replaceChildren();
    history.length = redo.length = 0;
    edits = saved = corrections = [];
    $('filename').textContent = '';
    $('editor').hidden = true;
    $('intro-editor').hidden = false;
    message();
}

async function navigate(i, edit = null) {
    if (i < 0 || i >= count || !leaveSelection()) return;
    message();
    busy = true;
    controls();
    try {
        if (pdfDesk && (i !== index || !edit) && !await pdfDesk.go(i)) return;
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
    corrections = edits;
    if (studio) {
        const next = studio.sync(edits);
        corrections = next.corrections;
        if (next.page !== page) showPage(next.page);
    }
    $('patches').replaceChildren();
    for (const edit of paintCache.keys()) {
        if (edit.page !== index || !corrections.includes(edit)) paintCache.delete(edit);
    }
    $('history').replaceChildren();
    const review = corrections.filter(e=>e.uncertain && !e.unfinished);
    $('review-summary').hidden = !review.length;
    $('review-summary').textContent = review.length ? 'Avant de télécharger, vérifiez la police et la taille des corrections signalées.' : '';
    $('guide').hidden = corrections.length > 0;
    corrections.forEach((edit, i) => {
        const item = document.createElement('button');
        const label = document.createElement('small');
        label.textContent = 'Page ' + (edit.page + 1) + ' · ' + (edit.unfinished ? 'Brouillon à compléter' : labels[edit.kind]);
        item.append(label, edit.text || (edit.unfinished ? 'Texte vide' : edit.graphic ? 'Élément modifié' : 'Zone effacée'));
        if (edit.uncertain && !edit.unfinished) {
            const note = document.createElement('small');
            note.className = 'review-note';
            note.textContent = 'Police à vérifier';
            item.append(note);
        }
        item.onclick = () => navigate(edit.page, edit);
        $('history').append(item);
        if (edit.page !== index || selection?.previous === edit) return;
        if (edit.source && !edit.unfinished) {
            const mask = document.createElement('canvas');
            paint(mask, edit.source);
            position(mask, edit.source, page.viewport);
            $('patches').append(mask);
        }
        const patch = document.createElement('button');
        patch.setAttribute('aria-label', 'Modifier la correction ' + (i + 1));
        if (edit.unfinished) {
            patch.className = 'unfinished';
            patch.title = 'Reprendre ce brouillon';
        } else {
            let canvas = paintCache.get(edit);
            if (!canvas) {
                canvas = document.createElement('canvas');
                paint(canvas, edit);
                paintCache.set(edit,canvas);
            }
            patch.append(canvas);
        }
        position(patch, edit.layout?.frame || edit, page.viewport);
        patch.onclick = () => navigate(index, edit);
        $('patches').append(patch);
    });
    pdfDesk?.update(corrections);
    pdfDrafts?.track(edits,selection);
    controls();
}

function saveSelection(focus = true, edit = selection.edit) {
    const {previous} = selection;
    record(previous ? edits.map(item => item === previous ? edit : item) : [...edits, edit], focus);
}

function record(next, focus = true) {
    history.push(edits);
    if (history.length > 100) history.shift();
    edits = next;
    redo.length = 0;
    if (selection) finish(focus);
    else {
        message();
        render();
    }
}

function undoOrRedo(from, to) {
    // Keep an uncommitted preview on the redo stack without rasterising it.
    // The full-resolution effect is checked only if the user redoes it.
    if (from===history && studio?.ready) {
        redo.length=0;
        redo.push([...edits, studio.takePreview()]);
        controls();
        return;
    }
    if (!leaveSelection() || !from.length) return;
    if (studio && from===redo && from.at(-1).at(-1)?.effect) {
        try { studio.sync(from.at(-1)); }
        catch (error) {
            message(error.message || 'Impossible de rétablir cette retouche.',true);
            return;
        }
    }
    const before = edits;
    to.push(before);
    edits = from.pop();
    const pos = before.findIndex((e, i) => edits[i] !== e);
    const changed = before[pos < 0 ? before.length : pos] || edits.at(-1);
    render();
    if (changed?.page != null && changed.page !== index) navigate(changed.page);
    else if (changed?.page != null && !studio?.active) focusArea(changed);
    message();
}

function clearSelection() {
    selection = null;
    inline.update(null);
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

function finish(focus = true) {
    const box = selection.box;
    clearSelection();
    message();
    render();
    if (focus) {
        focusArea(box);
        if (mobile()) $('scroll').scrollIntoView({block:'nearest'});
    }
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
    if (photoFormat) {
        $('photo-fonts').hidden=$('typography').hidden;
        $('original-letters-row').hidden=!selection.anchor?.letters || !!source || kind!=='print';
    }
    $('scan-look').hidden = $('typography').hidden;
    $('artwork').hidden = !art || erase || drawing;
    $('image-text').hidden = !cover || !!source || !!selection.graphic || kind === 'signature';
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
        ...selection.box, page:index, text, cover, kind, graphic, rules, reversed:selection.reversed, family:$('family').value,
        bold:$('bold').getAttribute('aria-pressed') === 'true', italic:$('italic').getAttribute('aria-pressed') === 'true',
        anchor:selection.anchor, prefix:selection.prefix,
        profile:art || erase ? null : selection.profile, texture:Number($('texture').value),
        size:$('size').valueAsNumber, color:$('ink').value, paper:$('paper').value,
    };
    if (selection.guide && !art && !erase) {
        edit.guide=selection.guide;
        edit.profile=null;
    }
    if (photoFormat && !art) {
        edit.widthFactor=$('font-width').valueAsNumber/100;
        edit.tracking=$('font-spacing').valueAsNumber;
        if(edit.anchor?.letters) edit.useLetters=$('original-letters').checked;
    }
    if (source && !erase) edit.source = {...source, cover:true, paper:edit.paper, rules, profile:edit.profile, texture:edit.texture};
    if (source && erase) Object.assign(edit, {x:source.x, y:source.y, w:source.w, h:source.h});
    const valid = erase || !!graphic || (text.trim().length && edit.size >= 3 && edit.size <= 144);
    const layout = valid && text ? (edit.guide ? guidedLayout(edit) : prepare(edit, measure)) : null;
    if (edit.anchor?.letters && !art && !erase) {
        const letters=layout?.letters;
        $('style-info').textContent=letters ? (letters.matched===letters.parts.length
            ? 'Contours et espacement repris sur la photo.'
            : 'Les lettres absentes de la photo utilisent la police choisie.')
            : 'Le texte utilise la police choisie.';
    }
    const frame = layout?.frame || edit;
    const others = corrections.filter(e => e.page === index && e !== selection.previous && !e.unfinished).map(e => e.layout?.frame || e);
    const conflict = cover && others.some(r => overlaps(r,edit,1) || (source && overlaps(r,source,1)));
    const checkbox=touchesCheckbox(page.fields,frame,source);
    const printedField=cover && page.fields?.some(f=>f.pattern && (overlaps(f,frame,1) || (source && overlaps(f,source,1))));
    const invalidField=edit.guide && (!layout?.complete || layout.tooLarge);
    const collision = checkbox || printedField || invalidField || conflict || (layout && !fits(page, edit, frame, others,
        (strip, sample) => extensionInk(edit,layout,strip,sample)));
    if (selection.singleLine && !source && kind==='print') edit.singleLine=true;
    const review = edit.guide ? '' : reviewArea(page.regions,frame,source,kind,edit.singleLine ? selection.box : null);
    if (selection.review !== review) $('review-check').checked = false;
    selection.review = review;
    $('review-area').hidden = !review;
    $('review-reason').textContent = review === 'pen' ? 'Le cadre touche une signature ou une mention manuscrite possible. Vérifiez le tracé avant de continuer.' :
        'Le cadre couvre plusieurs textes. Vérifiez les lignes voisines ou réduisez la sélection.';
    edit.unconfirmed = !!review && !$('review-check').checked;
    edit.uncertain = !!text && cover && kind === 'print' && selection.uncertain;
    edit.erase = erase;
    const unfinished = (!art && !erase && !valid) || (valid && (collision || edit.unconfirmed));
    selection.draft = unfinished ? {...edit, unfinished:true,
        last:selection.previous?.unfinished ? selection.previous.last : selection.previous} : null;
    $('fit-message').textContent = checkbox ? 'Cette zone touche une case à cocher. Réduisez le cadre pour conserver son contour.' :
        printedField ? 'Ce cadre recouvre une date ou une heure. Cliquez sur les pointillés pour saisir les chiffres.' :
        invalidField ? (layout?.tooLarge ? 'Réduisez la taille des chiffres pour conserver les séparateurs.' :
            edit.guide.pattern==='date' ? 'Saisissez une date valide au format JJ/MM/AAAA.' : 'Saisissez une heure au format HH:MM.') :
        conflict ? 'Cette zone recouvre une correction. Sélectionnez-la dans « Mes modifications » ou ajustez le cadre.' : collision && selection.touched
        ? 'À ' + edit.size.toLocaleString('fr-FR') + ' pt, le texte dépasserait la place libre. Raccourcissez-le ou choisissez une taille plus petite.' : '';
    $('apply').disabled = !valid || collision || edit.unconfirmed || !selection.touched || selection.loading;
    if (selection.previous?.unfinished && !selection.touched && !edit.unconfirmed && !conflict) {
        $('fit-message').textContent = 'Brouillon à compléter. Vérifiez le texte, sa taille et la place disponible.';
    }
    $('after').hidden = $('draft').hidden = !valid || collision || (!selection.touched && !selection.previous);
    controls();
    selection.frame = $('draft').hidden ? selection.box : frame;
    position($('frame'), selection.frame, page.viewport);
    inline.update(art || erase ? null : {
        edit, layout, frame:selection.frame, width:page.viewport.width,
        reading:!selection.touched && !selection.previous,
        incomplete:unfinished && (selection.touched || !!selection.previous),
    });
    const mask = $('source-mask');
    mask.hidden = !edit.source || $('draft').hidden;
    selection.edit = valid && !collision ? {...edit, layout} : null;
    pdfDrafts?.track(edits,selection);
    if ($('draft').hidden) return;
    if (edit.source) {
        position(mask, edit.source, page.viewport);
        paint(mask, edit.source);
    }
    paint($('draft'), selection.edit);
    const proof = $('proof');
    proof.width = $('draft').width;
    proof.height = $('draft').height;
    const {canvas, viewport} = page;
    const sx = canvas.width / viewport.width, sy = canvas.height / viewport.height;
    const ctx = proof.getContext('2d');
    if (edit.text && edit.profile && !edit.source) {
        // Equal crop, resolution and scale in both views. The OCR crop
        // includes a white margin and must not serve as a visual reference.
        // The OCR worker may still be reading its crop while the user types.
        // Never resize or paint over that canvas.
        const shown = $('original').firstElementChild;
        const reference = shown && selection.reading !== shown ? shown : document.createElement('canvas');
        reference.width = proof.width;
        reference.height = proof.height;
        readStrip(reference.getContext('2d'),page,frame,Math.floor(frame.x*sx),Math.floor(frame.y*sy),proof.width,proof.height);
        if (!reference.parentElement) $('original').replaceChildren(reference);
        ctx.drawImage(reference, 0, 0);
    } else {
        readStrip(ctx,page,frame,frame.x*sx,frame.y*sy,frame.w*sx,frame.h*sy,0,0,proof.width,proof.height);
    }
    if (edit.source) {
        const rx = proof.width/frame.w, ry = proof.height/frame.h;
        ctx.drawImage(mask, (source.x-frame.x)*rx, (source.y-frame.y)*ry, source.w*rx, source.h*ry);
    }
    ctx.drawImage($('draft'), 0, 0);
}

function touched(origin) {
    if (origin !== 'text') {
        selection.prefix = null;
        selection.reading = null;
    }
    selection.touched = true;
    $('recognition').textContent = '';
    $('readings').replaceChildren();
    preview();
}

function fontValues(style={}) {
    $('font-width').value=Math.round((style.widthFactor||1)*100);
    $('font-spacing').value=style.tracking||0;
    $('width-value').textContent=$('font-width').value+' %';
    $('spacing-value').textContent=$('font-spacing').value+' %';
}
function fontSuggestions(target,candidates) {
    const choices=$('font-choices');
    choices.replaceChildren();
    const seen=new Set();
    for(const {style} of candidates.sort((a,b)=>a.score-b.score)) {
        if(seen.has(style.family)) continue;
        const best=captionStyle(target.caption,style,target.readText,measure);
        if(!best?.size) continue;
        const b=document.createElement('button');
        const sample=document.createElement('span');
        sample.style.font=cssFont(style,18);
        sample.textContent=target.readText;
        const name=[...$('family').options].find(o=>o.value===style.family)?.text;
        if(!name) continue;
        b.type='button';
        b.append(sample,name);
        b.onclick=()=>{
            if(selection!==target) return;
            applyStyle({...best,useLetters:false,anchor:{...best.anchor,letters:target.anchor?.letters}},
                'Dimensions ajustées au mot d’origine.');
            target.prefix=null;
            touched();
        };
        choices.append(b);
        seen.add(style.family);
        if(seen.size===3) break;
    }
    $('font-suggestions').hidden=!choices.childElementCount;
}
function changeStyle() {
    selection.uncertain = false;
    if (selection.anchor) selection.anchor = {...selection.anchor, spread:0, capScale:1, calibration:null,letters:null};
    if (photoFormat) {
        $('original-letters-row').hidden=true;
        $('font-status').textContent='';
        if ($('family').value.startsWith('photoFont') && $('family').value!==selection.lastFamily) {
            $('bold').setAttribute('aria-pressed','false');
            $('italic').setAttribute('aria-pressed','false');
            if (selection.caption && selection.readText) {
                const style=captionStyle(selection.caption,{family:$('family').value,anchor:selection.anchor},selection.readText,measure);
                if (style?.size) {
                    selection.anchor=style.anchor;
                    $('size').value=style.size;
                }
            }
        }
        selection.lastFamily=$('family').value;
    }
    $('style-info').textContent = '';
    touched();
}

function applyStyle(style, label = '') {
    selection.anchor = style.anchor;
    $('size').value = style.size;
    $('family').value = style.family || 'sans';
    if (photoFormat) {
        fontValues(style);
        selection.lastFamily=$('family').value;
        $('original-letters-row').hidden=!style.anchor?.letters;
        $('original-letters').checked=style.useLetters!==false;
        $('font-status').textContent='';
    }
    $('bold').setAttribute('aria-pressed', String(!!style.bold));
    $('italic').setAttribute('aria-pressed', String(!!style.italic));
    $('style-info').textContent = label;
}

function original() {
    const target = selection;
    target.reading = null;
    const box = target.source || target.box;
    target.rules = target.reversed ? [] : rulesIn(box, page.rules);
    if (!isGraphic(target.kind) && (!target.profile || (!target.previous && !target.touched))) {
        target.profile = {...localProfile(page,box,target.kind,target.reversed), sampledColor:$('ink').value, sampledPaper:$('paper').value,
            sx:page.canvas.width/page.viewport.width, sy:page.canvas.height/page.viewport.height};
    }
    showFields();
    const area = crop(page, box);
    $('original').replaceChildren(area);
    $('readings').replaceChildren();
    if (!target.cover || target.touched || target.previous || target.drawing || isGraphic(target.kind)) return;
    $('text').value = '';
    const manual = target.kind === 'handwriting';
    target.prefix = null;
    const ink = inkBounds(page, box, target.rules, $('paper').value, target.reversed);
    if (!manual && ink?.italic != null) $('italic').setAttribute('aria-pressed', String(ink.italic));
    // Keep an immediate edit on the printed baseline even if it is
    // committed before OCR completes, or if OCR is offline.
    if (!manual && !target.reversed && !target.rules.length && ink?.baseline && box.h < 35) {
        const height = ink.baseline-ink.y;
        const size = Math.round(height/.75*10)/10;
        if (height >= 4 && Math.abs(size-$('size').valueAsNumber) < size*.25) {
            $('size').value = size;
            target.anchor = {left:ink.x-box.x,baseline:ink.baseline-box.y,spread:0};
        }
    }
    const field = fieldStyle(page, box, target.rules);
    if (field && (!ink || ink.h < 2)) {
        applyStyle(field, 'Taille estimée à partir du formulaire.');
        $('ink').value = field.color;
        $('recognition').textContent = 'Champ vide. Saisissez votre texte au-dessus des pointillés.';
        return;
    }
    $('recognition').textContent = manual ? 'Lecture manuscrite sur cet appareil…' : 'Lecture de la sélection… Vous pouvez déjà écrire.';
    // Keep measuring the source after early keystrokes, but never replace
    // typed text, a manual style or the contents of another selection.
    target.reading = area;
    const active = () => target === selection && target.reading === area && (!target.touched ||
        (target.typed && !manual && !field));
    queue = queue.then(async () => {
        if (!active()) return;
        let readings = [], uncertain = false;
        try {
            if (manual) {
                readings = await handwriting.read(crop(page, box, 0), handwritingCrop(page, box, target.rules), active);
            } else {
                const input = target.reversed ? invertedCrop(area,$('paper').value,box) : area;
                ({readings,uncertain} = await printedReadings(reader,input,box,active));
            }
        } catch {
            if (active() && !target.touched) $('recognition').textContent = 'Lecture indisponible. Vous pouvez saisir votre texte ou réessayer.';
            if (target.reading === area) target.reading = null;
            return;
        }
        if (!active()) return;
        target.reading = null;
        const [raw, ...others] = readings.filter(text => text && text.length <= $('text').maxLength);
        const result = raw && !manual && !field ? readingText(raw,ink) : raw;
        if (result) {
            if (!manual && !field) {
                const candidates=target.caption && result.length<=72?[]:null;
                let match = matchStyle(page, box, ink, result,candidates);
                if (target.caption) {
                    target.readText=result;
                    if(candidates) fontSuggestions(target,candidates);
                    match=captionStyle(target.caption,match,result,measure);
                    if (match && !target.rules.length && !uncertain) {
                        const letters=readLetters(pixels(page,box),target.caption,result,measure);
                        if (letters) match.anchor={...match.anchor,letters};
                    }
                }
                if (match) {
                    // For a simple extension, preserve the visible original
                    // line verbatim. Any typography or geometry change opts out.
                    if (!target.reversed && !target.rules.length) {
                        target.prefix = result;
                        if (match.confident) {
                            const calibration = calibratePrint(page, box, result, match, target.profile, $('paper').value);
                            if (calibration) match.anchor = {...match.anchor, calibration, spread:calibration.weight};
                        }
                    }
                    applyStyle(match, match.anchor.calibration
                        ? 'Police et taille estimées. Encre et contours ajustés au scan.'
                        : match.confident ? 'Police et taille estimées sur le scan.' :
                            'Police incertaine. Comparez les lettres et la taille avec l’original.');
                    target.uncertain = !match.confident;
                } else {
                    $('style-info').textContent = 'Police non identifiée. Vérifiez la taille, le gras et l’italique.';
                }
            }
            if (target.typed) {
                preview();
                return;
            }
            $('text').value = result;
            $('recognition').textContent = manual ? 'Lecture proposée. Vérifiez chaque caractère, surtout les chiffres.' :
                uncertain ? 'Lecture incertaine. Vérifiez les mots, les chiffres et la ponctuation sur l’original.' :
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
            preview();
            inline.selectReading();
        } else if (!target.typed) {
            $('recognition').textContent = 'Lecture incertaine. Saisissez votre correction ou ajustez le cadre.';
        }
    });
}

function select(box, cover, previous = null, kind = 'print') {
    pdfDesk?.showPanel();
    message();
    const caption = studio && cover && !previous && kind==='print' ? box.caption || photoCaption(page,box) : null;
    if (caption) box=caption.box;
    const {x, y, w, h, embedded, edge, slope} = box;
    const guide=previous?.guide || (box.pattern ? {pattern:box.pattern,centers:box.centers,cells:box.cells,pitch:box.pitch} : null);
    const hint=guide?.pattern==='date' ? 'JJ/MM/AAAA' : guide ? 'HH:MM' : '';
    $('text').placeholder=hint || 'Saisissez votre texte ici';
    for (const id of ['text','inline-text']) $(id).inputMode=guide ? 'numeric':'text';
    selection = {box:{x,y,w,h,embedded,edge,slope}, guide, cover, kind, previous, touched:false, drawing:!!previous?.graphic && kind === 'handwriting',
        caption, singleLine:!!caption || !!previous?.singleLine,
        stroke:previous?.graphic, graphic:previous?.graphic, source:previous?.source, profile:previous?.profile,
        prefix:previous?.prefix, uncertain:previous?.uncertain ?? true};
    $('review-check').checked = false;
    if(photoFormat) {
        $('font-suggestions').hidden=true;
        $('font-choices').replaceChildren();
    }
    const size=guide || box.dotted ? Math.max(3,Math.floor(Math.min(11,h*.95,guide ? guide.pitch*w*1.45 : 11)*2)/2) : 12;
    const values = previous || caption?.style || (cover ? sample(page, box, isGraphic(kind)) : {color:'#101820', size, paper:'#ffffff'});
    selection.reversed = !!values.reversed;
    $('kind').value = kind;
    $('text').value = previous?.text || '';
    $('erase').checked = !!previous?.erase;
    $('texture').value = previous?.texture ?? 100;
    textureLabel();
    $('keep-lines').checked = previous ? previous.rules.length > 0 : true;
    $('ink').value = values.color;
    $('paper').value = values.paper;
    applyStyle(values,guide ? 'Tapez les chiffres ('+hint+'). Les séparateurs imprimés sont conservés.' : '');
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
        $('scroll').scrollIntoView({block:'start'});
    }
    if (!$('text-entry').hidden) inline.focus();
    else if (!mobile()) $('kind').focus({preventScroll:true});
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
        const values = sample(page, selection.box, isGraphic(kind));
        $('paper').value = values.paper;
        selection.reversed = !!values.reversed;
        if (!isGraphic(kind) && !selection.typed) {
            $('ink').value = values.color;
            applyStyle(values);
        }
    }
    // Supersede any pending file decode or transcription. Preserve a manual
    // correction when switching back from the image inspector.
    selection = {...selection, kind, drawing:false, loading:false,
        prefix:null,
        touched:isGraphic(kind) ? !!selection.graphic : !!selection.typed};
    $('erase').checked = false;
    $('recognition').textContent = '';
    original();
    preview();
    inline.focus();
};

const {reset:resetSurface, tap, dragging} = attachSurface({
    captionAt:photoFormat ? captionAt : null,
    current:() => page, selected:() => selection?.frame, select, leaveSelection, busy:() => busy || !!selection?.loading || studio?.active,
    adjust(box, moving) {
        $('review-check').checked = false;
        selection.caption = null;
        if (selection.anchor?.letters) selection.anchor={...selection.anchor,letters:null};
        selection.singleLine = false;
        selection.prefix = null;
        const keepBackdrop = page.photo && selection.reversed && selection.kind === 'print' && selection.typed;
        if (selection.cover && (selection.edit?.text || keepBackdrop) && !selection.source) {
            const {x,y,w,h} = selection.box;
            // Growing a white caption after typing must not paint a solid
            // rectangle over the photograph around the original word.
            if (keepBackdrop || moving || box.x > x || box.y > y || box.x+box.w < x+w || box.y+box.h < y+h) {
                selection.source = {...selection.box};
            }
        }
        selection.box = box;
        if (selection.previous) selection.touched = true;
        original();
        preview();
    },
});

const pdfDesk = photoFormat ? null : pdfWorkspace({
    navigate, leaveSelection, tap, controls,
    locked:()=>busy || !!selection?.loading,
    canActivate:()=>!selection && !dragging(),
    display(i,next) {
        index=i;
        showPage(next);
        render();
    },
    beforeReview() {
        if (!leaveSelection()) return false;
        const draft=corrections.find(e=>e.unfinished);
        if (!draft) return true;
        navigate(draft.page,draft).then(()=>message('Complétez ou annulez ce brouillon avant de voir l’aperçu.',true));
        return false;
    },
});

const studio = photoFormat ? attachStudio({
    commit:step => {
        const next = [...edits,step];
        // A downsized preview may still have usable background when the
        // full-size repair mask does not. Validate before mutating history.
        if (step.effect) studio.sync(next);
        record(next,false);
    },
    prepareText:() => showPage(page),
    resetSurface, fit:(value=1) => magnify(value), locked:() => busy || !!selection?.loading, message, controls,
    leaveSelection:() => {
        if (!leaveSelection()) return false;
        const draft = corrections.find(e => e.unfinished || e.unconfirmed);
        if (!draft) return true;
        navigate(0,draft);
        message(draft.unconfirmed
            ? 'Vérifiez la zone signalée et cochez « J’ai vérifié cette zone » si la sélection est correcte.'
            : 'Complétez le texte ou ajustez son cadre pour appliquer cette correction.',true);
        return false;
    },
}) : null;

const resetGestures=studio && attachPhotoGestures({
    sheet:$('sheet'),scroller:$('scroll'),zoom:()=>zoom,magnify,
    locked:()=>!file || busy || !!selection?.loading,
    abort:()=>{ if(studio.active) studio.cancelGesture();else resetSurface(); },
});

const workspace=studio && attachWorkspace($('editor'));
const projects = studio ? attachProjects({
    snapshot() {
        if (!file || !leaveSelection() || !studio.readyForExport()) return;
        const draft=corrections.find(e=>e.unfinished || e.unconfirmed);
        if (draft) {
            navigate(0,draft);
            message('Terminez ou annulez la correction en cours avant d’enregistrer.',true);
            return;
        }
        return {page,corrections,ink:studio.ink,layers:studio.items,name:file.name.replace(/\.[^.]+$/,''),log:edits};
    },
    restore(canvas,layers,name) {
        // The base is already an editor-sized PNG. Keep exact pixel coordinates
        // instead of resizing it a second time through the import path.
        const {width,height}=canvas;
        const factor=Math.min(1,842/Math.max(width,height));
        canvas.setAttribute('aria-label','Photo');
        reader=new Reader();
        file={name:name+'.png'};
        count=1;
        index=0;
        photoFormat.value='png';
        showPage({canvas,viewport:{width:width*factor,height:height*factor}},true);
        studio.open(page);
        $('filename').textContent=name;
        $('intro-editor').hidden=true;
        $('editor').hidden=false;
        magnify(1);
        render();
        studio.create(layers,true);
        saved=edits;
        history.length=redo.length=0;
        controls();
        $('filename').focus({preventScroll:true});
        window.scrollTo(0,0);
        return edits;
    },
    saved(name) {
        saved=edits;
        $('filename').textContent=name;
    },
    message,
}) : null;

const pdfDrafts = pdfDesk && editorDrafts({
    thumbnail:items=>pdfDesk.thumbnail(index,page.canvas,page.viewport,items),
    documentInfo:()=>({file,count,position:{page:index,zoom,serial:0,...pdfDesk.position()}}),
    async resume(draft) {
        if (!await openFile(draft.file,draft.row.page,false,draft)) return;
        const active=Number.isInteger(draft.row.selected) && edits[draft.row.selected];
        if (active?.unfinished && active.page===index) await navigate(index,active);
    },
    pause:pauseFile,
    notify(text) {
        if (file) return message(text,true);
        $('notice').textContent=text;
        $('notice').hidden=false;
    },
});
if (pdfDrafts) {
    for (const id of ['pf-toggle-side','pf-toggle-pages']) $(id)?.addEventListener('click',pdfDrafts.moved);
}

if (studio) attachStart(async (file,layers) => {
    if (!await openFile(file,0,true)) return;
    studio.create(layers);
    // The chosen template is the initial project, not an undoable edit.
    saved = edits;
    history.length = 0;
    controls();
});

async function download() {
    if (!file || !leaveSelection() || (!edits.length && !studio?.created && !studio?.ready)) return;
    if (studio && !studio.readyForExport()) return;
    const draft = corrections.find(e => e.unfinished);
    if (draft) {
        await navigate(draft.page, draft);
        message(draft.unconfirmed ? 'Vérifiez la zone signalée et cochez la case de confirmation avant de télécharger.' :
            'Un brouillon reste à compléter. Corrigez-le ou annulez-le avant de télécharger.', true);
        return;
    }
    busy = true;
    controls();
    const format = photoFormat?.value || 'pdf';
    message('Préparation de votre copie…');
    try {
        const blob = studio
            ? await editedPhoto(page,corrections,studio.ink,format)
            : new Blob([await editedPdf(reader, count, edits,
                (number,total) => message('Création de la copie · Page ' + number + ' sur ' + total))], {type:'application/pdf'});
        if (!studio && !await allowDownload([file], count)) {
            message('Vos corrections sont conservées. Reprenez le téléchargement quand vous le souhaitez.');
            return;
        }
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = file.name.replace(/\.(pdf|jpe?g|png)$/i, '') + '-modifie.' + format;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        saved = edits;
        message('Copie ' + format.toUpperCase() + ' prête. Votre fichier d’origine est inchangé.');
    } catch (error) {
        message(/encrypt/i.test(error.message) ? 'PDF protégé. Ouvrez une copie non chiffrée.' :
            'Impossible de créer la copie. Les corrections restent disponibles sur cette page.', true);
    } finally {
        busy = false;
        controls();
    }
}

$('apply').onclick = () => {
    if (selection?.edit && !$('apply').disabled) saveSelection();
};
$('remove').onclick = () => record(edits.filter(item => item !== selection.previous));
$('cancel').onclick = () => {
    const {previous} = selection;
    if (!previous?.unfinished) finish();
    else if (previous.last) saveSelection(true,previous.last);
    else $('remove').click();
};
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
$('review-check').onchange = () => {
    if (selection.previous?.unfinished) selection.touched = true;
    preview();
};
for (const id of ['bold','italic']) $(id).onclick = () => {
    $(id).setAttribute('aria-pressed', String($(id).getAttribute('aria-pressed') !== 'true'));
    changeStyle();
};
function typeText() {
    selection.typed = true;
    touched('text');
}
$('text').oninput = typeText;
// Surface gestures already commit on pointerup. Also accept clicks on the
// empty workspace, without ending a correction while editing its controls.
if (studio) document.addEventListener('click',e=>{
    if (!selection?.touched || $('apply').disabled || e.target.closest('#sheet,#settings,button,input,textarea,select,a,label,dialog')) return;
    leaveSelection();
});
for (const id of ['size','family']) $(id).oninput = changeStyle;
if(photoFormat) {
    $('font-tracking').hidden=!('letterSpacing' in measure);
    $('original-letters').onchange=()=>{
        if($('original-letters').checked) fontValues();
        touched();
    };
    $('font-width').oninput=$('font-spacing').oninput=()=>{
        $('original-letters').checked=false;
        fontValues({widthFactor:$('font-width').valueAsNumber/100,tracking:$('font-spacing').valueAsNumber});
        touched();
    };
    $('font-reset').onclick=()=>{
        fontValues();
        $('original-letters').checked=!!selection.anchor?.letters;
        touched();
    };
}
for (const id of ['ink','paper','keep-lines']) $(id).oninput = touched;
function textureLabel() {
    const value = Number($('texture').value);
    const label = value === 0 ? 'Net' : value === 100 ? 'Auto' : value + ' %';
    $('texture-value').textContent = label;
    $('texture-auto').disabled = value === 100;
    $('texture').setAttribute('aria-valuetext', label);
}
$('texture').oninput = () => {
    textureLabel();
    if ($('text').value || selection.previous) touched();
};
$('texture-auto').onclick = () => {
    $('texture').value = 100;
    $('texture').oninput();
};
if (studio) {
    $('photo-open').onclick=()=>$('document-file').click();
    $('photo-copy').onclick=async()=>{
        if(!file || !leaveSelection() || !studio.readyForExport()) return;
        if(corrections.some(e=>e.unfinished||e.unconfirmed)) return message('Terminez la correction de texte avant la copie.',true);
        if(!navigator.clipboard?.write || !window.ClipboardItem) return message('Copie indisponible ici. Téléchargez l’image au format PNG.',true);
        busy=true;
        controls();
        try {
            const blob=editedPhoto(page,corrections,studio.ink,'png');
            await Promise.all([blob,navigator.clipboard.write([new ClipboardItem({'image/png':blob})])]);
            message('Image copiée. Vous pouvez la coller dans une autre application.');
        } catch { message('La copie a échoué. Vérifiez l’autorisation du presse-papiers ou téléchargez le PNG.',true); }
        finally { busy=false;controls(); }
    };
    window.addEventListener('paste',e=>{
        if(busy||e.defaultPrevented||document.querySelector('dialog[open]')||
            e.target.closest?.('input,textarea,select,[contenteditable=true]')) return;
        const image=[...e.clipboardData.files].find(item=>['image/png','image/jpeg'].includes(item.type));
        if(!image) return;
        e.preventDefault();
        if(file) studio.paste(image);
        else openFile(image);
    });
}
$('browse').onclick = () => $('document-file').click();
$('sample').onclick = () => openFile('example');
$('document-file').onchange = e => {
    const next=e.target.files[0];
    e.target.value = '';
    if(studio && next && file) closeFile();
    openFile(next);
};
$('drop').ondragover = e => { e.preventDefault(); $('drop').classList.add('hover'); };
$('drop').ondragleave = () => $('drop').classList.remove('hover');
$('drop').ondrop = e => {
    e.preventDefault();
    $('drop').classList.remove('hover');
    openFile(e.dataTransfer.files[0]);
};
window.addEventListener('beforeunload', e => {
    if (dirty() && !pdfDrafts?.saved()) { e.preventDefault(); e.returnValue = true; }
});
window.addEventListener('keydown', e => {
    if (!file || busy || e.isComposing || $('pf-storage-dialog')?.open || $('pf-login-dialog')?.open || $('project-dialog')?.open || $('pf-overview-dialog')?.open) return;
    if (pdfDesk?.reviewing && e.key==='Escape') return $('pf-review').click();
    if (studio?.key(e)) return;
    if (e.key === 'Escape' && selection) $('cancel').click();
    else if (e.key === 'Escape' && studio?.active) studio.escape();
    else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && selection) $('apply').click();
    else if ((e.ctrlKey || e.metaKey) && ['z','y'].includes(e.key.toLowerCase()) && !selection &&
        !e.target.matches('input[type=number],textarea')) {
        e.preventDefault();
        $(e.shiftKey || e.key.toLowerCase() === 'y' ? 'redo' : 'undo').click();
    }
});
controls();

// Receive one local copy only when the form filler has explicitly opened this tab.
if (!photoFormat && /^#form-copy-[a-f0-9-]{36}$/.test(location.hash) && window.BroadcastChannel) {
    const channel=new BroadcastChannel(location.hash.slice(1));
    window.history.replaceState(null,'',location.pathname+location.search);
    const timeout=setTimeout(()=>{
        channel.close();
        if (!file && !busy) {
            $('notice').textContent='Copie indisponible. Relancez l’ouverture depuis le formulaire ou choisissez votre PDF.';
            $('notice').hidden=false;
        }
    },15000);
    channel.onmessage=({data})=>{
        if (!(data?.file instanceof File) || data.file.type!=='application/pdf') return;
        clearTimeout(timeout);
        channel.close();
        openFile(data.file,data.page);
    };
    channel.postMessage('ready');
}
