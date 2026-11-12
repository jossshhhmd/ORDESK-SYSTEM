# PATCH V2.660 - V2.657 to V2.660 in one delivery (cumulative from V2.653; live = V2.652)

| Patch | What |
|---|---|
| V2.657 | Adjustment slides: SVG style freeze (black 3D floor, overlap), 79 locations split into slides, plot height fit, subtitle = metric (see `PATCH_V2_657_README.md`) |
| V2.658 | Universal dashboard standard: Download Report on Overview only, no "Not everything is shown" for a quarter / period (see `PATCH_V2_658_README.md`) |
| V2.659 | Universal auto-fit of report slides (Charges and Adjustment) |
| V2.660 | Chart colours / Graph Options saved per user on the server (all dashboards) |

Rules applied: `report-design-checklist`, `dashboard-standard-universal`, `report-slide-autofit-universal`, `dashboard-color-persistence-universal` (ORDESK-Vault/rules).

## Files (replace / add on live, same relative path)
Replace: assets/dashboard_report_export.js, assets/dashboard_report_export.css, assets/adjustment_overview.js, assets/adjustment_tabs.js, assets/adjustment_dashboard_controls.js, assets/charges_overview.js, assets/charges_dashboard.js, assets/kpi_peso.js, assets/audit_calendar.js, adjustment_report.php, audit_dashboard.php, dorm.php, audit_calendar.php, helpers/dashboard_report_export.php
**Add (new):** assets/dashboard_prefs.js, dashboard_prefs.php, helpers/dashboard_prefs.php
Optional SQL: `PATCH_V2_660_dashboard_user_prefs.sql` (hakbang sa phpMyAdmin sa ibaba; pumili muna ng database).
Not changed: queries, totals, filter logic, permissions of the dashboards, schema of existing tables, dashboard_report_authorize.php. Backups: `_codex_backups/report_autofit_color_prefs_2026-10-16/` (state before V2.659/660), `dashboard_universal_2026-10-16/`, `adjustment_slide_fixes_2026-10-16/`.

## SQL / bagong table (V2.660): `dashboard_user_prefs` - OPTIONAL ang SQL
**Kusang nalilikha ang table** sa unang load ng kahit anong dashboard (Adjustment, Charges, Dorm, Audit Calendar) kapag may CREATE permission ang DB user ng live site. Kaya **walang kailangang gawin** sa karaniwang kaso, at **optional** ang SQL file. Additive lang: `CREATE TABLE IF NOT EXISTS`; walang DROP / DELETE / UPDATE / ALTER at walang ginagalaw na umiiral na table o data. (Ang "ON UPDATE CURRENT_TIMESTAMP" sa file ay attribute lang ng column na `updated_at`, hindi UPDATE statement.)

### Kung gusto mong patakbuhin ang SQL mano-mano (phpMyAdmin)
1. Mag-backup ng database gaya ng dati (Export).
2. Buksan ang phpMyAdmin at **i-click muna ang pangalan ng database ng live site sa kaliwang listahan** (hal. `ordeskdb`). **Huwag laktawan ito**: kapag walang napiling database, lalabas ang error **#1046 No database selected**.
3. Pagkatapos mapili ang database, pumunta sa tab na **Import** -> Choose File -> `PATCH_V2_660_dashboard_user_prefs.sql` -> **Import** (o buksan ang tab na **SQL**, i-paste ang laman ng file, at **Go**).
4. Kung ipapatakbo mo ang file sa paraang walang napiling database (mysql command line, o na-paste sa SQL tab na walang napiling database), tanggalin ang `-- ` sa linyang `-- USE ordeskdb;` sa file at palitan ang pangalan kung iba ang live database.
5. Dapat lumabas: "Import has been successfully finished" (o "MySQL returned an empty result set" / 0 rows). Ligtas ulitin: kung nandoon na ang table, walang mangyayari.

