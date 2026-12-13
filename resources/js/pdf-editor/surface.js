import {between, bounded, lineAt} from './scan.js';

export function position(el, box, viewport) {
    Object.assign(el.style, {
        left: (box.x / viewport.width * 100) + '%', top: (box.y / viewport.height * 100) + '%',
        width: (box.w / viewport.width * 100) + '%', height: (box.h / viewport.height * 100) + '%',
    });
}

const instructions = {
    line: 'Cliquez sur une ligne pour la modifier. Pour quelques mots, utilisez « Encadrer ».',
    region: 'Tracez un cadre autour du texte à remplacer, en évitant les traits et les images.',
    add: 'Touchez un espace vide pour ajouter du texte sur fond transparent.',
};

export function attachSurface({current, selected, select, adjust, blocked}) {
    const sheet = document.getElementById('sheet');
    const frame = document.getElementById('frame');
    const info = document.getElementById('instruction');
    const buttons = [...document.querySelectorAll('[data-mode]')];
    let mode = 'line', gesture = null;

    function choose(next) {
        mode = next;
        info.textContent = instructions[next];
        sheet.classList.toggle('draw', next === 'region');
        buttons.forEach(el => el.setAttribute('aria-pressed', String(el.dataset.mode === next)));
    }
    buttons.forEach(el => el.addEventListener('click', () => {
        if (!blocked()) choose(el.dataset.mode);
    }));
    choose(mode);
    function point(e) {
        const {width, height} = current().viewport;
        const rect = sheet.getBoundingClientRect();
        return {
            x: Math.max(0, Math.min(width, width * (e.clientX - rect.left) / rect.width)),
            y: Math.max(0, Math.min(height, height * (e.clientY - rect.top) / rect.height)),
        };
    }

    // On touch, pointerup reveals the inspector and moves it under the finger.
    // Prevent the synthetic click from toggling a newly exposed control.
    sheet.addEventListener('touchend', e => {
        if (e.cancelable && !e.target.closest('button')) e.preventDefault();
    }, {passive:false});

    sheet.addEventListener('pointerdown', e => {
        if (!e.isPrimary || e.button !== 0 || !current() || e.target.closest('button')) return;
        const editing = frame.contains(e.target) && selected();
        if (!editing && blocked()) return;
        const handle = e.target.dataset.handle;
        gesture = {start: point(e), initial: editing && {...editing}, handle, id: e.pointerId,
            draggable: editing || e.pointerType !== 'touch' || mode === 'region'};
        sheet.setPointerCapture(e.pointerId);
    });

    sheet.addEventListener('pointermove', e => {
        if (gesture?.id !== e.pointerId || !gesture.draggable) return;
        const {start, initial: box, handle} = gesture;
        const p = point(e), dx = p.x - start.x, dy = p.y - start.y;
        const {viewport} = current();
        if (!box) {
            if (Math.abs(dx) < 3 || Math.abs(dy) < 2) return;
            gesture.box = bounded(between(start, p), viewport);
            position(frame, gesture.box, viewport);
            frame.hidden = false;
        } else {
            const change = handle ? between(p, {
                x: box.x + (handle.includes('w') ? box.w : 0),
                y: box.y + (handle.includes('n') ? box.h : 0),
            }) : {...box, x: box.x + dx, y: box.y + dy};
            gesture.box = bounded(change, viewport);
            position(frame, gesture.box, viewport);
        }
    });
    function abort() {
        if (!gesture) return;
        if (gesture.initial) position(frame, gesture.initial, current().viewport);
        else frame.hidden = true;
        gesture = null;
    }
    sheet.addEventListener('pointercancel', abort);
    sheet.addEventListener('lostpointercapture', abort);
    function activate(start, box) {
        const {viewport} = current();
        let selection = box;
        if (!selection && mode === 'line') {
            selection = lineAt(current(), start);
            if (!selection) {
                info.textContent = 'Aucune ligne trouvée ici. Encadrez le texte ou choisissez « Ajouter » pour écrire.';
                return;
            }
        }
        if (!selection && mode === 'region') {
            info.textContent = 'Maintenez le doigt ou la souris et faites glisser pour tracer le cadre.';
            return;
        }
        if (!selection) {
            selection = bounded({x:start.x, y:start.y - 9, w:Math.min(190, Math.max(36, viewport.width - start.x)), h:18}, viewport);
        }
        const cover = mode !== 'add';
        if (mode === 'region') choose('line');
        select(selection, cover);
    }

    sheet.addEventListener('pointerup', e => {
        if (gesture?.id !== e.pointerId) return;
        const {initial, start, box} = gesture;
        gesture = null;
        if (initial) {
            if (box) adjust(box);
            return;
        }
        activate(start, box);
    });

    const cursor = document.getElementById('cursor');
    let target, corner;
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
                adjust(updated);
            } else {
                target.x += movement[0];
                target.y += movement[1];
                aim();
                cursor.scrollIntoView({block:'nearest', inline:'nearest'});
            }
        } else if (e.key === 'Enter' && !blocked()) {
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
    return () => { abort(); choose('line'); };
}
