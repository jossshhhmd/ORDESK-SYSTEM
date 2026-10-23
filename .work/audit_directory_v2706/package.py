from pathlib import Path
import hashlib,difflib,json,subprocess,tempfile,zipfile,re,shutil
root=Path(__file__).resolve().parents[2];work=Path(__file__).parent
desktop=Path(r'C:\Users\John Joshua\Desktop\Codex')
folder=desktop/'PATCH_V2_706_Audit_Directory_UIUX_COMPLETE'
folder.mkdir(parents=True,exist_ok=True)
name='ORDESK_AUDIT_DIRECTORY_UIUX_COMPLETE_20261023.patch'
existing=['audit_directory.php','audit_team.php','helpers/audit_directory.php','helpers/audit_directory_context.php','helpers/audit_directory_dashboard.php','assets/audit_directory.css','assets/dashboard_report_export.js']
new=['helpers/audit_directory_analytics.php','helpers/audit_directory_insights.php','helpers/audit_directory_cards.php','assets/audit_directory_insights.js','migrations/V2_706_audit_directory_end_dates.sql']
sha=lambda b:hashlib.sha256(b).hexdigest()
lf=lambda p:p.read_text(encoding='utf-8-sig').replace('\r\n','\n').encode('utf-8')
diff=[];manifest=[]
for path in existing+new:
    before=root/'_codex_backups/V2.706_20261023'/path
    old=lf(before) if path in existing else b''
    after=lf(root/path)
    assert old!=after,path+' unchanged; do not package'
    diff.append(f'diff --git a/{path} b/{path}\n')
    if path in new:diff.append('new file mode 100644\n')
    diff.extend(difflib.unified_diff(old.decode().splitlines(True),after.decode().splitlines(True),fromfile='a/'+path if path in existing else '/dev/null',tofile='b/'+path,n=3))
    manifest.append({'path':path,'new':path in new,'before_lf_sha256':sha(old) if path in existing else None,'after_lf_sha256':sha(after),'after_sha256':sha((root/path).read_bytes()),'bytes':len((root/path).read_bytes())})
patch=''.join(diff).encode('utf-8');(folder/name).write_bytes(patch);(desktop/name).write_bytes(patch)
# Exact pre-edit staging, forward / repeat rejection / reverse / content verification.
stage=Path(tempfile.mkdtemp(prefix='apply-',dir=work))
subprocess.run(['git','init','--quiet',str(stage)],check=True,capture_output=True)
subprocess.run(['git','-C',str(stage),'config','core.autocrlf','false'],check=True,capture_output=True)
for path in existing:
    p=stage/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(lf(root/'_codex_backups/V2.706_20261023'/path))
def git(*args,success=True):
    r=subprocess.run(['git','-C',str(stage),'apply',*args,str(folder/name)],capture_output=True,text=True)
    assert (r.returncode==0)==success,r.stderr
git('--check','--whitespace=error-all');git('--whitespace=error-all')
for path in existing+new:assert (stage/path).read_bytes()==lf(root/path),'forward content mismatch '+path
git('--check',success=False);git('--reverse','--check');git('--reverse')
for path in existing:assert (stage/path).read_bytes()==lf(root/'_codex_backups/V2.706_20261023'/path),'rollback mismatch '+path
for path in new:assert not (stage/path).exists()
backend=json.loads((work/'backend.json').read_text());artifacts=json.loads((work/'artifacts.json').read_text());preserve=json.loads((work/'preservation.json').read_text())
def browser_result(file):
    raw=(work/file).read_bytes();s=raw.decode('utf-16' if raw.startswith((b'\xff\xfe',b'\xfe\xff')) else 'utf-8-sig');match=re.search(r'### Result\s*\n(\{[^\n]+\})',s)
    assert match,'No completed browser result: '+file
    result=json.loads(match.group(1));assert result['status']=='PASS';return result
