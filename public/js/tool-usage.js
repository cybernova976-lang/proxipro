(() => {
    'use strict';
    const {endpoint, token, page, countView, origin} = document.currentScript.dataset;
    const mode = matchMedia('(display-mode: standalone)').matches || navigator.standalone ? 'pwa' : 'browser';
    function enabled() {
        try {
            return navigator.webdriver !== true && navigator.doNotTrack !== '1' && window.doNotTrack !== '1'
                && !navigator.globalPrivacyControl && localStorage.getItem('prokejem_usage_disabled') !== '1';
        } catch { return false; }
    }
    function send(event) {
        if (!enabled()) return;
        // Never send form values, URLs, filenames, errors or file contents.
        fetch(endpoint, {method: 'POST', credentials: 'same-origin', referrerPolicy: 'no-referrer',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.getElementById('tool-access')?.dataset.token || token},
            body: JSON.stringify({page, event, mode, origin: event === 'view' ? origin : undefined}),
            keepalive: true}).catch(() => {});
    }
    if (!enabled()) return;
    if (countView === '1') send('view');
    const calculator = document.querySelector('[data-calculator]');
    if (calculator) {
        const used = () => {
            calculator.removeEventListener('input', used);
            calculator.removeEventListener('click', preset);
            send('calculate');
        };
        const preset = e => { if (e.target.closest('[data-rate]')) used(); };
        calculator.addEventListener('input', used);
        calculator.addEventListener('click', preset);
    }
    const form = document.getElementById('commercial-form');
    if (form) {
        let started = false, blocked = false;
        form.addEventListener('input', event => {
            if (started || !event.isTrusted) return;
            started = true;
            send('start');
        });
        form.addEventListener('invalid', () => {
            if (blocked) return;
            blocked = true;
            send('blocked');
            setTimeout(() => { blocked = false; }, 250);
        }, true);
        document.querySelector('[data-electronic]')?.addEventListener('toggle', e => {
            if (e.target.open) send('electronic');
        });
    }
    document.getElementById('tool-filter')?.addEventListener('input', () => send('search'), {once:true});
    document.addEventListener('click', event => {
        if (event.target.closest('[data-model]')) send('model');
        if (event.target.closest('.tool-card, .tool-shortcuts a, .other-tools a, .faq a, .related a, .catalog-guide a, .pk-docs__start a, #model-dialog a, .guide-actions a, .generator-guide a, .biz-link, .biz-sources a, .biz-help a, .doc-next a')) send('open');
        if (event.target.closest('#process-file, #convert, #create-zip, #apply')) send('process');
        if (!document.getElementById('tool-access') && event.target.closest('#file-save, #save-zip, #save, #download')) send('export');
    }, true);
    document.addEventListener('tool-export', () => send('export'));
    const filler = document.getElementById('pdf-form');
    const outcome = document.getElementById('size-outcome');
    for (const status of ['met', 'miss', 'already']) {
        outcome?.addEventListener('size-' + status, () => send('size_' + status));
    }
    filler?.addEventListener('form-start', () => send('start'));
    filler?.addEventListener('form-process', () => send('process'));
    filler?.addEventListener('form-ready', () => send('ready'));
    const input = document.getElementById('document-file');
    if (!input) return;
    input.addEventListener('change', () => send('file'));
    document.addEventListener('drop', e => {
        if (e.dataTransfer?.types.includes('Files')) send('file');
    }, true);
    // Observe only fixed UI state transitions. Never read text or the selected file.
    for (const [selector, event] of [['#notice','file_error'],['#result','ready'],['#file-result','ready'],
        ['#download','ready'],['#word-preview','ready']]) {
        const node = document.querySelector(selector);
        if (!node || (filler && selector === '#download')) continue;
        const attribute = selector === '#download' ? 'disabled' : selector === '#word-preview' ? 'src' : 'hidden';
        new MutationObserver(() => {
            if (attribute === 'src' ? node.hasAttribute('src') : !node.hasAttribute(attribute)) send(event);
        }).observe(node, {attributes:true, attributeFilter:[attribute]});
    }
})();
