import { height, width, modelInput, pageSeed } from './page-mask.js';

// Keep model loading and inference off both the UI and the video guide.
// Only the fixed, same-origin program and weights are fetched.
async function start() {
    const base = new URL(__PDF_ASSETS__+'/', self.location.origin).href;
    const ort = await import(/* @vite-ignore */ base+'ort.wasm.min.js');
    ort.env.wasm.numThreads = 1;
    ort.env.wasm.wasmPaths = {mjs:base+'ort-wasm-simd-threaded.js',wasm:base+'ort-wasm-simd-threaded.wasm'};
    const session = await ort.InferenceSession.create(base+'scanner/gate.onnx',{ executionProviders:['wasm'] });
    return {ort,session};
}
const loading = start().then(model=>{
    self.postMessage({ready:true});
    return model;
}).catch(()=>self.postMessage({failed:true}));
self.onmessage = async ({data}) => {
    try {
        const {ort,session} = await loading;
        const input = new ort.Tensor('float32',modelInput(data),[1,3,height,width]);
        const output = await session.run({image:input});
        self.postMessage({ points:pageSeed(output.probability.data) });
    } catch { self.postMessage({failed:true}); }
};
