// Exercises controls in sequence. Only same-origin GET requests are allowed.
// node tests/Browser/photo-controls.cjs http://127.0.0.1:8147 [screenshots]
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
const origin=new URL(process.argv[2]).origin;
const output=process.argv[3];

async function run(browser,touch) {
    const device=touch?'mobile':'bureau',errors=[];
    const page=await browser.newPage({viewport:touch ? {width:390,height:844} : {width:1550,height:940},
        locale:'fr-FR',hasTouch:touch,isMobile:touch,serviceWorkers:'block'});
    page.setDefaultTimeout(18000);
    page.on('pageerror',err=>errors.push(err.message));
    page.on('dialog',d=>d.accept());
    await page.route('**/*',r=>new URL(r.request().url()).origin===origin && r.request().method()==='GET' ?
        r.continue() : r.abort());
    const cdp = await page.context().newCDPSession(page);
    const click = selector => touch ? page.tap(selector) : page.click(selector);
    const mode = name => click('[data-studio-mode="'+name+'"]');
    const size = () => page.locator('#page-image canvas').evaluate(c => [c.width,c.height]);
    async function stroke(selector,...points) {
        const target = page.locator(selector);
        await page.locator(selector==='#drawing'?selector:'#scroll').evaluate(el => el.scrollIntoView({block:'center'}));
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
    const draw=(...points)=>stroke('#photo-surface',...points);
    const onPhoto=(...points)=>stroke('#page-image canvas',...points);
    const brush=name=>click('[data-brush="'+name+'"]');
    const capture=async name=>{
        if(output) await page.screenshot({path:output+'/'+device+'-'+name+'.png'});
    };
    const frames=()=>page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(()=>r()))));
    async function set(selector,value) {
        await page.locator(selector).evaluate((el,val)=>{
            el.value=val;
            for(const type of ['input','change']) el.dispatchEvent(new Event(type,{bubbles:true}));
        },value);
        await frames();
    }
    const pixel=(x,y)=>page.locator('#photo-ink').evaluate((c,[x,y])=>[...c.getContext('2d').getImageData(x,y,1,1).data],[x,y]);
    async function pick(selector,color,poster=false) {
        const png=await page.evaluate(([ink,large])=>{
            const c=document.createElement('canvas');
            c.width=large?800:140;
            c.height=large?480:90;
            const ctx=c.getContext('2d');
            ctx.fillStyle=ink;
            ctx.fillRect(0,0,c.width,c.height);
            if(large) {
                ctx.fillStyle='#202429';
                ctx.font='bold 34px Arial';
                ctx.fillText('Atelier Indigo',40,65);
                ctx.fillText('Peinture et sols',40,124);
            }
            return c.toDataURL();
        },[color,poster]);
        const [dialog]=await Promise.all([page.waitForEvent('filechooser'),click(selector)]);
        await dialog.setFiles({name:'exemple.png',mimeType:'image/png',buffer:Buffer.from(png.split(',')[1],'base64')});
    }
    try {
        await page.goto(origin+'/outils/modifier-photo',{waitUntil:'domcontentloaded'});
        await pick('#browse','#ffffff',true);
        await page.waitForSelector('#editor[data-studio=text]');
        assert.deepEqual(await size(),[800,480]);
        await click('#toggle-regions');
        assert.equal(await page.getAttribute('#toggle-regions','aria-pressed'),'true');
        await click('#toggle-regions');
        await click('#handwriting');
        await onPhoto([.034,.047],[.39,.16]);
        assert.equal(await page.inputValue('#kind'),'handwriting');
        await click('#cancel');
        await click('#graphic');
        await onPhoto([.06,.5],[.27,.68]);
        await click('#image-text');
        assert.equal(await page.getAttribute('#region','aria-pressed'),'true');
        await onPhoto([.035,.051],[.36,.16]);
        assert.equal(await page.inputValue('#kind'),'print');
        await click('#cancel');
        await click('#graphic');
        await onPhoto([.06,.5],[.27,.68]);
        await click('#draw');
        await stroke('#drawing',[.3,.32],[.56,.52]);
        assert.ok(await page.isEnabled('#apply'));
        await click('#clear-drawing');
        assert.ok(await page.isDisabled('#apply'));
        await click('#draw');
        await pick('#picture','#147fd1');
        await page.waitForSelector('#apply:enabled');
        await click('#move');
        await onPhoto([.17,.58],[.62,.65]);
        await click('#apply');
        assert.ok(await page.isVisible('#history button'));
        await click('#undo');
        await click('#add');
        await onPhoto([.15,.42]);
        await page.fill('#text','Essai');
        await page.selectOption('#family','serif');
        await page.fill('#size','18');
        await click('#bold');
        await click('#italic');
        await set('#ink','#cc2040');
        await set('#texture',80);
        await click('#texture-auto');
        assert.equal(await page.inputValue('#texture'),'100');
        await click('#apply');
        await click('#history button');
        assert.equal(await page.inputValue('#text'),'Essai');
        assert.equal(await page.getAttribute('#italic','aria-pressed'),'true');
        await click('#remove');
        assert.equal(await page.locator('#history button').count(),0);
        await click('#region');
        await onPhoto([.03,.044],[.374,.16]);
        await click('#erase');
        await set('#paper','#ffffff');
        if(await page.isVisible('#review-check')) await click('#review-check');
        await click('#apply');
        await click('#undo');
        console.log('OK',device,'ouverture, zones, manuscrit, image, tracé, remplacement, déplacement, ajout, style, effacement');
        await mode('draw');
        await brush('eraser');
        assert.match(await page.textContent('#instruction'),/Aucun dessin/);
        await click('#repair-photo');
        assert.equal(await page.getAttribute('button[data-effect=repair]','aria-pressed'),'true');
        await mode('draw');
        await brush('pen');
        const colors=await page.locator('[data-swatch]').evaluateAll(els=>els.map(el=>el.dataset.swatch));
        assert.equal(colors.length,14);
        for(const color of colors) {
            await click('[data-swatch="'+color+'"]');
            assert.equal(await page.inputValue('#paint-color'),color);
        }
        await brush('pan');
        assert.equal(await page.textContent('#fit'),'150 %');
        await draw([.72,.5],[.45,.5]);
        assert.ok(await page.locator('#scroll').evaluate(el=>el.scrollLeft>0));
        await click('#minus');
        assert.equal(await page.textContent('#fit'),'125 %');
        await click('#fit');
        await brush('pen');
        await set('#paint-width',24);
        await set('#paint-opacity',100);
        await set('#paint-color','#007733');
        // A click without a drag must leave one round mark, including on touch.
        for(const tool of ['pen','brush','marker']) {
            await brush(tool);
            await set('#paint-width',24);
            await draw([.5,.5]);
            assert.ok((await pixel(400,240))[3]>0,tool+' tap');
            assert.equal((await pixel(420,240))[3],0);
            await click('#undo');
            assert.equal((await pixel(400,240))[3],0);
        }
        await brush('pen');
        await draw([.15,.84],[.45,.84]);
        assert.deepEqual(await pixel(248,403),[0,119,51,255]);
        await brush('eraser');
        await set('#paint-width',24);
        await draw([.31,.84]);
        assert.equal((await pixel(248,403))[3],0);
        assert.deepEqual(await pixel(274,403),[0,119,51,255]);
        await click('#undo');
        assert.deepEqual(await pixel(248,403),[0,119,51,255]);
        await mode('layers');
        await click('#layer-add-label');
        await click('#layer-bold');
        assert.equal(await page.getAttribute('#layer-bold','aria-pressed'),'false');
        const initial=await page.inputValue('#layer-x');
        await draw([.04,.7],[.32,.7]);
        assert.equal(await page.inputValue('#layer-x'),initial);
        await draw([.31,.84],[.47,.84]);
        assert.equal(await page.getAttribute('#layer-list [aria-pressed=true]','data-layer'),'0');
        assert.ok(+await page.inputValue('#layer-x')>50);
        await click('#layer-paint');
        assert.equal(await page.getAttribute('#editor','data-studio'),'draw');
        await mode('layers');
        await pick('#layer-add-image','#f00f45');
        await page.waitForSelector('#layer-replace');
        assert.deepEqual(await pixel(400,240),[240,15,69,255]);
        await pick('#layer-replace','#1d4ed8');
        await page.waitForFunction(()=>document.querySelector('#photo-ink').getContext('2d').getImageData(400,240,1,1).data[2]===216);
        await set('#layer-x',120);
        await set('#layer-y',64);
        assert.equal(await page.inputValue('#layer-x'),'120');
        assert.equal(await page.inputValue('#layer-y'),'64');
        await click('#layer-delete');
        console.log('OK',device,'gomme, palette complète, main, zoom, calques de dessin, texte et image');
        await mode('format');
        for(const ratio of ['1','4/3','3/4','16/9','9/16']) {
            await page.selectOption('#photo-ratio',ratio);
            const [w,h]=await page.textContent('#photo-crop-size').then(s=>s.match(/\d+/g).map(Number));
            const [a,b=1]=ratio.split('/').map(Number);
            assert.ok(Math.abs(w-h*a/b)<2);
        }
        await page.fill('#photo-width','320');
        await mode('layers');
        await mode('format');
        assert.equal(await page.inputValue('#photo-ratio'),'9/16');
        assert.equal(await page.inputValue('#photo-width'),'320');
        assert.equal(await page.inputValue('#photo-height'),'192');
        await click('#photo-reset-crop');
        await click('#photo-resize');
        assert.deepEqual(await size(),[320,192]);
        await click('#close');
        await page.waitForSelector('#intro-editor');
        assert.deepEqual(errors,[]);
        console.log('OK',device,'5 proportions, retour au cadre et aux dimensions, fermeture');
    }catch(error) {
        console.log(device,errors,await page.textContent('#feedback'),await page.textContent('#fit-message'));
        await capture('erreur');
        throw error;
    }finally{ await page.close(); }
}

(async()=>{
    if(output) fs.mkdirSync(output,{recursive:true});
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try{
        for(const touch of [false,true]) await run(browser,touch);
    }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
