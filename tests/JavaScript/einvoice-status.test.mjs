import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/js/einvoice-status.js', import.meta.url), 'utf8');

function screen() {
    const message = {}, link = { hidden: true }, button = { disabled: false };
    const calls = [], queue = [], listeners = {};
    let timer;
    const panel = {
        dataset: { statusUrl: '/dossiers/1/etat', event: '2', state: 'pending' },
        querySelector: key => key === 'a' ? link : message,
        classList: { add() {} }
    };
    const document = {
        hidden: false, querySelector: () => panel, querySelectorAll: () => [button],
        addEventListener: (key, fn) => { listeners[key] = fn; }
    };
    vm.runInNewContext(source, {
        document, window: document,
        clearTimeout: () => { timer = null; },
        setTimeout: (callback, delay) => { timer = { callback, delay }; return 1; },
        fetch: async (url, options) => {
            calls.push([url, options]);
            const next = queue.shift();
            return { status: next.status ?? 200, ok: !next.status, json: async () => next };
        }
    });
    return { message, link, calls, button, queue, listeners, document, get timer() { return timer; } };
}

test('polls local state only when visible, blocks stale confirmation and preserves form data', async () => {
    const s = screen();
    assert.equal(s.timer.delay, 30000);
    s.document.hidden = true;
    s.listeners.visibilitychange();
    assert.equal(s.timer, null);
    s.document.hidden = false;
    s.listeners.visibilitychange();
    s.queue.push({ event: 2, state: 'pending' }, { event: 3, state: 'fr:210', label: 'Refusée' });
    await s.timer.callback();
    assert.equal(s.link.hidden, true);
    assert.equal(s.calls[0][0], '/dossiers/1/etat');
    assert.equal(s.calls[0][1].cache, 'no-store');
    assert.equal(s.calls[0][1].method, undefined);
    await s.timer.callback();
    assert.match(s.message.textContent, /Refusée/);
    assert.equal(s.button.disabled, true);
    assert.equal(s.link.hidden, false);
    assert.equal(s.timer, null);
});

test('backs off after network failure and stops on a lost session', async () => {
    const s = screen();
    s.queue.push({ status: 503 }, { status: 401 });
    await s.timer.callback();
    assert.equal(s.timer.delay, 60000);
    await s.timer.callback();
    assert.equal(s.timer, null);
    assert.equal(s.link.hidden, false);
});
