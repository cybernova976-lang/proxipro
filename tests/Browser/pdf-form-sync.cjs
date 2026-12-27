// Run only with an isolated local database and the factory account camille@example.test.
const assert=require('node:assert/strict');
const {randomBytes}=require('node:crypto');
const {chromium}=require('playwright');
const {PDFDocument}=require('pdf-lib');
const origin=new URL(process.argv[2]).origin;
assert.equal(new URL(origin).hostname,'127.0.0.1');
const url=origin+'/outils/remplir-formulaire-pdf';
const api='/outils/formulaires/brouillons';
const saved='#pf-save-status[data-state=saved]';
async function sample() {
    const pdf=await PDFDocument.create();
    const form=pdf.getForm();
    for (const name of ['Prénom','Ville','Code postal']) {
        const page=pdf.addPage([600,800]);
        page.drawText(name,{x:65,y:700,size:16});
        form.createTextField(name).addToPage(page,{x:65,y:640,width:270,height:30});
    }
    await pdf.attach(randomBytes(1100000),'fixture.bin');
    return {name:'Mon formulaire.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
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
    const active='#pf-sheet .pf-native input';
    const waitSave=page=>page.waitForFunction(()=>document.querySelector('#pf-save-status')?.textContent.includes('Synchronisé'));
    try {
        await desktop.goto(url);
        await desktop.setInputFiles('#document-file',await sample());
        await desktop.fill(active,'Élodie');
        await desktop.click('#pf-inline-bold');
        await desktop.click('#pf-next');
        await desktop.fill('#pf-sheet[data-index="1"] input','Lyon');
        const png=await desktop.evaluate(()=>{
            const c=document.createElement('canvas');
            c.getContext('2d').fillRect(0,0,90,90);
            return c.toDataURL().split(',')[1];
        });
        await desktop.click('[data-place=photo]');
        await desktop.setInputFiles('#pf-picture',{name:'photo.png',mimeType:'image/png',buffer:Buffer.from(png,'base64')});
        await desktop.waitForFunction(()=>document.querySelector('#pf-hint').textContent.includes('placer la photo'));
        await desktop.locator('#pf-sheet').click({position:{x:320,y:340}});
        await desktop.waitForSelector(saved);
        assert.equal(posts.length,0);
        await desktop.goto(origin+'/outils');
        const card='.work-card:not(.is-editor)';
        await desktop.waitForSelector(card+' img:not([hidden])');
        assert.match(await desktop.innerText(card),/Page 2 sur 3/);
        await desktop.click('#work-toggle');
        await desktop.reload();
        await desktop.waitForSelector('#work-toggle[aria-expanded=false]');
        assert.equal(await desktop.locator('.work-card').count(),0);
        await desktop.click('#work-toggle');
        await desktop.click(card);
        await desktop.waitForSelector('#pf-sheet[data-index="1"] input');
        assert.equal(desktop.url(),url);
        assert.equal(await desktop.inputValue(active),'Lyon');
        await desktop.waitForSelector('#pf-sheet .pf-answer[data-type=photo] canvas');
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
        await desktop.screenshot({path:'tmp/pdfs/sync-desktop.png'});
        await mobile.goto(url);
        await mobile.tap('#pf-account-refresh');
        await mobile.tap('#pf-login-dialog .primary');
        await login(mobile);
        await mobile.waitForSelector('#pf-online-list .primary');
        await mobile.screenshot({path:'tmp/pdfs/sync-mobile.png'});
        await mobile.goto(origin+'/outils');
        await mobile.waitForSelector(card+' img:not([hidden])');
        assert.match(await mobile.innerText(card),/Synchronisé/);
        await mobile.tap(card);
        await waitSave(mobile);
        assert.equal(mobile.url(),url);
        assert.equal(await mobile.inputValue(active),'Lyon');
        await mobile.waitForSelector('#pf-sheet .pf-answer[data-type=photo] canvas');
        await mobile.fill(active,'Mamoudzou');
        await mobile.tap('#pf-next');
        await mobile.fill('#pf-sheet[data-index="2"] input','97600');
        await mobile.tap('#pf-pause');
        await mobile.waitForSelector('#pf-online-list .primary');
        assert.equal(posts.filter(p=>p.endsWith('/pieces')).length,3);
        assert(await mobile.isHidden('#pf-drafts'));
        console.log('OK desktop to mobile, page 2, editable photo, update without file reupload');
        await desktop.fill(active,'Version PC');
        await desktop.waitForSelector('#pf-save-status[data-state=error]');
        assert.match(await desktop.innerText('#pf-save-status'),/récente/);
        await desktop.click('#pf-sync');
        await desktop.click('#pf-storage-confirm');
        await waitSave(desktop);
        await desktop.click('#pf-pause');
        await desktop.waitForFunction(()=>document.querySelectorAll('#pf-online-list .primary').length===2);
        assert(await desktop.isHidden('#pf-drafts'));
        await desktop.locator('#pf-online-list>div').filter({hasText:'Page 3'}).locator('.primary').click();
        await waitSave(desktop);
        assert.equal(await desktop.inputValue(active),'97600');
        const [download]=await Promise.all([desktop.waitForEvent('download'),desktop.click('#download')]);
        const pdf=await PDFDocument.load(await require('node:fs/promises').readFile(await download.path()));
        for (const [field,value] of [['Prénom','Élodie'],['Ville','Mamoudzou'],['Code postal','97600']]) {
            assert.equal(pdf.getForm().getTextField(field).getText(),value);
        }
        await desktop.click('#pf-pause');
        await desktop.waitForFunction(()=>document.querySelectorAll('#pf-online-list .primary').length===2);
        await mobile.goto(origin+'/outils');
        const remove=mobile.locator('#work-list li').filter({hasText:'Page 3'}).locator('.work-delete');
        await remove.tap();
        assert.match(await mobile.innerText('#work-scope'),/tous vos appareils/);
        await mobile.tap('#work-cancel');
        assert.equal(await mobile.locator('.work-card').count(),2);
        await remove.tap();
        await mobile.tap('#work-confirm');
        await mobile.waitForSelector('#work-status:not(:empty)');
        assert.equal(mobile.url(),origin+'/outils');
        assert.equal(await mobile.locator('.work-card').count(),1);
        assert.match(await mobile.innerText('.work-card'),/Page 2/);
        await desktop.reload();
        await desktop.waitForSelector('#pf-online-list .primary');
        assert.equal(await desktop.locator('#pf-online-list .primary').count(),1);
        await desktop.click('#pf-online-list button:last-child');
        await desktop.click('#pf-storage-confirm');
        await desktop.waitForFunction(()=>!document.querySelector('#pf-online-list .primary'));
        await mobile.goto(url);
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
