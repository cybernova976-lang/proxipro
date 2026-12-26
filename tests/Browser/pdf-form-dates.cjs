// Run with Playwright on NODE_PATH. Only generated files, same-origin reads only.
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const {chromium}=require('playwright');
const {PDFDocument,PDFName}=require('pdf-lib');
const origin=new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function fixture(page) {
    const pdf=await PDFDocument.create();
    const sheet=pdf.addPage([612,792]);
    const line=(s,y)=>sheet.drawText(s,{x:60,y,size:11});
    line('Nom / Prénom : ………………………………………',720);
    line('Service : Terrain / Administratif',690);
    line('Contrat : CDI / CDD / Autre : ………………',660);
    line('Date de la demande : ……/……/…………',620);
    line('Du : ……/……/………… à …… h ……    Au : ……/……/………… à …… h ……',590);
    line('Référence : 01/06/2026 au 31/05/2027',560);
    line('Signature du salarié : ………………………………………',500);
    // Page two is a flattened image. No labels or text objects are available.
    const scan=await page.evaluate(()=>{
        const canvas=document.createElement('canvas');
        canvas.width=1530;
        canvas.height=1980;
        const ctx=canvas.getContext('2d');
        ctx.fillStyle='#fff';
        ctx.fillRect(0,0,canvas.width,canvas.height);
        ctx.scale(2.5,2.5);
        ctx.rotate(1.1*Math.PI/180);
        ctx.fillStyle='#151515';
        ctx.font='11px Arial';
        ctx.fillText('Du : ……/……/………… à …… h ……',60,90);
        ctx.fillText('Le : ……/……/…………',60,145);
        ctx.fillText('Référence : 24/04/2027',60,184);
        for (const x of [70,140,210,280]) ctx.strokeRect(x,230,7.6,7.6);
        ctx.fillRect(282,232,4,4);
        ctx.fillRect(60,265,448,1);
        return canvas.toDataURL().split(',')[1];
    });
    const bitmap=await pdf.embedPng(Buffer.from(scan,'base64'));
    pdf.addPage([612,792]).drawImage(bitmap,{width:612,height:792});
    return {name:'dates.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}

async function run(page) {
    const errors=[];
    page.on('pageerror',err=>errors.push(err.message));
    await page.context().route('**/*',route=>{
        const req=route.request();
        const grant = require('./tool-export-fixture.cjs')(route, origin);
        if (grant) return grant;
        return req.method()==='GET' && new URL(req.url()).origin===origin ? route.continue() : route.abort();
    });
    const res=await page.goto(origin+'/outils/remplir-formulaire-pdf');
    assert.equal(res.status(),200);
    await page.setInputFiles('#document-file',await fixture(page));
    const guide='#pf-sheet .pf-guide';
    const dates=guide+'[data-pattern=date]', times=guide+'[data-pattern=time]';
    const read=()=>page.locator('#pf-sheet .pf-segments').allTextContents();
    await page.waitForSelector(guide);
    assert.equal(await page.locator(dates).count(),3,'digital dates');
    assert.equal(await page.locator(times).count(),2,'digital times');
    assert.equal(await page.locator(guide+'.pf-option').count(),4,'only printed options');
    assert.equal(await page.locator(guide+'[data-type=sign]').count(),1,'printed signature');
    for (const word of ['Terrain','CDD','CDI']) await page.click(guide+'[title="'+word+'"]');
    assert.deepEqual((await page.locator('#pf-sheet .pf-answer.pf-option').evaluateAll(nodes=>nodes.map(n=>n.title))).sort(),['CDI','Terrain']);
    await page.click(guide+'[title="Date de la demande"]');
    assert.equal(await page.getAttribute('#pf-picker','type'),'date');
    await page.fill('#pf-value','31/02/2027');
    assert.match(await page.innerText('#pf-fit'),/Vérifiez la date/);
    await page.fill('#pf-picker','2027-01-06');
    assert.equal(await page.inputValue('#pf-value'),'06/01/2027');
    await page.click('#pf-done');
    await page.click(guide+'[title="Date de début"]');
    await page.fill('#pf-value','08012027');
    assert.equal(await page.inputValue('#pf-picker'),'2027-01-08');
    await page.click('#pf-done');
    await page.click(guide+'[title="Heure de début"]');
    assert.equal(await page.getAttribute('#pf-picker','type'),'time');
    assert(await page.isHidden('#pf-date'));
    await page.fill('#pf-picker','08:30');
    await page.click('#pf-done');
    const expected=['06012027','08012027','0830'];
    assert.deepEqual(await read(),expected);
    const centers=await page.locator('#pf-sheet .pf-segments').first().locator('i')
        .evaluateAll(nodes=>nodes.map(n=>parseFloat(n.style.left)));
    assert(centers[2]-centers[1]>centers[1]-centers[0],'leave room for the first slash');
    assert(centers[4]-centers[3]>centers[3]-centers[2],'leave room for the second slash');
    await page.waitForSelector('#pf-save-status[data-state=saved]');
    await page.reload();
    await page.click('#pf-drafts .primary');
    await page.waitForSelector('#pf-sheet .pf-segments');
    assert.deepEqual(await read(),expected);
    assert.equal(await page.locator('#pf-sheet .pf-answer.pf-option').count(),2);
    console.log('OK digital dates, time, printed choices, calendar, invalid date warning, restored draft');

    await page.setViewportSize({width:375,height:812});
    await page.selectOption('#pf-page','1');
    await page.waitForSelector('#pf-sheet[data-index="1"] .pf-guide');
    assert.equal(await page.locator(dates).count(),2,'scanned dates');
    assert.equal(await page.locator(times).count(),1,'scanned time');
    assert.equal(await page.locator(guide+'[data-type=tick]').count(),3,'only unfilled checkboxes on a tilted scan');
    await page.locator(dates).first().tap();
    await page.fill('#pf-value','5/4/2027');
    assert.equal(await page.inputValue('#pf-picker'),'2027-04-05');
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'mobile width');
    await page.click('#pf-done');
    await page.tap(times);
    await page.fill('#pf-value','9 h 30');
    await page.click('#pf-done');
    assert.deepEqual(await read(),['05042027','0930']);
    const [download]=await Promise.all([page.waitForEvent('download'),page.click('#download')]);
    const filled=await PDFDocument.load(await fs.readFile(await download.path()));
    assert.equal(filled.getPageCount(),2);
    assert.equal(filled.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,5);
    assert.equal(filled.getPage(1).node.Resources().lookup(PDFName.of('XObject')).keys().length,3);
    console.log('OK flattened PDF, mobile entry, download and PDF answers on both pages');

    // Simulate an older draft in this disposable context. The first date used
    // to be a small text answer on just the year, with an index-based ID.
    await page.waitForSelector('#pf-save-status[data-state=saved]');
    await page.reload();
    await page.waitForSelector('#pf-drafts .primary');
    await page.evaluate(()=>new Promise((resolve,reject)=>{
        const request=indexedDB.open('prokejem-formulaires');
        request.onerror=()=>reject(request.error);
        request.onsuccess=()=>{
            const db=request.result, tx=db.transaction('answers','readwrite');
            tx.oncomplete=()=>{db.close();resolve();};
            tx.onabort=()=>reject(tx.error);
            const cursor=tx.objectStore('answers').openCursor();
            cursor.onsuccess=()=>{
                const state=cursor.result.value;
                const date=state.marks.find(m=>m.value==='06012027');
                date.x+=date.w/2;
                date.w/=2;
                date.guide='guide-0-0';
                date.value='2027';
                for (const key of ['pattern','pitch','centers','max','cells']) delete date[key];
                cursor.result.update(state);
            };
        };
    }));
    await page.click('#pf-drafts .primary');
    await page.waitForSelector('#pf-sheet .pf-answer');
    await page.selectOption('#pf-page','0');
    const old='#pf-sheet .pf-answer[title="Date de la demande"] .pf-input';
    await page.waitForSelector(old);
    assert.equal(await page.inputValue(old),'2027');
    assert.equal(await page.locator(guide+'[title="Nom / Prénom"]').count(),1);
    await page.click(old);
    assert.match(await page.innerText('#pf-hint'),/anciennes réponses/);
    await page.click('#pf-remove');
    await page.waitForSelector(dates+'[title="Date de la demande"]');
    assert.deepEqual(await read(),['08012027','0830']);
    assert.deepEqual(errors,[]);
    console.log('OK legacy answers preserved without hiding unrelated guides');
}

(async()=>{
    const browser=await chromium.launch({channel:process.env.CHROME_CHANNEL || 'chrome',headless:true});
    try {
        const page=await browser.newPage({locale:'fr-FR',serviceWorkers:'block',hasTouch:true});
        page.setDefaultTimeout(15000);
        await run(page);
    } finally { await browser.close(); }
})().catch(err=>{console.error(err);process.exitCode=1;});
