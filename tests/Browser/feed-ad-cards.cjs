// Depuis la racine, avec Playwright dans NODE_PATH et Chrome installé
// node tests/Browser/feed-ad-cards.cjs
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const {cards, invitations} = JSON.parse(execFileSync('php', ['tests/Browser/render-feed-ads.php'], {
        env: {...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:',
            CACHE_STORE: 'array', SESSION_DRIVER: 'array', QUEUE_CONNECTION: 'sync'},
    }));
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        const page = await browser.newPage();
        await page.route('**/*', route => route.abort());
        for (const [role, card] of Object.entries(cards)) {
            await page.setContent('<!doctype html><body style="margin:0" class="pk-route-feed">' +
                '<div class="pk-feed pk-feed--' + role + '"><section class="pk-listings">' +
                '<div class="pk-listings__head"></div><div class="pk-feed-list"></div>' +
                '<a class="pk-seeall">Tout voir</a></section></div>');
            await page.addStyleTag({path: 'public/css/feed.css'});
            for (const width of [296, 366, 516, 591, 592, 600, 776, 939, 940, 1036, 1096, 1160]) {
                await page.setViewportSize({width, height: 900});
                const maxColumns = width >= 940 ? 3 : width >= 592 ? 2 : 1;
                const cardWidth = Math.min(460, (width - 20 * (maxColumns - 1)) / maxColumns);
                for (const count of [1, 2, 3, 4, 5, 6]) {
                    const label = role + ' / ' + width + ' px / ' + count + ' annonces';
                    const html = card.repeat(count) + (role === 'client' ? invitations[count] || '' : '');
                    const layout = await page.locator('.pk-feed-list').evaluate((list, {html, count}) => {
                        list.parentElement.dataset.pkAds = count;
                        list.innerHTML = html;
                        const rect = el => el.getBoundingClientRect().toJSON();
                        const media = rect(list.querySelector('.pk-ad__media'));
                        const counter = rect(list.querySelector('.pk-ad__photo-count'));
                        const overflow = [...list.querySelectorAll('.pk-ad, .pk-ad__foot, .pk-btn-sm, .pk-ad__authorbar, .pk-feed-filler')]
                            .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className);
                        const invite = list.querySelector('.pk-feed-filler');
                        return {
                            cards: [...list.querySelectorAll('.pk-ad')].map(rect),
                            head: rect(list.previousElementSibling), link: rect(list.nextElementSibling),
                            invite: invite && rect(invite),
                            photosFit: counter.left >= media.left && counter.right <= media.right, overflow,
                        };
                    }, {html, count});
                    const paired = count === 2 || count === 4;
                    const columns = Math.min(maxColumns, paired ? 2 : count);
                    assert.equal(layout.cards.length, count, label);
                    assert.deepEqual(layout.overflow, [], label);
                    assert.ok(layout.photosFit, label + ' compteur de photos');
                    for (const [i, box] of layout.cards.entries()) {
                        assert.ok(Math.abs(box.width - cardWidth) <= 1, label + ' largeur');
                        const first = layout.cards[i % columns];
                        assert.ok(Math.abs(box.left - first.left) <= 1, label + ' alignement vertical');
                        if (i % columns) {
                            assert.equal(box.top, layout.cards[i - 1].top, label);
                            assert.ok(box.left >= layout.cards[i - 1].right, label);
                        } else if (i) {
                            assert.ok(box.top > layout.cards[i - columns].bottom, label);
                        }
                    }
                    const left = layout.cards[0].left, right = layout.cards[columns - 1].right;
                    assert.ok(Math.abs(left + right - width) <= 1, label + ' centrage');
                    if (paired && width >= 940) {
                        for (const edge of [layout.head, layout.link]) {
                            assert.ok(Math.abs(edge.left - left) < 1 && Math.abs(edge.right - right) < 1, label);
                        }
                    }
                    if (role === 'client' && count === 4) {
                        assert.equal(layout.invite.width > 0, width >= 940, label);
                        if (width >= 940) {
                            assert.ok(layout.invite.top > layout.cards[3].bottom, label);
                            assert.ok(layout.invite.left === left && Math.abs(layout.invite.right - right) < 1, label);
                        }
                    }
                    if (role === 'client' && count === 5 && width >= 940) {
                        assert.equal(layout.invite.top, layout.cards[4].top, label);
                        assert.equal(layout.invite.left, layout.cards[2].left, label);
                    }
                }
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
