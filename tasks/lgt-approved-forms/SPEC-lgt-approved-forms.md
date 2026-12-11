# SPEC - LGT Approved Forms (APPROVED by John 2026-12-11)

Mockups (approved, sample data): https://claude.ai/artifact/5s5nvSzRWHvPJMZ8v2k9Wc  (Option B = list, D = single form, E = PDF page order)
No schema change. English-only UI. Anything below not listed = unchanged.

## Goal
Once LGT approves a request, the requester can download its Approval Form right away (to file in NetSuite). They can also pick several approved requests and get them on ONE combined form, or as separate forms, optionally with each request's attachment appended.

## Decisions (John)
1. Form opens at status APPROVED (today `ceo_approval_form.php:20` also requires `ca_completed`). Remove that extra gate. No "Pending sections" display; signature block = requester + LGT approval only when sections are not done (keep receiver signatures only for sections already Done).
2. Prominent green banner at top of form: check icon, "APPROVED BY LGT", "<approver name> · <date>" (NO "Cleared for processing..." line). Plus boxed green "APPROVED" stamp in the signature row.
3. Only the REQUESTER (the person who filed the ticket) can download/see the batch list of their approved requests. Reuse `ca_can_view` for single form; the list filters requester_id = current user.
4. New page "Approved Requests" (Option B): cards with checkbox + per-card "Download form"; period picker = dashboard standard (Monthly/Quarterly/Yearly + checkbox All/Clear, default Monthly/All); blue summary strip "N selected - Total - max 20" with two buttons: "Combined form (1 page)" and "Separate forms (1 PDF)". Max 20 per download (enforce server-side AND client-side).
5. Combined form = ONE page: banner "ALL N APPROVED BY LGT", header (requester, dept, date printed), one block per request (no., payee, description, amount, green APPROVED by <name> · date), total, printed date.
6. Separate forms = one PDF, one page per request (same layout as single form).
7. Single request form page (Option D): form + ATTACHMENT section below it showing filename/size + inline preview (same preview as the ticket view). Checkbox "Include attachment" default ON next to Download PDF / JPEG / Print.
8. "Include attachment" in PDF downloads: browser pdf-lib appends attachment pages after the form (combined: after page 1 in request order, labeled "LGT-0101 attachment"; separate: after each form). PDF + JPG + PNG are embedded. doc/docx/xls/xlsx/pptx cannot be merged: add a page "Attachment not included" with filename + "Download it separately from the ticket" (never skip silently).
9. Attachment bytes fetched through `ceo_approval_file.php?id=` (permission checked, IDOR safe); no new file endpoint unless unavoidable.

## Reuse
- `ceo_approval_form.php` (html2canvas + pdf-lib engine, `data-adt-dl`), `helpers/ceo_approvals.php` (`ca_get`, `ca_can_view`, `ca_actor`, `ca_display_no`, `ca_type_label`), `ceo_approvals.php:412` (button "Download approval form" -> show at APPROVED, not only completed), `assets/accounting_payments.css`, `assets/admin_tickets.css`.
- Menu/tab: add entry/tab for Approved Requests where the requester sees LGT Approval (remove-everywhere rule: sidebar AND page tabs, role-hidden items).

## Out of scope
Schema, approvals logic, receiver/payment flow, Word/Excel conversion, ZIP output, non-requester access.

## Open questions
None blocking. Heads-up items for plan: sidebar/tabs for requester role, mobile layout of cards/strip/banner, ordesk-ui.css global overrides (read vault rules/ui-global-overrides.md before CSS), large-attachment performance (20 x PDFs in browser).
