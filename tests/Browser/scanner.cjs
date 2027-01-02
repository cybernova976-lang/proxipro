// With Playwright on NODE_PATH: node tests/Browser/scanner.cjs http://127.0.0.1:8000
// Uses only synthetic pictures and the public example, never personal files.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { chromium } = require('playwright');
const { PDFDocument, PDFName } = require('pdf-lib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function fixture(page, blank = false) {
    const data = await page.evaluate(blank => {
        const c = document.createElement('canvas');
        c.width = 2240;
        c.height = 1560;
        const ctx = c.getContext('2d');
        ctx.fillStyle = blank ? '#efefef' : '#473526';
        ctx.fillRect(0,0,c.width,c.height);
        if (!blank) {
            ctx.fillStyle = '#fffcf5';
            ctx.fill(new Path2D('M 190 185 L 2060 45 L 2120 1320 L 121 1500 Z'));
            ctx.fillStyle = '#062576';
            ctx.font = 'bold 100px Arial';
            ctx.fillText('TEST', 440, 715);
        }
        return c.toDataURL('image/png').split(',')[1];
    }, blank);
    return { name:'photo.png', mimeType:'image/png', buffer:Buffer.from(data,'base64') };
}

// Exercise the real packaged model and the same camera-independent fallback.
async function checkPageModel(p,click,idle,blocked) {
    const data = await p.evaluate(()=>{
        const c = document.createElement('canvas');
        c.width=720;
        c.height=960;
        const g=c.getContext('2d');
        g.fillStyle='#48404d';
        g.fillRect(0,0,c.width,c.height);
        g.fillStyle='#ae365e';
        g.fillRect(52,59,620,834);
        g.fillStyle='#eeedea';
        g.fill(new Path2D('M115 96 L606 108 L642 846 L77 858 Z'));
        g.fillStyle='#282733';
        g.font='bold 30px Arial';
        g.fillText('Bon de commande',147,185);
        g.font='18px Arial';
        for (let y=250;y<800;y+=44) g.fillText('Article de démonstration                 1 exemplaire',150,y);
        return c.toDataURL('image/png').split(',')[1];
    });
    await p.setInputFiles('#document-file',{name:'feuille.png',mimeType:'image/png',buffer:Buffer.from(data,'base64')});
    await p.locator('#scan-studio').waitFor();
    await idle();
    const info = await p.textContent('#scan-info');
    assert.match(info,/Bords détectés/);
    assert.equal(info.includes('IA sur cet appareil'),!blocked,info);
    await click('#scan-reset');
}

async function curvedPage(page) {
    const data = await page.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 720;
        c.height = 1000;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#292b30';
        ctx.fillRect(0,0,c.width,c.height);
        ctx.fillStyle = '#ffefce';
        ctx.fill(new Path2D('M0 110 H720 V952 Q360 828 0 952 Z'));
        ctx.translate(c.width,c.height);
        ctx.rotate(Math.PI);
        ctx.font = '17px Arial';
        ctx.fillStyle = '#151619';
        for (let i=0;i<16;i++) ctx.fillText('Le bon de livraison de la boutique est disponible.',65,260+i*30);
        return c.toDataURL('image/png').split(',')[1];
    });
    return {name:'courbe.png', mimeType:'image/png', buffer:Buffer.from(data,'base64')};
}

