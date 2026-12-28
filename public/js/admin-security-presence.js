(() => {
    const panel = document.querySelector('[data-presence-url]');
    if (!panel) return;

    // Restore direct links to controls and paginated lists inside collapsed sections.
    function revealTarget() {
        const target = document.getElementById(location.hash.slice(1));
        if (!target || !panel.contains(target)) return;
        let changed = false;
        for (let section = target.closest('details'); section; section = section.parentElement?.closest('details')) {
            if (!section.open) {
                section.open = true;
                changed = true;
            }
        }
        if (changed) target.scrollIntoView({block: 'start'});
    }
    if (!panel.querySelector('.admin-tabs')) {
        revealTarget();
        window.addEventListener('hashchange', revealTarget);
    }

    let pending = false;
    let previousHtml;
    const profiles = panel.querySelector('[data-online-profiles]');
    const chart = document.querySelector('[data-robot-chart]');
    const content = chart?.querySelector('[data-robot-content]');
    function highlight(view, index) {
        const row = index === undefined ? null : view.querySelector('[data-slice="' + index + '"]');
        view.classList.toggle('has-highlight', !!row);
        view.querySelectorAll('.is-highlighted').forEach(el => el.classList.remove('is-highlighted'));
        const info = view.querySelector('[data-sector-info]');
        view.querySelector('.bot-ring-center').hidden = !!row;
        info.hidden = !row;
        if (!row) return;
        row.classList.add('is-highlighted');
        view.querySelector('[data-sector="' + index + '"]').classList.add('is-highlighted');
        info.querySelector('strong').textContent = row.querySelector('[data-slice-percent]').textContent;
        info.querySelector('span').textContent = row.querySelector('[data-slice-label]').textContent;
    }

    function prepareChart() {
        for (const view of content.querySelectorAll('[data-robot-view]')) {
            const more = view.querySelector('.bot-share-more');
            if (more) {
                more.hidden = false;
                more.addEventListener('click', () => {
                    more.setAttribute('aria-expanded', String(more.getAttribute('aria-expanded') !== 'true'));
                });
            }
            const show = event => {
                const target = event.target.closest('[data-sector], [data-slice]');
                highlight(view, target?.dataset.sector ?? target?.dataset.slice);
            };
            view.addEventListener('pointerover', show);
            view.addEventListener('pointerleave', () => highlight(view));
            view.addEventListener('focusin', show);
            view.addEventListener('focusout', () => highlight(view));
            view.querySelector('svg').addEventListener('click', event => {
                const index = event.target.dataset.sector;
                if (index === undefined) return;
                if (+index >= 5) more?.setAttribute('aria-expanded', 'true');
                highlight(view, index);
            });
        }
    }
    if (chart) prepareChart();

    function refreshChart(update, time) {
        chart.querySelector('[data-robot-status]').classList.toggle('stale', !time);
        chart.querySelector('[data-robot-state]').textContent = time ? 'Actualisé à' : 'Dernier relevé à';
        if (!time) return;
        chart.querySelector('[data-robot-time]').textContent = time;
        if (!update?.html) return;

        // Keep the selected view, open owners and keyboard focus while the order changes.
        const owners = Array.from(content.querySelectorAll('[data-owner][open]'), el => el.dataset.owner);
        const expanded = Array.from(content.querySelectorAll('button[aria-expanded="true"]'),
            el => el.closest('[data-robot-view]').dataset.robotView);
        const focus = content.contains(document.activeElement) ? document.activeElement : null;
        const mode = focus?.closest('[data-robot-view]')?.dataset.robotView;
        content.innerHTML = update.html;
        prepareChart();
        content.querySelectorAll('[data-owner]').forEach(el => { el.open = owners.includes(el.dataset.owner); });
        content.querySelectorAll('[data-robot-view]').forEach(view => {
            const more = view.querySelector('.bot-share-more');
            if (expanded.includes(view.dataset.robotView) || view.querySelector('li:nth-child(n+6) details[open]')) {
                more?.setAttribute('aria-expanded', 'true');
            }
            if (mode !== view.dataset.robotView) return;
            const target = Array.from(view.querySelectorAll('a, summary, button')).find(el =>
                el.tagName === focus.tagName && el.href === focus.href
                && el.closest('details')?.dataset.owner === focus.closest('details')?.dataset.owner);
            if (target?.closest('li:nth-child(n+6)')) more?.setAttribute('aria-expanded', 'true');
            target?.focus({preventScroll: true});
        });
        document.querySelectorAll('[data-robot-count]').forEach(el => {
            el.textContent = update.counts[el.dataset.robotCount];
        });
        const checkLabel = document.querySelector('[data-check-label]');
        if (checkLabel) checkLabel.textContent = update.counts.checks > 1 ? 'vérifications techniques' : 'vérification technique';
        // Leave the paginated log untouched when the administrator is reading its history.
        document.querySelector('[data-robot-reload]').hidden = false;
    }

    async function refresh() {
        if (document.hidden || pending) return;
        pending = true;
        try {
            const headers = { Accept: 'application/json' };
            const version = content?.querySelector('[data-robot-version]')?.dataset.robotVersion;
            if (version) headers['X-Robot-Version'] = version;
            const response = await fetch(panel.dataset.presenceUrl, {
                headers,
                cache: 'no-store',
            });
            if (!response.ok) throw new Error('Refresh failed');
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
            if (data.summary) {
                panel.querySelectorAll('[data-summary-count]').forEach(el => {
                    const value = data.summary[el.dataset.summaryCount];
                    if (Number.isInteger(value)) el.textContent = value;
                });
                const label = panel.querySelector('[data-check-label]');
                if (label) label.textContent = data.summary.checks > 1 ? 'vérifications techniques' : 'vérification technique';
            }
            if (!profiles) {
                if (chart) refreshChart(data.robotUpdate, data.checkedAt);
                return;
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
            if (chart) refreshChart(data.robotUpdate, data.checkedAt);
        } catch {
            // Keep the timestamp and figures of the last successful reading.
            if (chart) refreshChart(null, null);
        } finally {
            pending = false;
        }
    }

    window.setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
})();
