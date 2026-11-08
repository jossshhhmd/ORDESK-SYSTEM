# Technical Plan: General Audit Calendar

Author: Codex, 8 November 2026.
Spec: `SPEC-general-audit-calendar.md` — approved by John ("Approve ko na bro").
Plan status: APPROVED by John, 8 November 2026 ("approve na din bro"), including proposed additive-table scope. Tasks checklist: tasks/general-audit-calendar/todo.md, for review; GO PATCH pending.
Workflow: spec-driven-development Phase 2, with planning-and-task-breakdown guidance; scoped directory preserves unrelated plans.

## Goal and implementation order
Deliver the approved date-first scheduling flow, four H.O. section choices, checkbox personnel selection and required instructions per employee, reflected in each own calendar. Reuse existing routes, role checks, conflict guards and schedule identities.

Order: baseline/schema contract → complete H.O. save/read path → complete branch save/read path → own-calendar and edit compatibility → scoped checks/package. Main session only; no delegation.

## Verified baseline and important gaps
- `audit_calendar.php` uses `create_ho_drawer` and transactional `save_entry`; the latter runs personnel prepare/save and inventory conflict guards. An alternate server-rendered branch form also exists.
- `acn_create_ho()` already has an operation key, mutex, active-person validation and retry comparison, but gives all staff the same generic H.O. text. It currently has an arbitrary 100-staff ceiling; H.O. selection will be validated against the full eligible roster instead.
- Native H.O. rows have a 190-character `activity_text`; branch rows have shared remarks. Neither is a sufficient structured store for employee-specific instructions.
- `acx_rows()` projects latest corrections. `acx_save()` can change employee/date/text without changing original source rows; instruction handling must follow that effective identity.
- `af_summary()` currently returns shared branch remarks. `af_detail()` returns team memberships. `acd_own_rows()` filters by verified employee and uses `acx_payload()` for daily events.
- `acal_calendar_payload()` also serves non-calendar consumers. Full instruction maps must not be added indiscriminately to every export/KPI payload.
- `acal_type_group()` groups T.O./Special together but would currently classify a raw `TURNOVER INVENTORY` string as OTHER. Add explicit turnover recognition while preserving existing SPECIAL aggregation and old combined records.
- V2.803 is the last owner-confirmed live checkpoint, not a verified current whole-workspace/DB baseline. Before patching, check exact target hashes, dirty files and available schema. No live DB was inspected for this plan.

## Approved proposed storage — execution remains gated
Add `migrations/audit_calendar_assignment_instructions.sql` with one new InnoDB table, `audit_cal_assignment_instructions`:

| Field | Proposed contract |
|---|---|
| source_kind | ASCII `INVENTORY` or `NATIVE`, server allowlist; no imported daily writes |
| source_id | Existing inventory/native row ID; never supplied as unchecked authority |
| employee_id | Explicit Directory identity; one instruction even if person has both duties |
| section_code | H.O. allowlist `SM_OFJI`, `SM_SW`, `SW_PROD`, `ALL`; empty for branch |
| remarks | Nonblank plain text, proposed maximum 4,000 characters, also bounded by TEXT byte capacity |
| created/updated actor and effective-user IDs, timestamps | Preserve existing acting-user attribution for coordinator instruction changes |

Unique key `(source_kind, source_id, employee_id)`; index `(employee_id, source_kind, source_id)`. Match inspected existing ID types before generating DDL. No foreign key/schema rewrite on old tables; validate source and membership under the existing transaction/locks. No backfill, automatic migration or mutation of old remarks/activity text. Check full table/index/engine readiness; a missing/partial setup blocks new structured creation with a clear setup message, while legacy reads remain available. Do not silently drop new instructions on a failed read.

Existing assignments without this table/rows keep legacy display. New assignments use structured remarks; shared historical remarks remain a separately labelled legacy field, not a substitute for a missing new instruction.

