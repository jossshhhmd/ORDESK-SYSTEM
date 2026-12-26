# PLAN: Retail KPI trends V2.915

Spec: `SPEC-retail-kpi-trends.md` (APPROVED; the Decisions section at the end overrides earlier text). Agent: karen only (JS/CSS/version strings). No schema, PHP data, permission or payment change, so no John approval is needed. Next version: V2.915.

## Tasks (in order)

**T1. `analytics(asOf)` with memoized series** (`assets/branch_records.js:144-154`, plus the new helper next to it)
- Change: `analytics(asOf=manilaToday())`. Pass `asOf` to `expiryInfo(r,asOf)` (`:132`). Limit candidate attachments to `createdAt.slice(0,10)<=asOf` (string compare only, S2). With no argument it must return exactly today's result.
- Add `trendSeries(a)`: the 5 previous month ends (Manila ISO from `manilaToday()`, UTC date math) plus today, mapped to `analytics(d)` and reduced to `{missing,expired,soon}` per point. Memoize the result per render call. Build the `branchKey -> records` map once (S1) so the 5 extra passes stay cheap.
- Check: `node --check`. Default call output is unchanged (AC2). Document on file on D follows the `createdAt` rule (AC4/AC5).

**T2. Tiles: sparkline, badge, aria-label, caption, Branches line** (`assets/branch_records.js:222-229` summaryTotalsChart; `:322-342` renderOverview)
- Change: `renderOverview` passes the series as a 4th argument. `head` stays exactly 4 entries (`check.php:50`). In the headline button (`:226`) for the 3 trend tiles (Missing, Expired, Soon), add an inline SVG polyline (about 64x20, last-point dot, `aria-hidden`) and a badge `<b class="br-trend br-trend-bad|good|warn|flat"><i aria-hidden="true">↑</i>n</b>` or `No change`.
  - Missing and Expired: up = bad (red), down = good (green).
  - Soon: up = warn (amber), down = good.
  - Zero = flat gray.
  - Extend the aria-label with "Up n since <long date>" / "Down n ..." / "No change since ...". `reminderDate` at `:141` supplies the long date format.
- The Branches tile (index 0) gets no sparkline. It shows an "n with missing documents" line from the existing `withMissing` count (`:224`).
- Add one caption under the tile grid: "Trends compare with <long date>. Based on documents on file now; deleted files and edited dates are not reconstructed." The caption sits inside the `data-report-card="Summary KPIs"` card so the report slide clones it.
- Empty branches: no sparkline, no badge, no caption (the existing empty state at `:228` stays). Flat or required=0: flat line, `No change`, caption shown. Keep `data-br-kpi` on the buttons (focus restore at `:296`).
- Check: `node --check`. `check.php:50` and `:68` still pass.

**T3. CSS V2.915 block** (`assets/branch_records.css`, append at the end, after line ~159)
- Add `.br-trend`, `.br-trend-bad`, `.br-trend-good`, `.br-trend-warn`, `.br-trend-flat`, `.br-spark` (stroke `currentColor`, no fill), and the caption class.
- Mobile (<=650px, follows the existing `:158` rule): the sparkline goes under the number at full tile width (max 96px), the badge wraps next to the number, and there is no horizontal scroll at 375px.
- Do not touch the existing `.br-summary-kpi` rules.
- Check: Grep that no existing `.br-trend` or `.br-spark` class is defined elsewhere.

**T4. Version bump 2.914 -> 2.915** (all of these)
- `permit_files.php:58` (CSS) and `:60` (JS). The JS report link to the CSS at `assets/branch_records.js` (grep `branch_records.css?v=` in that file). `lease_of_contract.php:34` (CSS only).
- Update `tasks/retail-dashboard-redesign/check.php:32,33,48,69` from 2.914 to 2.915. The assertions stay the same; only the number changes. Line 33's negative asserts for 2.910/2.911 stay as they are. Line 50 is untouched.
- Check: Grep `2\.914` over `permit_files.php`, `lease_of_contract.php`, `assets/branch_records.js` and `tasks/retail-dashboard-redesign/check.php` returns nothing.

**T5. check.php additions** (dume; new `tasks/retail-kpi-trends/check.php`, max 3 scenarios, node fixture if node is present, otherwise string asserts)
1. asOf counting on a renewed document (AC5): Expired 1 on the previous month end, 0 today, badge ↓1. Also `analytics(today)` equals `analytics()`.
2. Flat state with 0 documents (AC6): equal points, `No change`, no sparkline error.
3. Badge direction and colors (AC3 plus the Decision 2 amber): Missing and Expired up = bad, Soon up = warn, down = good, zero = flat. aria-label sentence present and SVG `aria-hidden`.

## Checkpoint
One batch: `php -l permit_files.php lease_of_contract.php`, `node --check assets/branch_records.js`, `tasks/retail-dashboard-redesign/check.php`, `tasks/retail-kpi-trends/check.php`. A failure gets one fix and one rerun.

## Heads up
1. `check.php:50,:68` (4-tile head and the `data-br-kpi` markup asserts) -> breaks if `head` grows -> kept at 4 and trends go in the 4th argument -> run check.php.
2. Download Report clone and `check.php:32,33,48,69` -> the stale version string leaves the report without the new CSS and fails the asserts -> bump in all 4 places plus the lease page -> grep.
3. `analytics()` callers (Branches and Documents tabs via `a`) -> the default output must not change when `asOf` is omitted -> T5 scenario 1.
4. `lease_of_contract.php` -> loads the shared CSS only -> new classes are namespaced `br-trend` / `br-spark` -> grep.
5. Soon tile going up is amber (Decision 2), not red -> a wrong class mapping would contradict the approved spec -> T5 scenario 3.

## Perf note
`analytics()` now runs 6 times per 30-second refresh. Memoize the series per render. Build the `branchKey -> records` map once (S1) instead of filtering `data.records` per branch on each pass. Check the render time on 1264 required types. If it is still slow, compute the series only when the overview is visible.

## Later
The Branches trend (no created date, needs a schema change), exact history (needs a snapshot table), a period picker, trends on the More totals row, and hover tooltips.
