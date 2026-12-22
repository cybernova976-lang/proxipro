import test from 'node:test';
import assert from 'node:assert/strict';
import {purchaseFields} from '../../resources/js/purchase-fields.js';

test('facture française avec acompte et totaux de fin de document',()=>{
    const r=purchaseFields("Atelier du Lac\nFacture n° FC-2611\nDate d’émission : 3 décembre 2026\nÉchéance 2027-01-03\nTotal HT\t1 000,50 €\nTVA 20 % 200,10\nTotal TTC : 1 200,60 €\nNet à payer 900 €");
    assert.deepEqual(r.out,{supplier:'Atelier du Lac',number:'FC-2611',issued:'2026-12-03',due:'2027-01-03',net:'1000,50',total:'1200,60',balance:'900,00'});
});
test('solde nul, supérieur au TTC ou contradictoire',()=>{
    assert.equal(purchaseFields('Total TTC 120\nNet à payer 0,00').out.balance,'0,00');
    assert.equal(purchaseFields('Total TTC 120\nNet à payer 130,00').out.balance,undefined);
    assert.equal(purchaseFields('Total TTC 120\nNet à payer 100\nSolde dû 75').out.balance,undefined);
});
test('avoir et date invalide',()=>{
    const r=purchaseFields('Avoir N° AV-97\nFournisseur : Le Cerisier\nDate : 31/02/2026\nTVA : 10.00\nMontant TTC -60.00 €');
    assert.equal(r.out.net,'50,00');assert.equal(r.out.supplier,'Le Cerisier');
    assert.equal(r.out.kind,'381');assert.equal(r.out.issued,undefined);
});
test('aucune proposition de montant incertain ou non converti',()=>{
    for (const str of ['TTC 33 $\nTotal HT 30','TTC 45\nTTC 55','Total HT 23\nTTC 2','HT 2\nTVA 3\nTTC 6','Solde dû 88']) assert.equal(purchaseFields(str).out.total,undefined);
});
