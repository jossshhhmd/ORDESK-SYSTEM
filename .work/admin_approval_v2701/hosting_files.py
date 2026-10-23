from pathlib import Path
import hashlib, json, shutil, zipfile

root=Path.cwd()
w=root/'.work/admin_approval_v2701'
desktop=Path.home()/'Desktop'
name='PATCH_V2_701_Admin_Approval_Impersonation_Hotfix'
folder=desktop/name
zip_path=desktop/(name+'.zip')
check=json.loads((w/'PACKAGE_CHECK.json').read_text())
results=json.loads((w/'RESULTS.json').read_text())
assert check['status']=='PASS' and results['status']=='PASS' and results['passed']==50
sha=lambda b:hashlib.sha256(b).hexdigest()
files=list(check['files'])
assert files==['helpers/barcode_feedback.php','helpers/barcode_feedback_view.php']
for rel in files:
    assert sha((root/rel).read_bytes())==check['files'][rel]['patched_local_sha256'], 'Changed since functional validation: '+rel
assert not folder.exists() and not zip_path.exists(), 'Different existing delivery must be reviewed first'
folder.mkdir()
for rel in files:
    dest=folder/rel;dest.parent.mkdir(parents=True,exist_ok=True)
    shutil.copyfile(root/rel,dest)

