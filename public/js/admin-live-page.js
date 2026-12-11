/* global window, document */
(() => {
    const settings = JSON.parse(document.getElementById('admin-realtime-config').textContent);
    if (!settings.pageTopics?.length) return;
    const banner = document.getElementById('admin-live-update');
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
    window.adminRealtime.subscribe(settings.pageTopics, event => {
        // The first document already contains a fresh server snapshot. Reloading
        // on its first subscription would create a reload/reconnect loop.
        if (event.reason === 'initial') return;
        pending = true;
        update();
    });
    try {
        const stored = JSON.parse(window.sessionStorage.getItem('admin-live-scroll'));
        window.sessionStorage.removeItem('admin-live-scroll');
        if (stored?.url === window.location.href) window.scrollTo(0, stored.y);
    } catch { /* Missing storage should not affect page rendering. */ }
})();
