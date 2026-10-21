exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
# Wire the snapshot's sort choices into the same shared state/renderer and export the applied rows.
edit('assets/charges_overview.js',[
 ("else if (display) state.display = display.dataset.chargesDisplay;","else if (display) state.display = display.dataset.chargesDisplay;\n            else if (snapshot && event.target.closest('[data-cov-sort]')) state.sort = event.target.closest('[data-cov-sort]').dataset.covSort;"),
 ("            panel.dataset.chargesSortedModel = JSON.stringify(shown);","            panel.dataset.chargesSortedModel = JSON.stringify(shown);\n            if (snapshot) {\n                panel.dataset.personnelSnapshot = JSON.stringify({rows:shown.map(r=>({label:r.label,employees:r.records})),settings:state});\n                panel.querySelectorAll('[data-cov-sort]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covSort===state.sort)));\n            }"),
 (" + ' ' + metricName(metric)); cell.scope", " + ' ' + metricName(metric)); cell.scope"),
 ("' ' + metricName(metric)));", "' ' + metricName(metric)));"),
 (" + ' ' + metricName(metric), metric, get", " + ' ' + metricName(metric), metric, get"),
 (" : 'Group'); name.scope", " : snapshot ? panel.dataset.personnelLabel : 'Group'); name.scope"),
 (" + ' ' + metricName(metric) + ' by year'", " + ' ' + metricName(metric) + (snapshot ? ' in this snapshot' : ' by year')")
 ] if False else [
 ("else if (display) state.display = display.dataset.chargesDisplay;","else if (display) state.display = display.dataset.chargesDisplay;\n            else if (snapshot && event.target.closest('[data-cov-sort]')) state.sort = event.target.closest('[data-cov-sort]').dataset.covSort;"),
 ("            panel.dataset.chargesSortedModel = JSON.stringify(shown);","            panel.dataset.chargesSortedModel = JSON.stringify(shown);\n            if (snapshot) {\n                panel.dataset.personnelSnapshot = JSON.stringify({rows:shown.map(r=>({label:r.label,employees:r.records})),settings:state});\n                panel.querySelectorAll('[data-cov-sort]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covSort===state.sort)));\n            }"),
 ("periodTable ? 'Period' : 'Group'", "periodTable ? 'Period' : snapshot ? panel.dataset.personnelLabel : 'Group'"),
 ("metricName(metric) + ' by year'", "metricName(metric) + (snapshot ? ' in this snapshot' : ' by year')")
 ])
# Empty charts preserve all zero-status counts and use the exact personnel empty state.
edit('assets/charges_overview.js',[("'No data for the selected filters.'", "snapshot ? 'No audit personnel yet. Add or import employees in Audit Directory.' : 'No data for the selected filters.'")] if "'No data for the selected filters.'" in (ROOT/'assets/charges_overview.js').read_text() else [])
# For Table exports, prefer the shared table's exact normalized snapshot including the footer.
edit('assets/dashboard_report_export.js',[("            const snap = JSON.parse(panel.dataset.personnelSnapshot);","            const snap = JSON.parse(panel.dataset.personnelSnapshot);\n            const currentTable = panel.querySelector('table[data-ordesk-table-snapshot]');\n            if (!snap.kpi && currentTable) {\n                const table = JSON.parse(currentTable.dataset.ordeskTableSnapshot);\n                block.columns = table.columns; block.rows = table.rows; block.display = table.display;\n                block.subtitle = 'Current employee snapshot; Table; one count per employee.';\n                return block;\n            }")])
# Restrict optional import header warnings to one message per field, including legacy aliases.
edit('helpers/audit_directory.php',[("foreach (adir_header_map() as $header => $field)","foreach (array_flip(adir_fields()) as $header => $field)")]) if False else None
# Nonempty partial core tables cannot have identity columns invented by the installer.
p=ROOT/'migrations/V2_688_audit_personnel_update.sql';sql=p.read_text()
point="SET @aper_ok = @aper_ok AND @aper_duplicates=0;"
pre=[]
for t,cols in [('audit_directory',['id','employee_code','full_name']),('audit_personnel_links',['employee_id','user_id']),('audit_cal_personnel_assignments',['inventory_id','kind','employee_id'])]:
 missing=' OR '.join(f"NOT EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}' AND COLUMN_NAME='{c}')" for c in cols)
 statement=f"SELECT COUNT(*) INTO @aper_partial_rows FROM `{t}`"
 condition=f"EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}') AND ({missing})"
 pre.append(f"SET @aper_sql=IF({condition},'{statement}','SET @aper_partial_rows=0');\nPREPARE aper_stmt FROM @aper_sql; EXECUTE aper_stmt; DEALLOCATE PREPARE aper_stmt;\nSET @aper_ok=@aper_ok AND @aper_partial_rows=0;\n")
sql=sql.replace(point,'\n'.join(pre)+point).replace('resolve reported duplicate codes/links first','resolve reported duplicate codes/links or populated incomplete identity tables first')
write('migrations/V2_688_audit_personnel_update.sql',sql)
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed)),indent=2))
print('Refinements complete')
