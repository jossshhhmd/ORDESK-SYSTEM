# PLAN: LOG Approval (AS-IS duplicate of LGT Approval)

Spec: `tasks/log-approval/SPEC-log-approval.md` (APPROVED by John 2026-12-16, schema included).
Status: plan only. Next is Session B, `build log-approval`: veronica (backend) + karen (UI copy check), then dume.
Version: `V2_<next free>` (NEXT.md is at V2.1046 now and Monthly Supplies may take numbers, so main confirms the number at build time and does not hard-code it).

## Non-negotiables (John 2026-12-16; do not re-open)
- LOG Approval = **AS-IS copy** of LGT Approval: same content, layout, fields, tabs, wording and behaviour. Only differences: every visible "LGT" becomes "LOG", the sidebar shows "LOG Approval" ABOVE "LGT Approval", and the data is fully separate (tables, LOG-001 sequence, upload folder, bells/badges/push, Accounting/Treasury flow).
- No new UI. Reuse LGT markup + `assets/ceo_approvals.css` (`ap-*`, `cea-*`) + `assets/lgt_dashboard.js` + `assets/lgt_approved.js` as they are. Follow repo `DESIGN.md` + vault `system design.md`. Approved visuals = canvas https://claude.ai/artifact/4me7xyTJs6arCYJ8rYnH4k (real LGT renders, text LGT->LOG). The spec's "Better ideas" (a different icon/accent, an "Approver: LOG" line) are **dropped**, because John said AS IS.
- LGT files and behaviour are unchanged except: (1) the guard that gives the LOG approver NONE on `CEO_APPROVALS`, and (2) the sidebar order.

## Build rule: dirty shared files (read first)
`sidebar.php`, `helpers/access.php`, `helpers/live_notifications.php`, `assets/ordesk-live-notifications.js`, `dashboard.php`, `live_notifications.php` and `system_check.php` all have **uncommitted, unshipped Monthly Supplies hunks** (git status 2026-12-16; e.g. `sidebar.php:2073-2083`). For the LOG ZIP, build each shared file from **git HEAD (live baseline) + the LOG hunks only**. Leave Monthly Supplies out (memory: patch-only-when-told). Below, each edit location is given as a **code anchor** with the current line in brackets, because those lines will shift.

## Substitution table (veronica applies it to every copied file; nothing else changes)
| LGT | LOG |
|---|---|
| tables `ceo_approvals`, `ceo_approval_involved`, `ceo_approval_logs`, `ceo_approval_seq` | `log_approvals`, `log_approval_involved`, `log_approval_logs`, `log_approval_seq` |
| stored no `CEO-%04d` (`helpers/ceo_approvals.php:309`), display `LGT-001` (`:100`) | `LOG-%04d`, display `LOG-001` |
| prefix `ca_` / page class names stay | `loa_` (functions only; CSS classes `ap-*`/`cea-*` unchanged) |
| `ca_ready`, its static cache (`:37`) | `loa_ready` with its own static cache |
| constants `CA_*` (e.g. `CA_STALE`) | `LOA_*` (same text) |
| upload folder `'ceo_approvals'` (`:399`) | `'log_approvals'` |
| module key `CEO_APPROVALS` | `LOG_APPROVALS` |
| approver check `is_ceo` / role CEO | `ordesk_is_log_approver()` |
| `ceo_approval_id`, `FOR_LGT`, `ap_lgt_link`, `ap_lgt_sync`, `ap_releases_ca_ready`, `ap_send_lgt`, `ca_release_paid`, `ca_treasury_list` | `log_approval_id`, `FOR_LOG`, `ap_log_link`, `ap_log_sync`, `ap_releases_log_ready`, `ap_send_log`, `loa_release_paid`, `loa_treasury_list` |
| bell kinds `CEO_*` / `LGT_*`, release dedup key `"L"` | `LOG_*` (spec list), key `"G"` |
| URLs `ceo_approvals.php`, `ceo_approval_form.php`, `ceo_approval_file.php`, `ceo_approved_forms.php` | `log_approvals.php`, `log_approval_form.php`, `log_approval_file.php`, `log_approved_forms.php` |
| every visible "LGT" (titles, buttons, "Send to LGT", "Next step: LGT approves...", emails, empty states) | "LOG" |
Table-free helpers are **called, not copied** (spec list: `ca_request_types`, `ca_type_label`, `ca_priorities`, `ca_statuses`, `ca_picker_groups`, `ca_manager_heads`, `ca_requesting_groups`, `ca_group_of`, `ca_clean_input`, `ca_form_style`, `ceaf_title`, `ca_real_admin`, `ap_*`). If a called helper returns visible "LGT" text, wrap it locally in `loa_` with LOG text. Do not edit the LGT helper.

