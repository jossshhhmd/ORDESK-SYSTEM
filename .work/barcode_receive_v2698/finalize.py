from pathlib import Path
import hashlib, json, re, shutil, zipfile, difflib

ROOT=Path(r'C:\xampp\htdocs\monitoring_system')
WORK=ROOT/'.work/barcode_receive_v2698'
BACKUP=ROOT/'_codex_backups/V2.698_20261022'
DESKTOP=Path(r'C:\Users\John Joshua\Desktop')
VAULT=DESKTOP/'ORDESK-Vault'
FILES=['helpers/barcode_feedback.php','helpers/barcode_requests.php','helpers/barcode_feedback_view.php','stock_requests.php','pouch_delivery.php','RULES.md','PRD.md','ARCHITECTURE.md','SCHEMA.md','DESIGN.md']
DEPS=['helpers/access.php','helpers/security.php','helpers/stock_requests.php','helpers/pouch_contents.php','helpers/live_notifications.php','sidebar.php','barcode_feedback_photo.php','assets/barcode_feedback.js','assets/barcode_feedback.css','assets/pouch_reference_search.js','assets/ordesk-live-notifications.js','migrations/V2_697_barcode_installation_feedback.sql']
sha=lambda b:hashlib.sha256(b).hexdigest()
read=lambda p:p.read_text(encoding='utf-8-sig')

def function_source(src,name):
    m=re.search(r'function\s+'+re.escape(name)+r'\s*\(',src)
    assert m,name
    start=src.index('{',m.end()); depth=0; quote=None; line=False; block=False; i=start
    while i<len(src):
        c=src[i]; n=src[i:i+2]
        if line:
            if c=='\n':line=False
        elif block:
            if n=='*/':block=False;i+=1
        elif quote:
            if c=='\\':i+=1
            elif c==quote:quote=None
        elif n=='//':line=True;i+=1
        elif n=='/*':block=True;i+=1
        elif c in "'\"":quote=c
        elif c=='{':depth+=1
        elif c=='}':
            depth-=1
            if depth==0:return src[m.start():i+1]
        i+=1
    raise AssertionError(name)

