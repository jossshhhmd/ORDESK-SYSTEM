<?php
// V2.610: this view needs helpers/adjustment_overview.php. Load it itself, and if the file was not
// uploaded show a short notice in place of the chart instead of failing with HTTP 500.
if (!function_exists('aov_panel')) {
    $aovHelperFile = __DIR__ . '/adjustment_overview.php';
    if (is_file($aovHelperFile)) {
        require_once $aovHelperFile;
    } else {
        function aov_rows($rows, $map = []) { return []; }
        function aov_panel(array $options) {
            echo '<section class="panel"><div class="alert error">This chart needs helpers/adjustment_overview.php. Upload it from the patch folder, then reload.</div></section>';
        }
    }
}
?>
<?php
/* V2.478: Explicit movement unit, period Qty and Total SKU; source values stay distinct. */
/* V2.477: Remove Overview record clutter and place movement % beside Qty/Amount values. */
/* V2.476: Prevent Total + % overlap and show Total SKU across every Overview breakdown. */
/* V2.475: Remove duplicate Overview display toolbar and show Total SKU in Summary buckets. */
/* V2.474: KPI display control and Adjustment Summary title. */
/* V2.473: Interactive record display and Net Qty last. */
/* V2.472: Every dashboard record count includes its share of the applied result. */
/* V2.471: Corporate Company, Inventory Category and separate SW/Ocampos dashboards. */
/* V2.470: Compact Reason/Adjustment Type dashboards on Overview. */
/* V2.460: One shared renderer for full page and authenticated tab responses. */
if (!defined('ORDESK_ADJUSTMENT_TAB_VIEW') || ORDESK_ADJUSTMENT_TAB_VIEW !== true) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/dashboard_report_export.php';
ob_start();
// Keep the renderer readable while the Admin uploads this helper before the controller.
$dashboardYearLabel=$dashboardYearLabel??(string)intval($dashboardYear);
$categoryTotals=$categoryTotals??[];$businessGroupTotals=$businessGroupTotals??[];
$categoryMax=$categoryMax??1;$businessGroupMax=$businessGroupMax??1;
$recordShareTotal=intval($kpis['records']??0);
$metricDisplay=function($total,$value,$denominator,$basis){
    $ratio=$denominator>0?round(100*(float)$value/(float)$denominator,2):0;
    if(abs($ratio)<0.005)$ratio=0;
    $percent=number_format($ratio,2).'%';
    return '<span class="adjustment-record-value" data-adjustment-record-value data-total="'.arm_h($total).'" data-percent="'.arm_h($percent).'" title="'.arm_h($basis).'">'.arm_h($total).'</span>';
};
$grossMovement=abs((float)($kpis['positive']??0))+abs((float)($kpis['negative']??0));
$grossQuantity=abs((float)($movementStats['qty_positive']??0))+abs((float)($movementStats['qty_negative']??0));
$movementValueDisplay=function($value)use($metricDisplay,$grossMovement,$dashboardUsesQuantityMovement){
    return $metricDisplay(arm_dashboard_movement_value($value,$dashboardUsesQuantityMovement),$value,$grossMovement,'Signed Qty/Amount divided by positive plus absolute negative movement');
};
$recordCountDisplay=function($count)use($recordShareTotal){
    $total=number_format(intval($count));
    $percent=$recordShareTotal>0?number_format(100*intval($count)/$recordShareTotal,2).'%':'0.00%';
    return '<span class="adjustment-record-value" data-adjustment-record-value data-total="'.arm_h($total).'" data-percent="'.arm_h($percent).'" title="'.arm_h($percent.' of records in current results').'">'.arm_h($total).'</span>';
};
$skuShareTotal=(float)($kpis['sku_total']??0);
$skuCountDisplay=function($count)use($skuShareTotal){
    $total=arm_num((float)$count);
    $percent=$skuShareTotal>0?number_format(100*(float)$count/$skuShareTotal,2).'%':'0.00%';
    return '<span class="adjustment-record-value" data-adjustment-record-value data-total="'.arm_h($total).'" data-percent="'.arm_h($percent).'" title="'.arm_h($percent.' of Total SKU in current results').'">'.arm_h($total).'</span>';
};
$plainSkuDisplay=function($count){
    return arm_num((float)$count);
};
$absoluteMovementTotal=function($rows,$key='total'){
    $total=0.0;
    foreach((array)$rows as $row){
        $total+=abs((float)($row[$key]??0));
    }
    return $total;
};
$movementShareDisplay=function($value,$denominator,$basis)use($metricDisplay,$dashboardUsesQuantityMovement){
    return $metricDisplay(
        arm_dashboard_movement_value($value,$dashboardUsesQuantityMovement),
        $value,
        $denominator,
        $basis
    );
};
$analysisPeriods=$analysisPeriods??[];
$analysisPeriodToolbar=function($domain)use($analysisPeriods){
    if(!isset($analysisPeriods[$domain]))return;
    echo '<div class="trend-control"><span class="trend-control-label">Period</span><div class="adjustment-display-switch" role="group" aria-label="Graph period"><button type="button" data-analysis-period-mode="monthly" class="active" aria-pressed="true">Monthly</button><button type="button" data-analysis-period-mode="quarterly" aria-pressed="false">Quarterly</button></div></div>';
};
$analysisPeriodOptions=function($domain)use($analysisPeriods){
    if(!isset($analysisPeriods[$domain])){echo '<p class="analysis-period-note">Period selections are unavailable. Current filtered totals remain shown.</p>';return;}
    echo '<div class="company-period-options" aria-label="Graph periods"><div data-analysis-period-list="monthly" class="company-period-buttons"><button type="button" data-analysis-period="all" class="active" aria-pressed="true">All Months</button>';
    for($m=1;$m<=12;$m++)echo '<button type="button" data-analysis-period="m'.$m.'" aria-pressed="false">'.arm_h(strtoupper(substr(arm_month_name($m),0,3))).'</button>';
    echo '</div><div data-analysis-period-list="quarterly" class="company-period-buttons" hidden><button type="button" data-analysis-period="all" class="active" aria-pressed="true">All Quarters</button>';
    for($q=1;$q<=4;$q++)echo '<button type="button" data-analysis-period="q'.$q.'" aria-pressed="false">Q'.$q.'</button>';
    echo '</div><span class="company-period-caption" data-local-period-caption>All applied periods · Click periods to add/remove · This graph only</span></div>';
};
$recordDisplayControl=function($controlLabel="Display"){
    echo '<div class="trend-control adjustment-record-display"><span class="trend-control-label">'.arm_h($controlLabel).'</span><div class="adjustment-display-switch" role="group" aria-label="Dashboard value display">';
    foreach(['total'=>'Total','percent'=>'%','both'=>'Total + %'] as $mode=>$label)echo '<button type="button" data-adjustment-display-mode="'.$mode.'" aria-pressed="'.($mode==='total'?'true':'false').'" class="'.($mode==='total'?'active':'').'">'.$label.'</button>';
    echo '</div></div>';
};
?>
<div class="adjustment-dashboard" id="adjustmentDashboardContent" data-report-context="<?php echo arm_h(json_encode(
    arm_download_report_context($dashboardQueryBase, $workspace, $_SESSION, (float) ($kpis['sku_total'] ?? 0)),
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
)); ?>" data-palette-owner="<?php echo intval($userId??0); ?>" data-workspace="<?php echo arm_h($workspace); ?>">
<?php if(!in_array($workspace,['overview','trends','analysis','location_company'],true)): ?>
<div class="adjustment-view-tools">
    <div class="adjustment-display-bar"><?php $recordDisplayControl('List Display'); ?></div>
