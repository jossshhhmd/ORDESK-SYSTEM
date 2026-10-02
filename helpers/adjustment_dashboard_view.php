<?php
/* V2.460: One shared renderer for full page and authenticated tab responses. */
if (!defined('ORDESK_ADJUSTMENT_TAB_VIEW') || ORDESK_ADJUSTMENT_TAB_VIEW !== true) {
    http_response_code(404);
    exit;
}
?>
<div class="adjustment-dashboard" id="adjustmentDashboardContent" data-workspace="<?php echo arm_h($workspace); ?>">
<?php if ($workspace === 'overview'): ?>
<section class="panel"><h2>Records by Type</h2><div class="table-wrap"><table>
<thead><tr><th>Record Type</th><th>Records</th><th>Quantity Total</th><th>Blank Quantity</th></tr></thead><tbody>
<?php foreach ($recordTypeTotals as $typeTotal): ?><tr>
<td><?php echo arm_h(ail_display_type($typeTotal['label'])); ?></td>
<td><?php echo number_format((int)$typeTotal['records']); ?></td>
<td><?php echo arm_num($typeTotal['qty_total']); ?></td>
<td><?php echo number_format((int)$typeTotal['blank_qty_rows']); ?></td></tr><?php endforeach; ?>
<?php if (!$recordTypeTotals): ?><tr><td colspan="4">No posted records match these filters.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="panel adjustment-kpi-panel">
    <div class="adjustment-kpi-grid">
        <article class="adjustment-kpi records">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M5 4h14v16H5zM8 8h8M8 12h8M8 16h5"/>
                </svg>
            </span>
            <div>
                <span>Records</span>
                <strong><?php echo number_format((int) $kpis['records']); ?></strong>
                <small>Posted records</small>
            </div>
        </article>

        <article class="adjustment-kpi net">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <ellipse cx="12" cy="6" rx="7" ry="3"/>
                    <path d="M5 6v5c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 11v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5"/>
                </svg>
            </span>
            <div>
                <span><?php echo arm_h($movementNetLabel); ?></span>
                <strong>
                    <?php echo arm_h(arm_dashboard_movement_value($kpis['net'], $dashboardUsesQuantityMovement)); ?>
                </strong>
                <small><?php echo arm_h($movementSubtitle); ?></small>
            </div>
        </article>

        <article class="adjustment-kpi positive">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 19V5M6 11l6-6 6 6"/>
                </svg>
            </span>
            <div>
                <span><?php echo arm_h($movementPositiveLabel); ?></span>
                <strong>
                    <?php echo arm_h(arm_dashboard_movement_value($kpis['positive'], $dashboardUsesQuantityMovement)); ?>
                </strong>
                <small>
                    <?php echo $dashboardUsesQuantityMovement
                        ? 'Positive inventory quantity'
                        : 'Valid positive amounts'; ?>
                </small>
            </div>
        </article>

        <article class="adjustment-kpi negative">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 5v14M6 13l6 6 6-6"/>
                </svg>
            </span>
            <div>
                <span><?php echo arm_h($movementNegativeLabel); ?></span>
                <strong>
                    <?php echo arm_h(arm_dashboard_movement_value($kpis['negative'], $dashboardUsesQuantityMovement)); ?>
                </strong>
                <small>
                    <?php echo $dashboardUsesQuantityMovement
                        ? 'Negative inventory quantity'
                        : 'Valid negative amounts'; ?>
                </small>
            </div>
        </article>

        <article class="adjustment-kpi sku">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="m4 8 8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8"/>
                </svg>
            </span>
            <div>
                <span>Total SKUs</span>
                <strong><?php echo arm_h(arm_num($kpis['sku_total'])); ?></strong>
                <small>Numeric SKU cells</small>
            </div>
        </article>

        <article class="adjustment-kpi qty">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M5 7h14M7 4v6M17 4v6M5 12h14M5 17h14"/>
                </svg>
            </span>
            <div>
                <span>Item Qty</span>
                <strong><?php echo arm_h(arm_num($kpis['qty_total'])); ?></strong>
                <small>Numeric quantity cells</small>
            </div>
        </article>
    </div>
</section>
<?php endif; ?>

