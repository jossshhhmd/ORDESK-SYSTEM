from pathlib import Path
import difflib
r=Path.cwd(); files=(r/'.work/barcode_feedback_v2699/FILES.txt').read_text(encoding='utf-8-sig').splitlines()
for name in files:
 before=(r/'_codex_backups/V2.699_20261022'/name).read_text(encoding='utf-8').splitlines(True); after=(r/name).read_text(encoding='utf-8').splitlines(True)
 d=''.join(difflib.unified_diff(before,after,fromfile='before/'+name,tofile=name)); (r/'.work/barcode_feedback_v2699'/ (name.replace('/','_')+'.diff')).write_text(d,encoding='utf-8')
print((r/'.work/barcode_feedback_v2699/helpers_barcode_feedback.php.diff').read_text(encoding='utf-8'))
