import { guidance, samePage, trackPage } from './guide.js';
import { burst, detailSampler } from './burst.js';
import { cornerMarks } from './framing.js';
import { livePredictions } from './segmenter.js';
import { encodeImage } from '../image-export.js';

export { guidance };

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

// Only one analysis in flight. Drop intervening video frames on slower
// phones rather than showing coordinates for a scene that is already gone.
function analyser(card) {
    let worker, pending;
    try {
        worker = new Worker(new URL('./worker.js',import.meta.url),{type:'module'});
        // The script can fail while permission is still being requested,
        // before there is a first frame to resolve.
        worker.onerror = event => { event.preventDefault(); stop(); };
        worker.onmessageerror = stop;
    }
    catch { /* Restricted browsers can still scan synchronously. */ }
    function stop() {
        worker?.terminate();
        worker = null;
        pending?.();
    }
    function read(image,seed) {
        if (!worker) return guidance(image,seed,card);
        return new Promise((resolve,reject) => {
            const timer=setTimeout(stop,2500);
            pending = result => {
                pending = null;
                clearTimeout(timer);
                try { resolve(result || guidance(image,seed,card)); }
                catch (error) { reject(error); }
            };
            worker.onmessage = event => pending?.(event.data);
            try { worker.postMessage({ live:true,image,seed,card }); }
            catch { stop(); }
        });
    }
    return { read, stop };
}

