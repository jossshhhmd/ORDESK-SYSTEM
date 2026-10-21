exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
edit('audit_directory.php',[("<th>Company Email</th><th>Status</th><th>Details</th>","<th>Company Email</th><th>Status</th><th>Remarks</th><th>Details</th>"),
 ("adir_h($d['status'] ?: 'Keep existing'); ?></td>","adir_h($d['status'] ?: 'Keep existing'); ?></td>\n            <td><?=adir_h($d['status_remarks'] ?: 'Keep existing')?></td>")])
edit('helpers/audit_directory.php',[("$newId = adir_insert($conn, $d, 'MANUAL', $actor);", "$newId = aper_tx($conn,fn()=>adir_insert($conn, $d, 'MANUAL', $actor));")])
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed+['assets/dashboard_report_export.js','assets/charges_overview.js','audit_directory.php'])),indent=2))
