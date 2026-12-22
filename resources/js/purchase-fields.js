// Suggestions only. Never infer the gross total from a balance after deposits.
const fold = s => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const months = 'janvier fevrier mars avril mai juin juillet aout septembre octobre novembre decembre'.split(' ');
function readDate(str) {
    const m = str.match(/\b(\d{4}|\d{1,2})[-/. ](\d{1,2}|[a-z]+)[-/. ](\d{4}|\d{1,2})\b/);
    if (!m) return;
    const [day,year] = m[1].length === 4 ? [m[3],m[1]] : [m[1],m[3]];
    const month = Number(m[2]) || months.indexOf(m[2])+1;
    const result = [year.length===2?'20'+year:year, String(month).padStart(2,'0'), day.padStart(2,'0')].join('-');
    const date = new Date(result+'T00:00:00Z');
    if (Number.isFinite(+date) && date.toISOString().startsWith(result+'T')) return result;
}

function amount(str) {
    const clean = str.replace(/\b\d+(?:[.,]\d+)?\s*%/g, ' ').replace(/\beur(?:os?)?\b|€/g, ' ').trim();
    if (!/^[\s:=|+\-]*(?:\d{1,3}(?:[ .]\d{3})+|\d{1,10})(?:[,.]\d{1,2})?[\s|]*$/.test(clean)) return;
    const value = clean.replace(/[^\d,.]/g,'').replace(/\.(?=\d{3}\b)/g,'').replace(',', '.');
    if (/^\d{1,10}(?:\.\d{1,2})?$/.test(value)) return Math.round(Number(value)*100);
}
export function purchaseFields(input) {
    const lines = input.slice(0,100000).replace(/[\u00a0\u202f]/g,' ').split(/\r?\n/).map(x=>x.trim().slice(0,600)).filter(Boolean);
    const out = {}, sums = {net:new Set(), total:new Set(), vat:new Set(), balance:new Set()};
    const notices = [];
    const foreign = /[$£]|\b(?:USD|CAD|CHF|GBP|JPY|XOF|MAD|AUD|CNY|XPF)\b/i.test(input);
    let brand;
    for (const [i,line] of lines.entries()) {
        const s = fold(line);
        const seller = line.match(/^(?:fournisseur|vendeur|[eé]metteur|supplier|raison sociale)\s*[:\-]?\s+([^|\t]+)/iu);
        if (seller) out.supplier ??= seller[1].trim().slice(0,160);
        const first = line.split(/\t/)[0].trim();
        if (i<4 && !brand && /^[\p{L}][\p{L}\d &'.’()-]{2,76}$/u.test(first)
            && !/(facture|date|client|avoir|page |siret|adresse|devis|invoice|numero|echeance|tva|^total|bon de |^telephone|^rue |^livraison)/.test(fold(first))) brand=first;
        if (/^(?:facture d['’]avoir|avoir\b|credit note)/.test(s)) out.kind='381';
        const ref = line.match(/(?:^|\s)(?:(?:facture(?: d['’]avoir)?|avoir|invoice|credit note)\s*(?:n[o°º.]?\.?|num[eé]ro|number|#|ref\.?)?|(?:n[o°º.]?\.?|num[eé]ro|r[eé]f\.?)\s*(?:de (?:la )?)?(?:facture|pi[eè]ce))\s*[:#-]?\s*([a-z0-9][a-z0-9_./-]{1,79})\b/iu);
        if (ref && /\d/.test(ref[1]) && !readDate(ref[1])) out.number ??= ref[1];
        const due = s.search(/echeance|a regler (?:le|avant)|date limite|due date|payable le/);
        if (due>=0) out.due ??= readDate(s.slice(due));
        const start = due<0 ? s : s.slice(0,due);
        if (/^(?:le |date\b|emis|emission|facture|invoice)|date (?:de |d')?(?:factur|emission)/.test(start)
            && !/livraison|prestation|commande|paiement|reglement/.test(start)) out.issued ??= readDate(start);
        const label = s.match(/^(?:montant |prix )?(?:total\s*)?(h\.?\s*t\.?|hors taxes?|t\.?\s*t\.?\s*c\.?|toutes taxes comprises|tva|taxes?|grand total|total incl\.? vat|total excl\.? vat|net a payer|reste a payer|solde du|amount due)(?=\s|[:=€]|\d|$)/);
        if (!label || foreign) continue;
        const key = /^(h|total excl)/.test(label[1]) ? 'net' : /^(tva|tax)/.test(label[1]) ? 'vat'
            : /^(net |reste |solde |amount )/.test(label[1]) ? 'balance' : 'total';
        const tail = s.slice(label[0].length).trim();
        const value = amount(!tail || tail===':' ? fold(lines[i+1]||'') : tail);
        if (value !== undefined) sums[key].add(value);
    }
    out.supplier ??= brand;
    if (out.due && out.issued && out.due<out.issued) delete out.due;
    if (foreign) notices.push('Devise étrangère possible. Seuls les achats en euros sont acceptés.');
    const {net,total,vat,balance}=Object.fromEntries(Object.entries(sums).map(([k,v])=>[k,v.size===1?[...v][0]:undefined]));
    if (sums.net.size>1 || sums.total.size>1 || (net!=null && total!=null && (total<net || (vat!=null && net+vat!==total)))) {
        notices.push('Totaux ambigus. Recopiez les montants depuis l’original.');
    } else {
        const format = cents=>(cents/100).toFixed(2).replace('.',',');
        if (total!=null) out.total=format(total);
        if (out.kind!=='381' && sums.balance.size) {
            if (balance!=null && balance<=total) out.balance=format(balance);
            else notices.push('Vérifiez le net à payer sur l’original.');
        }
        if (net!=null) out.net=format(net);
        else if (vat!=null && total>=vat) out.net=format(total-vat);
    }
    return {out,notices};
}
