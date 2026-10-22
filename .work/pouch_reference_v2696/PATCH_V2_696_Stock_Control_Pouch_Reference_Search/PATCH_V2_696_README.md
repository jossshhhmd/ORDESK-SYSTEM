# PATCH V2.696 — Stock Control Pouch Reference Live Search

Kailangan muna: V2.683 (huling owner-confirmed live baseline sa NEXT), o mas bagong compatible Pouch Delivery runtime. Kailangan ang umiiral na V2.369-compatible Stock/Barcode links, V2.327/328 authoritative contents/snapshot fields, centralized effective-user Stock Control/manager checks at existing automatic page updater. Narito ang mga ito sa local baseline; HINDI ininspeksiyon ang hosting. Hindi kailangan ang unrelated V2.694/695 Audit patches.

Walang SQL, migration, inventory/status/quantity/notification/history write o bagong business action sa search. Existing page-load initialization/details behavior ay hindi binago. Walang unchanged dependency na napatunayang missing sa live; walang dependency resend.

## Naayos at eksaktong laman
- `assets/pouch_reference_search.js` — BAGONG asset sa `assets/`: ~300 ms literal case-insensitive live search, one character, reference-prefix comparison, clear, coherent counts/empty states, URL/tab/branch retention at existing live-page update support.
- `helpers/pouch_contents.php` — PALITAN sa `helpers/`: bounded 200-pouch read-only batches, dalawang SELECT bawat batch; canonical display reference/request number; stable-ID snapshot precedence, Draft live rows, walang reconciliation sa index. Existing authoritative details reader ay hindi binago.
- `pouch_delivery.php` — PALITAN sa project root: existing search inilabas sa ilalim ng Filters & Status Overview, bago ang tabs; label/icon/clear; authorized complete filtered dataset/index, Stock Control effective identity lamang (kasama Admin acting as Stock Control), manager oversight/genuine Admin/Branch/PMMD excluded.
- `PATCH_V2_696_README.md` — gabay lamang, huwag i-upload bilang runtime file.
- `PATCH_MANIFEST.json` — bytes at SHA-256 ng tatlong runtime files at README, baseline hashes/prerequisites; huwag i-upload bilang runtime file.

Walang ibang file, backups, database dump o credentials sa ZIP. Full changed files lamang, hindi cumulative/full system. Metadata search, other filters, active/archive separation, View Details contents, permissions at existing actions ay pinanatili. Global operational Incoming/Storage badges ay hindi search totals. Pouch History at separate Pouch Tracking ay hindi sakop.

## Backup-first upload — paisa-isa, sa kasalukuyang ORDESK web root
I-extract ang ZIP sa computer. Huwag i-upload ang parent PATCH folder bilang subfolder ng website. Itabi ang live backups sa pribadong recovery folder sa LABAS ng public web root; gamitin ang parehong relative folders. Huwag isama ang local backups sa upload.
1. Sa live `assets/pouch_reference_search.js`: kung mayroon na, i-download at i-backup muna ito. Kung wala, itala na bagong file. I-upload ang ZIP file `assets/pouch_reference_search.js` papunta sa live `assets/pouch_reference_search.js`.
2. I-download/i-backup ang live `helpers/pouch_contents.php`. Pagkatapos, i-overwrite ito gamit ang ZIP `helpers/pouch_contents.php` sa live `helpers/pouch_contents.php`.
3. I-download/i-backup ang live root `pouch_delivery.php`. Pagkatapos, i-overwrite ito gamit ang ZIP `pouch_delivery.php` sa live root `pouch_delivery.php` — HULI ito para handa muna ang helper at JS.
4. I-check ang bawat Last Modified, byte size at SHA-256 laban sa manifest. Kung may customized live version na iba sa expected baseline, itigil ang overwrite at ikumpara muna; huwag magdagdag ng ibang patch files.

Local originals: `_codex_backups/pouch_reference_v2696_20261022/pouch_delivery.php` at `_codex_backups/pouch_reference_v2696_20261022/helpers/pouch_contents.php`. Bagong JS file ito sa local baseline; walang lumang JS na bina-backup.

## Paano i-verify sa live — owner-run lamang, HINDI pa na-test
Sa effective Stock Control Delivery Workspace, View Page Source: hanapin `<!-- patch-v2.696 -->` at `assets/pouch_reference_search.js?v=2.696`. Suriin ang Last Modified ng tatlong files; hard refresh. Sa genuine Admin/Branch/PMMD/manager oversight, hindi inaasahan ang Stock Control sentinel/asset.
1. Type `1`, `12`, `124285`, `REF#124285`, `ref124285` (gamit ang totoong authorized data). Dapat pareho ang exact-reference variants, may ~300 ms automatic results, preserved leading zeros at literal `%`/`_`; one pouch row kahit maraming item matches. View Details: buong contents, kasama Additional Items at historical snapshots.
2. Panatilihin ang selected tab/branch at status/branch/date filters; mabilis na type, clear ×, zero matches, refresh at automatic data update. Accurate ang list/status/tab/branch filtered counts; selected empty branch/tab ay hindi lilipat; focus/caret/IME at advanced Apply ay preserved. Error state: previous results o explicitly unsearched list + retry; retry reloads the existing page with URL scope. Walang per-keystroke request.
3. Direct Stock Control at System Admin acting as Stock Control; pagkatapos other-role screens, active/archive separation, existing actions at desktop/mobile/keyboard appearance. Huwag magsagawa ng destructive action sa totoong data para lang sa verification.

## Verification limits
PASS: static code/diff review, dalawang `php -l`, bagong JS at extracted inline JS `node --check`, unchanged canonical reader comparison, ZIP forward-slash/member/CRC/bytes/SHA-256/local-file equality checks. Walang PHP application execution, DB query, local server, browser, functional test o visual test. Hindi pa verified ang actual runtime dataset/snapshot parity, performance, permissions in real sessions, focus/IME/live refresh, counts/empty/error flows, mobile/desktop o actions. Owner ang mag-u-upload at magte-test; HINDI pa deployed.

## Rollback
Ibalik MUNA ang live root `pouch_delivery.php` mula sa pre-upload LIVE backup; saka ibalik ang `helpers/pouch_contents.php` mula sa LIVE backup. Kung may lumang JS sa live, ibalik ang backup nito; kung bagong file lang, alisin ang `assets/pouch_reference_search.js` pagkatapos maibalik ang lumang page. Hard refresh at i-check ang Last Modified/source. Walang SQL/data rollback. Huwag gamitin ang local backup kapalit ng live backup kung magkaiba ang baseline.
