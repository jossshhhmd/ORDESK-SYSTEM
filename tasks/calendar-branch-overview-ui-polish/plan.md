# Technical plan: Branch Overview UI/UX polish

Author: Codex, 7 November 2026. Status: PLAN FOR REVIEW.
Approved specification: ../../SPEC-calendar-branch-overview-ui-polish.md.
John approved the spec and requested Plan only. No runtime implementation, Tasks checklist, patch number, package or deployment in this phase.
Use this scoped plan location to preserve other active tasks and the existing functional Branch Overview plan.

## Goal and scope
Refine the existing V2.795 Branch Overview, prioritizing the unique-branch list in John's screenshot. Preserve ORDESK identity, native disclosures, every data field and query/count behavior. Improve filter/card consistency, desktop alignment, mobile labels and history discoverability within workspace=branches only.

## Verified baseline
- audit_calendar.php:346 loads shared KPI CSS at ?v=2.795. Branch Overview begins around :902; list header/summary at :953/:956 duplicate a long eight-track Tailwind grid.
- Rows currently use shadow-sm, 13px summary text, company truncation, xN badges (amber for >1), 12px report text and a chevron-only disclosure affordance.
- .bo wrapper already exists; authored CSS currently provides only its Safari marker and reduced-motion rules. #acalKpiDetails is also used by other Calendar panels, so that id alone is not sufficient style isolation.
- tools/calendar-kpi-ui/build.cjs compiles the CSS AND rewrites assets/calendar_kpi_alpine.min.js. Installed versions: Tailwind/CLI 4.3.4, daisyUI 5.7.50, Alpine 3.17.5. No version changes required.
- Existing render test extracts the template starting at patch-v2.795-branch-overview; shared UI test hardcodes CSS version 2.795 and original LF in audit_calendar.php. Update these contracts only as needed; preserve functional assertions.
- V2.795 is latest recorded actual app patch, by Claude, locally/Desktop packaged. Hosting version/hashes unverified. Existing uncommitted code belongs to the current baseline and must be preserved.

## Exact file split
| File | Responsibility | Delivery |
|---|---|---|
| audit_calendar.php | Scoped markup classes, readable visits/reports, full company in history, field labels, History text/chevron, cache version and new sentinel | Upload |
| tools/calendar-kpi-ui/input.css | All new .bo-scoped layout/state/type rules; shared grid definition for header/summary | Local authored source |
| assets/audit_calendar_kpi_ui.css | Rebuild from source; inspect for isolation and accidental output changes | Upload |
| tasks/calendar-branch-overview/render.test.php | Extend existing template fixtures/assertions for approved presentation and preservation of data/state | Local checks |
| tasks/calendar-kpi-ui/ui.test.cjs | Update intended version contract; add minimal compiled-style/isolation assertions | Local checks |
| SPEC-calendar-branch-overview-ui-polish.md and this plan | Approval/design record | Local docs |

Backend split: no changes to helpers/audit_calendar.php, SQL, endpoint, roster, visit deduplication, permissions or status calculations. Sidebar/global shell and assets/audit_calendar.js unchanged. No new JS or dependency. Alpine output is compared after build and excluded if unchanged; an unexpected byte change must be investigated before delivery, not accepted as scope expansion.

## Layout implementation
### Aligned desktop rows
Add small semantic .bo-* classes to existing markup and remove conflicting grid/padding/truncate utilities only in that block. Define the desktop column template once as a custom property on .bo-list; both the header and summary use it with the same gap and horizontal padding. Keep DOM order Code -> Company/Area -> Group -> Latest -> Visits -> Inventory -> Reports -> History.

Use actual list width rather than viewport width to decide when eight columns fit: .bo-list is an inline-size query container; apply desktop columns when its content width is at least 1120px. Initial track budget: 4.5rem minmax(14rem,1.7fr) 4.5rem 7.5rem 5.5rem minmax(8.5rem,1fr) 6.5rem 5rem, 12px gaps, 16px row insets. Account for borders/insets when reviewing the budget. At smaller available widths keep the labeled card layout. Browser support fallback is the readable stacked base layout. No new horizontal scrolling wrapper or script measurement.

Rows use 14px primary and >=12px secondary text, tabular numeric values, 72px minimum height with natural growth, subtle border and no per-row shadow. Never impose a maximum row height. Ordinary names may wrap to two lines; provide escaped full company and area at the top of expanded history so longer names remain available without hover. Preserve actual group conflict text and status meaning.

### Labeled compact layout
Base/mobile summary starts with code and company at full width, followed by labeled fields in a two-column minmax(0,1fr) grid; let longer inventory/report fields span the row when needed. Use min-width:0 and wrapping on free text; dates and short counts stay intact where space allows. History gets a clear full-width or end-aligned area with at least 44px target height. At 360px, wrapping must preserve all content rather than shrink text. Retain header semantics as a visual list, without adding inappropriate table roles around native details.

### Counts, progress and disclosure
Render neutral '0 visits', '1 visit', '5 visits' from existing b.visits. This small presentation branch needs a focused assertion. Show Initial and Final as label/value pairs with tabular values; preserve the same numerator/denominator. Inventory uses existing done/obligations/boPct with no calculation edits; zero denominator gets neutral treatment, never a success cue. Keep textual progress alongside the decorative bar.

