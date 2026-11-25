<?php /* V2.863/V2.964: Transpo Liquidation workspace. Required inside .mk by audit_calendar.php when workspace=transpo. Tabs: Releases, P2P rates, Download report. Raw TC / System Admin get all three; other Audit managers get P2P rates read-only. */
if (!$canManage) ordesk_forbidden('Only Audit managers can open Transpo Liquidation.');
$atrTc = acal_can_reset_import();
$atrTab = $atrTc ? (string) ($_GET['tab'] ?? 'releases') : 'rates';
if (!in_array($atrTab, ['releases', 'rates', 'report'], true)) $atrTab = 'releases';
$atrError = '';
$atrReady = atr_ready($conn);
$atrRows = $atrWeeks = [];
$atrOpen = null;
try { $atrWeek = atr_week_start(is_string($_GET['week'] ?? null) ? $_GET['week'] : date('Y-m-d')); }
catch (Throwable $e) { $atrWeek = atr_week_start(date('Y-m-d')); $atrError = 'That week is not valid, so this week is shown.'; }
$atrWeekEnd = atr_week_end($atrWeek);
$atrOpenId = (int) ($_GET['open'] ?? 0);
if ($atrReady) {
    try {
        $atrRows = atr_week($conn, $atrWeek);
        $atrWeeks = atr_weeks($conn, 26);
        if ($atrOpenId > 0) $atrOpen = atr_release($conn, $atrOpenId);
    } catch (Throwable $e) {
        error_log('ORDESK transpo view: ' . $e->getMessage());
        $atrError = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getMessage() : 'Transpo could not be loaded. Please retry.';
    }
}
$atrStatuses = atr_statuses();
$atrLineStatus = atr_line_statuses();
$atrKinds = atr_file_kinds();
$atrUrl = function (array $q) { return acal_h('audit_calendar.php?' . http_build_query($q)); };
$atrLink = function (array $extra = []) use ($atrWeek, $atrUrl) { return $atrUrl(['view' => 'dashboard', 'workspace' => 'transpo', 'week' => $atrWeek] + $extra); };
$atrC = function ($v) { return $v === null || $v === '' ? 0 : atr_cents((string) $v); };
$atrBal = function (array $t) { return $t['kind'] === 'EVEN' ? 'Even' : ($t['kind'] === 'RETURN' ? 'Return ' : 'Additional ') . atr_money(abs((int) $t['balance'])); };
$atrDone = function ($status) { return in_array($status, ['LIQUIDATED', 'SETTLED'], true); };
$atrBadge = function ($status) use ($atrStatuses) { return '<span class="atr-status atr-' . acal_h(strtolower($status)) . '">' . acal_h($atrStatuses[$status] ?? $status) . '</span>'; };
$atrHidden = function ($action, $releaseId) use ($atrWeek) { return csrf_field() . '<input type="hidden" name="action" value="' . acal_h($action) . '"><input type="hidden" name="release_id" value="' . (int) $releaseId . '"><input type="hidden" name="week_start" value="' . acal_h($atrWeek) . '">'; };
$atrMoney = 'inputmode="decimal" pattern="\d{1,5}(\.\d{1,2})?" title="0 to 99999.99, up to 2 decimals"';
$atrRange = function ($from, $to) { return date('M j', strtotime($from)) . ' - ' . date('M j, Y', strtotime($to)); };
// Download Report: each period box covers the month / quarter / year of the shown week; checked boxes give the widest From-To.
$atrY = (int) substr($atrWeek, 0, 4); $atrQ = intdiv((int) substr($atrWeek, 5, 2) - 1, 3);
$atrPeriods = ['monthly' => ['Monthly', date('Y-m-01', strtotime($atrWeek)), date('Y-m-t', strtotime($atrWeek))],
    'quarterly' => ['Quarterly', sprintf('%04d-%02d-01', $atrY, $atrQ * 3 + 1), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $atrY, $atrQ * 3 + 3)))],
    'yearly' => ['Yearly', $atrY . '-01-01', $atrY . '-12-31']];
