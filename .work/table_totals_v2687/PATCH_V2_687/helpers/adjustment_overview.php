<?php
/* V2.598: Adjustment Overview chart panels, built like the Charges Report chart panels.
 * One panel shell (title, sub, chips, Graph Options) plus one payload that the Adjustment chart
 * engine (assets/adjustment_overview.js) can draw as bar, horizontal, line, semi-donut or table.
 * No Charges file is used or changed; only the visual contract is shared. */

if (!function_exists('aov_metric_defs')) {
    function aov_metric_defs()
    {
        // The engine reads these: no metric name is hard-coded inside the JavaScript.
        return [
            ['key' => 'qty', 'label' => 'Qty', 'format' => 'decimal', 'signed' => true],
            ['key' => 'sku', 'label' => 'SKU', 'format' => 'integer', 'signed' => false],
            ['key' => 'records', 'label' => 'Records', 'format' => 'integer', 'signed' => false],
        ];
    }
}

if (!function_exists('aov_rows')) {
    /* Normalizes the rows the dashboard already computed into one row shape for the engine.
     * $map names the source keys, so period rows and group rows both arrive here unchanged. */
    function aov_rows($rows, $map = [])
    {
        $qtyKey = $map['qty'] ?? 'qty_total';
        $skuKey = $map['sku'] ?? 'sku_total';
        $recordsKey = $map['records'] ?? 'records';
        $out = [];
        foreach ((array) $rows as $row) {
            if (!is_array($row)) continue;
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') $label = '—';
            // Breakdown rows carry the chosen movement in 'total'; period rows carry 'qty_total'.
            $rowQtyKey = array_key_exists($qtyKey, $row) || !array_key_exists('total', $row) ? $qtyKey : 'total';
            // A row with records but no numeric Quantity must stay blank instead of showing a zero.
            $qtyAvailable = array_key_exists($rowQtyKey, $row)
                && !(array_key_exists('numeric_qty_rows', $row)
                    && intval($row['records'] ?? 0) > 0
                    && intval($row['numeric_qty_rows']) === 0);
            $out[] = [
                'label' => $label,
                'full_label' => (string) ($row['full_label'] ?? $label),
                // Optional second axis line: the months a quarter covers, or the year(s) a month belongs to.
                'sub' => isset($row['sub']) ? (string) $row['sub'] : '',
                'qty' => $qtyAvailable ? (float) ($row[$rowQtyKey] ?? 0) : null,
                'sku' => array_key_exists($skuKey, $row) ? (float) $row[$skuKey] : null,
                'records' => array_key_exists($recordsKey, $row) ? intval($row[$recordsKey]) : null,
            ];
        }
        return $out;
    }
}

if (!function_exists('aov_chart_types')) {
    function aov_chart_types()
    {
        return [
            'bar' => 'Bar',
            'horizontal' => 'Horizontal Bar',
            'line' => 'Line',
            'gauge' => 'Semi-donut',
            'table' => 'Table',
        ];
    }
}

