import {encodeImage} from '../image-export.js';
import {photoPixels} from './output.js';

const $ = id => document.getElementById('project-'+id);
const entry = /^#(creation|publier)-([1-9]\d*)$/;
const errors = {
    401:'Identifiez-vous pour continuer.',
    403:'Votre compte ne permet pas cette publication. Vérifiez la visibilité de votre profil.',
    404:'Cette création ou cette annonce est introuvable sur votre compte.',
    409:'La version enregistrée a changé. Rouvrez-la ou utilisez « Enregistrer une nouvelle copie » pour garder votre travail.',
    413:'Ce projet est trop volumineux. Réduisez les dimensions ou le nombre d’images.',
    419:'Votre session a expiré. Reconnectez-vous pour continuer.',
    429:'Trop de tentatives rapprochées. Réessayez dans une minute.',
};

async function request(path, options={}, image=false) {
    let response;
    try {
        response=await fetch(path,{...options,cache:'no-store',credentials:'same-origin',mode:'same-origin',
            headers:{Accept:'application/json',...options.headers}});
    } catch {
        throw new Error('Connexion interrompue. Vérifiez votre accès à Internet et réessayez.');
    }
    if (!response.ok || response.redirected) {
        const status=response.redirected ? 401 : response.status;
        const data=status===422 ? await response.json().catch(()=>null) : null;
        const detail=data?.errors && Object.values(data.errors).flat()[0];
        throw Object.assign(new Error(detail || errors[status] || 'Opération indisponible. Réessayez dans un instant.'),{status});
    }
    return image ? response.blob() : response.json();
}

function preview(canvas,{base,ink},max) {
    const factor=Math.min(1,max/Math.max(base.width,base.height));
    canvas.width=Math.max(1,Math.round(base.width*factor));
    canvas.height=Math.max(1,Math.round(base.height*factor));
    const ctx=canvas.getContext('2d');
    ctx.fillStyle='white';
    ctx.fillRect(0,0,canvas.width,canvas.height);
    ctx.imageSmoothingQuality='high';
    ctx.drawImage(base,0,0,canvas.width,canvas.height);
    if (ink?.width) ctx.drawImage(ink,0,0,canvas.width,canvas.height);
}

async function serialize(snapshot, name, revision) {
    const body=new FormData();
    body.set('revision',revision);
    body.set('name',name);
    let bytes=0, pixels=0;
    async function add(key,source) {
        pixels+=source.width*source.height;
        if (pixels>64000000) throw new Error(errors[413]);
        const png=await encodeImage(source,'png');
        bytes+=png.size;
        if (bytes>64*1024*1024) throw new Error(errors[413]);
        body.set('images['+key+']',png,key+'.png');
    }
    await add('base',snapshot.base);
    const layers=[];
    for (const [index,{image,...props}] of snapshot.layers.entries()) {
        if (image) {
            props.asset='layer'+index;
            await add(props.asset,image);
        }
        layers.push(props);
    }
    body.set('manifest',JSON.stringify({format:1,layers}));
    const flat=document.createElement('canvas');
    try {
        preview(flat,snapshot,2400);
        let jpeg=await encodeImage(flat,'jpg',.94);
        if (jpeg.size>5*1024*1024) jpeg=await encodeImage(flat,'jpg',.80);
        if (jpeg.size>5*1024*1024) throw new Error(errors[413]);
        body.set('render',jpeg,'creation.jpg');
    } finally { flat.width=flat.height=0; }
    return body;
}

async function loadCanvas(path) {
    const blob=await request(path,{},true);
    const url=URL.createObjectURL(blob);
    try {
        const image=new Image();
        image.src=url;
        await image.decode();
        const canvas=document.createElement('canvas');
        canvas.width=image.naturalWidth;
        canvas.height=image.naturalHeight;
        canvas.getContext('2d').drawImage(image,0,0);
        return canvas;
    } catch {
        throw new Error('Un calque ne peut pas être ouvert. Votre création enregistrée reste intacte.');
    } finally { URL.revokeObjectURL(url); }
}

