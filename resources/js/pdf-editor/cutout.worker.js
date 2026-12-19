// The only fetches are the same-origin runtime and weights. No user file
// leaves the browser. A worker is created only on request and then released.
self.onmessage = async ({data}) => {
    try {
        const base = new URL(__PDF_ASSETS__+'/',self.location.origin).href;
        const ort = await import(/* @vite-ignore */ base+'ort.wasm.min.js');
        ort.env.wasm.numThreads = 1;
        ort.env.wasm.wasmPaths = {mjs:base+'ort-wasm-simd-threaded.js',wasm:base+'ort-wasm-simd-threaded.wasm'};
        const session = await ort.InferenceSession.create(base+'cutout/u2netp.onnx',{executionProviders:['wasm']});
        const plane = 320*320;
        const tensor = new Float32Array(3*plane);
        const mean = [.485,.456,.406], std = [.229,.224,.225];
        let peak = 1;
        for (let i=0;i<data.length;i+=4) peak = Math.max(peak,data[i],data[i+1],data[i+2]);
        for (let i=0;i<plane;i++) for (let k=0;k<3;k++) {
            tensor[k*plane+i] = (data[4*i+k]/peak-mean[k])/std[k];
        }
        const output = await session.run({[session.inputNames[0]]:new ort.Tensor('float32',tensor,[1,3,320,320])});
        const scores = output[session.outputNames[0]].data;
        let low = 1, high = 0;
        for (const v of scores) { low = Math.min(low,v); high = Math.max(high,v); }
        if (!(high-low > .05)) return self.postMessage({empty:true});
        const mask = Uint8ClampedArray.from(scores,v => 255*(v-low)/(high-low));
        self.postMessage({mask},[mask.buffer]);
    } catch { self.postMessage({error:true}); }
};
