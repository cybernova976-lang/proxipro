// Run with Playwright available on NODE_PATH. No files are sent to the server.
// node tests/Browser/photo-precision.cjs http://127.0.0.1:8000 [screenshot-directory]
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

async function check(browser, url, touch, screenshots) {
    const page = await browser.newPage({viewport:touch ? {width:375,height:844} : {width:1440,height:940},
        hasTouch:touch, isMobile:touch, serviceWorkers:'block', locale:'fr-FR'});
    const device = touch ? 'mobile' : 'ordinateur';
    const errors = [];
    page.setDefaultTimeout(20000);
    page.on('pageerror', e => errors.push(e.message));
    page.on('dialog',d=>d.accept());
    await page.route('**/*',route=>{
        const req=route.request();
        if(req.method()==='GET' && new URL(req.url()).origin===url.origin) return route.continue();
        if(req.method()!=='GET' && !req.url().endsWith('/usage/outils')) errors.push(req.method()+' '+req.url());
        return route.abort();
    });
    const cdp = await page.context().newCDPSession(page);
    const click = selector => touch ? page.tap(selector) : page.click(selector);
    const mode = name => click('[data-studio-mode="'+name+'"]');
    const size = () => page.locator('#page-image canvas').evaluate(c => [c.width,c.height]);
    const ink = (x,y) => page.locator('#photo-ink').evaluate((c,[x,y]) =>
        Array.from(c.getContext('2d').getImageData(x,y,1,1).data),[x,y]);
    async function capture(name) {
        if (!screenshots) return;
        fs.mkdirSync(screenshots,{recursive:true});
        await page.evaluate(() => window.scrollTo(0,0));
        await page.locator('#editor').screenshot({path:path.join(screenshots,device+'-'+name+'.png')});
    }
    const pick=t=>click('[data-annotation='+t+']');
    const field=k=>'[data-prop="'+k+'"]';
    const set=(s,v)=>page.locator(s).evaluate((el,val)=>{
        el.value=val;
        for(const name of ['input','change']) el.dispatchEvent(new Event(name,{bubbles:true}));
    },v);
    const sheet=async()=>{if(touch) await click('#art-properties');};
    const position=key=>page.locator('[data-grip="'+key+'"]').evaluate(el=>[parseFloat(el.style.left)/100,parseFloat(el.style.top)/100]);
    const fingerprint=()=>page.locator('#photo-ink').evaluate(c=>{
        const d=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
        let hash=0;
        for(let i=0;i<d.length;i+=4) if(d[i+3]) hash=Math.imul(hash,31)+d[i]+d[i+1]*256+d[i+2]+d[i+3]+i|0;
        return hash;
    });
    const frame=()=>page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(()=>r()))));
    async function coords() {
        await page.locator('#scroll').evaluate(el=>el.scrollIntoView({block:'center'}));
        const box=await page.locator('#photo-surface').boundingBox();
        return ([x,y],id=1)=>({id,x:box.x+x*box.width,y:box.y+y*box.height});
    }
    const finger=(type,...touchPoints)=>cdp.send('Input.dispatchTouchEvent',{type,touchPoints});
    async function stroke(from,to,moving) {
        const at=await coords(),start=at(from);
        if(touch) await finger('touchStart',start);
        else { await page.mouse.move(start.x,start.y); await page.mouse.down(); }
        if(to) {
            const end=at(to);
            if(touch) await finger('touchMove',end);
            else await page.mouse.move(end.x,end.y,{steps:4});
            if(moving) {await frame();await moving();}
        }
        if(touch) await finger('touchEnd');
        else await page.mouse.up();
        await frame();
    }
    try {
        const response=await page.goto(url.href,{waitUntil:'domcontentloaded',timeout:120000});
        assert.equal(response.status(),200);
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        const [w,h]=await size();
        await pick('rect');
        await stroke([.038,.13],[.74,.292]);
        await sheet();
        await set('#art-value-focus',55);
        await click(field('gradient'));
        await set(field('endColor'),'#f9b132');
        assert.ok((await ink(8,8))[3]>110,'extérieur assombri');
        assert.equal((await ink(Math.round(w*.4),Math.round(h*.2)))[3],0,'intérieur intact');
        const x=(await position('nw'))[0];
        let delta=0;
        for(const step of [1,5,10]) {
            await page.selectOption('#art-increment',String(step));
            await click('[data-nudge="1,0"]');
            delta+=step;
            assert.ok(Math.abs(((await position('nw'))[0]-x)*w-delta)<.01,'déplacement '+delta);
        }
        if(touch) {
            const view=await page.locator('#scroll').boundingBox();
            const panel=await page.locator('.inspector').boundingBox();
            assert.ok(panel.y>=view.y+view.height-1 && view.y>=0,'le panneau doit laisser la photo visible');
            await page.screenshot({path:screenshots?path.join(screenshots,'mobile-style.png'):undefined});
            await click('#art-done');
        } else await capture('cadre');
        await stroke(await position('se'),[.81,.32],async()=>{
            if(touch) assert.ok(await page.isVisible('#photo-precision'),'loupe de précision');
        });
        assert.ok(!await page.isVisible('#photo-precision'));
        if(touch) {
            const before=await fingerprint(), at=await coords();
            await finger('touchStart',at([.36,.41]));
            await finger('touchStart',at([.36,.41]),at([.64,.41],2));
            await finger('touchMove',at([.24,.49]),at([.76,.49],2));
            await finger('touchEnd');
            await frame();
            assert.ok(parseInt(await page.textContent('#fit'))>155,'zoom à deux doigts');
            assert.equal(await fingerprint(),before,'aucun tracé accidentel pendant le zoom');
        } else {
            for(let i=0;i<28;i++) await click('#plus');
            assert.equal(parseInt(await page.textContent('#fit')),800);
        }
        await click('#fit');
        assert.equal(parseInt(await page.textContent('#fit')),100);
        console.log('OK',device,'zoom, précision, dégradé et mise en évidence');
        await click('#close');
        const workshop=await page.evaluate(async data=>{
            const image=new Image();
            image.src='data:image/webp;base64,'+data;
            await image.decode();
            const c=document.createElement('canvas');
            c.width=image.naturalWidth;
            c.height=image.naturalHeight;
            c.getContext('2d').drawImage(image,0,0);
            return c.toDataURL('image/jpeg',.95).split(',')[1];
        },fs.readFileSync('public/images/home/artisan-maison-1200.webp','base64'));
        await page.setInputFiles('#document-file',{
            name:'Atelier.jpg',mimeType:'image/jpeg',buffer:Buffer.from(workshop,'base64'),
        });
        await page.waitForSelector('#editor:not([hidden]) #page-image canvas');
        await mode('retouch');
        await click('[data-effect=adjust]');
        const pixels=()=>page.locator('#retouch-preview').evaluate(c=>{
            const d=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            let hash=0;
            for(let i=0;i<d.length;i+=101) hash=Math.imul(hash,31)+d[i]|0;
            return hash;
        });
        const hashes=new Set();
        for(const style of ['clear','sun','ocean','print','film','night']) {
            await click('[data-look='+style+']');
            await frame();
            hashes.add(await pixels());
        }
        assert.equal(hashes.size,6);
        if(touch && screenshots) await page.screenshot({path:path.join(screenshots,'mobile-reglages.png')});
        await capture('styles');
        await set('#look-strength',50);
        await frame();
        assert.ok(!hashes.has(await pixels()));
        for(const key of ['warmth','shadows','highlights','vignette','sharp']) await set('#tone-'+key,22);
        await click('#retouch-compare');
        assert.ok(!await page.isVisible('#retouch-preview'));
        await click('#retouch-compare');
        await click('[data-look=print]');
        await click('#retouch-apply');
        const color=()=>page.locator('#page-image canvas').evaluate(c=>Array.from(c.getContext('2d').getImageData(60,65,1,1).data));
        const gray=await color();
        assert.equal(gray[0],gray[1]);
        assert.equal(gray[0],gray[2]);
        await click('#undo');
        assert.notDeepEqual(await color(),gray);
        await click('#close');
        console.log('OK',device,'6 effets distincts, intensité, réglages, avant/après et annulation');
        await page.check('#photo-hd');
        const bytes=await page.evaluate(()=>{
            const c=document.createElement('canvas');
            c.width=4000;c.height=3000;
            const ctx=c.getContext('2d');
            ctx.fillStyle='#cee7ff';ctx.fillRect(0,0,4000,3000);
            ctx.fillStyle='#164375';ctx.fillRect(800,800,2300,1400);
            return c.toDataURL('image/jpeg').split(',')[1];
        });
        await page.setInputFiles('#document-file',{name:'HD.jpg',mimeType:'image/jpeg',buffer:Buffer.from(bytes,'base64')});
        await page.waitForSelector('#editor:not([hidden]) #page-image canvas');
        assert.deepEqual(await size(),[4000,3000]);
        await pick('arrow');
        await stroke([.13,.14],[.41,.4],async()=>{
            const proxy=await page.locator('#photo-preview').evaluate(c=>[c.width,c.hidden]);
            assert.ok(proxy[0]>0 && proxy[0]<=1800 && !proxy[1],'aperçu allégé '+proxy);
        });
        assert.ok(await page.isHidden('#photo-preview'));
        assert.equal(await page.locator('#photo-ink').evaluate(c=>c.width),4000);
        await pick('step');
        for(let i=0;i<5;i++) await stroke([.15+i*.16,.66]);
        await mode('layers');
        await page.fill('#layer-search','etape');
        assert.equal(await page.locator('#layer-list button:visible').count(),5);
        await page.fill('#layer-search','aucune');
        assert.ok(await page.isVisible('#layer-empty'));
        await page.fill('#layer-search','');
        assert.ok(await page.locator('#layer-list button:visible').count()>=6);
        await page.selectOption('#photo-format','png');
        const [file]=await Promise.all([page.waitForEvent('download',{timeout:60000}),click('#download')]);
        const png=fs.readFileSync(await file.path());
        assert.deepEqual([png.readUInt32BE(16),png.readUInt32BE(20)],[4000,3000]);
        assert.deepEqual(errors,[]);
        console.log('OK',device,'photo 12 Mpx, aperçu allégé, recherche de calques, export PNG 4000 × 3000');
    } catch(e) {
        console.error(device,errors,await page.textContent('#feedback'));
        await capture('erreur').catch(()=>{});
        throw e;
    } finally { await page.close(); }
}

(async () => {
    const url = new URL('/outils/modifier-photo',process.argv[2] || 'http://127.0.0.1:8000');
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const touch of [false,true]) await check(browser,url,touch,process.argv[3]);
    } finally { await browser.close(); }
})().catch(err => {console.error(err); process.exitCode = 1;});
