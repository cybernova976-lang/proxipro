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

    let previousHtml;
    const profiles = panel.querySelector('[data-online-profiles]');
    const memberStatus = panel.querySelector('[data-member-status]');
    function updateMembers(data) {
        const count = panel.querySelector('[data-online-count]');
        count.textContent = data.online;
        count.hidden = data.online === 0 && !count.closest('[data-counter]');
        if (typeof data.profilesHtml === 'string' && data.profilesHtml !== previousHtml) {
            const focusedLink = profiles.contains(document.activeElement) ? document.activeElement.href : null;
            profiles.innerHTML = data.profilesHtml;
            previousHtml = data.profilesHtml;
            if (focusedLink) {
                const link = Array.from(profiles.querySelectorAll('a')).find(anchor => anchor.href === focusedLink);
                link?.focus({preventScroll: true});
            }
        }
        panel.querySelector('[data-checked-at]').textContent = data.checkedAt;
        memberStatus.textContent = 'Relevé à';
        memberStatus.closest('.guest-stamp').classList.remove('stale');
    }
    function staleMembers() {
        memberStatus.textContent = 'Dernier relevé à';
        memberStatus.closest('.guest-stamp').classList.add('stale');
    }

    // Keep live counters separate from the 48-hour totals refreshed by the journal.
    let liveRefresh;
    const guestPanel = panel.querySelector('#guest-title');
    if (guestPanel) {
        const overview = guestPanel.closest('#apercu');
        const count = overview.querySelector('[data-guest-count]');
        const robots = overview.querySelector('[data-robots-online]');
        const pages = guestPanel.querySelector('[data-guest-pages]');
        const stamp = guestPanel.querySelector('.guest-stamp');
        const status = stamp.querySelector('[data-guest-status]');
        const time = stamp.querySelector('time');
        let updating = false;
        let lastPages;
        let queuedPage;
        liveRefresh = async (target) => {
            if (typeof target === 'string') queuedPage = target;
            if (updating || document.hidden || overview.hidden) return;
            updating = true;
            const page = queuedPage;
            queuedPage = null;
            const request = new AbortController();
            const timeout = setTimeout(() => request.abort(), 8000);
            try {
                const response = await fetch(page || panel.dataset.presenceUrl, {
                    headers: {Accept: 'application/json', 'X-Security-Panel': 'presence'},
                    cache: 'no-store', signal: request.signal,
                });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (!Number.isInteger(data.guestSessions) || typeof data.pagesHtml !== 'string') throw new Error();
                if (!Number.isInteger(data.online) || typeof data.profilesHtml !== 'string') throw new Error();
                if (page) panel.dataset.presenceUrl = page;
                updateMembers(data);
                if (page && profiles.getClientRects().length) profiles.closest('.security-panel').scrollIntoView({block: 'start'});
                if (lastPages !== data.pagesHtml) {
                    pages.innerHTML = data.pagesHtml;
                    lastPages = data.pagesHtml;
                }
                count.textContent = data.guestSessions;
                if (robots) robots.textContent = Number.isInteger(data.onlineRobots) ? data.onlineRobots : '—';
                time.textContent = data.checkedAt;
                status.textContent = 'Relevé à';
                stamp.classList.remove('stale');
            } catch {
                if (robots) robots.textContent = '—';
                staleMembers();
                status.textContent = 'Dernier relevé à';
                stamp.classList.add('stale');
            } finally {
                clearTimeout(timeout);
                updating = false;
                if (queuedPage) liveRefresh();
            }
        };
        window.setInterval(liveRefresh, 5000);
        guestPanel.addEventListener('security:visitors', liveRefresh);
        overview.addEventListener('admin:section', liveRefresh);
        document.addEventListener('visibilitychange', liveRefresh);
    }

    let pending = false;
    let nextPresencePage;
    let chart, content;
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
    function connectChart() {
        chart = panel.querySelector('[data-robot-chart]');
        content = chart?.querySelector('[data-robot-content]');
        if (chart) prepareChart();
    }
    connectChart();
    panel.addEventListener('security:results', connectChart);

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
        const page = nextPresencePage;
        nextPresencePage = null;
        try {
            const headers = { Accept: 'application/json' };
            if (chart?.closest('[data-counter-results]')) headers['X-Security-Panel'] = 'robots';
            const version = content?.querySelector('[data-robot-version]')?.dataset.robotVersion;
            if (version) headers['X-Robot-Version'] = version;
            const response = await fetch(page || panel.dataset.presenceUrl, {
                headers,
                cache: 'no-store',
            });
            if (!response.ok) throw new Error('Refresh failed');
            const data = await response.json();
            if (page) panel.dataset.presenceUrl = page;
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
            if (!guestPanel) updateMembers(data);
            if (page && profiles.getClientRects().length) {
                profiles.closest('.security-panel').scrollIntoView({block: 'start'});
            }
            if (chart) refreshChart(data.robotUpdate, data.checkedAt);
        } catch {
            // Keep the timestamp and figures of the last successful reading.
            if (profiles && !guestPanel) staleMembers();
            if (chart) refreshChart(null, null);
        } finally {
            pending = false;
            if (nextPresencePage) refresh();
        }
    }

    // Keep paging the live list in place, even if a background update is in flight.
    profiles?.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || link.hash !== '#presence-title' || link.origin !== location.origin ||
            link.pathname !== location.pathname || event.button !== 0 || event.ctrlKey ||
            event.shiftKey || event.altKey || event.metaKey) return;
        event.preventDefault();
        if (liveRefresh) return liveRefresh(link.href);
        nextPresencePage = link.href;
        refresh();
    });

    window.setInterval(refresh, 30000);
    panel.addEventListener('security:online', liveRefresh || refresh);
    document.addEventListener('visibilitychange', refresh);
})();
