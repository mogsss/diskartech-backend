/* global Pusher */
(() => {
    const subscribers = new Set();
    let client, channel, retry, stopped = false;
    const config = () => JSON.parse(document.getElementById('admin-realtime-config').textContent);
    const notify = topic => subscribers.forEach(listener => {
        if (!topic || listener.topics.includes(topic)) listener.refresh();
    });
    function connect() {
        if (stopped || client || !subscribers.size) return;
        const settings = config();
        if (!settings.enabled || typeof Pusher === 'undefined') return;
        client = new Pusher(settings.key, {
            cluster: 'mt1', wsHost: settings.host, wsPort: settings.port, wssPort: settings.port,
            forceTLS: settings.tls, wsPath: '/realtime', enabledTransports: ['ws', 'wss'], disableStats: true,
            channelAuthorization: { customHandler: async (params, callback) => {
                try {
                    const response = await fetch(settings.auth, {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: JSON.stringify({ socket_id: params.socketId, channel_name: params.channelName }),
                    });
                    if (response.status === 401 || response.status === 419) {
                        stopped = true; client?.disconnect();
                        window.location.assign(settings.login); return;
                    }
                    if (!response.ok) throw new Error('Subscription unavailable');
                    callback(null, await response.json());
                } catch (error) { callback(error, null); }
            } },
        });
        channel = client.subscribe('private-admin-updates');
        channel.bind('notice.changed', event => {
            if (['reports', 'announcements'].includes(event?.topic)) notify(event.topic);
        });
        channel.bind('pusher:subscription_succeeded', () => {
            clearTimeout(retry); notify(); // Reconcile anything missed while offline.
        });
        channel.bind('pusher:subscription_error', () => {
            clearTimeout(retry);
            retry = setTimeout(() => {
                client?.disconnect(); client = undefined; connect();
            }, 10000 + Math.random() * 3000);
        });
    }
    window.adminRealtime = {
        subscribe(topics, refresh) {
            const listener = { topics, refresh };
            subscribers.add(listener); connect();
            return () => {
                subscribers.delete(listener);
                if (!subscribers.size) { clearTimeout(retry); client?.disconnect(); client = undefined; }
            };
        },
    };
    window.addEventListener('online', () => { notify(); client?.connect(); });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') { notify(); client?.connect(); }
    });
    window.addEventListener('pagehide', () => { clearTimeout(retry); client?.disconnect(); });
    window.addEventListener('pageshow', event => { if (event.persisted) { client?.connect(); notify(); } });
})();
