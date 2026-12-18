// Depuis la racine, avec Playwright dans NODE_PATH et Chrome installé
// node tests/Browser/feed-ad-cards.cjs
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const views = JSON.parse(execFileSync('php', ['tests/Browser/render-feed-ads.php'], {
        env: {...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:',
            CACHE_STORE: 'array', SESSION_DRIVER: 'array', QUEUE_CONNECTION: 'sync'},
    }));
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        const page = await browser.newPage();
        await page.route('**/*', route => route.abort());
        for (const [role, card] of Object.entries(views)) {
            await page.setContent('<!doctype html><body style="margin:0" class="pk-route-feed">' +
                '<div class="pk-feed pk-feed--' + role + '"><section class="pk-listings">' +
                '<div class="pk-feed-list"></div></section></div>');
            await page.addStyleTag({path: 'public/css/feed.css'});
            for (const width of [296, 366, 516, 591, 592, 600, 776, 939, 940, 1036, 1160]) {
                await page.setViewportSize({width, height: 900});
                const label = role + ' / ' + width + ' px';
                const layout = await page.locator('.pk-feed-list').evaluate((list, html) => {
                    list.innerHTML = html;
                    const box = list.firstElementChild.getBoundingClientRect();
                    const media = list.querySelector('.pk-ad__media').getBoundingClientRect();
                    const counter = list.querySelector('.pk-ad__photo-count').getBoundingClientRect();
                    const overflow = [...list.querySelectorAll('.pk-ad, .pk-ad__foot, .pk-btn-sm, .pk-ad__authorbar')]
                        .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className);
                    list.innerHTML = html.repeat(4);
                    const cards = [...list.children].map(c => c.getBoundingClientRect());
                    return {
                        width: box.width, center: (box.left + box.right) / 2,
                        photosFit: counter.left >= media.left && counter.right <= media.right,
                        overflow, widths: cards.map(c => c.width),
                        columns: cards.filter(c => c.top === cards[0].top).length,
                    };
                }, card);
                assert.ok(Math.abs(layout.center - width / 2) <= 1, label);
                assert.ok(layout.width <= 460 && layout.width >= Math.min(width, 286), label);
                assert.equal(layout.columns, width >= 940 ? 3 : width >= 592 ? 2 : 1, label);
                assert.ok(layout.widths.every(w => Math.abs(w - layout.width) <= 1), label);
                assert.deepEqual(layout.overflow, [], label);
                assert.ok(layout.photosFit, label + ' compteur de photos');
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
