(() => {
    'use strict';
    const overview = document.getElementById('apercu');
    const cards = Array.from(overview.querySelectorAll('[data-counter]'));
    const report = overview.querySelector('[data-counter-overview]');
    const panel = overview.querySelector('#counter-panel');
    const online = panel.querySelector('#presence-title');
    const guests = panel.querySelector('#guest-title');
    const results = panel.querySelector('[data-counter-results]');
    const activeRobots = panel.querySelector('[data-robot-live]');
    const back = panel.querySelector('.security-counter-back');
    const journals = new Map();
    let pending;

    // Keep normal links usable without scripts. With tabs enabled, the hash also
    // restores the selected counter on reload, shared links and browser history.
    if (!overview.matches('[role="tabpanel"]')) return;
    for (const card of cards) {
        journals.set(card.id, card.href);
        card.href = '#' + card.id;
        card.setAttribute('aria-controls', panel.id);
    }
    back.hidden = false;
    const journalPath = new URL(journals.get('robots')).pathname;
    const plainClick = event => event.button === 0 && !event.ctrlKey && !event.shiftKey && !event.altKey && !event.metaKey;

    function switchTo(hash) {
        if (hash !== location.hash) history.pushState(history.state, '', hash);
        showCounter();
        overview.closest('.admin-tabbed').scrollIntoView({block: 'start', behavior: 'instant'});
    }

    // Native fragment scrolling puts the second row behind the sticky mobile toolbar.
    for (const link of [...cards, back]) {
        link.addEventListener('click', event => {
            if (!plainClick(event)) return;
            event.preventDefault();
            switchTo(link.hash);
        });
    }

    function clearResults() {
        pending?.abort();
        results.replaceChildren();
        results.removeAttribute('aria-busy');
        results.dispatchEvent(new Event('security:results', {bubbles: true}));
    }

    async function loadJournal(url, scroll = false) {
        clearResults();
        const request = new AbortController();
        pending = request;
        results.setAttribute('aria-busy', 'true');
        results.setAttribute('role', 'status');
        results.textContent = 'Chargement du journal…';
        try {
            const response = await fetch(url, {
                headers: {'X-Security-Panel': '1'},
                cache: 'no-store', signal: request.signal, redirect: 'error',
            });
            if (!response.ok || response.headers.get('X-Security-Panel') !== '1') throw new Error();
            const html = await response.text();
            if (request.signal.aborted) return;
            results.removeAttribute('role');
            results.innerHTML = html;
            results.dispatchEvent(new Event('security:results', {bubbles: true}));
            if (scroll) {
                const anchor = new URL(url).hash.slice(1);
                const target = document.getElementById(anchor);
                const dest = target && results.contains(target) ? target : results;
                dest.scrollIntoView({block: 'start'});
                results.focus({preventScroll: true});
            }
        } catch {
            if (request.signal.aborted) return;
            results.textContent = 'Le journal est indisponible. ';
            const retry = document.createElement('button');
            retry.className = 'btn btn-outline-primary';
            retry.textContent = 'Réessayer';
            retry.addEventListener('click', () => loadJournal(url));
            results.append(retry);
        } finally {
            if (pending === request) results.removeAttribute('aria-busy');
        }
    }

    function showCounter() {
        const id = ({'#presence-title': 'en-ligne', '#guest-title': 'visiteurs'})[location.hash] || location.hash.slice(1);
        const current = cards.find(card => card.id === id);
        for (const card of cards) {
            card.setAttribute('aria-expanded', String(card === current));
        }
        report.hidden = Boolean(current);
        panel.hidden = !current;
        online.hidden = id !== 'en-ligne';
        guests.hidden = id !== 'visiteurs';
        if (activeRobots) activeRobots.hidden = id !== 'robots';
        results.hidden = !current || !online.hidden || !guests.hidden;
        if (!results.hidden) {
            results.setAttribute('aria-labelledby', current.id);
            loadJournal(journals.get(id));
        } else {
            clearResults();
            if (!online.hidden) online.dispatchEvent(new Event('security:online', {bubbles: true}));
            if (!guests.hidden) guests.dispatchEvent(new Event('security:visitors', {bubbles: true}));
        }
    }

    // Only intercept journal filters, robot breakdowns and pagination. User
    // profiles, the incident journal and unrelated links keep their own targets.
    results.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || !plainClick(event)) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin) return;
        const technical = url.searchParams.get('journal') === 'technique';
        if (url.pathname !== journalPath && !(url.pathname === location.pathname && technical)) return;
        event.preventDefault();
        if (technical) {
            const counter = url.searchParams.get('activity') === 'checks' ? 'controles' : 'robots';
            if (location.hash !== '#' + counter && !url.searchParams.has('robot')
                && ['robots', 'checks'].includes(url.searchParams.get('activity'))) {
                switchTo('#' + counter);
                return;
            }
        }
        loadJournal(url.href, true);
    });

    // An inactive section must not keep refreshing the robot chart in the background.
    document.addEventListener('admin:section', event => {
        if (event.target === overview) showCounter();
        else clearResults();
    }, true);
    showCounter();
})();
