/** V2.598: Adjustment Overview chart engine.
 *
 * Draws the panels built by helpers/adjustment_overview.php as Bar, Horizontal Bar, Line,
 * Semi-donut or Table, with the same Graph Options layout as the Charges Report. Nothing here is
 * Charges code and nothing here knows a metric name: the metrics come from the payload's
 * metricDefs, so the same engine serves Qty / SKU / Records today and anything added later.
 *
 * It only draws values the server already authorised and placed in the payload. It never fetches,
 * never recomputes a total, and never invents a value: a metric the server marked unavailable
 * (null) stays blank instead of being shown as zero.
 */
(() => {
    'use strict';

    const SVG = 'http://www.w3.org/2000/svg';
    const TYPES = {bar: 'Bar', horizontal: 'Horizontal Bar', line: 'Line', gauge: 'Semi-donut', table: 'Table'};
    const DISPLAYS = {total: 'Total', percent: '%', both: 'Total + %'};
    const DEFAULT_COLORS = {qty: '#4c80df', negative: '#c65054', sku: '#8054cc', records: '#2f8f6b'};
    const PALETTE = ['#4c80df', '#8054cc', '#2f8f6b', '#d98324', '#c65054', '#4aa3c7', '#9c6ad4', '#6b8f2f', '#c7576f', '#3f6fb5'];
    const integer = new Intl.NumberFormat('en-US');
    const decimal = new Intl.NumberFormat('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2});

    const compactNumber = value => {
        const abs = Math.abs(value);
        const body = abs >= 1e6 ? (abs / 1e6).toFixed(abs >= 1e7 ? 0 : 1) + 'M' : abs >= 1e4 ? (abs / 1e3).toFixed(abs >= 1e5 ? 0 : 1) + 'K' : decimal.format(abs);
        return (value < 0 ? '-' : '') + body;
    };

    const svgNode = (name, attributes) => {
        const node = document.createElementNS(SVG, name);
        Object.entries(attributes || {}).forEach(([key, value]) => node.setAttribute(key, value));
        return node;
    };
    const el = (name, className, text) => {
        const node = document.createElement(name);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    document.querySelectorAll('[data-adj-chart]').forEach(root => {
        let model;
        try { model = JSON.parse(root.dataset.adjChart); } catch (_) { return; }
        const panel = root.closest('section.panel');
        if (!panel || !model || !Array.isArray(model.rows) || !Array.isArray(model.metricDefs)) return;

        const mount = root.querySelector('[data-aov-rows]');
        const legendHost = root.querySelector('[data-aov-legend]');
        if (!mount) return;

        const defs = {};
        model.metricDefs.forEach(def => { defs[def.key] = def; });
        const primaryKey = model.metricDefs[0] ? model.metricDefs[0].key : 'qty';
        const secondaryKey = model.metricDefs[1] ? model.metricDefs[1].key : primaryKey;

        /* ---------- state ---------- */

        let account = 0;
        try { account = JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext || '{}').accountId || 0; } catch (_) { /* optional */ }
        const storeKey = ['ordesk.adjustment.visual.v598', account, model.id].join(':');
        const defaults = () => ({
            type: TYPES[model.defaultType] ? model.defaultType : 'bar',
            metric: primaryKey,
            display: 'total',
            colors: {...DEFAULT_COLORS},
            hidden: [],
        });
        const metricKeys = () => Object.keys(defs);
        const readState = () => {
            const state = defaults();
            let saved = null;
            try { saved = JSON.parse(localStorage.getItem(storeKey) || 'null'); } catch (_) { /* optional storage */ }
            if (!saved || typeof saved !== 'object') return state;
            if (TYPES[saved.type]) state.type = saved.type;
            if (saved.metric === 'both' || metricKeys().includes(saved.metric)) state.metric = saved.metric;
            if (DISPLAYS[saved.display]) state.display = saved.display;
            if (saved.colors && typeof saved.colors === 'object') {
                Object.keys(DEFAULT_COLORS).forEach(key => {
                    if (typeof saved.colors[key] === 'string' && /^#[0-9a-f]{6}$/i.test(saved.colors[key])) state.colors[key] = saved.colors[key];
                });
            }
            if (Array.isArray(saved.hidden)) {
                const known = model.rows.map(row => row.label);
                state.hidden = saved.hidden.filter(label => typeof label === 'string' && known.includes(label));
            }
            return state;
        };
        const state = readState();
        const saveState = () => {
            try { localStorage.setItem(storeKey, JSON.stringify(state)); } catch (_) { /* optional storage */ }
        };

        /* ---------- values ---------- */

        const seriesKeys = () => (state.metric === 'both' ? [primaryKey, secondaryKey] : [state.metric]);
        const valueOf = (row, key) => (row[key] === null || row[key] === undefined ? null : Number(row[key]));
        const format = (value, key) => {
            if (value === null) return '—';
            return (defs[key] && defs[key].format === 'integer' ? integer : decimal).format(value);
        };
        const visible = () => model.rows.filter(row => !state.hidden.includes(row.label));
        const ordered = () => {
            const rows = visible().slice();
            const order = panel.dataset.dashboardSortOrder || 'default';
            if (order === 'default') return rows;
            const key = seriesKeys()[0];
            return rows.sort((a, b) => {
                const first = valueOf(a, key);
                const second = valueOf(b, key);
                if (first === null) return second === null ? 0 : 1;
                if (second === null) return -1;
                return order === 'descending' ? second - first : first - second;
            });
        };
        // Share basis: this metric's absolute total across the periods on screen, so the percentages
        // always add up to what the reader can see.
        const baseFor = (rows, key) => rows.reduce((total, row) => {
            const value = valueOf(row, key);
            return total + (value === null ? 0 : Math.abs(value));
        }, 0);
        const percentOf = (value, base) => {
            if (value === null) return '—';
            if (base <= 0) return '0.00%';
            let ratio = 100 * value / base;
            if (Math.abs(ratio) < 0.005) ratio = 0;
            return ratio.toFixed(2) + '%';
        };
        const valueText = (row, key, base) => {
            const value = valueOf(row, key);
            if (value === null) return '—';
            if (state.display === 'percent') return percentOf(value, base);
            if (state.display === 'both') return format(value, key) + ' · ' + percentOf(value, base);
            return format(value, key);
        };
        const colorFor = (key, value) => {
            if (key === primaryKey) return value !== null && value < 0 ? state.colors.negative : state.colors.qty;
            if (state.colors[key]) return state.colors[key];
            return PALETTE[metricKeys().indexOf(key) % PALETTE.length];
        };

        /* ---------- drawings ---------- */

        function drawLegend(rows) {
            if (!legendHost) return;
            legendHost.textContent = '';
            seriesKeys().forEach(key => {
                const chip = el('span', 'aov-legend-chip');
                const swatch = el('i');
                swatch.style.background = colorFor(key, 1);
                chip.append(swatch, document.createTextNode(defs[key] ? defs[key].label : key));
                legendHost.append(chip);
            });
            if (state.metric === 'both') legendHost.append(el('small', '', 'Each series uses its own scale. Exact values are in the Table view and in Download Report.'));
            else if (defs[seriesKeys()[0]] && defs[seriesKeys()[0]].signed) legendHost.append(el('small', '', 'Negative values use the negative colour.'));
            if (!rows.length) legendHost.append(el('small', '', 'No ' + model.periodNoun + ' selected.'));
        }

        /* Bar and Line share one plot.
         *
         * The view box is the panel's real pixel size, so the drawing is 1:1 and the chart keeps a
         * fixed, readable height instead of growing taller as the panel gets wider. The axis uses the
         * real low and high of the data, so a small negative value next to a large positive one is
         * still visible, and the left margin is sized from the widest tick label so nothing is cut off.
         */
        function plotWidthNow() {
            const measured = Math.round(mount.getBoundingClientRect().width) || mount.clientWidth || 0;
            return Math.max(320, measured || 900);
        }

        function drawPlot(rows, kind) {
            const width = plotWidthNow();
            const height = 320;
            const keys = seriesKeys();
            const shared = keys.length === 1;

            // One honest axis for a single metric. For Both, each series keeps its own scale (Qty and
            // SKU are not comparable), but they share one zero line so the baseline still means zero.
            const scales = {};
            keys.forEach(key => {
                const values = rows.map(row => valueOf(row, key)).filter(value => value !== null);
                const high = Math.max(0, ...values);
                const low = Math.min(0, ...values);
                scales[key] = {high, low, span: (high - low) || 1};
            });
            const axisKey = keys[0];
            const zeroFraction = Math.max(...keys.map(key => scales[key].high / scales[key].span));

            const tickValues = shared
                ? [scales[axisKey].high, scales[axisKey].high / 2, 0, scales[axisKey].low / 2, scales[axisKey].low]
                    .filter((value, index, all) => all.indexOf(value) === index)
                : [];
            const tickLabels = tickValues.map(value => format(value, axisKey));
            const widest = tickLabels.reduce((most, text) => Math.max(most, text.length), 3);
            // At least 64px: the row names (Qty / SKU / Records) sit in this column under the plot.
            const left = Math.max(64, shared ? Math.min(130, 24 + widest * 7) : 64);
            const right = 26, top = 30, bottom = 76;
            const plotArea = Math.max(80, width - left - right);
            const plotHeight = height - top - bottom;
            // With any negative value, keep at least 34px under the zero line so the negative bar and its
            // label sit inside the plot and never touch the month labels underneath.
            const hasNegative = keys.some(key => scales[key].low < 0);
            const zeroY = hasNegative
                ? Math.min(top + plotHeight * zeroFraction, top + plotHeight - 34)
                : top + plotHeight * zeroFraction;
            const above = Math.max(1, zeroY - top);
            const below = Math.max(1, top + plotHeight - zeroY);
            const lengthFor = (key, value) => {
                const scale = scales[key];
                if (value >= 0) return scale.high > 0 ? (value / scale.high) * above : 0;
                return scale.low < 0 ? (Math.abs(value) / Math.abs(scale.low)) * below : 0;
            };
            const yFor = value => {
                if (value >= 0) return zeroY - lengthFor(axisKey, value);
                return zeroY + lengthFor(axisKey, value);
            };

            const svg = svgNode('svg', {viewBox: '0 0 ' + width + ' ' + height, class: 'aov-plot', role: 'img'});
            const caption = svgNode('title', {});
            caption.textContent = (panel.querySelector('h2')?.textContent || 'Chart') + ' · ' + (model.current || '');
            svg.append(caption);

            // Grid and axis
            if (shared) {
                // Zero first, then any tick far enough from one already drawn. When almost everything
                // is on one side of zero the opposite ticks would land on top of the zero line.
                const kept = [];
                tickValues
                    .map((value, index) => ({value, text: tickLabels[index], y: yFor(value)}))
                    .sort((a, b) => Math.abs(a.value) - Math.abs(b.value))
                    .forEach(tick => {
                        if (tick.value !== 0 && kept.some(other => Math.abs(other.y - tick.y) < 18)) return;
                        kept.push(tick);
                    });
                kept.forEach(tick => {
                    svg.append(svgNode('line', {x1: left, x2: width - right, y1: tick.y, y2: tick.y, class: tick.value === 0 ? 'aov-axis' : 'aov-grid'}));
                    const label = svgNode('text', {x: left - 10, y: tick.y + 4, class: 'aov-tick', 'text-anchor': 'end'});
                    label.textContent = tick.text;
                    svg.append(label);
                });
            } else {
                [top, zeroY, top + plotHeight].forEach(y => {
                    svg.append(svgNode('line', {x1: left, x2: width - right, y1: y, y2: y, class: y === zeroY ? 'aov-axis' : 'aov-grid'}));
                });
            }

            const slot = plotArea / Math.max(1, rows.length);
            const barWidth = Math.min(46, Math.max(5, slot / (keys.length + 0.6)));
            const labelEvery = slot < 34 ? Math.ceil(34 / slot) : 1;
            // Pick the longest text that fits the slot: full, value only, compact (K/M), or none.
            // Exact values are always in the tooltip, the Table view and Download Report.
            const glyph = 6.9;
            // Labels are centred per slot, so neighbours are one slot apart whatever the series count.
            const room = Math.max(0, slot * 0.96 - 4);
            const compact = value => {
                const abs = Math.abs(value);
                const body = abs >= 1e6 ? (abs / 1e6).toFixed(abs >= 1e7 ? 0 : 1) + 'M' : abs >= 1e4 ? (abs / 1e3).toFixed(abs >= 1e5 ? 0 : 1) + 'K' : decimal.format(abs);
                return (value < 0 ? '-' : '') + body;
            };
            const labelFor = (row, value) => {
                const options = [valueText(row, keys[0], firstBase)];
                if (state.display === 'both') options.push(format(value, keys[0]));
                options.push(state.display === 'percent' ? percentOf(value, firstBase) : compact(value));
                return options.find(text => text.length * glyph <= room) || '';
            };
            const firstBase = baseFor(rows, keys[0]);

            rows.forEach((row, index) => {
                const centre = left + slot * (index + 0.5);
                keys.forEach((key, keyIndex) => {
                    const value = valueOf(row, key);
                    if (value === null || kind !== 'bar') return;
                    const length = lengthFor(key, value);
                    const offset = keys.length === 1 ? 0 : (keyIndex - (keys.length - 1) / 2) * (barWidth + 4);
                    const rect = svgNode('rect', {
                        x: centre + offset - barWidth / 2,
                        y: value < 0 ? zeroY : zeroY - length,
                        width: barWidth, height: Math.max(2, length), rx: 3,
                        fill: colorFor(key, value), class: 'aov-bar',
                    });
                    const tip = svgNode('title', {});
                    tip.textContent = row.full_label + ' · ' + (defs[key] ? defs[key].label : key) + ' ' + format(value, key);
                    rect.append(tip);
                    svg.append(rect);
                });

                if (index % labelEvery === 0) {
                    const maximum = Math.max(4, Math.floor(slot * labelEvery / 7));
                    const label = svgNode('text', {x: centre, y: height - bottom + 34, class: 'aov-tick', 'text-anchor': 'middle'});
                    label.textContent = row.label.length > maximum ? row.label.slice(0, maximum - 1) + '…' : row.label;
                    const tip = svgNode('title', {});
                    tip.textContent = row.full_label;
                    label.append(tip);
                    svg.append(label);
                }

                // Values for the first series only, so the plot stays readable.
                const value = valueOf(row, keys[0]);
                // With two series the bars sit side by side, so labels above them would run into the neighbour bar;
                // the aligned rows under the chart carry the exact values instead.
                const shownText = value === null || keys.length > 1 ? '' : labelFor(row, value);
                if (shownText) {
                    const length = lengthFor(keys[0], value);
                    const text = svgNode('text', {
                        // Centred over the first series' own bar when two series share the slot.
                        x: centre + (keys.length === 1 ? 0 : -(barWidth + 4) / 2), y: value < 0 ? zeroY + length + 15 : zeroY - length - 8,
                        class: 'aov-value', 'text-anchor': 'middle',
                    });
                    text.textContent = shownText;
                    svg.append(text);
                }
            });

            if (kind === 'line') {
                keys.forEach(key => {
                    const points = [];
                    rows.forEach((row, index) => {
                        const value = valueOf(row, key);
                        if (value === null) return;
                        const x = left + slot * (index + 0.5);
                        const y = value < 0 ? zeroY + lengthFor(key, value) : zeroY - lengthFor(key, value);
                        points.push(x + ',' + y);
                        svg.append(svgNode('circle', {cx: x, cy: y, r: 3.5, fill: colorFor(key, value), class: 'aov-dot'}));
                    });
                    if (points.length > 1) {
                        svg.append(svgNode('polyline', {
                            points: points.join(' '), fill: 'none', stroke: colorFor(key, 1),
                            'stroke-width': 2.5, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', class: 'aov-line',
                        }));
                    }
                });
            }

            mount.append(svg);
            return {left, right, slot};
        }

        /* Aligned value rows under the plot, like the Adjustment Summary and Company Performance panels:
         * one row per metric, one cell per column, so every bar has its exact value straight below it. */
        function drawValueRows(rows, geometry) {
            const keys = state.metric === 'both' ? metricKeys() : [state.metric];
            const wrap = el('div', 'aov-values');
            wrap.style.paddingRight = geometry.right + 'px';
            const columns = geometry.left + 'px repeat(' + rows.length + ', minmax(0, 1fr))';
            const narrow = geometry.slot < 58;
            keys.forEach(key => {
                const line = el('div', 'aov-values-row aov-values-' + key);
                line.style.gridTemplateColumns = columns;
                line.append(el('div', 'aov-values-label', defs[key] ? defs[key].label : key));
                const base = baseFor(rows, key);
                rows.forEach(row => {
                    const value = valueOf(row, key);
                    const cell = el('div', 'aov-values-cell' + (value !== null && value < 0 ? ' negative' : ''));
                    cell.title = row.full_label + ' · ' + (defs[key] ? defs[key].label : key) + ' ' + format(value, key);
                    if (value === null) cell.textContent = '—';
                    else {
                        const main = narrow ? compactNumber(value) : format(value, key);
                        if (state.display === 'percent') cell.textContent = percentOf(value, base);
                        else {
                            cell.append(el('strong', '', main));
                            if (state.display === 'both') cell.append(el('small', '', percentOf(value, base)));
                        }
                    }
                    line.append(cell);
                });
                wrap.append(line);
            });
            mount.append(wrap);
        }

        function drawHorizontal(rows) {
            const keys = seriesKeys();
            const list = el('div', 'aov-rows');
            const maxima = {};
            keys.forEach(key => {
                maxima[key] = Math.max(1, ...rows.map(row => {
                    const value = valueOf(row, key);
                    return value === null ? 0 : Math.abs(value);
                }));
            });
            rows.forEach(row => {
                const line = el('div', 'aov-row');
                const name = el('span', 'aov-row-name', row.label);
                name.title = row.full_label;
                line.append(name);
                const tracks = el('div', 'aov-row-tracks');
                keys.forEach(key => {
                    const value = valueOf(row, key);
                    const base = baseFor(rows, key);
                    const track = el('div', 'aov-track');
                    const fill = el('i', 'aov-fill');
                    fill.style.width = (value === null ? 0 : Math.min(100, Math.abs(value) / maxima[key] * 100)) + '%';
                    fill.style.background = colorFor(key, value);
                    track.append(fill);
                    const cell = el('div', 'aov-row-series');
                    if (keys.length > 1) cell.append(el('small', '', defs[key] ? defs[key].label : key));
                    cell.append(track, el('span', 'aov-row-value', valueText(row, key, base)));
                    tracks.append(cell);
                });
                line.append(tracks);
                list.append(line);
            });
            mount.append(list);
        }

        function drawGauge(rows) {
            const key = seriesKeys()[0];
            const base = baseFor(rows, key);
            const wrap = el('div', 'aov-gauge-wrap');
            const svg = svgNode('svg', {viewBox: '0 0 200 118', class: 'aov-gauge', role: 'img'});
            let offset = 0;
            rows.forEach((row, index) => {
                const value = valueOf(row, key);
                if (value === null || base <= 0) return;
                const length = Math.abs(value) / base * 100;
                const arc = svgNode('path', {
                    d: 'M 20 100 A 80 80 0 0 1 180 100',
                    fill: 'none', 'stroke-width': 22, pathLength: 100,
                    stroke: row.color || PALETTE[index % PALETTE.length],
                    'stroke-dasharray': length + ' 100', 'stroke-dashoffset': -offset,
                });
                arc.append(svgNode('title', {}));
                arc.querySelector('title').textContent = row.full_label + ' · ' + format(value, key) + ' · ' + percentOf(value, base);
                svg.append(arc);
                offset += length;
            });
            wrap.append(svg);
            const legend = el('div', 'aov-gauge-legend');
            rows.forEach((row, index) => {
                const value = valueOf(row, key);
                const item = el('span', 'aov-legend-chip');
                const swatch = el('i');
                swatch.style.background = PALETTE[index % PALETTE.length];
                item.append(swatch, document.createTextNode(row.label + ' · ' + valueText(row, key, base)));
                item.title = row.full_label;
                legend.append(item);
            });
            wrap.append(legend);
            mount.append(wrap);
        }

        function drawTable(rows) {
            const keys = metricKeys();
            const table = el('table', 'aov-table');
            const head = el('thead');
            const headRow = el('tr');
            headRow.append(el('th', '', model.seriesNoun === 'group' ? 'Group' : 'Period'));
            keys.forEach(key => headRow.append(el('th', '', defs[key].label)));
            head.append(headRow);
            const body = el('tbody');
            const bases = {};
            keys.forEach(key => { bases[key] = baseFor(rows, key); });
            rows.forEach(row => {
                const line = el('tr');
                const name = el('td', '', row.label);
                name.title = row.full_label;
                line.append(name);
                keys.forEach(key => line.append(el('td', '', valueText(row, key, bases[key]))));
                body.append(line);
            });
            table.append(head, body);
            mount.append(table);
        }

        /* ---------- render ---------- */

        function syncControls() {
            const typeSelect = panel.querySelector('[data-aov-type]');
            if (typeSelect) typeSelect.value = state.type;
            panel.querySelectorAll('[data-aov-metric]').forEach(button => {
                const on = button.dataset.aovMetric === state.metric;
                button.classList.toggle('active', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            panel.querySelectorAll('[data-aov-display]').forEach(button => {
                const on = button.dataset.aovDisplay === state.display;
                button.classList.toggle('active', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            panel.querySelectorAll('[data-aov-color]').forEach(input => { input.value = state.colors[input.dataset.aovColor] || input.value; });
            panel.querySelectorAll('[data-aov-period-option]').forEach(box => { box.checked = !state.hidden.includes(box.value); });
            const count = panel.querySelector('[data-aov-period-count]');
            if (count) count.textContent = visible().length + ' of ' + model.rows.length + ' ' + model.periodNoun;
            const chips = panel.querySelector('[data-aov-chips]');
            if (chips) {
                const subset = visible().length < model.rows.length ? ' (' + visible().length + ' of ' + model.rows.length + ')' : '';
                const metricLabel = state.metric === 'both'
                    ? (defs[primaryKey].label + ' + ' + defs[secondaryKey].label)
                    : (defs[state.metric] ? defs[state.metric].label : state.metric);
                chips.textContent = [TYPES[state.type] + subset, metricLabel, DISPLAYS[state.display]].join(' · ');
            }
            // The shared sort script reads this to label its basis.
            panel.dataset.summaryMetric = state.metric === 'both' ? 'qty' : state.metric;
            panel.dataset.recordDisplay = state.display;
            // Named apart from the [data-aov-type] control: a state attribute on the panel would
            // otherwise be matched by closest() when a control inside the panel fires.
            panel.dataset.aovChartType = state.type;
        }

        function render() {
            const rows = ordered();
            mount.textContent = '';
            syncControls();
            drawLegend(rows);
            if (!rows.length) {
                mount.append(el('div', 'empty', 'Choose at least one ' + (model.seriesNoun === 'group' ? 'group' : 'period') + ' in Graph Options to show this graph.'));
            } else if (state.type === 'table') drawTable(rows);
            else if (state.type === 'horizontal') drawHorizontal(rows);
            else if (state.type === 'gauge') drawGauge(rows);
            else {
                const geometry = drawPlot(rows, state.type === 'line' ? 'line' : 'bar');
                drawValueRows(rows, geometry);
            }
            // What is on screen, for Download Report. Values only, no markup.
            root.dataset.adjShown = JSON.stringify({
                metric: state.metric, display: state.display, type: state.type,
                seriesNoun: model.seriesNoun, metricDefs: model.metricDefs, rows: rows,
            });
            saveState();
        }

        /* ---------- events ---------- */

        panel.addEventListener('change', event => {
            const type = event.target.closest('[data-aov-type]');
            if (type) { if (TYPES[type.value]) state.type = type.value; render(); return; }
            const colour = event.target.closest('[data-aov-color]');
            if (colour) { state.colors[colour.dataset.aovColor] = colour.value; render(); return; }
            const option = event.target.closest('[data-aov-period-option]');
            if (option) {
                state.hidden = [...panel.querySelectorAll('[data-aov-period-option]')].filter(box => !box.checked).map(box => box.value);
                render();
            }
        });

        panel.addEventListener('click', event => {
            const metricButton = event.target.closest('[data-aov-metric]');
            if (metricButton) { state.metric = metricButton.dataset.aovMetric; render(); return; }
            const displayButton = event.target.closest('[data-aov-display]');
            if (displayButton) { state.display = displayButton.dataset.aovDisplay; render(); return; }
            if (event.target.closest('[data-aov-period-all]')) { state.hidden = []; render(); return; }
            if (event.target.closest('[data-aov-period-none]')) { state.hidden = model.rows.map(row => row.label); render(); return; }
            if (event.target.closest('[data-aov-reset-colors]')) { state.colors = {...DEFAULT_COLORS}; render(); return; }
            if (event.target.closest('[data-aov-reset]')) {
                const fresh = defaults();
                Object.keys(fresh).forEach(key => { state[key] = fresh[key]; });
                panel.dataset.dashboardSortOrder = 'default';
                const sort = panel.querySelector('[data-dashboard-sort]');
                if (sort) sort.value = 'default';
                render();
            }
        });

        // dashboard_sort.js leaves panels flagged data-charges-panel alone and tells them instead,
        // which is what this engine needs: it re-orders its own model rather than the DOM.
        panel.addEventListener('charges:sort-change', render);

        render();

        // The plot is drawn 1:1 in real pixels, so redraw when the panel width changes (window resize,
        // sidebar collapse). Width-only and debounced, so it never loops on its own height.
        if (typeof ResizeObserver === 'function') {
            let lastWidth = Math.round(mount.getBoundingClientRect().width);
            let timer = 0;
            new ResizeObserver(() => {
                const now = Math.round(mount.getBoundingClientRect().width);
                if (!now || Math.abs(now - lastWidth) < 8) return;
                lastWidth = now;
                clearTimeout(timer);
                timer = setTimeout(render, 120);
            }).observe(mount);
        }
    });
})();