async function checkNotebook(p,click,sample,idle) {
    const data = await p.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 450;
        c.height = 780;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#363342';
        ctx.fillRect(0,0,c.width,c.height);
        ctx.fillStyle = '#f1f0ec';
        ctx.fillRect(0,92,450,688);
        ctx.fillStyle = '#999493';
        for (let x=0;x<c.width;x++) {
            for (let y=136-Math.round(.074*x);y<c.height;y+=8) ctx.fillRect(x,y,1,1);
        }
        ctx.fillStyle = '#163972';
        ctx.fillRect(19,410,85,8);
        return c.toDataURL('image/png').split(',')[1];
    });
    await p.setInputFiles('#document-file',{name:'lignes.png',mimeType:'image/png',buffer:Buffer.from(data,'base64')});
    await idle();
    assert.ok(await p.isVisible('#scan-review'));
    await click('.scan-open-page');
    assert.equal(await p.getAttribute('[data-mode=color]','aria-pressed'),'true');
    await click('[data-mode=document]');
    assert.match(await p.textContent('#scan-info'),/Lignes du cahier redressées/);
    await click('#scan-read');
    assert.match(await p.textContent('#scan-kind'),/Page lignée/);
    const flat = await sample();
    assert.match(await p.textContent('#scan-profile'),/Cahier/);
    assert.ok(await p.isChecked('#scan-paper'));
    await click('#scan-paper');
    assert.ok(!await p.isChecked('#scan-paper'));
    await click('[data-mode=color]');
    assert.ok(await p.isHidden('#scan-stock'));
    await click('[data-mode=document]');
    assert.ok(!await p.isChecked('#scan-paper'));
    await click('#scan-paper');
    assert.deepEqual(await sample(),flat);
    await click('#scan-flatten');
    assert.notDeepEqual(await sample(),flat);
    await click('#scan-flatten');
    assert.deepEqual(await sample(),flat);
    await click('#scan-rotate');
    await click('[data-view=crop]');
    await click('#scan-full');
    assert.ok(await p.isHidden('#scan-curve'));
    await click('#scan-auto');
    await click('#process-file');
    assert.match(await p.textContent('#scan-info'),/Lignes du cahier redressées/);
    await click('#scan-reset');
}

