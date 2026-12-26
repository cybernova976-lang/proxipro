(() => {
    'use strict';
    const panel = document.getElementById('alertes-mobiles');
    const form = panel?.querySelector('form');
    if (!form) return;
    const find = selector => panel.querySelector(selector);
    const feedback = find('[data-mobile-feedback]');
    const enable = find('[data-mobile-enable]');
    const test = find('[data-mobile-test]');
    const state = find('[data-push-state]');
    const factor = form.elements.factor;
    const scope = '/securite/alertes-push/';
    const active = panel.dataset.active === '1';
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const supported = window.isSecureContext && 'serviceWorker' in navigator &&
        'PushManager' in window && 'Notification' in window;
    const denied = 'Notifications bloquées. Dans les réglages de votre navigateur et du téléphone, autorisez les notifications de Prokejem, puis actualisez cette page.';
    let pending = null;
    let busy = false;

    function say(text, error = false) {
        feedback.hidden = !text;
        feedback.textContent = text;
        feedback.classList.toggle('text-danger', error);
    }
    function lock(value) {
        busy = value;
        panel.querySelectorAll('button').forEach(button => { button.disabled = value; });
    }
    function confirmChange(data, prompt) {
        pending = data;
        factor.value = '';
        find('[data-confirm-text]').textContent = prompt;
        form.hidden = false;
        say('');
        factor.focus();
    }
    async function request(data) {
        const response = await fetch(panel.dataset.endpoint, {
            method: 'POST', credentials: 'same-origin', mode: 'same-origin', cache: 'no-store', redirect: 'error',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value},
            body: JSON.stringify(data)
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            if (response.status === 429) throw new Error('Trop de demandes. Patientez une minute.');
            if (result.status === 'expired') throw new Error('Autorisation expirée. Actualisez cette page pour réactiver les notifications.');
            if (result.status === 'failed') throw new Error('Envoi du test non confirmé. Vérifiez les autorisations de cet appareil.');
            const validation = Object.values(result.errors || {}).flat()[0];
            throw new Error(validation || 'Demande non confirmée. Actualisez la page et vérifiez votre connexion.');
        }
        return result;
    }
    async function worker() {
        const registration = await navigator.serviceWorker.register('/security-push-worker.js', {scope});
        if (!registration.active) {
            const installing = registration.installing || registration.waiting;
            if (!installing) throw new Error();
            await new Promise((resolve, reject) => {
                const timer = setTimeout(reject, 15000);
                const ready = () => {
                    if (installing.state === 'activated' || installing.state === 'redundant') {
                        clearTimeout(timer);
                        installing.removeEventListener('statechange', ready);
                        installing.state === 'activated' ? resolve() : reject();
                    }
                };
                installing.addEventListener('statechange', ready);
                ready();
            });
        }
        return registration;
    }
    async function localSubscription() {
        const registration = await navigator.serviceWorker.getRegistration(scope);
        if (registration?.scope !== location.origin + scope) return null;
        return registration.pushManager.getSubscription();
    }
    async function initialize() {
        if (ios && !navigator.standalone && !window.matchMedia('(display-mode: standalone)').matches) {
            say('Sur iPhone ou iPad, ajoutez Prokejem à l’écran d’accueil depuis le menu Partager, puis ouvrez son icône.');
        } else if (!supported) {
            say('Utilisez un navigateur compatible avec les notifications sur cet appareil.');
        } else if (Notification.permission === 'denied') {
            state.textContent = 'Bloquées ici';
            say(denied, true);
        } else if (panel.dataset.vapid) {
            if (active && Notification.permission === 'granted' && await localSubscription().catch(() => null)) {
                test.hidden = false;
            } else {
                if (active) {
                    state.textContent = 'À réactiver ici';
                    enable.textContent = 'Réactiver sur cet appareil';
                }
                enable.hidden = false;
            }
        }
    }
    enable.addEventListener('click', async () => {
        if (busy) return;
        lock(true);
        form.hidden = true;
        say('Autorisez les notifications dans votre navigateur.');
        try {
            const permission = Notification.permission === 'granted' ? 'granted' : await Notification.requestPermission();
            if (permission !== 'granted') {
                say(permission === 'denied' ? denied : 'Demande annulée. Vos réglages restent inchangés.', true);
                return;
            }
            const registration = await worker();
            const key = panel.dataset.vapid.replace(/-/g, '+').replace(/_/g, '/');
            const applicationServerKey = Uint8Array.from(atob(key), c => c.charCodeAt(0));
            const subscription = await registration.pushManager.subscribe({userVisibleOnly: true, applicationServerKey});
            confirmChange({action: 'enable', subscription: {endpoint: subscription.endpoint, keys: subscription.toJSON().keys}},
                'Confirmez l’activation sur cet appareil personnel.');
        } catch {
            say('Activation impossible. Vérifiez les autorisations du navigateur ou réessayez depuis un autre navigateur.', true);
        } finally { lock(false); }
    });
    for (const button of panel.querySelectorAll('[data-mobile-disable]')) {
        button.addEventListener('click', () => {
            confirmChange({action: 'disable', device: button.dataset.mobileDisable, local: button.dataset.local === '1'},
                'Arrêter les notifications de sécurité sur ' + button.dataset.deviceName + ' ? Les autres alertes restent actives.');
        });
    }
    find('[data-mobile-cancel]').addEventListener('click', () => {
        pending = null;
        factor.value = '';
        form.hidden = true;
        say('Aucun changement enregistré.');
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!pending || busy) return;
        lock(true);
        try {
            const {local, ...data} = pending;
            const result = await request({...data, factor: factor.value});
            if (result.status === 'disabled' && local && supported) {
                try { await (await localSubscription())?.unsubscribe(); } catch { /* Server already removed the device. */ }
            }
            history.replaceState(null, '', location.pathname + '#alertes-mobiles');
            location.reload();
        } catch (error) {
            say(error.message || 'Demande non confirmée.', true);
            lock(false);
        } finally { factor.value = ''; }
    });
    test.addEventListener('click', async () => {
        if (busy) return;
        lock(true);
        try {
            await request({action: 'test'});
            say('Test transmis au service de notifications. Vérifiez que la notification apparaît sur cet appareil.');
        } catch (error) { say(error.message, true); } finally { lock(false); }
    });
    initialize();
})();
