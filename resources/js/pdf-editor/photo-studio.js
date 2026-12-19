import {photoPixels} from './output.js';
import {attachRetouch} from './photo-retouch.js';
import {attachLayers} from './photo-layers.js';
import {paintLayer} from './photo-stack.js';
import {bucketRuns, clamp, closedShapes, cropBox, fitBox, freehand, paintMark, photoState} from './photo-operations.js';

const $ = id => document.getElementById(id);
const buttons = attr => [...document.querySelectorAll('['+attr+']')];
const dimensions = (w,h) => w+' × '+h+' px';

export function attachStudio({commit, leaveSelection, resetSurface, prepareText, fit, locked, message, controls}) {
    const editor = $('editor'), surface = $('photo-surface'), preview = $('photo-preview');
    const tools = buttons('data-brush'), modes = buttons('data-studio-mode'), colors = buttons('data-swatch');
    const color = $('paint-color'), width = $('paint-width'), opacity = $('paint-opacity'), fill = $('paint-fill');
    const tolerance = $('paint-tolerance');
    const targetW = $('photo-width'), targetH = $('photo-height'), linked = $('photo-link');
    const box = $('photo-box'), ratio = $('photo-ratio');
    const instruction = $('instruction');
    let state, mode = 'text', tool, lastTool, settings, crop, gesture, frame, lastFormat;
    let created = false;
    const source = () => state.page.canvas;
    const shared = {current:() => state, commit, locked, message, controls};
    const retouch = attachRetouch(shared);
    const layers = attachLayers({...shared,show:switchMode});
    const drawing = () => state.stack.drawing(layers.drawing);
    function drawInfo() {
        const layer=drawing();
        $('clear-ink').disabled=!layer.image;
        $('draw-layer-name').textContent=layer.name;
        $('repair-photo').hidden=tool!=='eraser';
        if (tool==='eraser') instruction.textContent=layer.image
            ? 'Glissez sur vos dessins pour les gommer. La photo reste intacte.'
            : 'Aucun dessin sur ce calque. Pour effacer un objet de la photo, utilisez la gomme magique.';
    }
    const aspect = () => {
        const [w,h=1] = ratio.value.split('/').map(Number);
        return w/h;
    };

    function style() {
        return {tool, color:color.value, size:width.valueAsNumber,
            opacity:tool === 'eraser' ? 1 : opacity.valueAsNumber/100, fill:fill.checked};
    }

    function updateStyle() {
        $('paint-hex').textContent = color.value.toUpperCase();
        $('paint-px').textContent = width.value+' px';
        $('paint-percent').textContent = opacity.value+' %';
        $('paint-tolerance-value').textContent = tolerance.value;
        colors.forEach(b => b.setAttribute('aria-pressed',String(color.value === b.dataset.swatch)));
        $('brush-width').hidden = ['pan','picker','bucket'].includes(tool) || (closedShapes.includes(tool) && fill.checked);
        const sample = $('brush-example'), ctx = sample.getContext('2d');
        ctx.clearRect(0,0,sample.width,sample.height);
        if (sample.hidden) return;
        const drawing = style();
        if (tool === 'bucket') {
            drawing.tool = 'rect';
            drawing.fill = true;
        }
        // Keep the sample legible even for very wide brushes.
        drawing.size = Math.min(42,drawing.size*1.6);
        if (drawing.tool === 'eraser') {
            ctx.fillStyle = '#4f46e5';
            ctx.fillRect(0,0,sample.width,sample.height);
        }
        drawing.points = closedShapes.includes(drawing.tool) ? [{x:46,y:16},{x:138,y:56}] :
            [{x:30,y:46},{x:79,y:24},{x:104,y:42},{x:154,y:26}];
        paintMark(ctx,drawing);
    }

    function brush(next) {
        cancel();
        if (tool && tool !== 'pan' && tool !== 'picker') {
            settings[tool] = style();
            lastTool = tool;
        }
        tool = next;
        const name = tools.find(b => b.dataset.brush === tool).title;
        surface.dataset.tool = tool;
        tools.forEach(b => b.setAttribute('aria-pressed',String(tool === b.dataset.brush)));
        $('brush-name').textContent = name;
        const auxiliary = tool === 'pan' || tool === 'picker';
        $('brush-color').hidden = tool === 'eraser' || tool === 'pan';
        $('brush-opacity').hidden = tool === 'eraser' || auxiliary;
        $('brush-fill').hidden = !closedShapes.includes(tool);
        $('bucket-settings').hidden = tool !== 'bucket';
        $('brush-example').hidden = auxiliary;
        if (!auxiliary) {
            const values = settings[tool] || settings.pen;
            width.value = values.size;
            opacity.value = values.opacity*100;
            if (tool === 'marker' && !settings.marker.color) color.value = '#ffd52c';
            else if (tool === 'marker' || lastTool === 'marker') color.value = values.color || settings.pen.color;
        }
        updateStyle();
        instruction.textContent = ({
            picker:'Touchez une couleur sur la photo pour la reprendre avec votre outil.',
            pan:'Faites glisser la photo agrandie. Touchez le pourcentage pour revenir à la vue entière.',
            marker:'Glissez pour surligner. Ajustez l’épaisseur et l’opacité dans les réglages.',
            brush:'Glissez pour peindre avec un trait plus large et arrondi.',
            bucket:'Touchez une zone pour colorier les pixels voisins de teinte similaire.',
            pen:'Dessinez directement sur la photo avec le doigt, la souris ou un stylet.',
            arrow:'Glissez vers le détail à montrer. La pointe suit votre geste.',
            line:'Glissez pour tracer un trait. Maintenez Maj pour aligner le trait.',
        })[tool] || 'Glissez pour tracer la forme. Maintenez Maj pour garder la même largeur et la même hauteur.';
        drawInfo();
    }

    colors.forEach(b => b.onclick = () => {
        if (tool === 'picker') brush(lastTool==='eraser' ? 'pen' : lastTool);
        color.value = b.dataset.swatch;
        updateStyle();
    });
    for (const input of [color,width,opacity,fill,tolerance]) input.oninput = updateStyle;
    tools.forEach(b => b.onclick = () => {
        brush(b.dataset.brush);
        if (tool==='pan' && $('minus').disabled) fit(1.5);
    });
    $('repair-photo').onclick=()=>switchMode('retouch','repair');
    $('clear-ink').onclick = () => commit({mark:{tool:'clear',layerId:layers.drawing}});

    function setCrop(rect) {
        crop = rect;
        const {width:w, height:h} = source();
        Object.assign(box.style, {left:100*rect.x/w+'%', top:100*rect.y/h+'%',
            width:100*rect.w/w+'%', height:100*rect.h/h+'%'});
        $('photo-crop-size').textContent = dimensions(rect.w,rect.h);
        const entire = rect.w === w && rect.h === h;
        box.classList.toggle('whole',entire);
        $('photo-apply-crop').disabled = entire;
        if (mode === 'format') instruction.textContent = 'Tracez ou ajustez le cadre, puis appuyez sur « Recadrer ».';
    }

    function resetCrop() {
        ratio.value = '0';
        setCrop(fitBox(source(),0));
        if (mode === 'format') message();
    }
    function checkSize() {
        const w = targetW.valueAsNumber, h = targetH.valueAsNumber;
        const same = w === source().width && h === source().height;
        // The reader rounds both sides to whole pixels after scaling a photo.
        // Never flag its unchanged dimensions as an invalid resize request.
        const invalid = !same && (!targetW.validity.valid || !targetH.validity.valid || w*h > 10000000);
        $('photo-resize').disabled = invalid || same;
        $('resize-info').textContent = invalid ? 'Entrez des nombres entiers de 1 à 5 400 px, dans la limite de 10 mégapixels.' :
            w > source().width || h > source().height ? 'Agrandir une photo peut réduire sa netteté.' : '';
    }
    function refreshSize() {
        const {width:w,height:h} = source();
        targetW.value = w;
        targetH.value = h;
        $('counter').textContent = dimensions(w,h);
        $('sheet').style.setProperty('--photo-ratio',w/h);
        checkSize();
        resetCrop();
        fit();
    }
    function changeFormat(change) {
        if (locked()) return;
        cancel();
        commit({formatChange:change});
    }
    for (const b of buttons('data-orient')) b.onclick = () => changeFormat({type:b.dataset.orient});
    ratio.onchange = () => setCrop(fitBox(source(),aspect()));
    $('photo-reset-crop').onclick = resetCrop;
    $('photo-apply-crop').onclick = () => changeFormat({type:'crop',box:crop});
    targetW.oninput = () => {
        if (linked.checked && targetW.validity.valid) targetH.value = Math.max(1,Math.round(targetW.valueAsNumber*source().height/source().width));
        checkSize();
    };
    targetH.oninput = () => {
        if (linked.checked && targetH.validity.valid) targetW.value = Math.max(1,Math.round(targetH.valueAsNumber*source().width/source().height));
        checkSize();
    };
    linked.onchange = targetW.oninput;
    $('photo-resize').onclick = () => changeFormat({type:'resize',width:targetW.valueAsNumber,height:targetH.valueAsNumber});

    function switchMode(next,effect='adjust') {
        if (mode === next) return;
        cancel();
        if (mode === 'retouch') retouch.clear();
        if (mode === 'layers') layers.leave();
        mode = next;
        editor.dataset.studio = mode;
        modes.forEach(b => b.setAttribute('aria-pressed',String(b.dataset.studioMode === mode)));
        $('photo-tools').hidden = $('photo-draw-settings').hidden = mode !== 'draw';
        $('retouch-tools').hidden = $('retouch-settings').hidden = mode !== 'retouch';
        $('layer-tools').hidden = $('layer-settings').hidden = mode !== 'layers';
        $('photo-crop').hidden = $('photo-format-settings').hidden = box.hidden = mode !== 'format';
        surface.hidden = mode === 'text';
        $('sheet').tabIndex = mode === 'text' ? 0 : -1;
        $('patches').inert = mode !== 'text';
        resetSurface();
        if (mode === 'layers') layers.enter();
        if (mode === 'retouch') retouch.enter(effect);
        if (mode === 'draw') brush(tool || 'pen');
        if (mode === 'format') {
            // refreshSize resets the controls when the photo dimensions
            // change. A temporary tool switch should keep a pending crop.
            setCrop(crop);
            checkSize();
        }
        message();
    }
    modes.forEach(b => b.onclick = () => {
        if (mode === b.dataset.studioMode || locked() || layers.busy || !retouch.canLeave() || !leaveSelection()) return;
        switchMode(b.dataset.studioMode);
        if (mode === 'text') prepareText();
    });

    function point(e) {
        const rect = gesture?.rect || surface.getBoundingClientRect();
        const {width:w, height:h} = source();
        return {x:clamp((e.clientX-rect.left)*w/rect.width,0,w), y:clamp((e.clientY-rect.top)*h/rect.height,0,h)};
    }

    function sample(p) {
        const pixels = photoPixels(state.page,state.corrections,state.ink);
        const ctx = pixels.getContext('2d');
        if (tool === 'bucket') {
            const image = ctx.getImageData(0,0,pixels.width,pixels.height);
            pixels.width = pixels.height = 0;
            const runs = bucketRuns(image,p,tolerance.valueAsNumber);
            if (runs) commit({mark:{...style(),runs,layerId:layers.drawing}});
            else message('Zone trop détaillée. Réduisez la tolérance ou utilisez le pinceau.',true);
            return;
        }
        const rgb = ctx.getImageData(Math.min(pixels.width-1,Math.floor(p.x)),
            Math.min(pixels.height-1,Math.floor(p.y)),1,1).data;
        pixels.width = pixels.height = 0;
        brush(lastTool === 'eraser' ? 'pen' : lastTool);
        color.value = '#'+Array.from(rgb.slice(0,3),v => v.toString(16).padStart(2,'0')).join('');
        updateStyle();
        instruction.textContent = 'Couleur '+color.value.toUpperCase()+' prélevée. Vous pouvez dessiner avec cette couleur.';
    }

    function drawPreview() {
        frame = null;
        const {width:w,height:h} = source();
        const ctx = preview.getContext('2d');
        ctx.clearRect(0,0,preview.width,preview.height);
        ctx.save();
        ctx.scale(preview.width/w,preview.height/h);
        const layer = drawing();
        if (state.stack.items.length > 1 || layer.opacity !== 1 || !layer.visible || gesture.mark.tool === 'eraser') {
            // Erase only on the active drawing, including during the gesture.
            const scratch = gesture.scratch ??= document.createElement('canvas');
            if (scratch.width !== preview.width) scratch.width = preview.width;
            if (scratch.height !== preview.height) scratch.height = preview.height;
            const brush = scratch.getContext('2d');
            brush.clearRect(0,0,scratch.width,scratch.height);
            brush.save();
            brush.scale(scratch.width/w,scratch.height/h);
            if (layer.image) paintLayer(brush,{...layer,visible:true,opacity:1});
            paintMark(brush,gesture.mark);
            brush.restore();
            for (const item of state.stack.items) {
                if (item === layer) {
                    ctx.save();
                    ctx.globalAlpha = layer.opacity || 1;
                    ctx.drawImage(scratch,0,0,w,h);
                    ctx.restore();
                } else paintLayer(ctx,item);
            }
            state.ink.style.visibility = 'hidden';
        } else paintMark(ctx,gesture.mark);
        ctx.restore();
        preview.hidden = false;
    }

    function start(e) {
        e.stopPropagation();
        if (gesture || locked() || layers.busy || !e.isPrimary || e.button !== 0) return;
        e.preventDefault();
        const p = point(e);
        if (mode === 'draw' && tool === 'eraser' && !drawing().image) return;
        surface.setPointerCapture(e.pointerId);
        gesture = {id:e.pointerId,start:p,clientX:e.clientX,clientY:e.clientY,rect:surface.getBoundingClientRect()};
        if (mode === 'retouch') retouch.start(gesture);
        else if (mode === 'layers') layers.start(gesture);
        else if (mode === 'format') {
            const handle = e.target.dataset.corner;
            gesture.box = crop;
            if (handle) {
                gesture.start = {x:crop.x+(handle.includes('w') ? crop.w : 0),y:crop.y+(handle.includes('n') ? crop.h : 0)};
            } else gesture.move = e.target === box && !box.classList.contains('whole');
        } else if (tool === 'pan') {
            gesture.left = $('scroll').scrollLeft;
            gesture.top = $('scroll').scrollTop;
        } else if (tool !== 'picker' && tool !== 'bucket') {
            const {width:w,height:h} = source();
            const scale = Math.min(1,1800/Math.max(w,h));
            preview.width = Math.max(1,Math.round(w*scale));
            preview.height = Math.max(1,Math.round(h*scale));
            gesture.mark = {...style(),points:[p],layerId:layers.drawing};
            drawPreview();
        }
    }

    function move(e) {
        if (gesture?.id !== e.pointerId) return;
        const p = point(e), {start,box:initial,mark} = gesture;
        const dx = p.x-start.x, dy = p.y-start.y;
        if (mode === 'retouch') retouch.move(gesture,p);
        else if (mode === 'layers') layers.move(gesture,p);
        else if (initial) {
            if (Math.hypot(e.clientX-gesture.clientX,e.clientY-gesture.clientY) < 3) return;
            if (gesture.move) {
                setCrop({...initial,x:clamp(Math.round(initial.x+dx),0,source().width-initial.w),
                    y:clamp(Math.round(initial.y+dy),0,source().height-initial.h)});
            } else setCrop(cropBox(source(),start,p,aspect()));
        } else if (tool === 'pan') {
            $('scroll').scrollLeft = gesture.left+gesture.clientX-e.clientX;
            $('scroll').scrollTop = gesture.top+gesture.clientY-e.clientY;
        } else if (mark) {
            if (freehand.includes(tool)) {
                const prev = mark.points.at(-1);
                if (Math.hypot(p.x-prev.x,p.y-prev.y) > .3) mark.points.push(p);
            } else {
                if (e.shiftKey && closedShapes.includes(tool)) {
                    const square = cropBox(source(), start,p,1);
                    p.x = start.x+(dx < 0 ? -1 : 1)*square.w;
                    p.y = start.y+(dy < 0 ? -1 : 1)*square.h;
                } else if (e.shiftKey) {
                    if (Math.abs(dx) >= Math.abs(dy)) p.y = start.y;
                    else p.x = start.x;
                }
                mark.points[1] = p;
            }
            frame ??= requestAnimationFrame(drawPreview);
        }
    }
    function cancel() {
        if (!gesture) return;
        if (mode === 'retouch') retouch.cancel();
        if (mode === 'layers') layers.cancel();
        if (gesture.scratch) gesture.scratch.width = gesture.scratch.height = 0;
        if (gesture.box) setCrop(gesture.box);
        if (frame != null) cancelAnimationFrame(frame);
        frame = gesture = null;
        preview.hidden = true;
        preview.width = preview.height = 0;
        state.ink.style.visibility = '';
    }
    // A fast stroke must not start a browser fling and swallow the next tap.
    // Only the active canvas owns this gesture. The rest of the page scrolls.
    surface.addEventListener('touchstart', e => {
        if (e.cancelable) e.preventDefault();
    }, {passive:false});
    surface.onpointerdown = start;
    surface.onpointermove = move;
    surface.onpointercancel = surface.onlostpointercapture = e => {
        if (e.pointerId === gesture?.id) cancel();
    };
    surface.onpointerup = e => {
        if (e.pointerId !== gesture?.id) return;
        move(e);
        const complete = gesture;
        const {mark,box:initial} = gesture;
        gesture.box = null;
        cancel();
        if (initial || locked()) return;
        if (mode === 'retouch') return retouch.end(complete);
        if (mode === 'layers') return layers.end(complete);
        if (tool === 'picker' || tool === 'bucket') sample(point(e));
        if (!mark) return;
        const [a,b] = mark.points;
        if (!freehand.includes(tool) && (Math.hypot(b.x-a.x,b.y-a.y) < 1 ||
            (closedShapes.includes(tool) && (Math.abs(a.x-b.x) < 1 || Math.abs(a.y-b.y) < 1)))) return;
        commit({mark});
    };

    return {
        get items() { return state.stack.items; },
        create(items,restore=false) {
            created = true;
            if (restore) layers.restore(items);
            else if (items.length) layers.load(items);
            switchMode(items.length ? 'layers' : 'draw');
            controls();
        },
        get created() { return created; },
        open(page) {
            created = false;
            state = photoState(page,$('photo-ink'));
            state.reset();
            layers.init();
            linked.checked = true;
            fill.checked = false;
            tolerance.value = 16;
            color.value = '#4f46e5';
            const unit = clamp(Math.round(Math.max(page.canvas.width,page.canvas.height)/150),3,32);
            width.max = Math.max(60,unit*12);
            settings = {pen:{size:unit,opacity:1,color:color.value},brush:{size:unit*2,opacity:1},
                marker:{size:unit*4,opacity:.4},eraser:{size:unit*5,opacity:1}};
            tool = null;
            lastFormat = undefined;
            lastTool = 'pen';
            refreshSize();
        },
        sync(log) {
            cancel();
            const result = state.sync(log);
            const format = log.findLast(step => step.formatChange);
            if (format !== lastFormat) refreshSize();
            lastFormat = format;
            if (mode !== 'text' && result.corrections.some(e => e.unfinished)) switchMode('text');
            layers.sync(mode === 'layers');
            if (mode==='draw') drawInfo();
            $('photo-fix-note').hidden = !result.corrections.length;
            return result;
        },
        readyForExport() {
            if (layers.busy || !retouch.canLeave()) return false;
            if (mode !== 'format') return true;
            if (!$('photo-apply-crop').disabled) {
                message('Validez le cadre avec « Recadrer » ou réinitialisez-le avant de télécharger.',true);
                return false;
            }
            if (targetW.valueAsNumber !== source().width || targetH.valueAsNumber !== source().height) {
                message('Validez les dimensions avec « Redimensionner » avant de télécharger.',true);
                return false;
            }
            return true;
        },
        close() {
            created = false;
            switchMode('text');
            layers.close();
            state.dispose();
            state = null;
        },
        escape() {
            if (gesture) cancel();
            else if (mode === 'retouch' && retouch.pending) retouch.enter();
            else if (mode === 'format' && !$('photo-apply-crop').disabled) resetCrop();
            else if (mode === 'draw' && (tool === 'picker' || tool === 'pan')) brush(lastTool);
            else {
                switchMode('text');
                prepareText();
            }
        },
        get ink() { return state.ink; },
        get pending() { return retouch.pending || layers.busy; },
        get ready() { return retouch.ready; },
        takePreview() { return retouch.takePreview(); },
        get active() { return mode !== 'text'; },
    };
}
