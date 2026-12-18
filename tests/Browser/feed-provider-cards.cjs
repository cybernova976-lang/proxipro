// Depuis la racine, avec Playwright dans NODE_PATH et Chrome installé
// node tests/Browser/feed-provider-cards.cjs
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const views = JSON.parse(execFileSync('php', ['tests/Browser/render-feed-providers.php'], {
        env: {...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:',
            CACHE_STORE: 'array', SESSION_DRIVER: 'array', QUEUE_CONNECTION: 'sync'},
    }));
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        const page = await browser.newPage();
        await page.setContent('<!doctype html><body style="margin:0" class="pk-route-feed">' +
            '<div class="pk-feed pk-feed--client"><div class="pk-body"><div class="pk-main"></div></div></div>');
        await page.addStyleTag({path: 'public/css/feed.css'});
        for (const width of [320, 390, 639, 640, 768, 823, 824, 1179, 1180, 1440, 1920]) {
            await page.setViewportSize({width, height: 900});
            let singleWidth;
            for (const count of [1, 2, 3]) {
                const label = width + ' px, ' + count + ' profil(s)';
                const layout = await page.locator('.pk-main').evaluate((main, html) => {
                    main.innerHTML = html;
                    const list = main.querySelector('.pk-pros');
                    const cards = [...list.querySelectorAll('.pk-pro')];
                    return {
                        widths: cards.map(card => card.offsetWidth),
                        tops: cards.map(card => card.offsetTop),
                        overflow: document.documentElement.scrollWidth > innerWidth,
                        scrolling: list.scrollWidth > list.clientWidth,
                        links: cards.every(card => card.querySelectorAll('a[href]').length === 1
                            && card.querySelector('a[href]').offsetWidth >= card.clientWidth - 1),
                    };
                }, views[count]);
                assert.equal(layout.widths.length, count, label);
                assert.ok(layout.links && !layout.overflow, label);
                if (count === 1) singleWidth = layout.widths[0];
                assert.ok(layout.widths.every(w => w >= 240 && w <= 384), label);
                if (width >= 640) {
                    assert.ok(layout.widths.every(w => Math.abs(w - singleWidth) <= 1), label);
                    if (width >= 824) assert.equal(new Set(layout.tops).size, 1, label);
                } else if (width <= 390) {
                    assert.equal(layout.scrolling, count > 1, label);
                    if (count === 1) assert.ok(singleWidth >= width - 32, label);
                }
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
