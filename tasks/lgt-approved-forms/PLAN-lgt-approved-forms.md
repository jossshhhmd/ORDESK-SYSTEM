# PLAN - LGT Approved Forms (from SPEC-lgt-approved-forms.md, approved 2026-12-11)
No schema / permission-matrix / payment change. English-only UI. Line numbers verified 2026-12-11; re-Grep before editing.

## Decisions
1. Page location: NEW MODE `approved` inside `ceo_approvals.php` (NOT a new file, NOT a new sidebar entry). Reason: sidebar has ONE LGT Approval link (`sidebar.php:2067`), tabs live only in `ceo_approvals.php:341-350`; a mode reuses flash/header/tab/layout and needs no sidebar badge or role-menu work. Tab "Approved Requests" added in the non-queue branch (after "My Requests", line ~346). Queue users (CEO/Admin) never see it (mode forced to queue at line 103).
2. Batch output page: NEW `ceo_approved_forms.php?ids=1,2,3&layout=combined|separate&att=1&auto=1` (server-rendered HTML, same html2canvas + pdf-lib engine). Server renders the pages, client builds the PDF. This is also the server-side enforcement point (no JSON data endpoint needed - lazier, one gate):
   - login + `ordesk_require_module_access("CEO_APPROVALS")` (copy form lines 12-13);
   - parse ids: ints, unique, `> 0`; empty -> 404; `count > 20` -> HTTP 400 "Select up to 20 requests." (never truncate silently);
   - ONE query: `SELECT id FROM ceo_approvals WHERE id IN (...) AND requester_id=? AND status='APPROVED'` with `ca_actor()['user_id']`; any requested id missing from result -> 404 (no leak of which exist). Admin/CEO/department peers are NOT allowed here (requester-only, spec 3); no `ca_can_view` shortcut. Then `ca_get` each for the full row.
3. Client PDF build (inline JS on `ceo_approved_forms.php`, same shape as `ceo_approval_form.php:120-152`):
   - ONE html2canvas pass per `[data-adt-page]` (combined = 1 element, separate = N, sequential, scale 2, JPEG 0.92); drop each canvas after embedJpg (memory).
   - When `att=1`, per request fetch `ceo_approval_file.php?id=<id>` (same-origin, cookies, permission re-checked server-side). Server prints `data-file-mime/-name/-size` per request:
     - `application/pdf` -> `PDFDocument.load(bytes)` + `pdf.copyPages` / `addPage`.
     - `image/jpeg` -> `embedJpg`, `image/png` -> `embedPng`, fit A4 with 28pt margin (math of form lines 141-143).
     - label "LGT-0101 attachment": Helvetica 10pt gray text in the top margin of the first attachment page.
     - anything else (doc/docx/xls/xlsx/pptx) OR fetch/parse error -> page "Attachment not included" + filename + "Download it separately from the ticket". Never skipped silently.
   - Order: combined = page 1 then attachments in request order; separate = form, its attachment, next form...
   - Guard: sequential; attachment > 15 MB (`file_size`) -> notice page instead of loading; progress text "Preparing 3 of 12...".
4. Single form: reuse `ceo_approval_form.php` (gate change + banner + ATTACHMENT section + checkbox). Move the card markup + `ceaf_title` into a helper in `helpers/ceo_approvals.php` so the batch page reuses it (no duplicate helper).
5. Period picker: reuse `A.mountPeriods` (`assets/audit_directory_insights.js`, called at `assets/lgt_dashboard.js:185`; container `<div class="adir-period-toolbar" data-ld-periods>` as `ceo_approvals.php:816`): Monthly/Quarterly/Yearly + checkbox All/Clear, default Monthly/All. Karen checks `mountPeriods` signature first; if too coupled to the chart model, same markup/classes + small own handler filtering cards by `data-date`.
6. CSS: new rules ONLY in `assets/ceo_approvals.css` (prefix `.cea-ap-*` list/strip/cards, `.ceaf-*` banner/stamp/combined/attachment). Overwrite same filename, bump `?v=`: `2.1019` -> `2.1020` at `ceo_approvals.php:331` and at the new `<link>` in `ceo_approval_form.php` and `ceo_approved_forms.php` (form pages do not load it today). Do NOT edit accounting_payments.css / admin_tickets.css (shared). Before CSS read vault `rules/ui-global-overrides.md`; prefix `.ap-page`, tabs wrap, no inner scrollbar. New JS gets its own `?v=`.

