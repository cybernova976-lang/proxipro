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
        await select(front);
        assert.match(await p.textContent('#scan-face'),/Recto · Ajoutez le verso/);
        assert.ok(await p.isDisabled('#file-save'));
        assert.ok(await p.isVisible('#scan-second'));
        assert.match(await p.textContent('#scan-info'),/carte détectés/);
        assert.equal(await p.getAttribute('[data-mode=original]','aria-pressed'),'true');
        await fits();
        if (width===375) {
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
        }
        await select(back);
        await fits();
        assert.ok(await p.isHidden('#scan-second'));
        assert.ok(await p.isEnabled('#file-save'));
        await click('#scan-sheet');
        await p.locator('#scan-sheet-view[open]').waitFor();
        const sample = ()=>p.evaluate(()=>{
            const c=document.querySelector('#scan-sheet-canvas'), g=c.getContext('2d');
            return [.25,.75].map(y=>g.getImageData(c.width*.65,c.height*y,1,1).data[2]);
        });
        const before=await sample();
        assert.ok(before[0]>before[1]);
        await click('#scan-sheet-close');
        await checkPdf(await save(),85.6,false);
        assert.ok(!resources.some(s=>/gate\.onnx|ort-wasm|tesseract|traineddata|ocr.worker/.test(s)));
        await click('#scan-swap');
        assert.ok(await p.isHidden('#result'));
        await click('#scan-sheet');
        assert.deepEqual(await sample(),before.reverse());
        const [fromPreview]=await Promise.all([p.waitForEvent('download'),click('#scan-sheet-save')]);
        await checkPdf(await fs.readFile(await fromPreview.path()),85.6,false);
        await click('#scan-swap');
        await p.selectOption('#scan-size','130');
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
        assert.match(await p.textContent('#scan-face'),/Verso · Ajoutez le recto/);
        await select(front);
        assert.match(await p.textContent('#scan-face'),/^Recto/);
        assert.ok(await p.isHidden('#scan-duplicate'));
        await click('#scan-remove');
        await select(back);
        assert.ok(await p.isVisible('#scan-duplicate'));
        await click('#scan-reset');
        assert.equal(await p.getAttribute('#scan-document','aria-pressed'),'true');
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
            await p.evaluate(()=>{ navigator.mediaDevices.getUserMedia=undefined; });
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
        if (width===375) {
            // Glossy ID on a coloured desk. The card covers about 58% of
            // the frame width, with enough actual detail to trigger.
            await p.evaluate(()=>{
                window.shaded=false;
                window.highlight=true;
                navigator.mediaDevices.getUserMedia=async()=>{
                    const sensor=document.createElement('canvas');
                    sensor.width=720; sensor.height=960;
                    const g=sensor.getContext('2d');
                    const stream=sensor.captureStream(12);
                    window.glossTrack=stream.getVideoTracks()[0];
                    const tick=()=>{
                        if (glossTrack.readyState==='ended') return;
                        const card=window.paintCard(false);
                        g.fillStyle='#cc4387';
                        g.fillRect(0,0,720,960);
                        g.save();
                        g.translate(360,480);
                        g.rotate(.06);
                        g.beginPath();
                        g.roundRect(-209,-132,418,264,16);
                        g.clip();
                        g.rotate(-.06);
                        g.drawImage(card,-257,-343,514,686);
                        if (window.highlight) {
                            g.fillStyle='#fff';
                            g.beginPath();g.arc(114,-66,40,0,2*Math.PI);g.fill();
                        }
                        g.restore();
                        setTimeout(tick,85);
                    };
                    tick();
                    return stream;
                };
            });
            await click('#scan-identity');
            await click('.scan-open [data-camera]');
            await p.locator('#scan-keep').waitFor();
            assert.equal(await p.textContent('#scan-keep'),'Garder le recto');
            assert.match(await p.textContent('#scan-advice'),/Reflet/);
            assert.ok(await p.isVisible('#scan-check-image'));
            assert.ok(await p.isHidden('#scan-snap'));
            const previewFits=()=>p.locator('#scan-check-image').evaluate(canvas=>{
                const image=canvas.getBoundingClientRect(), view=canvas.parentElement.getBoundingClientRect();
                return image.left>=view.left && image.right<=view.right && image.top>=view.top && image.bottom<=view.bottom;
            });
            assert.ok(await previewFits(),'the full card must be visible before accepting the shot');
            await p.setViewportSize({width:740,height:360});
            assert.ok(await previewFits());
            await p.locator('#scan-close').click({trial:true});
            await p.setViewportSize({width,height:820});
            await fits();
            await p.click('#scan-retake');
            await p.locator('#scan-keep').waitFor();
            assert.equal(await p.textContent('#scan-keep'),'Garder le recto');
            await p.click('#scan-keep');
            await p.waitForFunction(()=>document.querySelector('#scan-guide-title').textContent.includes('Verso'));
            await p.evaluate(()=>{window.highlight=false;});
            await p.waitForTimeout(1700);
            assert.ok(await p.isHidden('#scan-keep'));
            assert.ok(await p.isVisible('#scan-finish'),'same card without glare cannot be the back');
            await p.click('#scan-finish');
            await p.locator('#scan-studio').waitFor();
            await idle();
            assert.equal(await p.locator('#scan-strip button').count(),1);
            assert.match(await p.textContent('#scan-info'),/carte détectés/);
            assert.equal(await p.evaluate(()=>window.glossTrack.readyState),'ended');
            await click('#scan-reset');
        }
        if (mobile) {
            await p.evaluate(shaded=>{
                window.shaded=shaded;
                window.back=false;
                // Simulate analysis slower than the old 300 ms hint timeout.
                // Real frames, worker results, countdown and JPEG are retained.
                if (!shaded) {
                    window.slowHints=0;
                    const send=Worker.prototype.postMessage;
                    Worker.prototype.postMessage=function(data,...args) {
                        if (!data?.live || !data.card) return send.call(this,data,...args);
                        if (data.source?.hint?.card) window.slowHints++;
                        // Continuously slow device on the second face.
                        if (window.back) return setTimeout(()=>send.call(this,data,...args),495);
                        // One late reading must not release the shutter.
                        // Then resume the normal slow-phone cadence.
                        const late = data.source?.hint?.card && window.slowHints===3;
                        if (late) window.waitingForFresh=2;
                        else if (window.waitingForFresh) window.waitingForFresh--;
                        setTimeout(()=>send.call(this,data,...args),late ? 485 : 285);
                    };
                }
                navigator.mediaDevices.getUserMedia=async()=>{
                    const stream=window.paintCard(false).captureStream(12);
                    window.track=stream.getVideoTracks()[0];
                    const tick=()=>{
                        if (window.track.readyState==='ended') return;
                        // Mild handheld motion while the previous frame is
                        // still being analysed, including slow turnarounds.
                        window.drift=window.back && !shaded ? Math.round(9*Math.sin(performance.now()/210)) : 0;
                        window.paintCard(window.back);
                        setTimeout(tick,85);
                    };
                    tick();
                    return stream;
                };
            },width===375);
            await click('#scan-identity');
            await click('.scan-open [data-camera]');
            await p.waitForFunction(()=>document.querySelector('#scan-guide-title').textContent.includes('Verso'));
            if (width===320) assert.ok(await p.evaluate(()=>window.slowHints>=3 && window.waitingForFresh===0),
                'slow card frames must retain search hints and require fresh stills after a late one');
            await p.waitForTimeout(1400);
            assert.ok(await p.isVisible('#scan-guide'),'same face must not be captured twice');
            await p.evaluate(()=>{window.turning=true;window.back=true;});
            await p.waitForTimeout(1250);
            assert.match(await p.textContent('#scan-advice'),/Recto pris.*verso/);
            assert.ok(await p.isVisible('#scan-guide'),'no shutter while turning the card');
            await p.evaluate(()=>{window.turning=false;});
            await p.locator('#scan-studio').waitFor();
            await idle();
            assert.equal(await p.locator('#scan-strip button').count(),2);
            assert.equal(await p.evaluate(()=>window.track.readyState),'ended');
            await checkPdf(await save(),85.6,false);
        } else {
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
        console.log('OK',width,'px · A4, deux faces, ordre, remplacement, confidentialité,',mobile?'caméra auto simulée':'OCR recto-verso et retour multipage');
    } finally {await context.close();}
}
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try { for(const w of [1280,375,320]) await check(browser,w); }
    finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
