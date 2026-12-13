// Run with Playwright available on NODE_PATH. Uses the public sample only.
// node tests/Browser/pdf-editor-switching.cjs http://127.0.0.1:8000
const assert = require('node:assert/strict');
const {chromium} = require('playwright');

async function check(browser, url, touch) {
    const page = await browser.newPage({viewport:{width:touch ? 375 : 1400, height:850},
        hasTouch:touch, isMobile:touch, serviceWorkers:'block', locale:'fr-FR'});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        if (request.method() !== 'GET') errors.push(request.method());
        if (request.method() !== 'GET' || new URL(request.url()).origin !== url.origin) return route.abort();
        return route.continue();
    });
    const text = page.locator('#text');
    const click = id => page.locator('#'+id).click();
    const ready = () => page.waitForFunction(() => document.getElementById('recognition').textContent.includes('Vérifiez'),
        null, {timeout:60000});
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
        await page.goto(url.href, {waitUntil:'domcontentloaded'});
        await click('sample');
        await page.locator('#page-image canvas').waitFor();
        await tap(180,168);
        await tap(132,212);
        await tap(177,168);
        await ready();
        assert.match(await text.inputValue(), /Compte rendu/);
        assert.equal(await page.locator('#patches button').count(),0);
        const replacement = 'Nouveau titre de présentation';
        await text.fill(replacement);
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
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth-window.innerWidth),0);
        assert.deepEqual(errors,[]);
        console.log('OK',touch ? '375 px tactile' : '1400 px',file.suggestedFilename());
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
