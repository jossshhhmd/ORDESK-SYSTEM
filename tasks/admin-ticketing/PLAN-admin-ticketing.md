# PLAN: Admin Ticketing v1 (Approval + Booking)

Status: PLAN (Homer, 2026-12-07). Source: `SPEC-admin-ticketing.md` rev 2, approved by John 2026-12-07 (schema: 6 tables incl. `adl_branch_assignments`; module key `ADMIN_TICKETS`; `adl_branch_setup.php`; jsPDF vendor file).
Answers folded in: (1) the Ocampo's branch list from `users.branch` is complete; Silverworks branches are added later through the setup page. (2) Only System Admin edits ADL assignments. (3) When a branch changes ADL, its PENDING_ADL tickets move to the new ADL (logged `ADL_REASSIGN`).
Build = Session B (Veronica + Karen, then Dum-E). No commit/deploy. The migration is imported by John; the code is gated by `adt_ready()` until then.

## Decisions (smallest complete version)
- **One helper file** `helpers/admin_tickets.php`, prefix `adt_`. It reuses the Accounting helpers exactly as `helpers/ceo_approvals.php:30` does: `ap_rows`, `ap_exec`, `ap_tx` (unlinks saved paths on failure = no orphan files), `ap_store_files` (accounting_payments.php:158), `ap_form_token*` (:505-526). No copies.
- **Visibility key**: `adt_scope_match($row,$a)` = `requester_type='BRANCH'` -> `requester_branch === actor branch`; HO -> `requester_department === actor department`. The ticket already snapshots requester_type, so `ca_section_key` (ceo_approvals.php:62) is **not moved**: moving it touches 3 LGT callers + the LGT check for no gain. (Spec assumption 3, "correct me": this is the correction. Same result for Retail/branch; STOCK MANAGEMENT is department-equal.)
- **No catalog entry** for `ADMIN_TICKETS` (same as CEO_APPROVALS, sidebar.php:2049 comment): an always-on rule in `ordesk_module_access_level`, so Custom Access users never lose it.
- **Sidebar link goes inside the existing `$sb_cea_html` buffer** (sidebar.php:2048-2064). It is already echoed in all 14 role branches (:2069 ... :2815), so no role branch is edited.
- **Migration file**: `migrations/V2_1013_admin_tickets.sql` (last one is V2_1012_user_credential_vault.sql; confirm V2.1013 is still free in the vault patch-history before naming the ZIP). Idempotent: `CREATE TABLE IF NOT EXISTS` x6 + `INSERT IGNORE INTO admin_ticket_seq (id,last_no) VALUES (1,0)`. No ALTER, no information_schema, no verification queries (vault rule clean-migration-sql).

---

## Veronica (backend)

### T1. Migration SQL  [needs John approval: schema; approved 12-07, John imports]
- File: NEW `migrations/V2_1013_admin_tickets.sql`, shape copied from `migrations/V2_970_ceo_approvals.sql:1-63`.
- Tables (columns as in SPEC :95-100): `admin_tickets` (ticket_no VARCHAR(20) NULL UNIQUE; status VARCHAR(16); indexes (status,updated_at), (adl_user_id,status), (requester_department,requester_branch,status)), `admin_ticket_items`, `admin_ticket_files` (UNIQUE (item_id,kind)), `admin_ticket_logs` (= ceo_approval_logs shape with ticket_id/ticket_no), `admin_ticket_seq`, `adl_branch_assignments` (branch_code VARCHAR(20) PK, adl_user_id INT NOT NULL, updated_by INT NULL, updated_at TIMESTAMP, INDEX(adl_user_id)).
- Check: import twice into the check.php fixture DB (T9), with no error the second time.

