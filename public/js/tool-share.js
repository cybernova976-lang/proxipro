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
    const shareImage = dialog.querySelector('[data-share-image]');
    const downloadImage = dialog.querySelector('[data-download-image]');
    const channel = name => dialog.querySelector('[data-channel="' + name + '"]');
    let payload;
    let message;
    let copyUrl;
    let imagePayload;

    // Load only the public card before the tap. File sharing needs an active user gesture.
    async function prepareImage(url, current) {
        imagePayload = null;
        shareImage.hidden = true;
        const name = 'prokejem-' + url.pathname.split('/').pop();
        downloadImage.href = url.href;
        downloadImage.download = name;
        if (!navigator.share || !navigator.canShare || url.origin !== location.origin) return;
        try {
            const response = await fetch(url, { credentials: 'omit', redirect: 'error', cache: 'force-cache', referrerPolicy: 'no-referrer' });
            if (!response.ok) return;
            const blob = await response.blob();
            if (current !== payload || !blob.size || blob.type !== 'image/jpeg') return;
            const file = new File([blob], name, { type: blob.type });
            const data = { files: [file], text: current.text + '\n\n' + current.url };
            if (!navigator.canShare(data)) return;
            imagePayload = data;
            shareImage.hidden = false;
        } catch {
            // Download and link sharing remain available without native file support.
        }
    }

    function update() {
        // Only use the public catalogue. The address bar and editor can contain private data.
        const option = picker.selectedOptions[0];
        const text = option.dataset.message;
        const url = option.value;
        const title = option.dataset.shareTitle;
        const cover = new URL(option.dataset.image, location.origin);
        dialog.querySelector('[data-cover]').src = cover.href;
        dialog.querySelector('[data-title]').textContent = title;
        dialog.querySelector('p[data-preview]').textContent = option.dataset.preview;
        const shared = via => {
            const target = new URL(url);
            target.searchParams.set('via', via);
            return target.href;
        };
        payload = { title, text, url: shared('partage') };
        copyUrl = shared('copie');
        message = text + '\n\n' + copyUrl;
        prepareImage(cover, payload);
        dialog.querySelector('p[data-message]').textContent = text;
        dialog.querySelector('[data-url]').textContent = url;
        status.textContent = '';
        manual.hidden = true;
        manual.value = '';

        // A new public URL lets WhatsApp refresh the preview when the artwork changes.
        const whatsappUrl = new URL(shared('whatsapp'));
        const version = cover.searchParams.get('v');
        if (/^[a-f0-9]{8}$/.test(version)) whatsappUrl.searchParams.set('apercu', version);
        channel('whatsapp').href = 'https://wa.me/?text=' + encodeURIComponent(text + '\n\n' + whatsappUrl.href);
        channel('facebook').href = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(shared('facebook'));
        channel('linkedin').href = 'https://www.linkedin.com/sharing/share-offsite/?url=' + encodeURIComponent(shared('linkedin'));
        channel('email').href = 'mailto:?subject=' + encodeURIComponent(title) + '&body=' + encodeURIComponent(text + '\n\n' + shared('email'));
        native.hidden = typeof navigator.share !== 'function' || (navigator.canShare && !navigator.canShare(payload));
    }

    async function copy(linkOnly) {
        const value = linkOnly ? copyUrl : message;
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
    async function share(data) {
        if (!data) return;
        status.textContent = '';
        try {
            await navigator.share(data);
            dialog.close();
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = data.files
                ? 'Téléchargez l’image puis joignez-la à votre message.'
                : 'Partage indisponible. Vous pouvez copier le message.';
        }
    }
    native.addEventListener('click', () => share(payload));
    shareImage.addEventListener('click', () => share(imagePayload));
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    trigger.hidden = false;
})();