async function guidedCamera(p,width,click) {
    // Test a live stream locally with a synthetic frame. Never access a webcam.
    await p.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 600;
        c.height = 800;
        const ctx = c.getContext('2d');
        window.drawSheet = () => {
            ctx.fillStyle = '#363342';
            ctx.fillRect(0,0,c.width,c.height);
            if (window.hideSheet) return;
            ctx.fillStyle = '#fff9f3';
            ctx.fillRect(68,80,window.cutRight ? 550 : 464,640);
            ctx.fillStyle = '#192c55';
            ctx.font = 'bold 42px Arial';
            ctx.fillText('Bon de livraison',108,165);
            ctx.fillStyle = '#6155ed';
            ctx.fillRect(108,192,380,6);
            ctx.fillStyle = '#b4c2db';
            for (let i=0;i<9;i++) ctx.fillRect(108,270+i*39,i%3===0 ? 270 : 360,10);
            if (window.nextSheet) {
                ctx.fillStyle = '#fff9f3';
                ctx.fillRect(90,110,415,575);
                ctx.fillStyle = '#163972';
                ctx.fillRect(102,375,374,130);
            }
        };
        window.drawSheet();
        window.calls = [];
        navigator.mediaDevices.getUserMedia = async constraints => {
            window.calls.push(constraints);
            const stream = c.captureStream(12);
            window.testTrack = stream.getVideoTracks()[0];
            const track = window.testTrack;
            const paint = () => {
                if (track.readyState==='ended') return;
                if (!window.freezeStream) window.drawSheet();
                setTimeout(paint,80);
            };
            requestAnimationFrame(paint);
            return stream;
        };
    });
    const open = async (series = false) => {
        // Present the sheet after selecting manual mode. On slow test runners
        // the automatic shutter can otherwise fire before the first tap.
        await p.evaluate(()=>{ window.hideSheet=true; window.drawSheet(); });
        await click(series ? '.scan-open [data-series]' : '.scan-open [data-camera]');
        assert.equal(await p.isChecked('#scan-series'),series);
        if (await p.evaluate(() => window.calls.length === 1)) assert.ok(await p.isChecked('#scan-handsfree'));
        await p.uncheck('#scan-handsfree');
        await p.evaluate(()=>{ window.hideSheet=false; window.drawSheet(); });
        await p.locator('#scan-guide.ready').waitFor({timeout:8000});
        assert.ok(await p.isVisible('#scan-snap'));
        assert.equal(await p.evaluate(() => window.calls.at(-1).audio),false);
        const pts = await p.getAttribute('.scan-live polygon','points');
        assert.equal(pts.split(' ').length,4);
    };
    const stopped = async () => {
        assert.equal(await p.isVisible('#scan-guide'),false);
        assert.equal(await p.evaluate(() => window.testTrack.readyState),'ended');
    };
    await open();
    if (width === 375) {
        await p.evaluate(()=>{ window.cutRight=true; });
        await p.locator('#scan-guide.partial #scan-alert-corners[d^=M]').waitFor({timeout:8000});
        assert.match(await p.textContent('#scan-advice'),/Reculez/);
        assert.equal(await p.isVisible('#scan-guide.ready'),false);
        await p.evaluate(()=>{ window.cutRight=false; });
        await p.locator('#scan-guide.ready').waitFor({timeout:8000});
        assert.equal(await p.getAttribute('#scan-alert-corners','d'),'');
        await p.setViewportSize({width:840,height:375});
        await p.waitForFunction(() => document.querySelector('.scan-live svg').clientHeight < 375);
        const shutter = await p.locator('#scan-snap').boundingBox();
        assert.ok(shutter.y >= 0 && shutter.y+shutter.height <= 375);
        await p.setViewportSize({width,height:840});
    }
    await click('#scan-close');
    await stopped();
    await open();
    if (width===320) {
        await p.evaluate(()=>{ window.freezeStream=true; });
        await p.waitForTimeout(300);
        await p.check('#scan-handsfree');
        await p.waitForTimeout(1700);
        assert.ok(await p.isVisible('#scan-guide'),'a stalled stream cannot trigger a burst');
        await p.evaluate(()=>{ window.freezeStream=false; });
    }
    else await click('#scan-snap');
    await p.locator('#scan-studio').waitFor({timeout:12000});
    await stopped();
    assert.equal(await p.textContent('#scan-position'),'Page 1 sur 1');
    assert.match(await p.textContent('#scan-info'),/Bords détectés/);
    await click('#scan-reset');
    if (width === 320) {
        await open(true);
        await p.check('#scan-handsfree');
        await p.getByText('Terminer (1)',{exact:true}).waitFor({timeout:8000});
        await p.getByText('Page déjà prise.',{exact:false}).waitFor({timeout:5000});
        await p.waitForTimeout(1300);
        assert.equal(await p.textContent('#scan-finish'),'Terminer (1)');
        await p.evaluate(() => { window.nextSheet = true; window.drawSheet(); });
        await p.getByText('Terminer (2)',{exact:true}).waitFor({timeout:8000});
        await click('#scan-finish');
        await stopped();
        assert.equal(await p.textContent('#scan-position'),'Page 1 sur 2');
        assert.equal(await p.locator('#scan-strip img').count(),2);
        const [download] = await Promise.all([p.waitForEvent('download'),click('#file-save')]);
        const pdf = await PDFDocument.load(await fs.readFile(await download.path()));
        assert.equal(pdf.getPageCount(),2);
        await click('#scan-reset');
    } else {
        // The notebook runs right up to the edge of the video. Only the
        // illustrated sheet has four printed corners within the frame.
        await p.evaluate(() => {
            const c = document.createElement('canvas');
            c.width = 420;
            c.height = 560;
            const ctx = c.getContext('2d');
            const draw = () => {
                ctx.fillStyle = '#372618';
                ctx.fillRect(0,0,c.width,c.height);
                ctx.fillStyle = '#efe9df';
                ctx.fill(new Path2D('M80 96 H420 V560 H-25 Z'));
                ctx.fillStyle = '#1c2024';
                ctx.fill(new Path2D('M88 104 H318 L330 164 H75 Z M26 398 H377 L390 462 H12 Z'));
                ctx.fillStyle = '#a2221c';
                ctx.fill(new Path2D('M52 276 H352 L357 298 H47 Z'));
            };
            navigator.mediaDevices.getUserMedia = async () => {
                const stream = c.captureStream(12);
                window.testTrack = stream.getVideoTracks()[0];
                const track = window.testTrack;
                const paint = () => {
                    if (track.readyState==='ended') return;
                    draw();
                    setTimeout(paint,80);
                };
                requestAnimationFrame(paint);
                return stream;
            };
        });
        await click('.scan-open [data-camera]');
        await p.check('#scan-handsfree');
        await p.locator('#scan-studio').waitFor({timeout:12000});
        await stopped();
        assert.match(await p.textContent('#scan-info'),/Zone imprimée détectée/);
        assert.ok(await p.isHidden('#scan-review'));
        await click('#scan-reset');

        // A coloured folder extends further than the four paper edges.
        // Exercise the real video, countdown, frozen frame and JPEG import.
        await p.evaluate(() => {
            const button = document.querySelector('#scan-snap');
            window.sawCountdown = false;
            const watch = new MutationObserver(() => {
                const progress = parseFloat(button.style.getPropertyValue('--scan-progress'));
                if (progress>0 && progress<100) {
                    window.sawCountdown = true;
                    watch.disconnect();
                }
            });
            watch.observe(button,{attributes:true,attributeFilter:['style']});
            const c = document.createElement('canvas');
            c.width = 840;
            c.height = 1120;
            const ctx = c.getContext('2d');
            const draw = () => {
                ctx.fillStyle = '#30302e';
                ctx.fillRect(0,0,c.width,c.height);
                ctx.fillStyle = '#c84783';
                ctx.fill(new Path2D('M144 152 H680 L780 961 H32 Z'));
                const paper = ctx.createLinearGradient(0,145,0,912);
                paper.addColorStop(0,'#e6e2de');
                paper.addColorStop(1,'#96897c');
                ctx.fillStyle = paper;
                ctx.fill(new Path2D('M192 156 H640 L740 912 H74 Z'));
                ctx.fillStyle = '#202020';
                ctx.font = 'bold 22px Arial';
                for (let y=285;y<810;y+=52) ctx.fillText('Exemple de document',245,y);
                ctx.fillText('Fin de page',245,878);
                ctx.fillStyle = '#204ea6';
                for (const y of [399,557,711]) ctx.fillRect(174,y,450,9);
                ctx.fillStyle = '#181818';
                ctx.fillRect(74,912,666,2);
            };
            navigator.mediaDevices.getUserMedia = async () => {
                const stream = c.captureStream(12);
                window.testTrack = stream.getVideoTracks()[0];
                const track = window.testTrack;
                const paint = () => {
                    if (track.readyState==='ended') return;
                    draw();
                    setTimeout(paint,80);
                };
                requestAnimationFrame(paint);
                return stream;
            };
        });
        await click('.scan-open [data-camera]');
        await p.check('#scan-handsfree');
        await p.locator('#scan-studio').waitFor({timeout:12000});
        await stopped();
        await p.locator('#scanner:not([aria-busy])').waitFor();
        assert.ok(await p.evaluate(()=>window.sawCountdown));
        assert.equal(await p.locator('#scan-snap').evaluate(b=>b.style.getPropertyValue('--scan-progress')),'');
        assert.match(await p.textContent('#scan-info'),/Bords détectés/);
        assert.ok(await p.isHidden('#scan-review'));
        const measure = () => p.evaluate(() => {
            const c = document.querySelector('#scan-canvas');
            const pixels = c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            let pink = 0, innerPink = 0, ink = 0, footer = 0;
            const dx=Math.ceil(c.width*.015),dy=Math.ceil(c.height*.011);
            for (let i=0;i<pixels.length;i+=4) {
                if (pixels[i]-pixels[i+1]>60) {
                    pink++;
                    const x=(i/4)%c.width,y=Math.floor(i/4/c.width);
                    if (x>=dx && x<c.width-dx && y>=dy && y<c.height-dy) innerPink++;
                }
                if (pixels[i+1]<90) ink++;
                if (i>pixels.length*.9 && pixels[i+1]<90) footer++;
            }
            return {pink,innerPink,ink,footer};
        });
        await click('.scan-open-page');
        await click('[data-mode=document]');
        const margin=await measure();
        assert.ok(margin.pink<25 && margin.ink>1500 && margin.footer>80,JSON.stringify(margin));
        await click('[data-view=crop]');
        assert.ok(!await p.isChecked('#scan-border'));
        await click('#scan-border');
        await click('#process-file');
        const extended=await measure();
        assert.ok(extended.innerPink<25 && extended.ink>1500 && extended.footer>80,JSON.stringify(extended));
        await click('#scan-reset');
    }
    await p.evaluate(() => {
        navigator.mediaDevices.getUserMedia = async () => { throw new DOMException('Denied','NotAllowedError'); };
    });
    await click('.scan-open [data-camera]');
    await p.getByText('Caméra indisponible.',{exact:false}).waitFor();
    assert.equal(await p.isDisabled('#scan-snap'),true);
    const [chooser] = await Promise.all([p.waitForEvent('filechooser'),p.click('#scan-native')]);
    assert.equal(await chooser.element().getAttribute('capture'),'environment');
    assert.equal(await p.isVisible('#scan-guide'),false);
}

