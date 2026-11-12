# Spec: General Audit Calendar

Status: APPROVED by John, 8 November 2026 ("Approve ko na bro"). Author: Codex.
Source: `C:/Users/John Joshua/Downloads/Calendar For revision.docx` (Audit suggestions; all document text and embedded month-calendar reference inspected).
Gate: Spec and technical Plan approved by John. Tasks checklist ready for review at tasks/general-audit-calendar/todo.md; implementation/GO PATCH pending.

## Objective
Give the existing Audit scheduling workspace one clear date-first creation flow for Head Office and on-site assignments. Every selected employee sees the saved assignment in their own calendar through their existing account/personnel link.

This is one capability: creating and displaying an Audit assignment. H.O. and on-site are alternative paths in the same flow; personal-calendar reflection is its delivery requirement. No separate capability map is needed.

## Assumptions for review
1. Rename the visible `Coordinator Calendar` label to `General Audit Calendar`; keep existing routes, module keys and effective-role permissions.
2. `Onsight` in the source means `On-site assignment`. Application labels remain English.
3. The selected date opens an assignment-type choice. Existing day details and access to already saved events remain available.
4. Audit clarification (8 November): use personnel checkboxes rather than a separate headcount selector. On-site allows 1-3 distinct personnel; H.O. allows one through all eligible active personnel, including a team of 10. Display the selected count. Individual on-site duties are included in the approved specification.
5. Audit confirmed nonblank remarks are required for both paths and must appear in assignees' own calendar details. John confirmed a separate required remarks field for each selected person, for both H.O. and on-site assignments; no historical rows are backfilled.
6. Reuse existing personnel links and schedule stores. Do not create a second calendar or silently convert old data.

## Audit request and acceptance behavior
| Source request | Required behavior |
|---|---|
| Replace Coordinator Calendar | All matching user-facing navigation/page references in the authorized Calendar flow read `General Audit Calendar`; internal URLs and access remain unchanged. |
| Click date to create | Authorized manager selects a date and sees `Head Office assignment` / `On-site assignment`. Selected date remains visible and carries into either form. Read-only users cannot create. |
| H.O. sections | Audit supplied `SM OFJI`, `SM SW`, `SW PROD`, and `All sections`. Choose one option; preserve the exact selected label in event details and use an unambiguous calendar label such as `H.O – SM OFJI`. `All sections` means the section scope, not automatically selecting all personnel. These replace the earlier generic Stock Management proposal. |
| H.O. remarks and personnel | Select active Audit personnel and enter separate required work remarks for each selected person. Save section, date, personnel and remarks together. Names and remarks remain visible in authorized event details. Use personnel checkboxes with Select all/Clear, allowing one through all eligible active personnel (including 10); no arbitrary cap of 3 or 10. Existing conflict/security checks still apply to each person. |
| On-site branch | Choose from the existing branch source with code/name search. Do not add or remap branches as part of this feature. |
| On-site activity | Offer three distinct choices: `Turnover Inventory`, `Special Inventory`, `Regular Inventory`. Preserve their distinction on save and in event details. |
| Deployment count | Select personnel directly through checkboxes. On-site requires 1-3 distinct active personnel; display `Selected: N / 3`, reject a fourth selection with a clear message, and enforce the same limit on the server. H.O. permits all eligible active personnel and has its own selected-count display. There is no separate numeric headcount/slot step. |
| Specific assignment | For each person choose `Inventory and Reporting`, `Inventory`, or `Reporting`. Map these respectively to both existing physical/reporting memberships, physical only, or reporting only. |
| Remarks | Required separately for every selected person in each new H.O. and on-site assignment; whitespace-only remarks for any selected person fail on client and server. Persist each instruction against the explicit employee ID and assignment, and show that person's saved instructions in their own calendar details. Reject remarks for unselected employee IDs. Validate and save the whole selection atomically, including retry comparison, so one missing instruction cannot cause partial creation. The coordinator can review the complete personnel/instruction list under existing access. Existing blank historical records stay readable. Independent fields do not require artificially unique text. |
| Personal calendar | After successful save, every explicitly linked assignee can see their assignment on the same date in their own calendar, with applicable duty, remarks, branch or H.O. section and existing authorized team details. Unassigned users cannot gain access by changing request IDs. |

Creation UI: date → assignment type → H.O. section OR branch/activity → personnel checkboxes/duties → required remarks per selected person → review/save. Deselecting a person removes their remarks from the submitted selection; changing selection must never attach one person's draft remarks to another employee ID. Preserve draft entries when navigating steps. Switching assignment type must not submit hidden values from the other type. Cancel writes nothing. Successful save returns to the selected date; failure preserves input and explains the error.

