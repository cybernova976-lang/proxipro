// From the repository root, run node scripts/render-tool-cards.cjs with Playwright and PHP installed.
// Assets are generated ahead of time. Crawlers never need JavaScript or a live document.
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const out = 'public/images/outils/partage';
const pages = JSON.parse(execFileSync('php', ['-r',
    "require 'app/Support/ToolCatalog.php'; echo json_encode(App\\Support\\ToolCatalog::SHARE_PAGES);"
]));
const pngFile = path => 'data:image/png;base64,' + fs.readFileSync(path).toString('base64');
const png = path => pngFile('public/images/' + path + '.png');
const illustration = name => fs.readFileSync('resources/views/tools/' + name + '.blade.php', 'utf8');
const logo = png('brand/prokejem-logo-transparent');
const specimen = side => 'data:image/jpeg;base64,' + fs.readFileSync('resources/design/scanner-' + side + '.jpg').toString('base64');
const tools = illustration('illustration');
const invoices = illustration('invoicing-illustration');
const featured = {
    index: illustration('share-documents'),
    scanner: `<div class="before">
            <b>AVANT</b>
            <img src="${specimen('recto')}" alt="Recto">
            <img src="${specimen('verso')}" alt="Verso">
        </div>
        <svg class="arrow" viewBox="0 0 100 100" aria-hidden="true">
            <circle cx="50" cy="50" r="47" fill="#5146eb" stroke="white" stroke-width="6"/>
            <path d="M25 50h48M53 29l21 21-21 21" stroke="white" stroke-width="10" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
        </svg>
        <div class="after">
            <b>APRES</b>
            <img src="${specimen('a4')}" alt="Recto et verso sur la même feuille A4">
            <span>PDF</span>
        </div>`,
    'pdf-form': `<img alt="" src="${pngFile('resources/design/pdf-form-ocr.png')}">`,
};

const styles = `
    * { box-sizing:border-box; }
    body { margin:0; color:#111c3c; font: 600 30px "Segoe UI", Arial, sans-serif; }
    main {
        position:relative; overflow:hidden; width:1200px; height:630px;
        background:linear-gradient(112deg,#fff 15%,#f3f5ff 54%,#e0e4ff 100%);
    }
    main::before, main::after {
        position:absolute; content:""; border-radius:50%;
        width:690px; height:690px; right:-142px; top:-38px;
        background:linear-gradient(160deg,#c8ccff,#8e82ff 72%,#7861f4);
    }
    main::after { background:none; border:2px solid #bcbcff; right:-163px; top:-64px; width:742px; height:742px; }
    header, h1, footer { position:absolute; left:72px; z-index:1; }
    header { top:70px; display:flex; align-items:center; gap:20px; font-size:37px; letter-spacing:-1px; }
    header img { width:288px; display:block; }
    header span { border-left:2px solid #c3c7db; padding-left:20px; }
    h1 { top:50%; transform:translateY(-50%); margin:0; font-size:74px; line-height:1.07; letter-spacing:-2px; width:550px; font-weight:750; }
    .pitch { position:absolute; top:50%; left:72px; width:554px; transform:translateY(-50%); z-index:1; }
    .pitch h1 { position:static; transform:none; font-size:66px; }
    .pitch p { font-size:33px; line-height:1.2; margin:21px 0 0; color:#37456a; font-weight:550; }
    footer { display:flex; align-items:center; gap:18px; bottom:67px; color:#4338ca; font-weight:700; letter-spacing:-.7px; }
    footer svg { background:#4f46e5; color:#fff; border-radius:50%; padding:11px; }
    figure { position:absolute; z-index:1; right:-9px; top:50%; width:620px; transform:translateY(-50%); margin:0; }
    figure svg { display:block; width:100%; overflow:visible; }
    .paper { position:absolute; z-index:1; width:437px; right:77px; top:80px; transform:rotate(7deg); border-radius:14px; box-shadow:0 12px 52px #2525894a; }
    .collection::before { right:-197px; background:linear-gradient(150deg,#c7cbff,#8f84ff 64%,#6550ee); }
    .collection::after { right:-222px; }
    .collection figure { width:540px; right:17px; }
    .collection .pitch, .collection h1 { width:564px; }
    .collection h1 { font-size:73px; line-height:1.07; letter-spacing:-2.6px; }
    .collection h1::first-line { font-size:49px; font-weight:650; letter-spacing:-1.4px; line-height:1.4; color:#4f46e5; }
    .collection .pitch p { font-size:43px; font-weight:650; letter-spacing:-1px; margin-top:23px; }
    .pdf-form { background:radial-gradient(ellipse at 85% 30%,#e0e9ff,#eaf0ff 35%,#fff 72%); }
    .pdf-form::before, .pdf-form::after {
        width:660px; height:740px; border-radius:19%; transform:rotate(28deg);
        top:65px; right:-261px; background:radial-gradient(ellipse at top left,#638fff,#5147ec 65%,#211978);
    }
    .pdf-form::after { top:25px; right:-204px; border-color:#ffffffcf; background:linear-gradient(145deg,#c7d8ff80 10%,#a7adff22 60%); }
    .pdf-form header { top:58px; font-size:34px; gap:18px; }
    .pdf-form header img { width:268px; }
    .pdf-form h1 { top:175px; width:534px; transform:none; font-size:71px; letter-spacing:-2.7px; line-height:1.08; }
    .pdf-form h1 span { display:block; }
    .pdf-form h1 span:first-child { font-size:54px; font-weight:700; letter-spacing:-1.6px; margin-bottom:20px; color:#443be1; }
    .pdf-form h1 span:last-child { color:#443be1; }
    .pdf-form figure { right:26px; width:534px; transform:translateY(-51%) rotate(4deg); }
    .pdf-form figure img { display:block; width:100%; filter:drop-shadow(3px 22px 18px #131a723a) drop-shadow(0 3px 3px #14204812); }
    .pdf-form figure::after {
        content:""; position:absolute; width:62px; height:62px; right:48px; top:-10px;
        transform:rotate(-4deg); background:radial-gradient(#ffffffcf 2px,transparent 2.5px) 0 0/15px 15px;
    }
    .scanner { background:linear-gradient(115deg,#fff 12%,#f0f2ff 50%,#d1d6ff); }
    .scanner::before {
        width:970px; height:970px; top:-170px; right:-444px;
        background:linear-gradient(138deg,#867afa 10%,#5146e5 44%,#31239c 85%);
    }
    .scanner::after { width:1014px; height:1014px; top:-192px; right:-466px; border-color:#a6a8ff; }
    .scanner header { left:48px; top:64px; gap:16px; font-size:32px; }
    .scanner header img { width:238px; }
    .scanner header span { padding-left:16px; }
    .scanner h1 { left:48px; width:395px; font-size:70px; line-height:1.08; letter-spacing:-3px; }
    .scanner h1 span { display:block; white-space:nowrap; }
    .scanner h1 span:last-child { color:#493fde; }
    .scanner footer { bottom:58px; left:48px; font-size:30px; }
    .scanner footer svg { display:none; }
    .scanner figure { top:0; transform:none; right:47px; height:100%; width:702px; }
    .scanner figure div { position:absolute; top:49px; width:320px; text-align:center; }
    .scanner figure b { display:block; font-size:38px; line-height:48px; letter-spacing:2px; margin-bottom:25px; }
    .scanner figure img { width:100%; display:block; box-shadow:0 12px 30px #130e6240,0 2px 6px #21166729; }
    .scanner .before img { border:7px solid white; border-radius:19px; }
    .scanner .before img + img { margin-top:17px; }
    .scanner .after { right:0; color:white; }
    .scanner .after img { border-radius:7px; }
    .scanner .after span { position:absolute; right:-16px; top:79px; background:#e52244; font-size:26px;
        line-height:42px; padding:0 14px; border-radius:8px; box-shadow:0 4px 10px #6c182e33; }
    .scanner .arrow { position:absolute; width:100px; left:301px; top:298px; z-index:1; filter:drop-shadow(0 6px 6px #1f126447); }
`;

