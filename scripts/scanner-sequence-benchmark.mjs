// Replay the labelled exposures in order, at the same virtual clock for each revision.
import { readFileSync, writeFileSync } from 'node:fs';
import { inflateSync } from 'node:zlib';
import { join } from 'node:path';
import { guidance,trackPage } from '../resources/js/scanner/guide.js';
import { burst,focusScore } from '../resources/js/scanner/burst.js';
import { livePredictions } from '../resources/js/scanner/segmenter.js';
import { modelInput,pageSeed,width as inputWidth,height as inputHeight } from '../resources/js/scanner/page-mask.js';

const [folder,split,output]=process.argv.slice(2);
// For slower machines optionally select a single document across all sites.
const name=process.argv.find(arg=>arg.startsWith('--document='))?.split('=')[1];
const rows=JSON.parse(readFileSync(join(folder,'frames.json')))
    .filter(row=>row.split===split && (!name || row.clip.endsWith('/'+name)))
    .sort((a,b)=>a.clip.localeCompare(b.clip)||a.step-b.step);
if (!rows.length || !output) throw new Error('Provide the sequence folder, split and output JSON path.');
const results=[],shots=[];
const legacy=process.argv.includes('--legacy');
const longEdge=Number(process.argv.find(arg=>arg.startsWith('--sensor='))?.split('=')[1]||0);
let session,detector,pending;
if (process.argv.includes('--model')) {
    const ort=await import('onnxruntime-web/wasm');
    ort.env.wasm.numThreads=1;
    session=await ort.InferenceSession.create(readFileSync('resources/pdf-models/scanner/gate.onnx'),{executionProviders:['wasm']});
    detector={ready:true,read(image) {
        const input=new ort.Tensor('float32',modelInput(image),[1,3,inputHeight,inputWidth]);
        pending=session.run({image:input}).then(out=>pageSeed(out.probability.data));
        return pending;
    }};
}
let cpu=0;
let tracker,buffer,armed,clip,shot,predictions;
for (const row of rows) {
    if (row.clip!==clip) {
        tracker=trackPage();
        predictions=detector && livePredictions(detector);
        buffer=burst();
        clip=row.clip;
        armed=shot=false;
    }
    const {width,height,corners,time}=row;
    const image={width,height,data:new Uint8ClampedArray(inflateSync(readFileSync(join(folder,row.file))))};
    const error=points=>!points ? 1 : Math.min(...corners.map((_,j)=>Math.max(...points.map(([x,y],i)=>{
        const [u,v]=corners[(i+j)%4];
        return Math.hypot((u-x)*width,(v-y)*height)/Math.hypot(width,height);
    }))));
    // Optional warm-model replay. The actual live scheduler controls the
    // cadence and a prediction becomes available at the following exposure.
    const seed=predictions ? tracker.guide(predictions.observe(image,time),time) : null;
    const usage=process.cpuUsage(),start=performance.now();
    // Simulate only the size available for saving. Never upscale the
    // labelled images themselves for measuring edges.
    const scale=longEdge/Math.max(width,height);
    const result=guidance(image,seed,false,scale ? {width:width*scale,height:height*scale} : null);
    const state=tracker.update(result,time);
    const elapsed=performance.now()-start;
    const cost=process.cpuUsage(usage);
    cpu+=cost.user+cost.system;
    const active=(legacy ? state.progress>0 : state.progress>=1/3) && !state.holding;
    if (!active) buffer.clear();
    if (armed && active && !shot) {
        const winner=buffer.offer({width,height},{...result,error:error(result.points)},focusScore(image),time,state.capture);
        if (winner && state.points.every(([x,y],i)=>Math.hypot(x-winner.shot.points[i][0],y-winner.shot.points[i][1])<=.05)) {
            shots.push({clip,time,error:winner.shot.error});
            shot=true;
        }
    }
    armed=active;
    results.push({clip,time,error:error(result.points),shown:error(state.points),eligible:!result.tip,
        partial:result.partial,held:state.holding,elapsed});
    if (pending) {await pending;pending=null;}
}
if (session) await session.release();
writeFileSync(output,JSON.stringify({results,shots}));
const good=r=>r.error<=.03 && !r.partial;
const times=results.map(r=>r.elapsed).sort((a,b)=>a-b);
console.log({frames:results.length,clips:new Set(rows.map(r=>r.clip)).size,correct:results.filter(good).length,
    visible:results.filter(r=>r.shown<=.03 && !r.partial).length,
    eligible:results.filter(r=>r.eligible && good(r)).length,unsafe:results.filter(r=>r.eligible && !good(r)).length,
    captures:shots.length,bad:shots.filter(r=>r.error>.03).length,
    medianMs:times[times.length>>1],p90Ms:times[Math.floor(times.length*.9)],
    cpuMs:cpu/1000/rows.length,peakKiB:process.resourceUsage().maxRSS});
