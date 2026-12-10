# SPEC: Background Web Push notifications (ORDESK)

Status: DRAFT, waiting for John's "approve". No plan, no code yet.
Source: vault `ideas/background-push-notifications.md` (John answers 2026-12-10). Answered and not re-asked here: all bell modules, realtime, schema OK if nothing breaks, default-on with focus on items that need the user's action, live has CloudPanel Cron (1 min minimum, site user `ofjordesk`).

## Goal
Users get an OS notification for **new items that need their action**, a few seconds after the item appears. This works even when no ORDESK tab is open. Notifications use the same items, role/branch scope and read state as the sidebar bell, so the push never shows something the bell would not.

## Users
Every logged-in role that sees the bell (Retail branches, PMMD, Stock, Billing, Audit/TC, HR, Accounting, Cash, CEO, ADL, Creatives, Admin Office, MIS, System Admin). The only exception is STOCK_CONTROL_VIEWER, whose bell is empty (`live_notifications.php:93-109`), so it gets nothing.

## Facts found (code, read-only)
- Bell = `ordesk_collect_live_notifications()` `helpers/live_notifications.php:301`, then `ordesk_filter_notification_snapshot_for_access()` `helpers/access.php:801`, called through `ordesk_live_safe_snapshot()` `live_notifications.php:54-65`. Items carry `event_key`, `title`, `message`, `url`, `actionable`, `is_read` (`helpers/live_notifications.php:143-163`). The read state is `ordesk_notification_reads` (`:61-77`).
- The collector reads `$_SESSION` directly in `ordesk_live_context` (`:102-131`) and at `:860` (full_name), `:957`, `:993` and `:1062` (role). The session keys set at login are `login.php:106-113` (user_id, full_name, email, role, department, branch, sc_tag).
- An impersonation precedent already exists: `tasks/ceo-approval-tickets/check.php:53-57` (`actor()` rebuilds `$_SESSION` and `unset($GLOBALS['ordesk_module_access_cache'])`).
- Account eligibility: `pacc_eligible(pacc_state($conn,$id))` `helpers/personnel_access.php:8,65` (used at `login.php:97`).
- The session cookie has `lifetime => 0` (`helpers/bootstrap.php:111-112`), so it is gone once the browser closes. **A service worker fetch cannot rely on the login cookie when a push arrives.** The design below avoids this.
- `config/database.php:5-9` reads `ORDESK_DB_*` through `ordesk_env()` (`helpers/bootstrap.php:10`, plain getenv). A cron CLI process may NOT have the web server's environment (see Open questions).
- SW `pmmd-live-sw.js` (34 lines) has install/activate/notificationclick only. It is registered at `dashboard.php:2002-2010` and `profile.php:560`. The bell JS on every page is `assets/ordesk-live-notifications.js`, mounted at `sidebar.php:3119` (already has `data-csrf`) and loaded at `sidebar.php:3143`.
- No composer/vendor. PHP 8.2 has openssl and curl, but no gmp.

## MVP (build now)
Smallest complete design: cron worker + outbox + payload-less push + SW pulls from the outbox.

1. **Schema** (`tasks/push_notifications/push_notifications.sql`, clean CREATE TABLE IF NOT EXISTS, plus the same statements in `ordesk_push_ensure_schema()`, following the pattern of `ordesk_live_ensure_read_table` `helpers/live_notifications.php:61`):
```sql
CREATE TABLE IF NOT EXISTS ordesk_push_subscriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  endpoint TEXT NOT NULL,
  p256dh VARCHAR(255) NOT NULL,
  auth_key VARCHAR(64) NOT NULL,
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  last_outbox_id INT NOT NULL DEFAULT 0,
  fail_count INT NOT NULL DEFAULT 0,
  last_ok_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_push_endpoint (endpoint_hash),
  KEY idx_push_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ordesk_push_outbox (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  event_key VARCHAR(64) NOT NULL,
  title VARCHAR(190) NOT NULL DEFAULT '',
  body VARCHAR(500) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL DEFAULT '',
  silent TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_push_user_event (user_id, event_key),
  KEY idx_push_outbox_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```
   The outbox UNIQUE(user_id, event_key) is the dedupe, so the separate `ordesk_push_sent` table from the idea note is dropped. `silent=1` marks baseline rows that are recorded but never shown.

