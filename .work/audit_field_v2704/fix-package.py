from pathlib import Path
p=Path('.work/audit_field_v2704/package.py');s=p.read_text(encoding='utf-8-sig');s=s.replace("patch_path=delivery/name;patch_path.write_text", "subprocess.run(['git','init','--quiet',str(stage)],check=True)\npatch_path=delivery/name;patch_path.write_text");p.write_text(s,encoding='utf-8',newline='\n')
