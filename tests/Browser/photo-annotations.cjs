// Run with Playwright available on NODE_PATH. No files are sent to the server.
// node tests/Browser/photo-annotations.cjs http://127.0.0.1:8000 [screenshot-directory]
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
    // Do not change the user's system clipboard during the test.
    await page.addInitScript(()=>{
        Object.defineProperty(navigator,'clipboard',{value:{write:async ([item])=>{
            window.testImage=await item.getType('image/png');
        }}});
    });
    const cdp = await page.context().newCDPSession(page);
    const click = selector => touch ? page.tap(selector) : page.click(selector);
    const mode = name => click('[data-studio-mode="'+name+'"]');
    const brush = name => click('[data-brush="'+name+'"]');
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

    async function capture(name) {
        if (!screenshots) return;
        fs.mkdirSync(screenshots,{recursive:true});
        await page.evaluate(() => window.scrollTo(0,0));
        await page.locator('#editor').screenshot({path:path.join(screenshots,device+'-'+name+'.png')});
    }
    const pick=t=>click('[data-annotation='+t+']');
    const command=a=>click('#annotation-actions [data-art-action='+a+']');
    const field=k=>'[data-prop="'+k+'"]';
    const set=(s,v)=>page.locator(s).evaluate((el,val)=>{
        el.value=val;
        for(const name of ['input','change']) el.dispatchEvent(new Event(name,{bubbles:true}));
    },v);
    const sheet=async (open=true)=>{
        if(touch && (await page.getAttribute('#art-properties','aria-expanded')==='true')!==open) await click('#art-properties');
    };
    const position=key=>page.locator('[data-grip="'+key+'"]').evaluate(el=>[parseFloat(el.style.left)/100,parseFloat(el.style.top)/100]);
    const near=(a,b)=>assert.ok(a.every((v,i)=>Math.abs(v-b[i])<.016),a+' ≈ '+b);
    const fingerprint=()=>page.locator('#photo-ink').evaluate(c=>{
        const d=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
        let hash=0;
        for(let i=0;i<d.length;i+=4) if(d[i+3]) hash=Math.imul(hash,31)+d[i]+d[i+1]*256+d[i+2]+d[i+3]+i|0;
        return hash;
    });
    const paste=()=>page.evaluate(()=>{
        const data=new DataTransfer();
        data.items.add(new File([window.testImage],'Collage.png',{type:'image/png'}));
        document.body.dispatchEvent(new ClipboardEvent('paste',{clipboardData:data,bubbles:true,cancelable:true}));
    });
    try {
        const response=await page.goto(url.href,{waitUntil:'domcontentloaded',timeout:120000});
        assert.equal(response.status(),200);
        await click('#sample');
        await page.waitForSelector('#page-image canvas');
        if(!touch) {
            await pick('bubble');
            for(const width of [320,375,430,768,820,840,949,1024,1100,1170,1290,1440,1600]) {
                await page.setViewportSize({width,height:940});
                if(width<=820) await click('#art-properties');
                const bad=await page.evaluate(()=>{
                    const elements=[document.documentElement,...document.querySelectorAll('#annotation-tools,#annotation-tools button,.photo-modes,#annotation-settings,#annotation-actions,.edit-bar')];
                    return elements.filter(el=>el.clientWidth && el.scrollWidth>el.clientWidth+1)
                        .map(el=>el.id||el.className||el.textContent.trim().slice(0,20));
                });
                assert.deepEqual(bad,[],'Débordement à '+width+' px');
                if(width<=820) await click('#art-properties');
            }
            await page.setViewportSize({width:1440,height:940});
        }
        await mode('draw');
        await brush('rect');
        await stroke([.06,.14],[.55,.29]);
        const rect=await fingerprint();
        await brush('arrow');
        await stroke([.79,.24],[.59,.23]);
        await click('#brush-edit-shape');
        await stroke([.69,.235],[.68,.17]);
        near(await position('0'),[.78,.175]);
        await stroke(await position('1'),[.57,.196]);
        near(await position('1'),[.57,.196]);
        await command('remove');
        assert.equal(await fingerprint(),rect,'Le cadre voisin doit rester intact');
        await click('#undo');
        await pick('select');
        await stroke([.55,.21]);
        near(await position('nw'),[.06,.14]);
        await stroke(await position('se'),[.51,.28]);
        near(await position('se'),[.51,.28]);
        await sheet();
        await click('[data-variant=round]');
        await click('[data-art-color="#2563eb"]');
        await set(field('size'),5);
        await set(field('shadow'),7);
        await click('#art-favorite');
        await pick('rect');
        await sheet();
        await click('[data-variant=dash]');
        await click('#art-restore');
        assert.equal(await page.getAttribute('[data-variant=round]','aria-pressed'),'true');
        await pick('select');
        await stroke([.68,.18]);
        await sheet();
        await click('[data-art-color="#ed3144"]');
        await set(field('size'),7);
        const images=new Set();
        for(const style of ['open','solid','double','curve','fade','taper']) {
            await click('[data-variant='+style+']');
            images.add(await fingerprint());
        }
        assert.equal(images.size,6,'Six tracés réellement distincts');
        const tapered=await fingerprint();
        for(const pattern of ['dash','dot','solid']) {
            await click('[data-pattern='+pattern+']');
            images.add(await fingerprint());
        }
        assert.equal(images.size,8,'Tirets et points distincts sur la flèche effilée');
        assert.equal(await fingerprint(),tapered);
        await click('#art-size [data-adjust="1"]');
        assert.equal(await page.inputValue(field('size')),'8');
        await click('#art-size [data-adjust="-1"]');
        assert.equal(await fingerprint(),tapered);
        await set(field('shadow'),9);
        await sheet(false);
        await command('duplicate');
        await command('back');await command('front');
        await command('remove');
        console.log('OK',device,'formes indépendantes, poignées, flèches, favoris, ordre et duplication');
        await pick('bubble');
        await stroke([.12,.4],[.45,.52]);
        await page.fill('#art-inline','Départ de la randonnée');
        await page.keyboard.press('Enter');
        await sheet();
        assert.equal(await page.inputValue('#art-text'),'Départ de la randonnée');
        if(!touch) {
            assert.equal(await page.locator('#art-handles [data-grip]').count(),9);
            const pin=await position('pin'),corner=await position('se');
            await stroke(await position('w'),[.08,.44]);
            near(await position('pin'),pin);
            near(await position('se'),corner);
            near(await position('nw'),[.08,.4]);
            await click('#undo');
            near(await position('nw'),[.12,.4]);
            await click('#art-detach');
            const panel=page.locator('#photo-panel');
            const start=await panel.boundingBox();
            const header=await page.locator('#art-title').boundingBox();
            await page.mouse.move(header.x+8,header.y+6);
            await page.mouse.down();
            await page.mouse.move(header.x-72,header.y-34,{steps:5});
            await page.mouse.up();
            assert.ok((await panel.boundingBox()).x<start.x-60);
            await click('#art-detach');
            assert.equal(await page.getAttribute('#art-detach','aria-pressed'),'false');
        }
        const solid=await fingerprint();
        await set(field('fillOpacity'),0);
        const letters=await fingerprint();
        assert.notEqual(letters,solid);
        const at=await ink(161,338);
        assert.equal(at[3],0,'Fond transparent');
        await set(field('halo'),2);
        assert.notEqual(await fingerprint(),letters,'Texte visible sans fond');
        await click('#art-default');
        assert.equal(await fingerprint(),solid);
        assert.equal(await page.inputValue('#art-text'),'Départ de la randonnée');
        for(const style of ['plain','outline','label','round']) await click('[data-variant='+style+']');
        await set(field('font'),'round');
        await set(field('fontSize'),25);
        await set(field('align'),'center');
        await set(field('glow'),4);
        await set(field('glowColor'),'#063250');
        for(const flag of ['bold','italic','underline']) {
            await click('[data-flag='+flag+']');
            await click('[data-flag='+flag+']');
        }
        await sheet(false);
        await stroke(await position('pin'),[.21,.66]);
        near(await position('pin'),[.21,.66]);
        await stroke([.3,.46],[.3,.40]);
        near(await position('pin'),[.21,.66]);
        await command('edit');
        await page.fill('#art-inline','Le sentier du lagon');
        await page.keyboard.press('Enter');
        await pick('step');
        await stroke([.077,.4]);await stroke([.08,.72]);
        await sheet();
        assert.equal(await page.inputValue(field('number')),'2');
        await set(field('number'),4);
        await page.fill('#art-text','Arrivée');
        await sheet(false);
        await stroke([.44,.74]);
        await sheet();
        assert.equal(await page.inputValue(field('number')),'5');
        await click('#art-restart');
        await stroke([.62,.75]);
        await sheet();
        assert.equal(await page.inputValue(field('number')),'1');
        for(const style of ['pin','plain','round']) await click('[data-variant='+style+']');
        await sheet(false);
        await command('remove');
        await stroke([.44,.74]);await command('remove');
        await stroke([.08,.72]);await sheet();await set(field('number'),2);
        await pick('lens');
        await stroke([.74,.56]);
        const pin=await position('pin');
        near(pin,[.74,.56]);
        const center=async()=>{
            const a=await position('nw'),b=await position('se');
            return a.map((v,i)=>(v+b[i])/2);
        };
        await stroke(await center(),[.84,.77]);
        near(await position('pin'),pin);
        await stroke(await position('pin'),[.70,.47]);
        const before=await fingerprint();
        await sheet();
        await set(field('zoom'),3.5);
        await click('[data-variant=plain]');
        assert.notEqual(await fingerprint(),before);
        await click('[data-variant=round]');
        await sheet(false);
        await stroke(await position('se'),[.94,.915]);
        const [cx,cy]=await center();
        // Zoom and subpixel alignment may interpolate neighbouring JPEG pixels.
        const pinned=await position('pin');
        near(pinned,[.70,.47]);
        const original=await page.locator('#page-image canvas').evaluate((c,[x,y])=>
            [...c.getContext('2d').getImageData(Math.floor(x*c.width),Math.floor(y*c.height),1,1).data],pinned);
        const zoomed=await ink(Math.round(cx*1200),Math.round(cy*800));
        assert.equal(zoomed[3],255);
        assert.ok(zoomed.every((channel,i)=>Math.abs(channel-original[i])<=4),[zoomed,original].join(' / '));
        await pick('select');
        await stroke([.68,.18]);
        // Place both items around the entire title for the final preview.
        await stroke(await position('0'),[.94,.09]);
        await stroke(await position('1'),[.76,.20]);
        await stroke([.51,.21]);
        await stroke(await position('se'),[.73,.28]);
        await stroke([.85,.145]);
        await capture('atelier');
        if(!touch) {
            const arrow=await position('0');
            await page.keyboard.press('Shift+ArrowLeft');
            near(await position('0'),[arrow[0]-10/1200,arrow[1]]);
            await page.keyboard.press('Control+c');await page.keyboard.press('Control+v');
            await page.keyboard.press('Delete');
            await stroke([.85,.145]);
            await page.keyboard.press('Control+d');await page.keyboard.press('Backspace');
            const r=await page.locator('#photo-surface').boundingBox();
            await page.mouse.click(r.x+.85*r.width,r.y+.145*r.height,{button:'right'});
            await click('#art-menu [data-art-action=duplicate]');
            await command('remove');
            await page.mouse.dblclick(r.x+.30*r.width,r.y+.40*r.height);
            await page.waitForSelector('#art-inline');
            await page.keyboard.press('Escape');
        }
        console.log('OK',device,'bulle, texte, pointe, numéros, commentaire et loupe');
        // A tap just outside a comment on mobile can fall inside its resize
        // handle. It still creates a separate number, like a mouse click.
        await pick('step');
        await stroke([.29,.58]);
        await sheet();
        await page.fill('#art-text','Premier');
        await sheet(false);
        await stroke([.482,.58]);
        await sheet();
        assert.equal(await page.inputValue(field('number')),'4');
        assert.equal(await page.inputValue('#art-text'),'');
        await sheet(false);
        await click('#undo');
        await click('#undo');
        await click('#photo-copy');
        await page.waitForFunction(()=>window.testImage?.size>1000);
        await paste();
        await page.waitForSelector('#layer-replace:not([hidden])');
        await click('#layer-delete');
        await pick('polygon');
        await stroke([.44,.68]);await stroke([.58,.69]);await stroke([.60,.85]);
        await click('#art-finish');
        assert.equal(await page.locator('[data-grip]').count(),3);
        await stroke(await position('1'),[.61,.71]);
        near(await position('1'),[.61,.71]);
        await command('remove');
        for(const t of ['brace','ellipse','triangle','line','highlight']) {
            await pick(t);
            await stroke([.54,.42],[.67,.62]);
            assert.ok(await page.locator('[data-grip]').count()>=2,t);
            await sheet();
            await set(field('opacity'),67);
            if(t==='brace') for(const style of ['up','right','down','plain']) await click('[data-variant='+style+']');
            if(t==='ellipse') await click(field('fill'));
            await sheet(false);
            await command('remove');
        }
        await mode('format');
        await click('#photo-frame-settings summary');
        await set('#rim',6);await set('#rim-space',14);await set('#rim-shadow',10);await set('#rim-radius',32);
        await click('#rim-clear');
        await click('#rim-add');
        assert.deepEqual(await size(),[1280,880]);
        const bytes=await download('webp');
        assert.equal(bytes.toString('ascii',8,12),'WEBP');
        const alpha=await page.evaluate(async data=>{
            const img=new Image();
            img.src='data:image/webp;base64,'+data;
            await img.decode();
            const ctx=document.createElement('canvas').getContext('2d');
            ctx.drawImage(img,0,0);
            return ctx.getImageData(0,0,1,1).data[3];
        },bytes.toString('base64'));
        assert.equal(alpha,0);
        await click('#undo');
        assert.deepEqual(await size(),[1200,800]);
        await click('#photo-band-settings summary');
        await stroke([.03,.12],[.4,.28]);
        await click('#band-remove');
        assert.deepEqual(await size(),[1200,800],'Une bande ne doit pas mutiler un objet');
        await stroke([.2,.95],[.81,.98]);
        assert.ok(await page.isVisible('#photo-band'));
        assert.equal(await page.isVisible('#photo-box'),false);
        await click('#band-remove');
        const reduced=await size();
        assert.ok(reduced[1]<800 && reduced[1]>755);
        await click('#undo');
        await set('#band-axis','x');
        await stroke([.968,.1],[.99,.5]);
        await click('#band-remove');
        const cut=await size();
        assert.ok(cut[0]<1200 && cut[0]>1160,'Bande verticale étroite '+cut);
        await click('#undo');
        await click('#band-close');
        await page.waitForSelector('#photo-box');
        await mode('annotate');
        await pick('select');
        await capture('resultat');
        const chooser=page.waitForEvent('filechooser');
        await click('#photo-open');
        const png=await page.evaluate(async()=>Array.from(new Uint8Array(await window.testImage.arrayBuffer())));
        await (await chooser).setFiles({name:'Copie.png',mimeType:'image/png',buffer:Buffer.from(png)});
        await page.waitForFunction(()=>document.querySelector('#filename').textContent==='Copie.png');
        await click('#close');
        await paste();
        await page.waitForSelector('#editor:not([hidden])');
        assert.deepEqual(await size(),[1200,800]);
        assert.deepEqual(errors,[]);
        console.log('OK',device,'polygone et autres formes, bordure, bande, collage et transparence WebP');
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
