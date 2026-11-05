PATCH V2.779 — Audit Calendar Mobile

Kailangan muna: V2.778-compatible na runtime at V2.777 dependencies. Hindi pa verified ang live baseline; ihambing muna ang before_sha256 sa MANIFEST.json sa aktuwal na live files. Kung hindi tugma, huwag mag-overwrite; kailangan muna ng compatibility review.

Bago mag-upload, mag-backup ng tatlong aktuwal na live file. Walang SQL sa patch na ito.
Ilagay sa root: audit_calendar.php
Ilagay sa assets/: audit_calendar.js, audit_calendar.css
I-upload ang assets at pagkatapos ang PHP. Ang buong file ay naglalaman ng prerequisite na naunang pagbabago; huwag ihalo sa hindi tugmang baseline.

Paano i-verify sa live: hard refresh; sa View Page Source hanapin ang patch-v2.779 at assets/audit_calendar.css?v=2.779 at assets/audit_calendar.js?v=2.779. Suriin ang Last Modified ng tatlong file. Sa phone, tingnan ang buong buwan, piliin ang may maraming activity at tingnan ang lahat ng detalye; subukan din ang empty month, views at filters. Suriin muli ang desktop. Ang lokal na automated checks ay hindi kapalit ng live/phone acceptance.
Kung may problema, ibalik ang tatlong aktuwal na live backup file at i-hard refresh.
