# V2.735 Audit Directory table click

Kailangan muna: V2.734 at lahat ng dependency nito; kumpirmahin ang live baseline.
1. I-backup ang kasalukuyang mga file sa hosting.
2. I-upload ang audit_directory.php sa root at assets/audit_directory_insights.js sa assets/.
3. Walang SQL.
4. Sa View Page Source hanapin ang <!-- patch-v2.735 --> at assets/audit_directory_insights.js?v=2.735; tingnan ang Last Modified at mag-hard refresh.
5. I-click ang period at totals sa Active Manpower table at ihambing ang bilang at empleyado. Ang totals across periods ay snapshots, kaya maaaring maulit ang empleyado.
6. Kapag may problema, ibalik ang dalawang backup file.

Hindi na-verify ang browser, visual at live data.
