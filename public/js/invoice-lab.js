// Public sessions stay local. Only the authenticated trial has a same-origin checkpoint endpoint.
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
        if (action === 'edit' && ['draft','packed','missing','routed','rejected'].includes(stage)) return { ...state, stage: 'editing' };
        if (action === 'pack' && stage === 'draft') return record('packed', 'Factur-X simulé · PDF et données intégrées');
        if (action === 'missing' && stage === 'packed') return record('missing', 'Aucune adresse active · envoi bloqué');
        if (action === 'route' && ['packed', 'missing'].includes(stage)) return record('routed', 'Adresse de Studio Horizon confirmée dans l’annuaire fictif');
        if (action === 'reject' && stage === 'routed') return record('rejected', 'Rejet technique simulé · donnée manquante');
        if (action === 'timeout' && stage === 'routed') return record('uncertain', 'Interruption après dépôt · résultat inconnu');
        if (action === 'reconcile' && stage === 'uncertain') return record('sent', 'Dépôt retrouvé avec la même référence · aucun renvoi');
        if (action === 'report' && stage === 'paid') return record('reported', 'Accusé fictif de transmission des données d’encaissement');
        if (action === 'send' && stage === 'routed') return record('sent', 'SUPER PDP → plateforme du client · transmission simulée');
        if (action === 'confirm' && stage === 'transferred') return record('paid', 'Encaissement vérifié sur le relevé fictif', {paid: bill.total});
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
            return record(amount + paid === bill.total ? 'transferred' : 'partial', 'Virement simulé de ' + euros(amount),
                { paid: paid + amount });
        }
    }
    return state;
}

const stages = {
    new: [0, 'Aperçu', 'Que facturez-vous ?', 'Atelier Indigo a travaillé pour Studio Horizon. Choisissez la prestation, la quantité et le prix. Le total se met à jour sous vos yeux.', 'Dans une vraie facture, renseignez aussi les identités, les dates et les conditions de paiement.'],
    editing: [0, 'Brouillon', 'Modifiez le brouillon', 'Vérifiez votre prix et la quantité avant de préparer le fichier.', 'Recommencez les contrôles si le brouillon change.'],
    correcting: [0, 'Correction', 'Corrigez la facture refusée', 'Reprenez les éléments contestés. La nouvelle version aura une référence distincte.', 'La facture initiale reste dans l’historique de l’exercice.'],
    draft: [1, 'Brouillon', 'Un fichier, deux lectures', 'Le client lit la facture en PDF. Son logiciel peut récupérer les montants dans le fichier XML intégré, sans les ressaisir.', 'Ici, vous simulez la préparation d’un Factur-X. Aucun fichier comptable n’est créé.'],
    packed: [2, 'Factur-X prêt', 'Où livrer la facture ?', 'La plateforme consulte l’annuaire à partir du SIREN du client. Elle retrouve son adresse de facturation et sa plateforme de réception.', 'Cette adresse électronique est distincte de son e-mail. Vous pouvez aussi essayer le cas d’une adresse manquante.'],
    missing: [2, 'Envoi bloqué', 'Adresse introuvable', 'Demandez au client de vérifier son adresse auprès de sa plateforme. La facture reste chez le fournisseur.', 'Pour continuer, imaginez que le client vient de faire activer son adresse.'],
    routed: [3, 'Prête à envoyer', 'Confirmez le destinataire', 'Studio Horizon a une adresse active. Dans cet exemple, SUPER PDP contrôle le fichier puis le transmet à la plateforme choisie par le client.', 'Les données requises sont également transmises à l’administration. Le dépôt seul ne prouve pas la réception.'],
    rejected: [3, 'Rejet technique', 'Une donnée manque au fichier', 'La plateforme fictive a rejeté le fichier avant livraison. Revenez au brouillon et refaites les contrôles.', 'Le destinataire n’a encore rien reçu.'],
    uncertain: [3, 'À vérifier', 'La connexion a été interrompue', 'Cherchez la référence du dépôt dans le journal de la plateforme avant toute nouvelle tentative.', 'Un nouvel envoi pourrait créer un doublon.'],
    reported: [7, 'Accusé fictif', 'Données d’encaissement reçues', 'L’exercice est terminé. Aucune information n’a été transmise à l’administration.', 'Il s’agit uniquement d’une simulation de suivi de paiement.'],
    sent: [4, 'Transmise', 'Ouvrez la boîte du client', 'La livraison est en cours. Passez chez Studio Horizon pour voir la facture arriver dans ses achats.', 'Le client peut utiliser une autre plateforme et recevoir la facture sans compte Prokejem.'],
    received: [5, 'Reçue', 'La prestation est-elle conforme ?', 'Studio Horizon retrouve l’original dans ses factures fournisseurs. Comparez les quantités et le prix avec la commande.', 'Simulez une approbation ou un refus motivé. Recevoir une facture ne veut pas dire qu’elle est payée.'],
    refused: [5, 'Refusée', 'Expliquez le refus au fournisseur', 'Le motif remonte au fournisseur. Passez de son côté pour corriger la facture.', 'Le refus du client est une décision commerciale. Un rejet technique concerne le fichier ou son traitement.'],
    accepted: [6, 'Approuvée', 'Simulez le virement', 'Le client règle la facture par sa banque. Testez un paiement complet ou un premier versement.', 'L’approbation ne déclenche aucun prélèvement. Le fournisseur peut aussi simuler un avoir total avant le premier versement.'],
    partial: [6, 'Paiement partiel', 'Réglez le solde', 'Le premier versement est déduit du total. Le reste à payer est affiché sur la facture.', 'Le montant déjà versé ne sera pas demandé deux fois.'],
    transferred: [7, 'Virement simulé', 'Confirmez l’encaissement', 'Revenez chez Atelier Indigo. Comparez la référence et la somme reçue sur le relevé fictif avec la facture.', 'Dans la réalité, vérifiez les fonds sur votre compte bancaire avant de déclarer un encaissement.'],
    paid: [7, 'Payée', 'Encaissement confirmé', 'Le fournisseur a retrouvé le règlement. Les deux entreprises conservent leur original et le suivi de la facture.', 'Parcours terminé. Recommencez pour essayer un refus, un paiement partiel ou un avoir.'],
    credited: [7, 'Avoir total', 'Facture compensée par un avoir', 'Le montant de l’avoir annule le solde de la facture. Aucun virement n’a eu lieu.', 'La facture initiale et l’avoir restent deux documents distincts.']
};

