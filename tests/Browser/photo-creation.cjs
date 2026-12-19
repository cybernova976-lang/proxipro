// node tests/Browser/photo-creation.cjs http://127.0.0.1:8000 [screenshot-directory]
// Only GETs to the app origin are allowed. Never submit the test images.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

async function check(browser,url,touch,screenshots) {
    const device = touch ? 'mobile' : 'ordinateur';
    const page = await browser.newPage({viewport:touch ? {width:375,height:844} : {width:1440,height:940},
        hasTouch:touch,isMobile:touch,serviceWorkers:'block',locale:'fr-FR'});
    const errors = [], models = [];
    page.setDefaultTimeout(22000);
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog', d => d.accept());
    page.on('response', r => {
        if (r.url().includes('u2netp.onnx')) models.push(r.status());
        if (r.status()>=400 && r.url().includes('/pdf-tools/')) errors.push(r.status()+' '+r.url());
    });
    await page.route('**/*', route => {
        const request=route.request();
        if (request.method()==='GET' && new URL(request.url()).origin===url.origin) return route.continue();
        if (request.method()!=='GET' && !request.url().endsWith('/usage/outils')) errors.push('Upload '+request.url());
        return route.abort();
    });
    const cdp = await page.context().newCDPSession(page);
    const click = selector => touch ? page.tap(selector) : page.click(selector);
    const mode = name => click('[data-studio-mode="'+name+'"]');
    const size = () => page.locator('#page-image canvas').evaluate(c => [c.width,c.height]);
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
    const effect = name => click('[data-effect="'+name+'"]');
    const frames = () => page.evaluate(() => new Promise(resolve => requestAnimationFrame(()=>requestAnimationFrame(()=>resolve()))));
    const pixel = (x,y,selector='#page-image canvas') => page.locator(selector).evaluate((c,[x,y]) =>
        Array.from(c.getContext('2d').getImageData(x,y,1,1).data),[x,y]);
    async function set(selector,value) {
        await page.locator(selector).evaluate((el,v)=>{
            el.value=v;
            for (const event of ['input','change']) el.dispatchEvent(new Event(event,{bubbles:true}));
        },value);
        await frames();
    }
    async function image(kind) {
        const data = await page.evaluate(async type => {
            const c=document.createElement('canvas'), ctx=c.getContext('2d');
            c.width=600; c.height=400;
            if (type==='logo') {
                const symbol=new Image();
                symbol.src='/images/brand/prokejem-logo-transparent.png';
                await symbol.decode();
                ctx.fillStyle='white';
                ctx.fillRect(0,0,c.width,c.height);
                const height=500*symbol.height/symbol.width;
                ctx.drawImage(symbol,50,200-height/2,500,height);
            } else if (type==='photo') {
                const picture=new Image();
                picture.src=document.querySelector('#template-grid').dataset.example;
                await picture.decode();
                c.width=picture.width; c.height=picture.height;
                ctx.drawImage(picture,0,0);
            } else {
                ctx.fillStyle='#3078c8';
                ctx.fillRect(0,0,600,400);
                ctx.fillStyle='#ff0000';
                ctx.fillRect(104,72,32,16);
                for (let x=60;x<540;x+=4) {
                    ctx.fillStyle=x%8 ? '#ffffff' : '#000000';
                    ctx.fillRect(x,170,4,150);
                }
                ctx.clearRect(0,360,600,40);
                if(type==='transparent') {
                    ctx.clearRect(0,0,600,400);
                    ctx.fillStyle='#ff0000';
                    ctx.fillRect(295,195,10,10);
                }
            }
            return c.toDataURL('image/png').split(',')[1];
        },kind);
        return {name:'demo.png',mimeType:'image/png',buffer:Buffer.from(data,'base64')};
    }
    async function open(kind) {
        await page.locator('#document-file').setInputFiles(await image(kind));
        await page.waitForSelector('#page-image canvas');
        await mode('retouch');
        await effect('cutout');
    }
    async function close() {
        await click('#close');
        await page.waitForSelector('#intro-editor');
    }
    async function capture(name,start=false) {
        if (!screenshots) return;
        fs.mkdirSync(screenshots,{recursive:true});
        await page.evaluate(()=>window.scrollTo(0,0));
        await page.locator(start ? '#intro-editor' : '#editor').screenshot({path:path.join(screenshots,device+'-'+name+'.png')});
    }
    async function output(format,...points) {
        await page.selectOption('#photo-format',format);
        const [download] = await Promise.all([page.waitForEvent('download'),click('#download')]);
        const data=fs.readFileSync(await download.path()).toString('base64');
        return page.evaluate(async ({data,points}) => {
            const pic=new Image();
            pic.src='data:image/'+(data.startsWith('/9j') ? 'jpeg' : 'png')+';base64,'+data;
            await pic.decode();
            const c=document.createElement('canvas');
            c.width=pic.width; c.height=pic.height;
            const ctx=c.getContext('2d');
            ctx.drawImage(pic,0,0);
            return [[pic.width,pic.height],...points.map(([x,y])=>Array.from(ctx.getImageData(x,y,1,1).data))];
        },{data,points});
    }
    async function layout() {
        if (touch) return;
        for (const width of [320,375,430,768,820,840,949,1024,1100,1170,1290,1440]) {
            await page.setViewportSize({width,height:940});
            const bad=await page.evaluate(()=>{
                const failures=[];
                if (document.documentElement.scrollWidth>innerWidth) failures.push('page');
                for (const el of document.querySelectorAll('.photo-modes,.photo-modes button,.photo-ribbon:not([hidden]),#retouch-tools button,#layer-tools button,#photo-blank,.inspector,#template-grid')) {
                    if (el.clientWidth && el.scrollWidth>el.clientWidth+1) failures.push(el.id || el.className || el.textContent.trim());
                }
                return failures;
            });
            assert.deepEqual(bad,[],'Débordement à '+width+' px '+bad);
        }
    }
    try {
        const response=await page.goto(url.href,{waitUntil:'domcontentloaded',timeout:150000});
        assert.equal(response.status(),200);
        await page.waitForSelector('[data-social=square]:enabled');
        await layout();
        await capture('accueil',true);
        await open('photo');
        await layout();
        assert.equal(models.length,0);
        await click('#cutout-auto');
        await page.waitForFunction(()=>!document.getElementById('cutout-auto').disabled,null,{timeout:100000});
        await frames();
        assert.ok(await page.isVisible('#edge-row'),await page.textContent('#retouch-status')+' '+models+' '+errors);
        assert.deepEqual(models,[200]);
        const areas=await page.locator('#retouch-preview').evaluate(c=>{
            const data=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            let clear=0,opaque=0;
            for (let i=3;i<data.length;i+=4) {
                if (data[i]<40) clear++;
                if (data[i]>210) opaque++;
            }
            return [clear,opaque];
        });
        assert.ok(areas.every(area=>area>1000),JSON.stringify(areas));
        await capture('detourage');
        await set('#cutout-edge',4);
        await set('#retouch-width',72);
        await click('#cutout-keep');
        await stroke([.44,.5],[.56,.5]);
        await frames();
        const [w,h]=await size();
        const center=[Math.floor(w/2),Math.floor(h/2)];
        assert.equal((await pixel(...center,'#retouch-preview'))[3],255);
        await click('#cutout-remove');
        await stroke([.5,.5]);
        await frames();
        assert.equal((await pixel(...center,'#retouch-preview'))[3],0);
        await click('#cutout-keep');
        await stroke([.5,.5]);
        await frames();
        assert.equal((await pixel(...center,'#retouch-preview'))[3],255);
        await click('#cutout-remove');
        await stroke([.44,.5],[.56,.5]);
        await frames();
        assert.equal((await pixel(...center,'#retouch-preview'))[3],0);
        await click('#retouch-back');
        await frames();
        assert.equal((await pixel(...center,'#retouch-preview'))[3],255);
        await stroke([.03,.05],[.07,.05]);
        await click('#retouch-apply');
        assert.equal(await page.inputValue('#photo-format'),'png');
        const corner=[Math.round(w*.05),Math.round(h*.05)];
        const png=await output('png',center,corner);
        assert.deepEqual(png[0],[w,h]);
        assert.equal(png[1][3],255);
        assert.equal(png[2][3],0);
        const jpeg=await output('jpg',corner);
        assert.ok(jpeg[1].slice(0,3).every(v=>v>240));
        console.log('OK',device,'détourage automatique et manuel, pixels transparents et opaques',areas);
        await close();

        await open('logo');
        await click('#cutout-auto');
        await page.waitForSelector('#edge-row');
        await frames();
        await capture('logo');
        await click('#retouch-apply');
        const [white,letters]=await page.locator('#page-image canvas').evaluate(c=>{
            const data=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            let white=0,letters=0;
            for(let i=0;i<data.length;i+=4) {
                if (data[i+3]>120 && Math.min(data[i],data[i+1],data[i+2])>245) white++;
                if (data[i+3]>225 && data[i+1]<130) letters++;
            }
            return [white,letters];
        });
        assert.equal(white,0);
        assert.ok(letters>3000);
        assert.equal(models.length,1);
        await close();
        console.log('OK',device,'logo sur fond uni, pixels blancs résiduels',white);

        // The example sun intersects the sea. Check both sides of the
        // horizon in the exported picture, not just removal of orange.
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        await mode('retouch');
        await effect('repair');
        await set('#retouch-width',202);
        const sky=await pixel(720,427), sea=await pixel(720,509);
        const sun=await pixel(895,427);
        assert.notDeepEqual(sun,sky);
        await capture('gomme-avant');
        await stroke([895/1200,427/800]);
        await frames();
        const repaired=await pixel(895,427,'#retouch-preview');
        assert.ok(repaired.every((v,i)=>Math.abs(v-sky[i])<=5),JSON.stringify({sky,repaired}));
        await capture('gomme-clic');
        await click('#retouch-apply');
        assert.deepEqual(await pixel(895,427),repaired);
        await click('#undo');
        assert.deepEqual(await pixel(895,427),sun);
        await set('#retouch-width',201);
        await stroke([.733,.531],[.762,.536]);
        await frames();
        // The first valid preview can also be exported directly.
        assert.ok(await page.isEnabled('#download'));
        const [,newSky,newSea]=await output('png',[895,427],[895,509]);
        assert.ok(newSky.every((v,i)=>Math.abs(v-sky[i])<=5),JSON.stringify({sky,newSky}));
        assert.ok(newSea.every((v,i)=>Math.abs(v-sea[i])<=5),JSON.stringify({sea,newSea}));
        await close();
        console.log('OK',device,'gomme magique, séparation du ciel et de la mer');

        await open('transparent');
        await effect('repair');
        await set('#retouch-width',42);
        await stroke([.5,.5]);
        await frames();
        assert.equal((await pixel(300,200,'#retouch-preview'))[3],0);
        await click('#retouch-apply');
        assert.equal((await output('png',[300,200]))[1][3],0);
        await close();

        await open('sample');
        const blue=[48,120,200,255];
        assert.deepEqual(await pixel(120,80),[255,0,0,255]);
        await effect('repair');
        await set('#retouch-width',46);
        await stroke([.16,.2],[.24,.2]);
        await frames();
        assert.deepEqual(await pixel(120,80,'#retouch-preview'),blue);
        await click('#retouch-compare');
        assert.equal(await page.isVisible('#retouch-preview'),false);
        await click('#retouch-compare');
        await click('#retouch-apply');
        assert.deepEqual(await pixel(120,80),blue);
        await click('#undo');
        assert.deepEqual(await pixel(120,80),[255,0,0,255]);
        await click('#redo');
        assert.deepEqual(await pixel(120,80),blue);

        for (const [name,x] of [['blur',150],['mosaic',450]]) {
            await effect(name);
            await set('#retouch-strength',16);
            await stroke([x/600-.1,.5],[x/600+.1,.75]);
            await frames();
            await click('#retouch-apply');
            const value=await pixel(x,250);
            assert.ok(value[0]>110 && value[0]<145,JSON.stringify(value));
            assert.deepEqual(await pixel(300,250),[255,255,255,255]);
        }
        await effect('adjust');
        await set('#tone-light',15);
        await set('#tone-contrast',18);
        await set('#tone-saturation',-100);
        await mode('layers');
        assert.equal(await page.getAttribute('#editor','data-studio'),'layers');
        const gray=await pixel(30,60);
        assert.equal(gray[0],gray[1]);
        assert.equal(gray[0],gray[2]);
        assert.notDeepEqual(gray,blue);
        assert.equal((await pixel(300,385))[3],0);
        console.log('OK',device,'gomme magique, avant/après, annulation, flou, mosaïque et réglages');

        await click('#layer-add-label');
        await page.fill('#layer-text','Mon entreprise');
        await page.locator('#layer-text').blur();
        assert.match(await page.textContent('#layer-list'),/Mon entreprise/);
        await set('#layer-color','#f8ca1c');
        await set('#layer-opacity',55);
        await set('#layer-scale',75);
        const initial=Number(await page.inputValue('#layer-x'));
        await stroke([.5,.5],[.6,.6]);
        assert.ok(Number(await page.inputValue('#layer-x'))>initial+50);
        await click('#layer-toggle');
        assert.equal(await page.textContent('#layer-toggle'),'Afficher');
        await click('#layer-toggle');
        await page.locator('#layer-file').setInputFiles(await image('sample'));
        await page.waitForSelector('#layer-replace');
        assert.equal(await page.locator('#layer-list button').count(),3);
        assert.equal(await page.isEnabled('#undo'),true);
        await click('#layer-down');
        assert.equal(await page.locator('#layer-list button').nth(1).getAttribute('aria-pressed'),'true');
        await click('#layer-up');
        await click('#layer-delete');
        assert.equal(await page.locator('#layer-list button').count(),2);
        await click('#undo');
        assert.equal(await page.locator('#layer-list button').count(),3);
        await click('#redo');
        await click('#layer-add-draw');
        await click('[data-swatch="#ef3349"]');
        await stroke([.2,.3],[.8,.3]);
        assert.deepEqual(await pixel(300,120,'#photo-ink'),[239,51,73,255]);
        await mode('layers');
        await click('#layer-toggle');
        assert.equal((await pixel(300,120,'#photo-ink'))[3],0);
        await click('#layer-toggle');
        await mode('format');
        await click('[data-orient=flipX]');
        await page.selectOption('#photo-ratio','1');
        await click('#photo-apply-crop');
        await page.fill('#photo-width','200');
        await click('#photo-resize');
        const [dim,alpha,red]=await output('png',[100,192],[100,60]);
        assert.deepEqual(dim,[200,200]);
        assert.equal(alpha[3],0);
        assert.ok(red[0]>175 && red[1]<105,JSON.stringify(red));
        console.log('OK',device,'calques, déplacement et ordre, dessin et transparence après miroir, recadrage et réduction');
        await close();

        await page.fill('#blank-w','5200');
        await page.fill('#blank-h','3500');
        await click('#blank-create');
        assert.match(await page.textContent('#blank-info'),/Réduisez/);
        await page.fill('#blank-w','740');
        await page.fill('#blank-h','515');
        await click('#blank-transparent');
        await click('#blank-create');
        await page.waitForSelector('#editor[data-studio=draw]');
        assert.deepEqual(await output('png',[312,206]),[[740,515],[0,0,0,0]]);
        await close();
        await click('#blank-transparent');
        await set('#blank-color','#3078c8');
        await click('#blank-create');
        await page.waitForSelector('#editor[data-studio=draw]');
        assert.deepEqual(await output('png',[312,206]),[[740,515],blue]);
        await close();
        console.log('OK',device,'toiles vierges colorées et transparentes');
        for (const [name,dimensions] of Object.entries({square:[1080,1080],portrait:[1080,1350],story:[1080,1920],wide:[1200,630]})) {
            await click('[data-social='+name+']');
            await page.waitForSelector('#editor[data-studio=layers]');
            assert.deepEqual(await size(),dimensions);
            assert.ok(await page.locator('#layer-list button').count()>=4);
            assert.ok(await page.isVisible('#layer-text'));
            if (name==='square') {
                assert.match(await page.textContent('#layer-list'),/Image/);
                await layout();
            }
            await capture(name);
            const nextTitle=name==='story' ? 'Mon voyage' : 'Atelier Prokejem';
            await page.fill('#layer-text',nextTitle);
            await page.locator('#layer-text').blur();
            assert.ok((await page.textContent('#layer-list')).includes(nextTitle));
            assert.deepEqual((await output('png'))[0],dimensions);
            await close();
        }
        console.log('OK',device,'4 modèles modifiés et téléchargés, dimensions vérifiées');
        assert.deepEqual(errors,[]);
    } catch (e) {
        console.error(device,errors,await page.locator('#feedback').textContent().catch(()=>''),await page.locator('#retouch-status').textContent().catch(()=>''));
        await capture('erreur');
        throw e;
    } finally { await page.close(); }
}

(async()=>{
    const url=new URL('/outils/modifier-photo',process.argv[2] || 'http://127.0.0.1:8000');
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const touch of [false,true]) await check(browser,url,touch,process.argv[3]);
    } finally { await browser.close(); }
})().catch(err=>{ console.error(err); process.exitCode=1; });