async function render() {
    fs.mkdirSync(out, { recursive: true });
    const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || undefined });
    try {
        const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });
        const requested = process.argv.slice(2);
        let count = 0;
        for (const [key, entry] of Object.entries(pages)) {
            if (requested.length && !requested.includes(key)) continue;
            count++;
            const heading = entry.card_lines ?? entry.card_title;
            // Avoid illustrating specialised tax and deposit templates with a standard invoice.
            const graphic = featured[key] ?? (['create', 'guide', 'business'].includes(entry.group) ? invoices : tools);
            const art = entry.model && entry.group === 'create' ? `<img class="paper" src="${png('outils/modele-' + entry.model)}">`
                : `<figure>${graphic}</figure>`;
            await page.setContent(`<!doctype html><html lang="fr"><style>${styles}</style><main class="${key === 'index' ? 'collection' : key}">
                <header><img src="${logo}"><span>Outils</span></header>
                ${entry.card_benefit ? '<div class="pitch"><h1></h1><p></p></div>' : '<h1></h1>'}${art}
                ${key === 'pdf-form' ? '' : `<footer>prokejem.fr/outils
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4">
                        <path d="M4 12h16m-7-7 7 7-7 7"/>
                    </svg>
                </footer>`}
            </main></html>`);
            await page.evaluate(() => Promise.all(Array.from(document.images, image => image.decode())));
            await page.locator('h1').evaluate((h1, text) => {
                if (Array.isArray(text)) {
                    for (const phrase of text) {
                        const line = document.createElement('span');
                        line.textContent = phrase;
                        h1.append(line);
                    }
                    const box = h1.getBoundingClientRect();
                    if (h1.scrollWidth > h1.clientWidth || box.bottom > innerHeight - 48 ||
                        box.right > document.querySelector('figure').getBoundingClientRect().left) {
                        throw new Error('Titre hors de la zone de lecture : ' + text.join(' '));
                    }
                    return;
                }
                h1.textContent = text;
                let size = parseFloat(getComputedStyle(h1).fontSize);
                while (h1.scrollWidth > h1.clientWidth || h1.offsetHeight > 246) {
                    if (size < 52) throw new Error('Titre trop long : ' + text);
                    h1.style.fontSize = --size + 'px';
                }
            }, heading);
            if (entry.card_benefit) await page.locator('.pitch p').evaluate((p, text) => {
                p.textContent = text;
                if (p.parentElement.offsetHeight > 332) throw new Error('Aperçu trop haut ' + text);
            }, entry.card_benefit);
            await page.screenshot({path: `${out}/${key}.jpg`, quality: ['index', 'scanner'].includes(key) ? 82 : 90});
        }
        console.log(count + ' aperçus créés');
    } finally {
        await browser.close();
    }
}

render().catch(error => { console.error(error); process.exitCode = 1; });
