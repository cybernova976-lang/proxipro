// Run with Playwright available on NODE_PATH. No files are sent to the server.
// node tests/Browser/photo-editor.cjs http://127.0.0.1:8000 [screenshot-directory]
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const {PDFDocument} = require('pdf-lib');

async function check(browser, url, touch, screenshots) {
    const page = await browser.newPage({viewport:touch ? {width:375,height:844} : {width:1440,height:940},
        hasTouch:touch, isMobile:touch, serviceWorkers:'block', locale:'fr-FR'});
    const device = touch ? 'mobile' : 'ordinateur';
    const errors = [];
    page.setDefaultTimeout(20000);
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => {
        const request = route.request();
        if (request.method() === 'GET' && new URL(request.url()).origin === url.origin) return route.continue();
        // Inspect usage events with reporting enabled, without recording test traffic.
        if (request.method() !== 'GET') {
            try {
                assert.equal(request.method(),'POST');
                assert.equal(request.url(),url.origin+'/usage/outils');
                const data = request.postDataJSON();
                assert.deepEqual(Object.keys(data).sort(),['event','mode','page']);
                assert.equal(data.page,'photo-editor');
                assert.ok(['browser','pwa'].includes(data.mode));
                assert.ok(['view','file','file_error','process','ready','export'].includes(data.event));
            } catch { errors.push('Unexpected request or body'); }
        }
        return route.abort();
    });
    const cdp = await page.context().newCDPSession(page);
    const click = selector => touch ? page.tap(selector) : page.click(selector);
    const mode = name => click('[data-studio-mode="'+name+'"]');
    const brush = name => click('[data-brush="'+name+'"]');
    const swatch = hex => click('[data-swatch="#'+hex+'"]');
    const size = () => page.locator('#page-image canvas').evaluate(c => [c.width,c.height]);
    const ink = (x,y) => page.locator('#photo-ink').evaluate((c,[x,y]) =>
        Array.from(c.getContext('2d').getImageData(x,y,1,1).data),[x,y]);
    async function stroke(...points) {
        const target = page.locator('#photo-surface');
        await page.locator('#scroll').evaluate(el => el.scrollIntoView({block:'center'}));
        const box = await target.boundingBox();
        const coords = points.map(([x,y]) => ({x:box.x+x*box.width,y:box.y+y*box.height}));
        if (touch) {
            const finger = (type,touchPoints) => cdp.send('Input.dispatchTouchEvent',{type,touchPoints});
            await finger('touchStart',[coords[0]]);
            for (const p of coords.slice(1)) await finger('touchMove',[p]);
            await finger('touchEnd',[]);
        } else {
            await page.mouse.move(coords[0].x,coords[0].y);
            await page.mouse.down();
            for (const p of coords.slice(1)) await page.mouse.move(p.x,p.y,{steps:5});
            await page.mouse.up();
        }
    }

    async function download(format) {
        await page.selectOption('#photo-format',format);
        const [file] = await Promise.all([page.waitForEvent('download'),click('#download')]);
        assert.equal(file.suggestedFilename(),'Exemple voyage-modifie.'+format);
        return fs.readFileSync(await file.path());
    }

    async function pixels(format,points) {
        const bytes = await download(format);
        assert.equal(bytes.subarray(0,2).toString('hex'),format === 'png' ? '8950' : 'ffd8');
        return page.evaluate(async ({data,points}) => {
            const image = new Image();
            image.src = 'data:image/'+(data.startsWith('/9j') ? 'jpeg' : 'png')+';base64,'+data;
            await image.decode();
            const canvas = document.createElement('canvas');
            canvas.width = image.width;
            canvas.height = image.height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(image,0,0);
            return [[image.width,image.height], ...points.map(([x,y]) => Array.from(ctx.getImageData(x,y,1,1).data))];
        },{data:bytes.toString('base64'),points});
    }
    async function capture(name) {
        if (!screenshots) return;
        fs.mkdirSync(screenshots,{recursive:true});
        await page.evaluate(() => window.scrollTo(0,0));
        await page.locator('#editor').screenshot({path:path.join(screenshots,device+'-'+name+'.png')});
    }
    try {
        const response = await page.goto(url.href,{waitUntil:'domcontentloaded',timeout:150000});
        assert.equal(response.status(),200);
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        assert.deepEqual(await size(),[1200,800]);
        await mode('draw');
        if (!touch) {
            for (const width of [320,375,430,768,820,840,1024,1192,1440]) {
                await page.setViewportSize({width,height:940});
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth-window.innerWidth),0);
                assert.ok(await page.locator('#photo-tools').evaluate(el =>
                    el.scrollWidth <= el.clientWidth && [...el.children].every(b => b.scrollWidth <= b.clientWidth+1)),
                'Clipped tool label at '+width);
            }
        }
        await swatch('ef3349');
        await stroke([.2,.35],[.8,.35]);
        const red = [239,51,73,255];
        assert.deepEqual(await ink(600,280),red);
        await brush('eraser');
        await stroke([.5,.3],[.5,.4]);
        assert.equal((await ink(600,280))[3],0);
        await click('#undo');
        assert.deepEqual(await ink(600,280),red);
        await click('#redo');
        assert.equal((await ink(600,280))[3],0);
        await brush('picker');
        await stroke([.29,.35]);
        assert.equal(await page.inputValue('#paint-color'),'#ef3349');
        await brush('marker');
        await stroke([.12,.7],[.55,.7]);
        assert.ok(Math.abs((await ink(300,560))[3]-102) <= 1);
        await brush('rect');
        await click('#paint-fill');
        await swatch('16a34a');
        await stroke([.8,.85],[.62,.65]);
        const green = [22,163,74,255];
        assert.deepEqual(await ink(804,584),green);
        const [before,changed,restored] = await pixels('png',[[804,584],[600,280]]);
        assert.deepEqual(before,[1200,800]);
        assert.deepEqual(changed,green);
        const original = await page.locator('#page-image canvas').evaluate(c =>
            Array.from(c.getContext('2d').getImageData(600,280,1,1).data));
        assert.deepEqual(restored,original);
        await click('#clear-ink');
        assert.equal((await ink(804,584))[3],0);
        await click('#undo');
        assert.deepEqual(await ink(804,584),green);
        await brush('bucket');
        await swatch('ef3349');
        await stroke([.745,.53]);
        assert.deepEqual(await ink(890,423),red);
        assert.equal((await ink(1070,423))[3],0);
        await click('#undo');
        assert.equal((await ink(890,423))[3],0);
        await brush('brush');
        await stroke([.22,.42],[.25,.4],[.29,.43]);
        assert.deepEqual(await ink(264,336),red);
        await click('#undo');
        await mode('format');
        assert.equal(await page.textContent('#resize-info'),'');
        await click('#photo-link');
        await page.fill('#photo-width','900');
        assert.equal(await page.inputValue('#photo-height'),'800');
        await click('#photo-resize');
        assert.deepEqual(await size(),[900,800]);
        await click('#undo');
        await click('#photo-link');
        await click('[data-orient=right]');
        assert.deepEqual(await size(),[800,1200]);
        assert.deepEqual(await ink(215,804),green);
        await click('[data-orient=flipX]');
        assert.deepEqual(await ink(584,804),green);
        await click('[data-orient=flipY]');
        assert.deepEqual(await ink(584,395),green);
        await click('[data-orient=left]');
        assert.deepEqual(await size(),[1200,800]);
        assert.deepEqual(await ink(395,215),green);
        for (let n=0;n<4;n++) await click('#undo');
        assert.deepEqual(await ink(804,584),green);

        await page.selectOption('#photo-ratio','1');
        await click('#download');
        assert.match(await page.textContent('#feedback'),/Recadrer/);
        await click('#photo-reset-crop');
        await page.selectOption('#photo-ratio','1');
        await capture('recadrage');
        await click('#photo-apply-crop');
        assert.deepEqual(await size(),[800,800]);
        assert.deepEqual(await ink(604,584),green);
        await page.fill('#photo-width','5400');
        assert.ok(await page.isDisabled('#photo-resize'));
        await page.fill('#photo-width','400');
        assert.equal(await page.inputValue('#photo-height'),'400');
        await click('#photo-resize');
        assert.deepEqual(await size(),[400,400]);
        const [after,patch] = await pixels('png',[[302,292]]);
        assert.deepEqual(after,[400,400]);
        assert.deepEqual(patch,green);
        const [jpg,jpegPatch] = await pixels('jpg',[[302,292]]);
        assert.deepEqual(jpg,[400,400]);
        assert.ok(green.every((n,i) => Math.abs(n-jpegPatch[i]) < 8));
        const pdf = await PDFDocument.load(await download('pdf'));
        assert.deepEqual(pdf.getPage(0).getSize(),{width:400,height:400});
        await click('#close');
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        assert.deepEqual(await size(),[1200,800]);
        assert.ok(await page.isDisabled('#undo'));
        await mode('format');
        await click('#plus');
        await stroke([.3,.3],[.7,.7]);
        await click('#photo-apply-crop');
        const [w,h] = await size();
        assert.ok(Math.abs(w-480)<6 && Math.abs(h-320)<6,device+' zoomed crop '+w+' x '+h);
        await click('#undo');
        await mode('text');
        await click('#add');
        const sheet = page.locator('#sheet');
        await sheet.scrollIntoViewIfNeeded();
        const pos = await sheet.boundingBox();
        if (touch) await page.touchscreen.tap(pos.x+.26*pos.width,pos.y+.4*pos.height);
        else await page.mouse.click(pos.x+.26*pos.width,pos.y+.4*pos.height);
        await page.locator('#inline-text').fill('Voyage');
        await mode('draw');
        assert.equal(await page.locator('#patches button').count(),1);
        await mode('format');
        await click('[data-orient=left]');
        assert.equal(await page.locator('#patches button').count(),0);
        await click('#undo');
        await mode('text');
        assert.equal(await page.locator('#patches button').count(),1);
        await click('#undo');
        await mode('draw');
        await brush('triangle');
        await click('#paint-fill');
        await stroke([.45,.38],[.65,.58]);
        assert.ok((await ink(660,408))[3]>200);
        await page.keyboard.press('Control+z');
        assert.ok(await page.isDisabled('#undo'));
        await page.keyboard.press('Control+y');
        assert.ok((await ink(660,408))[3]>200);
        await click('#undo');
        await click('#paint-fill');
        await click('#plus');
        await brush('pan');
        await stroke([.6,.5],[.4,.5]);
        assert.ok(await page.locator('#scroll').evaluate(el => el.scrollLeft>0));
        await click('#fit');
        await brush('line');
        await swatch('ffd52c');
        await stroke([.08,.29],[.39,.29]);
        await brush('ellipse');
        await swatch('4f46e5');
        await stroke([.65,.39],[.84,.68]);
        await brush('arrow');
        await stroke([.92,.25],[.82,.38]);
        assert.ok((await ink(270,232))[3] > 200);
        assert.ok((await ink(1044,252))[3] > 180);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth-window.innerWidth),0);
        assert.deepEqual(errors,[]);
        await capture('dessin');
        await download('png');
        console.log('OK',device,'drawing, picker, eraser, undo/redo, text, crop, rotate, mirror, resize, JPG/PNG/PDF');
    } finally { await page.close(); }
}

(async () => {
    const url = new URL('/outils/modifier-photo',process.argv[2] || 'http://127.0.0.1:8000');
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const touch of [false,true]) await check(browser,url,touch,process.argv[3]);
    } finally { await browser.close(); }
})().catch(err => {console.error(err); process.exitCode = 1;});
