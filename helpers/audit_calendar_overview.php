<?php
/* V2.643: Audit Calendar chart panels. Same panel shell and Graph Options order as the Adjustment / Charges panels
 * (DESIGN.md "ORDESK Dashboard Panel Standard"), drawn by the shared engine assets/adjustment_overview.js.
 * The engine reads the metric names from the payload, so Audit Calendar maps its own metrics onto the engine's
 * first, second and third value slots: qty = first metric, sku = second, records = third. */

if (!function_exists('acal_panel_types')) {
    function acal_panel_types()
    {
        return ['bar' => 'Bar', 'horizontal' => 'Horizontal Bar', 'line' => 'Line', 'gauge' => 'Semi-donut', 'table' => 'Table'];
    }
}

if (!function_exists('acal_panel')) {
    /* $options: id, title, subtitle, rows (label, full_label, sub, qty, sku, records), metrics (up to 3:
     * ['label'=>..., 'format'=>'integer'|'decimal', 'color'=>'#hex']), default (chart type), seriesNoun,
     * periodNoun, basis. */
    function acal_panel(array $options)
    {
        $id = (string) ($options['id'] ?? 'panel');
        $title = (string) ($options['title'] ?? '');
        $subtitle = (string) ($options['subtitle'] ?? '');
        $rows = array_values((array) ($options['rows'] ?? []));
        $types = acal_panel_types();
        $default = isset($types[$options['default'] ?? '']) ? $options['default'] : 'bar';
        $periodNoun = (string) ($options['periodNoun'] ?? 'groups');
        $slots = ['qty', 'sku', 'records'];
        $defaultColors = ['qty' => '#4c80df', 'sku' => '#8054cc', 'records' => '#2f8f6b'];
        $metrics = [];
        foreach (array_slice(array_values((array) ($options['metrics'] ?? [])), 0, 3) as $i => $metric) {
            $metrics[] = ['slot' => $slots[$i], 'label' => (string) $metric['label'], 'format' => ($metric['format'] ?? 'integer') === 'decimal' ? 'decimal' : 'integer', 'color' => $metric['color'] ?? $defaultColors[$slots[$i]]];
        }
        if (!$metrics) return;
        $metricDefs = [];
        foreach ($metrics as $m) $metricDefs[] = ['key' => $m['slot'], 'label' => $m['label'], 'format' => $m['format'], 'signed' => false];
        $cleanRows = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') $label = '—';
            $clean = ['label' => $label, 'full_label' => (string) ($row['full_label'] ?? $label), 'sub' => isset($row['sub']) ? (string) $row['sub'] : '', 'qty' => null, 'sku' => null, 'records' => null];
            foreach ($slots as $slot) {
                if (array_key_exists($slot, $row) && $row[$slot] !== null) $clean[$slot] = $slot === 'qty' || $slot === 'sku' || $slot === 'records' ? (float) $row[$slot] : null;
            }
            $cleanRows[] = $clean;
        }
        $payload = [
            'version' => 1,
            'id' => 'acal-' . $id,
            'metricDefs' => $metricDefs,
            'rows' => $cleanRows,
            'seriesNoun' => (string) ($options['seriesNoun'] ?? 'group'),
            'periodNoun' => $periodNoun,
            'defaultType' => $default,
            'defaultDisplay' => 'total',
            'current' => $subtitle,
            'scope' => (string) ($options['scope'] ?? ''),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) $json = '{}';
        $firstLabel = $metrics[0]['label'];
        $groupsLabel = ($options['seriesNoun'] ?? 'group') === 'group' ? 'Groups' : 'Periods';
        ?>
<section class="panel overview-card aov-panel" id="aov-acal-<?php echo acal_h($id); ?>"
    data-charges-panel="acal-<?php echo acal_h($id); ?>"
    data-summary-metric="qty" data-record-display="total" data-aov-default="<?php echo acal_h($default); ?>">
    <div class="panel-head trend-panel-head">
        <div>
            <h2><?php echo acal_h($title); ?></h2>
            <div class="sub"><?php echo acal_h($subtitle); ?></div>
        </div>
        <details class="adjustment-graph-options" data-graph-options>
            <summary class="adjustment-graph-options-button" aria-label="Graph Options for <?php echo acal_h($title); ?>"><span class="adjustment-graph-chips" data-aov-chips><?php echo acal_h($types[$default] . ' · ' . $firstLabel . ' · Total'); ?></span><span class="adjustment-graph-options-label">Graph Options</span></summary>
            <div class="adjustment-graph-options-body">
                <div class="trend-toolbar">
                    <div class="trend-control">
                        <span class="trend-control-label">Chart Type</span>
                        <select data-aov-type aria-label="Chart type for <?php echo acal_h($title); ?>">
                            <?php foreach ($types as $value => $label): ?>
                            <option value="<?php echo acal_h($value); ?>"<?php echo $value === $default ? ' selected' : ''; ?>><?php echo acal_h($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="trend-control" data-aov-bar-style-host>
                        <span class="trend-control-label">Bar style</span>
                        <select data-aov-bar-style aria-label="Bar style for <?php echo acal_h($title); ?>">
                            <option value="extruded" selected>Extruded 3D</option>
                            <option value="deep">Deep block 3D</option>
                            <option value="floor">Floor grid 3D</option>
                            <option value="flat">Flat</option>
                        </select>
                    </div>
                    <div class="trend-control" data-aov-donut-style-host hidden>
                        <span class="trend-control-label">Donut style</span>
                        <select data-aov-donut-style aria-label="Donut style for <?php echo acal_h($title); ?>">
                            <option value="tilt" selected>Tilted 3D</option>
                            <option value="face">Face-on 3D</option>
                            <option value="deep">Deep block + floor 3D</option>
                            <option value="flat">Flat</option>
                        </select>
                    </div>
                    <div class="trend-control aov-period-control">
                        <span class="trend-control-label"><?php echo acal_h($groupsLabel); ?></span>
                        <div class="aov-period-picker" data-aov-period-picker>
                            <div class="aov-period-actions"><button type="button" data-aov-period-all>All</button><button type="button" data-aov-period-none>Clear</button><span data-aov-period-count><?php echo count($cleanRows); ?> of <?php echo count($cleanRows); ?> <?php echo acal_h($periodNoun); ?></span></div>
                            <div class="aov-period-options" role="group" aria-label="<?php echo acal_h($periodNoun); ?> shown in the graph">
                                <?php foreach ($cleanRows as $row): ?><label><input type="checkbox" data-aov-period-option value="<?php echo acal_h($row['label']); ?>" checked><span><?php echo acal_h($row['label']); ?></span></label><?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Graph Data</span>
                        <div class="adjustment-display-switch" role="group" aria-label="Graph data for <?php echo acal_h($title); ?>">
                            <?php foreach ($metrics as $i => $m): ?>
                            <button type="button" data-aov-metric="<?php echo acal_h($m['slot']); ?>"<?php echo $i === 0 ? ' class="active" aria-pressed="true"' : ' aria-pressed="false"'; ?>><?php echo acal_h($m['label']); ?></button>
                            <?php endforeach; ?>
                            <?php if (count($metrics) > 1): ?><button type="button" data-aov-metric="both" aria-pressed="false" title="<?php echo acal_h($metrics[0]['label'] . ' and ' . $metrics[1]['label']); ?>">Both</button><?php endif; ?>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Display</span>
                        <div class="adjustment-display-switch" role="group" aria-label="Value display for <?php echo acal_h($title); ?>">
                            <button type="button" data-aov-display="total" class="active" aria-pressed="true">Total</button>
                            <button type="button" data-aov-display="percent" aria-pressed="false">%</button>
                            <button type="button" data-aov-display="both" aria-pressed="false">Total + %</button>
                        </div>
                    </div>
                    <div class="trend-control">
                        <span class="trend-control-label">Colors</span>
                        <div class="aov-colors">
                            <?php foreach ($metrics as $m): ?>
                            <label><?php echo acal_h($m['label']); ?><input type="color" data-aov-color="<?php echo acal_h($m['slot']); ?>" value="<?php echo acal_h($m['color']); ?>"></label>
                            <?php endforeach; ?>
                            <button type="button" data-aov-reset-colors>Reset colors</button>
                        </div>
                    </div>
                    <button type="button" class="aov-reset" data-aov-reset>Reset graph</button>
                </div>
            </div>
        </details>
    </div>
    <div class="aov-chart" data-adj-chart="<?php echo acal_h($json); ?>" data-aov-id="acal-<?php echo acal_h($id); ?>">
        <div class="aov-legend" data-aov-legend></div>
        <div data-aov-rows></div>
        <noscript>Enable JavaScript to view this chart.</noscript>
    </div>
    <?php if (!empty($options['basis'])): ?><p class="adjustment-summary-key"><?php echo acal_h($options['basis']); ?></p><?php endif; ?>
</section>
        <?php
    }
}
