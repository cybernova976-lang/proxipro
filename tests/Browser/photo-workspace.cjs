// Run with Playwright available on NODE_PATH. No files are sent to the server.
// node tests/Browser/photo-workspace.cjs http://127.0.0.1:8000 [screenshot-directory]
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
    async function capture(name) {
        if (!screenshots) return;
        fs.mkdirSync(screenshots,{recursive:true});
        await page.evaluate(() => window.scrollTo(0,0));
        await page.locator('#editor').screenshot({path:path.join(screenshots,device+'-'+name+'.png')});
    }
    const pick=t=>click('[data-annotation='+t+']');
    const set=(s,v)=>page.locator(s).evaluate((el,val)=>{
        el.value=val;
        for(const name of ['input','change']) el.dispatchEvent(new Event(name,{bubbles:true}));
    },v);
    const sheet=async()=>{if(touch) await click('#art-properties');};
    const position=key=>page.locator('[data-grip="'+key+'"]:visible').evaluate(el=>[parseFloat(el.style.left)/100,parseFloat(el.style.top)/100]);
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
        if(screenshots) fs.mkdirSync(screenshots,{recursive:true});
        const shot=async label=>{
            if(screenshots) await page.screenshot({path:path.join(screenshots,device+'-'+label+'.png')});
        };
        await pick('rect');
        await stroke([.06,.14],[.72,.28]);
        await pick('rect');
        await stroke([.16,.77],[.64,.9]);
        const guides='#photo-guides i';
        await stroke([.35,.77],[.253,.77],async()=>{
            assert.ok(await page.locator(guides).count()>0,'magnétisme');
            await shot('guides');
        });
        assert.equal(await page.locator(guides).count(),0);
        const first=await position('nw');
        assert.ok(Math.abs(first[0]-.06)<.005,String(first));
        await click('#photo-magnet');
        await stroke([.24,.77],[.243,.74],async()=>assert.equal(await page.locator(guides).count(),0));
        await click('#undo');
        await click('#photo-magnet');
        await click('#art-multi');
        await stroke([.38,.14]);
        assert.equal(await page.locator('#set-handles .set-part').count(),2);
        await click('#art-group');
        assert.equal(await page.textContent('#art-group'),'Dissocier');
        await capture('groupe');
        const original=await fingerprint(),a=await position('nw');
        await stroke([.37,.14],[.43,.17]);
        const b=await position('nw');
        assert.ok(b[0]>a[0]+.04,'déplacement groupé '+b);
        await click('#undo');
        assert.equal(await fingerprint(),original);
        await click('#redo');
        const prev=await position('se');
        await stroke(prev,[prev[0]-.1,prev[1]-.12]);
        assert.ok((await position('se'))[0]<prev[0]-.05,'redimensionnement');
        await sheet();
        await click('[data-arrange="x-0.5"]');
        if(touch) await click('#art-done');
        await click('#annotation-actions [data-art-action=duplicate]');
        assert.equal(await page.locator('#set-handles .set-part').count(),2);
        await click('#annotation-actions [data-art-action=remove]');
        await pick('select');
        const at=await page.locator('#photo-ink').evaluate(c=>{
            const d=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            for(let i=3;i<d.length;i+=4) if(d[i]>180) return [(Math.floor(i/4)%c.width+4)/c.width,(Math.floor(i/4/c.width)+1)/c.height];
        });
        await stroke(at);
        assert.equal(await page.textContent('#art-group'),'Dissocier');
        await click('#art-group');
        assert.equal(await page.textContent('#art-group'),'Grouper');
        await pick('select');
        await stroke(at);
        assert.equal(await page.locator('#set-handles .set-part').count(),0);
        console.log('OK',device,'aimant, guides, sélection, groupe, redimensionnement, alignement, annulation et dissociation');
        await click('#close');
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        await pick('rect');
        await stroke([.05,.13],[.74,.29]);
        await pick('arrow');
        await stroke([.85,.56],[.74,.25]);
        await pick('step');
        await stroke([.88,.59]);
        const before=await fingerprint();
        await click('#photo-full');
        await page.waitForSelector('#editor.immersive');
        await frame();
        const native=await page.evaluate(()=>!!document.fullscreenElement);
        for(const [toggle,target] of [['rail','#annotation-tools'],['panel','#photo-panel']]) {
            const visible=await page.isVisible(target);
            await click('#workspace-'+toggle);
            await frame();
            assert.notEqual(await page.isVisible(target),visible,target);
        }
        await page.waitForTimeout(300);
        await shot('studio');
        await click('#workspace-focus');
        await frame();
        assert.ok(await page.isHidden('.photo-modes'));
        const box=await page.locator('#scroll').boundingBox();
        assert.ok(box.height>480 && box.width>300,JSON.stringify(box));
        await page.waitForTimeout(300);
        await shot('seule');
        await click('#workspace-focus');
        await click('#photo-full');
        await page.waitForSelector('#editor:not(.immersive)');
        await page.waitForFunction(()=>!document.fullscreenElement);
        assert.equal(await fingerprint(),before);
        await page.evaluate(()=>Object.defineProperty(document,'fullscreenEnabled',{value:false,configurable:true}));
        await click('#photo-full');
        await page.waitForSelector('#editor.immersive');
        await page.keyboard.press('Escape');
        await page.waitForSelector('#editor:not(.immersive)');
        console.log('OK',device,'plein écran, panneaux, mode compact et repli, natif',native);
        await click('#close');
        const sample=await page.evaluate(()=>{
            const c=document.createElement('canvas');
            c.width=960;c.height=640;
            const ctx=c.getContext('2d');
            for(let x=0;x<960;x+=4) {
                ctx.fillStyle=x%16===0?'#394870':'#cad8f2';
                ctx.fillRect(x,0,4,640);
            }
            ctx.fillStyle='#fe1548';ctx.fillRect(554,298,44,44);
            return c.toDataURL().split(',')[1];
        });
        await page.setInputFiles('#document-file',{name:'Texture.png',mimeType:'image/png',buffer:Buffer.from(sample,'base64')});
        await page.waitForSelector('#editor:not([hidden]) #page-image canvas');
        await mode('retouch');
        await click('[data-effect=repair]');
        await set('#retouch-width',90);
        const pixel=(s,x,y)=>page.locator(s).evaluate((c,[x,y])=>Array.from(c.getContext('2d').getImageData(x,y,1,1).data),[x,y]);
        const originalColor=await pixel('#page-image canvas',576,320);
        await click('#repair-pick');
        await stroke([.3,.5]);
        assert.ok(await page.isVisible('#repair-marker'));
        await stroke([.6,.5]);
        await page.waitForSelector('#retouch-apply:enabled');
        const repaired=await pixel('#retouch-preview',576,320);
        assert.notDeepEqual(repaired,originalColor);
        await set('#retouch-width',24);
        await click('#repair-restore');
        await stroke([.6,.5]);
        await frame();
        assert.deepEqual(await pixel('#retouch-preview',576,320),originalColor);
        await click('#retouch-back');
        await frame();
        assert.deepEqual(await pixel('#retouch-preview',576,320),repaired);
        await click('#retouch-apply');
        assert.deepEqual(await pixel('#page-image canvas',576,320),repaired);
        const [file]=await Promise.all([page.waitForEvent('download'),click('#download')]);
        const exported=fs.readFileSync(await file.path());
        assert.equal(exported.readUInt32BE(16),960);
        const decoded=await page.evaluate(async data=>{
            const img=new Image();
            img.src='data:image/png;base64,'+data;await img.decode();
            const ctx=document.createElement('canvas').getContext('2d');
            ctx.drawImage(img,-576,-320);
            return Array.from(ctx.getImageData(0,0,1,1).data);
        },exported.toString('base64'));
        assert.deepEqual(decoded,repaired);
        await click('#undo');
        assert.deepEqual(await pixel('#page-image canvas',576,320),originalColor);
        await set('#retouch-width',90);
        await stroke([.6,.5]);
        await page.waitForSelector('#retouch-apply:enabled');
        await click('#retouch-apply');
        assert.notDeepEqual(await pixel('#page-image canvas',576,320),originalColor);
        assert.deepEqual(errors,[]);
        console.log('OK',device,'gomme automatique, source, restauration, contrôle des pixels PNG, annulation');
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
