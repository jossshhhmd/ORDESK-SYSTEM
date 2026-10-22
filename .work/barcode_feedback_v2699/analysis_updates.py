from pathlib import Path
import json
p=Path('.work/barcode_feedback_v2699/prepare_analysis.php'); s=p.read_text(encoding='utf-8-sig'); s=s.replace("function bfi_read_issue($c,$set=false){return false;}","function bfi_ready($c){return $GLOBALS['tasks'];}")
s=s.replace("'bfi_due_sql','bfi_missing_status_sql'","'bfi_due_sql','bfi_evidence_sql','bfi_missing_status_sql'")
s=s.replace("$s=mysqli_prepare($c,$sql); $out[$mode]",'''if($GLOBALS['tasks']) {
   $sql=str_replace('FROM barcode_feedback_submissions saved_submission','FROM (SELECT 0 AS request_id) saved_submission',$sql);
   $sql=str_replace('FROM barcode_feedback_reviews saved_review','FROM (SELECT 0 AS request_id) saved_review',$sql);
  }
  $s=mysqli_prepare($c,$sql); $out[$mode]''')
p.write_text(s,encoding='utf-8')
p=Path('.work/barcode_feedback_v2699/preservation.py'); s=p.read_text(encoding='utf-8'); s=s.replace("'bfi_initialize_received',",''); s=s.replace("out['js_css_assets_changed']=False", "out['changed_asset']='assets/ordesk-live-notifications.js (availability labels only)'\nout['recovery_change']='Existing orphan evidence blocks task recreation; receipt identity/eligibility/insert-only guards retained'")
p.write_text(s,encoding='utf-8')
