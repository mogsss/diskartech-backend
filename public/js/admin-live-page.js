/* global window, document, fetch */
(() => {
    const settings = JSON.parse(document.getElementById('admin-realtime-config').textContent);
    if (!settings.pageTopics?.length) return;
    const banner = document.getElementById('admin-live-update');
    let checking = false, checkAgain = false;
    let dirty = false, submitting = false, pending = false, reloading = false;
    const protectedInput = element => element?.closest?.('input, textarea, select, [contenteditable="true"]');
    const modalOpen = () => [...document.querySelectorAll('[role="dialog"], [aria-modal="true"], [x-show*="Modal"], [x-show*="modal"]')]
        .some(element => element.getClientRects().length > 0);
    const reload = () => {
        if (reloading) return;
        reloading = true;
        try { window.sessionStorage.setItem('admin-live-scroll', JSON.stringify({ url: window.location.href, y: window.scrollY })); } catch { /* Storage is optional. */ }
        window.location.reload();
    };
    const update = () => {
        if (!pending || document.visibilityState !== 'visible' || submitting) return;
        if (dirty || protectedInput(document.activeElement) || modalOpen()) {
            banner.hidden = false;
            return;
        }
        reload();
    };
    document.addEventListener('input', event => { if (protectedInput(event.target)) dirty = true; });
    document.addEventListener('change', event => { if (protectedInput(event.target)) dirty = true; });
    document.addEventListener('submit', () => { submitting = true; });
    document.addEventListener('focusout', () => { window.queueMicrotask(update); });
    document.addEventListener('click', () => { window.queueMicrotask(update); });
    document.addEventListener('visibilitychange', update);
    document.getElementById('admin-live-refresh').addEventListener('click', reload);
    const checkVersions = async () => {
        if (!settings.versionsUrl || reloading || document.visibilityState !== 'visible') return;
        if (checking) { checkAgain = true; return; }
        checking = true;
        try {
            const response = await fetch(settings.versionsUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (response.status === 401 || response.status === 419) { window.location.assign(settings.login); return; }
            if (!response.ok) return;
            const snapshot = await response.json();
            if (!snapshot.versions || !settings.pageVersions || Array.isArray(settings.pageVersions)) return;
            if (settings.pageTopics.some(topic => typeof snapshot.versions[topic] === 'string'
                && Object.prototype.hasOwnProperty.call(settings.pageVersions, topic)
                && snapshot.versions[topic] !== settings.pageVersions[topic])) {
                pending = true;
                update();
            }
        } catch { /* A failed reconciliation never reloads an unchanged page. */ }
        finally {
            checking = false;
            if (checkAgain && !reloading) { checkAgain = false; void checkVersions(); }
        }
    };
    window.adminRealtime.subscribe(settings.pageTopics, event => {
        if (event.reason === 'change') {
            pending = true;
            update();
        } else {
            // Initial subscription, foreground and reconnect are reasons to
            // check for missed changes, not reasons to reload the document.
            void checkVersions();
        }
    });
    try {
        const stored = JSON.parse(window.sessionStorage.getItem('admin-live-scroll'));
        window.sessionStorage.removeItem('admin-live-scroll');
        if (stored?.url === window.location.href) window.scrollTo(0, stored.y);
    } catch { /* Missing storage should not affect page rendering. */ }
})();
