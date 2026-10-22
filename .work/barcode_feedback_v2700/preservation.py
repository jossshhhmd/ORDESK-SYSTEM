from pathlib import Path
import json,re,hashlib,difflib
root=Path.cwd(); work=root/'.work/barcode_feedback_v2700'; backup=root/'_codex_backups/V2.700_20261022'
files=json.loads((work/'FILES.json').read_text())
for n in files:
 before=(backup/n).read_bytes(); after=(root/n).read_bytes()
 if before.count(b'\r\n') and before.count(b'\n')==before.count(b'\r\n'):
  after=after.replace(b'\r\n',b'\n').replace(b'\n',b'\r\n'); (root/n).write_bytes(after)
 diff=''.join(difflib.unified_diff(before.decode('utf-8').splitlines(True),after.decode('utf-8').splitlines(True),fromfile='before/'+n,tofile='after/'+n))
 (work/(n.replace('/','_')+'.diff')).write_text(diff,encoding='utf-8')
 print(n, 'changed lines',sum(1 for x in diff.splitlines() if x.startswith(('+','-')) and not x.startswith(('+++','---'))))
before=(backup/'helpers/barcode_feedback.php').read_text(); after=(root/'helpers/barcode_feedback.php').read_text()
functions=['bfi_receive_branch','bfi_sync_stock_received','bfi_initialize_received','bfi_retry_request','bfi_review','bfi_receipt_valid','bfi_can_view','bfi_can_submit','bfi_can_review','bfi_actor','bfi_storage','bfi_context','bfi_list','bfi_attention','bfi_missing_status_sql','bfi_sql_text','bfi_pouch_has_feedback']
def body(s,n):
 return re.search(r'^function '+n+r'\([^\n]*\{.*?^}',s,re.M|re.S).group()
checks={n:body(before,n)==body(after,n) for n in functions}; assert all(checks.values()),checks
m=json.loads((Path.home()/'Desktop/PATCH_V2_699_Barcode_Feedback_SQL_Recovery/PATCH_MANIFEST.json').read_text())
checks['unchanged_prior_files']={x['path']:hashlib.sha256((root/x['path']).read_bytes()).hexdigest()==x['sha256'] for x in m['files'] if x['path'] not in files and (root/x['path']).exists()}
assert all(checks['unchanged_prior_files'].values())
(work/'PRESERVATION.json').write_text(json.dumps(checks,indent=2)); print('Preserved',len(functions),'flow/access/SQL functions and unchanged prior dependencies.')
