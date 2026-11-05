# Spec: Audit Calendar daily activity visibility

Status: DRAFT, clarified by John; awaiting approval. Author: Codex, 5 November 2026.

## Objective
Keep branch destinations out of the ordinary Calendar display so someone glancing at the screen cannot read them. Show the destination only when the user deliberately opens the date. This is a visual privacy requirement, not an access restriction. John’s live screenshot shows imported daily activities rendering; full deployment, import and acceptance remain unverified.

## Success criteria
- In the unopened Calendar views, retain staff names and existing non-branch information; hide branch names/codes and destinations for everyone, including in hover tooltips. Show Leave or Rest Day when applicable, including when mixed with a branch destination.
- Selecting a date reveals that date’s activities, including the original destination/activity text and staff names. Existing navigation to individual details remains usable.
- Existing imported text and identity mappings are preserved; no import, inventory counts, data, database schema or permissions change.
- Mouse and keyboard users can open and close date details. Escape displayed text as existing code does.
- Avoid exposing hidden destinations in visible tooltips or accessible labels before opening the date. This does not claim server-side confidentiality.
- Remove the staff-name/event-count chip row above the Calendar, including when opened through Schedule Monitoring > View assignments. The selected staff filter and their calendar entries must continue to work; other Calendar navigation remains available.

## Clarifications and remaining detail
- John wants existing views and behavior preserved; only branch destinations hidden until the date is opened.
- Mixed branch/leave displays Leave; filed RD displays Rest Day. Exact recognition of source text needs to be determined from real examples during the separately approved plan, without guessing or changing source data.
- Display only: no change to who is authorized to access the underlying data.

## Additional request: Schedule Monitoring count (pending definition)
- John reports that Matching Assignments shows 0 for staff whose View assignments calendar shows imported daily activities.
- Current local source counts linked inventory rows, defaulting to dated rows; the calendar additionally shows separately imported daily activities. The live screenshot also reports 318 inventory rows with unlinked assignment names. These are different sources; the exact live database state has not been checked.
- John wants every daily activity included, including RD/Leave, and deferred the presentation choice. Proposed: separate daily-activity and inventory-assignment counts, with daily period/filter scope matching the linked calendar. Do not silently link unconfirmed people or change inventory KPI totals. This remains pending approval and must not distract from the screen-privacy request.
- This is a separately testable capability from hiding branch destinations. Confirm its count definition and capability scope before writing its detailed specification or implementation plan.

## Current project context
- PHP application with JavaScript and CSS. Calendar renderers and date detail: `assets/audit_calendar.js`; layout: `assets/audit_calendar.css`; server page: `audit_calendar.php`.
- Existing style example: `esc(r.text)` escapes source text before inserting it into HTML. Preserve existing conventions and accessibility.
- Candidate paths are for specification context only; exact scope follows a separately approved plan.

## Checks and boundaries
- After approved implementation: `node --check assets/audit_calendar.js`; `C:\xampp\php\php.exe -l audit_calendar.php` if PHP changes. Review relevant diff and at most three targeted scenarios; no browser test under project rules.
- Always: preserve input validation, server authorization and output escaping; check calendar views and accessible descriptions for unintended disclosure.
- Ask first: schema, data, permission or scope changes.
- Never: deploy, commit, delete, or run live data changes without instruction.
