from pathlib import Path
import hashlib,json,shutil,zipfile,subprocess
r=Path.cwd(); w=r/'.work/barcode_feedback_v2699'; desktop=Path.home()/'Desktop'
files=(w/'FILES.txt').read_text(encoding='utf-8-sig').splitlines()
assert len(files)==len(set(files))==15
name='PATCH_V2_699_Barcode_Feedback_SQL_Recovery'
folder=desktop/name
assert not folder.exists() and not folder.with_suffix('.zip').exists(),'Version/package already exists'
readme='''# PATCH V2.699 - Barcode Feedback / Pouch SQL correction
Lokal lamang; HINDI deployed. Owner ang mag-upload at mag-test sa hosting.

## Kailangan muna: V2.698
Kailangan ang V2.698 application baseline, kasama ang V2.697 Barcode Feedback feature at V2.696 reference search. Tugma ang 10 installed V2.698 files sa huling ZIP bago ang edits. Hindi inspeksyon ito ng hosting; hindi proof na kulang sa live ang ibang file. Latest-task changed complete files lang ang paketeng ito. Hindi kailangang i-upload muli ang buong V2.697/V2.698.

## Confirmed cause at correction
Sa inspected local MariaDB 10.4.32, parehong original Pouch retention at Barcode list SQL ay bumagsak sa PREPARE: errno 1267 / HY000, Illegal mix of collations (utf8mb4_general_ci,IMPLICIT) and (utf8mb4_unicode_ci,IMPLICIT) for operation '='. Ang pouch_dispatch_items.linked_request_no ay general_ci; barcode_requests.request_no ay unicode_ci. Naitala ang exact generated statements sa local diagnostic work files, hindi sa ZIP. May hiwalay ding absent na limang feedback tables sa local metadata. Hindi pa inspeksyon ang live DB; hindi missing migration ang paliwanag sa 1267.
Shared comparisons use explicit utf8mb4/unicode_ci; walang database/table conversion. May read/write at prepare/bind/execute/result diagnostics na errno, SQLSTATE, query fingerprint at caller; walang raw SQL, bound values o stack trace sa ordinary UI, at redacted ang quoted database values sa internal log.
Optional reads have explicit unavailable states, accurate known counts/pagination, at unavailable totals kapag hindi matiyak ang requested filter. Readable tasks/submissions/photos/reviews remain accessible independently of unavailable setup. Unknown feedback is not Legacy/approved/zero. Permanent delete is blocked in UI at locked server action kapag hindi matiyak ang retention; existing tasks, pending obligations at orphan submissions/reviews retain the pouch. Archive permissions remain enforced.
Normal Receive still saves receiver/receipt, completes pouch and synchronizes Stock/Barcode delivery in its own transaction, including mixed pouches. Photos, review and feedback setup/storage do not gate Receive. Post-commit recovery uses the original receipt/canonical quantity, durable marker and immutable activation floor, and never resets existing evidence or quantities. Orphan evidence requires review instead of recreating a zero-progress task. Notifications/sidebar/page revisions include missing-task recovery; unknown totals remain explicit during refresh. Original attachments and V2.696 search/tab/branch/filter/dirty-form behavior are preserved by source comparison/review; runtime acceptance is pending.

## SQL
WALANG bagong SQL sa ZIP. Walang DDL, DML, migration o business query execution sa diagnosis.
Ang dating migrations/V2_697_barcode_installation_feedback.sql ay kailangan pa rin para sa feedback actions, hindi para sa normal Receive. Hindi ito binago o isinama muli. Kung wala pa ang feedback setup sa hosting: matapos ang file update, ang administrator ay mag-backup muna ng DB/evidence, piliin ang tamang database sa phpMyAdmin bago i-import ang ORIGINAL V2.697 additive SQL, at i-verify ang limang tables/columns at activation row. Huwag baguhin/reset ang existing activation floor, burahin ang receipts/photos o mag-backfill ng lumang approvals. Walang SQL na kailangang patakbuhin para ayusin ang collation error na ito. Hindi pinatakbo ang dating SQL sa local o live sa task na ito.

## Backup-first upload, isang file bawat hakbang
Ang <ORDESK_ROOT> ay ang aktuwal na hosting folder kung saan naroon ang pouch_delivery.php. Panatilihin ang helpers/ at assets/ folders; huwag gumawa ng literal na filename na may backslash. I-extract ang ZIP sa hiwalay na folder muna. I-pause muna ang Receive/feedback submissions/reviews habang nagpapalit ng magkakaugnay na files. I-backup ang kasalukuyang live DB/private evidence at bawat file sa labas ng public web root, may parehong relative path. Huwag gamitin ang local backup bilang kapalit ng live backup.
Sa BAWAT row: (1) i-download/kopyahin ang kasalukuyang live file sa backup; (2) saka i-upload/overwrite ang bagong buong file sa eksaktong destination. Walang ZIP wrapper folder na ia-upload bilang app root.

| Order | File sa ZIP | Eksaktong hosting destination |
|---|---|---|
'''
order=['helpers/barcode_feedback.php','helpers/access.php','helpers/live_notifications.php','helpers/barcode_feedback_view.php','assets/ordesk-live-notifications.js','barcode_feedback_photo.php','notifications.php','sidebar.php','stock_requests.php','pouch_delivery.php','RULES.md','PRD.md','ARCHITECTURE.md','SCHEMA.md','DESIGN.md']
assert set(order)==set(files)
for i,f in enumerate(order,1):readme+=f'| {i} | `{f}` | `<ORDESK_ROOT>/{f}` |\n'
readme+='''
Ang limang .md guides ay documentation, hindi PHP/runtime dependency. README at PATCH_MANIFEST.json ay pang-install/check lamang; hindi kailangang ilagay sa public hosting. Walang uploads, private photos, credentials, dumps, backups o unrelated feature files sa ZIP.

## Paano i-verify sa live bago ang owner-run checks
Ihambing ang uploaded file size/SHA-256 sa PATCH_MANIFEST.json, lalo na helpers/barcode_feedback.php; tingnan ang Last Modified ng bawat file. View Page Source ng Pouch Delivery, Barcode list/details at Notifications: hanapin ang `<!-- patch-v2.699 -->`. Sa sidebar source, tiyaking `assets/ordesk-live-notifications.js?v=2.699`; Ctrl+F5 pagkatapos ng upload. Hindi binago ang Barcode JS/CSS (?v=2.697) o reference search (?v=2.696), kaya huwag silang i-resend. I-check ang authenticated direct detail/photo URLs at normal role/acting mode. Walang direct public SQL/evidence URL.
Kung may error, internal PHP/Apache log ang tingnan: `BarcodeFeedback` record, phase, errno, SQLSTATE at query fingerprint. Huwag ilagay ang raw logs o credentials sa ordinary UI.

## PASSED - limitado sa static/metadata/syntax/package
- Existing Apache failures reviewed; exact old SQL prepare error at installed column collations established by independent read-only metadata/PREPARE inspection.
- PHP syntax sa 9 changed PHP files; node --check sa 1 changed JS asset; extracted inline-script syntax inspection sa changed PHP pages.
- Shared callers, aliases/canonical quantity/grouping, literal binding contracts, dynamic scope/binding paths and receipt/recovery/security preservation reviewed. Corrected generated SQL PREPARE/parameter metadata checked using absent, typed task projection and unknown schema contexts; no business statement EXECUTE. Typed projections are SQL-analysis substitutes, hindi migrated feedback tables.
- Final ZIP forward-slash paths, CRC/integrity, exact contents, byte sizes, SHA-256, final-local equality, sentinels/cache version at unchanged dependency hashes checked. Manifest hashes cover all entries except the manifest itself.

## HINDI PINATAKBO / PENDING
Walang local application/HTTP/browser/login/database functional test, business-data read/write, migration, Receive, file upload, submission/review, real concurrency, visual/responsive/photo-preview test o hosting deployment. Metadata/PREPARE at syntax checks are NOT functional or visual verification. Hindi ito claim na error-free, fully tested o verified live-ready. Hosting behavior is pending owner acceptance.

## Tatlong focused owner-run verification groups
1. Lists/actions: Pouch at Barcode list/details, reference search, tabs/branch/filter preservation, delivery at feedback counts, empty/error states at 100-row pagination; normal, missing at partial feedback setup. Siguraduhing explicit ang unknown states/counts at walang raw fatal. Verify safe viewing/archive permissions at blocked permanent delete sa UI at direct POST kapag unknown/retained; ordinary authorized actions remain available.
2. Receive/recovery: barcode-only, mixed Stock+Barcode at no-barcode pouches; receiver identity/original receipt timestamp, completion at linked Stock/Barcode synchronization/history, inventory behavior at idempotent retry. Feedback initialization/storage failure must not undo committed delivery; genuine delivery/auth/inventory failure must fail. Install/restore setup later, then Retry Feedback without another Receive; original marker/floor/legacy exemptions and receipt time remain intact, no duplicate task or evidence reset.
3. Feedback/security/UI: cumulative zero/partial/full progress, photos, For Review/Needs Update/Partially Installed/Completed, retries/stale versions/concurrent submissions/reviews, separate submitter/reviewer, effective/acting-role and cross-branch ownership/CSRF/direct photo URLs. Verify previous evidence/reviews, orphan-evidence protection, archive/deletion guards, notification identities/missing-task queue/unknown badges through refresh, original attachments, desktop/mobile labels/actions/quantities/filter controls/photo previews without clipping or overlap.

## Rollback
I-pause ang Receive/submission/review, saka ibalik ang eksaktong PRE-UPLOAD LIVE backup ng bawat runtime file at guides sa parehong paths; ibalik rin ang dating sidebar/cache caller at matching JS asset. Huwag maghalo ng versions. Ang V2.698 ay may known collation regression: emergency file rollback only, hindi functional acceptance. Walang down SQL. Huwag burahin/i-reset ang committed receipts, marker/activation rows, feedback tasks/submissions/reviews o private photos. Kung may bagong valid transactions matapos ang upload, panatilihin ang mga iyon at ipa-review ang reconciliation; huwag blanket DB restore na mawawala ang bagong receipt/evidence. Local before-files: _codex_backups/V2.699_20261022/; hindi kasama sa ZIP.
'''
(w/'PATCH_V2_699_README.md').write_text(readme,encoding='utf-8')
(w/'PACKAGE_PLAN.json').write_text(json.dumps({'name':name,'files':order},indent=2))
print('README prepared; exact task files:',len(order))
