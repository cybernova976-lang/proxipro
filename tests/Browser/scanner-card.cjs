// Run with node tests/Browser/scanner-card.cjs <origin>. Synthetic images only.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require('playwright');
const { PDFDocument, PDFName } = require('pdf-lib');
const { inflateSync } = require('node:zlib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function checkPdf(bytes,mm,searchable) {
    const pdf = await PDFDocument.load(bytes);
    assert.equal(pdf.getPageCount(),1);
    const page = pdf.getPage(0);
    assert.equal(page.getWidth(),595.28);
    assert.equal(page.getHeight(),841.89);
    const images = page.node.Resources().lookup(PDFName.of('XObject'));
    assert.equal(images.keys().length,2);
    const streams = page.node.Contents();
    const instructions = Array.from({length:streams.size()},(_,i)=>inflateSync(streams.lookup(i).contents).toString()).join('\n');
    const operations = instructions.split('\n').filter(op=>op.endsWith(' cm')).map(op=>op.split(' ').slice(0,6).map(Number));
    const sizes = operations.filter(([w])=>w>2), positions = operations.filter(m=>m[4]>1);
    assert.equal(sizes.length,2);
    assert.equal(positions.length,2);
    for (const [i,[width,,,height]] of sizes.entries()) {
        assert.ok(Math.abs(width*210/595.28-mm)<.1);
        assert.ok(Math.abs(width/height-1.585)<.05, 'card aspect '+width/height);
        assert.ok(Math.abs(positions[i][5]+height/2-841.89*(i===0 ? .75 : .25))<.1);
    }
    const lines = instructions.split('\n').filter(op=>op.endsWith(' Tm')).map(op=>Number(op.split(' ')[5]));
    if (searchable) {
        assert.ok(lines.some(y=>y>500) && lines.some(y=>y<350),'both OCR layers must follow their image');
    } else assert.equal(lines.length,0);
    return images.keys().map(key=>Buffer.from(images.lookup(key).contents));
}

