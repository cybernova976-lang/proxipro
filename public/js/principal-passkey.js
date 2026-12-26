(() => {
    'use strict';
    const encode = buffer => btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    const decode = value => Uint8Array.from(atob(value.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));

    function prepare(options) {
        options.challenge = decode(options.challenge);
        if (options.user) options.user.id = decode(options.user.id);
        for (const list of [options.excludeCredentials, options.allowCredentials]) {
            for (const key of list || []) key.id = decode(key.id);
        }
        return options;
    }

    function payload(credential) {
        const response = {};
        for (const prop of ['attestationObject', 'clientDataJSON', 'authenticatorData', 'signature', 'userHandle']) {
            if (credential.response[prop]) response[prop] = encode(credential.response[prop]);
        }
        if (credential.response.getTransports) response.transports = credential.response.getTransports();
        return {id: credential.id, rawId: encode(credential.rawId), type: credential.type, response};
    }

    async function post(url, body) {
        const result = await fetch(url, {
            method: 'POST', credentials: 'same-origin', mode: 'same-origin', cache: 'no-store', redirect: 'error',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify(body)
        });
        if (!result.ok) {
            const error = await result.json().catch(() => ({}));
            const message = result.status === 429 ? 'Trop de tentatives. Patientez avant de réessayer.'
                : result.status === 422 ? Object.values(error.errors || {}).flat()[0] : null;
            throw new Error(message || 'Vérification indisponible. Actualisez cette page et réessayez.', {cause: 'server'});
        }
        return result.json();
    }

    for (const root of document.querySelectorAll('[data-key]')) {
        const {key: purpose, options, verify} = root.dataset;
        const registration = purpose === 'register';
        const button = root.querySelector('button');
        const status = root.querySelector('[role=status]');
        if (!window.isSecureContext || !window.PublicKeyCredential || !navigator.credentials) {
            if (registration || new URLSearchParams(location.search).has('cle')) {
                status.hidden = false;
                status.textContent = 'Ce navigateur ne prend pas en charge les clés d’accès. Utilisez votre méthode habituelle.';
            } else root.hidden = true;
            continue;
        }
        button.hidden = false;
        (registration ? root : button).addEventListener(registration ? 'submit' : 'click', async event => {
            event.preventDefault();
            if (button.disabled) return;
            button.disabled = true;
            status.hidden = false;
            status.textContent = 'Confirmez votre identité sur votre appareil…';
            try {
                const start = registration ? Object.fromEntries(new FormData(root)) : {};
                const publicKey = prepare(await post(options, {...start, purpose}));
                if (registration) {
                    root.elements.security_password.value = '';
                    root.elements.factor.value = '';
                }
                const credential = registration
                    ? await navigator.credentials.create({publicKey})
                    : await navigator.credentials.get({publicKey});
                const {next} = await post(verify, {
                    purpose, credential: payload(credential),
                    trust: purpose === 'second' && !!document.querySelector('[name=trust]:checked')
                });
                const target = new URL(next, location.origin);
                if (target.origin !== location.origin) throw new Error();
                if (target.pathname === location.pathname) {
                    history.replaceState(null, '', target.href);
                    location.reload();
                } else location.assign(target.href);
            } catch (error) {
                status.textContent = error.cause === 'server' ? error.message
                    : error.name === 'InvalidStateError' ? 'Cette clé est déjà enregistrée. Choisissez un autre appareil.'
                    : error.name === 'NotAllowedError' ? 'Demande annulée, expirée ou sans clé disponible. Votre accès habituel reste disponible.'
                    : 'Impossible d’utiliser cette clé. Réessayez ou utilisez votre méthode habituelle.';
                button.disabled = false;
            }
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) { button.disabled = false; status.hidden = true; }
        });
    }
})();
