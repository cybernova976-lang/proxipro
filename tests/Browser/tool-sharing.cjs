// node tests/Browser/tool-sharing.cjs [origin]. No submissions or external messages.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const base = new URL(process.argv[2] || 'http://127.0.0.1:8963');
const screenshots = process.env.PK_TEST_SCREENSHOTS;

async function checkDirectory(page, width, url, shot) {
    const nav = page.locator('.other-tools');
    const toggle = nav.locator('summary');
    const directory = nav.locator('.other-tools__groups');
    const shortcuts = nav.locator('.other-tools__quick a:visible');
    assert.equal(await shortcuts.count(), width <= 940 ? 2 : 4);
    assert.ok(!(await directory.isVisible()));
    await toggle.click();
    await directory.waitFor();
    const links = await directory.locator('a').evaluateAll(as => as.map(a => a.href));
    const regionalGuide = new URL('/outils/facturation-electronique-mayotte', base).href;
    assert.ok(!links.includes(regionalGuide));
    assert.equal(new Set(links).size, url === regionalGuide ? 24 : 23);
    assert.ok(!links.includes(url));
    assert.ok(links.every(link => new URL(link).origin === base.origin && !new URL(link).search));
    assert.ok(await nav.evaluate(el => el.scrollWidth <= el.clientWidth));
    const bounds = await directory.boundingBox();
    for (const link of await shortcuts.all()) {
        assert.ok(links.includes(await link.getAttribute('href')));
        const box = await link.boundingBox();
        assert.ok(box.y + box.height <= bounds.y + 1, 'Shortcut overlaps the open directory');
    }
    await shot('directory');
    await toggle.focus();
    await page.keyboard.press('Enter');
    await directory.waitFor({state: 'hidden'});
}

