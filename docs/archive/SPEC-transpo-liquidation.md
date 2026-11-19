# Spec: Transpo Liquidation (Audit Calendar, module id `transpo-liquidation`)

Status: DRAFT v1 (13 Nov 2026) - waiting for John's approval. No code, no SQL until approved.
Source: TC answers + John follow-ups 12 Nov (vault `plans/transpo-liquidation-tc-questions.md`). Build order: after `schedule-kpi-dashboard` (live V2.862).
Needs **1 schema migration (ask first)** and touches **money** -> John approves both.

## Goal
Replace the manual TRANSPO LIQUIDATION sheet. Flow (TC answer 7 + follow-up 2):
1. **P2P rate master** = official rate (fare + meal allowance) per H.O -> Branch route (TC answer 3).
2. **Weekly advance**: next week's transpo is released this week, in cash, as one weekly release with one receiving signature, **itemized one line per branch visit**. Each line is prefilled from the P2P H.O -> Branch rate; TC can change it (manual entry, answer 1).
3. **Liquidation**: per line, enter the **actual fare paid** (actual route may differ, answer 2; two branches in one day = actual fare, not full rate, answer 4).
4. **Return / Additional**: excess is returned by the employee, shortage is paid additionally.

## Users and permission (server-side, every POST and every read)
| Who | Can do | Server check (reuse, no new helper) |
|---|---|---|
| Team Coordinator (raw role `TC`, Audit) | Rate master CRUD, create/edit releases, liquidate, settle, upload attachments | `$canManage && acal_can_reset_import()` (same gate as `save_master_item`, `audit_calendar.php:134`). Raw role, not the MANAGER alias |
| Specialist = any admin-level account (follow-up 1) | Same as TC | `ordesk_is_admin()` inside `acal_can_reset_import()` (`audit_calendar.php:41`) |
| Audit staff (STAFF) | Read-only: own released advance, liquidated amount, amount to return / additional (follow-up 3) | Existing POST block (`audit_calendar.php:20`); reads filtered to the signed-in employee only |
| Other Audit coordinators (MANAGER / TC-alias without raw TC) | Nothing by default (tab hidden + 403) | See Open question 7 |
No separate approval step (TC answer 6 names only who creates). Every money change writes who/when.

## MVP (build now)
1. **P2P rates** list in Audit Settings (`view=import`, next to H.O sections / Reasons of change): add, edit, deactivate (never delete). Fields: branch (from branch list -> auto-fills Company + Area), route label (e.g. "H.O - Jose"), vehicle/notes, fare, meal allowance, total (computed, read-only).
2. **Transpo Liquidation tab** (`workspace=transpo`), one week at a time (week picker + list of weeks):
   - "Prepare release" for a week: one release per employee (see Open question 1). Lines prefilled from that week's **Onsite** schedule rows x active P2P rate. H.O schedules never get lines (answer 5). Lines can be added by hand (unscheduled visit), edited, or removed while the release is Draft.
   - "Mark released" (date + receiver) -> advance amounts lock.
   - Liquidate each line: actual fare, actual meal, actual route (text), line status: `Visited`, `Absent` (actual 0), `Cancelled before trip` (actual 0), `Cancelled at branch` (actual entered, still paid, answer 5).
   - Attachments (receipts + DTR, follow-up 4) required before a release can be marked Liquidated.
   - Totals: Advance, Actual, **Return** or **Additional**, then "Mark settled" (date) -> release locked.
3. **My Transpo** read-only panel in `view=mine` for staff: per week Advance / Liquidated / To return or Additional / Status.
4. **Download Excel** of liquidations in the old sheet layout (Employee code, Name, one column per Company, TOTAL) for the chosen period.

## Money rules (explicit)
- Stored as `DECIMAL(12,2)`; PHP computes in integer centavos (no floats). Input: number >= 0, max 2 decimals, max 99,999.99 per amount; anything else is rejected with a message (no silent rounding).
- Line advance = advance fare + advance meal. Line actual = actual fare + actual meal (0 for Absent / Cancelled before trip).
- Release balance = sum(actual) - sum(advance). `< 0` -> **Return** |balance| by employee; `> 0` -> **Additional** to employee; `0` -> Settled even.
- Released lines keep a **snapshot** of the rate amounts; editing the P2P master later never changes a released or settled line.
- Status order: `DRAFT -> RELEASED -> LIQUIDATED -> SETTLED`. Only DRAFT edits advance lines; only RELEASED edits actuals; SETTLED is read-only.

