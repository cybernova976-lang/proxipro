// With Playwright on NODE_PATH: node tests/Browser/word-image.cjs http://127.0.0.1:8000
// Fixtures are generated in memory. Only local site assets should be requested.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {chromium} = require('playwright');
const {Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, ImageRun, Header,
    Footer, PageNumber, PageBreak, WidthType, PageOrientation, ExternalHyperlink} = require('docx');
const {unzipSync} = require('fflate');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8000').origin;
const mimeType = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

async function fixture(page, landscape = false) {
    const logo = await page.evaluate(() => {
        const c = document.createElement('canvas');
        c.width = 124; c.height = 34;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#00826f';
        ctx.fillRect(0,0,124,34);
        ctx.font = 'bold 16px Arial';
        ctx.fillStyle = 'white';
        ctx.fillText('ATELIER 07', 14,23);
        return c.toDataURL().split(',')[1];
    });
    const text = (value, size = 25, color = '203864') => new Paragraph({spacing:{after:220},
        children:[new TextRun({text:value, color, size, bold:size>30, font:'Arial'})]});
    const rows = [['Activité', 'Horaire'], ['Accueil', '9 h'], ['Démonstration', '10 h 30'], ['Échanges', '11 h 45']];
    const table = new Table({width:{size:100,type:WidthType.PERCENTAGE}, rows:rows.map((row,i) =>
        new TableRow({children:row.map(value => new TableCell({
            shading:{fill:i ? 'F1F5F9' : '203864'}, margins:{top:180,left:180},
            children:[text(value,25,i ? '203864':'FFFFFF')],
        }))}))});
    const children = [
        text('Programme de la matinée', 48, '000000'), text('Samedi 12 décembre 2026', 30),
        text('Rendez-vous à la médiathèque pour une initiation à la photographie.'),
        table,
        new Paragraph({spacing:{before:400}, children:[
            new ExternalHyperlink({link:'https://example.invalid/offline', children:[new TextRun('Consulter le programme')]})
        ]}),
    ];
    if (!landscape) children.push(new Paragraph({children:[new PageBreak()]}),
        text('Matériel à prévoir', 48, '912540'), text('Apportez votre appareil photo et son chargeur.'),
        text('Un carnet et un crayon suffisent pour prendre des notes.'));
    const doc = new Document({sections:[{
        properties: {page:{size:{orientation:landscape ? PageOrientation.LANDSCAPE : PageOrientation.PORTRAIT}}},
        headers:{default:new Header({children:[new Paragraph({children:[
            new ImageRun({type:'png', data:Buffer.from(logo,'base64'), transformation:{width:124,height:34}}),
        ]})]})},
        footers:{default:new Footer({children:[new Paragraph({children:[new TextRun({children:['Page ',PageNumber.CURRENT]})]})]})},
        children,
    }]});
    return {name:'Atelier été.docx',mimeType,buffer:await Packer.toBuffer(doc)};
}

async function download(page, selector) {
    const [download] = await Promise.all([page.waitForEvent('download'),page.click(selector)]);
    return {name:download.suggestedFilename(), bytes:await fs.readFile(await download.path())};
}