<?php if (in_array($workspace, ['overview', 'trends'], true)): ?>
<section class="panel approved-adjustment-trend">
    <div class="panel-head trend-panel-head">
        <div>
            <h2><?php echo intval($dashboardYear); ?> Adjustment Trend</h2>
            <div class="sub">
                Net <?php echo arm_h($movementUnitDescription); ?> and record count using the same active Adjustment Report filters.
            </div>
        </div>
        <div class="trend-toolbar">
            <div class="trend-control">
                <span class="trend-control-label">Trend Period</span>
                <div class="trend-switch">
                    <a
                        class="<?php echo $trendPeriod === 'monthly' ? 'active' : ''; ?>"
                        href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                            $dashboardQueryBase,
                            ['workspace' => $workspace, 'trend_period' => 'monthly']
                        ))); ?>"
                    >Monthly</a>
                    <a
                        class="<?php echo $trendPeriod === 'quarterly' ? 'active' : ''; ?>"
                        href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                            $dashboardQueryBase,
                            ['workspace' => $workspace, 'trend_period' => 'quarterly']
                        ))); ?>"
                    >Quarterly</a>
                </div>
            </div>
        </div>
    </div>

    <div
        class="approved-bars"
        style="grid-template-columns:repeat(<?php echo max(1, count($trendSeries)); ?>,minmax(0,1fr))"
    >
        <?php foreach ($trendSeries as $row): ?>
            <?php
            $trendHeight = max(
                7,
                (int) round(abs((float) $row['net']) / $trendSeriesMax * 175)
            );
            $trendDisplayValue = arm_dashboard_movement_value(
                $row['net'],
                $dashboardUsesQuantityMovement
            );
            ?>
            <div class="bar-col">
                <span class="bar-value"><?php echo arm_h($trendDisplayValue); ?></span>
                <div
                    class="bar-stick <?php echo $row['net'] < 0 ? 'neg' : ''; ?>"
                    style="height:<?php echo $trendHeight; ?>px"
                    title="<?php echo arm_h(
                        $row['full_label']
                        . ' • '
                        . $trendDisplayValue
                        . ' • '
                        . number_format($row['records'])
                        . ' records'
                    ); ?>"
                ></div>
                <span class="bar-label">
                    <?php echo arm_h($row['label']); ?>
                    <small><?php echo number_format($row['records']); ?> records</small>
                </span>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($workspace === 'overview'): ?>
<div class="overview-lower">
    <section class="panel overview-card">
        <div class="panel-head">
            <div>
                <h2>Transacting Location Performance</h2>
                <div class="sub">Top locations by absolute net adjustment movement.</div>
            </div>
            <a
                class="view-all"
                href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                    $dashboardQueryBase,
                    ['workspace' => 'location_company']
                ))); ?>"
            >View All <span>→</span></a>
        </div>
        <div class="rank-table">
            <div class="rank-row rank-head">
                <span>Rank</span>
                <span>Location</span>
                <span>Records</span>
                <span><?php echo arm_h($movementNetLabel); ?></span>
                <span></span>
            </div>
            <?php foreach (array_slice($allLocations, 0, 5) as $index => $row): ?>
                <?php
                $percentage = max(
                    2,
                    min(100, abs((float) $row['total']) / $locationMax * 100)
                );
                ?>
                <div class="rank-row">
                    <span class="rank-pill rank-<?php echo min($index + 1, 4); ?>">
                        <?php echo $index + 1; ?>
                    </span>
                    <b><?php echo arm_h($row['label']); ?></b>
                    <span><?php echo number_format($row['records']); ?></span>
                    <strong>
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </strong>
                    <span class="progress-track">
                        <i style="width:<?php echo $percentage; ?>%"></i>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$allLocations): ?>
                <div class="empty">Location ranking is loaded only in the Location &amp; Company tab to keep the main dashboard fast.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel overview-card">
        <div class="panel-head">
            <div>
                <h2>Company Breakdown</h2>
                <div class="sub">Net adjustment movement by company.</div>
            </div>
            <a
                class="view-all"
                href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                    $dashboardQueryBase,
                    ['workspace' => 'location_company']
                ))); ?>"
            >View All <span>→</span></a>
        </div>
        <div class="breakdown-table">
            <div class="breakdown-row breakdown-head">
                <span>Company</span>
                <span>Records</span>
                <span><?php echo arm_h($movementNetLabel); ?></span>
                <span>Share</span>
            </div>
            <?php
            $companyAbsTotal = 0;
            foreach ($companyTotals as $companyRow) {
                $companyAbsTotal += abs((float) $companyRow['total']);
            }
            ?>
            <?php foreach ($companyTotals as $row): ?>
                <?php
                $share = $companyAbsTotal > 0
                    ? abs((float) $row['total']) / $companyAbsTotal * 100
                    : 0;
                ?>
                <div class="breakdown-row">
                    <span class="breakdown-name"><?php echo arm_h($row['label']); ?></span>
                    <span><?php echo number_format($row['records']); ?></span>
                    <strong>
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </strong>
                    <span class="share-cell">
                        <b><?php echo number_format($share, 1); ?>%</b>
                        <span class="progress-track">
                            <i style="width:<?php echo max(1, min(100, $share)); ?>%"></i>
                        </span>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$companyTotals): ?>
                <div class="empty">Company breakdown is loaded only in the Location &amp; Company tab to keep the main dashboard fast.</div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php endif; ?>

