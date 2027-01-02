// Synthetic originals only. Block third party requests and any upload.
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const foldedLetter=require('../fixtures/folded-letter.cjs');
const origin=new URL(process.argv[2]||'http://127.0.0.1:8126').origin;

async function check(browser) {
    const context=await browser.newContext({viewport:{width:375,height:815},hasTouch:true,isMobile:true,
        serviceWorkers:'block',locale:'fr-FR'});
    let languageFailure=true, blockedWorker=false;
    const uploads=[];
    await context.route('**/*',async route=>{
        const req=route.request(), url=new URL(req.url());
        if (req.method()!=='GET') uploads.push(url.pathname);
        if (url.origin!==origin || req.method()!=='GET') return route.abort();
        if (languageFailure && url.pathname.endsWith('/fra.traineddata.gz')) return route.abort();
        if (/\/worker-[^/]+\.js$/.test(url.pathname)) {
            blockedWorker=true;
            return route.abort();
        }
        if (url.pathname.endsWith('/scanner/gate.onnx')) await new Promise(resolve=>setTimeout(resolve,3300));
        return route.continue();
    });
    const page=await context.newPage();
    await page.addInitScript(()=>localStorage.setItem('prokejem_usage_disabled','1'));
    page.setDefaultTimeout(45000);
    await page.goto(origin+'/outils/scanner-document',{waitUntil:'domcontentloaded'});
    const fixture=await page.evaluate(()=>{
        const canvas=document.createElement('canvas');
        canvas.width=960; canvas.height=1280;
        const g=canvas.getContext('2d');
        g.fillStyle='#414359';g.fillRect(0,0,960,1280);
        g.fillStyle='#b93155';g.fillRect(54,58,865,1165);
        g.fillStyle='#efeee9';g.fillRect(105,115,730,1050);
        g.fillStyle='#0c1121';g.font='bold 43px Arial';
        for(const [text,y] of [['FACTURE',236],['Société de démonstration',355],['Prestation de service',467],['Total TTC 120 euros',1065]]) {
            g.fillText(text,160,y);
        }
        return canvas.toDataURL().split(',')[1];
    });
    const idle=async()=>{
        await page.locator('#scanner:not([aria-busy])').waitFor();
        assert.equal(await page.isVisible('#notice'),false,await page.textContent('#notice'));
    };
    const file={name:'example.png',mimeType:'image/png',buffer:Buffer.from(fixture,'base64')};
    await page.setInputFiles('#document-file',file);
    await page.locator('#scan-studio').waitFor();
    await idle();
    assert.ok(blockedWorker,'main thread fallback exercised');
    assert.match(await page.textContent('#scan-info'),/Bords détectés/);
    await page.click('[data-view=crop]');await idle();
    const points=async()=>(await page.getAttribute('#scan-outline polygon','points')).split(' ').flatMap(p=>p.split(',').map(Number));
    const original=await points();
    for (const test of [0,1]) {
        if (test) {await page.click('#scan-auto');await idle();}
        const corners=await points();
        assert.equal(corners.length,8);
        [.109,.09,.87,.09,.87,.91,.109,.91].forEach((v,i)=>assert.ok(Math.abs(corners[i]-v)<.026, 'corner '+i));
    }
    await page.click('[data-view=result]');await idle();
    await page.click('#scan-read');await idle();
    assert.match(await page.textContent('#scan-kind'),/Impossible|indisponible/);
    assert.ok(await page.isEnabled('#scan-read'));
    languageFailure=false;
    await page.click('#scan-read');
    await page.locator('#scan-kind').filter({hasText:/lecture/i}).waitFor();
    await idle();
    assert.match(await page.textContent('#scan-kind'),/Type probable · Facture/);
    // The primary camera path should work even if live video is unavailable.
    page.on('dialog',d=>d.accept());
    await page.click('#scan-reset');
    await page.evaluate(()=>{
        window.cameraCalls=0;
        if (navigator.mediaDevices) navigator.mediaDevices.getUserMedia=async()=>{
            window.cameraCalls++;
            throw new Error('No camera stream');
        };
    });
    const [chooser]=await Promise.all([page.waitForEvent('filechooser'),page.click('.scan-open [data-capture]')]);
    assert.equal(await chooser.element().getAttribute('capture'),'environment');
    await chooser.setFiles(file);
    await page.locator('#scan-studio').waitFor();
    await idle();
    assert.equal(await page.evaluate(()=>window.cameraCalls),0);
    assert.ok(await page.isHidden('#scan-guide'));
    assert.match(await page.textContent('#scan-info'),/Bords détectés/);
    await page.click('[data-view=crop]');await idle();
    assert.deepEqual(await points(),original);
    // Exercise JPEG compression and both actual preview sizes. The top
    // handles must land below the loose scrap and above the printed text.
    await page.click('#scan-reset');
    const jpeg=await page.evaluate(foldedLetter,{jpeg:true});
    await page.setInputFiles('#document-file',{name:'folded.jpg',mimeType:'image/jpeg',buffer:Buffer.from(jpeg,'base64')});
    await page.locator('#scan-studio').waitFor();
    await idle();
    await page.click('[data-view=crop]');await idle();
    for (const retry of [false,true]) {
        if (retry) {await page.click('#scan-auto');await idle();}
        assert.match(await page.textContent('#scan-info'),/Bords détectés/);
        const corners=await points();
        [.187,.144,.842,.173,.891,.936,.008,.890].forEach((v,i)=>assert.ok(Math.abs(corners[i]-v)<.02,'folded page '+i));
    }
    assert.deepEqual(uploads,[]);
    console.log('OK · Cadrage identique avec la galerie et la caméra native, module indisponible, IA retardée, nouvel essai du cadrage et de la lecture.');
    await context.close();
}

(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try { await check(browser); } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