---
## Slice A: schema + access + sidebar order (veronica)
**A1. Migration** (needs John approval: APPROVED 2026-12-16)
- File: `migrations/V2_<next>_log_approvals.sql` (new). DDL = spec lines 92-137 verbatim. No information_schema, no SELECT checks, no terminal copy-paste.
- `ADD COLUMN IF NOT EXISTS` / `ADD UNIQUE KEY IF NOT EXISTS` are OK. Evidence that live is MariaDB: `migrations/V2_1018_lgt_direct_treasury.sql:1,3` uses the same syntax, and V2.1018 was deployed live 2026-12-09 (owner-reported, NEXT/patch-history). MySQL 8 would have rejected it.
- Check: import into a scratch DB twice; the second run gives no error.

**A2. LOG approver list + function** (permission: approved in spec Decision 1)
- File: `helpers/access.php`, right after `function ordesk_is_ceo()` [:206-208].
- Add `if (!defined('ORDESK_LOG_APPROVER_EMAILS')) define('ORDESK_LOG_APPROVER_EMAILS', ['__LOG_EMAIL_TODO__']);` with the comment `// John fills LOG's login email at deploy (non-CEO account)`. Add `ordesk_is_log_approver()`, which compares lower(trim(`$_SESSION['email']`)) to the lower-cased list, using the same session pattern as `:341`. The placeholder matches nobody.
- Check: `php -l`; check.php S1 (listed email -> true, CEO -> false, empty list -> false).

**A3. Access blocks** (permission: approved, LGT guard = one line)
- File: `helpers/access.php`. Anchor: the `if ($module === "CEO_APPROVALS" && $targetUser === $currentUser)` block [:676-679].
  - First line inside that block: `if (ordesk_is_log_approver()) return "NONE";` (the only LGT-side access change).
  - New block right after it: `LOG_APPROVALS` -> not logged in NONE; `ordesk_is_ceo()` NONE; `ordesk_is_log_approver() || ordesk_is_admin()` VIEW; else MANAGE.
  - Module map anchor `"CEO_APPROVALS" => "CEO_APPROVALS",` [:792]: add `"LOG_APPROVALS" => "LOG_APPROVALS",`.
- Check: check.php S1 access matrix = spec table lines 147-152. The CEO with an unlisted email keeps the same `CEO_APPROVALS` level as before.

**A4. Sidebar link, LOG above LGT**
- File: `sidebar.php`. Anchor: right after `<?php ob_start(); ?>` [:2055] and BEFORE `if (function_exists("ordesk_can_access_module") && ordesk_can_access_module("CEO_APPROVALS")):` [:2057].
- Add a **separate** `if (ordesk_can_access_module("LOG_APPROVALS"))` block. It cannot sit inside the CEO_APPROVALS `if`, because the LOG approver has NONE there and would lose the link. The block copies the `:2058-2069` LGT logic with `log_approval*` tables, `ordesk_is_log_approver()` instead of raw role CEO, the label "LOG Approval", and `sb_is_page("log_approvals.php")`. Same `sb_icon("approval")`, because the copy is AS IS.
- It sits inside the same `$sb_cea_html` capture, so all 14 Home variants plus collapsed/mobile get it.
- Check: render (Render plan R1). `php -l`.

**A5. Admin menu preview**: `helpers/admin_user_control.php`, anchor `// V2.970: every non-admin role also gets...` [:303-316]. Put 'LOG Approval' before the LGT entry for the same roles. The CEO list [:304] stays unchanged. Check: `php -l`.

### Checkpoint A: `php -l` on access.php, sidebar.php, admin_user_control.php; access matrix asserts green.