async function check(browser,width) {
    const errors = [];
    const page = await browser.newPage({viewport:{width,height:900},hasTouch:width<600,isMobile:width<600,
        deviceScaleFactor:width<600?2:1, locale:'fr-FR', serviceWorkers:'block'});
    page.on('pageerror', e => errors.push(e.message));
    page.on('response', r => {if(r.status()>=400) errors.push(r.status()+' '+r.url());});
    page.on('console', msg => {if(msg.type()==='error') console.error(msg.text().slice(0,240));});
    await page.route('**/*', route => {
        const request = route.request();
        const grant = require('./tool-export-fixture.cjs')(route, origin);
        if (grant) return grant;
        if (request.method() !== 'GET' || new URL(request.url()).origin !== origin) {
            errors.push(request.method() + ' hors périmètre');
            return route.abort();
        }
        return route.continue();
    });
    const fits = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth),0);
    const ready = async () => {
        await page.locator('#file-save:enabled:visible, #notice:visible').first().waitFor({timeout:60000});
        assert.ok(!await page.isVisible('#notice'),(await page.textContent('#notice'))+' '+errors.join(', '));
    };
    const open = async file => page.locator('#document-file').setInputFiles(file);
    const shot = async label => {
        if (process.env.WORD_QA) await page.screenshot({path:process.env.WORD_QA+'/word-'+width+'-'+label+'.png',fullPage:true});
    };
    try {
        await page.goto(origin+'/outils/word-en-image',{timeout:60000});
        await fits();
        await shot('open');
        await open(await fixture(page));
        await ready();
        await fits();
        assert.equal(await page.locator('#page-number option').count(),2);
        await shot('ready');
        const png = await download(page,'#file-save');
        assert.equal(png.name,'Atelier été-page-01.png');
        assert.equal(png.bytes.subarray(1,4).toString(),'PNG');
        assert.ok(png.bytes.readUInt32BE(16)>1200 && png.bytes.readUInt32BE(20)>1700);
        const colors = await page.evaluate(() => {
            const img = document.getElementById('word-preview');
            const c = document.createElement('canvas');
            c.width = img.naturalWidth; c.height = img.naturalHeight;
            const ctx = c.getContext('2d');
            ctx.drawImage(img,0,0);
            const pixels = ctx.getImageData(0,0,c.width,c.height).data;
            let green = 0, blue = 0, black = 0;
            for (let i=0; i<pixels.length; i+=4) {
                if (pixels[i]<20 && pixels[i+1]>100 && pixels[i+2]<125) green++;
                if (pixels[i]===32 && pixels[i+1]===56 && pixels[i+2]===100) blue++;
                if (pixels[i]+pixels[i+1]+pixels[i+2]<90) black++;
            }
            return {green,blue,black};
        });
        assert.ok(colors.green>1000 && colors.blue>5000 && colors.black>300,JSON.stringify(colors));
        await page.click('#expand-preview');
        assert.ok(await page.isVisible('#preview-dialog'));
        await page.click('#close-preview');
        await page.click('#next-page');
        await ready();
        const second = await download(page,'#file-save');
        assert.equal(second.name,'Atelier été-page-02.png');
        assert.ok(!png.bytes.equals(second.bytes));
        // Cancel before the first asynchronous render completes.
        await page.evaluate(() => {
            document.getElementById('create-zip').click();
            document.getElementById('cancel-zip').click();
        });
        await page.waitForSelector('#batch',{state:'hidden'});
        assert.ok(!await page.isVisible('#save-zip'));
        await page.click('#create-zip');
        await page.locator('#save-zip, #notice:visible').filter({visible:true}).first().waitFor();
        assert.ok(!await page.isVisible('#notice'),await page.textContent('#notice'));
        const archive = await download(page,'#save-zip');
        const pages = unzipSync(archive.bytes);
        assert.deepEqual(Object.keys(pages),[png.name,second.name]);
        assert.ok(png.bytes.equals(pages[png.name]) && second.bytes.equals(pages[second.name]));
        await page.click('#previous-page');
        await ready();
        await page.check('[value="jpg"]');
        await ready();
        assert.ok(!await page.isVisible('#save-zip'));
        await page.selectOption('#definition','300');
        await ready();
        const jpg = await download(page,'#file-save');
        assert.equal(jpg.name,'Atelier été-page-01.jpg');
        assert.equal(jpg.bytes.readUInt16BE(0),0xffd8);
        assert.ok(await page.locator('#word-preview').evaluate(img=>img.naturalWidth>2400));
        await page.click('#file-reset');
        assert.ok(!await page.isVisible('#file-panel'));
        assert.equal(await page.getAttribute('#file-save','href'),null);
        await page.locator('#document-file').evaluate(input => {
            const transfer = new DataTransfer();
            transfer.items.add(new File([new Uint8Array(20 * 1024 * 1024 + 1)], 'volumineux.docx'));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change'));
        });
        assert.match(await page.textContent('#notice'),/20 Mo/);
        for (const [name,buffer] of [['essai.pdf',Buffer.from('%PDF')],['erreur.docx',Buffer.from('PK\x03\x04bad')],['vide.doc',Buffer.alloc(0)]]) {
            await open({name,mimeType,buffer});
            await page.waitForSelector('#notice:visible');
            assert.ok(await page.isEnabled('#browse'));
            assert.ok(!await page.isVisible('#file-save'));
        }
        await open(await fixture(page,true));
        await ready();
        assert.ok(!await page.isVisible('#create-zip'));
        assert.ok(!await page.isVisible('#word-pages'));
        await page.selectOption('#definition','96');
        await ready();
        assert.ok(await page.locator('#word-preview').evaluate(img=>img.naturalWidth>img.naturalHeight));
        await fits();
        assert.deepEqual(errors,[]);
        console.log('OK',width,'px · Word, PNG, JPG, ZIP et paysage',colors,archive.bytes.length);
    } finally { await page.close(); }
}

(async () => {
    const browser = await chromium.launch({channel:'chrome',headless:true});
    try {
        for (const width of [1440,375]) await check(browser,width);
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
