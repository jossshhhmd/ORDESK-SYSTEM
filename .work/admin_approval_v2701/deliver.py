from pathlib import Path
import json, hashlib, shutil, sys

root=Path.cwd()
w=root/'.work/admin_approval_v2701'
vault=Path.home()/'Desktop/ORDESK-Vault'
out=Path.home()/'Desktop/Codex'
name='ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023'
sha=lambda b:hashlib.sha256(b).hexdigest()
patchnote='plans/2026-10-23-admin-approval-impersonation-hotfix.md'
summary='''## V2.701 - Admin Installation Feedback review hotfix (23 October 2026)
Localhost applied and tested; V2.701 LIVE DEPLOYMENT PENDING. Owner confirmed V2.700 is installed on live hosting (23 October); this updates the Barcode Feedback baseline, not acceptance of the new hotfix.
Confirmed warning came from bfi_review's same-effective/original-actor separation-of-duties guard. Current ACTIVE DB identities and the existing audited ACCESS workspace transition now validate reviewer context; verified System Admin may override that guard only in Installation Feedback, direct or acting as Stock Control. Non-admin separation, module scope, CSRF, mandatory update remarks, receipt/photos/versions/transactions and cumulative quantities remain. Existing review columns retain actual actor + effective user; visible history shows both. No SQL or asset change; ?v=2.700 remains.
Changed runtime: helpers/barcode_feedback.php and helpers/barcode_feedback_view.php; local RULES.md documentation only. Before-files: _codex_backups/V2.701_20261023/. PASS: 2 PHP lint; 3 isolated synthetic localhost HTTP/DB groups, all 7 requested cases, 50 assertions; 2 verified/0 pending/Completed; forged/unauthorized/CSRF/self-review denials; Request Update; idempotency/stale IDs/versions; existing Prepare/Mark Ready. 13 source table checksums unchanged, scratch DB removed, temporary server stopped. First harness attempt failed before assertions due to missing test-only include, corrected; final run passed. No runtime change was needed after the test run.
V2.700 package ZIP and both before-files match; latest-only two-file unified diff and forward/content/reverse checks PASS. Desktop/Codex: ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch plus matching _README.md only; no full PHP files/SQL/ZIP/old patches. Hosting files were not independently fetched; owner must verify actual hashes and git apply --check before apply, never force conflicts. No real-user login/browser visual/photo-upload/concurrency/live execution checked. Next: owner backs up two hosting files, checks/applies diff, lints and verifies real actor/effective context on an approved report; confirms deployment separately. Rollback: reverse-check/reverse diff or verified before-files; retain all business evidence/reviews. Details: [[plans/2026-10-23-admin-approval-impersonation-hotfix]].
'''
note='''---
tags: [patch, stock-control, barcode, feedback, impersonation, checkpoint]
date: 2026-10-23
version: V2.701
status: localhost-validated-live-deployment-pending
---
# Installation Feedback - System Admin impersonation approval hotfix

## Patch information
- Owner approved GO PATCH and confirmed V2.700 is installed on live hosting on 23 October 2026.
- Module: Stock Requests > Barcode Requests > Installation Feedback.
- Root cause: helpers/barcode_feedback.php bfi_review compared both effective reviewer/original actor IDs with submission actors; a matching real Admin was rejected by the general self-review guard.
- Modified runtime: helpers/barcode_feedback.php (bfi_review_context, bfi_can_review, bfi_review); helpers/barcode_feedback_view.php (review history attribution and patch-v2.701-admin-approval-impersonation sentinel). Local-only RULES.md rule update is excluded from the hosting patch.
- Verify current ACTIVE database user/actor identities and consistent ACCESS mode/target. Acting context must have the existing server-created OPEN_WORKSPACE audit transition within the original workspace-start window. Missing/mismatched identity/audit data denies reviewer authority; no client actor/role flags confer privilege.
- Verified System Admin direct/acting-as-Stock may override only Installation Feedback self-review; direct Stock permission and non-admin self-review restrictions remain. Unauthorized departments/branch/view-only/inactive/malformed contexts stay denied. Existing effective module access still governs the workspace; no global admin actor bypass.
- Both Approve and Request Update use the same checks. Canonical database identities are stored in existing effective actor and original actor columns, alongside decision, remarks, request/submission and timestamp. History displays actual actor email/ID acting as effective Stock user.
- CSRF, photos, receipts, quantities, workflow status computation, locking/version checks, idempotency and unrelated approvals are retained. No database structure/migration, asset or cache version change.

## Testing
- PASS: two changed PHP files linted.
- PASS: 3 isolated synthetic localhost HTTP/database groups covering requested Tests 1-7; 50 assertions. Actual stock_requests.php review controller and existing ordesk_admin_open_workspace helper used.
- Direct Stock/Direct Admin/Admin acting as Stock approve; Admin-origin/effective-user overlaps are accepted only for verified Admin. Test 6 yields Verified Installed 2, Pending Verification 0, COMPLETED; barcode delivery remains RECEIVED.
- Request Update for all three authorized contexts rejects empty reason and preserves reason/NEEDS_UPDATE/verified quantity. Unauthorized endpoint callers, forged direct Admin role, forged MIS actor role, fabricated acting context, mismatched target, inactive Admin, effective branch and view-only Stock denied. Non-admin direct/acting self-review remains blocked; legitimate non-admin Stock workspace can review others.
- Invalid CSRF, stale version, foreign submission denied; idempotent replay stays one review. Visible HTML history contains actual Admin plus effective Stock identity. Existing Prepare/Mark Ready synthetic regression passed.
- First test harness launch failed before assertions because its explicit personnel_access include was missing; harness corrected, final run passed. No product defect or subsequent runtime edits were needed.
- Source data preservation: 13 relevant live-local source table checksums unchanged before/after. Only synthetic scratch data changed; scratch database removed and temporary loopback server stopped.
- NOT RUN: real-user credential login, browser/mobile visual review, actual photo upload, concurrency race rehearsal, live hosting file fetch/execution/application.
- Evidence: .work/admin_approval_v2701/RESULTS.json; PRESERVATION.json; PACKAGE_CHECK.json. Synthetic tests do not establish live UAT.

## Deployment
- Files: Desktop/Codex/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch and ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023_README.md.
- Latest affected code hunks only, two helpers; no complete PHP files, old patch, secret, fixture, SQL or ZIP. Local RULES.md update is not in the hosting diff.
- Baseline: owner-confirmed V2.700; packaged ZIP SHA-256 b8d127322b5fd2eb5ab524943dd87a4f53446fea0052d5163cb1d91bea55a234. Both before-files matched exactly; diff apply, final content, reverse-check and rollback verified on those extracted files.
- Localhost: applied, targeted validation passed. Live V2.701: NOT DEPLOYED. Current hosting files not independently fetched; final hosting hash and clean git apply --check remain mandatory.
- Steps: pause review briefly; backup two exact helpers outside public root; compare SHA-256 from README; check/apply unified diff from actual website root; PHP lint; source sentinel/Last Modified verification; authorized direct/acting review and visible identities. Keep ?v=2.700 because no asset changed. Never force conflicts or overwrite unrelated hosting changes.
- Rollback: git apply --reverse --check then --reverse from website root, or reviewed exact before-files when no conflicting later edits; lint. Preserve all DB evidence, quantities and committed approvals; no destructive down SQL.

## Next session checkpoint
- Last completed: local minimal fix, isolated endpoint/security/regression tests, V2.700-baseline incremental patch and Obsidian update.
- Remaining: owner applies/verifies hosting, actual-user/browser visual checks and deployment confirmation. Do not mark V2.701 live until separately confirmed.
- Next action: inspect this note and NEXT.md, then only helpers/barcode_feedback.php bfi_review_context/bfi_can_review/bfi_review and helpers/barcode_feedback_view.php review mapping/history if troubleshooting continues. Check .work/admin_approval_v2701/RESULTS.json and PACKAGE_CHECK.json before repeating tests. No full repository rescan.
- Permanent workflow: every authorized ORDESK patch follows PATCH > TEST > UPDATE OBSIDIAN > REPORT; see [[rules/patch-workflow]].
'''
workflow='''
## Permanent owner workflow - 23 October 2026
After EVERY authorized ORDESK patch (bug/feature/security/UI/backend/schema/local/hosting hotfix preparation), automatically perform PATCH -> TEST -> UPDATE OBSIDIAN -> REPORT. Do not wait for another reminder. Start next session from the latest relevant checkpoint; read only scoped recent notes.
Reuse existing project/module/checkpoint notes; add one concise patch entry when useful, avoid duplicates. Record date/module/description/root cause/modified files/actual changes; syntax/functional/regression/security results and unperformed tests; exact deliverable, local/live status, required application and rollback; last completed work, remaining issues, next action and exact continuation files.
Local validation does not mean live deployment. If vault access fails, mark documentation PENDING and report it honestly; never claim a successful update. Preserve this workflow for future authorized patches. Explicit task delivery requirements (including unified-diff-only hotfixes) govern that task; do not resend whole files when the owner requires hunks only.
'''

