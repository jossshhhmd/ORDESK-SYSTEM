# PLAN: LGT request form (CEO Approvals -> LGT wording, Request type, Receiving dept, Normal/Urgent)

Spec = John's approved packet (2026-12-03). Mockup: artifact Ts2p8Lk78nUmariUiy7tzu#page-lgt-req, boards LR-1 desktop / LR-2 mobile, build AS IS (planner could not open it: karen must open it before CSS).
Version tag: V2.1005. Order: T1 (needs John approval) -> T2-T5 veronica -> T6-T8 karen (same file as veronica, so sequential) -> T9 checks.

## Decisions (made here, justified)
- D1 Request type codes stored in `request_type`: `PO_APPROVAL`, `CASH_ADVANCE`, `FLIGHT_TICKET`, `OTHER`; labels via new `ca_request_types()` (helpers/ceo_approvals.php next to `ca_priorities()` :64). `request_type_other` only when OTHER (3-60 chars server-side, column 80). Display = label, or "Other: <text>".
- D2 Columns optional until import, same pattern as `ca_has_budget()` :44-49 -> new `ca_has_type($conn)`. Validation always runs; INSERT/UPDATE only writes the columns when they exist. NULL type = show nothing (old rows).
- D3 Priority: form shows Normal / Urgent only. Server: `ca_clean_input($in, $legacyPriority = null)` accepts NORMAL/URGENT; LOW/HIGH accepted ONLY when equal to `$legacyPriority` (= the row's stored value, passed by `ca_resubmit`). Why: an old RETURNED HIGH row resubmitted unchanged must not be silently downgraded to Normal (empty radio posts NORMAL), and nobody can create new LOW/HIGH by posting. Resubmit form of a LOW/HIGH row also renders that one legacy pill (checked) so the user sees it. Urgent rule :183-191 unchanged (HIGH still needs date + reason). `ca_priorities()` stays 4 entries (chips, queue filter :462, `cax_rank` :66 keep working).
- D4 Receiving dept (#2) required: server `ca_clean_input` :194-197 -> `$inv2 === ''` throws "Choose the receiving department / section." Old rows with one involved row still DISPLAY fine (view/list loop the involved array); on RESUBMIT the user must now pick #2 (intended: new rule applies to a resubmit). Must differ from #1 (existing :197).
- D5 #1 prefill = actor department ONLY if it is in `ca_picker_groups()` :160-165 (EXECUTIVE/ADMIN/MANPOWER PLANNING parent excluded), else blank. Not locked (user may change). See Heads-up H1.
- D6 "Specify type" input: NOT `required` in HTML while hidden (browser blocks submit on hidden required field). Shown via CSS `:has()` like `.cea-urgent` :26-27; required enforced server-side + `aria-describedby` hint. Same for Date Needed/Reason today.
- D7 Bell type label: do NOT require helpers/ceo_approvals.php in live_notifications (its `ca_*` names collide with helpers/accounting_cash_advances.php: ca_ready/ca_actor/ca_get/ca_create...). Use a 4-entry map in the bell block + check.php assert that it equals `ca_request_types()` (drift guard). SELECT guarded by `ordesk_live_column_exists` (:33).
- D8 No Download/export exists for this module (grep `ceo_approvals|CEO_APPROVALS` = 9 files, none an export). Nothing to change; "export" item = N/A.
- D9 Lists: type shown as a small tag inside the existing Description cell (no new column: keeps `colspan="8"` :569 and the nowrap/ellipsis rule css :144 intact).

## Tasks

### T1 Migration (veronica) - NEEDS JOHN APPROVAL (schema)
- New `migrations/V2_1005_ceo_request_type.sql`, style of V2_979 (1 comment line + 1 ALTER):
  `ALTER TABLE ceo_approvals ADD COLUMN request_type VARCHAR(30) NULL AFTER description, ADD COLUMN request_type_other VARCHAR(80) NULL AFTER request_type;`
- Not idempotent: `ADD COLUMN IF NOT EXISTS` is MariaDB-only, live may be MySQL 8, information_schema banned -> "import once" in the comment line.
- Check: file has only the ALTER; check.php fixture replays it (T5).

### T2 Helper: types + validation (veronica) - helpers/ceo_approvals.php
- :6-27 API doc: add `ca_request_types()`, `ca_has_type()`, new `ca_clean_input` signature, request_type keys.
- After :49 add `ca_has_type($conn)` (copy of `ca_has_budget`, column `request_type`).
- After :66 add `ca_request_types()` + `ca_type_label($row)` (label / "Other: text" / '' for NULL).
- :176-206 `ca_clean_input(array $in, $legacyPriority = null)`: type required + in map ("Choose the request type."); OTHER -> other text 3-60 chars ("Specify the request type (3 to 60 characters)."), else other = null; priority rule D3; inv1 message "Choose the requesting department / section."; inv2 required (D4) "Choose the receiving department / section."; :197 message "The receiving department must be different from the requesting department."; :189/:191 texts "Urgent requests need a Date Needed." / "Give a short reason for the Urgent priority (3 to 255 characters)." (HIGH still covered by logic). Return adds `request_type`, `request_type_other`.
- Check: `php -l`; T5 asserts.

### T3 Helper: create/resubmit/search + LGT messages (veronica) - helpers/ceo_approvals.php
- :224-235 `ca_create`: when `ca_has_type`, append `,request_type,request_type_other` + `ss` + values (same append style as budget :228-231). Log :234 adds type label.
- :258-275 `ca_resubmit`: `ca_clean_input($in, $row['priority'])`; when `ca_has_type` add `request_type=?, request_type_other=?` to `$set` (like :269).
- :318-323 `ca_list` q: add `OR request_type_other LIKE ?` only when `ca_has_type` (cheap, keeps search finding "Other" text). Optional; skip if it complicates.
- LGT text: :147/:149 RuntimeException texts (log only, may stay), :172 "The LGT approval request could not be saved. Please try again.", :219 "Your account cannot submit LGT approval requests.". Keep :240 "Only the CEO can decide on requests." (role name, see Keep table).
- Check: `php -l`; T5.

### T4 POST + bell (veronica) - ceo_approvals.php :87-129, helpers/live_notifications.php :933-949, assets/ordesk-live-notifications.js :476
- ceo_approvals.php :101 "Request sent to LGT."; :106 "Request resubmitted to LGT."; :124 `$keep` + `request_type`, `request_type_other`; :161 "Could not load LGT approval requests. Please reload the page."
- live_notifications.php :938/:942/:945: add `request_type,request_type_other` to the SELECTs only when `ordesk_live_column_exists($conn,"ceo_approvals","request_type")`; message prefix "<Type> " e.g. "P.O Approval 0001 from MIS is waiting for your approval." when type set, unchanged when NULL. D7 map here. :943 title "CEO decision" -> "LGT decision"; :946 "approved by the CEO" -> keep or "approved by LGT" (Keep table Q). Also :939/:943/:946 show raw `CEO-0001`: strip prefix for display like `cax_no` ceo_approvals.php:65 (see Q4, default = strip).
- ordesk-live-notifications.js :476 `CEO_APPROVALS:"CEO Approvals"` -> `"LGT Approvals"`; bump its `?v=` wherever the JS is included (grep `ordesk-live-notifications.js?v=`).
- Check: `php -l`; check.php scenario 2 bell asserts still pass.

### T5 check.php update (veronica) - tasks/ceo-approval-tickets/check.php
- :108 add `mysqli_multi_query` of `V2_1005_ceo_request_type.sql` (same as :108 V2_979 line + drain results the same way).
- :126-127 `$form` add `'request_type' => 'PO_APPROVAL'`; involved_2 already set (good).
- :199 / :204 expected strings follow T3 renames (update, not weaken).
- New asserts (scenario 1): missing type rejected; OTHER without text rejected; OTHER + text stored; missing involved_2 rejected; new HIGH/LOW rejected; resubmit of a stored HIGH row with HIGH accepted, with LOW rejected; old row with NULL type renders via `ca_type_label` = ''; bell map == `ca_request_types()`.
- Check: `php tasks/ceo-approval-tickets/check.php` all PASS, fixture DB dropped.

### Checkpoint A: T1-T5 `php -l` batch + check.php green before karen starts.

### T6 Form fields (karen) - ceo_approvals.php :203-256 (`cax_fields`), :302-316, :402
- Signature `cax_fields(array $v, ..., $isResub, array $actor)` (needs department for D5); update both callers :312, :402.
- Above Description (:221): `<select id="cea-type" name="request_type" required>` Choose type + 4 options; then `.cea-other` block with `<input id="cea-type-other" name="request_type_other" maxlength="60">` label "Specify type", hint; shown by `.cea-form:has(#cea-type option[value=OTHER]:checked)` (D6).
- :221-223 Description: keep textarea, hint -> "What needs LGT's approval, and why. 10 to 5000 characters."; add live counter `<span id="cea-desc-count" aria-live="polite">0 / 5000</span>` (small inline JS in the existing script block :631-651).
- :224-227 labels: "Requesting Department / Section (required)", "Receiving Department / Section (required)" + `required` on #2, blank option "Choose department"; #1 prefill per D5 when `$v` has no value.
- :230 pills: loop only NORMAL, URGENT, plus the row's legacy LOW/HIGH when `$isResub` and stored value is one of them (D3). :235 note "Urgent requests need a Date Needed and a short reason."
- :307 dt "Requesting department" -> "Your department".
- Check: `php -l`; render per UI gate.

### T7 LGT wording on page (karen) - ceo_approvals.php
- :267 title "LGT Approvals | ORDESK"; :278 h1 "LGT Approvals"; :279 "Ask LGT to approve a request and track what your department needs to do."; :281 aria-label; :293 keep "Only the CEO can approve..." (Keep table); :299 "LGT Approvals is not set up yet." / "...import the LGT Approvals migration..."; :304 "New request to LGT"; :313 "Send to LGT"; :334 "Next step: LGT approves, returns or declines this request."; :359/:398 "CEO comment" -> "LGT comment" (Keep table Q); :403 "Resubmit to LGT". Comment lines :2/:64/:83/:152 code-only, leave.
- View :344-351: add `<div><dt>Request type</dt><dd>` only when `ca_type_label($row) !== ''`. Lists :535, :577, :607: prepend `<span class="cea-typetag">label</span>` inside the description cell when label non-empty (D9).
- Other pages: ceo_approval_file.php:11 "LGT Approvals is not set up yet."; dashboard.php:839 "LGT Approvals", :850 "No LGT approval activity yet.", :851/:1573 "Open LGT Approvals ..."; helpers/admin_user_control.php:303-322 menu label 'CEO Approvals' -> 'LGT Ticketing' (matches real sidebar label sidebar.php:3000; CEO row :304 -> 'Approval', also what sidebar shows the CEO).
- Check: Grep `CEO` in these files = only Keep-table lines + code/comments/keys.

### T8 CSS (karen) - assets/ceo_approvals.css :15-28, :177-187; bump `?v=2.989` at ceo_approvals.php:271
- Read vault rules/ui-global-overrides.md first (labels/inputs 12px/850 !important ordesk-ui.css:255-285; textarea width accounting_payments.css:49). Prefix `.cea-page`.
- `.cea-page .cea-check`: bordered row (1px #cfdced, radius 8px, padding 12px 14px, min-height 48px, display flex, align-items center, width 100%, box-sizing border-box); checkbox + label vertically centred, per mockup LR-1/LR-2.
- `.cea-page .cea-form textarea#cea-desc { min-height: 160px; resize: vertical; }` with `overflow-y: hidden` NOT used if it hides text: use `field-sizing: content` fallback-free min-height; no scrollbar inside card (check `.cea-form` has no overflow:auto).
- `.cea-other` (hidden/shown like `.cea-urgent`), `.cea-typetag` small chip, `overflow-wrap:anywhere`, max-width capped (no nowrap overflow).
- Mobile: existing breakpoint :46 pills; check type select + bordered row at 375px.
- Check: render desktop + mobile via vault tools/ui-render (UI gate), compare to LR-1/LR-2, delete shots.

### T9 Final batch (main)
- One `php -l` over: helpers/ceo_approvals.php, ceo_approvals.php, helpers/live_notifications.php, ceo_approval_file.php, dashboard.php, helpers/admin_user_control.php, tasks/ceo-approval-tickets/check.php + one check.php run.

## Impact / Heads-up (check per item)
- H1 #1 prefilled with own dept -> requester's own section becomes an involved row -> gets "To Act" tab count (`ca_counts` :346-348), CEO_ACT bell (live_notifications :945-946), sidebar badge (sidebar.php:2996) and Mark Done on its own approved request. Is that wanted? (Q1). Not checked in UI.
- H2 Resubmit path (ceo_approvals.php:395-405, `ca_resubmit` :258): old row with NULL type and only #1 -> form shows blank type and blank #2, user must fill both (server rejects otherwise); legacy LOW/HIGH preserved by D3. check.php covers.
- H3 My Requests / Involved / Queue lists (:535, :577, :607): NULL type = no tag; queue priority filter :462 keeps 4 options for old rows; overview "Urgent / High" KPI :502/:521 still counts HIGH. Label could read "Urgent" only later.
- H4 Bell (live_notifications :933-949 + JS :476): column guard so bell works before the SQL import; fingerprint list :281 unchanged (type does not change after submit except on resubmit, which already bumps updated_at).
- H5 Download/export: none exists (D8).
- H6 Old rows NULL type everywhere: `ca_type_label` returns '' -> view row hidden, list tag hidden, bell text unchanged. Before import: `ca_has_type` false -> create still works, type validated but not stored (same as budget V2.979). Tell John to import before go-live.
- H7 Name collision: helpers/accounting_cash_advances.php also defines ca_* (ca_clean_input, ca_create...). New helper names `ca_request_types`, `ca_has_type`, `ca_type_label` are not in that file (grep confirmed list :8-285). Keep it so.

## Keep "CEO" (role/person) - John to confirm, default shown
| Where | Text | Default |
|---|---|---|
| sidebar.php:298 | "CEO • Executive" workspace label | keep (role) |
| helpers/ceo_approvals.php:240 | "Only the CEO can decide on requests." | keep (role) |
| ceo_approvals.php:293 | "System Admin view. Only the CEO can approve, return or decline requests." | keep (role) |
| ceo_approvals.php:359, :398 | "CEO comment" | rename "LGT comment" |
| live_notifications.php:943, :946 | "CEO decision" / "approved by the CEO" | rename "LGT decision" / "approved by LGT" |
| admin_users_control.php:23 | role label 'CEO' | keep (role) |
helpers/access.php: 10 hits are code/comments/keys only, no user-facing text -> no change. sidebar.php: 8 hits code/comments + :298; on-screen link label already "LGT Ticketing"/"Approval".

## Risks
- Migration not imported on live -> type silently not stored (H6). Mitigate: ZIP note + page still works.
- Bell map drift vs `ca_request_types()` -> check.php assert (D7).
- Making #2 required blocks resubmit of old one-dept rows until user picks one (intended per spec).

## Open questions
- Q1 H1: should the requester's own dept be an involved (To Act) row, or should #1 be display-only? Default: keep as approved (involved row).
- Q2 Page title "LGT Approvals" vs sidebar "LGT Ticketing". Default: "LGT Approvals" on page, sidebar unchanged.
- Q3 Keep table above (CEO comment / bell wording). Default as shown.
- Q4 Bell shows raw "CEO-0001": strip to "0001" like the page? Default: strip (display only, DB unchanged).

## Later (not MVP)
- Filter/KPI by request type (no ask). Hide Low/High from queue filter once no old rows remain. Export (none exists).

## Not verified
- Mockup canvas not opened by planner (karen must build from LR-1/LR-2 as is). Live DB engine (MySQL vs MariaDB) not checked.

## JOHN FINAL DECISIONS 2026-12-03 (override anything above that differs)
1. Requesting Department/Section: NO auto prefill. Blank "Choose department / section", required; user picks. (H1 involved-own-section problem gone.)
2. Page title "LGT Approvals"; sidebar item stays "LGT Ticketing".
3. ALL on-screen "CEO" wording becomes "LGT", including the role-name spots (sidebar.php :298, helpers/ceo_approvals.php :240, ceo_approvals.php :293, "CEO comment", "CEO decision"). DB values/keys/URLs/file names unchanged.
4. Request number DISPLAY = "LGT-001" (3-digit pad, grows past 999; strip CEO- prefix from DB value CEO-0001 and re-pad) on page, lists, view, bell/notifications. DB value stays CEO-0001. Search must match 001, 0001, LGT-001, CEO-0001.
