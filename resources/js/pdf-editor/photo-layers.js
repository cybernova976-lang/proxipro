import {bounds,placedLayer} from './photo-stack.js';
import {hitObject,translateObject} from './photo-vectors.js';
import {picture} from './artwork.js';

const $ = id => document.getElementById(id);
const buttons = ['layer-add-label','layer-add-draw','layer-add-image'];
const limit = (x,min,max) => Math.min(max,Math.max(min,x));
const matrixOf = ({a,b,c,d,e,f}) => [a,b,c,d,e,f];

export function attachLayers({current,commit,show,locked,message,controls,guides}) {
    const target=$('layer-target'), file=$('layer-file');
    const text=$('layer-text'), scale=$('layer-scale'), color=$('layer-color'), opacity=$('layer-opacity');
    const x=$('layer-x'), y=$('layer-y');
    let active=0, serial=0, drawing=0, replacing, pending, editing;
    const items=() => current().stack.items;
    const selected=() => items().find(l=>l.id===active);
    const canvas=() => current().page.canvas;
    const full=()=>items().length>=64 || items().filter(item=>!item.art).length>=16;

    function frame(layer) {
        target.hidden=!layer.visible || (layer.kind==='draw' && !layer.image);
        const box=bounds(layer);
        Object.assign(target.style,{left:box.x/canvas().width*100+'%',top:box.y/canvas().height*100+'%',
            width:box.w/canvas().width*100+'%',height:box.h/canvas().height*100+'%'});
        x.value=Math.round(box.x);
        y.value=Math.round(box.y);
        $('layer-size').textContent=layer.scale+' %';
        $('layer-opacity-value').textContent=Math.round(layer.opacity*100)+' %';
    }

    const search=$('layer-search');
    const normalize=s=>s.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase();
    search.oninput=()=>{
        const term=normalize(search.value.trim());
        let shown=0;
        for(const row of $('layer-list').children) {
            row.hidden=!normalize(row.dataset.key).includes(term);
            if(!row.hidden) shown++;
        }
        $('layer-empty').hidden=shown>0;
    };
    function choose(id) {
        const list=items();
        const layer=list.find(l=>l.id===id) || list.at(-1);
        active=layer.id;
        if (layer.kind==='draw') drawing=layer.id;
        const index=list.indexOf(layer);
        $('layer-list').replaceChildren(...list.slice().reverse().map(l=>{
            const button=document.createElement('button');
            button.dataset.layer=l.id;
            button.dataset.key=[l.name,l.text,l.art?.tool==='step'?l.art.number:''].join(' ');
            const badge=document.createElement('span');
            badge.textContent=l.visible ? ({image:'Image',draw:'Dessin',label:'Texte',annotation:'Objet'})[l.kind] : 'Masqué';
            const name=l.art?.tool==='step'?'Étape '+l.art.number:l.name;
            button.append(badge,l.kind==='label'?l.text||'Texte vide':name+(l.art && l.text?' · '+l.text:''));
            if(l.group && list.some(o=>o!==l && o.group===l.group)) button.append(' · Groupe '+l.group);
            button.setAttribute('aria-pressed',String(l.id===active));
            button.onclick=()=>choose(l.id);
            return button;
        }));
        search.hidden=list.length<6;
        if(search.hidden) search.value='';
        search.oninput();
        $('layer-count').textContent=list.length+' / 64';
        for (const id of buttons) $(id).disabled=full() || !!pending;
        $('layer-up').disabled=index===list.length-1;
        $('layer-down').disabled=index===0;
        $('layer-toggle').textContent=layer.visible ? 'Masquer' : 'Afficher';
        $('layer-delete').disabled=layer.id===0;
        $('layer-label-settings').hidden=layer.kind!=='label';
        $('layer-annotate').hidden=!layer.art || !layer.visible;
        $('layer-paint').hidden=layer.kind!=='draw';
        $('layer-replace').hidden=layer.kind!=='image';
        if (layer.kind==='label') {
            if (text.value!==layer.text) text.value=layer.text;
            color.value=layer.color;
            $('layer-bold').setAttribute('aria-pressed',String(layer.bold));
        }
        scale.value=layer.scale;
        opacity.value=Math.round(layer.opacity*100);
        frame(layer);
    }

    function save(change) {
        if (!locked()) commit({layerChange:change});
    }
    function preview(patch) {
        editing={...selected(),...patch};
        current().stack.compose(canvas(),editing);
        frame(editing);
    }
    function update(patch) {
        editing=null;
        save({id:active,patch});
    }
    function move(layer,left,top) {
        const b=bounds(layer);
        const dx=limit(left,Math.min(0,5-b.w),Math.max(0,canvas().width-5))-b.x;
        const dy=limit(top,Math.min(0,5-b.h),Math.max(0,canvas().height-5))-b.y;
        if (layer.art) return translateObject(layer,dx,dy);
        return {matrix:matrixOf(new DOMMatrix().translate(dx,dy).multiply(new DOMMatrix(layer.matrix)))};
    }
    // A drawing canvas spans the entire photo. Only the painted pixels
    // (with a small touch tolerance) should capture a drag.
    function hit(layer,point) {
        if (!layer.visible || !layer.opacity) return false;
        if(layer.art) return hitObject(current().ink.getContext('2d'),layer,point,0);
        const {x,y}=new DOMMatrix(layer.matrix).inverse().transformPoint(point);
        if (x<0 || y<0 || x>=layer.w || y>=layer.h) return false;
        if (layer.kind==='label') return true;
        const image=layer.image;
        if (!image) return false;
        const radius=layer.kind==='draw' ? 4 : 1;
        const left=Math.floor(x*image.width/layer.w), top=Math.floor(y*image.height/layer.h);
        const data=image.getContext('2d').getImageData(left-radius,top-radius,2*radius+1,2*radius+1).data;
        for (let i=3;i<data.length;i+=4) if (data[i]) return true;
        return false;
    }
    function resized(layer,value) {
        const m=new DOMMatrix(layer.matrix);
        return {scale:value,matrix:matrixOf(m.translate(layer.w/2,layer.h/2).scale(value/layer.scale)
            .translate(-layer.w/2,-layer.h/2))};
    }
    function add(list,template=false) {
        const add=list.map(item=>({...item,id:++serial}));
        search.value='';
        active=add.at(-1).id;
        save({add,template});
    }
    function addNew(kind,image) {
        const {width:w,height:h}=canvas();
        const unit=Math.min(w,h);
        if (kind==='image') {
            const ratio=Math.min(.65*w/image.width,.65*h/image.height);
            const iw=image.width*ratio,ih=image.height*ratio;
            add([placedLayer('image',(w-iw)/2,(h-ih)/2,iw,ih,{image,name:'Image '+(serial+1)})]);
        } else if (kind==='label') {
            add([placedLayer('label',w*.1,(h-unit*.1)/2,w*.8,unit*.1,{text:'Votre texte',color:'#101a35',bold:true})]);
            text.focus({preventScroll:true});
            text.select();
        } else {
            const allocated=items().filter(l=>l.kind==='draw').reduce((n,l)=>n+l.w*l.h,0);
            if (allocated+w*h>32000000) {
                message('Trop de calques de dessin pour cette résolution. Réduisez la photo ou retirez un calque.',true);
                return;
            }
            add([placedLayer('draw',0,0,w,h,{name:'Dessin '+(serial+1)})]);
            show('draw');
        }
    }

    $('layer-add-label').onclick=()=>addNew('label');
    $('layer-add-draw').onclick=()=>addNew('draw');
    $('layer-add-image').onclick=()=>{ replacing=null; file.click(); };
    $('layer-replace').onclick=()=>{ replacing=active; file.click(); };
    file.onchange=async()=>{
        return importImage(file.files[0],replacing);
    };
    async function importImage(input,id) {
        file.value='';
        if (!input || pending) return;
        const job=pending=current().page;
        if(id==null && full()) return message('Limite atteinte. Retirez un calque avant de coller une image.',true);
        controls();
        $('layer-tools').inert=$('layer-settings').inert=true;
        try {
            const image=await picture(input);
            if (job!==pending || job!==current().page || locked()) return;
            if (id==null) addNew('image',image);
            else {
                const previous=items().find(l=>l.id===id);
                if (!previous) return;
                const f=Math.min(previous.w/image.width,previous.h/image.height);
                const w=image.width*f, h=image.height*f;
                const matrix=matrixOf(new DOMMatrix(previous.matrix).translate((previous.w-w)/2,(previous.h-h)/2));
                save({id,patch:{image,w,h,matrix}});
            }
        } catch (e) { if (pending===job) message(e.message,true); }
        finally {
            if (pending===job) {
                pending=null;
                $('layer-tools').inert=$('layer-settings').inert=false;
                choose(active);
                controls();
            }
        }
    }
    $('layer-annotate').onclick=()=>show('annotate');
    $('layer-paint').onclick=()=>show('draw');
    $('layer-delete').onclick=()=>save({id:active,remove:true});
    $('layer-up').onclick=()=>save({id:active,shift:1});
    $('layer-down').onclick=()=>save({id:active,shift:-1});
    $('layer-toggle').onclick=()=>update({visible:!selected().visible});
    $('layer-bold').onclick=()=>update({bold:!selected().bold});
    for (const [input,patch] of [
        [scale,()=>resized(selected(),scale.valueAsNumber)],
        [opacity,()=>({opacity:opacity.valueAsNumber/100})],
        [color,()=>({color:color.value})],
        [text,()=>({text:text.value})],
    ]) {
        input.oninput=()=>preview(patch());
        input.onchange=()=>update(patch());
    }
    x.onchange=y.onchange=()=>{
        if (Number.isFinite(x.valueAsNumber) && Number.isFinite(y.valueAsNumber)) {
            update(move(selected(),x.valueAsNumber,y.valueAsNumber));
        } else frame(selected());
    };

    return {
        init() { search.value='';active=drawing=serial=0; editing=pending=null; },
        load(list) { add(list,true); },
        restore(list) {
            serial=Math.max(...list.map(l=>l.id));
            active=(list.findLast(l=>l.visible && l.kind!=='draw') || list.at(-1)).id;
            save({restore:list});
        },
        enter() {
            $('instruction').textContent='Ajoutez un élément ou touchez un calque pour le déplacer. Le premier de la liste est au-dessus.';
            choose(active);
        },
        sync(enabled) {
            if (!current().stack.drawing(drawing)) drawing=0;
            if (enabled) choose(active);
        },
        leave() {
            target.hidden=true;
            if (editing) current().stack.compose(canvas());
            editing=null;
        },
        close() { pending=editing=null; $('layer-tools').inert=$('layer-settings').inert=false; },
        get active() { return active; },
        select(id) { active=id; },
        addObject(item) { add([item]); },
        addObjects:add,hit,
        paste:importImage,
        get drawing() { return drawing; },
        get busy() { return !!pending; },
        start(g) {
            const tolerance=canvas().width/Math.max(1,$('photo-surface').clientWidth)*7;
            const layer=items().findLast(l=>hit(l,g.start)) ||
                items().findLast(l=>l.art&&hitObject(current().ink.getContext('2d'),l,g.start,tolerance));
            if (!layer) return;
            if (layer.id!==active) choose(layer.id);
            g.layer=layer;
        },
        move(g,p,free) {
            if (!g.layer) return;
            const b=bounds(g.layer);
            const dx=p.x-g.start.x,dy=p.y-g.start.y;
            if (Math.hypot(dx,dy)<1) return;
            const delta=g.layer.kind==='draw'?{dx,dy}:guides.snap([g.layer],dx,dy,free);
            g.patch=move(g.layer,b.x+delta.dx,b.y+delta.dy);
            preview(g.patch);
        },
        end(g) {
            if (g.patch) update(g.patch);
        },
        cancel() {
            if (!editing) return;
            editing=null;
            current().stack.compose(canvas());
            frame(selected());
        },
    };
}
