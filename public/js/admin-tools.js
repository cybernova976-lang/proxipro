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
})();