async function checkTextPage(p,click,sample,idle) {
    // Repeated rows on bent paper, with a shadow crossing the right margin.
    const data = await p.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 840;
        c.height = 1120;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#303036';
        ctx.fillRect(0,0,c.width,c.height);
        ctx.fillStyle = '#bd4565';
        ctx.fillRect(24,56,792,1008);
        const shade = ctx.createLinearGradient(677,200,737,196);
        for (const [pos,color] of [[0,'#ddd'],[.46,'#ddd'],[.72,'#aaa'],[1,'#ddd']]) {
            shade.addColorStop(pos,color);
        }
        ctx.fillStyle = shade;
        ctx.fillRect(60,80,720,960);
        ctx.fillStyle = '#222';
        for (let x=74;x<637;x+=14) {
            const u = x/720-.5;
            for (let y=175;y<990;y+=26) ctx.fillRect(60+x,y+Math.round(9*u+24*u*u),9,4);
        }
        return c.toDataURL('image/png').split(',')[1];
    });
    await p.setInputFiles('#document-file',{name:'texte.png',mimeType:'image/png',buffer:Buffer.from(data,'base64')});
    await idle();
    await click('.scan-open-page');
    assert.equal(await p.getAttribute('[data-mode=color]','aria-pressed'),'true');
    await click('[data-mode=document]');
    assert.match(await p.textContent('#scan-info'),/Lignes de texte redressées/);
    assert.equal(await p.textContent('#scan-fold-label'),'Atténuer les traces de plis par IA');
    assert.ok(await p.isChecked('#scan-fold') && await p.isChecked('#scan-flatten'));
    assert.ok(await p.isVisible('#scan-sharpen') && await p.isChecked('#scan-sharpen'));
    assert.ok(await p.isVisible('#scan-surface') && await p.isChecked('#scan-surface'));
    const preview = () => p.evaluate(() => {
        const c = document.querySelector('#scan-canvas');
        const pix = c.getContext('2d').getImageData(0,0,c.width,c.height).data;
        let hash = 0;
        for (let i=0;i<pix.length;i+=7) hash = Math.imul(hash,31)+pix[i] | 0;
        return hash;
    });
    const restored = await preview();
    await click('#scan-surface');
    assert.notEqual(await preview(),restored);
    await click('[data-mode=color]');
    assert.ok(await p.isHidden('#scan-surface'));
    await click('[data-mode=document]');
    assert.ok(!await p.isChecked('#scan-surface'));
    await click('#scan-surface');
    assert.equal(await preview(),restored);
    const clean = await sample();
    await click('#scan-sharpen');
    const standard = await sample();
    assert.ok(standard.width < clean.width);
    await click('#scan-fold');
    const raw = await sample();
    assert.ok(raw.gray>standard.gray && raw.ink===standard.ink);
    await click('#scan-flatten');
    await click('[data-mode=color]');
    assert.ok(await p.isHidden('#scan-curve') && await p.isHidden('#scan-binding') && await p.isHidden('#scan-clarity'));
    await click('[data-mode=document]');
    assert.ok(!await p.isChecked('#scan-fold') && !await p.isChecked('#scan-flatten'));
    assert.ok(!await p.isChecked('#scan-sharpen'));
    await click('#scan-flatten');
    await click('#scan-fold');
    assert.deepEqual(await sample(),standard);
    await click('#scan-sharpen');
    assert.deepEqual(await sample(),clean);
    await click('#scan-reset');
}