## Slice B: helper + core pages (veronica builds; karen reviews copy/markup)
**B1. `helpers/log_approvals.php`** (new; copy of `helpers/ceo_approvals.php` 1-765, substitution table applied)
- `require_once __DIR__ . '/ceo_approvals.php'` (read-only use of table-free helpers).
- `loa_actor()`: `is_approver = ordesk_is_log_approver()`; `can_request = !is_approver && !is_admin && ordesk_module_access_level('LOG_APPROVALS') === 'MANAGE'`. `loa_can_decide = is_approver || is_admin`.
- `loa_decide` (copy of `ca_decide` ~:440-470): call `ap_log_sync` where LGT calls `ap_lgt_sync` (`:460`). This depends on D1, so guard it with `function_exists` until D1 lands.
- `loa_bulk_delete` (copy of ~:480-500): reset `FOR_LOG`->`IN_REVIEW`, `log_approval_id=NULL`, delete LOG releases, and allow "reset LOG-001" only when the table is empty.
- Not-set-up message: "LOG Approvals is not set up yet."
- Check: check.php S1 + S2.

**B2. `log_approvals.php`** (copy of `ceo_approvals.php` 1-1031): `ordesk_require_module_access("LOG_APPROVALS")`, modes new/queue/involved/view/dashboard/delete, `loa_*` calls, titles "LOG Approvals" / "LOG Approval - New Request". `<script src="assets/lgt_approved.js" data-ap-base="log">` (or the attribute on the root element; see B6).
- Check: render R2; S3 leak assert.

**B3. `log_approval_file.php`** (copy of `ceo_approval_file.php` 1-33). Serve ONLY from `private_storage/log_approvals/` (realpath + prefix check), re-check `loa_can_view` (IDOR), same headers/CSP. Check: S2 (other user -> 403/404; a `ceo_approvals/` path -> rejected).

**B4. `log_approval_form.php`** (copy of `ceo_approval_form.php` 1-110): "Approved by LOG". **B5. `log_approved_forms.php`** (copy of `ceo_approved_forms.php` 1-100): list + batch PDF with LOG numbers. Check: S3 renders, numbers `LOG-00N`.

**B6. `assets/lgt_approved.js`** [:38, :156, :185]: read an optional `data-ap-base` and build the URLs `<base>_approval_file.php` / `<base>_approved_forms.php`. Default = the current `ceo_*` URLs, so LGT output stays byte-identical. Bump `?v=` in both pages (overwrite the same filename). Check: `tasks/lgt-approved-forms/check.php` passes unchanged; `node --check`.

**B7. karen (UI copy only, per DESIGN.md + vault system design.md)**: diff each new page against its LGT twin. The only differences allowed are LGT->LOG text, URLs and function names. No new classes, no CSS edits. Translate any non-English text found. Check: render R2/R3 matches the canvas.

### Checkpoint B: `php -l` on the new files; S1-S3 green; the existing LGT checks pass unchanged.

## Slice C: notifications, bell, badge, push, admin delete (veronica)
**C1. `helpers/live_notifications.php`**: module list anchor `"CEO_APPROVALS", "CHARGES"` [:197] gets `"LOG_APPROVALS"`. Signature map anchor `"CEO_APPROVALS" => ["ceo_approvals" => ...` [:282] gets a LOG twin. Copy the LGT block [:918-977] for `log_approval*`, with its own local `LOG-` formatter, the approver branch on `ordesk_is_log_approver()` (not `$_SESSION['role']==='CEO'`), LOG wording ("was approved by LOG"), kinds `LOG_*` and release key "G". Badge dedup anchor `if ($module !== "CEO_APPROVALS")` [:1212-1216]: same one-badge-per-request rule for `LOG_APPROVALS`. Do not load `log_approvals.php` here (name clash, same as the LGT note at :922).
**C2. `assets/ordesk-live-notifications.js`** [:87, :412-415, :433, :490]: map `log_approvals.php` -> `LOG_APPROVALS`, add `a[href^='log_approvals.php']` to the badge selectors, redirect to `log_approvals.php?mode=view&id=`. Bump `?v=`.
**C3. `push_worker.php:26`**: append `,LOG_APPROVALS` to the module string.
**C4. `dashboard.php`**: LOG approver home card, anchored on the CEO block `["LGT Approvals", ...]` [:832-851, :1560]. Add a LOG-approver-only branch with the LOG pending count, a "LOG Approvals" link and LOG wording. The CEO card is unchanged.
**C5. Admin bulk delete**: already lives in `log_approvals.php` mode=delete (B2), gated by `ca_real_admin`. Nothing extra.
**C6. `system_check.php`** (optional, spec suggestion): one row "LOG approver list" with each email, whether the account exists and is active, and a warning if its role is CEO. Small; include it because it prevents the desk-mixing bug.
- Check: S1 module_counts (LOG user -> only `LOG_APPROVALS`; CEO -> only `CEO_APPROVALS`, which keeps `ceo-approval-tickets:309` green); `node --check`; `php -l`.

