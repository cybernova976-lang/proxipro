import { ConversionError } from '../pdf-word/reader.js';

// A narrow browser window alone does not make a desktop webcam a phone.
// Include tablets and phones with an attached keyboard or mouse.
export function isMobileDevice() {
    return navigator.userAgentData?.mobile === true
        || /Android|iPhone|iPad|iPod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
        || matchMedia('(pointer:coarse) and (hover:none) and (any-hover:none)').matches;
}

// Android may rebuild the tab while the camera
// is open. Remember the destination, never the photo or its contents.
const key = 'prokejem.scanner.camera';
const recoveryDelay = 3000;
const pollLimit = 60000;

export function nativeCamera(input, {snapshot,restore,available,accept,notice,run,waiting,recover}) {
    let pending, timer, replacement, returnedAt, offered, leftPage, reading = false;
    function cancel() {
        clearTimeout(timer);
        if (pending) waiting(false);
        pending = replacement = null;
        input.value = '';
        returnedAt = offered = leftPage = null;
        try { sessionStorage.removeItem(key); } catch { /* Storage is optional. */ }
    }
    function open(page) {
        // Keep the old photo only in this tab, never in session storage.
        cancel();
        replacement = page;
        pending = {...snapshot(),time:Date.now()};
        if (page) pending.face = page.face;
        try { sessionStorage.setItem(key,JSON.stringify(pending)); } catch { /* Private browsing. */ }
        input.click();
        if (pending && !reading) resume();
    }
    function receive(file) {
        const destination = pending, replacing = replacement, lostPrevious = destination.previous && !snapshot().previous;
        reading = true;
        run(async () => {
            try {
                waiting(true);
                if (file.size>20*1024*1024) throw new ConversionError('La photo dépasse la limite de 20 Mo.');
                // Some camera providers only grant temporary read access.
                // Own the bytes before clearing the input or exporting later.
                let bytes;
                for (const delay of [0,250,750]) {
                    if (delay) await new Promise(resolve=>setTimeout(resolve,delay));
                    bytes = await file.arrayBuffer().catch(() => null);
                    if (bytes?.byteLength) break;
                }
                if (!bytes?.byteLength) throw new ConversionError('Photo illisible. Reprenez-la dans le scanner ou importez-la depuis la galerie.');
                // Retain the destination until the new page is actually on
                // screen. A reload during decoding can then offer a retake.
                input.value = '';
                await accept(new File([bytes],file.name,{type:file.type}),replacing);
                if (lostPrevious) notice('Photo ajoutée. Le scanner a redémarré. Ajoutez de nouveau les photos précédentes.');
            } finally {
                if (pending === destination) cancel();
                reading = false;
            }
        });
    }
    function resume() {
        clearTimeout(timer);
        if (!pending || reading) return;
        if (document.hidden) {
            leftPage = true;
            returnedAt = null;
        }
        const file = input.files?.[0];
        if (file?.size && available()) return receive(file);
        if (document.hidden) return;
        // Android can restore focus before it populates the FileList. A
        // subsequent change event is not guaranteed after tab restoration.
        returnedAt ??= Date.now();
        const elapsed = Date.now()-returnedAt;
        // Focus alone is not evidence that a photo was received.
        if (available() && !offered && elapsed >= recoveryDelay) {
            offered = true;
            recover(pending.face,replacement,pending.previous && !snapshot().previous);
        }
        // Keep listening to normal events even after active polling stops.
        if (elapsed < pollLimit) timer = setTimeout(resume,offered ? 750 : 150);
    }
    input.oninput = input.onchange = resume;
    input.oncancel = () => {
        if (reading || !pending) return;
        // A provider can report an empty result while the page is
        // returning from the background, before publishing the file.
        if (leftPage || document.hidden || input.files?.length) resume();
        else cancel();
    };
    window.addEventListener('pageshow',resume);
    window.addEventListener('focus',resume);
    document.addEventListener('visibilitychange',resume);
    try { pending = JSON.parse(sessionStorage.getItem(key)); } catch { /* No recoverable handoff. */ }
    if (pending && Date.now()-pending.time<600000 && [null,'Recto','Verso'].includes(pending.face)) {
        leftPage = true;
        restore(pending.face);
        resume();
    } else cancel();
    return { open, cancel };
}
