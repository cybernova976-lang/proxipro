// With Playwright on NODE_PATH: node tests/Browser/file-tools.cjs http://127.0.0.1:8000
// Uses only generated files. No requests that send data or leave the site are allowed.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {chromium} = require('playwright');
const {PDFDocument,PDFName,PDFRawStream} = require('pdf-lib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function fixture(page, width, height, name, transparent = true) {
    const base64 = await page.evaluate(([width, height, transparent]) => {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        const image = ctx.createImageData(width, height);
        let seed = 59;
        for (let i = 0; i < image.data.length; i += 4) {
            seed = (seed * 16807) % 2147483647;
            image.data.fill(185 + seed % 70, i, i + 3);
            image.data[i + 3] = i || !transparent ? 255 : 0;
        }
        ctx.putImageData(image, 0, 0);
        ctx.font = 'bold 64px Arial';
        ctx.fillText('Document test', 35, 155);
        return canvas.toDataURL().split(',')[1];
    }, [width, height, transparent]);
    return {name, mimeType:'image/png', buffer:Buffer.from(base64, 'base64')};
}

function imageStreams(doc) {
    return doc.context.enumerateIndirectObjects()
        .filter(([,obj]) => obj instanceof PDFRawStream && obj.dict.get(PDFName.of('Subtype')) === PDFName.of('Image'))
        .map(([,obj]) => obj.contents);
}

async function interactiveDocument(doc) {
    const first = doc.getPage(0);
    first.drawText('Prokejem',{x:40,y:20,size:14});
    const field = doc.getForm().createTextField('test');
    field.setText('Essai');
    field.addToPage(first,{x:40,y:45,width:100,height:24});
    const link = doc.context.obj({Type:'Annot',Subtype:'Link',Rect:[30,90,90,105],Dest:[first.ref,'Fit']});
    first.node.addAnnot(doc.context.register(link));
    return Buffer.from(await doc.save({useObjectStreams:false}));
}

function assertInteractive(doc) {
    assert.equal(doc.getForm().getTextField('test').getText(),'Essai');
    const annotations = doc.getPage(0).node.Annots().asArray().map(ref => doc.context.lookup(ref));
    assert.ok(annotations.some(a => a.get(PDFName.of('Subtype')) === PDFName.of('Link')));
    assert.ok(annotations.some(a => a.get(PDFName.of('Subtype')) === PDFName.of('Widget')));
}

