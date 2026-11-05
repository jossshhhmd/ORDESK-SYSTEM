# Approved build: mobile calendar readability
John approved recommended numeric badges and build on 5 November 2026. Spec: SPEC-audit-field-calendar-readability.md. Existing tasks/plan.md and todo.md preserved; scoped task directory authorized.

Frontend slice: back up assets/audit_field_operations.js, assets/audit_field_operations.css and audit_calendar.php. Existing monthView -> numeric badge and mobile legend -> selected date aria-pressed and visible outline -> human-readable day heading. Reuse existing counts, templates, day panel and delegated click handler. Backend unchanged; no schema/data/permission changes. No parallel edits; one bounded independent checker.

Order: backup -> targeted JS/CSS and asset bump/sentinel -> focused synthetic checks, JS/PHP lint and diff/same-pattern sweep -> changed-files-only V2.782 package -> shared checkpoint. Preserve existing local changes and CRLF. Hosting before hashes must match; V2.780-compatible Field assets and current PHP baseline required. Latest overall patch V2.781 local/package, live unverified.

Risks: narrow screens and large counts require owner visual acceptance; static tests cannot prove layout. Existing desktop events remain untouched. Graph refresh must be reported honestly.

- [x] Build one complete frontend slice (3 runtime files).
- [x] Verify max three scenarios: empty/busy/mixed month; selected day with full details; desktop markup and accessible labels. Run node --check and PHP lint.
- [x] Independent check, package and update checkpoint; no deploy/commit/browser.