export function attachProjects({snapshot, restore, saved, message}) {
    const dialog=$('dialog'), library=dialog.dataset.library;
    const target=$('target'), input=$('name'), confirm=$('confirm');
    let current, work, account, publishing, sending=false, generation=0;

    function feedback(text='',error=false) {
        const status=$('status');
        status.textContent=text;
        status.hidden=!text;
        status.classList.toggle('error',error);
        if (text && dialog.open) status.scrollIntoView({block:'nearest'});
    }

    function destination() {
        const t=account.targets;
        const ad=t.ads.find(row=>target.value==='ad:'+row.id);
        const profile=target.value==='profile';
        const creating=target.value.startsWith('new:');
        $('caption-row').hidden=!profile;
        $('profile').hidden=!t.provider || (t.profile && !t.full);
        $('guidance').textContent=creating
            ? 'Le visuel sera joint au formulaire. Vous pourrez le retirer avant de valider l’annonce.'
            : (profile ? (t.replace ? 'Cette image remplacera votre précédente réalisation issue de ce projet.'
                : 'Cette image sera visible dans les réalisations de votre profil public.')
                : (ad?.replace ? 'Votre précédent visuel sera remplacé.' : 'Cette image deviendra la photo principale.')
                    +(ad?.limited ? ' La visibilité reste limitée aux professionnels concernés.' : ' Les autres photos seront conservées.'));
        if (!t.profile || t.full) {
            $('guidance').textContent+=' '+(!t.provider ? 'La galerie du profil est réservée aux prestataires.'
                : t.full ? 'Votre galerie de profil est complète.' : 'Activez votre profil public pour y publier.');
        }
        confirm.textContent=creating ? 'Préparer mon annonce' : profile ? 'Publier sur mon profil' : 'Publier sur cette annonce';
    }

    function populate() {
        const t=account.targets;
        target.replaceChildren();
        const add=(name,value,disabled=false)=>{
            const option=new Option(name,value);
            option.disabled=disabled;
            target.add(option);
        };
        if (t.profile) add(t.full ? 'Profil · galerie complète' : 'Mon profil · Réalisations','profile',t.full);
        for (const ad of t.ads) add('Annonce · '+ad.title+(ad.full ? ' (complète)' : ''),'ad:'+ad.id,ad.full);
        if (t.offer) add('Nouvelle annonce · proposer mes services','new:offre');
        add('Nouvelle annonce · faire une demande','new:demande');
        target.value=[...target.options].find(option=>!option.disabled).value;
        destination();
    }

    async function identify() {
        const ticket=++generation;
        feedback('Vérification de votre compte…');
        try {
            const session=await request(library+'/session'+(current ? '?project='+current.id : ''));
            if (ticket!==generation) return;
            const expected=current?.owner || Number(dialog.dataset.owner);
            if (expected && expected!==session.id) throw new Error('Le compte connecté a changé. Reconnectez-vous au compte d’origine.');
            account=session;
            $('user').textContent='Espace de '+session.name;
            $('account').hidden=true;
            $('form').hidden=false;
            $('fork-row').hidden=publishing || !current;
            $('destinations').hidden=!publishing;
            $('note').textContent=publishing
                ? 'Le projet sera enregistré en privé. Seule l’image visible ci-contre sera partagée, sur fond blanc pour les parties transparentes.'
                : 'Vos calques, même masqués, seront conservés en privé sur Prokejem. Les retouches du fond et les corrections « Texte et logo » sont intégrées au fond. L’historique d’annulation reste sur cet appareil.';
            if (publishing) populate();
            else confirm.textContent='Enregistrer dans mon espace';
            feedback();
        } catch (e) {
            if (ticket!==generation) return;
            $('account').hidden=false;
            feedback(e.status===401 ? '' : e.message,true);
        }
    }

    function open(publish) {
        if (dialog.open) return;
        const data=snapshot();
        if (!data) return;
        try {
            const base=data.corrections.length ? photoPixels(data.page,data.corrections) : data.page.canvas;
            work={...data,base};
            preview($('preview'),work,420);
            const n=data.layers.length;
            $('summary').textContent=base.width+' × '+base.height+' px · '+n+(n>1?' calques':' calque');
            publishing=publish;
            $('title').textContent=publish ? 'Publier ma création' : 'Enregistrer ma création';
            input.value=current?.name || data.name.slice(0,100) || 'Ma création';
            $('caption').value='';
            $('fork').checked=false;
            $('done').hidden=$('account').hidden=$('form').hidden=true;
            account=null;
            dialog.showModal();
            identify();
        } catch {
            message('Impossible de préparer cette création. Vérifiez vos modifications.',true);
        }
    }

    function setBusy(busy) {
        sending=busy;
        $('form').inert=busy;
        $('close').disabled=confirm.disabled=busy;
        $('library').hidden=busy;
    }

    async function submit() {
        if (sending || !account || !work) return;
        const name=input.value.trim();
        if (!name) {
            input.focus();
            feedback('Donnez un nom à votre création.',true);
            return;
        }
        const headers={'X-CSRF-TOKEN':account.token};
        const previous=$('fork').checked ? null : current;
        let stored=false;
        setBusy(true);
        try {
            if (!publishing || !previous || previous.name!==name || work.log!==previous.log) {
                feedback('Enregistrement des calques…');
                const body=await serialize(work,name,previous?.revision || 0);
                const result=await request(library+(previous ? '/'+previous.id : ''),{method:'POST',headers,body});
                current={...result,owner:account.id,log:work.log};
                window.history.replaceState(null,'','#creation-'+current.id);
                saved(current.name);
                $('fork').checked=false;
            }
            stored=true;
            if (publishing && target.value.startsWith('new:')) {
                const url=new URL(dialog.dataset.create);
                url.searchParams.set('creation',current.id);
                url.searchParams.set('revision',current.revision);
                url.searchParams.set('type',target.value.split(':')[1]);
                window.location.assign(url);
                return;
            }
            if (publishing) {
                feedback('Publication de votre visuel…');
                const [kind,value]=target.value.split(':');
                const payload={target:kind,revision:current.revision};
                if (kind==='ad') payload.ad=Number(value);
                if (kind==='profile') payload.caption=$('caption').value.trim();
                const result=await request(library+'/'+current.id+'/publish',{method:'POST',
                    headers:{...headers,'Content-Type':'application/json'},body:JSON.stringify(payload)});
                $('view').href=result.url;
                $('view').textContent=kind==='profile' ? 'Voir mon profil' : 'Voir mon annonce';
                feedback('Visuel publié. Les calques restent privés. Modifiez le projet et republiez-le pour mettre à jour cette image.');
            } else {
                $('view').href=library;
                $('view').textContent='Voir mes créations';
                feedback('Création enregistrée dans votre Espace Pro avec ses calques.');
            }
            $('form').hidden=true;
            $('done').hidden=false;
            $('continue').focus();
        } catch (e) {
            if (e.status===401 || e.status===419) {
                $('form').hidden=true;
                $('account').hidden=false;
            }
            feedback((stored ? 'Projet enregistré. ' : '')+e.message,true);
        } finally { setBusy(false); }
    }

    async function reopen(match) {
        const intro=document.getElementById('intro-editor'), notice=document.getElementById('notice');
        intro.inert=true;
        notice.hidden=false;
        notice.textContent='Ouverture de la création et de ses calques…';
        try {
            const path=library+'/'+match[2];
            const project=await request(path);
            if (project.manifest?.format!==1) throw new Error('Version de création incompatible.');
            const root=path+'/'+project.revision+'/';
            const layers=project.manifest.layers;
            // Keep the entire revision together. Limit simultaneous decodes on
            // mobile while avoiding a round-trip waterfall for each bitmap.
            const queue=layers.filter(layer=>layer.asset);
            async function loadNext() {
                while(queue.length) {
                    const layer=queue.shift();
                    layer.image=await loadCanvas(root+layer.asset);
                    delete layer.asset;
                }
            }
            const [base]=await Promise.all([loadCanvas(root+'base'),loadNext(),loadNext()]);
            const log=restore(base,layers,project.name);
            current={id:project.id,owner:project.owner,name:project.name,revision:project.revision,log};
            notice.hidden=true;
            if (match[1]==='publier') open(true);
        } catch (e) {
            notice.textContent=e.message;
        } finally { intro.inert=false; }
    }

    target.onchange=destination;
    confirm.onclick=submit;
    $('refresh').onclick=identify;
    $('continue').onclick=$('close').onclick=()=>dialog.close();
    dialog.oncancel=e=>{ if (sending) e.preventDefault(); };
    dialog.onclose=()=>{
        ++generation;
        if (work && work.base!==work.page.canvas) work.base.width=work.base.height=0;
        work=account=null;
        $('preview').width=$('preview').height=0;
    };
    document.getElementById('save-project').onclick=()=>open(false);
    document.getElementById('publish-project').onclick=()=>open(true);
    const match=entry.exec(location.hash);
    if (match) reopen(match);
    return {
        close() {
            current=null;
            if (entry.test(location.hash)) window.history.replaceState(null,'',location.pathname+location.search);
        },
    };
}
