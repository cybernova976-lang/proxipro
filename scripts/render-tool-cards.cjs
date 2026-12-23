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
    footer { display:flex; align-items:center; gap:18px; bottom:67px; color:#4338ca; font-weight:700; letter-spacing:-.7px; }
    footer svg { background:#4f46e5; color:#fff; border-radius:50%; padding:11px; }
    figure { position:absolute; z-index:1; right:-9px; top:50%; width:620px; transform:translateY(-50%); margin:0; }
    figure svg { display:block; width:100%; overflow:visible; }
    .paper { position:absolute; z-index:1; width:437px; right:77px; top:80px; transform:rotate(7deg); border-radius:14px; box-shadow:0 12px 52px #2525894a; }
`;

async function render() {
    fs.mkdirSync(out, { recursive: true });
    const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || undefined });
    try {
        const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });
        for (const [key, entry] of Object.entries(pages)) {
            const heading = key === 'index' ? 'Devis, factures, PDF et photos' : entry.label || entry.name;
            // Avoid illustrating specialised tax and deposit templates with a standard invoice.
            const art = entry.model && entry.group === 'create' ? `<img class="paper" src="${png('outils/modele-' + entry.model)}">`
                : `<figure>${['create', 'guide', 'business'].includes(entry.group) ? invoices : tools}</figure>`;
            await page.setContent(`<!doctype html><html lang="fr"><style>${styles}</style><main>
                <header><img src="${logo}"><span>Outils</span></header>
                <h1></h1>${art}
                <footer>prokejem.fr/outils
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4">
                        <path d="M4 12h16m-7-7 7 7-7 7"/>
                    </svg>
                </footer>
            </main></html>`);
            await page.locator('h1').evaluate((h1, text) => {
                h1.textContent = text;
                let size = 74;
                while (h1.scrollWidth > h1.clientWidth || h1.offsetHeight > 246) {
                    if (size < 52) throw new Error('Titre trop long : ' + text);
                    h1.style.fontSize = --size + 'px';
                }
            }, heading);
            await page.screenshot({path: `${out}/${key}.jpg`, quality: 90});
        }
        console.log(Object.keys(pages).length + ' aperçus créés');
    } finally {
        await browser.close();
    }
}

render().catch(error => { console.error(error); process.exitCode = 1; });
