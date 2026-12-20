import {bounds} from './photo-stack.js';
import {envelope} from './photo-layout.js';

const $=id=>document.getElementById(id);
const editable=l=>l.visible && l.kind!=='draw';
const peers=(list,item)=>item.group?list.filter(l=>editable(l)&&l.group===item.group):[item];
const grouped=list=>list.length>1 && !!list[0].group && list.every(l=>l.group===list[0].group);

// Scale in image coordinates, around the opposite corner of the group. Keeping
// a uniform scale preserves text, original vertices, arrowheads and pin targets.
export function transformSet(list,dx,dy,corner) {
    const b=envelope(list);
    let factor=1,tx=dx,ty=dy;
    if(corner) {
        const sx=corner.includes('w')?-b.w:b.w, sy=corner.includes('n')?-b.h:b.h;
        const scale=1+(dx*sx+dy*sy)/(sx*sx+sy*sy);
        factor=Math.min(...list.map(l=>300/l.scale),Math.max(scale,...list.map(l=>10/l.scale)));
        tx=(b.x+(sx<0?b.w:0))*(1-factor);
        ty=(b.y+(sy<0?b.h:0))*(1-factor);
    }
    return list.map(l=>{
        const [a,b,c,d,x,y]=l.matrix;
        return {...l,scale:Math.min(300,Math.max(10,l.scale*factor)),
            matrix:[a*factor,b*factor,c*factor,d*factor,x*factor+tx,y*factor+ty]};
    });
}
export function arrange(list,axis,operation) {
    const size=axis==='x'?'w':'h';
    const boxes=list.map(item=>({item,...bounds(item)})).sort((a,b)=>a[axis]-b[axis]);
    const b=envelope(list);
    const gap=(b[size]-boxes.reduce((sum,o)=>sum+o[size],0))/(boxes.length-1);
    let cursor=b[axis];
    return boxes.map(o=>{
        const target=operation==='spread'?cursor:b[axis]+(b[size]-o[size])*Number(operation);
        cursor+=o[size]+gap;
        const matrix=o.item.matrix.slice();
        matrix[axis==='x'?4:5]+=target-o[axis];
        return {...o.item,matrix};
    });
}

