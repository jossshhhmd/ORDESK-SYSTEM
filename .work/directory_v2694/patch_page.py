from pathlib import Path
p=Path(__file__).resolve().parents[2]/'audit_directory.php';s=p.read_text(encoding='utf-8-sig')
s=s.replace("exit('Audit Directory setup is incomplete. Ask the system administrator to verify the installed files and import migrations/V2_688_audit_personnel_update.sql into the selected database after a backup.');","exit(adir_h($e->getMessage()));")
s=s.replace("function adir_flash($type, $message) { $_SESSION['adir_flash_' . $type] = (string) $message; }", "function adir_flash($type, $message) { $_SESSION['adir_flash_' . (int)$_SESSION['user_id'].'_'.$type] = (string) $message; }")
s=s.replace("$k = 'adir_flash_' . $type;", "$k = 'adir_flash_' . (int)$_SESSION['user_id'].'_'.$type;")
marker='/* ---------------------------------------------------------------- POST actions */'
state='''$effectiveUserId=(int)($_SESSION['user_id']??0);
[$filters,$filterErrors,$preferenceSaved]=adir_filter_state($conn,$effectiveUserId,$_GET,$_SERVER['REQUEST_METHOD']==='GET'&&in_array($view,['list','export'],true)&&!isset($_GET['ordesk_ro']));
$fallbackContext=adir_list_params($filters);
$returnContext=adir_return_context($_POST['return_context']??$_GET['return_context']??null,$fallbackContext);
$returnQuery=http_build_query($returnContext);
$draftKey='adir_draft_'.$effectiveUserId;

'''
s=s.replace(marker,state+marker)
s=s.replace("$back = $id > 0 ? ['view' => 'form', 'id' => $id] : ['view' => 'form'];", "$back = ['view'=>'form','return_context'=>$returnQuery]+($id>0?['id'=>$id]:[]);")
s=s.replace("adir_redirect(['view' => 'list', 'q' => $code, 'status' => 'ALL']);", """unset($_SESSION[$draftKey]);
            [$returnFilters]=adir_filters($returnContext);[$where,$values]=adir_where($returnFilters);
            $matches=aper_query($conn,'SELECT id FROM audit_directory'.$where.($where?' AND':' WHERE').' id=?',array_merge($values,[$savedId]));
            if(!$matches)adir_flash('success','Saved '+'' . $code . '. This employee no longer matches the current filters.');
            adir_redirect($returnContext);""".replace("'Saved '+''", "'Saved '"))
s=s.replace("$back = ['view' => 'list', 'status' => (string) ($_POST['return_status'] ?? 'ACTIVE'), 'q' => (string) ($_POST['return_q'] ?? '')];", "$back = $returnContext;")
s=s.replace("error_log('ORDESK Audit Directory: ' . $e->getMessage());\n        adir_flash", """if($action==='save_entry'){
            $draft=[];foreach(array_keys(adir_fields())as $f)if(isset($_POST[$f])&&is_scalar($_POST[$f]))$draft[$f]=mb_substr((string)$_POST[$f],0,2000);
            $_SESSION[$draftKey]=['id'=>(int)($_POST['id']??0),'values'=>$draft,'created'=>time()];
        }
        error_log('ORDESK Audit Directory: ' . $e->getMessage());
        adir_flash""")
