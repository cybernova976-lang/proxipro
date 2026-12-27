import test from 'node:test';
import assert from 'node:assert/strict';
import { strToU8, zipSync } from 'fflate';
import { analyse, readExport } from '../../resources/js/search-visibility.js';

test('Google France, dénomination, outils et professions, calcul pondéré', () => {
    const text = '\uFEFFRequêtes les plus fréquentes,Clics,Impressions,CTR,Position\r\n'
        + 'pro kejem outils,2,10,20%,1\r\n"PDF, formulaire",4,10,40%,"2,5"\r\n'
        + 'convertir pdf,1,30,3%,10\r\nélectricien marseille,1,2,50%,1\r\n'
        + 'tapissier lyon,1,3,33%,7\r\naide à domicile,0,9,0%,10\r\n"inconnu ""ici""",1,5,20%,3';
    const zip = zipSync({ 'Pages.csv': strToU8('pages'), 'dossier/Requêtes.csv': strToU8(text) });
    const data = analyse(readExport(zip), ['Tapissier']);
    assert.deepEqual(data.summary.map(g => g.clicks), [2,2,0,5,1]);
    assert.equal(data.summary[2].impressions, 9);
    assert.equal(data.summary[3].position, 8.125);
    assert.equal(data.summary[3].ctr, 12.5);
    assert.equal(data.queries.at(-1).name, 'inconnu "ici"');
});
test('Google English and missing position', () => {
    const text = 'Top queries;Clicks;Impressions;CTR\nprokejem;2;3;66.67%';
    const data = analyse(readExport(zipSync({'Queries.csv':strToU8(text)})));
    assert.equal(data.summary[0].clicks, 2);
    assert.equal(data.summary[0].position, null);
    assert.equal(data.summary[1].ctr, null);
});
test('Google totals include anonymised searches and remain separate from query rows', () => {
    const bytes = zipSync({
        'Graphique.csv': strToU8('Date,Clics,Impressions,CTR,Position\n2026-03-02,4,50,8%,9\n2026-03-01,3,10,30%,2'),
        'Requêtes.csv': strToU8('Requêtes les plus fréquentes,Clics,Impressions,CTR,Position\ninstallateur réseau,0,8,0%,10'),
    });
    const totals = {};
    const result = analyse(readExport(bytes, totals));
    assert.deepEqual(totals, { start:'01/03/2026', end:'02/03/2026', clicks:7, impressions:60 });
    assert.equal(result.summary[1].impressions, 8);
    assert.equal(result.summary[1].clicks, 0);
});
test('rejects invalid archives, comparison exports, wrong tabs and broken data', () => {
    assert.throws(() => readExport(zipSync({ 'Pages.csv': strToU8('unrelated') })));
    assert.throws(() => readExport(zipSync({ 'Queries.csv': new Uint8Array(5*1024*1024) })));
    for (const data of ['Pages,Clicks,Impressions\np,2,3','Queries,Clicks,Impressions,Clicks\nx,1,4,0',
        'Queries,Clicks,Impressions\n"a,1,3','Queries,Clicks,Impressions\nx,-1,50']) {
        assert.throws(() => analyse(data));
    }
});
