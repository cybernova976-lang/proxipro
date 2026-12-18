(() => {
    'use strict';
    const panel = document.querySelector('[data-calculator]');
    if (!panel) return;
    const amount = panel.querySelector('#vat-amount');
    const rate = panel.querySelector('#vat-rate');
    const error = panel.querySelector('#vat-error');
    const options = panel.querySelectorAll('[data-rate]');
    const eur = new Intl.NumberFormat('fr-FR', {style:'currency', currency:'EUR'});

    // Parse cents and basis points without converting a decimal string to a float.
    function hundredths(raw) {
        const match = raw.trim().match(/^(\d+|\d{1,3}(?:[ \u00a0\u202f]\d{3})+)(?:[,.](\d{0,2}))?$/);
        if (!match) return null;
        return BigInt(match[1].replace(/\s/g, '') + (match[2] || '').padEnd(2, '0'));
    }
    const divide = (n, denominator) => (n + denominator / 2n) / denominator;
    const display = (name, cents) => {
        panel.querySelector('#vat-' + name).value = cents === null ? '—' : eur.format(Number(cents) / 100);
    };

    function calculate() {
        const grossFirst = panel.querySelector('[name="direction"]:checked').value === 'gross';
        panel.querySelector('#amount-label').textContent = grossFirst ? 'Montant TTC en euros' : 'Montant HT en euros';
        const price = hundredths(amount.value);
        const percent = hundredths(rate.value);
        const badPrice = price === null || price > 99999999999n;
        const badRate = percent === null || percent > 10000n;
        amount.setAttribute('aria-invalid', String(badPrice));
        rate.setAttribute('aria-invalid', String(badRate));
        for (const option of options) {
            option.setAttribute('aria-pressed', String(percent === hundredths(option.dataset.rate)));
        }
        error.hidden = !badPrice && !badRate;
        if (!error.hidden) {
            error.textContent = badPrice ? 'Montant entre 0 et 999 999 999,99 €, avec deux décimales au maximum.'
                : 'Taux entre 0 et 100 %, avec deux décimales au maximum.';
            for (const key of ['net', 'tax', 'gross']) display(key, null);
            return;
        }
        const net = grossFirst ? divide(price * 10000n, 10000n + percent) : price;
        const gross = grossFirst ? price : net + divide(net * percent, 10000n);
        display('net', net);
        display('tax', gross - net);
        display('gross', gross);
    }

    panel.addEventListener('input', calculate);
    for (const option of options) {
        option.addEventListener('click', () => {
            rate.value = option.dataset.rate;
            calculate();
        });
    }
    panel.querySelector('#vat-reset').addEventListener('click', () => {
        panel.querySelector('[value="net"]').checked = true;
        amount.value = '100';
        rate.value = '20';
        calculate();
        amount.select();
    });
    window.addEventListener('pageshow', calculate);
    calculate();
    panel.hidden = false;
})();