def static_audit():
    result={'mode':'static/syntax/package only; no application/database/browser execution','files':FILES}
    for f in FILES:
        old=read(BACKUP/f); new=read(ROOT/f)
        assert old!=new,f+' must be changed'
        (WORK/(f.replace('/','_')+'.diff')).write_text(''.join(difflib.unified_diff(old.splitlines(True),new.splitlines(True),fromfile='before/'+f,tofile='after/'+f)),encoding='utf-8')
    old=read(BACKUP/FILES[0]); new=read(ROOT/FILES[0])
    preserved=['bfi_review','bfi_can_view','bfi_can_submit','bfi_can_review','bfi_actor','bfi_receipt_valid','bfi_limits','bfi_storage','bfi_store_photos']
    for name in preserved:assert function_source(old,name)==function_source(new,name),name
    # Only the missing-task instruction changes in submission processing.
    old_submit=function_source(old,'bfi_submit').replace('This request does not require installation feedback.','Open this request and retry feedback before submitting.')
    assert old_submit==function_source(new,'bfi_submit')
    receive=function_source(new,'bfi_receive_branch')
    assert 'bfi_ready(' not in receive and 'bfi_initialize_received(' not in receive and 'bfi_recover_pouch(' not in receive
    assert "'barcode_feedback'" not in receive
    assert 'Barcode installation feedback required.' in receive
    assert receive.index('Barcode installation feedback required.')<receive.rindex('mysqli_commit(')
    barcode_sync=function_source(read(ROOT/'helpers/barcode_requests.php'),'barcode_sync_pouch_status')
    assert 'bfi_initialize_received(' not in barcode_sync
    assert 'bfi_recover_pouch(' not in barcode_sync
    recovery=function_source(new,'bfi_initialize_received')
    assert "if ($old)" in recovery and recovery.index('if ($old)')<recovery.index('INSERT INTO barcode_feedback')
    assert 'UPDATE barcode_feedback ' not in recovery and 'barcode_feedback_submissions' not in recovery
    assert 'ORDER BY pr.id' in recovery and 'count($receipts)!==1' in recovery
    assert "LOCATE(\\'Barcode installation feedback required." in function_source(new,'bfi_due_sql')
    # Page update/search JS and every other Pouch function are unchanged.
    pouch_old=read(BACKUP/'pouch_delivery.php');pouch_new=read(ROOT/'pouch_delivery.php')
    for name in re.findall(r'function\s+(\w+)\s*\(',pouch_old):
        assert function_source(pouch_old,name)==function_source(pouch_new,name),name
    for f in ['pouch_delivery.php','stock_requests.php']:
        before=re.findall(r'<script\b[^>]*>(.*?)</script>',read(BACKUP/f),re.S|re.I)
        after=re.findall(r'<script\b[^>]*>(.*?)</script>',read(ROOT/f),re.S|re.I)
        assert before==after,f+' script bodies changed'
        assert '<!-- patch-v2.698 -->' in read(ROOT/f)
    assert 'require_csrf_for_post();' in read(ROOT/'stock_requests.php')
    assert 'ordesk_require_module_manage_on_post("STOCK_REQUESTS")' in read(ROOT/'stock_requests.php')
    result['unchanged_feedback_contract_functions']=preserved+['bfi_submit (except missing-task guidance)']
    result['unchanged_pouch_functions_and_inline_script_bodies']=True
    result['delivery_transaction_feedback_dependency_removed']=True
    result['durable_receipt_marker_before_delivery_commit']=True
    result['recovery_independent_verified_insert_only']=True
    result['runtime_visual_database_tests']='NOT RUN'
    # Check known V2.696 dependency hashes; changed baseline helper is intentionally excluded.
    baseline=json.loads(read(ROOT/'.work/pouch_reference_v2696/PATCH_V2_696_Stock_Control_Pouch_Reference_Search/PATCH_MANIFEST.json'))
    comparisons=[]
    for item in baseline['baseline_unchanged_dependencies']+baseline['files']:
        f=item['path']
        if f not in ['helpers/access.php','helpers/stock_requests.php','assets/ordesk-live-notifications.js','assets/pouch_reference_search.js']:continue
        actual=sha((ROOT/f).read_bytes());assert actual==item['sha256'],f
        comparisons.append({'path':f,'sha256':actual,'match':True})
    result['known_v2696_dependency_hashes']=comparisons
    result['present_unchanged_dependencies']=[{'path':f,'sha256':sha((ROOT/f).read_bytes()),'packaged':False} for f in DEPS]
    assert 'INSERT IGNORE INTO barcode_feedback_activation' in read(ROOT/DEPS[-1])
    assert 'COALESCE(MAX(id),0)' in read(ROOT/DEPS[-1])
    (WORK/'STATIC_REVIEW.json').write_text(json.dumps(result,indent=2),encoding='utf-8')
    return result

def update_vault():
    summary=("V2.698 (22 October 2026), local correction only, LIVE/OWNER ACCEPTANCE PENDING: valid Branch Receive commits receipt/receiver/branch, pouch COMPLETED, checked linked Stock/Barcode delivery/history and durable feedback-required receipt note independently of feedback storage/setup. Post-commit feedback initialization uses its own transaction. Barcode Requests shows eligible missing tasks as Awaiting Feedback with effective-rights/CSRF-protected Retry Feedback; unavailable/ambiguous receipt states never imply approval/Legacy. Recovery verifies original unique destination receipt, canonical requests/quantity and inserts only missing tasks; original times, existing quantities/evidence/reviews and notification identities are retained. Receipt note eligibility survives late MAX(receipt id) activation; existing activation and genuine legacy exemptions are untouched, no blanket historical backfill. Archived completed pouches support recovery; unresolved obligations block permanent deletion. V2.696 reference search/filters/tabs/automatic state and unchanged V2.697 assets are preserved. No new SQL; existing V2.697 feedback setup is needed only for feedback actions.\n\n"
        "Desktop: `C:\\Users\\John Joshua\\Desktop\\PATCH_V2_698_Pouch_Receive_Feedback_Recovery.zip` (12 entries: 5 changed runtime PHP, 5 changed root guides, Filipino README and SHA-256 manifest). Requires V2.697 application/V2.696 prerequisites; no unchanged dependency or full/cumulative resend. Local backup: `_codex_backups/V2.698_20261022/`. PHP lint and static/package checks only; no local application/browser/database/migration/upload/concurrency tests, no business-data mutation or hosting deployment. Actual readiness cause and runtime/visual behavior remain unverified. Owner-run groups: (1) barcode-only/mixed/no-barcode receipt; (2) missing/failed setup, late activation and recovery without Receive; (3) existing partial/full feedback, retries/permissions/notifications/responsive appearance. Exact backup-first upload/SQL setup/rollback steps are in the packaged README. Last confirmed-live status remains unchanged.\n")
    paths=['bug-log/2026-10-22-barcode-feedback-blocks-pouch-receive.md','plans/2026-10-22-barcode-installation-feedback.md','NEXT.md','modules/pouch-delivery.md','modules/stock-requests-inventory.md','reference/patch-history.md']
    for f in paths:
        p=VAULT/f; before=read(p)
        target=BACKUP/'vault'/f;target.parent.mkdir(parents=True,exist_ok=True)
        if not target.exists():shutil.copy2(p,target)
        assert '## V2.698 correction - local complete, owner verification pending' not in before
        if f.startswith('bug-log/'):
            before=before.replace('status: confirmed-source-blocker-correction-pending','status: locally-corrected-v2.698-owner-verification-pending')
        if f.startswith('plans/'):
            before=before.replace('status: locally-implemented-v2.697-live-pending','status: locally-corrected-v2.698-live-pending')
        # Preserve history, putting current superseding correction directly below the title.
        title=re.search(r'^# .+$',before,re.M);assert title,f
        insertion='\n\n## V2.698 correction - local complete, owner verification pending\n'+summary+'\nThe V2.697 mandatory receipt/task atomicity wording below is historical and superseded by this correction. No deployment or runtime acceptance is claimed.\n'
        after=before[:title.end()]+insertion+before[title.end():]
        if f=='NEXT.md':after=after.replace('## Open correction - V2.697 barcode feedback blocks pouch Receive','## Historical diagnosis - V2.697 barcode feedback blocks pouch Receive (corrected locally by V2.698 above)',1)
        if f=='reference/patch-history.md':
            after=after.replace('|---|---|---|','|---|---|---|\n| V2.698 | Independent pouch Receive, durable late-activation eligibility and scoped feedback recovery; local/static only, live pending | RULES, PRD, ARCHITECTURE, SCHEMA, DESIGN; barcode feedback plan/bug |',1)
        p.write_text(after,encoding='utf-8',newline='')
    (WORK/'VAULT_UPDATES.json').write_text(json.dumps(paths,indent=2),encoding='utf-8')

