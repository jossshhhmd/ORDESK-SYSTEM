from pathlib import Path
import re
def rep(s,a,b):
 if a not in s:raise ValueError('Missing '+a[:120])
 return s.replace(a,b)
def edit(p,fn):
 s=Path(p).read_text(encoding='utf-8');Path(p).write_text(fn(s),encoding='utf-8')
def helper(s):
 s=s.replace('<?php','<?php\nrequire_once __DIR__."/audit_personnel.php";',1)
 s=rep(s,"        $dueDays = acal_report_due_days($conn);", "        $dueDays = acal_report_due_days($conn);") if False else s
 # ID links are fetched separately; never interpret historical names as current identities.
 target="        $rows = acal_rows($conn, \"SELECT * FROM audit_cal_inventories WHERE schedule_year="
 idx=s.index("    function acal_load_rows(");end=s.index("if (!function_exists('acal_list_param'))",idx)
 block=s[idx:end]
 block=rep(block,"        foreach ($rows as &$r) {", "        $personnelLinks=aper_calendar_links($conn);\n        foreach ($rows as &$r) {\n            $r['personnel_links']=$personnelLinks[$r['id']]??[];\n            $r['auditor_ids']=array_values(array_unique(array_merge($r['personnel_links']['physical']??[],$r['personnel_links']['reporting']??[])));")
 s=s[:idx]+block+s[end:]
 s=s.replace("array_intersect($f['auditors'], $r['auditors'])", "array_intersect($f['auditors'], $r['auditor_ids']??[])")
 s=s.replace('function acal_filter_options(array $rows)', 'function acal_filter_options(array $rows, $conn)')
 s=s.replace("        $auditors = [];\n        foreach ($rows as $r)", "        $auditors = aper_roster_options($conn);\n        foreach ($rows as $r)")
 s=s.replace("            foreach ($r['auditors'] as $name) $auditors[$name] = $name;\n",'')
 s=rep(s,"        $pool = array_values(array_unique(array_values(acal_auditor_aliases())));", "        $pool = array_map('strval',array_column(aper_roster($conn),'id'));\n        $roster=aper_roster($conn);")
 s=s.replace("            foreach ($names as $n) $pool[] = $n;\n",'')
 s=s.replace("                'rm' => $r['remarks']", "                'pids'=>$r['personnel_links']['physical']??[], 'rids'=>$r['personnel_links']['reporting']??[], 'aids'=>$r['auditor_ids']??[],\n                'rm' => $r['remarks']")
 s=re.sub(r"        foreach \(\$allRows as \$r\) foreach \(array_merge\(acal_auditor_names\(\$r\['physical_by'\]\).*?\$pool\[\] = \$n;\n",'',s)
 s=s.replace("'rows' => $out, 'branches' => $branches, 'pool' => $pool,", "'rows' => $out, 'branches' => $branches, 'pool' => $pool, 'roster'=>$roster,")
 s=s.replace("'p' => acal_auditor_names($r['physical_by']),", "'aids'=>$r['auditor_ids']??[],\n                'p' => acal_auditor_names($r['physical_by']),")
 return s
