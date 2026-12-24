import {between, bounded, lineAt} from './scan.js';
import {regionAt} from './regions.js';
import {topAt} from './lines.js';
import {fieldAt,separateFields} from './form-fields.js';

export function position(el, box, viewport) {
    Object.assign(el.style, {
        left: (box.x / viewport.width * 100) + '%', top: (box.y / viewport.height * 100) + '%',
        width: (box.w / viewport.width * 100) + '%', height: (box.h / viewport.height * 100) + '%',
        transformOrigin:'0 0', transform:box.slope ? 'matrix(1,'+box.slope+',0,1,0,0)' : '',
    });
}

const instructions = {
    line: 'Cliquez sur un texte pour écrire sur la page, ou sélectionnez une image ou une signature.',
    region: 'Tracez un cadre autour du texte à remplacer, en évitant les traits et les images.',
    handwriting: 'Touchez un mot manuscrit ou encadrez une seule ligne à lire.',
    graphic: 'Touchez un logo, une photo ou une signature, ou tracez un cadre autour de l’image.',
    add: 'Touchez un espace vide pour ajouter du texte sur fond transparent.',
};

export function attachSurface({current, selected, select, adjust, busy, leaveSelection, captionAt}) {
    const sheet = document.getElementById('sheet');
    const frame = document.getElementById('frame');
    const marquee = document.createElement('div');
    marquee.id = 'marquee';
    marquee.hidden = true;
    sheet.append(marquee);
    const info = document.getElementById('instruction');
    const buttons = [...document.querySelectorAll('[data-mode]')];
    let mode = 'line', gesture = null;

    function choose(next) {
        mode = next;
        info.textContent = instructions[next];
        corner = null;
        sheet.classList.toggle('draw', ['region','handwriting','graphic'].includes(next));
        buttons.forEach(el => el.setAttribute('aria-pressed', String(el.dataset.mode === next)));
    }
    buttons.forEach(el => el.addEventListener('click', () => {
        if (leaveSelection()) choose(el.dataset.mode);
    }));
    document.getElementById('image-text').onclick = () => {
        if (!leaveSelection()) return;
        choose('region');
        info.textContent = 'Encadrez une ligne de texte dans l’image en faisant glisser le doigt ou la souris.';
        document.getElementById('scroll').scrollIntoView({block:'nearest'});
    };
    let target, corner;
    choose(mode);
    function point(e) {
        const {width, height} = current().viewport;
        const rect = sheet.getBoundingClientRect();
        return {
            x: Math.max(0, Math.min(width, width * (e.clientX - rect.left) / rect.width)),
            y: Math.max(0, Math.min(height, height * (e.clientY - rect.top) / rect.height)),
        };
    }

    // On a fast marquee the inspector can move the page before touchend.
    // Claim only drawing gestures at the start, or Chrome may swallow the
    // next tap on the inspector as an attempt to stop inertial scrolling.
    sheet.addEventListener('touchstart',e=>{
        if (!e.cancelable || e.target.closest('button,textarea') || busy()) return;
        if (sheet.classList.contains('draw') || frame.contains(e.target)) e.preventDefault();
    },{passive:false});
    document.getElementById('drawing').addEventListener('touchstart',e=>{
        if (e.cancelable) e.preventDefault();
    },{passive:false});
    // On touch, pointerup reveals the inspector and moves it under the finger.
    // Prevent the synthetic click from toggling a newly exposed control.
    sheet.addEventListener('touchend', e => {
        if (e.cancelable && !e.target.closest('button,textarea')) e.preventDefault();
    }, {passive:false});

    sheet.addEventListener('pointerdown', e => {
        if (!e.isPrimary || e.button !== 0 || !current() || e.target.closest('button,textarea')) return;
        const editing = frame.contains(e.target) && selected();
        if (busy()) return;
        const handle = e.target.dataset.handle;
        gesture = {start: point(e), initial: editing && {...editing}, handle, id: e.pointerId, x:e.clientX, y:e.clientY,
            draggable: editing || e.pointerType !== 'touch' || sheet.classList.contains('draw')};
        sheet.setPointerCapture(e.pointerId);
    });

    sheet.addEventListener('pointermove', e => {
        if (gesture?.id !== e.pointerId || !gesture.draggable) return;
        if (!gesture.box && Math.hypot(e.clientX-gesture.x,e.clientY-gesture.y) < 3) return;
        const {start, initial: box, handle} = gesture;
        const p = point(e), dx = p.x - start.x, dy = p.y - start.y;
        const {viewport} = current();
        if (!box) {
            if (Math.abs(dx) < 3 || Math.abs(dy) < 2) return;
            gesture.box = bounded(between(start, p), viewport);
            position(marquee, gesture.box, viewport);
            marquee.hidden = false;
        } else {
            const change = handle ? between({x:p.x,y:p.y-(box.slope || 0)*(p.x-box.x)}, {
                x: box.x + (handle.includes('w') ? box.w : 0),
                y: box.y + (handle.includes('n') ? box.h : 0),
            }) : {...box, x: box.x + dx, y: box.y + dy};
            if (handle && box.slope) {
                change.y += box.slope*(change.x-box.x);
                change.slope = box.slope;
            }
            gesture.box = bounded(change, viewport);
            position(frame, gesture.box, viewport);
        }
    });
    function abort() {
        if (!gesture) return;
        if (gesture.initial) position(frame, gesture.initial, current().viewport);
        marquee.hidden = true;
        gesture = null;
    }
    sheet.addEventListener('pointercancel', abort);
    sheet.addEventListener('lostpointercapture', abort);
    function activate(start, box) {
        const {viewport} = current();
        const fields=current().fields;
        if (fields && !box && (mode==='line' || mode==='add')) {
            const field=fieldAt(fields,start);
            if (field) {
                if (!leaveSelection()) return;
                choose('line');
                if (field.type==='tick') {
                    info.textContent='Case protégée. Cliquez sur le texte à côté pour le corriger. Pour cocher les cases, utilisez « Remplir un formulaire PDF ».';
                    return;
                }
                select({...field,slope:Math.tan(field.angle*Math.PI/180)},false,null,'print');
                return;
            }
        }
        let detected = !box && mode !== 'add' && mode !== 'region' &&
            regionAt(current().regions, start, mode === 'graphic');
        if (!box && mode==='line' && captionAt) detected=captionAt(current(),start,detected) || detected;
        let selection = box || detected;
        if (!selection && (mode === 'line' || mode === 'handwriting')) {
            selection = lineAt(current(), start);
            if (!selection) {
                if (selected()) leaveSelection();
                else info.textContent = 'Aucune ligne trouvée ici. Encadrez le texte ou choisissez « Ajouter » pour écrire.';
                return;
            }
        }
        if (!selection && (mode === 'region' || mode === 'graphic')) {
            info.textContent = 'Maintenez le doigt ou la souris et faites glisser pour tracer le cadre.';
            return;
        }
        if (!selection) {
            selection = bounded({x:start.x, y:start.y - 9, w:Math.min(190, Math.max(36, viewport.width - start.x)), h:18}, viewport);
        }
        if (fields && mode==='line' && !box && !detected) {
            selection=separateFields(selection,fields).find(p=>start.x>=p.x && start.x<=p.x+p.w);
            if (!selection) {
                info.textContent='Zone protégée. Sélectionnez le libellé à côté de la case.';
                return;
            }
        }
        const cover = mode !== 'add';
        let kind = detected?.kind || 'print';
        if (mode === 'handwriting') kind = 'handwriting';
        if (mode === 'graphic' && !['logo','signature'].includes(kind)) kind = 'image';
        if (!leaveSelection()) return;
        choose('line');
        select(selection, cover, null, kind);
    }

    sheet.addEventListener('pointerup', e => {
        if (gesture?.id !== e.pointerId) return;
        const {initial, start, box, handle} = gesture;
        gesture = null;
        marquee.hidden = true;
        if (initial) {
            if (box) adjust(box, !handle);
            else if (handle && (start.x < initial.x || start.x > initial.x+initial.w ||
                start.y < topAt(initial,start.x) || start.y > topAt(initial,start.x)+initial.h)) activate(start);
            return;
        }
        activate(start, box);
    });

    const cursor = document.getElementById('cursor');
    function aim() {
        if (!current()) return;
        const {width, height} = current().viewport;
        target ??= {x:width / 5, y:height / 5};
        target.x = Math.min(width, Math.max(0, target.x));
        target.y = Math.min(height, Math.max(0, target.y));
        cursor.style.left = (target.x * 100 / width) + '%';
        cursor.style.top = (target.y * 100 / height) + '%';
    }
    sheet.addEventListener('focus', () => { corner = null; aim(); });
    sheet.addEventListener('keydown', e => {
        if (e.target !== sheet || !current() || !target) return;
        const step = e.shiftKey ? 15 : 2;
        const movement = {ArrowLeft:[-step,0], ArrowRight:[step,0], ArrowUp:[0,-step], ArrowDown:[0,step]}[e.key];
        if (movement) {
            e.preventDefault();
            if (selected()) {
                const box = selected();
                const [dx,dy] = movement;
                const rect = e.altKey ? {...box, w:box.w + dx, h:box.h + dy} : {...box, x:box.x + dx, y:box.y + dy};
                const updated = bounded(rect, current().viewport);
                position(frame, updated, current().viewport);
                adjust(updated, !e.altKey);
            } else {
                target.x += movement[0];
                target.y += movement[1];
                aim();
                cursor.scrollIntoView({block:'nearest', inline:'nearest'});
            }
        } else if (e.key === 'Enter' && !busy()) {
            e.preventDefault();
            if (mode === 'region' && !corner) {
                corner = {...target};
                info.textContent = 'Déplacez le curseur jusqu’au coin opposé puis appuyez sur Entrée.';
            } else {
                activate(target, corner && bounded(between(corner, target), current().viewport));
                corner = null;
            }
        }
    });
    return {
        reset() { abort(); target = null; choose('line'); },
        tap(event) { if (!busy()) activate(point(event)); },
        dragging: () => !!gesture,
    };
}
