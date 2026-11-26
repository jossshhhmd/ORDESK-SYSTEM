# PLAN: CEO Approvals (V2.970)

Source: SPEC-ceo-approval-tickets.md + John's FINAL answers (2026-11-26, override SPEC where different).
Version: **V2.970** (checked: NEXT.md tops out at V2.969, no "V2.97x" anywhere in the vault; last migration file is V2_967).
Approvals already given by John on 2026-11-26: **schema (4 new tables, one migration .sql) = APPROVED**, **permissions (new CEO_APPROVALS access rule) = APPROVED**. No payment change. No delete.
Pipeline: Session B = veronica (T1-T4) + karen (T5-T6) -> dume (T7). Session C = ultron -> edith -> jocasta.

## John's final answers vs SPEC (builders follow THIS column)
| Item | SPEC default | FINAL |
|---|---|---|
| Approval No | CEO-YYYY-NNNN yearly | `CEO-%04d`, running, never resets (CEO-0007) |
| Priority | High/Medium/Low | Low / Normal (default) / High / Urgent; High + Urgent require Date Needed + short reason |
| Who submits | non-CEO users | every logged-in non-CEO user: all depts, STAFF/MANAGER/TC, RETAIL branches (incl. SW Asia), STOCK_CONTROL_VIEWER |
| My Requests | own section | own section/department (accepted) |
| Return + resubmit | yes | yes, in v1 |
| Involved | max 2, Mark Done | max 2, each marks Done after approval (To Act tab + badge) |
| File types | PDF/JPG/PNG/DOCX/XLSX | PDF, image (jpg/jpeg/png), Word (doc/docx), Excel (xls/xlsx), PowerPoint (pptx), 1 file, 10 MB |
| Sidebar | dropdown | ONE "CEO Approvals" link for every branch (+ CEO), badge = CEO waiting / To Act count |
| Decide | raw CEO | raw CEO only; Admin acting as CEO = read only (see Finding F1) |
| Reverse (LGT files to depts) | not v1 | not v1 |

## Verified findings (the SPEC marked these unverified)
- **F1 (risk, changes SPEC assumption 5):** `ordesk_raw_role()` helpers/access.php:31-33 reads `$_SESSION["role"]`, which in Admin Access acting mode IS the target's role (CEO). So "raw role" alone does NOT stop Admin-acting-as-CEO. `ca_can_decide` must be `ordesk_raw_role()==='CEO' && !(function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active())` (helpers/admin_user_control.php:95-97). Same caveat applies to `ap_actor` (accounting_payments.php:41) -> listed for Ultron, not fixed here.
- **F2 CSRF helper names:** helpers/security.php:12 `csrf_token()`, :21 `csrf_field()`, :27 `verify_csrf_token($t)`, :35 `require_csrf_for_post()` (403 + exit). Page pattern = accounting_payments.php:17 `require_csrf_for_post();` + :177 `csrf_field()` + `ap_form_token()` hidden field (helpers/accounting_payments.php:421-444, reuse for double-submit on New Request).
- **F3 live-notifications JS:** assets/ordesk-live-notifications.js has three module lists: `detectPageModules` map :68-87 (page -> modules, drives auto-refresh), `updateModuleBadges` routes :409-421 (JS rewrites sidebar badges), `moduleLabel` labels :475. Accounting is in none of them (its sidebar badge is server-only). Plan: add CEO_APPROVALS to :68-87 and :475 only, NOT to routes :409-421 (avoids the V2.968 JS-overwrites-badge bug; server badge stays).
- **F4 PowerPoint gap:** helpers/upload.php:15-44 `ordesk_upload_mime_map()` has jpg/jpeg/png/webp/pdf/doc/docx/xls/xlsx, **no pptx/ppt**. John asked for PowerPoint -> needs a shared-helper change (T1). Office zip check pattern exists at upload.php:199-203.
- **F5 access:** `ordesk_can_access_module` = `ordesk_module_access_level() !== "NONE"` (access.php:660-662). Legacy rule returns false for CEO at :497, so the new rule must sit in `ordesk_module_access_level` before the System Admin + custom rows (insert after :612, before :614). NOT adding a catalog entry at access.php:325-359 -> no Custom Access toggle, no duplicate link from the sidebar catalog loop (sidebar.php:2864 comment), always on.
- **F6 sidebar:** role branches run :2013-2793 (CEO branch :2118-2122); shared blocks after the chain (Accounting :2864-2893) render for every role incl. CEO and Admin. New link goes after :2893.

