from pathlib import Path
import tempfile,json,re,shutil
root=Path.cwd();w=root/'.work/audit_field_v2704';d=Path.home()/'Desktop/Codex/PATCH_V2_704_Audit_Field_Operations_Mobile';m=json.loads((d/'BASELINE_AND_MANIFEST.json').read_text(encoding='utf-8'))
stage=Path(tempfile.mkdtemp(prefix='readme-stage-',dir=w))
for e in m['paths']:
 if e['change']=='modified':
  p=stage/e['path'];p.parent.mkdir(exist_ok=True,parents=True);shutil.copyfile(root/'_codex_backups/V2.704_20261023'/e['path'],p)
for e in m['unchanged_prerequisites_not_bundled']:
 p=stage/e['path'];p.parent.mkdir(exist_ok=True,parents=True);shutil.copyfile(root/e['path'],p)
readme=(d/'README_FILIPINO.md').read_text(encoding='utf-8');assert '\u00e2\u0080' not in readme
code=re.search(r'```powershell\n(.*?)\n```',readme,re.S)[1]
code=code.replace("$stage = 'C:\\ORDESK-LIVE-STAGING-V2704'","$stage = '"+str(stage)+"'")
code+="\nWrite-Output 'README_LITERAL_COMMANDS_PASS'\n"
(w/'verify-readme.ps1').write_text(code,encoding='utf-8-sig')
