(() => {
    'use strict';
    const dialog = document.getElementById('ot-reset-dialog');
    if (dialog) {
        document.querySelector('.ot-reset').addEventListener('click', () => dialog.showModal());
        dialog.querySelector('.ot-cancel').addEventListener('click', () => dialog.close());
    }

    const time = document.querySelector('.ot-window time');
    if (time) {
        time.textContent = new Date(time.dateTime).toLocaleString('fr-FR', {
            dateStyle: 'short', timeStyle: 'medium',
        }) + ' (heure locale)';
    }

    const countries = typeof Intl.DisplayNames === 'function' && new Intl.DisplayNames(['fr'], {type: 'region'});
    document.querySelectorAll('.ot-country [data-country]').forEach(node => {
        const code = node.dataset.country;
        if (code !== 'ZZ' && countries) node.textContent = countries.of(code) || code;
    });

    const builder = document.querySelector('.ot-link-builder');
    if (!builder) return;
    const page = builder.querySelector('#ot-link-page');
    const channel = builder.querySelector('#ot-link-channel');
    const result = builder.querySelector('#ot-link-url');
    const status = builder.querySelector('#ot-link-status');
    const update = () => {
        const link = new URL(page.value);
        link.searchParams.set('via', channel.value);
        result.value = link.href;
        status.textContent = '';
    };
    page.addEventListener('change', update);
    channel.addEventListener('change', update);
    result.addEventListener('click', () => result.select());
    builder.querySelector('#ot-link-copy').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(result.value);
            status.textContent = 'Lien copié pour ' + channel.selectedOptions[0].textContent + '.';
        } catch {
            result.focus();
            result.select();
            status.textContent = 'Copiez le lien sélectionné.';
        }
    });
    update();
})();
