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
// V2.680: build id so the live server can be checked from the browser console (F12).
console.info('ORDESK report build 2.681 · adjustment_overview.js');
(() => {
    'use strict';

    const SVG = 'http://www.w3.org/2000/svg';
    const TYPES = {bar: 'Bar', horizontal: 'Horizontal Bar', line: 'Line', gauge: 'Semi-donut', table: 'Table'};
    const DISPLAYS = {total: 'Total', percent: '%', both: 'Total + %'};
    const DEFAULT_COLORS = {qty: '#4c80df', negative: '#c65054', sku: '#8054cc', records: '#2f8f6b'};
    // One colour per compared period (Q1..Q4, or up to six months), in this order.
    // V2.624: colours = metric colours + one colour per period label (Q1..Q4 / JAN..DEC) for side-by-side charts.
    const freshColors = () => ({...DEFAULT_COLORS, periods: {}, years: {}});
    const PERIOD_LABELS = /^(Q[1-4]|JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)$/;
    const PERIOD_COLORS = ['#4c80df', '#8054cc', '#2f8f6b', '#d98324', '#c65054', '#4aa3c7'];
    const PALETTE = ['#4c80df', '#8054cc', '#2f8f6b', '#d98324', '#c65054', '#4aa3c7', '#9c6ad4', '#6b8f2f', '#c7576f', '#3f6fb5'];
    // V2.637: one colour per year (newest = blue, then orange ...), the same as the Charges report, whatever order they are shown in.
    const YEAR_COLORS = ['#4c80df', '#eb8a2f', '#169a9a', '#8054cc', '#ac7623', '#bb557a'];
    const YEAR_LABEL = /^(20[0-9]{2}|2100)$/;
    const yearRank = (years, year) => years.map(Number).sort((a, b) => b - a).indexOf(Number(year));

    /* V2.637: when two or more years are chosen, every year is read from the same dashboard fragment the tabs
     * already use, one request per year, so each year is drawn from its own numbers and never added to another.
     * The result is shared by every panel of the page. */
    const yearCache = new Map();
    function yearConfigOf(root) {
        const host = root.closest('[data-year-switch]');
        if (!host) return null;
        let config;
        try { config = JSON.parse(host.getAttribute('data-year-switch') || '{}'); } catch (_) { return null; }
        if (config.kind !== 'adjustment') return null;
        const years = (Array.isArray(config.selected) ? config.selected : []).map(Number).filter(Boolean);
        if (years.length < 2) return null;
        return {years: years, workspace: host.dataset.workspace || 'overview'};
    }
    function loadYearData(config) {
        const key = config.workspace + '|' + config.years.join(',') + '|' + window.location.search;
        if (yearCache.has(key)) return yearCache.get(key);
        const one = year => {
            const url = new URL(window.location.href);
            const params = url.searchParams;
            // V2.642: the address can carry the years as years[0]=2025&years[1]=2026 (PHP writes lists that way). Every spelling is removed,
            // otherwise each "single year" request would still ask for all the years and come back combined.
            Array.from(params.keys()).forEach(name => { if (/^(years?|year_order)(\[.*\])?$/.test(name) || ['export', 'ajax', 'workspace', 'view', 'prepare'].includes(name)) params.delete(name); });
            params.set('view', 'dashboard');
            params.set('ajax', 'workspace');
            params.set('workspace', config.workspace);
            params.set('year', String(year));
            params.append('years[]', String(year));
            url.hash = '';
            return fetch(url.toString(), {credentials: 'same-origin', headers: {Accept: 'application/json'}})
                .then(response => {
                    if (!response.ok) throw new Error('year ' + year);
                    const source = response.headers && response.headers.get ? (response.headers.get('X-ORDESK-Dashboard-Source') || '') : '';
                    return response.json().then(payload => ({payload: payload, source: source}));
                })
                .then(answer => {
                    const payload = answer.payload;
                    const doc = new DOMParser().parseFromString(String(payload.html || ''), 'text/html');
                    const found = {__source: answer.source};
                    doc.querySelectorAll('[data-adj-chart]').forEach(node => {
                        try { const data = JSON.parse(node.getAttribute('data-adj-chart')); if (data && data.id) found[data.id] = data; } catch (_) { /* skip */ }
                    });
                    return found;
                });
        };
        const out = {};
        const promise = config.years.reduce((chain, year) => chain.then(() => one(year).then(found => { out[year] = found; })), Promise.resolve()).then(() => out);
        yearCache.set(key, promise);
        promise.catch(() => yearCache.delete(key));
        return promise;
    }

    const integer = new Intl.NumberFormat('en-US');
    const decimal = new Intl.NumberFormat('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2});

    const compactNumber = value => {
        const abs = Math.abs(value);
        const body = abs >= 1e6 ? (abs / 1e6).toFixed(abs >= 1e7 ? 0 : 1) + 'M' : abs >= 1e4 ? (abs / 1e3).toFixed(abs >= 1e5 ? 0 : 1) + 'K' : decimal.format(abs);
        return (value < 0 ? '-' : '') + body;
    };

    // Width of 10px bold text: digits are wide, separators are narrow. Slightly generous on purpose.
    const textWidth = text => [...String(text)].reduce((total, ch) => total + (/[0-9]/.test(ch) ? 6.1 : /[.,-]/.test(ch) ? 3.4 : ch === '%' ? 9.4 : 6.8), 0);

    // Second axis line (9px): try the text as given, then tighter spellings, else leave it out.
    // 9px text is about 0.9 of the 10px estimate. Never overlaps; the full text is in the tooltip.
    const fitSub = (text, room, alternatives) => {
        const value = String(text || '').trim();
        if (!value) return '';
        if (Array.isArray(alternatives)) {
            const first = [value, ...alternatives].find(candidate => textWidth(candidate) * 0.9 <= room);
            if (first) return first;
        }
        const candidates = [value, value.replace(/\s*\/\s*/g, '/'), value.replace(/\s*\/\s*/g, '/').replace(/(\d{2})(\d{2})\/(\d{2})(\d{2})/, '$1$2/$4'), value.replace(/\s*[\/-]\s*/g, '-').replace(/20(\d{2})/g, "'$1")];
        return candidates.find(candidate => textWidth(candidate) * 0.9 <= room) || '';
    };

    // Axis names are never cut to "ORVIETO TRA...": they wrap onto up to four lines inside their column.
    // A word wider than the column is broken with a hyphen; only text that still does not fit in three
    // lines gets an ellipsis. The full name is always in the tooltip. scale: 1.1 = 11px text, 0.9 = 9px.
    const wrapLines = (text, maxWidth, scale) => {
        const width = word => textWidth(word) * scale;
        const words = String(text || '').trim().split(/\s+/).filter(Boolean);
        if (!words.length) return [''];
        const lines = [];
        let current = '';
        const flush = () => { if (current) { lines.push(current); current = ''; } };
        words.forEach(word => {
            if (width(word) > maxWidth) {
                flush();
                let rest = word;
                while (width(rest) > maxWidth && rest.length > 2) {
                    let cut = rest.length - 1;
                    while (cut > 1 && width(rest.slice(0, cut) + '-') > maxWidth) cut--;
                    lines.push(rest.slice(0, cut) + '-');
                    rest = rest.slice(cut);
                }
                current = rest;
                return;
            }
            const test = current ? current + ' ' + word : word;
            if (width(test) <= maxWidth || !current) current = test;
            else { lines.push(current); current = word; }
        });
        flush();
        const clip = line => {
            if (width(line) <= maxWidth) return line;
            let out = line;
            while (out.length > 2 && width(out + '…') > maxWidth) out = out.slice(0, -1);
            return out + '…';
        };
        if (lines.length > 4) { lines.length = 4; lines[3] = lines[3].replace(/-$/, '') + '…'; }
        return lines.map(clip);
    };

    const hasNegativeValue = (keys, rows) => rows.some(row => keys.some(key => row[key] !== null && row[key] !== undefined && Number(row[key]) < 0));

    const svgNode = (name, attributes) => {
        const node = document.createElementNS(SVG, name);
        Object.entries(attributes || {}).forEach(([key, value]) => node.setAttribute(key, value));
        return node;
    };
    // V2.617: 3D bars. Flat fills only (no gradients) so the SVG and the exported canvas look the same.
    const BAR_STYLES = {
        flat: {label: 'Flat', depth: 0},
        extruded: {label: 'Extruded', depth: 8},
        deep: {label: 'Deep block', depth: 16},
        floor: {label: 'Floor grid', depth: 9},
    };
    const shadeHex = (hex, factor) => {
        const match = /^#([0-9a-f]{6})$/i.exec(String(hex));
        if (!match) return hex;
        const n = parseInt(match[1], 16);
        const channels = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(c => Math.max(0, Math.min(255, Math.round(factor >= 0 ? c + (255 - c) * factor : c * (1 + factor)))));
        return 'rgb(' + channels.join(',') + ')';
    };
    // One bar = one group: front face, darker right face, lighter top face (and a soft floor shadow for Deep block).
    // y is the top edge of the front face and h its height, for positive and negative bars alike.
    function bar3d(svg, x, y, w, h, color, depth, title, shadow) {
        const group = svgNode('g', {class: 'aov-bar3d'});
        if (shadow && depth > 0) group.append(svgNode('ellipse', {cx: x + w / 2 + depth / 2, cy: y + h + depth * 0.3, rx: w * 0.72 + depth / 2, ry: Math.max(2, depth * 0.45), class: 'aov-bar-shadow'}));
        group.append(svgNode('rect', {x: x, y: y, width: w, height: h, rx: depth > 0 ? 0 : 3, fill: color, class: 'aov-bar'}));
        if (depth > 0) {
            group.append(svgNode('polygon', {points: [x + w, y, x + w + depth, y - depth, x + w + depth, y + h - depth, x + w, y + h].join(' '), fill: shadeHex(color, -0.28), class: 'aov-bar-side'}));
            group.append(svgNode('polygon', {points: [x, y, x + depth, y - depth, x + w + depth, y - depth, x + w, y].join(' '), fill: shadeHex(color, 0.28), class: 'aov-bar-top'}));
        }
        const tip = svgNode('title', {});
        tip.textContent = title;
        group.append(tip);
        svg.append(group);
        return group;
    }
    // V2.618: 3D semi-donut. Tilted ring (ry < 80), extruded downwards with a few darker copies, a thin light edge
    // on top, and for the Deep style a soft floor shadow. Flat keeps the previous drawing untouched.
    const DONUT_STYLES = {
        tilt: {label: 'Tilted 3D', ry: 62, depth: 9, floor: false},
        face: {label: 'Face-on 3D', ry: 80, depth: 9, floor: false},
        deep: {label: 'Deep block + floor 3D', ry: 62, depth: 15, floor: true},
        flat: {label: 'Flat', ry: 80, depth: 0, floor: false},
    };
    // arcs: [{stroke, length, offset, title}] along one ring whose baseline is y0. Returns nothing; appends to svg.
    function gauge3d(svg, style, y0, arcs) {
        const top = Math.max(0, y0 - style.ry - 13), bottom = y0 + 11 + style.depth + (style.floor ? 14 : 3);
        svg.setAttribute('viewBox', '0 ' + top + ' 200 ' + (bottom - top));
        const d = 'M 20 ' + y0 + ' A 80 ' + style.ry + ' 0 0 1 180 ' + y0;
        const path = attrs => svgNode('path', Object.assign({d: d, fill: 'none', 'stroke-width': 22}, attrs));
        const copies = Math.ceil(style.depth / 3);
        if (style.floor) svg.append(svgNode('ellipse', {cx: 100, cy: y0 + style.depth + 9, rx: 92, ry: 8, class: 'aov-bar-shadow'}));
        for (let i = copies; i >= 1; i--) svg.append(path({stroke: '#cdd8e6', transform: 'translate(0 ' + i * 3 + ')'}));
        svg.append(path({stroke: '#e6edf5'}));
        const dash = arc => ({pathLength: 100, 'stroke-dasharray': arc.length + ' 100', 'stroke-dashoffset': -arc.offset});
        arcs.forEach(arc => { for (let i = copies; i >= 1; i--) svg.append(path(Object.assign({stroke: shadeHex(arc.stroke, -.3), transform: 'translate(0 ' + i * 3 + ')'}, dash(arc)))); });
        arcs.forEach(arc => {
            const front = path(Object.assign({stroke: arc.stroke}, dash(arc)));
            if (arc.title) { const tip = svgNode('title', {}); tip.textContent = arc.title; front.append(tip); }
            svg.append(front);
        });
        arcs.forEach(arc => svg.append(path(Object.assign({stroke: shadeHex(arc.stroke, .38), 'stroke-width': 3, transform: 'translate(0 -9)', opacity: .9}, dash(arc)))));
    }
    const el = (name, className, text) => {
        const node = document.createElement(name);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    /* Company Summary (a table under Company Performance) follows the chart's periods and Graph Data. */
    document.addEventListener('aov:rows', event => {
        const detail = event.detail || {};
        if (detail.id !== 'company' || !Array.isArray(detail.rows)) return;
        const byName = new Map(detail.rows.map(row => [row.label, row]));
        const metric = detail.metric;
        const maxima = {qty: 1, sku: 1};
        detail.rows.forEach(row => {
            maxima.qty = Math.max(maxima.qty, Math.abs(Number(row.qty) || 0));
            maxima.sku = Math.max(maxima.sku, Math.abs(Number(row.sku) || 0));
        });
        const heading = document.querySelector('[data-company-summary-movement-label]');
        if (heading) heading.textContent = 'Movement · ' + (metric === 'both' ? 'Qty / SKU' : metric === 'sku' ? 'SKU' : metric === 'records' ? 'Records' : 'Qty');
        document.querySelectorAll('[data-company-summary-name]').forEach(row => {
            const data = byName.get(row.dataset.companySummaryName);
            if (!data) return;
            const put = (selector, value, formatter) => {
                const node = row.querySelector(selector);
                if (node) node.textContent = value === null || value === undefined ? '—' : formatter.format(value);
            };
            put('[data-company-summary-records]', data.records, integer);
            put('[data-company-summary-qty]', data.qty, decimal);
            put('[data-company-summary-sku]', data.sku, integer);
            ['qty', 'sku'].forEach(key => {
                const series = row.querySelector('[data-company-summary-bar-series="' + key + '"]');
                const bar = row.querySelector('[data-company-summary-bar="' + key + '"]');
                if (!series || !bar) return;
                series.hidden = metric !== 'both' && metric !== key;
                const value = data[key] === null || data[key] === undefined ? 0 : Number(data[key]);
                bar.style.width = (100 * Math.abs(value) / maxima[key]) + '%';
                bar.classList.toggle('negative', value < 0);
            });
        });
    });

    // One panel. Called once at load and again for panels that arrive when a tab replaces the dashboard.
    function initPanel(root) {
        if (root.dataset.aovReady === '1') return;
        root.dataset.aovReady = '1';
        let model;
        try { model = JSON.parse(root.dataset.adjChart); } catch (_) { return; }
        const panel = root.closest('section.panel');
        if (!panel || !model || !Array.isArray(model.rows) || !Array.isArray(model.metricDefs)) return;

        const mount = root.querySelector('[data-aov-rows]');
        const legendHost = root.querySelector('[data-aov-legend]');
        if (!mount) return;

        // Optional month-by-month data (V2.604): enables Monthly / Quarterly and a period checklist.
        const periodData = model.periods && model.periods.data && typeof model.periods.data === 'object' ? model.periods.data : null;
        const hasPeriods = !!periodData;
        const MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
        const defs = {};
        model.metricDefs.forEach(def => { defs[def.key] = def; });
        const primaryKey = model.metricDefs[0] ? model.metricDefs[0].key : 'qty';
        const secondaryKey = model.metricDefs[1] ? model.metricDefs[1].key : primaryKey;

        /* ---------- state ---------- */

        let account = 0;
        try { account = JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext || '{}').accountId || 0; } catch (_) { /* optional */ }
        const storeKey = ['ordesk.adjustment.visual.v617', account, model.id].join(':');
        const defaults = () => ({
            type: TYPES[model.defaultType] ? model.defaultType : 'bar',
            sort: panel.dataset.dashboardSortOrder || 'default',
            metric: primaryKey,
            display: DISPLAYS[model.defaultDisplay] ? model.defaultDisplay : 'total',
            colors: freshColors(),
            hidden: [],
            pmode: 'monthly',
            psel: {monthly: null, quarterly: null},
            compare: null,
            barStyle: 'extruded',
            donutStyle: 'tilt',
            highlight: 'on',
            ylayout: 'auto',
            yview: 'compare',
        });
        const metricKeys = () => model.metricDefs.map(def => def.key);
        const readState = () => {
            const state = defaults();
            let saved = null;
            try { saved = JSON.parse((window.ORDESKPrefs||localStorage).getItem(storeKey) || 'null'); } catch (_) { /* optional storage */ }
            if (!saved || typeof saved !== 'object') return state;
            if (TYPES[saved.type]) state.type = saved.type;
            if (saved.metric === 'both' || metricKeys().includes(saved.metric)) state.metric = saved.metric;
            if (DISPLAYS[saved.display]) state.display = saved.display;
            if (BAR_STYLES[saved.barStyle]) state.barStyle = saved.barStyle;
            if (DONUT_STYLES[saved.donutStyle]) state.donutStyle = saved.donutStyle;
            if (saved.highlight === 'on' || saved.highlight === 'off') state.highlight = saved.highlight;
            if (saved.colors && typeof saved.colors === 'object') {
                Object.keys(DEFAULT_COLORS).forEach(key => {
                    if (typeof saved.colors[key] === 'string' && /^#[0-9a-f]{6}$/i.test(saved.colors[key])) state.colors[key] = saved.colors[key];
                });
                if (saved.colors.periods && typeof saved.colors.periods === 'object') {
                    Object.keys(saved.colors.periods).forEach(label => {
                        if (PERIOD_LABELS.test(label) && typeof saved.colors.periods[label] === 'string' && /^#[0-9a-f]{6}$/i.test(saved.colors.periods[label])) state.colors.periods[label] = saved.colors.periods[label];
                    });
                }
            }
            if (saved.colors && saved.colors.years && typeof saved.colors.years === 'object') {
                Object.keys(saved.colors.years).forEach(label => {
                    if (YEAR_LABEL.test(label) && typeof saved.colors.years[label] === 'string' && /^#[0-9a-f]{6}$/i.test(saved.colors.years[label])) state.colors.years[label] = saved.colors.years[label];
                });
            }
            if (saved.ylayout === 'auto' || saved.ylayout === 'side' || saved.ylayout === 'stack') state.ylayout = saved.ylayout;
            if (saved.yview === 'compare' || saved.yview === 'separate') state.yview = saved.yview;
            if (Array.isArray(saved.hidden)) {
                const known = model.rows.map(row => row.label);
                state.hidden = saved.hidden.filter(label => typeof label === 'string' && known.includes(label));
            }
            if (hasPeriods) {
                if (saved.compare === 'combined' || saved.compare === 'side') state.compare = saved.compare;
                if (saved.pmode === 'monthly' || saved.pmode === 'quarterly') state.pmode = saved.pmode;
                const clean = (list, max) => Array.isArray(list) ? list.map(Number).filter(n => Number.isInteger(n) && n >= 1 && n <= max) : null;
                if (saved.psel && typeof saved.psel === 'object') {
                    const m = clean(saved.psel.monthly, 12), q = clean(saved.psel.quarterly, 4);
                    state.psel = {monthly: m && m.length ? m : null, quarterly: q && q.length ? q : null};
                }
            }
            if (['default', 'ascending', 'descending'].includes(saved.sort)) state.sort = saved.sort;
            return state;
        };
        const state = readState();
        panel.dataset.dashboardSortOrder = state.sort;
        // V2.637: the chosen years (in the order chosen), their separate data once loaded, and the drawing target / scale used while a year is drawn.
        const yearCfg = yearConfigOf(root);
        let yearSets = null, yearNote = yearCfg ? 'loading' : '';
        let target = mount, sectionWidth = 0, scaleBasis = null;
        // V2.657: set only by Download Report on its own off-screen copy of the page (see 'aov:report-view' below): {from, to, height, basis}.
        let reportView = null;
        // V2.638: Compare = every chosen year in ONE graph (bars side by side per row); only Bar, Line and Table can do it.
        const yearCompare = () => !!yearSets && state.yview === 'compare' && (state.type === 'bar' || state.type === 'line' || state.type === 'table');
        // Series like "qty~2025" or "qty@2~2025" (Qty of 2025, or of period 2 of 2025): one per year, in the order the years were chosen.
        const yearKeys = metrics => {
            const out = [];
            metrics.forEach(metric => {
                const ids = sideOn() ? periodIds() : [null];
                ids.forEach((id, pindex) => yearSets.forEach(set => {
                    const key = metric + (id === null ? '' : '@' + id) + '~' + set.label;
                    const base = defs[metric];
                    defs[key] = {key: key, metric: metric, year: set.label, period: id === null ? undefined : id, pindex: pindex,
                        label: (id === null ? '' : periodName(id) + ' ') + (base ? base.label : metric) + ' ' + set.label,
                        format: base ? base.format : 'decimal', signed: !!(base && base.signed)};
                    out.push(key);
                }));
            });
            return out;
        };
        const yearColor = label => state.colors.years[label] || YEAR_COLORS[Math.max(0, yearRank(yearCfg ? yearCfg.years : [Number(label)], label)) % YEAR_COLORS.length];
        const saveState = () => {
            try { (window.ORDESKPrefs||localStorage).setItem(storeKey, JSON.stringify(state)); } catch (_) { /* optional storage */ }
        };

        /* ---------- values ---------- */

        // The metrics a chart is about: one, or Qty + SKU for Both.
        const combinedKeys = () => (state.metric === 'both' ? [primaryKey, secondaryKey] : [state.metric]);
        const periodIds = () => {
            if (!hasPeriods) return [];
            const picked = state.psel[state.pmode];
            return picked || (state.pmode === 'quarterly' ? [1, 2, 3, 4] : [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]);
        };
        const periodName = id => (state.pmode === 'quarterly' ? 'Q' + id : MONTHS[id - 1]);
        // Side by side: every selected period is its own bar inside each group (default for Quarterly).
        // More than six periods would be unreadable, so those stay combined.
        const sideOn = () => {
            if (!hasPeriods) return false;
            const ids = periodIds();
            if (ids.length < 2 || (ids.length > 6 && state.type !== 'table')) return false;
            return state.compare ? state.compare === 'side' : state.pmode === 'quarterly';
        };
        // Virtual metrics "qty@2" = Qty of period 2. They live on every row, so the drawing code treats
        // them like any other series.
        const virtualKeys = metrics => {
            const out = [];
            metrics.forEach(metric => periodIds().forEach((id, index) => {
                const key = metric + '@' + id;
                defs[key] = {key, metric, period: id, index, label: periodName(id) + ' ' + (defs[metric] ? defs[metric].label : metric), format: defs[metric] ? defs[metric].format : 'decimal', signed: !!(defs[metric] && defs[metric].signed)};
                out.push(key);
            }));
            return out;
        };
        const seriesKeys = () => (yearCompare() ? yearKeys(sideOn() ? [combinedKeys()[0]] : combinedKeys()) : (sideOn() ? virtualKeys([combinedKeys()[0]]) : combinedKeys()));
        // Rows under the chart: every metric for Both; in side mode one row per period and metric.
        const valueRowKeys0 = () => (sideOn() ? virtualKeys(combinedKeys()) : (state.metric === 'both' ? metricKeys() : [state.metric]));
        const valueRowKeys = () => (yearCompare() ? yearKeys(sideOn() ? combinedKeys() : (state.metric === 'both' ? metricKeys() : [state.metric])) : valueRowKeys0());
        const metricOf = key => (defs[key] && defs[key].metric) || key;
        const valueOf = (row, key) => (row[key] === null || row[key] === undefined ? null : Number(row[key]));
        const format = (value, key) => {
            if (value === null) return '—';
            return (defs[key] && defs[key].format === 'integer' ? integer : decimal).format(value);
        };
        // The rows behind the chart: the base rows, or the sum of the selected months / quarters.
        // A group with no numeric value in any selected period stays blank (null), never zero.
        const periodMonths = () => {
            if (!hasPeriods) return null;
            const picked = state.psel[state.pmode];
            if (state.pmode === 'quarterly') {
                const quarters = picked || [1, 2, 3, 4];
                return quarters.flatMap(q => [q * 3 - 2, q * 3 - 1, q * 3]);
            }
            return picked || [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
        };
        // "JAN-DEC", "APR-JUN", "JAN, MAR", "Q2", "Q1-Q4": which months or quarters the numbers cover.
        const periodText = () => {
            if (!hasPeriods) return '';
            const picked = state.psel[state.pmode];
            const quarterly = state.pmode === 'quarterly';
            const all = quarterly ? [1, 2, 3, 4] : [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
            const list = (picked || all).slice().sort((a, b) => a - b);
            const name = n => (quarterly ? 'Q' + n : MONTHS[n - 1]);
            if (list.length === 1) return name(list[0]);
            const contiguous = list.every((n, i) => i === 0 || n === list[i - 1] + 1);
            return contiguous ? name(list[0]) + '-' + name(list[list.length - 1]) : list.map(name).join(', ');
        };
        const baseRowsOf = source => {
            if (!hasPeriods) return source.rows;
            const months = periodMonths();
            const periodData = source.periodData;
            return source.rows.map(row => {
                const total = {label: row.label, full_label: row.full_label, sub: row.sub || '', qty: null, sku: null, records: null};
                if (!total.sub) {
                    const scope = String(model.scope || '').trim();
                    const part = periodText();
                    total.sub = [scope, part].filter(Boolean).join(' · ');
                    total.subAlt = [part, scope].filter(Boolean);
                    total.full_label = (row.full_label || row.label) + ' · ' + total.sub;
                }
                months.forEach(month => {
                    const match = (periodData[String(month)] || []).find(item => item.label === row.label);
                    if (!match) return;
                    ['qty', 'sku', 'records'].forEach(key => {
                        if (match[key] === null || match[key] === undefined) return;
                        total[key] = (total[key] === null ? 0 : total[key]) + Number(match[key]);
                    });
                });
                // A group with no row in the chosen periods has no records there: that is a real zero.
                if (total.records === null && months.length) total.records = 0;
                if (sideOn()) {
                    periodIds().forEach(id => {
                        const ofMonths = state.pmode === 'quarterly' ? [id * 3 - 2, id * 3 - 1, id * 3] : [id];
                        ['qty', 'sku', 'records'].forEach(metric => {
                            let value = null;
                            ofMonths.forEach(month => {
                                const match = (periodData[String(month)] || []).find(item => item.label === row.label);
                                if (!match || match[metric] === null || match[metric] === undefined) return;
                                value = (value === null ? 0 : value) + Number(match[metric]);
                            });
                            if (value === null && metric === 'records') value = 0;
                            total[metric + '@' + id] = value;
                        });
                    });
                }
                return total;
            });
        };
        const baseRows = () => baseRowsOf({rows: model.rows, periodData: periodData});
        // V2.637: the rows of one year, in the order of the combined rows on screen, so the years line up under each other.
        const yearRowsFor = (set, order) => {
            const source = {rows: set.model.rows || [], periodData: set.model.periods && set.model.periods.data ? set.model.periods.data : {}};
            const own = new Map(baseRowsOf(source).map(row => [row.label, row]));
            return order.map(row => {
                const mine = own.get(row.label);
                if (mine) return Object.assign({}, mine, {year: set.label});
                const blank = {label: row.label, full_label: row.full_label || row.label, sub: '', qty: null, sku: null, records: 0, year: set.label};
                if (sideOn()) periodIds().forEach(id => { ['qty', 'sku', 'records'].forEach(metric => { blank[metric + '@' + id] = metric === 'records' ? 0 : null; }); });
                return blank;
            });
        };
        // V2.638: one row per group/period with the numbers of every chosen year on it (qty~2025, qty~2026 ...).
        const compareRows = order => {
            const parts = yearSets.map(set => ({set: set, rows: yearRowsFor(set, order)}));
            return order.map((row, index) => {
                const out = {label: row.label, full_label: row.full_label || row.label, sub: /^\s*20[0-9]{2}(\s*\/\s*20[0-9]{2})*\s*$/.test(String(row.sub || '')) ? '' : (row.sub || '')};
                parts.forEach(part => {
                    const mine = part.rows[index];
                    ['qty', 'sku', 'records'].forEach(metric => {
                        out[metric + '~' + part.set.label] = mine[metric];
                        if (sideOn()) periodIds().forEach(id => { out[metric + '@' + id + '~' + part.set.label] = mine[metric + '@' + id]; });
                    });
                });
                return out;
            });
        };
        const visible = () => baseRows().filter(row => !state.hidden.includes(row.label));
        const ordered = () => {
            const rows = visible().slice();
            const order = panel.dataset.dashboardSortOrder || 'default';
            if (order === 'default') return rows;
            const key = combinedKeys()[0];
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
        // V2.657: a Download Report slice (some of the groups) still measures every share against the whole list.
        // V2.676: a year drawn apart in a Download Report copy (Year view = Separate) measures its shares against that year's own whole list, as the dashboard's
        // year block does (reportView.yearBasis); V2.675 used the combined years, so every percent of such a slide was another number than the dashboard's.
        const baseFor = (rows, key) => (reportView && reportView.basis ? (rows.reportPlot ? (reportView.yearBasis || reportView.basis).plot : (reportView.yearBasis || reportView.basis).raw) : rows).reduce((total, row) => {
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
            if (defs[key] && defs[key].year !== undefined) {
                let colour = yearColor(defs[key].year);
                if (state.metric === 'both' && defs[key].metric !== primaryKey) colour = shadeHex(colour, 0.5);
                if (defs[key].pindex) colour = shadeHex(colour, Math.min(0.6, defs[key].pindex * 0.14));
                return colour;
            }
            if (defs[key] && defs[key].period !== undefined) return state.colors.periods[periodName(defs[key].period)] || PERIOD_COLORS[defs[key].index % PERIOD_COLORS.length];
            if (key === primaryKey) return value !== null && value < 0 ? state.colors.negative : state.colors.qty;
            if (state.colors[key]) return state.colors[key];
            return PALETTE[metricKeys().indexOf(key) % PALETTE.length];
        };

        /* ---------- drawings ---------- */

        // V2.640: with Display = %, the BAR HEIGHT is the % too (not only the written label), so two bars with different % never
        // look equal. Each series is turned into its share of its own total, and the side axis is written in %.
        function plotRows(list) {
            if (state.display !== 'percent') return list;
            const keys = seriesKeys();
            const bases = {};
            keys.forEach(key => { bases[key] = baseFor(list, key); });
            const converted = list.map(row => {
                const out = Object.assign({}, row);
                keys.forEach(key => {
                    const value = valueOf(row, key);
                    out[key] = value === null ? null : (bases[key] > 0 ? value * 100 / bases[key] : 0);
                });
                return out;
            });
            converted.reportPlot = true;
            return converted;
        }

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
            if (yearCompare()) legendHost.append(el('small', '', 'Each colour is a year' + (sideOn() ? '; lighter shades are later periods' : '') + (state.metric === 'both' ? '; the lighter bar of a year is ' + (defs[secondaryKey] ? defs[secondaryKey].label : 'SKU') : '') + '. Exact values are in the rows below.'));
            else if (sideOn()) legendHost.append(el('small', '', 'Each colour is one period. Exact values are in the rows below.'));
            else if (state.metric === 'both') legendHost.append(el('small', '', 'Each series uses its own scale. Exact values are in the Table view and in Download Report.'));
            else if (defs[combinedKeys()[0]] && defs[combinedKeys()[0]].signed) legendHost.append(el('small', '', 'Negative values use the negative colour.'));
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
            if (sectionWidth > 0) return sectionWidth;
            const measured = Math.round(mount.getBoundingClientRect().width) || mount.clientWidth || 0;
            return Math.max(320, measured || 900);
        }

        /* V2.681: the row names under the plot are never cut. They are measured on a hidden copy in the font they are shown in:
         * - dashboard: a name longer than the column is written a little smaller (every name of the card in the same size, never under
         *   ROW_NAME_MIN px), so only the name column changes; only a name that still does not fit at that size widens the column.
         * - Download Report copy: the names are shown at the 20px floor on a slide reportView.scale times larger and cannot be smaller,
         *   so the column (the plot's left margin) is drawn wide enough for them; the cells stay under their bars.
         * Returns the left margin; the dashboard size is kept in rowNameSize for drawValueRows. */
        const ROW_NAME_MIN = 9;
        let rowNameSize = 0;
        function rowNameFit(left) {
            rowNameSize = 0;
            const names = valueRowKeys().map(key => (defs[key] ? defs[key].label : key));
            if (!names.length || !mount.isConnected) return left;
            const report = reportView && reportView.scale;
            const probe = el('div', 'aov-values-row');
            probe.style.cssText = 'position:absolute;left:0;top:0;display:block;visibility:hidden;pointer-events:none;';
            mount.append(probe);
            let normal = 0;
            const widest = size => Math.max(0, ...names.map(name => {
                const label = el('div', 'aov-values-label', name);
                label.style.cssText = 'position:static;display:inline-flex;width:max-content;overflow:visible;' + (size ? 'font-size:' + size + 'px;' : '');
                probe.append(label);
                if (!normal) normal = parseFloat(getComputedStyle(label).fontSize) || 0;
                const width = label.getBoundingClientRect().width;
                label.remove();
                return width;
            }));
            try {
                if (report) {
                    const need = widest(20);
                    return need > 0 ? Math.max(left, Math.ceil((need + 6) / reportView.scale)) : left;
                }
                const full = widest(0);
                if (!(full > 0) || full <= left - 1) return left;
                if (!(normal > ROW_NAME_MIN)) return Math.ceil(full + 1);
                const small = widest(ROW_NAME_MIN);
                if (small > left - 1) { rowNameSize = ROW_NAME_MIN; return Math.ceil(small + 1); }
                // Text grows in step with its size (the padding does not): the largest size whose widest name fits the column.
                const perPx = (full - small) / (normal - ROW_NAME_MIN);
                rowNameSize = Math.max(ROW_NAME_MIN, Math.floor((ROW_NAME_MIN + (left - 1 - small) / perPx) * 10) / 10);
                return left;
            } finally {
                probe.remove();
            }
        }

        function drawPlot(rows, kind) {
            const panelWidth = plotWidthNow();
            // Every group keeps a readable minimum slot (52px, or 13px per bar plus 10px when several bars share
            // a group). If the panel cannot give that, the chart is drawn at the width it needs and scrolls.
            // V2.676: a Download Report copy is shown reportView.scale times larger, so its minimum is counted on the SLIDE: a bar is at least 20px wide there
            // (plus 16px between groups). The 13px-per-bar rule above is for the dashboard's 1:1 drawing; applied to the small drawing it cut 12 months of
            // four bars into two slides although they fit one with 2x larger bars than the dashboard has.
            const minSlot = reportView && reportView.scale && kind === 'bar' ? Math.max(44, (20 * seriesKeys().length + 16) / reportView.scale) : Math.max(52, 13 * seriesKeys().length + 10);
            const width = Math.max(panelWidth, 108 + 26 + rows.length * minSlot);
            // Two series with value + percent need a second text line above and below the bars.
            const twoLines = seriesKeys().length > 1 && state.display === 'both';
            const extra = twoLines ? 14 : 0;
            const hasSub = rows.some(row => row.sub);
            const subRoom = hasSub ? 14 : 0;
            // 3D bars: depth of the chosen style (0 for Flat, and for Line charts). The room for it is added above the
            // plot and to the right, so the plot itself keeps its size.
            const styleDepth = kind === 'bar' ? BAR_STYLES[state.barStyle].depth : 0;
            // Axis names wrap, so the room under the plot depends on the longest name. The column width is
            // estimated from the widest possible left margin, which keeps the layout stable.
            const estSlot = Math.max(20, (width - 108 - 26 - styleDepth) / Math.max(1, rows.length));
            const estEvery = estSlot < 34 ? Math.ceil(34 / estSlot) : 1;
            const wrapWidth = estSlot * estEvery - 6;
            // Names that fit one line at 11px stay as they are; otherwise every name wraps at 9px.
            let labelScale = 1.1;
            let labelLines = rows.map(row => wrapLines(row.label, wrapWidth, labelScale));
            // V2.676: the 9px wrapped names are used only where they still land on 20px or more on the slide (scale 2.23 and up); under that the names stay 11px.
            if (labelLines.some((lines, index) => index % estEvery === 0 && lines.length > 1) && !(reportView && reportView.scale && 9 * reportView.scale < 20.1)) {
                labelScale = 0.9;
                labelLines = rows.map(row => wrapLines(row.label, wrapWidth, labelScale));
            }
            // V2.676: names wrap exactly as on the dashboard (up to 4 lines; V2.675 cut them to two lines, which dropped the end of long names). A report slide that cuts
            // names with an ellipsis says how many in data-aov-cut, and the Download Report gives it fewer groups per slide when that is more than the dashboard cuts.
            const namesCut = labelLines.filter((lines, index) => index % estEvery === 0 && lines.some(line => /…$/.test(line))).length;
            const compactLabels = labelScale < 1;
            const maxLines = Math.max(1, ...labelLines.filter((_, index) => index % estEvery === 0).map(lines => lines.length));
            const lineRoom = (maxLines - 1) * 12;
            // V2.657: Download Report may ask for a taller plot (so the slide is filled) and for wider bars when few groups share the width.
            const planned = reportView && reportView.basis ? reportView.height : 0;
            const barCap = (slotWidth, many) => {
                const base = many ? 66 : 46;
                return reportView && reportView.basis ? Math.max(base, Math.min(120, slotWidth * 0.55)) : base;
            };
            // V2.674: the Download Report copy may ask for a plot SHORTER than the dashboard's 320 (it is drawn small and shown about 2x larger); the dashboard never sets reportView.
            const baseHeight = (planned > 0 ? planned : 320) + extra + subRoom + lineRoom + styleDepth;
            const keys = seriesKeys();
            const shared = keys.every(key => metricOf(key) === metricOf(keys[0]));

            // One honest axis for a single metric. For Both, each series keeps its own scale (Qty and
            // SKU are not comparable), but they share one zero line so the baseline still means zero.
            const scales = {};
            keys.forEach(key => {
                const values = (scaleBasis || rows).map(row => valueOf(row, key)).filter(value => value !== null);
                const high = Math.max(0, ...values);
                const low = Math.min(0, ...values);
                scales[key] = {high, low, span: (high - low) || 1};
            });
            if (shared && keys.length > 1) {
                // Same metric in every series: one common scale, so bars of different periods compare honestly.
                const high = Math.max(...keys.map(key => scales[key].high));
                const low = Math.min(...keys.map(key => scales[key].low));
                keys.forEach(key => { scales[key] = {high, low, span: (high - low) || 1}; });
            }
            const axisKey = keys[0];
            const zeroFraction = Math.max(...keys.map(key => scales[key].high / scales[key].span));

            const tickValues = shared
                ? [scales[axisKey].high, scales[axisKey].high / 2, 0, scales[axisKey].low / 2, scales[axisKey].low]
                    .filter((value, index, all) => all.indexOf(value) === index)
                : [];
            const tickLabels = tickValues.map(value => format(value, axisKey) + (state.display === 'percent' ? '%' : ''));
            const widest = tickLabels.reduce((most, text) => Math.max(most, text.length), 3);
            // At least 88px: the row names (Qty / SKU / Records) sit in this column under the plot.
            // V2.681: and wide enough for the longest of them in full ("RECORDS 2026", "Q1 RECORDS 2025"), see rowNameFit.
            const left = rowNameFit(Math.max(88, shared ? Math.min(108, 24 + widest * 7) : 88));
            // Three or more bars per group (Q1-Q4 side by side): every bar gets its number, written flat (never
            // rotated). Numbers are placed one by one, left to right: each starts right beside its own bar and is
            // pushed outward, one line at a time, until it touches no number already placed (this group or a
            // neighbour). A thin line joins a pushed number to its bar and a white halo keeps it readable where
            // it crosses a bar. The room this needs is added above and below the plot; the plot keeps its height.
            // V2.675: the Download Report copy (reportView.scale) draws the plot small and shows it ~2x larger, so a bar is too narrow for its own number
            // (the dashboard's "fits under its bar" rule then dropped almost every label). There, two bars per group use this same placement too: every bar keeps
            // its number (and %, as the dashboard) and a label that would touch another is pushed outward with a thin leader line - never dropped.
            const reportLabels = Boolean(reportView && reportView.scale);
            const tiered = keys.length >= 3 || (reportLabels && kind === 'bar');
            const lineStep = 11;
            const placement = new Map();
            let topRoom = 0, botRoom = 0;
            if (tiered) {
                const plot0 = baseHeight - (30 + extra + styleDepth) - (76 + subRoom + lineRoom);
                const zero0 = hasNegativeValue(keys, reportLabels ? rows : (scaleBasis || rows)) ? Math.min(plot0 * zeroFraction, plot0 - 34 - extra) : plot0 * zeroFraction;
                const above0 = Math.max(1, zero0), below0 = Math.max(1, plot0 - zero0);
                const lengthRel = (key, value) => {
                    const scale = scales[key];
                    if (value >= 0) return scale.high > 0 ? (value / scale.high) * above0 : 0;
                    return scale.low < 0 ? (Math.abs(value) / Math.abs(scale.low)) * below0 : 0;
                };
                const limit = Math.max(24, Math.min(72, estSlot * 0.92));
                // The report copy lays the numbers out on the columns as they are really drawn (the left margin is known here), not on the estimate.
                const slotNow = reportLabels ? Math.max(1, (width - left - (26 + styleDepth)) / Math.max(1, rows.length)) : estSlot;
                const widthBar = Math.min(barCap(slotNow, true), Math.max(5, (slotNow * 0.9 - (keys.length - 1) * 4) / keys.length));
                const depthEst = Math.min(styleDepth, widthBar * 0.5);
                const placed = {up: [], down: []};
                rows.forEach((row, rowIndex) => {
                    keys.forEach((key, keyIndex) => {
                        const value = valueOf(row, key);
                        if (value === null) return;
                        const keyBase = baseFor(rows, key);
                        let lines;
                        if (reportLabels) {
                            // Same text as the dashboard: value, percent, or both (value over percent) for two bars. A very long number is written K/M; nothing is dropped.
                            const full = format(value, key), number = textWidth(full) <= slotNow * 1.1 ? full : compactNumber(value);
                            if (keys.length === 1) {
                                // One series: the dashboard's own text ("value · %" for Total + %), on one line; written K/M only when far wider than its column.
                                const one = valueText(row, key, keyBase);
                                lines = [textWidth(one) <= slotNow * 1.6 || state.display === 'percent' ? one : (state.display === 'both' ? compactNumber(value) + ' · ' + percentOf(value, keyBase) : compactNumber(value))];
                            } else lines = state.display === 'percent' ? [percentOf(value, keyBase)] : state.display === 'both' && keys.length === 2 ? [number, percentOf(value, keyBase)] : [number];
                        } else {
                            let text = state.display === 'percent' ? percentOf(value, keyBase) : format(value, key);
                            if (textWidth(text) * 0.95 > limit) text = compactNumber(value);
                            if (textWidth(text) * 0.95 > limit) return;
                            lines = [text];
                        }
                        const x = (rowIndex + 0.5) * slotNow + (keyIndex - (keys.length - 1) / 2) * (widthBar + 4);
                        const side = value >= 0 ? placed.up : placed.down;
                        const length = lengthRel(key, value);
                        const start = value >= 0 ? length + 5 + depthEst : length + 12;
                        // Where a label goes: right beside its bar, pushed outward one line at a time until it touches no label already placed.
                        const settle = written => {
                            const half = reportLabels ? Math.max(...written.map(text => textWidth(text))) * 1.08 / 2 + 3 : Math.max(...written.map(text => textWidth(text))) * 0.95 / 2 + 2;
                            // The number stays inside the plot (never over the axis names at the left or the edge at the right); its leader line stays on the bar.
                            const xs = reportLabels ? Math.min(Math.max(x, half), Math.max(half, slotNow * rows.length - half)) : x;
                            const stack = (written.length - 1) * (reportLabels ? 12 : lineStep);
                            let push = 0;
                            for (let guard = 0; guard < 24; guard++) {
                                const low = start + push - 2, high = start + push + 10 + stack;
                                const clash = side.some(other => Math.abs(other.x - xs) < other.half + half && low < other.high && other.low < high);
                                if (!clash) break;
                                push += lineStep;
                            }
                            return {half, push, xs, low: start + push - 2, high: start + push + 10 + stack};
                        };
                        let written = lines, spot = settle(lines);
                        // V2.675 (report only): when the full number would need a fourth tier, the number is written K/M instead (the exact value stays in the rows
                        // under the chart and in the tooltip), so the label tiers never grow past three lines.
                        if (reportLabels && spot.push > 2 * lineStep && state.display !== 'percent') {
                            const short = keys.length === 1 ? [state.display === 'both' ? compactNumber(value) + ' · ' + percentOf(value, keyBase) : compactNumber(value)]
                                : lines.map((text, index) => index === 0 ? compactNumber(value) : text);
                            if (short.join('|') !== lines.join('|')) { const other = settle(short); if (other.push < spot.push) { written = short; spot = other; } }
                        }
                        const {half, push, low, high} = spot;
                        side.push({x: spot.xs, half, low, high});
                        placement.set(rowIndex + '|' + key, {text: written[0], lines: written, push, shift: spot.xs - x});
                        if (value >= 0) topRoom = Math.max(topRoom, high + 2 - (above0 + 30 + extra + styleDepth));
                        else botRoom = Math.max(botRoom, high + 2 - (below0 + 24));
                    });
                });
                topRoom = Math.max(0, Math.ceil(topRoom));
                botRoom = Math.max(0, Math.ceil(botRoom));
            }
            const height = baseHeight + topRoom + botRoom;
            const right = 26 + styleDepth, top = 30 + extra + styleDepth + topRoom, bottom = 76 + subRoom + lineRoom + botRoom;
            const plotArea = Math.max(80, width - left - right);
            const plotHeight = height - top - bottom;
            // With any negative value, keep at least 34px under the zero line so the negative bar and its
            // label sit inside the plot and never touch the month labels underneath.
            // V2.675: a report slice without a negative number does not keep the 34px under the zero line (the axis still carries the whole list's scale).
            const hasNegative = reportLabels ? hasNegativeValue(keys, rows) : keys.some(key => scales[key].low < 0);
            const zeroY = hasNegative
                ? Math.min(top + plotHeight * zeroFraction, top + plotHeight - 34 - extra)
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
            if (reportLabels && namesCut) svg.setAttribute('data-aov-cut', String(namesCut));
            if (width > panelWidth) { svg.style.width = width + 'px'; svg.style.maxWidth = 'none'; }
            if (planned > 0) svg.style.maxHeight = 'none';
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
            const barWidth = Math.min(barCap(slot, keys.length > 1), Math.max(5, (slot * 0.9 - (keys.length - 1) * 4) / keys.length));
            // Depth of the bars actually drawn: never more than half the bar width, so thin bars stay tidy.
            const bd = Math.min(styleDepth, barWidth * 0.5);
            if (state.barStyle === 'floor' && styleDepth > 0 && kind === 'bar') {
                // Floor plane behind the bars with a small depth tick between groups.
                svg.append(svgNode('polygon', {points: [left, zeroY, left + styleDepth, zeroY - styleDepth, width - right, zeroY - styleDepth, width - right - styleDepth, zeroY].join(' '), class: 'aov-floor'}));
                for (let tick = 0; tick <= rows.length; tick++) {
                    const tx = left + slot * tick;
                    svg.append(svgNode('line', {x1: tx, y1: zeroY, x2: tx + styleDepth, y2: zeroY - styleDepth, class: 'aov-floor-line'}));
                }
            }
            const labelEvery = slot < 34 ? Math.ceil(34 / slot) : 1;
            // V2.675: on a report slide the numbers sit on a layer above every bar, so a bar drawn later never hides the number of an earlier one.
            const labelLayer = reportLabels ? svgNode('g', {class: 'aov-label-layer'}) : svg;
            // Pick the longest text that fits the slot: full, value only, compact (K/M), or none.
            // Exact values are always in the tooltip, the Table view and Download Report.
            // V2.674: the Download Report copy measures a digit at its real width (the 6.9 estimate is for a 12px label in a dashboard column).
            const glyph = reportView && reportView.scale ? 6.2 : 6.9;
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
                    bar3d(svg, centre + offset - barWidth / 2, value < 0 ? zeroY : zeroY - length, barWidth, Math.max(2, length), colorFor(key, value), bd,
                        row.full_label + ' · ' + (defs[key] ? defs[key].label : key) + ' ' + format(value, key), state.barStyle === 'deep' && value >= 0);

                    // Two series: every bar carries its own number (and %) in its series colour, so the
                    // reader always knows which bar is Qty and which is SKU. Short text, so neighbours never touch.
                    if (tiered) {
                        const place = placement.get(index + '|' + key);
                        if (place) {
                            const x = centre + offset;
                            const above = value >= 0;
                            const barEnd = above ? zeroY - length : zeroY + length;
                            const y = above ? barEnd - 5 - bd - place.push : barEnd + 12 + place.push;
                            if (place.push > 0) {
                                labelLayer.append(svgNode('line', {x1: x, x2: x, y1: above ? y + 2 : y - 9, y2: above ? barEnd - bd : barEnd, class: 'aov-tier-line', stroke: colorFor(key, value)}));
                            }
                            // The first line is the number, a second one (Total + %) is the percent, nearest the bar (as on the dashboard).
                            const written = place.lines || [place.text];
                            written.forEach((text, lineIndex) => {
                                const node = svgNode('text', {x: x + (place.shift || 0), y: above ? y - (written.length - 1 - lineIndex) * 12 : y + lineIndex * 12, class: 'aov-value aov-value-tier', 'text-anchor': 'middle'});
                                // One series keeps the dashboard's navy; several are written in their own series colour.
                                if (keys.length > 1) node.setAttribute('fill', colorFor(key, value));
                                // 10px like the dashboard's two-bar labels; at the report's scale that is above the 20px slide floor.
                                if (reportLabels) node.style.fontSize = '10px';
                                node.textContent = text;
                                labelLayer.append(node);
                            });
                        }
                    }
                    // Exactly two bars per group keep a number and a percentage above each bar (below).
                    if (keys.length === 2 && !tiered) {
                        const room = barWidth + 6;
                        const base = baseFor(rows, key);
                        const full = format(value, key);
                        // Each line is shown only if it fits under its own bar; what does not fit stays in the
                        // tooltip and in the aligned rows below, so neighbouring labels can never touch.
                        const fits = text => textWidth(text) <= room;
                        const lines = [];
                        if (state.display !== 'percent') {
                            const value1 = textWidth(full) <= room ? full : compactNumber(value);
                            if (fits(value1)) lines.push(value1);
                        }
                        if (state.display !== 'total') {
                            const share = percentOf(value, base);
                            if (fits(share)) lines.push(share);
                        }
                        const x = centre + offset;
                        lines.forEach((text, lineIndex) => {
                            const above = value >= 0;
                            const y = above
                                ? zeroY - length - 6 - bd - (lines.length - 1 - lineIndex) * 12
                                : zeroY + length + 13 + lineIndex * 12;
                            const node = svgNode('text', {x: x, y: y, class: 'aov-value aov-value-small', 'text-anchor': 'middle', fill: colorFor(key, value)});
                            node.textContent = text;
                            svg.append(node);
                        });
                    }
                });

                if (index % estEvery === 0) {
                    const lines = labelLines[index];
                    const firstY = height - bottom + 34 + botRoom;
                    lines.forEach((line, lineIndex) => {
                        const label = svgNode('text', {x: centre, y: firstY + lineIndex * 12, class: 'aov-tick' + (compactLabels ? ' aov-tick-wrap' : ''), 'text-anchor': 'middle'});
                        label.textContent = line;
                        const tip = svgNode('title', {});
                        tip.textContent = row.full_label;
                        label.append(tip);
                        svg.append(label);
                    });
                    // V2.676: on a report slide the second line (the year / period range) is drawn at the size that lands on 20px on the slide (9px is 18.9px at scale 2.1).
                    const subSize = reportView && reportView.scale ? Math.max(9, 20.2 / reportView.scale) : 9;
                    const subText = hasSub ? fitSub(row.sub, wrapWidth * 0.9 / (subSize / 10), row.subAlt) : '';
                    if (subText) {
                        // All second lines sit on one baseline, under the longest name.
                        const subNode = svgNode('text', {x: centre, y: firstY + (maxLines - 1) * 12 + 13, class: 'aov-tick-sub', 'text-anchor': 'middle'});
                        if (subSize > 9) subNode.style.fontSize = subSize.toFixed(2) + 'px';
                        subNode.textContent = subText;
                        const subTip = svgNode('title', {});
                        subTip.textContent = row.full_label;
                        subNode.append(subTip);
                        svg.append(subNode);
                    }
                }

                // Values for the first series only, so the plot stays readable.
                const value = valueOf(row, keys[0]);
                // With two series the bars sit side by side, so labels above them would run into the neighbour bar;
                // the aligned rows under the chart carry the exact values instead.
                const shownText = value === null || keys.length > 1 || tiered ? '' : labelFor(row, value);
                if (shownText) {
                    const length = lengthFor(keys[0], value);
                    const text = svgNode('text', {
                        // Centred over the first series' own bar when two series share the slot.
                        x: centre + (keys.length === 1 ? 0 : -(barWidth + 4) / 2), y: value < 0 ? zeroY + length + 15 : zeroY - length - 8 - bd,
                        class: 'aov-value', 'text-anchor': 'middle',
                    });
                    text.textContent = shownText;
                    svg.append(text);
                }
            });

            if (labelLayer !== svg && labelLayer.childNodes.length) svg.append(labelLayer);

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

            target.append(svg);
            return {left, right, slot, width};
        }

        /* Aligned value rows under the plot, like the Adjustment Summary and Company Performance panels:
         * one row per metric, one cell per column, so every bar has its exact value straight below it. */
        function drawValueRows(rows, geometry) {
            const keys = valueRowKeys();
            const wrap = el('div', 'aov-values');
            wrap.style.paddingRight = geometry.right + 'px';
            if (geometry.width > plotWidthNow() + 1) wrap.style.width = geometry.width + 'px';
            const columns = geometry.left + 'px repeat(' + rows.length + ', minmax(0, 1fr))';
            // V2.674: the Download Report copy is shown about 2x larger, so a column is narrow by its size on the slide (reportView.scale), not by its drawn size.
            const narrow = reportView && reportView.scale ? geometry.slot * reportView.scale < 96 : geometry.slot < 58;
            keys.forEach(key => {
                const line = el('div', 'aov-values-row aov-values-' + metricOf(key));
                line.style.gridTemplateColumns = columns;
                const name = el('div', 'aov-values-label', defs[key] ? defs[key].label : key);
                if (rowNameSize) name.style.fontSize = rowNameSize + 'px';
                line.append(name);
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
            target.append(wrap);
        }

        function drawHorizontal(rows) {
            const keys = seriesKeys();
            const list = el('div', 'aov-rows');
            const maxima = {};
            keys.forEach(key => {
                maxima[key] = Math.max(1, ...(scaleBasis || rows).map(row => {
                    const value = valueOf(row, key);
                    return value === null ? 0 : Math.abs(value);
                }));
            });
            if (keys.every(key => metricOf(key) === metricOf(keys[0]))) {
                const common = Math.max(...keys.map(key => maxima[key]));
                keys.forEach(key => { maxima[key] = common; });
            }
            rows.forEach(row => {
                const line = el('div', 'aov-row');
                const name = el('span', 'aov-row-name', row.label);
                name.title = row.full_label;
                if (row.sub) name.append(el('small', 'aov-row-sub', row.sub));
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
            target.append(list);
        }

        function drawGauge(rows) {
            const key = combinedKeys()[0];
            const base = baseFor(rows, key);
            const wrap = el('div', 'aov-gauge-wrap');
            const svg = svgNode('svg', {viewBox: '0 0 200 118', class: 'aov-gauge', role: 'img'});
            const donut = DONUT_STYLES[state.donutStyle] || DONUT_STYLES.tilt;
            if (donut.depth > 0) {
                const arcs = [];
                let running = 0;
                rows.forEach((row, index) => {
                    const value = valueOf(row, key);
                    if (value === null || base <= 0) return;
                    const length = Math.abs(value) / base * 100;
                    arcs.push({stroke: row.color || PALETTE[index % PALETTE.length], length: length, offset: running,
                        title: row.full_label + ' · ' + format(value, key) + ' · ' + percentOf(value, base)});
                    running += length;
                });
                gauge3d(svg, donut, 100, arcs);
            }
            let offset = 0;
            rows.forEach((row, index) => {
                if (donut.depth > 0) return;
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
            target.append(wrap);
        }

        function drawTable(rows) {
            const keys = yearCompare() ? yearKeys(sideOn() ? combinedKeys() : metricKeys()) : (sideOn() ? valueRowKeys() : metricKeys());
            const table = el('table', 'aov-table');
            const head = el('thead');
            const headRow = el('tr');
            // V2.641: with the years compared, a small gap separates each period (or metric) and the end of the table carries
            // the totals per year and the change between the two years.
            const gapBefore = new Set();
            const extras = [];
            if (yearCompare()) {
                keys.forEach((key, index) => { if (index && (defs[key].metric !== defs[keys[index - 1]].metric || defs[key].period !== defs[keys[index - 1]].period)) gapBefore.add(key); });
                const labels = yearSets.map(set => set.label);
                const newest = labels.slice().sort((a, b) => Number(b) - Number(a));
                (sideOn() ? combinedKeys() : metricKeys()).forEach(metric => {
                    const name = defs[metric] ? defs[metric].label : metric;
                    const totalOf = (row, label) => {
                        let sum = null;
                        (sideOn() ? periodIds() : [null]).forEach(id => {
                            const value = valueOf(row, metric + (id === null ? '' : '@' + id) + '~' + label);
                            if (value !== null) sum = (sum === null ? 0 : sum) + value;
                        });
                        return sum;
                    };
                    if (sideOn()) labels.forEach(label => extras.push({head: 'Total ' + name + ' ' + label, metric: metric, get: row => totalOf(row, label), kind: 'total'}));
                    if (labels.length === 2) {
                        const diff = row => { const a = totalOf(row, newest[0]), b = totalOf(row, newest[1]); return a === null || b === null ? null : a - b; };
                        extras.push({head: name + ' change ' + newest[0] + ' vs ' + newest[1], metric: metric, get: diff, kind: 'change'});
                        extras.push({head: name + ' change %', metric: metric, kind: 'pct', get: row => {
                            const a = totalOf(row, newest[0]), b = totalOf(row, newest[1]);
                            return a === null || b === null || Math.abs(b) < 1e-9 ? null : (a - b) / Math.abs(b) * 100;
                        }});
                    }
                });
            }
            headRow.append(el('th', '', model.seriesNoun === 'group' ? 'Group' : 'Period'));
            keys.forEach(key => { const th = el('th', gapBefore.has(key) ? 'aov-gap' : '', defs[key].label); headRow.append(th); });
            extras.forEach((extra, index) => headRow.append(el('th', 'aov-extra' + (index === 0 || extras[index - 1].metric !== extra.metric ? ' aov-gap' : ''), extra.head)));
            head.append(headRow);
            const body = el('tbody');
            const bases = {};
            keys.forEach(key => { bases[key] = baseFor(rows, key); });
            // V2.629: highest value highlighted - per row among the periods of one metric, or per column when every column is a different metric.
            const metricGroups = {};
            keys.forEach(key => { const metric = metricOf(key); (metricGroups[metric] = metricGroups[metric] || []).push(key); });
            const rowWise = Object.keys(metricGroups).some(metric => metricGroups[metric].length > 1);
            const columnTop = {}, columnLow = {};
            if (!rowWise) keys.forEach(key => { const numbers = rows.map(item => valueOf(item, key)).filter(number => number !== null && isFinite(number)); columnTop[key] = numbers.length ? Math.max(...numbers) : 0; columnLow[key] = numbers.length ? Math.min(...numbers) : 0; });
            rows.forEach(row => {
                const line = el('tr');
                const name = el('td', '', row.label);
                name.title = row.full_label;
                if (row.sub) name.append(el('small', 'aov-table-sub', row.sub));
                line.append(name);
                keys.forEach(key => {
                    const cell = el('td', gapBefore.has(key) ? 'aov-gap' : '', valueText(row, key, bases[key]));
                    if (state.highlight !== 'off') {
                        const number = valueOf(row, key);
                        let highest = false;
                        if (number !== null) {
                            if (rowWise) {
                                const group = metricGroups[metricOf(key)];
                                if (group.length > 1) { const known = group.map(item => valueOf(row, item)).filter(item => item !== null); const top = Math.max(...known); highest = top > 0 && top > Math.min(...known) && number === top; }
                            } else highest = columnTop[key] > 0 && columnTop[key] > columnLow[key] && number === columnTop[key];
                        }
                        if (highest) cell.classList.add('aov-hi');
                    }
                    line.append(cell);
                });
                extras.forEach((extra, index) => {
                    const value = extra.get(row);
                    const cell = el('td', 'aov-extra' + (index === 0 || extras[index - 1].metric !== extra.metric ? ' aov-gap' : '') + (extra.kind !== 'total' && value !== null && value < 0 ? ' negative' : ''));
                    cell.textContent = value === null ? '\u2014' : extra.kind === 'pct' ? (value > 0 ? '+' : '') + value.toFixed(1) + '%' : (extra.kind === 'change' && value > 0 ? '+' : '') + format(value, extra.metric);
                    line.append(cell);
                });
                body.append(line);
            });
            table.append(head, body);
            // V2.687: each metric sums only its visible period/year columns; change columns are never added.
            const totals = window.ORDESKTableTotals;
            totals.complete(table, {rows, display: state.display, format,
                columns: keys.map(key => ({key, label: defs[key].label, metric: metricOf(key), get: row => valueOf(row, key)})).concat(
                    extras.map(extra => ({key: extra.head, label: extra.head, metric: extra.metric, kind: extra.kind, get: extra.get,
                        ...(extra.kind === 'pct' ? {aggregate: list => {
                            const aggregate = {};
                            keys.forEach(key => { aggregate[key] = totals.sum(list.map(row => valueOf(row, key))); });
                            return extra.get(aggregate);
                        }} : {})})))
            });
            target.append(table);
        }

        /* ---------- render ---------- */

        function syncControls() {
            const typeSelect = panel.querySelector('[data-aov-type]');
            if (typeSelect) typeSelect.value = state.type;
            const styleSelect = panel.querySelector('[data-aov-bar-style]');
            if (styleSelect) styleSelect.value = state.barStyle;
            const styleHost = panel.querySelector('[data-aov-bar-style-host]');
            if (styleHost) styleHost.hidden = state.type !== 'bar';
            const donutSelect = panel.querySelector('[data-aov-donut-style]');
            if (donutSelect) donutSelect.value = state.donutStyle;
            const donutHost = panel.querySelector('[data-aov-donut-style-host]');
            if (donutHost) donutHost.hidden = state.type !== 'gauge';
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
            panel.querySelectorAll('[data-aov-hi]').forEach(button => {
                const on = button.dataset.aovHi === state.highlight;
                button.classList.toggle('active', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            const side = sideOn();
            panel.querySelectorAll('[data-aov-color]').forEach(input => {
                input.value = state.colors[input.dataset.aovColor] || input.value;
                const label = input.closest('label');
                if (label) label.hidden = side || yearCompare();
            });
            const periodHost = panel.querySelector('[data-aov-period-colors]');
            if (periodHost) {
                periodHost.hidden = !side || yearCompare();
                if (side && !yearCompare()) {
                    // Rebuilt only when the period list changes, so a picker that is open is never destroyed while dragging.
                    const signature = state.pmode + ':' + periodIds().join(',');
                    if (periodHost.dataset.signature !== signature) {
                        periodHost.dataset.signature = signature;
                        periodHost.textContent = '';
                        periodIds().forEach((id, index) => {
                            const name = periodName(id);
                            const label = document.createElement('label');
                            label.append(document.createTextNode(name));
                            const input = document.createElement('input');
                            input.type = 'color';
                            input.dataset.aovPeriodColor = name;
                            input.setAttribute('aria-label', 'Colour for ' + name);
                            label.append(input);
                            periodHost.append(label);
                        });
                    }
                    periodHost.querySelectorAll('[data-aov-period-color]').forEach((input, index) => {
                        input.value = state.colors.periods[input.dataset.aovPeriodColor] || PERIOD_COLORS[index % PERIOD_COLORS.length];
                    });
                }
            }
            const yearHost = panel.querySelector('[data-aov-year-colors]');
            if (yearHost) {
                yearHost.hidden = !yearSets;
                if (yearSets) {
                    const signature = yearSets.map(set => set.label).join(',');
                    if (yearHost.dataset.signature !== signature) {
                        yearHost.dataset.signature = signature;
                        yearHost.textContent = '';
                        yearSets.forEach(set => {
                            const label = document.createElement('label');
                            label.append(document.createTextNode(set.label));
                            const input = document.createElement('input');
                            input.type = 'color';
                            input.dataset.aovYearColor = set.label;
                            input.setAttribute('aria-label', 'Colour for ' + set.label);
                            label.append(input);
                            yearHost.append(label);
                        });
                    }
                    yearHost.querySelectorAll('[data-aov-year-color]').forEach(input => { input.value = yearColor(input.dataset.aovYearColor); });
                }
            }
            const viewHost = panel.querySelector('[data-aov-yview-host]');
            if (viewHost) {
                viewHost.hidden = !yearSets;
                panel.querySelectorAll('[data-aov-yview]').forEach(button => {
                    const on = button.dataset.aovYview === state.yview;
                    button.classList.toggle('active', on);
                    button.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
            }
            const layoutHost = panel.querySelector('[data-aov-ylayout-host]');
            if (layoutHost) {
                layoutHost.hidden = !yearSets || yearCompare();
                panel.querySelectorAll('[data-aov-ylayout]').forEach(button => {
                    const on = button.dataset.aovYlayout === state.ylayout;
                    button.classList.toggle('active', on);
                    button.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
            }
            if (hasPeriods) {
                panel.querySelectorAll('[data-aov-compare]').forEach(button => {
                    const on = button.dataset.aovCompare === (sideOn() ? 'side' : 'combined');
                    button.classList.toggle('active', on);
                    button.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                panel.querySelectorAll('[data-aov-pmode]').forEach(button => {
                    const on = button.dataset.aovPmode === state.pmode;
                    button.classList.toggle('active', on);
                    button.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                const host = panel.querySelector('[data-aov-pperiod-options]');
                if (host && host.dataset.mode !== state.pmode) {
                    host.dataset.mode = state.pmode;
                    host.textContent = '';
                    const items = state.pmode === 'quarterly' ? [1, 2, 3, 4].map(n => [n, 'Q' + n]) : MONTHS.map((name, index) => [index + 1, name]);
                    items.forEach(([value, label]) => {
                        const wrap = document.createElement('label');
                        const box = document.createElement('input');
                        box.type = 'checkbox';
                        box.value = String(value);
                        box.setAttribute('data-aov-pperiod-option', '');
                        const text = document.createElement('span');
                        text.textContent = label;
                        wrap.append(box, text);
                        host.append(wrap);
                    });
                    const title = panel.querySelector('[data-aov-pperiod-host] .trend-control-label');
                    if (title) title.textContent = state.pmode === 'quarterly' ? 'Quarters' : 'Months';
                }
                const picked = state.psel[state.pmode];
                panel.querySelectorAll('[data-aov-pperiod-option]').forEach(box => { box.checked = !picked || picked.includes(Number(box.value)); });
                const pcount = panel.querySelector('[data-aov-pperiod-count]');
                if (pcount) {
                    const total = state.pmode === 'quarterly' ? 4 : 12;
                    pcount.textContent = (picked ? picked.length : total) + ' of ' + total + (state.pmode === 'quarterly' ? ' quarters' : ' months');
                }
            }
            panel.querySelectorAll('[data-aov-period-option]').forEach(box => { box.checked = !state.hidden.includes(box.value); });
            const count = panel.querySelector('[data-aov-period-count]');
            if (count) count.textContent = visible().length + ' of ' + model.rows.length + ' ' + model.periodNoun;
            const chips = panel.querySelector('[data-aov-chips]');
            if (chips) {
                const subset = visible().length < model.rows.length ? ' (' + visible().length + ' of ' + model.rows.length + ')' : '';
                const metricLabel = state.metric === 'both'
                    ? (defs[primaryKey].label + ' + ' + defs[secondaryKey].label)
                    : (defs[state.metric] ? defs[state.metric].label : state.metric);
                const parts = [TYPES[state.type] + (state.type === 'bar' && state.barStyle !== 'flat' || state.type === 'gauge' && state.donutStyle !== 'flat' ? ' 3D' : '') + subset, metricLabel, DISPLAYS[state.display]];
                if (hasPeriods) parts.unshift((state.pmode === 'quarterly' ? 'Quarterly' : 'Monthly') + (sideOn() ? ' side by side' : ''));
                chips.textContent = parts.join(' · ');
            }
            // The shared sort script reads this to label its basis.
            panel.dataset.summaryMetric = state.metric === 'both' ? 'qty' : state.metric;
            panel.dataset.recordDisplay = state.display;
            // Named apart from the [data-aov-type] control: a state attribute on the panel would
            // otherwise be matched by closest() when a control inside the panel fires.
            panel.dataset.aovChartType = state.type;
        }

        // V2.637: one block per year, each drawn from that year's own numbers on one shared scale, so the years compare honestly.
        function drawKind(list, kind) {
            if (kind === 'table') drawTable(list);
            else if (kind === 'horizontal') drawHorizontal(plotRows(list));
            else if (kind === 'gauge') drawGauge(list);
            else drawValueRows(list, drawPlot(plotRows(list), kind === 'line' ? 'line' : 'bar'));
        }
        // V2.676b: Download Report only. The slides of a long list share the scale of the whole list, so one very large group leaves every other slide
        // with flat bars. When the tallest bar of a slide would reach less than FLAT_BELOW of its axis, that slide is drawn on its own scale (its axis
        // still shows the numbers, and the slide says so). The dashboard never sends reportView, so it is untouched.
        const FLAT_BELOW = 0.4;
        function reportFlat(slice, basis) {
            if (!reportView || !reportView.scale || !slice.length || !basis || !basis.length) return false;
            const top = (list, key) => Math.max(0, ...list.map(row => { const value = valueOf(row, key); return value === null ? 0 : Math.abs(value); }));
            const ratio = Math.max(0, ...seriesKeys().map(key => { const all = top(basis, key); return all > 0 ? top(slice, key) / all : 1; }));
            return ratio < FLAT_BELOW;
        }
        function drawYears(rows, kind) {
            const every = yearSets.map(set => ({set: set, rows: yearRowsFor(set, rows)}));
            // V2.674: Download Report asks for one year at a time; the scale still comes from every year (and every group of the whole list).
            const only = reportView && reportView.year && reportView.basis ? every.filter(part => String(part.set.label) === reportView.year) : [];
            const parts = only.length ? only : every;
            const count = parts.length;
            const available = plotWidthNow();
            const sliceScale = every.reduce((all, part) => all.concat(plotRows(part.rows)), []);
            scaleBasis = only.length ? yearSets.reduce((all, set) => all.concat(plotRows(yearRowsFor(set, reportView.basis.raw))), []) : sliceScale;
            // V2.676b: a Download Report slide whose bars would be flat on the scale of the whole list (one huge group elsewhere) uses its own scale.
            if (only.length && reportFlat(sliceScale, scaleBasis)) { scaleBasis = sliceScale; reportView.own = true; }
            const minSlot = Math.max(52, 13 * seriesKeys().length + 10);
            const need = 108 + 26 + rows.length * minSlot + 24;
            const gap = 14;
            let side;
            if (only.length) side = false;
            else if (state.ylayout === 'side') side = true;
            else if (state.ylayout === 'stack') side = false;
            else if (kind === 'table') side = false;
            else if (kind === 'bar' || kind === 'line') side = need * count + gap * (count - 1) <= available;
            else side = available >= (kind === 'gauge' ? 320 : 520) * count;
            const holder = el('div', 'aov-years ' + (side ? 'aov-years-side' : 'aov-years-stack'));
            mount.append(holder);
            const slotWidth = side ? Math.floor((available - gap * (count - 1)) / count) : available;
            parts.forEach(part => {
                const block = el('section', 'aov-year-block');
                block.style.setProperty('--yc', yearColor(part.set.label));
                block.dataset.year = part.set.label;
                const head = el('header', 'aov-year-head');
                const dot = el('i');
                dot.style.background = yearColor(part.set.label);
                head.append(dot, el('strong', '', part.set.label), el('small', '', part.set.label + ' only, not added to the other year'));
                const body = el('div', 'aov-year-body');
                block.append(head, body);
                holder.append(block);
                target = body;
                sectionWidth = Math.max(300, slotWidth - 26);
                if (only.length && reportView && reportView.basis) { const own = yearRowsFor(part.set, reportView.basis.raw); reportView.yearBasis = {raw: own, plot: plotRows(own)}; }
                try { drawKind(part.rows, kind); } finally { target = mount; sectionWidth = 0; if (reportView) reportView.yearBasis = null; }
            });
            scaleBasis = null;
            return parts;
        }

        function render() {
            state.sort = panel.dataset.dashboardSortOrder || state.sort;
            // V2.637: saved first, so a drawing problem can never lose a colour or setting that was just chosen.
            saveState();
            const ordering = ordered();
            const comparing = yearCompare();
            const fullRows = comparing ? compareRows(ordering) : ordering;
            const kind = state.type;
            // V2.657: Download Report (its own off-screen copy only) can draw just some of the groups, on the scale and shares of the whole list.
            // V2.674: the years drawn apart (Year view = Separate) are cut one year at a time (reportView.year), each on the shared scale of all the years.
            const sliced = reportView && (kind === 'bar' || kind === 'line') && (!(yearSets && !comparing) || reportView.year) ? reportView : null;
            if (reportView) { reportView.basis = null; reportView.own = false; }
            let rows = fullRows;
            if (sliced) {
                sliced.basis = {raw: fullRows, plot: null};
                sliced.basis.plot = plotRows(fullRows);
                rows = fullRows.slice(sliced.from, sliced.to);
            }
            mount.textContent = '';
            syncControls();
            drawLegend(rows);
            let yearParts = null;
            // V2.639: a saved choice (a period or group switched off in Graph Options) is kept in this browser only, so two users can see different
            // numbers. Say so on the chart itself, with one click back to everything.
            if (legendHost) {
                const hiddenNow = model.rows.filter(row => state.hidden.includes(row.label)).length;
                // V2.658 (universal dashboard standard): a chosen period / quarter is a filter the reader already sees (chips, axis, legend), so it needs no
                // notice. The note is only for groups that were switched off.
                if (hiddenNow) {
                    const total = model.rows.length;
                    const parts = [];
                    if (hiddenNow) parts.push((total - hiddenNow) + ' of ' + total + ' ' + model.periodNoun + ' shown');
                    const note = el('span', 'aov-filter-note');
                    note.append(document.createTextNode('Not everything is shown: ' + parts.join(', ') + '. '));
                    const reset = el('button', 'aov-showall', 'Show all');
                    reset.type = 'button';
                    reset.setAttribute('data-aov-showall', '');
                    note.append(reset);
                    legendHost.append(note);
                }
            }
            if (legendHost && yearCfg && yearNote === 'loading') legendHost.append(el('small', '', 'Loading each year separately...'));
            if (legendHost && yearCfg && yearNote === 'failed') legendHost.append(el('small', '', 'The years could not be loaded separately, so these numbers are the selected years combined. Reload to try again.'));
            if (legendHost && yearCfg && yearNote.indexOf('same') === 0) legendHost.append(el('small', 'aov-filter-note', 'The server returned the same numbers for every year, so the years are NOT split here. These numbers are the selected years combined. Please tell the developer' + (yearNote.indexOf(':') > 0 ? ' (source: ' + yearNote.slice(5) + ')' : '') + '.'));
            if (legendHost && yearCfg && yearNote.indexOf('wrong:') === 0) {
                const bits = yearNote.split(':');
                legendHost.append(el('small', 'aov-filter-note', 'Asked for ' + bits[1] + ' only, but the server answered with ' + bits[2] + '. The years are NOT split here; these numbers are the selected years combined. Please tell the developer.'));
            }
            if (!rows.length) {
                mount.append(el('div', 'empty', 'Choose at least one ' + (model.seriesNoun === 'group' ? 'group' : 'period') + ' in Graph Options to show this graph.'));
            } else if (yearSets && !comparing) {
                yearParts = drawYears(rows, kind);
            } else if (kind === 'table') drawTable(rows);
            else if (kind === 'horizontal') drawHorizontal(plotRows(rows));
            else if (kind === 'gauge') drawGauge(rows);
            else {
                if (sliced) scaleBasis = sliced.basis.plot;
                if (sliced && reportFlat(plotRows(rows), scaleBasis)) { scaleBasis = null; sliced.own = true; }
                let geometry;
                try { geometry = drawPlot(plotRows(rows), state.type === 'line' ? 'line' : 'bar'); } finally { scaleBasis = null; }
                drawValueRows(rows, geometry);
                // More groups than the panel can show at a readable size: the chart keeps the type the user chose and
                // scrolls sideways inside the panel (names, numbers and rows scroll together).
                if (geometry.width > plotWidthNow() + 1 && legendHost) legendHost.append(el('small', '', rows.length + ' groups: scroll sideways to see them all, or choose Horizontal Bar for a list.'));
            }
            if (reportView && reportView.own && legendHost) legendHost.append(el('small', 'aov-filter-note', 'Scale fitted to this slide.'));
            if (comparing) yearParts = yearSets.map(set => ({set: set, rows: yearRowsFor(set, ordering)}));
            panel.dispatchEvent(new CustomEvent('aov:rows', {bubbles: true, detail: {id: model.id, metric: state.metric, rows: baseRows(), shown: rows}}));
            // What is on screen, for Download Report. Values only, no markup.
            root.dataset.adjShown = JSON.stringify({
                metric: state.metric, display: state.display, type: kind, barStyle: kind === 'bar' ? state.barStyle : 'flat', donutStyle: kind === 'gauge' ? state.donutStyle : 'flat', highlight: state.highlight, periodColors: sideOn() ? state.colors.periods : {},
                seriesNoun: model.seriesNoun, metricDefs: sideOn() ? valueRowKeys0().map(key => defs[key]) : model.metricDefs,
                rows: yearParts ? yearParts.reduce((all, part) => all.concat(part.rows.map(row => Object.assign({}, row, {label: row.label + ' ' + part.set.label, full_label: (row.full_label || row.label) + ' · ' + part.set.label, sub: row.sub && row.sub !== part.set.label ? row.sub : part.set.label}))), []) : rows,
                years: yearParts ? yearParts.map(part => part.set.label) : [],
                period: hasPeriods ? (state.pmode === 'quarterly' ? 'Quarterly' : 'Monthly') + ' · ' + (state.psel[state.pmode] ? state.psel[state.pmode].map(n => (state.pmode === 'quarterly' ? 'Q' + n : MONTHS[n - 1])).join(', ') : (state.pmode === 'quarterly' ? 'All quarters' : 'All months')) : '',
            });
            saveState();
        }

        /* ---------- events ---------- */

        // Colour pickers apply live while dragging (input) and are saved on every render.
        panel.addEventListener('input', event => {
            const metricColour = event.target.closest('[data-aov-color]');
            if (metricColour) { state.colors[metricColour.dataset.aovColor] = metricColour.value; render(); return; }
            const periodColour = event.target.closest('[data-aov-period-color]');
            if (periodColour && PERIOD_LABELS.test(periodColour.dataset.aovPeriodColor)) { state.colors.periods[periodColour.dataset.aovPeriodColor] = periodColour.value; render(); return; }
            const yearColour = event.target.closest('[data-aov-year-color]');
            if (yearColour && YEAR_LABEL.test(yearColour.dataset.aovYearColor)) { state.colors.years[yearColour.dataset.aovYearColor] = yearColour.value; render(); }
        });
        panel.addEventListener('change', event => {
            const type = event.target.closest('[data-aov-type]');
            if (type) { if (TYPES[type.value]) state.type = type.value; render(); return; }
            const donutStyle = event.target.closest('[data-aov-donut-style]');
            if (donutStyle) { if (DONUT_STYLES[donutStyle.value]) state.donutStyle = donutStyle.value; render(); return; }
            const barStyle = event.target.closest('[data-aov-bar-style]');
            if (barStyle) { if (BAR_STYLES[barStyle.value]) state.barStyle = barStyle.value; render(); return; }
            const colour = event.target.closest('[data-aov-color]');
            if (colour) { state.colors[colour.dataset.aovColor] = colour.value; render(); return; }
            const periodColour = event.target.closest('[data-aov-period-color]');
            if (periodColour && PERIOD_LABELS.test(periodColour.dataset.aovPeriodColor)) { state.colors.periods[periodColour.dataset.aovPeriodColor] = periodColour.value; render(); return; }
            const yearColour = event.target.closest('[data-aov-year-color]');
            if (yearColour && YEAR_LABEL.test(yearColour.dataset.aovYearColor)) { state.colors.years[yearColour.dataset.aovYearColor] = yearColour.value; render(); return; }
            const periodBox = event.target.closest('[data-aov-pperiod-option]');
            if (periodBox) {
                const max = state.pmode === 'quarterly' ? 4 : 12;
                const picked = [...panel.querySelectorAll('[data-aov-pperiod-option]')].filter(box => box.checked).map(box => Number(box.value));
                // Nothing ticked would mean an empty chart; treat it as all, like the Charges period picker.
                state.psel[state.pmode] = picked.length === 0 || picked.length === max ? null : picked;
                render();
                return;
            }
            const option = event.target.closest('[data-aov-period-option]');
            if (option) {
                state.hidden = [...panel.querySelectorAll('[data-aov-period-option]')].filter(box => !box.checked).map(box => box.value);
                render();
            }
        });

        panel.addEventListener('click', event => {
            const viewButton = event.target.closest('[data-aov-yview]');
            if (viewButton) { state.yview = viewButton.dataset.aovYview === 'separate' ? 'separate' : 'compare'; render(); return; }
            if (event.target.closest('[data-aov-showall]')) { state.hidden = []; state.psel[state.pmode] = null; render(); return; }
            const layoutButton = event.target.closest('[data-aov-ylayout]');
            if (layoutButton) { state.ylayout = ['side', 'stack'].includes(layoutButton.dataset.aovYlayout) ? layoutButton.dataset.aovYlayout : 'auto'; render(); return; }
            const compareButton = event.target.closest('[data-aov-compare]');
            if (compareButton) { state.compare = compareButton.dataset.aovCompare === 'side' ? 'side' : 'combined'; render(); return; }
            const modeButton = event.target.closest('[data-aov-pmode]');
            if (modeButton) { state.pmode = modeButton.dataset.aovPmode === 'quarterly' ? 'quarterly' : 'monthly'; state.compare = null; render(); return; }
            if (event.target.closest('[data-aov-pperiod-all]') || event.target.closest('[data-aov-pperiod-none]')) { state.psel[state.pmode] = null; render(); return; }
            const metricButton = event.target.closest('[data-aov-metric]');
            if (metricButton) { state.metric = metricButton.dataset.aovMetric; render(); return; }
            const highlightButton = event.target.closest('[data-aov-hi]');
            if (highlightButton) { state.highlight = highlightButton.dataset.aovHi === 'off' ? 'off' : 'on'; render(); return; }
            const displayButton = event.target.closest('[data-aov-display]');
            if (displayButton) { state.display = displayButton.dataset.aovDisplay; render(); return; }
            if (event.target.closest('[data-aov-period-all]')) { state.hidden = []; render(); return; }
            if (event.target.closest('[data-aov-period-none]')) { state.hidden = model.rows.map(row => row.label); render(); return; }
            if (event.target.closest('[data-aov-reset-colors]')) { state.colors = freshColors(); render(); return; }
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

        // V2.657: Download Report asks its own hidden copy of this page to draw only some of the groups ({from, to}) and, optionally, a taller plot
        // ({height}) so a long list can continue over several slides. {detail: null} puts the chart back. The dashboard itself never sends this.
        panel.addEventListener('aov:report-view', event => {
            const detail = event.detail;
            reportView = detail && Number.isFinite(Number(detail.to))
                ? {from: Math.max(0, Number(detail.from) || 0), to: Number(detail.to), height: Math.max(0, Number(detail.height) || 0), scale: Math.max(0, Number(detail.scale) || 0), year: detail.year ? String(detail.year) : '', basis: null}
                : null;
            render();
        });
        window.addEventListener('pagehide', saveState);

        render();

        // V2.637: fetch each chosen year on its own, then redraw with one block per year.
        if (yearCfg) {
            loadYearData(yearCfg).then(data => {
                const sets = yearCfg.years.map(year => ({year: year, label: String(year), model: (data[year] || {})[model.id]})).filter(set => set.model);
                let note = sets.length === yearCfg.years.length ? '' : 'failed';
                // V2.641: never draw two years that the server did not really separate.
                if (!note) {
                    const wrong = sets.find(set => Array.isArray(set.model.years) && set.model.years.length && JSON.stringify(set.model.years.map(Number)) !== JSON.stringify([set.year]));
                    if (wrong) note = 'wrong:' + wrong.label + ':' + wrong.model.years.join('+');
                }
                if (!note && sets.length > 1) {
                    const signature = set => JSON.stringify([set.model.rows, set.model.periods && set.model.periods.data]);
                    if (sets.every(set => signature(set) === signature(sets[0]))) note = 'same:' + yearCfg.years.map(year => year + '=' + ((data[year] || {}).__source || '?')).join(', ');
                }
                if (note) yearNote = note; else { yearSets = sets; yearNote = ''; }
                render();
            }).catch(() => { yearNote = 'failed'; render(); });
        }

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
    }

    function initAll() {
        document.querySelectorAll('[data-adj-chart]').forEach(initPanel);
        // The shared sort script adds its Sort control to panels it finds; ask it to look again.
        if (window.ORDESKDashboardSort && typeof window.ORDESKDashboardSort.refresh === 'function') window.ORDESKDashboardSort.refresh();
    }
    initAll();

    // The tab loader (adjustment_tabs.js) swaps the whole #adjustmentDashboardContent without running
    // scripts, so watch for the new content and draw its charts straight away - no reload needed.
    const dashboardRoot = document.getElementById('adjustmentDashboardContent');
    if (window.MutationObserver && dashboardRoot && dashboardRoot.parentElement) {
        new MutationObserver(changes => {
            const added = changes.some(change => Array.from(change.addedNodes).some(node => node.nodeType === 1
                && (node.id === 'adjustmentDashboardContent' || (node.querySelector && node.querySelector('[data-adj-chart]')))));
            if (added) initAll();
        }).observe(dashboardRoot.parentElement, {childList: true});
    }
})();
