<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.777: dedicated daily-only preview; inventory import remains independent.
   V2.867: 4-step flow (Choose file, Review, Match staff, Confirm); JS lives in assets/audit_calendar.js under [data-acd-import]. */
require_once __DIR__.'/audit_calendar_daily.php';
function acd_render_import($conn) {
    if(!(ordesk_is_admin()||adir_can_manage()))return;
    echo '<section class="panel acd-import" data-acd-import aria-labelledby="acd-title"><h2 id="acd-title">Import daily activities</h2><p class="meta">Adds daily activities. Branch inventories, assignments and reports stay as they are.</p>';
    if(!acd_ready($conn)) { echo '<div class="alert warn" role="alert">'.acal_h(acd_notice()).'</div></section>';return; }
    if(!ordesk_can_manage_module(fcal_profile()['module'])) { echo '<p role="status">Calendar manage access is required to import daily activities.</p></section>';return; }
    $id=(int)($_GET['daily_batch']??0);$batch=$id?acd_get_batch($conn,$id,true):null;
    $preview=$batch&&$batch['status']==='PREVIEW';
    $current=!$batch?1:($preview?2:4);
    $names=[1=>'Choose file',2=>'Review',3=>'Match staff',4=>'Confirm'];
    echo '<ol class="acal-steps" aria-label="Import steps">';
    foreach($names as $n=>$label) {
        $state=$n<$current||($batch&&!$preview)?'done':($n===$current?'current':'');
        echo '<li class="'.$state.'"'.($n===$current?' aria-current="step"':'').'><span class="acal-step-no" aria-hidden="true">'.$n.'</span>'.acal_h($label).'</li>';
    }
    echo '</ol><p class="acal-steps-mobile" aria-hidden="true">Step '.$current.' of 4 · '.acal_h($names[$current]).'</p>';

    $upload='<form method="post" enctype="multipart/form-data" data-busy-submit class="acd-upload">'.csrf_field().'<input type="hidden" name="action" value="daily_upload">'
        .'<label class="acal-drop" for="acd-file"><span class="acal-drop-title">Drop the daily workbook here</span><span class="acal-drop-sub">or press to choose a file (.xlsx)</span>'
        .'<input id="acd-file" type="file" name="daily_file" accept=".xlsx" required><span class="acal-drop-name" data-drop-name aria-live="polite">No file chosen</span></label>'
        .'<button class="btn btn-primary" type="submit">Read activities</button></form>';
    if($batch) echo '<details class="acd-step"><summary>Choose a different file</summary>'.$upload.'</details>';
    else echo '<div class="acd-step" id="acd-step-1"><h3>1. Choose file</h3>'.$upload.'</div>';
    if($id&&!$batch)echo '<p class="alert warn" role="status">Daily import not found. Choose the file again.</p>';

    if($batch) {
        $summary=$batch['summary'];$rows=$batch['rows'];$staff=[];foreach($rows as $row)$staff[$row['staff_key']]=$row['staff_name'];
        $errors=$summary['errors']??[];$warnings=$summary['warnings']??[];$months=$summary['months']??[];
        echo '<div class="acd-step" id="acd-step-2"><h3>2. Review</h3><p class="meta">#'.(int)$batch['id'].' · '.acal_h($batch['original_name']).' · '.acal_h($batch['status']).'</p>';
        $tiles=['Activities'=>count($rows),'Staff labels'=>count($staff),'Months'=>count($months),'Errors'=>count($errors),'Warnings'=>count($warnings)];
        if($preview) {
            $directory=aper_query($conn,'SELECT id,employee_code,full_name,status FROM '.adir_t('directory').' ORDER BY full_name,id');
            $candidateNames=[];foreach($directory as $person)$candidateNames[acd_staff_key($person['full_name'])][]=$person;
            $proposed=[];foreach($rows as $row) { $row['employee_id']=null;$proposed[]=$row; }
            $classification=acd_classify($conn,$proposed);
            $tiles+=['New (added)'=>count($classification['insert']),'Changed (overwritten)'=>count($classification['update']),'Already the same'=>$classification['skipped'],'Corrected in system (kept)'=>$classification['protected'],'In system, not in file (kept)'=>count($classification['missing']),'Conflicts'=>count($classification['conflicts'])];
        }
        echo '<dl class="acal-tiles">';
        foreach($tiles as $label=>$value)echo '<div class="acal-tile'.(($label==='Errors'||$label==='Conflicts')&&$value?' bad':($label==='Warnings'&&$value?' warn':'')).'"><dt>'.acal_h($label).'</dt><dd>'.number_format((int)$value).'</dd></div>';
        echo '</dl>';
        if($months)echo '<p class="meta">Months: '.acal_h(implode(', ',$months)).'</p>';
        foreach(['errors'=>['Errors (commit blocked)',true],'warnings'=>['Warnings',false]] as $key=>[$heading,$open])if(!empty($summary[$key])) {
            echo '<details class="acd-msgs '.($key==='errors'?'bad':'warn').'"'.($open?' open':'').'><summary>'.acal_h($heading).' ('.count($summary[$key]).')</summary><ul>';
            foreach(array_slice($summary[$key],0,30) as $message)echo '<li>'.acal_h($message).'</li>';
            echo '</ul>'.(count($summary[$key])>30?'<p class="meta">First 30 shown. Fix the workbook and read it again.</p>':'').'</details>';
        }
        if($preview&&$classification['missing'])echo '<details class="acd-msgs"><summary>In the system but not in the file ('.count($classification['missing']).(count($classification['missing'])>=60?'+':'').') - not deleted</summary><p class="meta">'.acal_h(implode('; ',$classification['missing'])).'</p></details>';
        if($preview)echo '<p class="meta">Merge import: new activities are added, changed ones are overwritten, nothing is deleted. Undo puts the old text back.</p>';
        if($preview&&$classification['conflicts']) { echo '<details class="acd-msgs warn"><summary>Conflicts ('.count($classification['conflicts']).')</summary><ul>';foreach(array_slice($classification['conflicts'],0,10) as $message)echo '<li>'.acal_h($message).'</li>';echo '</ul></details>'; }
        echo '<details class="acd-msgs"><summary>Source activities (first '.min(40,count($rows)).' of '.count($rows).')</summary><div class="table-wrap"><table class="table" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th scope="col">Date</th><th scope="col">Workbook staff</th><th scope="col">Activity</th><th scope="col">Cell</th></tr></thead><tbody>';
        foreach(array_slice($rows,0,40) as $row)echo '<tr><td>'.acal_h($row['activity_date']).'</td><td>'.acal_h($row['staff_name']).'</td><td style="white-space:pre-wrap">'.acal_h($row['activity_text']).'</td><td>'.acal_h($row['source_sheet'].'!'.$row['source_cell']).'</td></tr>';
        if(!$rows)echo '<tr><td colspan="4">No activities were found in this workbook.</td></tr>';
        echo '</tbody></table></div></details></div>';

        if($preview) {
            $suggested=0;
            echo '<form method="post" data-busy-submit class="acd-commit">'.csrf_field().'<input type="hidden" name="action" value="daily_commit"><input type="hidden" name="daily_batch_id" value="'.(int)$batch['id'].'">';
            echo '<div class="acd-step" id="acd-step-3"><h3>3. Match staff</h3><p class="meta">Pick the Directory employee for each workbook label. Suggestions are exact full-name matches; nothing is linked until you commit.</p>';
            echo '<div class="acd-match-tools"><label class="acd-filter"><span class="sr-only">Filter staff labels</span><input type="search" data-acd-filter placeholder="Filter staff" autocomplete="off"></label><span class="acd-count" data-acd-count aria-live="polite">0 of '.count($staff).' matched</span><button type="button" class="btn btn-light btn-sm" data-acd-accept>Accept all suggestions</button></div>';
            echo '<div class="table-wrap"><table class="table acd-match" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th scope="col">Workbook label</th><th scope="col">Suggestion</th><th scope="col">Directory employee</th></tr></thead><tbody>';
            foreach($staff as $key=>$name) {
                $candidates=$candidateNames[$key]??[];$candidate=count($candidates)===1?$candidates[0]:null;if($candidate)$suggested++;
                echo '<tr data-acd-row data-search="'.acal_h(strtolower($name)).'"><td data-label="Workbook label"><strong>'.acal_h($name).'</strong></td><td data-label="Suggestion">'.($candidate?acal_h($candidate['full_name'].' · ID '.$candidate['id'].' · '.$candidate['status']):'<span class="meta">No unique match</span>').'</td><td data-label="Directory employee"><label class="sr-only" for="acd-map-'.acal_h($key).'">Directory employee for '.acal_h($name).'</label><select id="acd-map-'.acal_h($key).'" name="mappings['.acal_h($key).']"'.($candidate?' data-suggest="'.(int)$candidate['id'].'"':'').'><option value="">Unresolved (no employee)</option>';
                foreach($directory as $person)echo '<option value="'.(int)$person['id'].'">'.acal_h($person['full_name'].' · '.$person['employee_code'].' · ID '.$person['id'].' · '.$person['status']).'</option>';
                echo '</select></td></tr>';
            }
            if(!$staff)echo '<tr><td colspan="3">No staff labels to match.</td></tr>';
            echo '</tbody></table></div><p class="meta" data-acd-none hidden role="status">No staff label matches this filter.</p>';
            if(!$suggested)echo '<p class="meta">No exact-name suggestions. Pick each employee by hand.</p>';
            echo '</div><div class="acd-step" id="acd-step-4"><h3>4. Confirm</h3>';
            echo '<p class="alert warn" data-acd-unres role="status" hidden></p>';
            echo '<label class="acd-ack" data-acd-ack><input type="checkbox" name="ack_unresolved" value="1"> Keep unresolved staff as is. Their activities stay visible to coordinators only.</label>';
            echo '<p class="meta">Counts are checked again when you commit. No existing identity is changed.</p>';
            if($errors)echo '<p class="alert error" role="alert">Fix the errors in the workbook and read it again before committing.</p>';
            echo '<div class="acd-actions"><button type="submit" class="btn btn-success"'.($errors?' disabled':'').'>Commit daily activities</button><button class="btn btn-light" type="submit" form="acd-discard" formnovalidate>Discard preview</button></div></div></form>';
            echo '<form method="post" id="acd-discard">'.csrf_field().'<input type="hidden" name="action" value="daily_discard"><input type="hidden" name="daily_batch_id" value="'.(int)$batch['id'].'"></form>';
        } else {
            echo '<div class="acd-step acd-result" id="acd-step-4" role="status"><h3>'.($batch['status']==='COMMITTED'?'Imported':'Import '.acal_h(strtolower($batch['status']))).'</h3><dl class="acal-tiles"><div class="acal-tile ok"><dt>Inserted</dt><dd>'.number_format((int)($summary['inserted']??0)).'</dd></div><div class="acal-tile"><dt>Overwritten</dt><dd>'.number_format(count($summary['overwritten']??[])).'</dd></div><div class="acal-tile"><dt>Skipped identical</dt><dd>'.number_format((int)($summary['skipped']??0)).'</dd></div></dl>';
            if($batch['status']==='COMMITTED')echo acd_undo_form((int)$batch['id'],'card');
            echo '</div>';
        }
    }

    $history=aper_query($conn,'SELECT id,original_name,status,created_at,summary_json FROM '.fcal_t('daily_batches').' ORDER BY id DESC LIMIT 12');
    echo '<details class="acd-history"'.(!$batch&&$history?' open':'').'><summary>Daily import history'.($history?' (latest '.count($history).')':'').'</summary>';
    if(!$history)echo '<p class="meta" role="status">No daily imports yet.</p>';
    else {
        echo '<div class="table-wrap"><table class="table" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th scope="col">Import</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>';
        foreach($history as $item) {
            echo '<tr><td>#'.(int)$item['id'].' '.acal_h($item['original_name']).'</td><td>'.acal_h($item['status']).'<br><span class="meta">'.acal_h($item['created_at']).'</span></td><td><a class="btn btn-light btn-sm" href="'.fcal_profile()['route'].'?view=import&amp;daily_batch='.(int)$item['id'].'">Review</a>';
            if($item['status']==='COMMITTED')echo acd_undo_form((int)$item['id'],'h');
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</details></section>';
}
/* Undo stays collapsed: it removes only the rows this batch inserted. */
function acd_undo_form($id,$suffix) {
    $field='acd-undo-'.$suffix.'-'.$id;
    return '<details class="acal-danger"><summary>Undo this import</summary><form method="post">'.csrf_field().'<input type="hidden" name="action" value="daily_undo"><input type="hidden" name="daily_batch_id" value="'.$id.'"><label for="'.$field.'">Removes only rows this import added. Type UNDO DAILY IMPORT</label><input id="'.$field.'" name="undo_confirmation" required autocomplete="off"><button class="btn btn-danger btn-sm" type="submit">Undo import</button></form></details>';
}
