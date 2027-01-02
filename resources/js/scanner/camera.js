import { cardMemoryMs, guidance, samePage, stillPresent, trackPage } from './guide.js';
import { burst, detailSampler } from './burst.js';
import { cornerMarks, outerFrame } from './framing.js';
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
    function stop(cancelled = false) {
        worker?.terminate();
        worker = null;
        pending?.(null,cancelled===true);
    }
    function read(image,seed,source) {
        if (!worker) return guidance(image,seed,card,source);
        return new Promise((resolve,reject) => {
            const timer=setTimeout(stop,2500);
            pending = (result,cancelled) => {
                pending = null;
                clearTimeout(timer);
                if (cancelled) return resolve(null);
                try { resolve(result || guidance(image,seed,card,source)); }
                catch (error) { reject(error); }
            };
            worker.onmessage = event => pending?.(event.data);
            try { worker.postMessage({ live:true,image,seed,card,source }); }
            catch { stop(); }
        });
    }
    return { read, stop:() => stop(true) };
}

export function cameraGuide(dialog, {native, gallery, accept, capacity}) {
    const video = dialog.querySelector('video'), overlay = dialog.querySelector('svg');
    const outline = overlay.querySelector('polygon'), corners = overlay.querySelector('path');
    const status = dialog.querySelector('#scan-advice'), shutter = dialog.querySelector('#scan-snap');
    const auto = dialog.querySelector('#scan-handsfree'), series = dialog.querySelector('#scan-series');
    const finish = dialog.querySelector('#scan-finish'), phone = dialog.querySelector('#scan-native');
    const library = dialog.querySelector('#scan-library');
    const title = dialog.querySelector('#scan-guide-title');
    const sheetGuide = corners.getAttribute('d');
    const warning = dialog.querySelector('#scan-alert-corners');
    const check = dialog.querySelector('#scan-check-image'), actions = dialog.querySelector('.scan-check-actions');
    const keep = dialog.querySelector('#scan-keep'), retake = dialog.querySelector('#scan-retake');
    const sample = document.createElement('canvas'), tracker = trackPage();
    const candidates = burst(), score = detailSampler();
    const context = sample.getContext('2d',{willReadFrequently:true});
    const versoAdvice = 'Recto pris. Présentez le verso avec les quatre coins visibles.';
    const message = text => { if (text !== status.textContent) status.textContent = text; };
    const stop = stream => stream?.getTracks().forEach(track => track.stop());
    let token = 0, timer, engine, taking, lastPrint, files, hints, limits, started, armed, predictions;
    let sequence = 0, awaitingFrame = null, previewLimit=560, lastTime, lastPresented;
    let missingSince, outlineTimer, decide, sensorWidth, sensorHeight;
    let lateRun=0, helpTimer, offerManual=false, startupTimer, saving=false, finishAfterSave=false;
    function manualControls() {
        engine?.stop();
        engine = predictions = null;
        series.checked = false;
        library.hidden = !!files.length;
        series.closest('label').hidden = auto.closest('label').hidden = true;
        dialog.classList.add('manual');
    }
    function startFace() {
        clearTimeout(helpTimer);
        offerManual=false;
        if (!engine || !auto.checked) return;
        helpTimer=setTimeout(()=>{
            offerManual=true;
            if (!taking && !shutter.disabled && !lastPrint) message('Prise lente. Touchez le bouton blanc pour photographier.');
        },4200);
    }
    function clearOutline() {
        clearTimeout(outlineTimer);
        outline.removeAttribute('points');
        corners.style.display = '';
        dialog.classList.remove('ready','partial');
        warning.removeAttribute('d');
        shutter.style.removeProperty('--scan-progress');
    }
    function resetTracking() {
        sequence++;
        if (awaitingFrame!==null) video.cancelVideoFrameCallback?.(awaitingFrame);
        awaitingFrame = null;
        lastTime = undefined;
        missingSince = null;
        lateRun=0;
        candidates.clear();
        predictions?.reset();
        tracker.reset();
        armed = false;
        clearOutline();
        started = performance.now();
    }
    function presentedFrames() {
        const quality = video.getVideoPlaybackQuality?.();
        return quality && quality.totalVideoFrames-quality.droppedVideoFrames;
    }
    // The preview and the JPEG come from the same frozen exposure. Never
    // substitute pixels from a different shot under a reflective area.
    function reviewCard(photo,shot) {
        const xs=shot.points.map(p=>p[0]), ys=shot.points.map(p=>p[1]);
        const left=Math.max(0,Math.min(...xs)-.02),top=Math.max(0,Math.min(...ys)-.02);
        const w=(Math.min(1,Math.max(...xs)+.02)-left)*photo.width;
        const h=(Math.min(1,Math.max(...ys)+.02)-top)*photo.height;
        const scale=Math.min(1,1240/Math.max(w,h));
        check.width=Math.round(w*scale);
        check.height=Math.round(h*scale);
        check.getContext('2d').drawImage(photo,left*photo.width,top*photo.height,w,h,0,0,check.width,check.height);
        clearOutline();
        keep.textContent='Garder le '+limits.faces[files.length].toLowerCase();
        message('Reflet '+shot.glare.spot+'. Vérifiez que toutes les mentions sont lisibles.');
        check.hidden=actions.hidden=false;
        retake.focus({preventScroll:true});
        return new Promise(resolve=>{
            decide=accepted=>{
                check.hidden=actions.hidden=true;
                check.width=0;
                decide=null;
                resolve(accepted);
            };
        });
    }
    retake.onclick=()=>decide?.(false);
    keep.onclick=()=>decide?.(true);
    function close() {
        // The frame is already frozen. Release the camera immediately on
        // backgrounding, but let the pending JPEG finish before importing.
        if (saving) {
            finishAfterSave = true;
            stop(video.srcObject);
            return;
        }
        const captured = files, guides = hints;
        token++;
        decide?.(false);
        clearTimeout(startupTimer);
        clearTimeout(timer);
        clearTimeout(helpTimer);
        engine?.stop();
        stop(video.srcObject);
        video.srcObject = null;
        resetTracking();
        taking = false;
        lastPrint = null;
        files = hints = null;
        sample.width = 0;
        shutter.disabled = true;
        dialog.close();
        if (captured?.length) accept(captured,guides);
    }
    function fallback(reason = 'Caméra indisponible. Choisissez une autre façon d’ajouter la photo.') {
        if (saving || files.length) return close();
        token++;
        decide?.(false);
        clearTimeout(startupTimer);
        clearTimeout(timer);
        clearTimeout(helpTimer);
        taking = false;
        manualControls();
        stop(video.srcObject);
        video.srcObject = null;
        shutter.disabled = true;
        resetTracking();
        dialog.classList.add('unavailable');
        message(reason);
        phone.focus({preventScroll:true});
    }
    dialog.querySelector('#scan-close').onclick = finish.onclick = close;
    phone.onclick = () => { if (!taking) { close(); native(); } };
    library.onclick = () => { if (!taking) { close(); gallery(); } };
    dialog.oncancel = event => { event.preventDefault(); close(); };
    document.addEventListener('visibilitychange', () => { if (document.hidden && dialog.open) close(); });
    window.addEventListener('pagehide', () => { if (dialog.open) close(); });
    auto.onchange = series.onchange = () => { resetTracking(); startFace(); };

    function thumbnail(source,w,h) {
        const scale = Math.min(1,previewLimit/Math.max(w,h));
        const width = Math.round(w*scale), height = Math.round(h*scale);
        if (sample.width !== width || sample.height !== height) {
            sample.width = width;
            sample.height = height;
            context.imageSmoothingQuality = 'high';
            // Scaling the same sensor does not invalidate normalised corners.
            // Discard pending masks for the previous thumbnail size.
            predictions?.reset();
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

    async function saveFrame(photo) {
        saving = phone.disabled = library.disabled = finish.disabled = true;
        try { return await encodeImage(photo,'jpg',.97); }
        finally { saving = phone.disabled = library.disabled = finish.disabled = false; }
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
            if (!expected) photo = freeze();
            if (expected && (shot.tip || !auto.checked || samePage(shot.print,lastPrint) ||
                expected.some(([x,y],i) => Math.hypot(x-shot.points[i][0],y-shot.points[i][1])>.05))) {
                photo.width = 0;
                message(shot.tip || 'Cadrage modifié. Stabilisez le téléphone.');
                return;
            }
            if (expected && limits.faces && shot.glare) {
                const accepted=await reviewCard(photo,shot);
                if (id!==token || !video.srcObject) return;
                if (!accepted) {
                    message('Inclinez légèrement la carte pour déplacer le reflet.');
                    return;
                }
            }
            message('Enregistrement de la photo…');
            const blob = await saveFrame(photo);
            if (id !== token) return;
            if (blob.size>limits.bytes || blob.size>20*1024*1024) {
                return fallback('Photo trop lourde. Terminez votre document avant d’ajouter des pages.');
            }
            files.push(new File([blob],'photo.jpg',{type:blob.type}));
            hints.push(shot && !shot.tip ? shot.paper || shot.printed || shot.points : null);
            limits.bytes -= blob.size;
            if (finishAfterSave || !series.checked || files.length>=limits.slots) return close();
            // Only a series needs a signature to avoid shooting the same
            // side again. The saved JPEG survives even if analysis fails.
            if (!shot) {
                shot = guidance(thumbnail(photo,photo.width,photo.height),null,!!limits.faces,
                    limits.faces ? {width:photo.width,height:photo.height} : null);
                if (!shot.print) return close();
            }
            lastPrint = shot.print;
            phone.hidden = true;
            finish.hidden = false;
            finish.textContent = 'Terminer (' + files.length + ')';
            if (limits.faces) title.textContent = 'Verso · 2/2';
            message(limits.faces ? versoAdvice : 'Page ajoutée. Présentez la suivante.');
        } catch {
            if (id === token) fallback('Enregistrement impossible. Essayez l’appli photo du téléphone.');
        } finally {
            if (photo) photo.width = 0;
            if (id === token && video.srcObject) {
                taking = false;
                resetTracking();
                startFace();
                shutter.disabled = false;
                schedule(id,350);
            }
        }
    }
    shutter.onclick = () => take();

    function schedule(id,delay) {
        timer = setTimeout(() => tick(id).catch(() => {
            if (id!==token || taking || !video.srcObject) return;
            // Losing the overlay must never disable a working shutter.
            clearTimeout(helpTimer);
            resetTracking();
            manualControls();
            shutter.disabled = false;
            message('Guidage indisponible. Touchez le bouton blanc pour prendre la photo.');
        }),delay);
    }

    async function tick(id) {
        if (id !== token || taking) return;
        const start = performance.now();
        if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
            clearTimeout(startupTimer);
            shutter.disabled = false;
            if (!engine) {
                message('Touchez le bouton blanc. Le cadrage se fera après la prise.');
                return;
            }
            const w = video.videoWidth, h = video.videoHeight;
            const size = Math.min(video.clientWidth/w,video.clientHeight/h);
            if (w!==sensorWidth || h!==sensorHeight) {
                resetTracking();
                sensorWidth=w;
                sensorHeight=h;
            }
            if (limits.faces) {
                const dx = Math.min(.42,.42*1.58*h/w), dy = dx*w/(1.58*h);
                const path = [[-1,-1],[1,-1],[-1,1],[1,1]].map(([x,y]) =>
                    'M'+(.5+x*(dx-.08))+' '+(.5+y*dy)+'h'+(x*.08)+'v'+(-y*.06)).join('');
                corners.setAttribute('d',path);
            }
            overlay.style.width = w*size+'px';
            overlay.style.height = h*size+'px';
            // While the frame is stable, analyse a thumbnail of the still
            // we can actually save. Reading the video again after waiting
            // for the worker used to lose valid shots on slower devices.
            const pageCount = files.length;
            let result, photo, revision, image;
            const exposureTime=video.currentTime;
            try {
                // A lost frame callback must not stall the shutter on a
                // moving stream. Use an independent presentation counter,
                // never a timeout, to confirm a new exposure.
                if (awaitingFrame!==null && video.currentTime>lastTime && presentedFrames()>lastPresented) {
                    video.cancelVideoFrameCallback?.(awaitingFrame);
                    awaitingFrame=null;
                }
                // A frozen stream must not count the same exposure twice.
                // The manual button remains available while we wait.
                if (auto.checked && armed && (awaitingFrame!==null ||
                    (!video.requestVideoFrameCallback && Number.isFinite(lastTime) && lastTime===video.currentTime))) {
                    // A suspended stream is not another stability vote. Do not copy
                    // the large canvas repeatedly while waiting for the camera.
                    schedule(id,80);
                    return;
                }
                if (auto.checked && armed) {
                    photo = freeze();
                    lastTime=video.currentTime;
                    if (video.requestVideoFrameCallback) {
                        lastPresented=presentedFrames();
                        const handle=video.requestVideoFrameCallback(()=>{
                            if (awaitingFrame===handle) awaitingFrame=null;
                        });
                        awaitingFrame=handle;
                    }
                }
                image = photo ? thumbnail(photo,photo.width,photo.height) : thumbnail(video,w,h);
                revision = sequence;
                const seed = predictions && tracker.guide(predictions.observe(image,start),start);
                const scale=Math.min(1,Math.sqrt(8_000_000/(w*h)));
                const source=limits.faces ? tracker.cardSource(w*scale,h*scale,start) : {width:w*scale,height:h*scale};
                result = await engine.read(image,seed,source);
            } catch (error) {
                if (photo) photo.width = 0;
                throw error;
            }
            // A manual press may have completed while the worker was busy.
            if (id !== token || taking || !video.srcObject || files.length!==pageCount || !result) {
                if (photo) photo.width = 0;
                return;
            }
            const elapsed=performance.now()-start;
            // A costly live pass used to miss every stability window on
            // slower phones. Reduce preview work only, never the saved still.
            if (limits.faces) {
                // A thin sleeve and the header merge at lower resolutions.
                // Keep the successful scale unless the result is stale.
                if (elapsed>240 && previewLimit>256 && (!result.paper?.sleeve || elapsed>950)) {
                    previewLimit=previewLimit>320 ? 320 : 256;
                }
            } else if (elapsed>480 && previewLimit>320) previewLimit=previewLimit===560 ? 416 : 320;
            if (revision!==sequence || video.videoWidth!==w || video.videoHeight!==h || elapsed>950) {
                if (photo) photo.width = 0;
                resetTracking();
                if (offerManual) message('Prise lente. Touchez le bouton blanc pour photographier.');
                schedule(id,50);
                return;
            }
            // While the card is being turned, keep the same instruction
            // through a missing outline. Retain specific warnings (light, glare).
            if (limits.faces && pageCount && result.missingCard) result.tip = versoAdvice;
            if (samePage(lastPrint,result.print)) result.tip = limits.faces ? versoAdvice :
                'Page déjà prise. Présentez la suivante ou touchez Terminer.';
            // An isolated late analysis must not release the shutter. On a
            // consistently slow device, verify each exposure against a newer
            // live view of identical dimensions. Never extend a stale hint.
            const late=elapsed>(limits.faces ? 480 : 600);
            let rechecked=false;
            if (late && auto.checked && !result.tip && result.points) {
                try {
                    if (video.currentTime>exposureTime && video.readyState>=2) {
                        context.drawImage(video,0,0,image.width,image.height);
                        rechecked=stillPresent(image,context.getImageData(0,0,image.width,image.height),result);
                    }
                } catch { /* Missing live view: wait for a fresh measurement. */ }
                if (!rechecked) result={tip:'Stabilisez le téléphone.'};
            }
            lateRun=rechecked ? lateRun+1 : 0;
            const now = performance.now();
            if (limits.faces && !predictions) {
                // A single missed frame while turning a card does not
                // warrant loading the neural fallback on a phone.
                missingSince = result.points ? null : missingSince ?? start;
                if (missingSince!==null && now-missingSince>700) {
                    predictions = livePredictions();
                    predictions.prepare();
                }
            }
            const {points,ready,capture,holding,progress=0} = tracker.update(result,start,rechecked,now);
            if (limits.faces && !holding) {
                // Start the display timeout when the result reaches the UI.
                // A slow worker must not spend that budget before we draw.
                // A missed frame cannot extend or resurrect an old outline.
                clearTimeout(outlineTimer);
                if (points) outlineTimer=setTimeout(clearOutline,rechecked ? Math.min(1050,elapsed+200) : cardMemoryMs);
            }
            dialog.classList.toggle('ready',ready);
            dialog.classList.toggle('partial',!holding && !!result.partial);
            if (!holding) {
                const display = points && result.rimOffsets ? outerFrame(points,result.rimOffsets)?.corners || points : points;
                if (display) outline.setAttribute('points',display.join(' '));
                else outline.removeAttribute('points');
                corners.style.display = points ? 'none' : '';
                warning.setAttribute('d',cornerMarks(display,result.warning));
                if (auto.checked && progress) shutter.style.setProperty('--scan-progress',Math.min(95,progress*100)+'%');
                else shutter.style.removeProperty('--scan-progress');
                const stable = auto.checked ? 'Gardez cette position. Sélection de la photo la plus nette…' : 'Cadrage stable. Prenez la photo.';
                const advice = result.tip || (result.glare ? 'Reflet '+result.glare.spot+'. Inclinez légèrement la carte.' :
                    ready ? stable : 'Gardez le téléphone immobile.');
                message(offerManual && auto.checked && advice!==versoAdvice && !result.glare
                    ? (result.tip || 'Prise lente.')+' Touchez le bouton blanc.' : advice);
            }
            // Start sampling after two consistent measurements on slower
            // phones. The shutter still requires four and two fresh stills.
            armed = auto.checked && progress>=1/3 && !holding;
            const sampleStill = armed && (!late || lateRun>=2);
            if (!sampleStill) candidates.clear();
            if (sampleStill && photo) {
                // Give a cold model a short head start without ever making
                // network access a prerequisite for hands-free capture.
                const waiting = predictions?.waiting && now-started<1350;
                let focus;
                try { focus = score(photo,result.points); }
                catch { focus = 0; } // A failed canvas read must not stop the camera.
                const winner = candidates.offer(photo,result,focus,start,capture && !waiting,lateRun>=2);
                if (winner) return take(points,winner.photo,winner.shot);
            } else if (photo) photo.width = 0;
        }
        // Include analysis time in the interval on slower phones.
        schedule(id,Math.max(40,(limits.faces ? 120 : 150)-(performance.now()-start)));
    }
    return async (direct=false, inSeries=false) => {
        if (!navigator.mediaDevices?.getUserMedia || !dialog.showModal) return native();
        const id = ++token;
        files = [];
        hints = [];
        finishAfterSave = false;
        limits = capacity();
        finish.hidden = true;
        phone.hidden = false;
        library.hidden = !direct;
        title.textContent = limits.faces ? limits.faces[0]+' · '+(limits.faces[0]==='Recto' ? 1 : 2)+'/2' :
            direct ? 'Prendre une photo' : 'Photo guidée';
        corners.setAttribute('d',sheetGuide);
        dialog.classList.remove('unavailable');
        dialog.classList.toggle('manual',direct);
        auto.closest('label').hidden = direct;
        series.closest('label').hidden = direct || !!limits.faces;
        series.checked = !direct && (!!limits.faces || (inSeries && limits.slots > 1));
        series.disabled = limits.slots<2;
        engine = null;
        previewLimit = limits.faces ? 384 : 560;
        predictions = null;
        message('Autorisez la caméra pour afficher l’aperçu.');
        dialog.showModal();
        startupTimer = setTimeout(() => {
            if (id===token) fallback('La caméra ne répond pas. Ouvrez l’appli photo du téléphone ou réessayez.');
        },15000);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video:{ facingMode:{ideal:'environment'}, width:{ideal:2560}, height:{ideal:1920} },
                audio:false,
            });
            if (id !== token) return stop(stream);
            video.srcObject = stream;
            const track = stream.getVideoTracks()[0];
            track.onended = () => { if (id === token) fallback(); };
            await video.play();
            if (id !== token) return;
            tuneCamera(track);
            if (!direct) {
                message(limits.faces ? 'Cadrez les quatre coins de la carte.' : 'Cadrez les quatre coins de la feuille.');
                engine = analyser(!!limits.faces);
                predictions = limits.faces ? null : livePredictions();
                predictions?.prepare();
                startFace();
            }
            schedule(id,0);
        } catch {
            if (id === token) fallback();
        }
    };
}
