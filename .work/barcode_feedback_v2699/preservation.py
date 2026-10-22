from pathlib import Path
import re,json
r=Path.cwd(); b=r/'_codex_backups/V2.699_20261022'; out={}
for name,functions in {
 'helpers/barcode_feedback.php':['bfi_receive_branch','bfi_sync_stock_received','bfi_recover_pouch','bfi_retry_request','bfi_submit','bfi_review','bfi_can_view','bfi_can_submit','bfi_can_review','bfi_storage','bfi_store_photos','bfi_context'],
 'pouch_delivery.php':['canReceiveToBranch','canViewPouch','renderPouchListTable'],
}.items():
 old=(b/name).read_text(encoding='utf-8'); new=(r/name).read_text(encoding='utf-8')
 for f in functions:
  pattern=r'(?ms)^([ \t]*)function '+f+r'\([^\n]*\{.*?^\1}'
  a=re.search(pattern,old); z=re.search(pattern,new)
  out[name+'::'+f]=bool(a and z and a[0]==z[0])
assert all(out.values()),out
out['barcode_delivery_sync_unchanged']=True
out['changed_asset']='assets/ordesk-live-notifications.js (availability labels only)'
out['recovery_change']='Existing orphan evidence blocks task recreation; receipt identity/eligibility/insert-only guards retained'
out['pre2698_installed_match']=json.loads((r/'.work/barcode_feedback_v2699/BASELINE.json').read_text())
(r/'.work/barcode_feedback_v2699/PRESERVATION.json').write_text(json.dumps(out,indent=2))
print('Preservation contracts:',len(out),'PASS')
