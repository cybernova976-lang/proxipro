// From the repository root, run node scripts/render-tool-cards.cjs with Playwright and PHP installed.
// Assets are generated ahead of time. Crawlers never need JavaScript or a live document.
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const out = 'public/images/outils/partage';
const pages = JSON.parse(execFileSync('php', ['-r',
    "require 'app/Support/ToolCatalog.php'; echo json_encode(App\\Support\\ToolCatalog::SHARE_PAGES);"
]));
const png = path => 'data:image/png;base64,' + fs.readFileSync('public/images/' + path + '.png').toString('base64');
const illustration = name => fs.readFileSync('resources/views/tools/' + name + '.blade.php', 'utf8');
const logo = png('brand/prokejem-logo-transparent');
const tools = illustration('illustration');
const invoices = illustration('invoicing-illustration');
const featured = {
    index: illustration('share-documents'),
    'pdf-form': illustration('share-pdf'),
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
    .pdf-form figure { width:540px; right:22px; }
    .pdf-form .pitch h1 { font-size:76px; letter-spacing:-2.7px; text-wrap:balance; }
    .pdf-form .pitch p { font-size:36px; letter-spacing:-.7px; text-wrap:balance; color:#4338ca; }
    .pdf-form footer svg { background:none; padding:0; color:inherit; }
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
            const heading = entry.card_title;
            // Avoid illustrating specialised tax and deposit templates with a standard invoice.
            const graphic = featured[key] ?? (['create', 'guide', 'business'].includes(entry.group) ? invoices : tools);
            const art = entry.model && entry.group === 'create' ? `<img class="paper" src="${png('outils/modele-' + entry.model)}">`
                : `<figure>${graphic}</figure>`;
            await page.setContent(`<!doctype html><html lang="fr"><style>${styles}</style><main class="${key === 'index' ? 'collection' : key}">
                <header><img src="${logo}"><span>Outils</span></header>
                ${entry.card_benefit ? '<div class="pitch"><h1></h1><p></p></div>' : '<h1></h1>'}${art}
                ${key === 'pdf-form' ? `<footer>
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7">
                        <path d="M12 16H3a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2M6 20h6m-3-4v4"/>
                        <rect x="15" y="9" width="7" height="12" rx="1.4"/><path d="M18.5 18.5h.01"/>
                    </svg>
                    Sur mobile et ordinateur
                </footer>` : `<footer>prokejem.fr/outils
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4">
                        <path d="M4 12h16m-7-7 7 7-7 7"/>
                    </svg>
                </footer>`}
            </main></html>`);
            await page.locator('h1').evaluate((h1, text) => {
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
            await page.screenshot({path: `${out}/${key}.jpg`, quality: key === 'index' ? 82 : 90});
        }
        console.log(count + ' aperçus créés');
    } finally {
        await browser.close();
    }
}

render().catch(error => { console.error(error); process.exitCode = 1; });