## Schema (APPROVED 2026-11-26) - `migrations/V2_970_ceo_approvals.sql`
Clean SQL only: `CREATE TABLE IF NOT EXISTS` x4 + one seed `INSERT IGNORE` for the seq row. No information_schema, no verification block, no SELECTs. InnoDB, utf8mb4 like V2_949_accounting_payment_tickets.sql.
- `ceo_approvals`: id PK AI, approval_no VARCHAR(20) UNIQUE, requester_id INT, requester_name VARCHAR(190), requester_email VARCHAR(190), requester_department VARCHAR(100) (snapshot), requester_group VARCHAR(100) (snapshot), requester_branch VARCHAR(20) NULL, description TEXT, priority VARCHAR(10) DEFAULT 'NORMAL', priority_reason VARCHAR(255) NULL, date_needed DATE NULL, status VARCHAR(12) DEFAULT 'PENDING', ceo_comment TEXT NULL, decided_by INT NULL, decided_at DATETIME NULL, file_path/file_name VARCHAR(255) NULL, file_mime VARCHAR(120) NULL, file_size INT NULL, created_at, updated_at (ON UPDATE); KEY (status, updated_at), KEY (requester_department, status).
- `ceo_approval_involved`: id, approval_id, department VARCHAR(100), sort_no TINYINT, status VARCHAR(6) DEFAULT 'OPEN', done_by INT NULL, done_note VARCHAR(500) NULL, done_at DATETIME NULL; UNIQUE (approval_id, department); KEY (department, status).
- `ceo_approval_logs`: id, approval_id, approval_no, action, details TEXT, old_status, new_status, actor_id, actor_email, role, department, created_at; KEY (approval_id).
- `ceo_approval_seq`: id TINYINT PK (always 1), last_no INT; seed `INSERT IGNORE INTO ceo_approval_seq (id,last_no) VALUES (1,0)`. (Never-reset number = single row, not per-year.)

## Task list

### Phase 1: Backend foundation (veronica)
- [ ] **T1 Upload reuse + PowerPoint** (S, 2 files)
  - helpers/accounting_payments.php:154 add last optional arg `$allowed = ['pdf','jpg','jpeg','png']` to `ap_store_files`; :170 use `$allowed` and build the message from it ("Files must be PDF, JPG or PNG." stays word-for-word for the default). Default call sites unchanged.
  - helpers/upload.php:39-43 add `"pptx" => ["application/vnd.openxmlformats-officedocument.presentationml.presentation","application/zip","application/octet-stream"]`; after :203 add `pptx` zip check for prefix `ppt/`. Before editing: Grep every `ordesk_validate_uploaded_file(` caller; list any caller without its own extension whitelist (they would start accepting pptx) in the return.
  - Check: `php -l`; Accounting create still rejects .docx (T7 scenario 3).
