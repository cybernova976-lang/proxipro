// Run only with an isolated local database and the factory account camille@example.test.
const assert=require('node:assert/strict');
const {randomBytes}=require('node:crypto');
const {chromium}=require('playwright');
const {PDFDocument}=require('pdf-lib');
const origin=new URL(process.argv[2]).origin;
assert.equal(new URL(origin).hostname,'127.0.0.1');
const url=origin+'/outils/modifier-pdf';
const api='/outils/modifier-pdf/brouillons';
const saved='#pf-save-status[data-state=saved]';
async function sample() {
    const pdf=await PDFDocument.create();
    for (let i=0;i<2;i++) pdf.addPage([600,800]);
    await pdf.attach(randomBytes(1100000),'fixture.bin');
    return {name:'Mon scan.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}
async function login(page) {
    await page.fill('#email','camille@example.test');
    await page.fill('#password','password');
    await page.click('#loginSubmitBtn');
    await page.waitForURL(url);
    await page.waitForSelector('#browse:enabled',{state:'attached'});
}
async function run(browser) {
    const errors=[],pages=[],posts=[];
    for (const phone of [false,true]) {
        const context=await browser.newContext({locale:'fr-FR',serviceWorkers:'block',
            viewport:phone?{width:390,height:844}:{width:1400,height:910},isMobile:phone,hasTouch:phone});
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin ? r.continue() : r.abort());
        const page=await context.newPage();
        pages.push(page);
        page.setDefaultTimeout(60000);
        page.on('pageerror',e=>errors.push(e.message));
        page.on('response',r=>{
            if (r.url().includes(api) && r.request().method()==='POST') posts.push(r.url());
            if (r.status()>=400 && r.url().includes(api)) console.log(r.status(),r.request().method(),r.url().split(api).pop());
        });
    }
    const [desktop,mobile]=pages;
    const active='#inline-text';
    const waitSave=page=>page.waitForFunction(()=>document.querySelector('#editor:not([hidden]) #pf-save-status[data-state=saved]')?.textContent.includes('Synchronisé'));
    try {
        await desktop.goto(url);
        const scan=await sample();
        await desktop.setInputFiles('#document-file',scan);
        await desktop.waitForSelector(saved);
        await desktop.goto(origin+'/outils');
        const remove=desktop.locator('.work-card.is-editor + .work-delete');
        await remove.click();
        assert.equal(await desktop.innerText('#work-filename'),scan.name);
        assert.match(await desktop.innerText('#work-scope'),/ce navigateur/);
        assert(await desktop.locator('#work-cancel').evaluate(el=>el===document.activeElement));
        await desktop.keyboard.press('Escape');
        await remove.click();
        await desktop.click('#work-confirm');
        await desktop.waitForSelector('#work-status:not(:empty)');
        assert.equal(desktop.url(),origin+'/outils');
        assert(await desktop.isHidden('#work-resume'));
        await desktop.goto(url);
        await desktop.waitForSelector('#browse:enabled',{state:'attached'});
        assert.equal(await desktop.locator('#pf-draft-list .primary').count(),0);
        await desktop.setInputFiles('#document-file',scan);
        await desktop.click('#add');
        await desktop.locator('#sheet').click({position:{x:80,y:140}});
        await desktop.fill(active,'Sur la première page');
        await desktop.click('#apply');
        await desktop.click('#next');
        await desktop.waitForSelector('#pf-sheet[data-index="1"] canvas');
        await desktop.click('#add');
        await desktop.locator('#sheet').click({position:{x:90,y:200}});
        await desktop.selectOption('#kind','image');
        const png=await desktop.evaluate(()=>{
            const c=document.createElement('canvas');
            c.getContext('2d').fillRect(0,0,90,90);
            return c.toDataURL().split(',')[1];
        });
        await desktop.setInputFiles('#picture-file',{name:'photo.png',mimeType:'image/png',buffer:Buffer.from(png,'base64')});
        await desktop.click('#apply');
        await desktop.click('#plus');
        await desktop.click('#add');
        await desktop.locator('#sheet').click({position:{x:120,y:310}});
        await desktop.fill(active,'Correction en cours');
        await desktop.waitForSelector(saved);
        await desktop.reload();
        await desktop.click('#pf-draft-list .primary');
        await desktop.waitForSelector('#pf-sheet[data-index="1"] #patches button canvas');
        assert.equal(await desktop.locator('#history button').count(),3);
        assert.match(await desktop.innerText('#fit'),/125/);
        assert.match(await desktop.innerText('#history'),/Correction en cours/);
        assert.equal(posts.length,0);
        await desktop.goto(origin+'/outils');
        const card='.work-card.is-editor';
        await desktop.waitForSelector(card+' img:not([hidden])');
        assert.match(await desktop.innerText(card),/Page 2 sur 2/);
        await desktop.click(card);
        await desktop.waitForSelector('#pf-sheet[data-index="1"] #patches button canvas');
        assert.equal(desktop.url(),url);
        assert.match(await desktop.innerText('#fit'),/125/);
        assert.match(await desktop.innerText('#history'),/Correction en cours/);
        assert.equal(posts.length,0);
        await desktop.click('#pf-sync');
        await desktop.click('#pf-login-dialog .primary');
        await login(desktop);
        await desktop.waitForSelector('#pf-storage-dialog[open]');
        assert.equal(posts.length,0);
        assert.match(await desktop.textContent('#pf-storage-title'),/Camille/);
        await desktop.click('#pf-storage-confirm');
        await waitSave(desktop);
        assert.equal(posts.filter(p=>p.endsWith('/pieces')).length,3);
        console.log('OK guest draft, login, explicit transfer and segmented PDF + image');
        await mobile.goto(url);
        await mobile.tap('#pf-account-refresh');
        await mobile.tap('#pf-login-dialog .primary');
        await login(mobile);
        await mobile.waitForSelector('#pf-online-list .primary');
        await mobile.goto(origin+'/outils');
        await mobile.waitForSelector(card+' img:not([hidden])');
        assert.match(await mobile.innerText(card),/Synchronisé/);
        await mobile.tap(card);
        await waitSave(mobile);
        assert.equal(mobile.url(),url);
        assert.equal(await mobile.locator('#patches button canvas').count(),2);
        await mobile.locator('#history button').filter({hasText:'Correction en cours'}).tap();
        assert.equal(await mobile.inputValue(active),'Correction en cours');
        await mobile.fill(active,'Modifié sur mobile');
        await mobile.tap('#pf-pause');
        await mobile.waitForSelector('#pf-online-list .primary');
        assert.equal(posts.filter(p=>p.endsWith('/pieces')).length,3);
        assert(await mobile.isHidden('#pf-drafts'));
        console.log('OK desktop to mobile, page 2, editable graphic, update without file reupload');
        await desktop.locator('#history button').filter({hasText:'Correction en cours'}).click();
        await desktop.fill(active,'Version PC');
        await desktop.waitForSelector('#pf-save-status[data-state=error]');
        assert.match(await desktop.innerText('#pf-save-status'),/récente/);
        await desktop.click('#pf-sync');
        await desktop.click('#pf-storage-confirm');
        await waitSave(desktop);
        await desktop.click('#pf-pause');
        await desktop.waitForFunction(()=>document.querySelectorAll('#pf-online-list .primary').length===2);
        assert(await desktop.isHidden('#pf-drafts'));
        const rows=desktop.locator('#pf-online-list .primary');
        await rows.last().click();
        await waitSave(desktop);
        assert.match(await desktop.innerText('#history'),/Modifié sur mobile/);
        const [download]=await Promise.all([desktop.waitForEvent('download'),desktop.click('#download')]);
        const pdf=await PDFDocument.load(await require('node:fs/promises').readFile(await download.path()));
        assert.equal(pdf.getPageCount(),2);
        await desktop.click('#pf-pause');
        for (const count of [2,1]) {
            await desktop.waitForFunction(n=>document.querySelectorAll('#pf-online-list .primary').length===n,count);
            await desktop.click('#pf-online-list button:last-child');
            await desktop.click('#pf-storage-confirm');
            await desktop.waitForFunction(n=>document.querySelectorAll('#pf-online-list .primary').length===n,count-1);
        }
        await mobile.reload();
        await mobile.waitForFunction(()=>document.querySelector('#pf-account-info').textContent.includes('Choisissez'));
        assert.equal(await mobile.locator('#pf-online-list .primary').count(),0);
        assert.deepEqual(errors,[]);
        console.log('OK conflict, independent copy, mobile to desktop, export and deletion');
    } catch (e) {
        for (const [i,page] of pages.entries()) {
            console.log(i,page.url(),await page.evaluate(()=>['notice','pf-save-status','pf-account-info'].map(id=>document.getElementById(id)?.textContent)));
            await page.screenshot({path:'tmp/pdfs/sync-error-'+i+'.png'});
        }
        console.log(errors);
        throw e;
    }
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {await run(browser);} finally {await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
