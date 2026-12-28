import { detect } from './geometry.js';
import { hasGlare } from './lighting.js';
import { encodeImage } from '../image-export.js';

export function guidance(image) {
    const { data } = image;
    const points = detect(image);
    let lit = 0;
    for (let i=1; i<data.length; i+=16) if (data[i]>108) lit++;
    if (lit < data.length/16*.08) return { points, tip:'Ajoutez de la lumière sans utiliser le flash.' };
    if (!points && lit > data.length/16*.9) return { tip:'Reculez pour faire apparaître les bords sur un fond contrasté.' };
    if (!points) return { tip:'Cadrez les quatre coins sur un fond contrasté.' };
    if (points.flat().some(p => p<.025 || p>.975)) return { points, tip:'Reculez pour laisser une marge autour des quatre coins.' };
    if (hasGlare(image,points)) return { points, tip:'Reflet détecté. Décalez la lumière ou le document.' };
    const [a,b,c,d] = points;
    const distance = (p,q) => Math.hypot((p[0]-q[0])*image.width,(p[1]-q[1])*image.height);
    const ratio = (x,y) => Math.max(x/y,y/x);
    if (ratio(distance(a,b),distance(c,d))>1.22 || ratio(distance(a,d),distance(b,c))>1.22) {
        return { points, tip:'Placez le téléphone à plat, parallèle à la feuille.' };
    }
    const area = Math.abs((a[0]-c[0])*(b[1]-d[1])-(a[1]-c[1])*(b[0]-d[0]))/2;
    if (area<.36) return { points, tip:'Rapprochez-vous en gardant les quatre coins visibles.' };
    return { points };
}

export function cameraGuide(dialog, native, accept) {
    const video = dialog.querySelector('video'), overlay = dialog.querySelector('svg');
    const outline = overlay.querySelector('polygon'), corners = overlay.querySelector('path');
    const status = dialog.querySelector('#scan-advice'), shutter = dialog.querySelector('#scan-snap');
    const auto = dialog.querySelector('#scan-handsfree');
    const sample = document.createElement('canvas');
    const context = sample.getContext('2d',{willReadFrequently:true});
    let token = 0, timer, anchor, steady, taking = false;
    const message = text => { if (text !== status.textContent) status.textContent = text; };
    const stop = stream => stream?.getTracks().forEach(track => track.stop());
    function release() {
        token++;
        clearTimeout(timer);
        stop(video.srcObject);
        video.srcObject = null;
        anchor = null;
        auto.checked = taking = false;
        sample.width = 0;
        shutter.disabled = true;
        outline.removeAttribute('points');
        corners.style.display = '';
        dialog.classList.remove('ready');
    }
    function close() {
        release();
        dialog.close();
    }
    function fallback() {
        release();
        message('Caméra indisponible. Utilisez la caméra du téléphone ou fermez pour importer une photo.');
    }
    dialog.querySelector('#scan-close').onclick = close;
    dialog.querySelector('#scan-native').onclick = () => { close(); native(); };
    dialog.oncancel = event => { event.preventDefault(); close(); };
    document.addEventListener('visibilitychange', () => { if (document.hidden && dialog.open) close(); });
    window.addEventListener('pagehide', () => { if (dialog.open) close(); });
    auto.onchange = () => { anchor = null; };

    async function take() {
        if (shutter.disabled || taking || video.readyState < 2) return;
        const id = token;
        taking = true;
        clearTimeout(timer);
        try {
            const photo = document.createElement('canvas');
            const scale = Math.min(1, Math.sqrt(8_000_000/(video.videoWidth*video.videoHeight)));
            photo.width = Math.round(video.videoWidth*scale);
            photo.height = Math.round(video.videoHeight*scale);
            photo.getContext('2d').drawImage(video,0,0,photo.width,photo.height);
            const blob = await encodeImage(photo,'jpg',.97);
            photo.width = 0;
            if (id !== token) return;
            close();
            accept(new File([blob],'photo.jpg',{type:blob.type}));
        } catch {
            if (id === token) fallback();
        }
    }
    shutter.onclick = take;

    // Use the entire uncropped video and match the overlay to its letterbox.
    // Analyse only a thumbnail, keeping the full frame for the actual photo.
    function tick(id) {
        if (id !== token || taking) return;
        if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
            const w = video.videoWidth, h = video.videoHeight;
            const size = Math.min(video.clientWidth/w,video.clientHeight/h);
            overlay.style.width = w*size+'px';
            overlay.style.height = h*size+'px';
            const scale = 280/Math.max(w,h);
            sample.width = Math.round(w*scale);
            sample.height = Math.round(h*scale);
            context.drawImage(video,0,0,sample.width,sample.height);
            const { points, tip } = guidance(context.getImageData(0,0,sample.width,sample.height));
            outline.setAttribute('points',points ? points.join(' ') : '');
            corners.style.display = points ? 'none' : '';
            shutter.disabled = false;
            if (tip) anchor = null;
            else if (!anchor || points.some(([x,y],i) => Math.hypot(anchor[i][0]-x,anchor[i][1]-y)>.016)) {
                steady = performance.now();
                anchor = points;
            }
            const held = anchor ? performance.now()-steady : 0;
            dialog.classList.toggle('ready',held>=500);
            message(tip || (held < 500 ? 'Gardez le téléphone immobile.' :
                auto.checked ? 'Ne bougez plus, prise en cours…' : 'Cadrage stable. Prenez la photo.'));
            if (auto.checked && held>=1250) return take();
        }
        timer = setTimeout(() => tick(id),220);
    }
    return async () => {
        if (!navigator.mediaDevices?.getUserMedia || !dialog.showModal) return native();
        const id = ++token;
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