baseline='\n'.join(f'- `{rel}`: `{check["files"][rel]["v2700_sha256"]}`' for rel in files)
readme=f'''# V2.701 - Installation Feedback Admin Approval
Petsa: 23 Oktubre 2026. Kailangan muna: V2.700 (kinumpirma mong naka-install sa live).
Ito ang uploadable PHP-file package na hiniling mo. Dalawang updated helpers lang; hindi buong system at walang naunang patch.

## Eksaktong laman
- helpers/barcode_feedback.php
- helpers/barcode_feedback_view.php
- README_FILIPINO.md
- PATCH_MANIFEST.json
Walang SQL/migration, assets o credentials. Walang ?v= bump: walang JS/CSS na binago; mananatili ang ?v=2.700.

## Backup muna, saka upload - isa-isa
1. I-extract ang ZIP. Hanapin sa hosting ang totoong ORDESK root na may stock_requests.php, saka buksan ang helpers folder.
2. I-backup/download muna ang existing helpers/barcode_feedback.php at helpers/barcode_feedback_view.php sa private backup folder, sa labas ng public website. Panatilihin ang names/paths at petsa.
3. Kailangan ang kaparehong V2.700 baseline. Kung may later o manual changes sa alinman sa dalawang hosting files, ihinto muna ang replacement at ipa-compare para hindi matabunan ang unrelated changes. Hindi independently fetched ang current hosting files.
4. Copy/Paste o upload ang extracted helpers/barcode_feedback.php -> ORDESK ROOT/helpers/barcode_feedback.php, Replace.
5. Copy/Paste o upload ang extracted helpers/barcode_feedback_view.php -> ORDESK ROOT/helpers/barcode_feedback_view.php, Replace.
6. Huwag ilagay ang buong PATCH folder sa root. README at manifest ay instructions lang; hindi kailangang i-upload sa public hosting.

Expected V2.700 SHA-256 ng existing files, kung may hash comparison:
{baseline}

## Paano i-verify sa live
- Last Modified at file size/hash ng dalawang uploaded PHP ay katugma ng manifest. Kung may PHP terminal: php -l helpers/barcode_feedback.php at php -l helpers/barcode_feedback_view.php.
- Hard refresh, buksan ang existing Installation Feedback panel, View Page Source: hanapin patch-v2.701-admin-approval-impersonation. Existing feedback assets ?v=2.700 ay tama.
- Direct Stock Control, direct Admin at Admin acting as Stock Control 1: approval succeeds. Acting review history shows real actor email/ID plus effective Stock user.
- Request Update requires remarks; unauthorized contexts at non-admin self-review stay blocked.
- Sa valid two-item full report: Verified Installed 2, Pending Verification 0, Completed. Gumamit lamang ng owner-approved report/evidence.
- Kung lumang acting session na walang matching workspace-open audit: Return to Admin, buksan muli ang Stock Control workspace, saka subukan.

## Testing at status
UNCHANGED from tested local fix: two PHP syntax checks PASS; 50 assertions in 3 isolated localhost HTTP/database groups covering all 7 requested cases PASS, including permissions/forgery/CSRF/remarks/actor attribution/counts/idempotency/stale versions and existing Prepare/Mark Ready.
Walang source changes sa repackaging na ito; hashes match the tested files. ZIP paths/CRC/bytes/SHA-256/local equality checked.
HINDI na-test: real-user login, browser/mobile visuals, actual uploads, concurrency race rehearsal, actual hosting upload/live acceptance. Local source table checksums remained unchanged during prior tests; scratch DB removed/server stopped.
Localhost: applied and targeted tests passed. Live V2.701: NOT DEPLOYED; ikaw ang mag-upload at mag-verify. V2.700 owner-confirmed baseline only.

## Rollback
I-pause sandali ang feedback reviews. Ibalik ang dalawang exact PHP before-files mula sa sarili mong hosting backup, isa-isa sa parehong helpers paths; lint/hard refresh.
Kung may later changes, ipa-review muna bago restore. Huwag mag-drop/reset ng database, submissions/photos/reviews o quantities; code rollback does not undo business approvals.

## Ano ang naayos
Verified ACTIVE real Admin direct/acting as Stock can override only Installation Feedback's self-review restriction. Database identities and existing audited workspace transition are checked. Existing audit rows retain real actor, effective reviewer, decision, remarks, request/submission and timestamp. Direct Stock permissions, non-admin separation, CSRF, receipt/photo/quantity/version/transaction checks remain.
Original incremental .patch remains optional for terminal-based application; for this requested file-upload route use these two PHP files only, not both methods.
'''
(folder/'README_FILIPINO.md').write_text(readme,encoding='utf-8',newline='\n')
manifest={rel:{'bytes':(folder/rel).stat().st_size,'sha256':sha((folder/rel).read_bytes())} for rel in files+['README_FILIPINO.md']}
(folder/'PATCH_MANIFEST.json').write_text(json.dumps({'version':'V2.701','prerequisite':'V2.700','files':manifest,'live_deployment':'NOT PERFORMED'},indent=2),encoding='utf-8')
entries=files+['README_FILIPINO.md','PATCH_MANIFEST.json']
with zipfile.ZipFile(zip_path,'w',compression=zipfile.ZIP_DEFLATED) as z:
    for rel in entries:z.write(folder/rel,rel)
with zipfile.ZipFile(zip_path) as z:
    assert z.namelist()==entries and z.testzip() is None
    for rel in entries:
        assert '\\' not in rel and z.read(rel)==(folder/rel).read_bytes()
    for rel in files:assert z.read(rel)==(root/rel).read_bytes()
record={'status':'PASS','folder':str(folder),'zip':str(zip_path),'bytes':zip_path.stat().st_size,'sha256':sha(zip_path.read_bytes()),'entries':entries,'tested_source_hashes_match':True,'new_source_changes':False,'live_deployment':'NOT PERFORMED'}
(w/'HOSTING_FILES_PACKAGE.json').write_text(json.dumps(record,indent=2))

