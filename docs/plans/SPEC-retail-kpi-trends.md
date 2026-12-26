# SPEC: Retail KPI trends (sparklines + delta badges on Summary Totals)

Status: APPROVED (John, 2026-11-20; open questions resolved per recommendations, see Decisions). No code yet.
Request: John, 2026-11-20, OPTION 1 = compute trends from data already on the page. No schema change, no snapshot table, no new endpoint.

**Reversal note:** `SPEC-retail-dashboard-redesign.md:141` removed "Trend deltas and sparklines on KPI tiles, Trends compare with ..." because there were no history snapshots. This spec brings them back **for Option 1 only** (rebuilt from upload dates and expiry dates). Every other line in that section stays.

## Goal
Each headline tile on the Retail/Properties overview shows which way it is heading: a small 6-month sparkline and a badge with the change since last month end (for example "↑2" or "↓14"). Nothing is invented. Every point is worked out from documents loaded on the page, with the limits stated on screen.

## Users
Retail/Properties document managers and approvers who view `permit_files.php` (overview mode). Same people and permissions as today. No permission change.

## Facts checked (file:line)
- The tiles are built at `assets/branch_records.js:326` (`head`, 4 entries) and rendered by `summaryTotalsChart(head,more,a)` at `:222-229` (headline button at `:226`).
- `analytics()` at `:144-154` counts one candidate record per branch x required type. Status comes from `statusOf(r)` -> `expiryInfo(r,today)` at `:132-139`. **`expiryInfo` already takes a `today` argument**, so the status on any past date can be computed with the existing code.
- Attachments carry `createdAt` (`helpers/branch_records.php:209`), `expiresOn`, `supersededBy` and `superseded` (`helpers/document_expiry.php:22`). Renewal freezes the old file's `expires_on` and sets `superseded_by` (`helpers/branch_bulk.php:129`).
- Branches have **no created date** (`helpers/branch_records.php:153`: key, area, code, name, companyName, address, version, sources). So the Branches tile gets no sparkline.
- `lease_of_contract.php:34` loads only `branch_records.css`, **not** `branch_records.js`, and has no Summary Totals. Out of scope. Only the CSS is shared.
- `permit_files.php:60` loads `branch_records.js?v=2.914`.

## Decisions per tile (month-end reconstruction)
Points: **N = 6**. Five previous month ends (last day of the month, Manila date) plus **today** as the last point. The last point always equals the number on the tile. The badge = today minus the previous month end.

Shared rule: a document counts as **on file on date D** when `createdAt.slice(0,10) <= D`. Everything else is today's data: required set, record fields, period, filters.
Implementation shape (for Homer): give `analytics()` an optional `asOf` date (default `manilaToday()`). It passes `asOf` to `expiryInfo` and limits candidates to attachments on file on `asOf`. This adds no duplicate counting helper. Calling it with today must return exactly today's numbers.

| Tile | Trend | How a month-end value is built | Accuracy limit (shown in footnote) |
|---|---|---|---|
| Number of Branches | **No sparkline, no badge** | There is no branch created date. The tile keeps its current help text ("n areas"). | n/a |
| Total Missing Documents | **Yes (recommended)** | Required **now** minus required types that had a document on file on D. This comes free from `analytics(asOf)`. | Past required-template lists are unknown. Uses today's requirements. |
| Total Expired Documents | Yes | The candidate on file on D whose expiry date (current record fields) is before D. | Uses today's expiry date. A date edited later is not reconstructed. |
| Total Expiring Soon | Yes | The candidate on file on D with D >= expiry minus 3 months and expiry >= D (the same `expiryInfo` rule). | Same as Expired. |

Replaced and renewed documents: the renewal usually lives on a newer-year record. Before the renewal's `createdAt`, the older record wins the candidate sort (`:150`, year then updatedAt), so a past month shows the old expired or expiring document correctly. Superseded files still count as "on file" on dates before the replacement, same as today's `r.attachments.length` rule.
Deleted files and records: they are gone from the page data, so past months **over-count Missing and under-count Expired/Soon** for them. Stated in the footnote.
Missing alternative (not recommended): showing no trend on Missing. Rejected because `analytics(asOf)` produces it at no extra cost and the caveat line covers the limit.

## MVP (build now)
1. Compute the series in `renderOverview` (`:322-342`) as `[5 month ends..., today].map(d => analytics(d))`, keeping only missing, expired and soon. Pass it to `summaryTotalsChart` as a **4th argument**. The `head` array stays exactly 4 entries (keeps `check.php:50`).
2. Inside each of the 3 trend headline buttons, add an inline SVG sparkline (about 64x20, polyline, no axes, last point dot) and a badge `↑n` / `↓n` / `No change`. No new library.
3. Badge colors: up = red (`br-trend-bad`), down = green (`br-trend-good`), zero = neutral gray. The arrow plus the number carry the meaning, not color alone. All 3 tiles use "lower is better".
4. Accessibility: the SVG and the arrow glyph are `aria-hidden="true"`. The existing button `aria-label` (`:226`) gets "Up 2 since October 31, 2026" / "Down 14 ..." / "No change since ...". Sparkline `<title>` is not used (the button label covers it).
5. One caption under the tile grid: "Trends compare with October 31, 2026. Based on documents on file now; deleted files and edited dates are not reconstructed." Use the long date format, same as `reminderDate` `:141`.
6. Filters: branch, area, company, type and year apply automatically because `analytics()` already reads `filterState()`/`filtered()`.
7. Empty and flat states:
   - No branches match the filters: no sparkline, no badge, no caption. The existing empty state `:228` stays.
   - All points equal (live today: 0 documents, all 1264 missing): a flat line, a neutral `No change` badge, and the caption still shows.
   - Required = 0: the tile shows 0, a flat line and `No change`.