async function check(browser,width) {
    const mobile = width<600;
    const context = await browser.newContext({viewport:{width,height:820},hasTouch:mobile,isMobile:mobile,
        locale:'fr-FR',serviceWorkers:'block',extraHTTPHeaders:{DNT:'1'}});
    const errors = [], resources = [];
    await context.addInitScript(()=>localStorage.setItem('prokejem_usage_disabled','1'));
    await context.route('**/*',route=>{
        const req=route.request(), url=new URL(req.url());
        if (url.hostname==='static.cloudflareinsights.com' || url.pathname.startsWith('/cdn-cgi/')) return route.abort();
        if (req.method()!=='GET' || url.origin!==origin) {
            errors.push(req.method()+' '+url.pathname);
            return route.abort();
        }
        resources.push(url.pathname);
        return route.continue();
    });
    const p = await context.newPage();
    p.on('dialog',d=>d.accept());
    p.on('pageerror',e=>errors.push(e.message));
    const fits = async () => assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
    const idle = async () => {
        await p.locator('#scanner:not([aria-busy])').waitFor();
        assert.equal(await p.isVisible('#notice'),false,await p.textContent('#notice'));
    };
    const click = async id => { await p.click(id); await idle(); };
    const select = async files => { await p.setInputFiles('#document-file',files); await idle(); };
    const save = async () => {
        const [file] = await Promise.all([p.waitForEvent('download'),click('#file-save')]);
        return fs.readFile(await file.path());
    };
    try {
        await p.goto(origin+'/outils/scanner-document',{timeout:60000});
        const data = await p.evaluate(()=>{
            const c = document.createElement('canvas');
            c.width=960; c.height=1280;
            const ctx=c.getContext('2d');
            window.paintCard = (back,angle=back ? -.07 : .06) => {
                ctx.fillStyle=back ? '#f5f2e8' : '#28334b';
                if (window.shaded) {
                    const gradient=ctx.createLinearGradient(0,0,960,1280);
                    gradient.addColorStop(0,'#967c6a');
                    gradient.addColorStop(1,'#eed5c3');
                    ctx.fillStyle=gradient;
                }
                ctx.fillRect(0,0,960,1280);
                if (window.turning) return c;
                ctx.save();
                ctx.translate(480+(window.drift||0),640);
                ctx.rotate(angle);
                if (window.shaded) {
                    ctx.fillStyle='#987f6e';
                    ctx.beginPath();
                    ctx.roundRect(-412,-266,824,532,32);
                    ctx.fill();
                }
                ctx.fillStyle=back ? '#bce6d5' : '#d7e5ff';
                ctx.beginPath();
                ctx.roundRect(-390,-246,780,492,26);
                ctx.fill();
                ctx.fillStyle=back ? '#007263' : '#2350a0';
                ctx.fillRect(-342,-198,684,12);
                ctx.font='bold 34px Arial';
                ctx.fillText(back?'VERSO   /   CARTE DE TEST':'RECTO   /   CARTE DE TEST',-340,-119);
                ctx.fillStyle='#192e46';
                ctx.font='30px Arial';
                if (back) {
                    ctx.fillText('Exemple sans valeur officielle',-340,-14);
                    ctx.fillText('Vérification du verso',-340,44);
                    ctx.fillStyle='#007263';
                    for(let i=0;i<10;i++) ctx.fillRect(-340,90+i*10,540-i*20,5);
                } else {
                    ctx.fillStyle='#2350a0';
                    ctx.fillRect(-338,-63,180,244);
                    ctx.fillText('Spécimen Prokejem',-114,8);
                    ctx.fillText('Document fictif',-114,68);
                }
                ctx.restore();
                return c;
            };
            const front=window.paintCard(false).toDataURL();
            const back=window.paintCard(true).toDataURL();
            return [front,back];
        });
        const [front,back]=data.map((d,i)=>({name:'sample'+i+'.png',mimeType:'image/png',buffer:Buffer.from(d.split(',')[1],'base64')}));
        await click('#scan-identity');
        await fits();
        const noGuidance = async () => assert.equal(await p.locator('[data-camera]:visible,[data-series]:visible').count(),0);
        await noGuidance();
        assert.equal(await p.locator('.scan-open .primary[data-gallery]').count(),1);
        assert.equal(await p.locator('[data-mode=mono],[data-mode=original]').count(),0);
        await p.setInputFiles('#document-file',[front,back,front]);
        await p.locator('#notice').filter({hasText:'Deux photos'}).waitFor();
        assert.equal(await p.locator('.scan-tile').count(),0);
        await p.evaluate(()=>{
            const el=document.querySelector('#scan-progress');
            window.messages=[];
            new MutationObserver(()=>{ if(el.textContent) window.messages.push(el.textContent); }).observe(el,{childList:true});
        });
        await select(front);
        assert.deepEqual(await p.evaluate(()=>[...new Set(window.messages)]),['Veuillez patienter, préparation de la page en cours…']);
        await noGuidance();
        assert.match(await p.textContent('#scan-face'),/Ajoutez le verso/);
        assert.ok(await p.isHidden('.scan-exports'));
        assert.ok(await p.isVisible('[aria-label="Remplacer le recto"]'));
        assert.ok(await p.isDisabled('#file-save'));
        assert.ok(await p.isVisible('#scan-second'));
        assert.match(await p.textContent('#scan-info'),/carte détectés/);
        assert.equal(await p.getAttribute('[data-mode=color]','aria-pressed'),'true');
        await fits();
        if (width===375) {
            await click('.scan-open-page');
            const dimensions=()=>p.locator('#scan-canvas').evaluate(c=>[c.width,c.height]);
            const corners=()=>p.getAttribute('#scan-outline polygon','points');
            const inner=await dimensions();
            await click('[data-view=crop]');
            assert.ok(!await p.isChecked('#scan-border'));
            assert.match(await p.textContent('#scan-border-label'),/Élargir/);
            const initial=await corners();
            await click('#scan-border');
            assert.notEqual(await corners(),initial);
            await click('#process-file');
            const outer=await dimensions();
            assert.ok(outer.every((size,i)=>size>inner[i] && size<1.1*inner[i]));
            await click('[data-view=crop]');
            await click('#scan-border');
            assert.equal(await corners(),initial);
            await click('#scan-full');
            assert.ok(await p.isHidden('#scan-border'));
            await click('#scan-auto');
            assert.equal(await corners(),initial);
            await click('#process-file');
            assert.deepEqual(await dimensions(),inner);
            await fits();
            await click('#scan-back');
        }
        const [picker]=await Promise.all([p.waitForEvent('filechooser'),p.click('#scan-second [data-gallery]')]);
        assert.equal(picker.isMultiple(),false);
        await picker.setFiles(back);
        await idle();
        await fits();
        await noGuidance();
        assert.ok(await p.isHidden('#scan-second'));
        assert.ok(await p.isEnabled('#file-save'));
        assert.ok(await p.isVisible('.scan-exports #scan-sheet-canvas'));
        assert.ok(await p.isHidden('#scan-editor'));
        assert.equal(await p.locator('.scan-replace:visible').count(),2);
        assert.equal(await p.locator('[data-gallery]:visible,[data-capture]:visible').count(),0);
        const box = id=>p.locator(id).boundingBox();
        const canvas=await box('#scan-sheet-canvas'), pdf=await box('#file-save'), jpg=await box('#scan-sheet-jpg');
        assert.ok(canvas.y>=0 && canvas.y+canvas.height<=pdf.y && pdf.y+pdf.height<=jpg.y && jpg.y+jpg.height<=820);
        const sample = ()=>p.evaluate(()=>{
            const c=document.querySelector('#scan-sheet-canvas'), g=c.getContext('2d');
            return [.25,.75].map(y=>g.getImageData(c.width*.38,c.height*y,1,1).data[0]);
        });
        const before=await sample();
        assert.ok(before[0]+70<before[1],JSON.stringify(before));
        const [recto,verso]=await checkPdf(await save(),85.6,false);
        assert.ok(!recto.equals(verso));
        assert.ok(!resources.some(s=>/gate\.onnx|ort-wasm|tesseract|traineddata|ocr.worker/.test(s)));
        const saveJpg=async (reversed,hd=false)=>{
            const [file]=await Promise.all([p.waitForEvent('download'),click('#scan-sheet-jpg')]);
            assert.equal(file.suggestedFilename(),'recto-verso-a4.jpg');
            const bytes=await fs.readFile(await file.path());
            assert.equal(bytes.readUInt16BE(),0xffd8);
            const [w,h,top,bottom]=await p.evaluate(async base64=>{
                const img=new Image();
                img.src='data:image/jpeg;base64,'+base64;
                await img.decode();
                const c=document.createElement('canvas'), g=c.getContext('2d');
                c.width=img.width; c.height=img.height;
                g.drawImage(img,0,0);
                return [c.width,c.height,...[.25,.75].map(y=>g.getImageData(c.width*.38,c.height*y,1,1).data[0])];
            },bytes.toString('base64'));
            assert.deepEqual([w,h],hd ? [2480,3508] : [1240,1754]);
            assert.ok(reversed ? bottom+70<top : top+70<bottom,JSON.stringify([top,bottom]));
        };
        await saveJpg(false);
        await click('#scan-swap');
        assert.ok(await p.isHidden('#result'));
        assert.deepEqual(await sample(),[...before].reverse());
        await saveJpg(true);
        const [top,bottom]=await checkPdf(await save(),85.6,false);
        assert.ok(top.equals(verso) && bottom.equals(recto));
        const replace=async (face,file)=>{
            await p.click('[aria-label="Remplacer le '+face+'"]');
            assert.ok(await p.isVisible('#scan-replace-camera'));
            const [chooser]=await Promise.all([p.waitForEvent('filechooser'),p.click('#scan-replace-gallery')]);
            assert.equal(chooser.isMultiple(),false);
            await chooser.setFiles(file);
            await p.locator('#scanner:not([aria-busy])').waitFor();
            assert.equal(await p.locator('.scan-tile').count(),2);
        };
        await replace('recto',{...front,buffer:Buffer.from('invalid')});
        assert.ok(await p.isVisible('#notice'));
        assert.deepEqual(await sample(),[...before].reverse());
        await replace('recto',front);
        await idle();
        assert.ok(await p.isHidden('#result'));
        assert.ok(await p.isVisible('#scan-duplicate'));
        assert.deepEqual(await sample(),[before[0],before[0]]);
        await replace('verso',back);
        await idle();
        assert.deepEqual(await sample(),before);
        assert.ok(await p.isHidden('#scan-duplicate'));
        await click('#scan-settings summary');
        if (width===375) {
            await p.check('#scan-hd');
            await saveJpg(false,true);
            await p.uncheck('#scan-hd');
        }
        await p.selectOption('#scan-size','130');
        await idle();
        if (!mobile) await p.check('#scan-ocr');
        await checkPdf(await save(),130,!mobile);
        if (!mobile) {
            await p.uncheck('#scan-ocr');
            await click('#scan-switch');
            assert.equal((await PDFDocument.load(await save())).getPageCount(),2);
            await click('#scan-switch');
        }
        await p.setInputFiles('#document-file',front);
        await p.locator('#notice').waitFor();
        assert.match(await p.textContent('#notice'),/Deux photos/);
        await click('#scan-strip button:first-child');
        await click('#scan-remove');
        assert.match(await p.textContent('#scan-face'),/Ajoutez le recto/);
        await select(front);
        assert.match(await p.textContent('#scan-face'),/Les deux faces/);
        assert.ok(await p.isHidden('#scan-duplicate'));
        await click('.scan-open-page');
        await click('#scan-remove');
        await select(back);
        assert.ok(await p.isVisible('#scan-duplicate'));
        await click('#scan-reset');
        assert.equal(await p.getAttribute('#scan-document','aria-pressed'),'true');
        await click('#scan-identity');
        const [batch]=await Promise.all([p.waitForEvent('filechooser'),p.click('.scan-open [data-gallery]')]);
        assert.ok(batch.isMultiple());
        await batch.setFiles([front,back]);
        await idle();
        assert.deepEqual(await sample(),before);
        await click('#scan-reset');
        if (width===375) {
            // Same face, this time with a visible rim around it. Compare
            // the actual overlay to the outside of the rotated 824 x 532 box.
            const rim=await p.evaluate(()=>{
                window.shaded=true;
                const url=window.paintCard(false).toDataURL();
                window.shaded=false;
                return url;
            });
            await click('#scan-identity');
            await select({name:'rim.png',mimeType:'image/png',buffer:Buffer.from(rim.split(',')[1],'base64')});
            await click('.scan-open-page');
            await click('[data-view=crop]');
            assert.ok(await p.isChecked('#scan-border'));
            assert.match(await p.textContent('#scan-border-label'),/bord extérieur détecté/);
            const polygon=await p.getAttribute('#scan-outline polygon','points');
            for (const point of polygon.split(' ')) {
                const [u,v]=point.split(',').map(Number);
                const x=960*u-480,y=1280*v-640;
                assert.ok(Math.abs(Math.abs(x*Math.cos(.06)+y*Math.sin(.06))-412)<5,polygon);
                assert.ok(Math.abs(Math.abs(y*Math.cos(.06)-x*Math.sin(.06))-266)<5,polygon);
            }
            await fits();
            await click('#scan-reset');
            // The native path must accept both sides without live camera
            // permission, a green outline or a second tap on auto-detect.
            await click('#scan-identity');
            await p.evaluate(()=>{
                window.webcamRequests=0;
                navigator.mediaDevices.getUserMedia=async()=>{ window.webcamRequests++; throw Error('Unexpected stream'); };
            });
            const shoot=async (button,file,side)=>{
                assert.match(await p.textContent(button),new RegExp('Photographier le '+side));
                const [chooser]=await Promise.all([p.waitForEvent('filechooser'),p.click(button)]);
                assert.equal(await chooser.element().getAttribute('capture'),'environment');
                await chooser.setFiles(file);
                await idle();
                assert.ok(await p.isHidden('#scan-guide'));
                assert.match(await p.textContent('#scan-info'),/carte détectés/);
                await fits();
            };
            await shoot('.scan-open [data-capture]',front,'recto');
            const tilted=await p.evaluate(()=>window.paintCard(true,-.77).toDataURL());
            await shoot('#scan-second [data-capture]',{...back,buffer:Buffer.from(tilted.split(',')[1],'base64')},'verso');
            assert.equal(await p.evaluate(()=>window.webcamRequests),0);
            await p.evaluate(()=>{ delete navigator.mediaDevices.getUserMedia; });
            await checkPdf(await save(),85.6,false);
            await click('#scan-reset');
            await click('#scan-identity');
            const blank=await p.evaluate(()=>{
                const send=Worker.prototype.postMessage;
                window.analysisSizes=[];
                Worker.prototype.postMessage=function(data,...args) {
                    if (data?.detail) window.analysisSizes.push(Math.max(data.image.width,data.image.height));
                    return send.call(this,data,...args);
                };
                const c=document.createElement('canvas');
                c.width=960; c.height=1280;
                return c.toDataURL().split(',')[1];
            });
            await select({name:'blank.png',mimeType:'image/png',buffer:Buffer.from(blank,'base64')});
            assert.match(await p.textContent('#scan-info'),/Bords incertains/);
            await click('.scan-open-page');
            const outline=()=>p.getAttribute('#scan-outline polygon','points');
            const initial=await outline();
            await p.locator('.scan-handle').first().press('ArrowRight');
            const manual=await outline();
            assert.notEqual(manual,initial);
            await click('#scan-auto');
            assert.match(await p.textContent('#scan-help'),/après la nouvelle recherche/);
            assert.deepEqual(await p.evaluate(()=>window.analysisSizes),[560,920]);
            assert.equal(await outline(),manual);
            await click('#scan-reset');
        }
        if (!mobile) {
            const image=await p.evaluate(()=>{
                const c=document.createElement('canvas');
                c.width=960; c.height=1260;
                const g=c.getContext('2d');
                g.fillStyle='white'; g.fillRect(0,0,c.width,c.height);
                g.fillStyle='black'; g.font='42px Arial';
                ['FACTURE','Société de démonstration','Prestation de service','Total TTC 120 euros']
                    .forEach((line,i)=>g.fillText(line,80,i===3 ? 1150 : 150+i*110));
                return c.toDataURL();
            });
            const invoice={name:'sample.png',mimeType:'image/png',buffer:Buffer.from(image.split(',')[1],'base64')};
            await select(invoice);
            await click('.scan-open-page');
            if (await p.isVisible('#scan-outline')) await click('[data-view=result]');
            await click('#scan-read');
            assert.match(await p.textContent('#scan-kind'),/Facture/);
            await p.goto(origin+'/outils/pdf-en-word',{timeout:60000});
            await p.setInputFiles('#document-file',invoice);
            await p.click('#convert');
            await p.locator('#review-title').waitFor();
            assert.match(await p.textContent('#review-title'),/Facture/);
            await p.fill('#transcript','Autre document');
            assert.equal(await p.textContent('#review-title'),'Texte modifiable');
        }
        assert.deepEqual(errors,[]);
        console.log('OK',width,'px · A4, deux faces, ordre, remplacement, confidentialité,',mobile?'JPG et aperçu intégrés':'OCR recto-verso et retour multipage');
    } finally {await context.close();}
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try { for(const w of [1280,375,320]) await check(browser,w); }
    finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
