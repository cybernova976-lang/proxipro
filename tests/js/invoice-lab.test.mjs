import test from 'node:test';
import assert from 'node:assert/strict';
import { start, step, totals, position, restore } from '../../public/js/invoice-lab.js';

const item = { service: 'Retouche de photos', quantity: '3', price: '1,13' };
const draft = step(start(), 'save', item);
const route = state => step(step(state, 'pack'), 'route');
const send = state => step(route(state), 'send');
const settle = state => step(step(state, 'switch', 'seller'), 'confirm');
const sent = send(draft);
const received = step(step(sent, 'switch', 'buyer'), 'receive');
const accepted = step(received, 'accept');

test('strict cent amounts with VAT rounded on the whole line', () => {
    assert.deepEqual(totals(item), { service: item.service, quantity: 3, unit: 113, ht: 339, vat: 68, total: 407 });
    for (const price of ['1,111', 'Infinity', '-1', '0', '1e3', '100000', '']) {
        assert.equal(totals({ ...item, price }), null);
    }
    for (const quantity of [-1, 0, '1.2', 100]) assert.equal(totals({ ...item, quantity }), null);
    assert.equal(totals({ ...item, service: 'Client privé' }), null);
});

test('each actor can only perform its own next step', () => {
    assert.equal(step(start(), 'send').stage, 'new');
    assert.equal(step(step(start(), 'switch', 'buyer'), 'save', item).stage, 'new');
    assert.equal(step(draft, 'accept'), draft);
    assert.equal(step(sent, 'receive'), sent);
    assert.equal(step(sent, 'send'), sent);
    assert.equal(step(received, 'pay'), received);
    assert.equal(step(accepted, 'credit'), accepted);
    assert.equal(step(received, 'refuse', 'arbitrary text'), received);
    assert.equal(step(step(draft, 'edit'), 'save', item).serial, 1);
});

test('correct a refusal with a separate reference and history, then pay', () => {
    const refused = step(received, 'refuse', 'Quantité incorrecte');
    assert.equal(step(refused, 'accept'), refused);
    const fix = step(step(refused, 'switch', 'seller'), 'correct');
    const changed = step(fix, 'save', { ...item, quantity: 2 });
    assert.equal(changed.serial, 2);
    assert.equal(changed.bill.total, 271);
    assert.equal(refused.bill.total, 407);
    assert.match(changed.log[0], /TEST-002.*TEST-001/);
    assert.match(changed.log[1], /Quantité incorrecte/);
    const client = step(send(changed), 'switch', 'buyer');
    const paid = settle(step(step(step(client, 'receive'), 'accept'), 'pay'));
    assert.equal(paid.paid, 271);
    assert.equal(step(paid, 'pay'), paid);
    assert.deepEqual(step(paid, 'reset'), start());
});

test('partial payment never overpays, even for an odd number of cents', () => {
    const half = step(accepted, 'half');
    assert.equal(half.paid, 203);
    assert.equal(step(half, 'half'), half);
    assert.equal(step(step(half, 'switch', 'seller'), 'credit').stage, 'partial');
    const transferred = step(half, 'pay');
    assert.equal(transferred.stage, 'transferred');
    assert.equal(step(transferred, 'confirm'), transferred);
    assert.equal(step(transferred, 'pay'), transferred);
    const done = settle(transferred);
    assert.equal(done.stage, 'paid');
    assert.equal(done.paid, done.bill.total);
});

test('illustrated steps require a file, an address, a delivery and a bank confirmation', () => {
    const packed = step(draft, 'pack');
    const missing = step(packed, 'missing');
    for (const blocked of [draft, packed, missing]) assert.equal(step(blocked, 'send'), blocked);
    assert.equal(step(step(missing, 'route'), 'send').stage, 'sent');
    const transfer = step(accepted, 'pay');
    assert.deepEqual([start(), draft, packed, route(draft), sent, received, accepted, transfer]
        .map(state => position(state.stage).index), [0, 1, 2, 3, 4, 5, 6, 7]);
    assert.equal(position(transfer.stage).complete, false);
    assert.equal(position(settle(transfer).stage).complete, true);
    assert.equal(step(step(route(draft), 'edit'), 'send').stage, 'editing');
});

test('credit cancels an accepted unpaid invoice and closes both sides', () => {
    const credited = step(step(accepted, 'switch', 'seller'), 'credit');
    assert.equal(credited.stage, 'credited');
    assert.match(credited.log[0], /AV-TEST-001.*-4,07/);
    assert.equal(step(credited, 'credit'), credited);
    assert.equal(step(step(credited, 'switch', 'buyer'), 'pay').paid, 0);
});

test('resume an interrupted submission without a duplicate and simulate reporting', () => {
    const item = {service:'Atelier de formation', price:'120,50', quantity:2};
    const history = [['save',item],['pack'],['route'],['timeout']];
    const offline = restore(history);
    assert.equal(offline.stage, 'uncertain');
    assert.equal(step(offline,'send'), offline);
    const done = restore([...history,['reconcile'],['switch','buyer'],['receive'],['accept'],['half'],['pay'],
        ['switch','seller'],['confirm'],['report']]);
    assert.equal(done.serial,1);
    assert.equal(done.stage,'reported');
    assert.equal(done.paid,28920);
    assert.equal(position(done.stage).complete,true);
    const rejected = restore([...history.slice(0,3),['reject']]);
    assert.equal(step(rejected,'send'),rejected);
    assert.equal(step(step(rejected,'edit'),'save',item).stage,'draft');
});