8. Download Report: the sparkline is inline SVG inside the `data-report-card="Summary KPIs"` card, so cloning copies it. The new CSS goes in `assets/branch_records.css`, which the report already links (`check.php:48`). Bump `?v=` on both the JS and the CSS in `permit_files.php` and in the report link, and update `check.php:48` to the new version (same assertion, new number).
9. Mobile (<=650px, `branch_records.css:158`): the tiles stay in 2 columns, the sparkline sits under the number at full tile width (max 96px), and the badge wraps next to the number. No horizontal scroll.
10. Refresh every 30 seconds: the series is recomputed with the overview. Focus restore (`focusKey`, `:296`) keeps working because the button keeps `data-br-kpi`.

## Later (not now)
- Branches trend: needs a branch created date (schema change, which John declined).
- Exact history, including deletes and edited dates: needs a snapshot table (Option 2, declined).
- Period picker (Monthly/Quarterly/Yearly) on the trends: the dashboard standard applies to charts. A tile sparkline is a fixed 6 months, so a picker adds UI with no clear need.
- Trends on the "More totals" row: not requested.
- Hover tooltip with per-month values: the aria/caption covers it for now. Add only if users ask.

## Acceptance criteria
- AC1: Missing, Expired and Expiring Soon each show a 6-point sparkline and a badge. Number of Branches shows neither.
- AC2: The last sparkline point equals the tile number for every filter combination (same `analytics()` path).
- AC3: Badge = today minus the previous month end. Up = red with ↑, down = green with ↓, 0 = gray "No change".
- AC4: A fixture where 1 document uploaded on 2026-10-15 has expiry 2026-11-05 gives these points. Expired: 0 on Sept 30, 0 on Oct 31, 1 today. Missing drops by 1 from Sept 30 to Oct 31. Expiring Soon is 1 on Oct 31.
- AC5: A renewed document (old file expired, new file uploaded this month on a newer-year record) shows Expired 1 on the last month end and 0 today, with badge ↓1.
- AC6: Live-like data (0 documents) shows flat lines, "No change" badges and no JS errors.
- AC7: Branch, area, company, type and year filters change all 3 series.
- AC8: The button aria-label contains the trend sentence. The SVG is aria-hidden.
- AC9: Download Report Summary KPIs slide shows the sparklines and badges.
- AC10: `check.php:50` (head = exactly 4 tiles) still passes. Version asserts are updated, not removed. `node --check` passes.
- AC11: All UI text is English. There is no page-level horizontal scroll at 375px.

## Impact / Heads-up
1. `tasks/retail-dashboard-redesign/check.php:50,:68` -> the head regex and the `data-br-kpi` button markup assert -> keep `head` untouched and add trends via a 4th argument. Check: run check.php.
2. Download Report clone + `check.php:48` (`branch_records.css?v=2.914`) -> new CSS is missing in the report if the version or link is stale. Check: bump in all places and update the assert value.
3. `analytics()` callers (`renderOverview`, and the Branches/Documents tabs via `a`) -> adding `asOf` must not change the default output. Check: compare the default call before and after on the same data (AC2).
4. Performance -> 6x `analytics()` on every 30-second refresh. `analytics()` is already branches x records (`:147` filters `data.records` per branch). Check: time the render on the full live-size dataset (1264 required). If slow, group records by branch once (suggestion S1).
5. `lease_of_contract.php` / shared `branch_records.css` -> it loads the CSS only. New `.br-trend-*` classes must not touch the existing `.br-summary-kpi` rules it may use. Check: Grep `br-summary` in lease files (none found in the php today).

## Suggestions (bug-preventing, optional)
- S1: Build a `branchKey -> records` map once per render before calling `analytics()` 6 times.
- S2: Compare `createdAt.slice(0,10)` with Manila ISO dates as strings. Never use `new Date(createdAt)`, because the browser timezone shifts it.
- S3: Add one check.php assertion that `analytics(manilaToday())` totals equal `analytics()` totals in a node fixture, if node is present.

## UI preview
Desktop (one headline tile, inside the 2x2 head grid):
```
+--------------------------------------+
| Total Expired Documents              |
| 38            [↓14]  (green)         |
|  ._   .                              |
|   \_./ \__.        <- 6-pt sparkline |
| Renew as soon as possible            |
| Show branches ->                     |
+--------------------------------------+
Trends compare with October 31, 2026. Based on documents
on file now; deleted files and edited dates are not reconstructed.
```
Mobile (<=650px, 2 columns):
```
+-----------------+-----------------+
| Total Missing   | Total Expired   |
| 1264 [No change]| 38 [↓14]        |
| ______________  |  \_./\__.       |
| Show branches ->| Show branches ->|
+-----------------+-----------------+
```

## Better idea (max 3)
1. **(Recommended)** Keep the badge but make it read like a sentence on hover and in the report: "↓14 vs Oct 31". The comparison date travels with the number when the slide is pasted elsewhere.
2. Replace the Branches tile's empty trend slot with "n with missing documents" (the existing `withMissing` count, `:224`), so the 4 tiles stay visually balanced without inventing a trend.
3. Mark the month a bulk import happened (largest single-month upload count) with a hollow dot, so a sudden Missing drop is explained instead of looking like an error.

## Decisions (John approved 2026-11-20, "approve" + follow recommendations 1-5)
1. Missing: show the trend, with the "today's requirements" caveat.
2. Expiring Soon going up: amber/neutral badge (not red); going down stays green. Missing/Expired keep red-up/green-down.
3. Last point = today (matches the tile number); badge = today vs last month end.
4. Branches tile: no sparkline; add the "n with missing documents" line (Better idea 2).
5. Download Report slide carries the one-line caption/footnote too.
