// With Playwright on NODE_PATH. Synthetic pages only, no camera or uploads.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require('playwright');
const { PDFDocument, PDFName } = require('pdf-lib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function check(browser, width) {
    const mobile = width < 600;
    const page = await browser.newPage({ viewport:{ width, height:840 }, isMobile:mobile,
        hasTouch:mobile, serviceWorkers:'block', locale:'fr-FR' });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog', d => d.accept());
    await page.addInitScript(() => localStorage.setItem('prokejem_usage_disabled','1'));
    await page.route('**/*', route => {
        const request = route.request();
        if (request.method() !== 'GET') errors.push(request.method());
        if (request.method() !== 'GET' || new URL(request.url()).origin !== origin) return route.abort();
        return route.continue();
    });
    const idle = async () => {
        await page.locator('#scanner:not([aria-busy])').waitFor();
        assert.ok(await page.isHidden('#notice'), await page.textContent('#notice'));
    };
    const tiles = page.locator('.scan-tile');
    const click = async target => { await target.click(); await idle(); };
    const images = () => tiles.evaluateAll(nodes => nodes.map(n => n.querySelector('img').src));
    const save = async () => {
        const [file] = await Promise.all([page.waitForEvent('download'),click(page.locator('#file-save'))]);
        assert.equal(file.suggestedFilename(), 'Pièces du dossier.pdf');
        const pdf = await PDFDocument.load(await fs.readFile(await file.path()));
        return pdf.getPages().map(p => {
            const objects = p.node.Resources().lookup(PDFName.of('XObject'));
            assert.equal(objects.keys().length, 1);
            return Buffer.from(objects.lookup(objects.keys()[0]).contents);
        });
    };
    try {
        await page.goto(origin+'/outils');
        await page.click('[data-category="photos"]');
        await page.click('.tool-card[href$="/scanner-document"]');
        await page.waitForLoadState('load');
        const files = await page.evaluate(() => ['A', 'B', 'C'].map((letter,i) => {
            const canvas = document.createElement('canvas');
            canvas.width = 520;
            canvas.height = 730;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#30364a';
            ctx.fillRect(0,0,520,730);
            ctx.fillStyle = '#fff';
            ctx.fillRect(46,45,428,640);
            ctx.fillStyle = ['#253b9c','#ab3614','#006647'][i];
            ctx.font = 'bold 160px Arial';
            ctx.fillText(letter,190,360);
            return canvas.toDataURL().split(',')[1];
        }));
        const photos = files.map((base64,i) => ({name:i+'.png',mimeType:'image/png',buffer:Buffer.from(base64,'base64')}));
        await page.setInputFiles('#document-file', photos);
        await page.locator('#scan-studio').waitFor();
        await idle();
        assert.equal(await tiles.count(),3);
        const first = await tiles.first().boundingBox(), second = await tiles.nth(1).boundingBox();
        assert.equal(first.y, second.y);
        assert.ok(first.x+first.width <= second.x);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth),0);
        const [a,b,c] = await images();
        assert.equal(new Set([a,b,c]).size,3);
        if (mobile) {
            await page.click('#scan-jump');
            assert.ok(await page.locator('#file-save').evaluate(el => el.getBoundingClientRect().bottom <= innerHeight));
        }
        await page.fill('#scan-name','Pièces du dossier.pdf');
        const [one,two,three] = await save();
        assert.ok(!one.equals(two) && !two.equals(three));
        await page.locator('#scan-studio').evaluate(el => el.scrollIntoView());
        if (mobile) {
            const session = await page.context().newCDPSession(page);
            const grip = await tiles.first().locator('.scan-grip').boundingBox();
            const target = await tiles.last().boundingBox();
            const touch = (type,x,y) => session.send('Input.dispatchTouchEvent', {
                type, touchPoints:type==='touchEnd' ? [] : [{x,y}],
            });
            await touch('touchStart',grip.x+22,grip.y+22);
            await touch('touchMove',grip.x+22,grip.y+60);
            await touch('touchMove',target.x+52,target.y+60);
            await touch('touchEnd');
            await session.detach();
        } else {
            await tiles.first().locator('.scan-open-page').dragTo(tiles.last());
        }
        await idle();
        assert.ok(await page.isHidden('#result'), 'a reordered PDF must be regenerated');
        const order = await images();
        assert.deepEqual(order.map(image => [a,b,c].indexOf(image)),[1,2,0]);
        const moved = await save();
        assert.equal(moved.length,3);
        assert.ok(moved.every((image,i) => image.equals([two,three,one][i])), 'PDF follows the gallery');
        await click(tiles.nth(1).locator('.scan-open-page'));
        await click(page.locator('#scan-rotate'));
        await click(page.locator('#scan-back'));
        assert.ok((await images())[1] !== c);
        await click(tiles.first().locator('.scan-open-page'));
        await click(page.locator('#scan-remove'));
        assert.equal(await tiles.count(),2);
        assert.equal(await page.textContent('#scan-position'),'Page 1 sur 2');
        await click(tiles.first().locator('.scan-open-page'));
        await click(page.locator('#scan-next'));
        await click(page.locator('#scan-back'));
        const final = await save();
        assert.equal(final.length,2);
        assert.ok(final[0].equals(one) && !final[1].equals(three));
        await page.fill('#scan-name','Autre document');
        assert.ok(await page.isHidden('#result'));
        await page.setInputFiles('#document-file',Array(9).fill(photos[0]));
        await page.locator('#notice').filter({hasText:'10 pages'}).waitFor();
        assert.equal(await tiles.count(),2);
        if (width === 375) {
            await page.setInputFiles('#document-file',Array(8).fill(photos[0]));
            await idle();
            assert.equal(await tiles.count(),10);
            assert.ok(await page.isDisabled('#scan-more [data-gallery]'));
            await page.fill('#scan-name','Pièces du dossier');
            assert.equal((await save()).length,10);
        }
        await click(page.locator('#scan-reset'));
        assert.equal(await page.inputValue('#scan-name'),'');
        assert.deepEqual(errors,[]);
        console.log('OK',width,'px · galerie, ordre réel du PDF, nom, rotation, retrait, limite et remise à zéro');
    } finally { await page.close(); }
}

(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try { for (const width of [1280,375,320]) await check(browser,width); }
    finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
