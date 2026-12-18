// Use a disposable Laravel database on loopback. On a public origin only GETs are allowed.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { PDFDocument } = require('pdf-lib');
const fs = require('node:fs/promises');
const base = new URL(process.argv[2] || 'http://127.0.0.1:8158');
const local = ['127.0.0.1', 'localhost'].includes(base.hostname);
const output = process.env.PK_TEST_SCREENSHOTS;
const paths = [
    'facture-auto-entrepreneur', 'devis-travaux', 'facture-sans-tva', 'facture-acompte',
    'devis-prestation-de-service', 'facturation-electronique-mayotte', 'calculateur-tva', 'transformer-devis-en-facture',
];

async function submit(page, key) {
    assert.ok(local);
    assert.deepEqual(await page.locator('#commercial-form :invalid').evaluateAll(nodes => nodes.map(n => n.name)), []);
    const total = await page.textContent('#grand-total');
    await page.click('#commercial-form button[type=submit]');
    await page.waitForURL(/\/outils\/documents\/[a-f0-9-]{36}$/);
    await page.waitForSelector('.doc-status');
    assert.ok((await page.textContent('.doc-status')).replace(/\s/g, '').includes(total.replace(/\s/g, '')));
    const [download] = await Promise.all([page.waitForEvent('download'), page.click('.doc-status a.primary')]);
    const pdf = await PDFDocument.load(await fs.readFile(await download.path()));
    assert.ok(pdf.getPageCount() >= 1);
    if (output) await download.saveAs(output + '/business-' + key + '.pdf');
    console.log(key, total, pdf.getPageCount(), 'page(s)');
}

async function generator(page, key) {
    const field = name => page.locator('[name="' + name + '"]');
    await page.waitForSelector('.ce-panel');
    if (key === 'facture-auto-entrepreneur') {
        assert.equal(await field('legal_form').inputValue(), 'micro');
        assert.equal(await field('vat_regime').inputValue(), '');
        await page.click('[data-vat="standard"]');
        assert.equal(await field('items[0][tax_rate]').inputValue(), '20');
        await page.click('[data-vat="franchise"]');
    } else {
        await field('legal_form').selectOption('EI');
    }
    const zero = ['facture-auto-entrepreneur', 'facture-sans-tva'].includes(key);
    if (zero) {
        assert.equal(await field('vat_regime').inputValue(), 'franchise');
        assert.equal(await field('items[0][tax_rate]').inputValue(), '0');
    } else {
        await field('tva_number').fill('FR00123456789');
    }
    if (key.startsWith('devis-')) {
        await page.locator('[data-line]').first().click();
        assert.match(await field('items[0][description]').inputValue(), /—/);
        if (key === 'devis-travaux') {
            await field('work_schedule').fill('Trois jours');
            await field('execution_location').fill('Atelier 24');
            await field('work_waste').fill('Collecte sur place');
        } else {
            await field('service_delivery').fill('Maquette finale');
            await field('service_schedule').fill('Cinq jours');
        }
    }
    for (const [name, value] of Object.entries({
        siret: '12345678901234', seller_name: 'Atelier Démo', seller_address: '1 rue Exemple, Paris',
        client_name: 'Client de démonstration', client_address: '2 rue Exemple, Paris',
        subject: 'Projet de démonstration', 'items[0][description]': 'Réalisation',
        'items[0][unit_price]': '1000',
    })) await field(name).fill(value);
    if (key === 'facture-acompte') {
        await field('reference').fill('DEV-TEST-01');
        await page.click('#add-line');
        await field('items[1][description]').fill('Fournitures');
        await field('items[1][unit_price]').fill('200');
        await field('items[1][tax_rate]').fill('10');
        assert.match(await page.textContent('#contract-total'), /1\s420,00/);
        await field('deposit_percentage').fill('50');
        assert.match(await page.textContent('#deposit-total'), /710,00/);
        await field('deposit_percentage').fill('30');
        assert.match(await page.textContent('#contract-balance'), /994,00/);
    }
    if (key === 'transformer-devis-en-facture') {
        await field('reference').fill('DEV-EXTERNE-01');
        await field('quote_confirmed').check();
    }
    for (const selector of ['#grand-total', '[data-output=amount]']) {
        assert.match(await page.textContent(selector), key === 'facture-acompte' ? /426,00/ : zero ? /1\s000,00/ : /1\s200,00/);
    }
    if (!local) return;
    await submit(page, key);
    if (key === 'devis-travaux') {
        await page.click('.doc-next a[href*="devis="]');
        await page.waitForSelector('.ce-panel');
        assert.match(await page.locator('meta[name=robots]').getAttribute('content'), /noindex/);
        assert.equal(await field('client_name').inputValue(), 'Client de démonstration');
        assert.ok(await field('reference').inputValue());
        assert.equal(Number(await field('items[0][unit_price]').inputValue()), 1000);
        await field('quote_confirmed').check();
        await submit(page, 'reprise');
    }
}

async function calculator(page) {
    await page.waitForSelector('#vat-amount');
    assert.match(await page.textContent('#vat-gross'), /120,00/);
    await page.locator('.vat-switch label').last().click();
    await page.fill('#vat-amount', '1 100,00');
    await page.click('[data-rate="10"]');
    assert.match(await page.textContent('#vat-net'), /1\s000,00/);
    assert.match(await page.textContent('#vat-tax'), /100,00/);
    await page.fill('#vat-rate', '8,5');
    await page.fill('#vat-amount', '108.50');
    assert.match(await page.textContent('#vat-net'), /100,00/);
    await page.fill('#vat-amount', '4,0,1');
    assert.equal(await page.textContent('#vat-net'), '—');
    assert.ok(await page.isVisible('#vat-error'));
    await page.click('#vat-reset');
    assert.match(await page.textContent('#vat-gross'), /120,00/);
}

(async () => {
    const browser = await chromium.launch({channel: 'chrome', headless: true});
    try {
        for (const [i, key] of paths.entries()) {
            const page = await browser.newPage({viewport: {width: i % 2 ? 375 : 1440, height: 900}, locale: 'fr-FR'});
            const errors = [];
            page.setDefaultTimeout(45000);
            page.on('pageerror', err => errors.push(err.message));
            await page.route('**/*', route => {
                const req = route.request();
                if (new URL(req.url()).origin !== base.origin || (!local && req.method() !== 'GET')) return route.abort();
                return route.continue();
            });
            console.log('Checking', key);
            const response = await page.goto(base.origin + '/outils/' + key);
            assert.equal(response.status(), 200);
            assert.equal(await page.locator('h1').count(), 1);
            if (key === 'calculateur-tva') {
                await calculator(page);
            } else if (key === 'facturation-electronique-mayotte') {
                await page.click('a[href*="facture-sans-tva?territoire=mayotte"]');
                await page.waitForSelector('.ce-panel');
                assert.equal(await page.inputValue('[name=territory]'), 'mayotte');
                assert.equal(await page.inputValue('[name=vat_regime]'), 'local');
                assert.equal(await page.inputValue('[name="items[0][tax_rate]"]'), '0');
            } else {
                await generator(page, key);
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
