// Run against the local, labelled frames produced by prepare-smartdoc.py.
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import * as ort from 'onnxruntime-web/wasm';
import { modelInput, pageSeed, width, height } from '../resources/js/scanner/page-mask.js';
import { guidance } from '../resources/js/scanner/guide.js';

const [folder,split,output] = process.argv.slice(2);
const samples = JSON.parse(readFileSync(join(folder,'frames.json'))).filter(row=>row.split===split);
if (!samples.length || !output) throw new Error('Provide a directory, split and output JSON path.');
ort.env.wasm.numThreads = 1;
const session=await ort.InferenceSession.create(readFileSync('resources/pdf-models/scanner/gate.onnx'),{executionProviders:['wasm']});
const results = [];
for (const row of samples) {
    const {file,corners} = row;
    const image = {width:row.width,height:row.height,data:new Uint8ClampedArray(readFileSync(join(folder,file)))};
    const input = new ort.Tensor('float32',modelInput(image),[1,3,height,width]);
    const out = await session.run({image:input});
    const seed=pageSeed(out.probability.data);
    const error = points=>points ? Math.min(...corners.map((_,j)=>Math.max(...points.map(([x,y],i)=>{
        const [u,v]=corners[(i+j)%4];
        return Math.hypot((u-x)*row.width,(v-y)*row.height)/Math.hypot(row.width,row.height);
    })))) : null;
    const {points,tip,partial,assisted} = guidance(image,seed);
    results.push({file,source:row.source,seed:error(seed),error:error(points),partial,tip,assisted});
}
await session.release();
writeFileSync(output,JSON.stringify(results));
const good = r=>r.error!==null && r.error<=.03 && !r.partial;
const count = f=>results.filter(f).length;
console.log({split,n:results.length,seed:count(r=>r.seed!==null),found:count(r=>r.error!==null),
    correct:count(good),eligible:count(r=>!r.tip && good(r)),unsafe:count(r=>!r.tip && !good(r))});
