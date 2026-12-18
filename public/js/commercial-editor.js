(() => {
    'use strict';
    const identity = document.querySelector('[data-commercial-identity]');
    const panel = document.querySelector('[data-panel]');
    if (!identity || !panel) return;
    const form = identity.closest('form');
    const field = name => form.elements.namedItem(name);
    const value = name => field(name)?.value.trim() || '';
    const taxFields = () => [...form.querySelectorAll('[name$="[tax_rate]"]')];
    const invoice = identity.dataset.invoice === '1';
    const issueBox = panel.querySelector('[data-issues]');
    const eur = new Intl.NumberFormat('fr-FR', {style: 'currency', currency: 'EUR'});
    const money = n => eur.format(n / 100);
    const cents = n => Math.round((n + Number.EPSILON * n) * 100);
    const show = (name, visible, needed = visible) => {
        const input = field(name);
        input.closest('[data-for]').hidden = !visible;
        input.disabled = !visible;
        input.required = needed;
    };
    const showField = input => {
        const details = input.closest('details');
        if (details) details.open = true;
        if (input.closest('[data-pk-lines]') && !input.getClientRects().length) {
            const advanced = form.querySelector('[data-pk-lines-advanced]');
            if (advanced && !advanced.checked) advanced.click();
        }
    };
    const suggest = () => Number(field('territory').selectedOptions[0].dataset.rate);
    const reason = () => field('vat_regime').selectedOptions[0].dataset.reason;
    const labels = {
        vat_regime: 'Régime de TVA', legal_form: 'Forme juridique', legal_detail: 'Précision du statut', siret: 'SIRET à 14 chiffres',
        register_city: 'Ville du RCS', capital: 'Capital social', seller_name: 'Nom de l’émetteur', seller_address: 'Adresse de l’émetteur',
        client_name: 'Nom du client', client_address: 'Adresse du client', tva_number: 'N° de TVA de l’émetteur',
        client_vat_number: 'N° de TVA du client', client_registration_number: 'Immatriculation du client',
        quote_confirmed: 'Accord du client et acomptes',
        reference: 'Référence du devis ou du contrat', deposit_percentage: 'Pourcentage d’acompte',
        subject: 'Objet du document', vat_exemption_reason: 'Mention d’exonération',
        valid_until: 'Date de validité', service_date: 'Date de l’opération', due_date: 'Date d’échéance',
        late_penalty_rate: 'Taux de retard', payment_terms: 'Conditions de paiement',
        early_payment_discount: 'Escompte', tax_rate: 'Taux de TVA', previous_number: 'Dernier numéro',
        description: 'Désignation', unit_price: 'Prix HT', quantity: 'Quantité', discount_percent: 'Remise',
    };
    function review() {
        const business = value('client_type') === 'business';
        const regime = value('vat_regime');
        const standard = regime === 'standard';
        const vatClient = ['reverse','eu'].includes(regime);
        const businessId = field('client_registration_number');
        const company = identity.dataset.companies.split(',').includes(value('legal_form'));
        show('capital', company);
        field('register_city').required = company;
        identity.querySelector('[data-rcs]').textContent = company ? 'obligatoire' : 'si immatriculé';
        show('foreign_register', business, false);
        show('legal_detail', value('legal_form') === 'other');
        show('vat_debits', standard, false);
        field('tva_number').required = standard || regime === 'eu';
        field('client_vat_number').required = vatClient;
        businessId.required = business;
        form.querySelectorAll('[data-business]').forEach(label => {
            label.hidden = !business && !vatClient;
            label.querySelector('input').disabled = label.hidden;
        });
        const clientId = value('client_registration_number').replace(/\s+/g,'');
        const foreign = field('foreign_register').checked;
        businessId.setCustomValidity(business && !foreign && !/^\d{9}(?:\d{5})?$/.test(clientId)
            ? 'SIREN à 9 chiffres ou SIRET à 14 chiffres pour le client français.' : '');
        if (invoice) {
            const preparation = document.querySelector('[data-electronic]');
            if (preparation) {
                const note = (key, message) => { preparation.querySelector('[data-check="' + key + '"]').textContent = message; };
                note('client', !business ? 'Client particulier, aucun SIREN à fournir.' : foreign
                    ? 'Client étranger, vérifiez son immatriculation locale.' : businessId.validity.valid
                        ? 'SIREN du client · ' + clientId.slice(0, 9) : 'Renseignez le SIREN ou le SIRET du client.');
                note('nature', 'Nature · ' + field('operation_type').selectedOptions[0].textContent.trim());
                note('delivery', value('operation_type') === 'services' ? 'Aucune livraison de biens déclarée.'
                    : value('delivery_address') ? 'Adresse de livraison renseignée.' : 'Livraison à l’adresse du client. Indiquez toute autre adresse.');
                note('debits', standard && field('vat_debits').checked ? 'Option sur les débits mentionnée sur le PDF.'
                    : 'Option sur les débits non sélectionnée.');
                preparation.querySelector('[data-local-note]').hidden = !['mayotte', 'guyane'].includes(value('territory'));
            }
        }
        field('client_type').setCustomValidity(vatClient && !business ? 'Ce régime nécessite un client professionnel.' : '');
        field('operation_type').setCustomValidity(regime === 'eu' && value('operation_type') !== 'goods' ? 'Sélectionnez une vente de biens.' : '');
        field('territory').setCustomValidity((regime === 'local' && suggest() !== 0) || (standard && suggest() === 0)
            ? 'Vérifiez le territoire et le régime de TVA.' : '');
        const deadline = field(invoice ? 'due_date' : 'valid_until');
        deadline.required = true;
        deadline.min = identity.dataset.today;
        if (invoice) {
            const penalty = field('late_penalty_rate');
            penalty.required = business;
            penalty.min = business ? identity.dataset.penalty : '0';
            penalty.setCustomValidity(business && penalty.value && +penalty.value < +penalty.min
                ? 'Pénalités de retard de ' + penalty.min.replace('.', ',') + ' % minimum' : '');
            const limit = new Date(identity.dataset.today + 'T00:00:00Z');
            limit.setUTCDate(limit.getUTCDate() + 60);
            deadline.max = business ? limit.toISOString().slice(0, 10) : '';
        }
        const siret = value('siret');
        identity.querySelector('[data-siren]').textContent = /^\d{14}$/.test(siret)
            ? 'SIREN ' + siret.slice(0,9) : 'Le SIREN sera déduit du SIRET.';
        identity.querySelector('[data-tax-hint]').textContent = reason() || (standard
            ? 'Taux normal indicatif de ' + suggest().toLocaleString('fr-FR') + ' %. Ajustez les lignes selon votre activité.'
            : 'Renseignez le motif et la référence de votre exonération.');
        const groups = new Map();
        const lines = panel.querySelector('[data-rows]');
        lines.replaceChildren();
        const rates = taxFields();
        const defaultRate = Number(value('tax_rate'));
        field('tax_rate')?.setCustomValidity(regime && !standard && defaultRate > 0 ? 'Ce régime requiert un taux de 0 %.' : '');
        let subtotal = 0;
        rates.forEach((input, i) => {
            const prefix = input.name.replace(/\[tax_rate\]$/, '');
            const item = key => value(prefix + '[' + key + ']');
            const rate = input.value === '' ? defaultRate : Number(input.value);
            input.setCustomValidity(regime && !standard && rate !== 0 ? 'Ce régime requiert un taux de 0 %.' : '');
            const amount = cents(Number(item('quantity')) * Number(item('unit_price')) * (1 - Number(item('discount_percent')) / 100));
            subtotal += amount;
            groups.set(rate, (groups.get(rate) || 0) + amount);
            if (i > 2) return;
            const row = document.createElement('div');
            const label = document.createElement('span');
            label.textContent = item('description') || 'Ligne ' + (i + 1);
            row.append(label, money(amount));
            lines.append(row);
        });
        if (rates.length > 3) lines.append('+' + (rates.length - 3) + ' autres lignes');
        let total = subtotal;
        groups.forEach((amount, rate) => { total += cents((amount / 100) * rate / 100); });
        const exemption = field('vat_exemption_reason');
        const zero = !!regime && (groups.get(0) > 0 || !standard);
        if (!regime) identity.querySelector('[data-tax-hint]').textContent = 'Sélectionnez le régime applicable pour ajuster les taux.';
        if (reason()) exemption.value = reason();
        exemption.readOnly = !!reason();
        exemption.disabled = !zero;
        exemption.required = zero && !reason();
        const wrapper = exemption.closest('#exemption');
        if (wrapper) wrapper.hidden = !zero;
        const output = (key, text) => { panel.querySelector('[data-output="' + key + '"]').textContent = text; };
        output('seller_name', value('seller_name') || 'Votre entreprise');
        output('client_name', 'Pour ' + (value('client_name') || 'votre client'));
        output('subject', value('subject') || 'Objet du document');
        const deposit = form.querySelector('#deposit-total');
        if (deposit) {
            lines.replaceChildren();
            const parts = JSON.parse(deposit.dataset.parts || '[]');
            for (const [rate, due] of parts.slice(0, 3)) {
                const row = document.createElement('div');
                const label = document.createElement('span');
                label.textContent = 'Acompte à ' + rate.toLocaleString('fr-FR') + ' % de TVA';
                row.append(label, money(due));
                lines.append(row);
            }
            if (parts.length > 3) lines.append('+' + (parts.length - 3) + ' autres taux');
        }
        output('amount', deposit ? deposit.value : money(total));
        const issues = new Map();
        for (const input of form.elements) {
            if (!input.willValidate || input.disabled) continue;
            if (input.validity.valid && !(input.required && !input.value.trim())) continue;
            const match = input.name.match(/^items\[(\d+)\]\[(\w+)\]$/);
            const key = match ? match[2] : input.name;
            const label = labels[key] || input.name.replaceAll('_', ' ');
            const issue = input.validity.customError ? input.validationMessage : label;
            issues.set(input, match ? 'Ligne ' + (+match[1] + 1) + ' · ' + issue : issue);
        }
        const status = panel.querySelector('[data-progress]');
        status.textContent = issues.size ? issues.size + (issues.size > 1 ? ' points à vérifier' : ' point à vérifier') : '✓ Champs vérifiés';
        panel.classList.toggle('ce-ok', !issues.size);
        issueBox.replaceChildren();
        for (const [input, text] of issues) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = text;
            button.onclick = () => {
                showField(input);
                input.focus({preventScroll:true});
                input.scrollIntoView({block:'center'});
            };
            issueBox.append(button);
        }
    }

    function changeTax(event) {
        const regime = field('vat_regime');
        if (event.target === field('territory')) {
            if (!suggest()) regime.value = 'local';
            else if (!regime.value || regime.value === 'local') regime.value = regime.querySelector('[value="standard"]') ? 'standard' : 'franchise';
        } else if (event.target !== regime) return;
        const rate = regime.value === 'standard' ? suggest() : 0;
        if (field('tax_rate')) field('tax_rate').value = rate;
        taxFields().forEach(input => {
            if (!field('tax_rate') || input.value !== '') input.value = rate;
        });
        field('vat_exemption_reason').value = reason();
        // The public totals listen to line inputs, Pro also has a document rate.
        (field('tax_rate') || taxFields()[0])?.dispatchEvent(new Event('input', {bubbles:true}));
        if (typeof window.recalculate === 'function') window.recalculate();
    }

    const reuse = identity.querySelector('[data-seller]');
    if (reuse) {
        reuse.hidden = false;
        reuse.addEventListener('click', () => {
            for (const [name, text] of Object.entries(JSON.parse(reuse.dataset.seller))) {
                if (field(name)) field(name).value = text ?? '';
            }
            found.hidden = true;
            review();
        });
    }
    const lookup = identity.querySelector('[data-lookup]');
    const found = identity.querySelector('[data-found]');
    lookup.hidden = false;
    lookup.addEventListener('click', async () => {
        const siret = value('siret');
        if (!/^\d{14}$/.test(siret)) return field('siret').reportValidity();
        lookup.disabled = true;
        found.hidden = false;
        found.textContent = 'Consultation de l’annuaire public…';
        try {
            const response = await fetch(lookup.dataset.lookup + '/' + siret, {headers: {'Accept': 'application/json'}});
            const company = response.ok && (await response.json()).company;
            if (!company?.name) throw new Error();
            found.textContent = [company.name, company.address].filter(Boolean).join(' · ');
            const use = document.createElement('button');
            use.type = 'button';
            use.textContent = 'Utiliser ces informations';
            use.onclick = () => {
                if (value('siret') !== siret) return;
                field('seller_name').value = company.name.slice(0,160);
                if (company.address) field('seller_address').value = company.address.slice(0,400);
                found.hidden = true;
                review();
            };
            found.append(use);
        } catch {
            found.textContent = 'Établissement non confirmé. Vous pouvez saisir vos coordonnées à la main.';
        } finally {
            lookup.disabled = false;
            if (value('siret') !== siret) found.hidden = true;
        }
    });
    field('siret').addEventListener('input', () => { found.hidden = true; });
    form.addEventListener('change', event => { changeTax(event); review(); });
    form.addEventListener('input', review);
    form.addEventListener('invalid', event => showField(event.target), true);
    new MutationObserver(review).observe(form.querySelector('#doc-lines, [data-pk-lines-rows]'), {childList:true});
    window.addEventListener('pageshow', review);
    if (matchMedia('(max-width:730px)').matches) panel.querySelector('details').open = false;
    // Respect manual per-line rates on an existing document. Replay only changes
    // made while this deferred script was still on the network.
    function changedBeforeLoad(name) {
        const select = field(name);
        const initial = [...select.options].find(option => option.defaultSelected) || select.options[0];
        return select.value !== initial.value;
    }
    if (changedBeforeLoad('vat_regime')) changeTax({target:field('vat_regime')});
    else if (changedBeforeLoad('territory')) changeTax({target:field('territory')});
    review();
    panel.hidden = false;
})();
