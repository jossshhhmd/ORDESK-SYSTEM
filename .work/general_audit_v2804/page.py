from pathlib import Path
exec(Path('.work/general_audit_v2804/backend.py').read_text().split("edit('helpers/audit_calendar_requests.php'")[0])
# Only Calendar opts into coordinator instruction payloads.
edit('audit_calendar.php',"$calPayload = acal_calendar_payload($conn, $rows, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'));", "$calPayload = acal_calendar_payload($conn, $rows, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'), true);")
edit('audit_calendar.php',"            $_SESSION['acal_ho_retry'] = [", "            $_SESSION['acal_ho_retry'] = [\n                'section_code' => is_string($_POST['section_code'] ?? null) ? $_POST['section_code'] : '',\n                'instructions' => aci_retry_instructions($_POST['instructions'] ?? []),")
edit('audit_calendar.php',"array_slice(array_values(array_filter((array) ($_POST['staff_ids'] ?? []), fn($id) => is_string($id) && ctype_digit($id))), 0, 100)","array_values(array_filter((array) ($_POST['staff_ids'] ?? []), fn($id) => is_string($id) && ctype_digit($id)))")
edit('audit_calendar.php',"            $failId = (int) ($_POST['entry_id'] ?? 0);", "            $_SESSION['acal_branch_retry'] = $_POST;\n            $failId = (int) ($_POST['entry_id'] ?? 0);")
edit('audit_calendar.php',"    $calPayload['hoKey'] =", "    $calPayload['branchRetry'] = $_SESSION['acal_branch_retry'] ?? null;\n    unset($_SESSION['acal_branch_retry']);\n    $calPayload['hoKey'] =")
edit('audit_calendar.php',">Coordinator Calendar</a>",">General Audit Calendar</a>")
edit('audit_calendar.php',"<div><h1>Audit Calendar</h1>","<div><h1><?php echo $workspace === 'calendar' ? 'General Audit Calendar' : 'Audit Calendar'; ?></h1>")
# Keep filters but fold the complete Calendar filter panel using native details.
edit('audit_calendar.php','<div class="panel filters">','''<?php if ($workspace === 'calendar'): ?><details class="panel acal-calendar-filters"><summary>Filters &middot; <?=acal_h($scopeLabel)?> &middot; <?=count($f['auditors'])?> selected staff<?= $f['q'] !== '' ? ' &middot; '.acal_h($f['q']) : '' ?></summary><?php endif; ?>
<div class="panel filters">''')
edit('audit_calendar.php',"<?php endif; /* filters */ ?>\n<?php if ($workspace !== 'report' && $workspace !== 'branches'): ?>", "<?php if ($workspace === 'calendar'): ?></details><p class=\"acal-summary-link\"><a href=\"audit_calendar.php?workspace=branches\">Branch Overview &rarr;</a></p><?php endif; ?>\n<?php endif; /* filters */ ?>\n<?php if ($workspace === 'schedule' || $workspace === 'records'): /* Calendar has no summary or stale kpi details. */ ?>")
# Alternate form uses the same employee-keyed contract. Legacy edits preserve team unless explicitly replaced.
start=Path('audit_calendar.php').read_text(encoding='utf-8').index("        <?php foreach(['physical'=>'Physical inventory by'")
s=Path('audit_calendar.php').read_text(encoding='utf-8');end=s.index('        <div class="form-group"><label>Closed report date',start)
old=s[start:end]
new='''        <?php $entryInstructions = $entry ? (aci_load($conn,'INVENTORY',[(int)$entry['id']])[(int)$entry['id']] ?? []) : [];
        $entryLinks = $entry ? (aper_calendar_links($conn)[(int)$entry['id']] ?? []) : [];
        $retry = $_SESSION['acal_branch_retry'] ?? null; unset($_SESSION['acal_branch_retry']);
        ?>
        <fieldset class="form-group wide" data-entry-team>
        <legend>Personnel, duties and work instructions</legend>
        <?php if($entry): ?><p>Current physical: <?=acal_h($e['physical_by'])?>; reporting: <?=acal_h($e['reporting_by'])?>. Unchanged teams and historical instructions are preserved.</p><label><input type="checkbox" name="assignment_flow" value="1" data-entry-replace> Replace team (1-3 personnel)</label>
        <?php else: ?><input type="hidden" name="assignment_flow" value="1"><?php endif; ?>
        <p data-entry-count role="status"></p>
        <?php foreach(aper_roster($conn) as $person): $eid=(int)$person['id'];
            $physical=in_array((string)$eid,array_map('strval',$entryLinks['physical']??[]),true);$reporting=in_array((string)$eid,array_map('strval',$entryLinks['reporting']??[]),true);
            $selected=$retry ? in_array((string)$eid,(array)($retry['staff_ids']??[]),true) : ($physical||$reporting);
            $duty=$retry['duties'][$eid]??($physical?($reporting?'both':'physical'):'reporting');
            $instruction=$retry['instructions'][$eid]??($entryInstructions[$eid]['remarks']??''); ?>
            <div class="acal-entry-person"><label><input type="checkbox" name="staff_ids[]" value="<?=$eid?>" data-entry-person <?=$selected?'checked':''?>> <?=acal_h($person['full_name'].' ('.$person['employee_code'].')')?></label>
            <div data-entry-fields><label>Duty for <?=acal_h($person['full_name'])?><select name="duties[<?=$eid?>]"><?php foreach(['both'=>'Inventory and Reporting','physical'=>'Inventory','reporting'=>'Reporting'] as $key=>$label): ?><option value="<?=$key?>" <?=$key===$duty?'selected':''?>><?=$label?></option><?php endforeach; ?></select></label>
            <label>Work instructions for <?=acal_h($person['full_name'])?><textarea name="instructions[<?=$eid?>]" maxlength="4000" rows="3"><?=acal_h($instruction)?></textarea></label></div></div>
        <?php endforeach; ?></fieldset>
'''
edit('audit_calendar.php',old,new)
edit('audit_calendar.php',"$types = ['REGULAR', 'T.O/SPECIAL', 'CLOSED BRANCH INVENTORY'];", "$types = ['REGULAR INVENTORY', 'TURNOVER INVENTORY', 'SPECIAL INVENTORY'];")
# A marker at the END catches truncated PHP max_input_vars submissions.
edit('audit_calendar.php','        <?php if ($canEditThis): ?><div class="actions wide">','        <input type="hidden" name="assignment_complete" value="1">\n        <?php if ($canEditThis): ?><div class="actions wide">')
for asset in ['audit_calendar.css','audit_calendar.js','audit_field_operations.js','audit_calendar_kpi_ui.css']:
    p=Path('audit_calendar.php');s=p.read_bytes().decode();import re
    s,n=re.subn(re.escape(asset)+r'\?v=[0-9.]+',asset+'?v=2.804',s);assert n
    p.write_bytes(s.encode())
edit('audit_calendar.php','<link rel="stylesheet" href="assets/audit_calendar.css?v=2.804">','<!-- patch-v2.804-general-audit-calendar -->\n<link rel="stylesheet" href="assets/audit_calendar.css?v=2.804">')
# Server-rendered own-calendar fallback also carries instructions.
edit('helpers/audit_field_view.php',"<p>Report: <?=acal_h($r['report_status'])?></p>","<p>Report: <?=acal_h($r['report_status'])?></p><?php if($r['instruction']):?><p style=\"white-space:pre-wrap;overflow-wrap:anywhere\"><strong>Your work instructions:</strong> <?=acal_h($r['instruction']['remarks'])?></p><?php endif;?>")
edit('helpers/audit_field_view.php','<p style="white-space:pre-wrap"><?=acal_h($activity[\'text\'])?></p>','<p style="white-space:pre-wrap"><?=acal_h($activity[\'text\'])?></p><?php if($activity[\'instruction\']??null):?><p><?=acal_h($activity[\'instruction\'][\'section\'])?></p><p style="white-space:pre-wrap;overflow-wrap:anywhere"><?=acal_h($activity[\'instruction\'][\'remarks\'])?></p><?php endif;?>')
print('Page and fallback integration applied')
