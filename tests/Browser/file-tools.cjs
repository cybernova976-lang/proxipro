// With Playwright on NODE_PATH: node tests/Browser/file-tools.cjs http://127.0.0.1:8000
// Uses only generated files. No requests that send data or leave the site are allowed.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {chromium} = require('playwright');
const {PDFDocument} = require('pdf-lib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function fixture(page, width, height, name) {
    const base64 = await page.evaluate(([width, height]) => {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        const image = ctx.createImageData(width, height);
        let seed = 59;
        for (let i = 0; i < image.data.length; i += 4) {
            seed = (seed * 16807) % 2147483647;
            image.data.fill(185 + seed % 70, i, i + 3);
            image.data[i + 3] = i ? 255 : 0;
        }
        ctx.putImageData(image, 0, 0);
        ctx.font = 'bold 64px Arial';
        ctx.fillText('Document test', 35, 155);
        return canvas.toDataURL().split(',')[1];
    }, [width, height]);
    return {name, mimeType:'image/png', buffer:Buffer.from(base64, 'base64')};
}

async function check(browser, width) {
    const errors = [];
    const touch = width < 600;
    const page = await browser.newPage({viewport:{width,height:860},hasTouch:touch,isMobile:touch,serviceWorkers:'block',locale:'fr-FR'});
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => {
        const request = route.request();
        if (request.method() !== 'GET' || new URL(request.url()).origin !== origin) {
            errors.push(request.method() + ' hors périmètre');
            return route.abort();
        }
        return route.continue();
    });
    const go = path => page.goto(origin + '/outils' + path, {timeout:60000});
    const choose = async files => {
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
        assert.equal(await page.locator('.tool-card:visible').count(),8);
        await page.fill('#tool-filter','comment modifier un fichier pdf scanne');
        assert.equal(await page.locator('.tool-card:visible').count(),1);
        await page.fill('#tool-filter','convertir un fichier');
        assert.equal(await page.locator('.tool-card:visible').count(),4);
        await page.fill('#tool-filter','compresser un fichier');
        assert.equal(await page.locator('.tool-card:visible').count(),2);
        await page.fill('#tool-filter','zzz');
        await page.click('#tool-empty button');
        assert.equal(await page.locator('.tool-card:visible').count(),8);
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
        const reduced = await convert('jpg');
        assert.ok(reduced.length < landscape.buffer.length);
        await go('/compresser-pdf');
        await choose(pdf);
        await page.selectOption('#compression-level','strong');
        const compressed = await convert('pdf');
        const compressedDoc = await PDFDocument.load(compressed);
        assert.equal(compressedDoc.getPageCount(),2);
        assert.deepEqual(compressedDoc.getPage(1).getSize(),mergedDoc.getPage(1).getSize());
        assert.ok(compressed.length < merged.length);
        await go('/compresser-fichier');
        await choose(portrait);
        assert.ok(!await page.isVisible('#flatten-warning'));
        await convert('jpg');
        await page.click('#file-reset');
        const small = await PDFDocument.create();
        small.addPage([600,800]).drawText('Document texte');
        await choose({...pdf, buffer:Buffer.from(await small.save())});
        assert.ok(await page.isVisible('#flatten-warning'));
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
        for (const width of [1440,375]) await check(browser,width);
    } finally { await browser.close(); }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