start=s.index('// V2.688: full Directory export')
end=s.index('/* ---------------------------------------------------------------- page data */',start)
s=s[:start]+'''// Export the same selected criteria, across every matching page.
if($view==='export'&&!$filterErrors) {
    adir_log($conn,'EXPORT','AUDIT DIRECTORY','Exported filtered Directory CSV.');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="Audit_Directory.csv"');header('Cache-Control: no-store');
    $durationLabels=['Current Tenure','Service Duration','Days Since Resignation','Service Before Transfer','Days Since Transfer'];
    $out=fopen('php://output','w');fwrite($out,"\\xEF\\xBB\\xBF");fputcsv($out,array_merge(array_values(adir_fields()),$durationLabels));
    $today=adir_today();
    foreach(adir_filtered_rows($conn,$filters)as $record){
        $values=[];foreach(adir_fields()as $field=>$label)$values[]=(string)($record[$field]??'');
        $durations=adir_durations($record,$today);foreach($durationLabels as $label)$values[]=array_key_exists($label,$durations)?adir_duration_value($label,$durations[$label]):'Not applicable';
        $values=array_map(fn($v)=>preg_match('/^[=+@-]/',$v)?"'".$v:$v,$values);fputcsv($out,$values);
    }fclose($out);exit;
}
if($view==='export')$view='list';
'''+s[end:]
start=s.index('$statusFilter = strtoupper')
end=s.index('$counts = adir_counts',start)
s=s[:start]+"$statusFilter=$filters['status'];$q=$filters['q'];\nif($filterErrors)$error=trim($error.' '.implode(' ',$filterErrors));\nif(!$preferenceSaved)$error=trim($error.' Filters could not be remembered. Apply again or contact the system administrator.');\n"+s[end:]
s=s.replace("$rows = $view === 'list' ? adir_list($conn, $q, $statusFilter) : [];", """$pageData=['rows'=>[],'total'=>0,'page'=>1,'pages'=>1,'size'=>50];
if($view==='list'&&!$filterErrors)$pageData=adir_filtered_page($conn,$filters,min(1000000,max(1,(int)($_GET['page']??1))));
$rows=$pageData['rows'];$listContext=adir_list_params($filters,$pageData['page']);
$listQuery=http_build_query($listContext);$exportContext=$listContext;$exportContext['view']='export';unset($exportContext['page']);
$positionOptions=array_values(array_unique(array_merge(aper_positions(),array_column(aper_query($conn,"SELECT DISTINCT position FROM audit_directory WHERE position<>'' ORDER BY position"),'position'),$filters['position']!==''?[$filters['position']]:[])));
$draft=$_SESSION[$draftKey]??null;
if($view==='form')unset($_SESSION[$draftKey]);
if(!is_array($draft)||(int)($draft['id']??-1)!==(int)($editRow['id']??0)||time()-(int)($draft['created']??0)>1800)$draft=null;""")
s=s.replace("use ($editRow) {\n    if (!$editRow)","use ($editRow,$draft) {\n    if($draft&&array_key_exists($field,$draft['values'])&&($field!=='employee_code'||!$editRow))return (string)$draft['values'][$field];\n    if (!$editRow)")
s=s.replace('patch-v2.692','patch-v2.694').replace('audit_directory V2.692','audit_directory V2.694')
s=s.replace('<link rel="stylesheet" href="assets/audit_personnel.css?v=2.689">','<link rel="stylesheet" href="assets/audit_personnel.css?v=2.689">\n<link rel="stylesheet" href="assets/audit_directory.css?v=2.694">')
start=s.index('<div class="panel">',s.index("<?php elseif ($view === 'list'): ?>"))
end=s.index('    <?php if (!$rows): ?>',start)
s=s[:start]+'''<div class="panel directory-list">
    <div class="section-title"><div><h2>Directory</h2><div class="meta"><?=number_format($pageData['total'])?> matching employees</div></div><a class="btn btn-light" href="<?=adir_h(adir_url($exportContext))?>">Export Directory CSV</a></div>
    <details class="directory-filter" open><summary>Directory Filters</summary>
    <form method="get" class="records-filter"><input type="hidden" name="view" value="list"><input type="hidden" name="filters" value="1">
        <div class="form-group"><label for="directorySearch">Search Employee Code or Name</label><input id="directorySearch" name="q" value="<?=adir_h($q)?>" placeholder="Code, name, mobile, email, address" maxlength="80"></div>
        <div class="form-group"><label for="directoryPosition">Position</label><select id="directoryPosition" name="position"><option value="">All Positions</option><?php foreach($positionOptions as $p):?><option value="<?=adir_h($p)?>" <?=$filters['position']===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select></div>
        <div class="form-group"><label for="directoryStatus">Status</label><select id="directoryStatus" name="status"><?php foreach(['ACTIVE','RESIGN','AWOL','TRANSFER','ALL']as $v):?><option value="<?=$v?>" <?=$statusFilter===$v?'selected':''?>><?=$v==='ALL'?'All':$v?></option><?php endforeach;?></select></div>
        <div class="form-group"><label for="directoryHiredFrom">Date Hired From</label><input id="directoryHiredFrom" type="date" name="hired_from" value="<?=adir_h($filters['hired_from'])?>"></div>
        <div class="form-group"><label for="directoryHiredTo">Date Hired To</label><input id="directoryHiredTo" type="date" name="hired_to" value="<?=adir_h($filters['hired_to'])?>"></div>
        <div class="actions"><button class="btn btn-primary" type="submit">Apply Filters</button><a class="btn btn-light" href="audit_directory.php?view=list&amp;reset_filters=1">Reset Filters</a></div>
    </form><p class="meta">Date Hired includes both dates. Employees without Date Hired are excluded when a date is selected. Reset shows ACTIVE employees with all other filters cleared.</p></details>
'''+s[end:]
s=s.replace('No rows match this search.','No employees match these filters.').replace('<table><thead><tr><th>Employee Code</th>','<table class="directory-table"><thead><tr><th>Employee Code</th>',1)
s=s.replace('<th>Date Hired</th><th>Status</th><th></th>', '<th>Date Hired</th><th>Status / Event Dates</th><th>Employment Duration</th><th>Actions</th>',1)
old='''<?php if ($r['resignation_date']): ?><div class="sub"><?php echo adir_h(adir_date_text($r['resignation_date'])); ?></div><?php endif; ?></td>'''
new='''<?php foreach(['resignation_date'=>'Resignation Date','transfer_date'=>'Transfer Date']as $f=>$label):if(!empty($r[$f])):?><div class="sub"><?=adir_h($label)?>: <?=adir_h(adir_date_text($r[$f]))?></div><?php endif;endforeach;?></td>
            <td><?php $durations=adir_durations($r);foreach($durations as $label=>$duration):?><div class="directory-duration"><strong><?=adir_h($label)?></strong><?=adir_h(adir_duration_value($label,$duration))?></div><?php endforeach;?><?php if(!$durations):?>Not applicable<?php endif;?></td>'''
