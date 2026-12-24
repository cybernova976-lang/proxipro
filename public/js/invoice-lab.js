// Deliberately local. No user fields, storage, server request or real invoice number.
const services = ['Création d’une affiche', 'Atelier de formation', 'Retouche de photos'];
const reasons = ['Quantité incorrecte', 'Prix à corriger', 'Prestation à préciser'];
const format = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
const euros = cents => format.format(cents / 100);
const number = n => 'TEST-' + String(n).padStart(3, '0');
const actors = { seller: 'Atelier Indigo', buyer: 'Studio Horizon' };

export const start = () => ({ role: 'seller', stage: 'new', serial: 0, paid: 0, log: [] });

export function totals({ service, quantity, price }) {
    const match = /^(\d{1,5})(?:[,.](\d{1,2}))?$/.exec(String(price).trim());
    if (!services.includes(service) || !/^[1-9]\d?$/.test(String(quantity)) || !match) return null;
    const unit = Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
    if (!unit) return null;
    const ht = unit * Number(quantity);
    const vat = Math.round(ht / 5);
    return { service, quantity: Number(quantity), unit, ht, vat, total: ht + vat };
}

// State changes validate both role and previous step, even for repeated clicks.
export function step(state, action, input) {
    const { role, stage, serial, bill, paid, log } = state;
    if (action === 'reset') return start();
    if (action === 'switch' && ['seller', 'buyer'].includes(input)) return { ...state, role: input };
    function record(next, message, changes = {}) {
        const ref = number(changes.serial ?? serial);
        return { ...state, ...changes, stage: next,
            log: [ref + ' · ' + actors[role] + ' · ' + message, ...log] };
    }
    if (role === 'seller') {
        if (action === 'save' && ['new', 'editing', 'correcting'].includes(stage)) {
            const item = totals(input ?? {});
            if (!item) return state;
            const next = stage === 'editing' ? serial : serial + 1;
            const label = stage === 'correcting' ? 'Correction de ' + number(serial)
                : stage === 'editing' ? 'Brouillon modifié' : 'Brouillon créé';
            return record('draft', label + ' · ' + item.service + ' · ' + item.quantity + ' × ' + euros(item.unit) +
                ' HT · ' + euros(item.total) + ' TTC', { serial: next, bill: item, reason: null });
        }
        if (action === 'edit' && stage === 'draft') return { ...state, stage: 'editing' };
        if (action === 'send' && stage === 'draft') return record('sent', 'Envoi simulé à Studio Horizon');
        if (action === 'correct' && stage === 'refused') return { ...state, stage: 'correcting' };
        if (action === 'credit' && stage === 'accepted' && !paid) {
            return record('credited', 'Avoir total AV-' + number(serial) + ' · ' + euros(-bill.total));
        }
    }
    if (role === 'buyer') {
        if (action === 'receive' && stage === 'sent') return record('received', 'Facture reçue');
        if (action === 'accept' && stage === 'received') return record('accepted', 'Facture acceptée');
        if (action === 'refuse' && stage === 'received' && reasons.includes(input)) {
            return record('refused', 'Refus · ' + input, { reason: input });
        }
        if (['pay', 'half'].includes(action) && ['accepted', 'partial'].includes(stage)) {
            if (action === 'half' && (paid || bill.total < 2)) return state;
            const amount = action === 'half' ? Math.floor(bill.total / 2) : bill.total - paid;
            return record(amount + paid === bill.total ? 'paid' : 'partial', 'Règlement simulé de ' + euros(amount),
                { paid: paid + amount });
        }
    }
    return state;
}

const stages = {
    new: [0, 'Aperçu', 'Préparez votre première facture', 'Choisissez une prestation et modifiez le prix pour observer les calculs.'],
    editing: [0, 'Brouillon', 'Modifiez le brouillon', 'Vous pouvez ajuster les montants avant l’envoi fictif.'],
    correcting: [0, 'Correction', 'Corrigez la facture refusée', 'Une nouvelle référence permettra de suivre la correction.'],
    draft: [1, 'Brouillon', 'Vérifiez les montants', 'La facture est prête pour un envoi fictif à Studio Horizon.'],
    sent: [2, 'Envoyée', 'Ouvrez la boîte du client', 'L’envoi est simulé. Accusez réception dans le rôle du client.'],
    received: [3, 'Reçue', 'Contrôlez la facture reçue', 'Vérifiez la prestation, la quantité et le tarif. Pour tester une correction, choisissez un motif de refus.'],
    refused: [3, 'Refusée', 'Retour au fournisseur', 'La facture refusée reste dans l’historique. Corrigez-la avant un nouvel envoi.'],
    accepted: [4, 'Acceptée', 'Choisissez la suite', 'Le client peut simuler un règlement. Le fournisseur peut créer un avoir total avant tout paiement.'],
    partial: [4, 'Règlement partiel', 'Réglez le solde', 'Le premier versement est déduit du total.'],
    paid: [5, 'Payée', 'Facture soldée', 'Le fournisseur a reçu le règlement fictif. Retrouvez toutes les étapes ci-dessous.'],
    credited: [5, 'Avoir total', 'Solde annulé par un avoir', 'Le montant négatif de l’avoir compense intégralement la facture initiale.']
};

