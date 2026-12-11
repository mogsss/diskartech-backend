const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const tick = () => new Promise(setImmediate);
function fixture(first, stored = new Map()) {
    const source = fs.readFileSync(path.join(__dirname, '../public/js/admin-notification-center.js'), 'utf8');
    let snapshot = first, listener, requests = 0, chimes = 0, release;
    const timers = new Map();
    const window = { sessionStorage: { getItem: key => stored.get(key) ?? null, setItem: (key, value) => stored.set(key, value) }, adminRealtime: { subscribe(topics, callback) { assert.ok(topics.includes('verification')); assert.ok(topics.includes('reports')); listener = callback; return () => { listener = null; }; } } };
    const context = { window, document: { getElementById: () => ({ textContent: JSON.stringify({ adminId: 1, notificationsUrl: '/admin/notifications/poll', reportsUrl: '/admin/reports' }) }) }, fetch: async () => { requests++; if (release) await release; return { ok: true, json: async () => snapshot }; },
        setTimeout: callback => { const id = timers.size + 1; timers.set(id, callback); return id; }, clearTimeout: id => timers.delete(id),
        setInterval() { assert.fail('The admin bell must not poll'); } };
    vm.runInNewContext(source, context);
    const engine = context.adminNotificationCenter(); engine.playChime = () => { chimes++; }; engine.init();
    return { engine, timers, get requests() { return requests; }, get chimes() { return chimes; },
        update(value) { snapshot = value; }, event: () => listener(), hold(value) { release = value; } };
}
const verification = (id, version = 'original') => ({ key: `verification:${id}`, id, kind: 'verification', title: 'Verification for approval', name: `Applicant ${id}`, version, url: `/admin/verification?search=user${id}` });
const snapshot = verifications => ({ status: 'success', pending_count: 1, notification_count: verifications.length + 1, verification_count: verifications.length,
    verifications, items: verifications, latest_id: 1, reports: [{ id: 1, subject: 'Report', reporter_name: 'Reporter' }] });

test('initial approval queue contributes to the bell without replaying old popups; new submissions alert once', async () => {
    const f = fixture(snapshot([verification(1)])); await tick();
    assert.equal(f.engine.notificationCount, 2); assert.equal(f.engine.pendingCount, 1); assert.equal(f.chimes, 0);
    f.update(snapshot([verification(2), verification(1)])); await f.event();
    assert.equal(f.engine.toast.kind, 'verification'); assert.equal(f.engine.toast.reporter, 'Applicant 2');
    assert.equal(f.engine.toast.url, '/admin/verification?search=user2'); assert.equal(f.chimes, 1);
    await f.event(); assert.equal(f.chimes, 1);
    f.update(snapshot([verification(1)])); await f.event();
    assert.equal(f.engine.verificationCount, 1); assert.equal(f.engine.notificationCount, 2); assert.equal(f.chimes, 1);
    f.update(snapshot([verification(2, 'new-documents'), verification(1)])); await f.event(); assert.equal(f.chimes, 2);
});

test('report alerts keep the existing report route and independent report count', async () => {
    const f = fixture(snapshot([])); await tick();
    f.update({ ...snapshot([]), pending_count: 2, notification_count: 2, latest_id: 2, reports: [{ id: 2, subject: 'New incident', reporter_name: 'Alex' }] });
    await f.event(); assert.equal(f.engine.pendingCount, 2); assert.equal(f.engine.toast.kind, 'report');
    assert.equal(f.engine.toast.url, '/admin/reports?search=2'); assert.equal(f.engine.toast.subject, 'New incident');
});

test('verification event bursts coalesce into one follow-up request without overlapping data polling', async () => {
    const f = fixture(snapshot([])); await tick();
    let finish; f.hold(new Promise(resolve => { finish = resolve; }));
    const current = f.event(); for (let i = 0; i < 8; i++) f.event();
    assert.equal(f.requests, 2); f.update(snapshot([verification(3)])); finish(); await current; await tick();
    assert.equal(f.requests, 3); assert.equal(f.chimes, 1);
});


test('an event-driven page reload still alerts a new approval without replaying it on every navigation', async () => {
    const stored = new Map();
    const first = fixture(snapshot([verification(1)]), stored); await tick(); first.engine.destroy();
    const refreshed = fixture(snapshot([verification(2), verification(1)]), stored); await tick();
    assert.equal(refreshed.chimes, 1); assert.equal(refreshed.engine.toast.reporter, 'Applicant 2'); refreshed.engine.destroy();
    const nextPage = fixture(snapshot([verification(2), verification(1)]), stored); await tick();
    assert.equal(nextPage.chimes, 0);
});
