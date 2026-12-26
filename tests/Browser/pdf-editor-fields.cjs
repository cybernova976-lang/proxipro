// With Playwright on NODE_PATH: node tests/Browser/pdf-editor-fields.cjs http://127.0.0.1:8000
// No account, uploads or user files. The test only allows same-origin GETs.
const {chromium}=require('playwright');
const {PDFDocument,rgb}=require('pdf-lib');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const origin=new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function fixture() {
    const pdf=await PDFDocument.create();
    const sheet=pdf.addPage([612,792]);
    sheet.drawRectangle({x:70,y:690,width:8,height:8,borderColor:rgb(0,0,0),borderWidth:.8});
    sheet.drawText('Congé pour enfant malade',{x:82,y:690,size:11});
    sheet.drawText('Du : ……/……/………… à …… h ……    Au : ……/……/………… à …… h ……',{x:60,y:590,size:11});
    sheet.drawText('Nombre de jours demandés : ………………',{x:60,y:576,size:11});
    return {name:'Test de correction.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}

async function check(browser,mobile) {
    const page=await browser.newPage({viewport:{width:mobile?375:1400,height:830},locale:'fr-FR',
        isMobile:mobile,hasTouch:mobile,serviceWorkers:'block'});
    const errors=[];
    await page.addInitScript(()=>localStorage.setItem('prokejem_usage_disabled','1'));
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',route=>{
        const req=route.request();
        const grant = require('./tool-export-fixture.cjs')(route, origin);
        if (grant) return grant;
        if (req.method()!=='GET') errors.push(req.method());
        if (req.method()==='GET' && new URL(req.url()).origin===origin) return route.continue();
        return route.abort();
    });
    const click=selector=>mobile?page.tap(selector):page.click(selector);
    const hit=async(x,y)=>{
        const w=await page.locator('#sheet').evaluate(s=>s.clientWidth);
        await page.locator('#sheet')[mobile?'tap':'click']({position:{x:w*x/612,y:w*y/612}});
    };
    page.setDefaultTimeout(45000);
    try {
        await page.goto(origin+'/outils/modifier-pdf',{timeout:60000});
        await click('#pf-account-refresh');
        await page.waitForSelector('#pf-login-dialog[open] .primary');
        await click('#pf-login-cancel');
        await page.setInputFiles('#document-file',await fixture());
        await page.waitForSelector('#page-image canvas');
        await hit(117,98);
        await page.waitForSelector('#inline-text');
        const left=await page.locator('#frame').evaluate(a=>parseFloat(a.style.left)*612/100);
        assert.ok(left>78 && left<83,'Le cadre doit commencer juste après la case, x='+left);
        await page.fill('#inline-text','Congé exceptionnel');
        await click('#apply');
        await hit(104,198);
        assert.equal(await page.getAttribute('#text','placeholder'),'JJ/MM/AAAA');
        await page.fill('#inline-text','31/02/2027');
        assert(await page.isDisabled('#apply'));
        await page.waitForSelector('#pf-save-status[data-state=saved]');
        await page.reload();
        await click('#pf-draft-list .primary');
        await page.waitForSelector('#patches button canvas');
        assert.match(await page.innerText('#history'),/Congé exceptionnel/);
        await page.locator('#history button').filter({hasText:'31/02/2027'}).click();
        assert.equal(await page.inputValue('#inline-text'),'31/02/2027');
        await page.fill('#inline-text','28/02/2027');
        await click('#apply');
        await click('#pf-pause');
        await click('#pf-draft-list .primary');
        await page.waitForSelector('#patches button:nth-child(2) canvas');
        const [download]=await Promise.all([page.waitForEvent('download'),click('#download')]);
        const copy=await PDFDocument.load(await fs.readFile(await download.path()));
        assert.equal(copy.getPageCount(),1);
        assert.deepEqual(errors,[]);
        console.log('OK',mobile?'mobile tactile':'ordinateur','case protégée, date invalide reprise, pause, export sans envoi');
    } finally {await page.close();}
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        await check(browser,false);
        await check(browser,true);
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