responsive=browser_result('responsive-continuation.log');final=browser_result('final-browser.log');filters=browser_result('filter-check.log');report=browser_result('report-continuation.log')
verification={'version':'V2.706','status':'LOCAL_TARGETED_CHECKS_PASS','production':'NOT_DEPLOYED','actual_hosting_baseline':'UNVERIFIED',
 'syntax':{'php':8,'javascript':2,'result':'PASS'},'focused_groups':['backend/date/schema/integrity','dashboard/graphs/preferences/export artifacts','directory/team/authorization/import/responsive'],
 'backend':backend,'additional_tenure_checks':preserve['additional_tenure_checks'],'original_source_tables_unchanged':len(preserve['tables']),'original_local_directory_rows':preserve['tables']['audit_directory']['rows'],
 'browser':{'dashboard_controls':'PASS; initial 34 checks and scoped corrective followups','directory_edit_save_grid_table_csv':'PASS; continuation evidence after corrected navigation/ARIA waits','responsive_security_import':responsive,'final_race_contrast_modal':final,'additional_filters':filters,'final_report_types_and_mobile':report},
 'report_artifacts':artifacts,'report_stage':{'monthly_pages':9,'other_types':['stacked','line','area','horizontal','table'],'overflow':'none','min_font_px':20,'content_width_pct':93,'monthly_content_height_pct_min':88,'monthly_visual_height_pct_min':55,'screenshots_reviewed':True},
 'development_failures_corrected':['tablet sidebar overlay','popover placement ownership conflict; reused Charges docking','status/tenure report overflow and nowrap names','Area polygon coordinate index','Horizontal label spacing','unavailable-period table underfill','stale-response search race','phone drawer scrollbar-width padding','harness waits/ARIA/default accordion and artifact expectations'],
 'not_performed':['actual production baseline/schema/application/acceptance','real owner/staff login and real employee historical acceptance','large-volume/concurrent-user stress','exhaustive chart/filter/palette combinations','full Charges/Adjustment/Calendar runtime UAT'],
 'patch_checks':{'forward_check':'PASS','forward_exact_normalized_content':'PASS','repeat_apply_rejected':'PASS','reverse_check':'PASS','reverse_exact_original':'PASS','literal_readme_staging_commands':'PASS against known before-file fixture; actual hosting unverified','latest_hunks_only':True,'changed_paths':12,'before_source_backup':'_codex_backups/V2.706_20261023'}}
