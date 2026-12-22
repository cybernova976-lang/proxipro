// Run against an isolated Laravel database. Non-loopback targets only exercise GETs.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { PDFDocument } = require('pdf-lib');
const base = new URL(process.argv[2] || 'http://127.0.0.1:8149');
const local = ['127.0.0.1', 'localhost'].includes(base.hostname);
const output = process.env.PK_TEST_SCREENSHOTS;
const checkLayout = async page => {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'horizontal overflow');
};
async function checkInvoicePlan(page) {
    const plan = page.locator('#calendrier');
    const result = plan.locator('.fe-answer');
    const sales = result.locator('.fe-task').last();
    const next = result.locator('.fe-next a:visible');
    assert.ok(!await result.isVisible());
    for (const company of ['micro', 'pme', 'eti']) {
        await page.selectOption('#fe-company', company);
        for (const client of ['entreprise', 'particulier', 'mixte', 'etranger', 'public']) {
            await page.selectOption('#fe-client', client);
            assert.match(await result.locator('.fe-task').first().innerText(), /1er septembre 2026/);
            const text = await sales.innerText();
            if (client === 'public') {
                assert.match(text, /Chorus Pro/);
                assert.doesNotMatch(text, /2026|2027/);
            } else {
                assert.match(text, company === 'eti' ? /1er septembre 2026/ : /1er septembre 2027/);
                assert.doesNotMatch(text, company === 'eti' ? /2027/ : /2026/);
            }
            assert.equal(text.includes('e-reporting'), ['particulier', 'mixte', 'etranger'].includes(client));
            if (client === 'public' || client === 'etranger') {
                assert.equal(await next.count(), 0);
                assert.equal(await sales.locator('a[href^="https://"]:visible').count(), 1);
            } else {
                const path = company === 'micro' ? 'facture-auto-entrepreneur' : 'creer-facture';
                assert.equal(await next.getAttribute('href'), base.origin + '/outils/' + path);
            }
            await checkLayout(page);
        }
    }
    await page.selectOption('#fe-company', '');
    assert.ok(!await result.isVisible());
    await page.selectOption('#fe-company', 'pme');
    await page.selectOption('#fe-client', 'mixte');
    await plan.locator('a[href="#exemple-particulier"]').click();
    await page.locator('#exemple-particulier').waitFor({state:'visible'});
    assert.equal(await page.locator('#choix-particulier').getAttribute('aria-selected'), 'true');
    await page.selectOption('#fe-client', 'entreprise');
}
async function check(browser, width) {
    const mobile = width < 600;
    const page = await browser.newPage({ viewport: { width, height: 900 }, isMobile: mobile, hasTouch: mobile, locale: 'fr-FR' });
    page.setDefaultTimeout(18000);
    const errors = [];
    page.on('pageerror', err => errors.push(err.message));
    page.on('response', r => { if (r.status() >= 400 && r.url().includes('/outils/')) errors.push(r.status() + ' ' + r.url()); });
    await page.route('**/*', route => {
        const req = route.request();
        if (new URL(req.url()).origin !== base.origin || (!local && req.method() !== 'GET')) return route.abort();
        return route.continue();
    });
    const shot = async name => {
        if (output) await page.screenshot({path: output + '/' + name + '-' + width + '.png', fullPage: true});
    };
    try {
        // A fast visitor can select the territory before deferred JavaScript arrives.
        let release;
        const loading = new Promise(resolve => { release = resolve; });
        await page.route('**/js/commercial-editor.js*', async route => {
            await loading;
            return route.fallback();
        }, {times: 1});
        try {
            await page.goto(base.origin + '/outils/creer-facture', {waitUntil:'commit'});
            await page.selectOption('[name=territory]', 'mayotte');
            await page.fill('[name="items[0][unit_price]"]', '100');
        } finally { release(); }
        await page.waitForSelector('.ce-panel');
        assert.equal(await page.inputValue('[name="items[0][tax_rate]"]'), '0', 'early territory selection');
        assert.match(await page.textContent('#grand-total'), /100,00/);
        await page.selectOption('[name=territory]', 'reunion');
        assert.match(await page.textContent('#grand-total'), /108,50/);
        await page.selectOption('[name=territory]', 'france');
        assert.match(await page.textContent('#grand-total'), /120,00/);
        assert.match(await page.textContent('[data-output="amount"]'), /120,00/);
        for (const kind of ['devis', 'facture']) {
            const path = '/outils/creer-' + kind;
            await page.goto(base.origin + '/outils');
            assert.doesNotMatch(await page.content(), /4[.,]99\s*€/);
            assert.doesNotMatch(await page.innerText('main'), /premier PDF|7 jours|sans carte/i);
            assert.equal(await page.locator('.template-card').count(), 2);
            const card = page.locator('.template-' + kind);
            const image = card.locator('[data-model] img');
            await image.evaluate(img => img.decode());
            assert.equal(await image.evaluate(img => img.naturalWidth), 400);
            const link = card.locator('.template-action');
            assert.equal(await link.getAttribute('href'), base.origin + path);
            const box = await card.locator('[data-model]').boundingBox();
            assert.ok((await link.boundingBox()).y >= box.y + box.height - 1);
            await checkLayout(page);
            await image.click();
            const dialog = page.locator('#model-dialog[open]');
            await dialog.waitFor();
            assert.equal(await dialog.locator('a').getAttribute('href'), base.origin + path);
            await dialog.locator('img').evaluate(img => img.decode());
            assert.equal(await dialog.locator('img').evaluate(img => img.naturalWidth), 960);
            await dialog.locator('[aria-pressed]').click();
            assert.equal(await dialog.locator('[aria-pressed]').getAttribute('aria-pressed'), 'true');
            if (mobile) await dialog.locator('[aria-label^="Fermer"]').click();
            else await page.keyboard.press('Escape');
            await dialog.waitFor({state:'hidden'});
            if (kind === 'devis') {
                await shot('hub-modeles');
                await page.fill('#tool-filter', 'facturation electronique');
                assert.equal(await page.locator('.tool-card:visible').count(), 1);
                await page.click('.invoicing-card');
                await page.waitForURL(base.origin + '/outils/facturation-electronique');
                assert.equal(await page.textContent('h1'), 'Facturation électronique');
                assert.equal(await page.locator('.ij-deadlines time').count(), 2);
                await checkLayout(page);
                await checkInvoicePlan(page);
                await shot('facturation-electronique');
                await page.locator('.fe-checks input').first().check();
                await page.click('.fe-next a:visible');
                await page.waitForURL(base.origin + '/outils/creer-facture');
                await page.goto(base.origin + '/outils');
            }
            await page.fill('#tool-filter', 'créer ' + (kind === 'devis' ? 'un devis' : 'une facture'));
            assert.equal(await page.locator('.tool-card:visible').count(), 1);
            await page.click('.tool-card[href$="' + path + '"]');
            await page.waitForSelector('.ce-panel');
            assert.doesNotMatch(await page.content(), /4[.,]99\s*€/);
            await checkLayout(page);
            assert.equal(await page.locator('.generator-guide [data-model]').count(), 1);
            const fill = (name, value) => page.fill('[name="' + name + '"]', value);
            const issuer = async () => {
                await page.selectOption('[name=legal_form]', 'SAS');
                // Check the rejection first, then use the fictitious companies from EInvoicing/Example.
                await fill('siret', '12345678901234');
                assert.equal(await page.locator('[name=siret]').evaluate(input => input.validity.customError), true);
                await fill('siret', '99999999800019');
                await fill('capital', '10000');
                await fill('register_city', 'Paris');
                await fill('tva_number', 'FR11999999998');
            };
            await issuer();
            await page.selectOption('[name=territory]', 'mayotte');
            assert.equal(await page.inputValue('[name="items[0][tax_rate]"]'), '0');
            assert.match(await page.textContent('[data-tax-hint]'), /294/);
            await page.selectOption('[name=territory]', 'france');
            for (const [name, value] of Object.entries({
                seller_name: 'Atelier Fictif', seller_address: '10 rue de la Simulation, 75001 Paris',
                client_name: 'Studio Démonstration', client_address: '8 place de l’Exemple, 69002 Lyon',
                subject: 'Peinture du salon', 'items[0][description]': 'Préparation des murs',
                'items[0][unit_price]': '100', 'items[0][quantity]': '2', 'items[0][discount_percent]': '10',
            })) await fill(name, value);
            await page.click('#add-line');
            await page.click('#add-line');
            await page.click('.remove-line >> nth=1');
            await fill('items[1][description]', 'Finition');
            await fill('items[1][unit_price]', '100');
            await fill('items[1][tax_rate]', '5.5');
            if (kind === 'facture') {
                await page.selectOption('[name=client_type]', 'business');
                await fill('client_registration_number', '99999998000017');
                await page.click('[data-electronic] summary');
                assert.match(await page.textContent('[data-check="client"]'), /999999980$/);
                await page.click('[data-electronic] summary');
                assert.ok(await page.isVisible('#penalty'));
                const penalty = page.locator('[name=late_penalty_rate]');
                if (await penalty.isEnabled()) {
                    await penalty.fill(String(Math.max(15, Number(await penalty.getAttribute('min')))));
                } else {
                    assert.equal(await penalty.inputValue(), '');
                }
                await fill('items[1][tax_rate]', '0');
                assert.ok(await page.isVisible('#exemption'));
                await fill('items[1][tax_rate]', '5.5');
                assert.equal(await page.isVisible('#exemption'), false);
            }
            assert.match(await page.textContent('#grand-total'), /321,50/);
            assert.match(await page.textContent('[data-output="amount"]'), /321,50/);
            assert.equal(await page.locator('[data-issues] button').count(), 0);
            await checkLayout(page);
            await shot('form-' + kind);
            if (!local) continue;
            const submit = async () => {
                assert.deepEqual(await page.locator('#commercial-form :invalid').evaluateAll(nodes => nodes.map(n => n.name)), []);
                const button = page.locator('#commercial-form button[type=submit]');
                await button.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
                if (mobile) await button.tap();
                else await button.click();
                await page.waitForURL(/\/outils\/documents\/[a-f0-9-]{36}$/);
                await page.waitForSelector('.doc-status');
                assert.match(await page.textContent('.doc-status'), /321,50/);
                await checkLayout(page);
            };
            await submit();
            const [download] = await Promise.all([page.waitForEvent('download'), page.click('.doc-status a.primary')]);
            const pdf = await PDFDocument.load(await fs.readFile(await download.path()));
            assert.ok(pdf.getPageCount() >= 1);
            if (output) await download.saveAs(output + '/' + kind + '-' + width + '.pdf');
            await page.click('.doc-next a[href$="' + path + '"]');
            await page.waitForSelector('.ce-panel');
            assert.ok(await page.isVisible('button:text("Voir l’aperçu")'));
            await issuer();
            for (const name of ['seller_name','seller_address','client_name','client_address','subject','items[0][description]']) {
                await fill(name, 'Exemple');
            }
            await fill('items[0][unit_price]', '321.50');
            await fill('items[0][tax_rate]', '0');
            await fill('vat_exemption_reason', 'Exonération de test');
            await submit();
            assert.ok(await page.isVisible('.paper-mark'));
            assert.equal(await page.locator('a[href$="/pdf"]').count(), 0);
            assert.doesNotMatch(await page.textContent('.doc-status'), /4,99/);
            await shot('preview-' + kind);
            await page.click('.doc-status a[href$="/modifier"]');
            assert.equal(await page.inputValue('[name=subject]'), 'Exemple');
            await fill('subject', 'Version corrigée');
            await submit();
            await page.click('.doc-status button.primary');
            await page.waitForURL(/\/register/);
            assert.match(await page.textContent('body'), /document|devis|facture/i);
        }
        assert.deepEqual(errors, []);
        console.log(width, local ? 'free PDF, locked preview, edit, signup' : 'public forms, totals and navigation', 'OK');
    } catch (error) {
        console.error(page.url(), errors, (await page.locator('body').innerText()).slice(0, 900));
        await shot('error');
        throw error;
    } finally { await page.close(); }
}

(async () => {
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        for (const width of [1440, 375]) await check(browser, width);
    } finally { await browser.close(); }
})().catch(err => { console.error(err); process.exitCode = 1; });
