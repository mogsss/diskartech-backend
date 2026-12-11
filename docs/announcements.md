# Admin announcements and live notices

Admins publish at `/admin/announcements`. Publishing validates the title (100 characters),
message (1,000 characters), and type, saves one announcement, and queues device delivery
in the same database transaction. A unique request UUID makes a duplicate form submission
idempotent. The history shows the publish date and time in Asia/Manila.

The `2026_12_10_120000_create_announcements_and_push_devices.php` migration adds two tables
to the backend's configured database, including Aiven. The container runs this migration
as a required startup step. It does not rewrite existing user records. Announcements use
the `announcements` table; registered Expo tokens use `push_devices`. The existing `jobs`
table holds background work. A dedicated database queue worker handles `announcements`,
independently of the AI work queue.

Authenticated students, employers, and households load the latest 100 announcements from
`GET /api/announcements`. Notifications and badges apply the app's existing account read
and dismissal preferences. Firebase continues to store existing chat and dismissal data;
announcement content remains in Laravel's database. The mobile update must be installed
before an account can display announcements or register its device with the new endpoint.

Reverb delivers `notice.changed` invalidations containing only a topic. The shared private
`announcements` channel is authorized for mobile roles. The private `admin-updates` channel
uses the admin session, ownership middleware, and CSRF-protected subscription authorization.
It accepts announcements and report invalidations. Report observers emit only after commit.
No report contents are broadcast. Neither feature has a recurring HTTP polling timer.
Entry, events, reconnect, foreground, and explicit retry reconcile saved state.

Device registration uses `/api/push-devices` for the current authenticated user. A token
can belong to one account at a time. Turning alerts off, logging out, and account changes
remove or transfer its registration. Deleted accounts are excluded from delivery. The
worker sends at most 100 tokens per Expo request and removes DeviceNotRegistered tokens.
Expo/OS delivery depends on a valid installation, permission, credentials, and connectivity;
the stored in-app announcement remains available independently of device alerts.

Verification uses disposable SQLite records, mocked Expo requests, and local Apache/Reverb
through the production proxy path. No live announcement is published by the checks. To
disable sockets, set APPLICATION_REALTIME_ENABLED=false; saved records remain available
on entry/foreground/manual refresh. Rollbacks must keep the additive tables while published
records or jobs are still needed. Do not run the migration down against production.


## Verification approvals in the admin bell

The shared bell snapshot now includes incident reports and complete pending verification
requests for students, employers and households. It reuses the Verification page's
status/document rules; incomplete, approved and rejected accounts do not contribute.
The bell shows their combined pending count; report navigation badges retain report-only
counts. Entries link to the Verification page filtered by role and email, and disappear
from the pending queue after approval or rejection. Counts cover the full queue; the
bell shows a bounded recent list with links to both full queues.

The bell subscribes to `reports`, `verification` and `users` events. There is no recurring
polling timer. The route name `/admin/notifications/poll` remains for compatibility but
is fetched only on initial entry, events and reconnect/foreground. Document fingerprints
avoid replaying the same verification popup for name edits or AI progress updates. A
per-admin, per-tab sessionStorage baseline retains this behavior across event-driven
page reloads. No baseline on the first visit means existing requests appear in the
bell without replaying a backlog of desktop popups. Browser desktop notifications
still require the existing permission setting. No new database table is needed.
