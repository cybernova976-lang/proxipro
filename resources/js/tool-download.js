// File contents, edits, filenames and output stay in the local editor.
// A retry uses the same source identifier, even when the generated PDF has new timestamps.
const panel = document.getElementById('tool-access');
const el = id => document.getElementById('ta-' + id);
const digests = new WeakMap();
const examples = new WeakSet();
export function exampleFile(file) {
    examples.add(file);
    return file;
}
const hex = buffer => Array.from(new Uint8Array(buffer), b => b.toString(16).padStart(2, '0')).join('');

async function identifier(files) {
    const ids = [];
    for (const file of files) {
        if (!digests.has(file)) {
            const bytes = await file.arrayBuffer();
            digests.set(file, hex(await crypto.subtle.digest('SHA-256', bytes)));
        }
        ids.push(digests.get(file));
    }
    const input = new TextEncoder().encode('prokejem:export:1:' + ids.join(':'));
    return hex(await crypto.subtle.digest('SHA-256', input));
}

async function request(url, options = {}) {
    const signal = new AbortController();
    const timeout = setTimeout(() => signal.abort(), 15000);
    try {
        return await fetch(url, {credentials:'same-origin', cache:'no-store', referrerPolicy:'no-referrer',
            signal:signal.signal, ...options, headers:{Accept:'application/json', ...options.headers}});
    } finally { clearTimeout(timeout); }
}

async function refreshSession() {
    const response = await request(panel.dataset.session);
    if (!response.ok) throw new Error('session');
    const info = await response.json();
    panel.dataset.token = info.token;
    panel.dataset.member = info.member ? '1' : '0';
    if (info.member) {
        const identify = document.querySelector('.mast [data-guest-auth], .mast .tool-feed');
        if (identify) {
            const feed = document.createElement('a');
            feed.className = 'secondary tool-feed';
            feed.href = info.feed;
            feed.textContent = info.label;
            identify.replaceWith(feed);
        }
    }
    return info;
}

async function check(body) {
    for (let attempt = 0; attempt < 2; attempt++) {
        const result = await request(panel.dataset.endpoint, {method:'POST', body,
            headers:{'X-CSRF-TOKEN':panel.dataset.token, 'Content-Type':'application/json'}});
        if (result.status === 401) return 'expired';
        if (result.status === 419 && !attempt) {
            const wasMember = panel.dataset.member === '1';
            const state = await refreshSession();
            if (wasMember && !state.member) return 'expired';
            continue;
        }
        if (result.status === 429) return 'limit';
        const {status} = await result.json();
        if (result.ok && ['premium','free','standard','repeat'].includes(status)) return 'allowed';
        if (result.status === 403 && ['login','subscribe'].includes(status)) return status;
        throw new Error('access');
    }
    return 'error';
}

function message(type) {
    const conversion = !['pdf-form', 'pdf-editor'].includes(panel.dataset.tool);
    const reason = conversion
        ? 'Cette conversion dépasse le volume courant. Les petits fichiers restent gratuits dans la limite quotidienne.'
        : 'Le remplissage et la modification de PDF partagent les mêmes téléchargements gratuits.';
    const content = {
        login: ['Un deuxième document offert', 'Créez un compte gratuit ou connectez-vous pour récupérer votre fichier. Aucune carte bancaire demandée. ' + reason],
        expired: ['Reconnectez-vous', 'Votre session a expiré. Votre document est resté ouvert sur votre appareil.'],
        subscribe: ['Continuer avec Premium', 'Vos deux téléchargements offerts ont été utilisés. Choisissez un abonnement pour télécharger ce nouveau document. ' + reason],
        error: ['Votre travail est toujours là', 'Nous ne pouvons pas vérifier votre accès pour le moment. Vérifiez votre connexion et les cookies du site, puis réessayez.'],
        limit: ['Un instant, s’il vous plaît', 'Plusieurs téléchargements se suivent. Patientez une minute et réessayez avec ce même document.'],
        ready: ['Votre fichier est prêt', 'Votre accès a été mis à jour. Vous pouvez reprendre le téléchargement ici.'],
        back: ['Vous êtes connecté', 'Votre document est resté ouvert dans le premier onglet. Revenez-y pour terminer votre téléchargement.'],
    }[type];
    el('title').textContent = content[0];
    el('message').textContent = content[1];
    const signIn = type === 'login' || type === 'expired';
    el('auth').hidden = !signIn;
    el('auth').querySelector('.primary').hidden = type === 'expired';
    el('plans').hidden = type !== 'subscribe';
    const again = el('resume');
    again.classList.toggle('ta-wait', signIn || type === 'subscribe');
    again.classList.toggle('primary', type === 'ready' || type === 'back');
    again.classList.toggle('secondary', type !== 'ready' && type !== 'back');
    again.textContent = type === 'back' ? 'Revenir à mon document' : type === 'ready' ? 'Télécharger mon document'
        : signIn ? 'Je suis connecté, reprendre' : type === 'subscribe' ? 'J’ai activé Premium, reprendre' : 'Réessayer';
    el('hint').textContent = type === 'back' ? 'Sur téléphone, utilisez le sélecteur d’onglets si nécessaire.'
        : 'Gardez cet onglet ouvert. Votre fichier reste sur votre appareil.';
}

