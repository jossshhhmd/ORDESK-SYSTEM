from pathlib import Path
p=Path('.work/audit_field_v2704/package.py');s=p.read_text();s=s.replace("subprocess.run(['git','init','--quiet',str(stage)],check=True)","subprocess.run(['git','init','--quiet',str(stage)],check=True)\nsubprocess.run(['git','-C',str(stage),'config','core.autocrlf','false'],check=True)")
s=s.replace("assert sha(p.read_bytes())==e['before_lf_sha256']","assert sha(normal(p.read_bytes()))==e['before_lf_sha256']")
p.write_text(s,encoding='utf-8',newline='\n')
