import {test} from 'node:test';
import assert from 'node:assert/strict';
import {fitToLimit} from '../../resources/js/compression-limit.js';

test('a PDF that fits without resampling needs just one attempt', async () => {
    const calls = [];
    const best = await fitToLimit(500000, async quality => {
        calls.push(quality);
        return {blob:{size:500000}};
    }, true);
    assert.deepEqual(calls, [null]);
    assert.equal(best.blob.size, 500000);
});

test('a PDF without eligible images cannot benefit from repeated encoding', async () => {
    const best = await fitToLimit(5000, async quality => {
        assert.equal(quality, null);
        return {blob:{size:6400}, eligibleImages:0};
    }, true);
    assert.equal(best.blob.size, 6400);
});

test('keep the highest quality tested that meets the exact byte limit', async () => {
    for (const limit of [39, 40, 54, 68, 80, 81, 93, 94, 95, 98]) {
        const calls = [];
        const best = await fitToLimit(limit, async quality => {
            calls.push(quality);
            return {blob:{size:quality}, quality};
        });
        assert.ok(calls.length <= 6);
        assert.equal(new Set(calls).size, calls.length);
        assert.equal(best.quality, Math.max(40, ...calls.filter(x => x <= limit)));
        assert.ok(Math.abs(Math.min(limit,95) - best.quality) <= 2);
    }
});

test('if no copy fits, return the smallest candidate even for non-monotone output', async () => {
    const best = await fitToLimit(20000, async quality =>
        ({blob:{size:quality === 80 ? 24500 : 25500}}), true);
    assert.equal(best.blob.size, 24500);
});

test('stop immediately if the native PDF reader rejects a signed file', async () => {
    const calls = [];
    await assert.rejects(fitToLimit(100, async quality => {
        calls.push(quality);
        throw new Error('Signature');
    }, true), /Signature/);
    assert.deepEqual(calls, [null]);
});