</div>
<?php endif; ?>
<?php if ($workspace === 'overview'): ?>

<section class="panel adjustment-kpi-panel ordesk-kpi-panel">
    <?php $signedQuantity=(float)($movementStats['qty_positive']??0)+(float)($movementStats['qty_negative']??0); ?>
    <div class="adjustment-kpi-grid adjustment-records-grid ordesk-kpi-grid">
        <article class="adjustment-kpi records adjustment-records-bar ordesk-kpi-card">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M5 4h14v16H5zM8 8h8M8 12h8M8 16h5"/></svg></span>
            <div>
                <span>Total Records</span>
                <strong><?php echo number_format(intval($kpis['records'])); ?></strong>
                <small>Posted records in current filters</small>
            </div>
        </article>
    </div>
    <div class="adjustment-kpi-grid ordesk-kpi-grid">
        <article class="adjustment-kpi records total-qty ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="m4 8 8-4 8 4-8 4zM4 12l8 4 8-4M4 16l8 4 8-4"/>
                </svg>
            </span>
            <div>
                <span>Total Quantity</span>
                <strong><?php echo $metricDisplay(arm_num($grossQuantity),$grossQuantity,$grossQuantity,'Total quantity in current filters: positive Qty plus absolute negative Qty'); ?></strong>
                <small>All quantity in current filters</small>
            </div>
        </article>

        <article class="adjustment-kpi qty ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M5 7h14M7 4v6M17 4v6M5 12h14M5 17h14"/>
                </svg>
            </span>
            <div>
                <span>Item Qty</span>
                <strong><?php echo $metricDisplay(arm_num($grossQuantity),$grossQuantity,$grossQuantity,'Total quantity movement: positive Qty plus absolute negative Qty'); ?></strong>
                <small>Positive Qty + absolute Negative Qty</small>
            </div>
        </article>

        <article class="adjustment-kpi positive ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 19V5M6 11l6-6 6 6"/>
                </svg>
            </span>
            <div>
                <span>Positive Qty</span>
                <strong>
                    <?php echo $metricDisplay(arm_num($movementStats['qty_positive']),$movementStats['qty_positive'],$grossQuantity,'Positive Qty share of total quantity movement'); ?>
                </strong>
                <small>
                    Positive inventory quantity
                </small>
            </div>
        </article>

        <article class="adjustment-kpi negative ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 5v14M6 13l6 6 6-6"/>
                </svg>
            </span>
            <div>
                <span>Negative Qty</span>
                <strong>
                    <?php echo $metricDisplay(arm_num($movementStats['qty_negative']),$movementStats['qty_negative'],$grossQuantity,'Negative Qty share of total quantity movement'); ?>
                </strong>
                <small>
                    Negative inventory quantity
                </small>
            </div>
        </article>

        <article class="adjustment-kpi sum ordesk-kpi-card">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M6 5h12M6 19h12M17 5l-7 7 7 7"/></svg></span>
            <div>
                <span>Total Sum</span>
                <strong><?php echo $metricDisplay(arm_num($signedQuantity),$signedQuantity,$grossQuantity,'Signed quantity sum: Positive Qty plus Negative Qty'); ?></strong>
                <small>Positive Qty + Negative Qty</small>
            </div>
        </article>
    </div>
    <?php
    $skuMovementStats=$skuMovementStats??null;
    $skuSplitReady=is_array($skuMovementStats);
    $skuPositive=$skuSplitReady?(float)$skuMovementStats['positive']:0;
    $skuNegative=$skuSplitReady?(float)$skuMovementStats['negative']:0;
    $skuGross=$skuPositive+abs($skuNegative);$skuSigned=$skuPositive+$skuNegative;
    $skuMetric=function($value,$basis)use($skuSplitReady,$skuGross,$metricDisplay){
        return $skuSplitReady?$metricDisplay(arm_num($value),$value,$skuGross,$basis):'—';
    };
    ?>
    <div class="adjustment-kpi-grid adjustment-sku-grid ordesk-kpi-grid">
        <article class="adjustment-kpi sku ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="m4 8 8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8"/>
                </svg>
            </span>
            <div>
                <span>Total SKUs</span>
                <strong><?php echo arm_h($skuSplitReady?arm_num($skuGross):$plainSkuDisplay($kpis['sku_total'])); ?></strong>
                <small><?php echo $skuSplitReady?'Total SKU in current filters · excludes zero/blank':'Total SKU in current filters'; ?></small>
            </div>
        </article>
        <article class="adjustment-kpi qty sku-qty ordesk-kpi-card" data-sku-metric="qty">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M5 8h14M5 16h14M9 5v6M15 13v6"/></svg></span>
            <div><span>Item SKU</span>
                <strong><?php echo $skuMetric($skuGross,'Item SKU: positive plus negative SKU count (Total SKUs minus zero/blank rows); percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>Positive + negative SKUs · excludes zero/blank</small>
            </div>
        </article>
        <article class="adjustment-kpi positive sku-positive ordesk-kpi-card" data-sku-metric="positive">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M12 19V5M6 11l6-6 6 6"/></svg></span>
            <div><span>Positive Qty</span>
                <strong><?php echo $skuMetric($skuPositive,'SKU count on positive Quantity records; percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>SKU count on positive Quantity records</small>
            </div>
        </article>
        <article class="adjustment-kpi negative sku-negative ordesk-kpi-card" data-sku-metric="negative">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M12 5v14M6 13l6 6 6-6"/></svg></span>
            <div><span>Negative Qty</span>
                <strong><?php echo $skuMetric($skuNegative,'SKU count on negative Quantity records; percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>SKU count on negative Quantity records</small>
            </div>
        </article>
        <article class="adjustment-kpi sum sku-sum ordesk-kpi-card" data-sku-metric="sum">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M6 5h12M6 19h12M17 5l-7 7 7 7"/></svg></span>
            <div><span>Total Sum</span>
                <strong><?php echo $skuMetric($skuSigned,'SKU count: positive + negative; percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>SKU count: positive + negative</small>
            </div>
        </article>
    </div>
    <p class="meta" data-sku-split-note>
    <?php if(!$skuSplitReady): ?>
        <?php if(($skuInvalidRows??0)>0): ?>SKU split unavailable: negative SKU counts need review.<?php else: ?>SKU split not prepared. System Admin: prepare each selected year in Dashboard Setup.<?php endif; ?>
    <?php else: ?>
        SKU row counts encoded SKUs, not inventory quantity or distinct item codes. Total SKUs and Item SKU count only SKUs with positive or negative Quantity; <?php echo arm_h(arm_num((float)$skuMovementStats['neutral'])); ?> zero/blank Quantity SKUs are not counted in these cards.
    <?php endif; ?>
    </p>
</section>
<?php endif; ?>

<?php if ($workspace === 'overview'): ?>
<?php
// V2.598: Overview draws the summary with the Adjustment chart engine (Bar by default), so it reads
// like the Charges Report. Trends keeps the period-card markup below.
$aovPeriodLink = function ($mode) use ($dashboardQueryBase, $trendPeriod) {
    return '<a class="' . ($trendPeriod === $mode ? 'active' : '') . '" href="adjustment_report.php?'
        . arm_h(http_build_query(array_merge($dashboardQueryBase, ['workspace' => 'overview', 'trend_period' => $mode])))
        . '">' . ($mode === 'monthly' ? 'Monthly' : 'Quarterly') . '</a>';
};
aov_panel([
    'id' => 'summary',
    'widget' => 'summary',
    'display' => 'both',
    'title' => $dashboardYearLabel . ' Adjustment Summary',
    'subtitle' => 'Net Qty by period · signed inventory quantity',
    'rows' => aov_rows(array_map(function ($row) use ($trendPeriod, $dashboardYearLabel) {
        // V2.605: say where the bar comes from. A quarter shows its months, a month shows its year(s).
        if ($trendPeriod === 'quarterly' && preg_match('/^Q([1-4])$/', (string) $row['label'], $match)) {
            $first = ($match[1] - 1) * 3 + 1;
            $row['sub'] = strtoupper(substr(arm_month_name($first), 0, 3)) . '-' . strtoupper(substr(arm_month_name($first + 2), 0, 3));
            $row['full_label'] = 'Q' . $match[1] . ' (' . arm_month_name($first) . ' - ' . arm_month_name($first + 2) . ')';
        } else {
            $row['sub'] = (string) $dashboardYearLabel;
            $row['full_label'] = trim((string) $row['full_label'] . ' ' . $dashboardYearLabel);
        }
        return $row;
    }, $trendSeries)),
    'default' => 'bar',
    'seriesNoun' => 'period',
    'periodNoun' => $trendPeriod === 'quarterly' ? 'quarters' : 'months',
    'periodLinks' => '<div class="trend-control"><span class="trend-control-label">Trend Period</span><div class="trend-switch">'
        . $aovPeriodLink('monthly') . $aovPeriodLink('quarterly') . '</div></div>',
    'basis' => 'Qty % uses signed period Qty divided by the absolute Qty across the displayed periods. SKU counts rows with an Item for Inventory imports.',
]);
?>
<?php endif; ?>

<?php if ($workspace === 'trends'): ?>
<section class="panel approved-adjustment-trend" data-adjustment-summary data-summary-metric="qty" data-summary-records>
    <div class="panel-head trend-panel-head">
        <div>
            <h2><?php echo arm_h($dashboardYearLabel); ?> Adjustment Summary</h2>
            <div class="sub">
                <span data-summary-metric-description>Net Qty by period · signed inventory quantity</span>
            </div>
        </div>
        <details class="adjustment-graph-options" data-graph-options>
            <summary class="adjustment-graph-options-button" aria-label="Graph Options for the Adjustment Summary"><span class="adjustment-graph-chips" data-summary-chips><?php echo $trendPeriod === 'quarterly' ? 'Quarterly' : 'Monthly'; ?> · Qty · Total</span><span class="adjustment-graph-options-label">Graph Options</span></summary>
            <div class="adjustment-graph-options-body">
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
            <div class="trend-control summary-period-control">
                <span class="trend-control-label">Periods</span>
                <div class="summary-period-picker" data-summary-period-picker>
                    <div class="summary-period-picker-actions"><button type="button" data-summary-period-all>All</button><button type="button" data-summary-period-none>Clear</button><span data-summary-period-count><?php echo count($trendSeries); ?> of <?php echo count($trendSeries); ?> <?php echo $trendPeriod === 'quarterly' ? 'quarters' : 'months'; ?></span></div>
                    <div class="summary-period-options" role="group" aria-label="Periods shown in the graph">
                        <?php foreach ($trendSeries as $periodOption): ?><label><input type="checkbox" data-summary-period-option value="<?php echo arm_h($periodOption['label']); ?>" checked><span><?php echo arm_h($periodOption['label']); ?></span></label><?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="trend-control summary-metric-control">
                <span class="trend-control-label">Graph Data</span>
                <div class="adjustment-display-switch" role="group" aria-label="Adjustment Summary graph data">
                    <button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button>
                    <button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button>
                    <button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button>
                    <button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button>
                </div>
            </div>
            <?php $recordDisplayControl(); ?>
        </div>
            </div>
        </details>
    </div>

    <div class="summary-both-legend" data-summary-both-legend hidden>
        <span><i class="legend-qty"></i>Qty <small>(negative: red)</small></span><span><i class="legend-sku"></i>SKU</span>
        <small>Each series uses its own scale. Compare exact values in the aligned rows below.</small>
    </div>
    <?php $trendQuantityShareTotal=$absoluteMovementTotal($trendSeries,'qty_total');$trendQuantityMax=max(array_merge([1],array_map(function($r){return abs((float)($r['qty_total']??0));},$trendSeries))); ?>
    <div class="adjustment-summary-scroll" role="region" aria-label="Adjustment Summary by period">
        <div class="summary-period-grid" style="--summary-periods:<?php echo max(1,count($trendSeries)); ?>">
            <div class="summary-axis">
                <div class="summary-grid-axis" aria-hidden="true"></div>
                <div class="summary-grid-label summary-label-period">Period</div>
                <div class="summary-grid-label summary-qty-cell" data-summary-row-label="qty">Qty</div>
                <div class="summary-grid-label summary-sku-cell" data-summary-row-label="sku">SKU</div>
                <div class="summary-grid-label summary-records-cell" data-summary-row-label="records">Records</div>
            </div>
            <?php foreach ($trendSeries as $index=>$row): ?>
                <?php
                $summaryColumn=$index+2;
                $summaryRecordsMissing=!array_key_exists('records',$row);
                $summaryRecords=$summaryRecordsMissing?'—':number_format(intval($row['records']));
                $summaryRecordsPercent=$summaryRecordsMissing?'—':number_format($recordShareTotal>0?100*intval($row['records'])/$recordShareTotal:0,2).'%';
                $trendHeight=max(7,(int)round(abs((float)($row['qty_total']??0))/$trendQuantityMax*175));
                $trendDisplayValue=arm_dashboard_movement_value($row['net'],$dashboardUsesQuantityMovement);
                $summaryQtyMissing=intval($row['records']??0)>0 && intval($row['numeric_qty_rows']??0)===0;
                $summaryQty=$summaryQtyMissing?'—':arm_num((float)($row['qty_total']??0));
                $summaryQtyRatio=$trendQuantityShareTotal>0?100*(float)($row['qty_total']??0)/$trendQuantityShareTotal:0;
                if(abs($summaryQtyRatio)<0.005)$summaryQtyRatio=0;
                $summaryQtyPercent=$summaryQtyMissing?'—':number_format($summaryQtyRatio,2).'%';
                $summarySku=arm_num((float)($row['sku_total']??0));
                $summarySkuPercent=number_format($skuShareTotal>0?100*(float)($row['sku_total']??0)/$skuShareTotal:0,2).'%';
                ?>
                <div class="summary-period-card">
                <div class="summary-period-plot <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" data-summary-graph-period data-period-title="<?php echo arm_h($row['full_label']); ?>" data-records="<?php echo arm_h((string)($row['records']??0)); ?>" data-records-available="<?php echo $summaryRecordsMissing?'0':'1'; ?>" data-records-total="<?php echo arm_h($summaryRecords); ?>" data-records-percent="<?php echo arm_h($summaryRecordsPercent); ?>" data-qty="<?php echo arm_h((string)($row['qty_total']??0)); ?>" data-qty-available="<?php echo $summaryQtyMissing?'0':'1'; ?>" data-qty-total="<?php echo arm_h($summaryQty); ?>" data-qty-percent="<?php echo arm_h($summaryQtyPercent); ?>" data-sku="<?php echo arm_h((string)($row['sku_total']??0)); ?>" data-sku-total="<?php echo arm_h($summarySku); ?>" data-sku-percent="<?php echo arm_h($summarySkuPercent); ?>">
                    <div class="summary-primary-series">
                    <small class="summary-series-label" data-summary-primary-label hidden>Qty</small>
                    <span class="summary-period-value">
                        <span class="adjustment-record-value" data-adjustment-graph-value><?php echo arm_h($summaryQty); ?></span>
                    </span>
                    <div class="summary-period-bar" style="height:<?php echo $trendHeight; ?>px" title="<?php echo arm_h($row['full_label'].' • Net Qty '.$summaryQty.' • '.$summaryQtyPercent); ?>"></div>
                    </div>
                    <div class="summary-secondary-series" hidden>
                        <small class="summary-series-label">SKU</small>
                        <span class="summary-period-value"><span class="adjustment-record-value" data-adjustment-secondary-value></span></span>
                        <div class="summary-period-bar"></div>
                    </div>
                </div>
                <div class="summary-period-heading" ><?php echo arm_h($row['label']); ?></div>
                <div class="summary-period-cell summary-qty-cell <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Qty '.$summaryQty); ?>">
                    <small class="summary-inline-label">Qty</small><strong data-summary-qty-total="<?php echo arm_h((string)($row['qty_total']??0)); ?>" title="Signed sum of Quantity for this period"><?php echo $summaryQtyMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$metricDisplay($summaryQty,(float)($row['qty_total']??0),$trendQuantityShareTotal,'Signed period Qty divided by absolute net Qty across displayed periods')); ?></strong>
                </div>
                <div class="summary-period-cell summary-sku-cell"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Total SKU '.arm_num((float)($row['sku_total']??0))); ?>">
                    <small class="summary-inline-label">SKU</small><strong data-summary-sku-total="<?php echo arm_h((string)($row['sku_total']??0)); ?>" title="Sum of SKU counts for this period"><?php echo str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$skuCountDisplay($row['sku_total']??0)); ?></strong>
                </div>
                <div class="summary-period-cell summary-records-cell" data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Records '.$summaryRecords); ?>">
                    <small class="summary-inline-label">Records</small><strong data-summary-records-total="<?php echo arm_h((string)($row['records']??0)); ?>" title="Posted record count for this period; percentage of all filtered records"><?php echo $summaryRecordsMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$recordCountDisplay($row['records'])); ?></strong>
                </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="analysis-period-note" data-summary-period-empty hidden>Choose at least one period in Graph Options to show the graph.</p>
    <p class="adjustment-summary-key"><span data-summary-percentage-description>Qty % uses signed period Qty divided by absolute net Qty across displayed periods.</span> SKU counts rows with an Item for Inventory imports. Percentages are rounded to 2 decimals.</p>
</section>
<?php endif; ?>

<?php if ($workspace === 'overview'): ?>
<?php
// V2.598: Type of Adjustment, Inventory Category, Reason of Adjustment, Transacting Location and
// Company Performance were removed from Overview only. They are unchanged in Analysis and in
// Location & Company, so no breakdown is lost.
aov_panel([
    'id' => 'business-group',
    'widget' => 'business_group',
    'display' => 'both',
    'scope' => (string) $dashboardYearLabel,
    'title' => 'SW/Ocampos',
    'subtitle' => 'Qty and SKU by SW/Ocampos group · current applied filters',
    'rows' => aov_rows($businessGroupTotals),
    'periods' => $dimensionBundle['group_periods'] ?? null,
    'default' => 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'groups',
    'basis' => 'Share uses the group value divided by the absolute total across the displayed groups.',
]);
?>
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
                        <td><?php echo $recordCountDisplay($row['records']); ?></td>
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

<?php if ($workspace==='location_company'): ?>
<?php
$companySeries=[];
foreach($companyTotals as $reasonRow){$reasonRow['full_label']=$reasonRow['label'];$companySeries[]=$reasonRow;}
?>
<?php
// V2.607: Company Performance uses the Adjustment chart engine and the Dashboard Panel Standard. Company Summary below follows its periods and Graph Data through the aov:rows event.
aov_panel([
    'id' => 'company',
    'widget' => 'company',
    'title' => 'Company Performance',
    'subtitle' => 'Net Qty by company · current applied filters',
    'rows' => aov_rows($companySeries),
    'periods' => $dimensionBundle['company_periods'] ?? null,
    'default' => count($companySeries) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'companies',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed company Qty divided by absolute net Qty across displayed companies. SKU counts rows with an Item for Inventory imports.',
]);
?>
<section id="company-summary" class="panel company-summary-panel">
<div class="panel-head"><div><h2>Company Summary</h2><div class="sub">Same selected periods and Graph Data as Company Performance · Qty: blue/red; SKU: purple</div></div></div>
<div class="company-summary-head" aria-hidden="true"><span>Company</span><span>Records</span><span data-company-summary-movement-label>Movement · Qty</span><span>Qty</span><span>SKU</span></div>
<?php $companyBarQtyMax=1;$companyBarSkuMax=1;foreach($companySeries as $barRow){$companyBarQtyMax=max($companyBarQtyMax,abs((float)($barRow['qty_total']??0)));$companyBarSkuMax=max($companyBarSkuMax,abs((float)($barRow['sku_total']??0)));} ?>
<?php foreach($companySeries as $row): ?><div class="company-summary-row" data-company-summary-name="<?php echo arm_h($row['full_label']); ?>"><strong class="company-summary-name"><?php echo arm_h($row['full_label']); ?></strong><span><small>Records</small><span data-company-summary-records><?php echo number_format($row['records']); ?></span></span><div class="company-summary-bars" aria-hidden="true">
<div class="company-summary-bar-series" data-company-summary-bar-series="qty"><small>Qty</small><div class="company-summary-bar-track"><i data-company-summary-bar="qty" class="<?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>" style="width:<?php echo min(100,100*abs((float)($row['qty_total']??0))/$companyBarQtyMax); ?>%" title="<?php echo arm_h('Qty '.arm_num($row['qty_total']??0)); ?>"></i></div></div>
<div class="company-summary-bar-series" data-company-summary-bar-series="sku" hidden><small>SKU</small><div class="company-summary-bar-track"><i data-company-summary-bar="sku" style="width:<?php echo min(100,100*abs((float)($row['sku_total']??0))/$companyBarSkuMax); ?>%" title="<?php echo arm_h('SKU '.arm_num($row['sku_total']??0)); ?>"></i></div></div>
</div><span><small>Qty</small><span data-company-summary-qty><?php echo arm_num($row['qty_total']??0); ?></span></span><span><small>SKU</small><span data-company-summary-sku><?php echo arm_num($row['sku_total']??0); ?></span></span></div><?php endforeach; ?>
<?php if(!$companySeries): ?><div class="empty">No companies match the current filters.</div><?php endif; ?>
</section>

<?php endif; ?>

<?php if ($workspace === 'location_company'): ?>
    <?php
// V2.614: All Transacting Locations on the shared chart engine (Graph Options, Monthly / Quarterly, side by side).
aov_panel([
    'id' => 'locations',
    'widget' => 'locations',
    'title' => 'All Transacting Locations',
    'subtitle' => 'Net Qty by transacting location · current applied filters',
    'rows' => aov_rows($allLocations),
    'periods' => $dimensionBundle['breakdown_periods']['allLocations'] ?? null,
    'default' => count($allLocations) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'locations',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed location Qty divided by absolute net Qty across the displayed locations. SKU counts rows with an Item for Inventory imports. Many locations: use the scrolling Horizontal Bar list.',
]);
?>
<?php endif; ?>

<?php if ($workspace === 'analysis'): ?>
<?php
$reasonSeries=[];
foreach($allReasons as $reasonRow){$reasonRow['full_label']=$reasonRow['label'];$reasonSeries[]=$reasonRow;}
?>
<?php
// V2.607: Analysis panels are ONE chart. Quarterly draws Q1-Q4 side by side for every group (horizontal when there are many) instead of a card per group.
aov_panel([
    'id' => 'type',
    'widget' => 'type',
    'title' => 'Type of Adjustment',
    'subtitle' => 'Net Qty by Type of Adjustment · current filters',
    'rows' => aov_rows($reasonSeries),
    'periods' => $analysisPeriods['reason'] ?? null,
    'default' => count($reasonSeries) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'types',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed type Qty divided by absolute net Qty across the displayed types. SKU counts rows with an Item for Inventory imports.',
]);
?>
<?php
$allianceSeries=[];foreach($allianceSummary['rows'] as $codeRow){$codeRow['full_label']=$codeRow['label'];$allianceSeries[]=$codeRow;}
$allianceQuery=array_merge($dashboardQueryBase,['workspace'=>'analysis']);
?>
<?php
// V2.607: Reason of Adjustment (Alliance prefixes) on the same engine.
aov_panel([
    'id' => 'reason',
    'widget' => 'reason',
    'title' => 'Reason of Adjustment',
    'subtitle' => 'Net Qty by Alliance Reference Code · current filters',
    'rows' => aov_rows($allianceSeries),
    'periods' => $analysisPeriods['alliance'] ?? null,
    'default' => count($allianceSeries) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'prefixes',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed code Qty divided by the absolute Qty of the displayed prefixes. SKU counts rows with an Item for Inventory imports. Rows without an Alliance code are skipped on import (Inventory Worksheet).',
]);
?>
<?php endif; ?>


<?php if ($workspace==='analysis'): ?>
<?php
$categorySeries=[];
foreach($categoryTotals as $reasonRow){$reasonRow['full_label']=$reasonRow['label'];$categorySeries[]=$reasonRow;}
?>
<?php
// V2.607: Inventory Category Breakdown on the same engine.
aov_panel([
    'id' => 'category',
    'widget' => 'category',
    'title' => 'Inventory Category Breakdown',
    'subtitle' => 'Net Qty by inventory category · current applied filters',
    'rows' => aov_rows($categorySeries),
    'periods' => $analysisPeriods['category'] ?? null,
    'default' => count($categorySeries) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'categories',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed category Qty divided by absolute net Qty across categories. SKU counts rows with an Item for Inventory imports.',
]);
?>
<?php endif; ?>

<?php if ($workspace==='location_company'): ?>
<?php
// V2.614: SW/Ocampos Breakdown on the shared chart engine.
aov_panel([
    'id' => 'business-group-breakdown',
    'widget' => 'business_group',
    'title' => 'SW/Ocampos Breakdown',
    'subtitle' => 'Net Qty by SW/Ocampos group · current applied filters',
    'rows' => aov_rows($businessGroupTotals),
    'periods' => $dimensionBundle['group_periods'] ?? null,
    'default' => count($businessGroupTotals) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'groups',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Share uses the group value divided by the absolute total across the displayed groups.',
]);
?>
<?php endif; ?>
<?php if ($workspace === 'management'): ?>

<section class="panel dashboard-layout-customizer" id="adjustmentDashboardCustomizer" aria-labelledby="adjustmentCustomizeTitle">
<div class="panel-head"><div><h2 id="adjustmentCustomizeTitle">Customize Dashboard</h2><div class="sub">Choose the layout and visible widgets across your Adjustment dashboard tabs.</div></div></div>
<form id="adjustmentLayoutForm">
<fieldset><legend>Dashboard Style</legend><div class="dash-style-options">
<?php foreach(['executive'=>'Executive','analytics'=>'Analytics','visual'=>'Visual','compact'=>'Compact','branch_focus'=>'Branch / Section Focus','audit_matrix'=>'Audit Matrix'] as $key=>$label): ?>
<label class="dash-layout-choice"><input type="radio" name="dash_style" value="<?php echo $key; ?>" <?php echo $key==='analytics'?'checked':''; ?>><span><?php echo arm_h($label); ?></span></label>
<?php endforeach; ?></div></fieldset>
<fieldset><legend>Widget Controls</legend><div class="dash-widget-options">
<?php foreach(['kpi'=>'KPI Cards','summary'=>'Adjustment Summary','type'=>'Type of Adjustment','reason'=>'Reason of Adjustment','category'=>'Inventory Category Breakdown','company'=>'Company Performance','company_summary'=>'Company Summary','locations'=>'Transacting Locations','business_group'=>'SW/Ocampos Breakdown','calculation'=>'Monthly / Quarterly Calculation','management'=>'Management Summary','warehouse'=>'Warehouse Summary','source'=>'Source Summary'] as $key=>$label): ?>
<label class="dash-layout-toggle"><span><?php echo arm_h($label); ?></span><input type="checkbox" name="dash_widgets" value="<?php echo $key; ?>" checked></label>
<?php endforeach; ?></div><p class="sub">Widget choices apply wherever that widget appears. Your graph data, display and color controls stay independent.</p></fieldset>
<div class="dash-layout-columns"><fieldset><legend>Chart View</legend><div class="dash-layout-segments">
<label class="dash-layout-choice"><input type="radio" name="dash_chart" value="bar" checked><span>Bar</span></label>
<label class="dash-layout-choice"><input type="radio" name="dash_chart" value="table"><span>Table</span></label>
</div><p class="sub">Table keeps the exact values and hides graph bars.</p></fieldset>
<fieldset><legend>Widget Size</legend><div class="dash-layout-segments">
<?php foreach(['small'=>'Small','medium'=>'Medium','large'=>'Large','full'=>'Full'] as $key=>$label): ?>
<label class="dash-layout-choice"><input type="radio" name="dash_size" value="<?php echo $key; ?>" <?php echo $key==='medium'?'checked':''; ?>><span><?php echo $label; ?></span></label>
<?php endforeach; ?></div></fieldset></div>
<div class="dash-layout-actions"><button type="submit" class="btn btn-primary">Save My Dashboard</button><button type="button" class="btn btn-light" id="adjustmentResetLayout">Reset to Default</button></div>
<p class="sub" id="adjustmentLayoutStatus" role="status" aria-live="polite">Saved per account in this browser. Use Management to change these preferences.</p>
</form></section>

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
            <b><?php echo $recordCountDisplay($kpis['records']); ?></b>
            <small>Posted records</small>
        </div>
        <div class="summary-box">
            <span><?php echo arm_h($movementNetLabel); ?></span>
            <b>
                <?php echo $movementValueDisplay($kpis['net']); ?>
            </b>
            <small><?php echo arm_h($movementSubtitle); ?></small>
        </div>
        <div class="summary-box">
            <span>Warnings</span>
            <b><?php echo $recordCountDisplay($kpis['warnings']??0); ?></b>
            <small>Non-valid quality rows</small>
        </div>
        <div class="summary-box">
            <span>Errors</span>
            <b><?php echo $recordCountDisplay($kpis['errors']??0); ?></b>
            <small>Rows marked ERROR</small>
        </div>
    </div>
</section>

<div class="workspace-two-column">
    <?php
// V2.614: Warehouse Summary on the shared chart engine.
aov_panel([
    'id' => 'warehouse',
    'widget' => 'warehouse',
    'title' => 'Warehouse Summary',
    'subtitle' => 'Net Qty by warehouse · current filters',
    'rows' => aov_rows($warehouseTotals),
    'periods' => $dimensionBundle['breakdown_periods']['warehouseTotals'] ?? null,
    'default' => count($warehouseTotals) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'warehouses',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed warehouse Qty divided by absolute net Qty across the displayed warehouses.',
]);
?>

    <?php
// V2.614: Source Summary on the shared chart engine.
aov_panel([
    'id' => 'source',
    'widget' => 'source',
    'title' => 'Source Summary',
    'subtitle' => 'Net Qty by source (Excel import, New Entry, Bulk Entry) · current filters',
    'rows' => aov_rows($sourceTotals),
    'periods' => $dimensionBundle['breakdown_periods']['sourceTotals'] ?? null,
    'default' => count($sourceTotals) > 8 ? 'horizontal' : 'bar',
    'seriesNoun' => 'group',
    'periodNoun' => 'sources',
    'scope' => (string) $dashboardYearLabel,
    'basis' => 'Qty % uses signed source Qty divided by absolute net Qty across the displayed sources.',
]);
?>
</div>
<?php endif; ?>
</div>

<?php
$reportHtml = ob_get_clean();
$reportContext = arm_download_report_context($dashboardQueryBase, $workspace, $_SESSION, (float) ($kpis['sku_total'] ?? 0));
$reportContext['module'] = 'adjustment';
$reportContext['reportTitle'] = 'Adjustment Report';
echo odr_register_html($reportHtml, $reportContext);
?>

