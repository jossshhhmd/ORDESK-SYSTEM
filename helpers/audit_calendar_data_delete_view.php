<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.867: Settings > Delete data. The caller renders this only for $canManage && acal_can_reset_import();
   the delete_data POST handler checks the same gate and the typed confirm again. */
require_once __DIR__.'/audit_calendar_corrections.php';
function acx_render_delete_data($conn) {
    $staff=array_values(array_filter(array_map('intval',(array)($_GET['del_staff']??[]))));
    $from=preg_match('/^\d{4}-\d{2}-\d{2}$/',is_string($_GET['del_from']??null)?$_GET['del_from']:'')?$_GET['del_from']:'';
    $to=preg_match('/^\d{4}-\d{2}-\d{2}$/',is_string($_GET['del_to']??null)?$_GET['del_to']:'')?$_GET['del_to']:'';
    $kind=strtoupper(is_string($_GET['del_kind']??null)?$_GET['del_kind']:'BOTH');if(!in_array($kind,['BOTH','NATIVE','IMPORTED'],true))$kind='BOTH';
    $options=[];foreach(aper_query($conn,'SELECT id,full_name,employee_code FROM '.adir_t('directory').' ORDER BY full_name,id') as $p)$options[(int)$p['id']]=$p['full_name'].' · '.$p['employee_code'];
    $filtered=$from!==''&&$to!=='';
    echo '<details class="acal-danger acx-del" id="delete-data"'.($filtered?' open':'').'><summary>Delete data</summary>';
    echo '<p class="acx-del-warn">Deletes the activity, its staff reports with pictures, instructions and corrections. History is kept. Cannot be undone.</p>';
    echo '<form method="get" action="'.fcal_profile()['route'].'" class="acx-del-filter"><input type="hidden" name="view" value="import"><input type="hidden" name="seg" value="settings">';
    acal_multiselect('del_staff','Staff',$options,$staff,'All staff','staff');
    echo '<div class="form-group"><label for="acx-del-from">From</label><input id="acx-del-from" type="date" name="del_from" required value="'.acal_h($from).'"></div>';
    echo '<div class="form-group"><label for="acx-del-to">To</label><input id="acx-del-to" type="date" name="del_to" required value="'.acal_h($to).'"></div>';
    echo '<div class="form-group"><label for="acx-del-kind">Kind</label><select id="acx-del-kind" name="del_kind">';
    foreach(['BOTH'=>'Both','NATIVE'=>'Head Office or manual','IMPORTED'=>'Imported'] as $value=>$label)echo '<option value="'.$value.'"'.($kind===$value?' selected':'').'>'.$label.'</option>';
    echo '</select></div><button class="btn btn-primary" type="submit">Show matches</button></form>';
    if(!$filtered) { echo '<p class="meta" role="status">Choose a date range, then press Show matches.</p></details>';return; }
    try { $result=acx_delete_candidates($conn,$staff,$from,$to,$kind); }
    catch(Throwable $e) {
        // Helper RuntimeExceptions carry user text; raw driver errors do not.
        $message=$e instanceof RuntimeException&&!$e instanceof mysqli_sql_exception?$e->getMessage():'Matches could not be loaded. Try again.';
        echo '<div class="alert error" role="alert">'.acal_h($message).'</div></details>';return;
    }
    $rows=array_slice($result['rows']??[],0,50);$total=(int)($result['total']??0);
    if(!$rows) { echo '<p class="meta" role="status">No activities match this filter.</p></details>';return; }
    $open=0;foreach($rows as $row)if(($row['blocked']??'')==='')$open++;
    echo '<p class="acx-del-count" role="status"><strong>'.number_format($total).'</strong> '.($total===1?'activity matches':'activities match').($total>count($rows)?'. Showing the first '.count($rows).'; delete these, then show matches again.':'.').'</p>';
    echo '<form method="post" action="'.fcal_profile()['route'].'" data-acx-del data-busy-submit>'.csrf_field().'<input type="hidden" name="action" value="delete_data">';
    foreach($staff as $sid)echo '<input type="hidden" name="del_staff[]" value="'.$sid.'">';
    echo '<input type="hidden" name="del_from" value="'.acal_h($from).'"><input type="hidden" name="del_to" value="'.acal_h($to).'"><input type="hidden" name="del_kind" value="'.acal_h($kind).'">';
    echo '<div class="table-wrap"><table class="table" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr><th scope="col" style="width:44px"><input type="checkbox" data-acx-all checked aria-label="Select all deletable rows"'.($open?'':' disabled').'></th><th scope="col">Date</th><th scope="col">Staff</th><th scope="col">Activity</th><th scope="col">Linked</th></tr></thead><tbody>';
    foreach($rows as $i=>$row) {
        $blocked=(string)($row['blocked']??'');$cb='acx-del-k'.$i;
        $linked=array_filter([!empty($row['has_report'])?'Report':'',!empty($row['has_instruction'])?'Instructions':'']);
        echo '<tr'.($blocked!==''?' class="is-blocked"':'').'><td><input type="checkbox" id="'.$cb.'" name="keys[]" value="'.acal_h($row['key']).'"'.($blocked!==''?' disabled':' checked').' aria-label="Select '.acal_h($row['date'].' '.$row['staff_name']).'"></td><td>'.acal_h($row['date']).'</td><td>'.acal_h($row['staff_name']).'</td><td style="white-space:pre-wrap">'.acal_h($row['text']).($blocked!==''?'<br><span class="meta">'.acal_h($blocked).'</span>':'').'</td><td>'.acal_h($linked?implode(', ',$linked):'None').'</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="acx-del-confirm"><div class="form-group"><label for="acx-del-confirm">Type DELETE DATA to confirm</label><input id="acx-del-confirm" name="delete_confirmation" required autocomplete="off" spellcheck="false" pattern="\s*[Dd][Ee][Ll][Ee][Tt][Ee] [Dd][Aa][Tt][Aa]\s*" title="Type DELETE DATA"></div>';
    echo '<button class="btn btn-danger" type="submit" data-acx-del-btn'.($open?'':' disabled').'>Delete '.$open.' '.($open===1?'record':'records').'</button></div></form></details>';
}
