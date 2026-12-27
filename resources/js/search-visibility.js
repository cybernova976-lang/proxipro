import { unzipSync } from 'fflate';

const maxBytes = 4 * 1024 * 1024;
const groups = ['Marque', 'Métiers', 'Services', 'Outils', 'Autres'];
const normalize = text => text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/[^a-z0-9]+/g, ' ').trim();

export function readExport(bytes, totals = {}) {
    if (!bytes.length || bytes.length > maxBytes) throw new Error('Choisissez un export de 4 Mo maximum.');
    if (bytes[0] !== 80 || bytes[1] !== 75) return new TextDecoder().decode(bytes);
    let queries, chart, expanded = 0;
    const entries = unzipSync(bytes, {
        filter(entry) {
            const name = normalize(entry.name.split('/').pop());
            if (!queries && /^(?:requetes|queries) csv$/.test(name)) queries = entry.name;
            else if (!chart && /^(?:graphique|chart) csv$/.test(name)) chart = entry.name;
            else return false;
            expanded += entry.originalSize;
            if (entry.originalSize <= 0 || expanded > maxBytes) throw new Error('Fichier trop volumineux.');
            return true;
        },
    });
    if (!queries) throw new Error('Le ZIP doit contenir Requêtes.csv ou Queries.csv.');
    if (chart) {
        const [header, ...days] = parseCsv(new TextDecoder().decode(entries[chart]));
        if (/^date,(clics|clicks),impressions,/.test(header.join(',').toLowerCase())
            && days.every(([date, c, n]) => /^\d{4}-\d\d-\d\d$/.test(date) && /^\d+$/.test(c) && /^\d+$/.test(n))) {
            days.sort(([a], [b]) => a.localeCompare(b));
            const date = row => row[0].split('-').reverse().join('/');
            totals.start = date(days[0]);
            totals.end = date(days.at(-1));
            totals.clicks = days.reduce((sum, row) => sum + Number(row[1]), 0);
            totals.impressions = days.reduce((sum, row) => sum + Number(row[2]), 0);
        }
    }
    return new TextDecoder().decode(entries[queries]);
}

// Google exports quoted fields, decimal commas and UTF-8 headers in the site's language.
function parseCsv(input) {
    const text = input.replace(/^\uFEFF/, '').trim();
    const header = text.split(/\r?\n/, 1)[0];
    const separator = header.includes('\t') ? '\t' : header.includes(';') ? ';' : ',';
    const rows = [];
    let row = [], field = '', quoted = false;
    for (let i = 0; i <= text.length; i++) {
        const c = text[i] ?? '\n';
        if (c === '"') {
            if (quoted && text[i + 1] === '"') { field += '"'; i++; }
            else quoted = !quoted;
        } else if (!quoted && (c === separator || c === '\n')) {
            row.push(field.trim());
            field = '';
            if (c === '\n') {
                if (row.some(Boolean)) rows.push(row);
                row = [];
                if (rows.length > 10001) throw new Error('Limitez l’export à 10 000 recherches.');
            }
        } else field += c;
    }
    if (quoted || rows.length < 2) throw new Error('Aucune recherche lisible dans cet export.');
    return rows;
}

function category(query, trades) {
    const words = normalize(query);
    if (/\bpro\s*ke\s*je[mn]\b/.test(words)) return 'Marque';
    if (/\b(pdf|devis|factures?|facturation|ocr|formulaires?|word|jpeg|jpg|png|convertir|convertisseur|compresser|compresseur|retouche|tva|t v a|ttc|outils?|taille fichier)\b/.test(words)) return 'Outils';
    if (/\b(plombiers?|electricienn?e?s?|jardiniers?|macons?|peintres?|serruriers?|coiffeurs?|menuisiers?|artisans?|informaticienn?e?s?|installateurs?|techniciens?|expert informatique)\b/.test(words)
        || trades.some(trade => (' ' + words + ' ').includes(' ' + trade + ' '))) return 'Métiers';
    if (/\b(services?|prestataires?|depannage|menage|garde|cours|travaux|bricolage|nettoyage|jardinage|demenagement|plomberie|electricite|reparation|annonces?|aide a domicile|livraison|informatique|fibre optique)\b/.test(words)) return 'Services';
    return 'Autres';
}

