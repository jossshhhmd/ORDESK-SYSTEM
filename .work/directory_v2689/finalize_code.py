exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
edit('audit_directory.php',[( '<div class="main">', '<div class="main <?=$view===\'dashboard\'?\'charges-dashboard-shell\':\'\'?>">')])
# Register the new dashboard with the shared generic export route (server already maps its access key).
edit('assets/dashboard_report_export.js',[("['adjustment','charges','dorm','audit_calendar'].includes(context.module)","['adjustment','charges','dorm','audit_calendar','audit_directory'].includes(context.module)")])
# Snapshot tables always label their count correctly and preserve one Total footer.
edit('assets/charges_overview.js',[("const cell = make('th', '', year.label + ' ' + metricName(metric));", "const cell = make('th', '', snapshot ? 'Employees' : year.label + ' ' + metricName(metric));"),
 ("label: year.label + ' ' + metricName(metric), metric, get:","label: snapshot ? 'Employees' : year.label + ' ' + metricName(metric), metric, get:")])
# Import previews expose Remarks independently of Status, with aligned cells.
edit('audit_directory.php',[("<th>Company Email</th><th>Status</th><th>Details</th>","<th>Company Email</th><th>Status</th><th>Remarks</th><th>Details</th>"),
 ("adir_h($d['status'] ?: 'Keep existing')); ?></td>","adir_h($d['status'] ?: 'Keep existing')); ?></td>\n            <td><?=adir_h($d['status_remarks'] ?: 'Keep existing')?></td>")])
# Ensure adds are atomic with their Position/Assignment and audit log.
edit('helpers/audit_directory.php',[("$newId = adir_insert($conn, $d, 'MANUAL', $actor);", "$newId = aper_tx($conn,fn()=>adir_insert($conn, $d, 'MANUAL', $actor));")])
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed)),indent=2))
print('Final code preparation complete')