## Data model - SCHEMA, needs John's approval
One file: `migrations/V2_863_audit_transpo_liquidation.sql` (additive, InnoDB, utf8mb4; John imports; never resent once imported). Code checks the tables exist (like `ash_require_ready`) and shows "Transpo is not set up yet" instead of failing.
- `audit_transpo_rates`: id, route_type (`HO_BRANCH` in MVP), branch_code, company, area, route_label, vehicle_notes, fare_amount DECIMAL(10,2), meal_amount DECIMAL(10,2), active, sort, updated_by, updated_at. UNIQUE(route_type, branch_code).
- `audit_transpo_releases`: id, week_start DATE (Monday), week_end DATE, employee_id (audit_directory.id), employee_code, employee_name, status, released_at, released_by, received_by_name, liquidated_at, settled_at, settled_by, created_by, created_at, updated_at. UNIQUE(week_start, employee_id).
- `audit_transpo_lines`: id, release_id, visit_date, inventory_id NULL (audit_cal_inventories.id; NULL = manual line), branch_code, company, route_label, rate_id NULL, adv_fare, adv_meal, act_fare NULL, act_meal NULL, actual_route, line_status, remarks, updated_by, updated_at. KEY(release_id).
- `audit_transpo_files`: id, release_id, line_id NULL, kind (`RECEIPT` / `DTR` / `SIGNED_RELEASE`), original_name, stored_name, mime, size_bytes, uploaded_by, created_at. Files saved in a private upload folder via `ordesk_validate_uploaded_file` + `ordesk_ensure_upload_dir` (`helpers/upload.php:133,231`), served only through an authenticated, permission-checked download.
No change to existing tables.

## UI (English only, inline panels only, no slide drawers, body >= 16px, tap targets >= 44px)
States: loading ("Loading transpo..."), empty ("No releases for this week. Prepare release" / "No P2P rates yet. Add rates in Audit Settings"), error (inline red note with the server message), not-set-up (migration notice for TC/admin, plain "Not available yet" for staff).

Desktop:
```
Audit Calendar > Transpo Liquidation                     [Download Excel]
[Week: Nov 16 - Nov 22 v]  [Prepare release]   Period: [x]Monthly [ ]Quarterly [ ]Yearly  All | Clear
+------------------------------------------------------------------------+
| Employee        Status       Advance   Actual   Return / Additional    |
| 0123 Dela Cruz  RELEASED      816.00       -         -        [Open v] |
| 0456 Santos     LIQUIDATED    544.00   600.00   Additional 56.00 [Open]|
+------------------------------------------------------------------------+
| v 0123 Dela Cruz (inline panel)                                         |
| Date    Branch  Route       Advance  Actual fare+meal  Status   Files   |
| Nov 17  JOSE    H.O - Jose   272.00  [250.00]          Visited  2 files |
| Nov 18  PERU    H.O - Peru   272.00  [ 0.00 ]          Absent   -       |
| Totals: Advance 816.00 | Actual 550.00 | Return 266.00                  |
| [Upload receipt/DTR] [Save liquidation] [Mark settled]                  |
+------------------------------------------------------------------------+
```
Mobile (stacked cards, no horizontal scroll):
```
Transpo Liquidation
[Week: Nov 16-22 v]
+------------------------------+
| 0123 Dela Cruz   RELEASED    |
| Advance 816.00               |
| Actual   550.00              |
| Return   266.00              |
| [Open]                       |
+------------------------------+
| Nov 17 JOSE  Adv 272.00      |
| Actual [250.00]  Visited v   |
| [Upload receipt]             |
+------------------------------+
```

## Download Report
Dashboard standard picker (Monthly / Quarterly / Yearly checkboxes, All / Clear, default Monthly / All) + From-To, same choice in the download. Excel: one block per week ("DATE COVERED"), rows = employees, columns = companies, TOTAL; second sheet = line detail (advance, actual, return/additional). No charts in MVP.

## Later (not now)
- Branch -> Branch / Branch -> City Hall rate lists as separate route types (MVP keeps the actual route as text).
- Import the P2P / Transpo Matrix sheets from the workbook (importer still ignores them, `helpers/audit_calendar.php:551`).
- Transpo cost bars on the Audit Dashboard (Charges bar design).
- Permit bulk import (separate module).

