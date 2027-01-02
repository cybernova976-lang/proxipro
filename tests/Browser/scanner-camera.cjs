// node tests/Browser/scanner-camera.cjs <origin>
// A synthetic video track exercises the actual shutter, JPEG encoder,
// image workers, scanner UI and PDF. Never request a physical camera.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require('playwright');
const { PDFDocument, PDFName } = require('pdf-lib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8126').origin;

function installCamera() {
    localStorage.setItem('prokejem_usage_disabled','1');
    const canvas = document.createElement('canvas');
    canvas.width=720;
    canvas.height=960;
    const g=canvas.getContext('2d');
    window.scene='recto';
    window.liveReads=window.frames=window.analyses=0;
    const drawImage=CanvasRenderingContext2D.prototype.drawImage;
    CanvasRenderingContext2D.prototype.drawImage=function(input,...args) {
        if (input instanceof HTMLVideoElement) window.frames++;
        return drawImage.call(this,input,...args);
    };
    window.tracks=[];
    function draw() {
        const page=window.scene==='page', back=window.scene==='verso';
        g.fillStyle='#28334b';
        g.fillRect(0,0,720,960);
        g.fillStyle=page ? '#fffdf8' : back ? '#bce6d5' : '#d7e5ff';
        g.beginPath();
        g.roundRect(68,page ? 68 : 296,584,page ? 824 : 368,page ? 0 : 20);
        g.fill();
        g.fillStyle='#193365';
        g.font='bold 30px Arial';
        g.fillText('SPÉCIMEN · '+window.scene.toUpperCase(),104,page ? 151 : 362);
        for (let i=0;i<(page?15:6);i++) g.fillRect(108,(page?200:409)+i*36,i%3 ? 375 : 289,8);
        if (back) g.fillRect(513,400,99,160);
    }
    window.sample = () => { draw(); return canvas.toDataURL('image/jpeg',.97).split(',')[1]; };
    navigator.mediaDevices.getUserMedia = async options => {
        window.options=options;
        if (window.deny) throw new DOMException('Denied','NotAllowedError');
        draw();
        const stream=canvas.captureStream(12), track=stream.getVideoTracks()[0];
        window.tracks.push(track);
        const loop=setInterval(()=>track.readyState==='ended' ? clearInterval(loop) : draw(),80);
        if (window.delay) await new Promise(resolve=>{window.allow=resolve;});
        return stream;
    };
    const send=Worker.prototype.postMessage;
    Worker.prototype.postMessage=function(data,transfer) {
        if (data?.live || (data?.detail && document.querySelector('#scan-guide').open)) window.liveReads++;
        if (data?.detail) window.analyses++;
        if (data?.detail && window.killWorker) {
            window.killWorker=false;
            structuredClone(data,{transfer});
            window.detached=!data.image.data.byteLength;
            queueMicrotask(()=>this.dispatchEvent(new Event('messageerror')));
            return;
        }
        return send.apply(this,arguments);
    };
}