## Save/read contracts and security
- Form shape: selected employee IDs plus `instructions[employee_id]`; branch additionally has `duties[employee_id]`. Server derives count from unique selected IDs. Reject unexpected instruction/duty IDs and malformed array/scalar values. Require a nonblank instruction for every selected person; identical text across people is allowed.
- Branch: 1-3 unique active staff. Map Inventory → physical, Reporting → reporting, both → both. Do not require an Inventory member when the user chooses reporting-only. Keep existing name-length protection; never truncate or remap identities.
- H.O.: one through all eligible active staff, including teams over 10/100; no arbitrary product cap. Select all operates on eligible roster; if transport/input limits are exceeded, fail explicitly rather than saving a partial roster. Validate active status again under lock.
- H.O. native event text stays a compact section/time label. Save individual remarks in the new table inside the same transaction as native rows. Existing operation-key retries compare selected staff, section/time/date and the complete normalized employee/instruction map. Retry cannot silently change an instruction or append staff.
- Branch save wraps inventory, memberships and instructions in the existing transaction/mutex. Preserve existing failure rollback and report-closure guards. No new generic retry service is needed; H.O. keeps its existing replay contract.
- Manager reads the selected personnel/instruction list under existing management authorization. Own-calendar/API responses resolve employee server-side and include that employee's instruction; do not ship a full team instruction map to the client and hide it with CSS. Keep existing authorized team names/status visibility.
- Batch-load instruction rows for page/list/calendar payloads, scoped to returned sources and effective employee. Avoid a query per employee/event and avoid multiplying rows/KPI counts.
- CSRF, module access, EFFECTIVE-role authorization and existing conflict checks apply to direct URL/POST/AJAX and alternate forms. Missing instruction setup never causes a permission fallback.

## Frontend flow and compatibility
Date selection offers H.O./On-site while retaining access to existing day events. Selected date persists across steps; cancel writes nothing. Preserve stable employee-keyed drafts, validation errors and focus on Back/type changes.

H.O.: section dropdown with SM OFJI, SM SW, SW PROD, All sections → searchable personnel checkboxes/Select all/Clear/count → individually labelled required remarks → review/save. All sections does not select personnel automatically.

Branch: searchable branch code/name → separate Turnover/Special/Regular choices → checkboxes/count (`N / 3`) → duty and required remarks per selected employee → review/save. Block selecting a fourth person with a visible reason. Server remains authoritative.

Use existing drawer, forms, CSS and ORDESK shell; no new UI framework. Touch-sized controls, readable labels, visible focus/errors, keyboard-operable choices and responsive single-column personnel cards on phones. Remarks show with preserved newlines and escaped text in details; long text must wrap without stretching the calendar grid.

### Owner clarification — 8 November, after visual review
John circled the scheduling drawer and asked whether closing it restores the large calendar; confirmed requirement: keep a true overlay drawer, not a permanently reserved second column. Existing `.mk .drawer` is already fixed-position and `hide()` hides drawer/scrim. Closing exposes the full calendar content width; do not resize/compress month columns when opening or leave empty space on close. Preserve the current period, selected date, filters and calendar scroll position. Return focus to the trigger; Escape/Close work, background becomes inert while open, focus remains within the modal, and reduced-motion preferences are respected. Add an explicit unsaved-input confirmation only when a dirty form is about to be discarded; clean close stays immediate.

Requested UI polish is authorized inside this scheduling flow and own-instruction details; original GO PATCH gate remains pending. Use the pictured form hierarchy, with measured responsive width: approximately 640-760px on roomy desktops, bounded by viewport, and full-screen on phones; controls stack before labels/remarks become cramped. Sticky header/actions, scrollable form body, searchable grouped roster, derived selected count, per-person duty/instruction pairing, a concise review summary, clear empty/loading/validation/save states. On-site omits Select all to avoid ambiguous selection beyond three; H.O. retains Select all/Clear. Use existing white mobile header and shell, not the blue-header variation in the generated mockup. No new dashboard layout or global design change.

Reuse installed Tailwind 4.3.4/daisyUI 5.7.50 from `tools/calendar-kpi-ui/package.json`; do not install/upgrade dependencies. Current `input.css` restricts daisyUI to `#acalKpiDetails`, so scheduling must explicitly opt in with a separately prefixed/root-scoped component block for the existing `#drawer` scheduling state; preserve the KPI scope/theme and do not enable global Preflight/themes. Add only needed button/badge/checkbox/input/select/textarea styling, plus scoped ORDESK drawer overrides. Extend Tailwind source discovery narrowly to the Calendar JS containing those classes. Rebuild existing canonical `assets/audit_calendar_kpi_ui.css`; keep one filename and bump caller `?v=`. Existing Calendar JS remains the single owner of drawer/form state; do not add overlapping Alpine bindings. Alpine 3.17.5 remains available for its existing KPI use; the build rewrites its vendor artifact, so compare its before/after hash and exclude unchanged bytes from the patch. Do not load Alpine globally just for framework visibility.

Edits must retain section/instructions. A new employee requires their own instruction; removing membership stops personal exposure without erasing preserved historical instruction rows. Existing >3-person/combined-type historical schedules remain viewable and are not silently trimmed by a date-only edit. Apply 1-3 to new branch creation and explicit team replacement in the new flow, not unrelated historical operations/imports.

