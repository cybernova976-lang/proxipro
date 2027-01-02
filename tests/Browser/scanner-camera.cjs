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
    window.liveReads=0;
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
        if (data?.live) window.liveReads++;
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

async function check(browser) {
    const context=await browser.newContext({viewport:{width:375,height:815},hasTouch:true,isMobile:true,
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
    const manual='.scan-open [data-capture]', guided='.scan-open [data-camera]';
    const press=async selector=>{ await p.locator(selector).tap(); };
    const ready=async()=>p.locator('#scan-guide[open] #scan-snap:enabled').waitFor();
    const imported=async()=>{
        await p.locator('#scan-guide').waitFor({state:'hidden'});
        await p.locator('#scan-studio').waitFor();
        await p.locator('#scanner:not([aria-busy])').waitFor();
        assert.ok(await p.isHidden('#notice'),await p.textContent('#notice'));
        assert.ok(await p.evaluate(()=>window.tracks.every(t=>t.readyState==='ended')));
    };
    const photo=async (button,side)=>{
        await p.evaluate(side=>{window.scene=side;},side);
        await press(button);
        await ready();
        assert.ok(await p.isHidden('#scan-handsfree'));
        assert.ok(await p.isHidden('.scan-live svg'));
        assert.ok(await p.isHidden('#scan-series'));
        assert.equal(await p.evaluate(()=>window.options.audio),false);
        assert.equal(await p.evaluate(()=>window.options.video.facingMode.ideal),'environment');
        await press('#scan-snap');
        await imported();
    };
    try {
        await p.goto(origin+'/outils/scanner-document',{timeout:60000});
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

        await press('#scan-reset');
        await p.evaluate(()=>{
            window.scene='page';
            const video=document.querySelector('#scan-guide video');
            // Drop delivery of the callback while frames keep reaching
            // the screen. A stopped stream is covered in scanner.cjs.
            const request=video.requestVideoFrameCallback.bind(video);
            video.requestVideoFrameCallback=()=>request(()=>{ window.callbackLost=true; });
        });
        await press(guided);
        await ready();
        assert.ok(await p.isVisible('#scan-handsfree'));
        await imported();
        assert.ok(await p.evaluate(()=>window.liveReads>0));
        assert.ok(await p.evaluate(()=>window.callbackLost));
        assert.match(await p.textContent('#scan-info'),/Bords détectés/);
        await p.evaluate(()=>{window.killWorker=true;});
        await press('#scan-more summary');
        await photo('#scan-more [data-capture]','page');
        assert.ok(await p.evaluate(()=>window.detached),'the crashed worker owned the original buffers');
        assert.equal(await p.textContent('#scan-position'),'Page 2 sur 2');
        console.log('OK · Prise guidée automatique, ajout manuel malgré la perte du worker');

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
        await press(guided);
        await p.locator('#scan-advice').filter({hasText:'Guidage indisponible'}).waitFor();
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
        const [chooser]=await Promise.all([p.waitForEvent('filechooser'),press('#scan-native')]);
        assert.equal(await chooser.element().getAttribute('capture'),'environment');
        const jpeg=Buffer.from(await p.evaluate(()=>window.sample()),'base64');
        await chooser.setFiles({name:'retour.jpg',mimeType:'image/jpeg',buffer:jpeg});
        await imported();
        assert.match(await p.textContent('#scan-face'),/Ajoutez le verso/);
        assert.equal(await p.evaluate(()=>document.querySelector('#scan-camera').files.length),0);
        await press('#scan-second [data-capture]');
        await p.locator('#scan-advice').filter({hasText:'Caméra indisponible'}).waitFor();
        await Promise.all([p.waitForEvent('filechooser'),press('#scan-native')]);
        const destination=await p.evaluate(()=>JSON.parse(sessionStorage.getItem('prokejem.scanner.camera')));
        assert.deepEqual(Object.keys(destination).sort(),['face','previous','time']);
        assert.equal(destination.face,'Verso');
        await p.reload();
        assert.equal(await p.getAttribute('#scan-identity','aria-pressed'),'true');
        await p.locator('#notice').filter({hasText:'aucune photo'}).waitFor();
        assert.match(await p.textContent('#notice'),/précédentes/);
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
        assert.match(await p.textContent('#scan-face'),/Ajoutez le recto/);
        assert.equal(await p.evaluate(()=>sessionStorage.getItem('prokejem.scanner.camera')),null);
        await p.evaluate(()=>{window.deny=true;});
        assert.equal(await p.locator('[data-camera]:visible,[data-series]:visible').count(),0);
        await press('#scan-second [data-capture]');
        await p.locator('#scan-advice').filter({hasText:'Caméra indisponible'}).waitFor();
        const [gallery]=await Promise.all([p.waitForEvent('filechooser'),press('#scan-library')]);
        assert.equal(await gallery.element().getAttribute('capture'),null);
        await gallery.setFiles({name:'recto.jpg',mimeType:'image/jpeg',buffer:jpeg});
        await imported();
        assert.match(await p.textContent('#scan-face'),/Les deux faces/);
        console.log('OK · Autorisation tardive, refus, appli du téléphone, onglet recréé et retour tardif du verso');
        assert.deepEqual(errors,[]);
    } finally { await context.close(); }
}

(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try { await check(browser); }
    finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