assert old in s;s=s.replace(old,new)
s=s.replace('<td style="white-space:nowrap">','<td><div class="directory-row-actions">',1)
s=s.replace('href="audit_directory.php?view=form&amp;id=<?php echo intval($r[\'id\']); ?>"','href="<?=adir_h(adir_url([\'view\'=>\'form\',\'id\'=>(int)$r[\'id\'],\'return_context\'=>$listQuery]))?>"')
old='''<input type="hidden" name="return_status" value="<?php echo adir_h($statusFilter); ?>"><input type="hidden" name="return_q" value="<?php echo adir_h($q); ?>">'''
s=s.replace(old,'''<input type="hidden" name="return_context" value="<?=adir_h($listQuery)?>">''')
s=s.replace('''                </form>
            </td>''','''                </form>
            </div></td>''',1)
old='''    <?php if (count($rows) >= 1000): ?><div class="meta">Showing the first 1,000 rows. Use Search to narrow the list.</div><?php endif; ?>'''
new='''    <div class="directory-pagination"><span class="meta">Showing <?=number_format(($pageData['page']-1)*$pageData['size']+1)?>–<?=number_format(min($pageData['page']*$pageData['size'],$pageData['total']))?> of <?=number_format($pageData['total'])?></span><nav aria-label="Directory pages"><?php if($pageData['page']>1):?><a class="btn btn-light" href="<?=adir_h(adir_url(adir_list_params($filters,$pageData['page']-1)))?>">Previous</a><?php endif;?><span class="meta">Page <?=$pageData['page']?> of <?=$pageData['pages']?></span><?php if($pageData['page']<$pageData['pages']):?><a class="btn btn-light" href="<?=adir_h(adir_url(adir_list_params($filters,$pageData['page']+1)))?>">Next</a><?php endif;?></nav></div>'''
assert old in s;s=s.replace(old,new)
s=s.replace('''<?php elseif ($view === 'form'): ?>
<div class="panel">''','''<?php elseif ($view === 'form'): ?>
<div class="panel directory-form">''')
s=s.replace('''<input type="hidden" name="action" value="save_entry">''','''<input type="hidden" name="return_context" value="<?=adir_h($returnQuery)?>"><input type="hidden" name="action" value="save_entry">''')
s=s.replace('''<div class="form-group"><label>Remarks</label>''','''<div class="form-group"><label for="directoryTransferDate">Transfer Date</label><input id="directoryTransferDate" type="date" name="transfer_date" max="<?=adir_today()?>" value="<?=adir_h($fieldValue('transfer_date'))?>"></div>
            <div class="form-group"><label>Remarks</label>''',1)
s=s.replace('type="date" name="resignation_date"','type="date" name="resignation_date" max="<?=adir_today()?>"')
s=s.replace('''<a class="btn btn-light" href="audit_directory.php?view=list">Cancel</a>''','''<a class="btn btn-light" href="<?=adir_h(adir_url($returnContext))?>">Cancel</a>''')
p.write_text(s,encoding='utf-8')
