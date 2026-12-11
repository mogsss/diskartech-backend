/* global window, document, fetch, Notification, alert */
function adminNotificationCenter() {
    const settings = JSON.parse(document.getElementById('admin-realtime-config').textContent);
    return {
        sidebarOpen: false,
        openNotifications: false,
        pendingCount: 0,
        recentReports: [],
        notificationCount: 0,
        verificationCount: 0,
        notificationItems: [],
        knownVerifications: null,
        verificationStorageKey: 'admin-verification-notices:' + settings.adminId,
        toastTimer: null,
        lastKnownLatestId: null,
        toast: {
            visible: false,
            subject: '',
            reporter: '',
            job: '',
            reportId: null,
            kind: 'report',
            url: '',
        },

        init() {
            try {
                const saved = JSON.parse(window.sessionStorage.getItem(this.verificationStorageKey));
                if (saved && typeof saved === 'object' && !Array.isArray(saved)) this.knownVerifications = saved;
            } catch (e) { /* A storage failure must not block the live bell. */ }
            this.refreshNotifications();
            this.stopRealtime = window.adminRealtime.subscribe(['reports', 'verification', 'users'], () => this.refreshNotifications());
        },

        destroy() { this.stopRealtime?.(); clearTimeout(this.toastTimer); },

        async refreshNotifications() {
            if (this.refreshing) { this.refreshAgain = true; return; }
            this.refreshing = true;
            try {
                const res = await fetch(settings.notificationsUrl, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                if (!res.ok) return;
                const data = await res.json();

                if (data.status === 'success') {
                    this.pendingCount = data.pending_count || 0;
                    this.recentReports = data.reports || [];
                    this.verificationCount = data.verification_count || 0;
                    this.notificationCount = data.notification_count ?? this.pendingCount;
                    this.notificationItems = data.items || [];
                    const verifications = data.verifications || [];
                    const newVerification = this.knownVerifications === null ? null : verifications.find(item =>
                        this.knownVerifications[item.key] !== item.version);
                    const seen = new Map(Object.entries(this.knownVerifications || {}));
                    for (const item of verifications) { seen.delete(item.key); seen.set(item.key, item.version); }
                    this.knownVerifications = Object.fromEntries([...seen].slice(-200));
                    try { window.sessionStorage.setItem(this.verificationStorageKey, JSON.stringify(this.knownVerifications)); }
                    catch (e) { /* Keep working with the current page's baseline. */ }
                    if (newVerification) this.triggerAlert({
                        ...newVerification, subject: newVerification.title, reporter_name: newVerification.name,
                    });

                    // Baseline the initial snapshot; alert only on later arrivals.
                    if (!newVerification && this.lastKnownLatestId !== null && data.latest_id > this.lastKnownLatestId) {
                        const newReport = this.recentReports[0];
                        if (newReport) {
                            this.triggerAlert(newReport);
                        }
                    }

                    this.lastKnownLatestId = data.latest_id;
                }
            } catch (e) {
                // Silent fail on network hiccups
            } finally {
                this.refreshing = false;
                if (this.refreshAgain) { this.refreshAgain = false; this.refreshNotifications(); }
            }
        },

        triggerAlert(report) {
            // Show floating in-app toast
            this.toast = {
                visible: true,
                subject: report.subject,
                reporter: report.reporter_name,
                job: report.job_title,
                reportId: report.id,
                kind: report.kind || 'report',
                url: report.url || (settings.reportsUrl + '?search=' + report.id),
            };

            // Auto-hide toast after 8 seconds
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => {
                this.toast.visible = false;
            }, 8000);

            // Play subtle audio chime
            this.playChime();

            // Trigger browser desktop notification if permitted
            if ("Notification" in window && Notification.permission === "granted") {
                try {
                    new Notification(report.kind === 'verification' ? 'Verification for approval' : 'New Incident Report Filed', {
                        body: report.subject + (report.kind === 'verification' ? ' submitted by ' : ' reported by ') + report.reporter_name,
                    });
                } catch (err) {}
            }
        },

        playChime() {
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                const ctx = new AudioCtx();
                const now = ctx.currentTime;
                
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();

                osc.type = 'sine';
                osc.frequency.setValueAtTime(587.33, now); // D5
                osc.frequency.setValueAtTime(880.00, now + 0.12); // A5

                gain.gain.setValueAtTime(0.2, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.55);

                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now);
                osc.stop(now + 0.55);
            } catch (e) {}
        },

        requestDesktopNotifications() {
            if ("Notification" in window) {
                Notification.requestPermission().then((permission) => {
                    if (permission === 'granted') {
                        alert('Desktop notifications enabled! You will now receive desktop popups for verification approvals and reports even when on another tab.');
                    } else {
                        alert('Notification permission was not granted.');
                    }
                });
            } else {
                alert('Your browser does not support desktop notifications.');
            }
        }
    };
}
