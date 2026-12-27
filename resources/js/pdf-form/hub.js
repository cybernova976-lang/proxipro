import {localDrafts} from './local-drafts.js';
import {accountList,onlineThumbnail} from './sync.js';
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
    const button=entry.querySelector('button');
    button.classList.toggle('is-editor',tool.key==='pdf-editor');
    button.querySelector('.work-kind').textContent=tool.label;
    const name=button.querySelector('strong');
    name.textContent=name.title=row.name;
    button.querySelector('.work-position').textContent='Page '+(row.page+1)+' sur '+row.count+' · '+date.format(row.time);
    const where=button.querySelector('.work-where');
    where.textContent=account?'Synchronisé':'Ce navigateur';
    where.classList.toggle('is-synced',!!account);
    button.onclick=()=>resumeFromHub(tool.url,tool.key,row.id,!!account);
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
    const key=({row,tool,account})=>[tool.key,!!account,row.id,row.revision].join(':');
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

async function refresh() {
    const current=++sequence;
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
        rows.push(...items);
        documents=rows.sort((a,b)=>b.row.time-a.row.time);
        render();
    }));
    if (current===sequence && !rows.length) {documents=[];render();}
}
function clear() {
    sequence++;
    documents=[];
    render();
}
window.addEventListener('pagehide',clear);
window.addEventListener('pageshow',event=>{if (event.persisted) refresh();});
document.addEventListener('visibilitychange',()=>{if (!document.hidden) refresh();});
refresh();
