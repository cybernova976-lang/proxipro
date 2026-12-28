const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {runInNewContext} = require('node:vm');

const source = readFileSync(join(__dirname, '../../public/js/guest-presence.js'), 'utf8');

function harness({disabled = false, visibilityState = 'visible', status = 204, ...options} = {}) {
    const requests = [];
    const events = {};
    const addEventListener = (name, fn) => { events[name] = fn; };
    const document = {
        currentScript: {dataset: {guestPresence: 'tools.index', url: '/presence/visiteur', csrf: 'token', interval: '15'}},
        visibilityState, addEventListener,
    };
    const crypto = {randomUUID: () => 'f30f13bc-f1d8-4819-9900-e2c198b6d9b3'};
    const window = {
        crypto, addEventListener,
        setInterval(fn, ms) { assert.equal(ms, 15000); events.tick = fn; },
    };
    runInNewContext(source, {
        document, window, crypto, navigator: {onLine: true, ...options},
        localStorage: {getItem: key => disabled && key === 'prokejem_usage_disabled' ? '1' : null},
        fetch: async (url, opts) => {
            requests.push({url, ...opts, data: JSON.parse(opts.body)});
            return {status};
        },
    });
    return {requests, events, document, optOut(value) { disabled = value; }};
}

test('only visible pages report their public label, closing and restoring a tab keeps the same sequence', () => {
    const {events, document, requests} = harness({visibilityState: 'hidden'});
    events.tick();
    assert.equal(requests.length, 0);
    document.visibilityState = 'visible';
    events.visibilitychange();
    assert.equal(requests[0].referrerPolicy, 'no-referrer');
    assert.equal(requests[0].url, '/presence/visiteur');
    assert.equal(requests[0].headers['X-CSRF-TOKEN'], 'token');
    assert.deepEqual(requests[0].data, {
        tab_id: 'f30f13bc-f1d8-4819-9900-e2c198b6d9b3', sequence: 1, active: true, page: 'tools.index',
    });
    events.tick();
    events.pagehide();
    events.tick();
    assert.equal(requests.at(-1).keepalive, true);
    events.pageshow({persisted: true});
    document.visibilityState = 'hidden';
    events.visibilitychange();
    events.pagehide();
    assert.deepEqual(requests.map(r => [r.data.sequence, r.data.active]),
        [[1, true], [2, true], [3, false], [4, true], [5, false]]);
});

test('measurement preferences apply on load and across tabs', () => {
    for (const options of [{globalPrivacyControl: true}, {doNotTrack: '1'}, {webdriver: true}, {disabled: true}]) {
        assert.equal(harness(options).requests.length, 0);
    }
    const {events, requests, optOut} = harness();
    optOut(true);
    events.storage({key: 'prokejem_usage_disabled'});
    events.tick();
    optOut(false);
    events['pk:audience-choice']();
    assert.deepEqual(requests.map(r => r.data.active), [true, false, true]);
});

test('a session change stops background signals', async () => {
    for (const status of [401, 403, 419]) {
        const {events, requests} = harness({status});
        await new Promise(resolve => setImmediate(resolve));
        events.tick();
        events.pagehide();
        assert.equal(requests.length, 1);
    }
});
