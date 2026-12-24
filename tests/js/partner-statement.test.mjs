import { test } from 'node:test';
import assert from 'node:assert/strict';
import { strToU8, zipSync } from 'fflate';
import { File } from 'node:buffer';
import { prepareStatement, readSummary } from '../../resources/js/partner-statement.js';

const csv = 'company_id,company_number,formal_name,invoice_count,kyb_count\r\n71,999999998,Studio,0,1\r\n';
const archive = zipSync({
    'price_breakdown.csv': strToU8(csv),
    'invoice_usage.csv': strToU8('private details'),
    'kyb_usage.csv': strToU8('private information'),
});

test('Extracts only the aggregate and rejects missing, nested and oversized summaries', () => {
    assert.equal(new TextDecoder().decode(readSummary(archive)), csv);
    assert.throws(() => readSummary(zipSync({'invoice_usage.csv': strToU8(csv)})));
    assert.throws(() => readSummary(zipSync({'other/price_breakdown.csv': strToU8(csv)})));
    assert.throws(() => readSummary(zipSync({'price_breakdown.csv': new Uint8Array(2097153)})));
    assert.throws(() => readSummary(new Uint8Array(8388609)));
    assert.throws(() => readSummary(archive.subarray(0, 40)));
});

test('Only the summary is submitted and an invalid second selection discards the first', async () => {
    const listeners = {};
    const on = (name, callback) => { listeners[name] = callback; };
    const field = {
        name: 'statement', files: [new File([archive], 'contract.zip')],
        addEventListener: on, setCustomValidity() {}, removeAttribute(name) { delete this[name]; },
    };
    const button = {};
    const form = {
        addEventListener: on,
        querySelector: key => key === 'button' ? button : key.startsWith('input') ? field : {},
    };
    globalThis.window = { FormDataEvent: class {}, File };
    try {
        prepareStatement(form);
        assert.equal(field.name, undefined);
        await listeners.change();
        const data = new FormData();
        listeners.formdata({formData: data});
        assert.equal(button.disabled, false);
        assert.equal(data.get('statement').name, 'price_breakdown.csv');
        assert.equal(await data.get('statement').text(), csv);
        field.files = [new File(['other'], 'private.csv')];
        await listeners.change();
        const invalid = new FormData();
        listeners.formdata({formData: invalid});
        assert.equal(button.disabled, true);
        assert.equal(invalid.has('statement'), false);
        field.files = [new File([csv], 'monthly.csv')];
        await listeners.change();
        listeners.formdata({formData: invalid});
        assert.equal(await invalid.get('statement').text(), csv);
    } finally {
        delete globalThis.window;
    }
});
