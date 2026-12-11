# Event-driven updates without data polling

## Conditional reconnect and foreground refresh

Opening a screen still loads its data normally. Live resource events refresh the
relevant records immediately. Returning to an open app screen or reconnecting now
checks opaque change versions first; unchanged topics do not refetch the full data.
The shared handler covers student, employer and household screens, announcement feeds
and interview availability. In-flight version checks are shared and old-session
responses are discarded. There is no recurring interval for these checks.

Admin pages also check versions on initial subscription, reconnect and tab return
instead of reloading unconditionally. Real topic changes still refresh the page;
form edits and open dialogs continue to defer reload with the existing Refresh action.
The baseline is captured before the controller reads records, covering changes during
page rendering. The live-page script URL is versioned so existing browsers get the fix.

Versions are stored in the existing Laravel cache, not used as copies of job/profile
data. Mobile versions are scoped to the signed-in user's private topics, with the
student job feed and announcements shared only as opaque invalidation markers.
Versions are recorded before broadcasting; reconnect can recover failed delivery.
If the version endpoint is unsupported/disabled during rollout, the app retains a
bounded one-time reconciliation. A failed admin check never forces a page reload.
No migration or native build change is needed. Prior rollback points: frontend
`a6c9ab3`, backend `ce06603`.


The app refreshes API-backed screens on resource events, initial/focused entry,
WebSocket subscription/reconnect, foreground, or manual refresh. The shared
`startApplicationRefresh` helper no longer installs safety, fallback, or legacy
intervals, including when the feature is disabled. The old interval options were
removed from call sites. Local clocks/countdowns are retained; they do not fetch data.

Notification session synchronization now follows navigation and foreground instead
of checking AsyncStorage every two seconds. Chat and notification Firestore snapshot
listeners remain in place. Notification API summaries refresh independently of those
listeners, avoiding duplicate subscriptions on resource events.

The server also invalidates participant profiles and application details on review
changes, emits saved-job changes, and reconciles bulk account-deletion changes after
commit. Hirer profile edits invalidate public job labels and map pins after commit.

Admin list/dashboard pages listen for jobs, users, verification, applications, reviews,
and reports on the existing private admin channel. An event reloads the current URL
and filters with scroll restoration. The initial subscription never reloads the page,
preventing a reconnect loop. Typed forms, focused inputs, open dialogs and submissions
are protected: pending updates show a Refresh action instead. Announcement history,
report notifications and Firebase message listeners keep their existing live behavior.

There is no timed API fallback during a socket outage. Last loaded data remains visible;
reconnect/foreground/manual refresh reconciles it. A failed broadcast with an otherwise
healthy socket is recovered on the next relevant event or explicit refresh. Reverb and
`APPLICATION_REALTIME_ENABLED=true` must be deployed for live event delivery.

Validation: frontend event/session/interview/notification/job/profile regressions,
TypeScript and lint; backend events/rollback/authorization/deletion/location/interview/
announcement regressions; admin reconnect and form-protection tests; real API/Reverb
integration including 25 concurrent clients, reconnect and transport failure.

Rollback: frontend parent `4e326a9`, backend parent `2814346`; revert this conversion's
commits together if the previous fallback behavior is needed. No database migration or
new native dependency is introduced.

<details>
<summary>Previous trial notes (superseded by the behavior above)</summary>

# Application WebSocket trial deployment

The existing Render backend container runs Reverb on loopback port 8080. Apache forwards
only `/realtime/app/` (including WebSocket upgrades) to Reverb. Signed `/apps` publish calls
remain internal. No additional Render service is required. A process loop restarts Reverb
if it exits; Apache remains the foreground process. Horizontal scaling will require a
shared Redis service; this trial is not a capacity benchmark.

Docker enables `APPLICATION_REALTIME_ENABLED` and `REVERB_START_LOCAL` for this rollout.
Set the former to `false` in Render to disable broadcasts and private-channel authorization;
clients retain their polling fallback. Set the latter to `false` to stop starting Reverb.
For an external service, explicitly configure `REVERB_HOST`, `REVERB_PORT`, and
`REVERB_SCHEME` and adapt client discovery for its public address before disabling local Reverb.

