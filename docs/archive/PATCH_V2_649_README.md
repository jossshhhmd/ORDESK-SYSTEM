# PATCH V2.649 - Charges Download Report follows the dashboard's Peso settings (cumulative with V2.648)

Only the download code changed (assets/dashboard_report_export.js). Backup: _codex_backups/charges_settings_parity_2026-10-15/assets/. Includes everything from V2.648 (assets/dashboard_report_export.css, audit_dashboard.php with ?v=2.648).

| Setting | Source | Where the report reads it | Status |
|---|---|---|---|
| KPI Peso (KPI Summary slide) | live data-kpi-peso on the KPI panel, then localStorage ordesk.kpiPeso.v1 | readKpiPeso(), render() wraps kpis() in withPeso | done |
| Company KPI Cards peso | same KPI Peso | kpiPesoSetting() (now live first) | done |
| Chart Peso | live data-cov-peso, else saved card value, else the KPI Peso | overviewSettings() | done |
| Bar style, Donut style, Top N, Highlight, Row mode (saved) | saved card state when the card is not on the page | overviewSettings() allow-list | done (Row mode is read but not drawn yet) |
| Excel currency format | KPI Peso + all chart Peso OFF -> no peso sign in the number format | workbookPesoOff in snapshot() | done |
| tableSort, colFilters, selectedPeriods, selectedGroups | saved card state | not read | not matched yet (needs the dashboard engine reuse) |

Notes
- A chart that has ever been opened on the dashboard already has its own saved Peso value (the dashboard saves the whole state, default ON). That value wins over the KPI Peso, as the rule says. The KPI Peso is inherited only by charts that were never opened.
- Settings are read each time the dialog/report is opened. Nothing is written to the user's localStorage.