### Checkpoint C: bells separate both ways; push list contains LOG.

## Slice D: Accounting + Treasury link (veronica; needs John approval: payment flow, approved in spec Decision 4)
**D1. `helpers/accounting_payments.php`**
- `ap_statuses()` [:10]: add `'FOR_LOG' => 'For LOG Approval'`.
- After `ap_releases_ca_ready` [:446-450]: add `ap_log_ready` (column `log_approval_id` on tickets) and `ap_releases_log_ready`.
- After `ap_lgt_sync` [:495-513]: add `ap_log_link`, `ap_send_log` (copy of `ap_send_lgt` :461-492, **no amount check**, lazy `require_once log_approvals.php`, `loa_insert_request`, "Sent to LOG as LOG-00N") and `ap_log_sync` (copy of :495-513, `FOR_LOG`, "LOG:" remarks, `log_approval_involved`).
- **Trap 1**: `ap_release_paid` [:323-330] treats every `ticket_id IS NULL` release as LGT. Route by `log_approval_id` vs `ceo_approval_id`, so LOG releases go to `loa_release_paid`.
- `ap_needs_lgt` / `ORDESK_PAYMENT_LGT_LIMIT` [:7, :427]: **unchanged** (the 50k rule is LGT-only).
**D2. `accounting_payments.php`**
- Status colour map [:28]: `"FOR_LOG" => "orange"`. Next-step line [:268]: twin "Next step: waiting for LOG approval (LOG-00N)." LOG link in the details [:284].
- Action `SEND_LOG` next to `SEND_LGT` [:66]: "Send to LOG" button right after "Send to LGT" [:380-381], `btn btn-light`, any amount. Not-installed state: "LOG link is not installed yet."
- `loa_release_paid` action next to `ca_release_paid` [:92-104].
- Cash Management: a "LOG requests" table, an AS-IS copy of the "LGT requests" table [:451-470] fed by `loa_treasury_list` [:134 twin], placed directly ABOVE the LGT table (same LOG-above-LGT order).
- Chips [:491]: add `FOR_LOG` after `FOR_LGT`.
**D3. `dashboard.php`** [:592, :1422, :1431]: add the `FOR_LOG` counter + card "For LOG Approval" after the LGT one. Update the chart arrays consistently.
- Check: S3 accounting asserts; `tasks/accounting-payment-lgt`, `lgt-treasury` (check/a/form/p) and `lgt-treasury-flow` all pass unchanged.

### Checkpoint D: criterion 9 green; LGT Accounting checks unchanged.

---
## dume: `tasks/log-approval/check.php` (own fixture DB, dropped at the end; max 3 scenarios)
Mirror the setup of `tasks/ceo-approval-tickets/check.php`, `tasks/lgt-bulk-delete/check.php` and `tasks/lgt-treasury/check_a.php`. Fixture: apply the new migration to a cloned schema and define `ORDESK_LOG_APPROVER_EMAILS` = `['log@check.test']` BEFORE including access.php.
- **S1 Access + separation**: access matrix (LOG approver / CEO / Admin / SilverWorks staff), with `ceo_approvals.php` denied to LOG and `log_approvals.php` denied to CEO. A listed email with role CEO -> System Check warning. module_counts are separate both ways. An empty list -> only Admin can decide, no error.
- **S2 Full LOG flow + isolation**: SilverWorks staff submits -> `LOG-001`, file under `private_storage/log_approvals/`. LOG approves with a priority -> receivers OPEN -> Done. Also return/decline/resubmit/cancel/reopen/revise. File endpoint IDOR 403/404, `ceo_approvals/` path rejected. Bulk delete by real Admin only + reset to LOG-001 when empty. **Isolation asserts**: `ceo_approval_seq.last_no` and `COUNT(ceo_approvals)` unchanged after every LOG action; an LGT submit leaves `log_approval*` unchanged.
- **S3 Accounting + text leak**: "Send to LOG" on PHP 1,000 and PHP 250,000 -> `FOR_LOG` + PENDING LOG row. LOG approve -> APPROVED; LOG release shows only in "LOG requests"; mark paid -> LOG Complete. PHP 50,000+ still offers the LGT route and never sets `log_approval_id`. **Leak assert**: capture the output of each LOG page (queue, view, new, my, received, approved, dashboard, form) and check that the region **inside the main content wrapper** (exclude the sidebar; ignore asset names `lgt_approved.js`/`lgt_dashboard.js` and `lgt-*` CSS class names) has no `\bLGT\b`. The reverse holds for the LGT pages: no `\bLOG\b`. Do not loosen this assert to make it pass.
- Then run unchanged: `tasks/ceo-approval-tickets/check.php`, `lgt-bulk-delete`, `lgt-approved-forms`, `lgt-treasury` (check, check_a, check_form, check_p), `lgt-treasury-flow`, `accounting-payment-lgt`, `lgt-request`, `admin-ticketing`.

