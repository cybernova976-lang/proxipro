// With Playwright on NODE_PATH: node tests/Browser/pdf-editor-workspace.cjs http://127.0.0.1:8000
// No account, uploads or user files. The test only allows same-origin GETs.
const {chromium}=require('playwright');
const {PDFDocument}=require('pdf-lib');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const origin=new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function fixture() {
    const pdf=await PDFDocument.create();
    for (const [i,size] of [[350,530],[395,560],[510,350]].entries()) {
        const page=pdf.addPage(size);
        page.drawText('Page '+(i+1),{x:32,y:size[1]-45,size:16});
    }
    return {name:'Compte rendu de la visite de chantier du lundi matin.pdf',
        mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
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
    const active=async i=>{
        await page.waitForSelector('#pf-sheet[data-index="'+i+'"] #sheet #page-image canvas');
        await page.waitForSelector('#pf-page:not([inert])');
        assert.equal(await page.inputValue('#pf-page'),String(i));
        assert.equal(await page.textContent('#pf-numbers [aria-current=page]'),'Page '+(i+1));
    };
    const fits=async()=>{
        const overflow=await page.evaluate(()=>[document.documentElement,...document.querySelectorAll(
            '.pf-top,.pf-actions,.pf-bar,.pf-nav,.pf-canvas,#pf-side'
        )].filter(el=>el.clientWidth && el.scrollWidth>el.clientWidth+1).map(el=>el.id || el.className || el.nodeName));
        assert.deepEqual(overflow,[],'Débordement sur '+page.viewportSize().width+' px : '+overflow.join(', '));
    };
    try {
        await page.goto(origin+'/outils/modifier-pdf',{timeout:60000});
        await page.setInputFiles('#document-file',await fixture());
        await active(0);
        await fits();
        assert.equal(await page.isHidden('#pf-numbers'),mobile);
        if (mobile) await click('#pf-toggle-pages');
        await page.waitForSelector('#pf-numbers button:nth-child(3) canvas');
        await click('#pf-numbers button:nth-child(2)');
        await active(1);
        await click('#pf-toggle-side');
        assert(await page.isHidden('#pf-side'));
        await click('#add');
        const options={position:{x:65,y:103}};
        if (mobile) await page.tap('#sheet',options);
        else await page.click('#sheet',options);
        await page.waitForSelector('#settings:not([hidden])');
        await page.fill('#inline-text','Validé');
        await click('#apply');
        await page.waitForSelector('#pf-numbers .answered');
        assert.match(await page.getAttribute('#pf-numbers .answered','title'),/Page 2 · Avec modification/);
        await click('#pf-review');
        assert(await page.isHidden('#pf-side'));
        assert(await page.isDisabled('#line'));
        assert(await page.isVisible('#patches button canvas'));
        await click('#pf-overview');
        await click('#pf-thumbnails button:last-child');
        await active(2);
        await click('#previous');
        await active(1);
        await click('#plus');
        assert.match(await page.innerText('#fit'),/125/);
        await click('#fit');
        await click('#pf-review');
        assert(await page.isVisible('#pf-side'));
        await click('#undo');
        assert.equal(await page.locator('#patches button').count(),0);
        await click('#redo');
        assert.equal(await page.locator('#patches button').count(),1);
        await page.selectOption('#pf-page','0');
        await active(0);
        await page.locator('#scroll').evaluate(el=>el.scrollTop=el.scrollHeight);
        await active(2);
        await click('#history button');
        await active(1);
        assert.equal(await page.inputValue('#text'),'Validé');
        await click('#cancel');
        const [download]=await Promise.all([page.waitForEvent('download'),click('#download')]);
        const copy=await PDFDocument.load(await fs.readFile(await download.path()));
        assert.deepEqual(copy.getPages().map(p=>p.getSize()),[
            {width:350,height:530},{width:395,height:560},{width:510,height:350},
        ]);
        for (const width of mobile?[320,360,375,390,430,471,550]:[768,820,980,1100,1440]) {
            await page.setViewportSize({width,height:830});
            await fits();
        }
        const [chooser]=await Promise.all([page.waitForEvent('filechooser'),click('#pf-replace')]);
        await chooser.setFiles({name:'illisible.pdf',mimeType:'application/pdf',buffer:Buffer.from('x')});
        await page.waitForSelector('#feedback.error');
        assert.equal(await page.locator('#history button').count(),1);
        await page.setInputFiles('#document-file',await fixture());
        await page.waitForSelector('#feedback[hidden]',{state:'attached'});
        await active(0);
        assert.equal(await page.locator('#history button').count(),0);
        await click('#close');
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        assert(await page.isHidden('#pf-pages-bar'));
        assert.equal(await page.locator('#pf-stack .pf-page').count(),1);
        await fits();
        assert.deepEqual(errors,[]);
        console.log('OK',mobile?'mobile tactile':'ordinateur','navigation, correction, aperçu, export, remplacement et dimensions');
    } finally {await page.close();}
}

(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        await check(browser,false);
        await check(browser,true);
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