def stage():
    staged=w/'vault_staged'; staged.mkdir(exist_ok=True)
    originals={}; updates={}
    paths=['NEXT.md','modules/stock-requests-inventory.md','plans/2026-10-22-barcode-installation-feedback.md','rules/patch-workflow.md','00_INDEX.md',patchnote]
    for rel in paths:
        p=vault/rel; old=p.read_bytes() if p.exists() else None
        originals[rel]=sha(old) if old is not None else None
        text=old.decode('utf-8') if old is not None else ''
        if old is not None:
            backup=root/'_codex_backups/V2.701_20261023/vault'/rel
            backup.parent.mkdir(parents=True,exist_ok=True); backup.write_bytes(old)
        if rel=='NEXT.md':
            assert '## V2.701 - Admin Installation Feedback' not in text
            text=text.replace('## V2.700 -',summary+'\n\n## V2.700 -',1)
        elif rel=='modules/stock-requests-inventory.md':
            text+='\n\n## V2.701 - Installation Feedback Admin approval (23 October 2026)\nLocal two-helper hotfix validates current DB identities/audited Stock workspace and grants verified System Admin the feedback self-review exception; non-admin separation, CSRF, quantities/status and unrelated operations retained. Existing audit columns and visible history preserve real actor + effective user. PASS: 2 PHP lint, 3 isolated HTTP/DB groups / 7 requested cases / 50 assertions, V2.700 baseline and forward/reverse diff checks; source data unchanged. No actual login/browser/upload/concurrency/live checks. Owner confirmed V2.700 live; V2.701 remains NOT DEPLOYED. Desktop/Codex contains the named .patch + README only. Exact changes, security evidence, deployment/rollback and continuation: [[plans/2026-10-23-admin-approval-impersonation-hotfix]].\n'
        elif rel=='plans/2026-10-22-barcode-installation-feedback.md':
            text=text.replace('status: local-setup-v2.700-owner-upload-acceptance-pending','status: v2.701-local-validated-live-pending-v2.700-owner-confirmed',1)
            text=text.replace('## V2.700 -','## V2.701 - Admin approval hotfix (23 October 2026)\nGO PATCH implemented locally; current active Admin direct/acting as Stock may review Admin-origin feedback, with verified DB/workspace identity and both audit identities. Non-admin self-review and existing scope/CSRF/quantities retained. 2 PHP lint and 50 isolated assertions across all 7 requested cases PASS. Owner confirmed V2.700 installed on live; V2.701 deployment still pending. Latest two-helper unified diff only, with README and checked V2.700 baseline/forward/reverse application. Read [[plans/2026-10-23-admin-approval-impersonation-hotfix]] for actual changes, unrun tests, application/rollback and next exact files.\n\n## V2.700 -',1)
        elif rel=='rules/patch-workflow.md':
            assert '## Permanent owner workflow - 23 October 2026' not in text
            text+=workflow
        elif rel=='00_INDEX.md':
            lines=text.splitlines(True)
            idx=next(i for i,line in enumerate(lines) if '| Barcode installation feedback after pouch receipt' in line)
            lines.insert(idx+1,'| Installation Feedback Admin approval / acting-as hotfix (V2.701 local; V2.700 owner-confirmed live) | [[plans/2026-10-23-admin-approval-impersonation-hotfix]]; [[rules/patch-workflow]] |\n')
            text=''.join(lines)
        else: text=note
        assert text and text!=(old.decode('utf-8') if old else '')
        p=staged/rel;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(text,encoding='utf-8',newline='')
        updates[rel]=sha(p.read_bytes())
    (w/'VAULT_PLAN.json').write_text(json.dumps({'before':originals,'after':updates},indent=2))
    print(json.dumps({'staged_vault_notes':len(updates),'external_writes':False}))