async function check(browser, width, path, mode) {
    const mobile = width < 600;
    const context = await browser.newContext({
        viewport: { width, height: width === 320 ? 620 : 840 },
        isMobile: mobile, hasTouch: mobile, serviceWorkers: 'block',
    });
    const page = await context.newPage();
    page.setDefaultTimeout(12000);
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await context.route('**/*', route => {
        const request = route.request();
        if (request.method() === 'POST' && request.url() === base.origin + '/usage/outils') {
            errors.push('Le navigateur de test a tenté de compter une visite.');
        }
        if (request.method() !== 'GET' || new URL(request.url()).origin !== base.origin) return route.abort();
        return route.continue();
    });
    await page.addInitScript(mode => {
        Object.defineProperty(navigator, 'clipboard', {value: {
            writeText: async text => {
                if (mode === 'blocked') throw new Error('Permission denied');
                window.copied = text;
            },
        }});
        Object.defineProperty(navigator, 'canShare', {value: data => !data.files || mode !== 'desktop'});
        Object.defineProperty(navigator, 'share', {value: mode === 'desktop' ? undefined : async payload => {
            if (mode === 'blocked') throw new DOMException('Cancelled', 'AbortError');
            if (payload.files) {
                const file = payload.files[0];
                window.sharedImage = {
                    text: payload.text, name: file.name, type: file.type, count: payload.files.length,
                    bytes: Array.from(new Uint8Array(await file.arrayBuffer())),
                };
                return;
            }
            window.shared = payload;
        }});
    }, mode);
    const url = new URL(path, base).href;
    const form = '/outils/remplir-formulaire-pdf';
    const editor = '/outils/modifier-pdf';
    const isForm = path === form;
    const editorUrl = new URL(editor, base).href;
    const result = await page.goto(url + '?token=private-test#trace', { waitUntil: 'domcontentloaded', timeout: 60000 });
    assert.equal(result.status(), 200);
    const trigger = page.locator('.tool-share-open');
    const dialog = page.locator('#tool-share');
    const picker = dialog.locator('select');
    await trigger.waitFor();
    if (path === '/outils/creer-facture') {
        await page.locator('input[name=client_name]').evaluate(input => { input.value = 'Client confidentiel'; });
    }
    const shot = async name => {
        if (screenshots) await page.screenshot({path: `${screenshots}/share-${width}-${path.split('/').pop()}-${name}.png`});
    };
    const action = page.locator('.other-tools__pdf');
    if (isForm || path === editor) {
        assert.equal((await action.textContent()).trim(), isForm ? 'Modifier un PDF scanné' : 'Remplir un formulaire PDF');
        assert.ok(await action.evaluate(a => {
            const box = a.getBoundingClientRect();
            return box.left >= 0 && box.right <= innerWidth && box.height >= 44 && box.bottom <= innerHeight;
        }));
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    } else {
        assert.equal(await action.count(), 0);
    }
    await shot('page');
    if (path !== '/outils') await checkDirectory(page, width, url, shot);
    assert.ok(await trigger.evaluate(el => el.getBoundingClientRect().right <= innerWidth));
    await trigger.click();
    assert.equal(await picker.inputValue(), url);
    assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
    assert.equal(await dialog.locator('[data-native]').isVisible(), mode !== 'desktop');
    await dialog.locator('[data-cover]').evaluate(image => image.decode());
    const shareImage = dialog.locator('[data-share-image]');
    const download = dialog.locator('[data-download-image]');
    const cover = new URL(await page.locator('meta[property="og:image"]').getAttribute('content'));
    const version = cover.searchParams.get('v');
    assert.match(version, /^[a-f0-9]{8}$/);
    assert.equal(await download.getAttribute('href'), cover.href);
    if (mode !== 'desktop') await shareImage.waitFor();
    else assert.equal(await shareImage.isVisible(), false);
    if (base.protocol === 'https:') {
        assert.equal(await page.locator('meta[property="og:image:secure_url"]').getAttribute('content'), cover.href);
    }
    await shot('dialog');
    const preview = await page.locator('meta[property="og:description"]').getAttribute('content');
    const text = await picker.locator('option:checked').getAttribute('data-message');
    assert.ok(preview && text);
    assert.notEqual(text, preview);
    assert.equal(await dialog.locator('p[data-preview]').textContent(), preview);
    assert.equal(await dialog.locator('[data-cover]').getAttribute('src'), await page.locator('meta[property="og:image"]').getAttribute('content'));
    if (path === '/outils') {
        assert.match(preview, /Après activation.*factures électroniques.*via SUPER PDP/);
        assert.match(text, /devis.*facture.*PDF/);
        assert.doesNotMatch(preview + ' ' + text, /facture?[ -]?x|prokejem pro|partenariat/i);
        assert.ok(await dialog.locator('[data-channel="whatsapp"]').evaluate(a => a.getBoundingClientRect().bottom <= innerHeight));
    }
    const message = text + '\n\n' + url;
    if (isForm) {
        assert.equal(text, 'Remplissez un formulaire PDF et modifiez vos PDF scannés en préservant la qualité visuelle et la mise en page grâce à la technologie OCR.');
        assert.match(preview, /OCR reconnaît le texte/);
        assert.equal(await page.locator('meta[property="og:image:alt"]').getAttribute('content'),
            'Essayez ces outils pour remplir vos formulaires ou modifier des fichiers PDF | Prokejem Outils');
        if (page.viewportSize().height >= 800) {
            const image = await dialog.locator('[data-cover]').boundingBox();
            assert.ok(image.width >= Math.min(290, width - 80), 'PDF card too small to read');
        }
        if (mode === 'desktop') {
            assert.ok(await dialog.evaluate(el => el.scrollHeight <= el.clientHeight + 1), 'PDF preview cut off on desktop');
        }
        assert.ok(await dialog.locator('[data-channel="whatsapp"]').evaluate(a => a.getBoundingClientRect().bottom <= innerHeight));
        assert.doesNotMatch(await dialog.innerText(), /sans imprimer|écrivez sur les pointillés/i);
        assert.deepEqual((await dialog.locator('.ts-preview').innerText()).match(/https?:\/\/\S+/g), [url]);
        assert.equal(await dialog.locator('[data-copy=link]').innerText(), 'Copier le lien');
    }
    assert.equal(await dialog.locator('p[data-message]').textContent(), text);
    assert.doesNotMatch(await dialog.innerText(), /private-test|#trace|Client confidentiel/);
    const channel = async name => new URL(await dialog.locator(`[data-channel="${name}"]`).getAttribute('href'));
    assert.equal((await channel('whatsapp')).searchParams.get('text'), message + '?via=whatsapp&apercu=' + version);
    assert.equal((await channel('email')).searchParams.get('body'), message + '?via=email');
    assert.equal((await channel('facebook')).searchParams.get('u'), url + '?via=facebook');
    assert.equal((await channel('linkedin')).searchParams.get('url'), url + '?via=linkedin');
    const imageName = isForm ? 'pdf-form.jpg' : path === '/outils/scanner-document' ? 'scanner.jpg'
        : path === '/outils' ? 'index.jpg' : null;
    if (mode === 'mobile' && imageName) {
        await shareImage.click();
        await dialog.waitFor({state: 'hidden'});
        const shared = await page.evaluate(() => window.sharedImage);
        assert.equal(shared.text, message + '?via=partage');
        assert.equal(shared.count, 1);
        assert.equal(shared.name, 'prokejem-' + imageName);
        assert.equal(shared.type, 'image/jpeg');
        assert.ok(Buffer.from(shared.bytes).equals(fs.readFileSync('public/images/outils/partage/' + imageName)));
        await trigger.click();
    } else if (mode === 'desktop' && imageName) {
        const [file] = await Promise.all([page.waitForEvent('download'), download.click()]);
        assert.equal(file.suggestedFilename(), 'prokejem-' + imageName);
        assert.ok(fs.readFileSync(await file.path()).equals(fs.readFileSync('public/images/outils/partage/' + imageName)));
    }
    await dialog.locator('[data-copy=message]').click();
    if (mode === 'blocked') {
        assert.equal(await dialog.locator('textarea').inputValue(), message + '?via=copie');
        await shareImage.click();
        assert.ok(await dialog.isVisible() && await download.isVisible());
        await dialog.locator('[data-native]').click();
        assert.equal(await dialog.locator('[role=status]').innerText(), '');
    } else {
        assert.equal(await page.evaluate(() => window.copied), message + '?via=copie');
        await dialog.locator('[data-copy=link]').click();
        assert.equal(await page.evaluate(() => window.copied), url + '?via=copie');
    }

    const other = new URL(path === '/outils' ? '/outils/pdf-en-word' : '/outils', base).href;
    await picker.selectOption(other);
    assert.equal(await dialog.locator('p[data-preview]').textContent(), await picker.locator('option:checked').getAttribute('data-preview'));
    assert.notEqual(await dialog.locator('p[data-preview]').textContent(), preview);
    assert.equal(await dialog.locator('[data-url]').textContent(), other);
    assert.notEqual(await dialog.locator('p[data-message]').textContent(), text);
    assert.equal(await dialog.locator('textarea').isVisible(), false);
    const otherCover = new URL(await picker.locator('option:checked').getAttribute('data-image'));
    assert.equal(await download.getAttribute('href'), otherCover.href);
    assert.ok((await channel('whatsapp')).searchParams.get('text').endsWith('\n\n' + other + '?via=whatsapp&apercu=' + otherCover.searchParams.get('v')));
    await page.keyboard.press('Escape');
    await trigger.click();
    assert.equal(await picker.inputValue(), url);
    if (mode === 'mobile') {
        await dialog.locator('[data-native]').click();
        const payload = await page.evaluate(() => window.shared);
        assert.deepEqual(payload, {title: payload.title, text, url: url + '?via=partage'});
    } else {
        await dialog.locator('[data-close]').click();
    }
    await dialog.waitFor({state: 'hidden'});
    if (isForm || path === editor) {
        const target = isForm ? editorUrl : new URL(form, base).href;
        if (mobile) await action.tap();
        else await action.click();
        await page.waitForURL(target);
        assert.equal(await action.getAttribute('href'), url);
        await page.locator('#browse').waitFor();
    }
    if (path === '/outils/creer-facture') {
        assert.equal(await page.locator('input[name=client_name]').inputValue(), 'Client confidentiel');
    }
    if (path === '/outils/modifier-photo') {
        await page.locator('.other-tools__quick a').first().click();
        await page.waitForURL(new URL('/outils/modifier-pdf', base).href);
        assert.equal(await page.locator('h1').innerText(), 'Éditeur PDF efficace');
    }
    assert.deepEqual(errors, []);
    console.log('OK', path, width, mode);
    await context.close();
}

(async () => {
    const browser = await chromium.launch({executablePath: process.env.CHROME_PATH || undefined});
    try {
        await check(browser, 375, '/outils', 'mobile');
        await check(browser, 320, '/outils', 'mobile');
        await check(browser, 1366, '/outils', 'desktop');
        await check(browser, 320, '/outils/modifier-pdf', 'mobile');
        await check(browser, 375, '/outils/modifier-photo', 'mobile');
        await check(browser, 375, '/outils/scanner-document', 'mobile');
        await check(browser, 1366, '/outils/scanner-document', 'desktop');
        await check(browser, 320, '/outils/remplir-formulaire-pdf', 'blocked');
        await check(browser, 375, '/outils/remplir-formulaire-pdf', 'mobile');
        await check(browser, 1366, '/outils/remplir-formulaire-pdf', 'desktop');
        await check(browser, 390, '/outils/creer-facture', 'mobile');
        await check(browser, 375, '/outils/creer-devis', 'mobile');
        await check(browser, 1366, '/outils/facturation-electronique', 'desktop');
        await check(browser, 1366, '/outils/pdf-en-word', 'desktop');
        await check(browser, 414, '/creer-devis-facture-gratuit', 'desktop');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