### Paano i-verify na nalikha ang table
- phpMyAdmin: piliin ang database -> tab na **SQL** -> patakbuhin `SHOW TABLES LIKE 'dashboard_user_prefs';` -> dapat may isang row ang resulta. Pagkatapos `DESCRIBE dashboard_user_prefs;` -> 5 column: `user_id`, `pref_key`, `module`, `pref_value`, `updated_at`. (O makikita ang `dashboard_user_prefs` sa listahan ng mga table sa kaliwa pagkatapos i-refresh.)
- Sa app: palitan ang kulay ng isang chart (hal. Adjustment o Charges), maghintay ng ~1 segundo, tapos `SELECT user_id, pref_key, module, updated_at FROM dashboard_user_prefs ORDER BY updated_at DESC LIMIT 10;` -> dapat may row para sa user mo.

### Kung hindi makagawa ng table (walang CREATE permission at hindi pinatakbo ang SQL)
Hindi masisira ang dashboard at walang error na lalabas sa user: walang table = walang naka-save sa server, kaya ang kulay ay nananatili sa browser (`localStorage`) gaya ng dati; ang page ay hihinto sa pagsubok mag-save (10 minuto bago ulit subukan ang paglikha ng table). Checked: sa isang MySQL user na SELECT lang ang permission, ang load / save / remove ay nagbalik ng "wala" nang walang PHP warning, at ang endpoint ay sumasagot ng `{ok:false, unavailable:true}` (hindi error) na nagpapatigil sa pag-save ng page. Ang kulay ay mananatili sa bawat browser lang hanggang magawa ang table.

### Iba pa
- Rollback ng table ay optional: `DROP TABLE dashboard_user_prefs;` (mawawala lang ang naka-save na kulay; babalik ang dashboard sa browser copy / default).
- I-upload ang LAHAT ng bagong file nang sabay (`assets/dashboard_prefs.js`, `dashboard_prefs.php`, `helpers/dashboard_prefs.php`); nilo-load ng mga page ang `assets/dashboard_prefs.js`.


## V2.660 - colours that stay
**Audit (cause).** Every dashboard kept the user's colours / Graph Options only in the browser (`localStorage`): Adjustment + Dorm + Audit Calendar overview charts (`adjustment_overview.js`, key `ordesk.adjustment.visual.v617:<account>:<panel>`), Adjustment legacy palettes and layout (`adjustment_dashboard_controls.js`), Charges charts and trend / performance panels (`charges_overview.js`, `charges_dashboard.js`, key `ordesk.charges.visual.v519:<account>:<panel>`), KPI Peso (`kpi_peso.js`), Audit Calendar report options (`audit_calendar.js`). Browser-only storage is lost when site data is cleared / the browser is set to clear on exit / another PC or browser is used, and nothing was saved on the server. No code path resets a colour by itself (reset only runs from the "Reset colors" / "Reset graph" buttons).
**Change (shared).**
- Table `dashboard_user_prefs` (user_id + preference key -> value), `helpers/dashboard_prefs.php`; endpoint `dashboard_prefs.php` (POST, CSRF, session, View access to that dashboard module, same Adjustment role gate as the report; a user can only write own rows, key / size / row-count limits).
- Saved values come with every dashboard page (`data-dash-prefs` on the report root, written in `odr_register_html`), so charts draw with them on the first render. `assets/dashboard_prefs.js` (`ORDESKPrefs.getItem / setItem / removeItem`, same signature as localStorage): server value wins, localStorage is a cache / fallback, saves are debounced (flushed on page hide), nothing is sent when the value equals the server copy. A browser that only has old local choices migrates them to the server on the next save automatically (checked).
- All the files above now use `ORDESKPrefs` instead of `localStorage` (falls back to localStorage if the script is missing).
- **Download Report = same colours**: the hidden page copies load the user's server values and are read-only (`?ordesk_ro=1`: no save at all), and the report's own reads (KPI Peso, Company KPI cards, Adjustment / Charges saved settings) use the same store; Report-pages overrides still do not change the dashboard or the saved colours.
- Reset: the existing "Reset colors" / "Reset graph" buttons write the defaults (and are saved). Nothing resets on its own.
- Checked in code (jsdom): a fresh browser gets the server colour; the server beats a stale browser copy; an old browser-only copy is migrated; read-only copies send nothing; PHP save / load / update / remove ran against the local database. NOT tested through the real login / logout / second browser (code-only rule): test below.

