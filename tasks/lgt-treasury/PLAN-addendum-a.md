# PLAN: lgt-treasury ADDENDUM A (V2.1018) - LGT-form budget requests -> Accounting -> Cash Management

Source: `SPEC-lgt-treasury.md` sections "ADDENDUM A" + "ADDENDUM A - JOHN ANSWERS" (answers win) + "JOHN DECISIONS". APPROVED by John 2026-12-09 incl. schema V2.1018 + permissions; NetSuite control no. REQUIRED.
Author: Homer (plan), 2026-12-09. No code edited. Builds on uncommitted V2.1017 code (git status M) -> V2.1018 ZIP is a superset unless V2.1017 ships first.

## Scope rule (one definition, used everywhere)
"Treasury mode" request = `ceo_approvals` row with `budget_amount > 0`, a receiver row (sort_no>=2) department `ACCOUNTING`, and NO linked payment ticket (`ap_lgt_link($conn,$id)` null). Anything else = today's flow (plain Mark done; payment-ticket LGTs unchanged).
- Request status stays `APPROVED` the whole time; "Completed" stays derived by `ca_completed()` (all receiver rows DONE). No new ceo_approvals status.
- Accounting row Return = involved row `status='RETURN'` (fits varchar(6)), remark in `done_note` (max 500) + log. No LGT re-approve.
- Releases are added one at a time like `ap_add_release` (sum <= budget each add, max 5; form default = remaining amount, so #1 default = full budget). Auto-Complete when paid sum = budget (centavos compare, `ap_centavos`).
- Release status codes stay `SENT|RELEASED` (UI "Paid").

## Ownership (one agent per file)
- **Veronica (backend):** `migrations/V2_1018_lgt_direct_treasury.sql`, `helpers/accounting_payments.php`, `helpers/ceo_approvals.php`, `helpers/live_notifications.php`, the 4 check.php files.
- **Karen (UI):** `ceo_approvals.php`, `accounting_payments.php` (incl. POST branches), the two CSS files (`assets/ceo_approvals.css`, `assets/accounting_payments.css`) + `?v=` bump on same filenames. Read vault `rules/ui-global-overrides.md` first; prefix `.cea-*` / `.ap-page`; real buttons, no drawers, wrap.
- `sidebar.php`: NO change needed (see Heads-up 1). Order: T0-T5 (Veronica) -> T6-T8 (Karen) -> T9 checks.

---
## T0 (Veronica) Migration + guard. [schema: needs John approval -> APPROVED 2026-12-09]
- New `migrations/V2_1018_lgt_direct_treasury.sql` (MariaDB, re-runnable, no information_schema, no SELECTs):
  `ALTER TABLE acc_payment_releases ADD COLUMN IF NOT EXISTS ceo_approval_id INT NULL AFTER ticket_id;`
  `ALTER TABLE acc_payment_releases MODIFY ticket_id INT NULL;`
  `ALTER TABLE acc_payment_releases ADD UNIQUE KEY IF NOT EXISTS uq_apr_ca_no (ceo_approval_id, release_no);`
  Requires V2_1017 (table) imported first. Do NOT run SQL locally (local DB lacks the tables; packet rule).
- Guard `ap_releases_ca_ready($conn)` right after `ap_releases_ready` (`helpers/accounting_payments.php:439-445`): `ap_releases_ready($conn)` AND `SHOW COLUMNS FROM acc_payment_releases LIKE 'ceo_approval_id'` has a row. No static cache (same as `:439`).
- Check: `php -l`; grep shows no info_schema in the SQL file.

## T1 (Veronica) Ticket path stays ticket-only (`helpers/accounting_payments.php:284-362`)
- `ap_release_paid` (`:323-347`): add explicit reject when `$r['ticket_id']` is null ("Payment request not found.") before `ap_get` (today it fails only indirectly via `ap_get(null)`).
- `ap_releases`, `ap_add_release`, `ap_treasury_list`, `ap_get` rel_n (`:68`) already filter by `ticket_id=?` -> unchanged; LGT rows never leak into ticket sums.
- Check: existing accounting-payment-tickets release asserts still pass.

## T2 (Veronica) LGT treasury helpers (`helpers/ceo_approvals.php`, new block after `ca_mark_done` `:433-443`) [payment + permission: APPROVED 2026-12-09]
Reuse `ca_tx`, `ap_rows`, `ap_exec`, `ap_centavos`, `ap_amount`, `ca_log`. Each POST fn row-locks `ceo_approvals ... FOR UPDATE` first (pattern `ap_add_release` `:302-317`).
- `ca_treasury_mode($conn, $row)`: scope rule above + `ap_releases_ca_ready`.
- `ca_releases($conn, $id)`: `SELECT * FROM acc_payment_releases WHERE ceo_approval_id=? ORDER BY release_no` ([] when guard false).
- `ca_acc_can($row, $a)`: actor dept `ACCOUNTING` (or `is_admin` acting) + Accounting receiver row exists + `user_id != requester_id`.
- `ca_add_release($conn, $a, $id, $amount)`: treasury mode, status APPROVED, Accounting row `OPEN`, count < 5, `centavos(sum)+centavos(amt) <= centavos(budget_amount)`, amount > 0; INSERT `(ticket_id NULL, ceo_approval_id, release_no=n+1, amount, 'SENT', sent_by, NOW())`; log `SEND_TREASURY`/`ADD_RELEASE`.
- `ca_acc_return($conn, $a, $id, $remark)`: remark 3-500 chars; `UPDATE ceo_approval_involved SET status='RETURN', done_note=?, done_by=? WHERE approval_id=? AND department='ACCOUNTING' AND sort_no>=2 AND status='OPEN' AND NOT EXISTS (SELECT 1 FROM acc_payment_releases WHERE ceo_approval_id=?)` must hit 1 row else "Return is no longer possible: a release was already sent." ; log `ACC_RETURN`.
- `ca_acc_resubmit($conn, $a, $id, $in, $upload)`: requester section (`ca_is_requester_section`), status APPROVED, Accounting row `RETURN`. Force `$in['involved_1']/['involved_2']` from current rows before `ca_clean_input` (receivers not editable here). UPDATE fields exactly as `ca_resubmit` `:383-389` but `WHERE id=? AND status='APPROVED'` (no status change); set Accounting row `status='OPEN', done_note=NULL, done_by=NULL` where `status='RETURN'`; budget must stay > 0 (else "Budget is required while Accounting is handling this request."); file unlink after commit as `:396`; log `ACC_RESUBMIT`.
- `ca_release_paid($conn, $apActor, $releaseId, $ctrl)`: `is_cash` or `is_admin` (ap_actor, so call from accounting_payments.php); ctrl trimmed, control chars stripped, 1-80 chars REQUIRED (copy `:326-327`); user != requester; lock CA row, request APPROVED; `UPDATE ... SET status='RELEASED', released_by, released_at=CURDATE(), release_ref WHERE id=? AND ceo_approval_id=? AND status='SENT'` = 1 row; if paid sum == budget: `UPDATE ceo_approval_involved SET status='DONE', done_by=?, done_note='Paid via Cash Management', done_at=NOW() WHERE approval_id=? AND sort_no>=2 AND department IN ('ACCOUNTING','CASH MANAGEMENT') AND status='OPEN'` (A4: CM receiver row closes too), log `COMPLETE`. Returns 'DONE'|'SENT'.
- `ca_treasury_list($conn, $apActor)`: staff/CEO/cash/admin only (same gate as `ap_treasury_list` `:351`); CA rows that have releases (any SENT, or all paid), newest 500, each with `releases`, `payee`, `approval_no`, `budget_amount`.
- Check: scenario asserts in T9.

## T3 (Veronica) Existing rules respect treasury mode (`helpers/ceo_approvals.php`)
- `ca_get` (`:148-151`): attach `rel_n` (COUNT by ceo_approval_id) when guard true, like `ap_get` `:68`.
- `ca_can_revise` (`:427-431`): also false when `!empty($row['rel_n'])` (RETURN row already blocks via "not OPEN").
- `ca_revise` SQL (`:420`): add `AND NOT EXISTS (SELECT 1 FROM acc_payment_releases WHERE ceo_approval_id=?)` only when guard true (bind extra `i`).
- `ca_mark_done` (`:433-443`): if `ca_treasury_mode` and actor dept in (`ACCOUNTING`,`CASH MANAGEMENT`) -> throw "This request is paid through Cash Management." (no plain Done).
- `ca_bulk_delete` (`:361-365`): when guard true, `DELETE FROM acc_payment_releases WHERE ceo_approval_id IN (...)` inside the same tx. **[delete: needs John approval]** (default: yes, else orphan rows show in Cash Management with no request).
- `ca_counts` TO_ACT (`:494`) / `ca_to_act` (`:478`): unchanged (RETURN rows already drop out because they are not OPEN).

## T4 (Veronica) Live notifications (`helpers/live_notifications.php:965-977` and CEO block `:991-1025`)
- Keep ticket queries as is (JOIN on ticket already excludes LGT rows). Add parallel LGT queries: CM/admin "LGT-xxx release #n (PHP ..) is ready to pay" -> `accounting_payments.php?mode=treasury`; Accounting/admin "release #n paid" + "complete" -> `ceo_approvals.php?mode=view&id=`. Use `ca_display_no` for the number; distinct key prefix ("L"+rid) so ids never collide with ticket items.
- Requester section: item when its request has an Accounting row `RETURN` ("Accounting returned LGT-xxx: <remark>", action "Update Request"). Escape via existing `ordesk_live_add` path.
- Check: `php -l`; check.php asserts the 3 SQL strings exist.

## T5 (Veronica) Checkpoint B1: `php -l` on Veronica files + 4 check scripts once.

## T6 (Karen) `ceo_approvals.php` POST (`:110-149`)
- New branches `acc_send` (amount -> `ca_add_release`), `acc_return` (remark -> `ca_acc_return`), `acc_resubmit` (form_token like `:112-118` -> `ca_acc_resubmit`). Flash: "Release sent to Cash Management." / "Returned to the requesting department." / "Request sent back to Accounting." `csrf_field()` on every form.

## T7 (Karen) `ceo_approvals.php` view (`:368-389`, `:415-445`, `:472-495`)
- Progress strip (read-only, all viewers, treasury mode, status APPROVED) inside `ap-ctx` after `:383`: Approved -> Accounting (Open/Returned) -> Cash Management (n of m paid, PHP paid / budget) -> Complete. `:387` next-step text for treasury mode.
- Replace "Your department's part" card (`:472-482`) for treasury mode + Accounting actor: [Return] form (remark required) only while no release; [Send to Cash Management] amount input default = remaining (budget - sum), shown while sum < budget and n < 5; releases table (#, amount, sent, paid date, control no.). CM receiver sees no Mark done (status text only).
- Requester fix card: when `$mine` and Accounting row `RETURN`, reuse the "Update and resubmit" card (`:484-495`) with `action=acc_resubmit`, button "Send back to Accounting", remark alert from `done_note`; receiver pickers hidden/disabled in this mode.
- `cax_involved` chip label for `RETURN` = "Returned".

## T8 (Karen) `accounting_payments.php` Cash Management tab (`:126-127`, `:418-442`, POST `:80-90`)
- `$lgtRows = ca_treasury_list($conn, $actor)` when `ap_releases_ca_ready`. Second table "LGT requests" (LGT no. link, payee, requesting dept, budget, releases) with inline per-SENT-release form: control no. input (required, maxlength 80) + [Mark paid] -> POST `ca_release_paid` -> `ca_release_paid(...)`. No Return. Empty state when none.
- CSS in both files page-prefixed; tables become cards on mobile (existing `data-label` pattern).

## T9 (Veronica) Checks, extend never weaken
- `tasks/ceo-approval-tickets/check.php`: scenario budget 80,000 -> LGT approve -> Accounting `ca_add_release` 50,000 -> CM `ca_release_paid` with ctrl -> `ca_add_release` 30,000 -> paid -> Accounting row DONE + `ca_completed()` true; `ca_add_release` 1.00 after full -> exception; empty ctrl -> exception; 81-char ctrl -> exception; Return before send -> row RETURN, `ca_acc_resubmit` -> row OPEN + status still APPROVED; Return after send -> exception; `ca_mark_done` by Accounting in treasury mode -> exception; `ca_can_revise` false after a release; no-budget request -> plain `ca_mark_done` works.
- `tasks/accounting-payment-tickets/check.php`: `ap_release_paid` on an LGT release id -> exception; ticket sums ignore LGT rows.
- `tasks/accounting-payment-lgt/check.php`: payment-linked LGT with budget never enters treasury mode (`ca_treasury_mode` false).
- `tasks/lgt-bulk-delete/check.php`: bulk delete removes that request's releases (if T3 delete approved).
- Fixture DB: add V2_1018 SQL after V2_1017 if the scripts build from migration files (confirm in build).
- Checkpoint B2: one `php -l` batch on all changed PHP + the 4 check scripts once; then `dume`. UI render per UI patch gate (desktop + mobile, LGT view + CM tab).

## Impact / Heads-up
1. Sidebar badges -> `sidebar.php:2959` CM badge counts ALL `status='SENT'` releases (LGT rows included automatically = correct); `:2058` Accounting LGT badge counts OPEN Accounting rows, so a request waiting on CM keeps Accounting's badge until complete -> not fixed (Later). Check both after build.
2. live_notifications -> ticket release queries `:968/:972/:974` JOIN tickets, so LGT releases are silent until T4 adds parallel queries -> T4.
3. ca_can_act / ca_completed / ca_to_act -> RETURN row is neither OPEN nor DONE: drops out of to-act/counts (wanted) and blocks completion (wanted); `ca_dash_model` / `cax_involved` must label RETURN -> T7 + grep `ca_dash_model` status buckets in build.
4. ca_revise rule -> must block once a release exists or the requester could RETURNED->edit budget after money moved -> T3.
5. Bulk delete -> without T3 delete, orphan LGT releases stay in CM tab/badge -> needs John approval.
6. Admin effective role -> `ca_actor` reads session department (acting user), `ap_actor.is_admin` lets System Admin mark paid for testing; `ca_real_admin` only for delete. Test direct admin + acting as Accounting/CM user.

## Later (not now)
- Accounting badge/to-act excluding "fully sent, waiting on CM" rows: cosmetic, 3 SQL spots.
- Edit/cancel a SENT release: not requested.
- Paging on CM LGT list past 500: volume is small.

## Open questions
- T3 bulk delete of LGT releases: default yes (needs John approval: delete).
