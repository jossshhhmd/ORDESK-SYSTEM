# SPEC: Administrative Documents (Permit Files + Lease of Contract)

Status: DRAFT, waiting for John's approval. No plan, no code.
Source: vault `plans/administrative-documents-design.md` ("Answers (John, 20 Nov 2026)" is final: no schema change, fixed PHP permit list, Properties = Lease of Contract only, period picker = existing charts only).

## Goal
Group Permit Files and Lease of Contract under one visible module, "Administrative Documents", with a Retail and a Properties section, and give the Retail Dashboard a branch count and a fixed reference list of the permits every branch needs.

## Users
Admin Office and System Admin accounts (the existing `PERMIT_FILES` effective-role gate, `ordesk_require_module_access` at permit_files.php:7 and lease_of_contract.php:5). No new roles, no permission change.

## Files and line ranges inspected
- sidebar.php:2792-2805 (Permit Files `<details>` + standalone Lease link), 1428-1447 (`.side-submenu-group` label style), 2175-2183 (existing group-label usage: Billing Requests / BSR Ticketing / Booklet), 1563-1568 + 1892 (collapsed-sidebar rules), 1005 (comment only)
- permit_files.php:7, 29, 50, 52-65 (gate text, error messages, `<title>`, overline, loading/setup text, mode titles)
- lease_of_contract.php:5, 33, 38, 44 (gate text, `<title>`, h1, default document name)
- helpers/access.php:295 (module registry label `"Permit Files"`)
- notifications.php:37 (module label map)
- assets/ordesk-live-notifications.js:464, 474, 568 (live card module label + label map + comment)
- assets/branch_records.js:194-197 (`renderOverview`, KPI "Total Branches" = `a.results.length`), 212, 307, 399 (visible "Permit Files" strings)
- assets/lease_contracts.js:1, 27, 30, 43; helpers/lease_contracts.php:2, 28, 78; helpers/branch_records.php:167, 207; helpers/live_notifications.php:966-967 (checked, see "Keep" below)
- vault rules/dashboard-standard-universal.md sections 1-3

## Rename map (label vs key)
| File:line | Current | Change |
|---|---|---|
| sidebar.php:2795 | summary text "Permit Files" | "Administrative Documents" |
| permit_files.php:7 | "Permit Files is available to..." | "Administrative Documents is available to..." |
| permit_files.php:29 | "Unknown Permit Files action." | "Unknown Administrative Documents action." |
| permit_files.php:50 | "Permit Files could not be loaded." | "Retail documents could not be loaded." |
| permit_files.php:57 | `<title>Permit Files \| ORDESK` | `<title>Retail <mode title> \| Administrative Documents \| ORDESK` |
| permit_files.php:63 | overline "PERMIT FILES" | "ADMINISTRATIVE DOCUMENTS · RETAIL" (all modes) |
| permit_files.php:64-65 | "Loading Permit Files…", "Permit Files installation..." | "Loading retail documents…", "Administrative Documents installation..." |
| lease_of_contract.php:5 | "Lease of Contract is available to..." | keep wording (page name stays) |
| lease_of_contract.php:33 | `<title>Lease of Contract \| ORDESK` | `<title>Lease of Contract \| Administrative Documents \| ORDESK` |
| lease_of_contract.php:38 | h1 only | add overline "ADMINISTRATIVE DOCUMENTS · PROPERTIES" (same `pf-overline` class) |
| helpers/access.php:295 | `"label" => "Permit Files"` | "Administrative Documents" (key, route, icon unchanged) |
| notifications.php:37 | `"PERMIT_FILES" => "Permit Files"` | value only -> "Administrative Documents" |
| ordesk-live-notifications.js:464, 474 | `'Permit Files'` label | "Administrative Documents" (key `PERMIT_FILES` unchanged) |
| branch_records.js:212 | "Latest N Permit Files events" | "Latest N retail document events" |
| branch_records.js:307 | report `<title>` + slide h1 "Permit Files · ..." | "Retail Documents Report" / "Retail Documents · ..." |
| branch_records.js:399 | "Permit Files changed in another tab" | "Retail documents changed in another tab" |

