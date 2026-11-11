# SPEC: Audit Calendar - Schedule Creation page + H.O. Department/Section/Reason

Status: APPROVED (11 Nov 2026, John) - built locally by Claude, V2.830; not live.

## 1. Objective
Audit managers (users who can manage the Audit Calendar) create Head Office and On-site schedules from a dedicated page instead of only the Calendar drawer, and Head Office schedules capture *what* the visit is for: Department -> Section -> Reason of visit, plus a real Start/End time.

Decisions from John (11 Nov):
- New sidebar link **Audit Calendar > Schedule Creation**. The Calendar day panel drawer (Head Office / On-site buttons) **stays as is** too (both paths).
- Time = **Start and End time pickers, required** (H.O.). No free typing.
- "H.O. section" renamed **Section**, fed by a **Department** picker first.
- Reason of visit: **T.O (Turn Over), Product Inventory, Borrowed (Support), Special Audit Request, Other**. Remarks box shown for **all reasons, optional**; **required for Product Inventory**.
- Department/Section/Reason applies to **Head Office only**. On-site keeps its current flow (just also reachable from the new page).

## 2. Data (fixed lists, English UI)
| Department | Sections (code -> label) |
|---|---|
| Finance | FIN_AUD Audit, FIN_ACC Accounting, FIN_CASH Cash Management, FIN_BILL Billing |
| Manpower Planning | MP_MIS MIS, MP_PMBBD PMBBD, MP_ADMIN Admin |
| Stock Management | SM_SW SW SM, SM_OCA Ocampos SM, PR_SW Prod SW, PR_OCA Prod Ocampos |
| Online and Marketing Department | OM_CRE Online Creatives, OM_RET Retail Marketing, OM_DIG Digital Marketing |

- Codes are <= 8 chars to fit existing `audit_cal_assignment_instructions.section_code VARCHAR(8)` -> **no schema change**.
- Old codes `SM_OFJI`, `SW_PROD`, `ALL` stay in the label map as legacy (read-only) so saved history still shows its label; they are not offered in the form. `SM_SW` keeps its code, label becomes "SW SM".
- Reasons (code -> label): TO "T.O (Turn Over)", PI "Product Inventory", BS "Borrowed (Support)", SAR "Special Audit Request", OTH "Other". Remarks max 60 chars.

## 3. Behaviour
- `audit_calendar.php?workspace=create` renders an inline form (no slide drawer): tabs Head Office | On-site, Date (prefilled from `?date=` if valid), back link to Calendar. Same personnel list + per-person work instructions as today (reuse existing markup/JS).
- H.O. fields in order: Date, Start time, End time (`<input type="time">`), Department, Section (disabled until Department chosen, lists only that department), Reason of visit, Remarks.
- Server (`acn_create_ho`) validates: section code in the new active list; reason in list; start/end valid `HH:MM` and end > start; remarks required when reason = Product Inventory; trims to 60.
- Saved daily activity text: `H.O - {Department} · {Section} / {Reason}[: remarks] / HH:MM-HH:MM` (max ~150 chars, fits VARCHAR(190)). Instruction rows store the new section code.
- Drawer form in Calendar gets the same new fields (same JS builder), so both entry points save identically.
- Sidebar: new link "Schedule Creation" under Audit Calendar, shown only to users who can manage the calendar; active state on `workspace=create`.
- Idempotent retry (`request_key`) and conflict checks unchanged.

## 4. Files (expected)
- `helpers/audit_calendar_instructions.php` - department/section/reason maps (+legacy labels).
- `helpers/audit_calendar_requests.php` - `acn_create_ho` validation + activity text.
- `audit_calendar.php` - `workspace=create` page, POST fields.
- `assets/audit_calendar.js` - shared H.O. form builder: time pickers, cascading selects, remarks rule.
- `assets/audit_calendar.css` - small inline-page styles only if needed (?v bump, same filename).
- `sidebar.php` - Schedule Creation link.
- `tasks/general-audit-calendar/instructions.test.php` - update section loop to new codes + reason/time cases.

## 5. Testing
- `php -l` on every changed PHP file (one command); `node --check assets/audit_calendar.js`.
- Extend `instructions.test.php`: valid save per department; missing reason / bad time / end<=start / Product Inventory without remarks rejected; legacy code shows label but cannot be saved.
- No browser test unless John asks.

## 6. Boundaries
- Always: English-only UI text; inline panels (no new drawers); reuse existing personnel/instruction flow.
- Ask first: any schema change (e.g. separate reason/time columns for reporting), changing On-site flow.
- Never: commit/deploy, rewrite old saved records, remove the Calendar drawer.

## Open / not in scope
- Reports/filters by Department or Reason (data only lives in the activity text; separate columns would need schema -> ask first).
- Editing the department list from an admin screen (hard-coded list for now).
