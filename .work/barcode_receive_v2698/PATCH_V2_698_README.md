# PATCH V2.698 — Pouch Receive at hiwalay na Barcode Feedback recovery

Lokal na correction lamang, 22 Oktubre 2026. Si owner ang mag-a-upload at magte-test sa hosting. Hindi deployed/live.

Kailangan muna: V2.697 application files, kasama ang V2.696 reference-search baseline at mga dating prerequisite. Hindi kasama rito ang buong V2.697. Hindi pa kumpirmado ang installed hosting baseline; last owner-confirmed live sa vault ay V2.683. Tiyaking naroon muna ang prerequisite files bago gamitin ang correction.

## Naayos at hangganan

Normal Receiver Name/ID -> isang receipt -> pouch COMPLETED + checked Stock/Barcode delivery synchronization/history sa iisang transaction. Authorization, destination, canonical contents, delivery/audit write o commit failure ay error pa rin; hindi false success. Walang dagdag na inventory deduction sa Receive.

Pagkatapos lamang ng delivery commit susubukan ang hiwalay na feedback transaction. Kapag setup/storage ang pumalya, received pa rin ang delivery. Ang bagong receipt na may canonical barcode ay may permanenteng note na `Barcode installation feedback required.` at isang BARCODE_FEEDBACK_DUE audit entry. Hindi ito nawawala kapag late na na-install ang setup at mas mataas ang MAX(receipt id) ng migration. Hindi binabago ang existing activation row, old receipt o genuine legacy exemption; walang blanket backfill.

Barcode Requests -> buksan ang received request -> Installation Feedback -> **Retry Feedback**. Nakikita ang eligible missing task bilang Awaiting Feedback kahit wala pang feedback setup. Kapag unavailable, magpaayos ng setup sa administrator at ulitin ang Retry sa parehong request; hindi kailangang mag-Receive ulit. Isang retry ang nagre-reconcile ng canonically included requests sa parehong verified pouch. Kailangan ang existing effective branch/manage rights o Stock Control/Admin manage rights at CSRF. Unverified/ambiguous receipt ay Receipt Review Required, hindi Legacy/Completed.

Recovery inserts missing tasks lamang; pouch lock + request PK ang pangontra sa duplicate. Hindi nito binabago ang existing feedback quantities, task status/version, submissions/photos/reviews o original receipt time. Existing submission/review retry keys at notification revision identities ay retained. Ang archived completed pouch ay puwedeng i-recover; pending obligations ay protektado rin laban sa permanent delete.

## Eksaktong laman at destinasyon

Lahat ay buong changed files ng correction na ito; walang unchanged dependency, SQL, evidence, database dump o backup.

| File sa ZIP | Ilagay sa project |
| --- | --- |
| `helpers/barcode_feedback.php` | `helpers/barcode_feedback.php` |
| `helpers/barcode_requests.php` | `helpers/barcode_requests.php` |
| `helpers/barcode_feedback_view.php` | `helpers/barcode_feedback_view.php` |
| `stock_requests.php` | root `stock_requests.php` |
| `pouch_delivery.php` | root `pouch_delivery.php` |
| `RULES.md` | root `RULES.md` |
| `PRD.md` | root `PRD.md` |
| `ARCHITECTURE.md` | root `ARCHITECTURE.md` |
| `SCHEMA.md` | root `SCHEMA.md` |
| `DESIGN.md` | root `DESIGN.md` |
| `PATCH_V2_698_README.md` | deployment guide; itabi sa administrator |
| `PATCH_MANIFEST.json` | SHA-256/bytes checklist; itabi sa administrator |

Walang binagong JS/CSS asset. Existing `assets/barcode_feedback.js/css?v=2.697` at V2.696 pouch-reference asset ay ginagamit pa rin; walang cache-version bump na kailangan. Original request attachments, cumulative quantity limits, Stock review, intake flow, filters/tabs/search at automatic-update state ay retained.

## SQL at setup

**Walang bagong SQL/schema change sa V2.698; walang SQL file sa ZIP.** Existing delivery/audit tables ay kailangang transactional InnoDB tulad ng V2.697. Hindi feedback dependency ang delivery table readiness; kapag totoong delivery/audit storage ang hindi kayang mag-transaction, Receive ay mag-e-error pa rin.

