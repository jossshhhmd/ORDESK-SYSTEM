# PLAN: Background Web Push notifications (MVP)

Spec: `tasks/push_notifications/SPEC-push-notifications.md` (APPROVED by John 2026-12-10).
Author: Homer (plan only, no code). Builders: Veronica (backend), Karen (UI), Dum-E (tests).

## John's decisions that OVERRIDE the spec text (build these, not the spec wording)
- Lock screen = FULL bell title + message.
- Alerts must arrive with the window closed (Chrome/Edge background mode). Push `TTL: 86400` (not 3600) + `Urgency: high`, so alerts queued while the browser was quit / PC off show on wake.
- Live = HTTPS, PHP 8.2. Cron line uses placeholders (John fetches the real CLI path + site root before deploy).
- Schema OK, but nothing existing may break. Default-on for all users, only `actionable && !is_read` items. No edits to the ~22 module write paths.
- Approved UI (build as-is): Artifact canvas https://claude.ai/artifact/1suV4FSjq1nUhgikq72pWe. **Karen must read `project/Main.dc.html`, `Toast.dc.html`, `States.dc.html` (read_artifact) before T7.**
  - Blue banner inside the bell panel: "Get alerts even when ORDESK is closed" + buttons "Turn on alerts" / "Not now". "Not now" hides it **once per browser** (localStorage, no 7-day timer).
  - Tool-row chip "Desktop alerts: On" (teal, reuse the existing `.ordesk-live-tool.is-on`) + "Turn off".
  - Blocked-state help text. Logout turns alerts off on that browser (shared PC).
- Push only to the real logged-in user. Never to an admin "acting as" someone. Admin impersonation must never create or re-point a subscription.

## (a) Flagged risk: per-process caches in the worker loop. RESULT: safe in ONE process. No child-process fallback needed.
I grepped `static $` and `$GLOBALS[...cache]` across `helpers/`:
- Every `ordesk_is_*` helper (`helpers/access.php:51-340`) and `ordesk_live_context` (`helpers/live_notifications.php:102-131`) reads `$_SESSION` fresh on each call. None of them cache anything.
- The only per-user cache is `$GLOBALS['ordesk_module_access_cache']` (`access.php:437-468`). It is keyed by user_id, so it does not leak between users, but it goes stale during a 55 s run. **Fix:** call `ordesk_access_invalidate_cache()` (`access.php:427`, no argument) before each user. This mirrors `tasks/ceo-approval-tickets/check.php:53-57`.
- The other statics (`live_notifications.php:22,35,63`, `access.php:404`, `personnel_access.php:4-69`, `barcode_feedback.php:55-131`, `charges_monitoring.php:284`, `audit_calendar*.php`, `branch_records.php:55`) are keyed by schema, connection or global config. None depends on the user.
- CLI traps the worker MUST respect:
  1. `pacc_enforce` (`personnel_access.php:67-78`) is a no-op without an active session, but **throws `PERSONNEL_ACCESS_REVOKED` in CLI if a session is active** (personnel_epochs unset). So the worker and check.php never call `session_start()`. Eligibility is checked explicitly with `pacc_eligible(pacc_state())`.
  2. `ordesk_is_card_special_approver` (`access.php:239`) uses `global $conn`, so the worker must `require config/database.php` at **file scope**, not inside a function.
  3. `bfi_review_context` (`barcode_feedback.php:183`) returns null without an active session. If the collector path reaches it (via `bfi_attention`, `live_notifications.php:657`), barcode-feedback *review* items are missing from pushes. That is a parity gap, not a leak. Dum-E scenario 1 checks it. If they are missing, it is a known gap listed in Later, not a code change in barcode_feedback.

## (b) Working copy is AHEAD of HEAD: patch ON TOP, never over
Uncommitted (git status M): `login.php`, `sidebar.php`, `dashboard.php`, `profile.php`, `helpers/access.php`, `helpers/live_notifications.php`, `jobs_ticketing.php`, `telegram_pmmd_setup.php`, `helpers/live_notifications.php`. Every edit uses Edit on the current file (re-Grep anchors first; line numbers below are from 2026-12-10 and may shift). The ZIP will carry those pending edits too. **Heads-up for John:** V2.1023-1027 are reported live, so confirm the ZIP copies of these files equal live.

