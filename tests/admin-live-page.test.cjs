const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
function fixture() {
    const handlers = {}, button = {}, storage = new Map();
    let subscriber, reloads = 0, focused = false, modal = false;
    const banner = { hidden: true };
    const document = {
        visibilityState: 'visible', activeElement: {},
        getElementById(id) {
            if (id === 'admin-realtime-config') return { textContent: JSON.stringify({ pageTopics: ['users'] }) };
            if (id === 'admin-live-update') return banner;
            return { addEventListener(name, callback) { button[name] = callback; } };
        },
        querySelectorAll: () => modal ? [{ getClientRects: () => [1] }] : [],
        addEventListener(name, callback) { handlers[name] = callback; },
    };
    const window = { location: { href: '/admin/users?page=2', reload() { reloads++; } }, scrollY: 400, scrollTo() {}, queueMicrotask,
        sessionStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) },
        adminRealtime: { subscribe(_topics, callback) { subscriber = callback; } } };
    document.activeElement.closest = () => focused;
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/js/admin-live-page.js'), 'utf8'), { document, window });
    return { banner, storage, handlers, document, event: reason => subscriber({ reason }), get reloads() { return reloads; },
        focus(value) { focused = value; }, modal(value) { modal = value; }, refresh: () => button.click() };
}
test('admin initial subscription cannot cause a reload loop; real changes reload once with scroll and URL intact', () => {
    const f = fixture(); f.event('initial'); assert.equal(f.reloads, 0);
    f.event('change'); f.event('reconnect'); assert.equal(f.reloads, 1);
    assert.deepEqual(JSON.parse(f.storage.get('admin-live-scroll')), { url: '/admin/users?page=2', y: 400 });
});
test('typed edits defer updates and offer an explicit refresh without losing the form', () => {
    const f = fixture(); f.handlers.input({ target: { closest: () => true } }); f.event('change');
    assert.equal(f.reloads, 0); assert.equal(f.banner.hidden, false);
    f.event('reconnect'); assert.equal(f.reloads, 0); f.refresh(); assert.equal(f.reloads, 1);
});
test('open dialogs and focused fields defer updates until safe to refresh', () => {
    const f = fixture(); f.modal(true); f.event('change'); assert.equal(f.reloads, 0);
    f.modal(false); f.focus(true); f.handlers.visibilitychange(); assert.equal(f.reloads, 0);
    f.focus(false); f.handlers.visibilitychange(); assert.equal(f.reloads, 1);
});
test('hidden pages wait for foreground; submitting forms never reload mid-request', () => {
    const f = fixture(); f.document.visibilityState = 'hidden'; f.event('change'); assert.equal(f.reloads, 0);
    f.document.visibilityState = 'visible'; f.handlers.visibilitychange(); assert.equal(f.reloads, 1);
    const submitting = fixture(); submitting.handlers.submit(); submitting.event('change'); assert.equal(submitting.reloads, 0);
});