Reverb defaults to public app ID/key `diskartech`. If `REVERB_APP_SECRET` is absent, a stable
service-specific secret is derived using HMAC-SHA256 with Laravel's existing APP_KEY and the
label `diskartech/reverb/v1`. It is never sent to clients. APP_KEY must be present; rotating it
also changes the derived secret. Set explicit `REVERB_APP_ID`, `REVERB_APP_KEY`, and
`REVERB_APP_SECRET` to override these defaults. Both the local broadcaster and Reverb use
the same configuration. Existing broadcasting defaults are left alone; this event explicitly
uses the Reverb connection. All users still require a Sanctum token to authorize only their
own channel. Client events are disabled. Native clients may omit Origin, so the default
Reverb origin list is `*`; private-channel token authorization remains mandatory.

`GET /api/realtime/config` is authenticated and returns only enabled/key/host/port/tls/path.
It discovers the public address from the current backend request. It never returns the
secret. Production traffic uses HTTPS/WSS at the existing backend's public port.

Application model saves/deletes broadcast only after commit. Viewed status uses an explicit
publish after its query-builder update. Payloads contain only application/job IDs. Outages
are caught and logged without credentials; committed hiring requests stay successful. The
synchronous broadcaster has a one-second connection timeout and two-second overall timeout.

Verification: ApplicationRealtimeTest plus HiringInputValidationTest, WeeklyScheduleTest,
and InterviewCallTest. The frontend wire test boots disposable local PHP, Reverb, and Apache
instances and uses the exact proxy rules in docker/reverb-proxy.conf (with only the internal
port adjusted). It exercises both hirers, assigned students, cross-user denial, an outage,
and reconnection, then stops servers and removes its own SQLite fixture. No production data
or credentials are used. Phone UI testing remains pending.


## Second conversion round

This round extends the first-stage release. Its rollback points are frontend `8d9d1ea`
and backend `e881ae4`. Revert this round's commit in each repository to return to those
behaviors without rewriting shared branch history.

All 15 original API polling locations now call the centralized refresh helper (five were
converted in the first release; ten in this round). The five local timers remain. Connected
screens refresh on relevant events with a 60-second reconciliation fallback. Disconnected
screens use 15 seconds. Active interview availability/calls use a 15-second connected safety
check and 5-second disconnected fallback, preserving prompt server-side access reconciliation.
The local one-second interview clock remains and all join/hire actions are still server-checked.
Setting EXPO_PUBLIC_APPLICATION_REALTIME_ENABLED=false restores legacy per-screen intervals.

Focused screens share one Pusher connection per authenticated session. Students also join
a signed private job-feed channel on that same connection; hirers do not join the student
feed. Job updates invalidate the feed and owner views. Student/employer/household/user model
changes send profile invalidations only to the owner. Conditional AI-analysis query updates
and avatar query updates explicitly publish because they bypass model observers. All events
are sent after transactions commit where model observers are involved. Feed payloads contain
only topic names, not draft fields, user IDs, or listing IDs. Query-builder writes added here
are outside transactions or publish only after the conditional write succeeds.

Local verification completed:
- 84 frontend regression/unit tests across 7 scripts: shared hub, reconnect, identity change,
  topic filtering, profile uploads, verification, household roles, bookmarks, hiring, interview gates.
- 106 backend tests / 1,040 assertions: private channels, resources, job moderation, verification,
  subscriptions, hiring dates, weekly schedules, and interview permissions.
- Actual local Apache + Reverb + Laravel HTTP integration, with disposable SQLite data:
  job/profile notifications, participant privacy, outage behavior, reconnect, and hiring for both roles.
- 25 additional simultaneous clients received a private profile change in 878 ms including
  the fixture process/database write. This is a small local delivery test, NOT a production capacity claim.
- TypeScript check and the Android production export both passed.

The first admin-test attempt lacked a local application encryption key; rerunning with a
fresh temporary test key passed. The integration runner now waits for the Reverb listener
instead of using a fixed startup sleep, resolving a startup race observed during tests.
No production credentials or data were used, and the test runner closes its servers.

Real-phone UI testing and a production-scale capacity test remain pending. After release,
verify Expo runtime compatibility and backend reachability before testing the updated screens.

</details>
