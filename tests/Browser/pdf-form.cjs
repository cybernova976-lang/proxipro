// With Playwright on NODE_PATH: node tests/Browser/pdf-form.cjs http://127.0.0.1:8000
// Generated fixtures only. Allow same-origin reads, including the PDF worker.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {chromium} = require('playwright');
const {PDFDocument, PDFName, degrees, rgb} = require('pdf-lib');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;

async function interactive() {
    const pdf = await PDFDocument.create();
    const first = pdf.addPage([600,800]), second = pdf.addPage([600,800]);
    const form = pdf.getForm();
    const name = form.createTextField('Prénom');
    name.addToPage(first,{x:65,y:685,width:230,height:23});
    name.addToPage(second,{x:65,y:685,width:230,height:23});
    form.createCheckBox('Accord').addToPage(first,{x:65,y:625,width:18,height:18});
    const choice = form.createDropdown('Ville');
    choice.addOptions(['Lyon','Paris']);
    choice.addToPage(first,{x:65,y:570,width:110,height:25});
    const group = form.createRadioGroup('Horaire');
    group.addOptionToPage('Matin',first,{x:65,y:510,width:18,height:18});
    group.addOptionToPage('Soir',first,{x:115,y:510,width:18,height:18});
    const code = form.createTextField('Code');
    code.setMaxLength(5);
    code.addToPage(second,{x:65,y:600,width:160,height:22});
    const locked = form.createTextField('Référence');
    locked.setText('A57');
    locked.addToPage(second,{x:65,y:540,width:160,height:22});
    locked.enableReadOnly();
    const third = pdf.addPage([400,600]);
    third.setCropBox(10,20,370,545);
    third.setRotation(degrees(90));
    return {name:'inscription.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}

async function printedBoxes() {
    const pdf = await PDFDocument.create();
    const paper = pdf.addPage([600,800]);
    paper.drawText('Office use only',{x:40,y:730,size:12});
    for (const [cy,side] of [[100,6],[114,10],[132,16]]) {
        paper.drawRectangle({x:100-side/2,y:800-cy-side/2,width:side,height:side,borderColor:rgb(0,0,0),borderWidth:.8});
        paper.drawText('Option',{x:123,y:796-cy,size:10});
    }
    return {name:'cases.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())};
}

async function removeDocument(page) {
    await page.click('#pf-close');
    await page.click('#pf-discard');
    await page.waitForSelector('#pf-welcome:not([hidden])');
}

async function checkDrafts(page) {
    const url=origin+'/outils/remplir-formulaire-pdf';
    const saved='#pf-save-status[data-state=saved]';
    await page.goto(url);
    await page.setInputFiles('#document-file',await interactive());
    await page.fill('#pf-sheet .pf-native input','Clara');
    await page.click('#pf-next');
    await page.fill('#pf-sheet [title=Code] input','75001');
    await page.click('#pf-toggle-side');
    await page.click('#pf-in');
    await page.click('#pf-pause');
    await page.waitForSelector('#pf-drafts .primary');
    assert.match(await page.textContent('#pf-draft-list'),/Page 2 sur 3/);
    await page.click('#pf-drafts .primary');
    await page.waitForSelector('#pf-sheet[data-index="1"]');
    assert(await page.isHidden('#pf-side'));
    assert.match(await page.innerText('#pf-zoom'),/125/);
    assert.equal(await page.inputValue('#pf-sheet [title=Code] input'),'75001');
    await page.click('#pf-next');
    await page.locator('#pf-sheet[data-index="2"]').click({position:{x:120,y:110}});
    await page.fill('#pf-sheet .pf-input','À conserver');
    await page.selectOption('#pf-page','0');
    await page.waitForSelector('#pf-sheet[data-index="0"]');
    await page.waitForSelector(saved);
    await page.reload();
    await page.click('#pf-drafts .primary');
    await page.waitForSelector(saved);
    const pdf=await download(page);
    assert.equal(pdf.getForm().getTextField('Prénom').getText(),'Clara');
    assert.equal(pdf.getForm().getTextField('Code').getText(),'75001');
    assert(pdf.getPage(2).node.Resources().lookup(PDFName.of('XObject')).keys().length>0);
    await page.click('#pf-pause');
    await page.click('#sample');
    await page.waitForSelector(saved);
    await page.click('#pf-pause');
    await page.waitForFunction(()=>document.querySelectorAll('#pf-draft-list .primary').length===2);
    await page.click('#pf-draft-list button:last-child');
    await page.click('#pf-storage-confirm');
    await page.waitForFunction(()=>document.querySelectorAll('#pf-draft-list .primary').length===1);
    await page.click('#pf-drafts .primary');
    await page.waitForSelector(saved);
    // A second tab takes over this draft. Editing in the first must not
    // overwrite it, and an independent copy can be saved on request.
    const other=await page.context().newPage();
    await other.goto(url);
    await other.click('#pf-drafts .primary');
    await other.waitForSelector(saved);
    await other.close();
    await page.fill('#pf-sheet .pf-native input','Ana');
    await page.waitForSelector('#pf-save-status[data-state=error]');
    await page.click('#pf-storage-options');
    await page.click('#pf-storage-confirm');
    await page.waitForSelector(saved);
    assert.equal(await page.inputValue('#pf-sheet .pf-native input'),'Ana');
    await page.click('#pf-storage-options');
    await page.click('#pf-storage-confirm');
    await page.waitForSelector('#pf-save-status[data-state=off]');
    await page.reload();
    await page.waitForSelector('#browse:enabled');
    assert(!await page.isChecked('#pf-auto'));
    await page.waitForSelector('#pf-draft-list .primary');
    assert.equal(await page.locator('#pf-draft-list .primary').count(),1);
    await page.addInitScript(()=>{
        const now=Date.now.bind(Date);
        Date.now=()=>now()+8*86400000;
    });
    await page.click('#sample');
    await page.waitForSelector('#pf-save-status[data-state=off]');
    await page.reload();
    await page.waitForSelector('#browse:enabled');
    await page.evaluate(()=>new Promise((resolve,reject)=>{
        const request=indexedDB.open('prokejem-formulaires');
        request.onerror=()=>reject(request.error);
        request.onsuccess=()=>{
            const db=request.result;
            const tx=db.transaction([...db.objectStoreNames]);
            for (const name of db.objectStoreNames) {
                const count=tx.objectStore(name).count();
                count.onsuccess=()=>{if (count.result) reject(new Error('Expired '+name));};
            }
            tx.oncomplete=()=>{db.close();resolve();};
        };
    }));
    assert(await page.isHidden('#pf-drafts'));
    await page.check('#pf-auto');
    await page.addInitScript(()=>Object.defineProperty(window,'indexedDB',{get(){throw new Error('blocked');}}));
    await page.reload();
    await page.click('#sample');
    await page.waitForSelector('#pf-save-status[data-state=error]');
    await page.click('.pf-guide[title=Ville]');
    await page.fill('#pf-value','Test');
    assert.equal((await download(page)).getPageCount(),1);
    console.log('OK pause, draft recovery, rotated annotation, separate drafts, deletion, opt-out and blocked storage');
}

async function checkContinuous(page) {
    const scroll=page.locator('#pf-scroll');
    const active=index=>page.waitForFunction(i=>document.querySelector('#pf-sheet')?.dataset.index===String(i) &&
        document.querySelector('#pf-page').value===String(i) &&
        document.querySelectorAll('#pf-numbers button')[i]?.getAttribute('aria-current')==='page',index);
    const field=page.locator('.pf-page[data-index="1"] [title=Ville] input');
    const name=page.locator('[title=Nom] input');
    const position=()=>scroll.evaluate(s=>{
        const page=document.querySelector('#pf-sheet').getBoundingClientRect();
        return (s.getBoundingClientRect().top+s.clientHeight/2-page.top)/page.height;
    });
    assert.equal(await page.locator('#pf-stack .pf-page').count(),12);
    await field.waitFor();
    const width=(await scroll.boundingBox()).width;
    await name.fill('Camille');
    await name.evaluate(n=>n.setSelectionRange(2,5));
    await page.click('#pf-toggle-side');
    assert(await page.isHidden('#pf-side'));
    assert.equal(await page.getAttribute('#pf-toggle-side','aria-expanded'),'false');
    assert((await scroll.boundingBox()).width>width+250);
    assert.deepEqual(await name.evaluate(n=>[n===document.activeElement,n.selectionStart,n.selectionEnd]),[true,2,5]);
    // Both pages are visible. The second page must accept input on the first click.
    await scroll.evaluate(s=>{s.scrollTop=s.querySelector('[data-index="1"]').offsetTop-s.querySelector('.pf-page').offsetTop-s.clientHeight*.59;});
    await active(0);
    await field.click();
    await active(1);
    await page.keyboard.type('Lyon');
    assert.equal(await field.inputValue(),'Lyon');
    await scroll.hover();
    await page.mouse.wheel(0,720);
    await page.waitForFunction(()=>document.querySelector('#pf-sheet').getBoundingClientRect().top<document.querySelector('#pf-scroll').getBoundingClientRect().top-50);
    const center=await position();
    await page.click('#pf-toggle-side');
    assert(await page.isVisible('#pf-side'));
    assert(Math.abs(await position()-center)<.005);
    await page.click('#pf-in');
    assert(Math.abs(await position()-center)<.005);
    await page.click('#pf-zoom');
    await scroll.hover();
    await page.mouse.wheel(0,-1000);
    await active(0);
    assert.equal(await name.inputValue(),'Camille');
    await scroll.evaluate(s=>{s.scrollTop=s.scrollHeight;});
    await active(11);
    assert(await page.locator('.pf-page>canvas').count()<=4);
    await page.setViewportSize({width:390,height:844});
    await page.tap('#pf-toggle-side');
    assert(await page.isHidden('#pf-side'));
    await page.selectOption('#pf-page','6');
    await active(6);
    await page.waitForFunction(()=>document.querySelector('.pf-page[data-index="7"] canvas'));
    await page.setViewportSize({width:844,height:390});
    await page.waitForFunction(()=>{
        const area=document.querySelector('#pf-scroll').getBoundingClientRect();
        const paper=document.querySelector('.pf-page[data-index="6"]').getBoundingClientRect();
        return paper.top<area.top+area.height/2 && paper.bottom>area.top+area.height/2;
    });
    await active(6);
    await page.tap('#pf-toggle-side');
    await page.setViewportSize({width:1366,height:900});
    await page.selectOption('#pf-page','11');
    await active(11);
    await page.click('#pf-review');
    await page.waitForSelector('.pf-review');
    await scroll.evaluate(s=>{s.scrollTop=0;});
    await active(0);
    await page.waitForSelector('.pf-page[data-index="1"] canvas');
    assert.equal(await scroll.locator('.pf-input').count(),0);
    await page.click('#pf-review');
    assert.equal(await field.inputValue(),'Lyon');
    await field.fill('');
    await page.click('#pf-numbers button:first-child');
    await active(0);
    console.log('OK continuous scroll, adjacent input, reversible sidebar, zoom, page 12 and preview');
}

async function checkPagesAndDates(page) {
    const pdf=await PDFDocument.create();
    const pages=Array.from({length:12},(_,i)=>{
        const sheet=pdf.addPage([600,800]);
        sheet.drawText('Inscription - page '+(i+1),{x:48,y:744,size:16});
        return sheet;
    });
    const form=pdf.getForm();
    const date=form.createTextField('Date de naissance');
    date.setMaxLength(8);
    date.enableCombing();
    for (const sheet of [pages[0],pages[11]]) date.addToPage(sheet,{x:65,y:600,width:160,height:20});
    form.createTextField('Nom').addToPage(pages[0],{x:65,y:655,width:250,height:22});
    form.createTextField('Ville').addToPage(pages[1],{x:65,y:690,width:250,height:22});
    await page.setInputFiles('#document-file',{name:'demande.pdf',mimeType:'application/pdf',buffer:Buffer.from(await pdf.save())});
    const boxes=page.locator('.pf-native .pf-cells');
    await page.waitForSelector('.pf-native[title="Date de naissance"]');
    assert.equal(await page.locator('#pf-numbers button').count(),12);
    await page.waitForFunction(()=>document.querySelectorAll('#pf-numbers canvas').length===12);
    const strip=page.locator('#pf-numbers');
    assert(await strip.isVisible());
    const previous=await strip.locator('canvas').last().evaluate(c=>c.toDataURL());
    for (const width of [1560,1141,1041,1024,981,941,820,801,800,681,615,390,320]) {
        await page.setViewportSize({width,height:860});
        assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'page strip overflow at '+width);
        assert(await page.locator('.pf-nav').evaluate(n=>n.scrollWidth<=n.clientWidth+1),'clipped commands at '+width);
        const rail=await strip.boundingBox(), paper=await page.locator('#pf-scroll').boundingBox();
        assert(width>1040 ? rail.x+rail.width<=paper.x+1 : rail.y+rail.height<=paper.y+1,'preview placement at '+width);
    }
    await page.setViewportSize({width:1366,height:900});
    await checkContinuous(page);
    await page.click('#pf-toggle-pages');
    assert(await strip.isHidden());
    await page.click('#pf-toggle-pages');
    assert(await strip.isVisible());
    await page.fill('[title=Nom] input','Marie Dupont');
    await page.locator('[title=Nom] input').evaluate(n=>n.setSelectionRange(6,12));
    await page.click('#pf-inline-bold');
    await page.click('#pf-inline-italic');
    const spans=page.locator('[title=Nom] .pf-styled span');
    assert.deepEqual(await spans.evaluateAll(nodes=>nodes.map(n=>[n.textContent,n.style.fontWeight,n.style.fontStyle])),
        [['Marie ','400','normal'],['Dupont','700','italic']]);
    const direct=page.locator('.pf-native[title="Date de naissance"] input');
    await direct.click();
    assert(await direct.evaluate(input=>input===document.activeElement));
    await page.keyboard.type('15-04-1990');
    assert.equal(await direct.inputValue(),'15-04-1990');
    assert.equal(await page.inputValue('#pf-value'),'15-04-1990');
    await page.waitForFunction(before=>document.querySelector('#pf-numbers button:last-child canvas').toDataURL()!==before,previous);
    await page.locator('[title=Nom] input').focus();
    assert(await boxes.isVisible());
    assert.equal(await boxes.textContent(),'15041990');
    const original=await download(page);
    assert.equal(original.getPageCount(),12);
    assert.equal(original.getForm().getTextField('Nom').getText(),'Marie Dupont');
    const field=original.getForm().getTextField('Date de naissance');
    assert.equal(field.getText(),'15041990');
    assert(field.isCombed());
    const widget=original.getForm().getTextField('Nom').acroField.getWidgets()[0];
    const appearance=original.context.lookup(widget.getNormalAppearance());
    assert(appearance.dict.lookup(PDFName.of('Resources')).lookup(PDFName.of('Font')).has(PDFName.of('Helvetica-BoldOblique')));
    await direct.click();
    await page.click('#pf-inline-free');
    assert(await direct.evaluate(input=>input===document.activeElement));
    await page.keyboard.type('15-04-1990');
    assert.equal(await page.inputValue('#pf-value'),'15-04-1990');
    await page.click('#pf-undo');
    await page.click('#pf-undo');
    assert.equal(await boxes.textContent(),'15041990');
    await page.click('#pf-redo');
    await page.click('#pf-redo');
    await page.setViewportSize({width:375,height:844});
    await page.tap('#pf-overview');
    await page.waitForFunction(()=>document.querySelectorAll('#pf-thumbnails canvas').length===12);
    await page.tap('#pf-thumbnails button:last-child');
    await page.waitForFunction(()=>document.querySelector('#pf-page').value==='11');
    assert(await page.isVisible('#pf-sheet[data-index="11"]'));
    assert.equal(await page.inputValue('.pf-native input'),'15-04-1990');
    await page.tap('#pf-numbers button:first-child');
    await page.waitForSelector('#pf-sheet [title=Nom] input');
    await page.tap('#pf-numbers button:nth-child(2)');
    await page.waitForFunction(()=>document.querySelector('#pf-page').value==='1');
    await page.tap('#pf-numbers button:first-child');
    await page.waitForSelector('#pf-sheet [title=Nom] input');
    await direct.tap();
    assert(await direct.evaluate(input=>input===document.activeElement));
    await page.tap('#pf-inline-free');
    assert(await direct.evaluate(input=>input===document.activeElement));
    await page.keyboard.type('16/04/1990');
    assert.equal(await boxes.textContent(),'16041990');
    await page.tap('#pf-inline-free');
    await page.keyboard.type('15-04-1990');
    assert.equal(await page.locator('#pf-numbers .answered').count(),2);
    const copy=await download(page);
    const continuous=copy.getForm().getTextField('Date de naissance');
    assert(!continuous.isCombed());
    assert.equal(continuous.getText(),'15-04-1990');
    await removeDocument(page);
    await page.setViewportSize({width:1366,height:900});
    console.log('OK 12 pages, thumbnails, date separators, free text, partial bold/italic and editable PDF fields');
}

async function checkPrintedBoxes(page) {
    const sheet=page.locator('#pf-sheet');
    const click=async(x,y)=>{
        const scale=(await sheet.boundingBox()).width/600;
        await sheet.click({position:{x:x*scale,y:y*scale}});
    };
    const fitted=async(types)=>{
        const marks=await sheet.evaluate(paperNode=>Array.from(paperNode.querySelectorAll('.pf-answer'),node=>{
            const rect=node.getBoundingClientRect(), paper=node.parentElement.getBoundingClientRect();
            const ratio=600/paper.width;
            return {type:node.dataset.type,x:(rect.x-paper.x+rect.width/2)*ratio,
                y:(rect.y-paper.y+rect.height/2)*ratio,side:rect.width*ratio};
        }));
        assert.deepEqual(marks.map(m=>m.type),types);
        marks.forEach(({x,y,side},i)=>{
            assert(Math.abs(x-100)<.6 && Math.abs(y-[100,114,132][i])<.6,'off-centre checkbox');
            assert(Math.abs(side-[6,10,16][i])<1.6,'incorrect checkbox size');
        });
        assert(await page.isHidden('#pf-warning'));
        assert.equal(await sheet.locator('.pf-move:visible,.pf-grip:visible').count(),0);
    };
    // Nothing is filled or suggested automatically in a reserved section.
    assert.equal(await sheet.locator('.pf-guide').count(),0);
    await fitted([]);
    await click(255,195);
    assert.equal(await sheet.locator('.pf-input').evaluate(n=>getComputedStyle(n.parentElement).outlineStyle),'none');
    await page.keyboard.type('Test');
    assert.equal(await page.inputValue('#pf-value'),'Test');
    assert.equal(await sheet.locator('.pf-grip:visible').count(),1);
    await page.click('#pf-undo');
    await fitted([]);
    await click(101,101);
    await page.click('[data-place=cross]');
    await click(98,116);
    await click(100,132);
    await fitted(['tick','cross','cross']);
    await click(100,132);
    await fitted(['tick','cross']);
    await page.click('#pf-undo');
    await page.uncheck('#guides');
    await page.click('[data-place=tick]');
    await click(100,114);
    await page.click('#pf-in');
    await fitted(['tick','tick','cross']);
    // At phone scale, the browser may aim a tap at a nearby filled button.
    await page.click('#pf-zoom');
    await page.setViewportSize({width:390,height:844});
    await page.locator('#pf-scroll').scrollIntoViewIfNeeded();
    const tapMiddle=async()=>{
        const rect=await sheet.boundingBox();
        await page.touchscreen.tap(rect.x+rect.width/6,rect.y+rect.width*114/600);
    };
    const types=()=>sheet.locator('.pf-checked').evaluateAll(nodes=>nodes.map(n=>n.dataset.type));
    await tapMiddle();
    assert.deepEqual(await types(),['tick','cross']);
    await tapMiddle();
    assert.deepEqual(await types(),['tick','cross','tick']);
    await page.setViewportSize({width:1366,height:900});
    await page.click('#pf-review');
    await page.waitForSelector('.pf-review');
    const result=await download(page);
    assert.equal(result.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,3);
    await removeDocument(page);
    console.log('OK small and large boxes, free typing, toggling, zoom and export');
}

async function scan(page) {
    const data = await page.evaluate(()=>{
        const canvas=document.createElement('canvas');
        Object.assign(canvas,{width:1200,height:1550});
        const ctx=canvas.getContext('2d');
        const paper=ctx.createLinearGradient(0,0,1200,1550);
        paper.addColorStop(0,'#fff'); paper.addColorStop(1,'#bfc4cd');
        ctx.fillStyle=paper;
        ctx.fillRect(0,0,1200,1550);
        ctx.rotate(.035);
        ctx.fillStyle=ctx.strokeStyle='#1f2230';
        ctx.font='25px Arial';
        ctx.fillText('Nom',90,250);
        ctx.strokeRect(940,45,140,175);
        ctx.setLineDash([3,5]);
        ctx.lineWidth=2;
        ctx.beginPath(); ctx.moveTo(165,250); ctx.lineTo(950,250); ctx.stroke();
        ctx.setLineDash([]);
        ctx.strokeRect(90,330,25,25);
        ctx.fillText('Oui',132,352);
        for(let i=0;i<5;i++) ctx.strokeRect(90+34*i,430,26,26);
        return canvas.toDataURL('image/jpeg',.92).split(',')[1];
    });
    return {name:'photo.jpg',mimeType:'image/jpeg',buffer:Buffer.from(data,'base64')};
}

async function download(page) {
    const [file]=await Promise.all([page.waitForEvent('download'), page.click('#download')]);
    assert.match(file.suggestedFilename(),/-rempli\.pdf$/);
    return PDFDocument.load(await fs.readFile(await file.path()));
}

async function run(page) {
    const problems=[];
    page.on('pageerror',e=>problems.push(e.message));
    await page.context().route('**/*',route=>{
        const req=route.request();
        const grant = require('./tool-export-fixture.cjs')(route, origin);
        if (grant) return grant;
        if (req.method()==='GET' && new URL(req.url()).origin===origin) return route.continue();
        if (req.method()==='POST') {
            try {
                assert.equal(new URL(req.url()).origin,origin);
                assert.deepEqual(Object.keys(req.postDataJSON()).sort(),['event','mode','page']);
                assert.doesNotMatch(req.postData(),/Élodie|\.pdf|\.jpg/);
            } catch {problems.push('Unexpected request body');}
        }
        return route.abort();
    });
    const res=await page.goto(origin+'/outils/remplir-formulaire-pdf');
    assert.equal(res.status(),200);
    const widths=async()=>{
        for (const width of [1440,1024,820,390,320]) {
            await page.setViewportSize({width,height:860});
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow at '+width);
        }
    };
    await widths();
    await page.click('#sample');
    await page.waitForSelector('.pf-guide');
    assert.equal(await page.locator('.pf-guide[data-type=text]').count(),5);
    assert.equal(await page.locator('.pf-guide[data-type=tick]').count(),2);
    await page.click('#pf-jump');
    assert.equal(await page.innerText('#pf-label'),'Nom et prénom');
    await page.fill('#pf-value','Élodie Exemple');
    await page.press('#pf-value','Tab');
    assert.equal(await page.innerText('#pf-label'),'Adresse e-mail');
    await page.click('#pf-values button');
    assert.equal(await page.inputValue('#pf-value'),'Élodie Exemple');
    await page.fill('#pf-value','elo@example.org');
    await page.click('#pf-done');
    await widths();
    await page.setViewportSize({width:1366,height:900});
    await page.click('.pf-guide[data-type=tick]');
    assert.equal(await page.innerText('#pf-total'),'3 réponses');
    await page.click('#pf-undo');
    assert.equal(await page.innerText('#pf-total'),'2 réponses');
    await page.click('#pf-redo');
    await page.click('[data-place=date]');
    await page.click('.pf-guide[title="Fait le"]');
    assert.match(await page.inputValue('#pf-value'),/^\d\d\/\d\d\/\d{4}$/);
    await page.click('.pf-guide[data-type=sign]');
    const pad=await page.locator('#signature-pad').boundingBox();
    await page.mouse.move(pad.x+50,pad.y+75);
    await page.mouse.down();
    for(const [x,y] of [[85,48],[63,90],[142,65],[195,80]]) await page.mouse.move(pad.x+x,pad.y+y,{steps:5});
    await page.mouse.up();
    await page.click('#pf-sign-ok');
    await page.click('#pf-pause');
    await page.click('#pf-drafts .primary');
    await page.waitForSelector('#pf-sheet .pf-answer[data-type=sign] canvas');
    await page.click('#pf-close');
    await page.click('#pf-stay');
    await page.click('#pf-review');
    await page.waitForSelector('.pf-review');
    assert.equal(await page.locator('.pf-target').count(),0);
    const sample=await download(page);
    assert.equal(sample.getPageCount(),1);
    assert.equal(sample.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,5);
    await page.click('#pf-review');
    await page.click('[data-place=select]');
    const line=page.locator('.pf-text-layer span').filter({hasText:'Nom et prénom'}).first();
    await line.click();
    assert.equal(await page.inputValue('#pf-extract'),'Nom et prénom');
    // Do not write to the test runner's real clipboard.
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{value:{
        writeText:async text=>{window.copied=text;},
    }}));
    await page.click('#pf-copy');
    assert.equal(await page.evaluate(()=>window.copied),'Nom et prénom');
    await page.click('#pf-insert');
    await page.click('.pf-guide[title=Ville]');
    assert.equal(await page.inputValue('#pf-value'),'Nom et prénom');
    await page.click('[data-place=select]');
    await page.locator('.pf-print').filter({hasText:'Nom et prénom'}).click();
    await page.click('#pf-edit-answer');
    await page.fill('#pf-value','Ville Test');
    await page.locator('#pf-value').evaluate(text=>{text.focus();text.setSelectionRange(6,10);});
    await page.click('#pf-copy-value');
    assert.equal(await page.evaluate(()=>window.copied),'Test');
    await page.click('#pf-select-all');
    await page.click('#pf-copy-value');
    assert.equal(await page.evaluate(()=>window.copied),'Ville Test');
    await page.click('[data-ink="#154bcc"]');
    assert.equal(await page.locator('.pf-answer.active textarea').evaluate(x=>getComputedStyle(x).color),'rgb(21, 75, 204)');
    const initialTop=await page.locator('.pf-answer.active').evaluate(x=>parseFloat(x.style.top));
    await page.click('#pf-down');
    assert(await page.locator('.pf-answer.active').evaluate(x=>parseFloat(x.style.top))>initialTop);
    await page.click('#pf-up');
    await page.click('[data-place=select]');
    await page.click('#pf-correct');
    const [editor]=await Promise.all([page.context().waitForEvent('page'),page.click('#pf-editor')]);
    await editor.waitForSelector('#editor:not([hidden])',{timeout:50000});
    assert.match(await editor.innerText('#filename'),/-copie\.pdf$/);
    await editor.close();
    await page.click('#pf-back');
    const chooseFile=async fixture=>{
        const [picker]=await Promise.all([page.waitForEvent('filechooser'),page.click('#pf-replace')]);
        await picker.setFiles(fixture);
    };
    await chooseFile(await interactive());
    await page.click('#pf-stay');
    await chooseFile({name:'invalid.pdf',mimeType:'application/pdf',buffer:Buffer.from('x')});
    await page.click('#pf-discard');
    await page.waitForSelector('#notice:not([hidden])');
    assert.equal(await page.inputValue('.pf-answer[title=Ville] textarea'),'Ville Test');
    assert.match(await page.innerText('#notice'),/conservé/);
    await chooseFile(await interactive());
    await page.click('#pf-discard');
    await page.waitForSelector('.pf-native input');
    assert.equal(await page.innerText('#pf-total'),'0 réponse');
    assert(await page.isDisabled('#pf-undo'));
    assert.equal(await page.inputValue('#pf-extract'),'');
    assert.equal(await page.locator('#pf-values button').count(),0);
    assert.equal(page.url(),origin+'/outils/remplir-formulaire-pdf');
    console.log('OK selection, local copy, editing, document replacement and cancellation');
    console.log('OK layout, guided entry, reuse, undo, redo, date, signing, preview and PDF');

    const open=async fixture=>{
        await page.setInputFiles('#document-file',fixture);
        await page.waitForSelector('#pf-work:not([hidden]), #notice:not([hidden])');
        assert.equal(await page.textContent('#notice'),'');
    };
    await page.click('[data-ink="#154bcc"]');
    await page.fill('.pf-native input','Élodie');
    await page.click('.pf-native[data-type=tick]');
    await page.selectOption('.pf-native select','Lyon');
    await page.locator('.pf-native[data-type=radio]').last().click();
    await page.click('#pf-next');
    await page.waitForSelector('#pf-sheet .pf-native[title=Code]');
    assert.equal(await page.inputValue('#pf-sheet .pf-native[title="Prénom"] input'),'Élodie');
    assert.equal(await page.locator('#pf-sheet .pf-native').count(),2);
    await page.fill('.pf-native[title=Code] input','75001');
    await page.click('#pf-next');
    await page.waitForFunction(()=>document.querySelector('#pf-page').value==='2');
    await page.locator('#pf-sheet').click({position:{x:120,y:110}});
    await page.fill('#pf-value','EXEMPLE');
    await page.click('#pf-review');
    await page.waitForSelector('.pf-review');
    const ink=await page.locator('#pf-sheet canvas').evaluate(c=>{
        const ratio=c.width/c.clientWidth;
        const pixels=c.getContext('2d').getImageData(116*ratio,87*ratio,122*ratio,40*ratio).data;
        return pixels.some((b,i)=>i%4===0 && b<100);
    });
    assert(ink,'annotation missing from the rotated, cropped page');
    const copy=await download(page);
    const form=copy.getForm();
    assert.equal(copy.getPageCount(),3);
    assert.equal(form.getTextField('Prénom').getText(),'Élodie');
    assert.match(form.getTextField('Prénom').acroField.getDefaultAppearance(),/0\.08235 0\.29412 0\.8 rg/);
    assert.equal(form.getTextField('Code').getText(),'75001');
    assert.equal(form.getCheckBox('Accord').isChecked(),true);
    assert.equal(form.getDropdown('Ville').getSelected()[0],'Lyon');
    assert.equal(form.getRadioGroup('Horaire').getSelected(),'Soir');
    assert.equal(form.getTextField('Référence').getText(),'A57');
    assert(form.getTextField('Référence').isReadOnly());
    await removeDocument(page);
    console.log('OK native text, repeated fields, check, dropdown, radio, locked field and rotated pages');

    await open(await printedBoxes());
    await checkPrintedBoxes(page);
    await checkPagesAndDates(page);
    await open(await scan(page));
    assert.equal(await page.locator('.pf-guide[data-type=photo]').count(),1);
    const guide=page.locator('.pf-guide[data-type=text]').first();
    assert.match(await guide.evaluate(g=>g.style.transform),/rotate\([12]\.?\d*deg\)/);
    await guide.click();
    await page.fill('#pf-value','Exemple');
    await page.click('.pf-guide[data-type=tick]');
    await page.click('.pf-guide[data-type=text]');
    assert(await page.locator('.pf-answer.active input').evaluate(n=>n===document.activeElement));
    await page.keyboard.type('98765');
    assert.equal(await page.textContent('.pf-cells'),'98765');
    await page.click('#pf-free');
    await page.fill('#pf-value','98-765');
    await page.locator('#pf-value').evaluate(n=>n.setSelectionRange(0,2));
    await page.click('#pf-bold');
    assert.equal(await page.locator('.pf-styled span').first().textContent(),'98');
    await page.click('#pf-original');
    assert.match(await page.textContent('#notice'),/ne tient pas/);
    assert.equal(await page.inputValue('#pf-value'),'98-765');
    await page.fill('#pf-value','98765');
    await page.click('#pf-original');
    assert.equal(await page.textContent('.pf-cells'),'98765');
    await page.click('[data-place=photo]');
    await page.setInputFiles('#pf-picture',await scan(page));
    await page.waitForFunction(()=>document.querySelector('#pf-hint').textContent.includes('placer la photo'));
    await page.locator('#pf-sheet').click({position:{x:410,y:420}});
    await page.waitForSelector('#pf-new-photo');
    await page.click('#pf-new-photo');
    await page.setInputFiles('#pf-picture',await scan(page));
    await page.waitForSelector('#pf-work:not([inert])');
    assert.equal(await page.locator('.pf-answer[data-type=photo]').count(),1);
    const photo=await download(page);
    assert.equal(photo.getPageCount(),1);
    assert.equal(photo.getPage(0).node.Resources().lookup(PDFName.of('XObject')).keys().length,5);
    await page.waitForSelector('#pf-save-status[data-state=saved]');
    await page.reload();
    await page.click('#pf-drafts .primary');
    await page.waitForSelector('#pf-sheet .pf-answer[data-type=photo] canvas');
    assert.equal((await download(page)).getPageCount(),1);
    await removeDocument(page);
    await page.setInputFiles('#document-file',{name:'bad.pdf',mimeType:'application/pdf',buffer:Buffer.from('x')});
    await page.waitForSelector('#notice:not([hidden])');
    assert(await page.isEnabled('#browse'));
    await checkDrafts(page);
    assert.deepEqual(problems,[]);
    console.log('OK slanted photo, checkbox, letter boxes, embedded image and invalid input');
}

(async()=>{
    const browser=await chromium.launch({channel:process.env.CHROME_CHANNEL || 'chrome',headless:true});
    const context=await browser.newContext({locale:'fr-FR',serviceWorkers:'block',hasTouch:true});
    const page=await context.newPage();
    try { await run(page); }
    catch (error) {
        console.error(await page.locator('#notice').textContent({timeout:1500}).catch(()=>''));
        throw error;
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
