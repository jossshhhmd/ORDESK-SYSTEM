from pathlib import Path
p=Path('audit_directory.php');s=p.read_text(encoding='utf-8-sig')
s=s.replace("['dashboard', 'list', 'form', 'import', 'export']", "['dashboard', 'list', 'details', 'form', 'import', 'export']")
s=s.replace("$fallbackContext=adir_list_params($filters);", "[$dashboardState,$dashboardErrors,$dashboardSaved,$dashboardScope]=adir_dashboard_state($conn,$effectiveUserId,$_GET,$_SERVER['REQUEST_METHOD']==='GET'&&$view==='dashboard'&&!isset($_GET['ordesk_ro']));\n$fallbackContext=adir_list_params($filters);")
s=s.replace("if($filterErrors)$error=", "if($view==='dashboard'){$filterErrors=$dashboardErrors;$preferenceSaved=$dashboardSaved;}\nif($filterErrors)$error=")
s=s.replace("if ($view === 'form' &&", "if (in_array($view,['form','details'],true) &&")
s=s.replace("if($view==='form')unset", "if($view==='details'&&!$editRow){adir_flash('error','Directory row not found.');adir_redirect($returnContext);}\nif($view==='form')unset")
s=s.replace('patch-v2.694','patch-v2.695').replace('audit_directory V2.694','audit_directory V2.695').replace('audit_directory.css?v=2.694','audit_directory.css?v=2.695')
s=s.replace('<body>', '<body class="audit-directory-page">')
start=s.index('<div class="hero"><div><h1>Audit Directory')
end=s.index('<?php if($legacyPositions)',start)
s=s[:start]+'''<header class="hero directory-header">
    <div class="directory-heading"><span class="directory-team-icon" aria-hidden="true"><?=sb_icon('users')?></span><div><h1>Audit Directory</h1><p>Your audit team at a glance.</p></div></div>
    <div class="hero-actions"><a class="btn btn-primary" href="<?=adir_h(adir_url(['view'=>'form','return_context'=>$view==='list'?$listQuery:$returnQuery]))?>">+ Add Employee</a><a class="btn btn-light" href="audit_directory.php?view=import">Import Excel</a></div>
</header>
<nav class="workspace-tabs" aria-label="Audit Directory">
    <a class="workspace-tab <?=$view==='dashboard'?'active':''?>" <?=$view==='dashboard'?'aria-current="page"':''?> href="audit_directory.php">Dashboard</a>
    <a class="workspace-tab <?=in_array($view,['list','details','form'],true)?'active':''?>" <?=in_array($view,['list','details','form'],true)?'aria-current="page"':''?> href="audit_directory.php?view=list">Directory</a>
    <a class="workspace-tab" href="audit_team.php">My Audit Team</a>
</nav>

'''+s[end:]
s=s.replace('<div class="form-group"><label for="directoryHiredFrom">', '''<div class="form-group"><label for="directorySort">Sort By</label><select id="directorySort" name="sort"><?php foreach(adir_sort_options()as $value=>$label):?><option value="<?=$value?>" <?=$filters['sort']===$value?'selected':''?>><?=adir_h($label)?></option><?php endforeach;?></select></div>
        <div class="form-group"><label for="directoryHiredFrom">''')
