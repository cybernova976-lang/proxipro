// Run from the repository with Chrome, Playwright and a private manifest outside the checkout.
// node tests/Browser/scanner-reference.cjs http://127.0.0.1:8000 /private/cases.json /private/run
const fs = require('node:fs/promises');
const path = require('node:path');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const origin = new URL(process.argv[2]).origin;
const manifest = path.resolve(process.argv[3]), output = path.resolve(process.argv[4]);
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin),'Local test server required');
const checkout=path.resolve(__dirname,'../..');
function privatePath(name) {
    const relative=path.relative(checkout,name);
    assert.ok(path.isAbsolute(relative) || relative.startsWith('..'+path.sep),'Keep private references outside the project');
}
privatePath(output);
privatePath(manifest);

async function run(browser) {
    const cases=JSON.parse(await fs.readFile(manifest,'utf8'));
    assert.ok(Array.isArray(cases) && cases.length);
    const groups=new Map();
    for (const {id,group=id,split='development',kind,file} of cases) {
        assert.ok(Number.isInteger(id) && id>0 && kind && file);
        assert.ok(['development','validation'].includes(split));
        assert.ok(!groups.has(group) || groups.get(group)===split,'Keep all views of a document in one set');
        groups.set(group,split);
    }
    // Never overwrite an earlier run or place results under a public path.
    privatePath(await fs.realpath(path.dirname(output)));
    await fs.mkdir(output,{mode:0o700});
    const context=await browser.newContext({viewport:{width:375,height:815}, isMobile:true,hasTouch:true,serviceWorkers:'block'});
    const blocked=[], reports=[];
    await context.route('**/*',route=>{
        const req=route.request();
        if(new URL(req.url()).origin!==origin||req.method()!=='GET'){
            blocked.push(req.method());
            return route.abort();
        }
        return route.continue();
    });
    await context.addInitScript(()=>{
        localStorage.setItem('prokejem_usage_disabled','1');
        // Observe only geometry and elapsed times, never the OCR transcript.
        const Worker=window.Worker;
        window.Worker=class extends Worker {
            postMessage(data,...args) {
                if (data.detail) {
                    const preview=structuredClone({live:true,image:data.image,seed:data.seed});
                    const start=performance.now();
                    this.addEventListener('message',({data:response})=>{
                        const f=response.frame;
                        window.analysis={ms:Math.round(performance.now()-start),turns:response.turns,partial:response.partial,tight:!!f?.tight,
                            corners:f?.corners,bounds:f?.bounds,clearance:f?.clearance,curved:!!f?.curves,mesh:!!f?.mesh,
                            printed:!!f?.printed,lines:!!response.lines,rules:response.rules?.length,assisted:!!f?.assisted};
                        window.guideInput=preview;
                        window.analyserURL=this.url;
                    },{once:true});
                }
                return super.postMessage(data,...args);
            }
            constructor(url,...args){super(url,...args);this.url=String(url);}
        };
    });
    const page=await context.newPage();
    page.setDefaultTimeout(100000);
    page.on('dialog',d=>d.accept());
    const idle=async()=>{
        await page.locator('#scanner:not([aria-busy])').waitFor();
        assert.equal(await page.isVisible('#notice'),false,'Scanner error');
    };
    await page.goto(origin+'/outils/scanner-document');
    for(const entry of cases) {
        const {id,file,kind,split='development'}=entry;
        assert.ok(!reports.some(row=>row.id===id));
        await page.evaluate(()=>{window.analysis=window.analyserURL=window.guideInput=null;});
        const start=Date.now();
        await page.setInputFiles('#document-file',path.resolve(path.dirname(manifest),file));
        await page.locator('#scan-studio').waitFor();
        await idle();
        await page.check('#scan-hd');
        await page.click('.scan-open-page');await idle();
        assert.equal(await page.getAttribute('[data-mode=color]','aria-pressed'),'true');
        // The reference profiles and their HD exports use the Document filter.
        await page.click('[data-mode=document]');await idle();
        const preview=Date.now()-start;
        const framing=await page.textContent('#scan-info');
        const profile=await page.locator('#scan-profile').count() ? await page.textContent('#scan-profile') : '';
        const analysis=await page.evaluate(()=>window.analysis);
        assert.ok(analysis,'Analysis worker did not answer');
        const t=Date.now();
        await page.click('#scan-read');await idle();
        const ocr=Date.now()-t;
        const label=await page.textContent('#scan-kind');
        const at=Date.now();
        const [download]=await Promise.all([page.waitForEvent('download'),page.click('#scan-jpg')]);
        await idle();
        const hd=Date.now()-at;
        await download.saveAs(path.join(output,id+'.jpg'));
        await download.delete();
        const guide=await page.evaluate(async()=>{
            if(!window.analyserURL) return null;
            const worker=new Worker(window.analyserURL,{type:'module'});
            const {tip,points,warning}=await new Promise((resolve,reject)=>{
                const timer=setTimeout(()=>reject(new Error('Guidance timed out')),15000);
                worker.onmessage=({data})=>{clearTimeout(timer);resolve(data);};
                worker.onerror=reject;
                worker.postMessage(window.guideInput);
            });
            worker.terminate();
            window.guideInput=null;
            return {tip:tip||null,points,warning};
        });
        const match=label==='Type probable · '+kind;
        const expected=(entry.partial===undefined || entry.partial===analysis.partial)
            && (!entry.profile || profile.startsWith(entry.profile))
            && (entry.warning===undefined || guide?.warning?.includes(entry.warning));
        const row={id,split,preview,ocr,hd,framing,label,match,profile,analysis,guide,expected};
        reports.push(row);
        console.log(id, match,expected,profile,preview,ocr,hd,guide?.tip||'eligible');
        await page.click('#scan-reset');await idle();
    }
    assert.deepEqual(blocked,[]);
    await fs.writeFile(path.join(output,'result.json'),JSON.stringify(reports,null,2));
    await context.close();
    if (reports.some(r=>!r.match || !r.expected)) process.exitCode=1;
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {await run(browser);} finally {await browser.close();}
})().catch(error=>{console.error(error.message.slice(0,200));process.exitCode=1;});