edit('helpers/audit_calendar.php',helper)
def page(s):
 # Guard missing migration before any calendar request that could create a new schedule.
 s=rep(s,"require_csrf_for_post();", "require_csrf_for_post();\ntry { aper_require_schema($conn); } catch(Throwable $e) { http_response_code(503);exit(acal_h($e->getMessage())); }")
 target="            $row = acal_entry_from_post($_POST, $entryYear);\n            $savedId = acal_save_entry($conn, $entryId, $entryYear, $row, $userId, $userName);"
 s=rep(s,target,"""            $savedId=aper_tx($conn,function()use($conn,$entryId,$entryYear,$userId,$userName,&$row){
                $existing=$entryId>0 ? (aper_query($conn,'SELECT * FROM audit_cal_inventories WHERE id=? FOR UPDATE',[$entryId])[0]??null):null;
                if($entryId>0&&!$existing)throw new RuntimeException('Schedule not found.');
                $assignment=aper_calendar_prepare($conn,$_POST,$existing);
                $post=array_merge($_POST,['physical_by'=>$assignment['physical_by'],'reporting_by'=>$assignment['reporting_by']]);
                $row=acal_entry_from_post($post,$entryYear);
                $id=acal_save_entry($conn,$entryId,$entryYear,$row,$userId,$userName);
                aper_calendar_save($conn,$id,$assignment);return $id;
            });""")
 s=s.replace('acal_filter_options($allRows)', 'acal_filter_options($allRows,$conn)')
 s=rep(s,"    $options = acal_filter_options($allRows,$conn);", "    $options = acal_filter_options($allRows,$conn);\n    $f['auditors']=array_values(array_intersect($f['auditors'],array_map('strval',array_keys($options['auditors']))));")
 s=s.replace("'year' => (int) $f['year']], JSON_HEX_TAG", "'year' => (int) $f['year'], 'roster'=>aper_roster_options($conn)], JSON_HEX_TAG")
 s=re.sub(r'        <div class="form-group"><label>Physical inventory by</label>.*?</div>\n        <div class="form-group"><label>Reporting by</label>.*?</div>', '''        <?php foreach(['physical'=>'Physical inventory by','reporting'=>'Reporting by'] as $kind=>$label): ?>
        <div class="form-group"><label><?=acal_h($label)?></label>
        <?php if($entry):?><p class="meta">Historical assignment: <?=acal_h($e[$kind==='physical'?'physical_by':'reporting_by']?:'None')?></p><label><input type="checkbox" name="replace_<?=$kind?>" value="1"> Replace assignment explicitly</label><?php else:?><input type="hidden" name="replace_<?=$kind?>" value="1"><?php endif;?>
        <select name="<?=$kind?>_ids[]" multiple><?php foreach(aper_roster_options($conn) as $eid=>$name):?><option value="<?=(int)$eid?>"><?=acal_h($name)?></option><?php endforeach;?></select></div>
        <?php endforeach;?>''',s)
 s=re.sub(r'        <datalist id="acalAuditors">.*?</datalist>','',s)
 s=s.replace('<script src="assets/audit_calendar.js?v=', '<script src="assets/audit_calendar.js?v=')
 s=re.sub(r'(assets/audit_calendar\.js\?v=)[0-9.]+',r'\g<1>2.688',s)
 s=s.replace('<meta charset="utf-8">','<meta charset="utf-8"><!-- patch-v2.688 -->',1)
 # Some templates capitalize charset differently; always have a marker.
 s=s.replace("<?php include __DIR__ . '/sidebar.php'; ?>", "<!-- patch-v2.688 -->\n<?php include __DIR__ . '/sidebar.php'; ?>")
 s=s.replace("    $options = acal_filter_options($allRows,$conn);", "    $options = acal_filter_options($allRows,$conn);")
 # Place the roster empty state in both entry and dashboard views, without removing event data.
 anchor="$error = acal_take_flash('error');"
 s=rep(s,anchor,anchor+"\n$personnelEmpty = !aper_roster($conn);")
 # Near calendar data output or all main pages, add an empty state after hero/body opens.
 s=s.replace('<div class="main">','<div class="main">\n<?php if($personnelEmpty):?><div class="alert">Wala pang Audit personnel. Mag-add o mag-import sa Audit Directory.</div><?php endif;?>',1)
 return s