2. **New `helpers/push_notifications.php`** contains:
   - schema ensure
   - subscription upsert/delete
   - VAPID JWT (ES256 via `openssl_sign`, converting DER to raw R||S)
   - `ordesk_push_send($sub)` (curl POST, empty body, `TTL` + `Authorization: vapid t=..,k=..`, 201 = ok, 404/410 = delete the subscription row, other = fail_count++)
   - `ordesk_push_tick($conn, $sender)`, the worker loop body. It takes the sender as a parameter so tests can stub it.

3. **New `push_subscribe.php`** (session + `verify_csrf_token`, POST only). `action=subscribe` upserts by endpoint_hash and re-points the row to the current user, so a shared browser follows whoever is logged in. It sets `last_outbox_id` to the user's current MAX(outbox.id), so a new device gets no backlog. `action=unsubscribe` deletes the row. `user_id` always comes from the session, never from POST.

4. **New `push_inbox.php`** (no session, POST JSON `{endpoint, auth}`). The browser-held secret pair (endpoint + auth key) is the credential. Both must match a row (`hash_equals` on auth_key). It returns up to 5 non-silent outbox rows with `id > last_outbox_id` for that row's user, then advances the cursor. A mismatch returns 403 with an empty body. Response: `Cache-Control: no-store`. No impersonation happens in a web request.

5. **New `push_worker.php`** (CLI-only: `if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }`). It takes a non-blocking `flock` on a lock file in `sys_get_temp_dir()`, so if a run is still alive a second run exits at once. It loops for up to 55 s:
   - **Full sweep on the first tick of every run** (catches clock-based items: due dates, contract end, permit expiry, which have no table change, and PERMIT_FILES, which has no `moduleTables` entry).
   - On later ticks (every ~5 s), call `ordesk_live_module_revisions($conn, all modules)` (`helpers/live_notifications.php:256`). Only if something changed, run the per-user pass for every user that has at least 1 subscription.
   - **Per-user pass:**
     - Load `users`; skip the user if `!pacc_eligible(pacc_state())` or role = STOCK_CONTROL_VIEWER.
     - Assign `$_SESSION` fresh, using exactly the login keys (`login.php:106-113`). Never set `ordesk_admin_actor`. `unset($GLOBALS['ordesk_module_access_cache'])`.
     - Call the shared snapshot. Keep only items with `actionable && !is_read`, checked **after** the access filter, because VIEW level sets actionable=false (`access.php:810`).
     - Then `INSERT IGNORE` into the outbox.
   - **Baseline:** if the user has zero outbox rows, the first pass inserts all current items with `silent=1` and sends nothing, so old items are never blasted.
   - For every subscription of a user that got new non-silent rows, send one empty push.
   - After every user: `$_SESSION = []`. No `session_start`, and no `ordesk_is_logged_in()` in the CLI.
   - Prune outbox rows older than 30 days once per run.

6. **Shared snapshot, no duplicate helper:** add `ordesk_live_user_snapshot($conn)` in `helpers/live_notifications.php`. It holds the stock-viewer guard plus collector plus access filter, i.e. the same logic as `live_notifications.php:54-65,93-109`. The worker uses it. The bell endpoint can switch to it later, or now if Homer judges it zero-risk.

7. **SW `pmmd-live-sw.js`:** add a `push` handler that does:
   1. `registration.pushManager.getSubscription()`
   2. POST `push_inbox.php`
   3. `showNotification(title, {body, tag: event_key, data: {url}})` for each row.

   It **must always show at least one notification**. If the fetch fails it shows a fallback: "You have new ORDESK items" with url `dashboard.php`. Chrome penalizes silent pushes. The existing `notificationclick` (`:12-34`) is reused as is.

8. **Opt-in UI, everyone, in `assets/ordesk-live-notifications.js`** (every page via the sidebar; it does not touch dashboard-only code):
   - If `Notification.permission === 'granted'`, auto-subscribe silently: register the SW, call `pushManager.subscribe` with the VAPID public key from a new `data-push-key` attribute on `sidebar.php:3119`, then POST `push_subscribe.php`.
   - If the permission is `default`, show a one-time inline banner in the bell panel with a real button: "Turn on desktop notifications". The browser requires a click; we cannot force permission. "Later" hides it for 7 days (localStorage).
   - If the permission is `denied`, show a muted line: "Notifications are blocked in this browser. Allow them in site settings."

9. **Shared-PC privacy:** on the login page (logged out), a 5-line script calls `getSubscription()?.unsubscribe()`. The next push to that endpoint returns 410, which deletes the row. The next user who logs in and has permission auto-subscribes as themselves.

