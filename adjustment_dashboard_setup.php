<?php
/* V2.472: Explicit preparation of joint filter summaries. */
/* V2.471: Explicit System Admin Company mapping and prepared year summaries. */
require_once __DIR__.'/helpers/bootstrap.php';ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/admin_user_control.php';
ordesk_require_module_access('ADJUSTMENT_REPORT');ordesk_require_module_manage_on_post('ADJUSTMENT_REPORT');require_csrf_for_post();
$role=strtoupper(trim((string)($_SESSION['role']??'')));
$isAdmin=$role==='ADMIN'||(function_exists('ordesk_admin_mode_active')&&ordesk_admin_mode_active()&&function_exists('ordesk_workspace_actor_is_system_admin')&&ordesk_workspace_actor_is_system_admin());
if(!$isAdmin)ordesk_forbidden('Only System Admin can prepare Dashboard summaries or map Company.');
require_once __DIR__.'/helpers/adjustment_report.php';require_once __DIR__.'/helpers/adjustment_dashboard_summaries.php';require_once __DIR__.'/helpers/adjustment_dimensions.php';
header('Cache-Control: private, no-store');
$year=intval($_POST['year']??$_GET['year']??date('Y'));if($year<2000||$year>2100){http_response_code(400);exit('Choose a valid reporting year.');}
$message='';$error='';$pack=null;$catalog=null;
try{
    $catalog=arm_dims_catalog($conn);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $action=$_POST['action']??'';
        if($action==='prepare'){$result=arm_dims_prepare($conn,$year,$catalog);$message='Saved and verified '.$year.': '.number_format($result['records']).' records, '.number_format($result['groups']).' grouped rows.';}
        elseif($action==='map_company'){
            arm_dims_save_alias($conn,(string)($_POST['source_value']??''),(string)($_POST['company_name']??''),$catalog);
            $catalog=arm_dims_catalog($conn);$message='Company mapping saved. Prepare every reporting year that Audit will use again before using the updated performance totals.';
        }else throw new InvalidArgumentException('Unknown setup action.');
    }
}catch(Throwable $e){$error=$e->getMessage();}
// A failed preparation must still display the previous verified year summary.
if($catalog!==null){try{$pack=arm_dims_read($conn,$year,$catalog);}catch(Throwable $e){if($error==='')$error=$e->getMessage();}}
$sources=$pack['raw_companies']??arm_dims_sources($conn,$year);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Adjustment Dashboard Setup</title>
<style>body{font-family:Segoe UI,Arial,sans-serif;margin:0;background:#f4f7fb;color:#17376c}main{max-width:1000px;margin:30px auto;padding:20px}.panel{background:white;padding:20px;border:1px solid #dce6f5;border-radius:14px;margin:15px 0}label{display:block;font-weight:700;margin:12px 0 5px}input,select,button{padding:10px;border:1px solid #cbd8eb;border-radius:8px;max-width:100%;box-sizing:border-box}button{background:#245ac4;color:white;font-weight:700;cursor:pointer;margin-top:12px}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:9px;border-bottom:1px solid #edf1f7;overflow-wrap:anywhere}.ok{color:#157541}.error{color:#b42318}.row{display:flex;gap:12px;align-items:end;flex-wrap:wrap}</style></head><body><main>
<a href="adjustment_report.php?view=dashboard&amp;year=<?php echo $year; ?>">← Report Dashboard</a>
<h1>Adjustment Dashboard Setup</h1>
<p>Prepare each reporting year once, then again after record/import changes or Company mapping changes. Prepared results support combined Year/Quarter/Month, Company, SW/Ocampos, Inventory Category, Location, Warehouse, Reason, Adjustment Type, Record Type, Source and Quality filters. Typed Search uses a separate grouped lookup.</p>
<?php if($message): ?><p class="ok" role="status"><?php echo arm_h($message); ?></p><?php endif; ?>
<?php if($error): ?><p class="error" role="alert"><?php echo arm_h($error); ?></p><?php endif; ?>
<section class="panel"><h2>Prepared year: <?php echo $year; ?></h2><p><b><?php echo $pack!==null?(($pack['version']??1)===2?'Current and validated · Mixed filters ready':'Previous format · Prepare this year again'):'Unavailable or stale'; ?></b></p>
<form method="GET" class="row"><label>Year <input type="number" name="year" min="2000" max="2100" value="<?php echo $year; ?>" required></label><button type="submit">Check year</button></form>
<form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="year" value="<?php echo $year; ?>"><input type="hidden" name="action" value="prepare"><button type="submit">Prepare <?php echo $year; ?> Dashboard</button></form>
<p>Preparation reads grouped committed data and can take time. Failed or oversized results never replace a verified result with partial data. No Adjustment records are edited or deleted.</p></section>
<section class="panel"><h2>Company from the same master as Charges</h2><p>SW/Ocampos is a separate group. Corporate Company matches the raw Subsidiary by master name/code or an unambiguous punctuation and CORP/CORPORATION spelling match. Unmatched sources remain UNMAPPED. If the actual Company is absent, add or activate it in the Audit Company master first. Use mapping only for a confirmed alternate source name or code.</p>
<form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="map_company"><input type="hidden" name="year" value="<?php echo $year; ?>">
<label for="source_value">Raw Subsidiary / Company code</label><input id="source_value" name="source_value" maxlength="120" list="companySources" placeholder="Exact source value" required>
<label for="company_name">Corporate Company</label><select id="company_name" name="company_name" required><option value="">Choose Company...</option><?php foreach($catalog['names']??[] as $name): ?><option value="<?php echo arm_h($name); ?>"><?php echo arm_h($name); ?></option><?php endforeach; ?></select><br><button type="submit">Save Company mapping</button></form>
<datalist id="companySources"><?php foreach($sources as $r): ?><option value="<?php echo arm_h($r['source_value']); ?>"></option><?php endforeach; ?></datalist>
<?php if($sources): ?><h3>Actual sources in <?php echo $year; ?></h3><p>Source codes remain available while Company mappings are edited. Prepare the year again to publish the updated Company totals.</p><table><thead><tr><th>Raw Subsidiary</th><th>Company</th><th>Records</th></tr></thead><tbody>
<?php foreach($sources as $r): ?><tr><td><?php echo arm_h($r['source_value']?:'(blank)'); ?></td><td><?php echo arm_h($catalog!==null?arm_dims_match_company($r['source_value'],$catalog):'UNMAPPED'); ?></td><td><?php echo number_format((int)$r['records']); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<?php if(!empty($catalog['aliases'])): ?><h3>Explicit source mappings</h3><table><thead><tr><th>Source</th><th>Company</th></tr></thead><tbody><?php foreach($catalog['aliases'] as $r): ?><tr><td><?php echo arm_h($r['source_key']); ?></td><td><?php echo arm_h($r['company_name']); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
</section></main></body></html>
