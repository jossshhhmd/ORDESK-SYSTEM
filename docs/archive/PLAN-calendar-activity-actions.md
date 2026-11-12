# Draft technical plan: Calendar activity actions

Status: proposed for review, 5 November 2026. Scope approved: TC-only edit/remove and Head Office form in Add schedule drawer. This plan is not authorization to modify code, schema or live data.

## Findings
- `assets/audit_calendar.js` currently sends calendar cards to day details and explicitly presents imported daily rows as read-only. Existing inventory edit/delete is a separate flow.
- `audit_time_off.php` provides the Head Office form and `acn_create_ho`; its current Add schedule control navigates there. Reuse validation, active roster, CSRF, idempotency and conflict logic.
- `helpers/audit_calendar_daily.php` owns imported daily records and receipt Undo; `helpers/audit_calendar_requests.php` owns native H.O and approved request projections. Their distinct provenance and replay rules must remain intact.

## Proposed frontend
- `assets/audit_calendar.js` and, if necessary, `assets/audit_calendar.css`: preserve day navigation, expose selected activity details and TC edit/remove with explicit confirmation. Integrate H.O date/time/staff into the existing Add schedule drawer, responsive and keyboard accessible; preserve selection and show errors on failed save.
- `audit_calendar.php`: provide only authorized roster/actions, preserve filter/date context, add asset version and sentinel. Inspect any server-rendered fallback before deciding exact changes. Avoid exposing private request reasons.

## Proposed backend and risk
- Reuse `acn_create_ho` for drawer submission with server CSRF/effective-role guard and the same operation key and conflicts. Inspect `audit_time_off.php` before choosing whether to reuse or adjust its return flow.
- Inspect `helpers/audit_calendar_daily.php`, `helpers/audit_calendar_requests.php`, readers and migrations for the smallest transaction-safe per-record edit/removal design, with effective TC checks, input validation, locking, stale-write detection, preserved provenance and durable actor/history. Keep other staff/dates unchanged.
- Imported receipt Undo currently expects unchanged inserted rows; proposed safe behavior is to refuse Undo when a changed/removed row makes the receipt incompatible and explain why, rather than silently erase changes. Prevent a later import from silently restoring a removed entry. For approved RD/Leave retain original request and decision history and explicitly represent any calendar correction; do not expose private reasons. Exact storage/relationship design and schema needs require inspection and separate approval before data/schema changes.
- Inspect `helpers/audit_field_view.php`, `assets/audit_field_operations.js`, import and request consumers for consistent visibility and conflict behavior. List any broader auth, schema or data changes before touching them.

## Checks and delivery
Back up every changed file first. Run PHP lint / JS syntax checks on changed files, review diff and same-pattern sweep. Three isolated scenario groups: individual edit/remove and receipt/request integrity; same-drawer H.O and conflicts/replay; TC/non-TC direct POST, CSRF and private-data boundaries. No browser, live DB, deployment or commit. Package only authorized changed files with exact prerequisites and Filipino README after verification; actual hosting baseline remains unknown.

## Approval gate
John review of this technical direction precedes tasks and implementation. If safe storage requires schema or permission changes, present exact proposal separately before those changes. Preserve V2.783 import/request history and existing unrelated work.
