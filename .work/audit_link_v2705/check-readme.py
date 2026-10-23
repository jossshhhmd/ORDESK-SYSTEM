from pathlib import Path
import json,shutil,tempfile,subprocess
root=Path.cwd();work=root/'.work/audit_link_v2705';folder=Path.home()/'Desktop/Codex/PATCH_V2_705_Audit_Account_Linking_Hotfix';m=json.loads((folder/'BASELINE_AND_MANIFEST.json').read_text())
stage=Path(tempfile.mkdtemp(prefix='readme-stage-',dir=work));backup=root/'_codex_backups/V2.705_20261023'
for e in m['paths']:
 if e['change']=='modified':
  p=stage/e['path'];p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(backup/e['path'],p)
for e in m['unchanged_prerequisites_not_bundled']:
 p=stage/e['path'];p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/e['path'],p)
readme=(folder/'README_FILIPINO.md').read_text();script=readme.split('```powershell\n',1)[1].split('```',1)[0]
script=script.replace("$stage = 'C:\\ORDESK-LIVE-STAGING-V2705'","$stage = '"+str(stage)+"'")
p=work/'verify-readme.ps1';p.write_text("$ErrorActionPreference='Stop'\n"+script,encoding='utf-8-sig')
r=subprocess.run(['powershell','-NoProfile','-File',str(p)],capture_output=True,text=True)
if r.returncode:raise RuntimeError(r.stdout+r.stderr)
print('Literal README staging/hash/dry-run/apply/final-hash commands: PASS')