Retain native details/summary. Visible 'History' text plus chevron; details[open] controls icon/open styling. Keep branch-specific accessible context, focus-visible outline, reduced-motion support and no nested interactive control or manually maintained aria-expanded. Expanded full-name block precedes unchanged period/date/source/status information. Use existing escaped helpers for every dynamic string.

### Header, filters, cards and pagination
Use .bo-scoped rules to align existing fields/actions and wrap at available width; preserve GET names/options, reset URLs and submit behavior. Normalize card spacing/text and show selected state via border/shape as well as aria-current. Preserve existing KPI semantics/colors and counts. Keep coverage note readable. Pager wraps with existing labels and links; no new filter persistence mechanism.

## Dependencies and execution order (after later approvals)
Approved spec -> reviewed Plan -> separate reviewed Tasks -> explicit GO PATCH -> baseline/backup -> readable row+history markup and scoped CSS -> filters/cards/pager consistency -> compiled asset/cache sentinel and focused checks -> package/handoff.

The row/history slice includes markup, authored CSS and its render assertions together. Then polish surrounding existing controls in the same namespace. CSS compilation depends on final markup/source. Version assertions, package hashes and manifest follow the build. This is main-agent work; there is no useful independent parallel edit because all UI slices share the same PHP/CSS. No sub-agents required.

## Verification checkpoints and commands
Before editing: inspect exact target blocks and current working diff; save file-by-file backups with hashes under _codex_backups/<allocated-patch>_<date>/. Preserve current file bytes/newlines (audit_calendar.php test expects LF). Do not use repository HEAD as proof of the installed V2.795 baseline.

After scoped changes, compile once and run at most three consolidated scenario groups:
1. Mixed data/render: SW/Ocampos, long/escaped company/code, zero/one/multiple visits, partial/full/zero obligations and source/report preservation. Extend the existing render harness rather than creating a second template or app.
2. State/query contracts: keep existing empty/unavailable/conflict, KPI selection, filter defaults and pagination assertions. Group existing render cases under this single state scenario group; do not weaken them to meet a count limit. Retain URL construction unchanged and review all links/form names in the diff.
3. Responsive/accessibility/shared CSS: compiled container/grid/stacked styles, labels/full-name access, focus/open/reduced-motion rules and no global Preflight/theme; run the existing shared handler checks to detect collateral damage. Static checks do not prove browser layout or real keyboard/screen-reader behavior.

```powershell
npm.cmd --prefix tools/calendar-kpi-ui run build
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l tasks/calendar-branch-overview/render.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node --check tasks/calendar-kpi-ui/ui.test.cjs
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css tasks/calendar-branch-overview/render.test.php tasks/calendar-kpi-ui/ui.test.cjs
git diff --stat -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css tasks/calendar-branch-overview/render.test.php tasks/calendar-kpi-ui/ui.test.cjs
```
Review complete changed hunks and before/after Alpine hash. Separate authored delta from pre-existing V2.795 work. No browser/server/DB tests. Do not claim pixel, device, hosting, assistive-technology or live acceptance from static evidence.

## Scoped sweep and security
Once, search the Branch Overview block and its shared style callers for duplicated grids, conflicting utilities, truncation, unlabeled mobile fields, badge meaning, focus/hover/open states and wrapping. Fix only same-scope small instances. Confirm existing escaping, server guard and GET-only navigation are preserved; no new endpoint or trust boundary. Report larger shared styles, auth/schema/data/payment/delete findings without editing them.

## Risks and mitigations
| Risk | Mitigation |
|---|---|
| Shared stylesheet changes other panels | Every new rule under .bo; preserve global utilities/theme/build config and shared regression checks |
| Eight columns overcrowd sidebar-constrained content | Query actual list width; below 1120px use labeled cards; keep readable minimum text size |
| Full company duplicates text in history | Accept minimal repetition so truncated long names are fully available without hover |
| Global theme/badge style overrides scoped UI | Inspect existing computed-rule sources through source/CSS, resolve specificity within .bo; report visual proof as pending |
| Renderer marker/cache tests break at release bump | Keep old extraction marker and add new sentinel; update only intentional CSS-version contract |
| Build rewrites Alpine | Hash before/after and omit unchanged bundle; investigate any unexpected drift |
| Uncommitted V2.795 baseline/hosting mismatch | Exact file backups and before/dependency hashes; owner must stop upload on mismatch |
| Repeat/roster ambiguity mistaken for a UI fix | Keep current computations and notes; record these as separate pending business decisions |

## Delivery and phase gate
Future ZIP has exactly two runtime files: audit_calendar.php and assets/audit_calendar_kpi_ui.css, plus Filipino README.md and manifest.json. Source CSS/tests/docs stay local. Requires exact compatible V2.795 before/dependency hashes; allocate next free version only at implementation. README covers no SQL, destinations, cache/sentinel/Last Modified/hard-refresh checks and manual backup/upload. No automatic deployment/commit/deletion.

Save shared vault/checkpoint and honest graph status at each meaningful gate. Current Graphify query is blocked by PowerShell execution policy; source inspection is the evidence. Do not call the graph fresh or bypass policy. Selected-note registration/current-session semantic extraction/refresh/export remain pending until that environment block is resolved.

Next: John reviews this technical plan. After approval, prepare the separate Tasks checklist; no implementation is implied by this plan.
