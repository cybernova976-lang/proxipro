// The hub and the two editors must use the same databases, expiry and access rules.
const lifetime=7*24*60*60*1000;
const stores=['list','files','answers'];

export function localDrafts(tool,owner) {
    const name=tool==='pdf-editor' ? 'prokejem-editeur-pdf' : 'prokejem-formulaires';
    const visible=row=>!row.owner || row.owner===owner;
    let connection;
    function database() {
        if (!connection) connection=new Promise((resolve,reject)=>{
            const request=indexedDB.open(name,1);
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
                    else if (visible(row)) rows.push(row);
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
                if ((request.result && !visible(request.result)) || (request.result?.revision ?? 0)!==row.revision) return tx.abort();
                write(store);
            };
        });
    }
    async function read(id) {
        const data={};
        await transaction('readonly',store=>{
            for (const name of stores) {
                const request=store(name).get(id);
                request.onsuccess=()=>{data[name]=request.result;};
            }
        });
        if (!data.list || !visible(data.list) || !data.files || !data.answers || Date.now()-data.list.time>=lifetime) throw new Error('missing');
        return {row:data.list,file:data.files,state:data.answers};
    }
    return {list,read,update,erase};
}