For existing correction paths on a structured H.O. row: date/text changes preserve its section/instruction; an employee change requires explicit new-person remarks and a matching new instruction row in the same transaction. Never transfer old person's remarks by position. Preserve original source reservations/removal semantics. Hide instructions for removed activities; do not invent reverse-conversion behavior.

### Calendar summary removal — owner screenshot, 8 November
John proposed removing the circled Calendar summary because he trusts Branch Overview. Recommendation adopted into pending patch scope: Calendar emphasizes schedules/assignments; Branch Overview is the destination for branch summaries. This does not assert independently verified correctness of either live computation. Existing Calendar coverage counts branch-periods while Branch Overview has unique-branch views; unequal totals alone do not prove an error.

In `audit_calendar.php`, remove the Inventory coverage panel, four cadence KPI cards, their explanatory/exclusion paragraphs and associated expanded KPI details from `workspace=calendar` only. A stale `kpi=` URL must not resurrect the hidden details on Calendar. Preserve server variable initialization needed elsewhere and check existing payload/script consumers before tightening render guards. Do not delete shared KPI/coverage helpers, change formulas/target rosters, remove data or suppress the same components on Schedule Monitoring/Records/report/Branch Overview as part of this request. Keep existing header progress and right-side calendar rail outside the crossed-out summary scope.

Keep necessary Calendar filters available, compact and collapsible above the calendar, with current scope visible; do not remove date/staff/search filtering because the screenshot circle also encloses the filter bar. Put the month calendar immediately below the compact heading/filter controls, removing the large summary gap. Use an ordinary link to Branch Overview for branch summaries, without duplicating summary counts in Calendar. This is a Calendar-only presentation change; do not redesign Branch Overview or reclassify branch-period counts as unique branches.

Exact runtime scope remains `audit_calendar.php` plus already-planned scoped Calendar styling/static tests. Extend existing scenario group 3 with render assertions: summary/details absent on Calendar including stale kpi links, filters/date controls and events still available, other workspaces retain their existing blocks. No new test scenario group or live-accuracy claim. Tasks/GO PATCH remains pending.

## Exact intended files and responsibilities
| File | Change |
|---|---|
| `migrations/audit_calendar_assignment_instructions.sql` (new) | Additive table plus selected-DB/backup/verification guidance |
| `helpers/audit_calendar_instructions.php` (new) | Small shared section/input/readiness/read/write helpers reused by both schedule types; no new service layer |
| `helpers/audit_calendar_requests.php` | H.O. structured validation, atomic write and replay checks; reuse existing request security |
| `helpers/audit_personnel.php` | Branch duty/selection validation, stable employee instruction mapping around existing membership saves |
| `helpers/audit_calendar_corrections.php` | H.O. instruction projection and correction preservation/reassignment validation |
| `helpers/audit_calendar.php` | Turnover type recognition, narrowly scoped coordinator payload additions without changing KPI/export membership |
| `helpers/audit_field_operations.php` | Employee-scoped instruction loading in summary/list/month/detail |
| `helpers/audit_field_view.php` | Server-rendered own assignment/daily instruction display |
| `audit_calendar.php` | General Audit Calendar label, handlers/alternate form, transaction integration, review/failure context, asset query bumps and sentinel |
| `assets/audit_calendar.js` | Reuse day/drawer entry points; sections, checkboxes, per-person duties/remarks, correction UI and coordinator details |
| `assets/audit_calendar.css` | Scoped scheduling-form/details styles only |
| `tools/calendar-kpi-ui/input.css` | Add scheduling-only Tailwind/daisyUI component scope/source discovery while preserving KPI scope and global styles |
| `assets/audit_calendar_kpi_ui.css` | Rebuild canonical stylesheet for scheduling components; no renamed duplicate asset |
| `assets/audit_field_operations.js` | Own branch/daily details show matched instruction/section separately from report/progress remarks |
| `tasks/general-audit-calendar/instructions.test.php` (new) | Isolated fixtures/assertions for persistence, replay, rollback, projections/access and legacy regressions |
| `tasks/general-audit-calendar/instructions.test.cjs` (new) | Static/source contracts for fields, paths, counts, labels, escaping/render contracts; no browser |

