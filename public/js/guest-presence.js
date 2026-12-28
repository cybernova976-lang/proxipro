(() => {
    'use strict';
    const script = document.currentScript;
    if (!script?.dataset.guestPresence || !window.crypto?.randomUUID || navigator.webdriver) return;
    const { guestPresence: page, url, csrf, interval } = script.dataset;
    const tab = crypto.randomUUID(); // Memory only, new on each document load.
    let sequence = 0, visible = false, suspended = false, stopped = false;

    function allowed() {
        try {
            return localStorage.getItem('prokejem_usage_disabled') !== '1' &&
                navigator.doNotTrack !== '1' && !navigator.globalPrivacyControl;
        } catch {
            return false;
        }
    }

    function update() {
        if (stopped) return;
        const active = !suspended && document.visibilityState === 'visible' && navigator.onLine && allowed();
        if (!active && !visible) return;
        visible = active;
        fetch(url, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', referrerPolicy: 'no-referrer',
            keepalive: !active, redirect: 'error',
            headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify({tab_id: tab, sequence: ++sequence, active, page}),
        }).then(response => {
            if ([401, 403, 419].includes(response.status)) stopped = true;
        }).catch(() => {}); // Missing heartbeats expire automatically.
    }

    document.addEventListener('visibilitychange', update);
    window.addEventListener('pagehide', () => { suspended = true; update(); });
    window.addEventListener('pageshow', event => { if (event.persisted) { suspended = false; update(); } });
    window.addEventListener('online', update);
    window.addEventListener('storage', event => { if (event.key === 'prokejem_usage_disabled') update(); });
    window.addEventListener('pk:audience-choice', update);
    window.setInterval(update, Number(interval) * 1000);
    update();
})();
