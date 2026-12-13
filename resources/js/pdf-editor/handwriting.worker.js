import {decodeLine} from './handwriting.js';

async function loadModel() {
    const assets = new URL(__PDF_ASSETS__ + '/', self.location.origin).href;
    const ort = await import(/* @vite-ignore */ assets + 'ort.wasm.min.js');
    ort.env.wasm.numThreads = 1;
    ort.env.wasm.wasmPaths = {
        mjs: assets + 'ort-wasm-simd-threaded.js',
        wasm: assets + 'ort-wasm-simd-threaded.wasm',
    };
    const [session, codec] = await Promise.all([
        ort.InferenceSession.create(assets + 'handwriting/htr-small-fp32.onnx', {executionProviders:['wasm']}),
        fetch(assets + 'handwriting/codec.json').then(response => response.json()),
    ]);
    const alphabet = [];
    for (const [character, index] of Object.entries(codec.caracteres)) alphabet[index] = character;
    return {ort, session, alphabet};
}

const model = loadModel();
self.onmessage = async ({data}) => {
    try {
        const {ort, session, alphabet} = await model;
        const tensor = new ort.Tensor('float32', data.input, data.shape);
        const output = await session.run({[session.inputNames[0]]:tensor});
        self.postMessage({text:decodeLine(output[session.outputNames[0]], alphabet)});
    } catch {
        self.postMessage({error:true});
    }
};
