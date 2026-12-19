// Optional visual regression with the 1734 x 907 Prokejem poster.
// node tests/Browser/photo-captions.cjs <origin> <output folder> <local PNG>
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');

const [origin,output,file]=process.argv.slice(2);
async function check(browser,touch) {
    const device=touch?'mobile':'bureau';
    const page=await browser.newPage({locale:'fr-FR',serviceWorkers:'block',hasTouch:touch,isMobile:touch,
        viewport:touch ? {width:390,height:844} : {width:1740,height:1000}});
    const errors=[];
    page.on('pageerror',err=>errors.push(err.message));
    await page.route('**/*',route=>route.request().method()==='GET' &&
        new URL(route.request().url()).origin===origin ? route.continue() : route.abort());
    const capture=name=>page.screenshot({path:output+'/'+device+'-'+name+'.png'});
    const frame=()=>page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(()=>r()))));
    const effect=name=>click('button[data-effect="'+name+'"]');
    const active=()=>page.getAttribute('#editor','data-studio');
    const sample=()=>page.locator('#retouch-preview').evaluate(c=>{
        const {data}=c.getContext('2d').getImageData(0,0,c.width,c.height);
        let edges=0;
        for(let y=Math.round(c.height*.22);y<c.height*.51;y++) {
            for(let x=Math.round(c.width*.46);x<c.width*.6;x++) {
                const i=4*(y*c.width+x);
                if(data[i]!==data[i-4] || data[i+1]!==data[i-3] || data[i+2]!==data[i-2]) edges++;
            }
        }
        return edges;
    });
    const cdp = await page.context().newCDPSession(page);
    const click = selector => touch ? page.tap(selector) : page.click(selector);
    const mode = name => click('[data-studio-mode="'+name+'"]');
    const size = () => page.locator('#page-image canvas').evaluate(c => [c.width,c.height]);
    async function stroke(selector,...points) {
        const target = page.locator(selector);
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
    try {
        await page.goto(origin+'/outils/modifier-photo',{waitUntil:'domcontentloaded'});
        await page.setInputFiles('#document-file',file);
        await page.waitForSelector('#editor[data-studio=text]');
        assert.deepEqual(await size(),[1734,907]);
        await click('#line');
        await stroke('#page-image canvas',[.079,.12]);
        await page.waitForFunction(()=>document.querySelector('#text').value.trim(),null,{timeout:50000});
        assert.equal(await page.inputValue('#text'),'PROKEJEM');
        assert.ok(await page.isVisible('#original-letters:checked'));
        assert.equal(await page.isVisible('#review-area'),false);
        await click('#cancel');
        await click('[data-mode=region]');
        await stroke('#page-image canvas',[11/958,24/501],[342/958,117/501]);
        await page.waitForFunction(()=>document.querySelector('#text').value.trim(),null,{timeout:50000});
        assert.equal(await page.inputValue('#text'),'PROKEJEM');
        assert.equal(await page.isVisible('#review-area'),false);
        const points=Number(await page.inputValue('#size'));
        assert.ok(points>35 && points<50,'Taille '+points);
        await capture('original');
        await page.fill('#inline-text','PRKEJEM');
        await frame();
        assert.equal(await page.isEnabled('#apply'),true);
        assert.ok(await page.locator('#inline-text').evaluate(t=>t.scrollWidth<=t.clientWidth+1));
        await capture('texte');
        if(touch) await stroke('#page-image canvas',[.095,.84]);
        else await page.mouse.click(6,450);
        await frame();
        assert.match(await page.textContent('#history'),/PRKEJEM/);
        await mode('retouch');
        assert.equal(await active(),'retouch');
        assert.doesNotMatch(await page.textContent('#feedback'),/Terminez ou annulez/);
        assert.ok(await page.isVisible('#retouch-tones'));
        await page.selectOption('#photo-format','png');
        const [download]=await Promise.all([page.waitForEvent('download'),click('#download')]);
        const png=fs.readFileSync(await download.path()).toString('base64');
        const result=await page.evaluate(async ([original,after])=>{
            const load=async data=>{
                const img=new Image();
                img.src='data:image/png;base64,'+data;
                await img.decode();
                const c=document.createElement('canvas');
                c.width=img.width;
                c.height=img.height;
                const ctx=c.getContext('2d');
                ctx.drawImage(img,0,0);
                return ctx.getImageData(0,0,c.width,c.height);
            };
            const a=await load(original), b=await load(after);
            const dimensions=({data,width})=>{
                let x0=width,y0=200,x1=0,y1=0;
                for(let y=42;y<190;y++) for(let x=45;x<560;x++) {
                    const i=(y*width+x)*4;
                    if(Math.min(data[i],data[i+1],data[i+2])<150) continue;
                    x0=Math.min(x,x0);x1=Math.max(x,x1);y0=Math.min(y,y0);y1=Math.max(y,y1);
                }
                return {w:x1-x0+1,h:y1-y0+1,y:y0};
            };
            let elsewhere=0,line=0,changed=0;
            for(let i=0;i<a.data.length;i+=4) {
                if(a.data[i]===b.data[i] && a.data[i+1]===b.data[i+1] && a.data[i+2]===b.data[i+2]) continue;
                const x=(i/4)%a.width,y=Math.floor(i/4/a.width);
                changed++;
                if(x<12 || x>620 || y<30 || y>213) elsewhere++;
                if(y>140 && y<210 && x<560 && a.data[i]>165 && a.data[i+1]>125 && a.data[i+2]<100) line++;
            }
            return {source:dimensions(a),exported:dimensions(b),elsewhere,line,changed};
        },[fs.readFileSync(file).toString('base64'),png]);
        console.log(device,points,'pt',JSON.stringify(result));
        assert.ok(result.changed>1000);
        assert.ok(Math.abs(result.source.h-result.exported.h)<=2);
        assert.ok(Math.abs(result.source.y-result.exported.y)<=2);
        assert.ok(result.source.w>result.exported.w);
        assert.equal(result.elsewhere,0);
        assert.equal(result.line,0);

        // Go straight from a one-letter edit to a different tool.
        await mode('text');
        await click('#history button');
        await page.fill('#text','PRKEJEN');
        assert.match(await page.textContent('#style-info'),/lettres absentes/);
        assert.ok(await page.isEnabled('#apply'));
        await mode('retouch');
        assert.equal(await active(),'retouch');
        assert.match(await page.textContent('#history'),/PRKEJEN/);
        await click('#undo');
        assert.match(await page.textContent('#history'),/PRKEJEM/);

        await effect('blur');
        await stroke('#photo-surface',[.44,.17],[.63,.65]);
        await frame();
        assert.equal(await page.innerText('#zone-label'),'Rayon du flou');
        const target=await page.getAttribute('#retouch-target','style');
        const blur=await sample();
        await capture('flou');
        await effect('mosaic');
        await frame();
        assert.equal(await page.innerText('#zone-label'),'Taille des carrés');
        assert.equal(await page.getAttribute('#retouch-target','style'),target);
        const blocks=await sample();
        assert.ok(blur>blocks*3,JSON.stringify({blur,blocks}));
        await capture('mosaique');
        await effect('blur');
        await frame();
        assert.equal(await sample(),blur);
        await stroke('#photo-surface',[.69,.2],[.76,.46]);
        await frame();
        const second=await sample();
        // Full-size commit followed by a downscaled preview can alter the
        // exact edge count. Verify the first area is still blurred.
        assert.ok(Math.abs(second-blur)<blur*.25,JSON.stringify({second,blur}));
        assert.ok(await page.isEnabled('#undo'));
        await click('#undo');
        assert.ok(await page.isHidden('#retouch-preview'));
        assert.ok(await page.isEnabled('#redo'));
        const signature=()=>page.locator('#page-image canvas').evaluate(c=>{
            const data=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            let h=0;
            for(let i=0;i<data.length;i+=40) h=(Math.imul(h,31)+data[i])|0;
            return h;
        });
        const first=await signature();
        await click('#redo');
        const both=await signature();
        assert.notEqual(first,both);
        await click('#undo');
        assert.equal(await signature(),first);
        await click('#undo');
        assert.notEqual(await signature(),first);
        await click('#redo');
        assert.equal(await signature(),first);
        await click('#redo');
        assert.equal(await signature(),both);
        await effect('repair');
        assert.ok(await page.isVisible('#retouch-brush'));
        await stroke('#photo-surface',[.05,.64],[.125,.64]);
        await frame();
        assert.ok(await page.isEnabled('#retouch-apply'));
        await mode('layers');
        assert.equal(await active(),'layers');
        assert.ok(await page.isEnabled('#layer-add-label'));
        await mode('retouch');
        await effect('mosaic');
        await stroke('#photo-surface',[.28,.45]);
        await frame();
        assert.ok(await page.isVisible('#retouch-target'));
        assert.ok(await page.isEnabled('#retouch-apply'));
        assert.deepEqual(errors,[]);
        console.log('OK',device,'clic hors du texte, export, réglages, flou, mosaïque, gomme, calques, toucher simple',{blur,blocks});
    } catch (error) {
        console.log('éditeur',await active(),errors,await page.textContent('#feedback'));
        await capture('erreur');
        throw error;
    } finally { await page.close(); }
}

(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try {
        for(const touch of [false,true]) await check(browser,touch);
    } finally { await browser.close(); }
})().catch(err=>{ console.error(err); process.exitCode=1; });
