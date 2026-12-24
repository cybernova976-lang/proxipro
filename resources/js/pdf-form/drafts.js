import {accountList,createOnline,readOnline,removeOnline,saveOnline,syncMessage} from './sync.js';

// Local drafts live in this browser profile. File bytes are copied once, so a
// draft is independent of the file picker and of the file's original path.
const editor=document.getElementById('pf-account')?.dataset.tool==='pdf-editor';
const namespace=editor ? 'prokejem.editeur-pdf.' : 'prokejem.formulaire.';
const lifetime=7*24*60*60*1000;
const stores=['list','files','answers'];
let connection;
function database() {
    if (!connection) connection=new Promise((resolve,reject)=>{
        const request=indexedDB.open(editor ? 'prokejem-editeur-pdf' : 'prokejem-formulaires',1);
        request.onupgradeneeded=()=>stores.forEach(name=>request.result.createObjectStore(name));
        request.onerror=request.onblocked=()=>reject(new Error('storage'));
        request.onsuccess=()=>{
            const db=request.result;
            db.onversionchange=()=>{db.close();connection=null;};
            resolve(db);
        };
    });
    return connection;
}
async function transaction(mode,work) {
    const db=await database();
    return new Promise((resolve,reject)=>{
        const tx=db.transaction(stores,mode);
        const store=name=>tx.objectStore(name);
        tx.oncomplete=()=>resolve();
        tx.onabort=()=>reject(tx.error || new Error('conflict'));
        try {work(store,tx);} catch (err) {tx.abort();reject(err);}
    });
}
function erase(store,id) {
    for (const name of stores) store(name).delete(id);
}
async function list() {
    let rows=[];
    await transaction('readwrite',store=>{
        const request=store('list').getAll();
        request.onsuccess=()=>{
            for (const row of request.result) {
                if (Date.now()-row.time>=lifetime) erase(store,row.id);
                else rows.push(row);
            }
        };
    });
    return rows.sort((a,b)=>b.time-a.time);
}
// Avoid overwriting a newer draft or resurrecting one deleted in another tab.
async function update(row,write) {
    await transaction('readwrite',(store,tx)=>{
        const request=store('list').get(row.id);
        request.onsuccess=()=>{
            if ((request.result?.revision ?? 0)!==row.revision) return tx.abort();
            write(store);
        };
    });
}
const images=new WeakMap();
async function serialize(state) {
    const marks=await Promise.all(state.marks.filter(m=>m.value).map(async m=>{
        const image=m.value;
        if (!(image instanceof HTMLCanvasElement)) return m;
        if (!images.has(image)) images.set(image,new Promise((resolve,reject)=>
            image.toBlob(blob=>blob ? resolve(blob) : reject(new Error('image')),'image/png')));
        return {...m,value:await images.get(image)};
    }));
    return {...state,marks};
}
async function read(id) {
    const data={};
    await transaction('readonly',store=>{
        for (const name of stores) {
            const request=store(name).get(id);
            request.onsuccess=()=>{data[name]=request.result;};
        }
    });
    if (!data.list || !data.files || !data.answers || Date.now()-data.list.time>=lifetime) throw new Error('missing');
    return {row:data.list,file:data.files,state:data.answers};
}
async function restoreImages(state) {
    for (const mark of state.marks) {
        if (!(mark.value instanceof Blob)) continue;
        const bitmap=await createImageBitmap(mark.value);
        const canvas=document.createElement('canvas');
        canvas.width=bitmap.width;
        canvas.height=bitmap.height;
        canvas.getContext('2d').drawImage(bitmap,0,0);
        bitmap.close();
        images.set(canvas,Promise.resolve(mark.value));
        mark.value=canvas;
    }
}

