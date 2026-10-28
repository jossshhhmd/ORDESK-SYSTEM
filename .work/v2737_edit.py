from pathlib import Path
p=Path('audit_calendar.php')
s=p.read_bytes().decode('utf-8')
nl='\r\n' if '\r\n' in s else '\n'
s=s.replace('<!-- patch-v2.725 -->','<!-- patch-v2.725 --><!-- patch-v2.737 -->',1).replace('assets/audit_calendar.css?v=2.725','assets/audit_calendar.css?v=2.737',1)
a=s.index('<?php elseif ($workspace === \'schedule\'): ?>')
b=s.index('<?php else: /* report */ ?>',a)
block=r'''<?php elseif ($workspace === 'schedule'): ?>
<?php
    $shown = array_slice($rows, 0, 600);
    $monitorNames = [];
    $monitorEvents = [];
    $monitorPeople = [];
    $monitorReports = [];
    $monitorAvailable = true;
    if ($shown) {
        $payload = acal_calendar_payload($conn, $shown, $allRows, $f['year'], $canManage, $dueDays, date('Y-m-d'));
        foreach ($payload['rows'] as $item) $monitorNames[$item['id']] = $item;
        $ids = implode(',', array_map('intval', array_column($shown, 'id')));
        try {
            foreach (aper_query($conn, "SELECT a.inventory_id,a.employee_id,a.name_snapshot,d.full_name FROM audit_cal_personnel_assignments a LEFT JOIN audit_directory d ON d.id=a.employee_id WHERE a.inventory_id IN ($ids)") as $person) $monitorPeople[$person['inventory_id']][$person['employee_id']] = trim((string)($person['full_name'] ?: $person['name_snapshot']));
            foreach (aper_query($conn, "SELECT e.inventory_id,e.employee_id,e.to_status FROM audit_cal_field_events e JOIN (SELECT inventory_id,employee_id,MAX(id) id FROM audit_cal_field_events WHERE inventory_id IN ($ids) GROUP BY inventory_id,employee_id) latest ON latest.id=e.id") as $event) $monitorEvents[$event['inventory_id']][$event['employee_id']] = $event['to_status'];
            if (af_report_coordinator()) foreach (aper_query($conn, "SELECT DISTINCT u.inventory_id FROM audit_cal_staff_updates u JOIN audit_cal_personnel_assignments a ON a.inventory_id=u.inventory_id AND a.employee_id=u.employee_id AND a.kind='reporting' WHERE u.kind='REPORT' AND u.inventory_id IN ($ids)") as $report) $monitorReports[$report['inventory_id']] = true;
        } catch (Throwable $e) { $monitorAvailable = false; }
    }
?>
<section class="panel kpi-panel acal-table-panel">
    <div class="panel-head"><div><h2>Branch Inventory Monitoring</h2><div class="sub"><?php echo count($rows); ?> row(s) · <?php echo intval($f['year']); ?> · current filters</div></div></div>
    <p class="meta">Live system records · Refresh the page to see the latest activity and report updates.</p>
    <?php if (!$monitorAvailable): ?><p class="alert">Staff activity and report submission are unavailable. Contact your administrator.</p><?php endif; ?>
    <?php if (!$rows): ?><div class="empty">No rows match the current filters.</div><?php else: ?>
    <div class="table-wrap"><table class="acal-table acal-monitor"><thead><tr><th>No</th><th>Month</th><th>Area</th><th>Branch</th><th>Company</th><th>Store/Kiosk</th><th>Inventory date</th><th>Status</th><th>Types of inventory</th><th>Physical inventory</th><th>Reporting</th><th>Closed report date</th><th>Audit TC remarks</th><th>Activity / report</th><th></th></tr></thead><tbody>
    <?php foreach ($shown as $index => $r): $names = $monitorNames[$r['id']] ?? []; ?>
        <tr>
            <td><?php echo $index + 1; ?></td>
            <td><?php echo $r['month_no'] > 0 ? acal_h(acal_month_names()[(int)$r['month_no']]) : ($r['quarter_no'] > 0 ? 'Q'.intval($r['quarter_no']) : '—'); ?></td>
            <td><?php echo acal_h($r['area'] ?: '—'); ?></td><td><?php echo acal_h($r['branch_code']); ?></td>
            <td><?php echo acal_h($r['company'] ?: '—'); ?></td><td><?php echo acal_h($r['outlet_type'] ?: '—'); ?></td>
            <td><?php echo acal_h(acal_range_text($r) ?: '—'); ?></td><td><?php echo acal_h($r['branch_status'] ?: '—'); ?></td>
            <td><?php echo acal_h($r['inventory_type'] ?: '—'); ?></td>
            <td><?php echo acal_h(implode(', ', $names['pn'] ?? []) ?: '—'); ?></td><td><?php echo acal_h(implode(', ', $names['rn'] ?? []) ?: '—'); ?></td>
            <td><?php echo $r['closed_report_date'] ? acal_h(acal_date_text($r['closed_report_date'])) : ($r['closed_text'] !== '' ? acal_h($r['closed_text']) : '—'); ?></td>
            <td><?php echo acal_h($r['remarks'] ?: '—'); ?></td>
            <td><?php echo acal_status_pill($r['status'], $r['closed_late']); ?>
                <?php if ($monitorAvailable): ?><?php if (af_report_coordinator()): ?><small><?php echo !empty($monitorReports[$r['id']]) ? 'Report submitted' : 'Report not submitted'; ?></small><?php endif; ?>
                <?php $seenActivity = []; foreach (['physical','reporting'] as $kind): foreach (($r['personnel_links'][$kind] ?? []) as $eid): if (isset($seenActivity[$eid])) continue; $seenActivity[$eid] = true; $activity = $monitorEvents[$r['id']][$eid] ?? 'SCHEDULED'; $personName = $monitorPeople[$r['id']][$eid] ?? ''; ?><small><?php echo acal_h(($personName ?: ('Employee #'.(int)$eid)) . ': ' . (af_labels()[$activity] ?? $activity)); ?></small><?php endforeach; endforeach; ?>
                <?php endif; ?></td>
            <td><a class="btn btn-light btn-sm" href="audit_calendar.php?<?php echo acal_h(http_build_query(array_merge($queryBase, ['workspace'=>'calendar','m'=>(int)$r['month_no'],'edit'=>(int)$r['id']]))); ?>">View / Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if (count($rows) > count($shown)): ?><p class="meta">Showing the first <?php echo count($shown); ?> of <?php echo count($rows); ?> rows. Narrow the filters to see the rest.</p><?php endif; ?>
    <?php endif; ?>
</section>

'''
s=s[:a]+block.replace('\n',nl)+s[b:]
p.write_bytes(s.encode('utf-8'))
p=Path('assets/audit_calendar.css'); s=p.read_bytes().decode('utf-8'); nl='\r\n' if '\r\n' in s else '\n'
s+=nl+'/* V2.737: spreadsheet-style system monitoring */'+nl+'.acal-monitor{table-layout:auto;min-width:1650px}.acal-monitor th,.acal-monitor td{width:auto!important;overflow-wrap:normal}.acal-monitor th{background:#18283f;color:#fff;vertical-align:top}.acal-monitor td{vertical-align:top}.acal-monitor th:nth-child(5),.acal-monitor th:nth-child(13),.acal-monitor th:nth-child(14){min-width:150px}'+nl
p.write_bytes(s.encode('utf-8'))
