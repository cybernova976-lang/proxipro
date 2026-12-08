(() => {
    const panel = document.querySelector('[data-presence-url]');
    if (!panel) return;

    let pending = false;
    async function refresh() {
        if (document.hidden || pending) return;
        pending = true;
        try {
            const response = await fetch(panel.dataset.presenceUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) return;
            const data = await response.json();
            panel.querySelector('[data-online-count]').textContent = data.online;
            const guests = panel.querySelector('[data-guest-count]');
            if (guests && data.guestSessions !== null) guests.textContent = data.guestSessions;
            panel.querySelector('[data-checked-at]').textContent = data.checkedAt;
        } catch {
            // Keep the timestamp and figures of the last successful reading.
        } finally {
            pending = false;
        }
    }

    window.setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
})();
