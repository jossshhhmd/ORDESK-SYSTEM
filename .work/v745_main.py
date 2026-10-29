from pathlib import Path
p=Path('sidebar.php');s=p.read_text(encoding='utf-8');nl='\r\n' if b'\r\n' in p.read_bytes() else '\n'
a='''        <a href="audit_calendar.php" class="<?php echo sb_is_page("audit_calendar.php") ? "active" : ""; ?>">
            <span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Audit Calendar</span></span>
        </a>'''
b='''        <?php if ($sb_is_audit_tc): ?>
        <details class="side-dropdown" <?php echo sb_is_page("audit_calendar.php") ? "open" : ""; ?>>
            <summary><span class="nav-left"><?php echo sb_icon("calendar"); ?><span class="nav-text">Audit Calendar</span></span><span class="chev">&#8964;</span></summary>
            <div class="side-submenu">
                <a href="audit_calendar.php?workspace=report" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') === 'report' ? 'active' : ''; ?>">Dashboard</a>
                <a href="audit_calendar.php?workspace=schedule" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? '') === 'schedule' ? 'active' : ''; ?>">Branch Inventory Monitoring</a>
                <a href="audit_calendar.php?workspace=calendar" class="<?php echo sb_is_page("audit_calendar.php") && ($_GET['workspace'] ?? 'calendar') === 'calendar' ? 'active' : ''; ?>">Calendar</a>
            </div>
        </details>
        <?php else: ?>
'''+a+'''
        <?php endif; ?>'''
assert a in s;s=s.replace(a,b,1);p.write_bytes(s.replace('\n',nl).encode())
p=Path('audit_calendar.php');s=p.read_text(encoding='utf-8');nl='\r\n' if b'\r\n' in p.read_bytes() else '\n'
s=s.replace("'export_csv'", "'export_xlsx'").replace('Export Excel (CSV)', 'Export Excel (XLSX)')
a=s.index('    while (ob_get_level() > 0) ob_end_clean();',s.index("=== 'export_xlsx'"));b=s.index('\n    exit;',a)
s=s[:a]+'''    require_once __DIR__ . '/helpers/audit_calendar_xlsx.php';
    $activity = [];
    if ($xRows) {
        $ids = implode(',', array_map('intval', array_column($xRows, 'id')));
        $byInventory = [];
        foreach (aper_query($conn, "SELECT inventory_id,branch_code,employee_name,to_status,created_at,id FROM audit_cal_field_events WHERE inventory_id IN ($ids) ORDER BY created_at,id") as $event) $byInventory[(int)$event['inventory_id']][] = $event;
        foreach ($xRows as $row) foreach ($byInventory[(int)$row['id']] ?? [] as $event) $activity[] = [$event['branch_code'], $event['employee_name'], af_labels()[$event['to_status']] ?? $event['to_status'], $event['created_at']];
    }
    try { $file = acal_monitor_xlsx(acal_export_header(), acal_export_rows($xRows, $xNames), $activity); }
    catch (Throwable $e) { error_log('Audit Calendar XLSX: '.$e->getMessage()); http_response_code(503); exit('Excel export is unavailable. Please contact the administrator.'); }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Branch_Inventory_Monitoring_' . (int)$xf['year'] . '.xlsx"');
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.filesize($file)); readfile($file); unlink($file);'''+s[b:]
s=s.replace('<!-- patch-v2.744 -->','<!-- patch-v2.744 --><!-- patch-v2.745 -->').replace('assets/audit_field_operations.js?v=2.744','assets/audit_field_operations.js?v=2.745')
p.write_bytes(s.replace('\n',nl).encode())
