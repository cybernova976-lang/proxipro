import {localDrafts} from './local-drafts.js';
import {accountList,onlineThumbnail,removeOnline} from './sync.js';
import {resumeFromHub} from './resume.js';

const $=id=>document.getElementById('work-'+id);
const hub=$('resume'), list=$('list'), more=$('more'), toggle=$('toggle');
const {owner,formUrl,formApi,editorUrl,editorApi}=hub.dataset;
const tools=[
    {key:'pdf-form',label:'Formulaire PDF',url:formUrl,api:formApi},
    {key:'pdf-editor',label:'Modification PDF',url:editorUrl,api:editorApi},
];
for (const tool of tools) tool.local=localDrafts(tool.key,owner);
const privacyKey='prokejem.outils.masquer-brouillons';
const date=new Intl.DateTimeFormat('fr-FR',{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'});
const key=({row,tool,account})=>[tool.key,!!account,row.id,row.revision].join(':');
const position=row=>'Page '+(row.page+1)+' sur '+row.count+' · '+date.format(row.time);
let concealed=false, expanded=false, documents=[], sequence=0;
try {concealed=localStorage.getItem(privacyKey)==='1';} catch {}

// Only the first opening of older drafts needs PDF.js. No OCR or PDF export
// is required on the home page.
async function legacyPreview(file,index) {
    const {Reader}=await import('../pdf-word/reader.js');
    const reader=new Reader();
    try {
        await reader.open(file);
        const {canvas}=await reader.thumbnail(index);
        return canvas.toDataURL('image/jpeg',.78);
    } finally {reader.close();}
}
async function showPreview(card,{row,account,tool}) {
    if (!card.isConnected) return;
    try {
        let src=account ? await onlineThumbnail(account,row) : row.thumbnail;
        if (!account && !src) src=(await tool.local.read(row.id)).file;
        if (src instanceof Blob && card.isConnected) src=await legacyPreview(src,row.page);
        if (!card.isConnected || typeof src!=='string' || !src.startsWith('data:image/jpeg;base64,')) return;
        const image=card.querySelector('img');
        image.src=src;
        await image.decode();
        card.querySelector('svg').setAttribute('hidden','');
        image.hidden=false;
    } catch { /* A missing preview must never prevent reopening a document. */ }
}
// Render only visible cards and use at most one legacy PDF reader at once.
let pending=Promise.resolve();
const previews=new WeakMap();
const observer=new IntersectionObserver(entries=>{
    for (const {target,isIntersecting} of entries) {
        if (!isIntersecting || !target.isConnected) continue;
        observer.unobserve(target);
        pending=pending.then(()=>showPreview(target,previews.get(target)));
    }
},{rootMargin:'120px'});

function cardFor(item) {
    const {row,tool,account}=item;
    const entry=$('template').content.firstElementChild.cloneNode(true);
    const button=entry.querySelector('.work-card');
    button.classList.toggle('is-editor',tool.key==='pdf-editor');
    button.querySelector('.work-kind').textContent=tool.label;
    const name=button.querySelector('strong');
    name.textContent=name.title=row.name;
    button.querySelector('.work-position').textContent=position(row);
    const where=button.querySelector('.work-where');
    where.textContent=account?'Synchronisé':'Ce navigateur';
    where.classList.toggle('is-synced',!!account);
    button.onclick=()=>resumeFromHub(tool.url,tool.key,row.id,!!account);
    const remove=entry.querySelector('.work-delete');
    remove.title='Supprimer le brouillon';
    remove.setAttribute('aria-label','Supprimer le brouillon '+row.name+' · '+tool.label+' · '+where.textContent);
    remove.onclick=()=>askRemoval(item);
    previews.set(button,item);
    observer.observe(button);
    return entry;
}

function render() {
    hub.hidden=!documents.length;
    $('content').hidden=concealed;
    toggle.setAttribute('aria-expanded',String(!concealed));
    toggle.querySelector('span').textContent=concealed?'Afficher':'Masquer';
    if (concealed || !documents.length) {
        observer.disconnect();
        list.replaceChildren();
        return;
    }
    const columns=getComputedStyle(list).gridTemplateColumns.split(' ').length;
    const limit=Math.max(2,columns);
    // Keep the existing buttons, focus and previews while the second tool
    // loads, the window changes size, or the user expands the list.
    const existing=new Map(Array.from(list.children,li=>[key(previews.get(li.firstElementChild)),li]));
    const visible=documents.slice(0,expanded?documents.length:limit);
    visible.forEach((item,index)=>{
        const li=existing.get(key(item)) || cardFor(item);
        if (list.children[index]!==li) list.insertBefore(li,list.children[index] || null);
    });
    while (list.children.length>visible.length) {
        observer.unobserve(list.lastElementChild.firstElementChild);
        list.lastElementChild.remove();
    }
    more.hidden=documents.length<=limit;
    more.setAttribute('aria-expanded',String(expanded));
    more.textContent=expanded?'Voir moins':'Voir tous les brouillons ('+documents.length+')';
}
toggle.onclick=()=>{
    concealed=!concealed;
    try {localStorage.setItem(privacyKey,concealed?'1':'0');} catch {}
    render();
};
more.onclick=()=>{expanded=!expanded;render();};
for (const query of ['(max-width:1099px)','(max-width:739px)']) {
    matchMedia(query).addEventListener('change',render);
}

const dialog=$('dialog'), cancel=$('cancel'), confirm=$('confirm'), error=$('error');
let chosen=null, deleting=false, noticeTimer;
const removedDuringRefresh=new Set();
function askRemoval(item) {
    if (deleting || dialog.open) return;
    chosen=item;
    const {row,tool,account}=item;
    $('filename').textContent=row.name;
    $('detail').textContent=tool.label+' · '+position(row);
    $('scope').textContent=account
        ? 'Ce brouillon sera définitivement supprimé de votre compte sur tous vos appareils.'
        : 'Ce brouillon sera définitivement supprimé de ce navigateur.';
    error.hidden=true;
    cancel.textContent='Annuler';
    confirm.hidden=false;
    dialog.showModal();
}
cancel.onclick=()=>dialog.close();
dialog.oncancel=event=>{if (deleting) event.preventDefault();};
dialog.onclose=()=>{
    if (dialog.open) return;
    chosen=null;
    $('filename').textContent=$('detail').textContent='';
};
confirm.onclick=async()=>{
    if (!chosen || deleting) return;
    // Keep the exact revision the user saw, even if a refresh or an edit on
    // another device has replaced the card since the dialog opened.
    const item=chosen, {row,tool,account}=item;
    deleting=cancel.disabled=confirm.disabled=true;
    confirm.textContent='Suppression…';
    try {
        if (account) await removeOnline(account,row);
        else await tool.local.update(row,store=>tool.local.erase(store,row.id));
    } catch (err) {
        if (!dialog.open) return;
        const conflict=err.status===409 || err.message==='conflict';
        error.textContent=conflict ? 'Ce brouillon a changé ou a déjà été supprimé. Vérifiez la liste avant de réessayer.'
            : err.status===404 ? 'Ce brouillon a déjà été supprimé ou a expiré.'
            : [401,403,419].includes(err.status) ? 'Reconnectez-vous au compte d’origine pour supprimer ce brouillon.'
            : account ? 'Suppression non confirmée. Vérifiez votre connexion et actualisez la page.'
            : 'Suppression impossible. Vérifiez le stockage de votre navigateur.';
        error.hidden=false;
        confirm.hidden=true;
        cancel.textContent='Fermer';
        if (conflict || err.status===404) refresh();
        return;
    } finally {
        deleting=cancel.disabled=confirm.disabled=false;
        confirm.textContent='Supprimer';
        if (!error.hidden) cancel.focus();
    }
    if (!dialog.open) return;
    dialog.close();
    removedDuringRefresh.add(key(item));
    const index=documents.findIndex(doc=>key(doc)===key(item));
    if (index>=0) documents.splice(index,1);
    render();
    const next=list.children[index] || list.lastElementChild;
    (next?.firstElementChild || document.querySelector('.tool-shortcuts a'))?.focus({preventScroll:true});
    $('status').textContent='Brouillon supprimé.';
    clearTimeout(noticeTimer);
    noticeTimer=setTimeout(()=>{$('status').textContent='';},3500);
};

async function refresh() {
    const current=++sequence;
    removedDuringRefresh.clear();
    const requests=tools.map(async tool=>(await tool.local.list()).map(row=>({row,tool})));
    if (owner) for (const tool of tools) {
        requests.push(accountList(tool.api).then(account=>{
            if (String(account.owner)!==owner) {
                if (current===sequence) clear();
                return [];
            }
            return account.items.map(row=>({row,account,tool}));
        }).catch(error=>{
            if ([401,403].includes(error.status) && current===sequence) clear();
            return [];
        }));
    }
    // A slow connection cannot hold up local work or prevent it from opening.
    const rows=[];
    await Promise.allSettled(requests.map(async request=>{
        const items=await request;
        if (current!==sequence || !items.length) return;
        // A list requested before a deletion can arrive after it succeeds.
        rows.push(...items.filter(item=>!removedDuringRefresh.has(key(item))));
        documents=rows.sort((a,b)=>b.row.time-a.row.time);
        render();
    }));
    if (current===sequence && !rows.length) {documents=[];render();}
}
function clear() {
    sequence++;
    dialog.close();
    $('status').textContent='';
    documents=[];
    render();
}
window.addEventListener('pagehide',clear);
window.addEventListener('pageshow',event=>{if (event.persisted) refresh();});
document.addEventListener('visibilitychange',()=>{if (!document.hidden) refresh();});
refresh();
