from pathlib import Path
import difflib
R=Path.cwd();p=R/'audit_directory.php';s=p.read_text(encoding='utf-8-sig')
for character in ['·','–','—']:s=s.replace(character.encode('utf-8').decode('cp1252'),character)
p.write_text(s,encoding='utf-8')
before=(R/'_codex_backups/V2.695_20261021/audit_directory.php').read_text(encoding='utf-8-sig')
after=p.read_text(encoding='utf-8');diff=list(difflib.unified_diff(before.splitlines(),after.splitlines(),fromfile='before/audit_directory.php',tofile='after/audit_directory.php',lineterm=''))
(R/'.work/directory_v2695/review_audit_directory.php.diff').write_text('\n'.join(diff),encoding='utf-8')
assert after[after.index("<?php else: /* import */ ?>"):after.index('<script src="assets/dorm.js')]==before[before.index("<?php else: /* import */ ?>"):before.index('<script src="assets/dorm.js')]
assert not any(char.encode('utf-8').decode('cp1252')in after for char in ['·','–','—'])
print('UTF-8 verified; import section byte-equivalent text; no BOM.')