export function formDrafts(ui,{snapshot,resume,pause,notify}) {
    const auto=ui('auto'), status=ui('save-status'), dialog=ui('storage-dialog');
    const preference=namespace+'sauvegarde';
    let session, timer, present=false, switching=false;
    const accountBox=ui('account'), accountInfo=ui('account-info');
    let member=accountBox.dataset.member==='1';
    const returnKey=namespace+'retour';
    try {auto.checked=localStorage.getItem(preference)!=='off';} catch {}
    function preferenceChanged() {
        try {localStorage.setItem(preference,auto.checked?'on':'off');} catch {}
    }
    auto.onchange=preferenceChanged;
    function report(code,text) {
        if (status.dataset.state===code && status.textContent===text) return;
        status.dataset.state=code;
        status.textContent=text;
    }
    function controls() {
        ui('pause').hidden=!session;
        ui('storage-options').hidden=!!session?.account;
        ui('sync').textContent=session?.account ? session.failed ? 'Résoudre' : 'Mon compte' : 'Synchroniser';
        if (!session) report('off','Sauvegarde désactivée');
    }
    function confirm(title,description,label,action) {
        ui('storage-title').textContent=title;
        ui('storage-description').textContent=description;
        const button=ui('storage-confirm');
        button.textContent=label;
        button.onclick=async()=>{
            dialog.close();
            try {await action();}
            catch {notify('Impossible de modifier ce brouillon. Vérifiez le stockage du navigateur et les autres onglets.');}
        };
        dialog.showModal();
    }
    ui('storage-cancel').onclick=()=>dialog.close();
    function renderRows(container,rows,account=null) {
        container.replaceChildren();
        for (const row of rows) {
                const item=document.createElement('div'), label=document.createElement('strong');
                label.textContent=row.name;
                const detail=document.createElement('small');
                const date=new Date(row.time).toLocaleString('fr-FR',{dateStyle:'short',timeStyle:'short'});
                detail.textContent='Page '+(row.page+1)+' sur '+row.count+' · '+date;
                label.append(detail);
                const open=document.createElement('button'), remove=document.createElement('button');
                open.type=remove.type='button';
                open.className='primary';
                open.textContent='Reprendre';
                remove.textContent='Supprimer';
                open.onclick=async()=>{
                    if (present || switching) return;
                    switching=true;
                    open.disabled=true;
                    try {
                        const draft=account ? await readOnline(account,row) : await read(row.id);
                        await restoreImages(draft.state);
                        if (!present) await resume(draft);
                    } catch (e) {
                        notify(account ? syncMessage(e) : 'Brouillon expiré ou illisible. Votre fichier d’origine reste intact.');
                        refresh();
                    } finally {open.disabled=switching=false;}
                };
                remove.onclick=()=>confirm('Supprimer ce brouillon ?',row.name+' et son contenu seront effacés '+(account ? 'du compte sur tous vos appareils.' : 'de ce navigateur.')+' Le fichier d’origine restera intact.','Supprimer',async()=>{
                    if (account) {
                        try {await removeOnline(account,row);} catch (err) {notify(syncMessage(err));}
                    } else await update(row,store=>erase(store,row.id));
                    await refresh();
                });
                item.append(label,open,remove);
                container.append(item);
        }
    }
    let refreshId=0;
    async function refreshOnline() {
        const id=++refreshId;
        const container=ui('online-list');
        container.replaceChildren();
        if (!member) return;
        try {
            const account=await accountList();
            if (id!==refreshId) return;
            accountInfo.textContent=account.name+' · '+(account.items.length ? 'Reprenez la dernière version enregistrée sur votre compte.' : 'Choisissez « Synchroniser » dans votre document pour le retrouver ici.');
            renderRows(container,account.items,account);
        } catch (err) {
            if (id!==refreshId) return;
            if (err.status===401) {
                member=false;
                ui('account-refresh').textContent='Se connecter';
            }
            accountInfo.textContent=syncMessage(err);
        }
    }
    async function refresh() {
        refreshOnline();
        try {
            const rows=await list();
            renderRows(ui('draft-list'),rows);
            ui('drafts').hidden=!rows.length;
        } catch {
            ui('storage-hint').textContent='Stockage indisponible. Téléchargez votre copie avant de fermer cette page.';
        }
    }

    function signIn() {
        const login=ui('login-dialog');
        const separate=present && (!session || session.failed || session.account);
        ui('login-info').textContent=separate
            ? 'Connectez-vous dans le nouvel onglet. Revenez ensuite ici et choisissez à nouveau la synchronisation.'
            : 'Connectez-vous ou créez votre compte. Vous reviendrez ici pour choisir le document à synchroniser. Aucun fichier ne sera envoyé avant confirmation.';
        for (const link of login.querySelectorAll('a')) {
            link.target=separate ? '_blank' : '_self';
            link.rel='noopener';
            link.onclick=async event=>{
                login.close();
                if (!present || separate) return;
                event.preventDefault();
                await save();
                if (!session || session.failed) return;
                try {sessionStorage.setItem(returnKey,session.row.id);} catch {}
                location.assign(link.href);
            };
        }
        login.showModal();
    }
    ui('login-cancel').onclick=()=>ui('login-dialog').close();
    ui('account-refresh').onclick=()=>member ? refreshOnline() : signIn();

    async function transfer(account) {
        if (switching || !present) return;
        switching=true;
        ui('work').inert=true;
        const old=session;
        try {
            await save();
            const data=snapshot();
            report('busy','Envoi au compte en cours…');
            const remote=await createOnline(account,{...data,state:await serialize(data.state)});
            if (old && !old.account && !old.conflict) {
                try {await discard();}
                catch {notify('Copie synchronisée. Le brouillon local a changé et reste disponible dans ce navigateur.');}
            }
            member=true;
            ui('account-refresh').textContent='Actualiser';
            session={...remote,saved:data.state};
            controls();
            synced(session);
        } catch (err) {
            report('error',syncMessage(err));
        } finally {switching=ui('work').inert=false;}
    }

    function synced(s) {
        const time=new Date(s.row.time).toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'});
        report('saved',(s.account ? '✓ Synchronisé à ' : '✓ Enregistré ici à ')+time);
    }
    ui('sync').onclick=async()=>{
        const old=session;
        let account;
        try {account=await accountList();}
        catch (err) {
            if (err.status===401) signIn();
            else notify(syncMessage(err));
            return;
        }
        if (session!==old || !present || dialog.open) return;
        if (old?.account) {
            if (account.owner!==old.account.owner) return notify('Reconnectez-vous au compte d’origine pour continuer.');
            old.account=account;
            if (old.conflict) return confirm('Conserver les deux versions ?',
                'Une autre version existe ou le brouillon a été supprimé. Cette copie sera enregistrée séparément sur le compte de '+account.name+'.',
                'Créer une copie',()=>transfer(account));
            if (old.failed) return save();
            return confirm('Synchronisation active',
                'Ce document est enregistré sur le compte de '+account.name+'. Utilisez « Pause » pour le reprendre sur un autre appareil. Pour supprimer la copie du compte, choisissez « Supprimer » dans la liste des brouillons synchronisés.',
                'Faire une pause',()=>ui('pause').click());
        }
        confirm('Synchroniser avec '+account.name+' ?',
            'Le fichier, vos modifications, les images et les signatures seront envoyés à Prokejem et chiffrés sur le serveur. Après le premier enregistrement, le brouillon du compte remplacera la copie locale. Les modifications seront synchronisées automatiquement. Connexion requise, expiration après 7 jours sans modification.',
            'Synchroniser',()=>transfer(account));
    };

    async function persist(s) {
        // Keep only the most recent pending edit while the previous transaction
        // commits. A position change alone never rewrites the PDF or the images.
        try {
            while (s.pending && !s.stopped) {
                const {state,position}=s.pending;
                s.pending=null;
                if (s.account) {
                    if (s.saved!==state || s.position!==JSON.stringify(position)) {
                        await saveOnline(s,{position,state:await serialize(state)});
                        s.saved=state;
                    }
                    s.failed=false;
                    continue;
                }
                const row={...s.row,...position,time:Date.now(),revision:s.row.revision+1};
                if (!s.row.revision && !s.original) {
                    s.original=new File([await s.file.arrayBuffer()],s.file.name,{type:s.file.type});
                }
                const answers=s.saved===state ? null : await serialize(state);
                if (s.stopped) break;
                await update(s.row,store=>{
                    if (s.original) store('files').add(s.original,row.id);
                    if (answers) store('answers').put(answers,row.id);
                    store('list').put(row,row.id);
                });
                s.row=row;
                s.original=null;
                s.saved=state;
                s.failed=false;
            }
            if (session===s && !s.stopped && snapshot()?.state===s.saved) {synced(s);controls();}
        } catch (e) {
            s.failed=true;
            if (s.account) {
                s.conflict=[404,409].includes(e.status);
                if (session===s) {report('error',syncMessage(e));controls();}
                return;
            }
            s.conflict=e.message==='conflict';
            if (session===s) report('error',s.conflict
                ? 'Brouillon modifié ou effacé ailleurs. Ouvrez « Sauvegarde » pour créer une copie.'
                : 'Sauvegarde impossible. Téléchargez votre PDF avant de quitter.');
        } finally {s.writing=null;}
    }
    function save() {
        clearTimeout(timer);
        const s=session;
        if (!s || s.stopped || s.conflict || (switching && s.account)) return;
        const data=snapshot();
        if (!data) return;
        s.pending=data;
        if (!s.writing) {
            report('busy',s.account ? 'Synchronisation…' : 'Enregistrement…');
            // Even a no-op save must release the queue after assigning the promise.
            s.writing=Promise.resolve().then(()=>persist(s));
        }
        return s.writing;
    }
    function moved() {
        clearTimeout(timer);
        if (session && !session.conflict) timer=setTimeout(save,session.account ? 650 : 180);
    }
    ui('scroll').addEventListener('scroll',moved,{passive:true});
    document.addEventListener('visibilitychange',()=>{
        if (document.hidden) {
            if (!session?.account || !session.failed) save();
        } else if (!present) refresh();
    });
    window.addEventListener('pagehide',()=>{if (!session?.account) save();});
    window.addEventListener('online',()=>{if (session?.account && session.failed) save();});
    window.addEventListener('pageshow',()=>{if (!present) refresh();});
    function start(draft) {
        present=true;
        const {file,count}=snapshot();
        if (draft?.account) {
            session={file,row:draft.row,saved:draft.state,account:draft.account,assets:draft.assets,position:JSON.stringify(snapshot().position)};
            synced(session);
        } else if (draft || auto.checked) {
            session={file,row:draft?.row || {id:crypto.randomUUID(),revision:0,name:file.name,count},saved:draft?.state};
            save();
        }
        controls();
    }
    async function discard() {
        const s=session;
        if (!s) return;
        s.stopped=true;
        await s.writing;
        try {
            if (s.account) {
                if (!s.conflict) await removeOnline(s.account,s.row);
            } else if (s.row.revision && !s.conflict) await update(s.row,store=>erase(store,s.row.id));
            session=null;
            controls();
        } catch (err) {
            s.stopped=false;
            if (err.message==='conflict') save();
            throw err;
        }
    }
    function stop() {
        clearTimeout(timer);
        session=null;
        present=false;
        refresh();
    }
    ui('pause').onclick=async()=>{
        const s=session;
        if (!s) return;
        await save();
        if (session===s && !s.failed && !s.stopped && s.saved===snapshot()?.state) pause();
    };
    ui('storage-options').onclick=()=>{
        if (session?.conflict) confirm('Conserver cette version ?',
            'Le brouillon a changé dans un autre onglet. Vous pouvez enregistrer vos modifications dans un nouveau brouillon indépendant.',
            'Créer une copie',()=>{auto.checked=true;preferenceChanged();start();});
        else if (session) confirm('Sauvegarde automatique active',
            'Le brouillon reste accessible sans compte à toute personne utilisant ce navigateur. Il expire après 7 jours d’inactivité. Désactiver la sauvegarde efface le brouillon de ce document et garde le travail ouvert.',
            'Désactiver et effacer',async()=>{
                await discard();
                auto.checked=false;
                preferenceChanged();
            });
        else confirm('Activer la sauvegarde automatique ?',
            'Le fichier, vos modifications, les images et les signatures seront accessibles pendant 7 jours dans ce navigateur, sans compte. Évitez cette option sur un appareil partagé.',
            'Activer',()=>{auto.checked=true;preferenceChanged();start();});
    };
    async function afterLogin() {
        if (!member) return;
        let id;
        try {
            id=sessionStorage.getItem(returnKey);
            sessionStorage.removeItem(returnKey);
        } catch {return;}
        if (!id) return;
        try {
            const draft=await read(id);
            await restoreImages(draft.state);
            if (present) return;
            await resume(draft);
            if (session?.row.id===id) ui('sync').click();
        } catch {notify('Reprenez votre brouillon local pour le synchroniser.');}
    }
    function changed() {
        if (!session?.account) return save();
        if (session.writing && !session.conflict) session.pending=snapshot();
        if (!session.failed) report('busy','Synchronisation…');
        moved();
    }
    refresh();
    afterLogin();
    return {start,save,changed,moved,stop,discard,active:()=>!!session,online:()=>!!session?.account,
        saved:state=>!!session && session.saved===state && !session.failed && !session.pending};
}
