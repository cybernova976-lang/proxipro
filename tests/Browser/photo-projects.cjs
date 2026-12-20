// node tests/Browser/photo-projects.cjs http://127.0.0.1:8147 [screenshots]
// Default: read-only guest checks. Set PHOTO_QA_LOGIN and PHOTO_QA_PASSWORD for
// disposable local fixtures only (one provider per device with an active ad).
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {chromium}=require('playwright');
const origin=new URL(process.argv[2]).origin;
const output=process.argv[3];
const local=!!process.env.PHOTO_QA_LOGIN && new URL(origin).hostname==='127.0.0.1';
if (output) fs.mkdirSync(output,{recursive:true});

async function check(browser,touch) {
    const device=touch ? 'mobile' : 'ordinateur';
    const page=await browser.newPage({viewport:touch ? {width:375,height:844} : {width:1440,height:940},
        isMobile:touch,hasTouch:touch,locale:'fr-FR',serviceWorkers:'block'});
    page.setDefaultTimeout(22000);
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    page.on('dialog',d=>d.accept());
    page.on('response',async r=>{
        if (r.url().includes('/pro/creations') && r.status()>=400 && r.status()!==401) {
            errors.push([r.url(),r.status(),(await r.text().catch(()=>'')).slice(0,200)]);
        }
    });
    await page.route('**/*',route=>{
        const req=route.request();
        if (new URL(req.url()).origin!==origin || req.url().endsWith('/usage/outils')) return route.abort();
        if (req.method()!=='GET' && (!local || !req.url().includes('/pro/creations'))) {
            if (req.url().includes('/pro/creations')) errors.push('Envoi inattendu');
            return route.abort();
        }
        return route.continue();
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
    const capture=async (name,selector)=>{
        if (!output) return;
        const options={path:path.join(output,device+'-'+name+'.png'),animations:'disabled'};
        await (selector ? page.locator(selector) : page).screenshot(options);
    };
    const set=(selector,value)=>page.locator(selector).evaluate((el,v)=>{
        el.value=v;
        for (const event of ['input','change']) el.dispatchEvent(new Event(event,{bubbles:true}));
    },value);
    const layout=async()=>{
        const overflow=await page.evaluate(()=>[document.documentElement,document.querySelector('#project-dialog[open]')]
            .filter(Boolean).map(el=>el.scrollWidth-el.clientWidth));
        assert.ok(overflow.every(value=>value<=2),'Débordement '+overflow.join(','));
    };
    const fingerprint=()=>page.evaluate(()=>['#photo-ink','#page-image canvas'].map(selector=>{
        const c=document.querySelector(selector);
        const data=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
        return data.reduce((sum,n)=>Math.imul(sum,31)+n|0,0);
    }));
    async function login() {
        const api=page.context().request;
        const response=await api.get(origin+'/login');
        const csrf=(await response.text()).match(/name="_token"\s+value="([^"]+)"/)?.[1];
        assert.ok(csrf,'Jeton de connexion manquant');
        const auth=await api.post(origin+'/login',{maxRedirects:0,form:{_token:csrf,
            email:process.env.PHOTO_QA_LOGIN.replace('{device}',device),password:process.env.PHOTO_QA_PASSWORD}});
        assert.equal(auth.status(),302,'Connexion locale');
        assert.ok(!auth.headers().location.includes('/login'),'Accès compte de test');
    }
    const done=async()=>{
        await click('#project-confirm');
        await page.waitForSelector('#project-done');
    };
    try {
        await page.goto(origin+'/outils/modifier-photo',{waitUntil:'domcontentloaded'});
        await click('[data-social=square]:enabled');
        await page.waitForSelector('#editor[data-studio=layers]');
        await set('#layer-text','Atelier Indigo');
        await set('#layer-scale',85);
        await set('#layer-opacity',76);
        await click('#layer-down');
        await click('#layer-add-label');
        await set('#layer-text','Brouillon privé');
        await click('#layer-toggle');
        await click('#layer-add-draw');
        await set('#paint-color','#ffb538');
        await stroke([.07,.839],[.22,.839]);
        await click('[data-annotation=arrow]');
        await stroke([.22,.32],[.41,.2]);
        if(touch) await click('#art-properties');
        await click('[data-prop=gradient]');
        await set('[data-prop=endColor]','#f9b132');
        if(touch) await click('#art-properties');
        await click('[data-annotation=bubble]');
        await stroke([.56,.36],[.9,.51]);
        await page.fill('#art-inline','Votre projet');
        await click('[data-annotation=step]');
        await stroke([.17,.54]);
        await click('[data-annotation=lens]');
        await stroke([.54,.72]);
        await click('#art-multi');
        await stroke([.17,.54]);
        await click('#art-group');
        assert.equal(await page.textContent('#art-group'),'Dissocier');
        await mode('layers');
        const stack=await page.locator('#layer-list button').allTextContents();
        assert.ok(stack.some(row=>row.startsWith('Masqué') && row.includes('privé')));
        assert.ok(stack.some(row=>row.startsWith('Image')));
        const pixels=await fingerprint();
        await layout();
        await click('#save-project');
        await page.waitForSelector('#project-account');
        await layout();
        const ratio=await page.locator('#project-preview').evaluate(c=>c.clientWidth/c.clientHeight);
        assert.ok(Math.abs(ratio-1)<.01,'Aperçu déformé');
        await capture('connexion','#project-dialog');
        console.log('OK',device,'éditeur et connexion sans envoi du projet');
        if (!local) {
            await click('#project-close');
            await click('#publish-project');
            await page.waitForSelector('#project-account');
            assert.deepEqual(await fingerprint(),pixels);
            assert.deepEqual(errors,[]);
            return;
        }
        await login();
        await click('#project-refresh');
        await page.waitForSelector('#project-form');
        const projectName='Atelier Indigo · Publication carrée';
        await page.fill('#project-name',projectName);
        await layout();
        await capture('enregistrement','#project-dialog');
        await done();
        const hash=new URL(page.url()).hash;
        assert.match(hash,/^#creation-\d+$/);
        await click('#project-view');
        await page.waitForSelector('.studio-library');
        await page.locator('.creation-thumb img').first().evaluate(img=>img.decode());
        await layout();
        await capture('espace');
        await click('.creation-actions a[href$="'+hash+'"]');
        await page.waitForSelector('#editor[data-studio=layers]');
        assert.deepEqual(await size(),[1080,1080]);
        assert.deepEqual(await page.locator('#layer-list button').allTextContents(),stack);
        assert.deepEqual(await fingerprint(),pixels);
        await page.locator('#layer-list button').filter({hasText:'Loupe'}).click();
        await click('#layer-annotate');
        assert.equal(await page.textContent('#art-group'),'Dissocier');
        assert.equal(await page.locator('#set-handles .set-part').count(),2);
        await mode('layers');
        await page.locator('#layer-list button').filter({hasText:'Bulle'}).click();
        await click('#layer-annotate');
        if(touch) await click('#art-properties');
        assert.equal(await page.inputValue('#art-text'),'Votre projet');
        await page.fill('#art-text','Bulle modifiée');
        assert.notDeepEqual(await fingerprint(),pixels);
        await click('#undo');
        assert.deepEqual(await fingerprint(),pixels);
        await mode('layers');
        await page.locator('#layer-list button').filter({hasText:'Atelier Indigo'}).click();
        assert.equal(await page.inputValue('#layer-scale'),'85');
        assert.equal(await page.inputValue('#layer-opacity'),'76');
        await set('#layer-text','Atelier Océan');
        assert.notDeepEqual(await fingerprint(),pixels);
        await click('#undo');
        assert.deepEqual(await fingerprint(),pixels);
        await click('#redo');
        const revised=await fingerprint();
        await layout();
        await capture('calques');
        console.log('OK',device,'calques rouverts, pixels identiques, ordre, texte, visibilité, opacité, annulation');
        await click('#publish-project');
        await page.waitForSelector('#project-form');
        assert.equal(await page.inputValue('#project-target'),'profile');
        await page.fill('#project-caption','Rénovation · Atelier Océan');
        await layout();
        await capture('publication','#project-dialog');
        await done();
        const profile=await page.getAttribute('#project-view','href');
        assert.ok(profile.includes('#profile-realizations'));
        const profileHTML=await (await page.context().request.get(profile)).text();
        assert.ok(profileHTML.includes('Atelier Océan'),'Réalisation absente du profil public');
        assert.ok(!profileHTML.includes('Brouillon privé'));
        await click('#project-continue');
        await page.reload({waitUntil:'domcontentloaded'});
        await page.waitForSelector('#editor[data-studio=layers]');
        assert.deepEqual(await fingerprint(),revised);
        await click('#publish-project');
        await page.waitForSelector('#project-form');
        const option=page.locator('#project-target option[value^="ad:"]').first();
        await page.selectOption('#project-target',await option.getAttribute('value'));
        await layout();
        await capture('annonce','#project-dialog');
        await done();
        const ad=await page.getAttribute('#project-view','href');
        const adResponse=await page.context().request.get(ad);
        assert.equal(adResponse.status(),200);
        const adHTML=await adResponse.text();
        assert.ok(adHTML.includes('ads/') && !adHTML.includes('Brouillon privé'));
        console.log('OK',device,'publication profil et annonce sur compte fictif');
        await page.goto(origin+'/pro/creations',{waitUntil:'domcontentloaded'});
        await click('.creation-actions a[href$="'+hash.replace('creation-','publier-')+'"]');
        await page.waitForSelector('#project-form');
        await page.selectOption('#project-target','new:offre');
        await click('#project-confirm');
        await page.waitForSelector('#creation-attached',{state:'attached'});
        assert.equal(await page.inputValue('[name=photo_revision]'),'2');
        assert.equal(await page.locator('[name=service_type_choice]:checked').inputValue(),'offre');
        await page.locator('#creation-attached img').evaluate(img=>img.decode());
        await capture('formulaire');
        await click('#detach-creation:enabled');
        assert.equal(await page.locator('[name=photo_project]').count(),0);
        console.log('OK',device,'nouvelle annonce préremplie, visuel retiré avant validation');
        assert.deepEqual(errors,[]);
    } catch (error) {
        console.error(device,page.url(),errors,await page.locator('#project-status,#notice,#feedback').allTextContents().catch(()=>[]));
        await capture('erreur').catch(()=>{});
        throw error;
    } finally { await page.close(); }
}

(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const touch of [true,false]) await check(browser,touch);
    } finally { await browser.close(); }
})().catch(err=>{console.error(err);process.exitCode=1;});
