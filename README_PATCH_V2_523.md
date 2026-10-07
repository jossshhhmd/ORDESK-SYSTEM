# ORDESK PATCH V2.523 — Analysis Records

Requires current V2.522 installed. Changed-file-only patch.

Back up matching files. Upload adjustment_report.php, helpers/adjustment_dashboard_view.php, assets/dashboard_sort.js and assets/dashboard_report_export.js into monitoring_system, preserving their folders and overwriting matching files. Upload the five updated guides to the application root. Refresh with Ctrl+F5. README and manifest are delivery notes; no SQL migration is needed.

Analysis now offers Records in Type of Adjustment, Reason of Adjustment and Inventory Category Breakdown, with an aligned count row, Total/%/Total + %, raw-count sorting and an independent Records color. Each graph keeps its own choices. Both remains Qty + SKU. Records counts posted rows, including rows without Item/Quantity; Records % uses all filtered records. PNG/PDF retain the current visible layout, and selected Analysis Excel sheets include numeric Records and Records %. Other graphs, queries, calculations, permissions and workflows remain unchanged.

Review: source paths and existing aggregate contracts inspected; changed-file ZIP contents/hashes reviewed. Local syntax, browser, database and live tests were skipped at the user's request. Application checkout was read only; no deployment was performed. Operator should check each Analysis graph's Records/Total/% modes, sorting, colors, independent controls and report downloads after upload.