# Documentation-only delivery update; no new patch or test claims.
vault=desktop/'ORDESK-Vault'
backup=root/'_codex_backups/V2.701_20261023/vault_upload_delivery'
paths=['NEXT.md','modules/stock-requests-inventory.md','plans/2026-10-22-barcode-installation-feedback.md','plans/2026-10-23-admin-approval-impersonation-hotfix.md']
for rel in paths:
    path=vault/rel; raw=path.read_bytes(); text=raw.decode('utf-8')
    dest=backup/rel;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(raw)
    if rel=='NEXT.md':
        text=text.replace('Desktop/Codex: ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch plus matching _README.md only; no full PHP files/SQL/ZIP/old patches.',f'Latest owner-requested upload delivery: Desktop/{name} folder + .zip, exactly two tested PHP helpers plus README_FILIPINO.md and PATCH_MANIFEST.json. No source change or retest; final hashes/ZIP CRC/paths/equality verified. Original Desktop .patch + README remain an optional earlier delivery. This explicit file-upload request supersedes prior diff-only packaging for this hotfix.')
        text=text.replace('Next: owner backs up two hosting files, checks/applies diff, lints and verifies', 'Next: owner checks V2.700 baseline, backs up and replaces the two exact hosting helpers using the ZIP README, lints and verifies')
    elif rel=='modules/stock-requests-inventory.md':
        text=text.replace('Desktop/Codex contains the named .patch + README only.',f'Latest delivery requested by owner: Desktop/{name} folder + ZIP contains the two tested PHP files under helpers/, README_FILIPINO.md and manifest. Original .patch is optional; no new source changes or live deployment.')
    elif rel=='plans/2026-10-22-barcode-installation-feedback.md':
        text=text.replace('Latest two-helper unified diff only, with README and checked V2.700 baseline/forward/reverse application.',f'Latest owner-requested delivery is Desktop/{name} folder + ZIP with only the two tested helpers, Filipino README and manifest. Earlier unified diff remains optional. Same tested source hashes; no new code or deployment.')
    else:
        text=text.replace('- Files: Desktop/Codex/ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023.patch and ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023_README.md.',f'- Latest owner-requested upload delivery (23 October 2026): Desktop/{name} folder + .zip. Entries: helpers/barcode_feedback.php, helpers/barcode_feedback_view.php, README_FILIPINO.md, PATCH_MANIFEST.json. ZIP SHA-256: {record["sha256"]}.')
        text=text.replace('- Latest affected code hunks only, two helpers; no complete PHP files, old patch, secret, fixture, SQL or ZIP. Local RULES.md update is not in the hosting diff.', '- Owner explicitly requested actual PHP files for File Manager upload, superseding earlier diff-only packaging for this delivery. Exactly two affected complete helpers; no unrelated/old runtime, secret, fixture or SQL. Original Desktop .patch + README remain optional for terminal application. Local RULES.md is excluded. No new source edits or functional tests; package bytes match all previously tested source hashes, ZIP CRC/forward paths/manifest/final-local equality PASS.')
        text=text.replace('final hosting hash and clean git apply --check remain mandatory.', 'final hosting baseline/hash comparison remains required before replacing either PHP file; stop and compare if later/manual hosting edits exist.')
        text=text.replace('- Steps: pause review briefly; backup two exact helpers outside public root; compare SHA-256 from README; check/apply unified diff from actual website root; PHP lint;', '- Steps: pause review briefly; backup two exact helpers outside public root; compare V2.700 baseline SHA-256 from README; replace helpers/barcode_feedback.php then helpers/barcode_feedback_view.php from the extracted ZIP; PHP lint;')
        text=text.replace('- Rollback: git apply --reverse --check then --reverse from website root, or reviewed exact before-files when no conflicting later edits; lint.', '- Rollback for file upload: restore the two exact backed-up hosting helpers when no conflicting later edits; lint. Original diff reversal remains available only for the terminal-based route.')
    assert text!=raw.decode('utf-8'), 'Expected delivery text not found: '+rel
    path.write_text(text,encoding='utf-8',newline='')
    assert path.read_text(encoding='utf-8')==text.replace('\r\n','\n')
record['vault_notes_updated']=paths
(w/'HOSTING_FILES_PACKAGE.json').write_text(json.dumps(record,indent=2))
print(json.dumps(record,indent=2))
