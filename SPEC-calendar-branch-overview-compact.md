# Spec: Branch Overview compact typography pass (follow-up to V2.795 UI polish)

Status: DRAFT for John's review (7 Nov 2026). Spec only; no plan, no edits. Supersedes the row-density line (72-88px rows) in SPEC-calendar-branch-overview-ui-polish.md; everything else there stands.

## Objective
John's two screenshots (Audit Calendar > Branch Overview, acting as Audit user): the page is too tall and heavy. Make it scannable with typography instead of boxes, notes and large rows.
1. **Branch coverage card** (screenshot 2, crossed out): drop the long explanatory text and the bulleted "Team visits" chip. Keep one compact heading and one stat line.
2. **Unique branches list** (screenshot 1): header block and rows are oversized; shrink to a compact typographic treatment, same data and columns.

Single capability, so no capability map (Phase 0 skipped).

## Assumptions (correct me now)
1. The X in screenshot 2 covers: the "Ocampos branches count monthly..." line, the "Team visits 305" bullet, and the long "Targets are branches..." note. Not the heading, the KPI tiles, or the filters.
2. "Typography only" means no extra pill/chip/box decoration inside the coverage card; text hierarchy (size/weight/colour) carries the meaning.
3. KPI tiles (Total / Visited / Remaining / Repeat-visited), filters, search, 20-per-page pagination, History disclosure and all calculations stay unchanged.
4. Removed explanatory text is dropped from the page, not moved elsewhere (see Open Questions: it explains the SW-quarterly / Ocampos-monthly rule and the "visit != attendance" caveat).
5. English-only UI. Scope is workspace=branches only, scoped under `.bo` / `#acalCoverage`; other Calendar panels untouched.

## Proposed result
**Coverage card** (audit_calendar.php ~L932-942):
- Eyebrow "Branch coverage" + scope heading (e.g. "All groups . All years . All periods") at reduced size (heading ~16-18px, not the current large h2).
- One stat line: `98.41%  62 of 63 branches visited . 305 team visits` (percent bold ~20px, rest 13-14px).
- Remove: `.tc-cov-cycle`, `.tc-cov-chips` (Team visits bullet, folded into the stat line), `.tc-cov-note`.
- Progress bar: keep as a thin 6px line (accessible progressbar role retained) unless John wants it gone.
- Reduced padding (~12-16px) so the card is roughly a third of its current height.
- Unavailable / no-target states keep their messages.

**List header + rows** (audit_calendar.php ~L950-970; tools/calendar-kpi-ui/input.css `.bo ...`, `.tc-details-head`):
- Header: eyebrow + heading ("All branches") + "Showing 1-20 of 63 branches" shrink to one compact line/two small lines; heading ~16px, padding 12-16px instead of 20x24.
- Rows: target ~52-60px (was ~80px). Code ~13px bold, company ~13px semibold, area/secondary 12px, visits/date 13px. Smaller code pill, thinner progress bars, lighter border, drop per-row hover lift/large shadow. History control keeps visible text + chevron but with a >=36px pointer target (44px target from the earlier spec is relaxed on desktop only; mobile keeps 44px).
- Column order, labels, "N visits" wording, "3 of 4 quarters" + bar, Initial/Final counts unchanged. No horizontal scroll at desktop; mobile stacked layout keeps all fields.

## Tech stack and structure
PHP/MySQLi, native `<details>`, Tailwind v4 prefixed (`tw:`) built from tools/calendar-kpi-ui/input.css into assets/audit_calendar_kpi_ui.css (never hand-edit compiled CSS).
- audit_calendar.php: remove coverage cycle/chip/note markup; tighten header markup.
- tools/calendar-kpi-ui/input.css: compact sizes; compiled asset rebuilt.
- tasks/calendar-branch-overview/render.test.php and tasks/calendar-kpi-ui/ui.test.cjs: update assertions that expect the removed text/classes (update to the new intent, not weaken).
- helpers/audit_calendar.php, sidebar.php: reference only.
- Note: working tree already has uncommitted edits in these files (git status). Preserve them; back up before patching.

## Commands (once implementation is authorized)
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
npm.cmd --prefix tools/calendar-kpi-ui run build
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
```

## Code style
Targeted edits, keep `acal_h()` escaping, scoped selectors, no global overrides:
```php
<p class="tc-cov-line"><strong><?php echo acal_h($pct); ?>%</strong> <?php echo number_format($bo['visited']); ?> of <?php echo number_format($bo['total']); ?> branches visited · <?php echo number_format($bo['team_visits']); ?> team visits</p>
```

## Testing strategy
Max three scenarios, once: (1) normal data: coverage line shows same numbers, removed text/classes absent, rows keep all fields; (2) unavailable / zero-target / no-match states still render truthful messages; (3) compiled CSS + shared UI regression. Local static checks only. Browser testing is not authorized; visual size is verified by John on localhost.

## Boundaries
- Always: preserve escaping, calculations, query state, pagination, focus/keyboard disclosure, reduced motion; back up files first; fix the whole class (same oversized pattern on sibling Calendar panels is reported, not changed).
- Ask first: removing the progress bar, relocating the removed notes, any label/semantic change.
- Never: implement before Plan/Tasks approval and GO PATCH; commit, deploy, delete; change schema, permissions, calculations; weaken tests to pass.

## Success criteria
1. Coverage card has no cycle line, no note, no chip list; shows heading + one stat line (+ thin bar if kept); height about 1/3 of current.
2. Same percentage, visited/total, team-visit numbers as before for identical input.
3. List header and rows visibly smaller (rows ~52-60px for ordinary names); all columns/data/History preserved; no overflow at desktop; 360px mobile still shows every field.
4. KPI tiles, filters, pagination, URLs unchanged; php -l, render test, ui test pass.
5. Visual acceptance and live status reported as unverified until John tests.

## Open Questions
1. Keep a thin progress bar in the coverage card, or text-only (no bar)?
2. The removed note carries two business caveats (roster comes from imported schedule; a visit is a passed inventory start date, not attendance). Drop entirely, or move to a small "i" tooltip / the Download Report? Default: drop.
3. Row size: OK with ~52-60px target, or smaller still?
