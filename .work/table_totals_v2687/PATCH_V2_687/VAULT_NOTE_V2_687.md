# VAULT NOTE V2.687 — TABLE TOTAL RULE

Read-only ang ORDESK-Vault sa permission profile ng session. Hindi nabago ang vault; gamitin ang talang ito para mailapat ang eksaktong update. Nabasa ang kasalukuyang 00_INDEX, NEXT at kaugnay na rules. AGENTS.md at CLAUDE.md ng project ay na-update at kasama sa package.

## rules/dashboard-standard.md
Wala pang file na ito sa kasalukuyang vault. Gumawa ng maikling note na tumuturo sa `[[rules/design-and-report-standard]]` at `[[rules/dashboard-standard-universal]]`, at idagdag:

**TABLE TOTAL RULE (pinal, 20 Okt 2026):** Bawat dashboard card na Table chart type ay may Total sa dulo ng row: signed sum ng lahat ng naka-display na period/taon, bawat metric hiwalay; may grand-total row kung wala pa. Kasama ang negative values at Q4 kapag pinili. Sundan ang Charges Report style at % formula: signed total / sum ng absolute row totals ng parehong metric × 100; huwag sum/average ng percentages. Pareho ang Total sa Preview, PPTX, PDF, JPG, PNG at XLSX; readable, walang putol/overlap. Existing Total/Net ay huwag doblehin o paghaluin sa ibang metric.

## rules/report-design-checklist.md
Idagdag sa checklist: "Bawat Table chart type ay may Total (sum ng lahat ng displayed period/taon, bawat metric hiwalay) at grand-total footer; kapareho ng Charges ang style/% formula at pareho sa dashboard at lahat ng Download Report format. I-check ang negative values, sort at lahat ng continuation."

## rules/dashboard-standard-universal.md at rules/design-and-report-standard.md
Idagdag ang pointer sa bagong `[[rules/dashboard-standard]]` TABLE TOTAL RULE para makasunod ang master at automatic dashboard routing.

## reference/patch-history.md
- V2.687 TABLE TOTAL (20 Okt 2026): shared signed totals/footer sa 10 Adjustment chart cards + Calculation footer; Charges annual table gap; saved Adjustment sort; XLSX table snapshot; uppercase header measurement. Desktop `PATCH_V2_687` + `.zip`; prerequisite V2.683; walang SQL. Source audit: `AUDIT_V2_687.md`; evidence: `EVIDENCE/`. Hiwalay sa dati nang V2.687 Sentry Monitoring; huwag burahin/palitan iyon.

## 00_INDEX.md
Idagdag sa routing: "Table Total / missing Total / quarterly or monthly table: [[rules/dashboard-standard]] + [[rules/report-design-checklist]] + [[modules/adjustment-report]]." Idagdag sa changelog ang V2.687 TABLE TOTAL rule at package pointer.

## NEXT.md
Idagdag ang estado: V2.687 TABLE TOTAL localhost applied; manual 3-row sums, sorted dashboard/report at Preview/PPTX/PDF/JPG/PNG/XLSX fixture verification; hindi authenticated/live tested; Desktop PATCH_V2_687. **Huling na-deploy: V2.683 pa rin** hanggang kumpirmahin ni John. May naunang V2.687 Sentry package; magkaibang patch ang mga ito.

## modules/adjustment-report.md
Idagdag sa changelog: shared helper `assets/dashboard_table_totals.js`; Total columns at footer sa `adjustment_overview.js`; Calculation footer sa `helpers/adjustment_dashboard_view.php`; table snapshot sa exporter; cached assets/sentinel 2.687. Tingnan ang `AUDIT_V2_687.md` at `EVIDENCE/verification.json` para sa eksaktong coverage/limitations.
