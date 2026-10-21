from pathlib import Path
import json,hashlib
R=Path.cwd();W=R/'.work/directory_v2695';old=R/'.work/directory_v2694'
for f in ['audit_directory.php','assets/audit_directory.css']:
 p=R/f;p.write_text(p.read_text(encoding='utf-8-sig'),encoding='utf-8')
s=(old/'setup.php').read_text(encoding='utf-8-sig').replace('v2694','v2695')
start=s.index("$sql=file_get_contents(");end=s.index('adir_ensure_schema',start);s=s[:start]+s[end:]
s=s.replace('SQL initial and rerun passed.', 'Current schema cloned; no migration run.')
s=s.replace('echo "Scratch schema ready;', '''foreach([['0002','Zeta Code Two'],['2','Alpha Code Two'],['10','Beta Code Ten'],['100','Gamma Code Hundred'],['9999999999999999999999999999999999999999','Largest Code'],['A2','Nonnumeric A Two'],['A10','Nonnumeric A Ten']]as [$code,$name]){
 $c=adir_clean_record(['employee_code'=>$code,'full_name'=>$name,'status'=>'ACTIVE','position'=>'','date_hired'=>'2020-01-01','present_address'=>str_repeat('Long Address ',25),'permanent_address'=>'Permanent Address Complete','personal_email'=>'long.synthetic.personnel.email@example.invalid','company_email'=>'company.synthetic@example.invalid','birth_date'=>'1990-01-01']);adir_insert($conn,$c['data'],'MANUAL',adir_actor());
}
aper_query($conn,"INSERT INTO audit_directory(employee_code,full_name,status,position,date_hired,transfer_date) VALUES('INVALID','Invalid event order','TRANSFER','Audit Specialist','2024-01-01','2023-01-01')");
echo "Scratch schema ready;''')
(W/'setup.php').write_text(s,encoding='utf-8')
s=(old/'router.php').read_text(encoding='utf-8-sig');(W/'router.php').write_text(s,encoding='utf-8')
s=(old/'finish.php').read_text(encoding='utf-8-sig').replace('v2694','v2695')
s=s.replace("$columns=array_values(array_diff($columns,['transfer_date']));",'')
s=s.replace("'local_additive_schema_only'=>'audit_directory.transfer_date DATE NULL; no event backfill'","'schema_changed'=>false")
(W/'finish.php').write_text(s,encoding='utf-8')
baseline=json.loads(Path('C:/Users/John Joshua/Desktop/PATCH_V2_694_Audit_Directory_Filters_Tenure/BASELINE.json').read_text(encoding='utf-8-sig'))
checks=[]
manifest=json.loads(Path('C:/Users/John Joshua/Desktop/PATCH_V2_694_Audit_Directory_Filters_Tenure/PATCH_MANIFEST.json').read_text(encoding='utf-8-sig'))
expected={x['path']:x['sha256']for x in manifest['files']}
B=R/'_codex_backups/V2.695_20261021'
for item in baseline['required_dependencies']:
 p=(B/item['path'])if(B/item['path']).exists()else R/item['path'];actual=hashlib.sha256(p.read_bytes()).hexdigest()
 checks.append({'path':item['path'],'sha256':actual,'matches_installed_baseline':actual==expected.get(item['path'],item['installed_before_patch_sha256'])})
for item in manifest['files']:
 if not item['path'].endswith(('.php','.css')):continue
 p=(B/item['path'])if(B/item['path']).exists()else R/item['path']
 checks.append({'path':item['path'],'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'matches_v2694':hashlib.sha256(p.read_bytes()).hexdigest()==item['sha256']})
assert all(x.get('matches_installed_baseline',x.get('matches_v2694'))for x in checks),[x for x in checks if not x.get('matches_installed_baseline',x.get('matches_v2694'))]
(W/'baseline.json').write_text(json.dumps({'local_baseline':'V2.694 personnel runtime, schema 2688 plus existing Transfer Date','last_confirmed_live':'V2.683 per actual NEXT.md; hosting not inspected','checks':checks,'proven_missing_dependencies':[],'unchanged_dependencies_resent':[]},indent=2),encoding='utf-8')
print('Baseline matched:',len(checks),'files; isolated setup prepared.')
