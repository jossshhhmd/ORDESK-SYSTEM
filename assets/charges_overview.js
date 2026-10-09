/** V2.538: Independent Overview charts over authorised prepared aggregates. */
(() => {
    'use strict';
    function resolveGraphChoice(graph, setting) {
        if (!graph) return null;
        const period = setting.period === 'quarterly' ? 'quarterly' : 'monthly';
        const data = setting.trendData === 'employee' ? 'employee' : 'total';
        const options = graph.periodOptions?.[period] || {};
        const scope = String(setting.periodScope || 'all');
        const validScope = Object.prototype.hasOwnProperty.call(options,scope) ? scope : 'all';
        const key = graph.kind === 'trend' ? period+'_'+data : data+'_'+(validScope==='all'?'all':period+'_'+validScope);
        if (!Object.prototype.hasOwnProperty.call(graph.choices,key)) throw new Error('Missing filtered graph data: '+key);
        return {rows:graph.choices[key],scope:validScope,options,
            caption:(data==='employee'?'Employee Charges':'Total Charges')+' · '+(graph.kind==='trend'?(period==='monthly'?'Monthly':'Quarterly'):(validScope==='all'?'All filtered periods':options[validScope]))};
    }
    window.ORDESKChargesGraphChoices = {resolve:resolveGraphChoice};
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
    // Compact labels get a free lane; crowded values remain available in exact-value tooltips/tables.
    function placeValueLabel(x,y,width,occupied,bounds) {
        const height=14,gap=3;
        for(const dy of [-12,-29,-46,20,37,54]) {
            for(const dx of [0,-width/2,width/2]) {
                const cx=Math.max(bounds.left+width/2,Math.min(bounds.right-width/2,x+dx));
                const bottom=y+dy,box={left:cx-width/2,right:cx+width/2,top:bottom-height,bottom};
                if(width>bounds.right-bounds.left||box.top<bounds.top||box.bottom>bounds.bottom)continue;
                if(occupied.some(other=>box.left<other.right+gap&&box.right>other.left-gap&&box.top<other.bottom+gap&&box.bottom>other.top-gap))continue;
                occupied.push(box);return {x:cx,y:bottom};
            }
        }
        return null;
    }
    document.querySelectorAll('.dashboard-content[data-workspace="overview"] .ordesk-kpi-card strong').forEach(value => {
        value.title = value.textContent.trim() + (value.title ? ' · ' + value.title : '');
    });
    document.querySelectorAll('[data-cov-chart]').forEach(root => {
        let model;
        try { model = JSON.parse(root.dataset.covChart); } catch (_) { return; }
        const panel = root.closest('section.panel');
        if (!panel || !Array.isArray(model.rows)) return;
        const series = (Array.isArray(model.series) && model.series.length ? model.series : [
            {id:'current', label:model.current.split(' · ')[0], scope:model.current, prefix:''},
            ...(model.compare ? [{id:'previous', label:model.previous.split(' · ')[0], scope:model.previous, prefix:'previous_'}] : [])
        ]).map((year, index) => ({...year, index}));
        const yearPalette = ['#4c80df', '#a7c3f0', '#169a9a', '#8054cc', '#ac7623', '#bb557a'];
        const yearDefaults = Object.fromEntries(series.map(year => [year.id, yearPalette[year.index % yearPalette.length]]));

        let account = 0;
        try { account = JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext || '{}').accountId || 0; } catch (_) { /* Optional context. */ }
        const key = `ordesk.charges.visual.v519:${account}:${panel.dataset.chargesPanel}`;
        const select = panel.querySelector('[data-cov-type]');
        const allowedTypes = [...select.options].map(option => option.value);
        const categoryRows = [...new Map([model.rows,...Object.values(model.graphChoices?.choices||{})].flat().map(row=>[row.label,row])).values()];
        const categoryDefaults = Object.fromEntries(categoryRows.map((row, index) => [row.label,
            /lost/i.test(row.label) ? '#d95b66' : /other/i.test(row.label) ? '#8197b5'
                : /account/i.test(row.label) ? '#d49c22' : /sr/i.test(row.label) ? '#8054cc' : palette[index % palette.length]]));
        const state = {period:model.graphChoices?.defaultPeriod||'monthly',trendData:model.graphChoices?.defaultData||'total',periodScope:'all',valueLabels:'on',metric: 'amount', display: 'total', sort: 'default', type: panel.dataset.covDefault,
            colors: {...defaults}, categoryColors: {...categoryDefaults}, yearColors: {...yearDefaults}};
        try {
            const saved = JSON.parse(localStorage.getItem(key) || '{}');
            for (const [name, allowed] of Object.entries({period:['monthly','quarterly'],trendData:['total','employee'],valueLabels:['on','off'],metric: ['amount', 'records', 'both'], display: ['total', 'percent', 'both'], sort: ['default', 'descending', 'ascending'], type: allowedTypes})) {
                if (allowed.includes(saved[name])) state[name] = saved[name];
            }
            if(typeof saved.periodScope==='string')state.periodScope=saved.periodScope;
            // One-time migration to the clearer company default; retain all other preferences.
            if(root.dataset.covId==='companies'&&saved.companyBarDefault!==566)state.type='horizontal';
            Object.keys(defaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.colors?.[name] || '')) state.colors[name] = saved.colors[name];
            });
            Object.keys(yearDefaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.yearColors?.[name] || '')) state.yearColors[name] = saved.yearColors[name];
            });
            Object.keys(categoryDefaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.categoryColors?.[name] || '')) state.categoryColors[name] = saved.categoryColors[name];
            });
        } catch (_) { /* Storage is optional. */ }
        if (root.dataset.covId === 'categories') {
            const colors = panel.querySelector('.charges-color-popover');
            categoryRows.forEach(row => {
                const label = make('label', '', row.label);
                const input = make('input'); input.type = 'color'; input.dataset.covCategoryColor = row.label;
                input.setAttribute('aria-label', row.label + ' chart color'); label.append(input); colors.append(label);
            });
        }
        if (series.length > 1 && root.dataset.covId !== 'categories') {
            const colors = panel.querySelector('.charges-color-popover');
            colors.querySelectorAll('[data-charges-color="positive"], [data-charges-color="records"]').forEach(input => {
                input.closest('label').hidden = true;
            });
            series.forEach(year => {
                const label = make('label', '', year.label);
                const input = make('input'); input.type = 'color'; input.dataset.covYearColor = year.id;
                input.setAttribute('aria-label', year.label + ' series color'); label.append(input); colors.append(label);
            });
        }
        const metrics = () => state.metric === 'both' ? ['amount', 'records'] : [state.metric];
        const metricName = metric => metric === 'amount' ? 'Amount' : 'Records';
        const exact = (value, metric) => metric === 'amount' ? money.format(value) : integer.format(value);
        const valueOf = (row, metric, year) => Number(row.years?.[year.id]?.[metric] ?? row[(year.prefix || '') + metric] ?? 0);
        let bases = Object.fromEntries(series.map(year => [year.id, Object.fromEntries(['amount', 'records'].map(metric => [metric,
            model.rows.reduce((sum, row) => sum + Math.abs(valueOf(row, metric, year)), 0)]))]));
        const share = (row, metric, year) => bases[year.id][metric] ? valueOf(row, metric, year) / bases[year.id][metric] * 100 : 0;
        const color = (row, metric, year) => root.dataset.covId === 'categories' ? (metric === 'records' ? state.colors.records : state.categoryColors[row.label])
            : series.length > 1 ? state.yearColors[year.id] : metric === 'records' ? state.colors.records
                : valueOf(row, metric, year) < 0 ? state.colors.negative : state.colors.positive;
        const formatted = (row, metric, year) => {
            const percent = share(row, metric, year).toFixed(2) + '%';
            return state.display === 'percent' ? percent : exact(valueOf(row, metric, year), metric) + (state.display === 'both' ? ` (${percent})` : '');
        };
        const title = (row, metric, year) => `${row.label} · ${year.scope} · ${resolveGraphChoice(model.graphChoices,state)?.caption || ""} · ${metricName(metric)}: ${exact(valueOf(row, metric, year), metric)} · Share: ${share(row,metric,year).toFixed(2)}%`;
        function yearMarker(year, categoryGauge = false) {
            const marker=svgNode('svg',{viewBox:'0 0 36 16',width:36,height:16,'aria-hidden':'true',focusable:'false'});
            marker.classList.add('cov-year-marker');
            const category=root.dataset.covId==='categories';
            const shade=category ? (state.type==='line'?state.colors.positive:'#63758e')
                : series.length>1?state.yearColors[year.id]:state.metric==='records'?state.colors.records:state.colors.positive;
            if(categoryGauge) {
                if(year.index===0) marker.append(svgNode('path',{d:'M 9 13 A 9 9 0 0 1 27 13',fill:'none',stroke:shade,'stroke-width':3}));
                else marker.append(svgNode('rect',{x:4,y:6,width:28,height:5,rx:2,fill:shade}));
            } else if(state.type==='line') {
                marker.append(svgNode('line',{x1:2,x2:34,y1:8,y2:8,stroke:shade,'stroke-width':2.5,'stroke-dasharray':year.index%3===1?'7 5':year.index%3===2?'2 4':'none'}));
                marker.append(svgNode('circle',{cx:18,cy:8,r:3,fill:shade}));
            } else marker.append(svgNode('circle',{cx:18,cy:8,r:4,fill:shade}));
            return marker;
        }
        function drawLegend() {
            const legend=root.querySelector('.cov-legend');legend.replaceChildren();
            legend.classList.toggle('cov-category-years',root.dataset.covId==='categories');
            series.forEach(year=>{
                const gauge=root.dataset.covId==='categories' && state.type==='gauge';
                const style=state.type==='line'?(year.index%3===1?'dashed line':year.index%3===2?'dotted line':'solid line'):gauge?(year.index===0?'gauge':'comparison bar'):'';
                const chip=make('span','cov-year-chip');
                chip.title=year.scope+(style?' · '+style:'');
                chip.append(yearMarker(year,gauge),document.createTextNode(year.label+(gauge?' · '+(year.index===0?'Gauge':'Comparison bar'):'')));
                legend.append(chip);
            });
        }
        function drawGauge(output, rows) {
            const grid = make('div', 'cov-gauges');
            rows.forEach(row => {
                const group = make('div', 'cov-gauge-group');
                group.append(make('h3', 'cov-name', row.label));
                metrics().forEach(metric => {
                    const first = series[0], percent = share(row, metric, first);
                    group.append(make('span', 'cov-gauge-period', first.label + ' · Gauge' + (state.metric === 'both' ? ' · ' + metricName(metric) : '')));
                    const svg = svgNode('svg', {viewBox: '0 0 200 110', role: 'img', 'aria-label': title(row, metric, first)});
                    svg.append(svgNode('path', {d: 'M 20 95 A 80 80 0 0 1 180 95', fill: 'none', stroke: '#e6edf5', 'stroke-width': 22}));
                    svg.append(svgNode('path', {d: 'M 20 95 A 80 80 0 0 1 180 95', fill: 'none', stroke: color(row, metric, first), 'stroke-width': 22,
                        pathLength: 100, 'stroke-dasharray': `${Math.min(100, Math.abs(percent))} 100`}));
                    const label = svgNode('text', {x: 100, y: 84, 'text-anchor': 'middle', fill: '#244a95', 'font-size': 23, 'font-weight': 700});
                    label.textContent = percent.toFixed(1) + '%'; svg.append(label);
                    group.append(svg);
                    const value = make('strong', 'cov-gauge-value', formatted(row, metric, first));
                    value.title = title(row, metric, first); group.append(value);
                    if (metric === 'amount') group.append(make('small', 'cov-gauge-caption', integer.format(valueOf(row, 'records', first)) + ' records'));
                    series.slice(1).forEach(year => {
                        const item = make('div', 'cov-gauge-year');
                        const heading = make('div', 'cov-gauge-year-head');
                        heading.append(make('b', '', year.label+' · Comparison bar'), make('span', '', share(row, metric, year).toFixed(1) + '%'));
                        const track = make('span', 'cov-track'), fill = make('i', 'cov-fill');
                        fill.style.width = Math.min(100, Math.abs(share(row, metric, year))) + '%';
                        fill.style.backgroundColor = color(row, metric, year);
                        track.append(fill);
                        const amount = make('b', 'cov-gauge-year-value', formatted(row, metric, year)); amount.title = title(row, metric, year);
                        item.append(heading, track, amount);
                        if (metric === 'amount') item.append(make('small', 'cov-gauge-caption', integer.format(valueOf(row, 'records', year)) + ' records'));
                        group.append(item);
                    });
                });
                group.append(make('small', 'cov-gauge-caption', 'Share within each year'));
                grid.append(group);
            });
            output.append(grid);
        }
        function compactLabel(row,metric,year) {
            const amount=(metric==='amount'?'₱':'')+new Intl.NumberFormat('en-PH',{notation:'compact',maximumFractionDigits:1}).format(valueOf(row,metric,year));
            const percent=share(row,metric,year).toFixed(1)+'%';
            return state.display==='percent'?percent:amount+(state.display==='both'?' · '+percent:'');
        }
        function drawPlot(output, rows) {
            metrics().forEach(metric => {
                const section = make('div', 'cov-plot-section');
                section.dataset.covPlotCount = String(rows.length);
                if (state.metric === 'both') section.append(make('h3', 'cov-plot-title', metricName(metric) + ' · independent scale'));
                const values = rows.flatMap(row => series.map(year => state.display === 'percent' ? share(row, metric, year) : valueOf(row, metric, year)));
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
                        : Math.abs(value) >= 1000000 ? (metric === 'amount' ? '₱' : '') + new Intl.NumberFormat('en-PH', {notation:'compact', maximumFractionDigits:1}).format(value)
                        : metric === 'amount' && step < 1 ? money.format(value) : (metric === 'amount' ? '₱' : '') + integer.format(value);
                    svg.append(label);
                }
                rows.forEach((row, index) => {
                    const label = svgNode('text', {x: x(index), y: 310, 'text-anchor': 'middle', fill: '#244a95', 'font-size': rows.length > 6 ? 11 : 14, 'font-weight': 650});
                    const named=['companies','branches','areas','business-groups'].includes(root.dataset.covId);
                    const tickEvery=Math.max(1,Math.ceil(rows.length/6));
                    label.textContent=named?(index%tickEvery===0?(row.label.length>17?row.label.slice(0,16)+'…':row.label):''):row.label;
                    if(named)label.setAttribute('font-size','11');
                    if(root.dataset.covId==='companies'){label.textContent=row.label;label.dataset.covCompanyTick=String(index);label.dataset.covCompanyName=row.label;}
                    if (['companies','branches','areas','business-groups'].includes(root.dataset.covId)) {
                        const companyTitle = svgNode('title', {});
                        companyTitle.textContent = row.label;
                        label.append(companyTitle);
                    }
                    svg.append(label);
                });
                series.forEach(year => {
                    const points = [];
                    rows.forEach((row, index) => {
                        const value = state.display === 'percent' ? share(row, metric, year) : valueOf(row, metric, year);
                        const barWidth = Math.min(28, slot / (series.length + 1) * .8);
                        const center = x(index) + (state.type === 'bar' ? (year.index - (series.length - 1) / 2) * (barWidth + 2) : 0);
                        const tooltip = svgNode('title', {}); tooltip.textContent = title(row, metric, year);
                        const stroke = value < 0 && metric === 'amount' ? state.colors.negative : 'none';
                        if (state.type === 'line') {
                            points.push(`${center},${y(value)}`);
                            const dot = svgNode('circle', {cx: center, cy: y(value), r: 4, fill: color(row, metric, year), stroke}); dot.append(tooltip); svg.append(dot);
                        } else {
                            const rect = svgNode('rect', {x: center - barWidth / 2, y: Math.min(y(value), y(0)), width: barWidth,
                                height: Math.abs(y(value) - y(0)), rx: 3, fill: color(row, metric, year), stroke});
                            rect.append(tooltip); svg.append(rect);
                        }
                        if(state.type==='line'&&state.valueLabels==='on') {
                            const label=svgNode('text',{x:center,y:y(value)-12,'text-anchor':'middle',fill:color(row,metric,year),'font-size':11,'font-weight':650});
                            label.textContent=compactLabel(row,metric,year);
                            label.dataset.covPointLabel='true';label.dataset.covPointX=String(center);label.dataset.covPointY=String(y(value));
                            label.style.pointerEvents='none';svg.append(label);
                        }
                        if (state.type!=='line'&&rows.length <= 4 && series.length <= 2) {
                            const pairTop = Math.min(y(0), ...series.map(side => y(state.display === 'percent' ? share(row, metric, side) : valueOf(row, metric, side))));
                            const offset = -8 - year.index * 16;
                            const label = svgNode('text', {x: x(index), y: pairTop + offset, 'text-anchor': 'middle',
                                fill: color(row, metric, year), 'font-size': 11, 'font-weight': 650});
                            label.dataset.covLabelAnchor = String(pairTop); label.dataset.covLabelOffset = String(offset);
                            // Values identify their year; full precision stays in Period values.
                            label.textContent = year.label + ': ' + (state.display === 'percent' ? share(row, metric, year).toFixed(1) + '%' : exact(valueOf(row, metric, year), metric));
                            if (label.textContent.length * 6 <= slot - 4) svg.append(label);
                        }
                    });
                    if (state.type === 'line') svg.insertBefore(svgNode('polyline', {points: points.join(' '), fill: 'none',
                        stroke: root.dataset.covId === 'categories' ? state.colors.positive : color(rows[0], metric, year),
                        'stroke-width': 3, 'stroke-dasharray': year.index % 3 === 1 ? '7 5' : year.index % 3 === 2 ? '2 4' : 'none'}), svg.firstChild);
                });
                section.append(svg); output.append(section);
            });
            if(root.dataset.covId!=='companies')drawPeriodValues(output, rows);
        }
        function valueTable(rows, metric, periodTable) {
            const table = make('table', 'cov-values-table cov-year-table');
            const head = make('thead'), header = make('tr');
            const compact = series.length > 2;
            const name = make('th', '', root.dataset.covId==='companies'?'Company':periodTable ? 'Period' : 'Group'); name.scope = 'col'; header.append(name);
            if (compact) {
                header.append(make('th', '', 'Year'), make('th', '', metricName(metric)));
            } else series.forEach(year => {
                const cell = make('th', '', year.label + ' ' + metricName(metric)); cell.scope = 'col'; cell.title = year.scope; header.append(cell);
            });
            head.append(header); table.append(head);
            const body = make('tbody');
            rows.forEach(row => {
                const appendValue = (tr, year) => {
                    const cell = make('td', '', formatted(row, metric, year));
                    cell.title = title(row, metric, year); cell.dataset.yearLabel = year.label + ' ' + metricName(metric);
                    cell.setAttribute('aria-label', year.label + ' ' + metricName(metric) + ': ' + formatted(row, metric, year)); tr.append(cell);
                };
                if (compact) series.forEach(year => {
                    const tr = make('tr'), label = make('th', '', row.label); label.scope = 'row';
                    tr.append(label, make('td', 'cov-year-cell', year.label)); appendValue(tr, year); body.append(tr);
                });
                else {
                    const tr = make('tr'), label = make('th', '', row.label); label.scope = 'row'; tr.append(label);
                    series.forEach(year => appendValue(tr, year)); body.append(tr);
                }
            });
            table.classList.toggle('cov-many-years', compact);
            table.append(body); return table;
        }
        function drawPeriodValues(output, rows) {
            const company=root.dataset.covId==='companies';
            const details=make('details','cov-period-values'+(company?' cov-company-values':''));
            details.open=root.dataset.covValuesOpen==='true';
            const summary=make('summary');
            summary.tabIndex=0;
            const chevron=make('span','cov-values-chevron','›');chevron.setAttribute('aria-hidden','true');
            summary.append(chevron);
            summary.append(make('strong','',company?'Company Values':'Period values'),
                make('span','cov-period-count','('+rows.length+(company?' companies)':' periods)')));
            details.append(summary);
            const body=make('div','cov-values-body');
            body.id='cov-values-'+account+'-'+panel.dataset.chargesPanel;summary.setAttribute('aria-controls',body.id);
            const scope=make('div','cov-values-scope','Selected years: '+series.map(year=>year.label).join(', '));
            scope.title=model.current;body.append(scope);
            metrics().forEach(metric=>{
                if(state.metric==='both')body.append(make('h3','cov-values-metric',metricName(metric)));
                const wrapper=make('div','cov-values-scroll');wrapper.tabIndex=0;wrapper.setAttribute('role','region');
                wrapper.setAttribute('aria-label',panel.querySelector('h2').textContent+' '+metricName(metric)+' by selected year');
                wrapper.append(valueTable(rows,metric,!company));body.append(wrapper);
            });
            details.append(body);
            const sync=()=>{
                if(!details.isConnected)return;
                root.dataset.covValuesOpen=String(details.open);
                summary.setAttribute('aria-expanded',String(details.open));
            };
            summary.setAttribute('aria-expanded',String(details.open));
            // Own the transition without rerendering the chart or relying on native activation.
            summary.addEventListener('click', event => {
                event.preventDefault();
                event.stopPropagation();
                details.open = !details.open;
                sync();
            });
            summary.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                event.stopPropagation();
                if (!event.repeat) summary.click();
            });
            details.addEventListener('toggle',sync);output.append(details);
        }
        function drawRows(output, rows) {
            const maxima=Object.fromEntries(metrics().map(metric=>[metric,Math.max(1,...model.rows.flatMap(item=>series.map(year=>Math.abs(state.display==='percent'?share(item,metric,year):valueOf(item,metric,year)))))]));
            rows.forEach((row, index) => {
                const group = make('div', 'cov-row'), name = make('h3', 'cov-name');
                if (['branches', 'companies'].includes(root.dataset.covId)) {
                    name.classList.add('cov-ranked-name');
                    name.append(make('span', 'cov-rank', String(index + 1) + '.'));
                    // A real separator keeps copied/accessibility text readable too.
                    name.append(document.createTextNode(' '), make('span', 'cov-rank-label', row.label));
                } else name.append(document.createTextNode(row.label));
                name.title = row.label; group.append(name);group.style.setProperty('--cov-series-count',String(metrics().length*series.length));
                metrics().forEach(metric => {
                    const maximum=maxima[metric];
                    series.forEach(year => {
                        const line = make('div', 'cov-series'); line.append(make('span', 'cov-series-label', year.label + ' · ' + metricName(metric)));
                        const track = make('span', 'cov-track'), fill = make('i', 'cov-fill');
                        const signed=state.display==='percent'?share(row,metric,year):valueOf(row,metric,year);
                        fill.style.width=Math.abs(signed)/maximum*100+'%';
                        line.classList.toggle('cov-negative',signed<0);line.classList.toggle('cov-zero',signed===0);
                        track.title=title(row,metric,year); fill.style.backgroundColor = color(row, metric, year);
                        track.append(fill); line.append(track);
                        const value = make('span', 'cov-value', formatted(row, metric, year)); value.title = title(row, metric, year);
                        line.append(value); group.append(line);
                    });
                });
                output.append(group);
            });
        }
        function drawTable(output, rows) {
            metrics().forEach(metric => {
                if (state.metric === 'both') output.append(make('h3', 'cov-values-metric', metricName(metric)));
                const wrapper = make('div', 'cov-values-scroll'); wrapper.tabIndex = 0;
                wrapper.setAttribute('role', 'region'); wrapper.setAttribute('aria-label', panel.querySelector('h2').textContent + ' ' + metricName(metric) + ' by year');
                wrapper.append(valueTable(rows, metric, false)); output.append(wrapper);
            });
        }
        // Fit the plot geometry to its paired panel without stretching SVG text.
        // Cache original coordinates: repeated resizing must never accumulate rounding.
        const plotCoordinates = new WeakMap();
        let fitFrame = 0;
        function schedulePlotFit() {
            cancelAnimationFrame(fitFrame);
            fitFrame = requestAnimationFrame(() => {
                const basis = panel.querySelector('[data-dashboard-sort-basis]');
                if (basis) basis.textContent = 'By ' + (series.length > 1 ? 'selected-years total ' : series[0].label + ' ')
                    + (state.metric === 'records' ? 'Records' : 'signed Amount');
                root.querySelectorAll('.cov-plot-section > svg').forEach(svg => {
                    const bounds = svg.getBoundingClientRect();
                    if (!bounds.width || !bounds.height) return;
                    const companyPlot = ['companies','branches','areas','business-groups','detail-summary'].includes(root.dataset.covId) || (panel.closest('.cov-overview-simple') && root.dataset.covId.startsWith('summary-'));
                    // Match compact full-width plots to CSS pixels so labels retain their normal size.
                    const width = companyPlot ? bounds.width : 640;
                    const horizontalScale = width / 640;
                    const height = companyPlot ? bounds.height : Math.max(200, 640 * bounds.height / bounds.width);
                    const scale = (height - 65 - 52) / (285 - 52);
                    const project = value => value < 52 ? value : value > 285 ? value + height - 350 : 52 + (value - 52) * scale;
                    if (!plotCoordinates.has(svg)) {
                        plotCoordinates.set(svg, [...svg.querySelectorAll('line, text, rect, circle, polyline')].map(node => ({
                            node,
                            values: Object.fromEntries(['x', 'x1', 'x2', 'cx', 'width', 'y', 'y1', 'y2', 'cy', 'height'].filter(name => node.hasAttribute(name))
                                .map(name => [name, Number(node.getAttribute(name))])),
                            points: node.hasAttribute('points') ? node.getAttribute('points') : null
                        })));
                    }
                    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
                    plotCoordinates.get(svg).forEach(({node, values, points}) => {
                        Object.entries(values).forEach(([name, value]) => {
                            const horizontal = ['x', 'x1', 'x2', 'cx', 'width'].includes(name);
                            node.setAttribute(name, String(horizontal ? value * horizontalScale : name === 'height' ? value * scale : project(value)));
                        });
                        if (node.dataset.covLabelAnchor !== undefined) {
                            node.setAttribute('y', String(project(Number(node.dataset.covLabelAnchor)) + Number(node.dataset.covLabelOffset)));
                        }
                        if (points !== null) node.setAttribute('points', points.trim().split(/\s+/).filter(Boolean).map(point => {
                            const [x, y] = point.split(',').map(Number);
                            return `${x * horizontalScale},${project(y)}`;
                        }).join(' '));
                    });
                    if(root.dataset.covId==='companies') {
                        const ticks=[...svg.querySelectorAll('[data-cov-company-tick]')];
                        const tickEvery=Math.max(1,Math.ceil(ticks.length/Math.max(1,Math.floor((545*horizontalScale)/120))));
                        let lastRight=-Infinity;
                        ticks.forEach((label,index)=>{
                            const name=label.dataset.covCompanyName;
                            const textNode=[...label.childNodes].find(node=>node.nodeType===3);
                            if(!textNode)return;
                            textNode.nodeValue=index%tickEvery===0?(name.length>19?name.slice(0,18)+'…':name):'';
                            if(!textNode.nodeValue)return;
                            const center=Number(label.getAttribute('x')),half=label.getComputedTextLength()/2;
                            if(center-half<lastRight+8)textNode.nodeValue='';else lastRight=center+half;
                        });
                    }
                    const occupied=[];
                    svg.querySelectorAll('[data-cov-point-label]').forEach(label=>{
                        label.style.display='';
                        const anchorX=Number(label.dataset.covPointX)*horizontalScale;
                        const anchorY=project(Number(label.dataset.covPointY));
                        const position=placeValueLabel(anchorX,anchorY,label.getComputedTextLength()+4,occupied,{left:80*horizontalScale,right:625*horizontalScale,top:8,bottom:height-52});
                        if(position){label.setAttribute('x',position.x);label.setAttribute('y',position.y);}
                        else label.style.display='none';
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
            const choice = resolveGraphChoice(model.graphChoices,state);
            if (choice) {
                model.rows=choice.rows; state.periodScope=choice.scope;
                root.dataset.covChart=JSON.stringify(model);
                panel.dataset.covPeriod=state.period; panel.dataset.covTrendData=state.trendData;
                panel.dataset.covPeriodScope=state.periodScope;
                let caption=root.querySelector('.cov-data-scope');
                if(!caption){caption=make('p','cov-data-scope');root.prepend(caption);}
                caption.textContent=choice.caption;
                bases=Object.fromEntries(series.map(year=>[year.id,Object.fromEntries(['amount','records'].map(metric=>[metric,model.rows.reduce((sum,row)=>sum+Math.abs(valueOf(row,metric,year)),0)]))]));
                panel.querySelectorAll('[data-cov-period]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covPeriod===state.period)));
                const scope=panel.querySelector('[data-cov-scope]');
                panel.querySelector('[data-cov-scope-wrap]').hidden=model.graphChoices.kind==='trend';
                scope.replaceChildren();
                const all=make('option','','All filtered periods');all.value='all';scope.append(all);
                Object.entries(choice.options).forEach(([value,label])=>{const option=make('option','',label);option.value=value;scope.append(option);});
                scope.value=state.periodScope;
            }

            const metric = state.metric === 'records' ? 'records' : 'amount';
            const rows = model.rows.map((row, index) => ({...row, index}));
            if (state.sort !== 'default') rows.sort((a, b) => (state.sort === 'descending' ? b[metric] - a[metric] : a[metric] - b[metric]) || a.index - b.index);
            const shown = root.dataset.covId==='companies'?rows:model.limit ? rows.slice(0, model.limit) : rows;
            const oldValues = root.querySelector('.cov-period-values');
            if (oldValues) {root.dataset.covValuesOpen=String(oldValues.open);if(root.dataset.covId==='companies')oldValues.remove();}
            const output = root.querySelector('[data-cov-rows]'); output.replaceChildren();
            drawLegend();
            if (series.length > 1) series.forEach(year => {
                if (!model.rows.some(row => valueOf(row, 'records', year) > 0)) output.append(make('p', 'cov-empty', year.label + ': No activity matches the selected filters.'));
            });
            if (shown.length && !model.rows.some(row => row.records > 0)) output.append(make('p', 'cov-empty', 'No current-period activity matches the selected filters.'));
            if (!shown.length) output.append(make('p', 'cov-empty', 'No activity matches the selected filters.'));
            else if (state.type === 'gauge') drawGauge(output, shown);
            else if (state.type === 'bar' || state.type === 'line') {
                drawPlot(output, shown);
                if (['branches','areas','business-groups'].includes(root.dataset.covId)) {
                    const key = make('ol', 'cov-company-key');
                    key.setAttribute('aria-label', 'Groups shown in the graph');
                    shown.forEach(row => {
                        const item = make('li', '', row.label);
                        item.title = row.label;
                        key.append(item);
                    });
                    output.append(key);
                }
            }
            else if (state.type === 'table') drawTable(output, shown);
            else drawRows(output, shown);
            if(root.dataset.covId==='companies'&&state.type!=='table')drawPeriodValues(root,shown);
            root.classList.toggle('cov-company-list',root.dataset.covId==='companies'&&state.type==='horizontal');
            let listHeader=root.querySelector('.cov-list-header');
            if(root.classList.contains('cov-company-list')) {
                if(!listHeader){listHeader=make('div','cov-list-header');root.querySelector('.cov-legend').after(listHeader);}
                listHeader.replaceChildren(make('span','',shown.length+' companies'),make('span','','Performance · '+({total:'Total',percent:'%',both:'Total + %'}[state.display])));
            } else listHeader?.remove();
            panel.querySelectorAll('[data-cov-value-labels]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covValueLabels===state.valueLabels)));
            const labelControls=panel.querySelector('[data-cov-line-controls]');if(labelControls)labelControls.hidden=state.type!=='line';
            panel.dataset.covValueLabels=state.valueLabels;
            panel.dataset.chargesMetric = state.metric; panel.dataset.chargesDisplay = state.display;
            panel.dataset.dashboardSortOrder = state.sort; panel.dataset.covType = state.type;
            panel.dataset.chargesSortedModel = JSON.stringify(shown);
            panel.querySelectorAll('[data-charges-metric]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chargesMetric === state.metric)));
            panel.querySelectorAll('[data-charges-display]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chargesDisplay === state.display)));
            panel.querySelectorAll('[data-charges-color]').forEach(input => { input.value = state.colors[input.dataset.chargesColor]; });
            panel.querySelectorAll('[data-cov-year-color]').forEach(input => { input.value = state.yearColors[input.dataset.covYearColor]; });
            panel.querySelectorAll('[data-cov-category-color]').forEach(input => { input.value = state.categoryColors[input.dataset.covCategoryColor]; });
            select.value = state.type;
            schedulePlotFit();
            const sort = panel.querySelector('[data-dashboard-sort]'); if (sort) sort.value = state.sort;
            try {
                const context=JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext||'{}');
                const saved={...state};
                if(root.dataset.covId==='companies')saved.companyBarDefault=566;
                localStorage.setItem(key,JSON.stringify(saved));
            } catch (_) { /* Optional. */ }
        }
        panel.addEventListener('click', event => {
            const metric = event.target.closest('button[data-charges-metric]'), display = event.target.closest('button[data-charges-display]');
            const periodButton=event.target.closest('button[data-cov-period]');
            if(periodButton){state.period=periodButton.dataset.covPeriod;state.periodScope=model.graphChoices?.kind==='group'?String(Object.keys(model.graphChoices.periodOptions[state.period]||{})[0]||'all'):'all';}
            else if(event.target.closest('button[data-cov-value-labels]'))state.valueLabels=event.target.closest('button[data-cov-value-labels]').dataset.covValueLabels;
            else if (metric) state.metric = metric.dataset.chargesMetric;
            else if (display) state.display = display.dataset.chargesDisplay;
            else if (event.target.closest('[data-cov-reset]')) Object.assign(state, {period:model.graphChoices?.defaultPeriod||'monthly',trendData:model.graphChoices?.defaultData||'total',periodScope:'all',valueLabels:'on',metric: 'amount', display: 'total', sort: 'default', type: panel.dataset.covDefault, colors: {...defaults}, categoryColors: {...categoryDefaults}, yearColors: {...yearDefaults}});
            else if (event.target.closest('[data-charges-reset-colors]')) { state.colors = {...defaults}; state.categoryColors = {...categoryDefaults}; state.yearColors = {...yearDefaults}; }
            else return;
            render();
        });
        panel.addEventListener('change', event => { if(event.target.matches('[data-cov-scope]')){state.periodScope=event.target.value;render();} else if (event.target === select) { state.type = select.value; render(); } });
        panel.addEventListener('input', event => {
            if (event.target.matches('[data-charges-color]')) state.colors[event.target.dataset.chargesColor] = event.target.value;
            else if (event.target.matches('[data-cov-year-color]')) state.yearColors[event.target.dataset.covYearColor] = event.target.value;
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
            scheduleCovOptionsFit();
        });
        render();
    });
    // Keep desktop popovers inside the viewport; small screens use an inline panel.
    function covOptionsPlacement(anchor, width, height, viewportWidth, viewportHeight, safeTop) {
        const margin = 12, gap = 8;
        const below = Math.max(0, viewportHeight - margin - anchor.bottom - gap);
        const above = Math.max(0, anchor.top - safeTop - gap);
        const upward = height > below && above > below;
        const available = upward ? above : below;
        const fittedHeight = Math.min(height, available);
        return {
            left: Math.max(margin, Math.min(anchor.right - width, viewportWidth - margin - width)),
            top: upward ? anchor.top - gap - fittedHeight : anchor.bottom + gap,
            maxHeight: available
        };
    }
    function fitCovOptions(menu) {
        const body = menu.querySelector('.cov-options-body');
        if (!menu.open || !body) return;
        for (const property of ['left', 'right', 'top', 'max-height']) body.style.removeProperty(property);
        if (getComputedStyle(body).position === 'static') return;
        const summary = menu.querySelector('summary');
        const anchor = summary.getBoundingClientRect(), origin = menu.getBoundingClientRect();
        // The live admin banner stays fixed above the dashboard.
        const safeTop = 60;
        if (anchor.bottom < safeTop || anchor.top > window.innerHeight - 12) {
            menu.open = false;
            return;
        }
        const position = covOptionsPlacement(anchor, body.getBoundingClientRect().width,
            body.scrollHeight + 2, document.documentElement.clientWidth, window.innerHeight, safeTop);
        body.style.right = 'auto';
        body.style.left = (position.left - origin.left) + 'px';
        body.style.top = (position.top - origin.top) + 'px';
        body.style.maxHeight = position.maxHeight + 'px';
    }
    let covOptionsFrame = 0;
    function scheduleCovOptionsFit() {
        if (covOptionsFrame) return;
        covOptionsFrame = requestAnimationFrame(() => {
            covOptionsFrame = 0;
            document.querySelectorAll('.dashboard-content .cov-options[open]').forEach(fitCovOptions);
        });
    }
    document.addEventListener('click', event => {
        document.querySelectorAll('.cov-options[open]').forEach(menu => {
            if (!menu.contains(event.target)) menu.open = false;
        });
        if (event.target.closest?.('.dashboard-content .cov-options')) scheduleCovOptionsFit();
    });
    // Nested Colors changes the menu height. Scroll/resize can change its available space.
    document.addEventListener('toggle', event => {
        if (event.target.matches?.('.dashboard-content .cov-options .charges-colors')) scheduleCovOptionsFit();
    }, true);
    document.addEventListener('change', event => {
        if (event.target.closest?.('.dashboard-content .cov-options')) scheduleCovOptionsFit();
    });
    window.addEventListener('resize', scheduleCovOptionsFit);
    window.addEventListener('scroll', event => {
        // Scrolling inside a menu does not move its anchor.
        if (event.target.closest?.('.cov-options-body')) return;
        scheduleCovOptionsFit();
    }, true);
})();