### T2. Helper core: ready, actor, permission, numbering, log
- File: NEW `helpers/admin_tickets.php` (doc-block API at the top, like ceo_approvals.php:1-29).
- Functions: `adt_ready` (6 tables, static cache, like ceo_approvals.php:35-43), `adt_actor` (copy the shape of ca_actor :103-121 plus `is_branch` = `ordesk_is_branch_user()` access.php:205, `is_adl` = `ordesk_is_adl_team()` :289, `is_admin_office` = `ordesk_is_admin_office_team()` :283, `is_admin`, `is_admin_mode`), `adt_statuses`, `adt_get` (+items +files), `adt_logs`, `adt_can_view`, `adt_can_adl`, `adt_can_admin`, `adt_can_edit`, `adt_next_no` ('ADT-%04d', like :184-189), `adt_log` (like :191-199, admin-mode note kept), `adt_tx` (like :210-216 with the text "The admin ticket could not be saved. Please try again."), `adt_adl_for_branch($conn,$branch)` -> int|null (only an ACTIVE user counts).
- Rules: Draft = creator only. ADL decide = `adl_user_id === me` and PENDING_ADL. Admin decide = admin office team and PENDING_ADMIN. `is_admin` and `is_admin_mode` never decide (note: this differs from LGT `ca_can_decide` :158, which lets System Admin decide; the spec wins here).
- Check: T9 scenario 3.

### T3. Helper actions: draft, send, decide, resend, cancel, delete draft
- File: `helpers/admin_tickets.php`.
- `adt_clean_input($type,$in,$a)`: Approval 1-10 items, name 2-150, amount > 0 with the peso regex from ceo_approvals.php:249-251 (call the same pattern, do not retype it differently); Booking contact 2-100, number `^[0-9+\- ]{7,20}$`, drop pin `https://` + `filter_var` URL, pickup required only for branch (forced NULL for HO). Name/department/branch from the session only.
- Files: per item, build a one-file `$upload` array from `$_FILES['items']` and call `ap_store_files($u, true, 'ITEM_PHOTO'|'RECEIPT', 1, 'admin_tickets', ['jpg','jpeg','pdf'])`; pass every saved path to `adt_tx` so a failure unlinks them. On resend, a replaced file is unlinked after commit.
- `adt_save_draft`, `adt_send` (assigns the number, snapshots requester_type/branch, resolves the ADL for Branch + Approval; refuses with "Your branch has no ADL assigned yet. Ask System Admin."), `adt_decide($action)` (ADL_APPROVE, ADL_REVISION, ADMIN_APPROVE, ADMIN_REVISION, ADMIN_REJECT, BOOKED with tracking 3-60), `adt_resend` (routing by `revision_by`: ADL -> PENDING_ADL, ADMIN -> PENDING_ADMIN), `adt_cancel`, `adt_delete_draft` (rows + files). Every transition = `UPDATE ... WHERE id=? AND status=?` must affect exactly 1 row, else "This ticket was already updated. Refresh the page." Remarks 3-2000 where required. Snapshot `adl_name/adl_at`, `admin_name/admin_at`.
- `adt_list($conn,$a,$mode,$f)` for mine/adl/queue (queue excludes DRAFT), `adt_counts`.
- Empty-POST guard: `$_SERVER['CONTENT_LENGTH']` > 0 and `$_POST` empty -> "Upload too large. Send fewer or smaller files."
- Check: T9 scenarios 1-2.

### T4. ADL assignment helpers (setup page backend)
- File: `helpers/admin_tickets.php`.
- `adt_branch_options($conn)`: distinct `users.branch` of active RETAIL accounts + every branch already in `adl_branch_assignments` (no hard-coded list; Silverworks appears when its accounts exist or is assigned later).
- `adt_adl_users($conn)`: STAFF/MANAGER, department ADL, ACTIVE (+ flag INACTIVE users who still own branches).
- `adt_save_assignments($conn,$a,$adlUserId,array $branches)`: System Admin only (`ordesk_is_admin()` and NOT acting mode); one transaction: delete that ADL's set, upsert the new set (`INSERT ... ON DUPLICATE KEY UPDATE adl_user_id=...` moves a branch from its old owner), then `UPDATE admin_tickets SET adl_user_id=? WHERE status='PENDING_ADL' AND requester_branch IN (...)`, one `adt_log` ADL_REASSIGN row per moved ticket + one ADL_ASSIGN summary row (ticket_id 0).
- Check: T9 scenario 1 (reassign moves PENDING_ADL, leaves approved history).