10. **Dashboard duplicate:** the in-tab PMMD notification (`dashboard.php:2069-2090`) skips `showNotification` when a push subscription exists. It keeps the toast.

## Later (not now)
- RFC 8291 payload encryption (openssl + hash_hkdf, aes128gcm). This would remove `push_inbox.php`, but the crypto risk is too high for the MVP and it needs RFC test vectors.
- iOS: works only as a Home Screen web app and needs `manifest.json` and icons. The MVP has no manifest.
- Per-module mute / quiet hours in Profile. John chose default-on for everyone.
- Skip users whose modules did not change (module-to-role map). Optimize only if tick time is high.
- Instant push from the module write paths (22 modules, risky). The 5 s worker loop is enough.
- An admin page listing subscriptions and failures.

## Acceptance criteria
1. User subscribed, tab and browser window closed (browser still running in the background), new actionable item created for that user: an OS notification appears within ~10 s, with the bell's title and message. Clicking it opens the bell's `url`.
2. The same item never notifies twice per device, including across cron runs and worker restarts.
3. Items present before subscribing or before the first worker run are never pushed (baseline).
4. Items already read in the bell, non-actionable items, and VIEW-only modules are never pushed.
5. User A never receives user B's items. After the worker runs, `$_SESSION` is empty, and the bell's role/branch scope is identical (verified against `ordesk_collect_live_notifications` under the same actor).
6. A deactivated user (`pacc_eligible` false) gets no pushes. A 404/410 endpoint row is deleted.
7. Two overlapping cron runs: the second exits at once and nothing is double-sent.
8. Without cron, nothing breaks: the bell, SSE and dashboard behave exactly as today.
9. `push_worker.php` opened over HTTP returns 404 and does nothing. `push_inbox.php` with a wrong auth key returns 403 and no data.
10. All new UI text is in English.

## Load estimate
- Revision check: about 30 aggregate queries over at most 300 rows per table (`:209-252`) every 5 s, about 6 queries/s. That is light.
- Per-user pass: one collector run per subscriber, only on ticks where something changed. Today every open tab already runs the same collector every 2 s over SSE (`live_notifications.php:202-224`), so the worker costs roughly "one open tab per subscriber". If a tick takes over 5 s, the next tick starts right away and the run still stops at 55 s. The worker logs the tick duration to error_log when it exceeds 3 s.
- Sends: one curl call per device per new-item tick. Use `curl_multi` only if a tick sends more than 20.

## Failure modes
| Case | Behavior |
|---|---|
| No cron / cron stopped | No pushes. Bell works as today (rollback = remove the cron job) |
| Push service down / timeout | fail_count++, outbox row stays, the SW shows it on the next successful push |
| User revoked permission / cleared site data | Push service returns 410, row deleted. Banner shows "blocked" text |
| Multiple devices | One row per endpoint, each with its own cursor, each device notified once |
| Logged out / shared PC | Login page unsubscribes the browser. Re-subscribe on next login re-points the row |
| Deactivated / role changed | Skipped via pacc. Role is read fresh from `users` every pass |
| Browser fully closed (not in background) | Nothing until the browser starts again. The push service holds it for TTL (set 1 h). Stated limit, not a bug |
| Lock screen | Shows bell title + message (job no., branch). See Open question 3 |

## Impact / Heads-up (area -> why -> how to check)
1. `helpers/live_notifications.php` collector -> run in CLI under a fake session, a static/global cache in any `ordesk_is_*` helper (`:114-130`) could leak one user's role to the next -> Grep `static \$` in helpers called by `ordesk_live_context` before building. Dum-E test 1 runs 2 different roles back to back. Fallback: one child process per user (`run_child` pattern, `tasks/ceo-approval-tickets/check.php:58`).
2. `pmmd-live-sw.js` scope/cache -> CloudPanel Varnish could serve an old SW, or cache `push_inbox.php` -> bump `?v=`, `no-store` headers, purge Varnish after upload.
3. `sidebar.php:3119` + `assets/ordesk-live-notifications.js` on every page -> a JS error would break the bell everywhere -> wrap all push code in feature checks plus try/catch. Check collapsed/mobile bell panel layout.
4. `login.php` and `sidebar.php` already have uncommitted edits (git status) -> the patch must apply on top of the current working copy, not HEAD.
5. `dashboard.php:2069-2090` PMMD in-tab notifications -> double alerts for PMMD users -> MVP item 10. Check that the PMMD toast still shows.

