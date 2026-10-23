from pathlib import Path
import json, hashlib, zipfile, difflib, subprocess

root=Path.cwd()
w=root/'.work/admin_approval_v2701'
name='ORDESK_ADMIN_APPROVAL_IMPERSONATION_HOTFIX_20261023'
files=['helpers/barcode_feedback.php','helpers/barcode_feedback_view.php']
baseline=Path.home()/'Desktop/Codex/PATCH_V2_700_Barcode_Feedback_Setup_Photos.zip'
expected='b8d127322b5fd2eb5ab524943dd87a4f53446fea0052d5163cb1d91bea55a234'
sha=lambda b:hashlib.sha256(b).hexdigest()
assert sha(baseline.read_bytes())==expected,'V2.700 ZIP changed'
checks=json.loads((w/'RESULTS.json').read_text())
assert checks['status']=='PASS' and checks['passed']==50
preservation=json.loads((w/'PRESERVATION.json').read_text())
assert preservation['source_table_checksums_unchanged'] and preservation['isolated_database_removed']
parts=[]; manifest={}
verify=w/'apply_check'
verify.mkdir(exist_ok=True)
def run(args,cwd=root):
    result=subprocess.run(args,cwd=cwd,capture_output=True,text=True)
    assert result.returncode==0,(args,result.stdout,result.stderr)
    return result.stdout.strip()
with zipfile.ZipFile(baseline) as z:
    for n in files:
        old=z.read(n); backup=(root/'_codex_backups/V2.701_20261023'/n).read_bytes(); new=(root/n).read_bytes()
        assert old==backup,n+' pre-patch differs from installed V2.700 package'
        oldtext=old.decode('utf-8').replace('\r\n','\n'); newtext=new.decode('utf-8').replace('\r\n','\n')
        parts.append('diff --git a/'+n+' b/'+n+'\n'+''.join(difflib.unified_diff(oldtext.splitlines(True),newtext.splitlines(True),fromfile='a/'+n,tofile='b/'+n,n=3)))
        p=verify/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(oldtext,encoding='utf-8',newline='\n')
        manifest[n]={'v2700_sha256':sha(old),'patched_local_sha256':sha(new),'patched_lf_sha256':sha(newtext.encode()),'php_lint':run(['C:/xampp/php/php.exe','-l',n])}
patch=w/(name+'.patch')
patch.write_text(''.join(parts),encoding='utf-8',newline='\n')
assert patch.read_text().count('diff --git ')==2
run(['git','init','-q'],verify)
run(['git','apply','--check',str(patch)],verify)
run(['git','apply',str(patch)],verify)
for n in files:
    assert (verify/n).read_text(encoding='utf-8')==(root/n).read_text(encoding='utf-8')
run(['git','apply','--reverse','--check',str(patch)],verify)
run(['git','apply','--reverse',str(patch)],verify)
with zipfile.ZipFile(baseline) as z:
    for n in files: assert (verify/n).read_text(encoding='utf-8')==z.read(n).decode().replace('\r\n','\n')
rows='\n'.join(f'| `{n}` | `{m["v2700_sha256"]}` | `{m["patched_lf_sha256"]}` |' for n,m in manifest.items())
readme=f'''# ORDESK V2.701 — Admin Approval Impersonation Hotfix
Petsa: 23 Oktubre 2026. Module: Stock Requests → Barcode Requests → Installation Feedback.
Kailangan muna: V2.700 at working feedback schema. Kinumpirma ng owner na naka-install ang V2.700 sa live.
Walang SQL, migration, JS/CSS o bagong asset; mananatili ang ?v=2.700.

## Laman at sakop
- `{name}.patch`: unified diff, affected hunks lang para sa `helpers/barcode_feedback.php` at `helpers/barcode_feedback_view.php`.
- `{name}_README.md`: itong instructions. Walang buong PHP files, previous patches, fixtures, private evidence o credentials. Walang ZIP na kailangan.
- `RULES.md` ay local documentation update lang; hindi kasama sa hosting diff.

Root cause: ang dating self-review guard ay hinaharang din ang original Admin actor kapag siya ang nagsumite sa ibang workspace.
Puwede na ang verified active System Admin sa direct at audited Stock Control workspace, pati feedback-specific self-review override. Parehong policy ang Approve at Request Update.
Direct Stock Control at non-admin separation of duties ay retained. Server checks compare current active DB identities and the existing OPEN_WORKSPACE audit transition; forged role/actor/target flags are denied.
Existing review rows retain real actor and effective user, action, report/submission, date/time and remarks. History shows both acting identities.
Scope remains the existing Admin/Stock manage workspace; walang pag-open ng unrelated menus o branch-review privilege.

## Baseline at compatibility
Ang dalawang before-files ay byte-for-byte kapareho ng owner-confirmed V2.700 package.
V2.700 ZIP SHA-256: `{expected}`.
Forward apply, final-content comparison at reverse rollback check ay PASS sa extracted V2.700 files.
Current hosting files were not fetched independently. Mandatory ang hosting hash/context check bago apply; huwag gumamit ng force/reject o overwrite kapag may conflict.

| File (mula website root) | Expected V2.700 SHA-256 | Patched SHA-256 (LF) |
|---|---|---|
{rows}

Patch SHA-256: `{sha(patch.read_bytes())}`.
LF ang patch. Kung CRLF ang hosting files, huwag piliting i-apply kapag hindi pumasa ang check; i-review muna ang line endings/baseline.

## Pag-apply sa hosting (owner only; walang auto-deploy)
1. Sa terminal, pumunta sa totoong website root na may `stock_requests.php` at `helpers/`.
2. I-pause sandali ang feedback review. I-backup muna ang dalawang PHP files sa labas ng public website; panatilihin ang eksaktong before-files.
3. Ilagay ang `.patch` sa private temporary directory. Ikumpara ang `sha256sum helpers/barcode_feedback.php helpers/barcode_feedback_view.php` sa baseline sa itaas.
4. Patakbuhin mula website root, gamit ang tamang private absolute path:
```sh
git apply --check /private/path/{name}.patch
git apply /private/path/{name}.patch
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
git apply --reverse --check /private/path/{name}.patch
git apply --reverse /private/path/{name}.patch
php -l helpers/barcode_feedback.php
php -l helpers/barcode_feedback_view.php
```
Kung may subsequent overlapping edits, huwag i-force; i-review muna o ibalik ang verified before-files lamang kapag ligtas sa later changes.
Walang DB rollback: panatilihin lahat ng existing/approved submissions, reviews, photos at quantities. Code rollback does not reverse completed business approvals.
'''
(w/(name+'_README.md')).write_text(readme,encoding='utf-8',newline='\n')
result={'status':'PASS','baseline':'Owner-confirmed V2.700; exact package before-file match','baseline_zip':str(baseline),'files':manifest,'patch_sha256':sha(patch.read_bytes()),'patch_bytes':patch.stat().st_size,'diff_file_count':2,'apply_check':True,'applied_content_match':True,'reverse_check':True,'hosting_file_fetch':'NOT PERFORMED','live_deployment':'NOT PERFORMED','outputs':[name+'.patch',name+'_README.md']}
(w/'PACKAGE_CHECK.json').write_text(json.dumps(result,indent=2))
print(json.dumps({k:result[k] for k in ['status','baseline','patch_bytes','diff_file_count','apply_check','reverse_check','outputs']}))