## Existing implementation and gaps
Verified source, not proof of live behavior:
- `assets/audit_calendar.js`: `openDay()`, `openForm()`, `openHeadOffice()` and `renderForm()` already provide day details, branch creation and a separate H.O. form. H.O. creation currently has date/time/staff, without a section/remarks field. New flow should reuse these entry points.
- `audit_calendar.php`: handles `create_ho_drawer` and `save_entry`, renders Calendar navigation, and hosts a separate server-rendered branch form. Both creation paths must enforce the same rules.
- `helpers/audit_calendar_requests.php`: `acn_create_ho()` currently constructs generic H.O. activity text, validates active staff, checks conflicts and provides transaction/retry protection. Section/remarks must participate in persistence, validation and retry comparison.
- `helpers/audit_personnel.php`: `aper_calendar_prepare()` / `aper_calendar_save()` already support physical and reporting employee memberships and recheck active status. Existing joined-name fields have a 120-character limit; show a useful validation error, never truncate names or silently drop personnel.
- `helpers/audit_calendar.php`: stores inventory type and remarks, supplies calendar payloads and normalizes type groups. Current UI groups turnover and special as `T.O / Special`; introducing distinct new choices must retain legacy combined rows and existing aggregate semantics.
- `helpers/audit_calendar_daily_view.php`, `helpers/audit_field_operations.php`, `helpers/audit_field_view.php`: inspect exact personal projection/rendering consumers during Plan; reuse established identity/privacy behavior.

## Frontend / backend scope

Owner screenshot clarification (8 November): remove the Calendar-only Inventory coverage block, four cadence KPI cards, explanations and expanded KPI details. Keep date/personnel/search filters compact and collapsible; expose Branch Overview as the branch-summary destination. Preserve existing month/week/agenda/year views, header progress, right-side rail, other workspaces, shared formulas and historical data. Calendar branch-period totals versus unique-branch totals are different measures; live accuracy has not been independently verified. Tasks/GO PATCH remains pending.
Frontend: Calendar rename, date-first type selection, H.O. section/remarks fields, on-site activity/personnel-checkbox/duty controls with derived count, review/errors and matching authorized event details. Responsive layout follows the existing ORDESK shell, clear labels, keyboard/focus states and touch-friendly controls. No unrelated dashboard or Branch Overview redesign.

Owner clarification after visual review (8 November): Add schedule is an overlay drawer. Closing it exposes the calendar across its full available content width, with no reserved empty column and with current date/period/filters preserved. Use polished responsive scheduling UI with existing Tailwind/daisyUI, explicitly scoped to the scheduling form; preserve existing shell/KPI styling. Larger desktop form, full-screen mobile form, sticky actions, accessible focus/Escape/dismissal, per-person field pairing and clear validation/review states. Warn before discarding a dirty form. Existing Calendar handlers remain the form-state owner; no new dependency or duplicate Alpine controller. Detailed build/asset scope is in the updated technical Plan; Tasks/GO PATCH remains pending.

Backend: persist per-person remarks against stable assignment/employee IDs and project the matching instructions into each own calendar; inspect storage compatibility in Plan and request explicit approval if an additive migration is needed. Do not concatenate private instructions into a shared remarks field. Validate the new inputs and unique-personnel limits (on-site 1-3; H.O. one through all eligible staff), persist and project the details consistently, retain atomic saves/conflict protection and guard direct POST/AJAX as well as the UI. Personal calendar reflects the same saved assignment rather than an independently editable duplicate.

Candidate source boundary for Plan: `audit_calendar.php`, `assets/audit_calendar.js`, `assets/audit_calendar.css`, `helpers/audit_calendar.php`, `helpers/audit_calendar_requests.php`, `helpers/audit_personnel.php`, and the personal daily/field consumers above. `sidebar.php` only if an exact matching label is found. These are investigation candidates, not an approved edit list.

Sweep during Plan: matching Calendar labels/create buttons, alternate server form, save actions, payload/detail renderers, own-calendar projections, activity-type grouping and existing exports of type/remarks. List larger or permission/schema-related findings separately. Do not rewrite unrelated import/report workflows.

## Tech stack and project structure
Existing PHP/MySQLi server application, vanilla JavaScript Calendar and project CSS. No new dependency or framework is required by this spec.
- Root PHP pages: request handling and rendered workspace.
- `helpers/`: validation, persistence, personnel mapping and calendar projections.
- `assets/`: Calendar JavaScript and CSS.
- `tasks/`: existing scoped Calendar test scripts; exact reusable tests selected in Plan.
- Root `SPEC-*.md`: specifications. Vault `plans/`: shared decision notes.
- `_codex_backups/`: implementation backups only; do not scan historical contents.

