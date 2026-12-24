(() => {
    'use strict';
    const card = document.querySelector('[data-register]');
    if (!card) return;
    const input = card.querySelector('#register-id');
    const form = card.closest('form');
    const field = name => form.elements.namedItem(name);
    const button = card.querySelector('[data-search]');
    const output = card.querySelector('[data-result]');
    const digits = () => input.value.replace(/\s+/g, '');
    const messages = {
        closed: 'Entreprise ou établissement fermé. Vérifiez le SIRET actuel.',
        invalid: 'Numéro invalide. Vérifiez les chiffres.',
        unknown: 'Aucun établissement public confirmé pour ce numéro.',
        unavailable: 'Annuaire indisponible. Réessayez plus tard ou saisissez vos informations.'
    };
    let request;
    input.addEventListener('input', () => {
        request?.abort();
        output.replaceChildren();
        button.disabled = false;
    });
    input.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); button.click(); }
    });
    button.addEventListener('click', async () => {
        const id = digits();
        if (!/^\d{9}(\d{5})?$/.test(id)) {
            output.textContent = 'Saisissez les 9 chiffres du SIREN ou les 14 chiffres du SIRET.';
            return;
        }
        request?.abort();
        const current = request = new AbortController();
        output.textContent = 'Recherche en cours…';
        button.disabled = true;
        try {
            const response = await fetch(card.dataset.register + '/' + id + '?details=1', {
                signal: current.signal, headers: {Accept:'application/json'}, cache:'no-store'
            });
            if (!response.ok) throw new Error();
            const {company, status} = await response.json();
            if (current.signal.aborted || digits() !== id) return;
            if (!company) {
                output.textContent = messages[status] || messages.unknown;
                return;
            }
            const result = document.createElement('div');
            result.className = 'alert alert-light border';
            const name = document.createElement('strong');
            name.textContent = company.name + ' · En activité';
            const details = document.createElement('p');
            details.textContent = [company.legal, 'SIRET ' + company.siret, company.address].filter(Boolean).join(' · ');
            result.append(name, details);
            if (company.category === 'ei') {
                const note = document.createElement('p');
                note.textContent = 'Le registre indique une entreprise individuelle. Si vous exercez en micro-entreprise, choisissez « Auto-entrepreneur ».';
                result.append(note);
            }
            const use = document.createElement('button');
            use.type = 'button';
            use.className = 'btn btn-pro-primary';
            use.textContent = 'Préremplir mon statut';
            use.addEventListener('click', () => {
                if (digits() !== id || current.signal.aborted) return;
                const category = field('pro_status');
                if (company.category && !(company.category === 'ei' && category.value === 'auto-entrepreneur')) {
                    category.value = company.category;
                }
                field('siret').value = company.siret;
                field('company_name').value = company.name.slice(0,255);
                use.replaceWith('Vérifiez votre statut et votre nom avant d’enregistrer. L’adresse de votre profil est inchangée.');
                form.querySelector('input.status-radio:checked')?.focus();
            });
            result.append(use);
            output.replaceChildren(result);
        } catch {
            if (!current.signal.aborted) output.textContent = messages.unavailable;
        } finally {
            if (request === current) button.disabled = false;
        }
    });
})();
