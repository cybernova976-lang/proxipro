import { ConversionError } from '../pdf-word/reader.js';

// A narrow browser window alone does not make a desktop webcam a phone.
// Include tablets and phones with an attached keyboard or mouse.
export function prefersNativeCamera() {
    return navigator.userAgentData?.mobile === true
        || /Android|iPhone|iPad|iPod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
        || matchMedia('(pointer:coarse) and (hover:none) and (any-hover:none)').matches;
}

// Android may rebuild the tab while the camera
// is open. Remember the destination, never the photo or its contents.
const key = 'prokejem.scanner.camera';

export function nativeCamera(input, {snapshot,restore,available,accept,notice,run}) {
    let pending, timer, replacement, reading = false;
    function cancel() {
        clearTimeout(timer);
        pending = replacement = null;
        try { sessionStorage.removeItem(key); } catch { /* Storage is optional. */ }
    }
    function open(page) {
        // Keep the old photo only in this tab, never in session storage.
        input.value = '';
        replacement = page;
        pending = {...snapshot(),time:Date.now()};
        if (page) pending.face = page.face;
        try { sessionStorage.setItem(key,JSON.stringify(pending)); } catch { /* Private browsing. */ }
        input.click();
    }
    function receive() {
        const file = input.files?.[0];
        if (!file || !pending || reading || !available()) return;
        const destination = pending, replacing = replacement, lostPrevious = destination?.previous && !snapshot().previous;
        cancel();
        reading = true;
        run(async () => {
            try {
                if (file.size>20*1024*1024) throw new ConversionError('La photo dépasse la limite de 20 Mo.');
                // Some camera providers only grant temporary read access.
                // Own the bytes before clearing the input or exporting later.
                const bytes = await file.arrayBuffer().catch(() => null);
                if (!bytes?.byteLength) throw new ConversionError('Photo illisible. Reprenez-la dans le scanner ou importez-la depuis la galerie.');
                await accept(new File([bytes],file.name,{type:file.type}),destination?.face,replacing);
                if (lostPrevious) notice('Photo ajoutée. Le scanner a redémarré. Ajoutez de nouveau les photos précédentes.');
            } finally {
                input.value = '';
                reading = false;
            }
        });
    }
    function resume() {
        if (!pending || document.hidden || !available()) return;
        if (input.files?.length) return receive();
        // Focus often comes back before input/change. Leave late events
        // usable even after displaying the recovery instructions.
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!pending || document.hidden || !available()) return;
            if (input.files?.length) return receive();
            notice('Le téléphone n’a transmis aucune photo. Reprenez-la dans le scanner ou importez-la depuis la galerie.' +
                (pending.previous && !snapshot().previous ? ' Les photos précédentes doivent aussi être ajoutées de nouveau.' : ''));
        },1800);
    }
    input.oninput = input.onchange = receive;
    input.oncancel = cancel;
    window.addEventListener('pageshow',resume);
    window.addEventListener('focus',resume);
    document.addEventListener('visibilitychange',resume);
    try { pending = JSON.parse(sessionStorage.getItem(key)); } catch { /* No recoverable handoff. */ }
    if (pending && Date.now()-pending.time<600000 && [null,'Recto','Verso'].includes(pending.face)) {
        restore(pending.face);
        resume();
    } else cancel();
    return { open, cancel };
}