## V2.659 - universal auto-fit
- **Cause of the blank sides in Charges (slide 2 Trend, SW/Ocampos).** The dashboard card is a two-column card (~540px) and its plot keeps a fixed 640:350 shape, so the card was about as tall as wide and fitted only the height of a 16:9 slide. Scaling the picture could not fix that.
- **Change.** In the hidden page copy (as for Adjustment since V2.657) a single-plot Charges chart card (Trend, SW/Ocampos) is moved into a copy of its own ancestors at 1360px; the chart engine redraws itself to the new box (the same as resizing the window), then the plot gets the height that makes the card 16:9 (width nudged so the engine re-reads it). Result: the card fills the slide in both directions, text and bars grow with the scale (about 1.35x), 1 year or 2 years is drawn by the engine as on screen. Cards already built for a slide (Category gauges), two plots side by side, sideways-scrolling plots and rankings are left as before.
- Adjustment (V2.657) uses the same widening before slicing; long lists continue on "x of N" slides (14 per slide).
- `stretchRows()` now runs for every live card that is short (tables, list rows: padding only, max 26px a row), Charges included. Console line per slide `[ORDESK report] slide N ...: fill (w %, h %)` as before.
- Charges hidden tabs / copies are now loaded in parallel (faster Update Preview).

## Checked slides (code review + node / jsdom tests; NOT seen in a browser)
Charges (15): KPI (unchanged) | Charges Trend (refit) | Category Breakdown (unchanged, V2.654) | SW/Ocampos (refit) | Charges Summary (table, stretch) | Area / H.O and Branch / Section (rankings, unchanged + stretch of table rows) | Company KPI cards (unchanged).
Adjustment: Summary, SW/Ocampos, Company, Locations (6 slides for 79), SW/Ocampos Breakdown, Type, Reason, Category, Warehouse, Source (engine bar / line: widened + height fit + slices); Calculation, Company Summary, Management Summary (HTML rows: stretch); KPI (unchanged).
Not verified visually: every slide above. Please send the test slides.

## Test on localhost, then live
1. Ctrl+F5 (new `?v=2.660`; `dashboard_prefs.js` is `?v=2.661`). Check network: `assets/dashboard_prefs.js` loads (200).
2. Colours: change a chart colour on Adjustment and on Charges, reload, close the browser, log out / in, open another browser / PC: the colour stays. "Reset colors" returns the default and stays reset. Table `dashboard_user_prefs` has rows for your user.
3. Download Report: preview uses the same colours; the dashboard colours do not change after Update Preview.
4. Download Report from Overview (Charges and Adjustment): look at every slide: fill (one direction ~100%, the other 90%+), no overlap, no black floor, all 79 locations present. Try 1 year and 2 years, Monthly and Quarterly.
5. Charges Overview Download Report still opens, Dorm and Audit Calendar reports still open.
6. Then download the test slides to `Desktop\test-slides`.

## Upload to live (CloudPanel File Manager / SFTP)
1. Back up the 14 live files that are replaced. 2. Upload everything in this folder at the same paths (including the 3 new files). 3. Hard refresh. 4. Open any dashboard once (creates the table if the DB user may CREATE), or run the SQL (select the database first, see the SQL section).

## Rollback
Put the 14 backed-up files back, delete the 3 new files (optional), hard refresh. The table can stay.
