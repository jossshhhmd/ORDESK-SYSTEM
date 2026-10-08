<?php
$form = $editRecord ?: [];
$entryType = $editRecord ? $editRecord['category'] : (in_array($type, ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES'], true) ? $type : '');
$retry = $_SESSION['acd_entry_retry'] ?? null;
unset($_SESSION['acd_entry_retry']);
if (is_array($retry) && intval($retry['record_id'] ?? 0) === intval($_GET['record'] ?? 0)) {
    $form = array_replace($form, $retry);
    $entryType = in_array($retry['category'] ?? '', ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES'], true) ? $retry['category'] : '';
}
?>
<div class="panel charges-details">
    <div class="section-title">
        <div><h2><?php echo $editRecord ? 'Edit Charges Details' : 'Charges Details'; ?></h2>
            <div class="meta">Enter employee details, then select the charges type.</div></div>
        <a class="btn btn-light" href="charges_monitoring.php?view=records&amp;type=ALL">Open Records</a>
    </div>
    <form method="POST" enctype="multipart/form-data" id="chargeForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_record">
        <input type="hidden" name="charges_details" value="1">
        <input type="hidden" name="record_id" value="<?php echo intval($editRecord['id'] ?? 0); ?>">
        <h3 class="acd-heading">Employee details</h3>
        <div class="form-grid acd-employee-grid">
<div class="form-group"><label for="employeeCode">Employee Code</label><input list="employeeCodeList" id="employeeCode" name="employee_code" value="<?php echo acm_h($form['employee_code']??''); ?>"></div>
            <div class="form-group"><label for="employeeName">Employee Name *</label><input id="employeeName" name="employee_name" required value="<?php echo acm_h($form['employee_name']??''); ?>"></div>
            <div class="form-group"><label for="employeeStatus">Employee Status</label><select id="employeeStatus" name="employee_status"><option value="">Select Employee Status</option><?php $currentEmployeeStatus=strtoupper((string)($form['employee_status']??''));if($currentEmployeeStatus!==''&&!in_array($currentEmployeeStatus,$employeeStatusOptions,true))$employeeStatusOptions[]=$currentEmployeeStatus;foreach($employeeStatusOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentEmployeeStatus===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="acd_charge_status">Charges Status</label><input id="acd_charge_status" name="charge_status" placeholder="Active, deducted, etc." value="<?php echo acm_h($form['charge_status']??''); ?>"></div>

        </div>
        <h3 class="acd-heading">Charge information</h3>
<div class="form-grid"><div class="form-group"><label for="acd_transaction_date">Transaction Date</label><input type="date" id="acd_transaction_date" name="transaction_date" value="<?php echo acm_h($form['transaction_date']??date('Y-m-d')); ?>"></div>
            <div class="form-group"><label for="acd_business_group">SW / Ocampos</label><select id="acd_business_group" name="business_group" id="businessGroup"><option value="">Select</option><?php foreach($businessGroupOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo strtoupper($form['business_group']??'')===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="branchSection">Branch / Section *</label><select id="branchSection" name="branch_section" required><option value="">Select Branch / Section</option><?php $currentBranch=strtoupper((string)($form['branch_section']??''));if($currentBranch!==''&&!in_array($currentBranch,$branchOptions,true))$branchOptions[]=$currentBranch;foreach($branchOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentBranch===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="areaHo">Area / H.O</label><select id="areaHo" name="area_ho"><option value="">Select Area / H.O</option><?php $currentArea=acm_normalize_area_ho($form['area_ho']??'');if($currentArea!==''&&!in_array($currentArea,$areaOptions,true))$areaOptions[]=$currentArea;foreach($areaOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentArea===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="company">Company</label><select id="company" name="company"><option value="">Select Company</option><?php $currentCompany=acm_normalize_company($form['company']??'');if(!isset($companyOptionMap[$currentCompany]))$currentCompany='';foreach($companyOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentCompany===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="acd_control_no">Control No.</label><input id="acd_control_no" name="control_no" value="<?php echo acm_h($form['control_no']??''); ?>"></div>

            <div class="form-group"><label for="chargesType">Charges Type *</label>
                <select id="chargesType" name="category" required>
                    <option value="">Select Charges Type</option>
                    <?php foreach (['LOST_PRODUCT'=>'Lost Product','SR'=>'SR','ACCOUNTABILITY'=>'Accountability','OTHER_CHARGES'=>'Other Charges'] as $key=>$label): ?>
                    <option value="<?php echo acm_h($key); ?>" <?php echo $entryType===$key?'selected':''; ?>><?php echo acm_h($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <fieldset class="acd-type" data-charge-type="SR" <?php echo $entryType==='SR'?'':'hidden disabled'; ?>>
            <legend>SR details</legend><div class="form-grid">
<div class="form-group"><label for="acd_negative_category">Negative Variance Category</label><select id="acd_negative_category" name="negative_category"><option value="">Select Category</option><?php $currentNeg=strtoupper((string)($form['negative_category']??''));if($currentNeg!==''&&!in_array($currentNeg,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentNeg;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentNeg===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="acd_code_negative">Negative Variance Code *</label><input id="acd_code_negative" name="code_negative" required value="<?php echo acm_h($form['code_negative']??''); ?>"></div>
            <div class="form-group"><label for="acd_qty_negative">Negative Qty *</label><input type="number" min="0.01" step="0.01" id="acd_qty_negative" name="qty_negative" required value="<?php echo acm_h($form['qty_negative']??''); ?>"></div>
            <div class="form-group"><label for="acd_positive_category">Positive Variance Category</label><select id="acd_positive_category" name="positive_category"><option value="">Select Category</option><?php $currentPos=strtoupper((string)($form['positive_category']??''));if($currentPos!==''&&!in_array($currentPos,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentPos;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentPos===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="acd_code_positive">Positive Variance Code *</label><input id="acd_code_positive" name="code_positive" required value="<?php echo acm_h($form['code_positive']??''); ?>"></div>
            <div class="form-group"><label for="acd_qty_positive">Positive Qty *</label><input type="number" min="0.01" step="0.01" id="acd_qty_positive" name="qty_positive" required value="<?php echo acm_h($form['qty_positive']??''); ?>"></div>

            </div>
        </fieldset>
        <fieldset class="acd-type" data-charge-type="LOST_PRODUCT ACCOUNTABILITY OTHER_CHARGES" <?php echo in_array($entryType,['LOST_PRODUCT','ACCOUNTABILITY','OTHER_CHARGES'],true)?'':'hidden disabled'; ?>>
            <legend id="chargeTypeHeading">Charge details</legend><div class="form-grid">
<div class="form-group"><label for="acd_detail_category">Category</label><select id="acd_detail_category" name="detail_category"><option value="">Select Category</option><?php $currentDetail=strtoupper((string)($form['detail_category']??''));if($currentDetail!==''&&!in_array($currentDetail,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentDetail;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentDetail===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="acd_code">Code / Description</label><input id="acd_code" name="code" value="<?php echo acm_h($form['code']??''); ?>"></div>
            <div class="form-group"><label for="acd_particular"><?php echo $entryType==='ACCOUNTABILITY'?'Particular *':'Particular / Details'; ?></label><input id="acd_particular" name="particular" <?php echo $entryType==='ACCOUNTABILITY'?'required':''; ?> value="<?php echo acm_h($form['particular']??''); ?>"></div>
            <div class="form-group"><label for="acd_quantity">Quantity *</label><input type="number" min="0.01" step="0.01" id="acd_quantity" name="quantity" required value="<?php echo acm_h($form['quantity']??'1'); ?>"></div>
            </div>
        </fieldset>
        <h3 class="acd-heading">Amount and supporting details</h3>
        <div class="form-grid">

<div class="form-group"><label for="acd_charge_amount">Charge Amount *</label><input type="number" min="0.01" step="0.01" id="acd_charge_amount" name="charge_amount" required value="<?php echo acm_h($form['charge_amount']??''); ?>"></div>
            <div class="form-group"><label for="acd_attachment">Attachment</label><input type="file" id="acd_attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div>
            <div class="form-group acd-wide"><label for="acd_remarks">Remarks</label><textarea id="acd_remarks" name="remarks"><?php echo acm_h($form['remarks']??''); ?></textarea></div>
        </div>
        <div class="actions acd-actions">
            <label class="checkline"><input type="checkbox" name="allow_duplicate" value="1" <?php echo !empty($form['allow_duplicate'])?'checked':''; ?>> Allow duplicate after review</label>
            <button class="btn btn-light" name="save_mode" value="DRAFT">Save Draft</button>
            <button class="btn btn-primary" name="save_mode" value="POSTED" onclick="return confirm('Post these Charges Details? Posted financial fields cannot be directly edited.');">Save &amp; Post</button>
            <?php if($editRecord): ?><a class="btn btn-light" href="charges_monitoring.php?view=records&amp;type=<?php echo acm_h($type); ?>&amp;record=<?php echo intval($editRecord['id']); ?>">Cancel Edit</a><?php endif; ?>
        </div>
    </form>
</div>
<script src="assets/charges_details.js?v=531" defer></script>