### T5. Access + notification permission map  [needs John approval: permission; approved 12-07]
- File: `helpers/access.php`.
- After :659-663 add the same always-on block for `ADMIN_TICKETS`: logged in -> `ordesk_is_admin() ? "VIEW" : "MANAGE"`.
- :770 add `"ADMIN_TICKETS" => "ADMIN_TICKETS",` to `ordesk_notification_permission_module`.
- Check: php -l; T9 scenario 3 asserts a Custom Access user (module rows present) still gets MANAGE.

### T6. Page controller + file endpoint
- Files: NEW `admin_tickets.php` (POST/route part only; Karen does the HTML below it), NEW `admin_ticket_file.php` (mirror `ceo_approval_file.php`: realpath inside `private_storage/admin_tickets`, `adt_can_view`, else `ordesk_forbidden()` access.php:831; inline for JPEG, attachment for PDF, `X-Content-Type-Options: nosniff`).
- Controller = the ceo_approvals.php:3-19 bootstrap + `require_csrf_for_post()` + `ap_form_token_use/done` (:110-126 pattern) for Save draft/Send/Resend; modes new|mine|adl|queue|view (:102-106 pattern): System Admin and ADL-only accounts cannot open `new`; non-admin-office cannot open `queue` (System Admin may, read-only); `adl` only for ADL. Default tab: admin office -> queue, ADL -> adl, else mine. PRG redirects with flash messages.
- Check: php -l; T9 scenario 3 (file endpoint refuses Branch B).

### T7. Live notifications (bell)
- Files: `helpers/live_notifications.php` :196 (add `ADMIN_TICKETS` to the module list), :281 (table map `"ADMIN_TICKETS" => ["admin_tickets" => ["id","status","updated_at","adl_user_id"]]`), new source block after the CEO block (:966-1008). Local display/label copies per the :969 note (do not require helpers/admin_tickets.php there). Three queries, each bound by parameters: ADL -> `status='PENDING_ADL' AND adl_user_id=?` (me only); admin office -> `status='PENDING_ADMIN'`; requester scope -> branch or department match AND status IN (ADL-approved = PENDING_ADMIN with adl_at set, FOR_REVISION, APPROVED, BOOKED, REJECTED, CANCELLED) AND updated_at within 7 days. Messages include remarks / Tracking #.
- `assets/ordesk-live-notifications.js` :87 (`"admin_tickets.php": ["ADMIN_TICKETS"]`), :431 (`ADMIN_TICKETS: "a[href^='admin_tickets.php']"`), :486 label `ADMIN_TICKETS:"Admin Tickets"`; bump `?v=` where the script is included.
- Check: T9 scenario 1 asserts ADL Y gets 0 items and ADL X gets 1.

## Karen (UI)  — read vault `rules/ui-global-overrides.md` first; every selector prefixed `.adt-page`

### T8a. admin_tickets.php views + CSS
- Files: `admin_tickets.php` (HTML), NEW `assets/admin_tickets.css` (+ `?v=`). Head/includes like ceo_approvals.php:301-308.
- Tabs wrap (no slide); type/status chips in a GET form (fix `width:100% !important` per overrides note :9); tables fixed layout on desktop, stacked cards on mobile; item rows add/remove (max 10, small inline JS), file inputs `accept=".jpg,.jpeg,.pdf"`; thumbnails via `admin_ticket_file.php?id=`, PDF tile link; action buttons per `adt_can_*`; remarks textarea required for revision/reject; Tracking # input for Booked; detail log list; empty/loading/error states; "not set up yet" card when `!adt_ready()`. Drop pin link `rel="noopener noreferrer" target="_blank"`. Escape everything with `h()`.
- Check: php -l + render (T10).

