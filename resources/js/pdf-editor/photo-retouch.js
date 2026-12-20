import {looks} from './photo-grading.js';
import {applyEffect,detectSubject,paintMask} from './photo-effects.js';
import {photoPixels} from './output.js';

const $ = id => document.getElementById(id);
const tips = {
    cutout:'Détourez le sujet automatiquement ou affinez les contours au pinceau. Le damier représente la transparence.',
    repair:'Ajustez le diamètre, puis touchez un petit objet ou peignez sur toute sa surface pour reconstituer le fond.',
    blur:'Touchez un détail ou tracez un rectangle pour adoucir les contours. Réglez le rayon du flou.',
    mosaic:'Touchez un détail ou tracez un rectangle pour créer une mosaïque. Réglez la taille des carrés.',
    adjust:'Réglez la lumière et les couleurs, puis comparez avec la photo avant retouche.',
};

export function attachRetouch({current,commit,locked,message,controls}) {
    const buttons = [...document.querySelectorAll('[data-effect]')];
    const tones = [...document.querySelectorAll('[data-tone]')];
    const preview = $('retouch-preview'), target = $('retouch-target'), overlay = $('photo-preview');
    const apply = $('retouch-apply'), compare = $('retouch-compare'), auto = $('cutout-auto');
    const size = $('retouch-width'), strength = $('retouch-strength'), edge = $('cutout-edge');
    const status = $('retouch-status');
    let type = 'adjust', mask, strokes=[], removing=true, box, draft, pending, frame, before=false, base;
    const zoneEffect=t=>t==='blur' || t==='mosaic';

    const filters=[...document.querySelectorAll('[data-look]')];
    let preset,sample,picking=false,restore=false;
    const marker=$('repair-marker');
    function repairTools() {
        const automatic=!picking&&!sample;
        $('repair-auto').setAttribute('aria-pressed',String(automatic));
        $('repair-pick').setAttribute('aria-pressed',String(!automatic));
        $('repair-paint').setAttribute('aria-pressed',String(!restore));
        $('repair-restore').setAttribute('aria-pressed',String(restore));
        $('repair-restore').disabled=!strokes.length;
        marker.hidden=!sample || type!=='repair';
        if(sample) {
            marker.style.left=sample.x/current().page.canvas.width*100+'%';
            marker.style.top=sample.y/current().page.canvas.height*100+'%';
        }
        $('repair-help').textContent=picking?'Touchez une zone propre pour y prélever le fond.':
            restore?'Passez sur les détails à conserver pour les rétablir.':
            sample?'Le repère indique la source du premier coup de pinceau. Vous pouvez la changer.':
            'Pour les textures complexes, prélevez le fond dans une zone voisine.';
    }
    $('repair-auto').onclick=()=>{
        sample=null;
        picking=restore=false;
        repairTools();
        update();
    };
    $('repair-pick').onclick=()=>{
        picking=!picking;
        restore=false;
        repairTools();
    };
    for(const id of ['repair-paint','repair-restore']) $(id).onclick=()=>{
        picking=false;
        restore=id==='repair-restore';
        repairTools();
    };
    function selectLook(key) {
        preset=key;
        $('look-dose').hidden=!key;
        filters.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.look===key)));
    }
    function applyLook() {
        const level=$('look-strength').valueAsNumber;
        $('look-value').textContent=level+' %';
        for(const field of tones) field.value=Math.round((looks[preset]?.[field.dataset.tone]||0)*level/100);
        update();
    }
    function examples() {
        const src=current().page.canvas;
        for(const btn of filters) {
            const c=btn.firstElementChild,ctx=c.getContext('2d',{willReadFrequently:true});
            const f=Math.max(c.width/src.width,c.height/src.height);
            ctx.clearRect(0,0,c.width,c.height);
            ctx.drawImage(src,(c.width-f*src.width)/2,(c.height-f*src.height)/2,src.width*f,src.height*f);
            applyEffect(c,{type:'adjust',width:c.width,light:0,contrast:0,saturation:0,...looks[btn.dataset.look]});
        }
    }
    filters.forEach(btn=>btn.onclick=()=>{
        selectLook(btn.dataset.look);
        $('look-strength').value=100;
        applyLook();
    });
    $('look-strength').oninput=applyLook;
    function clearSurface() {
        cancelAnimationFrame(frame);
        frame = null;
        $('sheet').classList.remove('show-effect');
        preview.hidden = overlay.hidden = target.hidden = true;
        preview.width = overlay.width = 0;
        if (base) base.width = base.height = 0;
        base = null;
    }
    function clear() {
        pending?.abort();
        pending = mask = box = draft = null;
        before = false;
        strokes = [];
        sample=null;
        marker.hidden=true;
        picking=restore=false;
        status.textContent = '';
        auto.textContent = 'Supprimer l’arrière-plan';
        auto.disabled = false;
        edge.value = 0;
        tones.forEach(input => input.value=0);
        clearSurface();
    }
    function showBefore(value) {
        before = value;
        $('sheet').classList.toggle('show-effect',!before && !!draft);
        preview.hidden = before || !draft;
        target.hidden = before || !box;
        compare.textContent = before ? 'Voir après' : 'Voir avant';
        compare.setAttribute('aria-pressed',String(before));
    }
    function values() {
        $('retouch-size').textContent = size.value+' px';
        $('retouch-amount').textContent = strength.value+' px';
        $('edge-value').textContent = edge.value;
        for (const input of tones) $(input.id+'-value').textContent = input.value+' %';
    }
    function brush(remove) {
        removing = remove;
        $('cutout-remove').setAttribute('aria-pressed',String(remove));
        $('cutout-keep').setAttribute('aria-pressed',String(!remove));
    }
    function showSettings() {
        if(type!=='adjust' || !matchMedia('(max-width:820px)').matches) return;
        const inspector=$('retouch-settings').closest('.inspector');
        inspector.scrollTop=0;
        inspector.scrollIntoView({block:'nearest'});
    }
    function enter(next = type) {
        clear();
        type = next;
        selectLook(null);
        if(type==='adjust') examples();
        const unit = Math.max(current().page.canvas.width,current().page.canvas.height);
        size.max = Math.max(50,Math.round(unit/4));
        size.value = Math.max(6,Math.round(unit/26));
        strength.max = Math.max(20,Math.round(unit/10));
        strength.value = Math.max(4,Math.round(unit/(type==='blur' ? 85 : 46)));
        buttons.forEach(b => b.setAttribute('aria-pressed',String(b.dataset.effect === type)));
        $('retouch-name').textContent = type === 'cutout' ? 'Détourage' : buttons.find(b => b.dataset.effect===type).textContent.trim();
        $('zone-label').textContent = type==='blur' ? 'Rayon du flou' : 'Taille des carrés';
        target.dataset.preview=type;
        apply.textContent = {cutout:'Appliquer',repair:'Effacer l’objet',blur:'Flouter',mosaic:'Pixéliser',adjust:'Appliquer'}[type];
        $('instruction').textContent = tips[type];
        $('retouch-cutout').hidden = type !== 'cutout';
        $('repair-options').hidden=type!=='repair';
        if(type==='repair') repairTools();
        $('retouch-brush').hidden = !['cutout','repair'].includes(type);
        $('retouch-zone').hidden = !zoneEffect(type);
        $('retouch-tones').hidden = type !== 'adjust';
        $('edge-row').hidden = true;
        $('retouch-back').disabled = true;
        compare.disabled = apply.disabled = true;
        brush(true);
        values();
        showBefore(false);
        controls();
    }
    function canLeave() {
        if (pending) {
            status.textContent='Détourage en cours. Utilisez « Réinitialiser » pour l’arrêter.';
            return false;
        }
        if (!draft && !strokes.length) return true;
        return applyDraft();
    }
    function original() {
        if (!base) {
            const {page,corrections} = current();
            const source = corrections.length ? photoPixels(page,corrections) : page.canvas;
            // Sample the same native neighbourhood in the preview and export.
            // Never hand the page's own canvas to clearSurface for disposal.
            if (type==='repair') {
                if (source!==page.canvas) base=source;
                return source;
            }
            const ratio = Math.min(1,1500/Math.max(source.width,source.height));
            base = document.createElement('canvas');
            base.width = Math.max(1,Math.round(source.width*ratio));
            base.height = Math.max(1,Math.round(source.height*ratio));
            base.getContext('2d').drawImage(source,0,0,base.width,base.height);
            if (source !== page.canvas) source.width = source.height = 0;
        }
        return base;
    }

    function render() {
        frame = null;
        status.textContent = '';
        if (draft) {
            const reference = original();
            const ratio=Math.min(1,1500/Math.max(reference.width,reference.height));
            preview.width = Math.max(1,Math.round(reference.width*ratio));
            preview.height = Math.max(1,Math.round(reference.height*ratio));
            preview.getContext('2d',{willReadFrequently:true}).drawImage(reference,0,0,preview.width,preview.height);
            try { applyEffect(preview,draft,reference); }
            catch (err) {
                status.textContent = err.message;
                draft = null;
            }
        }
        showBefore(false);
        compare.disabled = apply.disabled = !draft;
        controls();
    }
    function update() {
        values();
        const tone = Object.fromEntries(tones.map(t => [t.dataset.tone,t.valueAsNumber]));
        draft = mask || strokes.length || box || Object.values(tone).some(Boolean) ? {
            type, width:current().page.canvas.width, mask, edge:edge.valueAsNumber,
            strokes:[...strokes],sample,box, strength:strength.valueAsNumber, ...tone,
        } : null;
        if(type==='repair') {
            if(!strokes.length) restore=false;
            repairTools();
        }
        $('retouch-back').disabled = !strokes.length;
        frame ??= requestAnimationFrame(render);
    }
    function outline(area) {
        const {width,height} = current().page.canvas;
        target.hidden = !area;
        if (!area) return;
        Object.assign(target.style,{left:100*area.x/width+'%',top:100*area.y/height+'%',
            width:100*area.w/width+'%',height:100*area.h/height+'%'});
    }
    auto.onclick = async () => {
        if (locked() || pending) return;
        const job = pending = new AbortController();
        auto.disabled = true;
        apply.disabled = true;
        auto.textContent = 'Détourage en cours…';
        status.textContent = 'Analyse sur votre appareil. Réinitialiser permet d’arrêter le traitement.';
        controls();
        try {
            const result = await detectSubject(original(),job.signal,!!mask?.background);
            if (pending !== job) return;
            mask = result;
            $('edge-row').hidden = false;
            update();
        } catch (error) {
            if (pending === job) status.textContent = error.message;
        } finally {
            if (pending === job) {
                pending = null;
                auto.disabled = false;
                auto.textContent = mask?.background ? 'Essayer la détection du sujet' : 'Supprimer l’arrière-plan';
                apply.disabled = !draft;
                controls();
            }
        }
    };
    buttons.forEach(b => b.onclick = () => {
        const next=b.dataset.effect;
        if (locked()) return;
        if (next===type) return showSettings();
        // Compare blur and mosaic on the same original pixels. Switching
        // between these two previews should never stack the two effects.
        if (box && zoneEffect(type) && zoneEffect(next)) {
            const area=box;
            enter(next);
            box=area;
            outline(box);
            update();
        } else if (canLeave()) {
            enter(next);
            showSettings();
        }
    });
    $('cutout-remove').onclick = () => brush(true);
    $('cutout-keep').onclick = () => brush(false);
    $('retouch-back').onclick = () => { strokes.pop(); update(); };
    $('retouch-reset').onclick = () => { enter(); message(); };
    compare.onclick = () => showBefore(!before);
    function applyDraft() {
        if (locked() || pending || !draft) return false;
        const effect = draft;
        try { commit({effect}); }
        catch (error) {
            status.textContent = error.message || 'Impossible d’appliquer la retouche. Réduisez la sélection.';
            return false;
        }
        if (effect.type === 'cutout') $('photo-format').value = 'png';
        enter();
        message(effect.type === 'cutout' ? 'Détourage appliqué. Le format PNG conserve la transparence.' : '');
        return true;
    }
    apply.onclick = applyDraft;
    size.oninput = values;
    for (const input of [...tones,strength,edge]) input.oninput = ()=>{selectLook(null);update();};

    return {
        enter,clear,canLeave,showSettings,
        takePreview() {
            const effect=draft;
            enter();
            return {effect};
        },
        get ready() { return !!draft && !pending; },
        get pending() { return !!draft || !!pending || !!strokes.length; },
        start(g) {
            if (pending || type === 'adjust') return;
            showBefore(false);
            if(type==='repair' && picking) g.sample=g.start;
            else if (zoneEffect(type)) g.zone = true;
            else {
                g.stroke = {points:[g.start],size:size.valueAsNumber,remove:type==='repair'?restore:removing};
                const ref = original();
                const ratio=Math.min(1,1500/Math.max(ref.width,ref.height));
                overlay.width = Math.max(1,Math.round(ref.width*ratio));
                overlay.height = Math.max(1,Math.round(ref.height*ratio));
                overlay.hidden = false;
            }
        },
        move(g,p) {
            if (g.sample) g.sample=p;
            else if (g.zone) {
                g.area = {x:Math.min(g.start.x,p.x),y:Math.min(g.start.y,p.y),
                    w:Math.abs(p.x-g.start.x),h:Math.abs(p.y-g.start.y)};
                outline(g.area);
            } else if (g.stroke) {
                g.stroke.points.push(p);
                const ctx=overlay.getContext('2d');
                ctx.clearRect(0,0,overlay.width,overlay.height);
                paintMask(ctx,[{...g.stroke,remove:false}],overlay.width/current().page.canvas.width);
                ctx.save();
                ctx.globalCompositeOperation = 'source-in';
                ctx.fillStyle = type==='repair' ? (restore?'#0ab887ad':'#6d46f5b5') : !removing ? '#0ab887ad' : '#f43f5eab';
                ctx.fillRect(0,0,overlay.width,overlay.height);
                ctx.restore();
            }
        },
        end(g) {
            if(g.sample) {
                sample=g.sample;
                picking=false;
            } else if (g.stroke) strokes.push(g.stroke);
            else if (g.zone) {
                // A completed second gesture starts a new edit. A cancelled
                // drag or a blur/mosaic comparison must leave this one alone.
                if (box && draft) {
                    const amount=strength.value;
                    if (!applyDraft()) { outline(box); return; }
                    strength.value=amount;
                }
                if (g.area?.w>=2 && g.area.h>=2) box=g.area;
                else {
                    const {width,height}=current().page.canvas;
                    const side=Math.min(width,height,Math.max(24,Math.round(Math.min(width,height)*.22)));
                    box={x:Math.min(width-side,Math.max(0,g.start.x-side/2)),
                        y:Math.min(height-side,Math.max(0,g.start.y-side/2)),w:side,h:side};
                }
                outline(box);
            }
            else { outline(box); return; }
            update();
        },
        cancel() { outline(box); },
    };
}