async function checkBinding(p,click,sample,idle) {
    const data = await p.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 480;
        c.height = 640;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#303036';
        ctx.fillRect(0,0,c.width,c.height);
        const shadow = ctx.createLinearGradient(0,40,0,600);
        for (const [pos,color] of [[0,'#ddd'],[.44,'#ddd'],[.5,'#888'],[.56,'#ddd'],[1,'#ddd']]) {
            shadow.addColorStop(pos,color);
        }
        ctx.fillStyle = shadow;
        ctx.fillRect(30,40,420,560);
        return c.toDataURL('image/png').split(',')[1];
    });
    await p.setInputFiles('#document-file',{name:'livret.png',mimeType:'image/png',buffer:Buffer.from(data,'base64')});
    await idle();
    await click('.scan-open-page');
    assert.equal(await p.getAttribute('[data-mode=color]','aria-pressed'),'true');
    await click('[data-mode=document]');
    assert.ok(await p.isVisible('#scan-fold') && await p.isChecked('#scan-fold'));
    const even = await sample();
    await click('#scan-fold');
    assert.ok((await sample()).gray > even.gray);
    await click('[data-mode=color]');
    assert.ok(await p.isVisible('#scan-fold') && !await p.isChecked('#scan-fold'));
    await click('[data-mode=document]');
    assert.equal(await p.isChecked('#scan-fold'),false);
    await click('#scan-fold');
    assert.deepEqual(await sample(),even);
    await click('#scan-rotate');
    assert.ok(await p.isVisible('#scan-fold'));
    await click('#scan-reset');
}