(folder/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
readme=r'''# ORDESK V2.706 - Audit Directory UI/UX

LOCALHOST: na-implement at targeted checks PASS. HINDI PA NA-DEPLOY SA PRODUCTION.
Actual hosting baseline: UNVERIFIED. Walang hosting URL/session o downloaded production before-files sa task na ito. Ang diff ay mula sa eksaktong localhost files BAGO ang task, hindi mula sa na-download na hosting copy. Huwag i-force o ipalit ang buong localhost files sa custom production code.

## Kailangan muna
Kailangan muna: V2.695 Audit Directory runtime + V2.694 transfer_date/schema prerequisites (personnel schema 2688), at V2.705 My Audit Team/account-linking runtime at dependencies. PHP/JS/shared report/preferences dependencies ng mga iyon dapat naka-install na. Walang unchanged dependency o lumang patch na isinama: hindi patunay ng missing file ang unknown live version.

## Ano ang kasama
Six unified white KPI columns at per-user presets/custom accents; Employee Status Report na may Monthly/Quarterly/Yearly multiple/All selection, current snapshot/documented movements, Count/%/Both at valid denominators; apat na Graph Options accordion at live colors/types; tenure distribution/details/filter/sort/as-of/CSV; Directory cards/Grid/Table/profile drawer at live search; My Audit Team style/profile integration na pinananatili ang dating account review/actions. Existing Active Position reporting/drill-down nandito pa rin.
English ang system-facing UI. ORDESKPrefs/dashboard_user_prefs ang storage, per effective user. Walang bagong settings table/chart library. Ang magagaan na custom kulay ay may readable foreground at bar/swatch outline.

## Eksaktong 12 paths na nasa DIFF
Root:
- audit_directory.php
- audit_team.php (latest presentation/profile hunks lang; HINDI kasama ang dating V2.705 implementation)
helpers/:
- helpers/audit_directory.php
- helpers/audit_directory_context.php
- helpers/audit_directory_dashboard.php
- helpers/audit_directory_analytics.php (bago)
- helpers/audit_directory_insights.php (bago)
- helpers/audit_directory_cards.php (bago)
assets/:
- assets/audit_directory_insights.js (bago)
- assets/audit_directory.css
- assets/dashboard_report_export.js (Directory-scoped hooks/measurements; existing unrelated paths retain their behavior)
migrations/:
- migrations/V2_706_audit_directory_end_dates.sql (bago)

ZIP = apat na artifact lang: ORDESK_AUDIT_DIRECTORY_UIUX_COMPLETE_20261023.patch, README_FILIPINO.md, PATCH_MANIFEST.json, VERIFICATION.json. Walang full source bundle, previous patch, credentials, employee data, test DB o backups. Ang bagong files/SQL ay ginagawa ng git apply mula sa mga new-file hunks; hindi kailangang i-upload ang .patch sa public hosting.

## SQL at tamang bilang
May SQL: dalawang nullable DATE fields lang, awol_date at termination_date. Idempotent; walang reset/status rewrite/backfill. Na-apply at na-rerun sa localhost pagkatapos ng table/schema/data backup. Existing employees/history/accounts/Calendar records pinanatili.
Current Directory employee IDs ang headcounts, hindi login accounts. Total Employees ay hindi idinadagdag sa status indicators. Transfer ay sarili nitong current status.
Walang complete historical status/population ledger: past/future period snapshots = Historical data unavailable. Current period lang may actual as-of-today population at malinaw na date. Hindi pinagsasama ang monthly snapshots bilang yearly unique headcount.
Movements = documented hire at current dated exit events lang; hindi complete reactivation/history journal. Zero = walang documented event sa period; hindi patunay na walang movement. Percent denominator = population sa available snapshot o documented events sa bawat movement period. Event totals puwedeng idagdag sa selected periods; snapshot total = latest available snapshot. Hindi ginagamit ang updated_at bilang employment date.
Tenure = calendar duration mula hire hanggang as-of/current o documented end, capped at as-of. Missing/invalid dates unavailable; future hire excluded. AWOL/termination dates ay hindi huhulaan. Status filter sa tenure = CURRENT status, hindi reconstructed historical status. Walang recorded Directory photo/team/area/reporting-person fields na nakita; initials ginagamit at walang inimbentong fields/filters.

## Ligtas na application kapag hindi kayang mag-apply ng .patch ang hosting
1. Alamin muna ang tamang active document root. I-download/itago ang ORIGINAL seven existing paths sa itaas, may tamang root/helpers/assets folders, at mag-backup ng actual hosting database. Huwag gamitin ang localhost before-files bilang production backup. Kailangan ng operator ang actual installed prerequisites at migration/columns evidence.
2. Gumawa ng hiwalay na local staging mula sa ACTUAL downloaded production paths. Ang apat na bagong runtime files at bagong SQL ay dapat wala pa, o dapat i-review muna kung may existing partial installation. Huwag patungan ang unknown files.
3. Gamitin ang PowerShell sa ibaba. Palitan lang ang $actualLiveBackup at $delivery kung iba ang inyong folders. Walang live server na gagalawin ng mga command.

```powershell
$actualLiveBackup = 'C:/ORDESK-Live-Backup/V2.706' # Actual downloaded hosting files, untouched.
$delivery = 'C:/Users/John Joshua/Desktop/Codex/PATCH_V2_706_Audit_Directory_UIUX_COMPLETE'
$patch = Join-Path $delivery 'ORDESK_AUDIT_DIRECTORY_UIUX_COMPLETE_20261023.patch'
$manifest = Get-Content -Raw -LiteralPath (Join-Path $delivery 'PATCH_MANIFEST.json') | ConvertFrom-Json
$stage = Join-Path $env:TEMP ('ORDESK-V2706-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $stage -ErrorAction Stop | Out-Null
$utf8 = [System.Text.UTF8Encoding]::new($false)
foreach ($file in $manifest.files) {
    $destination = Join-Path $stage $file.path
    if ($file.new) {
        if (Test-Path -LiteralPath (Join-Path $actualLiveBackup $file.path)) { throw "Existing new-file path: $($file.path). Review partial installation." }
        continue
    }
    $source = Join-Path $actualLiveBackup $file.path
    if (!(Test-Path -LiteralPath $source)) { throw "Missing actual hosting before-file: $($file.path)" }
    New-Item -ItemType Directory -Force -Path (Split-Path $destination) | Out-Null
    $text = [System.IO.File]::ReadAllText($source).Replace("`r`n", "`n")
    [System.IO.File]::WriteAllText($destination, $text, $utf8) # STAGING ONLY; original live backup untouched.
    $hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $destination).Hash.ToLowerInvariant()
    if ($hash -ne $file.before_lf_sha256) { Write-Warning "Custom/unknown baseline: $($file.path). Preserve and review its unrelated differences." }
}
git -C $stage init --quiet
git -C $stage config core.autocrlf false
git -C $stage add --all # Baseline index for reviewing this task's changed hunks only; no commit/login needed.
git -C $stage apply --check --whitespace=error-all $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: baseline conflict/missing prerequisite. Never force.' }
git -C $stage apply --whitespace=error-all $patch
if ($LASTEXITCODE -ne 0) { throw 'Patch failed; do not upload.' }
foreach ($file in $manifest.files) {
    $target = Join-Path $stage $file.path
    if ($target.EndsWith('.php')) { php -l $target; if ($LASTEXITCODE -ne 0) { throw "PHP failed: $target" } }
    if ($target.EndsWith('.js')) { node --check $target; if ($LASTEXITCODE -ne 0) { throw "JS failed: $target" } }
    $hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $target).Hash.ToLowerInvariant()
    if ($hash -ne $file.after_lf_sha256) { Write-Warning "After-file includes baseline differences: $($file.path). Review and locally test before upload." }
}
git -C $stage apply --reverse --check $patch
if ($LASTEXITCODE -ne 0) { throw 'Applied hunks could not be verified; do not upload.' }
Write-Host "Review/lint/UAT the generated files in $stage before manual upload."
```

4. Exact before-hash match + after-hash match verifies this tested baseline. Kung custom/unknown hashes pero clean ang git apply --check, hunks outside the fix are preserved; operator MUST review those differences and validate the actual prerequisites/runtime. Hindi iyon automatic compatibility approval. Kapag conflict/absent dependencies, STOP at i-reconcile muna; huwag --reject/force o whole-file overwrite mula localhost.
5. Pagkatapos ng staging checks at maintenance/backup preparation, kunin ang SQL mula sa STAGING migrations/V2_706_audit_directory_end_dates.sql. Sa phpMyAdmin, piliin ang tamang existing ORDESK database, import ito. I-verify sa information_schema/Structure na nullable DATE ang parehong columns at walang employee/status/data-count change. Walang DELETE/UPDATE ng employees sa migration.
6. Manual Copy/Paste/Replace isa-isang file sa exact folders: lahat ng helpers/ muna (new analytics/cards/insights bago directory helper/context/dashboard), bagong assets/audit_directory_insights.js at assets/audit_directory.css, assets/dashboard_report_export.js, saka ROOT audit_directory.php at ROOT audit_team.php LAST. Isama lamang ang STAGED result, na pinapanatili ang unrelated production content. Hindi kailangan ang SQL file sa publicly accessible root; may schema backup at migration record ang operator.
7. Huwag i-upload ang patch/README/manifest/verification/testdata/backups sa public root. Hindi ito automatic production deployment script.

## Paano i-verify sa live
- Last Modified ng eksaktong root/helpers/assets files; direct asset body/hash sa actual document root.
- View Page Source ng audit_directory.php: <!-- patch-v2.706 --> at ?v=2.706 sa audit_directory.css, audit_directory_insights.js at dashboard_report_export.js. My Audit Team: patch-v2.706 at audit_directory.css?v=2.706; dating V2.705 sentinel ay sinadyang retained.
- Hard refresh PAGKATAPOS makumpirmang tama ang files/asset responses; hindi root-cause diagnosis ang cache clearing. Walang dahilan para burahin ang saved preferences.
- Genuine TC/Manager at actual acting-as context: six counts laban sa unique Directory IDs; period selection/table/legend/colors/reset/reload; current vs unavailable history; tenure end dates/as-of/filter/sort/download; Directory Grid/Table/search/Profile/Edit-Save/import; existing My Audit Team/account-link actions. Direct unauthorized GET/POST/AJAX dapat blocked. Review all preview continuation pages at actual PDF/PNG/Excel before accepting deployment.
- I-check hiwalay ang installed Charges/Adjustment/Calendar, account links, genuine staff login at actual hosting data. Huwag sabihing updated na ang production hangga't walang actual deployment/verification evidence.

## Rollback (walang data loss)
Ibalik ang ACTUAL LIVE seven-file backup sa exact paths, helpers/assets muna, root callers LAST. Puwedeng manatili muna ang apat na bagong unused runtime files. I-retain ang nullable awol_date/termination_date columns at anumang na-encode na dates. Huwag mag-drop columns o mag-restore ng lumang DB sa ibabaw ng later employee changes. Ang git apply --reverse --check / --reverse ay para lang sa untouched staging copy ng exact applied diff; huwag bulag na i-reverse ang live files na may later edits. Verify previous live build/roles pagkatapos.
Kung may bagong TERMINATED records nang na-encode, maaaring hindi iyon suportado ng lumang management form/import. Panatilihin ang data at huwag munang i-edit/import ang affected rows sa lumang UI; gumamit muna ng compatible management version. Hindi solusyon ang pagpalit ng employee status para lang ma-rollback ang UI.

## Validation evidence at limitations
8 PHP + 2 JS syntax PASS. Three focused groups with corrective rechecks: backend/date/schema/source preservation; dashboard/chart/preferences/exports; Directory/team/permissions/import/responsiveness. Initial 21 backend assertions + two tenure correction checks; original eight source tables unchanged. Source Directory has 0 records; ten isolated synthetic employees + one test import, not real production data.
360/390/430/768/1024/1440px inspected; phone/tablet Menu, bounded popover, profile padding/background lock, stale-search cancellation, readable light accents corrected/checked. Native XLSX Preview/Confirm, Edit/Save filter/sort/layout return, server/filtered CSV, effective STAFF/other-department/acting STAFF denials, Manager access, invalid CSRF tested. All six chart types have report-scale checks after Area/horizontal corrections.
Actual monthly PDF/PNG: 9 pages (KPI + six balanced two-month status continuations + two balanced tenure continuations). All 12 months/data/totals included, no overflow, min 20px stage text, content width 93%, height >=88%; unavailable future pages use real table/availability state. PDF/PNG 16:9 at 2880x1620; PNG CRC and per-page geometry/layout comparison passed. Existing PDF uses .92 JPEG, PNG is lossless; mean channel difference <0.90/255 (not byte-identical). Excel Summary + three scoped sheets include all 12 months/counts/percentage styles and no currency labels. Three actual CSV downloads checked.
Development defects were fixed before delivery; harness timing/ARIA/default-accordion and JPEG/workbook expectations were corrected separately. See VERIFICATION.json. No remaining failure is known in the executed scope. HINDI na-test: actual hosting baseline/schema/application/cache/downloads; genuine owner/staff login or real employee historical acceptance; high-volume/concurrent-user stress; every possible filter/type/palette combination; full unrelated Charges/Adjustment/Calendar runtime UAT (source/guard review only). No bug-free/live compatibility claim.

## Obsidian / next checkpoint
Updated: system design.md (requested filename was absent, created with links to preserved design history), plans/V2.695-audit-directory-ui.md (latest relevant checkpoint), rules/audit-directory-ui-standard.md, rules/design-and-report-standard.md, modules/system-admin-users.md, NEXT.md. Exact functions/data semantics/tests/local/live/package/rollback/next steps documented; previous information retained. Audit Calendar Bell Notifications remain ON HOLD.
Next: actual hosting before-files + prerequisites -> isolated apply/check -> genuine employee/role/report acceptance -> manual deployment confirmation. Complete historical snapshots require a verified dated history source, not current-row interpolation.
'''
(folder/'README_FILIPINO.md').write_text(readme,encoding='utf-8',newline='\n')
deps=['helpers/access.php','helpers/security.php','helpers/audit_personnel.php','helpers/audit_account_linking.php','helpers/dashboard_prefs.php','helpers/dashboard_report_export.php','assets/dashboard_prefs.js','assets/charges_overview.js','assets/charges_graph_options.css','assets/dashboard_table_totals.js','assets/audit_directory_dashboard.js','assets/audit_account_linking.css']
metadata={'version':'V2.706','baseline':'Exact pre-task localhost snapshots; actual hosting UNVERIFIED','production_deployed':False,'prerequisites':['V2.695 Directory runtime','V2.694 transfer_date and personnel schema 2688','V2.705 My Audit Team runtime/dependencies'],'patch':{'name':name,'sha256':sha(patch),'bytes':len(patch)},'files':manifest,'unchanged_dependencies_not_resent':[{'path':p,'sha256':sha((root/p).read_bytes())} for p in deps],'artifacts':{p.name:{'bytes':p.stat().st_size,'sha256':sha(p.read_bytes())} for p in folder.iterdir() if p.is_file() and p.name!='PATCH_MANIFEST.json'}}
(folder/'PATCH_MANIFEST.json').write_text(json.dumps(metadata,indent=2),encoding='utf-8')
expected={name,'README_FILIPINO.md','PATCH_MANIFEST.json','VERIFICATION.json'}
assert {p.name for p in folder.iterdir()}==expected
zip_path=folder.with_suffix('.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
    for filename in sorted(expected):z.write(folder/filename,filename)
with zipfile.ZipFile(zip_path) as z:
    assert z.testzip() is None and set(z.namelist())==expected
    assert all('\\' not in n and not n.startswith('/') for n in z.namelist())
    for n in z.namelist():assert z.read(n)==(folder/n).read_bytes()
receipt={'status':'PASS','folder':str(folder),'zip':str(zip_path),'zip_entries':4,'zip_sha256':sha(zip_path.read_bytes()),'patch':str(desktop/name),'changed_paths':len(manifest),'normalized_forward_reverse':'PASS'}
(work/'delivery.json').write_text(json.dumps(receipt,indent=2),encoding='utf-8')
# Preserve YAML metadata at the top after the dated NEXT entry was inserted.
next_path=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md')
s=next_path.read_text(encoding='utf-8-sig');front=re.search(r'(?m)^---\ntags:[^\n]*\n---\n',s)
if front and front.start()>0:s=front.group()+s[:front.start()]+s[front.end():]
receipt_note=f"\nV2.706 final delivery receipt: 4-artifact ZIP CRC/forward-slash/content checks PASS; normalized forward/apply/repeat-rejection/reverse/original-content checks PASS across 12 paths. ZIP SHA-256 `{receipt['zip_sha256']}`. Exact Desktop/Codex filenames above; production baseline/deployment remain UNVERIFIED / NOT DEPLOYED. Notifications ON HOLD.\n"
if 'V2.706 final delivery receipt:' in s:s=re.sub(r'(?m)^V2\.706 final delivery receipt:[^\n]*(?:\n|$)',receipt_note.lstrip('\n'),s)
else:s+=receipt_note
next_path.write_text(s,encoding='utf-8',newline='\n')
for rel in ['system design.md','plans/V2.695-audit-directory-ui.md']:
    p=next_path.parent/rel;s=p.read_text(encoding='utf-8');
    s=re.sub(r'(?m)^V2\.706 final delivery receipt:[^\n]*(?:\n|$)',receipt_note.lstrip('\n'),s) if 'V2.706 final delivery receipt:' in s else s+receipt_note
    p.write_text(s,encoding='utf-8',newline='\n')
print(json.dumps(receipt))
