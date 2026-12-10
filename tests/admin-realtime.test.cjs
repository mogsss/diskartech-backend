const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function fixture() {
    const windowHandlers = {}, documentHandlers = {}, events = {}, clients = [], requests = [];
    const config = { enabled: true, key: 'public-key', host: 'admin.test', port: 443, tls: true, auth: '/admin/broadcasting/auth', login: '/admin/login' };
    let nextResponse = { ok: true, status: 200, json: async () => ({ auth: 'signed' }) };
    class Pusher {
        constructor(key, options) { this.key = key; this.options = options; clients.push(this); }
        subscribe(channel) { this.channel = channel; return { bind: (event, callback) => { events[event] = callback; } }; }
        disconnect() { this.closed = true; }
        connect() { this.connected = true; }
    }
    const document = { visibilityState: 'visible', getElementById: () => ({ textContent: JSON.stringify(config) }),
        querySelector: () => ({ content: 'csrf-test' }), addEventListener: (name, callback) => { documentHandlers[name] = callback; } };
    const window = { addEventListener: (name, callback) => { windowHandlers[name] = callback; }, location: { assign: url => { window.redirected = url; } } };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/js/admin-realtime.js'), 'utf8'), {
        window, document, Pusher, setTimeout, clearTimeout,
        fetch: async (url, options) => { requests.push({ url, ...options }); return nextResponse; },
        setInterval() { assert.fail('Admin notices must not use polling'); },
    });
    return { window, events, clients, requests, documentHandlers, windowHandlers, response: value => { nextResponse = value; } };
}

test('admin notices share a private connection and reconcile each subscriber on reconnect', () => {
    const f = fixture(); let reports = 0, announcements = 0;
    const stop = f.window.adminRealtime.subscribe(['reports'], () => { reports++; });
    const stopOther = f.window.adminRealtime.subscribe(['announcements'], () => { announcements++; });
    assert.equal(f.clients.length, 1); assert.equal(f.clients[0].channel, 'private-admin-updates');
    f.events['notice.changed']({ topic: 'reports' }); assert.equal(reports, 1); assert.equal(announcements, 0);
    f.events['notice.changed']({ topic: 'malformed' }); assert.equal(reports, 1);
    f.events['pusher:subscription_succeeded'](); assert.equal(reports, 2); assert.equal(announcements, 1);
    f.documentHandlers.visibilitychange(); assert.equal(reports, 3);
    stop(); assert.notEqual(f.clients[0].closed, true); stopOther(); assert.equal(f.clients[0].closed, true);
});

test('subscription authorization uses the admin session and CSRF; an expired session returns to login', async () => {
    const f = fixture(); f.window.adminRealtime.subscribe(['reports'], () => {});
    let signed;
    const authorize = f.clients[0].options.channelAuthorization.customHandler;
    await authorize({ socketId: '12.34', channelName: 'private-admin-updates' }, (_error, data) => { signed = data; });
    assert.equal(signed.auth, 'signed'); assert.equal(f.requests[0].credentials, 'same-origin');
    assert.equal(f.requests[0].headers['X-CSRF-TOKEN'], 'csrf-test');
    assert.equal(JSON.parse(f.requests[0].body).channel_name, 'private-admin-updates');
    f.response({ status: 401, ok: false });
    await authorize({ socketId: '12.34', channelName: 'private-admin-updates' }, () => {});
    assert.equal(f.window.redirected, '/admin/login'); assert.equal(f.clients[0].closed, true);
});