Keep (not user-visible or are data): all `PERMIT_FILES` keys, `permit_files.php` / `lease_of_contract.php` URLs, upload paths, DB tables/values, code comments (sidebar.php:1005/2792, live_notifications.php:966-967, branch_records.php:167, ordesk-live-notifications.js:568, file headers), `br_log` text "Lease of Contract <year>" at helpers/lease_contracts.php:78 (stored log data), default file title "Lease of Contract" at lease_of_contract.php:44 / lease_contracts.js:30, 43 (document name, still correct). Bump `?v=` on every touched JS/CSS.

## MVP (build now)
1. Rename per the map above.
2. Sidebar (sidebar.php:2792-2805): one `<details class="side-dropdown">` "Administrative Documents" (inventory icon), open when `sb_is_page("permit_files.php") || sb_is_page("lease_of_contract.php")`. Inside `.side-submenu`: `<div class="side-submenu-group">Retail</div>` + the existing 5 permit_files links, then `<div class="side-submenu-group side-submenu-group-bsr">Properties</div>` + Lease of Contract link. Reuse the existing group-label pattern (sidebar.php:1428-1447, 2175-2183); no new CSS class. Delete the standalone Lease link at 2802-2804. Same `ordesk_can_access_module("PERMIT_FILES")` gate.
3. Retail Dashboard (permit_files.php `mode=overview` only):
   - h1 "Retail Dashboard" (titles map at permit_files.php:53, `overview` value; other modes unchanged).
   - KPI tile "Number of Branches" = REPLACES the existing "Total Branches" summary card (branch_records.js:196, `a.results.length`); follows the current filters like the other cards. Whole tile is a link to `permit_files.php?mode=history`. (Main recommendation 20 Nov, pending John's approve.)
   - "List of Permits" card (`br-card`) with two tables, columns Permit / Registration | Issuing Agency:
     - Business Registration and Legal Documents: DTI Business Name Registration (DTI); SEC Certificate of Registration (SEC); BIR Certificate of Registration Form 2303 (BIR).
     - Local Government Unit (LGU) Permits: Barangay Business Clearance (Barangay); Mayor's / Business Permit (BPLO); Fire Safety Inspection Certificate (BFP); Sanitary Permit (City Health Office); Building / Occupancy Permit (OBO).
   - List = one fixed PHP config array (e.g. `br_permit_reference_list()` in helpers/branch_records.php, or inline const near permit_files.php:53), rendered server-side and escaped with existing `htmlspecialchars` usage. No DB, no migration.
   - Placement: KPI + List of Permits above the Filters card (permit_files.php:66-73); existing filters and charts stay below unchanged.
   - Layout: tables side by side (CSS grid 2 columns), stacked below 768px. Real `<table>` with `<caption>` (the group title) and `<th scope="col">`.
4. Tokens on new elements only (branch_records.css): text muted `#5f6f86`, focus ring `#2f62c7` (KPI link `:focus-visible`). Existing elements untouched.
5. Charges-style dashboard (John 20 Nov: "dashboard style dapat katulad sa Charges report"; vault rules/dashboard-standard-universal.md): Monthly/Quarterly/Yearly + Charges checkbox period picker (All/Clear), default Monthly/All, mirrored in Download Report. Period date = document upload date (`permit_file_documents.created_at` / `branch_record_attachments.created_at`, the only month-level date; recommendation pending John). Charts use the one Charges bar design (3D extruded default + Bar style option, label above with halo, shared label engine; axis January... / Q1-Q4). Existing Year filter stays as the year selector. Planner: locate the Charges dashboard picker/bar/label engine files and reuse them; no copy.

## Later (not now)
- "On file" column per permit (`41 / 48 branches`): needs template-to-permit mapping.
- Expiring/Expired chip per permit row: depends on the mapping above.
- Schema columns `category` / `issuing_agency` on `branch_record_templates`: rejected by John for now.
- Dorm / other property files under Properties: John said Lease only.
- Adding List of Permits to the Download Report deck: not asked; reference list, not data.

## Acceptance criteria
- Sidebar shows one "Administrative Documents" group with labels RETAIL and PROPERTIES; no standalone Lease of Contract link remains; group is open and the correct link is active on every permit_files.php mode and on lease_of_contract.php.
- Users without `PERMIT_FILES` access see neither the group nor the pages (unchanged gate).
- No user-visible "Permit Files" string remains in the files listed (Grep `Permit Files` hits only comments).
- `PERMIT_FILES` key, URLs, DB values, upload paths unchanged (diff shows no key/URL edits).
- Retail Dashboard shows overline "ADMINISTRATIVE DOCUMENTS · RETAIL", h1 "Retail Dashboard", "Number of Branches" tile linking to Records, and the two tables with exactly the 3 + 5 rows above.
- Tables sit side by side >= 768px and stack < 768px with no horizontal page overflow.
- Number of Branches follows the filters (replaces the old "Total Branches" card); existing charts, filters, Refresh and Download Report still work.
- Notification bell and live cards show "Administrative Documents" for `PERMIT_FILES` items.
- `php -l` passes on all touched PHP files.

## Impact / Heads-up
1. Collapsed sidebar (105px) -> group labels are text-only and could show as clipped text or empty rows -> check rules at sidebar.php:1563-1568 hide `.side-submenu` when collapsed (Billing group labels already live there); confirm in collapsed + mobile.
2. Active/open state -> Lease page lost its own top-level link, so `open` must also cover `lease_of_contract.php`, otherwise the user lands on a page with a closed menu -> check `sb_is_page` condition on both pages.
3. Notification labels in three places (access.php:295, notifications.php:37, ordesk-live-notifications.js:474) -> missing one leaves mixed names on the bell vs Notifications page -> Grep `Permit Files` after build.
4. Module registry label (access.php:295) may feed Admin Access / module toggles / other menus -> rename shows there too (wanted), but check nothing matches on the label string -> Grep `'Permit Files'|"Permit Files"` across repo for comparisons, not just display.
5. Download Report (branch_records.js:307) reads `[data-report-card]` sections -> new KPI/List cards must NOT carry `data-report-card`, or they will appear as extra slides -> check report output once.

## Suggestions (bug-preventing, optional)
- Put the permit list in one PHP function so a later "On file" column reuses it instead of a second copy in JS.
- Derive Number of Branches from the same array the branch filter uses (no second query) so the two never disagree.
- Add a tasks/administrative-documents/check.php that greps the listed files for visible "Permit Files" and asserts 3 + 5 rows.

## UI preview
Desktop (>= 768px):
```
ADMINISTRATIVE DOCUMENTS · RETAIL
Retail Dashboard                          [Refresh] [Download Report]
Branch information, yearly documents and supporting files in one place.
+-----------------------+
| Number of Branches  > |
| 48                    |
+-----------------------+
+-- List of Permits ---------------------------------------------------+
| Business Registration and Legal | Local Government Unit (LGU) Permits |
| Permit / Registration | Agency  | Permit / Registration      | Agency |
| DTI Business Name Reg.| DTI     | Barangay Business Clearance| Brgy   |
| SEC Cert. of Reg.     | SEC     | Mayor's / Business Permit  | BPLO   |
| BIR Form 2303         | BIR     | Fire Safety Insp. Cert.    | BFP    |
|                       |         | Sanitary Permit            | CHO    |
|                       |         | Building / Occupancy Permit| OBO    |
+----------------------------------------------------------------------+
[Filters v]   ... existing charts unchanged ...
```
Mobile (< 768px):
```
ADMINISTRATIVE DOCUMENTS · RETAIL
Retail Dashboard
[Refresh] [Download Report]
+----------------------+
| Number of Branches > |
| 48                   |
+----------------------+
+- List of Permits ----+
| Business Reg. & Legal|
| DTI ... | DTI        |
| (3 rows)             |
| LGU Permits          |
| (5 rows)             |
+----------------------+
[Filters v] ...
```
Sidebar:
```
[icon] Administrative Documents  v
   RETAIL
   Dashboard | New Entry | Bulk Entry | Records | Import/Export Excel
   PROPERTIES
   Lease of Contract
```

## Better idea
1. (Recommended) Later: "On file" count per permit row (`41 / 48`) linking to filtered Records; makes the list actionable instead of static.
2. Show the agency as a small muted chip next to the permit name instead of a second column on mobile, to save width.
3. Add a "Number of Leases" tile on the Lease page later so Properties has the same header shape as Retail.

## Out of scope
On-file column, expiry chips per permit, any schema/migration, permission/key/URL changes, Dorm under Properties, period picker (pending Open question 1).

## Open questions
1. ANSWERED (John 20 Nov): Charges-style dashboard -> MVP item 5. Remaining: confirm period date = upload date.
2. Recommended (main): Number of Branches follows filters and replaces the old "Total Branches" card -> MVP item 3. Awaiting John's approve.
