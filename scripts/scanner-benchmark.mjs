// Run against the local, labelled frames produced by prepare-smartdoc.py.
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import * as ort from 'onnxruntime-web/wasm';
import { modelInput, pageSeed, width, height } from '../resources/js/scanner/page-mask.js';
import { guidance } from '../resources/js/scanner/guide.js';
import { analyse } from '../resources/js/scanner/analyse.js';

const [folder,split,output,...options] = process.argv.slice(2);
const still = options.includes('--still');
const cache = options.find(s=>s.startsWith('--seeds='))?.slice(8);
const seeds = cache && JSON.parse(readFileSync(cache));
const samples = JSON.parse(readFileSync(join(folder,'frames.json'))).filter(row=>row.split===split);
if (!samples.length || !output) throw new Error('Provide a directory, split and output JSON path.');
ort.env.wasm.numThreads = 1;
const session=seeds ? null : await ort.InferenceSession.create(readFileSync('resources/pdf-models/scanner/gate.onnx'),{executionProviders:['wasm']});
async function prediction(image,file) {
    if (seeds) {
        if (!Object.hasOwn(seeds,file)) throw new Error('Missing prediction for '+file);
        return seeds[file];
    }
    const input = new ort.Tensor('float32',modelInput(image),[1,3,height,width]);
    const out = await session.run({image:input});
    return pageSeed(out.probability.data);
}
const results = [];
for (const row of samples) {
    const {file,corners} = row;
    const image = {width:row.width,height:row.height,data:new Uint8ClampedArray(readFileSync(join(folder,file)))};
    const seed=await prediction(image,file);
    const error = points=>points ? Math.min(...corners.map((_,j)=>Math.max(...points.map(([x,y],i)=>{
        const [u,v]=corners[(i+j)%4];
        return Math.hypot((u-x)*row.width,(v-y)*row.height)/Math.hypot(row.width,row.height);
    })))) : null;
    if (still) {
        // Compare the actual saved crop, with no live hint or manual retry.
        const {frame,partial}=analyse(image,image,null,seed);
        results.push({file,source:row.source,seed:error(seed),error:error(frame?.corners),partial,
            checkEdges:frame?.checkEdges,assisted:frame?.assisted});
        continue;
    }
    const {points,tip,partial,assisted} = guidance(image,seed);
    results.push({file,source:row.source,seed:error(seed),error:error(points),partial,tip,assisted});
}
await session?.release();
writeFileSync(output,JSON.stringify(results));
const good = r=>r.error!==null && r.error<=.03 && !r.partial;
const count = f=>results.filter(f).length;
if (still) console.log({split,n:results.length,correct:count(good),review:count(r=>r.partial||r.error===null),
    incorrect:count(r=>!r.partial && r.error!==null && !good(r))});
else console.log({split,n:results.length,seed:count(r=>r.seed!==null),found:count(r=>r.error!==null),
    correct:count(good),eligible:count(r=>!r.tip && good(r)),unsafe:count(r=>!r.tip && !good(r))});