def deliver():
    pcheck=json.loads((w/'PACKAGE_CHECK.json').read_text())
    assert pcheck['status']=='PASS'
    for rel,meta in pcheck['files'].items(): assert sha((root/rel).read_bytes())==meta['patched_local_sha256'],rel+' changed after testing'
    assert sha((w/(name+'.patch')).read_bytes())==pcheck['patch_sha256']
    plan=json.loads((w/'VAULT_PLAN.json').read_text())
    for rel,expected in plan['before'].items():
        p=vault/rel; actual=sha(p.read_bytes()) if p.exists() else None
        assert actual==expected,'Concurrent vault change: '+rel
        assert sha((w/'vault_staged'/rel).read_bytes())==plan['after'][rel]
    assert out.is_dir() and vault.is_dir()
    for filename in pcheck['outputs']:
        dest=out/filename
        assert not dest.exists() or dest.read_bytes()==(w/filename).read_bytes(),'Different existing delivery: '+filename
    for filename in pcheck['outputs']:
        shutil.copyfile(w/filename,out/filename)
        assert (out/filename).read_bytes()==(w/filename).read_bytes()
    for rel,expected in plan['after'].items():
        dest=vault/rel;dest.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(w/'vault_staged'/rel,dest)
        assert sha(dest.read_bytes())==expected
    # Invalidate test fixture access after stopping the loopback server.
    (w/'TOKEN').unlink(missing_ok=True)
    sessions=(w/'sessions').resolve()
    assert sessions.parent==w.resolve() and sessions.name=='sessions'
    for p in sessions.iterdir():
        assert p.is_file() and p.name.startswith('sess_')
        p.unlink()
    sessions.rmdir()
    result={'status':'PASS','outputs':[str(out/n) for n in pcheck['outputs']],'vault_notes_updated':list(plan['after']),'vault_hashes_verified':True,'test_fixture_access_disabled':True,'live_deployment':'NOT PERFORMED'}
    (w/'DELIVERY.json').write_text(json.dumps(result,indent=2))
    print(json.dumps(result,indent=2))

if '--deliver' in sys.argv: deliver()
else: stage()
