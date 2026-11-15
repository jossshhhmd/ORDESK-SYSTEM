# SPEC - Display Asset UI/UX + barcode labels (Stock Control view)
Status: APPROVED by John 2026-11-15, built as V2.890. Author: Claude.
Build deviations: print view is display_assets.php?labels= (same file, reuses isSmUser) instead of a new file; no PRINT_LABELS log (one row per label would flood History).
Scope: UI for SM users (STOCK_CONTROL / ADMIN / SM staff via isSmUser) + printable barcode labels.
RETAIL (branch) view stays exactly as is. Flow, POST actions, permissions, DB values unchanged. No SQL.
Files: display_assets.php (PHP + inline CSS/JS) + new display_asset_labels.php (print view). Pipeline skipped (2 files = main only).

## Problems seen (screenshot 2026-11-15, SC1 view, 266 in storage)
1. Long page before the work: header, 4 summary cards, 4-step flow strip, Create panel, Filter panel, then tabs.
2. 266 rows in one table; every row repeats "Physical stuchi code", "Created", "Last updated".
3. Solid red Delete on every row = loudest element, easy misclick.
4. Raw status text "IN_STORAGE".
5. Assign bar far from the checkboxes.
6. Search hidden in a collapsed panel, needs a reload.
7. Branch Assets / Return Queue render the table once for "All" + once per branch (7x rows in DOM).

## Decisions (John 2026-11-15)
- Delete: Claude's call -> quiet trash icon in the row (red on hover, aria-label, confirm kept).
- Summary cards + flow strip: removed for SM users ("nakakasagabal").
- Grouping (idea 1): included.
- RETAIL view: not touched.
- Labels: sticker paper or plain paper + tape -> same A4 layout works for both.
- Scanning later: yes, possible -> barcode must be scannable.
- Label text: big short code (e.g. JT7N) with asset type (DM04 OCTAGON FOR SET) under it.

## Proposal (SM users only)
A. Header: title + one line context; "+ Create Codes" button opens the existing create form inline (no drawer).
B. No summary cards / flow strip. Tabs carry counts: SM Storage 266 | At Branches 34 | Return Queue 0 | History.
C. Toolbar per tab: instant search (client-side, code/type/SC) + SC tag select + branch chips (Branch/Return tabs). Old GET filters keep working.
D. SM Storage grouped by Asset type + SC tag: group header "DM04 OCTAGON FOR SET · SC4 — 120" with a group checkbox (select all in group) + collapse button. Groups show 50 rows, then "Show more (70 left)".
E. Rows denser: code in mono + copy button; status pill English label (In storage / For receive / In use / For return; DB value unchanged); location one line; date "Nov 13, 2026" (time in tooltip); trash icon.
F. Sticky selection bar, visible only with 1+ selected: "12 selected · Assign to [Branch v] [Assign] [Print labels] [Clear]". Return Queue: "Receive selected to SM".
G. Branch Assets / Return Queue: table rendered once, branch chips filter by data-branch.
H. States: empty state per tab, "No match for 'xyz'", sticky table header, mobile stacked row cards.

## Barcode labels
- Barcode = Code128 of the full display_code (e.g. SM-SC4-JT7N). Handheld USB scanners read it; no new DB column, all existing codes work.
  Why Code128 not QR: small PHP encoder (~60 lines, no library/CDN), fits a cut label; QR needs a big encoder. Phone scanning apps also read Code128.
- Rendered server-side as inline SVG (crisp on print).
- Label layout (top to bottom, John 2026-11-15): barcode, short code BIG bold (JT7N), asset type without a trailing "FOR SET" (DM04 OCTAGON). No full code / SC line (the barcode still encodes the full code).
- Auto: after "Create Codes" success, the print view of the new codes opens (new tab) -> print, cut, stick.
- Reprint: select rows (or a whole group) -> "Print labels".
- Print page display_asset_labels.php?ids=1,2,3: isSmUser check, ids as ints, prepared query, max 300 per print.
  A4, 3 x 8 = 24 labels/page (~63x34mm), dashed cut lines + gap, `@media print` hides buttons, "Print" button on screen.
- Log PRINT_LABELS in existing display_asset_logs (no schema change).

## ASCII preview
Desktop:
```
Display Asset / Stuchi                                   [+ Create Codes]
[SM Storage 266] [At Branches 34] [Return Queue 0] [History]
[Search code, type, SC...      ] [All SC v]                    266 assets
[ ] DM04 OCTAGON FOR SET · SC4 — 120                               [−]
  [x] SM-SC4-ME2E ⧉  (In storage)  SM   Nov 13, 2026              🗑
  [x] SM-SC4-JT7N ⧉  (In storage)  SM   Nov 13, 2026              🗑
  ...                         [Show more (70 left)]
[ ] STUCHI · SC1 — 146                                              [+]
┌ 2 selected  Assign to [Branch v] [Assign]  [Print labels]  [Clear] ┐
```
Mobile:
```
Display Asset              [+ Create]
[Storage 266][Branches 34][Return 0][History]  (scroll x)
[Search...                  ]
[ ] DM04 OCTAGON · SC4 — 120   [−]
┌[ ] SM-SC4-ME2E   (In storage)┐
│ SM · Nov 13, 2026          🗑│
└──────────────────────────────┘
[2 selected [Branch v] [Assign] [Print]]
```
Label (A4, cut on dashes):
```
┌ - - - - - - - - - - - ┐
   ║▌║║▌▌║║▌║▌║║▌║▌▌║║
          JT7N
      DM04 OCTAGON
└ - - - - - - - - - - - ┘
```

## Heads up
- renderDisplayAssetTable() is shared with RETAIL -> SM gets a new render path; RETAIL keeps the old function untouched.
- Bulk forms use `form="..."` checkboxes + validateBulkAssignForm/validateBulkAction + #selectedAssetCount -> keep names/IDs; sticky bar submits the same forms.
- Tab JS (data-tab-target) + redirectDisplayAssets hashes -> keep tab ids.
- Create success flash -> needs the new ids to open the print view (session flash value, no schema).
- Admin Access banner + sidebar width 293 -> sticky bar inside .main, not fixed to viewport left.
- Popup blockers may stop the auto-open tab -> fallback "Print 20 new labels" button in the success message.

## Out of scope
POST handlers logic, permissions, DB/statuses, RETAIL view, History content, sidebar, scan-to-act (next patch).

## Checks
php -l on both files; one check.php: Code128 encoder self-check (known string -> expected bars), labels page rejects non-SM + non-int ids.
