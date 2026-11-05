<?php
/* V2.777: dedicated daily-only preview; inventory import remains independent. */
require_once __DIR__.'/audit_calendar_daily.php';
function acd_render_import($conn) {
    if(!(ordesk_is_admin()||ordesk_can_manage_audit_personnel()))return;
    echo '<section class="panel"><h2>Import daily activities</h2><p>Read every nonblank DAILY SCHEDULE activity. This adds daily activities without replacing branch inventories, assignments or reports.</p>';
    if(!acd_ready($conn)) { echo '<div class="alert warn">'.acal_h(acd_notice()).'</div></section>';return; }
    if(!ordesk_can_manage_module('AUDIT_CALENDAR')) { echo '<p>Calendar manage access is required to import daily activities.</p></section>';return; }
    echo '<form method="post" enctype="multipart/form-data" data-busy-submit>'.csrf_field().'<input type="hidden" name="action" value="daily_upload"><div class="form-group"><label for="acd-file">Daily calendar workbook (.xlsx)</label><input id="acd-file" type="file" name="daily_file" accept=".xlsx" required></div><button class="btn btn-primary" type="submit">Read daily activities</button></form>';
    $id=(int)($_GET['daily_batch']??0);$batch=$id?acd_get_batch($conn,$id,true):null;
    if($id&&!$batch)echo '<p role="status">Daily import not found.</p>';
    if($batch) {
        $summary=$batch['summary'];$rows=$batch['rows'];$staff=[];foreach($rows as $row)$staff[$row['staff_key']]=$row['staff_name'];
        echo '<h3>Daily preview #'.(int)$batch['id'].' — '.acal_h($batch['status']).'</h3><p>'.acal_h($batch['original_name']).' · '.number_format(count($rows)).' valid nonblank activities · '.count($staff).' source staff · Months: '.acal_h(implode(', ',$summary['months']??[])).'</p>';
        foreach(['errors'=>'Invalid cells / structure (commit blocked)','warnings'=>'Warnings'] as $key=>$heading)if(!empty($summary[$key])) {
            echo '<div class="alert warn"><strong>'.acal_h($heading).' ('.count($summary[$key]).')</strong><ul>';
            foreach(array_slice($summary[$key],0,30) as $message)echo '<li>'.acal_h($message).'</li>';
            echo '</ul>'.(count($summary[$key])>30?'<p>Showing the first 30 messages. Correct the workbook and preview again.</p>':'').'</div>';
        }
        if($batch['status']==='PREVIEW') {
            $directory=aper_query($conn,'SELECT id,employee_code,full_name,status FROM audit_directory ORDER BY full_name,id');
            $candidateNames=[];foreach($directory as $person)$candidateNames[acd_staff_key($person['full_name'])][]=$person;
            $proposed=[];foreach($rows as $row) { $row['employee_id']=null;$proposed[]=$row; }
            $classification=acd_classify($conn,$proposed);$unresolved=0;
            foreach($staff as $key=>$name)if(count($candidateNames[$key]??[])!==1)$unresolved++;
            echo '<p>Before confirmed mappings: '.count($classification['insert']).' new, '.$classification['skipped'].' identical, '.count($classification['conflicts']).' identity/text conflicts; '.$unresolved.' staff without a unique exact full-name candidate. Counts are checked again with your confirmed mappings; no existing identity is silently changed.</p>';
            if($classification['conflicts']) { echo '<ul>';foreach(array_slice($classification['conflicts'],0,10) as $message)echo '<li>'.acal_h($message).'</li>';echo '</ul>'; }
            echo '<form method="post" data-busy-submit>'.csrf_field().'<input type="hidden" name="action" value="daily_commit"><input type="hidden" name="daily_batch_id" value="'.(int)$batch['id'].'"><h3>Confirm Directory identities</h3><p>Select each verified person explicitly. Exact full-name candidates are suggestions only; historical staff may remain unresolved with your acknowledgement. No account or Directory link will be changed.</p><div class="table-wrap"><table class="table" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th>Original workbook label</th><th>Exact full-name candidate</th><th>Confirmed Directory employee</th></tr></thead><tbody>';
            foreach($staff as $key=>$name) {
                $candidates=$candidateNames[$key]??[];$candidate=count($candidates)===1?$candidates[0]:null;
                echo '<tr><td>'.acal_h($name).'</td><td>'.($candidate?acal_h($candidate['full_name'].' · ID '.$candidate['id'].' · '.$candidate['status']):'Unresolved / ambiguous').'</td><td><label class="meta" for="acd-map-'.acal_h($key).'">Confirmed employee for '.acal_h($name).'</label><select id="acd-map-'.acal_h($key).'" name="mappings['.acal_h($key).']"><option value="">Unresolved — no employee mapping</option>';
                foreach($directory as $person)echo '<option value="'.(int)$person['id'].'">'.acal_h($person['full_name'].' · '.$person['employee_code'].' · ID '.$person['id'].' · '.$person['status']).'</option>';
                echo '</select></td></tr>';
            }
            echo '</tbody></table></div><label><input type="checkbox" style="width:auto;min-height:0" name="ack_unresolved" value="1"> I acknowledge any unresolved historical staff. Their activities remain coordinator-visible only.</label><p><button type="submit" class="btn btn-success"'.(!empty($summary['errors'])?' disabled':'').'>Commit daily activities</button></p></form>';
            echo '<form method="post">'.csrf_field().'<input type="hidden" name="action" value="daily_discard"><input type="hidden" name="daily_batch_id" value="'.(int)$batch['id'].'"><button class="btn btn-light" type="submit">Discard daily preview</button></form>';
        } else echo '<p>Inserted: '.(int)($summary['inserted']??0).' · Skipped identical: '.(int)($summary['skipped']??0).'</p>';
        echo '<h3>Source activities — first '.min(40,count($rows)).' of '.count($rows).'</h3><div class="table-wrap"><table class="table" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th>Date</th><th>Original staff</th><th>Activity</th><th>Source</th></tr></thead><tbody>';
        foreach(array_slice($rows,0,40) as $row)echo '<tr><td>'.acal_h($row['activity_date']).'</td><td>'.acal_h($row['staff_name']).'</td><td style="white-space:pre-wrap">'.acal_h($row['activity_text']).'</td><td>'.acal_h($row['source_sheet'].'!'.$row['source_cell']).'</td></tr>';
        echo '</tbody></table></div>';
    }
    $history=aper_query($conn,'SELECT id,original_name,status,created_at,summary_json FROM audit_cal_daily_batches ORDER BY id DESC LIMIT 12');
    if($history) {
        echo '<h3>Daily import history — latest '.count($history).'</h3><div class="table-wrap"><table class="table" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th>Batch / workbook</th><th>Status / created</th><th>Actions</th></tr></thead><tbody>';
        foreach($history as $item) {
            echo '<tr><td>#'.(int)$item['id'].' '.acal_h($item['original_name']).'</td><td>'.acal_h($item['status'].' · '.$item['created_at']).'</td><td><a class="btn btn-light btn-sm" href="audit_calendar.php?view=import&amp;daily_batch='.(int)$item['id'].'">Review daily import</a>';
            if($item['status']==='COMMITTED')echo '<form method="post">'.csrf_field().'<input type="hidden" name="action" value="daily_undo"><input type="hidden" name="daily_batch_id" value="'.(int)$item['id'].'"><label for="acd-undo-'.(int)$item['id'].'">Undo only rows inserted by this daily batch: type UNDO DAILY IMPORT</label><input id="acd-undo-'.(int)$item['id'].'" name="undo_confirmation" required autocomplete="off"><button class="btn btn-danger btn-sm" type="submit">Undo daily import</button></form>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}