function promptAccess(type) {
    message(type);
    return new Promise(resolve => {
        let active = true;
        const refresh = async () => {
            if (document.hidden || !['login', 'expired', 'subscribe'].includes(type)) return;
            try {
                const state = await refreshSession();
                if (active && (state.premium || (type !== 'subscribe' && state.member))) message('ready');
            } catch { /* The retry button also renews the session. */ }
        };
        el('resume').onclick = () => panel.close('retry');
        el('close').onclick = () => panel.close('cancel');
        panel.returnValue = '';
        panel.addEventListener('close', () => {
            active = false;
            window.removeEventListener('focus', refresh);
            document.removeEventListener('visibilitychange', refresh);
            resolve(panel.returnValue === 'retry');
        }, {once:true});
        window.addEventListener('focus', refresh);
        document.addEventListener('visibilitychange', refresh);
        panel.showModal();
    });
}

// Signing in from the header must not replace an in-progress local editor.
if (panel) {
    document.querySelectorAll('.mast [data-guest-auth] a').forEach(link => {
        const href = link.href;
        link.addEventListener('click', () => {
            const editing = !document.getElementById('browse')?.getClientRects().length;
            const url = new URL(href);
            if (editing) url.searchParams.set('reprise', '1');
            link.href = url.href;
            link.target = editing ? '_blank' : '_self';
            link.rel = 'noopener';
            if (editing) {
                window.addEventListener('focus', () => refreshSession().catch(() => {}), {once:true});
            }
        });
    });
}

if (panel && location.hash === '#reprendre-le-document' && panel.dataset.member === '1') {
    history.replaceState(null, '', location.pathname + location.search);
    message('back');
    el('close').onclick = () => panel.close();
    el('resume').onclick = () => { panel.close(); window.close(); };
    panel.showModal();
}

let exporting = false;
export async function allowDownload(files, pages, current = () => true) {
    if (!panel || exporting || !files.length) return false;
    // Only the built-in demonstrations qualify, never a user file with the same name.
    if (files.length === 1 && examples.has(files[0])) return current();
    exporting = true;
    try {
        do {
            let status;
            try {
                const body = JSON.stringify({tool:panel.dataset.tool, fingerprint:await identifier(files), pages});
                if (!current()) return false;
                status = await check(body);
            } catch { status = 'error'; }
            if (!current()) return false;
            if (status === 'allowed') {
                document.dispatchEvent(new Event('tool-export'));
                return true;
            }
            if (!await promptAccess(status)) return false;
        } while (current());
        return false;
    } finally { exporting = false; }
}

export async function downloadCopy(button, files, pages, url, filename) {
    if (button.disabled || !url) return;
    button.disabled = true;
    try {
        const action = button.onclick;
        if (!await allowDownload(files, pages, () => button.onclick === action)) return;
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.append(link);
        link.click();
        link.remove();
    } finally { button.disabled = false; }
}