### T8b. Approval Form page + JPEG/PDF download
- Files: NEW `admin_ticket_form.php`, NEW `assets/vendor/report/jspdf-<ver>.umd.min.js` + `jspdf-LICENSE.txt` (pinned version in the filename, same convention as `html2canvas-1.4.1.min.js`), small inline JS. Loaded only on this page.
- Opens only for APPROVAL + APPROVED + `adt_can_view`, else 403. Card: Ticket #, sent/approved dates, requester, department or branch, item table (text only), total, ADL name/date (branch), Admin approver name/date. Buttons: Download PDF (html2canvas -> jsPDF A4), Download JPEG (`canvas.toDataURL('image/jpeg',0.92)`), Print (`window.print()`, audit_transpo_print.php:21-24). Names `ADT-0012-approval-form.pdf/.jpg`.
- Check: render + one real PDF and JPEG download opened and read (T10).

### T8c. adl_branch_setup.php
- File: NEW `adl_branch_setup.php` (System Admin only, not acting mode, else `ordesk_forbidden()`; CSRF). Layout copied from `telegram_adl_setup.php`. One card per ADL with wrapping branch checkboxes; each branch shows "Owned by <name>" / "Moved from <name>" after save, pending ticket count next to it (spec Better idea 1); "Unassigned" card; INACTIVE ADL warning.
- Check: render.

### T8d. Sidebar
- File: `sidebar.php` :2048-2064 only: inside the same `ob_start()` buffer, after the LGT `endif;` (:2063), add the Admin Tickets link (`ordesk_can_access_module("ADMIN_TICKETS")`, mode = queue/adl/mine, `sb_icon("ticket")`). System Admin branch: add "ADL Branch Setup" link after :2099-2101 (Telegram ADL Setup).
- Check: render collapsed + mobile for ADL, Branch, Admin office accounts (T10).

## Dum-E (test)

### T9. check.php (one run, 3 scenarios, own fixture DB)
- File: NEW `tasks/admin-ticketing/check.php`, copy the harness of `tasks/ceo-approval-tickets/check.php` (CREATE DATABASE :103, fixture session actors, DROP DATABASE :378). Imports `migrations/V2_1013_admin_tickets.sql` twice.
- S1 Branch Approval: MM1-A owned by ADL X, 3 items -> only X sees it + bell; ADL revision -> resend returns to X; X approve -> Admin revision -> resend straight to PENDING_ADMIN -> approve; total = sum; double Approve changes once; reassign branch moves a PENDING_ADL ticket and leaves the APPROVED one.
- S2 H.O + Booking: H.O approval straight to Admin; Booked without tracking refused; reject without remarks refused; final = no actions.
- S3 Permissions: Branch B blocked from A's ticket/file/form; Draft creator-only; System Admin + acting mode cannot decide or create; only System Admin saves assignments; branch with no ADL refused; 11th item, PNG and DOCX refused with no leftover file; Custom Access user keeps ADMIN_TICKETS.
- Check: `php -l` batch on all new/changed PHP + `php tasks/admin-ticketing/check.php` = PASS.

### T10. UI render (vault `tools/ui-render/`, desktop + mobile, max 2 shots per page set)
- admin_tickets.php (queue + view with items), admin_ticket_form.php, adl_branch_setup.php; sidebar collapsed/mobile + admin banner offset. Look, fix, delete shots + scratch DB.

Order: T1 -> T2 -> T3 -> T4 -> T5 -> T6 -> T7 (Veronica) || T8a-d after T2 contract exists (Karen) -> T9 -> T10.

## Impact / Heads-up
1. sidebar.php:2048-2064 buffer is echoed in 14 role branches (:2069...:2815) -> one broken line breaks every role menu -> check Admin office, ADL, Branch, System Admin, collapsed + mobile.
2. helpers/access.php:659-663 / :770 -> a misplaced rule above :671 could change other modules -> add only a guarded `$module === "ADMIN_TICKETS"` block -> check one Custom Access account.
3. helpers/live_notifications.php :196/:281/:966+ and ordesk-live-notifications.js :87/:431/:486 -> an unscoped ADL query leaks other ADLs' tickets; the badge count logic at :1247-1251 special-cases CEO only -> check the bell for two ADL accounts.
4. `adl_branch_assignments` save -> moves PENDING_ADL tickets; a wrong `IN (...)` would move other branches -> check.php S1 asserts untouched rows.
5. Uploads: 20 files/POST = default `max_file_uploads`; `post_max_size` may be lower -> empty POST guard (T3) -> check php.ini locally, John checks live.
6. LGT `ca_can_decide` (helpers/ceo_approvals.php:158) lets System Admin decide; Admin Tickets does NOT (spec) -> intentional difference, not a bug.

