/* global Pusher */
(() => {
    const subscribers = new Set();
    let client, channel, retry, stopped = false, connectedOnce = false;
    const config = () => JSON.parse(document.getElementById('admin-realtime-config').textContent);
    const notify = (topic, reason = 'change') => subscribers.forEach(listener => {
        if (!topic || listener.topics.includes(topic)) listener.refresh({ topic, reason });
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
            if (['reports', 'announcements', 'jobs', 'users', 'verification', 'applications', 'reviews'].includes(event?.topic)) notify(event.topic);
        });
        channel.bind('pusher:subscription_succeeded', () => {
            clearTimeout(retry); notify(undefined, connectedOnce ? 'reconnect' : 'initial');
            connectedOnce = true;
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
    window.addEventListener('online', () => { notify(undefined, 'resume'); client?.connect(); });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') { notify(undefined, 'resume'); client?.connect(); }
    });
    window.addEventListener('pagehide', () => { clearTimeout(retry); client?.disconnect(); });
    window.addEventListener('pageshow', event => { if (event.persisted) { client?.connect(); notify(undefined, 'resume'); } });
})();