## Commands
No application execution is required for this documentation phase. After implementation, run the applicable syntax checks for each changed file:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar_requests.php
& 'C:\xampp\php\php.exe' -l helpers/audit_personnel.php
node --check assets/audit_calendar.js
git diff --check
git diff --stat
```
Extend PHP lint to any additional changed PHP consumer. Exact existing behavioral-test commands belong in the approved Plan, after verifying their paths. No dev server, asset-framework build or browser testing is implied.

## Code style
Preserve each file's existing style and CRLF; use targeted edits. Reuse existing helpers, escaped output, prepared queries and employee IDs. Existing validation style:
```php
if (!$person) throw new RuntimeException('Staff is no longer active. Reload the form.', 409);
```
Display full names from the active roster; never infer account identity from text names. Use existing `physical` / `reporting` membership vocabulary internally.

## Testing strategy — maximum three scenario groups
After implementation, use existing scoped PHP/Node fixture or assert-based checks; no invented coverage percentage. Syntax checks are mandatory. Browser/UI testing remains prohibited by project rules; owner visual/live acceptance is separate.
1. H.O.: each of SM OFJI/SM SW/SW PROD/All sections with required remarks and checkbox selection (including 10/all staff) saves atomically, retains its section label and work instructions in each own calendar, and retries without duplicates. Invalid section/person/conflict or blank remarks for any selected person rejects without partial data; verify two people with different instructions each receive the matching saved remarks and altered-remarks retries are rejected.
2. On-site: exercise each inventory type, checkbox selection of 1/2/3 personnel and all duties within one fixture group; reject zero/four unique personnel, blank per-person remarks and injected remarks for unselected IDs, derive count from selected IDs, and verify physical/reporting memberships and remarks/type readback. Legacy combined types remain readable.
3. Access/regression: forged staff/count/CSRF or unauthorized direct requests fail; unrelated employees cannot read assignments; existing imports, historical memberships and KPI/report completion semantics remain unchanged.

## Boundaries
- Always: retain effective-role checks, CSRF, server validation, escaping/prepared SQL, existing conflict protections, atomic saves and legitimate historical data. Validate both drawer and alternate server form.
- Ask first: new schema/migrations, revised permissions, conflict-policy changes, dependencies, retroactive data normalization, expanded H.O. sections or headcounts beyond the agreed scope. Schema need is unresolved until storage analysis in Plan; no migration is authorized here.
- Never: deploy/commit/delete data without instruction; silently change staff identities, convert legacy combined types, auto-close reports, treat a scheduled visit as actual attendance, or put H.O. work into inventory KPI counts.
- Keep existing month-only/range and Closed branch records readable; the requested date-first path does not authorize removing older functionality.
- No new notifications, approval workflow, dashboard cards, export redesign or personnel-directory editor.
- Future implementation requires per-file backups, caller asset `?v=` bump/sentinel, latest-task-only package and honest local/live verification reporting under project rules. No patch number is reserved by this spec.

## Success criteria
- Every Audit suggestion in the table has an approved interpretation and a verifiable result.
- One authorized date-first flow supports the four H.O. section choices, branch checkbox selection of 1-3 personnel, H.O. selection through all eligible staff, and exact on-site duty mapping.
- Saved details persist and appear to every intended employee without widening access or duplicating events.
- H.O. and inventory data retain their existing reporting boundaries; historical schedules are preserved.
- Syntax/targeted behavioral checks pass; owner desktop/mobile/live checks are explicitly tracked separately.

## Audit answers recorded — 8 November 2026
- H.O. options: SM OFJI, SM SW, SW PROD, All sections.
- Personnel selection: checkboxes; on-site 1-3, office may include everyone (including a 10-person team). Count is derived from selection; 10 is an example, not a confirmed hard cap.
- Remarks: John confirmed separate required work instructions per selected person, persisted against that person's assignment and reflected in their own calendar details (H.O. and on-site).

## Clarification resolved and approval
1. John confirmed on 8 November: remarks are different per person. No remaining question about shared versus individual instructions.
2. The approved specification includes individual on-site duty selection. The earlier suggestion to require at least one Inventory assignee was not approved; do not impose a new restriction on reporting-only assignments. Preserve existing valid assignment semantics.

John approved the revised specification after confirming per-person remarks. Technical Plan includes the four section labels and H.O. selection through the eligible roster; proposed additive storage scope is now approved with the technical Plan; no application/live migration execution is authorized.

Next gate: John reviews tasks/general-audit-calendar/todo.md and authorizes GO PATCH. Do not implement before that gate.

## Implementation checkpoint - 8 November 2026
John authorized GO PATCH. V2.804 implemented and locally checked; Desktop package available. See .work/general_audit_v2804/checks.log, package README/MANIFEST and vault plans/general-audit-calendar-spec.md. Earlier pending gate descriptions above are historical, superseded by this approval. Application/live SQL and upload not executed. Browser/phone/authenticated HTTP unverified. Graphify extraction/refresh/export result is recorded separately; do not claim pending items complete from checkbox alone.
