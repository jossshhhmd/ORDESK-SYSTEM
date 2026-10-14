/* V2.584: Company KPI Cards with interactive Graph Options.
   Presentation only: every value comes from the server payload built from the
   same filtered Company Performance rows. */
(function () {
    'use strict';

    const root = document.getElementById('company-kpis');
    if (!root) return;
    let data;
    try { data = JSON.parse(root.getAttribute('data-ccs') || '{}'); } catch (error) { return; }
    const companies = Array.isArray(data.companies) ? data.companies : [];
    const years = Array.isArray(data.years) ? data.years : [];
    const multiYear = years.length > 1;
    // V2.635: years can be shown in any order; the change always compares the newest year with the one before it.
    const byNewest = years.slice().sort((a, b) => b - a), newestYear = byNewest[0], previousYear = byNewest[1];
    const PALETTE = ['#d95b66', '#8054cc', '#d49c22', '#3b70d9', '#168a86', '#a34e94', '#bd6526', '#257b80', '#78851a', '#b4485f', '#577342', '#794f31', '#8197b5'];
    const YEAR_COLORS = ['#3b70d9', '#d49c22', '#168a86', '#8054cc', '#bb557a', '#78851a'];
    const CATEGORY_COLORS = {EMPLOYEE: '#3b70d9', LOST_PRODUCT: '#d95b66', SR: '#8054cc', ACCOUNTABILITY: '#d49c22', SERVICES: '#168a86', OTHER_CHARGES: '#8197b5'};
    const STORE_KEY = 'ordesk.companyKpiCards.v1';
    const GRAPH_KEY = 'ordesk.companyKpiCards.graph.v1';
    const MAX_COMPARE = 4;
    const SORTS = [
        ['amount_desc', 'Highest amount'], ['amount_asc', 'Lowest amount'], ['records_desc', 'Most records'], ['name_asc', 'Company A–Z']
    ].concat(multiYear ? [['change_desc', 'Biggest increase'], ['change_asc', 'Biggest decrease']] : []);

    const el = {
        grid: root.querySelector('[data-ccs-grid]'),
        detail: root.querySelector('[data-ccs-detail]'),
        toolbar: root.querySelector('[data-ccs-toolbar]'),
        exportButton: root.querySelector('[data-ccs-export]')
    };

    /* ---------- formatting ---------- */
    // V2.620: Peso sign ON/OFF, shared with the Overview KPI strip through one browser preference.
    const PESO_KEY = 'ordesk.kpiPeso.v1';
    let pesoOn = true;
    try { pesoOn = localStorage.getItem(PESO_KEY) !== 'off'; } catch (error) { /* default ON */ }
    const pesoSign = () => pesoOn ? '₱' : '';
    const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
    const money = value => (value < 0 ? '-' : '') + pesoSign() + Math.abs(Number(value) || 0).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const int = value => (Number(value) || 0).toLocaleString('en-PH');
    const pct = value => (value == null || !isFinite(value)) ? '—' : value.toFixed(1) + '%';
    function compact(value) {
        // V2.634: peso sign OFF also writes the figures in full (no K / M).
        if (!pesoOn) return (value < 0 ? '-' : '') + Math.round(Math.abs(Number(value) || 0)).toLocaleString('en-PH');
        const abs = Math.abs(Number(value) || 0), sign = value < 0 ? '-' : '';
        if (abs >= 1e9) return sign + pesoSign() + (abs / 1e9).toFixed(1) + 'B';
        if (abs >= 1e6) return sign + pesoSign() + (abs / 1e6).toFixed(1) + 'M';
        if (abs >= 1e3) return sign + pesoSign() + (abs / 1e3).toFixed(1) + 'K';
        return sign + pesoSign() + Math.round(abs);
    }
    const sum = list => list.reduce((total, value) => total + (Number(value) || 0), 0);

    /* ---------- derived values ---------- */
    const absTotal = sum(companies.map(company => Math.abs(company.amount)));
    const recordTotal = sum(companies.map(company => company.records));
    companies.forEach((company, index) => {
        company.rank = index + 1;
        company.accent = PALETTE[index % PALETTE.length];
        company.active = company.records > 0 || Math.abs(company.amount) > 0.004;
        company.share = absTotal > 0 ? company.amount / absTotal * 100 : 0;
        company.recordShare = recordTotal > 0 ? company.records / recordTotal * 100 : 0;
        company.average = company.records > 0 ? company.amount / company.records : 0;
        company.change = null;
        if (multiYear) {
            const current = company.years[newestYear].amount, previous = company.years[previousYear].amount;
            company.change = {amount: current - previous, percent: Math.abs(previous) > 0.000001 ? (current - previous) / Math.abs(previous) * 100 : null};
        }
    });

    /* ---------- state ---------- */
    const state = {query: '', show: 'all', sort: 'amount_desc', period: data.defaultPeriod === 'quarterly' ? 'quarterly' : 'monthly', selected: null, allBranches: false, optionsOpen: false};
    const defaultGraph = () => ({grp: 'period', type: 'bar', met: 'amt', disp: 'tot', cmp: 'none', stack: 'off', lab: 'on', sort: 'hi', top: 0,
        per: {monthly: null, quarterly: null}, co: [], col: [null, null, null, null]});
    let g = defaultGraph();
    try {
        const saved = JSON.parse(localStorage.getItem(STORE_KEY) || '{}');
        if (['all', 'active', 'zero'].includes(saved.show)) state.show = saved.show;
        if (SORTS.some(item => item[0] === saved.sort)) state.sort = saved.sort;
        if (['monthly', 'quarterly'].includes(saved.period)) state.period = saved.period;
    } catch (error) { /* storage unavailable: defaults */ }
    try {
        const saved = JSON.parse(localStorage.getItem(GRAPH_KEY) || '{}');
        const pick = (key, allowed) => { if (allowed.includes(saved[key])) g[key] = saved[key]; };
        pick('grp', ['period', 'category', 'branch', 'year']); pick('type', ['bar', 'line', 'area', 'table']);
        pick('met', ['amt', 'rec']); pick('disp', ['tot', 'pct', 'both']); pick('cmp', ['none', 'co']);
        pick('stack', ['on', 'off']); pick('lab', ['on', 'off']); pick('sort', ['hi', 'lo']);
        if ([0, 5, 10].includes(saved.top)) g.top = saved.top;
        ['monthly', 'quarterly'].forEach(kind => {
            if (saved.per && Array.isArray(saved.per[kind])) g.per[kind] = saved.per[kind].filter(Number.isInteger);
        });
        if (Array.isArray(saved.col)) g.col = [0, 1, 2, 3].map(index => /^#[0-9a-f]{6}$/i.test(saved.col[index] || '') ? saved.col[index] : null);
    } catch (error) { /* storage unavailable: defaults */ }
    if (g.grp === 'year' && !multiYear) g.grp = 'period';
    function persist() {
        try { localStorage.setItem(STORE_KEY, JSON.stringify({show: state.show, sort: state.sort, period: state.period})); } catch (error) { /* ignore */ }
    }
    function persistGraph() {
        try { localStorage.setItem(GRAPH_KEY, JSON.stringify({grp: g.grp, type: g.type, met: g.met, disp: g.disp, cmp: g.cmp, stack: g.stack, lab: g.lab, sort: g.sort, top: g.top, per: g.per, col: g.col})); } catch (error) { /* ignore */ }
    }

    /* ---------- period + bucket helpers ---------- */
    const periodNames = () => (data.periods && data.periods[state.period]) || [];
    const periodWord = () => state.period === 'monthly' ? 'months' : 'quarters';
    function selectedIdx() {
        const all = periodNames().map((name, index) => index);
        const chosen = g.per[state.period];
        return chosen ? all.filter(index => chosen.includes(index)) : all;
    }
    function bucketArray(bucket, year) {
        const key = state.period + (g.met === 'rec' ? 'Records' : '');
        return (bucket[key] || {})[year] || [];
    }
    function sumIdx(bucket, yearList, idx) {
        let total = 0;
        yearList.forEach(year => { const values = bucketArray(bucket, year); idx.forEach(index => { total += Number(values[index]) || 0; }); });
        return total;
    }
    const fmtValue = value => g.met === 'rec' ? int(Math.round(value)) : money(value);
    const fmtShort = value => g.met === 'rec' ? int(Math.round(value)) : compact(value);
    // V2.637: a year keeps its colour (newest = first colour) whatever order the years are shown in; saved colours are stored by that rank.
    const rankAt = index => (multiYear ? byNewest.indexOf(years[index]) : index);
    const colorByRank = (rank, company) => g.col[rank] || (multiYear ? YEAR_COLORS[rank % YEAR_COLORS.length] : company.accent);
    const seriesColor = (index, company) => colorByRank(rankAt(index), company);
    function peakPeriod(company) {
        const names = periodNames();
        const values = names.map((label, index) => sum(years.map(year => ((company[state.period] || {})[year] || [])[index])));
        let best = -1;
        values.forEach((value, index) => { if (Math.abs(value) > 0.004 && (best < 0 || value > values[best])) best = index; });
        return best < 0 ? null : {label: names[best], amount: values[best]};
    }
    const selectedCompany = () => companies.find(item => item.name === state.selected) || null;
    const compareList = () => g.cmp === 'co' ? g.co.map(name => companies.find(item => item.name === name)).filter(Boolean) : [];
    const effectiveType = () => g.grp === 'period' ? g.type : (g.type === 'table' ? 'table' : 'bar');
    const stackOn = () => g.grp === 'period' && g.stack === 'on' && effectiveType() === 'bar' && !compareList().length;

    function visibleCompanies() {
        const query = state.query.trim().toLowerCase();
        const list = companies.filter(company => {
            if (state.show === 'active' && !company.active) return false;
            if (state.show === 'zero' && company.active) return false;
            return !query || company.name.toLowerCase().includes(query);
        });
        const byName = (a, b) => a.name.localeCompare(b.name, undefined, {numeric: true, sensitivity: 'base'});
        const changeValue = company => company.change ? company.change.amount : 0;
        const sorters = {
            amount_desc: (a, b) => (b.amount - a.amount) || (b.records - a.records) || byName(a, b),
            amount_asc: (a, b) => (a.amount - b.amount) || (a.records - b.records) || byName(a, b),
            records_desc: (a, b) => (b.records - a.records) || (b.amount - a.amount) || byName(a, b),
            name_asc: byName,
            change_desc: (a, b) => (changeValue(b) - changeValue(a)) || byName(a, b),
            change_asc: (a, b) => (changeValue(a) - changeValue(b)) || byName(a, b)
        };
        return list.sort(sorters[state.sort] || sorters.amount_desc);
    }

    /* ---------- card sparkline ---------- */
    function scale(values, top, bottom) {
        const min = Math.min(0, ...values), max = Math.max(0, ...values);
        const range = (max - min) || 1;
        return value => bottom - ((value - min) / range) * (bottom - top);
    }
    function sparkline(company) {
        const names = periodNames();
        if (!names.length) return '';
        const W = 200, H = 34, pad = 2;
        const series = years.map(year => ((company[state.period] || {})[year] || []).map(Number));
        const y = scale([].concat(...series), pad, H - pad);
        const step = (W - pad * 2) / names.length;
        let body = '';
        if (!multiYear) {
            const bar = Math.max(2, step * 0.62);
            series[0].forEach((value, index) => {
                const x = pad + step * index + (step - bar) / 2, top = Math.min(y(value), y(0)), height = Math.max(1, Math.abs(y(value) - y(0)));
                body += '<rect x="' + x.toFixed(1) + '" y="' + top.toFixed(1) + '" width="' + bar.toFixed(1) + '" height="' + height.toFixed(1) + '" rx="1" fill="' + (value < 0 ? '#c65054' : company.accent) + '"><title>' + esc(names[index] + ' · ' + money(value)) + '</title></rect>';
            });
        } else {
            series.forEach((values, yearIndex) => {
                const points = values.map((value, index) => (pad + step * index + step / 2).toFixed(1) + ',' + y(value).toFixed(1)).join(' ');
                body += '<polyline points="' + points + '" fill="none" stroke="' + YEAR_COLORS[rankAt(yearIndex) % YEAR_COLORS.length] + '" stroke-width="1.6" stroke-linejoin="round" vector-effect="non-scaling-stroke"' + (yearIndex ? ' stroke-dasharray="4 3"' : '') + '><title>' + esc(years[yearIndex]) + '</title></polyline>';
            });
        }
        return '<svg class="ccs-spark" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img" aria-label="' + esc(company.name + ' trend') + '">' + body + '</svg>';
    }
    function changeChip(change) {
        if (!change) return '';
        const direction = change.amount > 0.004 ? 'up' : change.amount < -0.004 ? 'down' : 'flat';
        const arrow = direction === 'up' ? '▲' : direction === 'down' ? '▼' : '■';
        const text = change.percent == null ? 'New' : (change.percent > 0 ? '+' : '') + change.percent.toFixed(1) + '%';
        return '<span class="ccs-change ccs-change-' + direction + '" title="' + esc(newestYear + ' vs ' + previousYear + ': ' + (change.amount > 0 ? '+' : '') + money(change.amount)) + '">' + arrow + ' ' + esc(text) + '</span>';
    }

    /* ---------- graph model ---------- */
    function buildModel(company) {
        const names = periodNames(), idx = selectedIdx();
        if (g.grp === 'period') {
            const labels = idx.map(index => names[index]);
            const others = compareList();
            if (others.length) {
                return {labels, companyCompare: true, series: [company].concat(others).map((item, position) => ({
                    name: item.name, color: position === 0 ? seriesColor(0, company) : item.accent, values: idx.map(index => sumIdx(item, years, [index]))}))};
            }
            if (stackOn()) {
                return {labels, stacked: true, series: company.categories.map(category => ({
                    name: category.label, color: CATEGORY_COLORS[category.key] || '#63758e', values: idx.map(index => sumIdx(category, years, [index]))}))};
            }
            return {labels, series: years.map((year, position) => ({name: String(year), color: seriesColor(position, company), values: idx.map(index => sumIdx(company, [year], [index]))}))};
        }
        let rows;
        if (g.grp === 'category') rows = company.categories.map(item => ({label: item.label, color: CATEGORY_COLORS[item.key] || '#63758e', value: sumIdx(item, years, idx)}));
        else if (g.grp === 'branch') rows = company.branches.map(item => ({label: item.label, color: seriesColor(0, company), value: sumIdx(item, years, idx)}));
        else rows = years.slice().reverse().map(year => ({label: String(year), color: seriesColor(years.indexOf(year), company), value: sumIdx(company, [year], idx)}));
        if (g.grp !== 'year') {
            rows.sort((a, b) => g.sort === 'hi' ? b.value - a.value : a.value - b.value);
            if (g.top > 0) rows = rows.slice(0, g.top);
        }
        return {flat: true, labels: rows.map(row => row.label), colors: rows.map(row => row.color),
            series: [{name: g.met === 'rec' ? 'Records' : 'Amount', color: seriesColor(0, company), values: rows.map(row => row.value)}]};
    }
    const groupLabel = () => ({period: state.period === 'monthly' ? 'Month' : 'Quarter', category: 'Category', branch: 'Branch / Section', year: 'Year'})[g.grp];
    function labelParts(value, base) {
        const share = base > 0 ? Math.abs(value) / base * 100 : 0;
        if (g.disp === 'pct') return [share.toFixed(1) + '%'];
        if (g.disp === 'both') return [fmtShort(value), share.toFixed(0) + '%'];
        return [fmtShort(value)];
    }
    function labelText(x, yPos, value, base, below) {
        const parts = labelParts(value, base);
        const step = 11;
        return parts.map((text, index) => {
            const offset = below ? (index + 1) * step : -((parts.length - 1 - index) * step + 5);
            return '<text x="' + x.toFixed(1) + '" y="' + (yPos + offset).toFixed(1) + '" text-anchor="middle" class="ccs-bar-value">' + esc(text) + '</text>';
        }).join('');
    }
    function chartSvg(model) {
        const n = model.labels.length;
        if (!n) return '<div class="ccs-empty">No ' + periodWord() + ' selected. Use All or Reset in Graph Options.</div>';
        const type = (model.flat || model.stacked) ? 'bar' : effectiveType();
        const W = 560, H = 220, left = 52, right = 8, top = 22, bottom = 190;
        let min = 0, max = 0;
        if (model.stacked) {
            model.labels.forEach((label, index) => {
                let positive = 0, negative = 0;
                model.series.forEach(item => { const value = item.values[index]; if (value >= 0) positive += value; else negative += value; });
                max = Math.max(max, positive); min = Math.min(min, negative);
            });
        } else model.series.forEach(item => item.values.forEach(value => { max = Math.max(max, value); min = Math.min(min, value); }));
        const range = (max - min) || 1, y = value => bottom - ((value - min) / range) * (bottom - top);
        const group = (W - left - right) / n;
        const count = model.stacked ? 1 : model.series.length;
        const showLabels = g.lab === 'on' && n * count <= 16;
        const grand = model.stacked ? sum(model.series.map(item => sum(item.values.map(Math.abs)))) : 0;
        let body = '';
        for (let tick = 0; tick <= 4; tick++) {
            const value = min + (max - min) * tick / 4, ty = y(value);
            body += '<line x1="' + left + '" x2="' + (W - right) + '" y1="' + ty.toFixed(1) + '" y2="' + ty.toFixed(1) + '" class="ccs-grid-line"/>';
            body += '<text x="' + (left - 6) + '" y="' + (ty + 3).toFixed(1) + '" text-anchor="end" class="ccs-axis">' + esc(fmtShort(value)) + '</text>';
        }
        body += '<line x1="' + left + '" x2="' + (W - right) + '" y1="' + y(0).toFixed(1) + '" y2="' + y(0).toFixed(1) + '" class="ccs-zero-line"/>';
        if (type === 'line' || type === 'area') {
            model.series.forEach((item, position) => {
                const points = item.values.map((value, index) => [left + group * index + group / 2, y(value)]);
                if (type === 'area') body += '<polygon points="' + points[0][0].toFixed(1) + ',' + y(0).toFixed(1) + ' ' + points.map(p => p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' ') + ' ' + points[points.length - 1][0].toFixed(1) + ',' + y(0).toFixed(1) + '" fill="' + item.color + '" opacity=".14"/>';
                const dashed = multiYear && !model.companyCompare && position > 0;
                body += '<polyline points="' + points.map(p => p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' ') + '" fill="none" stroke="' + item.color + '" stroke-width="2" stroke-linejoin="round"' + (dashed ? ' stroke-dasharray="5 4"' : '') + '/>';
                const base = sum(item.values.map(Math.abs));
                points.forEach((point, index) => {
                    body += '<circle cx="' + point[0].toFixed(1) + '" cy="' + point[1].toFixed(1) + '" r="3" fill="' + item.color + '"><title>' + esc(item.name + ' · ' + model.labels[index] + ' · ' + fmtValue(item.values[index])) + '</title></circle>';
                    if (showLabels) body += labelText(point[0], point[1], item.values[index], base, item.values[index] < 0);
                });
            });
        } else {
            const bar = Math.max(4, Math.min(34, group * 0.74 / count));
            model.labels.forEach((label, index) => {
                const start = left + group * index + (group - bar * count) / 2;
                if (model.stacked) {
                    let positive = 0, negative = 0;
                    model.series.forEach(item => {
                        const value = item.values[index];
                        const from = value >= 0 ? positive : negative, to = from + value;
                        if (value >= 0) positive = to; else negative = to;
                        body += '<rect x="' + start.toFixed(1) + '" y="' + Math.min(y(from), y(to)).toFixed(1) + '" width="' + (bar - 1).toFixed(1) + '" height="' + Math.max(.5, Math.abs(y(from) - y(to))).toFixed(1) + '" fill="' + item.color + '"><title>' + esc(label + ' · ' + item.name + ' · ' + fmtValue(value)) + '</title></rect>';
                    });
                    if (showLabels) body += labelText(start + bar / 2, y(positive), positive + negative, grand, false);
                } else {
                    model.series.forEach((item, position) => {
                        const value = item.values[index], x = start + bar * position;
                        const fill = model.flat ? model.colors[index] : (value < 0 ? '#c65054' : item.color);
                        body += '<rect x="' + x.toFixed(1) + '" y="' + Math.min(y(value), y(0)).toFixed(1) + '" width="' + (bar - 1).toFixed(1) + '" height="' + Math.max(.8, Math.abs(y(value) - y(0))).toFixed(1) + '" rx="2" fill="' + fill + '"><title>' + esc((model.flat ? '' : item.name + ' · ') + label + ' · ' + fmtValue(value)) + '</title></rect>';
                        if (showLabels) body += labelText(x + (bar - 1) / 2, value < 0 ? y(value) : y(value), value, sum(item.values.map(Math.abs)), value < 0);
                    });
                }
            });
        }
        model.labels.forEach((label, index) => {
            const shown = n > 8 && label.length > 7 ? label.slice(0, 7) + '…' : label;
            body += '<text x="' + (left + group * index + group / 2).toFixed(1) + '" y="' + (bottom + 18) + '" text-anchor="middle" class="ccs-axis ccs-axis-x"><title>' + esc(label) + '</title>' + esc(shown) + '</text>';
        });
        return '<svg class="ccs-period-chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + esc(groupLabel() + ' chart') + '">' + body + '</svg>';
    }
    function rankedBars(model) {
        const item = model.series[0];
        const base = sum(item.values.map(Math.abs)) || 1;
        return '<div class="ccs-ranked">' + model.labels.map((label, index) => hbar(label, fmtValue(item.values[index]), item.values[index], Math.abs(item.values[index]) / base * 100, model.colors[index])).join('') + '</div>';
    }
    function tableHtml(model) {
        const single = model.series.length === 1;
        const base = single ? sum(model.series[0].values.map(Math.abs)) : 0;
        let html = '<div class="ccs-table-wrap"><table class="ccs-table"><thead><tr><th scope="col">' + esc(groupLabel()) + '</th>' +
            model.series.map(item => '<th scope="col" class="num">' + esc(item.name) + '</th>').join('') + (single ? '<th scope="col" class="num">Share</th>' : '') + '</tr></thead><tbody>';
        model.labels.forEach((label, index) => {
            html += '<tr><th scope="row">' + esc(label) + '</th>' + model.series.map(item => '<td class="num' + (!item.values[index] ? ' is-zero' : '') + '">' + esc(fmtValue(item.values[index])) + '</td>').join('') +
                (single ? '<td class="num">' + esc(pct(base > 0 ? Math.abs(model.series[0].values[index]) / base * 100 : 0)) + '</td>' : '') + '</tr>';
        });
        return html + '</tbody><tfoot><tr><th scope="row">Total</th>' + model.series.map(item => '<td class="num">' + esc(fmtValue(sum(item.values))) + '</td>').join('') + (single ? '<td class="num">100%</td>' : '') + '</tr></tfoot></table></div>';
    }
    function hbar(label, text, value, share, color) {
        return '<div class="ccs-hbar"><div><span title="' + esc(label) + '">' + esc(label) + '</span><b>' + esc(text) + '</b></div>' +
            '<div class="ccs-hbar-track"><span style="width:' + Math.max(value ? 1 : 0, Math.min(100, share)).toFixed(2) + '%;background:' + (value < 0 ? '#c65054' : color) + '"></span></div>' +
            '<small>' + esc(pct(share) + ' share') + '</small></div>';
    }

    /* ---------- detail panel ---------- */
    function seg(key, options) {
        return '<div class="ccs-segment" role="group" aria-label="' + esc(key) + '">' + options.map(option =>
            '<button type="button" data-g="' + key + '" data-v="' + option[0] + '" aria-pressed="false">' + esc(option[1]) + '</button>').join('') + '</div>';
    }
    function optionsHtml(company) {
        const names = periodNames();
        const others = companies.filter(item => item !== company);
        const colorRows = (multiYear ? years.slice(0, 4).map((year, index) => [rankAt(index), String(year)]) : [[0, 'Main color']])
            .map(item => '<label>' + esc(item[1]) + '<input type="color" data-g-col="' + item[0] + '" value="' + colorByRank(item[0], company) + '"></label>').join('');
        return '<div class="ccs-pop" id="ccsPop" role="dialog" aria-label="Graph options">' +
            '<div class="ccs-opt-row"><span>Display</span>' + seg('disp', [['tot', 'Total'], ['pct', '%'], ['both', 'Total + %']]) + '</div>' +
            '<div class="ccs-opt-row"><span>' + esc(state.period === 'monthly' ? 'Months' : 'Quarters') + '</span>' +
              '<div class="ccs-mini"><button type="button" data-g-per="all">All</button><button type="button" data-g-per="clear">Clear</button><button type="button" data-g-per="reset">Reset</button></div>' +
              '<div class="ccs-chk">' + names.map((name, index) => '<label><input type="checkbox" data-g-per-i="' + index + '">' + esc(name) + '</label>').join('') + '</div></div>' +
            '<div class="ccs-opt-row" data-g-row="cmp"><span>Compare with</span>' + seg('cmp', [['none', multiYear ? 'Selected years' : 'None'], ['co', 'Other companies']]) +
              '<div class="ccs-chk ccs-co" data-g-co-list>' + others.map(item => '<label><input type="checkbox" data-g-co="' + esc(item.name) + '">' + esc(item.name) + '</label>').join('') + '</div>' +
              '<small class="ccs-opt-note" data-g-co-note>Pick up to ' + MAX_COMPARE + ' companies. Selected years are combined.</small></div>' +
            '<div class="ccs-opt-row" data-g-row="stack"><span>Stack by category</span>' + seg('stack', [['off', 'Off'], ['on', 'On']]) + '</div>' +
            '<div class="ccs-opt-row"><span>Value labels</span>' + seg('lab', [['on', 'On'], ['off', 'Off']]) + '</div>' +
            '<div class="ccs-opt-row" data-g-row="sort"><span>Sort and limit</span>' + seg('sort', [['hi', 'Highest'], ['lo', 'Lowest']]) + ' ' + seg('top', [['5', 'Top 5'], ['10', 'Top 10'], ['0', 'All']]) + '</div>' +
            '<div class="ccs-opt-row"><span>Colors</span><div class="ccs-sw">' + colorRows + '</div></div>' +
            '<div class="ccs-opt-foot"><button type="button" class="ccs-btn" data-g-reset>Reset graph</button><button type="button" class="ccs-btn" data-g-toggle>Done</button></div></div>';
    }
    function renderDetail() {
        const company = selectedCompany();
        if (!company) { el.detail.hidden = true; el.detail.innerHTML = ''; state.optionsOpen = false; return; }
        const list = visibleCompanies();
        const position = list.indexOf(company);
        const peak = peakPeriod(company);
        const recordsLink = data.recordsUrl ? '<a class="ccs-btn" href="' + esc(data.recordsUrl + '&company=' + encodeURIComponent(company.name)) + '" target="_blank" rel="noopener">Open Records</a>' : '';
        const kpis = [
            ['Amount', money(company.amount), pct(company.share) + ' of combined'],
            ['Records', int(company.records), pct(company.recordShare) + ' of records'],
            ['Avg per record', money(company.average), int(company.branches.length) + ' branches'],
            ['Peak ' + (state.period === 'monthly' ? 'month' : 'quarter'), peak ? peak.label : '—', peak ? money(peak.amount) : 'No positive period']
        ];
        if (multiYear) years.forEach(year => kpis.push([year, money(company.years[year].amount), int(company.years[year].records) + ' records']));
        el.detail.style.setProperty('--ccs-accent', company.accent);
        el.detail.innerHTML =
            '<div class="ccs-detail-head"><div class="ccs-detail-title"><i class="ccs-dot"></i><h3>#' + company.rank + ' ' + esc(company.name) + '</h3>' + (multiYear ? changeChip(company.change) : '') + '</div>' +
              '<div class="ccs-detail-actions">' +
                '<button type="button" class="ccs-btn" data-ccs-step="-1" aria-label="Previous company"' + (position <= 0 ? ' disabled' : '') + '>‹</button>' +
                '<span>' + (position >= 0 ? (position + 1) + ' of ' + list.length : '') + '</span>' +
                '<button type="button" class="ccs-btn" data-ccs-step="1" aria-label="Next company"' + (position < 0 || position >= list.length - 1 ? ' disabled' : '') + '>›</button>' +
                recordsLink +
                '<button type="button" class="ccs-btn" data-ccs-export-graph title="Download the graph data as CSV">Export graph</button>' +
                '<button type="button" class="ccs-btn" data-ccs-close aria-label="Close company details">✕</button>' +
              '</div></div>' +
            '<div class="ccs-detail-kpis">' + kpis.map(item => '<div><span>' + esc(item[0]) + '</span><b>' + esc(item[1]) + '</b><small>' + esc(item[2]) + '</small></div>').join('') + '</div>' +
            '<div class="ccs-detail-body">' +
              '<section class="ccs-graph">' +
                '<div class="ccs-graph-bar">' +
                  '<div class="ccs-quick">' +
                    '<div class="ccs-field"><span>Group by</span>' + seg('grp', [['period', state.period === 'monthly' ? 'Month' : 'Quarter'], ['category', 'Category'], ['branch', 'Branch']].concat(multiYear ? [['year', 'Year']] : [])) + '</div>' +
                    '<div class="ccs-field"><span>Chart</span>' + seg('type', [['bar', 'Bar'], ['line', 'Line'], ['area', 'Area'], ['table', 'Table']]) + '</div>' +
                    '<div class="ccs-field"><span>Metric</span>' + seg('met', [['amt', 'Amount'], ['rec', 'Records']]) + '</div>' +
                  '</div>' +
                  '<div class="ccs-opt"><button type="button" class="ccs-btn" data-g-toggle aria-haspopup="dialog" aria-controls="ccsPop" aria-expanded="false">Graph Options</button>' + optionsHtml(company) + '</div>' +
                '</div>' +
                '<div class="ccs-graph-sub" data-ccs-sub></div>' +
                '<div data-ccs-chart></div><div class="ccs-glegend" data-ccs-glegend></div><p class="ccs-hint" data-ccs-ghint></p>' +
              '</section>' +
              '<section class="ccs-side" data-ccs-side></section>' +
            '</div>';
        el.detail.hidden = false;
        syncGraph();
        renderGraph();
    }
    function syncGraph() {
        const company = selectedCompany();
        if (!company || el.detail.hidden) return;
        const type = effectiveType();
        el.detail.querySelectorAll('[data-g]').forEach(button => {
            const key = button.getAttribute('data-g'), value = button.getAttribute('data-v');
            const current = key === 'type' ? type : g[key];
            button.setAttribute('aria-pressed', String(String(current) === value));
            if (key === 'type') button.disabled = g.grp !== 'period' && (value === 'line' || value === 'area');
        });
        const setRow = (name, visible) => { const row = el.detail.querySelector('[data-g-row="' + name + '"]'); if (row) row.hidden = !visible; };
        setRow('cmp', g.grp === 'period');
        setRow('stack', g.grp === 'period' && type === 'bar' && !compareList().length);
        setRow('sort', g.grp === 'category' || g.grp === 'branch');
        const co = el.detail.querySelector('[data-g-co-list]');
        if (co) co.hidden = g.cmp !== 'co';
        const note = el.detail.querySelector('[data-g-co-note]');
        if (note) note.hidden = g.cmp !== 'co';
        const chosen = selectedIdx();
        el.detail.querySelectorAll('[data-g-per-i]').forEach(box => { box.checked = chosen.includes(Number(box.getAttribute('data-g-per-i'))); });
        el.detail.querySelectorAll('[data-g-co]').forEach(box => { box.checked = g.co.includes(box.getAttribute('data-g-co')); });
        el.detail.querySelectorAll('[data-g-col]').forEach(input => { input.value = colorByRank(Number(input.getAttribute('data-g-col')), company); });
        const pop = el.detail.querySelector('#ccsPop'), toggle = el.detail.querySelector('.ccs-opt [data-g-toggle]');
        if (pop) pop.classList.toggle('is-open', state.optionsOpen);
        if (toggle) toggle.setAttribute('aria-expanded', String(state.optionsOpen));
    }
    function renderGraph() {
        const company = selectedCompany();
        if (!company) return;
        const model = buildModel(company);
        const idx = selectedIdx(), total = periodNames().length;
        const chartHost = el.detail.querySelector('[data-ccs-chart]');
        let chart;
        if (effectiveType() === 'table') chart = tableHtml(model);
        else if (model.flat && model.labels.length > 8) chart = rankedBars(model);
        else chart = chartSvg(model);
        chartHost.innerHTML = chart;
        const heading = (g.met === 'rec' ? 'Records' : 'Amount') + ' by ' + groupLabel().toLowerCase() + (model.stacked ? ' · stacked by category' : '');
        const yearText = multiYear ? (model.companyCompare || model.stacked || (g.grp !== 'period' && g.grp !== 'year') ? ' · selected years combined' : (g.grp === 'year' ? '' : ' · ' + years.join(' vs '))) : '';
        el.detail.querySelector('[data-ccs-sub]').innerHTML = '<b>' + esc(heading) + '</b><span>' + esc('Showing ' + idx.length + ' of ' + total + ' ' + periodWord() + yearText) + '</span>';
        const legend = model.flat ? [] : model.series.map(item => [item.name, item.color]);
        el.detail.querySelector('[data-ccs-glegend]').innerHTML = legend.map(item => '<span><i style="background:' + item[1] + '"></i>' + esc(item[0]) + '</span>').join('');
        let hint = 'Hover a bar or point for the exact value.';
        if (g.cmp === 'co' && g.grp === 'period' && !compareList().length) hint = 'Choose companies in Graph Options to compare.';
        else if (g.lab === 'on' && effectiveType() !== 'table' && !(model.flat && model.labels.length > 8) && model.labels.length * (model.stacked ? 1 : model.series.length) > 16) hint = 'Value labels are hidden when the chart is crowded. Hover for exact values, or narrow the periods.';
        else if (!idx.length) hint = '';
        el.detail.querySelector('[data-ccs-ghint]').textContent = hint;
        renderSide(company, idx);
    }
    function renderSide(company, idx) {
        const side = el.detail.querySelector('[data-ccs-side]');
        const rows = items => items.map(item => ({label: item.label, color: item.color, value: sumIdx(item, years, idx)})).sort((a, b) => b.value - a.value);
        const block = (title, list, extra) => {
            const base = sum(list.map(row => Math.abs(row.value))) || 1;
            return '<h4' + (extra ? ' class="ccs-gap"' : '') + '>' + title + '</h4>' + (list.length ? list.map(row => hbar(row.label, fmtValue(row.value), row.value, Math.abs(row.value) / base * 100, row.color)).join('') : '<div class="ccs-empty">No activity.</div>');
        };
        const categories = rows(company.categories.map(item => ({label: item.label, color: CATEGORY_COLORS[item.key] || '#63758e', monthly: item.monthly, quarterly: item.quarterly, monthlyRecords: item.monthlyRecords, quarterlyRecords: item.quarterlyRecords})));
        const branchRows = rows(company.branches.map(item => ({label: item.label, color: company.accent, monthly: item.monthly, quarterly: item.quarterly, monthlyRecords: item.monthlyRecords, quarterlyRecords: item.quarterlyRecords})));
        const branches = state.allBranches ? branchRows : branchRows.slice(0, 8);
        side.innerHTML = block('Category breakdown', categories, false) +
            '<h4 class="ccs-gap">Branch / Section <small>' + esc(int(branchRows.length)) + '</small></h4>' +
            (branchRows.length ? branches.map(row => hbar(row.label, fmtValue(row.value), row.value, Math.abs(row.value) / (sum(branchRows.map(item => Math.abs(item.value))) || 1) * 100, row.color)).join('') +
                (branchRows.length > 8 ? '<button type="button" class="ccs-link" data-ccs-branches>' + (state.allBranches ? 'Show top 8 only' : 'Show all ' + int(branchRows.length) + ' branches') + '</button>' : '') : '<div class="ccs-empty">No activity.</div>') +
            '<small class="ccs-side-note">Follows the Metric and ' + esc(periodWord()) + ' selected for the graph.</small>';
    }

    /* ---------- toolbar ---------- */
    function segmented(key, label, options) {
        return '<div class="ccs-segment" role="group" aria-label="' + esc(label) + '">' +
            options.map(option => '<button type="button" data-ccs-' + key + '="' + option[0] + '" aria-pressed="false">' + esc(option[1]) + '</button>').join('') + '</div>';
    }
    el.toolbar.innerHTML =
        '<input type="search" class="ccs-search" placeholder="Search company" aria-label="Search company" data-ccs-search>' +
        '<select class="ccs-select" aria-label="Sort companies" data-ccs-sort>' + SORTS.map(item => '<option value="' + item[0] + '">' + esc(item[1]) + '</option>').join('') + '</select>' +
        segmented('show', 'Show companies', [['all', 'All'], ['active', 'With activity'], ['zero', 'No activity']]) +
        segmented('period', 'Trend period', [['monthly', 'Monthly'], ['quarterly', 'Quarterly']]) +
        segmented('peso', 'Peso sign', [['on', '₱ ON'], ['off', '₱ OFF']]) +
        (multiYear ? '<div class="ccs-legend">' + years.map((year, index) => '<span><i style="background:' + YEAR_COLORS[rankAt(index) % YEAR_COLORS.length] + '"></i>' + esc(year) + '</span>').join('') + '</div>' : '');
    el.toolbar.hidden = false;
    el.exportButton.hidden = false;
    const search = el.toolbar.querySelector('[data-ccs-search]');
    const sort = el.toolbar.querySelector('[data-ccs-sort]');
    sort.value = state.sort;

    /* ---------- cards ---------- */
    function syncControls() {
        root.querySelectorAll('[data-ccs-peso]').forEach(button => button.setAttribute('aria-pressed', String(button.getAttribute('data-ccs-peso') === (pesoOn ? 'on' : 'off'))));
        root.querySelectorAll('[data-ccs-show],[data-ccs-period]').forEach(button => {
            const key = button.hasAttribute('data-ccs-show') ? 'show' : 'period';
            button.setAttribute('aria-pressed', String(button.getAttribute('data-ccs-' + key) === state[key]));
        });
    }
    function renderList() {
        syncControls();
        const list = visibleCompanies();
        el.grid.innerHTML = list.length ? list.map(renderCard).join('')
            : '<div class="ccs-empty">No companies match your search. <button type="button" class="ccs-link" data-ccs-reset>Clear search and filters</button></div>';
    }
    function renderCard(company) {
        const peak = peakPeriod(company);
        const selected = company.name === state.selected;
        return '<article class="ccs-card' + (company.active ? '' : ' is-zero') + (selected ? ' is-selected' : '') + '" role="button" tabindex="0" aria-expanded="' + selected + '" data-ccs-open="' + esc(company.name) + '" style="--ccs-accent:' + company.accent + '">' +
            '<div class="ccs-label"><span>#' + company.rank + ' Company</span><span class="ccs-share" title="Share of combined company amount">' + esc(pct(company.share)) + '</span></div>' +
            '<div class="ccs-name" title="' + esc(company.name) + '"><i class="ccs-dot"></i>' + esc(company.name) + '</div>' +
            '<strong class="ccs-amount">' + esc(money(company.amount)) + '</strong>' +
            '<small class="ccs-meta">' + esc(int(company.records)) + ' records · ' + esc(int(company.branches.length)) + ' branches' + (multiYear ? ' ' + changeChip(company.change) : '') + '</small>' +
            '<div class="ccs-share-bar" aria-hidden="true"><span style="width:' + Math.min(100, Math.abs(company.share)).toFixed(2) + '%"></span></div>' +
            (company.active ? sparkline(company) : '') +
            '<small class="ccs-peak">' + (company.active ? (peak ? 'Peak <b>' + esc(peak.label) + '</b> · ' + esc(compact(peak.amount)) : 'No positive period') : 'No activity in the selected filters') + '</small>' +
        '</article>';
    }
    function select(name, scroll) {
        if (state.selected !== name) { state.allBranches = false; state.optionsOpen = false; }
        state.selected = name;
        g.co = g.co.filter(item => item !== name);
        renderList();
        renderDetail();
        if (scroll && name) el.detail.scrollIntoView({behavior: 'smooth', block: 'nearest'});
    }
    function refreshGraph() { persistGraph(); syncGraph(); renderGraph(); }

    /* ---------- events ---------- */
    root.addEventListener('click', event => {
        const target = event.target;
        if (state.optionsOpen && !target.closest('.ccs-opt')) { state.optionsOpen = false; syncGraph(); }
        const graphButton = target.closest('[data-g]');
        if (graphButton && !graphButton.disabled) {
            const key = graphButton.getAttribute('data-g'), value = graphButton.getAttribute('data-v');
            g[key] = key === 'top' ? Number(value) : value;
            refreshGraph();
            return;
        }
        const perAction = target.closest('[data-g-per]');
        if (perAction) {
            const action = perAction.getAttribute('data-g-per');
            g.per[state.period] = action === 'clear' ? [] : null;
            refreshGraph();
            return;
        }
        if (target.closest('[data-g-reset]')) { g = defaultGraph(); if (!multiYear && g.grp === 'year') g.grp = 'period'; refreshGraph(); return; }
        if (target.closest('[data-g-toggle]')) { state.optionsOpen = !state.optionsOpen; syncGraph(); return; }
        const choice = target.closest('[data-ccs-show],[data-ccs-period]');
        if (choice) {
            const key = choice.hasAttribute('data-ccs-show') ? 'show' : 'period';
            state[key] = choice.getAttribute('data-ccs-' + key);
            persist();
            renderList();
            renderDetail();
            return;
        }
        if (target.closest('[data-ccs-reset]')) { state.query = ''; search.value = ''; state.show = 'all'; persist(); renderList(); return; }
        if (target.closest('[data-ccs-close]')) {
            const name = state.selected;
            select(null, false);
            const card = Array.from(el.grid.querySelectorAll('[data-ccs-open]')).find(node => node.getAttribute('data-ccs-open') === name);
            if (card) card.focus();
            return;
        }
        const step = target.closest('[data-ccs-step]');
        if (step && !step.disabled) { stepDetail(Number(step.getAttribute('data-ccs-step'))); return; }
        if (target.closest('[data-ccs-branches]')) { state.allBranches = !state.allBranches; renderGraph(); return; }
        if (target.closest('[data-ccs-export]')) { exportCsv(); return; }
        const card = target.closest('[data-ccs-open]');
        if (card) {
            const name = card.getAttribute('data-ccs-open');
            select(state.selected === name ? null : name, state.selected !== name);
        }
    });
    root.addEventListener('change', event => {
        const periodBox = event.target.closest('[data-g-per-i]');
        if (periodBox) {
            const checked = Array.from(el.detail.querySelectorAll('[data-g-per-i]')).filter(box => box.checked).map(box => Number(box.getAttribute('data-g-per-i')));
            g.per[state.period] = checked.length === periodNames().length ? null : checked;
            refreshGraph();
            return;
        }
        const companyBox = event.target.closest('[data-g-co]');
        if (companyBox) {
            const name = companyBox.getAttribute('data-g-co');
            if (companyBox.checked) {
                if (g.co.length >= MAX_COMPARE) {
                    companyBox.checked = false;
                    const note = el.detail.querySelector('[data-g-co-note]');
                    if (note) note.textContent = 'Up to ' + MAX_COMPARE + ' companies at a time. Clear one to add another.';
                    return;
                }
                g.co.push(name);
            } else g.co = g.co.filter(item => item !== name);
            refreshGraph();
        }
    });
    root.addEventListener('input', event => {
        const colorInput = event.target.closest('[data-g-col]');
        if (colorInput) { g.col[Number(colorInput.getAttribute('data-g-col'))] = colorInput.value; persistGraph(); renderGraph(); }
    });
    root.addEventListener('keydown', event => {
        const typing = /^(INPUT|SELECT|TEXTAREA)$/.test(event.target.tagName || '');
        if (event.key === 'Escape') {
            if (state.optionsOpen) {
                state.optionsOpen = false; syncGraph();
                const toggle = el.detail.querySelector('.ccs-opt [data-g-toggle]'); if (toggle) toggle.focus();
            } else if (state.selected && !typing) select(null, false);
            return;
        }
        if ((event.key === 'Enter' || event.key === ' ') && !typing) {
            const card = event.target.closest('[data-ccs-open]');
            if (card && card === event.target) {
                event.preventDefault();
                const name = card.getAttribute('data-ccs-open');
                select(state.selected === name ? null : name, state.selected !== name);
            }
        }
    });
    root.addEventListener('click', event => {
        const button = event.target.closest('[data-ccs-peso]');
        if (!button) return;
        pesoOn = button.getAttribute('data-ccs-peso') !== 'off';
        try { localStorage.setItem(PESO_KEY, pesoOn ? 'on' : 'off'); } catch (error) { /* not remembered */ }
        syncControls(); renderList(); renderDetail();
    });
    search.addEventListener('input', () => { state.query = search.value; renderList(); renderDetail(); });
    sort.addEventListener('change', () => { state.sort = sort.value; persist(); renderList(); renderDetail(); });
    function stepDetail(direction) {
        const list = visibleCompanies();
        const next = list[list.findIndex(company => company.name === state.selected) + direction];
        if (next) select(next.name, false);
    }

    /* ---------- CSV ---------- */
    function downloadCsv(lines, prefix) {
        const csv = lines.map(line => line.map(cell => {
            let text = String(cell == null ? '' : cell);
            // Neutralise spreadsheet formulas in text cells; numeric cells stay numeric.
            if (typeof cell !== 'number' && /^[=+\-@\t\r]/.test(text) && !/^-?\d+(\.\d+)?$/.test(text)) text = "'" + text;
            return /[",\r\n]/.test(text) ? '"' + text.replace(/"/g, '""') + '"' : text;
        }).join(',')).join('\r\n');
        const link = document.createElement('a');
        const stamp = new Date(), pad = number => String(number).padStart(2, '0');
        link.href = URL.createObjectURL(new Blob(['﻿' + csv], {type: 'text/csv;charset=utf-8'}));
        link.download = prefix + stamp.getFullYear() + pad(stamp.getMonth() + 1) + pad(stamp.getDate()) + '-' + pad(stamp.getHours()) + pad(stamp.getMinutes()) + '.csv';
        document.body.appendChild(link);
        link.click();
        setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
    }
    function exportCsv() {
        const list = visibleCompanies();
        const categoryKeys = [], categoryLabels = {};
        companies.forEach(company => company.categories.forEach(item => {
            if (!categoryLabels[item.key]) { categoryKeys.push(item.key); categoryLabels[item.key] = item.label; }
        }));
        const header = ['Rank', 'Company', 'Amount', 'Records', 'Share %', 'Average per Record'];
        if (multiYear) years.forEach(year => header.push(year + ' Amount', year + ' Records'));
        if (multiYear) header.push('Change (' + newestYear + ' vs ' + previousYear + ')', 'Change %');
        header.push('Peak ' + (state.period === 'monthly' ? 'Month' : 'Quarter'), 'Peak Amount', 'Branches');
        categoryKeys.forEach(key => header.push(categoryLabels[key] + ' Amount'));
        const lines = [['ORDESK Company KPI Cards'], ['Dataset', data.dataset || ''], ['Scope', data.scope || ''], ['Generated', data.generatedAt || ''], [], header];
        list.forEach(company => {
            const peak = peakPeriod(company);
            const row = [company.rank, company.name, company.amount.toFixed(2), company.records, company.share.toFixed(2), company.average.toFixed(2)];
            if (multiYear) years.forEach(year => row.push(company.years[year].amount.toFixed(2), company.years[year].records));
            if (multiYear) row.push(company.change.amount.toFixed(2), company.change.percent == null ? '' : company.change.percent.toFixed(2));
            row.push(peak ? peak.label : '', peak ? peak.amount.toFixed(2) : '', company.branches.length);
            categoryKeys.forEach(key => { const item = company.categories.find(entry => entry.key === key); row.push(item ? item.amount.toFixed(2) : '0.00'); });
            lines.push(row);
        });
        downloadCsv(lines, 'ORDESK-Company-KPI-Cards-');
    }
    function exportGraphCsv() {
        const company = selectedCompany();
        if (!company) return;
        const model = buildModel(company);
        const idx = selectedIdx();
        const lines = [['ORDESK Company graph'], ['Company', company.name], ['Dataset', data.dataset || ''], ['Scope', data.scope || ''],
            ['Metric', g.met === 'rec' ? 'Records' : 'Amount'], ['Group by', groupLabel()], ['Periods', idx.map(index => periodNames()[index]).join(' ')], ['Generated', data.generatedAt || ''], [],
            [groupLabel()].concat(model.series.map(item => item.name))];
        model.labels.forEach((label, index) => lines.push([label].concat(model.series.map(item => g.met === 'rec' ? Math.round(item.values[index]) : Number(item.values[index]).toFixed(2)))));
        lines.push(['Total'].concat(model.series.map(item => g.met === 'rec' ? Math.round(sum(item.values)) : sum(item.values).toFixed(2))));
        downloadCsv(lines, 'ORDESK-Company-Graph-');
    }
    root.addEventListener('click', event => { if (event.target.closest('[data-ccs-export-graph]')) exportGraphCsv(); });

    renderList();
    if (location.hash === '#company-kpis') requestAnimationFrame(() => root.scrollIntoView({block: 'start'}));
})();
