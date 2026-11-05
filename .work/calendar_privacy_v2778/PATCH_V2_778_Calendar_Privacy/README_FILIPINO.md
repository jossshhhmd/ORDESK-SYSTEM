# V2.778 Calendar privacy at schedule counts

Kailangan muna: V2.777-compatible runtime at daily activities setup. Ihambing muna ang live files sa before_sha256 ng MANIFEST.json; kung iba ang baseline o may mas bagong pagbabago, huminto at ipa-review bago mag-overwrite.

Bago mag-upload, gumawa at i-verify ang backup ng tatlong existing live files at database. Walang SQL o data migration sa patch na ito.

Upload mula sa loob ng folder, panatilihin ang paths:
- audit_calendar.php -> application root
- assets/audit_calendar.js -> assets/
- assets/audit_calendar.css -> assets/

Itinatago ng Calendar ang destination sa mga view at tooltip hanggang buksan ang date. Ang daily at inventory counts sa Schedule Monitoring ay magkahiwalay; daily count ay confirmed staff mapping lamang at kasama ang Leave/Rest Day. Unlinked records ay hindi awtomatikong ina-assign. Ang daily count ay para sa kasalukuyang napiling year/period/search, hindi lamang sa buwan na nakabukas sa calendar.

Paano i-verify sa live: View Page Source hanapin <!-- patch-v2.778-calendar-privacy --> at assets/audit_calendar.js?v=2.778, assets/audit_calendar.css?v=2.778. Suriin ang Last Modified ng tatlong file at mag-hard refresh. I-check ang Month/Week/Agenda/Year, click date, staff-filtered View assignments at hiwalay na counts. Ang sentinel at hash ay hindi patunay ng kumpletong live behavior. Ibalik ang tatlong verified live backup files kung kailangan ng rollback.

Checks: synthetic privacy/date detail at PHP count/filter/unavailable fixture, JS syntax, PHP lint, diff check. Hindi na-test sa browser o live hosting/database; i-verify ng owner. Presentation privacy lamang ito, hindi server access control; makikita ang detalye kapag binuksan ang date.
