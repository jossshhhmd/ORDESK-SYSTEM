# PATCH V2.669 - Download Report: pivot table slides no longer fail "Gate failed ... overlap"

Kailangan muna ang: V2.653 hanggang V2.668 (lahat ng nasa local; ang live ay V2.652 pa).
Walang SQL. Walang bagong JS; CSS lang + cache version.

Sanhi (nasukat sa localhost): ang dashboard rank column ng pivot table (`.cov-pv-rank`) ay 34px at nagwa-wrap. Kapag 2 digits ang rank (10 pataas), 2 linya ang row (72px imbes 44px), lumaki ang table (735px imbes 616px) at tumama sa footnote "Amount share uses signed amount..." -> `Gate failed: content fill 95% 96%, overlap 9-11` sa slides 9-16 (All Branch / Section 2 of 10 ... 9 of 10). Ang unang chunk (rank 1-9) lang ang pumapasa.

Ayos: `assets/dashboard_report_export.css` (dulo ng file): sa `.ar-stage-reflow` ang rank ay nowrap (min 64px) at ang pangalan ay hindi na naka-clip (walang 190px ellipsis).

Mga file (5): assets/dashboard_report_export.css, adjustment_report.php, audit_calendar.php, audit_dashboard.php, dorm.php (isang linya lang: `dashboard_report_export.css?v=2.670`).

Na-verify dito (local copy ng Charges Overview, headless): bago ang ayos 8 slides ang bumagsak; pagkatapos, 24 slides ang nagawa, walang gate error, at ang "All Branch / Section 2 of 10" ay may ranks 10-18, Total at footnote nang walang overlap.
Hindi na-verify: 2 taon na seleksyon, PPTX/PDF/JPG file output, Adjustment/Dorm/Calendar slides, mga slide maliban sa Charges Overview.
Ang Category Breakdown slide ay hindi ko nakitang sira sa local data ko (gauges + period bands, pumupuno ng lapad); kung sira pa rin sa iyo, i-screenshot.
