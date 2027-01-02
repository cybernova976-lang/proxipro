import { encodeImage } from '../image-export.js';

// Only ask for continuous focus and exposure when the active camera offers
// them. Some mobile browsers expose capabilities but reject changes.
export async function tuneCamera(track) {
    try {
        const caps = track.getCapabilities?.(), settings = track.getSettings?.();
        const advanced = [];
        for (const key of ['focusMode','exposureMode']) {
            if (caps?.[key]?.includes('continuous') && settings?.[key]!=='continuous') {
                advanced.push({[key]:'continuous'});
            }
        }
        if (advanced.length) await track.applyConstraints({advanced});
    } catch { /* Continue with the device defaults. */ }
}

// Prefer a still exposure on a phone. Keep a frame
// from the shutter press in case the device cannot produce a still.
async function stillPhoto(track,limit) {
    if (!window.ImageCapture || !track) return null;
    let timer;
    try {
        const camera = new ImageCapture(track);
        const blob = await Promise.race([
            // Ask for a document-sized still independently of preview
            // resolution, without requesting a 50+ MP sensor's full size.
            camera.takePhoto({imageWidth:4096}).catch(error => {
                if (!['OverconstrainedError','NotSupportedError'].includes(error.name)) throw error;
                return camera.takePhoto();
            }),
            new Promise(resolve=>{ timer = setTimeout(()=>resolve(null),4000); }),
        ]);
        if (blob?.size && blob.size <= limit && /^image\/(jpeg|png|webp)$/.test(blob.type)) return blob;
    } catch { /* The track may only support streaming. */ }
    finally { clearTimeout(timer); }
    return null;
}

// The video is only a viewfinder. Read it on a shutter press and
// hand finished photos to the same scanner that handles gallery files.
export function manualCamera(dialog) {
    const video = dialog.querySelector('video');
    const status = dialog.querySelector('#scan-advice'), shutter = dialog.querySelector('#scan-snap');
    const series = dialog.querySelector('#scan-series'), finish = dialog.querySelector('#scan-finish');
    const phone = dialog.querySelector('#scan-native'), library = dialog.querySelector('#scan-library');
    const title = dialog.querySelector('#scan-guide-title');
    const stop = stream => stream?.getTracks().forEach(track => track.stop());
    let active;

    function release() {
        clearTimeout(active.timer);
        stop(video.srcObject);
        video.srcObject = null;
        shutter.disabled = true;
    }

    function close() {
        if (!active) return;
        release();
        // Backgrounding can happen while the captured frame is being encoded.
        if (active.saving) {
            active.finishing = true;
            return;
        }
        const {files,accept} = active;
        active = null;
        dialog.close();
        if (files.length) accept(files);
    }

    function fallback(reason = 'Caméra indisponible. Autorisez son accès ou choisissez une autre option.') {
        if (active.saving || active.files.length) return close();
        active.unavailable = true;
        release();
        series.closest('label').hidden = true;
        dialog.classList.add('unavailable');
        status.textContent = reason;
        (phone.hidden ? library : phone).focus({preventScroll:true});
    }

    dialog.querySelector('#scan-close').onclick = finish.onclick = close;
    dialog.oncancel = event => { event.preventDefault(); close(); };
    document.addEventListener('visibilitychange', () => { if (document.hidden) close(); });
    window.addEventListener('pagehide', close);
    phone.onclick = () => {
        const {native} = active;
        close();
        native();
    };
    library.onclick = () => {
        const {gallery} = active;
        close();
        gallery();
    };

    shutter.onclick = async () => {
        if (!active || shutter.disabled || video.readyState < 2) return;
        const session = active;
        const photo = document.createElement('canvas');
        const multiple = series.checked && session.slots > 1 && !session.face;
        session.saving = shutter.disabled = phone.disabled = library.disabled = series.disabled = finish.disabled = true;
        status.textContent = 'Enregistrement de la photo…';
        try {
            const scale = Math.min(1, Math.sqrt(8_000_000/(video.videoWidth*video.videoHeight)));
            photo.width = Math.round(video.videoWidth*scale);
            photo.height = Math.round(video.videoHeight*scale);
            photo.getContext('2d').drawImage(video,0,0,photo.width,photo.height);
            const still = session.preferStill && await stillPhoto(video.srcObject?.getVideoTracks()[0],Math.min(session.bytes,20*1024*1024));
            const blob = still || await encodeImage(photo,'jpg',.97);
            if (blob.size>session.bytes || blob.size>20*1024*1024) {
                session.error = 'Photo trop lourde. Utilisez une image plus légère.';
            } else {
                const ext = blob.type==='image/jpeg' ? 'jpg' : blob.type.split('/')[1];
                session.files.push(new File([blob],'photo.'+ext,{type:blob.type}));
                session.bytes -= blob.size;
            }
        } catch {
            session.error = 'Enregistrement impossible. Réessayez ou importez une photo.';
        } finally {
            photo.width = 0;
            session.saving = phone.disabled = library.disabled = series.disabled = finish.disabled = false;
        }
        if (session.error) return fallback(session.error);
        if (session.finishing || !multiple || session.files.length >= session.slots) return close();
        phone.hidden = library.hidden = true;
        finish.hidden = false;
        finish.textContent = 'Terminer (' + session.files.length + ')';
        status.textContent = 'Photo enregistrée. Prenez la suivante ou terminez la série.';
        shutter.disabled = false;
    };

    return async options => {
        if (active) return;
        const mobile = options.mobile || matchMedia('(any-pointer:coarse)').matches;
        if (!dialog.showModal || (!navigator.mediaDevices?.getUserMedia && mobile)) return options.native();
        const session = active = {...options, files:[]};
        const stale = () => active !== session || session.unavailable;
        title.textContent = session.face ? 'Photographier le '+session.face.toLowerCase() : 'Prendre une photo';
        series.checked = !!session.series && !session.face && session.slots > 1;
        series.closest('label').hidden = !!session.face || session.slots < 2;
        finish.hidden = true;
        phone.hidden = !mobile;
        library.hidden = false;
        shutter.disabled = true;
        dialog.classList.remove('unavailable');
        status.textContent = 'Autorisez la caméra pour afficher l’aperçu.';
        dialog.showModal();
        session.timer = setTimeout(() => {
            if (!stale()) fallback('La caméra ne répond pas. Réessayez ou importez une photo.');
        },15000);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video:{ facingMode:{ideal:'environment'}, width:{ideal:2560}, height:{ideal:1920} },
                audio:false,
            });
            if (stale()) return stop(stream);
            video.srcObject = stream;
            const track = stream.getVideoTracks()[0];
            track.onended = () => { if (!stale()) fallback(); };
            await video.play();
            if (stale()) return;
            clearTimeout(session.timer);
            tuneCamera(track);
            status.textContent = 'Gardez les quatre coins visibles. Le cadrage se fera après la prise.';
            shutter.disabled = false;
        } catch {
            if (!stale()) fallback();
        }
    };
}