## (c)/(d) Assets, versions, Varnish
- Overwrite the same filenames and bump `?v=` to the patch version: `assets/ordesk-live-notifications.js?v=` (`sidebar.php:3143`) and `.css?v=` (`sidebar.php:3118`). No copies.
- One SW URL everywhere: `pmmd-live-sw.js?v=<patch>`, registered with `{updateViaCache:'none'}` at all 3 sites (dashboard.php:2008, profile.php:560, the new JS). Different URLs would flip the registration on every navigation.
- `push_inbox.php` and `push_subscribe.php` send `Cache-Control: no-store, private` and are POST-only, so Varnish does not cache them.
- John's step after upload: purge Varnish, and in CloudPanel Varnish settings add an exclude for `pmmd-live-sw.js` and `push_inbox.php`. There is no server config in the repo, so this is documented only.

## (e) Secrets / CLI env (no change to `ordesk_env`, which runs on every request)
- New git-ignored file `private_storage/ordesk_push_secrets.php` (already ignored by `.gitignore` `private_storage/**`). It contains `<?php return ['VAPID_PUBLIC'=>..,'VAPID_PRIVATE_PEM'=>..,'VAPID_SUBJECT'=>'mailto:..','ORDESK_DB_HOST'=>..,...];`. Because it is a PHP file that only returns an array, fetching it over HTTP shows nothing, even though Nginx ignores `.htaccess`.
- `ordesk_push_config()` in the helper reads it (static cache). Web side: only `VAPID_PUBLIC` (for `data-push-key`). Worker: before `require config/database.php`, `putenv()` any `ORDESK_DB_*` keys present in it.
- If the file is missing, push is fully disabled: no `data-push-key`, so no banner, and the worker exits 0. Nothing else changes.
- John's steps: run `php push_worker.php --gen-keys` once locally and once on live. It prints the file content. Paste it into the file, add the DB creds only if live keeps them in the FPM env, and never commit the file.

