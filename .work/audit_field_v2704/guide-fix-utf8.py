from pathlib import Path
p=Path('.work/audit_field_v2704/package.py');s=p.read_text(encoding='utf-8');s=s.encode('cp1252').decode('utf-8')
s=s.replace('import difflib,hashlib,json,subprocess,zipfile,shutil','import difflib,hashlib,json,subprocess,zipfile,shutil,tempfile')
s=s.replace("stage=work/'patch-stage';stage.mkdir(exist_ok=True)","stage=Path(tempfile.mkdtemp(prefix='patch-stage-',dir=work))")
s=s.replace("git -C $stage apply --check $patch\nif ($LASTEXITCODE", "git -C $stage init --quiet\nif ($LASTEXITCODE -ne 0) { throw 'STOP: staging repository setup failed' }\ngit -C $stage config core.autocrlf false\ngit -C $stage apply --check $patch\nif ($LASTEXITCODE",1)
p.write_text(s,encoding='utf-8',newline='\n')