<?php if ($workspace === 'trends'): ?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2><?php echo $trendPeriod === 'quarterly' ? 'Quarterly' : 'Monthly'; ?> Calculation</h2>
            <div class="sub">
                Records, positive, negative and net <?php echo arm_h($movementUnitDescription); ?> from the same filtered dataset.
            </div>
        </div>
    </div>
    <div class="table-wrap">
        <table class="month-calc-table">
            <thead>
                <tr>
                    <th>Period</th>
                    <th>Records</th>
                    <th><?php echo arm_h($movementPositiveLabel); ?></th>
                    <th><?php echo arm_h($movementNegativeLabel); ?></th>
                    <th><?php echo arm_h($movementNetLabel); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($trendSeries as $row): ?>
                    <tr>
                        <td><b><?php echo arm_h($row['full_label']); ?></b></td>
                        <td><?php echo number_format($row['records']); ?></td>
                        <td class="money-pos">
                            <?php echo arm_h(arm_dashboard_movement_value(
                                $row['positive'],
                                $dashboardUsesQuantityMovement
                            )); ?>
                        </td>
                        <td class="money-neg">
                            <?php echo arm_h(arm_dashboard_movement_value(
                                $row['negative'],
                                $dashboardUsesQuantityMovement
                            )); ?>
                        </td>
                        <td>
                            <b><?php echo arm_h(arm_dashboard_movement_value(
                                $row['net'],
                                $dashboardUsesQuantityMovement
                            )); ?></b>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($workspace === 'location_company'): ?>
<div class="workspace-two-column">
    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>All Transacting Locations</h2>
                <div class="sub">Locations matching the current dashboard filters.</div>
            </div>
            <span class="full-list-count">
                <?php echo number_format(count($allLocations)); ?> locations
            </span>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($allLocations as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $locationMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h($row['label']); ?>
                        <small><?php echo number_format($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$allLocations): ?>
                <div class="empty">No location data.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Company Summary</h2>
                <div class="sub">Company totals follow the same year and active filters.</div>
            </div>
            <span class="full-list-count">
                <?php echo number_format(count($companyTotals)); ?> companies
            </span>
        </div>
        <div class="company-summary full-company-summary">
            <?php foreach ($companyTotals as $row): ?>
                <div class="company-card">
                    <span><?php echo arm_h($row['label']); ?></span>
                    <strong>
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </strong>
                    <small><?php echo number_format($row['records']); ?> records</small>
                    <div class="company-split">
                        <em class="money-pos">
                            + <?php echo arm_h(arm_dashboard_movement_value(
                                $row['positive'] ?? 0,
                                $dashboardUsesQuantityMovement
                            )); ?>
                        </em>
                        <em class="money-neg">
                            <?php echo arm_h(arm_dashboard_movement_value(
                                $row['negative'] ?? 0,
                                $dashboardUsesQuantityMovement
                            )); ?>
                        </em>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$companyTotals): ?>
                <div class="empty">No company data.</div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php endif; ?>

<?php if ($workspace === 'analysis'): ?>
<div class="workspace-two-column">
    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Reason Breakdown</h2>
                <div class="sub">Adjustment reasons ranked by absolute net movement.</div>
            </div>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($allReasons as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $reasonMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h($row['label']); ?>
                        <small><?php echo number_format($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$allReasons): ?>
                <div class="empty">No reason data.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Adjustment Type Breakdown</h2>
                <div class="sub">Adjustment types ranked by absolute net movement.</div>
            </div>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($allTypes as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $typeMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h($row['label']); ?>
                        <small><?php echo number_format($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$allTypes): ?>
                <div class="empty">No adjustment type data.</div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php endif; ?>

<?php if ($workspace === 'management'): ?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2>Management Summary</h2>
            <div class="sub">Operational indicators for the selected Adjustment Report filters.</div>
        </div>
    </div>
    <div class="management-grid">
        <div class="summary-box">
            <span>Records</span>
            <b><?php echo number_format((int) $kpis['records']); ?></b>
            <small>Posted records</small>
        </div>
        <div class="summary-box">
            <span><?php echo arm_h($movementNetLabel); ?></span>
            <b>
                <?php echo arm_h(arm_dashboard_movement_value(
                    $kpis['net'],
                    $dashboardUsesQuantityMovement
                )); ?>
            </b>
            <small><?php echo arm_h($movementSubtitle); ?></small>
        </div>
        <div class="summary-box">
            <span>Warnings</span>
            <b><?php echo number_format((int) ($kpis['warnings'] ?? 0)); ?></b>
            <small>Non-valid quality rows</small>
        </div>
        <div class="summary-box">
            <span>Errors</span>
            <b><?php echo number_format((int) ($kpis['errors'] ?? 0)); ?></b>
            <small>Rows marked ERROR</small>
        </div>
    </div>
</section>

<div class="workspace-two-column">
    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Warehouse Summary</h2>
                <div class="sub">Warehouses ranked by absolute net movement.</div>
            </div>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($warehouseTotals as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $warehouseMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h($row['label']); ?>
                        <small><?php echo number_format($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$warehouseTotals): ?>
                <div class="empty">No warehouse data.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Source Summary</h2>
                <div class="sub">Excel import and ORDESK entry sources for the selected filters.</div>
            </div>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($sourceTotals as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $sourceMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h(str_replace('_', ' ', $row['label'])); ?>
                        <small><?php echo number_format($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$sourceTotals): ?>
                <div class="empty">No source data.</div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php endif; ?>
</div>
