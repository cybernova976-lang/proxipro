// Only this tab needs the reference. Never put document names, identifiers,
// credentials or contents in the shared URL.
const key='prokejem.outils.reprise';
const fragment='#reprendre';

export function resumeFromHub(url,tool,id,online) {
    try {
        sessionStorage.setItem(key,JSON.stringify({tool,id,online,time:Date.now()}));
    } catch {
        // Storage blocked: the tool's own list remains usable.
        location.assign(url);
        return;
    }
    location.assign(url+fragment);
}

export function consumeResume(tool) {
    if (location.hash!==fragment) return;
    history.replaceState(history.state,'',location.pathname+location.search);
    try {
        const value=sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
        const item=JSON.parse(value);
        if (item?.tool===tool && Date.now()-item.time<120000 && typeof item.online==='boolean'
            && /^[a-f0-9-]{36}$/i.test(item.id)) return item;
    } catch { /* The list remains available without a hand-off. */ }
}