## Suggestions (bug-preventing, optional)
- The ES256 JWT needs raw 64-byte R||S, while `openssl_sign` returns DER. `applicationServerKey` = the 65-byte uncompressed point built from `openssl_pkey_get_details()['ec']` (x, y). Both get a unit test.
- Always send `TTL: 3600` and `Urgency: high`. Some push services reject requests without TTL.
- On XAMPP, curl may lack a CA bundle. Fail with a clear error_log line, never by disabling SSL verification.
- Generate VAPID keys once (`php push_worker.php --gen-keys`, which prints them) and never commit them.
- Cap `title`/`body` with `mb_substr` before insert so utf8mb4 does not overflow.

## UI preview
```
Desktop - bell panel (top of list, only while permission = default)
+--------------------------------------------------+
| Notifications                        3 need action|
| +----------------------------------------------+ |
| | Get alerts even when ORDESK is closed.       | |
| | [Turn on desktop notifications]   [Later]    | |
| +----------------------------------------------+ |
| * Payment needs correction   JOB-1023  [Fix]    |
+--------------------------------------------------+
OS notification (Windows):
+ ORDESK ------------------------------------------+
| Payment needs correction                         |
| JOB-1023 was declined by Billing. Correct ...    |
+--------------------------------------------------+
Mobile: same banner, full width, buttons wrap (no horizontal scroll).
```
**Better idea**:
1. **(Recommended)** Put a permanent "Desktop notifications: On/Off" switch in the bell panel footer as well, so blocked or "Later" users can find it again without hunting in Profile.
2. Reuse the existing Telegram bot (`helpers/telegram_adl.php`) for phone alerts. This avoids the iOS Home Screen limit, but needs chat linking per user.
3. Show a "Push active on this device" dot on the bell icon so users trust it works.

## Tests (Dum-E, max 3 scenarios; `tasks/push_notifications/check.php`, own fixture DB, dropped after)
1. **Worker tick with a stub sender:**
   - The first tick is baseline: silent rows, 0 sends.
   - A new actionable item gives 1 outbox row and 1 send per device. The next tick gives 0 sends.
   - A read item and a VIEW-only module item are not sent.
   - A deactivated user is skipped.
   - Two users with different roles run back to back without cross-leak, and `$_SESSION` is empty at the end.
   - A stub 410 response deletes the row.
2. **Endpoints:**
   - `push_subscribe.php` without a session returns 401. Without CSRF it returns 403.
   - Subscribe re-points an existing endpoint to the new user and sets the cursor to MAX.
   - `push_inbox.php` with a wrong auth returns 403. With the right auth it returns rows and advances the cursor, and the second call is empty.
   - `push_worker.php` via HTTP returns 404.
3. **VAPID:** the generated JWT verifies with `openssl_verify` after converting raw back to DER. Header/claims are aud = endpoint origin, exp <= 24 h, sub = mailto. A lock test confirms a second worker exits immediately.

## Live cron (CloudPanel > Cron Jobs, to confirm the path)
`* * * * * /usr/bin/php8.2 /home/ofjordesk/htdocs/ordesk.ocamposfinejewellery.com/push_worker.php >/dev/null 2>&1`
Rollback: delete the cron job, and push stops. The tables can stay (unused). Nothing else depends on them.

## Open questions
1. Live PHP CLI: what do `which php` and `php -v` return in CloudPanel SSH (or what does the cron PHP version dropdown offer)? Is the site root exactly `/home/ofjordesk/htdocs/ordesk.ocamposfinejewellery.com/`?
2. Where are `ORDESK_DB_*` set on live (PHP-FPM pool env, .htaccess, or edited `config/database.php`)? CLI cron does not see web server env. Without them the worker would connect as root with an empty password. The VAPID keys need the same answer. Recommended: a non-web file read by `ordesk_env` fallback.
3. Lock screen text: show the full bell title + message (job no., branch, amounts in text), or a generic "ORDESK: 1 item needs your action" that is only revealed on click? Default if no answer: full text, same as the bell.
4. Expectation check: on Windows, Chrome/Edge must stay running in the background (default "Continue running background apps" = on). If the browser is fully quit, alerts arrive when it opens again. Is that acceptable?
5. Is the site served over HTTPS with a valid padlock (required for push)?