def package(review):
    name='PATCH_V2_698_Pouch_Receive_Feedback_Recovery'
    out=DESKTOP/name; zpath=DESKTOP/(name+'.zip')
    assert not out.exists() and not zpath.exists(),'Do not overwrite an existing delivery'
    out.mkdir()
    for f in FILES:
        dest=out/f;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(ROOT/f,dest)
    readme='PATCH_V2_698_README.md';shutil.copy2(WORK/readme,out/readme)
    entries=[{'path':f,'action':'replace' if f in FILES else 'documentation','bytes':(out/f).stat().st_size,'sha256':sha((out/f).read_bytes())} for f in FILES+[readme]]
    manifest={'patch':'V2.698','status':'local-applied-live-pending','prerequisites':'V2.697 application including V2.696/current approved shared baseline; feedback setup independently recoverable','new_sql':False,'verification':{'static_source_review':'PASS','php_lint':'PASS (5)','changed_js_assets':0,'runtime_browser_database_visual':'NOT RUN'},'known_baseline_hash_matches':review['known_v2696_dependency_hashes'],'unchanged_dependencies':review['present_unchanged_dependencies'],'files':entries}
    (out/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
    names=FILES+[readme,'PATCH_MANIFEST.json']
    with zipfile.ZipFile(zpath,'w',compression=zipfile.ZIP_DEFLATED) as z:
        for f in names:z.write(out/f,arcname=f)
    with zipfile.ZipFile(zpath) as z:
        assert z.testzip() is None
        assert z.namelist()==names
        for f in names:
            assert '\\' not in f and not f.startswith('/') and '..' not in f.split('/')
            assert z.read(f)==(out/f).read_bytes()
            if f in FILES:assert z.read(f)==(ROOT/f).read_bytes()
        for e in entries:
            b=z.read(e['path']);assert len(b)==e['bytes'] and sha(b)==e['sha256']
    check={'zip':str(zpath),'bytes':zpath.stat().st_size,'sha256':sha(zpath.read_bytes()),'entries':names,'checks':'allowlist/forward-slash paths/CRC/bytes/SHA256/final-local equality PASS'}
    (WORK/'PACKAGE_CHECK.json').write_text(json.dumps(check,indent=2),encoding='utf-8')
    print(json.dumps(check,indent=2))

if __name__=='__main__':
    import sys
    review=static_audit()
    if '--audit-only' in sys.argv:print('Static source checks PASS; no application or database executed.')
    else:update_vault();package(review)
