# Spec: Audit Schedule KPI Dashboard + Schedule History (TC request, email 12 Nov 2026)

Status: DRAFT v2 (TC answers 12 Nov) - waiting for John's approval. No code until approved.
v2 adds three foundation modules that need **schema changes (ask first)**.

## Phase 0 - Capability map

| Module id | Responsibility | Depends on |
|---|---|---|
| schedule-history-trail | Every create / edit / cancel of an Audit Schedule entry (Onsite inventory + H.O + daily) is saved as a history row; edit/cancel requires a **Reason of change** | - |
| leave-pay-type | Leave split into **Leave with pay** / **Leave without pay** (advance leave request + reason of change) | schedule-history-trail |
| ho-section-master | Master record of H.O sections: Department, Section, Company (like branch master auto-fills Company + Area). Clicking a section auto-fills Department + Company | - |
| schedule-kpi-dashboard | KPI dashboard (Onsite, H.O, Changes, Personnel) with date range + Monthly/Quarterly/Yearly + Download Report | all three above |
| transpo-liquidation | Transpo Liquidation tab from transpo matrix | schedule-kpi-dashboard (later) |
| permit-bulk-import | Review intern's Permit work, bulk data | none (later, ask in GC) |

Build order: schedule-history-trail -> leave-pay-type + ho-section-master -> schedule-kpi-dashboard -> transpo-liquidation -> permit-bulk-import.

## TC answers (12 Nov) -> requirements
1. **Absent / Leave come from the Reason of change.** When a scheduled entry is edited or cancelled, the user must pick why:
   `Absent`, `Leave with pay`, `Leave without pay`, `Priority schedule` (a more urgent schedule took the slot), `Branch problem` (problem at the branch visited), `Other` (+ remarks). Advance leave still uses the existing RD/Leave request, now with with-pay / without-pay.
2. **H.O section master record.** Department -> Section -> Company kept in a master list (Audit Settings), seeded from the current hard-coded list (`aci_departments()`, `helpers/audit_calendar_instructions.php:4`). In the H.O form, picking a section auto-fills Department and Company. H.O report groups by Department / Company / Section.
3. **Reason of change is visible and clickable.** Dashboard "Cancelled / Changed" card opens the list with reason, old vs new date, staff, who changed it and when.
4. **History trail ("like Alliance").** Every save appends a history row; nothing is overwritten. Done and planned schedules stay traceable after edits. Each entry gets a "History" view.
5. **Readability:** TC reads on a phone on the bus. New screens use larger text (body >= 16px, KPI numbers large, tap targets >= 44px).

## Objective (dashboard, unchanged from v1 plus answers)
- **Onsite** (Company, Area): Visited locations, Remaining, Reason of visit count, Cancelled/Changed (by reason).
- **H.O** (Department, Company, Section): Visited sections, Reason of visit count, Cancelled/Changed.
- **Personnel** (one bar group per staff): H.O, Onsite, Absent, Leave with pay, Leave without pay, Rest Day, Present days.
- Period: Monthly/Quarterly/Yearly picker (All/Clear, default Monthly/All) + From-To; same in Download Report.

## Data design (needs approval: migrations)
- `audit_cal_schedule_history` (new): id, source_kind (INVENTORY / NATIVE / IMPORTED), source_id, event (CREATE / EDIT / CANCEL), entry_date_old, entry_date_new, employee_id_old/new, place_old/new (branch or section), change_reason (code), change_remarks, snapshot JSON, actor_user_id, effective_user_id, actor_name, created_at. Append-only. Pattern from `system_support_calendar_history`.
  Existing `audit_cal_activity_corrections` rows stay; dashboard reads both (no backfill needed for daily rows; onsite edits before this patch have no old date).
- `audit_cal_master_items` (new, one table for both editable lists): id, list_key (`HO_SECTION` / `CHANGE_REASON`), code, label, department, company, location (optional, e.g. PMMD warehouse), active, sort, updated_by, updated_at.
  - HO_SECTION seeded from `aci_departments()`; CHANGE_REASON seeded with Absent, Leave with pay, Leave without pay, Priority schedule, Branch problem, Other. TC adds more later.
  - Items are deactivated, never deleted, so old history keeps its label.
- Leave pay type: **no migration**. `request_type` is VARCHAR(8), so new values `LWP` / `LWOP` fit; old `LEAVE` rows show as "Leave (type not set)".
- Total: **2 migrations** (history table, master items). One SQL file each; John imports on live; never resent once imported.

## Commands / checks
- `php -l` on every changed PHP file in one command; `node --check` on changed JS.
- One `php tasks/<module>/check.php` per module (fixture DB, drops itself).

## Boundaries
- Always: English UI, prepared statements, role checks (TC + Audit coordinators edit; regular auditors read own), append-only history.
- Ask first: each migration (listed above), any permission change, new menu items.
- Never: commit, deploy, delete history rows, resend applied SQL.

## Success criteria
1. Editing or cancelling any schedule entry without a Reason of change is rejected; with a reason, a history row is added and the old values are still visible.
2. Entry "History" view lists every create/edit/cancel in order with who/when/reason.
3. H.O form: picking a section fills Department + Company from the master; master is editable in Settings.
4. Leave requests and leave reasons carry with-pay / without-pay.
5. Dashboard numbers (Onsite, H.O, Changes by reason, Personnel) match check.php fixtures for a month, a quarter, a year and a From-To range.
6. New screens readable on phone width (no horizontal scroll, >= 16px text).

## Resolved (TC, 12 Nov)
1. H.O has **no Area**: Department + Company only. Exception: PMMD has a separate warehouse location -> optional **Location** text on the section (not an Area, not a filter).
2. Reason of change list is **editable** (TC will add more later) -> stored as master items, not hard-coded.
3. Master lists (H.O sections, reasons) editable by **TC or users with admin access only**. Staff only pick from the lists.

## Open questions
1. From-To + period picker together (assumed yes); imported Excel daily rows counted (assumed yes).
2. (Patch 3, ANSWERED 12 Nov: TC lets Claude design it like Charges/Adjustment -> existing Audit Calendar > Dashboard (audit_calendar.php?workspace=report), new panels + Download Report, no new menu) Placement: same Dashboard tab as 4 new panels below Inventory (recommended, no new menu) vs new "Schedule KPI" tab (new menu item).
3. (Patch 3, reply 12 Nov only restated From-To; using recommended default until John confirms) Present days: distinct days with any work (H.O, Onsite, other activity; not RD/leave/absent) (recommended) vs H.O + Onsite days only.
4. (Patch 3, ANSWERED 12 Nov: Period date From-To added on top of Monthly/Quarterly/Yearly picker; same in Download Report) From-To: extra filter on top of Monthly/Quarterly/Yearly picker, empty = picker only (recommended) vs From-To replaces picker when set.
Patch 3 data notes (12 Nov): H.O reason of visit + sections live only in activity_text ("H.O - Dept · labels / Reason / time"), section_code=MULTI for multi; RD/LWP/LWOP = native origin REQUEST text via acn_type_label; onsite reason = audit_cal_inventories.visit_reason; Absent = ash_history reason on EDIT/CANCEL (employee_old is a name, not id).
