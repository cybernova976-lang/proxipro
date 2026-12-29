import { guidance, samePage, trackPage } from './guide.js';
import { encodeImage } from '../image-export.js';

export { guidance };

// Only one analysis in flight. Drop intervening video frames on slower
// phones rather than showing coordinates for a scene that is already gone.
function analyser() {
    let worker;
    try { worker = new Worker(new URL('./worker.js',import.meta.url),{type:'module'}); }
    catch { /* Restricted browsers can still scan synchronously. */ }
    function stop() {
        worker?.terminate();
        worker = null;
    }
    function read(image) {
        if (!worker) return guidance(image);
        return new Promise(resolve => {
            worker.onmessage = event => resolve(event.data);
            worker.onerror = event => {
                event.preventDefault();
                stop();
                resolve(Promise.resolve().then(() => guidance(image)));
            };
            worker.postMessage({ live:true,image });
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
    const sample = document.createElement('canvas'), tracker = trackPage();
    const context = sample.getContext('2d',{willReadFrequently:true});
    const message = text => { if (text !== status.textContent) status.textContent = text; };
    const stop = stream => stream?.getTracks().forEach(track => track.stop());
    let token = 0, timer, engine, taking, lastPrint, files, hints, limits, started, armed;
    function resetTracking() {
        tracker.reset();
        armed = false;
        dialog.classList.remove('ready','partial');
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
        const scale = Math.min(1,560/Math.max(w,h));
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
        clearTimeout(timer);
        try {
            // A manual press always uses a fresh frame, even for an
            // incomplete page. Auto has already analysed this exact still.
            if (!expected) {
                photo = freeze();
                shot = guidance(thumbnail(photo,photo.width,photo.height));
            }
            if (expected && (shot.tip || !auto.checked || samePage(shot.print,lastPrint) ||
                expected.some(([x,y],i) => Math.hypot(x-shot.points[i][0],y-shot.points[i][1])>.05))) {
                photo.width = 0;
                message(shot.tip || 'Cadrage modifié. Stabilisez le téléphone.');
                return;
            }
            message('Enregistrement de la photo…');
            const blob = await encodeImage(photo,'jpg',.97);
            photo.width = 0;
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
            message('Page ajoutée. Présentez la suivante.');
        } catch {
            if (id === token) fallback();
        } finally {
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
            overlay.style.width = w*size+'px';
            overlay.style.height = h*size+'px';
            shutter.disabled = false;
            // While the frame is stable, analyse a thumbnail of the still
            // we can actually save. Reading the video again after waiting
            // for the worker used to lose valid shots on slower devices.
            const pageCount = files.length;
            let result, photo;
            try {
                if (auto.checked && armed) photo = freeze();
                result = await engine.read(photo ? thumbnail(photo,photo.width,photo.height) : thumbnail(video,w,h));
            }
            catch { if (id === token) fallback(); return; }
            // A manual press may have completed while the worker was busy.
            if (id !== token || taking || !video.srcObject || files.length!==pageCount) return;
            if (samePage(lastPrint,result.print)) result.tip = 'Page déjà prise. Présentez la suivante ou touchez Terminer.';
            const now = performance.now();
            const {points,ready,capture,holding,progress=0} = tracker.update(result,now);
            if (points) outline.setAttribute('points',points.join(' '));
            else outline.removeAttribute('points');
            corners.style.display = points ? 'none' : '';
            dialog.classList.toggle('ready',ready);
            dialog.classList.toggle('partial',!holding && !!result.partial);
            if (auto.checked && progress) shutter.style.setProperty('--scan-progress',progress*100+'%');
            else shutter.style.removeProperty('--scan-progress');
            if (!holding) {
                const stable = auto.checked ? 'Feuille détectée. Gardez cette position.' : 'Cadrage stable. Prenez la photo.';
                const slow = auto.checked && !lastPrint && now-started>6000 && !ready;
                const advice = result.tip || (ready ? stable : 'Gardez le téléphone immobile.');
                message(slow ? advice+' Vous pouvez aussi toucher le bouton blanc.' : advice);
            }
            armed = ready && auto.checked;
            if (armed && capture && photo) return take(points,photo,result);
            if (photo) photo.width = 0;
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
        series.checked = false;
        series.disabled = limits.slots<2;
        engine = analyser();
        message('Autorisez la caméra pour afficher le cadrage.');
        dialog.showModal();
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video:{ facingMode:{ideal:'environment'}, width:{ideal:2560}, height:{ideal:1920} },
                audio:false,
            });
            if (id !== token) return stop(stream);
            video.srcObject = stream;
            stream.getVideoTracks()[0].onended = () => { if (id === token) fallback(); };
            await video.play();
            tick(id);
        } catch {
            if (id === token) fallback();
        }
    };
}
