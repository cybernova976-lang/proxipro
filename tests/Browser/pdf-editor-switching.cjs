// Run with Playwright available on NODE_PATH. Only public or generated files.
// node tests/Browser/pdf-editor-switching.cjs http://127.0.0.1:8000
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const {PDFDocument, StandardFonts, degrees, rgb} = require('pdf-lib');

async function headings() {
    const pdf = await PDFDocument.create();
    const page = pdf.addPage([595,842]);
    const bold = await pdf.embedFont(StandardFonts.HelveticaBold);
    const oblique = await pdf.embedFont(StandardFonts.HelveticaBoldOblique);
    const body = await pdf.embedFont(StandardFonts.Helvetica);
    const serif = await pdf.embedFont(StandardFonts.TimesRoman);
    page.drawText('Les informations du dossier', {font:bold,size:16,x:50,y:712});
    page.drawText('Les informations du dossier', {font:oblique,size:16,x:50,y:660});
    page.drawText('Justificatif de domicile', {font:body,size:10,x:50,y:624});
    page.drawText('Certificat de radiation', {font:body,size:10,x:50,y:608});
    page.drawText('Certificat de radiation', {font:serif,size:10,x:50,y:592});
    page.drawRectangle({x:44,y:469,width:495,height:81,color:rgb(.36,.38,.42)});
    const line = {x:62,size:13,font:bold,color:rgb(1,1,1)};
    page.drawText('Accueil du public', {...line,y:518});
    page.drawText('Les horaires', {...line,y:490});
    page.drawText('Page 1', {...line,x:450,y:518});
    // A diagonal pen stroke is enough to exercise the signature guard.
    page.drawLine({start:{x:50,y:286},end:{x:95,y:254},thickness:2,color:rgb(.1,.2,.6)});
    return {name:'styles.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}

async function tilted() {
    const pdf = await PDFDocument.create();
    const page = pdf.addPage([595,842]);
    const bold = await pdf.embedFont(StandardFonts.HelveticaBold);
    const body = await pdf.embedFont(StandardFonts.Helvetica);
    const props = {rotate:degrees(-1.3),x:55,size:10};
    page.drawText('QUELQUES EXEMPLES  POUR LE GROUPE', {...props,y:721,font:bold});
    page.drawText('Chaque groupe propose une promenade dans le parc et une visite du jardin.', {...props,y:706,font:body});
    page.drawText('Les arbres du jardin apportent de la fraîcheur en été.', {...props,y:694,font:body});
    return {name:'inclinaison.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}

async function check(browser, url, touch) {
    const page = await browser.newPage({viewport:{width:touch ? 375 : 1400, height:850},
        hasTouch:touch, isMobile:touch, serviceWorkers:'block', locale:'fr-FR'});
    const errors = [];
    // Exercise both editors with usage reporting disabled. Any POST is a failure.
    await page.addInitScript(() => localStorage.setItem('prokejem_usage_disabled','1'));
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        const grant = require('./tool-export-fixture.cjs')(route, url.origin);
        if (grant) return grant;
        if (request.method() !== 'GET') errors.push(request.method());
        if (request.method() !== 'GET' || new URL(request.url()).origin !== url.origin) return route.abort();
        return route.continue();
    });
    const text = page.locator('#text');
    const inline = page.locator('#inline-text');
    const click = id => page.locator('#'+id).click();
    const ready = () => page.waitForFunction(() => document.getElementById('recognition').textContent.includes('Vérifiez'),
        null, {timeout:150000});
    const tap = async (x,y) => {
        const sheet = page.locator('#sheet');
        await page.locator('#scroll').evaluate(el => el.scrollIntoView({block:'center'}));
        await sheet.evaluate((el, y) => {
            const container = document.getElementById('scroll');
            container.scrollTop = y/842 * el.offsetHeight - container.clientHeight/2;
        }, y);
        const box = await sheet.boundingBox();
        const point = [box.x+x/595*box.width, box.y+y/842*box.height];
        if (touch) await page.touchscreen.tap(...point);
        else await page.mouse.click(...point);
    };
    const digest = () => page.locator('#draft').evaluate(canvas => canvas.toDataURL());
    const drafts = () => page.locator('#patches button.unfinished').count();
    try {
        await page.goto(url.href, {waitUntil:'domcontentloaded',timeout:90000});
        await click('sample');
        await page.locator('#page-image canvas').waitFor();
        await tap(180,168);
        await tap(132,212);
        await tap(177,168);
        await ready();
        assert.match(await text.inputValue(), /Compte rendu/);
        assert.equal(await inline.inputValue(),await text.inputValue());
        assert.ok(await inline.evaluate(e => document.activeElement === e && e.selectionEnd === e.value.length && !e.selectionStart));
        assert.equal(await page.locator('#patches button').count(),0);
        const replacement = 'Nouveau titre de présentation';
        await page.keyboard.insertText(replacement);
        assert.equal(await text.inputValue(),replacement);
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.insertText('é');
        assert.equal(await text.inputValue(),replacement.slice(0,-1)+'én');
        await page.keyboard.press('Backspace');
        assert.equal(await text.inputValue(),replacement);
        const auto = await digest();
        await page.locator('#texture').press('Home');
        assert.ok(auto !== await digest());
        await click('texture-auto');
        assert.ok(auto === await digest());
        assert.ok(await page.evaluate(() => {
            const a = document.querySelector('#original canvas'), b = document.querySelector('#proof');
            return a.width === b.width && a.height === b.height;
        }));
        await tap(175,212);
        await ready();
        assert.equal(await page.locator('#patches button').count(),1);
        assert.match(await text.inputValue(), /arbres/);
        await text.fill('W'.repeat(160));
        assert.ok(await page.isDisabled('#apply'));
        await tap(128,80);
        await ready();
        assert.equal(await drafts(),1);
        await click('download');
        await page.waitForFunction(() => document.getElementById('feedback').textContent.includes('brouillon'));
        assert.equal(await text.inputValue(),'W'.repeat(160));
        const line = 'Texte de contrôle pour la deuxième ligne.';
        await text.fill(line);
        assert.equal(await inline.inputValue(),line);
        await tap(177,168);
        assert.equal(await text.inputValue(),replacement);
        assert.equal(await drafts(),0);
        await click('undo');
        assert.equal(await drafts(),1);
        await click('redo');
        assert.equal(await drafts(),0);
        await tap(177,168);
        assert.equal(await text.inputValue(),replacement);
        await text.fill('Visite du jardin en été');
        await tap(167,212);
        assert.equal(await text.inputValue(),line);
        const [file] = await Promise.all([page.waitForEvent('download',{timeout:60000}), click('download')]);
        assert.equal(await file.failure(),null);
        await click('close');
        await page.locator('#document-file').setInputFiles(await headings());
        await page.locator('#page-image canvas').waitFor();
        // Even when the user types before OCR starts, only the original
        // lettering is measured. Neither text nor caret may be replaced.
        let resume;
        const hold = new Promise(resolve => { resume = resolve; });
        await page.route('**/ocr.worker.js', async route => { await hold; await route.fallback(); }, {times:1});
        await tap(96,214);
        const early = 'Justification de domicile';
        await page.keyboard.insertText(early);
        await page.keyboard.press('ArrowLeft');
        resume();
        await page.waitForFunction(() => document.getElementById('style-info').textContent.includes('estimées'));
        assert.equal(await inline.inputValue(),early);
        assert.equal(await inline.evaluate(e => e.selectionStart),early.length-1);
        const firstFamily = await page.inputValue('#family');
        assert.ok(['sans','tahoma','calibri'].includes(firstFamily),firstFamily);
        const firstSize = Number(await page.inputValue('#size'));
        await tap(90,230);
        await ready();
        assert.equal(await page.inputValue('#family'),firstFamily);
        assert.ok(Math.abs(Number(await page.inputValue('#size'))-firstSize) < .45);
        await inline.fill('Certification de radiation');
        await inline.press('Enter');
        await tap(96,246);
        await ready();
        const family = await page.inputValue('#family');
        assert.ok(['serif','georgia'].includes(family),family);
        await page.keyboard.press('Escape');
        await tap(107,125);
        await ready();
        assert.equal(await page.getAttribute('#bold','aria-pressed'),'true');
        assert.equal(await page.getAttribute('#italic','aria-pressed'),'false');
        await page.keyboard.press('End');
        await page.keyboard.insertText(' et du service');
        const kept = () => page.locator('#draft').evaluate(c => {
            const data = c.getContext('2d').getImageData(0,0,Math.floor(c.width/2),c.height).data;
            return !data.some((v,i) => i%4 === 3 && v);
        });
        assert.ok(await kept());
        await click('italic');
        assert.ok(!await kept());
        await click('cancel');
        await tap(121,175);
        await ready();
        assert.equal(await page.getAttribute('#bold','aria-pressed'),'true');
        assert.equal(await page.getAttribute('#italic','aria-pressed'),'true');
        await page.keyboard.insertText('Titre en italique');
        await page.keyboard.press('Enter');
        assert.ok(await inline.isHidden());
        await tap(86,175);
        assert.equal(await inline.inputValue(),'Titre en italique');
        assert.equal(await page.getAttribute('#italic','aria-pressed'),'true');
        await page.keyboard.press('Escape');
        await tap(113,320);
        await ready();
        assert.match(await inline.inputValue(),/Accueil/);
        assert.equal(await page.inputValue('#ink'),'#ffffff');
        await page.keyboard.insertText('Les inscriptions sont ouvertes');
        assert.ok(await page.isEnabled('#apply'));
        await tap(109,348);
        await ready();
        assert.match(await inline.inputValue(),/horaires/i);
        await page.keyboard.press('Escape');
        await page.locator('[data-mode=graphic]').click();
        await tap(113,348);
        assert.ok(await inline.isHidden());
        await click('image-text');
        assert.equal(await page.getAttribute('[data-mode=region]','aria-pressed'),'true');
        assert.match(await page.textContent('#instruction'),/dans l’image/);
        const bounds = await page.locator('#sheet').boundingBox();
        const drag = (x,y) => page.mouse.move(bounds.x+x/595*bounds.width,bounds.y+y/842*bounds.height);
        await drag(60,338);
        await page.mouse.down();
        await drag(149,356);
        await page.mouse.up();
        await ready();
        assert.match(await inline.inputValue(),/horaires/i);
        assert.equal(await page.inputValue('#ink'),'#ffffff');
        const fontSize = () => inline.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        const before = await fontSize();
        await click('plus');
        await page.waitForFunction(size => parseFloat(getComputedStyle(document.getElementById('inline-text')).fontSize) > size, before);
        await click('italic');
        assert.equal(await page.getAttribute('#italic','aria-pressed'),'true');
        await inline.fill('Ouverture');
        await inline.press('Enter');
        assert.ok(await inline.isHidden());
        const [second] = await Promise.all([page.waitForEvent('download',{timeout:60000}), click('download')]);
        assert.equal(await second.failure(),null);
        await click('fit');
        await tap(72,572);
        assert.equal(await page.inputValue('#kind'),'signature');
        await page.locator('#erase').check();
        assert.ok(await page.isVisible('#review-area'));
        assert.ok(await page.isDisabled('#apply'));
        await click('download');
        await page.waitForFunction(()=>document.getElementById('feedback').textContent.includes('Vérifiez la zone'));
        assert.ok(await page.isChecked('#erase'));
        await page.locator('#review-check').check();
        assert.ok(await page.isEnabled('#apply'));
        await click('cancel');
        assert.equal(await drafts(),0);
        page.once('dialog',dialog=>dialog.accept());
        await click('close');
        await page.locator('#document-file').setInputFiles(await tilted());
        await page.locator('#page-image canvas').waitFor();
        await tap(116,119);
        await ready();
        assert.match(await inline.inputValue(),/EXEMPLES/);
        const slope = await page.locator('#frame').evaluate(e=>new DOMMatrix(getComputedStyle(e).transform).b);
        assert.ok(Math.abs(slope-.0227)<.003,'Incorrect slope '+slope);
        assert.equal(await page.getAttribute('#bold','aria-pressed'),'true');
        await tap(100,145);
        await ready();
        assert.match(await inline.inputValue(),/arbres/i);
        await inline.fill('Le parc est accessible à pied.');
        assert.ok(await page.isEnabled('#apply'));
        await inline.press('Enter');
        const [third] = await Promise.all([page.waitForEvent('download',{timeout:60000}), click('download')]);
        assert.equal(await third.failure(),null);
        await click('close');
        await page.goto(new URL('/outils/modifier-photo',url).href, {waitUntil:'domcontentloaded'});
        const jpeg = await page.evaluate(()=>{
            const canvas = document.createElement('canvas');
            canvas.width = 1190;
            canvas.height = 1684;
            const ctx = canvas.getContext('2d');
            const paper = ctx.createLinearGradient(0,0,1190,0);
            paper.addColorStop(0,'#e1ddd7');
            paper.addColorStop(1,'#c8c0bb');
            ctx.fillStyle=paper;
            ctx.fillRect(0,0,1190,1684);
            ctx.fillStyle='#252529';
            ctx.fillRect(90,180,1010,95);
            ctx.font='bold 46px Arial';
            ctx.fillStyle='#ffffff';
            ctx.fillText('PHOTO DU JARDIN',135,245);
            ctx.fillStyle='#111111';
            ctx.font='32px "Courier New"';
            ctx.fillText('Code PARC 2026',135,390);
            return canvas.toDataURL('image/jpeg',.91).split(',')[1];
        });
        await page.locator('#document-file').setInputFiles({
            name:'photo.jpeg',mimeType:'image/jpeg',buffer:Buffer.from(jpeg,'base64'),
        });
        await page.locator('#page-image canvas').waitFor();
        await tap(115,114);
        await ready();
        assert.equal(await inline.inputValue(),'PHOTO DU JARDIN');
        await inline.fill('LE JARDIN');
        assert.ok(await page.isEnabled('#apply'));
        await inline.press('Enter');
        await tap(125,190);
        await ready();
        assert.match(await inline.inputValue(),/Code\s+PARC\s+2026/);
        assert.equal(await page.inputValue('#family'),'mono');
        await click('cancel');
        assert.equal(await page.inputValue('#photo-format'), 'jpg');
        for (const [format, signature] of [['jpg','ffd8ff'],['png','89504e47']]) {
            await page.selectOption('#photo-format',format);
            const [image] = await Promise.all([page.waitForEvent('download'),click('download')]);
            assert.equal(image.suggestedFilename(),'photo-modifie.' + format);
            const bytes = require('node:fs').readFileSync(await image.path());
            assert.ok(bytes.toString('hex', 0, signature.length / 2) === signature);
        }
        await page.selectOption('#photo-format','pdf');
        const [photo] = await Promise.all([page.waitForEvent('download',{timeout:60000}),click('download')]);
        assert.equal(photo.suggestedFilename(),'photo-modifie.pdf');
        const copy = await PDFDocument.load(require('node:fs').readFileSync(await photo.path()));
        assert.equal(copy.getPageCount(),1);
        assert.deepEqual(copy.getPage(0).getSize(),{width:595,height:842});
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth-window.innerWidth),0);
        assert.deepEqual(errors,[]);
        console.log('OK',touch ? '375 px tactile' : '1400 px',file.suggestedFilename(),second.suggestedFilename(),third.suggestedFilename(),photo.suggestedFilename());
    } finally {
        await page.close();
    }
}

(async () => {
    const url = new URL('/outils/modifier-pdf',process.argv[2] || 'http://127.0.0.1:8000');
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        await check(browser,url,false);
        await check(browser,url,true);
    } finally { await browser.close(); }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
