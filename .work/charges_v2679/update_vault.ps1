$vaultRoot='C:\Users\John Joshua\Desktop\ORDESK-Vault'
$zipPath='C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip'
$startMarker='<!-- CODEX_V2_679_CHARGES_EXPORT_START -->'
$endMarker='<!-- CODEX_V2_679_CHARGES_EXPORT_END -->'
function Set-TaskNote([string]$relativePath,[string]$body) {
    $notePath=Join-Path $vaultRoot $relativePath
    $old=[IO.File]::ReadAllText($notePath)
    $block=$startMarker+"`r`n"+$body.Trim()+"`r`n"+$endMarker
    $start=$old.IndexOf($startMarker)
    if($start -ge 0){
        $end=$old.IndexOf($endMarker,$start)
        if($end -lt 0){throw "Incomplete task marker in $relativePath"}
        $new=$old.Substring(0,$start)+$block+$old.Substring($end+$endMarker.Length)
    }else{$new=$old.TrimEnd()+"`r`n`r`n"+$block+"`r`n"}
    [IO.File]::WriteAllText($notePath,$new,[Text.UTF8Encoding]::new($false))
    Write-Output "Updated $relativePath"
}
Set-TaskNote 'NEXT.md' @'
## V2.679 Charges export - localhost applied, controlled outputs verified (19 Oct 2026)
- Active checkout: `C:\xampp\htdocs\monitoring_system`; `http://localhost/monitoring_system/audit_dashboard.php?workspace=overview`; JS cache 2.679. Five installed/package files: audit_dashboard.php, assets/charges_overview.js, assets/dashboard_report_export.js, PRD.md, ARCHITECTURE.md. Backups: `_codex_backups/V2.679_charges_export_before/` and `V2.679_resume_before/`; unrelated existing shared/Adjustment edits retained.
- Native snapshot replay fixes report override/hidden-tab data-settings divergence. XLSX now shares ordering/pivot filters, Both metric sheets, numeric percentages. Dense Both plots/rankings and Both tables paginate separately; KPI year/value spacing, source-font-aware chart fit, explicit empty states, filter summaries, stale/cancel/empty guards and cached visual format parity added. Quarterly IDs and colors preserved. No SQL or live deployment.
- Passed: 15 data/settings cases + native 2/16-entity quarterly/color/zero-value regressions + reliability/error/duplicate/stale/close checks. Actual PDF/JPEG/PPTX/XLSX downloads in six controlled scenarios, 102 total PDF pages rendered and visually inspected (largest 43 pages, 16 entities, two years, all quarters, Both). Numeric XLSX values and preview/image bytes reconcile. Zero final console/network/layout errors. Large run took several minutes.
- ZIP: `C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip` (five source/guide files + README/manifest/verification; hashes match installed files). Requires current V2.678 baseline; not standalone from last-confirmed live V2.652. Live version unchanged.
- BLOCKER: real URL redirects to login, with no accessible Audit session/test account. Browser fixtures use synthetic data and stubbed authorization, so real Audit permissions/database filtering are NOT verified. No new screenshots were available; historical vault images reviewed. Native Excel/PowerPoint and other report modules untested. Next: John verifies authenticated Audit localhost; uploads manually when satisfied. See [[bug-log/2026-10-19-charges-export-v2679]].
'@
Set-TaskNote 'modules/charges-report.md' @'
## V2.679 - Charges Report export fix (19 Oct 2026)
- Root causes: report-only changes selected a separate chart renderer; hidden tabs independently reread saved settings and later data; XLSX ignored chart order and pivot filters/header sorts; share columns could receive currency formatting; Both tables were partitioned as one table; Both ranking plots retained tiny half-width rendering. Fallback KPI year captions touched large amount glyphs. Empty plots could emit undersized labels.
- Applied `covAppliedSettings`, shared `tableRows`, read-only `cov:report-settings` replay of captured settings/data, URL/source fingerprints, inherited-setting refresh preserving report overrides, snapshot Peso/company choices, percentage styles, independent Both sheets, native metric/ranking pages and metric-table partitioning before year/column/row splits. Native source-font scale and measured room preserve proportions; KPI spacing, explicit empty states and wrapped filter summaries complete the visual path. Visual formats use the same cached preview image bytes. Missing/empty/cancelled/stale exports reject without downloading; controls recover.
- Changed: `assets/charges_overview.js`, `assets/dashboard_report_export.js`, `audit_dashboard.php` (JS 2.679), `PRD.md`, `ARCHITECTURE.md`. No SQL, financial calculation, role or schema changes. V2.678 quarterly IDs, chronological quarter/year datasets and custom colors retained; original PHP/JS backup and active CSS verified against prior ZIP.
- Verification: 15 data/settings cases (45 entities data check); native quarter/color/no-record/numeric-zero regressions for 2/16 entities; repeated/stale/double/failed/denied/cancelled export checks; six actual controlled downloads in PDF/JPEG/PPTX/XLSX. PDFs 9/10/10/21/9/43 pages: all 102 rendered and visually reviewed; JPEGs 2880x1620; workbook headers/values/number formats and totals match snapshots; formula-looking text remains literal. PDF/JPEG/PPTX embedded bytes match preview. Zero final console/network/layout warnings/errors. Large run takes minutes. Syntax and package hash checks passed.
- Delivery: `C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip`; changed files only, requires V2.678 baseline. Active `C:\xampp\htdocs\monitoring_system`, Overview URL above. Backups under `_codex_backups/V2.679_charges_export_before` and `V2.679_resume_before`. No live deploy.
- Limits: real Audit route redirects to login; no authenticated Audit context was available. Tests use real localhost assets but synthetic fixtures and stubbed authorization; real DB filters and real user data remain unverified. No new attached screenshots; three historical vault screenshots inspected. PNG hidden for Charges; no CSV. XLSX parsed with openpyxl and PPTX checked as a package; native Office apps and other report modules untested. See [[bug-log/2026-10-19-charges-export-v2679]].
'@
Set-TaskNote 'patterns/download-report-pattern.md' @'
## V2.679 Charges snapshot / format contract
- Read applied panel state (`covAppliedSettings`) before saved defaults. Capture URL, graph choices/data and settings together. Native read-only copies receive `cov:report-settings` with `reportGraph`, never independently choose current settings/data. Update Preview refreshes inherited source settings and preserves deliberate report overrides.
- Keep quarter/year IDs/colors unchanged. Native Both plots use separate metric pages when readability requires it; ranking slices must pass through `splitMetrics` too (do not exclude `.cov-rank-section`). Split Both tables BEFORE year, period and row partitions; each metric may have different table filters. `ORDESKChargesGraphChoices.tableRows` is shared by native tables and snapshot rows. Percentage columns carry percentage metadata and numeric values; workbook Peso/company options are snapshot-owned.
- Measure stage room and native SVG source fonts, preserve proportions, separate KPI year/value line boxes, and render explicit no-activity states. Visual reports include paginated applied-filter summaries. PDF/JPEG/PPTX package identical cached preview pages without rerendering when only the container format changes; XLSX uses structured snapshot rows.
- Source fingerprints, busy/duplicate guards, image readiness and generation/close checks prevent stale, blank or cancelled files. The encoded-image budget is 256 MiB with an explicit error rather than silent truncation.
- Controlled verification: six scenarios, four formats each, 102 PDF pages all inspected; largest 43-page/two-year/all-quarter/16-entity/Both deck. Real Audit authentication and real DB filters remain unverified because localhost redirected to login. Details: [[bug-log/2026-10-19-charges-export-v2679]].
'@
Set-TaskNote 'reference/patch-history.md' @'
## V2.679 - Charges Report export fix
19 Oct 2026: native applied-settings/data snapshot replay, Excel ordering/pivot/percentage fixes, Both plot/ranking/table pagination, font/space fit, empty/error/stale handling, applied-filter summaries and cached format parity. Five installed source/guide files; no SQL/live deploy. Six controlled scenarios downloaded in PDF/JPEG/PPTX/XLSX; all 102 representative PDF pages inspected, largest 43. Real Audit login/database-filter verification pending. ZIP: `C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip`. Requires current V2.678 baseline. See [[bug-log/2026-10-19-charges-export-v2679]].
'@
