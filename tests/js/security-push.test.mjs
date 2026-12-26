import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';

const script = readFileSync(new URL('../../public/security-push-worker.js', import.meta.url), 'utf8');
const settings = readFileSync(new URL('../../public/js/admin-security-push.js', import.meta.url), 'utf8');
const origin = 'https://prokejem.example';

function worker() {
    const listeners = {};
    let display, url;
    const self = {
        location: {origin},
        addEventListener(type, fn) { listeners[type] = fn; },
        registration: {showNotification: async (title, options) => { display = {title, ...options}; }},
        clients: {matchAll: async () => [], openWindow: async target => { url = target; }}
    };
    vm.runInNewContext(script, {self, URL});
    return {
        async receive(payload) {
            let pending;
            listeners.push({data: {json: () => payload}, waitUntil: p => { pending = p; }});
            await pending;
            return display;
        },
        async open(data) {
            let pending;
            listeners.notificationclick({notification: {close() {}, data}, waitUntil: p => { pending = p; }});
            await pending;
            return url;
        }
    };
}

test('a security push opens only a fixed Prokejem destination and never a supplied link', async () => {
    const sw = worker();
    const n = await sw.receive({body: 'Connexion à vérifier', tag: 'security-1', url: 'https://outside.example'});
    assert.equal(n.title, 'Prokejem · Sécurité');
    assert.equal(n.body, 'Connexion à vérifier');
    assert.equal(n.tag, 'security-1');
    assert.equal(await sw.open({...n.data, url: 'https://outside.example'}), origin + '/securite/appareils#alertes');
    const incident = await sw.receive({activity: true});
    assert.equal(await sw.open(incident.data), origin + '/admin/activite-securite');
});

function browser(permission, ios = false) {
    const elements = {};
    const form = {elements: {factor: {}}, addEventListener() {}};
    const panel = {
        dataset: {vapid: 'example', active: '0'},
        querySelector(selector) {
            if (selector === 'form') return form;
            return elements[selector] ??= {hidden: true, classList: {toggle() {}}, addEventListener() {}};
        },
        querySelectorAll: () => []
    };
    const Notification = {permission, requestPermission() { throw Error('Unexpected permission prompt'); }};
    vm.runInNewContext(settings, {
        document: {getElementById: () => panel},
        window: {Notification, PushManager: {}, isSecureContext: true, matchMedia: () => ({matches: false})},
        navigator: {userAgent: ios ? 'iPhone' : 'Android', serviceWorker: {}}, Notification
    });
    return elements;
}

test('permission is requested only after consent and blocked notifications have guidance', () => {
    assert.equal(browser('default')['[data-mobile-enable]'].hidden, false);
    const denied = browser('denied');
    assert.equal(denied['[data-mobile-enable]'].hidden, true);
    assert.match(denied['[data-mobile-feedback]'].textContent, /autoris/);
    assert.match(browser('default', true)['[data-mobile-feedback]'].textContent, /écran d’accueil/);
});
