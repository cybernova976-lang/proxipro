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
    function validRegistration(id) {
        const check = code => [...code].reverse().reduce((sum, digit, i) => {
            const n = Number(digit) * (1 + i % 2);
            return sum + (n > 9 ? n - 9 : n);
        }, 0) % 10 === 0;
        if (!/^\d{9}(?:\d{5})?$/.test(id) || /^0{9}/.test(id) || !check(id.slice(0, 9))) return false;
        return id.length === 9 || (!id.endsWith('00000') && (check(id)
            || (id.startsWith('356000000') && [...id].reduce((s, d) => s + Number(d), 0) % 5 === 0)));
    }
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
        identity.querySelector('[data-client-search]').hidden = !business || foreign;
        businessId.setCustomValidity(business && !foreign && !validRegistration(clientId)
            ? 'SIREN ou SIRET client invalide. Vérifiez les 9 ou 14 chiffres.' : '');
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
            const auto = !identity.dataset.penalty;
            penalty.disabled = auto || !business;
            penalty.required = !auto && business;
            if (auto) penalty.value = '';
            penalty.closest('label, .col-md-6').hidden = !business;
            penalty.min = business && !auto ? identity.dataset.penalty : '0';
            penalty.setCustomValidity(business && penalty.value && +penalty.value < +penalty.min
                ? 'Pénalités de retard de ' + penalty.min.replace('.', ',') + ' % minimum' : '');
            const limit = new Date(identity.dataset.today + 'T00:00:00Z');
            limit.setUTCDate(limit.getUTCDate() + 60);
            deadline.max = business ? limit.toISOString().slice(0, 10) : '';
        }
        const siret = value('siret');
        const valid = siret.length === 14 && validRegistration(siret);
        field('siret').setCustomValidity(siret && !valid ? 'Vérifiez les 14 chiffres du SIRET.' : '');
        identity.querySelector('[data-siren]').textContent = valid
            ? 'SIREN ' + siret.slice(0,9) + ' · Utilisez Rechercher pour vérifier l’établissement.'
            : siret ? 'SIRET invalide ou incomplet.' : 'Le SIREN sera déduit du SIRET.';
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
        const breakdown = panel.querySelector('[data-vat-lines]');
        breakdown.replaceChildren();
        groups.forEach((amount, rate) => {
            const tax = Math.round(amount * Math.round(rate * 100) / 10000);
            total += tax;
            if (form.querySelector('#deposit-total')) return;
            const row = document.createElement('div');
            const label = document.createElement('span');
            label.textContent = 'TVA à ' + rate.toLocaleString('fr-FR') + ' %';
            row.append(label, money(tax));
            breakdown.append(row);
        });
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
        if (!invoice && field('deposit_percentage')) {
            const percentage = Math.round(Number(value('deposit_percentage')) * 100);
            let advance = 0;
            groups.forEach((amount, rate) => {
                const base = Math.round(amount * percentage / 10000);
                advance += base + Math.round(base * Math.round(rate * 100) / 10000);
            });
            let inline = form.querySelector('[data-deposit-inline]');
            if (!inline) {
                inline = document.createElement('small');
                inline.dataset.depositInline = '';
                inline.setAttribute('aria-live', 'polite');
                field('deposit_percentage').after(inline);
            }
            for (const element of [inline, panel.querySelector('[data-deposit-preview]')]) {
                element.hidden = !(percentage > 0 && percentage <= 10000);
                element.textContent = 'Acompte TTC ' + money(advance) + ' · Solde ' + money(total - advance);
            }
        }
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
        status.textContent = issues.size ? issues.size + (issues.size > 1 ? ' points à vérifier' : ' point à vérifier') : '✓ Saisie complète';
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

    // Garder les taux avec les champs eux-mêmes, même si les lignes sont renumérotées.
    const taxMemory = new WeakMap();
    const initial = name => [...field(name).options].find(o => o.defaultSelected)?.value ?? field(name).options[0].value;
    let activeTerritory = initial('territory');
    let activeRegime = initial('vat_regime');
    const regimes = new Map();
    function changeTax(event) {
        const regime = field('vat_regime');
        const territory = value('territory');
        const base = field('tax_rate');
        const rates = taxFields();
        regimes.set(activeTerritory, activeRegime);
        if (event.target === field('territory')) {
            if (regimes.get(territory)) regime.value = regimes.get(territory);
            else if (!suggest()) regime.value = 'local';
            else if (!regime.value || regime.value === 'local') regime.value = regime.querySelector('[value="standard"]') ? 'standard' : 'franchise';
        } else if (event.target !== regime) return;
        if (territory === activeTerritory && regime.value === activeRegime) return;
        const rate = regime.value === 'standard' ? suggest() : 0;
        const before = [base, ...rates].filter(Boolean).map(input => [input, input.value]);
        const reasonField = field('vat_exemption_reason');
        const oldReason = reasonField.value;
        function remember(input, fallback) {
            const saved = taxMemory.get(input) || new Map();
            if (activeRegime) saved.set(activeTerritory + '/' + activeRegime, input.value);
            taxMemory.set(input, saved);
            input.value = saved.get(territory + '/' + regime.value) ?? fallback;
        }
        before.forEach(([input, old]) => {
            const inherit = base && input !== base && old === '';
            remember(input, inherit ? '' : rate);
        });
        remember(reasonField, reason());
        const changes = before.filter(([input, old]) => old !== '' && Number(input.value) !== Number(old));
        if (changes.length && new Set(before.map(([, old]) => old).filter(Boolean)).size > 1
            && !window.confirm('Plusieurs taux de TVA sont utilisés. Adapter les taux à ce choix ? Vos taux actuels seront restaurés si vous revenez au régime précédent.')) {
            field('territory').value = activeTerritory;
            regime.value = activeRegime;
            before.forEach(([input, old]) => { input.value = old; });
            reasonField.value = oldReason;
            return;
        }
        activeTerritory = territory;
        activeRegime = regime.value;
        // The public totals listen to line inputs, Pro also has a document rate.
        (field('tax_rate') || taxFields()[0])?.dispatchEvent(new Event('input', {bubbles:true}));
        if (typeof window.recalculate === 'function') window.recalculate();
    }

    if (invoice) {
        const terms = field('payment_terms');
        const due = field('due_date');
        const choices = [
            ['cash','Paiement comptant'], ['0','Paiement à réception'],
            ...[7,15,30,45,60].map(n => [String(n), 'Paiement à ' + n + ' jours']),
            ['custom','Conditions personnalisées'],
        ];
        const preset = document.createElement('select');
        preset.className = 'ce-terms form-select';
        preset.setAttribute('aria-label', 'Délai de règlement');
        choices.forEach(([key, text]) => preset.add(new Option(text, key)));
        terms.before(preset);
        const dateFor = key => {
            const date = new Date(identity.dataset.today + 'T00:00:00Z');
            date.setUTCDate(date.getUTCDate() + (Number(key) || 0));
            return date.toISOString().slice(0,10);
        };
        function parseTerms() {
            const text = terms.value.trim().toLowerCase();
            if (/^(?:(?:paiement|règlement)\s+)?(?:à réception(?: de (?:la )?facture)?|comptant|immédiat)[. !]*$/.test(text)) return text.includes('comptant') ? 'cash' : '0';
            const match = text.match(/^(?:(?:paiement|règlement)\s+)?(?:à\s+)?(\d{1,3})\s+jours?(?:\s+(?:nets?|à compter de la date d[’']émission))?[. !]*$/);
            return match ? String(Number(match[1])) : 'custom';
        }
        function syncTerms() {
            const key = parseTerms();
            preset.value = choices.some(([id]) => id === key) ? key : 'custom';
            due.setCustomValidity(key !== 'custom' && due.value && dateFor(key) !== due.value
                ? 'Le délai annoncé ne correspond pas à la date d’échéance.' : '');
        }
        preset.onchange = () => {
            if (preset.value === 'custom') {
                terms.focus();
                terms.select();
                return;
            }
            terms.value = preset.selectedOptions[0].textContent;
            due.value = dateFor(preset.value);
            syncTerms();
            review();
        };
        due.addEventListener('input', () => {
            if (due.value && parseTerms() !== 'custom') {
                const days = (due.valueAsNumber - Date.parse(identity.dataset.today)) / 86400000;
                if (days >= 0) terms.value = days ? 'Paiement à ' + days + (days === 1 ? ' jour' : ' jours') : 'Paiement à réception';
            }
            syncTerms();
        });
        terms.addEventListener('input', syncTerms);
        terms.addEventListener('change', () => {
            const key = parseTerms();
            if (key !== 'custom') due.value = dateFor(key);
            syncTerms();
        });
        syncTerms();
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
        if (siret.length !== 14 || !validRegistration(siret)) return field('siret').reportValidity();
        lookup.disabled = true;
        found.hidden = false;
        found.textContent = 'Consultation de l’annuaire public…';
        try {
            const response = await fetch(lookup.dataset.lookup + '/' + siret + '?details=1', {headers: {'Accept': 'application/json'}});
            const {company, status} = response.ok ? await response.json() : {};
            if (status === 'closed') {
                found.textContent = 'Établissement fermé. Vérifiez le numéro de l’établissement actif.';
                return;
            }
            if (!company?.name) throw new Error();
            found.textContent = 'SIRET actif confirmé · ' + [company.name, company.legal, company.address].filter(Boolean).join(' · ');
            const use = document.createElement('button');
            use.type = 'button';
            use.textContent = 'Utiliser ces informations';
            use.onclick = () => {
                if (value('siret') !== siret) return;
                field('seller_name').value = company.name.slice(0,160);
                if (company.address) field('seller_address').value = company.address.slice(0,400);
                if (company.form && !(company.form === 'EI' && value('legal_form') === 'micro')) {
                    field('legal_form').value = company.form;
                }
                field('seller_name').dispatchEvent(new Event('input', {bubbles:true}));
                use.remove();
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
    const clientLookup = identity.querySelector('[data-client-lookup]');
    const results = identity.querySelector('[data-client-results]');
    const clientQuery = () => value('client_registration_number').replace(/\s/g, '') || value('client_company') || value('client_name');
    let revision = 0;
    function resetLookup() {
        revision++;
        results.hidden = true;
    }
    form.addEventListener('input', event => {
        if (/^(client_|foreign_register)/.test(event.target.name)) resetLookup();
    });
    clientLookup.onclick = async () => {
        const query = clientQuery();
        const id = value('client_registration_number') !== '';
        results.hidden = false;
        if (id && !validRegistration(query)) {
            results.textContent = 'Vérifiez le numéro ou effacez-le pour rechercher par nom.';
            return;
        }
        if (query.length < 3) {
            results.textContent = 'Saisissez au moins trois lettres du nom de l’entreprise cliente ou son numéro.';
            field('client_name').focus();
            return;
        }
        const token = ++revision;
        clientLookup.disabled = true;
        results.textContent = 'Consultation de l’annuaire…';
        try {
            const suffix = id ? '/' + query : '?name=' + encodeURIComponent(query.slice(0, 100));
            const response = await fetch(lookup.dataset.lookup + suffix, {headers: {'Accept': 'application/json'}});
            const data = response.ok && await response.json();
            if (revision !== token || query !== clientQuery()) return;
            const options = id && data.company ? [{...data.company, id:query}] : data.companies;
            if (!options?.length) throw new Error();
            results.textContent = 'Entreprises actives · Choisissez pour remplir les coordonnées.';
            for (const option of options) {
                const use = document.createElement('button');
                use.type = 'button';
                use.textContent = [option.name, option.id, option.address].filter(Boolean).join(' · ');
                use.onclick = () => {
                    if (revision !== token || query !== clientQuery()) return;
                    if (field('client_id')) field('client_id').value = '';
                    field('client_registration_number').value = option.id;
                    field('client_name').value = option.name.slice(0,160);
                    if (field('client_company')) field('client_company').value = option.name.slice(0,160);
                    if (option.address) field('client_address').value = option.address.slice(0,255);
                    results.textContent = 'Identifiant actif confirmé · ' + option.id;
                    review();
                };
                results.append(use);
            }
        } catch {
            if (revision === token) results.textContent = 'Entreprise non confirmée. Vérifiez les coordonnées avant de continuer.';
        } finally {
            clientLookup.disabled = false;
        }
    };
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
