from pathlib import Path
root=Path(__file__).resolve().parents[2]
def write(path,s): (root/path).write_text(s,encoding='utf-8',newline='\n')
p=Path('helpers/audit_directory_dashboard.php');s=(root/p).read_text(encoding='utf-8-sig')
s=s.replace("['ACTIVE','RESIGN','AWOL','TRANSFER']", "['ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER']")
s=s.replace("'AWOL'=>'AWOL','TRANSFER'=>'Transferred'", "'AWOL'=>'AWOL','TERMINATED'=>'Terminated','TRANSFER'=>'Transferred'")
s=s.replace("'employees'=>$status==='ALL'?array_sum($scopeCounts):$scopeCounts[$status]", "'employees'=>$status==='ALL'?count(adir_unique_people($records)):$scopeCounts[$status]")
s=s.replace('<h2>Manpower Summary</h2><div', '''<div class="panel-head"><h2>Manpower Summary</h2><details class="adir-kpi-options"><summary>Customize Colors</summary><div class="adir-kpi-popover"><label>Color Preset<select data-kpi-preset><option value="default">ORDESK Default</option><option value="evergreen">Evergreen</option><option value="soft">Soft Professional</option></select></label><div class="adir-color-grid"><?php foreach($statusLabels as $key=>$label):?><label><?=adir_h($label)?><input type="color" data-kpi-color="<?=$key?>" aria-label="<?=$label?> accent color"></label><?php endforeach;?></div><button type="button" class="btn btn-light" data-kpi-reset>Restore Defaults</button></div></details></div><div''')
s=s.replace('<span class="kpi-icon"', '<span data-kpi-accent="<?=$k[\'status\']?>" class="kpi-icon"')
s=s.replace('<section class="panel overview-card cov-panel approved-trend-panel directory-position-card"', '<?php include __DIR__.\'/audit_directory_insights.php\'; ?>\n<section class="panel overview-card cov-panel directory-position-card"')
start=s.index('<section class="panel directory-duration-summary')
s=s[:start]+'''</div>
<?php $ctx['filters']=array_slice($ctx['filters'],0,4);$ctx['dataScope']=$scopeText.'; current Directory headcounts; documented employment dates; historical snapshots unavailable';echo odr_register_html(ob_get_clean(),$ctx); ?>
'''
write(p,s)
p=Path('audit_directory.php');s=(root/p).read_text(encoding='utf-8-sig')
s=s.replace('patch-v2.695','patch-v2.706').replace('audit_directory V2.695','audit_directory V2.706')
s=s.replace('assets/audit_directory.css?v=2.695','assets/audit_directory.css?v=2.706')
s=s.replace('assets/audit_directory_dashboard.js?v=2.695','assets/audit_directory_dashboard.js?v=2.706')
s=s.replace("['ACTIVE','RESIGN','AWOL','TRANSFER','ALL']", "['ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER','ALL']")
s=s.replace("['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER']", "['ACTIVE', 'RESIGN', 'AWOL', 'TERMINATED', 'TRANSFER']")
s=s.replace("'AWOL'=>'AWOL','TRANSFER'=>'Transferred'", "'AWOL'=>'AWOL','TERMINATED'=>'Terminated','TRANSFER'=>'Transferred'")
s=s.replace("['birth_date','date_hired','resignation_date','transfer_date']", "['birth_date','date_hired','resignation_date','transfer_date','awol_date','termination_date']")
s=s.replace('<form method="get" class="records-filter">','<form method="get" class="records-filter" data-directory-search-form><input type="hidden" name="layout" value="<?=adir_h($filters[\'layout\'])?>">')
s=s.replace('placeholder="Code, name, mobile, email, address" maxlength="80"></div>', 'placeholder="Code, name, mobile, email, address" maxlength="80"><button type="button" class="btn btn-light" data-directory-clear>Clear Search</button></div>')
s=s.replace('    <div class="directory-table-shell"><table class="directory-table">', '    <?php include __DIR__.\'/helpers/audit_directory_cards.php\'; ?>\n    <div class="directory-table-shell" <?=$filters[\'layout\']!==\'table\'?\'hidden\':\'\'?>>\n<table class="directory-table">',1)
s=s.replace('>View Details</a>', '>View Profile</a>')
s=s.replace('aria-label="View details for', 'data-profile-open aria-label="View details for')
needle='            <div class="form-group"><label>Remarks</label>'
s=s.replace(needle, '''            <div class="form-group"><label>AWOL Date</label><input type="date" name="awol_date" max="<?=adir_today()?>" value="<?=adir_h($fieldValue('awol_date'))?>"></div>
            <div class="form-group"><label>Termination Date</label><input type="date" name="termination_date" max="<?=adir_today()?>" value="<?=adir_h($fieldValue('termination_date'))?>"></div>
'''+needle)
s=s.replace('</body></html>', '''<dialog class="adir-profile-drawer" data-profile-drawer aria-labelledby="adirProfileTitle"><div class="adir-drawer-header"><h2 id="adirProfileTitle">Employee Profile</h2><button type="button" class="btn btn-light" data-profile-close aria-label="Close employee profile">Close</button></div><div data-profile-content></div></dialog>
<script src="assets/audit_directory_insights.js?v=2.706" defer></script>
</body></html>''')
write(p,s)
# Team behavior and V2.705 account-linking review remain intact; only shared presentation/profile links.
p=Path('audit_team.php');s=(root/p).read_text(encoding='utf-8-sig')
s=s.replace('<!-- patch-v2.705 -->','<!-- patch-v2.705 --><!-- patch-v2.706 -->')
s=s.replace('</head>','<link rel="stylesheet" href="assets/audit_directory.css?v=2.706"></head>')
s=s.replace('<article class="atl-account">','<article class="atl-account adir-profile-card"><span class="adir-avatar" aria-hidden="true"><?=adir_h(adir_initials($u[\'full_name\']))?></span>')
s=s.replace('<?php if(ordesk_can_manage_audit_personnel() && $u[\'role\']', '<?php if($u[\'employee_id\'] && ordesk_can_manage_audit_personnel()):?><a class="btn btn-light" href="<?=adir_h(adir_url([\'view\'=>\'details\',\'id\'=>(int)$u[\'employee_id\']]))?>">View Profile</a><?php endif;?>\n<?php if(ordesk_can_manage_audit_personnel() && $u[\'role\']')
write(p,s)
