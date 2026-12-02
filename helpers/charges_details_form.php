<?php
if ($editRecord) {
    $entryPair = acd_pair($conn, intval($editRecord['id']));
    if ($entryPair) $editRecord = acm_get_record($conn, intval($entryPair['financial_charge_id']));
}
$form = $editRecord ?: [];
$entryCatalog = acd_entry_catalog();
$businessGroupOptions = ['SW','OCAMPOS'];
$hoDepartments = acm_ho_departments();
$retailAreas = acm_retail_areas();
$isRetailActor = (($acmActor['kind'] ?? '') === 'RETAIL');
$entryType = $editRecord ? $editRecord['category'] : (in_array($type, ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES','NOT_APPLICABLE'], true) ? $type : '');
$retry = $_SESSION['acd_entry_retry'] ?? null;
unset($_SESSION['acd_entry_retry']);
if (is_array($retry) && intval($retry['record_id'] ?? 0) === intval($_GET['record'] ?? 0)) {
    $form = array_replace($form, $retry);
    $entryType = in_array($retry['category'] ?? '', ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES','NOT_APPLICABLE'], true) ? $retry['category'] : '';
}
// Location state: blank for a new entry (no auto-fill); derived from the saved row when editing.
$curBranch = strtoupper(trim((string)($form['branch_section'] ?? '')));
$curArea = acm_normalize_area_ho($form['area_ho'] ?? '');
if ($isRetailActor) {
    $curBranch = strtoupper((string)($acmActor['branch'] ?? ''));
    $curArea = $entryCatalog['branches'][$curBranch]['area'] ?? $curArea;
}
$formDept = $formSection = '';
if (isset($hoDepartments[$curBranch])) $formDept = $curBranch;
else foreach ($hoDepartments as $deptName => $deptSections) {
    if (in_array($curBranch, $deptSections, true)) { $formDept = $deptName; $formSection = $curBranch; break; }
}
if (isset($hoDepartments[$form['ho_department'] ?? ''])) { $formDept = $form['ho_department']; $formSection = (string)($form['ho_section'] ?? ''); }
$formLoc = $isRetailActor ? 'RETAIL' : strtoupper((string)($form['location'] ?? ''));
if (!in_array($formLoc, ['HO','RETAIL'], true)) $formLoc = ($curArea === 'H.O' || $formDept !== '') ? 'HO' : ($curBranch !== '' ? 'RETAIL' : '');
$formArea = $formLoc === 'RETAIL' ? ($entryCatalog['branches'][$curBranch]['area'] ?? $curArea) : '';
$formBranch = $formLoc === 'RETAIL' ? $curBranch : '';
$areaList = $retailAreas;
if ($formArea !== '' && !in_array($formArea, $areaList, true)) $areaList[] = $formArea;
$branchList = [];
foreach ($entryCatalog['branches'] as $code => $info) if ($formArea !== '' && $info['area'] === $formArea) $branchList[] = $code;
if ($formBranch !== '' && !in_array($formBranch, $branchList, true)) $branchList[] = $formBranch;
$acdSel = static function (array $values, $selected) {
    $html = '';
    foreach ($values as $v) $html .= '<option value="' . acm_h($v) . '"' . ((string)$v === (string)$selected ? ' selected' : '') . '>' . acm_h($v) . '</option>';
    return $html;
};
if (isset($form['charge_amount'])) $form['charge_amount'] = ltrim((string)$form['charge_amount'], '-'); // a Reversal is stored negative; the form always shows the typed positive amount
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
            <div class="form-group"><label for="acd_charge_status">Charges Status</label><?php echo acm_charge_status_select($form['charge_status']??'', 'acd_charge_status'); ?></div>

        </div>
        <h3 class="acd-heading">Charge information</h3>
<div class="form-grid"><div class="form-group"><label for="acd_transaction_date">Transaction Date</label><input type="date" id="acd_transaction_date" name="transaction_date" value="<?php echo acm_h($form['transaction_date']??date('Y-m-d')); ?>"></div>
            <div class="form-group"><label for="businessGroup">SW / Ocampos</label><select id="businessGroup" name="business_group"><option value="">Select</option><?php foreach($businessGroupOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo strtoupper($form['business_group']??'')===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div>
            <div class="form-group acd-wide"><span class="acd-loc-label" id="acdLocLabel">Location *</span>
                <div class="acd-loc-group" role="group" aria-labelledby="acdLocLabel">
                    <button type="button" class="acd-loc" data-loc="HO" aria-pressed="<?php echo $formLoc==='HO'?'true':'false'; ?>" <?php echo $isRetailActor?'disabled':''; ?>>H.O</button>
                    <button type="button" class="acd-loc" data-loc="RETAIL" aria-pressed="<?php echo $formLoc==='RETAIL'?'true':'false'; ?>">Retail</button>
                </div>
                <input type="hidden" name="location" id="acdLocation" value="<?php echo acm_h($formLoc); ?>">
                <div class="meta acd-loc-error" id="acdLocError" role="alert" hidden>Select a Location.</div>
            </div>
            <input type="hidden" name="area_ho" id="acdAreaValue" value="<?php echo acm_h($formLoc==='HO'?'H.O':$formArea); ?>">
            <input type="hidden" name="branch_section" id="acdBranchValue" value="<?php echo acm_h($formLoc==='HO'?($formSection?:($formDept?:$curBranch)):$formBranch); ?>">
            <div class="form-group" data-loc-field="HO" <?php echo $formLoc==='HO'?'':'hidden'; ?>><label for="acdDepartment">Department *</label><select id="acdDepartment" name="ho_department" <?php echo $formLoc==='HO'?'required':'disabled'; ?>><option value="">Select Department</option><?php echo $acdSel(array_keys($hoDepartments), $formDept); ?></select></div>
            <div class="form-group" id="acdSectionGroup" <?php echo ($formLoc==='HO'&&!empty($hoDepartments[$formDept]))?'':'hidden'; ?>><label for="acdSection">Section</label><select id="acdSection" name="ho_section"><option value="">Select Section</option><?php echo $acdSel($hoDepartments[$formDept] ?? [], $formSection); ?></select></div>
            <div class="form-group" data-loc-field="RETAIL" <?php echo $formLoc==='RETAIL'?'':'hidden'; ?>><label for="acdArea">Area *</label><select id="acdArea" data-locked="<?php echo $isRetailActor?'1':'0'; ?>" <?php echo $formLoc==='RETAIL'&&!$isRetailActor?'required':'disabled'; ?>><option value="">Select Area</option><?php echo $acdSel($areaList, $formArea); ?></select></div>
            <div class="form-group" data-loc-field="RETAIL" <?php echo $formLoc==='RETAIL'?'':'hidden'; ?>><label for="acdBranch">Branch *</label><select id="acdBranch" data-locked="<?php echo $isRetailActor?'1':'0'; ?>" <?php echo $formLoc==='RETAIL'&&!$isRetailActor?'required':'disabled'; ?>><option value="">Select Branch</option><?php echo $acdSel($branchList, $formBranch); ?></select></div>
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
            <?php if($isAudit): ?><label class="checkline"><input type="checkbox" name="allow_duplicate" value="1" <?php echo !empty($form['allow_duplicate'])?'checked':''; ?>> Allow duplicate after review</label><?php endif; ?>
            <button class="btn btn-light" name="save_mode" value="DRAFT">Draft</button>
            <button class="btn btn-primary" name="save_mode" value="SUBMITTED">Submit</button>
            <?php if($editRecord): ?><a class="btn btn-light" href="charges_monitoring.php?view=records&amp;type=<?php echo acm_h($type); ?>&amp;record=<?php echo intval($editRecord['id']); ?>">Cancel Edit</a><?php endif; ?>
        </div>
    </form>
</div>
<script type="application/json" id="chargesEntryCatalog"><?php echo json_encode($entryCatalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<script type="application/json" id="chargesHoDepartments"><?php echo json_encode($hoDepartments, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<script type="application/json" id="chargesInitialItems"><?php echo json_encode($initialItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
<script src="assets/charges_details.js?v=833" defer></script>
