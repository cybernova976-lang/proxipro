// Keep one session across camera and imports. Fetch only after camera
// permission or import. When the scanner is idle release the WASM heap.
export function segmenter() {
    let worker, pending, timeout, idle, loading, loaded, ready = false, retry = 0, inference;
    function stop() {
        clearTimeout(timeout);
        clearTimeout(idle);
        worker?.terminate();
        worker = loading = null;
        ready = false;
        loaded?.(false);
        pending?.(null);
        loaded = pending = inference = null;
    }
    function disable() {
        retry = performance.now()+30000;
        stop();
    }
    function prepare() {
        if (loading) return loading;
        if (!globalThis.Worker || !globalThis.WebAssembly || performance.now()<retry) return Promise.resolve(false);
        try {
            worker = new Worker(new URL('./segment.worker.js',import.meta.url),{type:'module'});
            worker.onerror = event => { event.preventDefault(); disable(); };
            worker.onmessageerror = disable;
            worker.onmessage = ({ data }) => {
                if (data.failed) return disable();
                clearTimeout(timeout);
                if (data.ready) {
                    ready = true;
                    loaded(true);
                    loaded = null;
                } else {
                    pending?.(data.points);
                    pending = inference = null;
                }
                idle = setTimeout(stop,20000);
            };
            timeout = setTimeout(disable,20000);
            loading = new Promise(resolve=>{ loaded=resolve; });
            return loading;
        } catch { disable(); return Promise.resolve(false); }
    }
    function read(image) {
        if (!ready || pending) return Promise.resolve(null);
        clearTimeout(idle);
        inference = new Promise(resolve => {
            pending = resolve;
            timeout = setTimeout(disable,4000);
            // Keep the original preview for the geometric fallback.
            try { worker.postMessage(image); } catch { disable(); }
        });
        return inference;
    }
    return {read,prepare,stop,get ready() { return ready; },get unavailable() { return !worker; },
        get active() { return inference; }};
}

const model = segmenter();
export const preparePrediction = model.prepare;

export async function pagePrediction(image,retry=false) {
    let timer;
    try {
        const end = new Promise(resolve=>{ timer=setTimeout(()=>resolve(null),retry ? 12000 : 6000); });
        if (!await Promise.race([model.prepare(),end])) return null;
        // A live request may still be running when the shutter closes.
        // Ignore its coordinates and inspect only the actual saved photo.
        if (model.active) await Promise.race([model.active,end]);
        return await Promise.race([model.read(image),end]);
    } finally { clearTimeout(timer); }
}

// The model can take several guide frames. Timestamp its INPUT, and drop
// results belonging to another page, video size or camera session.
export function livePredictions(detector = model) {
    let generation = 0, last = -Infinity, busy = false, prediction, sampled = false;
    function reset() {
        generation++;
        last = -Infinity;
        sampled = false;
        prediction = null;
    }
    function observe(image,now) {
        if (!detector.ready) detector.prepare();
        if (detector.ready && !busy && now-last>=350) {
            const id = generation;
            last = now;
            busy = true;
            detector.read(image).then(points => {
                if (id===generation) {
                    sampled = true;
                    prediction = points && {points,time:now};
                }
                busy = false;
            });
        }
        if (prediction && now-prediction.time<900) return prediction.points;
        return null;
    }
    return {observe,reset,prepare:detector.prepare,get waiting() { return !sampled && !detector.unavailable; }};
}