edit('audit_calendar.php',page)
def js(s):
 s=rep(s,"    const Y = data.year", "    const roster = new Map((data.roster || []).map(r=>[String(r.id),r.full_name+' ('+r.employee_code+')']));\n    const personnelLabel = id => roster.get(String(id)) || String(id);\n    const Y = data.year")
 s=s.replace('r.names.some(n => st.aud.has(n))','(r.aids || []).some(n => st.aud.has(String(n)))')
 start=s.index('    function auditors() {');end=s.index('\n    /* ---------- render',start)
 s=s[:start]+'''    function auditors() {
        const counts = {};
        rows.forEach(r => (r.aids || []).forEach(id=>{counts[id]=(counts[id]||0)+1;}));
        $('aud').innerHTML = [...roster].map(([id,name])=>'<button type="button" data-aud="'+esc(id)+'" class="'+(st.aud.has(id)?'on':'')+'" aria-pressed="'+st.aud.has(id)+'">'+av(name)+'<span>'+esc(name)+'</span><em>'+(counts[id]||0)+'</em></button>').join('') || '<div class="note">Wala pang Audit personnel. Mag-add o mag-import sa Audit Directory.</div>';
        if(st.aud.size)$('aud').innerHTML+='<button type="button" data-audclear>Show everyone</button>';
    }
''' +s[end:]
 s=rep(s,"const pool = [...new Set([...data.pool, ...(r ? r.names : [])])].sort();", "const pool = (data.pool || []).map(String);")
 s=s.replace("p: new Set(r ? r.pn : []), rp: new Set(r ? r.rn : [])", "replacePhysical: !r, replaceReporting: !r, historyP:r?r.p:'', historyR:r?r.rp:'', p: new Set(r ? (r.pids||[]).map(String).filter(id=>roster.has(id)) : []), rp: new Set(r ? (r.rids||[]).map(String).filter(id=>roster.has(id)) : [])")
 start=s.index('    function pickRow(key) {');end=s.index('    function renderForm()',start)
 s=s[:start]+'''    function pickRow(key) {
        const physical=key==='p', changed=physical?AD.replacePhysical:AD.replaceReporting;
        const history=physical?AD.historyP:AD.historyR;
        return (AD.id?'<div class="note">Historical assignment: '+esc(history||'None')+'. '+(changed?'Will replace with selected ACTIVE personnel.':'Will keep until explicitly replaced.')+'</div><label><input type="checkbox" data-replace="'+key+'" '+(changed?'checked':'')+'> Replace assignment explicitly</label>':'')
            + '<div class="pick" data-pick="'+key+'">'+AD.pool.map(id=>'<button type="button" class="'+(AD[key].has(id)?'on':'')+'" data-pk="'+key+':'+esc(id)+'" aria-pressed="'+AD[key].has(id)+'">'+av(personnelLabel(id))+esc(personnelLabel(id))+'</button>').join('')+'</div>'
            + (!AD.pool.length?'<div class="note">Wala pang Audit personnel. Mag-add o mag-import sa Audit Directory.</div>':'');
    }
''' + s[end:]
 # Hidden fields keep the existing JS sync IDs; payload now contains stable Directory IDs.
 s=s.replace('name="physical_by" id="adPVal"','name="physical_ids" id="adPVal"').replace('name="reporting_by" id="adRVal"','name="reporting_ids" id="adRVal"')
 s=s.replace("+ body + '</form>'", "+ '<input type=\"hidden\" name=\"replace_physical\" value=\"'+(AD.replacePhysical?'1':'0')+'\"><input type=\"hidden\" name=\"replace_reporting\" value=\"'+(AD.replaceReporting?'1':'0')+'\">' + body + '</form>'")
 # Existing hidden values are slash-joined display names: switch to comma-separated IDs.
 s=s.replace("[...AD.p].join(' / ')","[...AD.p].join(',')").replace("[...AD.rp].join(' / ')","[...AD.rp].join(',')")
 # Accept alternate separator present in the existing source.
 s=s.replace("[...AD.p].join('/')","[...AD.p].join(',')").replace("[...AD.rp].join('/')","[...AD.rp].join(',')")
 # Click handler: mark replacement deliberately when selecting a new/current employee.
 target="        const pk = q('[data-pk]');"
 if target in s:
  s=rep(s,target,"        const replacement=q('[data-replace]'); if(replacement){if(replacement.dataset.replace==='p')AD.replacePhysical=replacement.checked;else AD.replaceReporting=replacement.checked;renderForm();return;}\n"+target)
 else:
  # Actual handler uses a different local; inject a capturing change listener separately below.
  pass
 # Before the data-pk branch changes selection, the active set decides the replacement group.
 s=s.replace("if (q('[data-pk]')) {", "if (q('[data-pk]')) { const kind=q('[data-pk]').dataset.pk.split(':')[0]; if(kind==='p')AD.replacePhysical=true;else AD.replaceReporting=true;")
 # Report filter shows current roster only, matching stable IDs; historical display remains untouched.
 s=s.replace("(rF.u==='All'||r.p.includes(rF.u)||r.r.includes(rF.u))", "(rF.u==='All'||(r.aids||[]).map(String).includes(rF.u))")
 s=s.replace("const au=[...new Set(ROWS.flatMap(r=>r.p.concat(r.r)))].sort();", "const au=Object.keys(DATA.roster||{});")
 s=s.replace("setOptions('acalFAud','auditors',au);", "const ae=document.getElementById('acalFAud');if(ae)ae.innerHTML='<option value=\"All\">All auditors</option>'+au.map(id=>'<option value=\"'+esc(id)+'\">'+esc(DATA.roster[id])+'</option>').join('');")
 s=s.replace("(rF.u==='All'?'All auditors':rF.u)","(rF.u==='All'?'All auditors':(DATA.roster||{})[rF.u]||rF.u)")
 # Catch replacement checkbox and employee chip changes independently of render loop.
 s=s.replace("    /* ---------- events ---------- */", '''    document.addEventListener('change',e=>{const input=e.target.closest('[data-replace]');if(!input||!AD)return;if(input.dataset.replace==='p')AD.replacePhysical=input.checked;else AD.replaceReporting=input.checked;renderForm();});
    document.addEventListener('click',e=>{const button=e.target.closest('[data-pk]');if(!button||!AD)return;if(button.dataset.pk.split(':')[0]==='p')AD.replacePhysical=true;else AD.replaceReporting=true;},true);
    /* ---------- events ---------- */''')
 return s
edit('assets/audit_calendar.js',js)
