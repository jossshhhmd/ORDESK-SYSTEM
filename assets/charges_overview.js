/** V2.538: Independent Overview charts over authorised prepared aggregates. */
(() => {
    'use strict';
    const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP', minimumFractionDigits: 2});
    const integer = new Intl.NumberFormat('en-PH', {maximumFractionDigits: 0});
    const defaults = {positive: '#4c80df', negative: '#c65054', records: '#8054cc'};
    const palette = ['#d95b66', '#8054cc', '#d49c22', '#8197b5'];
    const make = (tag, cls, text) => {
        const node = document.createElement(tag);
        node.className = cls || '';
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const svgNode = (tag, attributes) => {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, String(value)));
        return node;
    };
    document.querySelectorAll('.dashboard-content[data-workspace="overview"] .ordesk-kpi-card strong').forEach(value => {
        value.title = value.textContent.trim() + (value.title ? ' · ' + value.title : '');
    });
    document.querySelectorAll('[data-cov-chart]').forEach(root => {
        let model;
        try { model = JSON.parse(root.dataset.covChart); } catch (_) { return; }
        const panel = root.closest('section.panel');
        if (!panel || !Array.isArray(model.rows)) return;
        let account = 0;
        try { account = JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext || '{}').accountId || 0; } catch (_) { /* Optional context. */ }
        root.querySelectorAll('.cov-legend span').forEach((chip, index) => {
            const scope = index ? model.previous : model.current;
            chip.title = scope;
            chip.textContent = scope.split(' · ')[0] + (index ? ' (Previous Year)' : model.compare ? ' (Current Period)' : ' (Selected Period)');
        });
        const key = `ordesk.charges.visual.v519:${account}:${panel.dataset.chargesPanel}`;
        const select = panel.querySelector('[data-cov-type]');
        const allowedTypes = [...select.options].map(option => option.value);
        const categoryDefaults = Object.fromEntries(model.rows.map((row, index) => [row.label,
            /lost/i.test(row.label) ? '#d95b66' : /other/i.test(row.label) ? '#8197b5'
                : /account/i.test(row.label) ? '#d49c22' : /sr/i.test(row.label) ? '#8054cc' : palette[index % palette.length]]));
        const state = {metric: 'amount', display: 'total', sort: 'default', type: panel.dataset.covDefault,
            colors: {...defaults}, categoryColors: {...categoryDefaults}};
        try {
            const saved = JSON.parse(localStorage.getItem(key) || '{}');
            for (const [name, allowed] of Object.entries({metric: ['amount', 'records', 'both'], display: ['total', 'percent', 'both'], sort: ['default', 'descending', 'ascending'], type: allowedTypes})) {
                if (allowed.includes(saved[name])) state[name] = saved[name];
            }
            Object.keys(defaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.colors?.[name] || '')) state.colors[name] = saved.colors[name];
            });
            Object.keys(categoryDefaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.categoryColors?.[name] || '')) state.categoryColors[name] = saved.categoryColors[name];
            });
        } catch (_) { /* Storage is optional. */ }
        if (root.dataset.covId === 'categories') {
            const colors = panel.querySelector('.charges-color-popover');
            model.rows.forEach(row => {
                const label = make('label', '', row.label);
                const input = make('input'); input.type = 'color'; input.dataset.covCategoryColor = row.label;
                input.setAttribute('aria-label', row.label + ' chart color'); label.append(input); colors.append(label);
            });
        }
        const metrics = () => state.metric === 'both' ? ['amount', 'records'] : [state.metric];
        const prefixes = () => model.compare ? ['', 'previous_'] : [''];
        const metricName = metric => metric === 'amount' ? 'Amount' : 'Records';
        const periodName = prefix => (prefix ? model.previous : model.current).split(' · ')[0];
        const exact = (value, metric) => metric === 'amount' ? money.format(value) : integer.format(value);
        const base = (metric, prefix = '') => model.rows.reduce((sum, row) => sum + Math.abs(row[prefix + metric]), 0);
        const share = (row, metric, prefix = '') => base(metric, prefix) ? row[prefix + metric] / base(metric, prefix) * 100 : 0;
        const color = (row, metric) => metric === 'records' ? state.colors.records
            : root.dataset.covId === 'categories' ? state.categoryColors[row.label]
                : row.amount < 0 ? state.colors.negative : state.colors.positive;
        const formatted = (row, metric, prefix = '') => {
            const percent = share(row, metric, prefix).toFixed(2) + '%';
            if (prefix && !row.previous_records) return 'No comparison data';
            return state.display === 'percent' ? percent : exact(row[prefix + metric], metric) + (state.display === 'both' ? ` (${percent})` : '');
        };
        const title = (row, metric, prefix = '') => `${row.label} · ${prefix ? model.previous : model.current} · ${metricName(metric)}: ${exact(row[prefix + metric], metric)}`;
        function drawGauge(output, rows) {
            const grid = make('div', 'cov-gauges');
            rows.forEach(row => {
                const group = make('div', 'cov-gauge-group');
                metrics().forEach(metric => {
                    const percent = share(row, metric);
                    const svg = svgNode('svg', {viewBox: '0 0 200 110', role: 'img', 'aria-label': title(row, metric)});
                    svg.append(svgNode('path', {d: 'M 20 95 A 80 80 0 0 1 180 95', fill: 'none', stroke: '#e6edf5', 'stroke-width': 22}));
                    svg.append(svgNode('path', {d: 'M 20 95 A 80 80 0 0 1 180 95', fill: 'none', stroke: color(row, metric), 'stroke-width': 22,
                        pathLength: 100, 'stroke-dasharray': `${Math.min(100, Math.abs(percent))} 100`}));
                    const label = svgNode('text', {x: 100, y: 84, 'text-anchor': 'middle', fill: '#244a95', 'font-size': 23, 'font-weight': 700});
                    label.textContent = percent.toFixed(1) + '%'; svg.append(label);
                    group.append(svg, make('h3', 'cov-name', row.label));
                    if (state.metric === 'both') group.append(make('span', 'cov-gauge-period', metricName(metric)));
                    const value = make('strong', 'cov-gauge-value', formatted(row, metric)); value.title = title(row, metric); group.append(value);
                    if (metric === 'amount') group.append(make('small', 'cov-gauge-caption', integer.format(row.records) + ' records'));
                    if (model.compare) {
                        const old = make('small', 'cov-gauge-prior', periodName('previous_') + ': ' + formatted(row, metric, 'previous_'));
                        old.title = title(row, metric, 'previous_'); group.append(old);
                    }
                });
                group.append(make('small', 'cov-gauge-caption', state.metric === 'records' ? 'Share of Records' : 'Share of filtered Charges'));
                grid.append(group);
            });
            output.append(grid);
        }
        function drawPlot(output, rows) {
            metrics().forEach(metric => {
                const section = make('div', 'cov-plot-section');
                section.dataset.covPlotCount = String(rows.length);
                if (state.metric === 'both') section.append(make('h3', 'cov-plot-title', metricName(metric) + ' · independent scale'));
                const values = rows.flatMap(row => prefixes().map(prefix => state.display === 'percent' ? share(row, metric, prefix) : row[prefix + metric]));
                const low = Math.min(0, ...values), high = Math.max(1, ...values);
                const magnitude = Math.pow(10, Math.floor(Math.log10(Math.max(1, high - low))));
                const step = Math.max(state.display === 'percent' ? .01 : metric === 'records' ? 1 : .01, Math.ceil((high - low) / 4 / magnitude * 10) / 10 * magnitude);
                const minimum = Math.floor(low / step) * step, maximum = Math.ceil(high / step) * step;
                const width = 640, height = 350, left = 80, right = 625, top = 52, bottom = 285;
                const y = value => bottom - (value - minimum) / Math.max(.01, maximum - minimum) * (bottom - top);
                const slot = (right - left) / Math.max(1, rows.length);
                const x = index => left + (index + .5) * slot;
                const svg = svgNode('svg', {viewBox: `0 0 ${width} ${height}`, role: 'img', 'aria-label': `${panel.querySelector('h2').textContent} · ${metricName(metric)} · ${model.current}`});
                for (let value = minimum; value <= maximum + step / 100; value += step) {
                    svg.append(svgNode('line', {x1: left, x2: right, y1: y(value), y2: y(value), stroke: Math.abs(value) < .001 ? '#ccd9eb' : '#edf1f7'}));
                    const label = svgNode('text', {x: left - 8, y: y(value) + 4, 'text-anchor': 'end', fill: '#627795', 'font-size': 12});
                    label.textContent = state.display === 'percent' ? value.toFixed(step < 1 ? 2 : 0) + '%'
                        : metric === 'amount' && step < 1 ? money.format(value) : (metric === 'amount' ? '₱' : '') + integer.format(value);
                    svg.append(label);
                }
                rows.forEach((row, index) => {
                    const label = svgNode('text', {x: x(index), y: 310, 'text-anchor': 'middle', fill: '#244a95', 'font-size': rows.length > 6 ? 11 : 14, 'font-weight': 650});
                    label.textContent = row.label; svg.append(label);
                });
                prefixes().forEach(prefix => {
                    const points = [];
                    rows.forEach((row, index) => {
                        if (prefix && !row.previous_records) return;
                        const value = state.display === 'percent' ? share(row, metric, prefix) : row[prefix + metric];
                        const barWidth = Math.min(28, slot / 3);
                        const center = x(index) + (state.type === 'bar' && model.compare ? (prefix ? barWidth / 2 + 3 : -barWidth / 2 - 3) : 0);
                        const tooltip = svgNode('title', {}); tooltip.textContent = title(row, metric, prefix);
                        if (state.type === 'line') {
                            points.push(`${center},${y(value)}`);
                            const dot = svgNode('circle', {cx: center, cy: y(value), r: 4, fill: color(row, metric), opacity: prefix ? .45 : 1}); dot.append(tooltip); svg.append(dot);
                        } else {
                            const rect = svgNode('rect', {x: center - barWidth / 2, y: Math.min(y(value), y(0)), width: barWidth,
                                height: Math.abs(y(value) - y(0)), rx: 3, fill: value < 0 && metric === 'amount' ? state.colors.negative : color(row, metric), opacity: prefix ? .45 : 1});
                            rect.append(tooltip); svg.append(rect);
                        }
                        if (rows.length <= 4) {
                            const pairTop = Math.min(y(0), ...prefixes().map(side => y(state.display === 'percent' ? share(row, metric, side) : row[side + metric])));
                            const offset = prefix ? 16 : 0;
                            const label = svgNode('text', {x: x(index), y: pairTop - 8 - offset, 'text-anchor': 'middle',
                                fill: prefix ? '#6d8eb9' : '#244a95', 'font-size': 11, 'font-weight': 650});
                            label.dataset.covLabelAnchor = String(pairTop);
                            label.dataset.covLabelOffset = String(-8 - offset);
                            // Complete values stay in the aligned value rows, even for large amounts.
                            label.textContent = state.display === 'percent' ? share(row, metric, prefix).toFixed(1) + '%' : exact(row[prefix + metric], metric);
                            svg.append(label);
                        }
                    });
                    if (state.type === 'line') svg.insertBefore(svgNode('polyline', {points: points.join(' '), fill: 'none', stroke: metric === 'records' ? state.colors.records : state.colors.positive,
                        'stroke-width': 3, 'stroke-dasharray': prefix ? '7 5' : 'none', opacity: prefix ? .45 : 1}), svg.firstChild);
                });
                section.append(svg);
                output.append(section);
            });
            drawPeriodValues(output, rows);
        }
        function drawPeriodValues(output, rows) {
            const details = make('details', 'cov-period-values');
            details.open = root.dataset.covValuesOpen === 'true';
            const summary = make('summary');
            summary.append(make('strong', '', 'Period values'), make('span', 'cov-period-count', '(' + rows.length + ' periods)'));
            details.append(summary);
            const scope = make('div', 'cov-values-scope', (model.compare ? 'Current: ' : 'Selected: ') + periodName('') + (model.compare ? ' · Previous: ' + periodName('previous_') : ''));
            scope.title = model.current + (model.compare ? ' compared with ' + model.previous : '');
            details.append(scope);
            metrics().forEach(metric => {
                if (state.metric === 'both') details.append(make('h3', 'cov-values-metric', metricName(metric)));
                const wrapper = make('div', 'cov-values-scroll');
                wrapper.tabIndex = 0; wrapper.setAttribute('role', 'region');
                wrapper.setAttribute('aria-label', panel.querySelector('h2').textContent + ' ' + metricName(metric) + ' period values');
                const table = make('table', 'cov-values-table');
                const head = make('thead'), header = make('tr');
                const periodHeader = make('th', '', 'Period'); periodHeader.scope = 'col'; header.append(periodHeader);
                prefixes().forEach(prefix => {
                    const cell = make('th', '', (prefix ? 'Previous ' : model.compare ? 'Current ' : '') + metricName(metric).toLowerCase());
                    cell.scope = 'col'; cell.title = prefix ? model.previous : model.current; header.append(cell);
                });
                head.append(header); table.append(head);
                const body = make('tbody');
                rows.forEach(row => {
                    const tr = make('tr'), name = make('th', '', row.label); name.scope = 'row'; tr.append(name);
                    prefixes().forEach(prefix => {
                        const cell = make('td', prefix ? 'cov-muted' : '', formatted(row, metric, prefix));
                        cell.title = title(row, metric, prefix); tr.append(cell);
                    });
                    body.append(tr);
                });
                table.append(body); wrapper.append(table); details.append(wrapper);
            });
            details.addEventListener('toggle', () => {
                if (details.isConnected) root.dataset.covValuesOpen = String(details.open);
            });
            output.append(details);
        }
        function drawRows(output, rows) {
            rows.forEach((row, index) => {
                const group = make('div', 'cov-row');
                const name = make('h3', 'cov-name');
                if (['branches', 'companies'].includes(root.dataset.covId)) name.append(make('span', 'cov-rank', String(index + 1)));
                name.append(document.createTextNode(row.label)); name.title = row.label; group.append(name);
                metrics().forEach(metric => {
                    const maximum = Math.max(1, ...model.rows.flatMap(item => prefixes().map(prefix => Math.abs(item[prefix + metric]))));
                    prefixes().forEach(prefix => {
                        const line = make('div', 'cov-series'); line.append(make('span', 'cov-series-label', periodName(prefix) + ' · ' + metricName(metric)));
                        const track = make('span', 'cov-track'), fill = make('i', 'cov-fill');
                        fill.style.width = Math.abs(row[prefix + metric]) / maximum * 100 + '%'; fill.style.backgroundColor = row[prefix + metric] < 0 && metric === 'amount' ? state.colors.negative : color(row, metric); fill.style.opacity = prefix ? '.45' : '1';
                        track.append(fill); line.append(track);
                        const value = make('span', 'cov-value', formatted(row, metric, prefix)); value.title = title(row, metric, prefix); line.append(value); group.append(line);
                    });
                });
                output.append(group);
            });
        }
        function drawTable(output, rows) {
            const wrapper = make('div', 'responsive-table'); wrapper.tabIndex = 0;
            const table = make('table', 'cov-data-table'), head = make('thead'), header = make('tr');
            header.append(make('th', '', 'Period / Group'));
            metrics().forEach(metric => prefixes().forEach(prefix => header.append(make('th', '', periodName(prefix) + ' ' + metricName(metric)))));
            head.append(header); table.append(head);
            const body = make('tbody');
            rows.forEach(row => {
                const tr = make('tr'); tr.append(make('td', '', row.label));
                metrics().forEach(metric => prefixes().forEach(prefix => { const cell = make('td', '', formatted(row, metric, prefix)); cell.title = title(row, metric, prefix); tr.append(cell); }));
                body.append(tr);
            });
            table.append(body); wrapper.append(table); output.append(wrapper);
        }
        // Fit the plot geometry to its paired panel without stretching SVG text.
        // Cache original coordinates: repeated resizing must never accumulate rounding.
        const plotCoordinates = new WeakMap();
        let fitFrame = 0;
        function schedulePlotFit() {
            cancelAnimationFrame(fitFrame);
            fitFrame = requestAnimationFrame(() => {
                root.querySelectorAll('.cov-plot-section > svg').forEach(svg => {
                    const bounds = svg.getBoundingClientRect();
                    if (!bounds.width || !bounds.height) return;
                    const height = Math.max(200, 640 * bounds.height / bounds.width);
                    const scale = (height - 65 - 52) / (285 - 52);
                    const project = value => value < 52 ? value : value > 285 ? value + height - 350 : 52 + (value - 52) * scale;
                    if (!plotCoordinates.has(svg)) {
                        plotCoordinates.set(svg, [...svg.querySelectorAll('line, text, rect, circle, polyline')].map(node => ({
                            node,
                            values: Object.fromEntries(['y', 'y1', 'y2', 'cy', 'height'].filter(name => node.hasAttribute(name))
                                .map(name => [name, Number(node.getAttribute(name))])),
                            points: node.hasAttribute('points') ? node.getAttribute('points') : null
                        })));
                    }
                    svg.setAttribute('viewBox', `0 0 640 ${height}`);
                    plotCoordinates.get(svg).forEach(({node, values, points}) => {
                        Object.entries(values).forEach(([name, value]) => {
                            node.setAttribute(name, String(name === 'height' ? value * scale : project(value)));
                        });
                        if (node.dataset.covLabelAnchor !== undefined) {
                            node.setAttribute('y', String(project(Number(node.dataset.covLabelAnchor)) + Number(node.dataset.covLabelOffset)));
                        }
                        if (points !== null) node.setAttribute('points', points.trim().split(/\s+/).filter(Boolean).map(point => {
                            const [x, y] = point.split(',').map(Number);
                            return `${x},${project(y)}`;
                        }).join(' '));
                    });
                });
            });
        }
        if (typeof ResizeObserver !== 'undefined') {
            const plotResize = new ResizeObserver(schedulePlotFit);
            plotResize.observe(root);
        } else {
            window.addEventListener('resize', schedulePlotFit);
        }
        function render() {
            const metric = state.metric === 'records' ? 'records' : 'amount';
            const rows = model.rows.map((row, index) => ({...row, index}));
            if (state.sort !== 'default') rows.sort((a, b) => (state.sort === 'descending' ? b[metric] - a[metric] : a[metric] - b[metric]) || a.index - b.index);
            const shown = model.limit ? rows.slice(0, model.limit) : rows;
            const oldValues = root.querySelector('.cov-period-values');
            if (oldValues) root.dataset.covValuesOpen = String(oldValues.open);
            const output = root.querySelector('[data-cov-rows]'); output.replaceChildren();
            if (model.compare && !model.rows.some(row => row.previous_records > 0)) output.append(make('p', 'cov-empty', 'No comparison data for ' + model.previous));
            if (shown.length && !model.rows.some(row => row.records > 0)) output.append(make('p', 'cov-empty', 'No current-period activity matches the selected filters.'));
            if (!shown.length) output.append(make('p', 'cov-empty', 'No activity matches the selected filters.'));
            else if (state.type === 'gauge') drawGauge(output, shown);
            else if (state.type === 'bar' || state.type === 'line') drawPlot(output, shown);
            else if (state.type === 'table') drawTable(output, shown);
            else drawRows(output, shown);
            panel.dataset.chargesMetric = state.metric; panel.dataset.chargesDisplay = state.display;
            panel.dataset.dashboardSortOrder = state.sort; panel.dataset.covType = state.type;
            panel.dataset.chargesSortedModel = JSON.stringify(shown);
            panel.querySelectorAll('[data-charges-metric]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chargesMetric === state.metric)));
            panel.querySelectorAll('[data-charges-display]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chargesDisplay === state.display)));
            panel.querySelectorAll('[data-charges-color]').forEach(input => { input.value = state.colors[input.dataset.chargesColor]; });
            panel.querySelectorAll('[data-cov-category-color]').forEach(input => { input.value = state.categoryColors[input.dataset.covCategoryColor]; });
            select.value = state.type;
            schedulePlotFit();
            const sort = panel.querySelector('[data-dashboard-sort]'); if (sort) sort.value = state.sort;
            try { localStorage.setItem(key, JSON.stringify(state)); } catch (_) { /* Optional. */ }
        }
        panel.addEventListener('click', event => {
            const metric = event.target.closest('button[data-charges-metric]'), display = event.target.closest('button[data-charges-display]');
            if (metric) state.metric = metric.dataset.chargesMetric;
            else if (display) state.display = display.dataset.chargesDisplay;
            else if (event.target.closest('[data-cov-reset]')) Object.assign(state, {metric: 'amount', display: 'total', sort: 'default', type: panel.dataset.covDefault, colors: {...defaults}, categoryColors: {...categoryDefaults}});
            else if (event.target.closest('[data-charges-reset-colors]')) { state.colors = {...defaults}; state.categoryColors = {...categoryDefaults}; }
            else return;
            render();
        });
        panel.addEventListener('change', event => { if (event.target === select) { state.type = select.value; render(); } });
        panel.addEventListener('input', event => {
            if (event.target.matches('[data-charges-color]')) state.colors[event.target.dataset.chargesColor] = event.target.value;
            else if (event.target.matches('[data-cov-category-color]')) state.categoryColors[event.target.dataset.covCategoryColor] = event.target.value;
            else return;
            render();
        });
        panel.addEventListener('charges:sort-change', event => { state.sort = event.detail; render(); });
        panel.querySelector('.cov-options')?.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.currentTarget.open = false; event.currentTarget.querySelector('summary').focus(); }
        });
        panel.querySelector('.cov-options')?.addEventListener('toggle', event => {
            if (!event.currentTarget.open) return;
            document.querySelectorAll('.cov-options[open]').forEach(other => {
                if (other !== event.currentTarget) other.open = false;
            });
        });
        render();
    });
    document.addEventListener('click', event => {
        document.querySelectorAll('.cov-options[open]').forEach(menu => {
            if (!menu.contains(event.target)) menu.open = false;
        });
    });
})();
