# Plan: Audit Calendar TC branch KPIs
Codex, 5 November 2026. APPROVED by John; implemented locally as V2.786, Desktop packaged, hosting unverified.
Spec: shared vault `plans/audit-calendar-tc-kpis-spec.md` (SDD v2).
John requested SDD plus Plan together and selected this scoped path. Preserve the unrelated unfinished root `tasks/plan.md`, `tasks/todo.md` and root SPEC.md.

## Goal and dependency order
One shared strip of four distinct-branch inventory KPIs in Calendar, Schedule Monitoring and Records.
Existing authorized filtered/enriched inventory rows -> branch aggregation -> shared PHP cards -> scoped responsive CSS -> focused checks -> manual-owner delivery.
Main session handles the small patch; no parallel agents. No new endpoint/query/schema or dependency.

## Exact files / frontend-backend split
| File | Planned responsibility |
|---|---|
| helpers/audit_calendar.php | Add `tc_*` result keys to `acal_kpis()` without changing existing slot counters. Branch flags resolve overlapping rows; optionally accept today for deterministic tests while preserving the existing one-argument call. |
| audit_calendar.php | Replace shared non-report six-card markup with four cards; scoped class, blank-code disclosure if needed, sentinel and CSS cache bump. Keep filters, routes and guards. |
| assets/audit_calendar.css | Scoped four/two/one-column grid after the relevant existing overrides; preserve established card appearance. |
| tasks/calendar-tc-kpis/kpis.test.php | Planned pure PHP fixture; no DB writes. Not created during documentation. |
| assets/audit_calendar.js | Inspection only; no JS change intended. |

## Ordered implementation tasks (pending approval)
1. Freeze baseline and test contract. Re-read exact sources and locate all `acal_kpis()` callers, old key consumers and strip selectors. Back up the three runtime files under `_codex_backups/<assigned-patch>_<date>/`; record before/dependency hashes and line endings. Add deterministic fixture showing unchanged legacy fields and failing new-field expectations. Acceptance: reproducible baseline and a focused failing assertion. Dependency: approved SDD/plan.
2. Complete the shared slice. Aggregate per-branch visited/planned/submitted/closed/closed-late flags alongside old counts; render four shared cards and scoped CSS; bump caller cache/sentinel. Resolve Visited before Remaining, then Planned before unscheduled. Acceptance: four cards across three workspaces with equal counts for equal filtered inputs, no duplicate branch inflation, old keys unchanged. Verify counting group then source/synthetic scope contracts. Files: three runtime paths plus fixture. Dependency: task 1.
3. Review and deliver. Run remaining focused static/delivery group once; inspect diff/stat, whitespace and line endings; perform first-party same-pattern sweep. Package changed runtime files only plus Filipino README/manifest in a new Desktop PATCH_V2_xxx folder/forward-slash ZIP. Update vault/checkpoint and scoped Graphify evidence. Acceptance: reviewable package, exact prerequisites and rollback, honest unverified live/device status. Dependency: task 2.

## Technical decisions proposed for review
- Reuse `acal_load_rows()` submission fallback. No new queries or inferred submission.
- Add `tc_*` fields to `acal_kpis()`, retaining all legacy keys/values. Do not change rails, progress, report charts or exports to branch counts.
- Normalize transient identity with trim/uppercase stored branch codes; no fuzzy-name matching or stored-code updates. Exclude blank codes with small visible disclosure when present.
- Count over filtered `$rows` before pagination. All years deduplicates over that whole selected scope. Daily/H.O/RD/Leave remain outside inventory KPIs.
- Visited is last inventory day strictly before today, not CLOSED as a proxy. A branch with a past plus future slot counts only in Visited. Remaining branches with any current/future dated slot count as Planned; otherwise Not yet scheduled, including CHECK-only undated rows.
- Submission and close coverage are independent evidence from any selected slot of a branch. A legacy closed row without submission must not invent submission; Final can exceed Submitted.
- Keep existing effective-role/module guards, staff own-view routing and POST/CSRF protections. No new write route. Existing coordinator users retain the same access.
- Staff chips were separately removed locally in V2.778; no repeat implementation. Dashboard/report workspace and its period pickers remain unchanged.

## Verification: maximum three groups
Use exact commands and groups in the SDD. Counting fixture: A past/submitted/closed plus duplicate future; B future; C undated; D past/submitted; E CHECK-only; F past/closed without initial; one blank-code row. Expected Visited=3 (A,D,F), Remaining=3 (B,C,E), planned=1, unscheduled=2, Submitted=2 (A,D), Final=2 (A,F). Duplicate A across years/staff counts once. Empty/today/multi-day variants cover boundaries. Compare legacy output fields to baseline.
Source/synthetic checks cover three workspaces, filter scope, All years, daily exclusion, unchanged rails/report/export/access. CSS inspection covers full relevant cascade and 4/2/1 structure; it is not phone visual acceptance. No browser/app DB/hosting tests planned.

## Risks and mitigation
| Risk | Mitigation |
|---|---|
| Branch coverage hides repeated-visit workload | Preserve schedule rows/table and old slot metrics; explain branch coverage. |
| Past/future overlap | Visited wins explicitly; Remaining is unvisited-branch coverage, not all outstanding appointments. |
| Legacy dates/submission evidence inconsistent | Independent date/report evidence; no backfill or promised funnel inequality. |
| CHECK and blank codes | CHECK without usable date is unscheduled; disclose excluded blank rows. |
| Existing breakpoint yields 3+1 or affects reports | Scope new class and inspect overrides at 1250/640px plus narrow-phone rule. |
| Unrelated local edits or unknown hosting baseline | Verify exact before/dependency hashes and preserve work; manual owner upload only. |

## Delivery and rollback
Choose next unused release only after implementation authorization and then-current baseline verification. Latest recorded app V2.785 is local/package and its broader edit plan remains incomplete; do not mark it complete or assume it is live. Expected three runtime files, no SQL/new dependency. Record actual prerequisites, not highest ZIP as proof of hosting. README: backup first, helper/CSS before caller, View Source sentinel/CSS `?v=`, Last Modified, hard refresh. Rollback restores those exact verified runtime before-files; no DB changes.

## Current status
SDD/draft plan only. Submitted including later closed and this scoped path confirmed by John; detailed counting/layout rules await review. No runtime patch, test execution, ZIP, commit or deployment. Next: John reviews SDD/plan and authorizes implementation. Graph status/limits: `.work/calendar_tc_kpis_spec/graph_receipt.json`.

## Execution receipt - 5 November 2026
[x] Baseline/backups and red fixture established. [x] Shared KPI slice implemented. [x] Reviewed, checked and packaged. Three runtime files only; 100 counting + 22 template/scope assertions, PHP lint and static/package checks PASS. See shared vault `plans/V2.786-tc-branch-kpis.md` and `.work/calendar_tc_kpis_v2786/delivery_receipt.json`. Earlier pending paragraphs are retained as planning history. No browser/DB/HTTP/hosting/restore acceptance or deploy. Graph receipt: `.work/calendar_tc_kpis_v2786/graph_receipt.json`. Owner baseline/manual live acceptance remains next.
