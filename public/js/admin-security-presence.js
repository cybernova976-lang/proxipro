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
        if (data.memberBreakdown) {
            panel.querySelectorAll('[data-guard-count]').forEach(node => {
                node.textContent = data.memberBreakdown[node.dataset.guardCount];
            });
        }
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
        const robotNames = overview.querySelector('[data-robot-names]');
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
                if (robotNames && Array.isArray(data.activeRobots)) {
                    robotNames.textContent = data.activeRobots.join(' · ') || 'Aucun robot détecté par Prokejem.';
                }
                time.textContent = data.checkedAt;
                status.textContent = 'Relevé à';
                stamp.classList.remove('stale');
            } catch {
                if (robots) robots.textContent = '—';
                if (robotNames) robotNames.textContent = 'Relevé temporairement indisponible.';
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
    let chart, content, trend, blockedTrend, visitors, robotHistory;
    const trendObservers = new Map();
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
    function prepareTrend(trend, html) {
        if (!trend) return;
        trendObservers.get(trend)?.disconnect();
        const container = trend.querySelector('[data-trend-content]');
        const oldScroll = container.querySelector('[data-trend-scroll]');
        const oldPoint = container.querySelector('[aria-pressed=true]');
        const savedHour = oldPoint?.nextElementSibling ? oldPoint.dataset.hourId : null;
        const savedLeft = html && oldScroll.scrollWidth - oldScroll.clientWidth - oldScroll.scrollLeft > 1
            ? oldScroll.scrollLeft : null;
        const restoreFocus = html && container.contains(document.activeElement)
            ? ['hour', 'prev', 'next', 'peak', 'incidents'].find(key => document.activeElement.hasAttribute('data-trend-' + key)) : null;
        if (html) container.innerHTML = html;

        const viewport = container.querySelector('[data-trend-scroll]');
        const plot = viewport.querySelector('.trend-plot');
        const nav = container.querySelector('[data-trend-nav]');
        const prev = nav.querySelector('[data-trend-prev]');
        const next = nav.querySelector('[data-trend-next]');
        const mini = nav.querySelector('[data-trend-mini]');
        const frame = mini.querySelector('span');
        const detail = container.querySelector('[data-trend-detail]');
        const incidents = container.querySelector('[data-trend-incidents]');
        const peak = container.querySelector('[data-trend-peak]');
        const points = Array.from(container.querySelectorAll('[data-trend-hour]'));
        const last = points.length - 1;
        let current = points.find(point => point.dataset.hourId === savedHour) || points[last];
        function select(point, center = false) {
            current = point;
            points.forEach(item => {
                item.tabIndex = item === point ? 0 : -1;
                item.setAttribute('aria-pressed', String(item === point));
            });
            detail.textContent = point.getAttribute('aria-label');
            if (incidents) incidents.href = point.dataset.incidentsUrl;
            if (center) viewport.scrollLeft = point.offsetLeft + (point.offsetWidth - viewport.clientWidth) / 2;
        }
        points.forEach((point, index) => {
            point.onclick = () => select(point);
            point.onkeydown = event => {
                const target = {ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: last}[event.key];
                if (target === undefined) return;
                event.preventDefault();
                const item = points[Math.min(last, Math.max(0, target))];
                select(item, true);
                item.focus({preventScroll: true});
            };
        });
        if (peak) peak.onclick = () => select(points[+peak.dataset.trendPeak], true);
        function syncNavigator() {
            const {scrollWidth, clientWidth, scrollLeft} = viewport;
            if (!clientWidth) return;
            nav.hidden = scrollWidth <= clientWidth;
            prev.disabled = scrollLeft <= 1;
            next.disabled = scrollLeft + clientWidth >= scrollWidth - 1;
            frame.style.width = 100 * clientWidth / scrollWidth + '%';
            frame.style.left = 100 * scrollLeft / scrollWidth + '%';
        }
        function jump(ratio) {
            const index = Math.max(0, Math.min(last, Math.floor(ratio * points.length)));
            select(points[index], true);
        }
        prev.onclick = () => jump((viewport.scrollLeft - viewport.clientWidth * .25) / viewport.scrollWidth);
        next.onclick = () => jump((viewport.scrollLeft + viewport.clientWidth * 1.25) / viewport.scrollWidth);
        mini.onclick = e => jump((e.clientX - mini.getBoundingClientRect().left) / mini.clientWidth);
        viewport.onscroll = syncNavigator;
        select(current);
        let initial = true;
        function resize() {
            if (!viewport.clientWidth) return;
            // Fit a whole number of hourly labels between the edges on touch screens.
            const minWidth = parseFloat(plot.style.minWidth) / points.length;
            const visible = Math.max(1, Math.floor(viewport.clientWidth / minWidth));
            plot.style.width = visible < points.length ? (points.length * 100 / visible) + '%' : '100%';
            if (initial) viewport.scrollLeft = savedLeft ?? viewport.scrollWidth;
            else if (nav.hidden) select(current, true);
            initial = false;
            syncNavigator();
        }
        resize();
        if (typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(resize);
            trendObservers.set(trend, observer);
            observer.observe(viewport);
        }
        if (restoreFocus) {
            const target = restoreFocus === 'hour' ? current : container.querySelector('[data-trend-' + restoreFocus + ']');
            target?.focus({preventScroll: true});
        }
    }

    function prepareVisitors(html) {
        if (!visitors) return;
        const body = visitors.querySelector('[data-visitor-content]');
        const controls = visitors.querySelector('[data-visitor-switch]');
        const focus = body.contains(document.activeElement) && document.activeElement.dataset.day;
        // Follow today's column at midnight unless the reader is exploring a day.
        const selected = focus || body.querySelector('[aria-pressed=true]:not([aria-current])')?.dataset.day;
        if (html) body.innerHTML = html;
        const plot = body.querySelector('[data-visitor-version]');
        const weeks = [...plot.querySelectorAll('[data-visitor-week]')];
        const buttons = [...plot.querySelectorAll('[data-day]:enabled')];
        function pick(day) {
            buttons.forEach(el => el.setAttribute('aria-pressed', String(el === day)));
            body.querySelector('output').textContent = day.getAttribute('aria-label');
        }
        function show(period, date) {
            const complete = period === 'complete';
            weeks[0].hidden = !complete;
            weeks[2].hidden = complete;
            controls.querySelectorAll('button').forEach(el => el.setAttribute('aria-pressed', String(el.dataset.period === period)));
            const visible = weeks.filter(el => !el.hidden);
            plot.style.setProperty('--scale', Math.max(1, ...visible.map(el => Number(el.dataset.peak))));
            visitors.querySelector('[data-visitor-key]').hidden = !visible.some(el => el.querySelector('.visitor-range'));
            visitors.querySelector('[data-visitor-future]').hidden = complete || !plot.querySelector(':disabled');
            const days = buttons.filter(el => !el.closest('[data-visitor-week]').hidden);
            const active = days.find(el => el.dataset.day === date) || days[days.length - 1];
            pick(active);
            if (focus && focus === date) active.focus({preventScroll: true});
        }
        controls.hidden = false;
        controls.onclick = event => {
            const option = event.target.closest('[data-period]');
            if (option) show(option.dataset.period);
        };
        plot.onclick = plot.onfocusin = event => {
            const day = event.target.closest('button:enabled');
            if (day) pick(day);
        };
        show(controls.querySelector('[aria-pressed=true]').dataset.period, selected);
    }

    function prepareHistory(html) {
        if (!robotHistory) return;
        const body = robotHistory.querySelector('[data-history-body]');
        const previous = body.querySelector('[data-history-period]:not([hidden])');
        const selected = previous.querySelector('[data-history-day][aria-pressed=true]');
        const day = selected?.hasAttribute('aria-current') ? null : selected?.dataset.historyDay;
        const scroll = previous.querySelector('[data-history-scroll]');
        const left = scroll.scrollLeft;
        const atEnd = left + scroll.clientWidth >= scroll.scrollWidth - 2;
        const opened = body.querySelector('details').open;
        const focused = body.contains(document.activeElement) ? document.activeElement : null;
        let mode = previous.querySelector('button[data-series][aria-pressed=true]').dataset.series;
        if (html) body.innerHTML = html;
        body.querySelector('details').open = opened;
        const periods = Array.from(body.querySelectorAll('[data-history-period]'));
        const nav = body.querySelector('[data-history-nav]');
        let index = Math.max(0, periods.findIndex(p => p.querySelector('[data-history-day="' + day + '"]')));

        function pick(period, button) {
            period.querySelector('[data-history-day][aria-pressed=true]')?.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-pressed', 'true');
            period.querySelector('output').textContent = button.getAttribute('aria-label');
        }
        function filter(period) {
            const plot = period.querySelector('.rh-days');
            const days = [...plot.querySelectorAll('button:enabled')];
            plot.dataset.mode = mode;
            plot.style.setProperty('--peak', Math.max(1, ...days.map(d => Number(d.dataset[mode]))));
            days.forEach(d => d.querySelector('b').textContent = d.dataset[mode]);
            period.querySelectorAll('button[data-series]').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.series === mode));
            });
        }
        function show(restore) {
            const current = periods[index];
            periods.forEach(p => p.hidden = p !== current);
            body.querySelector('[data-history-range]').textContent = current.dataset.range;
            if (nav) {
                nav.hidden = false;
                nav.querySelectorAll('button').forEach(button => button.disabled = !periods[index + Number(button.dataset.shift)]);
            }
            filter(current);
            const buttons = [...current.querySelectorAll('[data-history-day]:enabled')];
            const target = buttons.find(btn => restore && btn.dataset.historyDay === day) || buttons.at(-1);
            if (target) pick(current, target);
            const viewport = current.querySelector('[data-history-scroll]');
            viewport.scrollLeft = restore && !atEnd ? left : viewport.scrollWidth;
            if (restore && focused) {
                const key = focused.dataset;
                const next = key.historyDay ? target : key.series ? current.querySelector('button[data-series="' + mode + '"]')
                    : key.shift ? nav?.querySelector('[data-shift="' + key.shift + '"]')
                    : focused.matches('summary') ? body.querySelector('summary') : body.querySelector('a');
                next?.focus({preventScroll: true});
            }
        }
        body.onclick = event => {
            const button = event.target.closest('button:enabled');
            if (!button) return;
            if (button.dataset.shift) {
                index += Number(button.dataset.shift);
                show(false);
            } else if (button.dataset.series) {
                mode = button.dataset.series;
                filter(periods[index]);
            } else if (button.dataset.historyDay) pick(periods[index], button);
        };
        body.onfocusin = event => {
            if (event.target.dataset.historyDay) pick(periods[index], event.target);
        };
        show(Boolean(html));
    }

    function connectChart() {
        trendObservers.forEach(observer => observer.disconnect());
        trendObservers.clear();
        chart = panel.querySelector('[data-robot-chart]');
        trend = panel.querySelector('[data-robot-trend]');
        blockedTrend = panel.querySelector('[data-blocked-trend]');
        visitors = panel.querySelector('[data-visitor-chart]');
        robotHistory = panel.querySelector('[data-robot-history]');
        prepareHistory();
        prepareVisitors();
        prepareTrend(trend);
        prepareTrend(blockedTrend);
        content = chart?.querySelector('[data-robot-content]');
        if (chart) prepareChart();
    }
    connectChart();
    panel.addEventListener('security:results', connectChart);

    function refreshChart(update, time, trendHtml, blockedHtml, visitorHtml, historyHtml) {
        for (const section of [chart, trend, blockedTrend, visitors, robotHistory]) {
            if (!section) continue;
            section.querySelector('[data-robot-status]').classList.toggle('stale', !time);
            section.querySelector('[data-robot-state]').textContent = time ? 'Actualisé à' : 'Dernier relevé à';
            if (time) section.querySelector('[data-robot-time]').textContent = time;
        }
        if (!time) return;
        if (trendHtml) prepareTrend(trend, trendHtml);
        if (blockedHtml) prepareTrend(blockedTrend, blockedHtml);
        if (visitorHtml) prepareVisitors(visitorHtml);
        if (historyHtml) prepareHistory(historyHtml);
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
        const requestedChart = chart;
        nextPresencePage = null;
        try {
            const headers = { Accept: 'application/json' };
            if (chart?.closest('[data-counter-results]')) headers['X-Security-Panel'] = 'robots';
            const version = content?.querySelector('[data-robot-version]')?.dataset.robotVersion;
            if (version) headers['X-Robot-Version'] = version;
            const trendVersion = trend?.querySelector('[data-trend-version]')?.dataset.trendVersion;
            if (trendVersion) headers['X-Robot-Trend'] = trendVersion;
            const blockedVersion = blockedTrend?.querySelector('[data-trend-version]')?.dataset.trendVersion;
            if (blockedVersion) headers['X-Blocked-Trend'] = blockedVersion;
            const visitorVersion = visitors?.querySelector('[data-visitor-version]')?.dataset.visitorVersion;
            if (visitorVersion) headers['X-Visitor-Chart'] = visitorVersion;
            const historyVersion = robotHistory?.querySelector('[data-history-version]')?.dataset.historyVersion;
            if (historyVersion) headers['X-Robot-History'] = historyVersion;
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
            if (chart && chart === requestedChart) refreshChart(data.robotUpdate, data.checkedAt, data.robotTrend, data.blockedTrend, data.visitorChart, data.robotHistory);
            if (!profiles) return;
            if (!guestPanel) updateMembers(data);
            if (page && profiles.getClientRects().length) {
                profiles.closest('.security-panel').scrollIntoView({block: 'start'});
            }
        } catch {
            // Keep the timestamp and figures of the last successful reading.
            if (profiles && !guestPanel) staleMembers();
            if (chart && chart === requestedChart) refreshChart(null, null);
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
