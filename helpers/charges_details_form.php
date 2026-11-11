<?php
if ($editRecord) {
    $entryPair = acd_pair($conn, intval($editRecord['id']));
    if ($entryPair) $editRecord = acm_get_record($conn, intval($entryPair['financial_charge_id']));
}
$form = $editRecord ?: [];
$entryCatalog = acd_entry_catalog();
$branchOptions = array_keys($entryCatalog['branches']);
$businessGroupOptions = ['SW','OCAMPOS'];
foreach ($entryCatalog['branches'] as $branchInfo) {
    $areaOptions[] = $branchInfo['area'];
}
$areaOptions = array_values(array_unique($areaOptions));
sort($areaOptions, SORT_NATURAL | SORT_FLAG_CASE);
$entryType = $editRecord ? $editRecord['category'] : (in_array($type, ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES','NOT_APPLICABLE'], true) ? $type : '');
$retry = $_SESSION['acd_entry_retry'] ?? null;
unset($_SESSION['acd_entry_retry']);
if (is_array($retry) && intval($retry['record_id'] ?? 0) === intval($_GET['record'] ?? 0)) {
    $form = array_replace($form, $retry);
    $entryType = in_array($retry['category'] ?? '', ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES','NOT_APPLICABLE'], true) ? $retry['category'] : '';
}
$initialItems = $form['items'] ?? ($editRecord ? aci_load($conn, intval($editRecord['id'])) : []);
$legacyPriceNotice = false;
if (!$initialItems && $editRecord) {
    $legacy = $form;
    $legacy['amount'] = number_format((float)$form['charge_amount'], 2, '.', '');
    if ($entryType === 'SR' && abs((float)$legacy['amount'] - (float)$form['charge_amount']) > 0.000001) {
        $legacy['amount'] = '';
        $legacyPriceNotice = true;
    }
    $qty = (float)$form['quantity'];
    $price = $qty > 0 ? round((float)$form['charge_amount'] / $qty, 2) : 0;
    $legacy['unit_price'] = ($price > 0 && abs(round($price * $qty, 2) - (float)$form['charge_amount']) < 0.000001) ? number_format($price, 2, '.', '') : '';
    $legacyPriceNotice = $legacyPriceNotice || ($entryType !== 'SR' && $legacy['unit_price'] === '');
    $initialItems = [$legacy];
}
$typeCategories = $entryCatalog['categories'][$entryType] ?? [];
$negativeCategoryOptions = $typeCategories['negative'] ?? [];
$positiveCategoryOptions = $typeCategories['positive'] ?? [];
$detailCategoryOptions = $typeCategories['detail'] ?? [];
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
            <div class="form-group"><label for="businessGroup">SW / Ocampos</label><select id="businessGroup" name="business_group"><option value="">Select</option><?php foreach($businessGroupOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo strtoupper($form['business_group']??'')===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="branchSection">Branch / Section *</label><select id="branchSection" name="branch_section" required><option value="">Select Branch / Section</option><?php $currentBranch=strtoupper((string)($form['branch_section']??''));if($currentBranch!==''&&!in_array($currentBranch,$branchOptions,true))$branchOptions[]=$currentBranch;foreach($branchOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentBranch===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="areaHo">Area / H.O</label><select id="areaHo" name="area_ho"><option value="">Select Area / H.O</option><?php $currentArea=acm_normalize_area_ho($form['area_ho']??'');if($currentArea!==''&&!in_array($currentArea,$areaOptions,true))$areaOptions[]=$currentArea;foreach($areaOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentArea===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="company">Company</label><select id="company" name="company"><option value="">Select Company</option><?php $currentCompany=acm_normalize_company($form['company']??'');if(!isset($companyOptionMap[$currentCompany]))$currentCompany='';foreach($companyOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentCompany===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group"><label for="acd_control_no">Control No.</label><input id="acd_control_no" name="control_no" value="<?php echo acm_h($form['control_no']??''); ?>"></div>

            <div class="form-group"><label for="chargesType">Charges Type *</label>
                <select id="chargesType" name="category" required>
                    <option value="">Select Charges Type</option>
                    <?php foreach (['LOST_PRODUCT'=>'Lost Product','SR'=>'SR','ACCOUNTABILITY'=>'Accountability','OTHER_CHARGES'=>'Other Charges','NOT_APPLICABLE'=>'N/A'] as $key=>$label): ?>
                    <option value="<?php echo acm_h($key); ?>" <?php echo $entryType===$key?'selected':''; ?>><?php echo acm_h($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <fieldset class="acd-type" id="chargeItemsSection" <?php echo $entryType && $entryType !== 'NOT_APPLICABLE' ? '' : 'hidden disabled'; ?>>
            <legend id="chargeTypeHeading">Charge items</legend>
            <p class="meta" id="itemInstructions">Add each category as its own item.</p>
            <?php if ($legacyPriceNotice): ?><p class="meta">Saved charge amount: <?php echo acm_h($form['charge_amount']); ?>. Review and enter the <?php echo $entryType === 'SR' ? 'Amount' : 'Unit Price'; ?> before saving; the saved amount cannot be reproduced exactly at two-decimal precision.</p><?php endif; ?>
            <input type="hidden" name="item_count" id="chargeItemCount" value="0">
            <noscript>Enable JavaScript to add and calculate charge items.</noscript>
            <div id="chargeItems"></div>
            <button type="button" class="btn btn-light" id="addChargeItem">+ Add Item</button>
            <div class="meta" id="chargeItemStatus" role="status" aria-live="polite"></div>
        </fieldset>
        <h3 class="acd-heading">Amount and supporting details</h3>
        <div class="form-grid">

<div class="form-group"><label for="acd_charge_amount">Total Charge Amount</label><input type="number" min="0.01" step="0.01" id="acd_charge_amount" name="charge_amount" readonly aria-describedby="chargeTotalHelp" value="<?php echo acm_h($form['charge_amount']??''); ?>"></div>
            <p class="meta acd-wide" id="chargeTotalHelp">Automatically computed from the item amounts above.</p>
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
<script type="application/json" id="chargesEntryCatalog"><?php echo json_encode($entryCatalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<script type="application/json" id="chargesInitialItems"><?php echo json_encode($initialItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<script src="assets/charges_details.js?v=831" defer></script>
