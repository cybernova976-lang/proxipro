(() => {
    const panel = document.querySelector('[data-presence-url]');
    if (!panel) return;

    const delivery = document.getElementById('security-notifications');
    if (delivery) {
        const revealDelivery = () => {
            if (location.hash === '#security-notifications') delivery.open = true;
        };
        revealDelivery();
        window.addEventListener('hashchange', revealDelivery);
    }

    let pending = false;
    let previousHtml;
    const profiles = panel.querySelector('[data-online-profiles]');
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
            const alerts = document.querySelector('[data-security-alerts]');
            if (alerts && typeof data.alertsHtml === 'string' && !alerts.contains(document.activeElement)
                && alerts.innerHTML !== data.alertsHtml) {
                alerts.innerHTML = data.alertsHtml;
            }
            const badge = document.querySelector('[data-security-badge]');
            if (badge && Number.isInteger(data.alertCount) && !new URL(panel.dataset.presenceUrl).searchParams.has('account')) {
                badge.textContent = data.alertCount;
                badge.hidden = data.alertCount === 0;
            }
            const count = panel.querySelector('[data-online-count]');
            count.textContent = data.online;
            count.hidden = data.online === 0;
            if (typeof data.profilesHtml === 'string' && data.profilesHtml !== previousHtml) {
                const focusedLink = profiles.contains(document.activeElement) ? document.activeElement.href : null;
                profiles.innerHTML = data.profilesHtml;
                previousHtml = data.profilesHtml;
                if (focusedLink) {
                    const link = Array.from(profiles.querySelectorAll('a')).find(anchor => anchor.href === focusedLink);
                    link?.focus({preventScroll: true});
                }
            }
            const guests = panel.querySelector('[data-guest-activity]');
            if (guests && data.guestSessions !== null) {
                guests.hidden = data.guestSessions === 0;
                guests.querySelector('[data-guest-count]').textContent = data.guestSessions;
                guests.querySelector('[data-guest-label]').textContent = data.guestSessions > 1 ? 'sessions sans connexion' : 'session sans connexion';
            }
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