s=s.replace('<option value="">All Positions</option><?php foreach($positionOptions', '<option value="">All Positions</option><option value="__unassigned__" <?=$filters[\'position\']===\'__unassigned__\'?\'selected\':\'\'?>>Not Assigned</option><?php foreach(array_diff($positionOptions,[\'__unassigned__\'])')
s=s.replace('    </form><p class="meta">Date Hired includes both dates. Employees without Date Hired are excluded when a date is selected. Reset shows ACTIVE employees with all other filters cleared.</p></details>', '    </form></details>')
start=s.index('    <div class="table-wrap"><table class="directory-table">')
end=s.index('    <div class="directory-pagination">',start)
s=s[:start]+'''    <div class="directory-table-shell"><table class="directory-table"><thead><tr><th>Employee Code</th><th>Employee</th><th>Position</th><th>Date Hired</th><th>Status</th><th>Tenure</th><th>Actions</th></tr></thead><tbody>
    <?php foreach($rows as $r): $isResign=$r['status']!=='ACTIVE';$durations=adir_durations($r);$primaryLabel=array_key_first($durations); ?>
    <tr>
        <td data-label="Employee Code"><strong><?=adir_h($r['employee_code'])?></strong></td>
        <td data-label="Employee"><strong><?=adir_h($r['full_name'])?></strong></td>
        <td data-label="Position"><?=adir_h($r['position']?:'Not Assigned')?><?php if(aper_position_review($r['position'])):?><span class="sub directory-secondary">Position review required</span><?php endif;?></td>
        <td data-label="Date Hired"><?=adir_h(adir_date_text($r['date_hired'])?:'Not available')?></td>
        <td data-label="Status"><span class="pill <?=$isResign?'gray':'green'?>"><?=adir_h(['ACTIVE'=>'Active','RESIGN'=>'Resigned','AWOL'=>'AWOL','TRANSFER'=>'Transferred'][$r['status']]??$r['status'])?></span></td>
        <td data-label="Tenure"><?php if($primaryLabel!==null):?><span class="directory-secondary"><?=adir_h($primaryLabel)?></span><span class="directory-duration-value"><?=adir_h(adir_duration_value($primaryLabel,$durations[$primaryLabel]))?></span><?php else:?>Not applicable<?php endif;?></td>
        <td data-label="Actions"><div class="directory-row-actions">
            <a class="btn btn-light" aria-label="View details for <?=adir_h($r['full_name'])?>" href="<?=adir_h(adir_url(['view'=>'details','id'=>(int)$r['id'],'return_context'=>$listQuery]))?>">View Details</a>
            <a class="btn btn-light" aria-label="Edit <?=adir_h($r['full_name'])?>" href="<?=adir_h(adir_url(['view'=>'form','id'=>(int)$r['id'],'return_context'=>$listQuery]))?>">Edit</a>
            <form method="post" onsubmit="return confirm(this.dataset.confirm)" data-confirm="<?=adir_h('Mark '.$r['employee_code'].' as '.($isResign?'ACTIVE':'RESIGN').'?')?>"><?=csrf_field()?>
                <input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="status" value="<?=$isResign?'ACTIVE':'RESIGN'?>"><input type="hidden" name="return_context" value="<?=adir_h($listQuery)?>">
                <button class="btn <?=$isResign?'btn-success':'btn-danger'?>" type="submit">Mark <?=$isResign?'ACTIVE':'RESIGN'?></button>
            </form>
        </div></td>
    </tr><?php endforeach;?>
    </tbody></table></div>
'''+s[end:]
start=s.index("<?php elseif ($view === 'form'): ?>")
s=s[:start]+'''<?php elseif($view==='details'): $r=$editRow; ?>
<article class="panel directory-details">
    <div class="section-title"><div><h2><?=adir_h($r['full_name'])?></h2><p class="meta">Employee Code <?=adir_h($r['employee_code'])?></p></div><div class="actions"><a class="btn btn-primary" href="<?=adir_h(adir_url(['view'=>'form','id'=>(int)$r['id'],'return_context'=>$returnQuery]))?>">Edit</a><a class="btn btn-light" href="<?=adir_h(adir_url($returnContext))?>">Back to Directory</a></div></div>
    <dl class="directory-detail-grid"><?php foreach(adir_fields()as $field=>$label):if(in_array($field,['employee_code','full_name'],true))continue;$value=$r[$field]??'';if(in_array($field,['birth_date','date_hired','resignation_date','transfer_date'],true))$value=adir_date_text($value);?>
        <div><dt><?=adir_h($label)?></dt><dd><?=nl2br(adir_h((string)$value!==''?(string)$value:'Not available'))?></dd></div>
    <?php endforeach;?><?php if(!empty($r['mobile_original'])):?><div><dt>Mobile as first entered</dt><dd><?=adir_h($r['mobile_original'])?></dd></div><?php endif;?></dl>
    <h3>Employment Duration</h3><dl class="directory-detail-grid"><?php $durations=adir_durations($r);foreach($durations as $label=>$value):?><div><dt><?=adir_h($label)?></dt><dd><?=adir_h(adir_duration_value($label,$value))?></dd></div><?php endforeach;?><?php if(!$durations):?><div><dt>Duration</dt><dd>Not applicable</dd></div><?php endif;?></dl>
</article>

'''+s[start:]
s=s.replace("'Add New'; ?></h2>", "'Add Employee'; ?></h2>")
s=s.replace('if($view===\'dashboard\'):?><script src="assets/dashboard_table_totals.js?v=2.689" defer></script>', 'if($view===\'dashboard\'):?><script src="assets/dashboard_table_totals.js?v=2.689" defer></script><script src="assets/audit_directory_dashboard.js?v=2.695" defer></script>')
p.write_text(s,encoding='utf-8')