export function analyse(text, names = []) {
    const rows = parseCsv(text);
    const columns = rows.shift().map(normalize);
    const query = columns.findIndex(x => /\b(requetes?|queries|query)\b/.test(x));
    const clicks = columns.findIndex(x => /^(clics|clicks)$/.test(x));
    const impressions = columns.indexOf('impressions');
    const position = columns.findIndex(x => ['position', 'position moyenne', 'average position'].includes(x));
    if ([query, clicks, impressions].includes(-1) || columns.filter(x => x.includes('clic')).length > 1)
        throw new Error('Sélectionnez le fichier des requêtes sur une seule période, en français ou en anglais.');
    const trades = names.map(normalize).filter(Boolean);
    const summary = groups.map(name => ({ name, clicks: 0, impressions: 0, weighted: 0, weight: 0 }));
    const queries = [];
    for (const row of rows) {
        const count = index => /^\d+$/.test(row[index]?.replace(/\s/g, '')) ? Number(row[index].replace(/\s/g, '')) : NaN;
        const c = count(clicks), n = count(impressions);
        if (!row[query] || row.length !== columns.length || !Number.isSafeInteger(c) || !Number.isSafeInteger(n))
            throw new Error('Export incomplet ou colonnes incorrectes. Sélectionnez le fichier de requêtes d’origine.');
        const categoryName = category(row[query], trades);
        const group = summary.find(item => item.name === categoryName);
        group.clicks += c;
        group.impressions += n;
        const p = Number(row[position]?.replace(',', '.'));
        if (Number.isFinite(p) && p > 0) { group.weighted += p * n; group.weight += n; }
        queries.push({ name: row[query], category: group.name, clicks: c, impressions: n });
    }
    for (const g of summary) {
        g.position = g.weight ? g.weighted / g.weight : null;
        g.ctr = g.impressions ? 100 * g.clicks / g.impressions : null;
    }
    return { summary, queries };
}

const container = typeof document === 'undefined' ? null : document.getElementById('google-search');
if (container) {
    const file = container.querySelector('input');
    const output = container.querySelector('#pv-analysis');
    const status = container.querySelector('#pv-result');
    const body = output.querySelector('tbody'), list = output.querySelector('ul');
    const fmt = n => n.toLocaleString('fr-FR', { maximumFractionDigits: 2 });
    file.addEventListener('change', async () => {
        output.hidden = true;
        status.textContent = '';
        body.replaceChildren();
        list.replaceChildren();
        const selected = file.files[0];
        if (!selected) return;
        file.disabled = true;
        try {
            if (selected.size > maxBytes) throw new Error('Choisissez un export de 4 Mo maximum.');
            const totals = {};
            const text = readExport(new Uint8Array(await selected.arrayBuffer()), totals);
            const { summary, queries } = analyse(text, JSON.parse(container.dataset.trades));
            for (const group of summary) {
                const tr = body.insertRow();
                const values = [group.name, fmt(group.clicks), fmt(group.impressions), group.ctr == null ? '—' : fmt(group.ctr) + ' %', group.position == null ? '—' : fmt(group.position)];
                for (const value of values) tr.insertCell().textContent = value;
            }
            for (const row of queries) {
                const li = document.createElement('li');
                li.textContent = row.category + ' · ' + row.name + ' · ' + fmt(row.clicks) + ' clic(s) sur ' + fmt(row.impressions) + ' impression(s)';
                list.append(li);
            }
            const prefix = totals.start ? 'Du ' + totals.start + ' au ' + totals.end + ', Google indique '
                + fmt(totals.clicks) + ' clics et ' + fmt(totals.impressions) + ' impressions au total. ' : '';
            status.textContent = prefix + fmt(queries.length) + ' requêtes détaillées, soit '
                + fmt(summary.reduce((s, g) => s + g.clicks, 0)) + ' clics et '
                + fmt(summary.reduce((s, g) => s + g.impressions, 0)) + ' impressions attribuables.';
            output.hidden = false;
        } catch (e) {
            status.textContent = e instanceof Error && !e.code ? e.message : 'Archive illisible. Essayez le fichier Requêtes.csv.';
        } finally {
            file.disabled = false;
            file.value = '';
        }
    });
}
