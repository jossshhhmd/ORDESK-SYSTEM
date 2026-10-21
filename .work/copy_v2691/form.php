<?php
require __DIR__.'/../../helpers/audit_personnel.php';
function adir_h($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="isolated-render-only">';}
function ordesk_password_policy_text(){return 'Use at least 12 characters, including uppercase, lowercase, a number, and a symbol.';}
$_SESSION=['user_id'=>0];
$editRow=($argv[1]??'')==='edit'?['id'=>2691,'employee_code'=>'TEST-2691','full_name'=>'Sample Audit Employee','position'=>'Audit Clerk (Internal)','mobile_original'=>'','mobile_number'=>'09123456789','status'=>'ACTIVE']:null;
$fieldValue=fn($key)=>$editRow[$key]??'';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Audit Directory | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<!-- patch-v2.691 -->
<meta name="ordesk-build" content="audit_directory V2.691">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="assets/dorm.css?v=2.626">
<link rel="stylesheet" href="assets/dashboard_kpi.css?v=2.689">
<link rel="stylesheet" href="assets/charges_dashboard.css?v=2.689">
<link rel="stylesheet" href="assets/charges_overview.css?v=2.689">
<link rel="stylesheet" href="assets/charges_graph_options.css?v=2.689">
<link rel="stylesheet" href="assets/audit_personnel.css?v=2.689">
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.687">
</head><body><div class="main">
<div class="panel">
    <div class="section-title"><div><h2><?php echo $editRow ? 'Edit ' . adir_h($editRow['employee_code']) : 'Add New'; ?></h2><div class="meta">Mobile numbers: separate two numbers with " - "; a missing leading 0 is added. Company email: one address per line.<?php echo $editRow ? ' Employee Code cannot be changed.' : ''; ?></div></div></div>
    <form method="post" data-busy-submit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_entry"><input type="hidden" name="id" value="<?php echo $editRow ? intval($editRow['id']) : 0; ?>">
        <div class="dashboard-filter-grid">
            <div class="form-group"><label>Employee Code *</label><input name="employee_code" value="<?php echo adir_h($fieldValue('employee_code')); ?>" maxlength="40" required<?php echo $editRow ? ' readonly' : ''; ?>></div>
            <div class="form-group"><label>Name *</label><input name="full_name" value="<?php echo adir_h($fieldValue('full_name')); ?>" maxlength="160" required></div>
            <div class="form-group"><label>Birth Date</label><input type="date" name="birth_date" value="<?php echo adir_h($fieldValue('birth_date')); ?>"></div>
            <div class="form-group"><label>Mobile Number</label><input name="mobile_number" value="<?php echo adir_h($fieldValue('mobile_number')); ?>" maxlength="120" placeholder="09xxxxxxxxx - 09xxxxxxxxx"></div>
            <div class="form-group"><label>Date Hired</label><input type="date" name="date_hired" value="<?php echo adir_h($fieldValue('date_hired')); ?>"></div>
            <div class="form-group"><label>Personal Email</label><input name="personal_email" value="<?php echo adir_h($fieldValue('personal_email')); ?>" maxlength="190"></div>
            <div class="form-group"><label for="personnelPosition">Position</label><select id="personnelPosition" name="position"><option value="">Not assigned</option><?php if($editRow && aper_position_review($fieldValue('position'))):?><option value="<?=adir_h($fieldValue('position'))?>" selected><?=adir_h($fieldValue('position'))?> (legacy - review required)</option><?php endif;?><?php foreach(aper_positions() as $p):?><option value="<?=adir_h($p)?>" <?=$fieldValue('position')===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select></div>
            <div class="form-group"><label>Status *</label><select name="status" required><?php foreach (['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER'] as $s): ?><option<?php echo ($fieldValue('status') ?: 'ACTIVE') === $s ? ' selected' : ''; ?>><?php echo $s; ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label>Resignation Date</label><input type="date" name="resignation_date" value="<?php echo adir_h($fieldValue('resignation_date')); ?>"></div>
            <div class="form-group"><label>Remarks</label><input name="status_remarks" value="<?php echo adir_h($fieldValue('status_remarks')); ?>" maxlength="1000" placeholder="Remarks for any employment status"></div>
            <div class="form-group"><label>Company Email</label><textarea name="company_email" rows="3" maxlength="1000"><?php echo adir_h($fieldValue('company_email')); ?></textarea></div>
            <div class="form-group"><label>Present Address</label><textarea name="present_address" rows="3" maxlength="500"><?php echo adir_h($fieldValue('present_address')); ?></textarea></div>
            <div class="form-group"><label>Permanent Address</label><textarea name="permanent_address" rows="3" maxlength="500"><?php echo adir_h($fieldValue('permanent_address')); ?></textarea></div>
        </div>
        <?php if ($editRow && $editRow['mobile_original'] !== '' && $editRow['mobile_original'] !== $editRow['mobile_number']): ?><div class="meta">Mobile as first entered: <?php echo adir_h($editRow['mobile_original']); ?></div><?php endif; ?>
        <div class="actions"><button class="btn btn-primary" type="submit"><?php echo $editRow ? 'Save Changes' : 'Add to Directory'; ?></button><a class="btn btn-light" href="audit_directory.php?view=list">Cancel</a></div>
    </form>
</div>

</div></body></html>