# PATCH V2.670 - Download Report: Category, All Branch / Section at pare-parehong sukat; Company KPI Cards sa iisang pahina

Kailangan muna ang: V2.653 hanggang V2.669 (lahat ng nasa local; live ay V2.652 pa). Walang SQL. Walang database change.

## Ano ang binago (assets/dashboard_report_export.js + .css)
1. **All Branch / Section (at lahat ng table na hinahati na "x of N")**: pareho na ang taas ng row sa bawat pahina; ang huling pahina ay hindi na iniuunat na mas malaki kaysa sa una (dati mas matangkad ang rows kapag kaunti ang natira).
2. **Category Breakdown**: iisang sukat sa lahat ng pahina; 4 na gauge sa isang slide kapag 1 taon, 2 gauge kada slide kapag 2 taon (ang 4 sa isang slide ay hindi pumasa sa 20px na label rule). Walang putol o lumalagpas.
3. **Company KPI Cards**: lahat ng company sa ISANG pahina (hanggang 20). 3-5 columns ayon sa dami. Kapag higit 8 ang company: ang apat na tile sa taas ay naging isang linya ng buod, nasa row ng amount ang change chip, at hindi na ipinapakita ang mini trend/peak (walang espasyo para sa 20px na text). Kapag 8 pababa, buo pa rin ang card.
4. Cache: JS/CSS `?v=2.671` sa audit_dashboard.php, adjustment_report.php, dorm.php, audit_calendar.php (isang linya lang bawat isa).

## Na-verify (local copy ng Charges Overview, 2025 + 2026, headless)
- 30 slides, walang gate error (overlap 0 / overflow 0).
- Category 1 of 2 at 2 of 2, All Branch / Section (2025 at 2026 chunks), Company KPI Cards (13 cards, 1 pahina) tiningnan.
- Dati sa parehong data: gate failed sa Category (4 gauge) at Company cards; ayos na.
## Hindi na-verify
- 1 taon na deck pagkatapos ng patch na ito, PPTX/PDF/JPG file output, Adjustment/Dorm/Calendar, at ang live (V2.652 engine) na itsura.
- Ang mini trend ng Company cards ay nawawala kapag higit 8 ang company (limitasyon ng 20px rule).