function mount(root) {
    const find = key => root.querySelector('[data-' + key + ']');
    const write = (key, text) => { find(key).textContent = text; };
    const form = find('edit');
    const data = () => Object.fromEntries(new FormData(form));
    services.forEach(name => form.elements.service.add(new Option(name, name)));
    let state = start();

    function preview() {
        const editing = !form.hidden;
        const item = editing ? totals(data()) : state.bill;
        const credit = state.stage === 'credited';
        const ref = number(state.serial);
        write('number', credit ? 'AV-' + ref : !state.serial || state.stage === 'correcting' ? 'Nouvelle facture' : ref);
        write('item', item ? item.service + ' · ' + item.quantity + ' × ' + euros(item.unit) + ' HT' : 'Montants à préciser');
        for (const [field, key] of [['ht', 'ht'], ['vat', 'vat'], ['ttc', 'total']]) {
            write(field, item ? euros(credit ? -item[key] : item[key]) : '—');
        }
        write('balance-title', credit ? 'Solde après avoir' : 'Reste à payer');
        write('balance', !item || state.stage === 'refused' ? '—' : euros(credit ? 0 : item.total - state.paid));
        write('reference', credit ? 'Annule la facture ' + ref : state.reason ? 'Motif du refus de ' + ref + ' · ' + state.reason
            : state.serial > 1 ? 'Corrige ' + number(state.serial - 1) : '');
    }

    function dispatch(action, input) {
        const next = step(state, action, input);
        if (next === state) {
            write('feedback', 'Indiquez une quantité de 1 à 99 et un prix de 0,01 à 99 999,99 € avec deux décimales au maximum.');
            return;
        }
        state = next;
        render();
        find('title').focus({ preventScroll: true });
        const box = find('title').getBoundingClientRect();
        if (box.top < 80 || box.bottom > window.innerHeight - 120) find('title').scrollIntoView({ block: 'center' });
    }

    function render() {
        const { role, stage, log, bill, paid } = state;
        const seller = role === 'seller';
        const [index, label, title, guide] = stages[stage];
        root.querySelectorAll('[data-role]').forEach(button => button.setAttribute('aria-pressed', button.dataset.role === role));
        root.querySelectorAll('.il-track li').forEach((li, i) => {
            li.classList.toggle('done', i < index);
            if (i === index) li.setAttribute('aria-current', 'step');
            else li.removeAttribute('aria-current');
        });
        write('perspective', seller ? 'Atelier Indigo · Fournisseur' : 'Studio Horizon · Client');
        write('state', label);
        write('title', title);
        write('guide', guide + (state.reason ? ' Motif retenu · ' + state.reason + '.' : ''));
        write('feedback', '');
        const editor = index === 0;
        form.hidden = !seller || !editor;
        root.querySelector('.il-sheet').hidden = !seller && index < 2;
        write('save', stage === 'new' ? 'Créer la facture fictive' : stage === 'editing' ? 'Enregistrer le brouillon' : 'Créer la correction');
        const actions = find('actions');
        actions.replaceChildren();
        const button = (text, action, input, secondary = false) => {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'fx-btn' + (secondary ? ' alt' : '');
            el.textContent = text;
            el.addEventListener('click', () => dispatch(action, typeof input === 'function' ? input() : input));
            actions.append(el);
        };
        const switchTo = (target, secondary = false) => button(target === 'buyer' ? 'Passer côté client' : 'Passer côté fournisseur', 'switch', target, secondary);
        if (index < 5 && stage !== 'accepted' && seller !== (index < 2 || stage === 'refused')) {
            if (index < 2) {
                write('title', 'En attente de l’envoi');
                write('guide', 'Le fournisseur prépare la facture. Reprenez son rôle pour continuer.');
            }
            switchTo(seller ? 'buyer' : 'seller');
        } else if (stage === 'draft') {
            button('Simuler l’envoi', 'send');
            button('Modifier le brouillon', 'edit', null, true);
        } else if (stage === 'sent') {
            button('Recevoir la facture', 'receive');
        } else if (stage === 'received') {
            button('Accepter la facture', 'accept');
            const reason = document.createElement('label');
            reason.textContent = 'En cas de refus';
            const select = document.createElement('select');
            reasons.forEach(name => select.add(new Option(name, name)));
            reason.append(select);
            actions.append(reason);
            button('Refuser avec ce motif', 'refuse', () => select.value, true);
        } else if (stage === 'refused') {
            button('Corriger la facture', 'correct');
        } else if (stage === 'accepted' && seller) {
            button('Créer un avoir total', 'credit');
            switchTo('buyer', true);
        } else if (['accepted', 'partial'].includes(stage)) {
            button('Simuler le paiement de ' + euros(bill.total - paid), 'pay');
            if (!paid && bill.total > 1) button('Verser la moitié', 'half', null, true);
            if (!paid) switchTo('seller', true);
        }
        find('log').replaceChildren(...(log.length ? log : ['Votre première action apparaîtra ici.']).map(text => {
            const li = document.createElement('li');
            li.textContent = text;
            return li;
        }));
        find('log').scrollTop = 0;
        preview();
    }

    form.addEventListener('submit', event => { event.preventDefault(); dispatch('save', data()); });
    form.addEventListener('input', () => { write('feedback', ''); preview(); });
    root.querySelectorAll('[data-role]').forEach(el => el.addEventListener('click', () => dispatch('switch', el.dataset.role)));
    find('reset').addEventListener('click', () => {
        if (state.log.length && !window.confirm('Effacer cet exercice et son historique local ?')) return;
        form.reset();
        dispatch('reset');
    });
    root.querySelector('.il-work').hidden = false;
    render();
}

if (typeof document !== 'undefined') document.querySelectorAll('[data-lab]').forEach(mount);
