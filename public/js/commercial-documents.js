(() => {
    'use strict';
    const form = document.getElementById('commercial-form');
    if (!form) return;
    const rows = form.querySelector('#doc-lines');
    const add = form.querySelector('#add-line');
    const eur = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
    const field = (row, name) => row.querySelector('[name$="[' + name + ']"]');
    const value = input => input.valueAsNumber || 0;
    const cents = n => Math.round((n + Number.EPSILON * n) * 100);
    const money = n => eur.format(n / 100);

    function conditional(id, visible) {
        const label = document.getElementById(id);
        if (!label) return;
        label.hidden = !visible;
        label.querySelector('input').disabled = !visible;
        label.querySelector('input').required = visible;
    }

    function update() {
        let subtotal = 0;
        const groups = new Map();
        for (const row of rows.children) {
            const amount = cents(value(field(row, 'quantity')) * value(field(row, 'unit_price'))
                * (1 - value(field(row, 'discount_percent')) / 100));
            const rate = value(field(row, 'tax_rate'));
            groups.set(rate, (groups.get(rate) || 0) + amount);
            subtotal += amount;
            row.querySelector('output').value = money(amount);
        }
        // DocumentTotals rounds each discounted line, then applies VAT to each rate's base.
        let tax = 0;
        groups.forEach((base, rate) => { tax += Math.round(base * Math.round(rate * 100) / 10000); });
        const deposit = form.querySelector('#deposit-total');
        if (deposit) {
            const contract = subtotal + tax;
            const percent = form.elements.deposit_percentage;
            const basisPoints = Math.round(value(percent) * 100);
            subtotal = tax = 0;
            const parts = [];
            for (const [rate, base] of groups) {
                const due = Math.round(base * basisPoints / 10000);
                if (due <= 0) continue;
                subtotal += due;
                tax += Math.round(due * Math.round(rate * 100) / 10000);
                parts.push([rate, due]);
            }
            percent.setCustomValidity(!subtotal && contract ? 'L’acompte doit atteindre au moins un centime hors taxes.' : '');
            form.querySelector('#contract-total').value = money(contract);
            deposit.value = money(subtotal + tax);
            deposit.dataset.parts = JSON.stringify(parts);
            form.querySelector('#contract-balance').value = money(contract - subtotal - tax);
        }
        form.querySelector('#subtotal').value = money(subtotal);
        form.querySelector('#tax-amount').value = money(tax);
        form.querySelector('#grand-total').value = money(subtotal + tax);
        conditional('exemption', groups.get(0) > 0 || form.elements.vat_regime?.value === 'exempt');
        conditional('penalty', form.elements.client_type?.value === 'business');
        form.dispatchEvent(new Event('commercial:totals'));
    }

    function renumber() {
        Array.from(rows.children).forEach((row, index) => {
            row.querySelectorAll('input').forEach(input => {
                input.name = input.name.replace(/^items\[\d+\]/, 'items[' + index + ']');
            });
            const remove = row.querySelector('.remove-line');
            remove.hidden = rows.children.length === 1;
            remove.setAttribute('aria-label', 'Retirer la ligne ' + (index + 1));
        });
        add.hidden = rows.children.length >= 50;
        update();
    }

    add.addEventListener('click', () => {
        const row = rows.lastElementChild.cloneNode(true);
        const rate = field(rows.lastElementChild, 'tax_rate').value;
        row.querySelectorAll('input').forEach(input => { input.value = ''; input.defaultValue = ''; });
        field(row, 'quantity').value = '1';
        field(row, 'tax_rate').value = rate;
        rows.appendChild(row);
        renumber();
        field(row, 'description').focus();
    });
    const choices = form.querySelector('[data-tax-choices]');
    if (choices) {
        const regime = form.elements.vat_regime;
        const showRegime = () => {
            choices.querySelectorAll('button').forEach(button => {
                button.setAttribute('aria-pressed', String(regime.value === button.dataset.vat));
            });
            const option = regime.selectedOptions[0];
            form.querySelector('[data-current-vat]').textContent = option?.dataset.reason || option?.textContent || '';
        };
        choices.addEventListener('click', event => {
            const button = event.target.closest('[data-vat]');
            if (!button || regime.value === button.dataset.vat) return;
            regime.value = button.dataset.vat;
            regime.dispatchEvent(new Event('change', {bubbles:true}));
        });
        choices.hidden = false;
        form.addEventListener('change', () => queueMicrotask(showRegime));
        window.addEventListener('pageshow', showRegime);
        showRegime();
    }

    const presets = form.querySelector('[data-presets]');
    if (presets) {
        presets.hidden = false;
        presets.addEventListener('click', event => {
            const button = event.target.closest('[data-line]');
            if (!button) return;
            let row = [...rows.children].find(r => !field(r, 'description').value.trim());
            if (!row) {
                if (rows.children.length >= 50) return;
                add.click();
                row = rows.lastElementChild;
            }
            const description = field(row, 'description');
            description.value = button.dataset.line + ' — ';
            description.dispatchEvent(new Event('input', {bubbles:true}));
            description.focus();
        });
    }
    rows.addEventListener('click', event => {
        const button = event.target.closest('.remove-line');
        if (button && rows.children.length > 1) {
            button.closest('.doc-line').remove();
            renumber();
            add.focus();
        }
    });
    form.addEventListener('input', update);
    form.addEventListener('invalid', event => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    window.addEventListener('pageshow', update);
    renumber();
    document.querySelector('.doc-problems')?.focus();
})();