## Acceptance criteria
1. Only raw TC or admin can create/edit rates, releases, liquidations, settlements and uploads; STAFF and other coordinators get 403 on every transpo POST and on other employees' data.
2. Prepare release for a week creates one line per Onsite visit of that employee with the active P2P amount; H.O schedules create no line; manual lines can be added.
3. Totals match the money rules to the centavo; inputs with > 2 decimals or negative values are rejected.
4. Editing a P2P rate after release does not change released or settled lines.
5. A release cannot be marked Liquidated without at least one receipt and one DTR file; SETTLED releases are read-only.
6. Staff see only their own weeks (Advance, Liquidated, To return / Additional, Status) read-only.
7. Download Excel totals equal the tab totals for the same period.
8. Without the migration, the page still loads and shows the set-up notice.

## Checks (one batch)
`php -l` on all changed PHP in one command; `node --check` on changed JS; one `php tasks/transpo-liquidation/check.php` (fixture DB, drops itself). Scenarios (max 3):
1. **Money**: 3 lines at 272.00 advance, actual 250.00 / 300.00 / Absent -> Advance 816.00, Actual 550.00, Return 266.00; shortage case -> Additional; `12.345` and `-1` rejected.
2. **Permission**: STAFF POST, MANAGER-alias POST -> 403; raw TC and admin -> allowed; staff read returns only own release.
3. **Prefill + lock**: week with Onsite, H.O and cancelled rows -> only Onsite lines; rate edited after release -> line unchanged; settled release edit -> rejected.

## Impact / Heads-up
1. POST gate `audit_calendar.php:20` -> `af_coordinator()` lets MANAGER-alias coordinators post, so each new transpo action must add `acal_can_reset_import()` itself (as `:134`) -> checked (pattern exists).
2. Sidebar `sidebar.php:2526-2545` -> dropdown shows only for `ordesk_can_manage_audit_personnel()`; pure admin gets a plain link, non-TC coordinators would see a link they cannot use -> new link must be gated by the same TC/admin check, and the in-page tab list (`audit_calendar.php:621`) too (hide everywhere, no dead ends) -> checked, not built.
3. Prefill source: `audit_cal_inventories.physical_by` is a free-text name (`helpers/audit_calendar.php:144`), not an employee id -> name/alias mismatch can miss or double a visit; prefill must be reviewed in Draft, never auto-released -> checked, mapping rule not verified.
4. Schedule edits after release (history, V2.856) -> a moved/cancelled visit does not update a released line; the panel should flag "schedule changed" -> not checked.
5. Cache bump to `?v=2.863` -> `tasks/schedule-kpi-dashboard/check.php:105` asserts `v=2.862` and will fail; update that assertion to the new version (do not delete it) -> checked.

## Suggestions (bug-preventing, optional)
- Unique (week_start, employee_id) and (route_type, branch_code) keys stop double releases / duplicate rates.
- Show the computed total next to each input live, but save only server-computed totals.
- Log every status change (who/when) in `audit_cal_logs` instead of a new log table.

## Better idea (max 3)
1. **(Recommended)** Printable "Weekly Release Sheet" (one row per employee, itemized visits, signature line) from the same release data, so the paper signature matches the system and its scan is the `SIGNED_RELEASE` file.
2. Keep P2P rate history (effective-from date) instead of edit-in-place, so a fare hike date is traceable.
3. Show "To return" totals as a small card on the TC Dashboard so unsettled cash is visible.

## Decisions (John, 2026-11-13: "ok sa lahat ng recommended, approve")
Status: APPROVED.
1. One release per employee per week, each with its own receiving signature.
2. Receiving proof = upload photo/scan of the signed sheet (SIGNED_RELEASE file).
3. Pesos with centavos, 2 decimals, no rounding.
4. Same TC may mark Settled; no second approval.
5. Settled = locked; admin-only reopen with a required reason.
6. Receipts + DTR attached per release; JPG/PNG/PDF at the existing upload size limit.
7. Non-TC/non-admin audit coordinators: tab hidden (sidebar + in-page tabs).
8. Week = Monday-Sunday. P2P rates are typed by TC in the MVP (no recommendation was given; main picked the smaller option; workbook import = Later).
Better idea 1 (recommended) is IN scope: printable Weekly Release Sheet from the release data.