async function check(browser,mobile,android=false) {
    const context=await browser.newContext({viewport:{width:mobile ? 375 : 1280,height:815},hasTouch:mobile,isMobile:mobile,
        ...(android && {userAgent:'Mozilla/5.0 (Linux; Android 14; Mobile) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'}),
        serviceWorkers:'block',locale:'fr-FR',extraHTTPHeaders:{DNT:'1'}});
    const errors=[];
    await context.addInitScript(installCamera);
    await context.route('**/*',route=>{
        const req=route.request(), url=new URL(req.url());
        if (url.hostname==='static.cloudflareinsights.com' || url.pathname.startsWith('/cdn-cgi/')) return route.abort();
        if (req.method()!=='GET' || url.origin!==origin) {
            errors.push(req.method()+' '+url.pathname);
            return route.abort();
        }
        return route.continue();
    });
    const p=await context.newPage();
    p.setDefaultTimeout(30000);
    p.on('dialog',d=>d.accept());
    p.on('pageerror',e=>errors.push(e.message));
    const manual='.scan-open [data-capture]';
    const press=selector=>mobile ? p.locator(selector).tap() : p.locator(selector).click();
    const ready=async()=>p.locator('#scan-guide[open] #scan-snap:enabled').waitFor();
    const imported=async()=>{
        await p.locator('#scan-guide').waitFor({state:'hidden'});
        await p.locator('#scan-studio').waitFor();
        await p.locator('#scanner:not([aria-busy])').waitFor();
        assert.ok(await p.isHidden('#notice'),await p.textContent('#notice'));
        assert.ok(await p.evaluate(()=>window.tracks.every(t=>t.readyState==='ended')));
    };
    const previews=()=>p.locator('.scan-tile img').evaluateAll(imgs=>imgs.map(img=>img.src));
    const native=async button=>{
        const [picker]=await Promise.all([p.waitForEvent('filechooser'),press(button)]);
        assert.equal(await picker.element().getAttribute('id'),'scan-camera');
        assert.equal(await picker.element().getAttribute('capture'),'environment');
        assert.equal(await picker.element().getAttribute('accept'),'image/*');
        assert.ok(!picker.isMultiple());
        assert.ok(await p.isHidden('#scan-guide'));
        assert.equal(await p.evaluate(()=>window.options),undefined,'no webcam permission request');
        return picker;
    };
    const photo=async (button,side)=>{
        await p.evaluate(side=>{window.scene=side;},side);
        const before=await p.evaluate(()=>[window.frames,window.analyses]);
        await press(button);
        await ready();
        if (before[0]===0 || side==='page') await p.waitForTimeout(1400);
        assert.deepEqual(await p.evaluate(()=>[window.frames,window.analyses]),before);
        assert.ok(await p.isVisible('#scan-snap'));
        assert.match(await p.textContent('#scan-advice'),/après la prise/);
        assert.ok(await p.isHidden('#scan-handsfree'));
        assert.ok(await p.isHidden('.scan-live svg'));
        assert.equal(await p.isVisible('#scan-series'),side==='page');
        assert.equal(await p.isChecked('#scan-series'),false);
        assert.equal(await p.evaluate(()=>window.options.audio),false);
        assert.equal(await p.evaluate(()=>window.options.video.facingMode.ideal),'environment');
        await press('#scan-snap');
        await imported();
        const [frames,analyses,live]=await p.evaluate(()=>[window.frames,window.analyses,window.liveReads]);
        assert.equal(frames,before[0]+1);
        assert.ok(analyses>before[1]);
        assert.equal(live,0);
    };
    try {
        await p.goto(origin+'/outils/scanner-document',{timeout:60000});
        if (android) {
            await androidCamera();
            assert.deepEqual(errors,[]);
            return;
        }
        if (mobile) {
            const file=async side=>({
                name:'photo.jpg', mimeType:'image/jpeg',
                buffer:Buffer.from(await p.evaluate(side=>{ window.scene=side; return window.sample(); },side),'base64'),
            });
            const shoot=async (button,side)=>{
                const picker=await native(button);
                const before=await p.evaluate(()=>window.analyses);
                await picker.setFiles(await file(side));
                await imported();
                assert.ok(await p.evaluate(()=>window.analyses)>before);
                assert.equal(await p.evaluate(()=>window.frames+window.liveReads),0);
                assert.equal(await p.evaluate(()=>document.querySelector('#scan-camera').files.length),0);
            };
            await shoot(manual,'page');
            assert.match(await p.textContent('#scan-info'),/Bords détectés/);
            await shoot('#scan-more [data-capture]','autre page');
            assert.equal((await previews()).length,2);
            await press('#scan-reset');
            await press('#scan-identity');
            assert.ok(await p.isHidden('#scan-batch'));
            await shoot(manual,'recto');
            await shoot('#scan-second [data-capture]','verso');
            assert.ok(await p.isVisible('#scan-sheet-canvas'));
            const [download]=await Promise.all([p.waitForEvent('download'),press('#file-save')]);
            const pdf=await PDFDocument.load(await fs.readFile(await download.path()));
            assert.equal(pdf.getPageCount(),1);
            assert.equal(pdf.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,2);
            const faces=await previews();
            await press('[aria-label="Remplacer le recto"]');
            await native('#scan-replace-camera');
            await p.dispatchEvent('#scan-camera','cancel');
            assert.deepEqual(await previews(),faces);
            assert.equal(await p.evaluate(()=>sessionStorage.getItem('prokejem.scanner.camera')),null);
            await press('[aria-label="Remplacer le recto"]');
            await shoot('#scan-replace-camera','nouveau recto');
            const changed=await previews();
            assert.notEqual(changed[0],faces[0]);
            assert.equal(changed[1],faces[1]);
            assert.equal(changed.length,2);
            console.log('OK · Appareil du téléphone en premier, pages, recto, verso, PDF et reprise sans flux vidéo');
            await press('#scan-reset');
            await press('#scan-identity');
            await shoot(manual,'recto');
            await native('#scan-second [data-capture]');
            await lateReturn(await file('recto'));
            await press('#scan-reset');
            await press('#scan-identity');
            await silentReturn();
            await retryWithoutLeaving();
            assert.deepEqual(errors,[]);
            return;
        }
        await press('#scan-identity');
        await photo(manual,'recto');
        assert.match(await p.textContent('#scan-face'),/Ajoutez le verso/);
        assert.match(await p.textContent('#scan-info'),/carte détectés/);
        await photo('#scan-second [data-capture]','verso');
        assert.match(await p.textContent('#scan-face'),/Les deux faces/);
        assert.equal(await p.evaluate(()=>window.liveReads),0);
        const [file]=await Promise.all([p.waitForEvent('download'),press('#file-save')]);
        const pdf=await PDFDocument.load(await fs.readFile(await file.path()));
        assert.equal(pdf.getPageCount(),1);
        assert.deepEqual(pdf.getPage(0).getSize(),{width:595.28,height:841.89});
        assert.equal(pdf.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,2);
        console.log('OK · Prise simple recto et verso, deux images sur une page A4');

        const [front,back]=await previews();
        await press('[aria-label="Remplacer le recto"]');
        await press('#scan-replace-camera');
        await ready();
        await press('#scan-close');
        assert.deepEqual(await previews(),[front,back]);
        await press('[aria-label="Remplacer le recto"]');
        await photo('#scan-replace-camera','verso');
        const replaced=await previews();
        assert.equal(replaced.length,2);
        assert.notEqual(replaced[0],front);
        assert.equal(replaced[1],back);
        assert.ok(await p.isVisible('#scan-sheet-canvas'));
        assert.ok(await p.isHidden('#result'));
        console.log('OK · Reprise du recto, annulation et conservation du verso');

        await press('#scan-reset');
        await photo(manual,'page');
        assert.match(await p.textContent('#scan-info'),/Bords détectés/);
        await p.evaluate(()=>{window.killWorker=true;});
        await photo('#scan-more [data-capture]','page');
        assert.ok(await p.evaluate(()=>window.detached),'the crashed worker owned the original buffers');
        assert.equal(await p.textContent('#scan-position'),'Page 2 sur 2');
        console.log('OK · Analyse après chaque déclenchement manuel, y compris après perte du worker');

        await press('#scan-reset');
        await p.evaluate(()=>{
            const read=CanvasRenderingContext2D.prototype.getImageData;
            CanvasRenderingContext2D.prototype.getImageData=function(...args) {
                if (document.querySelector('#scan-guide').open) throw new Error('Analysis unavailable');
                return read.apply(this,args);
            };
            const encode=HTMLCanvasElement.prototype.toBlob;
            HTMLCanvasElement.prototype.toBlob=function(cb,...args) {
                encode.call(this,blob=>setTimeout(()=>cb(blob),180),...args);
                window.dispatchEvent(new Event('pagehide'));
            };
        });
        await press(manual);
        await ready();
        await press('#scan-snap');
        await imported();
        assert.equal(await p.textContent('#scan-position'),'Page 1 sur 1');
        console.log('OK · Déclencheur disponible sans guidage, passage en arrière-plan pendant le JPEG');

        await p.reload();
        await press('#scan-identity');
        await p.evaluate(()=>{window.delay=true;});
        await press(manual);
        await p.waitForFunction(()=>window.allow);
        await press('#scan-close');
        await p.evaluate(()=>window.allow());
        await p.waitForFunction(()=>window.tracks.at(-1).readyState==='ended');
        await p.evaluate(()=>{window.deny=true;});
        await press(manual);
        await p.locator('#scan-advice').filter({hasText:'Caméra indisponible'}).waitFor();
        assert.ok(await p.isHidden('#scan-snap'));
        assert.ok(await p.isVisible('#scan-library'));
        assert.ok(await p.isHidden('#scan-native'));
        await press('#scan-close');
        console.log('OK · Webcam sur ordinateur, autorisation tardive et refus');
        assert.deepEqual(errors,[]);
    } finally { await context.close(); }

    async function androidCamera() {
        await p.evaluate(()=>{
            window.sizes=[];
            window.stills=0;
            window.received=0;
            const send=Worker.prototype.postMessage;
            Worker.prototype.postMessage=function(data,...args) {
                if (data?.detail) window.sizes.push(Math.max(data.detail.width,data.detail.height));
                return send.call(this,data,...args);
            };
            const progress=document.querySelector('#scan-progress');
            new MutationObserver(()=>{
                if (!progress.hidden && progress.querySelector('canvas')) window.received++;
            }).observe(progress,{childList:true});
            window.ImageCapture=class {
                constructor(track) { if (track!==window.tracks.at(-1)) throw new Error('Wrong camera'); }
                async takePhoto(settings) {
                    if (settings?.imageWidth!==4096) throw new Error('Wrong resolution');
                    window.stills++;
                    // A sharper still, distinguishable from the 720 x 960 stream.
                    const img=new Image();
                    img.src='data:image/jpeg;base64,'+window.sample();
                    await img.decode();
                    const c=document.createElement('canvas');
                    c.width=2160; c.height=2880;
                    c.getContext('2d').drawImage(img,0,0,c.width,c.height);
                    return new Promise(resolve=>c.toBlob(resolve,'image/jpeg',.97));
                }
            };
        });
        await press('#scan-identity');
        await photo(manual,'recto');
        assert.match(await p.textContent('#scan-face'),/Ajoutez le verso/);
        assert.equal(await p.evaluate(()=>window.sizes[0]),1240,'analyse the full still, not the viewfinder');
        assert.ok(await p.evaluate(()=>window.received>0));
        assert.equal(await p.locator('#scan-progress canvas').count(),0);
        const [front]=await previews();
        await photo('#scan-second [data-capture]','verso');
        assert.equal(await p.evaluate(()=>window.stills),2);
        assert.equal(await p.evaluate(()=>sessionStorage.getItem('prokejem.scanner.camera')),null);
        const both=await previews();
        assert.equal(both.length,2);
        assert.equal(both[0],front);
        assert.notEqual(both[1],front);
        assert.ok(await p.isVisible('#scan-sheet-canvas'));
        const [download]=await Promise.all([p.waitForEvent('download'),press('#file-save')]);
        const pdf=await PDFDocument.load(await fs.readFile(await download.path()));
        assert.equal(pdf.getPageCount(),1);
        assert.equal(pdf.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,2);
        await press('[aria-label="Remplacer le recto"]');
        await p.evaluate(()=>{window.ImageCapture=undefined;});
        await photo('#scan-replace-camera','nouveau recto');
        assert.equal((await previews())[1],both[1]);
        assert.equal(await p.evaluate(()=>window.sizes.at(-1)),960);
        await press('#scan-reset');
        await photo(manual,'page');
        assert.equal((await previews()).length,1);
        await press('#scan-more [data-capture]');
        await ready();
        assert.ok(await p.isVisible('#scan-native'));
        const [picker]=await Promise.all([p.waitForEvent('filechooser'),press('#scan-native')]);
        assert.equal(await picker.element().getAttribute('capture'),'environment');
        assert.ok(await p.evaluate(()=>window.tracks.every(t=>t.readyState==='ended')));
        await p.dispatchEvent('#scan-camera','cancel');
        assert.equal((await previews()).length,1);
        console.log('OK · Android simulé, photo haute résolution en direct, miniature, A4, remplacement, repli et application externe');
    }

    async function silentReturn() {
        await native(manual);
        await p.evaluate(()=>{
            window.dispatchEvent(new Event('focus'));
            document.querySelector('#scan-camera').dispatchEvent(new Event('change'));
        });
        await p.evaluate(()=>{
            Object.defineProperty(document,'hidden',{value:true,configurable:true});
            document.dispatchEvent(new Event('visibilitychange'));
            delete document.hidden;
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await p.waitForTimeout(500);
        assert.ok(await p.isHidden('#scan-progress'),'focus alone is not a photo');
        await p.dispatchEvent('#scan-camera','cancel');
        await p.waitForTimeout(2100);
        assert.ok(await p.isHidden('#notice'));
        // A provider can publish the file after the only change event
        // and make its bytes readable slightly later still.
        await p.evaluate(()=>{
            const input=document.querySelector('#scan-camera'), returned=new DataTransfer();
            window.scene='recto';
            const bytes=Uint8Array.from(atob(window.sample()),c=>c.charCodeAt(0));
            const file=new File([bytes],'recto.jpg',{type:'image/jpeg'});
            const read=file.arrayBuffer.bind(file);
            window.readAttempts=0;
            file.arrayBuffer=async()=>{
                if (++window.readAttempts===1) throw new DOMException('Not ready','NotReadableError');
                return read();
            };
            returned.items.add(file);
            input.files=returned.files;
        });
        await imported();
        assert.equal(await p.evaluate(()=>window.readAttempts),2);
        assert.equal((await previews()).length,1);
        assert.match(await p.textContent('#scan-face'),/Ajoutez le verso/);
        assert.ok(await p.isHidden('#scan-recovery'));
        console.log('OK · Retour tardif du recto sans nouvel événement et lecture temporairement refusée');
    }

    async function retryWithoutLeaving() {
        const [front]=await previews();
        await native('#scan-second [data-capture]');
        await p.evaluate(()=>window.dispatchEvent(new Event('focus')));
        await p.locator('#scan-retake').waitFor();
        assert.match(await p.textContent('#scan-wait-title'),/verso/);
        assert.ok(await p.isHidden('#notice'));
        assert.equal(await p.evaluate(()=>window.options),undefined);
        await p.evaluate(()=>{
            window.stills=0;
            window.ImageCapture=class {
                async takePhoto() {
                    if (++window.stills>1) throw new Error('Unsupported still');
                    const bytes=Uint8Array.from(atob(window.sample()),c=>c.charCodeAt(0));
                    return new Blob([bytes],{type:'image/jpeg'});
                }
            };
        });
        await photo('#scan-retake','verso');
        assert.equal(await p.evaluate(()=>window.stills),1);
        assert.equal(await p.evaluate(()=>sessionStorage.getItem('prokejem.scanner.camera')),null);
        const both=await previews();
        assert.equal(both.length,2);
        assert.equal(both[0],front);
        assert.notEqual(both[1],front);
        assert.ok(await p.isVisible('#scan-sheet-canvas'));
        await press('[aria-label="Remplacer le recto"]');
        await photo('#scan-replace-camera','nouveau recto');
        assert.equal(await p.evaluate(()=>window.stills),2);
        assert.equal((await previews())[1],both[1]);
        assert.ok(await p.isHidden('#scan-recovery'));
        console.log('OK · Retour vide, reprise dans le scanner, photo fixe et repli vidéo, autre face conservée');
    }

    async function lateReturn(recto) {
        const destination=await p.evaluate(()=>JSON.parse(sessionStorage.getItem('prokejem.scanner.camera')));
        assert.deepEqual(Object.keys(destination).sort(),['face','previous','time']);
        assert.equal(destination.face,'Verso');
        await p.reload();
        assert.equal(await p.getAttribute('#scan-identity','aria-pressed'),'true');
        assert.match(await p.textContent(manual),/verso/);
        await p.locator('#scan-recovery').waitFor();
        assert.match(await p.textContent('#scan-wait-message'),/précédentes/);
        await p.evaluate(async()=>{
            window.scene='verso';
            const input=document.querySelector('#scan-camera'), returned=new DataTransfer();
            const bytes=Uint8Array.from(atob(window.sample()),c=>c.charCodeAt(0));
            returned.items.add(new File([bytes],'verso.jpg',{type:'image/jpeg'}));
            input.files=returned.files;
            window.dispatchEvent(new Event('pageshow'));
            input.dispatchEvent(new Event('input'));
            input.dispatchEvent(new Event('change'));
        });
        await p.locator('#scan-studio').waitFor();
        await p.locator('#scanner:not([aria-busy])').waitFor();
        assert.ok(await p.isHidden('#scan-recovery'));
        assert.equal((await previews()).length,1);
        assert.match(await p.textContent('#scan-face'),/Ajoutez le recto/);
        assert.equal(await p.evaluate(()=>sessionStorage.getItem('prokejem.scanner.camera')),null);
        assert.equal(await p.locator('[data-camera]:visible,[data-series]:visible').count(),0);
        const [gallery]=await Promise.all([p.waitForEvent('filechooser'),press('#scan-second [data-gallery]')]);
        assert.equal(await gallery.element().getAttribute('capture'),null);
        await gallery.setFiles(recto);
        await imported();
        assert.match(await p.textContent('#scan-face'),/Les deux faces/);
        await press('[aria-label="Remplacer le verso"]');
        const retake=await native('#scan-replace-camera');
        assert.equal(await p.evaluate(()=>JSON.parse(sessionStorage.getItem('prokejem.scanner.camera')).face),'Verso');
        const old=await previews();
        await retake.setFiles(recto);
        await imported();
        const after=await previews();
        assert.equal(after.length,2);
        assert.equal(after[0],old[0]);
        assert.notEqual(after[1],old[1]);
        console.log('OK · Onglet recréé, retour tardif du verso et remplacement par une nouvelle photo');
    }
}

(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try { await check(browser,true,true); await check(browser,true); await check(browser,false); }
    finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
