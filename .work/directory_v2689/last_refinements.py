exec((__import__('pathlib').Path(__file__).parent/'patch.py').read_text().split("write('.work/directory_v2689/.htaccess'")[0])
edit('assets/charges_overview.js',[("make('p', 'cov-empty', 'No records match the selected periods and groups.')","make('p', 'cov-empty', snapshot ? 'No audit personnel yet. Add or import employees in Audit Directory.' : 'No records match the selected periods and groups.')")])
# Use an actual snapshot caption for SVG export annotations and assistive text.
edit('assets/charges_overview.js',[("let activeChoiceCaption='';","let activeChoiceCaption=snapshot ? 'Current employee snapshot' : '';")])
# Don't silently accept narrow preexisting columns with the same names.
sizes={'audit_directory':{'employee_code':40,'full_name':160,'status':8,'position':80,'job_assignment':40},'users':{'employee_code':40},'audit_cal_personnel_assignments':{'kind':12,'name_snapshot':160}}
sql=(ROOT/'migrations/V2_688_audit_personnel_update.sql').read_text()
point='SET @aper_complete = @aper_ok AND '
extra=[]
for t,cols in sizes.items():
 for c,n in cols.items():extra.append(f"EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{t}' AND COLUMN_NAME='{c}' AND CHARACTER_MAXIMUM_LENGTH>={n})")
sql=sql.replace(point,point+'\nAND '.join(extra)+'\nAND ')
write('migrations/V2_688_audit_personnel_update.sql',sql)
edit('helpers/audit_personnel_schema.php',[(" $indexes=json_decode("," $sizes=json_decode('"+json.dumps(sizes)+"',true);\n foreach($sizes as $t=>$cols)foreach($cols as $c=>$size)if((int)$found[$t][$c]['CHARACTER_MAXIMUM_LENGTH']<$size)return $ready[$key]=false;\n $indexes=json_decode(")])
prior=json.loads((WORK/'changed.json').read_text());(WORK/'changed.json').write_text(json.dumps(sorted(set(prior+changed)),indent=2))
