<?php
// Synthetic/read-only verification: no bootstrap, session or database.
function arm_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
require __DIR__ . '/../../helpers/adjustment_overview.php';
$scenario = $_GET['scenario'] ?? 'a';
$id = ['a'=>'company','b'=>'locations','c'=>'type'][$scenario];
$workspace = $_GET['workspace'] ?? ($scenario==='c'?'analysis':'location_company');
$years = $scenario==='b' ? [2026,2025] : [2026];
$aov_years = isset($_GET['year']) ? [(int)$_GET['year']] : $years;
$scale = ($aov_years[0]===2025 ? .5 : 1);
$values=[[-1801.3,0,0,200.1,0,0,-50.2,0,0,8000,0,0],[100.1,0,0,200.2,0,0,300.3,0,0,-99.4,0,0],[-.1,0,0,.2,0,0,-.3,0,0,.4,0,0]];
$rows=[];$periods=[];
foreach($values as $i=>$numbers){
    $label=['ALPHA','BETA','GAMMA'][$i];
    $rows[]=['label'=>$label,'full_label'=>$label,'qty'=>array_sum($numbers)*$scale,'sku'=>(12+$i)*$scale,'records'=>12+$i];
    foreach($numbers as $m=>$n) $periods[$m+1][]=['label'=>$label,'qty_total'=>$n*$scale,'sku_total'=>(1+$i)*$scale,'records'=>1+$i];
}
$title=['a'=>'Company Performance','b'=>'All Transacting Locations','c'=>'Type of Adjustment'][$scenario];
ob_start();
aov_panel(['id'=>$id,'title'=>$title,'subtitle'=>'Synthetic verification · no account/database writes','rows'=>$rows,'default'=>'table','seriesNoun'=>'group','periodNoun'=>'groups','periods'=>$periods,'scope'=>implode(' + ',$aov_years)]);
$panel=ob_get_clean();
if(isset($_GET['ajax'])) {header('Content-Type: application/json');header('X-ORDESK-Dashboard-Source: synthetic');echo json_encode(['html'=>$panel]);exit;}
$context=['version'=>1,'module'=>'adjustment','accountId'=>0,'workspace'=>$workspace,'workspaceName'=>$workspace,'reportTitle'=>'Adjustment Report','generatedBy'=>'Synthetic verification','generated'=>'2026-10-20','reportLayout'=>'audit','sections'=>[['id'=>$id,'name'=>$title]],'filters'=>[['label'=>'Year','value'=>implode(' + ',$years)]]];
?>
<!doctype html><html><head><meta charset="utf-8"><title>V2.687 synthetic scenario <?php echo $scenario;?></title>
<link rel="stylesheet" href="../../assets/adjustment_overview.css"><link rel="stylesheet" href="../../assets/dashboard_report_export.css">
<style>body{font-family:Segoe UI,Arial;background:#f4f7fb;color:#17376c;margin:24px}.panel{background:white;border:1px solid #e0e8f7;border-radius:18px;padding:20px}.panel-head{display:flex;justify-content:space-between}.aov-chart{overflow:auto}h1{font-size:20px}button{cursor:pointer} .sub{color:#6b7890}</style></head><body>
<h1>V2.687 · SYNTHETIC / READ-ONLY · Scenario <?php echo $scenario;?></h1><button data-open-report>Download Report</button>
<div id="adjustmentDashboardContent" class="adjustment-dashboard dashboard-content" data-ordesk-report-root data-report-manifest="synthetic" data-report-csrf="synthetic" data-workspace="<?php echo $workspace;?>" data-report-context="<?php echo arm_h(json_encode($context));?>" data-year-switch="<?php echo arm_h(json_encode(['kind'=>'adjustment','selected'=>$years]));?>">
<?php if(($workspace===($scenario==='c'?'analysis':'location_company'))) echo str_replace('<section class=', '<section data-report-section-id="'.$id.'" class=', $panel); ?></div>
<script>
// Only accelerate the exporter's polling of known-empty synthetic workspaces.
const realSetTimeout=window.setTimeout.bind(window); window.setTimeout=(fn,ms,...args)=>realSetTimeout(fn,ms===250?0:ms,...args);
const scenario=<?php echo json_encode($scenario);?>,id=<?php echo json_encode($id);?>;
const state={type:'table',metric:scenario==='c'?'both':'qty',display:scenario==='c'?'both':'total',pmode:scenario==='a'?'quarterly':'monthly',compare:scenario==='c'?'combined':'side',psel:{quarterly:scenario==='a'?[1,2,3]:null,monthly:null},hidden:[]};
const prefs=window.top.fixturePrefs||(window.top.fixturePrefs=new Map());
window.ORDESKPrefs={getItem:key=>prefs.get(key)||(key.includes('visual.v617')?JSON.stringify(state):null),setItem:(key,value)=>prefs.set(key,value),removeItem:key=>prefs.delete(key)};
</script><script src="../../assets/dashboard_table_totals.js"></script><script src="../../assets/adjustment_overview.js"></script><script src="../../assets/dashboard_report_export.js"></script></body></html>
