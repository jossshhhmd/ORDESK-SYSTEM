# ORDESK V2.701 — Admin Approval Impersonation Hotfix
Petsa: 23 Oktubre 2026. Module: Stock Requests → Barcode Requests → Installation Feedback.
Kailangan muna: V2.700 at working feedback schema. Kinumpirma ng owner na naka-install ang V2.700 sa live.
Walang SQL, migration, JS/CSS o bagong asset; mananatili ang ?v=2.700.

## Laman at sakop
- `ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch`: unified diff, affected hunks lang para sa `helpers/barcode_feedback.php` at `helpers/barcode_feedback_view.php`.
- `ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023_README.md`: itong instructions. Walang buong PHP files, previous patches, fixtures, private evidence o credentials. Walang ZIP na kailangan.
- `RULES.md` ay local documentation update lang; hindi kasama sa hosting diff.

Root cause: ang dating self-review guard ay hinaharang din ang original Admin actor kapag siya ang nagsumite sa ibang workspace.
Puwede na ang verified active System Admin sa direct at audited Stock Control workspace, pati feedback-specific self-review override. Parehong policy ang Approve at Request Update.
Direct Stock Control at non-admin separation of duties ay retained. Server checks compare current active DB identities and the existing OPEN_WORKSPACE audit transition; forged role/actor/target flags are denied.
Existing review rows retain real actor and effective user, action, report/submission, date/time and remarks. History shows both acting identities.
Scope remains the existing Admin/Stock manage workspace; walang pag-open ng unrelated menus o branch-review privilege.

## Baseline at compatibility
Ang dalawang before-files ay byte-for-byte kapareho ng owner-confirmed V2.700 package.
V2.700 ZIP SHA-256: `b8d127322b5fd2eb5ab524943dd87a4f53446fea0052d5163cb1d91bea55a234`.
Forward apply, final-content comparison at reverse rollback check ay PASS sa extracted V2.700 files.
Current hosting files were not fetched independently. Mandatory ang hosting hash/context check bago apply; huwag gumamit ng force/reject o overwrite kapag may conflict.

| File (mula website root) | Expected V2.700 SHA-256 | Patched SHA-256 (LF) |
|---|---|---|
| `helpers/barcode_feedback.php` | `78687b9cdf9e7ab1e87b8b3088b0a9d103fa99f48aae97aa090820881c9e59d3` | `b9583a307c6b67c8608727ce0c822b5fc2fbd2c7393e618349371cc9d977b57a` |
| `helpers/barcode_feedback_view.php` | `c0fd250248df47519c6894389352aadd58ffcf439bfdd3d284fc1706365f48fb` | `9373a5ed4c7cd30ce720d6432c660a32f9080e1bd3b19bbbc3acc67179d9d11f` |

Patch SHA-256: `d87effaa237b2956b54aacd11a937304935368c4c9b24c6dde8bb643c2b6e849`.
LF ang patch. Kung CRLF ang hosting files, huwag piliting i-apply kapag hindi pumasa ang check; i-review muna ang line endings/baseline.

## Pag-apply sa hosting (owner only; walang auto-deploy)
1. Sa terminal, pumunta sa totoong website root na may `stock_requests.php` at `helpers/`.
2. I-pause sandali ang feedback review. I-backup muna ang dalawang PHP files sa labas ng public website; panatilihin ang eksaktong before-files.
3. Ilagay ang `.patch` sa private temporary directory. Ikumpara ang `sha256sum helpers/barcode_feedback.php helpers/barcode_feedback_view.php` sa baseline sa itaas.
4. Patakbuhin mula website root, gamit ang tamang private absolute path:
```sh
git apply --check /private/path/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch
git apply /private/path/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch
php -l helpers/barcode_feedback.php
php -l helpers/barcode_feedback_view.php
```
Kapag may hash mismatch/conflict: STOP, huwag i-force o palitan ang unrelated production changes; i-review/rebase muna ang mismong live files. Kapag walang Git sa hosting, kailangan munang ihanda ang compatible patch tool; huwag kopyahin ang diff bilang PHP source.

## Paano i-verify sa live
- Suriin ang Last Modified at patched hashes ng dalawang files.
- Buksan ang isang existing Barcode Request feedback panel, View Page Source: hanapin `patch-v2.701-admin-approval-impersonation`. Hard refresh; feedback asset ?v=2.700 ay tama dahil walang asset change.
- Direct Stock Control, direct Admin at Admin acting as Stock Control 1: review succeeds; acting history shows actual Admin email/ID and effective Stock user.
- Request Update: mandatory remarks. Unauthorized requests, forged contexts at non-admin self-review remain denied.
- Sa valid two-item report: Verified Installed 2, Pending Verification 0, Completed. Huwag gumawa ng artificial live evidence para lang mag-test; gumamit ng owner-approved report.
- Kung lumang acting session ang walang corresponding OPEN_WORKSPACE audit, Return to Admin at buksan muli ang Stock Control workspace. Huwag tanggalin ang server guard.

## Local validation at limitasyon
PASS: 2 PHP lint, 3 targeted synthetic localhost HTTP/database groups covering all 7 requested tests, 50 assertions, visible-history HTML attribution, invalid-CSRF/unauthorized/forged-context denials, non-admin self-review, mandatory remarks, quantities/status, stale submission/version, idempotent replay, existing Prepare/Mark Ready.
13 source business tables have unchanged before/after checksums. Scratch DB removed and temporary server stopped.
NOT RUN: actual-user login/browser visual checks, actual photo upload, concurrency race rehearsal, hosting apply/live acceptance. Synthetic sessions used the actual workspace-open helper and actual review controller; these are not real account login tests.
Localhost: applied and targeted tests passed. Live: V2.700 owner-confirmed; V2.701 NOT DEPLOYED.

## Rollback
Pause feedback review; from website root run:
```sh
git apply --reverse --check /private/path/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch
git apply --reverse /private/path/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch
php -l helpers/barcode_feedback.php
php -l helpers/barcode_feedback_view.php
```
Kung may subsequent overlapping edits, huwag i-force; i-review muna o ibalik ang verified before-files lamang kapag ligtas sa later changes.
Walang DB rollback: panatilihin lahat ng existing/approved submissions, reviews, photos at quantities. Code rollback does not reverse completed business approvals.