async function check(browser, width) {
    const errors = [];
    const touch = width < 600;
    const page = await browser.newPage({viewport:{width,height:860},hasTouch:touch,isMobile:touch,serviceWorkers:'block',locale:'fr-FR'});
    await page.addInitScript(() => localStorage.setItem('prokejem_usage_disabled','1'));
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => {
        const request = route.request();
        const grant = require('./tool-export-fixture.cjs')(route, origin);
        if (grant) return grant;
        if (request.resourceType() === 'script' && new URL(request.url()).hostname === 'static.cloudflareinsights.com') return route.abort();
        if (request.method() !== 'GET' || new URL(request.url()).origin !== origin) {
            errors.push(request.method() + ' hors périmètre');
            return route.abort();
        }
        return route.continue();
    });
    const go = path => page.goto(origin + '/outils' + path, {timeout:60000});
    const choose = async files => {
        // setInputFiles bypasses the visible button, even before the module
        // has installed its change handler on a newly navigated page.
        await page.locator('#browse:enabled').waitFor({state:'attached',timeout:60000});
        await page.locator('#document-file').setInputFiles(files);
        await page.locator('#file-panel').or(page.locator('#notice')).filter({visible:true}).first().waitFor();
        assert.equal(await page.isVisible('#notice'),false,await page.textContent('#notice'));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth),0);
    };
    const convert = async extension => {
        await page.click('#process-file');
        await page.locator('#file-result').or(page.locator('#notice')).filter({visible:true}).first().waitFor();
        assert.equal(await page.isVisible('#notice'),false,await page.textContent('#notice'));
        assert.ok(await page.isVisible('#file-save'),await page.textContent('#file-progress'));
        const [download] = await Promise.all([page.waitForEvent('download'),page.click('#file-save')]);
        assert.equal(download.suggestedFilename().split('.').pop(),extension);
        return fs.readFile(await download.path());
    };
    try {
        await go('');
        assert.equal(await page.locator('.tool-card:visible').count(),16);
        assert.equal(await page.locator('.tool-shortcuts a.tool-card:visible').count(),16);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth),0);
        await page.click('[data-category="photos"]');
        assert.ok(await page.isVisible('.tool-card[href$="/scanner-document"]'));
        assert.ok(await page.isHidden('.tool-card[href$="/modifier-pdf"]'));
        await page.fill('#tool-filter','rassembler plusieurs photos en pdf');
        assert.ok(await page.isVisible('.tool-card[href$="/image-en-pdf"]'));
        await page.click('[data-category="pro"]');
        await page.click('#tool-empty button');
        assert.equal(await page.getAttribute('[data-category="all"]','aria-pressed'),'true');
        await page.fill('#tool-filter','modifier un PDF');
        assert.equal(await page.locator('.tool-card:visible').count(),1);
        assert.ok(await page.isVisible('.tool-card[href$="/modifier-pdf"]'));
        await page.fill('#tool-filter','créer une facture');
        assert.equal(await page.locator('.tool-card:visible').count(),1);
        assert.ok(await page.isVisible('.tool-card[href$="/creer-facture"]'));
        await page.fill('#tool-filter','comment modifier un fichier pdf scanne');
        assert.equal(await page.locator('.tool-card:visible').count(),1);
        await page.fill('#tool-filter','convertir un fichier');
        assert.equal(await page.locator('.tool-card:visible').count(),6);
        await page.fill('#tool-filter','convertir Word en JPEG');
        assert.equal(await page.locator('.tool-card:visible').count(),1);
        assert.ok(await page.isVisible('.tool-card[href$="/word-en-image"]'));
        await page.fill('#tool-filter','compresser un fichier');
        assert.equal(await page.locator('.tool-card:visible').count(),3);
        await page.fill('#tool-filter','compresser un fichier gratuitement');
        assert.equal(await page.locator('.tool-card:visible').count(),3);
        await page.fill('#tool-filter','réduire mon PDF à 2 Mo');
        assert.ok(await page.isVisible('.tool-card[href$="/compresser-pdf"]'));
        await page.fill('#tool-filter','modifier un PDF scanné en ligne gratuitement');
        assert.ok(await page.isVisible('.tool-card[href$="/modifier-pdf"]'));
        await page.fill('#tool-filter','zzz');
        await page.click('#tool-empty button');
        assert.equal(await page.locator('.tool-card:visible').count(),16);
        await page.fill('#tool-filter','scanner un document');
        assert.ok(await page.isVisible('.tool-card[href$="/scanner-document"]'));
        await page.fill('#tool-filter','');
        const menu = touch ? '.mobile-menu' : '.tools-nav .tool-menu:last-child';
        await page.click(menu+' summary');
        assert.ok(await page.isVisible(menu+' a[href$="/compresser-fichier"]'));
        await page.keyboard.press('Escape');
        assert.equal(await page.isVisible(menu+' a'),false);
        await page.click('a.tool-card[href$="/convertir-image"]');
        const landscape = await fixture(page,960,640,'paysage.png');
        const portrait = await fixture(page,600,900,'portrait.png');
        await choose(landscape);
        const jpg = await convert('jpg');
        assert.equal(jpg.toString('hex',0,3),'ffd8ff');
        await page.selectOption('#target-format','webp');
        assert.equal(await page.isVisible('#file-save'),false);
        const webp = await convert('webp');
        assert.equal(webp.toString('ascii',8,12),'WEBP');
        await page.click('#file-reset');
        await choose({name:'nouvelle.webp',mimeType:'image/webp',buffer:webp});
        await page.selectOption('#target-format','png');
        const png = await convert('png');
        assert.equal(png.readUInt32BE(16),960);
        assert.equal(png.readUInt32BE(20),640);
        await go('/image-en-pdf');
        await choose([landscape,portrait]);
        await page.click('#image-list li:first-child button:last-child');
        const merged = await convert('pdf');
        const mergedDoc = await PDFDocument.load(merged);
        assert.equal(mergedDoc.getPageCount(),2);
        assert.equal(mergedDoc.getPage(0).getHeight(),842);
        assert.equal(mergedDoc.getPage(1).getWidth(),842);
        const pdf = {name:'ensemble.pdf',mimeType:'application/pdf',buffer:merged};
        await go('/pdf-en-image');
        await choose(pdf);
        await page.selectOption('#page-number','1');
        await page.selectOption('#target-format','png');
        const second = await convert('png');
        assert.ok(second.readUInt32BE(16)>second.readUInt32BE(20));
        await go('/compresser-image');
        await page.locator('#document-file').setInputFiles(pdf);
        await page.locator('#notice').waitFor();
        await choose(landscape);
        assert.equal(await page.locator('#compression-level button:visible').count(),3);
        assert.equal(await page.isVisible('#pdf-options'),false);
        const reduced = await convert('jpg');
        assert.ok(reduced.length < landscape.buffer.length);
        assert.equal(await page.getAttribute('#view-copy','aria-pressed'),'true');
        await page.fill('#image-quality','46');
        assert.ok(await page.isVisible('#custom-level'));
        assert.equal(await page.isVisible('#file-save'),false);
        const tiny = await convert('jpg');
        assert.ok(tiny.length < reduced.length);
        await go('/compresser-pdf');
        const interactive = await interactiveDocument(mergedDoc);
        await choose({...pdf, buffer:interactive});
        assert.equal(await page.locator('#compression-level button:visible').count(),4);
        assert.equal(await page.isChecked('#rasterize'),false);
        assert.equal(await page.isVisible('#pdf-advice'),false);
        await page.click('[data-level="original"]');
        assert.ok(!await page.isVisible('#image-quality'));
        const optimized = await PDFDocument.load(await convert('pdf'));
        assertInteractive(optimized);
        assert.deepEqual(imageStreams(optimized),imageStreams(mergedDoc));
        await page.click('[data-level="light"]');
        assert.equal(await page.inputValue('#image-quality'),'92');
        assert.ok(!await page.isVisible('#file-save'));
        await page.click('[data-level="strong"]');
        assert.equal(await page.inputValue('#image-quality'),'55');
        const compressed = await convert('pdf');
        const compressedDoc = await PDFDocument.load(compressed);
        assertInteractive(compressedDoc);
        assert.ok(imageStreams(compressedDoc)[0].length < imageStreams(mergedDoc)[0].length);
        assert.equal(compressedDoc.getPageCount(),2);
        assert.deepEqual(compressedDoc.getPage(1).getSize(),mergedDoc.getPage(1).getSize());
        assert.ok(compressed.length < merged.length);
        await page.selectOption('#size-limit','custom');
        const kb = Math.ceil(compressed.length / 1000) + 1;
        await page.fill('#size-kb',String(kb));
        const targetPdf = await convert('pdf');
        assert.ok(targetPdf.length <= kb * 1000);
        assert.equal(await page.getAttribute('#size-outcome','data-status'),'met');
        assert.equal(await page.isChecked('#rasterize'),false);
        assertInteractive(await PDFDocument.load(targetPdf));
        await page.selectOption('#size-limit','0');
        assert.equal(await page.inputValue('#image-quality'),'55');
        await convert('pdf');
        await page.selectOption('#preview-page','1');
        await page.click('#expand-preview');
        await page.click('#view-original');
        const visibleCanvas = page.locator('#file-preview canvas:visible');
        assert.equal(await visibleCanvas.getAttribute('aria-label'),'Original · page 2');
        const originalPreview = await visibleCanvas.evaluate(c => c.toDataURL());
        await page.click('#view-copy');
        assert.equal(await visibleCanvas.getAttribute('aria-label'),'Copie · page 2');
        assert.ok(originalPreview !== await visibleCanvas.evaluate(c => c.toDataURL()));
        await page.click('#expand-preview');
        await page.locator('#preview-host #expand-preview:enabled').waitFor();
        await page.locator('#pdf-options summary').click();
        await page.check('#rasterize');
        assert.match(await page.textContent('#pdf-summary'),/non sélectionnable/);
        assert.ok(!await page.isVisible('#file-save'));
        const flat = await PDFDocument.load(await convert('pdf'));
        assert.equal(flat.getPageCount(),2);
        assert.equal(flat.getPage(0).node.Annots()?.size() || 0,0);
        assert.equal(flat.getForm().getFields().length,0);
        await page.click('[data-level="original"]');
        assert.ok(!await page.isChecked('#rasterize'));
        await page.click('#file-reset');
        const opaque = await fixture(page,520,380,'opaque.png',false);
        const scan = await PDFDocument.create();
        const scanImg = await scan.embedPng(opaque.buffer);
        scan.addPage([520,380]).drawImage(scanImg);
        const scanBytes = await scan.save();
        await choose({...pdf, buffer:Buffer.from(scanBytes)});
        const lighter = await convert('pdf');
        assert.ok(lighter.length < scanBytes.length);
        const jpgStreams = imageStreams(await PDFDocument.load(lighter));
        assert.equal(Buffer.from(jpgStreams[0]).toString('hex',0,3),'ffd8ff');
        await page.click('#file-reset');
        // A marker is sufficient to check that no rewritten signed copy is offered.
        scan.context.register(scan.context.obj({Type:'Sig',ByteRange:[0,12,32,55]}));
        await choose({...pdf, buffer:Buffer.from(await scan.save())});
        await page.selectOption('#size-limit','custom');
        await page.fill('#size-kb','1');
        await page.click('#process-file');
        await page.locator('#notice').waitFor();
        assert.match(await page.textContent('#notice'),/Signature numérique détectée/);
        assert.ok(!await page.isVisible('#file-save'));
        await go('/compresser-fichier');
        await choose(portrait);
        assert.ok(!await page.isVisible('#pdf-options'));
        await convert('jpg');
        await page.selectOption('#size-limit','5000');
        await page.click('#process-file');
        await page.locator('#size-outcome[data-status=already]').waitFor();
        assert.ok(!await page.isVisible('#file-save'));
        await page.selectOption('#size-limit','custom');
        await page.fill('#size-kb','0');
        await page.click('#process-file');
        assert.ok(await page.locator('#size-kb:invalid').count());
        await page.fill('#size-kb','1');
        const missed = await convert('jpg');
        assert.ok(missed.length > 1000);
        assert.equal(await page.getAttribute('#size-outcome','data-status'),'miss');
        await page.fill('#size-kb','100');
        assert.ok(!await page.isVisible('#file-save'));
        const within = await convert('jpg');
        assert.ok(within.length <= 100000);
        assert.equal(await page.getAttribute('#size-outcome','data-status'),'met');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth),0);
        await page.evaluate(() => {
            document.querySelector('#process-file').click();
            document.querySelector('#cancel-size').click();
        });
        await page.locator('#process-file:enabled').waitFor();
        assert.match(await page.textContent('#file-progress'),/arrêtée/);
        assert.equal(await page.getAttribute('#file-save','href'),null);
        console.log(width,'px · Objectifs en octets',{pdf:[kb * 1000,targetPdf.length],image:[100000,within.length],tooSmall:[1000,missed.length]});
        await page.click('#file-reset');
        const small = await PDFDocument.create();
        small.addPage([600,800]).drawText('Document texte');
        await choose({...pdf, buffer:Buffer.from(await small.save())});
        assert.ok(await page.isVisible('#pdf-options'));
        assert.equal(await page.inputValue('#size-limit'),'0');
        assert.equal(await page.getAttribute('#compression-level','data-level'),'balanced');
        assert.equal(await page.inputValue('#image-quality'),'80');
        assert.ok(!await page.isVisible('#view-copy'));
        await page.click('#process-file');
        await page.locator('#file-result').waitFor();
        assert.match(await page.textContent('#file-progress'),/pas plus légère/);
        assert.ok(!await page.isVisible('#file-save'));
        assert.deepEqual(errors,[]);
        console.log('OK',width,'px · JPG/PNG/WebP, images → PDF → page PNG, compressions et contrôle des requêtes',
            {image:[landscape.buffer.length, reduced.length],pdf:[merged.length,compressed.length]});
    } finally { await page.close(); }
}

(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,375,320]) await check(browser,width);
    } finally { await browser.close(); }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
