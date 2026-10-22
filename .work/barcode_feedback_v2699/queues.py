from pathlib import Path
p=Path('sidebar.php'); s=p.read_text(encoding='utf-8'); a=s.index('    // V2.697: installation tasks'); b=s.index('\n    if (sb_table_exists($conn, "stock_reimbursements"))',a)
s=s[:a]+'''    // V2.699: unknown feedback counts never imply zero; recovery obligations share list SQL.
    if (ordesk_can_manage_module('STOCK_REQUESTS') && ($sb_is_admin || $sb_is_sm || ($sb_is_branch && $sb_branch!==''))) {
        require_once __DIR__.'/helpers/barcode_feedback.php';
        $feedbackAttention=bfi_attention($conn,$sb_is_admin || $sb_is_sm,$sb_branch,true);
        if($feedbackAttention===null) $sb_feedback_count_unknown=true;
        else $sb_stock_request_pending_count+=$feedbackAttention;
    }
''' + s[b:]
s=s.replace('$sb_stock_request_badge = sb_badge($sb_stock_request_pending_count);', '''$sb_stock_request_badge = !empty($sb_feedback_count_unknown)
    ? '<span class="nav-badge nav-warning-badge" title="Installation feedback count unavailable" aria-label="Installation feedback count unavailable">!</span>'
    : sb_badge($sb_stock_request_pending_count);''')
p.write_text(s,encoding='utf-8',newline='\r\n')
p=Path('helpers/live_notifications.php'); s=p.read_text(encoding='utf-8'); a=s.index('        /* V2.697: separate installation queue'); b=s.index('\n        /* OFFICE SUPPLY REQUESTS */',a)
s=s[:a]+'''        /* V2.699: shared feedback scope includes durable missing-task recovery. */
        if (ordesk_can_access_module('STOCK_REQUESTS') && ($ctx['is_stock'] || $isAdmin || ($ctx['is_branch'] && $branch!==''))) {
            require_once __DIR__.'/barcode_feedback.php';
            $feedbackRows=bfi_attention($conn,$ctx['is_stock'] || $isAdmin,$branch);
            foreach($feedbackRows??[] as $r) {
                $missing=empty($r['feedback_task_id']);
                $review=$r['status']==='FOR_REVIEW'; $complete=$r['status']==='COMPLETED'; $manage=ordesk_can_manage_module('STOCK_REQUESTS');
                $title=$missing?'Barcode feedback needs attention':($review?'Installation feedback for review':($r['status']==='NEEDS_UPDATE'?'Installation feedback needs an update':'Barcode installation feedback required'));
                $message=$missing?$r['request_no'].' - '.bfi_label($r['status']).'. Open this request.':$r['request_no'].' - '.(int)$r['verified_qty'].' of '.(int)$r['sent_qty'].' verified.';
                ordesk_live_add($items,'STOCKREQ',$r['request_id'],$r['request_no'],$missing?'BARCODE_FEEDBACK_RECOVERY':'BARCODE_INSTALLATION',$r['status'],$title,$message,'stock_requests.php?mode=barcode&barcode_id='.(int)$r['request_id'].'#installation-feedback',!$manage?'View Feedback':($missing?'Open Request':($review?'Review Feedback':'Update Feedback')),96,$r['updated_at'],$manage,$missing?'BARCODE_FEEDBACK_RECOVERY':'BARCODE_FEEDBACK:'.$r['version']);
            }
        }
''' + s[b:]
# Preserve completed feedback notifications and their exact existing event identity separately below.
insert='''        if (ordesk_can_access_module('STOCK_REQUESTS') && $ctx['is_branch'] && $branch!=='') {
            require_once __DIR__.'/barcode_feedback.php';
            $completed=bfi_tasks_readable($conn)?bfi_optional_rows($conn,"SELECT f.*,br.request_no FROM barcode_feedback f JOIN barcode_requests br ON br.id=f.request_id WHERE f.branch=? AND br.branch=? AND f.status='COMPLETED' AND f.updated_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY f.updated_at DESC LIMIT 70",'ss',$branch,$branch):null;
            foreach($completed??[] as $r) ordesk_live_add($items,'STOCKREQ',$r['request_id'],$r['request_no'],'BARCODE_INSTALLATION',$r['status'],'Barcode installation completed',$r['request_no'].' - '.(int)$r['verified_qty'].' of '.(int)$r['sent_qty'].' verified.','stock_requests.php?mode=barcode&barcode_id='.(int)$r['request_id'].'#installation-feedback','View Feedback',40,$r['updated_at'],false,'BARCODE_FEEDBACK:'.$r['version']);
        }
'''
s=s.replace('        /* OFFICE SUPPLY REQUESTS */',insert+'\n        /* OFFICE SUPPLY REQUESTS */',1)
needle='"barcode_feedback" => ["request_id","status","version","verified_qty","latest_submission_id","updated_at"]'
s=s.replace(needle,needle+', "barcode_feedback_activation" => ["id","receipt_floor"], "pouch_receipts" => ["id","pouch_id","received_at","verification_note"], "pouches" => ["id","status","target_branch","archived_status"], "pouch_dispatch_items" => ["id","pouch_id","pouch_item_id","linked_request_no","quantity"], "pouch_items" => ["id","pouch_id","barcode_request_id","quantity"]')
p.write_text(s,encoding='utf-8',newline='\r\n')