## Tasks (ordered)
T1 [veronica] `helpers/ceo_approvals.php` (append near `ca_completed`, lines ~189-199):
   - `ca_approved_mine($conn, array $a)`: `status='APPROVED' AND requester_id=?` ORDER BY decided_at DESC, LIMIT 500, via `ca_attach_involved` (pattern `ca_list` 611-641); [] if user_id<=0.
   - `ca_approved_for_requester($conn, array $ids, int $uid)`: Decision 2 query, returns rows or null on any mismatch; const `CA_BATCH_MAX = 20`.
   - move `ceaf_title()` (form 22-28) + card render (form 70-116) here.
   Check: `php -l`; scenarios below.
T2 [veronica] `ceo_approval_form.php` lines 1-3, 20, 56-67, 105-114, 120-152:
   - L20: keep `ca_can_view`; gate becomes `status !== "APPROVED"` only -> not_found "The approval form is available once LGT approves the request." (drop `ca_completed`).
   - L105-114: show receiver signatures only when `$i["status"]==="DONE"`; no "Pending" text; add boxed `.ceaf-stamp` "APPROVED" in the signature row.
   - Banner at top inside `[data-adt-page]` (so it exports/prints): check icon, "APPROVED BY LGT", `<approver> . <date>` from `$userName($row["decided_by"])` / `$fmtDate($row["decided_at"])`. No "Cleared for processing" line.
   - ATTACHMENT section after the form card (outside `[data-adt-page]`): filename + size (text as `ceo_approvals.php:474`), preview markup reused from `ceo_approvals.php:472-476`; checkbox "Include attachment" default checked beside buttons (L63-65).
   Check: `php -l`; scenario 1.
T3 [karen, after T2] JS: extend `ceo_approval_form.php:120-152` (pdf + checkbox -> append attachment, Decision 3). Shared routine in new `assets/lgt_approved.js` (`LgtAppr.appendAttachment(pdf, {id,mime,name,size,label})`), loaded by both form pages. JPEG download ignores attachment.
T4 [veronica] `ceo_approvals.php`:
   - L101-105: add `"approved"` to allowed modes; `if ($isQueueUser && $mode==="approved") $mode="queue";`.
   - L198-204: `elseif ($mode==="approved") $rows = ca_approved_mine($conn,$actor);`.
   - L346: tab `<a href="?mode=approved">Approved Requests</a>` (non-queue only, same `ap-on`/`aria-current` pattern).
   - L412: condition becomes `$st === "APPROVED"` (drop `&& ca_completed($row)`). L27, L84, L420 (Completed chip/text) UNCHANGED.
   - L331 bump css v; script tags near L973-974 (load period script + `lgt_approved.js` only for mode=approved).