Para sa feedback actions, kailangan pa rin ang limang existing V2.697 feedback tables at activation row. Kung kulang ang setup, gamitin ang dati nang `migrations/V2_697_barcode_installation_feedback.sql` mula sa prerequisite package, pagkatapos ma-install ang V2.698 runtime. Hindi ito nire-resend dahil unchanged prerequisite iyon. Administrator: mag-export muna ng database backup; sa phpMyAdmin i-click ang tamang database sa kaliwa bago Import/SQL (iwas #1046); import ang buong dating additive/rerunnable migration. Huwag burahin/palitan o i-advance ang existing activation row. Kung partial/malformed tables, CREATE IF NOT EXISTS ay hindi automatic column repair: ipa-review muna ang actual schema/error sa administrator, huwag hulaan o mag-drop ng table.

Owner setup verification: `SHOW TABLES LIKE 'barcode_feedback%';`, `DESCRIBE barcode_feedback;`, `SELECT id,activated_at,receipt_floor FROM barcode_feedback_activation WHERE id=1;`, at InnoDB engines ng delivery/feedback tables. Basahin ang hosting PHP error log para sa actual readiness/write failure; hindi na-query ang local/live DB sa task na ito. Ang photo upload ay nangangailangan pa rin ng writable private storage outside web root at valid PHP upload limits. Hindi ito prerequisite para sa Receive o task recovery.

## Backup-first upload, isa-isa

1. I-pause muna ang Pouch Delivery at Barcode/Stock write traffic habang nagpapalit ng files. Huwag gumamit ng partially uploaded set. Export database recovery backup at panatilihin ang private photo store.
2. Gumawa ng hiwalay na live backup folder na `before_V2_698_<petsa>` sa labas ng public web root. I-download/copy muna ang bawat live file sa eksaktong table sa itaas bago palitan; panatilihin ang parehong relative paths. Walang live backup na kasama sa ZIP.
3. Backup `helpers/barcode_feedback.php`, saka upload/overwrite ang kaparehong file mula sa ZIP.
4. Backup `helpers/barcode_requests.php`, saka upload/overwrite ang kaparehong file.
5. Backup `helpers/barcode_feedback_view.php`, saka upload/overwrite ang kaparehong file.
6. Backup `stock_requests.php`, saka upload/overwrite sa root.
7. Backup `pouch_delivery.php`, saka upload/overwrite sa root.
8. Backup at replace isa-isa ang root `RULES.md`, `PRD.md`, `ARCHITECTURE.md`, `SCHEMA.md`, `DESIGN.md` para tugma ang system guides. README/manifest ay puwedeng itabi sa administrator.
9. I-check ang Last Modified, bytes at SHA-256 ng sampung uploaded file laban sa manifest. Panatilihin ang `helpers/` directory, forward-slash ZIP paths at Linux filename case. Walang literal na `helpers\filename` sa root.
10. Buksan ang Pouch Delivery at Barcode Requests; View Page Source -> `<!-- patch-v2.698 -->`. Barcode detail ay may parehong sentinel sa feedback panel. Confirm existing asset URLs na `?v=2.697` at pouch reference `?v=2.696`, saka hard refresh. Walang binagong asset na dapat i-upload mula sa ibang package para lang sa version bump.
11. I-resume ang traffic kapag kumpleto ang file set. Kung setup unavailable, valid Receive ay maaari nang matapos; setup repair at **Retry Feedback sa request** ang hiwalay na susunod na hakbang.

## Tatlong owner-run verification groups — hindi pa na-run

1. **Barcode-only, mixed, no-barcode Receive:** normal name/ID validation at tamang destination; barcode-only at mixed Stock/other/additional items complete pouch at synchronize actual linked delivery records. Barcode ay non-inventory; walang duplicate stock movement. No-barcode ay normal completion, walang feedback task. Invalid receiver/branch, failed receipt/linked write/history/commit ay error at walang partial delivery success. Repeat Receive/stale click ay walang bagong receipt o timestamp reset.
2. **Missing/failed setup, late activation, recovery:** gamit ang owner-controlled disposable verification data, tiyaking valid delivery completes kapag feedback tables/activation/write/storage unavailable. Makikita ang Awaiting Feedback/Retry sa eligible request, hindi Legacy/Completed. I-install/repair setup pagkatapos ng receipt; kahit mapasama ang receipt sa late MAX(id), Retry creates exactly one task per canonical request gamit ang original receipt ID/time at sent quantity. Subukan ang failed initialization rollback, reload/retry at archived completed pouch; walang panibagong Receive. Existing activation row at tunay na old legacy receipts ay hindi nagbabago. Huwag sadyang sirain ang production tables para mag-test.
3. **Existing feedback, rights, notifications, appearance:** retain existing partial/full/completed tasks, original attachments/photos/history; cumulative totals are not summed; requested updates need reason, positive progress needs photos, full approval remains read-only. Repeated retry/submission/review/concurrent clicks ay walang duplicate task/evidence/event at walang reset ng prior progress. Wrong branch, view-only, direct POST/photo URL at acting-admin effective permissions remain enforced; self-review remains blocked. Branch/Stock notifications/counts update with the existing task revision identity. Check desktop/mobile labels/actions, wrapping, filters/tabs/reference search at automatic updates without losing dirty feedback forms.

## Rollback

I-pause ang write traffic at ibalik ang sampung pre-upload backup files sa parehong paths bilang isang coherent set. Panatilihin ang database, receipt markers/audit logs, activation row, feedback evidence at private photos; walang down SQL o destructive data rollback. Ang pagbabalik sa lumang V2.697 ay ibinabalik din ang Receive/setup coupling at hindi nito nauunawaan ang bagong receipt marker. Huwag magpatuloy ng Receive/late activation sa lumang runtime; ibalik ang correction at i-reconcile ang marked receipts bago magpatuloy. Huwag i-edit ang historical receipt dates o i-delete ang feedback para lang mag-rollback.

## Verification limits

Static source review, PHP syntax at ZIP paths/CRC/bytes/SHA-256/final-local equality lamang. Walang local application/HTTP/browser/login/database/migration/upload/concurrency tests, walang real business-data mutation, walang hosting deploy at walang runtime/visual pass claim. Hindi pa verified ang actual database readiness cause, runtime transactions, permissions, photo storage, notifications at responsive appearance. Owner ang magte-test at magkukumpirma ng deployment.