export function position(stage) {
    const index = stages[stage][0];
    const complete = ['paid','credited','reported'].includes(stage);
    return { index, complete, expected: index < 4 || stage === 'refused' || index === 7 ? 'seller' : 'buyer' };
}

export function restore(history) {
    return history.reduce((state, [action, input]) => step(state, action, input), start());
}

function mount(root) {
    const find = key => root.querySelector('[data-' + key + ']');
    const write = (key, text) => { find(key).textContent = text; };
    const form = find('edit');
    const data = () => Object.fromEntries(new FormData(form));
    services.forEach(name => form.elements.service.add(new Option(name, name)));
    const endpoint = root.dataset.play;
    let state = endpoint ? restore(JSON.parse(root.dataset.history)) : start();
    let sequence = Number(root.dataset.sequence);
    let busy = false;

    function fillDraft() {
        if (!state.bill) return;
        form.elements.service.value = state.bill.service;
        form.elements.quantity.value = state.bill.quantity;
        form.elements.price.value = (state.bill.unit / 100).toFixed(2).replace('.', ',');
    }

    async function checkpoint(action, input) {
        const payload = { action, sequence, revision: root.dataset.revision };
        if (action === 'switch') payload.role = input;
        if (action === 'refuse') payload.reason = input;
        if (action === 'save') Object.assign(payload, { service: input.service, price: input.price.trim(), quantity: input.quantity });
        const status = find('sync');
        status.setAttribute('role', 'status');
        status.textContent = 'Enregistrement…';
        busy = true;
        root.setAttribute('aria-busy', 'true');
        const controls = [...root.querySelectorAll('button,input,select')].filter(el => !el.disabled);
        controls.forEach(el => { el.disabled = true; });
        try {
            const response = await fetch(endpoint, { method: 'POST', mode: 'same-origin', redirect: 'error',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf },
                body: JSON.stringify(payload), signal: AbortSignal.timeout(15000) });
            if (response.status === 413) throw new Error('limit');
            if (response.status === 409) throw new Error('stale');
            if (!response.ok || (await response.json()).sequence !== sequence + 1) throw new Error();
            sequence++;
            status.textContent = 'Progression enregistrée';
            if (['credit','confirm'].includes(action)) {
                const count = document.querySelector('[data-count]');
                if (count) count.textContent = String(Number(count.textContent) + 1);
            }
            return true;
        } catch (error) {
            status.setAttribute('role', 'alert');
            status.textContent = error.message === 'stale' ? 'Progression modifiée ailleurs. Rechargez la page pour la retrouver.'
                : error.message === 'limit' ? 'Historique complet. Cliquez sur Recommencer pour un nouvel exercice.'
                : 'Sauvegarde non confirmée. Rechargez la page pour vérifier votre dernière étape.';
            return false;
        } finally {
            busy = false;
            controls.forEach(el => { el.disabled = false; });
            root.removeAttribute('aria-busy');
        }
    }

    fillDraft();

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

    async function dispatch(action, input) {
        if (busy) return;
        const next = step(state, action, input);
        if (next === state) {
            write('feedback', 'Indiquez une quantité de 1 à 99 et un prix de 0,01 à 99 999,99 € avec deux décimales au maximum.');
            return;
        }
        if (endpoint && !await checkpoint(action, input)) return;
        state = next;
        if (action === 'reset') form.reset();
        if (action === 'edit' || action === 'correct') fillDraft();
        render();
        find('title').focus({ preventScroll: true });
        const route = root.querySelector('.il-route');
        const top = route.getBoundingClientRect().top;
        if (top < 76 || top > window.innerHeight / 3) {
            route.scrollIntoView({ block: 'start', behavior: 'instant' });
        }
    }

    function render() {
        const { role, stage, log, bill, paid } = state;
        const seller = role === 'seller';
        const [, label, title, guide, tip] = stages[stage];
        const {index, expected, complete} = position(stage);
        const names = [...root.querySelectorAll('.il-track b')].map(el => el.textContent);
        write('position', complete ? 'Parcours terminé · ' + label : 'Étape ' + (index + 1) + ' sur 8 · ' + names[index]);
        write('next-step', complete ? 'Simulation terminée' : 'À suivre · ' + (names[index+1] && stage !== 'refused' && stage !== 'missing' ? names[index+1] : stage === 'refused' ? 'Correction' : stage === 'missing' ? 'Nouvelle vérification' : 'Confirmation'));
        root.querySelectorAll('[data-art]').forEach(el => el.style.display = Number(el.dataset.art) === index ? '' : 'none');
        write('tip', tip);
        root.querySelectorAll('[data-role]').forEach(button => button.setAttribute('aria-pressed', button.dataset.role === role));
        root.querySelectorAll('.il-track li').forEach((li, i) => {
            li.classList.toggle('done', complete ? stage !== 'credited' || i < 6 : i < index);
            li.querySelector('span').textContent = li.classList.contains('done') ? '✓' : String(i+1);
            if (!complete && i === index) li.setAttribute('aria-current', 'step');
            else li.removeAttribute('aria-current');
        });
        write('perspective', seller ? 'Atelier Indigo · Fournisseur' : 'Studio Horizon · Client');
        write('state', label);
        write('title', title);
        write('guide', guide + (state.reason ? ' Motif retenu · ' + state.reason + '.' : ''));
        write('feedback', '');
        const editor = index === 0;
        find('structured').hidden = !['packed','missing','routed'].includes(stage);
        write('fields', bill ? 'Quantité  ' + bill.quantity + '\nTVA        ' + euros(bill.vat) + '\nTotal TTC  ' + euros(bill.total) : '');
        write('receipt', stage === 'transferred' && seller ? 'Relevé fictif · Virement reçu de Studio Horizon · ' + number(state.serial) + ' · +' + euros(bill.total) : '');
        if (stage === 'accepted' && seller) {
            write('title', 'Une erreur après approbation ?');
            write('guide', 'Testez un avoir qui annule la totalité de cette facture ou revenez côté client pour simuler un paiement.');
        }
        form.hidden = !seller || !editor;
        root.querySelector('.il-sheet').hidden = !seller && index < 4;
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
        if (!complete && stage !== 'accepted' && role !== expected) {
            if (index < 4) {
                write('title', 'En attente de l’envoi');
                write('guide', 'Le fournisseur prépare la facture. Reprenez son rôle pour continuer.');
                write('tip', 'La boîte de réception du client est vide.');
            }
            switchTo(seller ? 'buyer' : 'seller');
        } else if (stage === 'draft') {
            button('Préparer le Factur-X fictif', 'pack');
            button('Modifier le brouillon', 'edit', null, true);
        } else if (stage === 'packed' || stage === 'missing') {
            button(stage === 'missing' ? 'Revérifier après activation fictive' : 'Vérifier l’adresse fictive', 'route');
            if (stage === 'packed') button('Tester une adresse manquante', 'missing', null, true);
        } else if (stage === 'routed') {
            button('Simuler l’envoi', 'send');
            button('Tester une coupure après le dépôt', 'timeout', null, true);
            button('Tester un rejet technique', 'reject', null, true);
            button('Modifier le brouillon', 'edit', null, true);
        } else if (stage === 'uncertain') {
            button('Retrouver le dépôt sans renvoyer', 'reconcile');
        } else if (stage === 'rejected') {
            button('Reprendre le brouillon', 'edit');
        } else if (stage === 'paid') {
            if (seller) button('Simuler la déclaration de l’encaissement', 'report');
            else switchTo('seller');
        } else if (stage === 'transferred') {
            button('Confirmer la réception de ' + euros(bill.total), 'confirm');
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
            button('Créer un avoir total fictif', 'credit');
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
        if (state.log.length && !window.confirm('Effacer cet exercice et son historique ?')) return;
        dispatch('reset');
    });
    root.querySelector('.il-work').hidden = false;
    render();
}

if (typeof document !== 'undefined') document.querySelectorAll('[data-lab]').forEach(mount);