## Render plan (vault `tools/ui-render`; real pages, not the `UIR_LOG=1` preview)
- `UIR_LOG=1` (prepend.php:19) only rewrites LGT pages into a mockup. Do NOT use it for the build.
- Add `tools/ui-render/seed-loa.sql` (`seed-log.sql` already exists and seeds `ceo_approvals` for the preview, so do not reuse it): users 9001 LOG approver (`log@ui.test`, role MANAGER or STAFF, not CEO) + 9101 SilverWorks requester + `log_approvals` rows LOG-0001..3 (PENDING/APPROVED/RETURN). Migrations: the new LOG sql (+ the V2_970/979 LGT ones for the shared schema). Set env `ORDESK_LOG_APPROVER_EMAILS` through a prepend define.
- R1 sidebar: requester on `dashboard.php`, 1280 + 390 (LOG above LGT, collapsed + mobile). R2: LOG approver `log_approvals.php?mode=queue` + `mode=view&id=1`, 1280 + 390. R3: requester `mode=new`, `mode=dashboard`, `accounting_payments.php?mode=treasury` (Accounting user), 1280. Compare with the canvas, fix, then delete the PNGs + scratch DB.

## Single php -l batch (one command)
`helpers/access.php sidebar.php helpers/admin_user_control.php helpers/log_approvals.php log_approvals.php log_approval_file.php log_approval_form.php log_approved_forms.php helpers/live_notifications.php push_worker.php dashboard.php system_check.php helpers/accounting_payments.php accounting_payments.php tasks/log-approval/check.php` + `node --check assets/lgt_approved.js assets/ordesk-live-notifications.js`.

## Impact / Heads-up
- CEO LGT access -> the new guard denies a listed email; a typo could deny the real CEO -> S1 asserts that an unlisted CEO is unchanged; `ceo-approval-tickets` passes unchanged.
- Sidebar (14 Home variants, collapsed, mobile, Admin acting banner) -> one `$sb_cea_html` capture shared with the Monthly Supplies hunks -> separate LOG `if` block; render R1; ZIP built from HEAD + LOG hunks.
- Accounting/Cash Management -> `ap_release_paid` NULL-ticket branch + `FOR_LOG` status could strand tickets; the 50k rule must stay LGT-only -> D1 trap fix + S3 + the LGT accounting checks unchanged.
- `assets/lgt_approved.js` (shared) -> a URL param change could alter LGT downloads -> default = the current URLs; `lgt-approved-forms` check unchanged.
- Bells/push -> `live_notifications.php` keys the approver on role CEO, and `push_worker.php:26` has a hardcoded list -> LOG branch keyed on `ordesk_is_log_approver()`; S1 counts both ways.

## Task count
A: 5 | B: 7 | C: 6 | D: 3 (+ dume check, render, lint). Approval: A1 schema + A2/A3 permission + D payment flow are all APPROVED by John 2026-12-16 (spec Decisions 1, 4, 8).

## Later (not now)
- Merge LGT/LOG into one kind-keyed helper: refactor of a live module, only once both are stable.
- Admin UI for the LOG approver list: one constant is enough for one person.
- Different icon/accent for LOG: John said AS IS.

## Open input from John (fills at deploy)
- LOG's ORDESK login email (must be a non-CEO account) -> replace `__LOG_EMAIL_TODO__` in `helpers/access.php` (A2).
