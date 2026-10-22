from pathlib import Path
p=Path('helpers/barcode_feedback_view.php'); s=p.read_text(encoding='utf-8'); needle="barcode_h($submission['decision']==='APPROVE'?'Approved':($submission['decision']==='REQUEST_UPDATE'?'Update Requested':'For Review'))"; assert needle in s; s=s.replace(needle,"barcode_h($reviews===null?'Review Unavailable':($submission['decision']==='APPROVE'?'Approved':($submission['decision']==='REQUEST_UPDATE'?'Update Requested':'For Review')))"); p.write_text(s,encoding='utf-8',newline='\r\n')
p=Path('helpers/barcode_feedback.php'); s=p.read_text(encoding='utf-8'); a=s.index('function bfi_read_issue('); b=s.index('function bfi_rows(',a); s=s[:a]+s[b:]; s=s.replace('bfi_read_issue($conn,true); ','').replace('        bfi_read_issue($conn,true);\n',''); p.write_text(s,encoding='utf-8',newline='\r\n')
p=Path('pouch_delivery.php'); s=p.read_text(encoding='utf-8'); needle='    <?php if (!empty($receiptError)): ?>'; assert needle in s; s=s.replace(needle,'''    <?php if (pouchIsStockTeam() && (!bfi_tasks_readable($conn) || !bfi_receipts_readable($conn))): ?>
        <p class="hint" role="status">Permanent deletion is unavailable while feedback retention cannot be confirmed.</p>
    <?php endif; ?>

'''+needle,1); p.write_text(s,encoding='utf-8',newline='\r\n')
p=Path('.work/barcode_feedback_v2699/preservation.py'); s=p.read_text(encoding='utf-8-sig'); s=s.replace("r'(?ms)^function '+f+r'\\([^\\n]*\\{.*?^}'", "r'(?ms)^([ \\t]*)function '+f+r'\\([^\\n]*\\{.*?^\\1}'"); p.write_text(s,encoding='utf-8')