export function cameraGuide(dialog, native, accept, capacity) {
    const video = dialog.querySelector('video'), overlay = dialog.querySelector('svg');
    const outline = overlay.querySelector('polygon'), corners = overlay.querySelector('path');
    const status = dialog.querySelector('#scan-advice'), shutter = dialog.querySelector('#scan-snap');
    const auto = dialog.querySelector('#scan-handsfree'), series = dialog.querySelector('#scan-series');
    const finish = dialog.querySelector('#scan-finish'), phone = dialog.querySelector('#scan-native');
    const title = dialog.querySelector('#scan-guide-title');
    const sheetGuide = corners.getAttribute('d');
    const warning = dialog.querySelector('#scan-alert-corners');
    const sample = document.createElement('canvas'), tracker = trackPage();
    const candidates = burst(), score = detailSampler();
    const context = sample.getContext('2d',{willReadFrequently:true});
    const message = text => { if (text !== status.textContent) status.textContent = text; };
    const stop = stream => stream?.getTracks().forEach(track => track.stop());
    let token = 0, timer, engine, taking, lastPrint, files, hints, limits, started, armed, predictions;
    let sequence = 0, awaitingFrame = null, previewLimit=560, lastTime;
    function resetTracking() {
        sequence++;
        if (awaitingFrame!==null) video.cancelVideoFrameCallback?.(awaitingFrame);
        awaitingFrame = null;
        lastTime = undefined;
        candidates.clear();
        predictions?.reset();
        tracker.reset();
        armed = false;
        dialog.classList.remove('ready','partial');
        warning.removeAttribute('d');
        shutter.style.removeProperty('--scan-progress');
        started = performance.now();
    }
    function close() {
        const captured = files, guides = hints;
        token++;
        clearTimeout(timer);
        engine?.stop();
        stop(video.srcObject);
        video.srcObject = null;
        resetTracking();
        taking = false;
        lastPrint = null;
        files = hints = null;
        sample.width = 0;
        shutter.disabled = true;
        outline.removeAttribute('points');
        corners.style.display = '';
        dialog.close();
        if (captured?.length) accept(captured,guides);
    }
    function fallback(reason = 'Caméra indisponible. Utilisez la caméra du téléphone ou fermez pour importer une photo.') {
        if (files.length) return close();
        clearTimeout(timer);
        engine.stop();
        stop(video.srcObject);
        video.srcObject = null;
        shutter.disabled = true;
        resetTracking();
        message(reason);
    }
    dialog.querySelector('#scan-close').onclick = finish.onclick = close;
    phone.onclick = () => { close(); native(); };
    dialog.oncancel = event => { event.preventDefault(); close(); };
    document.addEventListener('visibilitychange', () => { if (document.hidden && dialog.open) close(); });
    window.addEventListener('pagehide', () => { if (dialog.open) close(); });
    auto.onchange = series.onchange = resetTracking;

    function thumbnail(source,w,h) {
        const scale = Math.min(1,previewLimit/Math.max(w,h));
        const width = Math.round(w*scale), height = Math.round(h*scale);
        if (sample.width !== width || sample.height !== height) {
            sample.width = width;
            sample.height = height;
            context.imageSmoothingQuality = 'high';
            resetTracking();
        }
        context.drawImage(source,0,0,width,height);
        return context.getImageData(0,0,width,height);
    }

    function freeze() {
        const photo = document.createElement('canvas');
        const scale = Math.min(1, Math.sqrt(8_000_000/(video.videoWidth*video.videoHeight)));
        photo.width = Math.round(video.videoWidth*scale);
        photo.height = Math.round(video.videoHeight*scale);
        photo.getContext('2d').drawImage(video,0,0,photo.width,photo.height);
        return photo;
    }

    async function take(expected,photo,shot) {
        if (shutter.disabled || taking || (!photo && video.readyState < 2)) return;
        const id = token;
        taking = shutter.disabled = true;
        candidates.clear();
        clearTimeout(timer);
        try {
            // A manual press always uses a fresh frame, even for an
            // incomplete page. Auto has already analysed this exact still.
            if (!expected) {
                photo = freeze();
                shot = guidance(thumbnail(photo,photo.width,photo.height),null,!!limits.faces);
            }
            if (expected && (shot.tip || !auto.checked || samePage(shot.print,lastPrint) ||
                expected.some(([x,y],i) => Math.hypot(x-shot.points[i][0],y-shot.points[i][1])>.05))) {
                photo.width = 0;
                message(shot.tip || 'Cadrage modifié. Stabilisez le téléphone.');
                return;
            }
            message('Enregistrement de la photo…');
            const blob = await encodeImage(photo,'jpg',.97);
            if (id !== token) return;
            if (blob.size>limits.bytes || blob.size>20*1024*1024) {
                return fallback('Photo trop lourde. Terminez votre document avant d’ajouter des pages.');
            }
            files.push(new File([blob],'photo.jpg',{type:blob.type}));
            hints.push(shot.tip ? null : shot.paper || shot.printed || shot.points);
            limits.bytes -= blob.size;
            if (!series.checked || files.length>=limits.slots) return close();
            lastPrint = shot.print;
            phone.hidden = true;
            finish.hidden = false;
            finish.textContent = 'Terminer (' + files.length + ')';
            if (limits.faces) title.textContent = 'Verso · 2/2';
            message(limits.faces ? 'Recto pris. Retournez la carte.' : 'Page ajoutée. Présentez la suivante.');
        } catch {
            if (id === token) fallback();
        } finally {
            if (photo) photo.width = 0;
            if (id === token && video.srcObject) {
                taking = false;
                resetTracking();
                shutter.disabled = false;
                timer = setTimeout(() => tick(id),350);
            }
        }
    }
    shutter.onclick = () => take();

    async function tick(id) {
        if (id !== token || taking) return;
        const start = performance.now();
        if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
            const w = video.videoWidth, h = video.videoHeight;
            const size = Math.min(video.clientWidth/w,video.clientHeight/h);
            if (limits.faces) {
                const dx = Math.min(.42,.42*1.58*h/w), dy = dx*w/(1.58*h);
                const path = [[-1,-1],[1,-1],[-1,1],[1,1]].map(([x,y]) =>
                    'M'+(.5+x*(dx-.08))+' '+(.5+y*dy)+'h'+(x*.08)+'v'+(-y*.06)).join('');
                corners.setAttribute('d',path);
            }
            overlay.style.width = w*size+'px';
            overlay.style.height = h*size+'px';
            shutter.disabled = false;
            // While the frame is stable, analyse a thumbnail of the still
            // we can actually save. Reading the video again after waiting
            // for the worker used to lose valid shots on slower devices.
            const pageCount = files.length;
            let result, photo, revision;
            try {
                // A frozen stream must not count the same exposure twice.
                // The manual button remains available while we wait.
                if (auto.checked && armed && (awaitingFrame!==null ||
                    (!video.requestVideoFrameCallback && Number.isFinite(lastTime) && lastTime===video.currentTime))) {
                    // A suspended stream is not another stability vote. Do not copy
                    // the large canvas repeatedly while waiting for the camera.
                    timer=setTimeout(()=>tick(id),80);
                    return;
                }
                if (auto.checked && armed) {
                    photo = freeze();
                    lastTime=video.currentTime;
                    if (video.requestVideoFrameCallback) {
                        awaitingFrame = video.requestVideoFrameCallback(()=>{ awaitingFrame=null; });
                    }
                }
                const image = photo ? thumbnail(photo,photo.width,photo.height) : thumbnail(video,w,h);
                revision = sequence;
                const seed = predictions && tracker.guide(predictions.observe(image,start),start);
                result = await engine.read(image,seed);
            } catch {
                if (photo) photo.width = 0;
                if (id === token) fallback();
                return;
            }
            // A manual press may have completed while the worker was busy.
            if (id !== token || taking || !video.srcObject || files.length!==pageCount) {
                if (photo) photo.width = 0;
                return;
            }
            const elapsed=performance.now()-start;
            // A costly live pass used to miss every stability window on
            // slower phones. Reduce preview work only, never the saved still.
            if (elapsed>480 && previewLimit>320) previewLimit=previewLimit===560 ? 416 : 320;
            if (revision!==sequence || video.videoWidth!==w || video.videoHeight!==h || elapsed>850) {
                if (photo) photo.width = 0;
                resetTracking();
                timer = setTimeout(()=>tick(id),50);
                return;
            }
            if (samePage(lastPrint,result.print)) result.tip = limits.faces ? 'Recto pris. Retournez la carte pour le verso.' :
                'Page déjà prise. Présentez la suivante ou touchez Terminer.';
            const now = performance.now();
            if (limits.faces && !predictions && !result.points && now-started>700) {
                predictions = livePredictions();
                predictions.prepare();
            }
            const {points,ready,capture,holding,progress=0} = tracker.update(result,start);
            if (points) outline.setAttribute('points',points.join(' '));
            else outline.removeAttribute('points');
            corners.style.display = points ? 'none' : '';
            if (!holding) warning.setAttribute('d',cornerMarks(points,result.warning));
            dialog.classList.toggle('ready',ready);
            dialog.classList.toggle('partial',!holding && !!result.partial);
            if (auto.checked && progress) shutter.style.setProperty('--scan-progress',progress*100+'%');
            else shutter.style.removeProperty('--scan-progress');
            if (!holding) {
                const stable = auto.checked ? 'Gardez cette position. Sélection de la photo la plus nette…' : 'Cadrage stable. Prenez la photo.';
                const slow = auto.checked && !lastPrint && now-started>6000 && !ready;
                const advice = result.tip || (ready ? stable : 'Gardez le téléphone immobile.');
                message(slow ? advice+' Vous pouvez aussi toucher le bouton blanc.' : advice);
            }
            armed = auto.checked && progress>=1/3 && !holding;
            if (!armed) candidates.clear();
            if (armed && photo) {
                // Give a cold model a short head start without ever making
                // network access a prerequisite for hands-free capture.
                const waiting = predictions?.waiting && now-started<1350;
                let focus;
                try { focus = score(photo,result.points); }
                catch { focus = 0; } // A failed canvas read must not stop the camera.
                const winner = candidates.offer(photo,result,focus,start,capture && !waiting);
                if (winner) return take(points,winner.photo,winner.shot);
            } else if (photo) photo.width = 0;
        }
        // Include analysis time in the interval on slower phones.
        timer = setTimeout(() => tick(id),Math.max(40,150-(performance.now()-start)));
    }
    return async () => {
        if (!navigator.mediaDevices?.getUserMedia || !dialog.showModal) return native();
        const id = ++token;
        files = [];
        hints = [];
        limits = capacity();
        finish.hidden = true;
        phone.hidden = false;
        title.textContent = limits.faces ? limits.faces[0]+' · '+(limits.faces[0]==='Recto' ? 1 : 2)+'/2' : 'Photo guidée';
        corners.setAttribute('d',sheetGuide);
        series.closest('label').hidden = !!limits.faces;
        series.checked = !!limits.faces;
        series.disabled = limits.slots<2;
        engine = analyser(!!limits.faces);
        previewLimit = 560;
        predictions = limits.faces ? null : livePredictions();
        message('Autorisez la caméra pour afficher le cadrage.');
        dialog.showModal();
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video:{ facingMode:{ideal:'environment'}, width:{ideal:2560}, height:{ideal:1920} },
                audio:false,
            });
            if (id !== token) return stop(stream);
            predictions?.prepare();
            video.srcObject = stream;
            const track = stream.getVideoTracks()[0];
            track.onended = () => { if (id === token) fallback(); };
            await video.play();
            if (id !== token) return;
            tuneCamera(track);
            tick(id);
        } catch {
            if (id === token) fallback();
        }
    };
}
