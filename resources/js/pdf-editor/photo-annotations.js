import {attachSelection} from './photo-selection.js';
import {attachOptions} from './photo-options.js';
import {tools,arrowStyle,point,variantNames,makeObject,paintObject,handles,caption,hitObject,resizeObject,translateObject,closed} from './photo-vectors.js';
import {bounds} from './photo-stack.js';

const $=id=>document.getElementById(id);
const all=s=>[...document.querySelectorAll(s)];
const clamp=(x,low,high)=>Math.max(low,Math.min(x,high));
const typed=tool=>tool==='bubble'||tool==='step';
const measurement=(name,value)=>value+(name==='zoom'?' ×':['opacity','focus','fillOpacity'].includes(name)?' %':' px');
const favoriteKey=tool=>'prokejem.photo.style.1.'+tool;
function defaults(tool,unit) {
    const color=({highlight:'#ffda32',arrow:'#00b9e8',bubble:'#9bd53d',lens:'#2563eb'})[tool]||'#ed3144';
    return {tool,variant:Object.keys(variantNames(tool))[0],color,ink:tool==='bubble'?'#172041':'#ffffff',glowColor:'#101a35',
        ...(tool==='arrow'?{pattern:'solid'}:{}),...(typed(tool)?{halo:0}:{}),...(tool==='bubble'?{fillOpacity:100}:{}),
        focus:0,gradient:false,endColor:'#6935ec',size:Math.max(1,Math.round(unit*(tool==='arrow'?8:5))),fill:false,number:1,zoom:2.5,
        font:'sans',fontSize:Math.max(6,Math.round(unit*(tool==='bubble'?36:24))),bold:true,italic:false,underline:false,
        align:'center',shadow:['arrow','step','bubble','lens'].includes(tool)?Math.round(unit*8):0,glow:0};
}
// Only reuse style properties, never the object's geometry, text or step number.
function favorite(tool) {
    try {
        const saved=JSON.parse(localStorage.getItem(favoriteKey(tool)));
        if(!saved) return;
        if(tool==='arrow') Object.assign(saved,arrowStyle(saved));
        if(!Object.hasOwn(variantNames(tool),saved.variant)) return;
        const style={variant:saved.variant};
        if(tool==='arrow' && ['solid','dash','dot'].includes(saved.pattern)) style.pattern=saved.pattern;
        if(tool==='bubble' && Number.isFinite(saved.fillOpacity)) style.fillOpacity=clamp(saved.fillOpacity,0,100);
        if(typed(tool) && Number.isFinite(saved.halo)) style.halo=clamp(saved.halo,0,20);
        for(const key of ['color','ink','glowColor']) {
            if(!/^#[a-f0-9]{6}$/i.test(saved[key])) return;
            style[key]=saved[key];
        }
        for(const key of ['font','align']) {
            if(![...document.querySelector('[data-prop="'+key+'"]').options].some(o=>o.value===saved[key])) return;
            style[key]=saved[key];
        }
        for(const key of ['fill','bold','italic','underline']) style[key]=saved[key]===true;
        for(const key of ['size','fontSize','zoom','shadow','glow','opacity']) {
            const field=document.querySelector('[data-prop="'+key+'"]');
            if(!Number.isFinite(saved[key])||saved[key]<+field.min||saved[key]>+field.max) return;
            style[key]=saved[key];
        }
        if(/^#[a-f0-9]{6}$/i.test(saved.endColor)) {
            style.gradient=saved.gradient===true;
            style.endColor=saved.endColor;
        }
        if(Number.isFinite(saved.focus)) style.focus=clamp(saved.focus,0,90);
        return style;
    } catch { return; }
}

export function attachAnnotations({current,commit,locked,layers,message,mode,activate,guides}) {
    const rail=all('[data-annotation]'),actions=all('[data-art-action]'),props=all('[data-prop]');
    const overlay=$('art-handles'),inline=$('art-inline'),input=$('art-text'),menu=$('art-menu');
    const surface=$('photo-surface'),styles=$('art-variants'),panel=$('annotation-settings');
    const options=attachOptions(panel);
    const ctx=document.createElement('canvas').getContext('2d');
    const items=()=>current().stack.items;
    const source=()=>current().page.canvas;
    const active=()=>mode()==='annotate' && !!current();
    const selected=()=>items().find(l=>l.id===id && l.art && l.visible);
    const unit=()=>clamp(Math.max(source().width,source().height)/1150,.35,4.7);
    const ratio=()=>source().width/Math.max(1,surface.getBoundingClientRect().width);
    // Prefer the stroke actually under the pointer. A wide touch target on a
    // nearby arrowhead must not steal a tap on a thinner frame below it.
    function hit(p) {
        const scale=ratio();
        for(const padding of [0,2,5,8]) {
            const found=items().findLast(l=>l.art && hitObject(ctx,l,p,scale*padding));
            if(found) return found;
        }
    }
    const compose=preview=>current().stack.compose(source(),preview);
    let id,tool,cache,clip,vertices=[],draft,range,frame,tap,firstNumber;
    const set=attachSelection({items,source,guides,layers,commit,locked,ratio,compose,choose,sync,message});
    function preset(type) {
        if(!cache[type]) {
            const {opacity=type==='highlight'?42:100,...style}=favorite(type)||{};
            cache[type]={art:{...defaults(type,unit()),...style},opacity:opacity/100};
        }
        return cache[type];
    }
    function nextNumber() {
        const last=items().reduce((latest,l)=>l.art?.tool==='step' && (!latest||l.id>latest.id)?l:latest,null);
        return firstNumber??Math.min(999,1+(last?.art.number||0));
    }
    function handlesFor(layer) {
        overlay.hidden=!layer;
        if(!layer) { overlay.replaceChildren();return; }
        const {width:w,height:h}=source();
        // Leave room between touch targets on a small bubble.
        const b=bounds(layer),scale=ratio();
        const nodes=handles(layer).filter(({key})=>{
            if(key.length===1 && 'nsew'.includes(key) && Math.min(b.w,b.h)/scale<46) return false;
            if(key==='n'||key==='s') return b.w/scale>=64;
            if(key==='w'||key==='e') return b.h/scale>=64;
            return true;
        }).map(handle=>{
            const p=point(layer.matrix,handle);
            const el=document.createElement('span');
            el.dataset.grip=handle.key;
            el.style.left=p.x/w*100+'%';el.style.top=p.y/h*100+'%';
            el.title=handle.key==='pin'?'Déplacer la cible':'Ajuster la forme';
            return el;
        });
        if(!['arrow','line'].includes(layer.art.tool)) {
            const box=document.createElement('i');
            Object.assign(box.style,{left:b.x/w*100+'%',top:b.y/h*100+'%',width:b.w/w*100+'%',height:b.h/h*100+'%'});
            nodes.unshift(box);
        }
        overlay.replaceChildren(...nodes);
    }
    // When the user has chosen an ink color explicitly, keep it.
    function contrast(color) {
        const [r,g,b]=color.match(/[0-9a-f]{2}/ig).map(v=>parseInt(v,16));
        return r*.299+g*.587+b*.114>150?'#172041':'#ffffff';
    }
    function gallery(art) {
        const variants=Object.entries(variantNames(art.tool));
        styles.hidden=variants.length<2 || art.tool==='highlight';
        if(styles.hidden) return;
        if(styles.dataset.tool!==art.tool) {
            styles.dataset.tool=art.tool;
            styles.replaceChildren(...variants.map(([variant,title])=>{
                const b=document.createElement('button'),c=document.createElement('canvas');
                c.width=152;c.height=76;
                b.dataset.variant=variant;
                b.append(c,title);
                b.onclick=()=>{
                    if(art.tool!=='bubble') return applyStyle({variant});
                    const current=selected()?.art||preset('bubble').art;
                    const ink=variant==='outline'?'#172041':current.variant==='outline'?contrast(current.color):current.ink;
                    applyStyle({variant,ink});
                };
                return b;
            }));
        }
        for(const b of styles.children) {
            const variant=b.dataset.variant,c=b.firstChild,g=c.getContext('2d');
            b.setAttribute('aria-pressed',String(variant===art.variant));
            g.clearRect(0,0,c.width,c.height);g.save();
            const style={...art,variant,focus:0,size:6,shadow:3,glow:0,halo:0,fillOpacity:100,fontSize:23,
                ink:variant==='outline'?'#172041':contrast(art.color)};
            const a={x:21,y:54},z={x:131,y:21};
            const sample=makeObject(style,a,z,[a,z,{x:91,y:56},{x:64,y:43}],.3);
            if(art.tool==='arrow'||art.tool==='line') sample.art.points=sample.art.points.slice(0,2);
            if(art.tool==='brace'||art.tool==='step'||art.tool==='lens') Object.assign(sample,{w:52,h:51,matrix:[1,0,0,1,50,9]});
            if(art.tool==='lens') sample.art.points=[{x:73,y:57}];
            if(art.tool==='bubble') sample.text='Aa';
            g.transform(...sample.matrix);
            paintObject(g,sample);
            g.restore();
        }
    }
    function fields(layer) {
        const {opacity}=layer,t=layer.art.tool;
        const art=t==='arrow'?{...layer.art,...arrowStyle(layer.art)}:layer.art;
        const values={focus:0,fillOpacity:100,halo:0,gradient:false,endColor:'#6935ec',...art,opacity:Math.round(opacity*100)};
        if(input.value!==(layer.text||'')) input.value=layer.text||'';
        $('art-step').hidden=t!=='step';
        input.disabled=!layer.id;
        input.placeholder=layer.id?'Écrivez ici':'Placez l’objet sur la photo pour écrire';
        $('art-caption').hidden=$('art-ink').hidden=$('art-glow').hidden=!typed(t);
        $('art-halo').hidden=!typed(t);
        $('art-glow-color').hidden=!typed(t)||!(art.glow||art.halo);
        $('art-fillOpacity').hidden=t!=='bubble';
        $('art-color-name').textContent=t==='bubble'?(art.variant==='outline'?'Contour':'Fond'):'Couleur';
        $('art-pattern').hidden=t!=='arrow';
        for(const b of all('[data-pattern]')) b.setAttribute('aria-pressed',String(b.dataset.pattern===art.pattern));
        $('art-focus').hidden=!['rect','ellipse'].includes(t);
        $('art-gradient').hidden=!['arrow','line','rect','ellipse','triangle','polygon','highlight','brace'].includes(t);
        $('art-end').hidden=!values.gradient;
        $('art-fill').hidden=!closed(t);
        $('art-zoom').hidden=t!=='lens';
        $('art-size').hidden=['highlight','step'].includes(t)||(t==='bubble'&&art.variant!=='outline')||(closed(t)&&art.fill);
        for(const field of props) {
            const k=field.dataset.prop;
            if(field.type==='checkbox') field.checked=values[k];
            else if(String(values[k])!==field.value) field.value=values[k];
            if(field.type==='range') field.parentNode.querySelector('output').textContent=measurement(k,values[k]);
        }
        for(const b of all('[data-flag]')) b.setAttribute('aria-pressed',String(art[b.dataset.flag]));
        for(const b of all('[data-art-color]')) b.setAttribute('aria-pressed',String(b.dataset.artColor===art.color));
        gallery(art);
    }
    function sync() {
        if(!active()) return;
        const obj=selected(),t=obj?.art.tool || tool;
        const enabled=t!=='select';
        for(const b of rail) b.setAttribute('aria-pressed',String(b.dataset.annotation===t));
        $('art-title').textContent=tools[t]||'Annotations';
        $('art-options').hidden=$('art-favorite').hidden=!enabled;
        $('art-help').textContent='Touchez une annotation pour la modifier ou choisissez un outil.';
        $('art-help').hidden=enabled;
        $('art-finish').hidden=!vertices.length;
        $('art-finish').disabled=vertices.length<3;
        $('art-properties').disabled=!enabled;
        const index=items().indexOf(obj);
        for(const b of actions) {
            const act=b.dataset.artAction;
            b.hidden=act==='edit' && (!obj || !typed(t));
            b.disabled=act==='paste'?!clip:!obj||(act==='front'&&index===items().length-1)||(act==='back'&&index===0);
        }
        if(enabled) {
            const layer=obj||preset(t);
            if(!obj && t==='step') layer.art.number=nextNumber();
            fields(layer);
            $('art-restore').hidden=!favorite(t);
        }
        $('instruction').textContent=vertices.length?'Touchez chaque sommet puis le premier point pour fermer le polygone.':
            obj?({bubble:'Double-cliquez pour écrire. La poignée orange déplace la pointe.',
                lens:'Déplacez la poignée orange sur le détail à agrandir. Glissez la loupe pour la placer.',
                step:'Touchez ailleurs pour numéroter l’étape suivante. Ajoutez un commentaire dans Style.'}[t]||
                'Glissez l’objet pour le déplacer et ses poignées pour le modifier.') :
            ({select:'Touchez un objet pour le déplacer ou choisissez une annotation.',
              step:'Touchez la photo pour placer le numéro '+nextNumber()+'.',
              polygon:'Touchez les sommets du polygone, puis revenez au premier.',
              lens:'Touchez le détail à agrandir, puis placez la loupe.',
              bubble:'Touchez la photo ou tracez une bulle, puis écrivez dedans.'}[t]||
            'Glissez sur la photo pour tracer. Touchez une annotation pour la modifier.');
        $('art-nudge').hidden=!obj;
        handlesFor(obj);
        set.render();
    }
    function patch(update) {
        if(!locked() && selected()) commit({layerChange:{id,patch:update}});
    }
    function applyStyle(delta,remember=true) {
        const obj=selected(),base=obj||preset(tool);
        const {opacity=Math.round(base.opacity*100),...props}=delta;
        const art={focus:0,endColor:'#6935ec',gradient:false,...base.art,...props};
        if(base.art.tool==='arrow' && base.art.variant==='dash') Object.assign(art,arrowStyle(base.art),props);
        const style={art,opacity:opacity/100};
        if(remember) cache[art.tool]={...style,art:{...art,points:[]}};
        if(obj) patch(style);
        else {
            if(props.number) firstNumber=props.number;
            sync();
        }
    }
    for(const field of props) {
        const k=field.dataset.prop;
        const value=()=>field.type==='checkbox'?field.checked:['number','range'].includes(field.type)?field.valueAsNumber:field.value;
        if(['range','color'].includes(field.type)) field.oninput=()=>{
            const obj=selected();
            if(field.type==='range') field.parentNode.querySelector('output').textContent=measurement(k,value());
            if(!obj) return;
            range=true;
            compose(k==='opacity'?{...obj,opacity:value()/100}:{...obj,art:{...obj.art,[k]:value()}});
        };
        field.onchange=()=>{
            range=false;
            if(field.type==='number' && (!Number.isInteger(value())||!field.validity.valid)) return sync();
            applyStyle({[k]:value()});
        };
    }
    for(const b of all('[data-flag]')) b.onclick=()=>applyStyle({[b.dataset.flag]:b.getAttribute('aria-pressed')!=='true'});
    for(const b of all('[data-art-color]')) b.onclick=()=>{
        const color=b.dataset.artColor,art=selected()?.art||preset(tool).art;
        const auto = art.tool==='bubble' && art.variant!=='outline' && art.ink===contrast(art.color);
        applyStyle(auto?{color,ink:contrast(color)}:{color});
    };
    for(const b of all('[data-pattern]')) b.onclick=()=>applyStyle({pattern:b.dataset.pattern});
    $('art-default').onclick=()=>{
        const t=selected()?.art.tool||tool;
        const {number,...style}=defaults(t,unit());
        applyStyle({...style,opacity:t==='highlight'?42:100});
    };
    $('art-favorite').onclick=()=>{
        const {art,opacity}=selected() || preset(tool);
        const {points,tool:t,number,...style}=art;
        try {
            localStorage.setItem(favoriteKey(t),JSON.stringify({...style,opacity:Math.round(opacity*100)}));
            $('art-restore').hidden=false;
            $('art-status').textContent='Style mémorisé sur cet appareil.';
        } catch { $('art-status').textContent='Ce navigateur ne permet pas de mémoriser le style.'; }
    };
    $('art-restore').onclick=()=>{
        const saved=favorite(selected()?.art.tool||tool);
        if(saved) {
            const {number,...style}=defaults(selected()?.art.tool||tool,unit());
            applyStyle({...style,...saved});
        }
    };
    function togglePanel(open) {
        $('art-properties').setAttribute('aria-expanded',String(open));
        panel.classList.toggle('expanded',open);
        if(open && matchMedia('(max-width:820px)').matches) {
            const inspector=panel.closest('.inspector');
            inspector.scrollTop=0;
            inspector.scrollIntoView({block:'nearest'});
        }
    }
    $('art-done').onclick=()=>togglePanel(false);
    $('art-properties').onclick=()=>togglePanel(!panel.classList.contains('expanded'));
    function editCaption() {
        const obj=selected();
        if(!obj || !typed(obj.art.tool)) return;
        if(obj.art.tool==='step') {
            togglePanel(true);
            input.focus();
            input.select();
            return;
        }
        inline.value=obj.text;
        inline.hidden=false;
        placeInput();
        inline.focus({preventScroll:true});
        inline.select();
    }
    function placeInput() {
        if(inline.hidden) return;
        const obj=active()&&selected();
        if(!obj || obj.art.tool!=='bubble') { inline.hidden=true;return; }
        const {art,w,h,matrix:[a,b,c,d,x,y]}=obj,r=ratio();
        const {size,leading,lines,weight,style,family,pad}=caption(ctx,obj.text,art,w,h);
        Object.assign(inline.style,{width:w+'px',height:h+'px',transformOrigin:'0 0',
            transform:'matrix('+[a/r,b/r,c/r,d/r,x/r,y/r].join(',')+')',
            padding:Math.max(0,(h-lines.length*leading)/2)+'px '+pad+'px 0',
            font:style+' '+weight+' '+size+'px/'+leading+'px '+family,textAlign:art.align,
            textDecoration:art.underline?'underline':'none',color:art.ink,
            background:art.variant==='outline'?'#ffffff':art.color,
            borderRadius:art.variant==='round'?Math.min(w,h)*.18+'px':'0'});
    }
    new ResizeObserver(placeInput).observe(surface);
    function write(value) {
        const obj=selected();
        if(!obj) return;
        const data={text:value};
        if(obj.art.tool==='step') {
            const w=value?Math.min(8192,Math.max(obj.w,obj.h*4)):obj.h;
            data.w=w;
        }
        patch(data);
        placeInput();
    }
    inline.oninput=()=>write(inline.value);
    inline.onblur=()=>{inline.hidden=true;};
    inline.onkeydown=e=>{
        if(e.isComposing) return;
        if(e.key==='Escape'||(e.key==='Enter'&&!e.shiftKey)) {
            e.preventDefault();e.stopPropagation();inline.blur();$('scroll').focus({preventScroll:true});
        }
    };
    input.oninput=()=>write(input.value);
    function discard() {
        if(frame!=null) cancelAnimationFrame(frame);
        frame=null;
        if(draft||range||vertices.length) compose();
        draft=range=null;
        vertices=[];
        menu.hidden=inline.hidden=overlay.hidden=true;
    }
    function choose(t,object) {
        discard();
        set.clear();
        if(object?.group && items().some(o=>o!==object&&o.visible&&o.group===object.group)) return set.selectGroup(object);
        panel.closest('.inspector').scrollTop=0;
        tool=t;id=object?.id;
        if(object) layers.select(id);
        $('art-status').textContent='';
        togglePanel(false);
        sync();
    }
    function add(item) {
        if(items().length>=64) {
            message('Les 64 calques sont utilisés. Retirez un objet pour continuer.',true);
            return;
        }
        layers.addObject(item);
        if(item.art.tool==='step') firstNumber=null;
        if(active()) choose(item.art.tool==='step'?'step':'select',items().at(-1));
        return true;
    }
    function duplicate(obj) {
        const delta=Math.round(24*unit()),b=bounds(obj);
        const dx=b.x+b.w+delta>source().width?-delta:delta,dy=b.y+b.h+delta>source().height?-delta:delta;
        const item={...obj,...translateObject(obj,dx,dy,false)};
        if(item.art.tool==='step') item.art={...obj.art,number:nextNumber()};
        add(item);
    }
    function action(act) {
        if(!active()||locked()) return;
        menu.hidden=true;
        const obj=selected();
        if(act==='paste' && clip) return duplicate(clip);
        if(set.active) return set.action(act);
        if(!obj) return;
        if(act==='copy') { clip=obj;sync();return; }
        if(act==='duplicate') return duplicate(obj);
        if(act==='edit') return editCaption();
        if(act==='remove') {
            commit({layerChange:{id,remove:true}});
            return choose('select');
        }
        const shift=act==='front'?1:-1;
        if(items()[items().indexOf(obj)+shift]) commit({layerChange:{id,shift}});
    }
    actions.forEach(b=>b.onclick=()=>action(b.dataset.artAction));
    $('art-restart').onclick=()=>{firstNumber=1;choose('step');};
    rail.forEach(b=>b.onclick=()=>{
        if(activate()) choose(b.dataset.annotation);
    });
    document.addEventListener('pointerdown',e=>{
        if(!menu.contains(e.target)) menu.hidden=true;
        if(e.target!==inline && !inline.hidden) inline.blur();
    },true);
    surface.oncontextmenu=e=>{
        if(!active()||locked()) return;
        const r=surface.getBoundingClientRect();
        const obj=hit({x:(e.clientX-r.left)*ratio(),y:(e.clientY-r.top)*ratio()});
        if(!obj && !clip) return;
        e.preventDefault();
        choose('select',obj);
        menu.hidden=false;
        menu.style.left=clamp(e.clientX,4,innerWidth-menu.offsetWidth-5)+'px';
        menu.style.top=clamp(e.clientY,4,innerHeight-menu.offsetHeight-5)+'px';
    };
    function polygon() {
        if(vertices.length<3) return;
        const shape=makeObject(preset('polygon').art,null,null,vertices);
        discard();
        add({...shape,opacity:preset('polygon').opacity});
    }
    $('art-finish').onclick=polygon;
    function vertex(p) {
        if(vertices.length>=3 && Math.hypot(vertices[0].x-p.x,vertices[0].y-p.y)<ratio()*14) return polygon();
        vertices.push(p);
        if(vertices.length===48) return polygon();
        const item=makeObject(preset('polygon').art,null,null,vertices);
        compose({...item,id:-1});
        sync();
        handlesFor(item);
    }
    function create(a,b,t) {
        const {width:w,height:h}=source(),u=unit();
        const {art,opacity}=preset(t);
        const click=Math.hypot(a.x-b.x,a.y-b.y)<ratio()*4;
        if(click && !['lens','step','bubble'].includes(t)) return;
        const target=a;
        if(click || t==='step') {
            const size=t==='step'?clamp(click?58*u:Math.hypot(a.x-b.x,a.y-b.y),18*u,280*u):180*u;
            const W=Math.min(w,t==='bubble'?365*u:size),H=Math.min(h,t==='bubble'?124*u:size);
            let x=a.x-W/2,y=a.y-H/2;
            if(t==='lens') x=a.x+(a.x>w/2?-W-46*u:46*u);
            a={x:clamp(x,0,w-W),y:clamp(y,0,h-H)};
            b={x:a.x+W,y:a.y+H};
        }
        const item=makeObject(art,a,b,null,u);
        if(t==='step') item.art.number=nextNumber();
        if(t==='lens'&&click) item.art.points=[{x:target.x-a.x,y:target.y-a.y}];
        if(['lens','bubble'].includes(t)) {
            const pin=item.art.points[0];
            const x=item.matrix[4],y=item.matrix[5];
            if(y+pin.y>h) pin.y=-Math.min(55*u,y);
            pin.x=clamp(pin.x,-x,w-x);
        }
        return {...item,opacity};
    }
    function move(g,p,shift,free) {
        if(g.collective) return set.move(g,p,free);
        if(tool==='polygon'&&!g.object) return;
        let dx=p.x-g.start.x,dy=p.y-g.start.y;
        if(Math.hypot(dx,dy)<ratio()*2 && !g.moved) return;
        g.moved=true;
        if(g.object) {
            const obj=g.object;
            const b=bounds(obj);
            if(!g.handle) ({dx,dy}=guides.snap([obj],dx,dy,free));
            dx=clamp(dx,Math.min(0,4-b.x-b.w),Math.max(0,source().width-4-b.x));
            dy=clamp(dy,Math.min(0,4-b.y-b.h),Math.max(0,source().height-4-b.y));
            // Keep the offset between the actual grip and the contact point.
            const target=g.offset?{x:p.x+g.offset.x,y:p.y+g.offset.y}:p;
            g.patch=g.handle?resizeObject(obj,g.handle,target):translateObject(obj,dx,dy);
            draft={...obj,...g.patch};
        } else if(tool!=='select') {
            if(shift && ['line','arrow'].includes(tool)) {
                if(Math.abs(dx)>Math.abs(dy)) p.y=g.start.y;
                else p.x=g.start.x;
            } else if(shift && closed(tool)) {
                const d=Math.min(Math.abs(dx),Math.abs(dy));
                p={x:g.start.x+Math.sign(dx)*d,y:g.start.y+Math.sign(dy)*d};
            }
            g.item=create(g.start,p,tool);
            draft=g.item?{...g.item,id:-1}:null;
        } else return;
        frame??=requestAnimationFrame(()=>{
            frame=null;
            compose(draft);
            handlesFor(draft);
        });
    }
    window.addEventListener('blur',()=>{clip=null;});
    $('photo-copy').addEventListener('click',()=>{clip=null;});
    for(const b of all('[data-nudge]')) b.onclick=()=>{
        if(set.active) return set.nudge(...b.dataset.nudge.split(',').map(d=>Number(d)*Number($('art-increment').value)));
        const obj=selected();
        if(obj) patch(translateObject(obj,...b.dataset.nudge.split(',').map(d=>Number(d)*Number($('art-increment').value))));
    };
    function key(e) {
        if(!active()||e.target.closest('input,textarea,select,[contenteditable=true],dialog')||e.altKey) return;
        const obj=selected();
        if(set.key(e)) {e.preventDefault();return true;}
        if(e.ctrlKey||e.metaKey) {
            const op=({c:'copy',d:'duplicate',v:'paste'})[e.key.toLowerCase()];
            if(!op || (op==='paste'?!clip:(!obj && !(set.active&&op==='duplicate')))) return;
            e.preventDefault();action(op);return true;
        }
        if(e.key==='Enter' && vertices.length>=3) {e.preventDefault();polygon();return true;}
        if(!obj && !set.active) return;
        if(['Backspace','Delete'].includes(e.key)) { e.preventDefault();action('remove');return true; }
        const arrow={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];
        if(arrow) {
            e.preventDefault();
            const delta=arrow.map(x=>x*(e.shiftKey?10:1));
            if(set.active) set.nudge(...delta);
            else patch(translateObject(obj,...delta));
            return true;
        }
    }
    return {
        init() { set.clear();cache={};tool='select';id=clip=tap=firstNumber=null;vertices=[]; },
        enter() {
            panel.hidden=$('annotation-actions').hidden=false;
            choose('select',items().find(l=>l.id===layers.active&&l.visible&&l.art));
        },
        leave() {
            options.dock();
            set.clear();
            discard();
            panel.hidden=$('annotation-actions').hidden=true;
            rail.forEach(b=>b.setAttribute('aria-pressed','false'));
        },
        sync,key,
        get pending() { return !!vertices.length; },
        escape() { choose('select'); },
        fromMark({tool:t,color,fill,size,opacity,points:[a,b]}) {
            const art={...defaults(t,unit()),variant:t==='arrow'?'open':'plain',color,fill:closed(t)&&fill,size,shadow:0};
            add({...makeObject(art,a,b),opacity});
        },
        start(g,e) {
            if(tool==='polygon') return;
            const key=e.target.dataset.grip;
            menu.hidden=true;
            // An explicit drawing tool may start on top of existing artwork.
            // While numbering, count taps outside the actual badge as new
            // steps even if a large touch handle surrounds the previous one.
            let obj;
            if(key) obj=selected();
            else if(tool==='select') obj=hit(g.start);
            if(tool==='select' || (e.shiftKey && selected())) {
                if(key && selected()) obj=selected();
                if(!obj && (set.picking||set.active||e.shiftKey||e.ctrlKey||e.metaKey)) {
                    obj=items().findLast(l=>!l.art&&l.kind!=='draw'&&layers.hit(l,g.start));
                }
                if(set.start(g,e,obj,selected())) { g.collective=true;return; }
            }
            else if(!key && tool==='step' && id!=null) {
                obj=items().findLast(l=>l.art?.tool==='step' && hitObject(ctx,l,g.start,0));
            }
            if(key && obj && tool==='step') g.nextTap=!hitObject(ctx,obj,g.start,0);
            if(obj) {
                if(obj.id!==id) choose('select',obj);
                g.object=obj;
                g.handle=key;
                if(key && e.pointerType==='touch') {
                    const grip=point(obj.matrix,handles(obj).find(h=>h.key===key));
                    g.offset={x:grip.x-g.start.x,y:grip.y-g.start.y};
                }
            } else if(id!=null) choose(tool==='step'?'step':'select');
        },
        move,
        cancel() {
            set.cancel();
            if(frame!=null) cancelAnimationFrame(frame);
            frame=null;
            if(draft) { draft=null;compose();handlesFor(selected()); }
        },
        end(g) {
            if(g.collective) return set.end(g);
            if(g.object && (!g.nextTap||g.moved)) {
                if(g.patch) return patch(g.patch);
                if(tap?.id===id && performance.now()-tap.time<450) editCaption();
                tap={id,time:performance.now()};
                return;
            }
            if(tool==='polygon') return vertex(g.start);
            if(tool==='select') return;
            const item=g.item||create(g.start,g.start,tool);
            if(item && add(item) && item.art.tool==='bubble') editCaption();
        },
    };
}