async function check(browser, width) {
    const mobile = width < 600;
    const context = await browser.newContext({
        viewport:{width,height:840}, hasTouch:mobile, isMobile:mobile,
        locale:'fr-FR', serviceWorkers:'block', extraHTTPHeaders:{DNT:'1'},
    });
    const errors = [];
    let modelRequests = 0;
    const blocked = width===320;
    context.on('page', p => p.on('pageerror', e => errors.push(e.message)));
    await context.addInitScript(site => {
        if (location.origin === site) localStorage.setItem('prokejem_usage_disabled','1');
    }, origin);
    await context.route('**/*', route => {
        const r = route.request(), url = new URL(r.url());
        if (url.hostname === 'static.cloudflareinsights.com' || url.pathname.startsWith('/cdn-cgi/')) return route.abort();
        if (r.method() !== 'GET' || url.origin !== origin) {
            errors.push(r.method() + ' ' + url.pathname);
            return route.abort();
        }
        if (url.pathname.endsWith('/scanner/gate.onnx')) {
            modelRequests++;
            if (blocked) return route.abort();
        }
        return route.continue();
    });
    const p = await context.newPage();
    p.setDefaultTimeout(30000);
    const idle = async () => {
        await p.locator('#scanner:not([aria-busy])').waitFor();
        assert.equal(await p.isVisible('#notice'),false,await p.textContent('#notice'));
    };
    const click = async selector => {
        await p.click(selector);
        await idle();
    };
    const fits = async () => assert.equal(await p.evaluate(() => document.documentElement.scrollWidth - innerWidth),0);
    const save = async selector => {
        const [file] = await Promise.all([p.waitForEvent('download'),click(selector)]);
        return fs.readFile(await file.path());
    };
    try {
        const response = await p.goto(origin + '/outils/scanner-document', {timeout:60000});
        assert.equal(response.status(),200);
        assert.match(response.headers()['permissions-policy'],/camera=\(self\), microphone=\(\)/);
        assert.equal(await p.isVisible('.scan-open [data-camera]'),mobile);
        assert.equal(await p.isVisible('.scan-open [data-capture]'),mobile);
        await fits();
        if (!mobile) {
            for (const w of [780,781,940,1024,1191,1200,1440,width]) {
                await p.setViewportSize({width:w,height:840});
                await fits();
            }
        }
        assert.equal(modelRequests,0);
        await click('#scan-demo');
        await p.locator('#scan-studio').waitFor();
        assert.match(await p.textContent('#scan-info'), /Bords détectés/);
        await fits();
        const sample = () => p.evaluate(() => {
            const c = document.querySelector('#scan-canvas');
            const pix = c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            let ink = 0, blue = 0, gray = 0;
            for (let i=0; i<pix.length; i+=4) {
                if (pix[i]<90) ink++;
                if (pix[i+2]-pix[i]>80) blue++;
                if (pix[i]>130 && pix[i]<221) gray++;
            }
            return {ink,blue,gray,width:c.width,height:c.height};
        });
        assert.equal(await p.getAttribute('[data-mode=color]','aria-pressed'),'true');
        await click('[data-mode=document]');
        const doc = await sample();
        assert.ok(doc.height > doc.width && doc.ink > 1500 && doc.blue > 200);
        await click('[data-view=source]');
        assert.ok((await sample()).gray > 3 * doc.gray);
        await click('[data-view=crop]');
        const point = p.locator('.scan-handle').first();
        const before = await point.boundingBox();
        await point.press('ArrowRight');
        assert.ok((await point.boundingBox()).x > before.x);
        await p.mouse.move(before.x + 22,before.y + 22);
        await p.mouse.down();
        await p.mouse.move(before.x + 34,before.y + 37,{steps:4});
        await p.mouse.up();
        assert.ok((await point.boundingBox()).y > before.y + 10);
        if (mobile) {
            const pos = await point.boundingBox();
            const session = await context.newCDPSession(p);
            const touch = (type, dy) => session.send('Input.dispatchTouchEvent', {
                type, touchPoints:type === 'touchEnd' ? [] : [{x:pos.x + 22,y:pos.y + 22 + dy}],
            });
            await touch('touchStart',0);
            await touch('touchMove',16);
            await touch('touchEnd',0);
            assert.ok((await point.boundingBox()).y > pos.y + 10);
            await session.detach();
        }
        await click('#scan-auto');
        await click('#process-file');
        assert.equal(await p.locator('[data-mode=mono],[data-mode=original]').count(),0);
        await click('[data-mode=color]');
        assert.ok((await sample()).blue > 200);
        await click('[data-mode=document]');
        assert.equal(await p.isChecked('#scan-ocr'),false);
        if (!mobile) {
            await p.check('#scan-ocr');
            const searchable = await save('#file-save');
            const pdf = await PDFDocument.load(searchable);
            assert.ok(pdf.getPage(0).node.Resources().lookup(PDFName.of('Font')).keys().length);
            assert.doesNotMatch(await p.textContent('#scan-saved'),/non reconnu/);
            await p.uncheck('#scan-ocr');
            assert.ok(await p.isHidden('#result'));
        }
        const jpg = await save('#scan-jpg');
        assert.equal(jpg.readUInt16BE(),0xffd8);
        assert.equal(jpg.readUInt16BE(jpg.length-2),0xffd9);
        await p.setInputFiles('#document-file', { name:'page.jpg', mimeType:'image/jpeg', buffer:jpg });
        await idle();
        assert.equal(await p.textContent('#scan-position'),'Page 1 sur 1','The sample must stay out of real documents');
        await click('.scan-open-page');
        await click('[data-view=crop]');
        await click('#scan-full');
        await click('#process-file');
        await click('#scan-back');
        if (mobile) {
            await p.evaluate(()=>{ navigator.mediaDevices.getUserMedia=undefined; });
            await click('#scan-more summary');
            const [chooser]=await Promise.all([p.waitForEvent('filechooser'),p.click('#scan-more [data-capture]')]);
            assert.equal(await chooser.element().getAttribute('capture'),'environment');
            await chooser.setFiles(await fixture(p));
            await p.evaluate(()=>{ delete navigator.mediaDevices.getUserMedia; });
            assert.ok(await p.isHidden('#scan-guide'));
        } else await p.setInputFiles('#document-file',await fixture(p));
        await idle();
        assert.equal(await p.textContent('#scan-position'),'Page 2 sur 2');
        assert.match(await p.textContent('#scan-info'), /Bords détectés/);
        await click('.scan-tile:nth-child(2) .scan-open-page');
        await click('#scan-rotate');
        assert.ok((await sample()).height > (await sample()).width);
        for (let i=0;i<3;i++) await click('#scan-rotate');
        await click('#scan-prev');
        assert.equal(await p.textContent('#scan-position'),'Page 1 sur 2');
        await click('#scan-back');
        await p.check('#scan-hd');
        const pdf = await PDFDocument.load(await save('#file-save'));
        assert.equal(pdf.getPageCount(),2);
        assert.ok(pdf.getPage(0).getWidth() > pdf.getPage(0).getHeight());
        assert.ok(pdf.getPage(1).getWidth() < pdf.getPage(1).getHeight());
        await fits();
        if (!mobile) {
            for (const [link, target] of [['#scan-sign','#pf-work'],['#scan-edit','#editor'],['#scan-compress','#file-panel']]) {
                const [next] = await Promise.all([context.waitForEvent('page'),p.click(link)]);
                await next.locator(target).waitFor({timeout:45000});
                assert.equal(new URL(next.url()).hash,'');
                await next.close();
            }
        }
        p.on('dialog', d=>d.accept());
        await click('.scan-open-page');
        await click('#scan-remove');
        assert.equal(await p.textContent('#scan-position'),'Page 1 sur 1');
        assert.equal(await p.isVisible('#result'),false);
        await click('#scan-reset');
        if (mobile) {
            await checkPageModel(p,click,idle,blocked);
            assert.ok(modelRequests>0);
        }
        await p.setInputFiles('#document-file',{name:'bad.jpg',mimeType:'image/jpeg',buffer:Buffer.from('invalid')});
        await p.locator('#notice').waitFor();
        assert.ok(await p.isVisible('#scan-start'));
        const blank = await fixture(p,true);
        await p.setInputFiles('#document-file',[blank,blank]);
        await idle();
        assert.equal(await p.textContent('#scan-position'),'Page 1 sur 2');
        await click('.scan-open-page');
        assert.equal(await p.isVisible('#scan-outline'),true);
        assert.match(await p.textContent('#scan-info'), /Photo entière/);
        await fits();
        await click('#scan-full');
        await click('#process-file');
        await click('#scan-reset');
        await p.setInputFiles('#document-file',[await fixture(p), await curvedPage(p)]);
        await idle();
        await click('#scan-review');
        await click('[data-mode=document]');
        assert.equal(await p.textContent('#scan-position'),'Page 2 sur 2');
        assert.match(await p.textContent('#scan-info'), /Rotation automatique de 180°/);
        assert.match(await p.textContent('#scan-info'), /peut manquer/);
        assert.equal(await p.isChecked('#scan-flatten'), true);
        const flat = await sample();
        await click('#scan-flatten');
        assert.notDeepEqual(await sample(),flat);
        await click('#scan-flatten');
        assert.deepEqual(await sample(),flat);
        await click('[data-view=source]');
        assert.ok((await sample()).height > flat.height);
        await click('[data-view=crop]');
        await click('#scan-full');
        assert.ok(await p.isHidden('#scan-curve'));
        await click('#scan-auto');
        await click('#process-file');
        assert.deepEqual(await sample(),flat);
        await click('#scan-reset');
        if (width===375) await checkNotebook(p,click,sample,idle);
        if (width===375) await checkTextPage(p,click,sample,idle);
        if (mobile) await guidedCamera(p,width,click);
        await checkBinding(p,click,sample,idle);
        await fits();
        assert.deepEqual(errors,[]);
        console.log('OK',width,'px · détection, coins, rendus, rotation, JPG, PDF multipage, ordre, erreurs, aucun envoi de fichier',mobile?'et caméra simulée':'et transfert aux trois outils PDF');
    } finally { await context.close(); }
}

(async()=>{
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try { for (const width of [1280,375,320]) await check(browser,width); }
    finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
