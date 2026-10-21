from pathlib import Path
p=Path(__file__).resolve().parents[2]/'helpers/audit_directory_dashboard.php';s=p.read_text(encoding='utf-8-sig')
s=s.replace("['Active Manpower'=>'ACTIVE','ACTIVE'=>'ACTIVE','RESIGN'=>'RESIGN','AWOL'=>'AWOL','TRANSFER'=>'TRANSFER']", "['ACTIVE'=>'ACTIVE','RESIGN'=>'RESIGN','AWOL'=>'AWOL','TRANSFER'=>'TRANSFER']")
s=s.replace("$kpis=[];", "$today=adir_today();\n$durationRows=adir_duration_summary(aper_query($conn,'SELECT status,date_hired,resignation_date,transfer_date FROM audit_directory'),$today);\n$durationSnapshot=['columns'=>[['key'=>'label','label'=>'Average Duration'],['key'=>'population','label'=>'Population'],['key'=>'average','label'=>'Average Elapsed Days'],['key'=>'included','label'=>'Included Employees','numeric'=>true]],'rows'=>$durationRows,'display'=>'total'];\n$kpis=[];")
s=s.replace('''<section class="panel ordesk-kpi-panel" data-personnel-snapshot="<?=adir_h(json_encode(['kpi'=>true,'rows'=>$kpis]))?>">''', '''<section class="panel ordesk-kpi-panel">''')
start=s.index('<?php foreach($kpis as $k):?>')
end=s.index("<?php foreach(['positions'",start)
s=s[:start]+'''<?php foreach($kpis as $k):?><article class="ordesk-kpi-card"><div><span><a href="<?=adir_h(adir_url(adir_list_params(array_replace(adir_filter_defaults(),['status'=>$k['label']]))))?>"><?=$k['label']?></a></span><strong><?=number_format($k['employees'])?></strong><small>Directory employees</small></div></article><?php endforeach;?></div>
<table hidden data-ordesk-table-snapshot="<?=adir_h(json_encode(['columns'=>[['key'=>'label','label'=>'Status'],['key'=>'employees','label'=>'Employees','numeric'=>true]],'rows'=>$kpis,'display'=>'total']))?>"></table></section>
'''+s[end:]
old="<?php endforeach;?></div>\n<?php echo odr_register_html"
new="""<?php endforeach;?>
<section class="panel directory-duration-summary"><div class="panel-head"><div><h2>Employment Duration Summary</h2><p class="sub">All Directory employees · As of <?=adir_h(adir_date_text($today))?></p></div></div>
<div class="table-wrap"><table data-ordesk-table-snapshot="<?=adir_h(json_encode($durationSnapshot))?>"><thead><tr><?php foreach($durationSnapshot['columns']as $column):?><th><?=adir_h($column['label'])?></th><?php endforeach;?></tr></thead><tbody><?php foreach($durationRows as $r):?><tr><?php foreach($durationSnapshot['columns']as $column):?><td><?=adir_h($r[$column['key']])?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div>
<p class="meta">Each average includes only the stated status with valid required dates. Missing or invalid dates are excluded. Same-day dates equal 0 elapsed days.</p></section></div>
<?php echo odr_register_html"""
assert old in s;s=s.replace(old,new)
p.write_text(s,encoding='utf-8')