## (f) Migration: `tasks/push_notifications/push_notifications.sql`
Two clean `CREATE TABLE IF NOT EXISTS` statements, copied exactly from the spec (lines 27-54). No information_schema, no verification queries. **needs John approval to import** (approved in principle 2026-12-10; the import is John's step).

## (h) Patch version
V2.1027 is already used (NEXT.md: Billing-Already-Approved, deployed), so this is **V2.1028**. Re-check NEXT.md + patch-history right before naming the ZIP.

---
## Tasks (ordered; checkpoint after T4 and after T8)

### T1 [backend/veronica] Migration SQL + schema ensure. needs John approval (schema)
- Files: new `tasks/push_notifications/push_notifications.sql`; new `helpers/push_notifications.php` (`ordesk_push_ensure_schema($conn)`, static-guarded, same pattern as `helpers/live_notifications.php:61-77`).
- Check: `php -l`. The SQL runs twice on the scratch DB with no error.

### T2 [backend/veronica] Helper core in `helpers/push_notifications.php` (new file)
- `ordesk_push_config()` (see e). `ordesk_push_vapid_keys_generate()` (openssl EC prime256v1 → raw 65-byte public key from `openssl_pkey_get_details()['ec']` x,y, base64url).
- `ordesk_push_vapid_jwt($endpoint)`: ES256 via `openssl_sign` with DER→raw R||S (left-pad each to 32 bytes). aud = scheme+host of the endpoint, exp = now+12h, sub = mailto.
- `ordesk_push_send($sub)`: curl POST, empty body, headers `TTL: 86400`, `Urgency: high`, `Authorization: vapid t=..,k=..`. 201/200 = ok (fail_count=0, last_ok_at). 404/410 = DELETE the row. Other = fail_count++. A curl CA error goes to error_log; never disable SSL verify. Timeout 10 s.
- `ordesk_push_subscribe($conn,$userId,$endpoint,$p256dh,$auth,$ua)`: upsert by `hash('sha256',$endpoint)`. When the row's user_id changes or the row is new, set `last_outbox_id = MAX(outbox.id)` for the new user. Same user = keep the cursor. `ordesk_push_unsubscribe($conn,$endpoint)`.
- Check: `php -l`. Dum-E scenario 3 (JWT verifies).

### T3 [backend/veronica] Shared snapshot helper (no duplicate logic)
- File: `helpers/live_notifications.php`, append after `ordesk_collect_live_notifications` (fn starts :301; Grep the end).
- Add `ordesk_live_user_snapshot($conn)`: the stock-viewer guard (copy of the condition in root `live_notifications.php:93-94`; return empty items) + collector + `ordesk_filter_notification_snapshot_for_access`, wrapped in try/catch like `live_notifications.php:54-64`.
- The bell endpoint (`live_notifications.php`) stays untouched in the MVP. Switching it is Later.
- Check: `php -l`. Under the same actor, the helper output equals the endpoint snapshot (Dum-E 1).

### T4 [backend/veronica] Worker: `ordesk_push_tick($conn,$sender,$fullSweep)` + new `push_worker.php`
- Tick (in helper): users with ≥1 subscription → load the `users` row → skip if `!pacc_eligible(pacc_state($conn,$id))` or role STOCK_CONTROL_VIEWER → `$_SESSION = [7 login keys exactly as login.php:106-113]` (NO `ordesk_admin_actor*`, NO `personnel_epochs`) → `ordesk_access_invalidate_cache()` → `ordesk_live_user_snapshot` → keep `actionable && empty(is_read)` → `INSERT IGNORE` outbox (`mb_substr` title 190 / body 500 / url 500). If the user had zero outbox rows before this pass, insert with `silent=1` and send nothing (baseline). If there are new non-silent rows → `$sender($sub)` once per subscription. `$_SESSION = []` after every user (in `finally`).
- `push_worker.php`: line 1 `if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }`. `--gen-keys` prints the secrets template. Missing config → exit 0. putenv the DB keys, then `require config/database.php` at file scope (global $conn), `require helpers/push_notifications.php` + `helpers/live_notifications.php` + `helpers/personnel_access.php`. Non-blocking `flock` on `sys_get_temp_dir().'/ordesk_push_worker.lock'`; if busy → exit 0. Loop ≤55 s: tick 1 = full sweep. Later ticks every 5 s only when `ordesk_live_module_revisions($conn, all)` (`helpers/live_notifications.php:256`) changed. error_log when a tick takes more than 3 s. Prune outbox rows older than 30 days once per run.
- Check: `php -l`. Dum-E 1 + lock test (3).

**Checkpoint A (after T1-T4):** `php -l` on all 3 PHP files, then Dum-E scenarios 1 and 3 pass. STOP on failure.

### T5 [backend/veronica] `push_subscribe.php` + `push_inbox.php` (new)
- subscribe: bootstrap + session like other POST endpoints, `verify_csrf_token`, POST only. 401 if no `user_id`. **403 if `ordesk_admin_actor_snapshot()` (`admin_user_control.php:89`) is non-empty** (acting-as, so this browser is never re-pointed to the target user). `user_id` comes from the session only. Actions `subscribe` / `unsubscribe`. JSON reply, `Cache-Control: no-store, private`.
- inbox: no session. POST JSON `{endpoint, auth}`. Row by endpoint_hash + `hash_equals(auth_key)`, else 403 with an empty body. Return ≤5 non-silent rows `id > last_outbox_id` for that row's user, then advance the cursor. `no-store`.
- Check: `php -l`. Dum-E 2.

### T6 [backend/veronica] SW push handler: `pmmd-live-sw.js` (34 lines; add after install/activate, keep `notificationclick` :12-34 as is)
- `push` → `event.waitUntil`: getSubscription → POST `push_inbox.php` (`cache:'no-store'`) → `showNotification(title,{body, tag:event_key, data:{url}})` per row. If there are 0 rows or the fetch fails → one fallback "You have new ORDESK items" with url `dashboard.php` and **fixed tag `ordesk-push-fallback`**, so a wake-up burst collapses into one.
- Check: `node --check pmmd-live-sw.js` if node exists, else a careful read.

### T7 [UI/karen] Opt-in UI + markup (read the 3 artifact files first)
- `sidebar.php:3119`: add `data-push-key="<?php echo sb_h($pushKey); ?>"` and `data-push-sw="pmmd-live-sw.js?v=<patch>"`. `$pushKey` = '' when `$workspaceActor` (`sidebar.php:1995`) is non-empty or the config is missing. `sidebar.php:3130-3132` tool row: add the chip button `data-live-push` (hidden by default). Bump `?v=` at :3118 and :3143.
- `assets/ordesk-live-notifications.js` (near the sound toggle :740-748): every push branch is guarded by `'serviceWorker' in navigator && 'PushManager' in window && isSecureContext && key`, all inside try/catch so the bell never breaks.
  - granted + no `ordeskPushOff` flag → silent subscribe + POST `push_subscribe.php` (csrf from `data-csrf`, same as :699).
  - default + no `ordeskPushBannerDismissed` → banner. "Not now" sets the flag (once per browser).
  - denied → muted blocked help text.
  - Chip "Desktop alerts: On" (`.ordesk-live-tool.is-on`) + "Turn off" → unsubscribe + POST unsubscribe + set `ordeskPushOff`. Turning on again clears the flag.
- `assets/ordesk-live-notifications.css`: banner styles only, prefixed under `.ordesk-live-panel`. Read vault `rules/ui-global-overrides.md` first (button `!important` rules). Buttons wrap on mobile, no horizontal scroll.
- Check: render the bell panel desktop + mobile (vault `tools/ui-render/`) for default / on / blocked states, compare to the artifact, then delete the shots.

### T8 [UI/karen] Logout = alerts off + dashboard duplicate + SW URL unify
- `logout.php:6` → `Location: login.php?signed_out=1`. `login.php` (before `</body>` :648, logged-out branch only): when `signed_out=1`, a ≤8-line script does `navigator.serviceWorker.getRegistration()` → `pushManager.getSubscription()` → `unsubscribe()`. Tied to explicit logout only: the session cookie has lifetime 0, so every browser restart also lands on login and must NOT kill alerts. The server row dies on the next 410.
- `dashboard.php:2008` and `profile.php:560`: register the same `pmmd-live-sw.js?v=<patch>` + `{updateViaCache:'none'}`. `dashboard.php:2069-2090`: skip `showNotification` when `registration.pushManager.getSubscription()` is non-null. Keep the toast.
- Check: `php -l login.php logout.php dashboard.php profile.php`. Manual: logout → login page → subscription gone. A PMMD toast still shows.

**Checkpoint B (after T5-T8):** one `php -l` batch on all changed PHP + one `check.php` run. Then the UI render gate.

### T9 [test/dume] `tasks/push_notifications/check.php`: own fixture DB, dropped after, NO `session_start`, stub sender
1. **Worker tick:** baseline = silent rows, 0 sends. A new actionable item → 1 row + 1 send per device. The next tick sends 0. A read item, a VIEW-level item and a deactivated user (pacc) → nothing. Two users with different roles back to back → no cross-leak, `$_SESSION === []` at the end. Stub 410 → row deleted. A barcode-feedback review item → report whether it appears (gap check, risk a.3). Parity: `ordesk_live_user_snapshot` = bell snapshot for the same actor.
2. **Endpoints over HTTP:** subscribe without session → 401, without CSRF → 403, acting-as session → 403. Re-subscribe re-points to the new user with cursor = MAX. Inbox wrong auth → 403 with empty body. Right auth → rows + cursor advances, the 2nd call is empty. `push_worker.php` via HTTP → 404.
3. **VAPID + lock:** JWT verifies with `openssl_verify` (raw→DER). aud/exp≤24h/sub are correct. A second worker started while the first holds the lock exits immediately.

### Live steps for John (after the ZIP, not done by agents)
1. Import `push_notifications.sql`. 2. Create `private_storage/ordesk_push_secrets.php` from `--gen-keys`. 3. CloudPanel Cron: `* * * * * <PHP82_CLI e.g. /usr/bin/php8.2> <SITE_ROOT e.g. /home/ofjordesk/htdocs/ordesk.ocamposfinejewellery.com>/push_worker.php >/dev/null 2>&1`. 4. Purge Varnish + exclude the SW/inbox. Rollback = delete the cron job.

## Impact / Heads-up (vault rules/impact-heads-up.md)
1. Bell JS on every page (`sidebar.php:3119/3143`, `assets/ordesk-live-notifications.js`) → one JS error kills the bell everywhere → feature checks + try/catch, render collapsed/mobile. **Not checked yet** (Karen T7).
2. Admin Access acting-as (`sidebar.php:1995`, `admin_user_control.php:89`) → could subscribe the browser as the target user → 2 gates (no key + server 403). **Checked** (helper and usage found). Dum-E 2 tests it.
3. SW shared with PMMD dashboard/profile (`dashboard.php:2008,2069-2090`, `profile.php:560`) → URL flip or double alerts → one URL + skip-when-subscribed. **Checked** (3 registration sites found, no others in the grep).
4. Collector under CLI (`helpers/access.php` caches, `pacc_enforce`, `bfi_review_context`) → user leak or missing items → see (a). **Checked:** no leak. Barcode-review parity is **not checked** (Dum-E 1).
5. Uncommitted edits in 6 touched files + Varnish → overwrite pending work, stale SW live → edit the working copy, bump `?v=`, purge. **Checked** (git status).

## Later (not in MVP)
- Switch the bell endpoint `live_notifications.php:54-65,93-109` to `ordesk_live_user_snapshot`. Saves the duplicate guard, but touches the live bell; do it after push is proven.
- RFC 8291 payload encryption (drops push_inbox), iOS manifest, per-module mute, module→role skip map, instant push from write paths, admin subscription list. All per spec "Later".
- Barcode-feedback review items in push if Dum-E finds the gap (needs a session-free `bfi_review_context`).

## Open questions (real ones only)
1. Live DB creds: are `ORDESK_DB_*` in the PHP-FPM env, or is `config/database.php` edited on live? This decides whether the secrets file needs the DB keys (the worker supports both).
