(() => {
    'use strict';
    const panel = document.querySelector('[data-status-url]');
    if (!panel) return;
    const message = panel.querySelector('[role=status]');
    const link = panel.querySelector('a');
    let timer, busy = false, done = false;
    const schedule = (delay) => {
        clearTimeout(timer);
        if (!done && !busy && !document.hidden) timer = setTimeout(poll, delay);
    };
    const stop = (text) => {
        done = true;
        panel.classList.add('is-new');
        message.textContent = text;
        link.hidden = false;
        // Never allow a stale confirmation when a second tab has submitted the file.
        document.querySelectorAll('[data-dispatch] button').forEach(button => { button.disabled = true; });
    };
    async function poll() {
        if (busy || done || document.hidden) return;
        busy = true;
        let delay = 30000;
        try {
            const response = await fetch(panel.dataset.statusUrl, {
                headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin', redirect: 'error'
            });
            if ([401, 403, 404].includes(response.status)) {
                stop('Suivi interrompu. Rouvrez ce dossier depuis votre compte.');
                return;
            }
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.state !== panel.dataset.state || String(result.event) !== panel.dataset.event) {
                stop('Journal mis à jour · ' + result.label);
                return;
            }
            message.textContent = 'Journal Prokejem à jour à ' + new Date().toLocaleTimeString('fr-FR');
        } catch {
            delay = 60000;
            message.textContent = 'Suivi momentanément indisponible. Nouvelle vérification dans une minute.';
        } finally {
            busy = false;
            schedule(delay);
        }
    }
    message.textContent = 'Journal Prokejem vérifié toutes les 30 secondes sur cette page.';
    document.addEventListener('visibilitychange', () => schedule(500));
    window.addEventListener('pageshow', event => { if (event.persisted) schedule(500); });
    window.addEventListener('pagehide', () => clearTimeout(timer));
    schedule(30000);
})();