- [ ] **T2 Migration + helper core** (M, 2 new files)
  - New `migrations/V2_970_ceo_approvals.sql` (schema above).
  - New `helpers/ceo_approvals.php` (prefix `ca_`, header comment "V2.970 CEO Approvals. All permission rules live here."), `require_once` helpers/accounting_payments.php for `ap_rows/ap_exec/ap_tx/ap_unlink/ap_store_files/ap_form_token*` (no copies). Functions: `ca_ready` (4 tables, like ap_ready :14-20), `ca_statuses`, `ca_priorities`, `ca_actor` (like ap_actor :40-60 + `is_admin_mode`), `ca_can_view($row,$a,$involvedDepts)`: CEO/admin -> all; same requester_department -> yes; status APPROVED and my dept in involved -> yes; else no. `ca_can_decide($a)` per F1. `ca_can_act($row,$a)` = APPROVED + my dept has OPEN involved row + not admin-mode. `ca_next_no` (UPDATE seq SET last_no=last_no+1 WHERE id=1 then SELECT, inside tx -> `sprintf('CEO-%04d')`). `ca_log`.
  - Check: `php -l`.
- [ ] **T3 Helper actions + groups** (M, 2 files)
  - helpers/ceo_approvals.php: `ca_clean_input` (description 10-5000; priority in list; High/Urgent need date_needed (Y-m-d, not past) + reason 3-255; involved #1 required, #2 optional and != #1, both must be in `ordesk_department_groups()` values), `ca_create` (name/dept/group/branch from session ONLY, ignore POST; file via `ap_store_files($_FILES['file'], false, 'SUPPORTING', 1, 'ceo_approvals', ['pdf','jpg','jpeg','png','doc','docx','xls','xlsx','pptx'])`), `ca_decide($id,'APPROVE'|'DECLINE'|'RETURN',$comment)` comment required for Decline/Return, `ca_resubmit` (RETURNED -> PENDING, requester section only, optional file replace, old file unlinked after commit), `ca_cancel` (PENDING/RETURNED), `ca_mark_done($id,$note)`. Every transition = guarded `UPDATE ... WHERE id=? AND status=?`, affected rows must be 1 else InvalidArgumentException "This request was already updated. Refresh the page." + `ca_log` in same `ap_tx`. `ca_list($a,$filters)` (status default PENDING for CEO, group, section, priority, date from/to, search on no/name/description; scope: CEO/admin all, others my department) and `ca_to_act($a)`, `ca_counts($a)`.
  - helpers/access.php: new `ordesk_department_groups()` next to `ordesk_department_sections()` (:104) returning the exact array now at users.php:325-334 + unknown -> "OTHER" handled in `ca_` grouping, not in the array. users.php:325-334 becomes `$departmentGroups = ordesk_department_groups();` (lines 335-345 untouched).
  - Check: `php -l`; users.php create/edit dropdown still selects saved dept (users.php:1348, :1567, :1686).
- [ ] **T4 Wiring: access, notifications, file endpoint, menus** (M, 4-5 files) - permission part = APPROVED
  - helpers/access.php after :612: `if ($module === "CEO_APPROVALS" && $targetUser === $currentUser) { if (!ordesk_is_logged_in()) return "NONE"; return (ordesk_is_ceo() || ordesk_is_admin()) ? "VIEW" : "MANAGE"; }` (CEO VIEW = no New form; decide is separate via `ca_can_decide`).
  - helpers/live_notifications.php: :174 add `"CEO_APPROVALS"`; :254 revision map add `"CEO_APPROVALS" => ["ceo_approvals"=>["id","status","updated_at","requester_department"], "ceo_approval_involved"=>["id","status","done_at"]]`; new block after :859 (copy Accounting :840-859 shape, `ordesk_live_table_exists` guard): CEO (raw, not admin-mode) = PENDING rows "Approval request waiting" actionable pr 88; requester section = APPROVED/DECLINED/RETURNED last 7 days, RETURNED actionable; involved section = APPROVED with my OPEN row "Action needed" actionable. URL `ceo_approvals.php?mode=view&id=`.
  - New `ceo_approval_file.php`: copy accounting_payment_file.php:9-34 checks, look up by request id (`?id=`), `ca_can_view` else 403, path must start `private_storage/ceo_approvals/`.
  - helpers/admin_user_control.php:302-320 add 'CEO Approvals' to every role list (CEO :303, VIEWER :304, STOCK_CONTROL :305, RETAIL :307/:308, depts :312-320; ADMIN :302 covered by "All Operational Modules").
  - Check: `php -l` on all; CEO/Admin/staff `ordesk_can_access_module('CEO_APPROVALS')` true (T7).

### Checkpoint A (after T1-T4)
- [ ] One `php -l` batch passes on the 7 PHP files.
- [ ] John imports migrations/V2_970_ceo_approvals.sql locally (STOP if not imported; page must show "not set up yet" via `ca_ready`, never a fatal).

### Phase 2: UI (karen; impeccable + frontend-ui-engineering; match approved canvas boards CEO-1..5: #244a95, Inter, pills, 44px fields)
- [ ] **T5 Page `ceo_approvals.php`** (M, 2 new files: page + `assets/ceo_approvals.css`; reuse assets/accounting_payments.css classes where they fit, otherwise own file)
  - Skeleton copied from accounting_payments.php (:1-60 bootstrap, `require_csrf_for_post()` :17, PRG redirect, `csrf_field()` + `ap_form_token()` :177). Modes: `new` (non-CEO, Name + Requesting Department read-only, Involved #1/#2 selects from `ordesk_department_groups()` optgroups, Priority pills Low/Normal/High/Urgent, Date Needed + Reason shown/required for High/Urgent (server enforces too), 1 file input with accepted types + 10 MB hint), `my` (my section list + involved Done/Open chips), `involved` To Act (Mark Done + note), `queue` (CEO default, Admin read; summary cards Pending/Approved/Returned/Declined; filters Status=Pending default, Group, Section, Priority, date range, search; grouped Group > Section; table -> cards on mobile), `view&id=` (detail, attachment link to ceo_approval_file.php, log, Approve/Return/Decline + LGT's Comment inline for `ca_can_decide`; read-only banner for Admin acting as CEO; Resubmit form with Return comment banner; Cancel). CEO hitting new/my -> redirect to queue.
  - Empty / not-set-up / error states, English only, `h()` escape everywhere, sidebar offset + collapsed + mobile + admin banner checked (rule auto-ui-layout-check).
- [ ] **T6 Sidebar, dashboard, JS** (S-M, 3 files)
  - sidebar.php after :2893: one plain link `ceo_approvals.php` "CEO Approvals" (NOT guarded by `$sb_has_custom_access`, since no catalog entry) behind `ordesk_can_access_module("CEO_APPROVALS")`; badge via `sb_table_exists` + `sb_count_prepared`: raw CEO = PENDING count; others = APPROVED requests with OPEN involved row for my dept; admin = none. CEO default `?mode=queue`, others `?mode=new` if To Act = 0 else `?mode=involved`.
  - dashboard.php CEO branch: :829 subtitle, :834 real pending count card, add module tile "CEO Approvals" to :837-840, :842/:848/:849 texts updated (no "future"/"not enabled" wording), :1569 home banner subtitle -> "Review requests waiting for your approval." Guard counts with table-exists.
  - assets/ordesk-live-notifications.js :86 add `"ceo_approvals.php": ["CEO_APPROVALS"]`; :475 add `CEO_APPROVALS:"CEO Approvals"`. Bump the `?v=` where the script is included (Grep `ordesk-live-notifications.js?v=`), same filename.
  - Check: `php -l`.

### Checkpoint B (after T5-T6)
- [ ] `php -l` batch passes; page opens on localhost for CEO + one staff (John, manual).

### Phase 3: Test (dume)
- [ ] **T7 `tasks/ceo-approval-tickets/check.php`** (S, 1 new file) - own fixture DB, created and DROPPED by the script; no files left in private_storage (unlink); `ordesk_ro=1` style no writes to real users. Exactly 3 scenarios:
  1. MIS STAFF submits Priority=Urgent without date -> rejected; with date+reason, PDF, involved ADMIN OFFICE + BILLING -> number `CEO-0001`, second submit `CEO-0002`; posted name/department ignored; Billing user `ca_can_view` false while PENDING; .exe/11 MB rejected, nothing saved.
  2. Raw CEO approves with comment -> requester section sees APPROVED (live item), Billing + Admin Office get To Act; Billing marks Done, Admin Office row stays OPEN; second approve on same id fails safely (affected rows 0).
  3. AUDIT user -> `ca_can_view` false on request + file endpoint check; Admin-mode session acting as CEO -> `ca_can_decide` false; POST without csrf_token -> `verify_csrf_token` false; Accounting `ap_store_files` default rejects .docx and .pptx.
  - Check: one run, PASS = done; failure -> one fix + one rerun.

### Checkpoint C (complete)
- [ ] One `php -l` batch on every touched PHP file + one check.php run pass.
- [ ] Hand to Session C (ultron/edith/jocasta). NEXT.md updated by main.

## Impact / Heads-up (check per item)
1. helpers/upload.php mime map (T1) -> every `ordesk_validate_uploaded_file` caller without its own whitelist would accept .pptx -> Grep callers in T1, list them; Ultron reviews.
2. ap_store_files new arg (T1) -> Accounting payments, 2307 (:350 `ap_add_2307`), cash advances call it -> default must keep pdf/jpg/png + same message -> T7 scenario 3.
3. users.php department list move (T3) -> create/edit selects (:1348, :1567) and JS `DEPT_GROUPS` (:1686) -> check saved dept still selected.
4. access.php new rule (T4) -> runs before System Admin + custom rows; must not change other modules; Custom Access users get the link from the new block (no catalog entry -> no duplicate) -> check CEO, Admin, custom-access staff, SW Asia branch, STOCK_CONTROL_VIEWER.
5. Sidebar (T6) -> every branch incl. CEO :2118, collapsed (105 px) + mobile, admin banner; badge must not be rewritten by JS routes :409-421 (not added) -> check CEO badge vs bell count.
6. live_notifications (T4) -> missing key at :174/:254 = bell never refreshes -> both lines in same task.
7. admin_user_control.php:302-320 menu preview -> every role must list "CEO Approvals" or the preview lies.
8. dashboard.php CEO branch only (:827-849, :1566-1569) -> other role branches untouched.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| F1 Admin acting as CEO decides (raw role = target role) | High | `ca_can_decide` also checks `ordesk_admin_mode_active()`; T7 scenario 3 |
| pptx widens shared upload allow-list | Med | T1 caller Grep; only pptx (no legacy .ppt), zip prefix `ppt/` check |
| Never-reset seq row missing (migration not seeded) | Med | `INSERT IGNORE` seed in migration; `ca_next_no` throws RuntimeException if 0 rows |
| Concurrent decisions/Mark Done | Med | guarded UPDATE WHERE status=?, affected rows = 1 |
| Section-wide My Requests exposes confidential requests | Low | accepted by John; revisit "Later" |

## Later (not v1, one line why)
- Excel/PDF export of the CEO sheet: core flow first.
- CEO dashboard charts (Monthly/Quarterly/Yearly): needs data first.
- LGT-initiated / "requested by other dept" requests: John said not v1.
- Telegram/email to LGT: bell is enough.
- More than 2 involved / multiple attachments / legacy .ppt: form asks for 2 and 1.
- Import of old Google Form/Excel rows: one-off, ask if needed.
- Fix F1 in `ap_actor` (Accounting): separate topic, flag to Ultron.

## Open questions (John)
1. PowerPoint: OK to add **.pptx only** (not old .ppt) to the shared upload helper (affects any upload page that lacks its own type list)? Default: yes, pptx only.
2. "Image" = JPG/PNG only, or also WEBP (already in the map)? Default: JPG/PNG.
