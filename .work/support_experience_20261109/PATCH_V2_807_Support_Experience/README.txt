PATCH V2.807 - Support Calendar UI, date request at Project Gantt
May-akda: Codex, 9 Nobyembre 2026. LOCAL VERIFIED / HINDI DEPLOYED.
Kailangan muna: V2.806 at kumpletong dating Support workflow/calendar setup.
Kailangan ding existing ang assets/calendar_kpi_alpine.min.js (Alpine 3.17.5).
WALANG BAGONG SQL. Walang owner/account/permission/data change.
Hindi nito awtomatikong inaayos ang kulang na hosting tables/config/owner.

Eksaktong i-upload (buong files, panatilihin ang folders):
ROOT:
  support_calendar.php
  system_support.php
helpers/:
  system_support.php
  support_calendar.php
assets/:
  support_calendar.css
  support_calendar.js
  support_ui.css
  support_gantt.min.js
  support_gantt_LICENSE.txt
README.txt at MANIFEST.json ay gabay lang; hindi kailangang i-upload sa public site.
Walang tests/tooling/specs/prior SQL o cumulative files sa ZIP.

Ano ang binago:
- Existing Tailwind/daisyUI components, scoped Support layout at phone controls.
- Click ng petsa: selected-day panel agad, matching Request schedule action.
- Parehong start/end ang selected date; tentative hanggang owner confirmation.
- Invalid/past dates may malinaw na message. May safe calendar return context.
- Failed request: safe fields/dates/token restored on server kahit walang JS;
  successful/retried create: existing ticket receipt, walang duplicate booking.
  Maaaring kailangang piliin muli ang attachment kung hindi narecover sa staging.
- Project Gantt: read-only published work, 25 rows/page, real stage counts,
  safe public details, explicit cancellation at accessible/mobile list fallback.
- Walang fabricated completion percent. Hiwalay ang completed/uploaded/live accepted.

Bago mag-upload:
1. I-backup ang existing hosting files. I-download ang copies at ikumpara ang
   SHA256 sa before_sha256 ng MANIFEST.json. PowerShell:
   Get-FileHash -Algorithm SHA256 -LiteralPath '<downloaded-file>'
   Kapag hindi tugma: STOP, ipa-review ang hosting baseline. Huwag blind overwrite.
   null before_sha256 = bagong asset; kung may existing file doon, ipa-review muna.
2. Hindi cumulative ito. Kung wala pang V2.806/prior prerequisites, sundin muna
   ang tamang naunang delivery. Huwag mag-import ulit ng SQL blindly.
3. I-check na existing ang assets/calendar_kpi_alpine.min.js; hindi ito kasama
   dahil unchanged prior dependency. Walang npm/build na kailangan sa hosting.
4. Ikaw ang manual upload. Walang deployment na ginawa si Codex.

Paano i-verify sa live pagkatapos ng upload:
- View Page Source sa Calendar at New Request: hanapin
  <!-- patch-v2.807-support-experience -->
  support_ui.css?v=2.807, support_calendar.css?v=2.807,
  support_calendar.js?v=2.807; Gantt library ?v=1.2.2.
- Check Last Modified at file hashes; hard refresh. Kung cached pa sa CDN,
  i-verify muna ang asset bytes/cache bago sabihing latest ang screen.
- Piliin ang today/future day, Request schedule: parehong start/end dapat tama.
  Mag-trigger ng validation error, i-check retained fields; mag-submit nang valid,
  i-check ticket receipt at Back to selected calendar day. Tentative pa rin ito.
- Project Gantt: safe published work/list, correct period/filter/page totals,
  cancellation/stages at authorized details. Read-only ang bars.
- Phone/desktop: header/banner, selected day, readable controls/list/focus/scroll.
  Ito ay owner acceptance; hindi browser/device tested ng Codex.

Kung Schedule unavailable pa rin:
Hindi ibig sabihin na free ang dates. Sa effective authorized Support operator,
basahin ang safe Setup check reason. I-verify READ-ONLY ang prior table/columns/
indexes/engine at configured ACTIVE owner. Huwag manghula ng owner ID o mag-import
ng SQL. Report ang safe reason at baseline para ma-diagnose ang exact live cause.
Kung workflow setup mismo ang kulang, request submission remains unavailable.

Local evidence: TDD RED before runtime edits; GREEN 147 assertions (41/46/60)
sa 3 isolated MariaDB groups; real rendered PHP fragments, chart adapter assertions,
185 scoped CSS selectors, 5 PHP + 3 JS + 1 inline syntax check, reproducible build,
unchanged Audit/sidebar/Alpine, preserved line endings and ZIP bytes/hashes PASS.
Tailwind CLI stall fixed by explicit-candidate compiler API; pinned library source,
lock integrity/read-only options and MIT notice checked. Gantt UTF-8 punctuation
regression caught and corrected before delivery.
HINDI TESTED: browser/UI/phone/HTTP multipart transport, hosting schema/config/owner,
production performance, actual live request/publication acceptance. No app/live DB
reads/writes, deployment, commit o destructive cleanup. Existing unrelated access
helper runtime-DDL behavior and old worktree deletions are outside this patch.