export function attachSelection({items,source,guides,layers,commit,locked,ratio,compose,choose,sync,message}) {
    let ids=new Set(),picking=false,preview,frame;
    const multi=$('art-multi'),group=$('art-group'),overlay=$('set-handles');
    const list=()=>items().filter(l=>ids.has(l.id)&&editable(l));
    const batch=changes=>{if(!locked() && changes.length) commit({layerChange:{batch:changes}});};
    const save=objects=>batch(objects.map(({id,matrix,scale})=>({id,patch:{matrix,scale}})));
    const nextGroup=()=>Math.max(0,...items().map(l=>l.group||0))+1;
    function select(objects,extend=false) {
        choose('select');
        picking=extend;
        ids=new Set(objects.map(o=>o.id));
        if(objects.length) layers.select(objects.at(-1).id);
        sync();
    }
    function clear() {
        ids.clear();
        picking=false;
        overlay.replaceChildren();
    }
    function outline(objects) {
        overlay.replaceChildren();
        if(!objects.length) return;
        const {width:w,height:h}=source();
        function rect(b,cls) {
            const box=document.createElement('i');
            box.className=cls;
            Object.assign(box.style,{left:b.x/w*100+'%',top:b.y/h*100+'%',width:b.w/w*100+'%',height:b.h/h*100+'%'});
            overlay.append(box);
        }
        const b=envelope(objects);
        objects.forEach(o=>rect(bounds(o),'set-part'));
        rect(b,'set-whole');
        for(const key of ['nw','ne','sw','se']) {
            const grip=document.createElement('span');
            grip.dataset.grip=key;
            grip.style.left=(b.x+(key.endsWith('e')?b.w:0))/w*100+'%';
            grip.style.top=(b.y+(key.startsWith('s')?b.h:0))/h*100+'%';
            overlay.append(grip);
        }
    }
    function render() {
        const objects=list(),n=objects.length;
        multi.setAttribute('aria-pressed',String(picking));
        multi.querySelector('span').textContent=picking?'Terminer':'Plusieurs';
        group.hidden=n<2;
        group.textContent=grouped(objects)?'Dissocier':'Grouper';
        $('set-arrange').hidden=n<2;
        for(const btn of document.querySelectorAll('[data-arrange$="spread"]')) btn.disabled=n<3;
        outline(objects);
        if(n || picking) {
            $('art-title').textContent=n?(grouped(objects)?'Groupe':'Sélection')+' · '+n:'Sélection';
            $('instruction').textContent=picking?'Touchez les éléments à réunir, puis choisissez « Grouper » ou « Terminer ».':
                'Glissez la sélection ou tirez un coin pour redimensionner. Touchez ailleurs pour désélectionner.';
            $('art-help').textContent='Les éléments restent modifiables dans Calques.';
            $('art-help').hidden=n>0;
            $('art-properties').disabled=!n;
            $('art-nudge').hidden=!n;
            for(const btn of document.querySelectorAll('#annotation-actions [data-art-action]')) {
                const supported=['duplicate','remove'].includes(btn.dataset.artAction);
                btn.hidden=!supported;
                btn.disabled=!n;
            }
        }
    }
    function toggle(obj) {
        const set=list(),unit=peers(items(),obj);
        select(ids.has(obj.id)?set.filter(o=>!unit.includes(o)):[...set,...unit],true);
    }
    function toggleGroup(separate=grouped(list())) {
        const objects=list();
        if(objects.length<2 || locked()) return;
        const group=separate?null:nextGroup();
        picking=false;
        batch(objects.map(o=>({id:o.id,patch:{group}})));
    }
    function duplicate() {
        const objects=list(),all=items();
        if(all.length+objects.length>64 || [...all,...objects].filter(l=>!l.art).length>16)
            return message('Trop de calques pour dupliquer cette sélection.',true);
        const b=envelope(objects),distance=18*ratio();
        const copies=transformSet(objects,b.x+b.w+distance>source().width?-distance:distance,
            b.y+b.h+distance>source().height?-distance:distance);
        const groups=new Map();
        for(const o of copies) if(o.group) {
            if(!groups.has(o.group)) groups.set(o.group,nextGroup()+groups.size);
            o.group=groups.get(o.group);
        }
        layers.addObjects(copies);
        select(items().slice(-copies.length));
    }
    function action(act) {
        if(locked()) return;
        if(act==='duplicate') duplicate();
        if(act==='remove') {
            batch(list().map(o=>({id:o.id,remove:true})));
            choose('select');
        }
    }
    const nudge=(dx,dy)=>save(transformSet(list(),dx,dy));
    multi.onclick=()=>{
        if(locked()) return;
        const active=items().find(l=>l.id===layers.active&&editable(l));
        if(picking && list().length<=1 && !list()[0]?.group) {
            const obj=list()[0];
            if(!obj || obj.art) return choose('select',obj);
        }
        const seed=list().length?list():active && !$('art-handles').hidden?[active]:[];
        select(seed,!picking);
    };
    group.onclick=()=>toggleGroup();
    for(const button of document.querySelectorAll('[data-arrange]')) button.onclick=()=>{
        const [axis,op]=button.dataset.arrange.split('-');
        if(list().length>1) save(arrange(list(),axis,op));
    };
    return {
        clear,render,action,nudge,
        get active() { return list().length>0; },
        get picking() { return picking; },
        selectGroup(obj) { select(peers(items(),obj)); },
        key(e) {
            if(!(e.ctrlKey||e.metaKey)) return false;
            if(e.key.toLowerCase()==='a') { select(items().filter(editable));return true; }
            if(e.key.toLowerCase()==='g' && list().length>1) { toggleGroup(e.shiftKey);return true; }
            return false;
        },
        start(g,e,obj,seed) {
            const extend=e.shiftKey||e.ctrlKey||e.metaKey;
            if(extend && !picking && !ids.size && seed) select([seed],true);
            const corner=e.target.closest('#set-handles')?e.target.dataset.grip:null;
            if(!corner && obj && !ids.has(obj.id)) {
                if(picking || extend) {g.toggle=obj;return true;}
                if(obj.group || !obj.art) select(peers(items(),obj));
                else return false;
            }
            const set=list();
            if(!set.length) return picking;
            const b=envelope(set);
            if(!obj && !corner && (g.start.x<b.x||g.start.x>b.x+b.w||g.start.y<b.y||g.start.y>b.y+b.h)) {
                if(!picking) choose('select');
                return true;
            }
            g.set=set;
            g.handle=corner;
            if((picking||extend) && obj && !corner) g.toggle=obj;
            return true;
        },
        move(g,p,free) {
            if(!g.set) return;
            let dx=p.x-g.start.x,dy=p.y-g.start.y;
            if(!g.transformed && Math.hypot(dx,dy)<ratio()*2) return;
            if(!g.handle) {
                const b=envelope(g.set);
                dx=Math.max(4-b.w-b.x,Math.min(source().width-b.x-4,dx));
                dy=Math.max(4-b.h-b.y,Math.min(source().height-b.y-4,dy));
                ({dx,dy}=guides.snap(g.set,dx,dy,free));
            }
            preview=g.transformed=transformSet(g.set,dx,dy,g.handle);
            frame??=requestAnimationFrame(()=>{
                frame=null;
                compose(preview);
                outline(preview);
            });
        },
        end(g) {
            if(g.transformed) save(g.transformed);
            else if(g.toggle) toggle(g.toggle);
        },
        cancel() {
            if(frame!=null) cancelAnimationFrame(frame);
            frame=null;
            if(preview) {preview=null;compose();outline(list());}
        }
    };
}
