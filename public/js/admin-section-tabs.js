(() => {
    'use strict';
    const bar = document.querySelector('.admin-tabs');
    if (!bar) return;

    const tabs = Array.from(bar.querySelectorAll('a[href^="#"]'));
    const panels = tabs.map(tab => document.getElementById(tab.hash.slice(1)));
    if (!tabs.length || panels.some(panel => !panel)) return;

    const start = panels.find(panel => panel.id === bar.dataset.start) || panels[0];
    const keep = document.querySelectorAll('[data-keep-panel]');
    const plainClick = event => event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
    // Following the same URL with a fragment only scrolls. Fetch fresh data instead.
    document.querySelector('.security-heading [data-keep-panel]')?.addEventListener('click', event => {
        if (!plainClick(event)) return;
        event.preventDefault();
        location.reload();
    });
    bar.setAttribute('role', 'tablist');
    tabs.forEach((tab, i) => {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[i].id);
        panels[i].setAttribute('role', 'tabpanel');
        panels[i].setAttribute('aria-labelledby', tab.id);
        panels[i].tabIndex = 0;
    });

    function select(panel) {
        tabs.forEach((tab, i) => {
            const active = panels[i] === panel;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            panels[i].hidden = !active;
        });
        // Keep the selected section when the report period or page filter changes.
        for (const control of keep) {
            const attr = control.tagName === 'FORM' ? 'action' : 'href';
            const url = new URL(control[attr]);
            url.hash = panel.id;
            control[attr] = url.href;
        }
        panel.dispatchEvent(new Event('admin:section'));
    }

    function revealBar() {
        // The browser may scroll down to the fragment after GET filters have loaded.
        // Keep the tabs and the shared filters above that panel in view.
        const target = document.getElementById(location.hash.slice(1));
        if (panels.includes(target) || target?.matches('[data-counter]')) {
            bar.closest('.admin-tabbed').scrollIntoView({block: 'start', behavior: 'instant'});
        }
    }

    function restore() {
        const target = document.getElementById(location.hash.slice(1));
        const panel = panels.find(el => el.contains(target)) || start;
        select(panel);
        if (!target || !panel.contains(target)) return;
        if (target === panel || target.matches('[data-counter]')) {
            revealBar();
            return;
        }
        // A bookmark may point inside an initially hidden incident or setting.
        for (let el = target; el && el !== panel; el = el.parentElement) {
            if (el.tagName === 'DETAILS') el.open = true;
        }
        target.scrollIntoView({block: 'start'});
    }

    function activate(index, replace = false) {
        const tab = tabs[index];
        if (location.hash !== tab.hash) {
            history[replace ? 'replaceState' : 'pushState'](history.state, '', tab.hash);
        }
        select(panels[index]);
        tab.focus({preventScroll: true});
    }

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', event => {
            if (!plainClick(event)) return;
            event.preventDefault();
            activate(index);
        });
        tab.addEventListener('keydown', event => {
            if (event.ctrlKey || event.metaKey || event.altKey) return;
            const next = {
                ArrowRight: (index + 1) % tabs.length,
                ArrowLeft: (index + tabs.length - 1) % tabs.length,
                Home: 0, End: tabs.length - 1, ' ': index,
            }[event.key];
            if (!Number.isInteger(next)) return;
            event.preventDefault();
            activate(next, event.key !== ' ');
        });
    });

    restore();
    window.addEventListener('load', () => requestAnimationFrame(revealBar), {once: true});
    window.addEventListener('hashchange', restore);
})();
