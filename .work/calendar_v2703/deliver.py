from pathlib import Path
import difflib,hashlib,json,subprocess,tempfile,shutil

root=Path.cwd()
work=root/'.work/calendar_v2703'
out=Path(r'C:\Users\John Joshua\Desktop\Codex')
name='ORDESK_AUDIT_CALENDAR_EVENT_LABEL_HOTFIX_20261023'
files=['audit_calendar.php','helpers/audit_calendar.php','assets/audit_calendar.js','assets/audit_calendar.css']
old702=out/'PATCH_V2_702_Audit_Calendar_Assigned_Staff'
lf=lambda b:b.replace(b'\r\n',b'\n')
sha=lambda b:hashlib.sha256(b).hexdigest()
final={f:lf((root/f).read_bytes()) for f in files}
pre={f:lf(subprocess.check_output(['git','show','HEAD:'+f],cwd=root)) for f in files}
v702={f:lf((old702/f).read_bytes()) for f in files}
oldmanifest=json.loads((old702/'PATCH_MANIFEST.json').read_text(encoding='utf-8'))
for f in files:
    expected=next(x['sha256'] for x in oldmanifest['files'] if x['path']==f)
    assert sha((old702/f).read_bytes())==expected,(f,'V2.702 package drift')
    # Before-files are not opened: source equality was established before runtime edits.
assert all(b'patch-v2.703' in final[f] for f in ['audit_calendar.php'])
patches=[]
for suffix,baseline,label in [('',pre,'pre-V2.702 Calendar snapshot at 7f7321e0f54a900928fa09219d3e215a57ebd29d'),('_FROM_V2702',v702,'V2.702 original delivered package')]:
    diff=''
    for f in files:
        diff+='diff --git a/'+f+' b/'+f+'\n'
        diff+=''.join(difflib.unified_diff(baseline[f].decode('utf-8').splitlines(True),final[f].decode('utf-8').splitlines(True),fromfile='a/'+f,tofile='b/'+f,n=3))
    data=diff.encode('utf-8')
    path=out/(name+suffix+'.patch')
    if path.exists(): assert path.read_bytes()==data,('Existing artifact differs',path)
    path.write_bytes(data)
    # Real git application in a disposable directory: check, apply, byte compare,
    # already-applied refusal, reverse check, reverse, and byte-identical rollback.
    with tempfile.TemporaryDirectory(prefix='ordesk_calendar_v2703_') as d:
        stage=Path(d)
        for f,b in baseline.items():
            (stage/f).parent.mkdir(parents=True,exist_ok=True);(stage/f).write_bytes(b)
        def run(*args,success=True):
            r=subprocess.run(['git','-c','core.autocrlf=false','apply',*args,str(path)],cwd=stage,capture_output=True,text=True)
            assert (r.returncode==0)==success,(args,r.stderr)
        run('--check');run()
        assert all((stage/f).read_bytes()==final[f] for f in files)
        run('--check',success=False)
        run('--reverse','--check');run('--reverse')
        assert all((stage/f).read_bytes()==baseline[f] for f in files)
    patches.append({'filename':path.name,'bytes':len(data),'sha256':sha(data),'baseline':label,'baseline_sha256_lf':{f:sha(b) for f,b in baseline.items()},'apply_reverse_verification':'PASS'})

verification={
 'local_status':'Applied locally, not deployed to production',
 'php_scenarios':json.loads((work/'php-results.json').read_text(encoding='utf-8')),
 'browser':{'scenario':3,'result':'PASS','checks':105,'views':['Month','Week','Agenda','Year day drilldown','Mobile Agenda and Month'],'tool':'Playwright CLI, headed Chrome','scope':'Actual Calendar markup, CSS and JS in isolated read-only loopback harness; real local data and explicitly synthetic full-name fixtures','visual_screenshots_reviewed':['month-fixture.png','details-fixture.png','week-fixture.png','agenda-fixture.png','year-fixture.png','mobile-agenda-fixture.png','mobile-month-fixture.png','mobile-details-fixture.png','real-january.png'],'screenshots_local_only':str(root/'output/playwright/calendar-v2703'),'authenticated_page':'Local page redirected to login; no login or session injection attempted'},
 'syntax':'php -l audit_calendar.php and helpers/audit_calendar.php; node --check assets/audit_calendar.js; git diff --check PASS',
 'corrections_during_verification':['Temporary-table fixture creation was corrected after MariaDB rejected CREATE TEMPORARY TABLE x LIKE x; no business-table mutation','Browser day-cell test locator was corrected to click the day number rather than a nested event','Browser exposed unreadable phone Month columns; scoped grid scrolling fixed and complete browser group passed','Mobile screenshot recaptured with animations disabled; drawer is opaque white'],
 'production':{'deployed':False,'rendered_output_verified':False,'actual_server_baseline_verified':False,'reason':'No live URL, production file download, hosting session or deployment access available in inspected context; previous checkpoint records pending deployment'},
 'not_tested':['Actual October 5/6/8/12/13/15/24 production schedules and their full names','Real System Admin acting as Glaiza Francisco session: exact local account absent in previous/current local data','Authenticated complete application/sidebar runtime, Save, Add, Excel Import, report downloads','Production PHP/FPM, OPcache, browser/CDN/application cache state and document root'],
 'data_limits':'723 existing schedules; 261 contain saved legacy names; local Directory and assignment links empty; 56 October rows have no dates/assigned names. Full names cannot be inferred from legacy first names.',
 'preservation':'8 original tables fingerprint-identical after tests; no SQL migration or business-data write; fixture tables connection-local and removed'
}
manifest={
 'hotfix':'V2.703','name':name,'format':'UTF-8 LF unified diff, forward-slash relative paths; code hunks only',
 'sql':'none','prerequisite':'V2.689 Calendar/personnel runtime and V2.688 schema marker 2688; retain newer approved shared helpers',
 'actual_hosting_compatibility':'UNVERIFIED; copy actual hosting files to staging and require git apply --check for exactly one baseline before upload',
 'patches':patches,
 'target_files':[{'path':f,'sha256_lf':sha(final[f]),'local_raw_sha256':sha((root/f).read_bytes()),'bytes_lf':len(final[f])}for f in files],
 'dependencies_not_included':[{'path':f,'sha256':sha((root/f).read_bytes())}for f in ['helpers/audit_personnel.php','helpers/audit_personnel_schema.php','helpers/personnel_access.php','helpers/audit_branch_catalog.php']],
 'verification':verification
}
(out/(name+'_MANIFEST.json')).write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8',newline='\n')
(work/'delivery.json').write_text(json.dumps({'patches':patches,'verification':verification},indent=2)+'\n',encoding='utf-8')
print(json.dumps({'patches':[{k:p[k]for k in ['filename','bytes','sha256','apply_reverse_verification']}for p in patches],'target_paths':files,'production_verified':False},indent=2))