## Later
- Admin Supplies on `adl_branch_assignments`: live flow, separate patch.
- Telegram ADL buttons, other ticket types, In Progress, dashboard/report, stale-draft cleanup: spec non-goals.
- Moving `ca_section_key` to a shared helper: not needed, requester_type snapshot gives the same scope.

## Risks
- jsPDF + html2canvas on a long item table -> multi-page split not in v1 (10 items fit one A4); shortcut noted in the JS.
- Migration not imported live -> page shows "not set up yet" (adt_ready gate), no fatal.
- V2.1013 number may already be taken by a later patch -> confirm before the ZIP.

## ISOLATION GUARDRAILS (John 2026-12-07: "walang masira o madamay na ibang module") - binding on Veronica/Karen/Dum-E
Rule: ADDITIVE ONLY. No existing function, query, SQL, CSS selector or JS behavior is changed; every new hook fails SAFE (returns empty, never throws) so a bug in Admin Tickets can never break another module.
1. Sidebar (replaces T8 sidebar approach): do NOT edit inside the LGT block (sidebar.php:2048-2064). Put all Admin Tickets link logic in `helpers/adt_sidebar.php` -> `adt_sidebar_links_html()`: wrapped in try/catch(Throwable) returning "" on ANY error, guarded by function_exists + table-exists, uses its own variables (no reuse of $sb_cea_*). sidebar.php gets ONE added line right after :2064: `$sb_cea_html .= function_exists("adt_sidebar_links_html") ? adt_sidebar_links_html() : "";` (+ one require_once guarded by file_exists). System Admin "ADL Branch Setup" link comes from the same function. Check: php -l, then render Admin office, ADL, Branch, System Admin, CEO, one plain staff; collapsed + mobile; LGT link still present in each.
2. Bell (T7): new SEPARATE function `adt_live_notifications()` in helpers/adt_notifications.php, called from live_notifications.php in one guarded try/catch line that merges its rows; existing queries, the CEO badge special-case (:1247-1251) and ordesk-live-notifications.js are NOT edited unless the JS cannot render a new module key without it (then add a new key branch only). Scoping is strict server-side: an ADL gets rows only where ticket.adl_user_id = their id; Branch/H.O only their own origin; Admin office only queue; everyone else gets nothing. Dum-E check scenario includes TWO ADL accounts proving no leak, plus LGT bell unchanged.
3. Uploads (T3): the post_max_size/empty-POST guard lives only inside admin_tickets.php/admin_ticket_form.php; no php.ini, .htaccess or global helper change. Files only under private_storage/admin_tickets via its own endpoint; reuse `ap_store_files` read-only (do not modify it; if its signature is unsuitable, write a thin adt wrapper instead).
4. PDF/JPEG: jsPDF + one-page-A4 JS is a new file loaded ONLY on the Approval Form page; `assets/vendor/report/html2canvas` is reused unmodified (dashboard/report pages share it); item cap 10 enforced server-side AND in the form so the page can never overflow.
5. Schema/permission: migration creates only NEW tables, no ALTER of existing; ADMIN_TICKETS rule is additive in access.php (:660/:770), existing module levels untouched; ca_section_key + LGT helpers untouched.
6. CSS: all new rules prefixed `.adt-`; no edits to ordesk-ui.css globals.
7. Regression gate before "done": php -l all touched files in ONE batch; render LGT page (ceo_approvals.php) + Admin Supplies + Home for 2 roles and confirm unchanged; report "Seen:".