Read each exact file before editing. `helpers/audit_calendar_daily.php` / `helpers/audit_calendar_daily_view.php` were traced: own rows already pass through correction payload, and daily import UI does not create these new assignments; no planned edits there. Asset callers are verified in `audit_calendar.php` (Calendar CSS/JS and Field Operations JS); bump changed-asset query versions there. `audit_field_api.php` delegates data to existing field helpers and has no matching asset references; no planned edit unless a concrete contract gap is found. `sidebar.php` has existing Calendar/Dashboard routes and no matching Coordinator Calendar label found; no planned sidebar change. Add no unrelated report/dashboard/export redesign.

## Fix sweep, risks and boundaries
Sweep exact Calendar rename labels, date-create triggers, alternate server form, correction/reassignment, source conversion, raw `inventory_type` consumers, own list/month/detail and H.O. rendering. Source conversion that creates a new inventory must require branch instructions and cannot silently reuse a prior H.O. instruction map. Keep logs/import receipts and original employee/date reservations.

Main risks: partial schema, cross-person instruction leakage, shared field truncation, mismatched employee-keyed drafts, lost corrections, forged input, H.O. partial retries, staff deactivation and legacy >3-person records. Mitigation is the above readiness/transaction/identity rules plus three checks below. Broader schema/auth/payment/delete changes are outside scope. No notification or framework upgrade.

## Verification — maximum three groups, once
1. H.O.: four sections, multiple staff including all/10+, different instructions per employee, atomic conflict/invalid-input rollback, same-key replay versus changed remarks, correction/reassignment preservation and migration initial/rerun/partial-schema checks in an isolated disposable DB only.
2. Branch: three activity types, 1/2/3 checkbox selections, all duty mappings including reporting-only, per-person round-trip/readback; reject zero/four staff, blank/forged instructions; preserve combined types/shared historical remarks/>3-person rows on unrelated edits.
3. Access/regression: own calendar list/month/detail only exposes matching instructions; manager sees authorized list; direct unauthorized/CSRF/tampered IDs fail; KPI membership/report closure/import receipts unchanged. Static UI checks cover draft-keying, count, labels and asset/sentinel contracts.

Future commands (new tests are planned artifacts, not existing verified tests):
```powershell
& 'C:\xampp\php\php.exe' tasks/general-audit-calendar/instructions.test.php
node tasks/general-audit-calendar/instructions.test.cjs
node --check assets/audit_calendar.js
node --check assets/audit_field_operations.js
node --check tasks/general-audit-calendar/instructions.test.cjs
npm.cmd --prefix tools/calendar-kpi-ui run build
git diff --check
git diff --stat
```
Run `C:\xampp\php\php.exe -l <file>` for every changed PHP file, including new helper/tests. Isolated DB fixture startup/config must be established in Tasks; tests must refuse the application/live DB and leave no production connection defaults. Do not execute the behavior command against the normal application DB. If fixture unavailable, report the blocker and unverified behavior; do not label syntax-only evidence as functional verification. No browser/device tests under current rules; desktop/phone/live visual acceptance stays with John.

Within existing group 3, include static contracts for overlay close/full calendar width, modal focus/dismissal/draft-loss behavior, scheduling component scope, source/build output and canonical asset queries. Compare Alpine hash after the build. These checks do not prove visual sizing or keyboard behavior in a real browser; owner acceptance remains required.

## Delivery and next gate
Plan including proposed additive-schema scope is approved. Before implementation: review tasks/general-audit-calendar/todo.md and authorize GO PATCH. Migration application to the app/live DB remains manual and separately authorized. No patch/version reserved now.

At patch time: verify latest prerequisite and all target before-hashes, back up every changed file, use targeted CRLF-preserving edits, bump canonical asset `?v=` links in actual callers, add HTML sentinel, inspect diff, lint/check, then create latest-task-only Desktop folder/forward-slash ZIP with Filipino README, manifest and SQL instructions. Do not deploy/commit. Runtime package includes only changed runtime files plus required migration/documentation; exact ZIP contents determined from final diff. Update vault/checkpoint and genuine scoped Graphify extraction/refresh/export; report pending layers honestly.

Current validation: scoped source inspection only; no runtime edits, new SQL execution, DB fixture, lint/build/tests/browser/package/deploy. Graphify query in prior phase did not complete; continuity freshness remains pending.

## Implementation checkpoint - 8 November 2026
John authorized GO PATCH. V2.804 implemented and locally checked; Desktop package available. See .work/general_audit_v2804/checks.log, package README/MANIFEST and vault plans/general-audit-calendar-spec.md. Earlier pending gate descriptions above are historical, superseded by this approval. Application/live SQL and upload not executed. Browser/phone/authenticated HTTP unverified. Graphify extraction/refresh/export result is recorded separately; do not claim pending items complete from checkbox alone.
