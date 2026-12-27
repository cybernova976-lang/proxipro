// The server supplies a fresh session identity and CSRF token. Bind each
// transfer to that identity and to the revision that was actually opened.
const base=document.getElementById('pf-account')?.dataset.api;
const partSize=1024*1024;
const mediaIds=new WeakMap();

async function call(account,row,path='',method='GET',body=null,binary=false,api=account?.api || base) {
    const headers={Accept:'application/json'};
    if (account) {
        headers['X-Form-Owner']=account.owner;
        headers['X-CSRF-TOKEN']=account.token;
    }
    if (row) headers['X-Form-Revision']=row.revision;
    if (body && !(body instanceof FormData)) {
        headers['Content-Type']='application/json';
        body=JSON.stringify(body);
    }
    const response=await fetch(api+(row ? '/'+row.id : '')+path,{
        method,headers,body,credentials:'same-origin',mode:'same-origin',redirect:'error',cache:'no-store',
        signal:AbortSignal.timeout(60000),
    });
    if (!response.ok) {
        const err=new Error('sync');
        err.status=response.status;
        throw err;
    }
    return binary ? response.blob() : response.json();
}
export async function accountList(api=base) {
    const account=await call(null,null,'','GET',null,false,api);
    return {...account,api};
}
export async function onlineThumbnail(account,row) {
    const {thumbnail,size}=await call(account,row,'/apercu');
    if (thumbnail) return thumbnail;
    // Older drafts had no thumbnail. Don't fetch large scans on a mobile home page.
    if (size>0 && size<=2*partSize && !navigator.connection?.saveData) {
        return call(account,row,'/pieces/source','GET',null,true);
    }
}
export const removeOnline=(account,row)=>call(account,row,'','DELETE');
export function syncMessage(err) {
    switch (err.status) {
        case 401: case 419: return 'Session expirée. Reconnectez-vous puis réessayez.';
        case 403: return 'Compte différent ou accès refusé. Reconnectez-vous au compte d’origine.';
        case 404: return 'Brouillon supprimé ou expiré. Vous pouvez enregistrer une nouvelle copie.';
        case 409: return 'Version plus récente sur un autre appareil. Vos modifications restent ici.';
        case 413: return 'Le document et ses images dépassent la limite de transfert. Téléchargez le PDF.';
        case 422: return 'Vérifiez le fichier et la limite de 10 brouillons par compte.';
        case 429: return 'Trop de transferts. Réessayez dans une minute.';
        default: return 'Synchronisation interrompue. Vérifiez votre connexion et réessayez.';
    }
}

async function upload(account,row,asset,blob) {
    for (let offset=0;offset<blob.size;offset+=partSize) {
        const form=new FormData();
        form.set('asset',asset);
        form.set('part',offset/partSize);
        form.set('chunk',blob.slice(offset,offset+partSize),'part.bin');
        await call(account,row,'/pieces','POST',form);
    }
}

export async function saveOnline(session,{position,state,thumbnail}) {
    const {account,file,row}=session;
    const assets={source:file.size}, marks=[];
    for (const mark of state.marks) {
        if (!(mark.value instanceof Blob)) {marks.push(mark);continue;}
        const blob=mark.value;
        if (!mediaIds.has(blob)) mediaIds.set(blob,crypto.randomUUID());
        const id=mediaIds.get(blob);
        if (!session.assets[id]) await upload(account,row,id,blob);
        assets[id]=blob.size;
        marks.push({...mark,value:id});
    }
    const payload=JSON.stringify({version:1,position,assets,marks,values:[...state.values],
        colors:[...state.colors],formats:[...state.formats]});
    const result=await call(account,row,'','POST',{payload,thumbnail});
    Object.assign(session,{row:{...result,thumbnail},assets,position:JSON.stringify(position)});
}

export async function createOnline(account,{file,count,state,position,thumbnail}) {
    const row=await call(account,null,'','POST',{name:file.name,pages:count});
    const session={row,file,account,assets:{}};
    try {
        await upload(account,row,'source',file);
        await saveOnline(session,{position,state,thumbnail});
        return session;
    } catch (error) {
        // Revision zero cannot delete a committed draft, even if its response was lost.
        await removeOnline(account,row).catch(()=>{});
        throw error;
    }
}

export async function readOnline(account,item) {
    const {payload,...row}=await call(account,item);
    if (payload.version!==1) throw new Error('version');
    async function download(asset) {
        const blob=await call(account,row,'/pieces/'+asset,'GET',null,true);
        if (blob.size!==payload.assets[asset]) throw new Error('incomplete');
        return blob;
    }
    const source=await download('source');
    const file=new File([source],row.name);
    const {values,colors,formats,marks,position,assets}=payload;
    for (const m of marks) {
        if (!['photo','sign','edit','fallback'].includes(m.type) || m.value===true) continue;
        const id=m.value;
        const image=await download(id);
        mediaIds.set(image,id);
        m.value=image;
    }
    return {account,assets,file,row:{...row,...position},position:JSON.stringify(position),
        state:{values:new Map(values),colors:new Map(colors),formats:new Map(formats),marks}};
}