if (!function_exists('aov_panel')) {
    /* $options: id, title, subtitle, rows, default (chart type), seriesNoun, periodLinks (HTML),
     * periodNoun ('months'/'quarters'/'groups'), basis (the small print under the chart). */
    function aov_panel(array $options)
    {
        $id = (string) ($options['id'] ?? 'panel');
        $title = (string) ($options['title'] ?? '');
        $subtitle = (string) ($options['subtitle'] ?? '');
        $rows = (array) ($options['rows'] ?? []);
        $types = aov_chart_types();
        $default = isset($types[$options['default'] ?? '']) ? $options['default'] : 'bar';
        $periodNoun = (string) ($options['periodNoun'] ?? 'periods');
        $payload = [
            'version' => 1,
            'id' => $id,
            'metricDefs' => aov_metric_defs(),
            'rows' => $rows,
            'seriesNoun' => (string) ($options['seriesNoun'] ?? 'period'),
            'periodNoun' => $periodNoun,
            'defaultType' => $default,
            'defaultDisplay' => in_array(($options['display'] ?? 'total'), ['total', 'percent', 'both'], true) ? ($options['display'] ?? 'total') : 'total',
            'current' => $subtitle,
            'scope' => (string) ($options['scope'] ?? ''),
            // V2.641: the years these numbers really cover, so the page can check each per-year request came back with that year only.
            'years' => array_values(array_map('intval', (array) ($GLOBALS['aov_years'] ?? []))),
        ];
        // Optional: the same rows split by month (1-12; 0 = rows with no month). The engine then offers
        // Monthly / Quarterly and a period checklist, exactly like the Charges group panels.
        $hasPeriods = false;
        if (!empty($options['periods']) && is_array($options['periods'])) {
            $data = [];
            foreach ($options['periods'] as $month => $monthRows) {
                $month = intval($month);
                if ($month >= 0 && $month <= 12) $data[(string) $month] = aov_rows($monthRows);
            }
            if ($data) {
                $payload['periods'] = ['data' => $data];
                $hasPeriods = true;
            }
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) $json = '{}';
        ?>
<section class="panel overview-card aov-panel" id="aov-<?php echo arm_h($id); ?>"
    data-charges-panel="adjustment-<?php echo arm_h($id); ?>"
    <?php if (!empty($options['widget'])): ?>data-aov-widget="<?php echo arm_h($options['widget']); ?>"<?php endif; ?>
    data-summary-metric="qty" data-record-display="total" data-aov-default="<?php echo arm_h($default); ?>">
    <div class="panel-head trend-panel-head">
        <div>
            <h2><?php echo arm_h($title); ?></h2>
            <div class="sub"><?php echo arm_h($subtitle); ?></div>
        </div>
        <details class="adjustment-graph-options" data-graph-options>
            <summary class="adjustment-graph-options-button" aria-label="Graph Options for <?php echo arm_h($title); ?>"><span class="adjustment-graph-chips" data-aov-chips><?php echo arm_h($types[$default]); ?> · Qty · Total</span><span class="adjustment-graph-options-label">Graph Options</span></summary>
            <div class="adjustment-graph-options-body">
                <div class="trend-toolbar">
                    <div class="trend-control">
                        <span class="trend-control-label">Chart Type</span>
                        <select data-aov-type aria-label="Chart type for <?php echo arm_h($title); ?>">
                            <?php foreach ($types as $value => $label): ?>
                            <option value="<?php echo arm_h($value); ?>"<?php echo $value === $default ? ' selected' : ''; ?>><?php echo arm_h($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="trend-control" data-aov-bar-style-host>
                        <span class="trend-control-label">Bar style</span>
                        <select data-aov-bar-style aria-label="Bar style for <?php echo arm_h($title); ?>">
                            <option value="extruded" selected>Extruded 3D</option>
                            <option value="deep">Deep block 3D</option>
                            <option value="floor">Floor grid 3D</option>
                            <option value="flat">Flat</option>
                        </select>
                    </div>
                    <div class="trend-control" data-aov-donut-style-host hidden>
                        <span class="trend-control-label">Donut style</span>
                        <select data-aov-donut-style aria-label="Donut style for <?php echo arm_h($title); ?>">
                            <option value="tilt" selected>Tilted 3D</option>
                            <option value="face">Face-on 3D</option>
                            <option value="deep">Deep block + floor 3D</option>
                            <option value="flat">Flat</option>
                        </select>
                    </div>
                    <?php if (!empty($options['periodLinks'])) echo $options['periodLinks']; ?>
                    <?php if ($hasPeriods): ?>
                    <div class="trend-control" data-aov-pperiod-mode-host>
                        <span class="trend-control-label">Period</span>
                        <div class="adjustment-display-switch" role="group" aria-label="Period for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-pmode="monthly" class="active" aria-pressed="true">Monthly</button>
                            <button type="button" data-aov-pmode="quarterly" aria-pressed="false">Quarterly</button>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Show periods</span>
                        <div class="adjustment-display-switch" role="group" aria-label="How the chosen periods are drawn for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-compare="side" aria-pressed="false" title="One bar per period inside every group">Side by side</button>
                            <button type="button" data-aov-compare="combined" class="active" aria-pressed="true" title="The chosen periods added together">Combined</button>
                        </div>
                    </div>
                    <div class="trend-control aov-period-control" data-aov-pperiod-host>
                        <span class="trend-control-label">Months</span>
                        <div class="aov-period-picker">
                            <div class="aov-period-actions"><button type="button" data-aov-pperiod-all>All</button><span data-aov-pperiod-count></span></div>
                            <div class="aov-period-options" role="group" aria-label="Periods used by the chart" data-aov-pperiod-options></div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="trend-control aov-period-control">
                        <span class="trend-control-label"><?php echo ($options['seriesNoun'] ?? 'period') === 'group' ? 'Groups' : 'Periods'; ?></span>
                        <div class="aov-period-picker" data-aov-period-picker>
                            <div class="aov-period-actions"><button type="button" data-aov-period-all>All</button><button type="button" data-aov-period-none>Clear</button><span data-aov-period-count><?php echo count($rows); ?> of <?php echo count($rows); ?> <?php echo arm_h($periodNoun); ?></span></div>
                            <div class="aov-period-options" role="group" aria-label="<?php echo arm_h($periodNoun); ?> shown in the graph">
                                <?php foreach ($rows as $row): ?><label><input type="checkbox" data-aov-period-option value="<?php echo arm_h($row['label']); ?>" checked><span><?php echo arm_h($row['label']); ?></span></label><?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Graph Data</span>
                        <div class="adjustment-display-switch" role="group" aria-label="Graph data for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-metric="qty" class="active" aria-pressed="true">Qty</button>
                            <button type="button" data-aov-metric="sku" aria-pressed="false">SKU</button>
                            <button type="button" data-aov-metric="records" aria-pressed="false">Records</button>
                            <button type="button" data-aov-metric="both" aria-pressed="false" title="Qty and SKU">Both</button>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Display</span>
                        <div class="adjustment-display-switch" role="group" aria-label="Value display for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-display="total" class="active" aria-pressed="true">Total</button>
                            <button type="button" data-aov-display="percent" aria-pressed="false">%</button>
                            <button type="button" data-aov-display="both" aria-pressed="false">Total + %</button>
                        </div>
                    </div>
                    <div class="trend-control" data-aov-yview-host hidden>
                        <span class="trend-control-label">Year view</span>
                        <div class="adjustment-display-switch" role="group" aria-label="How the chosen years are shown for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-yview="compare" class="active" aria-pressed="true" title="All chosen years in one graph, side by side, to compare">Compare</button>
                            <button type="button" data-aov-yview="separate" aria-pressed="false" title="One block per year">Separate</button>
                        </div>
                    </div>
                    <div class="trend-control" data-aov-ylayout-host hidden>
                        <span class="trend-control-label">Year layout</span>
                        <div class="adjustment-display-switch" role="group" aria-label="How the years are laid out for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-ylayout="auto" class="active" aria-pressed="true" title="Side by side when it fits, otherwise one under the other">Auto</button>
                            <button type="button" data-aov-ylayout="side" aria-pressed="false" title="Years next to each other (scrolls sideways when wide)">Side by side</button>
                            <button type="button" data-aov-ylayout="stack" aria-pressed="false" title="One year under the other">Stacked</button>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Colors</span>
                        <div class="aov-colors">
                            <label>Qty<input type="color" data-aov-color="qty" value="#4c80df"></label>
                            <label>Negative Qty<input type="color" data-aov-color="negative" value="#c65054"></label>
                            <label>SKU<input type="color" data-aov-color="sku" value="#8054cc"></label>
                            <label>Records<input type="color" data-aov-color="records" value="#2f8f6b"></label>
                            <span class="aov-period-colors" data-aov-period-colors hidden></span>
                            <span class="aov-period-colors aov-year-colors" data-aov-year-colors hidden></span>
                            <button type="button" data-aov-reset-colors>Reset colors</button>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Highlight highest</span>
                        <div class="adjustment-display-switch" role="group" aria-label="Highlight the highest value in tables for <?php echo arm_h($title); ?>">
                            <button type="button" data-aov-hi="on" class="active" aria-pressed="true">ON</button>
                            <button type="button" data-aov-hi="off" aria-pressed="false">OFF</button>
                        </div>
                    </div>
                    <button type="button" class="aov-reset" data-aov-reset>Reset graph</button>
                </div>
            </div>
        </details>
    </div>
    <div class="aov-chart" data-adj-chart="<?php echo arm_h($json); ?>" data-aov-id="<?php echo arm_h($id); ?>">
        <div class="aov-legend" data-aov-legend></div>
        <div data-aov-rows></div>
        <noscript>Enable JavaScript to view this chart. The values are also in Download Report.</noscript>
    </div>
    <?php if (!empty($options['basis'])): ?><p class="adjustment-summary-key"><?php echo arm_h($options['basis']); ?></p><?php endif; ?>
</section>
        <?php
    }
}
