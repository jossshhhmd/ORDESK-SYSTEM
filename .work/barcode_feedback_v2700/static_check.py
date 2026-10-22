from pathlib import Path
import json,re,hashlib
root=Path.cwd(); w=root/'.work/barcode_feedback_v2700'; v=(root/'helpers/barcode_feedback_view.php').read_text(encoding='utf-8'); h=(root/'helpers/barcode_feedback.php').read_text(encoding='utf-8'); js=(root/'assets/barcode_feedback.js').read_text(encoding='utf-8'); c=(root/'stock_requests.php').read_text(encoding='utf-8')
checks={
'existing_multipart_field': 'enctype="multipart/form-data"' in v and 'name="installation_photos[]"' in v and 'multiple aria-describedby' in v,
'recovery_ready_guard': "if($feedbackReady && $selectedBarcode['status']==='RECEIVED' && $missingState==='AWAITING_FEEDBACK'" in v,
'no_endless_retry_copy': 'Retry Feedback' not in v and 'Please retry later' not in v,
'no_duplicate_history_errors': 'Submission and review history is temporarily unavailable.' not in v and 'Installation photos are temporarily unavailable.' not in v and 'Review information is temporarily unavailable.' not in v,
'preview_controls_connected':all(s in v and s in js for s in ['data-bfi-previews','data-bfi-photo-summary']),
'positive_quantity_photos_preserved':"if ($qty>0 && !$photos)" in h,
'central_validation_kept':'ordesk_validate_uploaded_file($tmp,$name,$size,$error' in h and "move_uploaded_file($tmp,$path)" in h,
'ownership_and_csrf_gates':c.index('ordesk_require_login();')<c.index('http_response_code(413);')<c.index('require_csrf_for_post();')<c.index('// POST actions'),
'asset_cache_sentinel':all(x in c for x in ['barcode_feedback.css?v=2.700','barcode_feedback.js?v=2.700']) and '<!-- patch-v2.700 -->' in v,
'original_attachment_unchanged': 'Branch Attachment' in c,
'css_braces_balanced':(root/'assets/barcode_feedback.css').read_text(encoding='utf-8').count('{')==(root/'assets/barcode_feedback.css').read_text(encoding='utf-8').count('}')}
assert all(checks.values()),checks
(w/'STATIC_CHECK.json').write_text(json.dumps(checks,indent=2)); print('PASS:',len(checks),'static form/gate/cache/preview/storage validation checks (no application/browser execution).')