T5 [karen] `ceo_approvals.php` new `elseif ($mode === "approved")` section + CSS in `assets/ceo_approvals.css`: period toolbar; card list (checkbox, no., payee, 2-line description, amount, "APPROVED by X . date", per-card "Download form" -> `ceo_approval_form.php?id=`); blue strip "N selected - Total - max 20" + "Include attachment" checkbox + buttons "Combined form (1 page)" / "Separate forms (1 PDF)" -> `ceo_approved_forms.php?...&auto=1`. JS: buttons disabled at 0, 21st checkbox blocked with inline notice. Empty ("No approved requests in this period.") + load-error states. Strip/cards stack on mobile, no horizontal scroll. Render desktop + mobile (vault `tools/ui-render/`, max 2 shots), delete shots/scratch DB.
T6 [veronica + karen for markup] NEW `ceo_approved_forms.php`: bootstrap/login/module gate (copy form 4-14), Decision 2 validation. `layout=combined`: ONE `[data-adt-page]` (banner "ALL N APPROVED BY LGT", header requester/dept/date printed, per-request block: no., payee, description clamped, amount, green APPROVED by X . date, total, printed date). `layout=separate`: N `[data-adt-page]` via the shared card helper. Buttons Download PDF / Print; auto-start PDF on `&auto=1`; progress text; same error alert as form line 68. Back link `ceo_approvals.php?mode=approved`. Scripts: html2canvas + pdf-lib (`assets/vendor/report/`) + `lgt_approved.js`.
T7 [dume] `tasks/lgt-approved-forms/check.php` (own fixture DB dropped at end; pattern `tasks/lgt-treasury/check_form.php`), max 3 scenarios:
   1. APPROVED request with a receiver still OPEN: requester + a `ca_can_view` peer get 200 on `ceo_approval_form.php`; PENDING -> 404; output has "APPROVED BY LGT" + approver name, no "Pending".
   2. Batch page: requester, 3 own APPROVED ids -> 200 with 3 `data-adt-page` (separate) / 1 (combined); 21 ids -> 400; another user's APPROVED id, a PENDING id, a missing id -> 404; CEO/Admin session -> 404.
   3. `ceo_approvals.php?mode=approved` as requester lists only own APPROVED rows; CEO lands on queue; `ceo_approval_file.php?id=` still 403 for a non-involved user and 200 for the requester.
   PDF/attachment merge is browser-only: not covered (one manual run by John: 1 PDF + 1 docx).
Final: ONE `php -l` batch (helpers/ceo_approvals.php, ceo_approval_form.php, ceo_approved_forms.php, ceo_approvals.php) + ONE check.php run.

## Impact / Heads-up
- `ca_completed` callers (`ceo_approvals.php:27,84,412,420,423`, `ceo_approval_form.php:20`, check files) -> only L412 + form L20 change; Completed chip/treasury text stay -> re-Grep; `ceo-approval-tickets/check.php` and `lgt-treasury/check_form.php` (20 refs) may assert the old not-completed 404: update that one assertion to the new rule, weaken nothing else.
- Sidebar link/badge (`sidebar.php:2057-2068`) and `helpers/live_notifications.php` -> no new menu item, so unchanged; a separate permission row/menu item would need John approval.
- Role-hidden menu + tabs -> tab only for non-queue users (L342-349); L103 mode redirect keeps CEO/Admin on queue; test Admin Access acting-as requester (batch uses effective `ca_actor()['user_id']`).
- Collapsed/mobile sidebar, admin banner, margins -> both form pages and the new section use `.main.ap-page` (sidebar real width 293/105); render desktop + mobile; strip/banner wrap; last column inside card.
- CSS/JS -> `ceo_approvals.css` is shared by every mode: only new prefixed classes; vault `ui-global-overrides.md` `!important` rules (th/td, GET-form buttons, `.ap-page .card`) -> prefix `.ap-page`, real `<button>`/`.btn`; `adt-*` classes are shared with `admin_ticket_form.php`, do not edit.

## Risks
- IDOR/permission: batch ids are client-supplied -> one SQL scoped by `requester_id` + status, server count cap, uniform 404; attachment bytes only via `ceo_approval_file.php` (`ca_can_view`). Opening the form at APPROVED widens nothing: same viewers as the request itself.
- Memory: up to 20 x (html2canvas scale 2 + PDF attachments) in one tab -> sequential, free canvases, 15 MB cap per attachment with notice page, progress text; error alert suggests fewer selections or Print.
- Combined page overflow with 20 long descriptions -> clamp description, compact rows, shrink-to-fit math from form lines 141-143.
- Corrupt/encrypted attachment PDF -> pdf-lib throws -> caught -> "Attachment not included" page.

## NOT done (Later)
Word/Excel-to-PDF conversion, ZIP output, CEO/department/non-requester batch access, server-side PDF generation, paging past 500 rows, new sidebar entry/badge, schema or permission rows, "Pending sections" display, JSON endpoint, JPEG output for batch.

## Open questions
- Plan assumes the "Include attachment" checkbox also sits in the list strip (default ON). Not blocking.
