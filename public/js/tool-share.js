(() => {
    'use strict';

    const trigger = document.querySelector('.tool-share-open');
    const dialog = document.getElementById('tool-share');
    if (!trigger || !dialog?.showModal) return;

    const picker = dialog.querySelector('select');
    const initial = [...picker.options].findIndex(option => option.defaultSelected);
    const status = dialog.querySelector('[role="status"]');
    const manual = dialog.querySelector('textarea');
    const native = dialog.querySelector('[data-native]');
    const channel = name => dialog.querySelector('[data-channel="' + name + '"]');
    let payload;
    let message;

    function update() {
        // Only use the public catalogue. The address bar and editor can contain private data.
        const option = picker.selectedOptions[0];
        const text = option.dataset.message;
        const url = option.value;
        const title = option.dataset.shareTitle;
        dialog.querySelector('[data-cover]').src = option.dataset.image;
        dialog.querySelector('[data-title]').textContent = title;
        dialog.querySelector('p[data-preview]').textContent = option.dataset.preview;
        payload = { title, text, url };
        message = text + '\n\n' + url;
        dialog.querySelector('p[data-message]').textContent = text;
        dialog.querySelector('[data-url]').textContent = url;
        status.textContent = '';
        manual.hidden = true;
        manual.value = '';

        const encoded = encodeURIComponent(url);
        channel('whatsapp').href = 'https://wa.me/?text=' + encodeURIComponent(message);
        channel('facebook').href = 'https://www.facebook.com/sharer/sharer.php?u=' + encoded;
        channel('linkedin').href = 'https://www.linkedin.com/sharing/share-offsite/?url=' + encoded;
        channel('email').href = 'mailto:?subject=' + encodeURIComponent(title) + '&body=' + encodeURIComponent(message);
        native.hidden = typeof navigator.share !== 'function' || (navigator.canShare && !navigator.canShare(payload));
    }

    async function copy(linkOnly) {
        const value = linkOnly ? payload.url : message;
        manual.hidden = true;
        try {
            await navigator.clipboard.writeText(value);
            status.textContent = linkOnly ? 'Lien copié.' : 'Message et lien copiés. Vous pouvez les coller dans votre publication.';
        } catch {
            status.textContent = 'Copiez le texte sélectionné ci-dessous.';
            manual.value = value;
            manual.hidden = false;
            manual.focus();
            manual.select();
            manual.setSelectionRange(0, value.length);
        }
    }

    trigger.addEventListener('click', () => {
        picker.selectedIndex = initial;
        update();
        dialog.showModal();
    });
    picker.addEventListener('change', update);
    dialog.querySelector('[data-copy="link"]').addEventListener('click', () => copy(true));
    dialog.querySelector('[data-copy="message"]').addEventListener('click', () => copy(false));
    native.addEventListener('click', async () => {
        status.textContent = '';
        try {
            await navigator.share(payload);
            dialog.close();
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = 'Partage indisponible. Vous pouvez copier le message.';
        }
    });
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    trigger.hidden = false;
})();
