/** V2.538: Independent Overview charts over authorised prepared aggregates. */
// V2.680: build id so the live server can be checked from the browser console (F12).
console.info('ORDESK report build 2.680 · charges_overview.js');
(() => {
    'use strict';
    const monthNames = ['January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'];
    const periodLabel = (period, label) => period === 'monthly' ? label.slice(0, 3).toUpperCase() : label;
    // Plot-only choices intersect existing filter-applied bins; amounts are never recomputed.
    function periodChoices(graph, setting) {
        const period = setting.period === 'quarterly' ? 'quarterly' : 'monthly';
        const options = graph.periodOptions?.[period] || {};
        const saved = setting.selectedPeriods?.[period];
        const selected = Array.isArray(saved) ? new Set(saved.map(String)) : null;
        const entries = Object.entries(options).filter(([position]) => !selected || selected.has(position));
        const names = period === 'monthly' ? monthNames : ['Q1', 'Q2', 'Q3', 'Q4'];
        const items = names.map((name, index) => ({position: String(index + 1),
            label: periodLabel(period, name), fullLabel: name,
            available: Object.hasOwn(options, String(index + 1))}));
        return {entries, items, options};
    }

    function resolveGraphChoice(graph, setting) {
        if (!graph) return null;
        const period=setting.period==='quarterly'?'quarterly':'monthly';
        const data=setting.trendData==='employee'?'employee':'total';
        const selection = periodChoices(graph, setting);
        const options = selection.options;
        const entries = selection.entries;
        const isSubset = entries.length !== Object.keys(options).length;
        const names = entries.map(([, label]) => periodLabel(period, label));
        const selectionCaption = !entries.length ? ' · Select periods'
            : period === 'quarterly' ? ' · ' + names.join(' + ')
                : isSubset ? ' · ' + (names.length <= 2 ? names.join(' + ')
                    : names.length + ' selected months') : '';
        if(graph.kind==='trend') {
            const rows=graph.choices[period+'_'+data];
            if(!rows)throw new Error('Missing filtered temporal data');
            const labels = new Set(names);
            const visibleRows = rows.filter(row => labels.has(row.label));
            return {rows:visibleRows,baseRows:rows,empty:!entries.length,scope:'all',options,
                caption:(data==='employee'?'Employee Charges':'Total Charges')+' · '+
                    (period==='monthly'?'Monthly':'Quarterly')+selectionCaption};
        }
        const annual=graph.choices[data+'_all']||[];
        const years=graph.years||Object.keys(annual[0]?.years||{});
        const series=[];
        [...years].sort((a, b) => Number(a) - Number(b)).forEach(year => entries.forEach(([position, label]) => {
            const periodName = period === 'monthly' ? label.slice(0, 3).toUpperCase() : label;
            series.push({id: year + '__' + position, yearId: year, position,
                label: periodName + ' ' + year, periodLabel: periodName,
                scope: periodName + ' ' + year, prefix: ''});
        }));
        const index=new Map(annual.map(row=>[row.label,{...row,years:{...row.years}}]));
        entries.forEach(([position,label])=>{
            const values=graph.choices[data+'_'+period+'_'+position];
            if(!values)throw new Error('Missing filtered group period: '+position);
            values.forEach(row=>{
                if(!index.has(row.label))index.set(row.label,{label:row.label,amount:0,records:0,years:{}});
                const target=index.get(row.label);
                years.forEach(year=>target.years[year+'__'+position]=row.years?.[year]||{amount:0,records:0});
            });
        });
        const rows=[...index.values()];
        rows.forEach(row=>series.forEach(s=>{if(!row.years[s.id])row.years[s.id]={amount:0,records:0};}));
        return {rows,series,comparison:true,empty:!entries.length,scope:'all',options,caption:(data==='employee'?'Employee Charges':'Total Charges')+' · '+(period==='monthly'?'Monthly':'Quarterly')+' comparison'+selectionCaption};
    }
    // Transpose groups x periods into period-axis lines without replacing values with totals.
    function groupPeriodLines(groups, periodSeries, allGroups=groups) {
        const years=[...new Set(periodSeries.map(s=>s.yearId))];
        const lineSeries=groups.flatMap((group,g)=>years.map((year,y)=>({
            id:'group-'+group.label.length+':'+group.label+'__'+year,
            label:group.label+' · '+year,company:group.label,yearId:year,
            scope:group.label+' · '+year,prefix:'',index:y
        })));
        const positions=[...new Set(periodSeries.map(s=>s.position))];
        const rows=positions.map(position=>{
            const source=periodSeries.find(s=>s.position===position);
            const row={label:source.periodLabel,amount:0,records:0,years:{},periodShares:{}};
            lineSeries.forEach(s=>{
                const group=groups.find(g=>g.label===s.company),id=s.yearId+'__'+position;
                const value=group.years[id]||{amount:0,records:0};row.years[s.id]=value;
                row.periodShares[s.id]=Object.fromEntries(['amount','records'].map(metric=>{
                    const base=allGroups.reduce((sum,g)=>sum+Math.abs(Number(g.years[id]?.[metric]||0)),0);
                    return [metric,base?Number(value[metric])/base*100:0];
                }));
                row.amount+=Number(value.amount);row.records+=Number(value.records);
            });return row;
        });
        return {rows,series:lineSeries};
    }
    // A null Line selection follows the current sort. Explicit choices are never truncated.
    function companyVisibility(rows, type, selected) {
        if (type === 'horizontal' || type === 'table') return rows;
        if (Array.isArray(selected)) return rows.filter(row => selected.includes(row.label));
        return type === 'line' ? rows.slice(0, 3) : rows;
    }
    function companySearch(label, query) {
        return label.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase());
    }
    function tableRows(rows, columns, setting, valueFor) {
        let list = rows.slice();
        const filters = setting.colFilters || {};
        Object.keys(filters).forEach(key => {
            const column = columns.find(item => item.key === key), filter = filters[key];
            if (!column || !filter) return;
            if (filter.top) {
                const ranked = rows.slice().sort((a,b) => valueFor(b,column)-valueFor(a,column)).slice(0,filter.top).map(row=>row.label);
                list = list.filter(row=>ranked.includes(row.label));
            }
            if (filter.active) list = list.filter(row=>valueFor(row,column)!==0);
            if (filter.min !== '' && filter.min !== undefined) list = list.filter(row=>valueFor(row,column)>Number(filter.min));
        });
        const column = setting.tableSort && columns.find(item=>item.key===setting.tableSort.key);
        if (column) {
            const direction = setting.tableSort.dir === 'asc' ? 1 : -1;
            list = list.map((row,index)=>({row,index})).sort((a,b)=>(valueFor(a.row,column)-valueFor(b.row,column))*direction || a.index-b.index).map(item=>item.row);
        }
        return list;
    }
    window.ORDESKChargesGraphChoices = {resolve:resolveGraphChoice,lines:groupPeriodLines,companies:companyVisibility,search:companySearch,periods:periodChoices,tableRows,layoutLabels:layoutBarLabels};
    const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP', minimumFractionDigits: 2});
    // V2.619: same digits as `money`, without the currency sign (Peso sign OFF).
    const moneyPlain = new Intl.NumberFormat('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const integer = new Intl.NumberFormat('en-PH', {maximumFractionDigits: 0});
    const defaults = {positive: '#4c80df', negative: '#c65054', records: '#8054cc'};
    const quarterPalette = {1: '#356fd6', 2: '#e78732', 3: '#138b82', 4: '#8054cc'};
    // A series keeps its color when groups are filtered, sorted, or regrouped.
    const quarterDefault = series => {
        const base = quarterPalette[Number(series.position)] || defaults.positive;
        const adjustment = [-.24, .22, 0, .38][Number(series.yearId) % 4];
        if (!Number.isFinite(adjustment) || adjustment === 0) return base;
        const channels = [1, 3, 5].map(index => parseInt(base.slice(index, index + 2), 16));
        return '#' + channels.map(channel => Math.round(adjustment > 0
            ? channel + (255 - channel) * adjustment : channel * (1 + adjustment))
            .toString(16).padStart(2, '0')).join('');
    };
    const palette = ['#d95b66','#8054cc','#d49c22','#8197b5','#168a86','#3b70d9','#a34e94','#78851a','#bd6526','#257b80','#794f31','#577342','#b4485f'];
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
    // Bar values never disappear at high density: use separate lanes and grow only as needed.
    function layoutBarLabels(items, bars, bounds) {
        const gap = 4, occupied = [], positions = new Map();
        const overlaps = (a, b) => a.left < b.right + gap && a.right > b.left - gap
            && a.top < b.bottom + gap && a.bottom > b.top - gap;
        const ordered = [...items].sort((a, b) => Number(a.negative) - Number(b.negative)
            || (a.negative ? b.y - a.y : a.y - b.y) || a.x - b.x);
        ordered.forEach(item => {
            const x = Math.max(bounds.left + item.width / 2,
                Math.min(bounds.right - item.width / 2, item.x));
            let edge = item.y + (item.negative ? 8 : -8);
            let box;
            // Each collision moves past an obstacle; no label is omitted or font squeezed.
            for (;;) {
                box = {left: x - item.width / 2, right: x + item.width / 2,
                    top: item.negative ? edge : edge - item.height,
                    bottom: item.negative ? edge + item.height : edge};
                const collisions = [...bars, ...occupied].filter(other => overlaps(box, other));
                if (!collisions.length) break;
                edge = item.negative ? Math.max(...collisions.map(other => other.bottom)) + gap + 1
                    : Math.min(...collisions.map(other => other.top)) - gap - 1;
            }
            occupied.push(box);
            positions.set(item.node, {x, y: box.top + 11, box});
        });
        return {positions,
            above: Math.max(0, 8 - Math.min(bounds.top, ...occupied.map(box => box.top))),
            below: Math.max(0, Math.max(bounds.bottom, ...occupied.map(box => box.bottom)) - bounds.bottom)};
    }

    document.querySelectorAll('.dashboard-content[data-workspace="overview"] .ordesk-kpi-card strong').forEach(value => {
        value.title = value.textContent.trim() + (value.title ? ' · ' + value.title : '');
    });
    document.querySelectorAll('[data-cov-chart]').forEach(root => {
        let model;
        try { model = JSON.parse(root.dataset.covChart); } catch (_) { return; }
        const panel = root.closest('section.panel');
        if (!panel || !Array.isArray(model.rows)) return;
        let series = (Array.isArray(model.series) && model.series.length ? model.series : [
            {id:'current', label:model.current.split(' · ')[0], scope:model.current, prefix:''},
            ...(model.compare ? [{id:'previous', label:model.previous.split(' · ')[0], scope:model.previous, prefix:'previous_'}] : [])
        ]).map((year, index) => ({...year, index}));
        const baseSeries=series;
        const yearPalette = ['#4c80df', '#eb8a2f', '#169a9a', '#8054cc', '#ac7623', '#bb557a'];
        // V2.637: the colour belongs to the YEAR (newest = blue, then orange ...), not to its place in the order, so Swap never changes it.
        const yearNumbers = [...new Set(series.map(year => Number(year.yearId || year.id)).filter(Boolean))].sort((a, b) => b - a);
        const yearDefaults = Object.fromEntries(series.map(year => {
            const rank = yearNumbers.indexOf(Number(year.yearId || year.id));
            return [year.id, yearPalette[(rank >= 0 ? rank : year.index) % yearPalette.length]];
        }));

        let account = 0;
        try { account = JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext || '{}').accountId || 0; } catch (_) { /* Optional context. */ }
        const key = `ordesk.charges.visual.v519:${account}:${panel.dataset.chargesPanel}`;
        const snapshot = model.snapshot === true;
        const select = panel.querySelector('[data-cov-type]');
        const allowedTypes = [...select.options].map(option => option.value);
        const categoryRows = [...new Map([model.rows,...Object.values(model.graphChoices?.choices||{})].flat().map(row=>[row.label,row])).values()];
        const categoryDefaults = Object.fromEntries(categoryRows.map((row, index) => [row.label,
            /lost/i.test(row.label) ? '#d95b66' : /other/i.test(row.label) ? '#8197b5'
                : /account/i.test(row.label) ? '#d49c22' : /sr/i.test(row.label) ? '#8054cc' : palette[index % palette.length]]));
        const state = {tableSort:null,colFilters:{},highlight:'on',axis:'amount',topN:'default',rowMode:'total',peso:'on',donutStyle:'tilt',barStyle:'extruded',period:model.graphChoices?.defaultPeriod||'monthly',trendData:model.graphChoices?.defaultData||'total',periodScope:'all',selectedPeriods:{monthly:null,quarterly:null},selectedGroups:null,valueLabels:'on',metric: 'amount', display: 'total', sort: 'default', type: panel.dataset.covDefault,
            colors: {...defaults}, categoryColors: {...categoryDefaults}, yearColors: {...yearDefaults}, quarterColors: {}};
        try {
            const saved = JSON.parse((window.ORDESKPrefs||localStorage).getItem(key) || '{}');
            for (const [name, allowed] of Object.entries({highlight:['on','off'],axis:['amount','percent'],topN:['default','10','20','50','all'],rowMode:['total','every'],peso:['on','off'],donutStyle:['tilt','face','deep','flat'],barStyle:['flat','extruded','deep','floor'],period:['monthly','quarterly'],trendData:['total','employee'],valueLabels:['on','off'],metric: ['amount', 'records', 'both'], display: ['total', 'percent', 'both'], sort: ['default', 'descending', 'ascending'], type: allowedTypes})) {
                if (allowed.includes(saved[name])) state[name] = saved[name];
            }
            // Migrate stale single-period choices to full comparison; filters still constrain periods.
            state.periodScope='all';
            for (const mode of ['monthly', 'quarterly']) {
                if (Array.isArray(saved.selectedPeriods?.[mode])) {
                    state.selectedPeriods[mode] = [...new Set(saved.selectedPeriods[mode].map(String))];
                }
            }
            // The old SW/Ocampos Bar meant horizontal; migrate that default once.
            if (root.dataset.covId === 'business-groups' && saved.businessBarDefault !== 580
                && (!saved.type || saved.type === 'horizontal')) state.type = 'bar';
            // V2.630: table header sort and column filters (validated before use).
            if (saved.tableSort && typeof saved.tableSort.key === 'string' && ['asc', 'desc'].includes(saved.tableSort.dir)) state.tableSort = {key: saved.tableSort.key.slice(0, 80), dir: saved.tableSort.dir};
            if (saved.colFilters && typeof saved.colFilters === 'object') {
                Object.keys(saved.colFilters).slice(0, 60).forEach(key => {
                    const entry = saved.colFilters[key] || {};
                    const min = entry.min === '' || entry.min === null || entry.min === undefined ? '' : Number(entry.min);
                    const top = [10, 20].includes(Number(entry.top)) ? Number(entry.top) : 0;
                    if (typeof key === 'string' && key.length <= 80 && (entry.active === true || (min !== '' && isFinite(min)) || top)) state.colFilters[key] = {active: entry.active === true, min: min !== '' && isFinite(min) ? min : '', top};
                });
            }
            // V2.625: Branch / Section and Area panels open as standing bars; the lying list stays as Horizontal Bar.
            if (['branches', 'areas'].includes(root.dataset.covId) && saved.standingBarDefault !== 625
                && (!saved.type || saved.type === 'horizontal')) state.type = 'bar';
            // V2.676b: a saved EMPTY selection (or one whose names no longer exist, e.g. from an older version) is not a choice the reader made: it falls back to
            // the default (every group). It used to stay [] forever, so Compare groups showed "0 of 2" and an empty chart. A real "Clear" lasts for the visit only.
            const savedGroups=Array.isArray(saved.selectedGroups)?saved.selectedGroups.filter(label=>categoryRows.some(row=>row.label===label)):[];
            state.selectedGroups=savedGroups.length?savedGroups:null;
            // One-time migration to the clearer company default; retain all other preferences.
            if (root.dataset.covId === 'companies' && saved.companyComparisonDefault !== 575) {
                state.type = 'bar';
                state.selectedGroups = null;
            }
            Object.keys(defaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.colors?.[name] || '')) state.colors[name] = saved.colors[name];
            });
            Object.keys(yearDefaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.yearColors?.[name] || '')) state.yearColors[name] = saved.yearColors[name];
            });
            Object.keys(categoryDefaults).forEach(name => {
                if (/^#[0-9a-f]{6}$/i.test(saved.categoryColors?.[name] || '')) state.categoryColors[name] = saved.categoryColors[name];
            });
            Object.entries(saved.quarterColors || {}).forEach(([name, value]) => {
                if (/^\d{4}__(?:[1-4])$/.test(name) && /^#[0-9a-f]{6}$/i.test(value)) state.quarterColors[name] = value;
            });
        } catch (_) { /* Storage is optional. */ }
        // V2.637: colours are restored by themselves, so a problem with any other saved setting can never drop them.
        try {
            const savedColors = JSON.parse((window.ORDESKPrefs||localStorage).getItem(key) || '{}');
            const hex = /^#[0-9a-f]{6}$/i;
            Object.keys(defaults).forEach(name => { if (hex.test(savedColors.colors?.[name] || '')) state.colors[name] = savedColors.colors[name]; });
            Object.keys(yearDefaults).forEach(name => { if (hex.test(savedColors.yearColors?.[name] || '')) state.yearColors[name] = savedColors.yearColors[name]; });
            Object.keys(categoryDefaults).forEach(name => { if (hex.test(savedColors.categoryColors?.[name] || '')) state.categoryColors[name] = savedColors.categoryColors[name]; });
            Object.entries(savedColors.quarterColors || {}).forEach(([name, value]) => {
                if (/^\d{4}__[1-4]$/.test(name) && hex.test(value)) state.quarterColors[name] = value;
            });
        } catch (_) { /* Storage is optional. */ }
        if (['categories', 'companies', 'business-groups'].includes(root.dataset.covId)) {
            const colors = panel.querySelector('.charges-color-popover');
            categoryRows.forEach(row => {
                const label = make('label', '', row.label);
                const input = make('input'); input.type = 'color'; input.dataset.covCategoryColor = row.label;
                input.setAttribute('aria-label', row.label + ' chart color'); label.append(input); colors.append(label);
            });
        }
        // V2.633: every panel with several years has one colour picker per year (Category Breakdown included; it keeps its own category pickers).
        if (series.length > 1) {
            const colors = panel.querySelector('.charges-color-popover');
            if (root.dataset.covId !== 'categories') colors.querySelectorAll('[data-charges-color="positive"], [data-charges-color="records"]').forEach(input => {
                input.closest('label').hidden = true;
            });
            series.forEach(year => {
                const label = make('label', '', year.label);
                const input = make('input'); input.type = 'color'; input.dataset.covYearColor = year.id;
                input.setAttribute('aria-label', year.label + ' series color'); label.append(input); colors.append(label);
            });
        }
        const quarterColorHost = make('div', 'cov-quarter-colors');
        if (['branches', 'areas'].includes(root.dataset.covId)) {
            const colors = panel.querySelector('.charges-color-popover');
            colors.querySelector('[data-charges-reset-colors]').before(quarterColorHost);
        }
        const metrics = () => state.metric === 'both' ? ['amount', 'records'] : [state.metric];
        const metricName = metric => snapshot ? 'Employees' : metric === 'amount' ? 'Amount' : 'Records';
        const pesoSign = () => state.peso === 'off' ? '' : '₱';
        // V2.634: with the peso sign OFF the amounts are written in full (no K / M), with it ON they stay compact.
        const compactNumber = (value, metric = 'amount') => metric === 'amount' && state.peso === 'off'
            ? new Intl.NumberFormat('en-PH', {maximumFractionDigits: 0}).format(Math.round(value))
            : new Intl.NumberFormat('en-PH', {notation: 'compact', maximumFractionDigits: 1}).format(value);
        // V2.628: the side axis (and the bar heights) have their own choice; Display only changes the written labels.
        const axisPercent = () => state.axis === 'percent';
        const moneyNow = () => state.peso === 'off' ? moneyPlain : money;
        const exact = (value, metric) => metric === 'amount' ? moneyNow().format(value) : integer.format(value);
        const valueOf = (row, metric, year) => Number(row.years?.[year.id]?.[metric] ?? row[(year.prefix || '') + metric] ?? 0);
        let bases = Object.fromEntries(series.map(year => [year.id, Object.fromEntries(['amount', 'records'].map(metric => [metric,
            model.rows.reduce((sum, row) => sum + Math.abs(valueOf(row, metric, year)), 0)]))]));
        const share = (row, metric, year) => row.periodShares?.[year.id]?.[metric] ?? (bases[year.id]?.[metric] ? valueOf(row, metric, year) / bases[year.id][metric] * 100 : 0);
        const yearColor = year => state.yearColors[String(year.yearId || year.id)]
            || state.yearColors[year.id] || state.colors.positive;
        const quarterBar = () => ['branches', 'areas'].includes(root.dataset.covId)
            && state.type === 'bar' && state.period === 'quarterly';
        const quarterSeriesColors = () => quarterBar() || (['branches', 'areas'].includes(root.dataset.covId)
            && state.type === 'horizontal' && state.rowMode === 'every'
            && state.period === 'quarterly');
        const quarterColor = year => state.quarterColors[year.id] || quarterDefault(year);
        const color = (row, metric, year) => quarterSeriesColors() && year.position ? quarterColor(year)
            : row.group && baseSeries.length === 1 ? (state.categoryColors[row.group] || state.colors.positive) : year.company ? (state.categoryColors[year.company]||state.colors.positive) : root.dataset.covId === 'categories' ? (metric === 'records' ? state.colors.records : state.categoryColors[row.label])
            : baseSeries.length > 1 ? yearColor(year) : metric === 'records' ? state.colors.records
                : valueOf(row, metric, year) < 0 ? state.colors.negative : state.colors.positive;
        const formatted = (row, metric, year) => {
            const percent = share(row, metric, year).toFixed(2) + '%';
            return state.display === 'percent' ? percent : exact(valueOf(row, metric, year), metric) + (state.display === 'both' ? ` (${percent})` : '');
        };
        let activeChoiceCaption=snapshot ? 'Current employee snapshot' : '';
        // V2.672: set only by Download Report on its own off-screen copy of the page (see 'cov:report-view' below). Never set on the dashboard itself.
        let reportView = null;
        const title = (row, metric, year) => `${row.group ? row.group + ' · ' : ''}${row.label} · ${year.scope} · ${activeChoiceCaption} · ${metricName(metric)}: ${exact(valueOf(row, metric, year), metric)} · Share: ${share(row,metric,year).toFixed(2)}%`
            + (quarterBar() && year.position && Number(row.years?.[year.id]?.records || 0) === 0
                && valueOf(row, 'amount', year) === 0
                ? ' · No records in this quarter' : '');
        function yearMarker(year, categoryGauge = false) {
            const marker=svgNode('svg',{viewBox:'0 0 36 16',width:36,height:16,'aria-hidden':'true',focusable:'false'});
            marker.classList.add('cov-year-marker');
            const category=root.dataset.covId==='categories';
            const shade=quarterSeriesColors() && year.position ? quarterColor(year) : category ? (state.type==='line'?state.colors.positive:'#63758e')
                : baseSeries.length>1?yearColor(year):state.metric==='records'?state.colors.records:state.colors.positive;
            if(categoryGauge) {
                if(year.index===0) marker.append(svgNode('path',{d:'M 9 13 A 9 9 0 0 1 27 13',fill:'none',stroke:shade,'stroke-width':3}));
                else marker.append(svgNode('rect',{x:4,y:6,width:28,height:5,rx:2,fill:shade}));
            } else if(state.type==='line') {
                marker.append(svgNode('line',{x1:2,x2:34,y1:8,y2:8,stroke:shade,'stroke-width':2.5,'stroke-dasharray':year.index%3===1?'7 5':year.index%3===2?'2 4':'none'}));
                marker.append(svgNode('circle',{cx:18,cy:8,r:3,fill:shade}));
            } else if (quarterSeriesColors() && year.position) {
                marker.append(svgNode('rect', {x: 11, y: 3, width: 14, height: 11, rx: 2, fill: shade}));
            } else marker.append(svgNode('circle',{cx:18,cy:8,r:4,fill:shade}));
            return marker;
        }
        function drawLegend() {
            const legend=root.querySelector('.cov-legend');legend.replaceChildren();
            legend.classList.toggle('cov-category-years',root.dataset.covId==='categories');
            const groupPanel = ['branches', 'areas'].includes(root.dataset.covId);
            const lineGroups = groupPanel && state.type === 'line' && series.some(item => item.company);
            const entries = lineGroups ? series : groupPanel && state.period === 'monthly'
                && series.some(item => item.position) ? baseSeries : series;
            entries.forEach(year=>{
                const gauge=root.dataset.covId==='categories' && state.type==='gauge';
                const style=state.type==='line'?(year.index%3===1?'dashed line':year.index%3===2?'dotted line':'solid line'):gauge?(year.index===0?'gauge':'comparison bar'):'';
                const chip=make('span','cov-year-chip');
                chip.title=year.scope+(style?' · '+style:'');
                if (lineGroups) chip.append(companySeriesSample(year, color({label:year.company}, 'amount', year)));
                else chip.append(yearMarker(year,gauge));
                chip.append(document.createTextNode(year.label+(gauge?' · '+(year.index===0?'Gauge':'Comparison bar'):'')));
                legend.append(chip);
            });
            if (groupPanel && !lineGroups && baseSeries.length === 1 && state.metric === 'both') {
                const records = make('span', 'cov-year-chip', 'Records');
                const marker = svgNode('svg', {viewBox:'0 0 36 16', width:36, height:16, 'aria-hidden':'true'});
                marker.append(svgNode('rect', {x:12, y:3, width:12, height:10, rx:2, fill:state.colors.records}));
                records.prepend(marker);
                legend.append(records);
            }
            if (groupPanel && (lineGroups || series.some(item => item.position))) {
                legend.append(make('span', 'cov-legend-note', lineGroups
                    ? 'Color identifies the branch / area; labels identify the year and quarter.'
                    : state.period === 'quarterly' && quarterSeriesColors() ? (quarterBar()
                        ? 'Each color identifies one year and quarter. Bars follow the legend left to right within each group; — means no records.'
                        : 'Each color identifies one year and quarter in the rows below.')
                        : state.period === 'quarterly' ? 'Labels identify each year and quarter.'
                        : 'Color identifies the year; periods and exact values appear below.'));
            }
        }
        // Category presentation uses the same cells, formatting and share denominators.
        function drawBusinessLegend(groups) {
            const legend = root.querySelector('.cov-legend');
            legend.replaceChildren();
            const periodPlot = ['bar', 'line'].includes(state.type);
            const yearBars = periodPlot && state.type === 'bar';
            const items = yearBars ? (baseSeries.length > 1 ? baseSeries.slice().sort((x, y) => Number(x.id) - Number(y.id)) : groups.map(group => ({id: group.label, label: group.label, scope: group.label, company: group.label}))) : periodPlot ? groupPeriodLines(groups, series, model.rows).series : baseSeries;
            items.forEach(year => {
                const chip = make('span', 'cov-year-chip');
                chip.title = year.scope;
                if (periodPlot) {
                    const shade = yearBars && baseSeries.length > 1 ? (state.yearColors[year.id] || state.colors.positive) : (state.categoryColors[year.company] || state.colors.positive);
                    const marker = state.type === 'line' ? companySeriesSample(year, shade)
                        : svgNode('svg', {viewBox: '0 0 36 16', width: 36, height: 16,
                            'aria-hidden': 'true', focusable: 'false'});
                    if (state.type === 'bar') marker.append(svgNode('rect', {x: 12, y: 3, width: 12, height: 10, rx: 2, fill: shade}));
                    marker.classList.add('cov-year-marker');
                    chip.append(marker);
                } else chip.append(yearMarker(year));
                chip.append(document.createTextNode(year.label));
                legend.append(chip);
            });
        }

        function drawCategoryLegend(rows) {
            const legend = root.querySelector('.cov-legend');
            legend.replaceChildren();
            const items = state.type === 'line' ? groupPeriodLines(rows, series, model.rows).series
                : baseSeries;
            items.filter(Boolean).forEach(year => {
                const chip = make('span', 'cov-year-chip');
                chip.title = year.scope;
                const swatch = make('span', 'cov-category-swatch');
                swatch.style.background = year.company ? state.categoryColors[year.company]
                    : (state.type === 'gauge' || state.type === 'bar') && baseSeries.length > 1 ? (state.yearColors[year.id] || yearDefaults[year.id] || '#63758e') : '#63758e';
                swatch.setAttribute('aria-hidden', 'true');
                chip.append(swatch, document.createTextNode(year.label + (state.type === 'gauge' && baseSeries.length < 2 ? ' · Overall' : '')));
                legend.append(chip);
            });
        }
        function drawCategoryGauge(output, rows) {
            const grid = make('div', 'cov-gauges cov-category-gauges');
            // Annual year keys already contain all applied-filter totals; do not sum period bins.
            const periodSeries = series, periodBases = bases, periodCaption = activeChoiceCaption;
            series = baseSeries;
            bases = Object.fromEntries(series.map(year => [year.id,
                Object.fromEntries(['amount', 'records'].map(metric => [metric,
                    model.rows.reduce((sum, row) => sum + Math.abs(valueOf(row, metric, year)), 0)]))]));
            activeChoiceCaption = 'Overall · applied filters';
            try {
                // V2.631: one card per category. One 3D gauge (first year share, amount in the middle, records under it),
                // then one row per year with its quarters / months as small bars in the year colour.
                // Report copy only: one year per slide ({years:[id]}), the gauge and the period cells then both belong to that year.
                const yearList = reportView?.years ? baseSeries.filter(year => reportView.years.map(String).includes(String(year.id))) : baseSeries;
                if (!yearList.length) yearList.push(...baseSeries);
                const compared = periodSeries.some(item => item.position);
                const metric = state.metric === 'records' ? 'records' : 'amount';
                const yearTone = year => state.yearColors[year.id] || yearDefaults[year.id] || state.colors.positive;
                rows.forEach(row => {
                    const group = make('div', 'cov-gauge-group cov-category-card');
                    group.append(make('h3', 'cov-name', row.label));
                    const first = yearList[0];
                    group.append(make('span', 'cov-gauge-period', first.label + ' · ' + metricName(metric)));
                    const percent = share(row, metric, first);
                    const svg = svgNode('svg', {viewBox: '0 0 200 110', role: 'img', 'aria-label': title(row, metric, first)});
                    const tooltip = svgNode('title', {}); tooltip.textContent = title(row, metric, first);
                    svg.append(tooltip);
                    gauge3d(svg, color(row, metric, first), percent);
                    const label = svgNode('text', {x: 100, y: 84, 'text-anchor': 'middle', fill: '#244a95', 'font-size': 20, 'font-weight': 700});
                    label.textContent = state.display === 'total' ? compactLabel(row, metric, first) : percent.toFixed(1) + '%';
                    svg.append(label);
                    group.append(svg);
                    if (state.display === 'both') { const value = make('strong', 'cov-gauge-value', exact(valueOf(row, metric, first), metric)); value.title = title(row, metric, first); group.append(value); }
                    if (metric === 'amount') group.append(make('small', 'cov-gauge-caption', integer.format(valueOf(row, 'records', first)) + ' records'));
                    const yearsBox = make('div', 'cov-cat-years');
                    const peak = Math.max(1, ...periodSeries.map(item => Math.abs(valueOf(row, metric, item))));
                    const periodShare = item => { const base = periodBases[item.id]?.[metric]; return base ? valueOf(row, metric, item) / base * 100 : 0; };
                    yearList.forEach(year => {
                        const line = make('div', 'cov-cat-year');
                        const tag = make('b', 'cov-cat-year-tag', year.label); tag.style.color = yearTone(year);
                        line.append(tag);
                        const items = compared ? periodSeries.filter(item => item.yearId === year.id) : [];
                        if (!items.length) { line.append(make('span', 'cov-cat-year-total', exact(valueOf(row, metric, year), metric))); yearsBox.append(line); return; }
                        const values = items.map(item => valueOf(row, metric, item)), top = Math.max(...values), low = Math.min(...values);
                        const cells = make('div', 'cov-cat-cells' + (items.length > 6 ? ' is-dense' : ''));
                        items.forEach((item, index) => {
                            const value = values[index];
                            const highest = state.highlight !== 'off' && items.length > 1 && top > 0 && top > low && value === top;
                            const cell = make('div', 'cov-cat-cell' + (highest ? ' cov-hi' : ''));
                            const bar = make('i', 'cov-cat-bar'); bar.style.height = Math.max(2, Math.abs(value) / peak * 34) + 'px'; bar.style.background = value < 0 ? state.colors.negative : yearTone(year);
                            cell.append(bar, make('span', 'cov-cat-period', item.periodLabel || item.label));
                            const amountText = state.display === 'percent' ? periodShare(item).toFixed(1) + '%'
                                : (metric === 'amount' ? pesoSign() : '') + compactNumber(value, metric);
                            cell.append(make('span', 'cov-cat-value', amountText));
                            if (state.display === 'both') cell.append(make('small', 'cov-cat-pct', periodShare(item).toFixed(1) + '%'));
                            cell.title = row.label + ' · ' + item.label + ' · ' + metricName(metric) + ': ' + exact(value, metric) + ' · Share: ' + periodShare(item).toFixed(2) + '%';
                            cells.append(cell);
                        });
                        line.append(cells); yearsBox.append(line);
                    });
                    group.append(yearsBox);
                    grid.append(group);
                });
            } finally {
                series = periodSeries;
                bases = periodBases;
                activeChoiceCaption = periodCaption;
            }
            output.append(grid);
            if (model.graphChoices?.kind === 'group') {
                const details = make('details', 'cov-category-comparison');
                details.open = root.dataset.covCategoryComparisonOpen === 'true';
                const summary = make('summary'); summary.tabIndex = 0;
                const chevron = make('span', 'cov-values-chevron', '›'); chevron.setAttribute('aria-hidden', 'true');
                const periods = new Set(series.map(year => year.position || year.id)).size;
                summary.append(chevron, make('strong', '', state.period === 'quarterly' ? 'Quarterly comparison' : 'Monthly comparison'),
                    make('span', 'cov-period-count', '(' + periods + ' ' + (state.period === 'quarterly' ? 'quarter' : 'month') + (periods === 1 ? '' : 's') + ')'));
                const body = make('div', 'cov-category-comparison-body');
                body.id = 'cov-category-comparison-' + account + '-' + panel.dataset.chargesPanel;
                summary.setAttribute('aria-controls', body.id);
                if (series.length) drawRows(body, rows);
                else body.append(make('p', 'cov-empty', 'Select at least one period in Graph Options.'));
                details.append(summary, body);
                const sync = () => {
                    root.dataset.covCategoryComparisonOpen = String(details.open);
                    summary.setAttribute('aria-expanded', String(details.open));
                };
                sync();
                summary.addEventListener('click', event => {
                    event.preventDefault(); event.stopPropagation();
                    details.open = !details.open; sync();
                });
                summary.addEventListener('keydown', event => {
                    if (event.key !== 'Enter' && event.key !== ' ') return;
                    event.preventDefault(); event.stopPropagation();
                    if (!event.repeat) summary.click();
                });
                details.addEventListener('toggle', () => { if (details.isConnected) sync(); });
                output.append(details);
            }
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
                    gauge3d(svg, color(row, metric, first), percent);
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
                group.append(make('small', 'cov-gauge-caption', snapshot ? 'Share of current employees' : model.graphChoices?.kind==='group'?'Share within each period':'Share within each year'));
                grid.append(group);
            });
            output.append(grid);
        }
        function compactLabel(row,metric,year) {
            const amount=(metric==='amount'?pesoSign():'')+compactNumber(valueOf(row,metric,year),metric);
            const percent=share(row,metric,year).toFixed(1)+'%';
            return state.display==='percent'?percent:amount+(state.display==='both'?' · '+percent:'');
        }
        function barLabelLines(row, metric, year) {
            const value = valueOf(row, metric, year);
            const total = metric === 'amount' ? pesoSign() + compactNumber(value, metric) : integer.format(value);
            const percent = share(row, metric, year).toFixed(1) + '%';
            // V2.627: Value Labels OFF removes only the amount; the % (Display % or Total + %) stays on the bar.
            const amountOn = state.valueLabels !== 'off';
            return state.display === 'percent' ? [percent]
                : state.display === 'both' ? (amountOn ? [total, percent] : [percent]) : (amountOn ? [total] : []);
        }
        function pointLabelText(row, metric, year) {
            if (state.valueLabels !== 'off') return compactLabel(row, metric, year);
            return state.display === 'total' ? '' : share(row, metric, year).toFixed(1) + '%';
        }

        let companyPlotRange = null;
        function drawPlot(output, rows, options = {}) {
            metrics().forEach(metric => {
                const section = make('div', 'cov-plot-section');
                if (options.sectionClass) section.classList.add(options.sectionClass);
                section.dataset.covPlotCount = String(rows.length);
                if (state.metric === 'both') section.append(make('h3', 'cov-plot-title', metricName(metric) + ' · independent scale'));
                if (quarterBar() && series.some(item => item.position)) {
                    section.append(make('p', 'cov-quarter-plot-context',
                        metricName(metric) + (metric === 'amount' ? ' (PHP)' : ' (count)')
                        + ' · ' + series.map(item => item.label).join(' · ')));
                }
                const values = rows.flatMap(row => series.map(year => axisPercent() ? share(row, metric, year) : valueOf(row, metric, year)));
                const range = companyPlotRange?.[metric] ?? null;
                const low = range?.low ?? Math.min(0, ...values), high = range?.high ?? Math.max(1, ...values);
                const magnitude = Math.pow(10, Math.floor(Math.log10(Math.max(1, high - low))));
                const step = Math.max(axisPercent() ? .01 : metric === 'records' ? 1 : .01, Math.ceil((high - low) / 4 / magnitude * 10) / 10 * magnitude);
                const minimum = Math.floor(low / step) * step, maximum = Math.ceil(high / step) * step;
                const width = 640, height = 350, left = 80, right = 625, top = 52, bottom = 285;
                const y = value => bottom - (value - minimum) / Math.max(.01, maximum - minimum) * (bottom - top);
                const slot = (right - left) / Math.max(1, rows.length);
                const x = index => left + (index + .5) * slot;
                const svg = svgNode('svg', {viewBox: `0 0 ${width} ${height}`, role: 'img',
                    'aria-label': `${panel.querySelector('h2').textContent} · ${activeChoiceCaption} · ${metricName(metric)} · ${axisPercent() ? 'Share % axis' : metricName(metric) + ' axis'} · ${state.display === 'percent' ? 'Share % labels' : 'Total labels'}`});
                if (state.type === 'bar') svg.dataset.covBarLabels = 'true';
                if (options.slotPx) {
                    // Many bars: keep each slot readable and let the plot scroll sideways inside the panel.
                    const needed = Math.round(rows.length * options.slotPx + 110);
                    const available = output.getBoundingClientRect().width || 640;
                    if (needed > available) {
                        svg.style.width = needed + 'px'; svg.style.height = '400px'; svg.style.maxHeight = 'none'; svg.style.minHeight = '0';
                        section.classList.add('cov-plot-scroll');
                    }
                }
                for (let value = minimum; value <= maximum + step / 100; value += step) {
                    svg.append(svgNode('line', {x1: left, x2: right, y1: y(value), y2: y(value), stroke: Math.abs(value) < .001 ? '#ccd9eb' : '#edf1f7'}));
                    const label = svgNode('text', {x: left - 8, y: y(value) + 4, 'text-anchor': 'end', fill: '#627795', 'font-size': 12, 'data-cov-axis-label': '1'});
                    label.textContent = axisPercent() ? value.toFixed(step < 1 ? 2 : 0) + '%'
                        : Math.abs(value) >= 1000000 ? (metric === 'amount' ? pesoSign() : '') + compactNumber(value, metric)
                        : metric === 'amount' && step < 1 ? moneyNow().format(value) : (metric === 'amount' ? pesoSign() : '') + integer.format(value);
                    svg.append(label);
                }
                rows.forEach((row, index) => {
                    const label = svgNode('text', {x: x(index), y: 310, 'text-anchor': 'middle', fill: '#244a95', 'font-size': rows.length > 6 ? 11 : 14, 'font-weight': 650});
                    label.dataset.covPeriodTick = String(index);
                    const named=!row.periodShares&&['companies','branches','areas','business-groups'].includes(root.dataset.covId);
                    const tickEvery=options.allNames?1:Math.max(1,Math.ceil(rows.length/6));
                    label.textContent=named?(index%tickEvery===0?(row.label.length>17?row.label.slice(0,16)+'…':row.label):''):row.label;
                    if(named)label.setAttribute('font-size','11');
                    if(root.dataset.covId==='companies'&&!row.periodShares){label.textContent=row.label;label.dataset.covCompanyTick=String(index);label.dataset.covCompanyName=row.label;}
                    if (['companies','branches','areas','business-groups'].includes(root.dataset.covId)) {
                        const companyTitle = svgNode('title', {});
                        companyTitle.textContent = row.label;
                        label.append(companyTitle);
                    }
                    svg.append(label);
                });
                if (options.groupSpans) {
                    options.groupSpans.forEach((span, spanIndex) => {
                        const name = svgNode('text', {x: (x(span.start) + x(span.end)) / 2, y: 334, 'text-anchor': 'middle', fill: '#244a95', 'font-size': 13, 'font-weight': 700});
                        name.textContent = span.label; name.dataset.covGroupLabel = '1';
                        svg.append(name);
                        if (spanIndex > 0) { const edge = (x(span.start - 1) + x(span.start)) / 2; svg.append(svgNode('line', {x1: edge, x2: edge, y1: top, y2: 320, stroke: '#cfdcf0', 'stroke-dasharray': '3 3'})); }
                    });
                }
                series.forEach(year => {
                    const points = [];
                    rows.forEach((row, index) => {
                        const value = axisPercent() ? share(row, metric, year) : valueOf(row, metric, year);
                        const noRecords = quarterBar() && year.position
                            && Number(row.years?.[year.id]?.records || 0) === 0
                            && valueOf(row, 'amount', year) === 0;
                        const barWidth = Math.min(28, slot / (series.length + 1) * .8);
                        const center = x(index) + (state.type === 'bar' ? (year.index - (series.length - 1) / 2) * (barWidth + 2) : 0);
                        const tooltip = svgNode('title', {}); tooltip.textContent = title(row, metric, year);
                        const stroke = quarterBar() && year.position ? color(row, metric, year)
                            : value < 0 && metric === 'amount' ? state.colors.negative : 'none';
                        if (state.type === 'line') {
                            points.push(`${center},${y(value)}`);
                            const dot = svgNode('circle', {cx: center, cy: y(value), r: 4, fill: color(row, metric, year), stroke}); dot.append(tooltip); svg.append(dot);
                        } else {
                            const rect = svgNode('rect', {x: center - barWidth / 2, y: Math.min(y(value), y(0)), width: barWidth,
                                height: Math.abs(y(value) - y(0)), rx: 3, fill: color(row, metric, year), stroke});
                            rect.dataset.covBar = 'true';
                            rect.append(tooltip); svg.append(rect);
                            if (noRecords) {
                                const marker = svgNode('text', {x: center, y: y(0) - 8,
                                    'text-anchor': 'middle', fill: '#627795', 'font-size': 13,
                                    'font-weight': 700});
                                marker.textContent = '—';
                                const markerTip = svgNode('title', {});
                                markerTip.textContent = title(row, metric, year);
                                marker.append(markerTip);
                                svg.append(marker);
                            }
                        }
                        if(state.type==='line'&&pointLabelText(row,metric,year)) {
                            const label=svgNode('text',{x:center,y:y(value)-12,'text-anchor':'middle',fill:color(row,metric,year),'font-size':11,'font-weight':650});
                            label.textContent=pointLabelText(row,metric,year);
                            label.dataset.covPointLabel='true';label.dataset.covPointX=String(center);label.dataset.covPointY=String(y(value));
                            label.style.pointerEvents='none';svg.append(label);
                        }
                        if (state.type === 'bar' && !noRecords && !(options.allNames && value === 0 && !quarterBar())
                            && !(options.dense && rows.length * series.length > 40)
                            && barLabelLines(row, metric, year).length) {
                            const label = svgNode('text', {x: center, y: y(value) - 8,
                                'text-anchor': 'middle', fill: color(row, metric, year),
                                'font-size': 11, 'font-weight': 650, stroke: '#fff',
                                'stroke-width': 3, 'stroke-linejoin': 'round', 'paint-order': 'stroke'});
                            label.dataset.covBarLabel = 'true';
                            label.dataset.covBarX = String(center);
                            label.dataset.covBarY = String(y(value));
                            label.dataset.covBarNegative = String(value < 0);
                            barLabelLines(row, metric, year).forEach((text, line) => {
                                const span = svgNode('tspan', {x: center, dy: line ? 14 : 0,
                                    'font-size': line ? 10 : 11});
                                span.textContent = text;
                                label.append(span);
                            });
                            const fullValue = svgNode('title', {});
                            fullValue.textContent = title(row, metric, year);
                            label.append(fullValue);
                            const leader = svgNode('line', {x1: center, x2: center,
                                y1: y(value), y2: y(value) - 8, stroke: color(row, metric, year),
                                'stroke-width': 1, opacity: 0, 'pointer-events': 'none'});
                            leader.dataset.covBarLeader = 'true';
                            svg.append(leader, label);
                        }
                    });
                    if (state.type === 'line') svg.insertBefore(svgNode('polyline', {points: points.join(' '), fill: 'none',
                        stroke: root.dataset.covId === 'categories' && !year.company ? state.colors.positive : color(rows[0], metric, year),
                        'stroke-width': 3, 'stroke-dasharray': year.index % 3 === 1 ? '7 5' : year.index % 3 === 2 ? '2 4' : 'none'}), svg.firstChild);
                });
                section.append(svg); output.append(section);
            });
            if(root.dataset.covId!=='companies'&&!options.skipValues)drawPeriodValues(output, rows);
        }
        // V2.627: in a Monthly/Quarterly comparison the table has one row per group and one column per period
        // (Group | Q1 | Q2 | Q3 | Q4 | Total | Share), instead of repeating every group once per period.
        let pvOpen = null;
        function pivotTable(rows, metric) {
            const years = [...new Set(series.map(item => item.yearId))];
            const positions = [...new Set(series.map(item => item.position))];
            const periodName = position => series.find(item => item.position === position)?.periodLabel || position;
            const cellSeries = (yearId, position) => series.find(item => item.yearId === yearId && item.position === position);
            const totalOf = (row, yearId) => series.filter(item => item.yearId === yearId).reduce((sum, item) => sum + valueOf(row, metric, item), 0);
            const bases = Object.fromEntries(years.map(yearId => [yearId, model.rows.reduce((sum, row) => sum + Math.abs(totalOf(row, yearId)), 0)]));
            const percentOfTotal = (amount, yearId) => bases[yearId] ? amount / bases[yearId] * 100 : 0;
            const withShare = years.length === 1 && state.display === 'total';
            const nameHeader = {branches: 'Branch / Section', areas: 'Area / H.O', companies: 'Company'}[root.dataset.covId] || 'Group';
            const gapAfter = yearIndex => years.length > 1 && yearIndex < years.length - 1;
            // Column catalogue: every period of every year, then that year's Total.
            const columns = [];
            years.forEach((yearId, yearIndex) => {
                positions.forEach(position => { const item = cellSeries(yearId, position); if (item) columns.push({key: metric + '|p:' + item.id, label: periodName(position), yearIndex, yearId, item, kind: 'period'}); });
                columns.push({key: metric + '|total:' + yearId, label: 'Total', yearIndex, yearId, kind: 'total'});
            });
            const valueFor = (row, column) => column.kind === 'total' ? totalOf(row, column.yearId) : valueOf(row, metric, column.item);
            // Column filters first (AND), then the header sort.
            const totalRows = rows.length;
            const filters = state.colFilters || {};
            const list = tableRows(rows, columns, state, valueFor);
            const sortColumn = state.tableSort ? columns.find(item => item.key === state.tableSort.key) : null;
            const filtered = Object.keys(filters).some(key => columns.some(item => item.key === key));
            const table = make('table', 'cov-pivot-table');
            if (filtered || sortColumn) {
                const caption = make('caption', 'cov-pv-caption');
                caption.append(document.createTextNode(list.length + ' of ' + totalRows + ' shown'));
                const clear = make('button', 'cov-pv-clear-all', 'Clear filters and sort'); clear.type = 'button'; clear.setAttribute('data-cov-pv-clear-all', '1');
                caption.append(clear); table.append(caption);
            }
            const cell = (tag, cls, content, attributes = {}) => { const node = make(tag, cls, content); Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, String(value))); return node; };
            const headerCell = column => {
                const sorted = state.tableSort && state.tableSort.key === column.key ? state.tableSort.dir : '';
                const filter = filters[column.key];
                const th = cell('th', 'cov-pv-y' + (column.yearIndex % 2) + (column.kind === 'total' ? ' cov-pv-total' : '') + (sorted ? ' cov-pv-sorted' : ''), '', {scope: 'col'});
                if (sorted) th.setAttribute('aria-sort', sorted === 'asc' ? 'ascending' : 'descending');
                const sortButton = cell('button', 'cov-pv-sort', column.label, {type: 'button', 'data-cov-pv-sort': column.key, title: 'Click to sort by ' + column.label + ' ' + column.yearId});
                if (sorted) sortButton.append(cell('span', 'cov-pv-arrow', sorted === 'asc' ? ' ▲' : ' ▼'));
                const funnel = cell('button', 'cov-pv-fun' + (filter ? ' is-on' : ''), '⛉', {type: 'button', 'data-cov-pv-filter': column.key, title: 'Filter ' + column.label + ' ' + column.yearId, 'aria-label': 'Filter ' + column.label + ' ' + column.yearId, 'aria-expanded': String(pvOpen === column.key)});
                th.append(sortButton, funnel);
                if (pvOpen === column.key) {
                    const menu = cell('div', 'cov-pv-menu', '', {'data-cov-pv-menu': column.key});
                    menu.append(cell('strong', '', column.label + ' ' + column.yearId + ' filter'));
                    const active = cell('label', '', ''); const activeBox = cell('input', '', '', {type: 'checkbox', 'data-cov-pv-active': '1'}); activeBox.checked = Boolean(filter && filter.active);
                    active.append(activeBox, document.createTextNode(' Only with activity'));
                    const above = cell('label', '', ''); above.append(document.createTextNode('Above ' + (metric === 'amount' ? pesoSign() : '') + ' '));
                    const minInput = cell('input', '', '', {type: 'number', min: '0', step: 'any', 'data-cov-pv-min': '1', placeholder: '0'}); minInput.value = filter && filter.min !== '' && filter.min !== undefined ? String(filter.min) : ''; above.append(minInput);
                    const top = cell('label', '', ''); top.append(document.createTextNode('Show top '));
                    const topSelect = cell('select', '', '', {'data-cov-pv-top': '1'});
                    [['', 'All'], ['10', '10'], ['20', '20']].forEach(([value, label]) => { const option = cell('option', '', label, {value}); if (String(filter && filter.top || '') === value) option.selected = true; topSelect.append(option); });
                    top.append(topSelect, document.createTextNode(' of this column'));
                    const clear = cell('button', 'cov-pv-clear', 'Clear', {type: 'button', 'data-cov-pv-clear': '1'});
                    menu.append(active, above, top, clear); th.append(menu);
                }
                return th;
            };
            const head = make('thead');
            if (years.length > 1) {
                const first = make('tr'), second = make('tr');
                first.append(cell('th', 'cov-pv-rank', '#', {rowspan: 2, scope: 'col'}), cell('th', 'cov-pv-name', nameHeader, {rowspan: 2, scope: 'col'}));
                years.forEach((yearId, yearIndex) => {
                    first.append(cell('th', 'cov-pv-year cov-pv-y' + (yearIndex % 2), yearId, {colspan: columns.filter(item => item.yearId === yearId).length, scope: 'colgroup'}));
                    columns.filter(item => item.yearId === yearId).forEach(column => second.append(headerCell(column)));
                    if (gapAfter(yearIndex)) first.append(cell('th', 'cov-pv-gap', '', {rowspan: 2, 'aria-hidden': 'true'}));
                });
                head.append(first, second);
            } else {
                const only = make('tr');
                only.append(cell('th', 'cov-pv-rank', '#', {scope: 'col'}), cell('th', 'cov-pv-name', nameHeader, {scope: 'col'}));
                columns.forEach(column => only.append(headerCell(column)));
                if (withShare) only.append(cell('th', '', 'Share', {scope: 'col'}));
                head.append(only);
            }
            table.append(head);
            // Amount over a small percent: half the width of "amount (percent)" on one line.
            const fill = (td, amount, percent, titleText) => {
                if (state.display === 'percent') td.textContent = percent.toFixed(2) + '%';
                else if (state.display === 'both') { td.append(cell('span', 'cov-pv-amount', exact(amount, metric)), cell('small', 'cov-pv-pct', percent.toFixed(2) + '%')); }
                else td.textContent = exact(amount, metric);
                if (titleText) td.title = titleText;
                return td;
            };
            const body = make('tbody');
            list.forEach((row, index) => {
                const tr = make('tr');
                tr.append(cell('td', 'cov-pv-rank', String(index + 1)));
                const name = cell('th', 'cov-pv-name', row.label, {scope: 'row'}); name.title = row.label; tr.append(name);
                years.forEach((yearId, yearIndex) => {
                    const yearColumns = columns.filter(item => item.yearId === yearId && item.kind === 'period');
                    const periodValues = yearColumns.map(column => valueFor(row, column));
                    const topValue = Math.max(...periodValues), lowValue = Math.min(...periodValues);
                    yearColumns.forEach(column => {
                        const value = valueFor(row, column);
                        const highest = state.highlight !== 'off' && yearColumns.length > 1 && topValue > 0 && topValue > lowValue && value === topValue;
                        tr.append(fill(cell('td', (value < 0 ? 'cov-pv-neg' : '') + (highest ? ' cov-hi' : ''), ''), value, share(row, metric, column.item), title(row, metric, column.item)));
                    });
                    const total = totalOf(row, yearId);
                    tr.append(fill(cell('td', 'cov-pv-total' + (total < 0 ? ' cov-pv-neg' : ''), ''), total, percentOfTotal(total, yearId), row.label + ' · ' + yearId + ' · total of the selected periods'));
                    if (gapAfter(yearIndex)) tr.append(cell('td', 'cov-pv-gap', ''));
                });
                if (withShare) { const total = totalOf(row, years[0]); tr.append(cell('td', '', percentOfTotal(total, years[0]).toFixed(2) + '%')); }
                body.append(tr);
            });
            table.append(body);
            if (list.length) {
                const foot = make('tfoot'), tr = make('tr');
                tr.append(cell('td', 'cov-pv-rank', ''), cell('th', 'cov-pv-name', 'Total' + (list.length < model.rows.length ? ' (' + list.length + ' shown)' : ''), {scope: 'row'}));
                years.forEach((yearId, yearIndex) => {
                    columns.filter(item => item.yearId === yearId && item.kind === 'period').forEach(column => {
                        const sum = list.reduce((acc, row) => acc + valueFor(row, column), 0);
                        const percent = list.reduce((acc, row) => acc + share(row, metric, column.item), 0);
                        tr.append(fill(cell('td', sum < 0 ? 'cov-pv-neg' : '', ''), sum, percent));
                    });
                    const sum = list.reduce((acc, row) => acc + totalOf(row, yearId), 0);
                    tr.append(fill(cell('td', 'cov-pv-total' + (sum < 0 ? ' cov-pv-neg' : ''), ''), sum, percentOfTotal(sum, yearId)));
                    if (gapAfter(yearIndex)) tr.append(cell('td', 'cov-pv-gap', ''));
                });
                if (withShare) { const sum = list.reduce((acc, row) => acc + totalOf(row, years[0]), 0); tr.append(cell('td', '', percentOfTotal(sum, years[0]).toFixed(2) + '%')); }
                foot.append(tr); table.append(foot);
            }
            return table;
        }
        function valueTable(rows, metric, periodTable) {
            if (series.some(item => item.position)) return pivotTable(rows, metric);
            const table = make('table', 'cov-values-table cov-year-table');
            const head = make('thead'), header = make('tr');
            const compact = series.length > 2;
            const name = make('th', '', root.dataset.covId==='companies'?'Company':periodTable ? 'Period' : snapshot ? panel.dataset.personnelLabel : 'Group'); name.scope = 'col'; header.append(name);
            if (compact && state.type !== 'table') {
                header.append(make('th', '', periodTable && root.dataset.covId === 'business-groups' ? 'Group / Year' : model.graphChoices?.kind==='group'?'Period':'Year'), make('th', '', metricName(metric)));
            } else series.forEach(year => {
                const cell = make('th', '', snapshot ? 'Employees' : year.label + ' ' + metricName(metric)); cell.scope = 'col'; cell.title = year.scope; header.append(cell);
            });
            head.append(header); table.append(head);
            const body = make('tbody');
            rows.forEach(row => {
                const appendValue = (tr, year) => {
                    const cell = make('td', '', formatted(row, metric, year));
                    cell.title = title(row, metric, year); cell.dataset.yearLabel = year.label + ' ' + metricName(metric);
                    cell.setAttribute('aria-label', year.label + ' ' + metricName(metric) + ': ' + formatted(row, metric, year)); tr.append(cell);
                };
                if (compact && state.type !== 'table') series.forEach(year => {
                    const tr = make('tr'), label = make('th', '', row.label); label.scope = 'row';
                    tr.append(label, make('td', 'cov-year-cell', year.label)); appendValue(tr, year); body.append(tr);
                });
                else {
                    const tr = make('tr'), label = make('th', '', row.label); label.scope = 'row'; tr.append(label);
                    const cellValues = series.map(year => valueOf(row, metric, year)), topValue = Math.max(...cellValues), lowValue = Math.min(...cellValues);
                    series.forEach((year, index) => {
                        appendValue(tr, year);
                        if (state.highlight !== 'off' && series.length > 1 && topValue > 0 && topValue > lowValue && cellValues[index] === topValue) tr.lastElementChild.classList.add('cov-hi');
                    });
                    body.append(tr);
                }
            });
            table.classList.toggle('cov-many-years', compact && state.type !== 'table');
            table.append(body);
            if (state.type === 'table') window.ORDESKTableTotals.complete(table, {rows, display: state.display,
                format: (amount, key) => exact(amount, key),
                columns: series.map(year => ({key: year.id, label: snapshot ? 'Employees' : year.label + ' ' + metricName(metric), metric, get: row => valueOf(row, metric, year)}))});
            return table;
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
            const scope=make('div','cov-values-scope',(model.graphChoices?.kind==='group'?'Selected periods: ':(snapshot ? 'Snapshot: ' : 'Selected years: '))+series.map(year=>year.label).join(', '));
            scope.title=model.current;body.append(scope);
            metrics().forEach(metric=>{
                if(state.metric==='both')body.append(make('h3','cov-values-metric',metricName(metric)));
                const wrapper=make('div','cov-values-scroll');wrapper.tabIndex=0;wrapper.setAttribute('role','region');
                wrapper.setAttribute('aria-label',panel.querySelector('h2').textContent+' '+metricName(metric)+' by selected year');
                wrapper.append(valueTable(rows,metric,!company));body.append(wrapper);
                if (wrapper.querySelector('.cov-pivot-table')) wrapper.classList.add('cov-pivot-scroll');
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
                        const line = make('div', 'cov-series'); line.append(make('span', 'cov-series-label', (year.periodLabel && baseSeries.length===1 ? year.periodLabel : year.label) + ' · ' + metricName(metric)));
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
                wrapper.setAttribute('role', 'region'); wrapper.setAttribute('aria-label', panel.querySelector('h2').textContent + ' ' + metricName(metric) + (snapshot ? ' in this snapshot' : ' by year'));
                wrapper.append(valueTable(rows, metric, false)); output.append(wrapper);
                if (wrapper.querySelector('.cov-pivot-table')) wrapper.classList.add('cov-pivot-scroll', 'cov-pivot-tall');
            });
        }
        // Fit the plot geometry to its paired panel without stretching SVG text.
        // Cache original coordinates: repeated resizing must never accumulate rounding.
        const plotCoordinates = new WeakMap();
        const barPlotSizes = new WeakMap();
        function coordinatesOf(svg) {
            if (!plotCoordinates.has(svg)) {
                plotCoordinates.set(svg, [...svg.querySelectorAll('line, text, rect, circle, polyline')].map(node => ({
                    node,
                    values: Object.fromEntries(['x', 'x1', 'x2', 'cx', 'width', 'y', 'y1', 'y2', 'cy', 'height'].filter(name => node.hasAttribute(name))
                        .map(name => [name, Number(node.getAttribute(name))])),
                    points: node.hasAttribute('points') ? node.getAttribute('points') : null
                })));
            }
            return plotCoordinates.get(svg);
        }
        // V2.617: 3D bars. The front faces are the existing rects (their geometry is already mapped by fitBarPlot);
        // the side and top faces are drawn after every fit from the final rect geometry, so they always match.
        const BAR_DEPTHS = {flat: 0, extruded: 8, deep: 16, floor: 9};
        const shadeHex = (hex, factor) => {
            const match = /^#([0-9a-f]{6})$/i.exec(String(hex));
            if (!match) return hex;
            const n = parseInt(match[1], 16);
            return 'rgb(' + [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(c => Math.max(0, Math.min(255, Math.round(factor >= 0 ? c + (255 - c) * factor : c * (1 + factor))))).join(',') + ')';
        };
        // V2.618: 3D semi-donut. The ring is drawn as before (one track arc, one value arc); for the 3D styles it is
        // tilted (ry < 80), extruded downwards with a few darker copies, lit with a thin light edge on top, and the
        // Deep style stands on a soft floor shadow. Flat appends exactly the two original paths.
        const DONUT_STYLES = {tilt: {ry: 62, depth: 9, floor: false}, face: {ry: 80, depth: 9, floor: false}, deep: {ry: 62, depth: 15, floor: true}, flat: {ry: 80, depth: 0, floor: false}};
        function gauge3d(svg, arcColor, percent) {
            const style = DONUT_STYLES[state.type === 'gauge' ? state.donutStyle : 'flat'] || DONUT_STYLES.flat;
            const length = Math.min(100, Math.abs(percent));
            const path = attrs => svgNode('path', Object.assign({fill: 'none', 'stroke-width': 22}, attrs));
            const d = 'M 20 95 A 80 ' + style.ry + ' 0 0 1 180 95';
            if (!style.depth) {
                svg.append(path({d, stroke: '#e6edf5'}));
                svg.append(path({d, stroke: arcColor, pathLength: 100, 'stroke-dasharray': length + ' 100'}));
                return;
            }
            const top = Math.max(0, 95 - style.ry - 13), bottom = 95 + 11 + style.depth + (style.floor ? 14 : 3);
            svg.setAttribute('viewBox', '0 ' + top + ' 200 ' + (bottom - top));
            if (style.floor) svg.append(svgNode('ellipse', {cx: 100, cy: 95 + style.depth + 9, rx: 92, ry: 8, fill: '#000', opacity: .11}));
            const copies = Math.ceil(style.depth / 3);
            for (let i = copies; i >= 1; i--) svg.append(path({d, stroke: '#cdd8e6', transform: 'translate(0 ' + i * 3 + ')'}));
            svg.append(path({d, stroke: '#e6edf5'}));
            const dash = {pathLength: 100, 'stroke-dasharray': length + ' 100'};
            for (let i = copies; i >= 1; i--) svg.append(path(Object.assign({d, stroke: shadeHex(arcColor, -.3), transform: 'translate(0 ' + i * 3 + ')'}, dash)));
            svg.append(path(Object.assign({d, stroke: arcColor}, dash)));
            svg.append(path(Object.assign({d, stroke: shadeHex(arcColor, .38), 'stroke-width': 3, transform: 'translate(0 -9)', opacity: .9}, dash)));
        }
        const barDepthNow = () => (state.type === 'bar' ? BAR_DEPTHS[state.barStyle] || 0 : 0);
        function decorateBars3d(svg) {
            svg.querySelectorAll('[data-cov-3d]').forEach(node => node.remove());
            const depth = barDepthNow();
            if (!depth) return;
            const rects = [...svg.querySelectorAll('rect[data-cov-bar]')].filter(rect => Number(rect.getAttribute('height')) > .5);
            if (!rects.length) return;
            const mark = node => { node.setAttribute('data-cov-3d', '1'); node.style.pointerEvents = 'none'; return node; };
            let zeroLine = null;
            svg.querySelectorAll('line').forEach(line => { if (line.getAttribute('stroke') === '#ccd9eb') zeroLine = line; });
            if (state.barStyle === 'floor' && zeroLine) {
                const zero = Number(zeroLine.getAttribute('y1')), left = Number(zeroLine.getAttribute('x1')), right = Number(zeroLine.getAttribute('x2'));
                const floor = mark(svgNode('polygon', {points: [left, zero, left + depth, zero - depth, right, zero - depth, right - depth, zero].join(' '), fill: '#8a97ad', opacity: .13}));
                svg.insertBefore(floor, rects[0]);
            }
            rects.forEach(rect => {
                const x = Number(rect.getAttribute('x')), y = Number(rect.getAttribute('y')), w = Number(rect.getAttribute('width')), h = Number(rect.getAttribute('height'));
                if (!(w > 0)) return;
                const d = Math.min(depth, w * .5), fill = rect.getAttribute('fill');
                rect.setAttribute('rx', '0');
                const side = mark(svgNode('polygon', {points: [x + w, y, x + w + d, y - d, x + w + d, y + h - d, x + w, y + h].join(' '), fill: shadeHex(fill, -.28)}));
                const top = mark(svgNode('polygon', {points: [x, y, x + d, y - d, x + w + d, y - d, x + w, y].join(' '), fill: shadeHex(fill, .28)}));
                rect.after(side, top);
                if (state.barStyle === 'deep' && rect.dataset.covBarNegative !== 'true' && zeroLine && Math.abs(y + h - Number(zeroLine.getAttribute('y1'))) < 2) {
                    svg.insertBefore(mark(svgNode('ellipse', {cx: x + w / 2 + d / 2, cy: y + h + d * .3, rx: w * .72 + d / 2, ry: Math.max(2, d * .45), fill: '#000', opacity: .12})), rect);
                }
            });
        }
        function fitBarPlot(svg, bounds) {
            const previous = barPlotSizes.get(svg);
            // Re-read the existing responsive CSS height only when the card width changes.
            // ResizeObserver also sees label-driven growth; that must not compound the height.
            if (previous && Math.abs(previous.width - bounds.width) > 1) {
                svg.setAttribute('viewBox', '0 0 640 350');
                svg.style.removeProperty('height');
                svg.style.removeProperty('max-height');
                svg.style.removeProperty('min-height');
                bounds = svg.getBoundingClientRect();
            }
            const width = bounds.width;
            const baseHeight = !previous || Math.abs(previous.width - width) > 1
                ? Math.max(200, bounds.height) : previous.height;
            barPlotSizes.set(svg, {width, height: baseHeight});
            const left = Math.min(80, Math.max(68, width / 8)), right = width - 12;
            const xScale = (right - left) / 545, yScale = (baseHeight - 117) / 233;
            const x = value => left + (value - 80) * xScale;
            const y = value => value < 52 ? value : value > 285 ? value + baseHeight - 350
                : 52 + (value - 52) * yScale;
            const coordinates = coordinatesOf(svg);
            coordinates.forEach(({node, values}) => {
                Object.entries(values).forEach(([name, value]) => {
                    const horizontal = ['x', 'x1', 'x2', 'cx'].includes(name);
                    node.setAttribute(name, String(horizontal ? x(value) : name === 'width' ? value * xScale
                        : name === 'height' ? value * yScale : y(value)));
                });
            });
            // Axis numbers stay next to the axis even when the plot is stretched for many bars.
            svg.querySelectorAll('[data-cov-axis-label]').forEach(node => node.setAttribute('x', String(left - 8)));
            const bars = [...svg.querySelectorAll('[data-cov-bar]')].map(node => {
                const left = Number(node.getAttribute('x')), top = Number(node.getAttribute('y'));
                const faceDepth = Math.min(barDepthNow(), Number(node.getAttribute('width')) * .5);
                return {left, top: top - faceDepth, right: left + Number(node.getAttribute('width')) + faceDepth,
                    bottom: top + Number(node.getAttribute('height'))};
            }).filter(box => box.bottom - box.top > .5);
            const labels = [...svg.querySelectorAll('[data-cov-bar-label]')];
            const items = labels.map(node => {
                const spans = [...node.querySelectorAll('tspan')];
                return {node, x: x(Number(node.dataset.covBarX)), y: y(Number(node.dataset.covBarY)),
                    negative: node.dataset.covBarNegative === 'true',
                    width: Math.max(...spans.map(span => span.getComputedTextLength())) + 4,
                    height: spans.length * 14};
            });
            const layout = layoutBarLabels(items, bars, {left, right, top: 8, bottom: baseHeight - 65});
            const ticks = [...svg.querySelectorAll('[data-cov-period-tick]')];
            const slot = (right - left) / Math.max(1, ticks.length);
            const rotated = ticks.some(tick => tick.getComputedTextLength() > slot - 4);
            const tickRoom = rotated ? Math.max(0, ...ticks.map(tick => tick.getComputedTextLength() * .71 + 12 - 40)) : 0;
            // Group names (SW / OCAMPOS) sit below the rotated period names.
            const groupShift = rotated && svg.querySelector('[data-cov-group-label]') ? Math.ceil(Math.max(0, ...ticks.map(tick => tick.getComputedTextLength())) * .71) : 0;
            coordinates.forEach(({node, values}) => {
                if (node.dataset.covBarLabel || node.dataset.covBarLeader) return;
                Object.entries(values).forEach(([name, value]) => {
                    if (['y', 'y1', 'y2', 'cy'].includes(name)) node.setAttribute(name,
                        String(y(value) + layout.above + (node.dataset.covPeriodTick !== undefined || node.dataset.covGroupLabel !== undefined ? layout.below : 0) + (node.dataset.covGroupLabel !== undefined ? groupShift : 0)));
                });
            });
            const leaders = [...svg.querySelectorAll('[data-cov-bar-leader]')];
            items.forEach((item, index) => {
                const placed = layout.positions.get(item.node), baseline = placed.y + layout.above;
                item.node.setAttribute('x', placed.x);
                item.node.setAttribute('y', baseline);
                item.node.querySelectorAll('tspan').forEach(span => span.setAttribute('x', placed.x));
                const edge = item.negative ? placed.box.top : placed.box.bottom;
                const leader = leaders[index];
                leader.setAttribute('x1', item.x); leader.setAttribute('x2', placed.x);
                leader.setAttribute('y1', item.y + layout.above);
                leader.setAttribute('y2', edge + layout.above);
                leader.setAttribute('opacity', Math.abs(edge - item.y) > 12 || Math.abs(placed.x - item.x) > 4 ? '.45' : '0');
            });
            ticks.forEach(tick => {
                const cx = Number(tick.getAttribute('x')), cy = Number(tick.getAttribute('y'));
                tick.setAttribute('text-anchor', rotated ? 'end' : 'middle');
                tick.setAttribute('transform', rotated ? `rotate(-45 ${cx} ${cy})` : '');
            });
            const height = Math.ceil(baseHeight + layout.above + layout.below + tickRoom + groupShift);
            svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
            svg.style.height = height + 'px';
            svg.style.maxHeight = 'none';
            svg.style.minHeight = '0';
            decorateBars3d(svg);
        }

        let fitFrame = 0;
        function schedulePlotFit() {
            cancelAnimationFrame(fitFrame);
            fitFrame = requestAnimationFrame(() => {
                const basis = panel.querySelector('[data-dashboard-sort-basis]');
                if (basis) basis.textContent = 'By ' + (quarterBar() && series.some(item => item.position)
                    ? 'latest selected year total ' : series.length > 1 ? 'selected-years total ' : series[0].label + ' ')
                    + (state.metric === 'records' ? 'Records' : 'signed Amount');
                root.querySelectorAll('.cov-plot-section > svg').forEach(svg => {
                    const bounds = svg.getBoundingClientRect();
                    if (!bounds.width || !bounds.height) return;
                    if (svg.dataset.covBarLabels === 'true') { fitBarPlot(svg, bounds); return; }
                    const companyPlot = ['companies','branches','areas','business-groups','detail-summary'].includes(root.dataset.covId) || (panel.closest('.cov-overview-simple') && root.dataset.covId.startsWith('summary-'));
                    // Match compact full-width plots to CSS pixels so labels retain their normal size.
                    const width = companyPlot ? bounds.width : 640;
                    const horizontalScale = width / 640;
                    const height = companyPlot ? bounds.height : Math.max(200, 640 * bounds.height / bounds.width);
                    const scale = (height - 65 - 52) / (285 - 52);
                    const project = value => value < 52 ? value : value > 285 ? value + height - 350 : 52 + (value - 52) * scale;
                    coordinatesOf(svg);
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
        // V2.625: ranking view. In a Monthly/Quarterly comparison with many periods every branch becomes ONE bar / row:
        // the total of the ticked periods per year, so 10 or 96 branches stay readable.
        function withCollapsed(rows, draw) {
            const originalSeries = series, originalBases = bases, originalRows = model.rows;
            const years = [...new Set(originalSeries.map(item => item.yearId))];
            const merged = years.map((yearId, index) => ({id: 'sum__' + yearId, yearId, label: yearId, scope: yearId + ' · ' + activeChoiceCaption, periodLabel: '', prefix: '', index}));
            const collapse = row => {
                const yearsOut = {};
                merged.forEach(item => {
                    yearsOut[item.id] = {};
                    ['amount', 'records'].forEach(metric => {
                        yearsOut[item.id][metric] = originalSeries.filter(entry => entry.yearId === item.yearId)
                            .reduce((sum, entry) => sum + Number(row.years?.[entry.id]?.[metric] || 0), 0);
                    });
                });
                return {...row, years: yearsOut, periodShares: undefined};
            };
            const everything = originalRows.map(collapse);
            series = merged;
            bases = Object.fromEntries(merged.map(item => [item.id, Object.fromEntries(['amount', 'records'].map(metric =>
                [metric, everything.reduce((sum, row) => sum + Math.abs(Number(row.years[item.id][metric])), 0)]))]));
            model.rows = everything;
            try { draw(rows.map(collapse)); } finally { series = originalSeries; bases = originalBases; model.rows = originalRows; }
        }
        // V2.626: ranking wrapped into rows (10 branches per row, fewer when every branch has several period bars).
        // Every row uses the same scale, so heights stay comparable and all branches are visible without sideways scrolling.
        function drawRanking(output, rows, collapse) {
            const run = list => {
                const dashboardPerRow = series.length <= 1 ? 10 : series.length <= 2 ? 7 : series.length <= 4 ? 5 : 4;
                // V2.672: Download Report's hidden copy may ask for one slice of the ranking ({rank:{from,to,perRow}}). The scale still comes from the
                // WHOLE list, so every slice uses the same axis. Without the request nothing here changes.
                const view = reportView?.rank;
                const perRow = view ? Math.max(1, Number(view.perRow) || dashboardPerRow) : dashboardPerRow;
                root.dataset.covRank = JSON.stringify({total: list.length, perRow: dashboardPerRow, metrics: metrics().length});
                if (!view && list.length <= perRow) { drawPlot(output, list, {allNames: true, skipValues: true}); return; }
                const first = view ? Math.max(0, Number(view.from) || 0) : 0;
                const part = view ? list.slice(first, Math.min(list.length, Number(view.to) || list.length)) : list;
                const previousRange = companyPlotRange;
                companyPlotRange = Object.fromEntries(metrics().map(metric => {
                    const values = list.flatMap(row => series.map(year => axisPercent() ? share(row, metric, year) : valueOf(row, metric, year)));
                    return [metric, {low: Math.min(0, ...values), high: Math.max(1, ...values)}];
                }));
                try {
                    for (let start = 0; start < part.length; start += perRow) {
                        const end = Math.min(part.length, start + perRow);
                        output.append(make('h4', 'cov-rank-caption', '#' + (first + start + 1) + (end > start + 1 ? '–' + (first + end) : '')));
                        drawPlot(output, part.slice(start, end), {allNames: true, sectionClass: 'cov-rank-section', skipValues: true});
                    }
                } finally { companyPlotRange = previousRange; }
            };
            if (collapse) withCollapsed(rows, collapsed => { drawLegend(); run(collapsed); });
            else { drawLegend(); run(rows); }
            // The period-by-period table keeps every selected period, even when the bars show totals.
            drawPeriodValues(output, rows);
        }
        // V2.631: SW / Ocampos bar breakdown. Groups side by side (name under the cluster, thin divider between),
        // the periods inside each group, and 2025 before 2026 inside every period, one colour per year.
        function drawGroupBreakdown(output, groups) {
            const originalSeries = series, originalRows = model.rows;
            const years = baseSeries.slice().sort((x, y) => Number(x.id) - Number(y.id));
            const positions = [...new Set(originalSeries.map(item => item.position))];
            const periodName = position => originalSeries.find(item => item.position === position)?.periodLabel || position;
            const yearSeries = years.map((year, index) => ({id: year.id, yearId: year.id, label: year.label, scope: year.scope, prefix: '', index}));
            const rows = [], spans = [];
            groups.forEach(group => {
                const start = rows.length;
                positions.forEach(position => {
                    const row = {label: periodName(position), group: group.label, years: {}, periodShares: {}, amount: 0, records: 0};
                    years.forEach(year => {
                        const id = year.id + '__' + position;
                        row.years[year.id] = group.years[id] || {amount: 0, records: 0};
                        row.periodShares[year.id] = Object.fromEntries(['amount', 'records'].map(metric => {
                            const base = originalRows.reduce((sum, other) => sum + Math.abs(Number(other.years[id]?.[metric] || 0)), 0);
                            return [metric, base ? Number(row.years[year.id][metric]) / base * 100 : 0];
                        }));
                        row.amount += Number(row.years[year.id].amount); row.records += Number(row.years[year.id].records);
                    });
                    rows.push(row);
                });
                spans.push({label: group.label, start, end: rows.length - 1});
            });
            series = yearSeries; model.rows = rows;
            try { drawPlot(output, rows, {groupSpans: spans, allNames: true, dense: true}); } finally { series = originalSeries; model.rows = originalRows; }
        }
        function drawGroupLines(output, groups) {
            const originalSeries=series, originalRows=model.rows;
            const lines=groupPeriodLines(groups,series,model.rows);
            series=lines.series;model.rows=lines.rows;
            try {drawLegend();drawPlot(output,lines.rows);} finally {series=originalSeries;model.rows=originalRows;}
        }
        function drawCompanyBars(output, groups) {
            const originalSeries = series, originalRows = model.rows;
            companyPlotRange = Object.fromEntries(metrics().map(metric => {
                const values = originalRows.flatMap(row => originalSeries.map(year =>
                    axisPercent() ? share(row, metric, year) : valueOf(row, metric, year)));
                return [metric, {low: Math.min(0, ...values), high: Math.max(1, ...values)}];
            }));
            try {
                groups.forEach(group => {
                    const section = make('section', 'cov-company-period-plot');
                    section.append(make('h3', 'cov-name', group.label));
                    const periods = groupPeriodLines([group], originalSeries, originalRows);
                    // Year colors and bar geometry match Charges Trend. Scope retains the full name.
                    series = periods.series.map((year, index) => ({...year, company: null,
                        label: year.yearId, index}));
                    model.rows = periods.rows;
                    drawPlot(section, periods.rows);
                    output.append(section);
                });
            } finally {
                series = originalSeries;
                model.rows = originalRows;
                companyPlotRange = null;
            }
        }
        function companySeriesSample(year, shade) {
            const marker = svgNode('svg', {viewBox: '0 0 36 16', width: 36, height: 16,
                role: 'img', 'aria-label': year.scope, focusable: 'false'});
            const tooltip = svgNode('title', {}); tooltip.textContent = year.scope;
            marker.append(tooltip);
            marker.append(svgNode('line', {x1: 2, x2: 34, y1: 8, y2: 8, stroke: shade,
                'stroke-width': 2.5, 'stroke-dasharray': year.index % 3 === 1 ? '7 5' : year.index % 3 === 2 ? '2 4' : 'none'}));
            marker.append(svgNode('circle', {cx: 18, cy: 8, r: 3, fill: shade}));
            return marker;
        }
        function drawCompanyLegend(groups) {
            const legend = root.querySelector('.cov-legend');
            legend.replaceChildren();
            baseSeries.forEach(year => {
                const chip = make('span', 'cov-year-chip');
                chip.title = year.scope;
                if (state.type !== 'line') chip.append(yearMarker(year));
                chip.append(document.createTextNode(year.label));
                legend.append(chip);
            });
            if (state.type === 'line') {
                const count = make('span', 'cov-company-series-count', groups.length + ' companies');
                count.title = 'Full company names and line keys are in Compare companies';
                legend.append(count);
            }
        }
        function drawCompanySelector(rows, shown) {
            let editor = root.querySelector('.cov-company-selector');
            if (!editor) {
                editor = make('details', 'cov-compare-select cov-company-selector');
                editor.append(make('summary'));
                const searchLabel = make('label', 'cov-company-search', 'Search companies');
                const search = make('input');
                search.type = 'search'; search.placeholder = 'Company name';
                searchLabel.append(search); editor.append(searchLabel);
                const actions = make('div', 'cov-company-actions');
                [['auto', 'Top 3'], ['all', 'All'], ['none', 'Clear']].forEach(([action, text]) => {
                    const button = make('button', '', text); button.type = 'button';
                    button.addEventListener('click', () => {
                        state.selectedGroups = action === 'auto' ? orderedCompanyRows.slice(0, 3).map(row => row.label)
                            : action === 'all' ? orderedCompanyRows.map(row => row.label) : [];
                        render();
                    });
                    actions.append(button);
                });
                editor.append(actions, make('p', 'cov-company-search-count'), make('div', 'cov-compare-choices'));
                search.addEventListener('input', () => filterCompanyChoices(editor));
                root.querySelector('.cov-legend').after(editor);
            }
            editor.hidden = !['bar', 'line'].includes(state.type);
            editor.querySelector('summary').textContent = 'Compare companies · ' + shown.length + ' of ' + rows.length;
            const list = editor.querySelector('.cov-compare-choices');
            const labels = JSON.stringify(rows.map(row => row.label));
            if (list.dataset.labels !== labels) {
                list.dataset.labels = labels; list.replaceChildren();
                rows.forEach(row => {
                    const label = make('label'), input = make('input');
                    input.type = 'checkbox'; input.value = row.label; input.dataset.covCompanySelect = '';
                    const swatch = make('span', 'cov-group-swatch'); swatch.setAttribute('aria-hidden', 'true');
                    const name = make('span', '', row.label);
                    label.append(input, swatch, name); list.append(label);
                });
            }
            editor.dataset.covCompanyLines = String(state.type === 'line');
            const companyLines = state.type === 'line' ? groupPeriodLines(shown, series, model.rows).series : [];
            const visible = new Set(shown.map(row => row.label));
            list.querySelectorAll('[data-cov-company-select]').forEach(input => {
                input.checked = visible.has(input.value);
                const swatch = input.parentElement.querySelector('.cov-group-swatch');
                const shade = state.categoryColors[input.value] || state.colors.positive;
                const linked = companyLines.filter(year => year.company === input.value);
                swatch.replaceChildren();
                swatch.style.background = linked.length ? 'transparent' : shade;
                swatch.classList.toggle('cov-company-line-swatch', linked.length > 0);
                if (linked.length) {
                    swatch.removeAttribute('aria-hidden');
                    linked.forEach(year => swatch.append(companySeriesSample(year, shade)));
                } else swatch.setAttribute('aria-hidden', 'true');
            });
            filterCompanyChoices(editor);
        }
        function filterCompanyChoices(editor) {
            const query = editor.querySelector('input[type="search"]').value;
            let matches = 0;
            editor.querySelectorAll('[data-cov-company-select]').forEach(input => {
                const match = companySearch(input.value, query);
                input.parentElement.hidden = !match;
                if (match) matches++;
            });
            const total = editor.querySelectorAll('[data-cov-company-select]').length;
            editor.querySelector('.cov-company-search-count').textContent = matches === total ? ''
                : matches ? matches + ' matching companies' : 'No matching companies';
        }
        let orderedCompanyRows = [];
        function drawGroupSelector(rows, shown = rows) {
            const category = root.dataset.covId === 'categories';
            const colorsInOptions = category || root.dataset.covId === 'business-groups';
            let editor = (category ? panel : root).querySelector('.cov-compare-select');
            if(!editor){
                editor=make('details','cov-compare-select');
                editor.append(make('summary','','Compare '+(root.dataset.covId==='companies'?'companies':'groups')));
                const all=make('button','','Select all');all.type='button';
                all.addEventListener('click',()=>{
                    state.selectedGroups=[...editor.querySelectorAll('[data-cov-group-select]')]
                        .map(input=>input.value);
                    render();
                });
                editor.append(all);
                const list=make('div','cov-compare-choices');editor.append(list);
                if (category) {
                    editor.classList.add('cov-category-selector');
                    editor.querySelector('summary').textContent = 'Categories';
                    panel.querySelector('.cov-options-body').insertBefore(editor, panel.querySelector('[data-cov-reset]'));
                } else root.querySelector('.cov-legend').after(editor);
            }
            editor.querySelector('summary').textContent = (category ? 'Categories' : 'Compare groups')
                + ' · ' + shown.length + ' of ' + rows.length;
            const list=editor.querySelector('.cov-compare-choices'),labels=JSON.stringify(rows.map(row=>row.label));
            const visible=new Set(shown.map(row=>row.label));
            if(list.dataset.labels===labels){
                list.querySelectorAll('[data-cov-group-select]').forEach(input => {
                    input.checked = visible.has(input.value);
                    input.parentElement.querySelector('.cov-group-swatch').style.background =
                        state.categoryColors[input.value] || state.colors.positive;
                });
                list.querySelectorAll('[data-cov-category-color]').forEach(input=>{input.value=state.categoryColors[input.dataset.covCategoryColor]||state.colors.positive;input.parentElement.querySelector('.cov-group-swatch').style.background=input.value;});
                return;
            }
            list.dataset.labels=labels;list.replaceChildren();
            rows.forEach(row=>{
                const label=make('label'),input=make('input');input.type='checkbox';input.value=row.label;input.dataset.covGroupSelect='';
                input.checked=visible.has(row.label);
                const swatch=make('span','cov-group-swatch');swatch.style.background=state.categoryColors[row.label]||state.colors.positive;
                const name=make('span','',row.label);name.title=row.label;
                const colorInput=make('input');colorInput.type='color';colorInput.dataset.covCategoryColor=row.label;colorInput.value=state.categoryColors[row.label]||state.colors.positive;
                colorInput.setAttribute('aria-label',row.label+' line color');
                label.append(input,swatch,name);
                if (!colorsInOptions) label.append(colorInput);
                list.append(label);
            });
        }
        function drawPeriodPicker() {
            const mount = panel.querySelector('[data-cov-period-picker]');
            if (!mount || !model.graphChoices) return;
            let editor = mount.querySelector('details');
            if (!editor) {
                editor = make('details', 'cov-period-picker');
                const summary = make('summary');
                summary.append(make('span', 'cov-period-picker-title', 'Compare periods'),
                    make('span', 'cov-period-picker-status'));
                editor.append(summary);
                const actions = make('div', 'cov-period-picker-actions');
                for (const [action, text] of [['all', 'All'], ['clear', 'Clear']]) {
                    const button = make('button', '', text);
                    button.type = 'button';
                    button.dataset.covPeriodAction = action;
                    button.setAttribute('aria-label', text + ' periods for this graph');
                    actions.append(button);
                }
                editor.append(actions);
                for (const mode of ['monthly', 'quarterly']) {
                    const fieldset = make('fieldset', 'cov-period-picker-grid');
                    fieldset.dataset.covPeriodChoices = mode;
                    fieldset.append(make('legend', 'cov-sr-only',
                        (mode === 'monthly' ? 'Months' : 'Quarters') + ' to compare'));
                    periodChoices(model.graphChoices, {period: mode}).items.forEach(item => {
                        const label = make('label', 'cov-period-chip');
                        const input = make('input');
                        input.type = 'checkbox';
                        input.value = item.position;
                        input.dataset.covPeriodSelect = mode;
                        input.setAttribute('aria-label', item.fullLabel);
                        label.append(input, make('span', '', item.label));
                        fieldset.append(label);
                    });
                    editor.append(fieldset);
                }
                editor.append(make('p', 'cov-period-picker-hint', 'Choose one or more periods. Dashboard filters still apply.'));
                editor.addEventListener('toggle', scheduleCovOptionsFit);
                mount.append(editor);
            }
            const selection = periodChoices(model.graphChoices, state);
            const selected = new Set(selection.entries.map(([position]) => position));
            const available = new Set(selection.items.filter(item => item.available).map(item => item.position));
            editor.querySelectorAll('[data-cov-period-choices]').forEach(fieldset => {
                fieldset.hidden = fieldset.dataset.covPeriodChoices !== state.period;
            });
            editor.querySelectorAll('[data-cov-period-select]').forEach(input => {
                if (input.dataset.covPeriodSelect !== state.period) return;
                input.disabled = !available.has(input.value);
                input.checked = selected.has(input.value);
                input.parentElement.dataset.selected = String(input.checked);
                input.parentElement.dataset.unavailable = String(input.disabled);
                input.parentElement.title = input.disabled ? 'Outside the applied dashboard filters' : input.getAttribute('aria-label');
            });
            const names = selection.entries.map(([, label]) => periodLabel(state.period, label));
            const status = editor.querySelector('.cov-period-picker-status');
            const noun = state.period === 'monthly' ? 'month' : 'quarter';
            status.textContent = selected.size === available.size && selected.size
                ? 'All ' + selected.size + ' ' + noun + (selected.size === 1 ? '' : 's')
                : names.length <= 2 ? names.join(' + ') || 'Select periods'
                : names.length + ' ' + noun + 's selected';
            status.title = names.join(', ');
        }

        function persistVisual() {
            try {
                const saved = {...state, selectedGroups: state.selectedGroups && state.selectedGroups.length ? state.selectedGroups : null};
                if (root.dataset.covId === 'companies') {
                    saved.companyBarDefault = 566;
                    saved.companyComparisonDefault = 575;
                }
                if (root.dataset.covId === 'business-groups') saved.businessBarDefault = 580;
                if (['branches', 'areas'].includes(root.dataset.covId)) saved.standingBarDefault = 625;
                (window.ORDESKPrefs||localStorage).setItem(key, JSON.stringify(saved));
            } catch (_) { /* Optional. */ }
        }
        function render() {
            if (snapshot) { state.metric = 'records'; state.peso = 'off'; state.rowMode = 'total'; }
            persistVisual();
            // V2.679: the exporter reads the applied state, including unsaved table controls.
            panel.dataset.covAppliedSettings = JSON.stringify(state);
            if (snapshot) panel.dataset.personnelSnapshot = JSON.stringify({rows:model.rows.map(r=>({label:r.label,employees:r.records})),settings:state});
            // Category retains annual gauge cells while its lower comparison uses selected bins.
            const choice = resolveGraphChoice(model.graphChoices, state);
            if (choice) {
                model.rows=choice.rows; state.periodScope='all';
                activeChoiceCaption=choice.caption;
                series=choice.series?choice.series.map((s,index)=>({...s,index})):baseSeries;
                model.series=series;
                root.dataset.covChart=JSON.stringify(model);
                panel.dataset.covPeriod=state.period; panel.dataset.covTrendData=state.trendData;
                panel.dataset.covPeriodScope=state.periodScope;
                panel.dataset.covSelectedPeriods=JSON.stringify(state.selectedPeriods);
                panel.dataset.covSelectedGroups=JSON.stringify(state.selectedGroups);
                let caption=root.querySelector('.cov-data-scope');
                if(!caption){caption=make('p','cov-data-scope');root.prepend(caption);}
                caption.textContent=choice.caption;
                caption.hidden = root.dataset.covId === 'categories';
                bases=Object.fromEntries(series.map(year=>[year.id,Object.fromEntries(['amount','records'].map(metric=>[metric,(choice.baseRows || model.rows).reduce((sum,row)=>sum+Math.abs(valueOf(row,metric,year)),0)]))]));
                panel.querySelectorAll('[data-cov-period]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covPeriod===state.period)));
                panel.querySelectorAll('[data-cov-data]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covData===state.trendData)));
            }

            drawPeriodPicker();
            const metric = state.metric === 'records' ? 'records' : 'amount';
            const rows = model.rows.map((row, index) => ({...row, index}));
            // V2.630: in a Monthly/Quarterly comparison the sort value is the first year's total of the ticked periods
            // (the same figure as the table's Total column). Default order there means Highest to Lowest.
            const compared = series.some(item => item.position);
            const sortValue = row => {
                if (!compared) return Number(row[metric]) || 0;
                const first = [...new Set(series.map(item => item.yearId))]
                    .sort((a, b) => Number(b) - Number(a))[0];
                return series.filter(item => item.yearId === first).reduce((sum, item) => sum + valueOf(row, metric, item), 0);
            };
            const groupPanel = ['branches', 'areas', 'companies', 'business-groups'].includes(root.dataset.covId);
            const sortMode = state.sort === 'default' && compared && groupPanel ? 'descending' : state.sort;
            if (sortMode !== 'default') rows.sort((a, b) => (sortMode === 'descending' ? sortValue(b) - sortValue(a) : sortValue(a) - sortValue(b)) || a.index - b.index);
            const allShown=choice?.comparison?rows:(root.dataset.covId==='companies'?rows:model.limit?rows.slice(0,model.limit):rows);
            const company = root.dataset.covId === 'companies';
            // V2.676b: a selection that matches none of the groups on screen (names changed, other year) is not honoured: everything is shown, as by default.
            const chosenGroups = Array.isArray(state.selectedGroups) && state.selectedGroups.length && !allShown.some(row => state.selectedGroups.includes(row.label)) ? null : state.selectedGroups;
            const shown = company ? companyVisibility(allShown, state.type, chosenGroups)
                : choice?.comparison && chosenGroups !== null
                    ? allShown.filter(row => chosenGroups.includes(row.label))
                    : ['branches','areas'].includes(root.dataset.covId) && state.type === 'line'
                        ? allShown.slice(0, 3) : allShown;
            if (['branches','areas'].includes(root.dataset.covId) && state.type === 'line') {
                panel.dataset.covSelectedGroups=JSON.stringify(shown.map(row=>row.label));
            }
            if (company) {
                orderedCompanyRows = allShown;
                drawCompanySelector(allShown, shown);
            } else if (choice?.comparison) drawGroupSelector(allShown, shown);
            const oldValues = root.querySelector('.cov-period-values');
            if (oldValues) {root.dataset.covValuesOpen=String(oldValues.open);if(root.dataset.covId==='companies')oldValues.remove();}
            const output = root.querySelector('[data-cov-rows]'); output.replaceChildren();
            // V2.625: Branch / Section and Area panels are ranked: Show Top N, one bar/row per branch for many periods.
            const ranked = ['branches', 'areas'].includes(root.dataset.covId) && ['bar', 'horizontal'].includes(state.type);
            const topLimit = state.topN === 'all' || state.topN === 'default' ? 0 : Number(state.topN);
            const limited = ['branches', 'areas'].includes(root.dataset.covId) && ['bar', 'horizontal', 'table'].includes(state.type);
            const display = limited && topLimit > 0 ? shown.slice(0, topLimit) : shown;
            const periodPositions = new Set(series.map(item => item.position).filter(Boolean));
            const collapsePeriods = ranked && !!choice?.comparison && periodPositions.size > 1
                && (state.type === 'horizontal' ? state.rowMode !== 'every'
                    : state.period !== 'quarterly' && (periodPositions.size > 6 || display.length > 12));
            if (company) drawCompanyLegend(shown);
            else if (root.dataset.covId === 'categories') drawCategoryLegend(shown);
            else if (root.dataset.covId === 'business-groups') drawBusinessLegend(shown);
            else if (!collapsePeriods) drawLegend();
            if (!choice?.comparison && series.length > 1) series.forEach(year => {
                if (!model.rows.some(row => valueOf(row, 'records', year) > 0)) output.append(make('p', 'cov-empty', year.label + ': No activity matches the selected filters.'));
            });
            if (shown.length && !(choice?.comparison
                ? shown.some(row => series.some(item => valueOf(row, 'records', item) > 0))
                : model.rows.some(row => row.records > 0))) {
                output.append(make('p', 'cov-empty', snapshot ? 'No audit personnel yet. Add or import employees in Audit Directory.' : 'No records match the selected periods and groups.'));
            }
            if (choice?.empty && !(root.dataset.covId === 'categories' && state.type === 'gauge')) output.append(make('p', 'cov-empty', 'Select at least one period in Graph Options.'));
            else if (!shown.length) output.append(make('p', 'cov-empty', state.selectedGroups?.length===0?(root.dataset.covId === 'categories' ? 'Select a category in Graph Options.' : 'No companies/groups selected. Open Compare companies/groups to select a series.'):'No activity matches the selected filters.'));
            else if (company && choice?.comparison && state.type === 'bar') drawCompanyBars(output, shown);
            else if (root.dataset.covId === 'business-groups' && choice?.comparison && state.type === 'bar') drawGroupBreakdown(output, shown);
            else if(choice?.comparison&&state.type==='line')drawGroupLines(output,shown);
            else if (state.type === 'gauge' && root.dataset.covId === 'categories') drawCategoryGauge(output, shown);
            else if (state.type === 'gauge') drawGauge(output, shown);
            else if (ranked && state.type === 'bar') drawRanking(output, display, collapsePeriods);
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
            else if (state.type === 'table') drawTable(output, limited ? display : shown);
            else if (ranked && collapsePeriods) withCollapsed(display, collapsed => { drawLegend(); drawRows(output, collapsed); });
            else drawRows(output, ranked ? display : shown);
            if(root.dataset.covId==='companies'&&state.type!=='table'&&!choice?.empty)drawPeriodValues(root,allShown);
            root.classList.toggle('cov-company-list',root.dataset.covId==='companies'&&state.type==='horizontal');
            let listHeader=root.querySelector('.cov-list-header');
            if(root.classList.contains('cov-company-list')) {
                if(!listHeader){listHeader=make('div','cov-list-header');root.querySelector('.cov-legend').after(listHeader);}
                listHeader.replaceChildren(make('span','',shown.length+' companies'),make('span','','Performance · '+({total:'Total',percent:'%',both:'Total + %'}[state.display])));
            } else listHeader?.remove();
            panel.querySelectorAll('[data-cov-value-labels]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covValueLabels===state.valueLabels)));
            const labelControls=panel.querySelector('[data-cov-line-controls]');if(labelControls)labelControls.hidden=!['line','bar'].includes(state.type);
            panel.dataset.covValueLabels=state.valueLabels;
            panel.dataset.covPeso=state.peso;
            panel.querySelectorAll('[data-cov-peso-btn]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covPesoBtn===state.peso)));
            panel.dataset.chargesMetric = state.metric; panel.dataset.chargesDisplay = state.display;
            panel.dataset.dashboardSortOrder = state.sort; panel.dataset.covType = state.type;
            // V2.617: the export reads this to draw the same 3D bars.
            panel.dataset.covBar3d = state.type === 'bar' ? state.barStyle : 'flat';
            panel.dataset.covDonut3d = state.type === 'gauge' ? state.donutStyle : 'flat';
            panel.dataset.chargesSortedModel = JSON.stringify(shown);
            if (snapshot) {
                panel.dataset.personnelSnapshot = JSON.stringify({rows:shown.map(r=>({label:r.label,employees:r.records})),settings:state});
                panel.querySelectorAll('[data-cov-sort]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.covSort===state.sort)));
            }
            panel.querySelectorAll('[data-charges-metric]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chargesMetric === state.metric)));
            panel.querySelectorAll('[data-charges-display]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chargesDisplay === state.display)));
            // Only show the color inputs used by SW/Ocampos's current visualization.
            if (root.dataset.covId === 'business-groups') {
                const lineMode = choice?.comparison && state.type === 'line';
                const groupColored = lineMode || (choice?.comparison && state.type === 'bar' && baseSeries.length === 1);
                panel.querySelectorAll('[data-charges-color="positive"], [data-charges-color="records"]')
                    .forEach(input => { input.closest('label').hidden = groupColored || baseSeries.length > 1; });
                panel.querySelectorAll('[data-cov-year-color]')
                    .forEach(input => { input.closest('label').hidden = lineMode || baseSeries.length < 2; });
                panel.querySelectorAll('[data-cov-category-color]')
                    .forEach(input => { input.closest('label').hidden = !groupColored; });
            }
            if (['branches', 'areas'].includes(root.dataset.covId)) {
                const showQuarters = quarterSeriesColors() && !!choice?.comparison;
                const visible = showQuarters ? series.filter(item => item.position) : [];
                const wanted = new Set(visible.map(item => item.id));
                quarterColorHost.querySelectorAll('[data-cov-quarter-color]').forEach(input => {
                    if (!wanted.has(input.dataset.covQuarterColor)) input.closest('label').remove();
                });
                visible.forEach(item => {
                    let input = [...quarterColorHost.querySelectorAll('[data-cov-quarter-color]')]
                        .find(control => control.dataset.covQuarterColor === item.id);
                    if (!input) {
                        const label = make('label', '', item.label + ' bars');
                        input = make('input');
                        input.type = 'color';
                        input.dataset.covQuarterColor = item.id;
                        input.setAttribute('aria-label', item.label + ' bar color');
                        label.append(input);
                        quarterColorHost.append(label);
                    }
                    input.value = quarterColor(item);
                    quarterColorHost.append(input.closest('label'));
                });
                quarterColorHost.hidden = !showQuarters;
                panel.querySelectorAll('[data-cov-year-color]').forEach(input => {
                    input.closest('label').hidden = showQuarters;
                });
                panel.querySelectorAll('[data-charges-color]').forEach(input => {
                    input.closest('label').hidden = showQuarters || baseSeries.length > 1;
                });
            }
            panel.querySelectorAll('[data-charges-color]').forEach(input => { input.value = state.colors[input.dataset.chargesColor]; });
            panel.querySelectorAll('[data-cov-year-color]').forEach(input => { input.value = state.yearColors[input.dataset.covYearColor]; });
            panel.querySelectorAll('[data-cov-category-color]').forEach(input => { input.value = state.categoryColors[input.dataset.covCategoryColor]; });
            select.value = state.type;
            const barStyleSelect = panel.querySelector('[data-cov-bar-style]');
            if (barStyleSelect) { barStyleSelect.value = state.barStyle; const host = barStyleSelect.closest('[data-cov-bar-style-host]'); if (host) host.hidden = state.type !== 'bar'; }
            panel.dataset.covAxisMode = state.axis;
            panel.dataset.covHiMode = state.highlight;
            panel.querySelectorAll('button[data-cov-hi-btn]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.covHiBtn === state.highlight)));
            panel.querySelectorAll('button[data-cov-axis-btn]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.covAxisBtn === state.axis)));
            const axisHost = panel.querySelector('[data-cov-axis-controls]');
            // The Side axis choice sits right under Display.
            const displayControl = panel.querySelector('[data-charges-display]')?.closest('.charges-control');
            if (axisHost && displayControl && displayControl.nextElementSibling !== axisHost) displayControl.after(axisHost);
            const hiHost = panel.querySelector('[data-cov-hi-controls]');
            const hiAfter = axisHost || displayControl;
            if (hiHost && hiAfter && hiAfter.nextElementSibling !== hiHost) hiAfter.after(hiHost);
            if (axisHost) axisHost.hidden = !['bar', 'line'].includes(state.type);
            const topSelect = panel.querySelector('[data-cov-topn]');
            if (topSelect) { topSelect.value = state.topN; const host = topSelect.closest('[data-cov-topn-host]'); if (host) host.hidden = !['bar', 'horizontal', 'table'].includes(state.type); }
            panel.querySelectorAll('[data-cov-rowmode]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.covRowmode === state.rowMode)));
            const rowHost = panel.querySelector('[data-cov-rowmode-host]'); if (rowHost) rowHost.hidden = state.type !== 'horizontal';
            const donutStyleSelect = panel.querySelector('[data-cov-donut-style]');
            if (donutStyleSelect) { donutStyleSelect.value = state.donutStyle; const host = donutStyleSelect.closest('[data-cov-donut-style-host]'); if (host) host.hidden = state.type !== 'gauge'; }
            schedulePlotFit();
            const sort = panel.querySelector('[data-dashboard-sort]'); if (sort) sort.value = state.sort;
            try {
                const context=JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext||'{}');
                const saved={...state, selectedGroups: state.selectedGroups && state.selectedGroups.length ? state.selectedGroups : null};
                if (root.dataset.covId === 'companies') {
                    saved.companyBarDefault = 566;
                    saved.companyComparisonDefault = 575;
                }
                if (root.dataset.covId === 'business-groups') saved.businessBarDefault = 580;
                if (['branches', 'areas'].includes(root.dataset.covId)) saved.standingBarDefault = 625;
                (window.ORDESKPrefs||localStorage).setItem(key,JSON.stringify(saved));
            } catch (_) { /* Optional. */ }
        }
        panel.addEventListener('click', event => {
            const metric = event.target.closest('button[data-charges-metric]'), display = event.target.closest('button[data-charges-display]');
            const periodButton=event.target.closest('button[data-cov-period]');
            const periodAction = event.target.closest('button[data-cov-period-action]');
            if (periodAction) {
                state.selectedPeriods[state.period] = periodAction.dataset.covPeriodAction === 'all' ? null : [];
            } else if(periodButton){state.period=periodButton.dataset.covPeriod;state.periodScope='all';}
            else if(event.target.closest('button[data-cov-data]'))state.trendData=event.target.closest('button[data-cov-data]').dataset.covData;
            else if(event.target.closest('button[data-cov-value-labels]'))state.valueLabels=event.target.closest('button[data-cov-value-labels]').dataset.covValueLabels;
            else if(event.target.closest('button[data-cov-peso-btn]'))state.peso=event.target.closest('button[data-cov-peso-btn]').dataset.covPesoBtn;
            else if(event.target.closest('button[data-cov-hi-btn]'))state.highlight=event.target.closest('button[data-cov-hi-btn]').dataset.covHiBtn==='off'?'off':'on';
            else if(event.target.closest('button[data-cov-axis-btn]'))state.axis=event.target.closest('button[data-cov-axis-btn]').dataset.covAxisBtn==='percent'?'percent':'amount';
            else if(event.target.closest('button[data-cov-rowmode]'))state.rowMode=event.target.closest('button[data-cov-rowmode]').dataset.covRowmode==='every'?'every':'total';
            else if (metric) state.metric = metric.dataset.chargesMetric;
            else if (display) state.display = display.dataset.chargesDisplay;
            else if (snapshot && event.target.closest('[data-cov-sort]')) state.sort = event.target.closest('[data-cov-sort]').dataset.covSort;
            else if (event.target.closest('[data-cov-reset]')) Object.assign(state, {tableSort:null,colFilters:{},highlight:'on',axis:'amount',topN:'default',rowMode:'total',peso:'on',donutStyle:'tilt',barStyle:'extruded',period:model.graphChoices?.defaultPeriod||'monthly',trendData:model.graphChoices?.defaultData||'total',periodScope:'all',selectedPeriods:{monthly:null,quarterly:null},selectedGroups:null,valueLabels:'on',metric: 'amount', display: 'total', sort: 'default', type: panel.dataset.covDefault, colors: {...defaults}, categoryColors: {...categoryDefaults}, yearColors: {...yearDefaults}, quarterColors: {}});
            else if (event.target.closest('[data-charges-reset-colors]')) { state.colors = {...defaults}; state.categoryColors = {...categoryDefaults}; state.yearColors = {...yearDefaults}; state.quarterColors = {}; }
            else return;
            render();
        });
        // V2.630: table header sort and column filters.
        panel.addEventListener('click', event => {
            const sortButton = event.target.closest('[data-cov-pv-sort]');
            const filterButton = event.target.closest('[data-cov-pv-filter]');
            if (sortButton) {
                const key = sortButton.dataset.covPvSort, current = state.tableSort;
                state.tableSort = !current || current.key !== key ? {key, dir: 'desc'} : current.dir === 'desc' ? {key, dir: 'asc'} : null;
                render(); return;
            }
            if (filterButton) { pvOpen = pvOpen === filterButton.dataset.covPvFilter ? null : filterButton.dataset.covPvFilter; render(); return; }
            if (event.target.closest('[data-cov-pv-clear-all]')) { state.tableSort = null; state.colFilters = {}; pvOpen = null; render(); return; }
            if (event.target.closest('[data-cov-pv-clear]')) { if (pvOpen) delete state.colFilters[pvOpen]; render(); return; }
            if (pvOpen && !event.target.closest('[data-cov-pv-menu]')) { pvOpen = null; render(); }
        });
        panel.addEventListener('keydown', event => { if (event.key === 'Escape' && pvOpen) { pvOpen = null; render(); } });
        panel.addEventListener('change', event => {
            const menu = event.target.closest('[data-cov-pv-menu]');
            if (!menu) return;
            const key = menu.dataset.covPvMenu;
            const entry = {active: Boolean(menu.querySelector('[data-cov-pv-active]').checked), min: menu.querySelector('[data-cov-pv-min]').value, top: Number(menu.querySelector('[data-cov-pv-top]').value) || 0};
            const min = entry.min === '' ? '' : Number(entry.min);
            if (entry.active || (min !== '' && isFinite(min)) || entry.top) state.colFilters[key] = {active: entry.active, min: min !== '' && isFinite(min) ? min : '', top: entry.top};
            else delete state.colFilters[key];
            render();
        });
        panel.addEventListener('change', event => {
            if (event.target.matches('input[data-cov-period-select]')) {
                const mode = event.target.dataset.covPeriodSelect;
                state.selectedPeriods[mode] = [...panel.querySelectorAll('input[data-cov-period-select="' + mode + '"]:checked')]
                    .filter(input => !input.disabled).map(input => input.value);
            } else if (event.target.matches('[data-cov-company-select]')) {
                state.selectedGroups = [...root.querySelectorAll('[data-cov-company-select]:checked')].map(input => input.value);
            } else if (event.target.matches('[data-cov-group-select]')) {
                const region = root.dataset.covId === 'categories' ? panel : root;
                state.selectedGroups = [...region.querySelectorAll('[data-cov-group-select]:checked')].map(input => input.value);
            } else if (event.target === select) {
                state.type = select.value;
            } else if (event.target.matches('[data-cov-topn]')) {
                if (['default', '10', '20', '50', 'all'].includes(event.target.value)) state.topN = event.target.value;
            } else if (event.target.matches('[data-cov-donut-style]')) {
                if (DONUT_STYLES[event.target.value]) state.donutStyle = event.target.value;
            } else if (event.target.matches('[data-cov-bar-style]')) {
                if (BAR_DEPTHS[event.target.value] !== undefined) state.barStyle = event.target.value;
            } else return;
            render();
        });
        panel.addEventListener('input', event => {
            if (event.target.matches('[data-charges-color]')) state.colors[event.target.dataset.chargesColor] = event.target.value;
            else if (event.target.matches('[data-cov-year-color]')) state.yearColors[event.target.dataset.covYearColor] = event.target.value;
            else if (event.target.matches('[data-cov-quarter-color]')) state.quarterColors[event.target.dataset.covQuarterColor] = event.target.value;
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
        // V2.672: Download Report asks its hidden copy of this page to draw the chart for part of the data ({years:[id]} for Category Breakdown).
        // {detail: null} puts the chart back. The dashboard itself never sends this, so nothing changes on screen.
        panel.addEventListener('cov:report-settings', event => {
            // Replay a captured snapshot only in the read-only export copy.
            if (new URLSearchParams(location.search).get('ordesk_ro') !== '1') return;
            const incoming = event.detail;
            if (!incoming || typeof incoming !== 'object') return;
            // Hidden tabs may load after the snapshot. Keep the captured data too.
            if (incoming.reportGraph) model.graphChoices = JSON.parse(JSON.stringify(incoming.reportGraph));
            for (const name of Object.keys(state)) {
                if (Object.prototype.hasOwnProperty.call(incoming, name)) state[name] = JSON.parse(JSON.stringify(incoming[name]));
            }
            render();
        });
        panel.addEventListener('cov:report-view', event => {
            reportView = event.detail && typeof event.detail === 'object' ? event.detail : null;
            render();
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
