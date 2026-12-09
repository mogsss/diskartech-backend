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