?>
<!-- patch-v2.863-transpo -->
<section class="atr" aria-labelledby="atr-title">
    <header class="atr-head">
        <div><a class="atr-back" href="audit_calendar.php?view=dashboard&amp;workspace=report">&larr; Audit Calendar</a><h1 id="atr-title">Transpo Liquidation</h1><p class="meta">Weekly P2P transpo advance and liquidation per employee · Week is Monday to Sunday</p></div>
    </header>
    <?php if (!$atrReady): ?>
        <p class="atr-note" role="status"><?php echo $atrTc ? acal_h(atr_notice()) : 'Not available yet.'; ?></p>
    <?php else: ?>
    <?php if ($atrTc): ?>
    <nav class="atr-tabs" aria-label="Transpo Liquidation sections"><?php foreach (['releases' => 'Releases', 'rates' => 'P2P rates', 'report' => 'Download report'] as $k => $lbl): ?><a href="<?php echo $atrUrl(['view' => 'dashboard', 'workspace' => 'transpo', 'week' => $atrWeek] + ($k === 'releases' ? [] : ['tab' => $k])); ?>"<?php if ($k === $atrTab) echo ' class="is-active" aria-current="page"'; ?>><?php echo $lbl; ?></a><?php endforeach; ?></nav>
    <?php endif; ?>
    <?php if ($atrError !== ''): ?><p class="atr-error" role="alert"><?php echo acal_h($atrError); ?></p><?php endif; ?>
    <?php if ($atrTab === 'rates') require __DIR__ . '/audit_transpo_rates_view.php'; ?>
    <?php if ($atrTab === 'releases'): ?>
    <div class="panel atr-card">
    <div class="atr-bar">
        <form method="get" class="atr-week"><input type="hidden" name="view" value="dashboard"><input type="hidden" name="workspace" value="transpo">
            <a class="btn btn-light" href="<?php echo $atrUrl(['view' => 'dashboard', 'workspace' => 'transpo', 'week' => date('Y-m-d', strtotime($atrWeek . ' -7 days'))]); ?>" aria-label="Previous week">&larr;</a>
            <label>Week of <input type="date" name="week" value="<?php echo acal_h($atrWeek); ?>" required></label>
            <button class="btn btn-light" type="submit">Show</button>
            <a class="btn btn-light" href="<?php echo $atrUrl(['view' => 'dashboard', 'workspace' => 'transpo', 'week' => date('Y-m-d', strtotime($atrWeek . ' +7 days'))]); ?>" aria-label="Next week">&rarr;</a>
            <a class="btn btn-light" href="<?php echo $atrUrl(['view' => 'dashboard', 'workspace' => 'transpo', 'week' => atr_week_start(date('Y-m-d'))]); ?>">This week</a>
            <span class="atr-range"><?php echo acal_h($atrRange($atrWeek, $atrWeekEnd)); ?></span>
        </form>
        <a class="btn btn-light" href="<?php echo $atrUrl(['action' => 'transpo_print', 'week' => $atrWeek]); ?>" target="_blank" rel="noopener">Print release sheets</a>
    </div>
    <?php if ($atrWeeks): ?>
    <nav class="atr-weeks" aria-label="Weeks with releases"><?php foreach ($atrWeeks as $w): ?><a class="btn btn-light<?php if ($w['week_start'] === $atrWeek) echo ' is-active'; ?>"<?php if ($w['week_start'] === $atrWeek) echo ' aria-current="page"'; ?> href="<?php echo $atrUrl(['view' => 'dashboard', 'workspace' => 'transpo', 'week' => $w['week_start']]); ?>"><?php echo acal_h($atrRange($w['week_start'], $w['week_end'])); ?> <span class="meta"><?php echo (int) $w['open_releases'] ? (int) $w['open_releases'] . ' open' : 'all settled'; ?></span></a><?php endforeach; ?></nav>
    <?php endif; ?>
    </div>

    <div class="panel atr-card atr-table-wrap atr-sel">
    <div class="atr-card-head">
        <div><h2>Releases this week</h2><p class="meta">Prepare fills the employee's Onsite visits with the active P2P rates. Edit lines while it is a Draft.</p></div>
        <?php $atrRoster = aper_roster_options($conn); ?>
        <form method="post" class="atr-prepare" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_prepare"><input type="hidden" name="week_start" value="<?php echo acal_h($atrWeek); ?>">
            <label><span class="atr-sr">Employee</span><select name="employee_id" required<?php echo $atrRoster ? '' : ' disabled'; ?>><option value=""><?php echo $atrRoster ? 'Choose an employee' : 'No active employees in Audit Directory'; ?></option><?php foreach ($atrRoster as $id => $name): ?><option value="<?php echo (int) $id; ?>"><?php echo acal_h($name); ?></option><?php endforeach; ?></select></label>
            <button class="btn btn-primary" type="submit"<?php echo $atrRoster ? '' : ' disabled'; ?>>Prepare release</button>
        </form>
    </div>
    <?php if (!$atrRows): ?>
        <p class="atr-empty" role="status">No releases for this week yet. Choose an employee and select Prepare release.</p>
    <?php else: ?>
        <table class="atr-table"><caption class="atr-sr">Releases for the week</caption>
            <thead><tr><th scope="col">Employee</th><th scope="col">Status</th><th scope="col" class="num">Advance</th><th scope="col" class="num">Actual</th><th scope="col" class="num">Return / Additional</th><th scope="col"><span class="atr-sr">Open</span></th></tr></thead>
            <tbody>
            <?php foreach ($atrRows as $r): $t = $r['totals']; $done = $atrDone($r['status']); $isOpen = $atrOpen && (int) $atrOpen['id'] === (int) $r['id']; ?>
                <tr<?php if ($isOpen) echo ' class="is-open"'; ?>>
                    <td data-label="Employee"><b><?php echo acal_h($r['employee_code']); ?></b> <?php echo acal_h($r['employee_name']); ?></td>
                    <td data-label="Status"><?php echo $atrBadge($r['status']); ?></td>
                    <td data-label="Advance" class="num"><?php echo acal_h(atr_money($t['advance'])); ?></td>
                    <td data-label="Actual" class="num"><?php echo $done ? acal_h(atr_money($t['actual'])) : '-'; ?></td>
                    <td data-label="Return / Additional" class="num"><?php echo $done ? acal_h($atrBal($t)) : '-'; ?></td>
                    <td><a class="btn btn-light" href="<?php echo $isOpen ? $atrLink() : $atrLink(['open' => (int) $r['id']]) . '#atr-rel-' . (int) $r['id']; ?>" aria-expanded="<?php echo $isOpen ? 'true' : 'false'; ?>"><?php echo $isOpen ? 'Close' : 'Open'; ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>

    <?php if ($atrOpen): $rel = $atrOpen; $st = $rel['status']; $rid = (int) $rel['id']; $t = $rel['totals']; $lines = $rel['lines']; $files = $rel['files']; ?>
    <section class="panel atr-panel atr-sel" id="atr-rel-<?php echo $rid; ?>" aria-label="Release of <?php echo acal_h($rel['employee_name']); ?>">
        <div class="section-title"><div><h2><?php echo acal_h($rel['employee_code'] . ' ' . $rel['employee_name']); ?> <?php echo $atrBadge($st); ?></h2>
            <div class="meta"><?php echo acal_h($atrRange($rel['week_start'], $rel['week_end'])); ?><?php if (!empty($rel['released_at'])) echo ' · Released ' . acal_h($rel['released_at']) . ' to ' . acal_h((string) $rel['received_by_name']); ?><?php if (!empty($rel['settled_at'])) echo ' · Settled ' . acal_h($rel['settled_at']) . ' by ' . acal_h((string) $rel['settled_by']); ?></div></div>
            <a class="btn btn-light" href="<?php echo $atrUrl(['action' => 'transpo_print', 'week' => $rel['week_start'], 'release' => $rid]); ?>" target="_blank" rel="noopener">Print release sheet</a></div>

        <?php if (!$lines): ?><p class="atr-empty" role="status">No visits in this release.<?php if ($st === 'DRAFT') echo ' Add a line below.'; ?></p><?php endif; ?>

        <?php if ($st === 'RELEASED'): ?><form method="post" data-busy-submit><?php echo $atrHidden('transpo_actuals', $rid); ?><?php endif; ?>
        <div class="atr-lines">
        <?php foreach ($lines as $l): $lid = (int) $l['id']; $adv = $atrC($l['adv_fare']) + $atrC($l['adv_meal']); $act = $atrC($l['act_fare']) + $atrC($l['act_meal']); ?>
            <?php if ($st === 'DRAFT'): ?><form method="post" class="atr-line" data-busy-submit data-atr-total-scope><?php echo $atrHidden('transpo_save_line', $rid); ?><input type="hidden" name="line_id" value="<?php echo $lid; ?>"><?php else: ?><div class="atr-line" data-atr-total-scope><?php endif; ?>
                <div class="atr-line-what"><b><?php echo acal_h(date('D, M j', strtotime($l['visit_date']))); ?></b> <?php echo acal_h($l['branch_code']); ?> <span class="meta"><?php echo acal_h(implode(' · ', array_filter([$l['route_label'], $l['company']]))); ?></span>
                    <?php if (!empty($l['schedule_changed'])): ?><span class="atr-flag" title="The schedule date or status changed after this line was prepared.">Schedule changed</span><?php endif; ?>
                    <?php if (!empty($l['inventory_id']) && empty($l['rate_id'])): ?><span class="atr-flag">No rate</span><?php endif; ?>
                    <?php if (empty($l['inventory_id'])) echo '<span class="meta">Manual line</span>'; ?></div>
                <?php if ($st === 'DRAFT'): ?>
                    <label>Fare<input name="adv_fare" <?php echo $atrMoney; ?> required data-atr-fare value="<?php echo atr_dec($atrC($l['adv_fare'])); ?>"></label>
                    <label>Meal<input name="adv_meal" <?php echo $atrMoney; ?> required data-atr-meal value="<?php echo atr_dec($atrC($l['adv_meal'])); ?>"></label>
                    <p class="atr-total">Advance <output data-atr-total><?php echo atr_money($adv); ?></output></p>
                    <div class="actions"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-light" type="submit" name="action" value="transpo_remove_line" formnovalidate onclick="return confirm('Remove this line from the draft?');">Remove</button></div>
                <?php else: ?>
                    <p class="atr-total">Advance <?php echo atr_money($adv); ?></p>
                    <?php if ($st === 'RELEASED'): ?>
                    <label>Actual fare<input name="lines[<?php echo $lid; ?>][act_fare]" <?php echo $atrMoney; ?> data-atr-fare value="<?php echo $l['act_fare'] === null ? '' : atr_dec($atrC($l['act_fare'])); ?>"></label>
                    <label>Actual meal<input name="lines[<?php echo $lid; ?>][act_meal]" <?php echo $atrMoney; ?> data-atr-meal value="<?php echo $l['act_meal'] === null ? '' : atr_dec($atrC($l['act_meal'])); ?>"></label>
                    <label>Status<select name="lines[<?php echo $lid; ?>][line_status]"><?php foreach ($atrLineStatus as $k => $lbl): ?><option value="<?php echo acal_h($k); ?>"<?php if (($l['line_status'] ?: 'VISITED') === $k) echo ' selected'; ?>><?php echo acal_h($lbl); ?></option><?php endforeach; ?></select></label>
                    <label>Actual route <span class="meta">(if different)</span><input name="lines[<?php echo $lid; ?>][actual_route]" maxlength="120" value="<?php echo acal_h((string) $l['actual_route']); ?>"></label>
                    <label>Remarks<input name="lines[<?php echo $lid; ?>][remarks]" maxlength="255" value="<?php echo acal_h((string) $l['remarks']); ?>"></label>
                    <p class="atr-total">Actual <output data-atr-total><?php echo atr_money($act); ?></output></p>
                    <?php else: ?>
                    <p class="atr-total">Actual <?php echo atr_money($act); ?> · <?php echo acal_h($atrLineStatus[$l['line_status']] ?? (string) $l['line_status']); ?><?php if ((string) $l['remarks'] !== '') echo ' · ' . acal_h($l['remarks']); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php echo $st === 'DRAFT' ? '</form>' : '</div>'; ?>
        <?php endforeach; ?>
        </div>
        <?php if ($st === 'RELEASED'): ?><div class="actions"><button class="btn btn-primary" type="submit">Save liquidation</button><span class="meta">Absent or cancelled lines count as 0 actual.</span></div></form><?php endif; ?>

        <p class="atr-totals" role="status">Advance <b><?php echo atr_money($t['advance']); ?></b><?php if ($st !== 'DRAFT'): ?> · Actual <b><?php echo atr_money($t['actual']); ?></b> · <b><?php echo acal_h($atrBal($t)); ?></b><?php endif; ?></p>

        <?php if ($st === 'DRAFT'): ?>
        <details class="acmi-item acmi-add"><summary><b>+ Add manual line</b></summary>
            <form method="post" class="acmi-grid" data-busy-submit data-atr-total-scope><?php echo $atrHidden('transpo_save_line', $rid); ?><input type="hidden" name="line_id" value="0">
                <label>Date<input type="date" name="visit_date" required min="<?php echo acal_h($rel['week_start']); ?>" max="<?php echo acal_h($rel['week_end']); ?>"></label>
                <label>Branch code<input name="branch_code" maxlength="30" required autocapitalize="characters"></label>
                <label>Route <span class="meta">(blank = rate route)</span><input name="route_label" maxlength="120"></label>
                <label>Fare<input name="adv_fare" <?php echo $atrMoney; ?> required data-atr-fare value="0.00"></label>
                <label>Meal<input name="adv_meal" <?php echo $atrMoney; ?> required data-atr-meal value="0.00"></label>
                <label>Remarks<input name="remarks" maxlength="255"></label>
                <p class="atr-total">Advance <output data-atr-total>0.00</output></p>
                <div class="actions"><button class="btn btn-primary" type="submit">Add line</button></div>
            </form>
        </details>
        <form method="post" class="atr-step" data-busy-submit><?php echo $atrHidden('transpo_release', $rid); ?>
            <label>Release date<input type="date" name="released_at" required value="<?php echo acal_h(date('Y-m-d')); ?>"></label>
            <label>Received by<input name="received_by_name" maxlength="120" required value="<?php echo acal_h($rel['employee_name']); ?>"></label>
            <button class="btn btn-primary" type="submit"<?php if (!$lines) echo ' disabled'; ?>>Mark released</button>
        </form>
        <?php endif; ?>

        <h3>Files</h3>
        <?php if (!$files): ?><p class="atr-empty">No files yet.<?php if ($st === 'RELEASED') echo ' Upload at least one receipt and one DTR before marking liquidated.'; ?></p>
        <?php else: ?><ul class="atr-files"><?php foreach ($files as $f): ?><li><a href="<?php echo $atrUrl(['action' => 'transpo_file', 'id' => (int) $f['id']]); ?>"><?php echo acal_h($f['original_name']); ?></a> <span class="meta"><?php echo acal_h($atrKinds[$f['kind']] ?? $f['kind']); ?></span></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($st !== 'SETTLED'): ?>
        <form method="post" enctype="multipart/form-data" class="atr-step" data-busy-submit><?php echo $atrHidden('transpo_upload', $rid); ?>
            <label>Type<select name="kind" required><?php foreach ($atrKinds as $k => $lbl): ?><option value="<?php echo acal_h($k); ?>"><?php echo acal_h($lbl); ?></option><?php endforeach; ?></select></label>
            <label>For visit <span class="meta">(optional)</span><select name="line_id"><option value="0">Whole week</option><?php foreach ($lines as $l): ?><option value="<?php echo (int) $l['id']; ?>"><?php echo acal_h(date('M j', strtotime($l['visit_date'])) . ' ' . $l['branch_code']); ?></option><?php endforeach; ?></select></label>
            <label>File <span class="meta">(JPG, PNG or PDF, up to 10 MB)</span><input type="file" name="transpo_file" required accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"></label>
            <button class="btn btn-light" type="submit">Upload</button>
        </form>
        <?php endif; ?>

        <?php if ($st === 'RELEASED'): ?><form method="post" class="atr-step" data-busy-submit><?php echo $atrHidden('transpo_liquidated', $rid); ?><button class="btn btn-primary" type="submit">Mark liquidated</button></form><?php endif; ?>
        <?php if ($st === 'LIQUIDATED'): ?>
        <form method="post" class="atr-step" data-busy-submit onsubmit="return confirm('Mark settled? The release is locked after this.');"><?php echo $atrHidden('transpo_settle', $rid); ?>
            <label>Settled on<input type="date" name="settled_at" required value="<?php echo acal_h(date('Y-m-d')); ?>"></label>
            <button class="btn btn-success" type="submit">Mark settled</button>
        </form>
        <?php endif; ?>
        <?php if ($st === 'SETTLED' && ordesk_is_admin()): ?>
        <details class="acmi-item"><summary><b>Reopen (System Admin)</b></summary>
            <form method="post" class="atr-step" data-busy-submit><?php echo $atrHidden('transpo_reopen', $rid); ?>
                <label>Reason<input name="reopen_reason" maxlength="255" required></label>
                <button class="btn btn-danger" type="submit">Reopen to Released</button>
            </form>
        </details>
        <?php elseif ($st === 'SETTLED'): ?><p class="meta">Settled releases are locked. Only a System Admin can reopen one.</p><?php endif; ?>
    </section>
    <?php elseif ($atrOpenId > 0 && $atrError === ''): ?>
        <p class="atr-error" role="alert">That release was not found.</p>
    <?php endif; ?>
    <?php endif; /* releases tab */ ?>

    <?php if ($atrTab === 'report'): ?>
    <form method="get" class="panel atr-export" id="atr-export" data-atr-period>
        <input type="hidden" name="action" value="transpo_export">
        <div class="section-title"><div><h2>Download Report</h2><div class="meta">Excel: one block per week, employees by company, plus a line detail sheet. Periods are around <?php echo acal_h($atrRange($atrWeek, $atrWeekEnd)); ?>; change the week on the Releases tab.</div></div></div>
        <fieldset class="atr-period"><legend>Period</legend>
            <?php foreach ($atrPeriods as $k => [$lbl, $from, $to]): ?><label><input type="checkbox" value="<?php echo $k; ?>" data-from="<?php echo acal_h($from); ?>" data-to="<?php echo acal_h($to); ?>"<?php if ($k === 'monthly') echo ' checked'; ?>> <?php echo $lbl; ?></label><?php endforeach; ?>
            <button class="btn btn-light" type="button" data-atr-all>All</button><button class="btn btn-light" type="button" data-atr-clear>Clear</button>
        </fieldset>
        <label>From<input type="date" name="from" required value="<?php echo acal_h($atrPeriods['monthly'][1]); ?>"></label>
        <label>To<input type="date" name="to" required value="<?php echo acal_h($atrPeriods['monthly'][2]); ?>"></label>
        <button class="btn btn-primary" type="submit" data-atr-download>Download Excel</button>
        <p class="meta" data-atr-period-msg role="status" aria-live="polite"></p>
    </form>
    <?php endif; /* report tab */ ?>
    <?php endif; /* ready */ ?>
</section>
<?php if ($atrTab === 'releases'): ?><link rel="stylesheet" href="assets/ordesk-select.css?v=20261112"><script src="assets/ordesk-select.js?v=2.863" data-scope=".atr-sel" defer></script><?php endif; ?>
