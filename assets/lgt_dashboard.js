/* V2.1009 LGT Approvals Dashboard. Period picker + 3D bar engine come from assets/audit_directory_insights.js (window.ORDESKAuditDirectory);
 * Graph Options use the shared cov-options look. Counting is done here from the PHP model (ca_dash_model): period = date submitted. */
(() => {
    'use strict';
    const A = window.ORDESKAuditDirectory;
    const root = document.querySelector('[data-lgt-dash]');
    if (!root || !A) return;
    const $ = (s, r = document) => r.querySelector(s);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const NS = 'http://www.w3.org/2000/svg';
    const svn = (t, a) => { const n = document.createElementNS(NS, t); for (const k in a) n.setAttribute(k, String(a[k])); return n; };
    const model = JSON.parse(root.dataset.model);
    const STATUS = [['PENDING', 'Pending', '#8a5300'], ['APPROVED', 'Approved', '#1d6f45'], ['RETURNED', 'Returned', '#244a95'], ['DECLINED', 'Declined', '#a3261a']];
    const TYPES = [['bar', 'Bar'], ['line', 'Line'], ['table', 'Table']];
    const prefKey = 'ordesk.lgt_dashboard:' + (root.dataset.user || '0') + ':v1';
    const defaults = () => ({...A.periodDefaults(), type: 'bar', barStyle: 'extruded', labels: 'on', colors: {}});
    let state = defaults();
    try { state = {...state, ...JSON.parse(localStorage.getItem(prefKey) || '{}')}; } catch (_) { /* storage blocked: defaults */ }
    const normalize = () => {
        A.normalizePeriods(model, state);
        if (!TYPES.some(t => t[0] === state.type)) state.type = 'bar';
        if (!A.BAR_STYLES.some(s => s[0] === state.barStyle)) state.barStyle = 'extruded';
        if (!['on', 'off'].includes(state.labels)) state.labels = 'on';
        if (!state.colors || typeof state.colors !== 'object' || Array.isArray(state.colors)) state.colors = {};
    };
    const save = () => { try { localStorage.setItem(prefKey, JSON.stringify(state)); } catch (_) { /* ignore */ } };
    const colorOf = code => /^#[0-9a-f]{6}$/i.test(state.colors[code] || '') ? state.colors[code] : STATUS.find(s => s[0] === code)[2];
    const mon = full => state.period === 'monthly' ? full.split(' ')[0] : full.replace(/ \d{4}$/, '');

    function compute() {
        const rows = A.chosenPeriods(model, state);
        const per = rows.map(p => {
            const counts = Object.fromEntries(STATUS.map(s => [s[0], 0]));
            model.rows.forEach(r => { if (r.d >= p.start && r.d <= p.end) counts[r.s]++; });
            return {p, counts, total: STATUS.reduce((n, s) => n + counts[s[0]], 0)};
        });
        const inScope = model.rows.filter(r => rows.some(p => r.d >= p.start && r.d <= p.end));
        const tally = key => Object.entries(inScope.reduce((m, r) => (m[r[key]] = (m[r[key]] || 0) + 1, m), {})).sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]));
        const totals = Object.fromEntries(STATUS.map(s => [s[0], per.reduce((n, x) => n + x.counts[s[0]], 0)]));
        return {rows, per, totals, total: inScope.length, byType: tally('t'), bySection: tally('r')};
    }

    function kpis(c) {
        const card = (label, n, color) => `<div class="ap-stat"><span class="ap-stat-label">${label}</span><span class="ap-stat-value"${color ? ` style="color:${color}"` : ''}>${n}</span></div>`;
        $('[data-ld-kpis]', document).innerHTML = card('Total', c.total) + STATUS.map(s => card(s[1], c.totals[s[0]], colorOf(s[0]))).join('');
    }

    function hbars(host, list, empty) {
        const max = Math.max(1, ...list.map(x => x[1]));
        host.innerHTML = list.length ? list.map(([name, n]) => `<div class="cea-hb"><span>${esc(name)}</span><div class="cea-hbar"><b style="width:${Math.round(n / max * 100)}%"></b></div><strong>${n}</strong></div>`).join('') : `<p class="ap-muted">${empty}</p>`;
    }

    // Wide screens: grouped 3D bars (Charges look, value label above with a white halo). Phones: one block per period (horizontal), because 12 months of bars are unreadable at 390px.
    function drawSvg(host, c, W) {
        const H = 320, base = H - 40, left = 44, n = c.per.length;
        const max = Math.max(1, ...c.per.flatMap(x => STATUS.map(s => x.counts[s[0]])));
        const sc = A.niceScale(max, false), plot = base - 34, k = STATUS.length;
        const svg = svn('svg', {viewBox: `0 0 ${W} ${H}`, width: W, height: H, role: 'img', 'aria-label': 'Requests per period by status'});
        svg.style.display = 'block';
        for (let v = 0; v <= sc.top; v += sc.step) {
            const y = base - v / sc.top * plot;
            svg.append(svn('line', {x1: left, x2: W - 8, y1: y, y2: y, stroke: '#e6e9f0'}));
            const t = svn('text', {x: left - 8, y: y + 4, 'font-size': 11, fill: '#5b6577', 'text-anchor': 'end'}); t.textContent = v; svg.append(t);
        }
        const slot = (W - left - 12) / n, gap = 3;
        const bw = Math.max(5, Math.min(34, Math.floor((slot - 14) / k) - gap));
        const grp = k * bw + (k - 1) * gap, face = {left, right: W - 8, zero: base, done: false};
        const longOk = slot >= 78;
        c.per.forEach((x, i) => {
            const x0 = left + i * slot + (slot - grp) / 2;
            if (state.type === 'bar') {
                STATUS.forEach(([code, label], j) => {
                    const v = x.counts[code]; if (!v) return;
                    const top = base - v / sc.top * plot, x1 = x0 + j * (bw + gap), col = colorOf(code);
                    const tip = svn('title', {}); tip.textContent = `${x.p.full} · ${label}: ${v}`;
                    const d = A.drawBar(svg, state.barStyle, x1, x1 + bw, top, base, col, {}, tip, face);
                    if (state.labels === 'on') {
                        const t = svn('text', {x: x1 + bw / 2 + d / 2, y: top - d - 5, 'font-size': bw < 12 ? 10 : 12, 'font-weight': 800, 'text-anchor': 'middle', fill: col, stroke: '#fff', 'stroke-width': 3, 'paint-order': 'stroke'});
                        t.textContent = v; svg.append(t);
                    }
                });
            }
            const lx = left + i * slot + slot / 2;
            const lab = svn('text', {x: lx, y: H - 14, 'font-size': 12, fill: '#3a4458', 'text-anchor': 'middle'});
            lab.textContent = longOk ? mon(x.p.full) : x.p.label; svg.append(lab);
        });
        if (state.type === 'line') {
            STATUS.forEach(([code, label]) => {
                const pts = c.per.map((x, i) => [left + i * slot + slot / 2, base - x.counts[code] / sc.top * plot, x.counts[code]]);
                const col = colorOf(code);
                svg.append(svn('polyline', {points: pts.map(p => p[0] + ',' + p[1]).join(' '), fill: 'none', stroke: col, 'stroke-width': 2.5, 'stroke-linejoin': 'round'}));
                pts.forEach((p, i) => {
                    const dot = svn('circle', {cx: p[0], cy: p[1], r: 4, fill: col, stroke: '#fff', 'stroke-width': 1.5});
                    const tip = svn('title', {}); tip.textContent = `${c.per[i].p.full} · ${label}: ${p[2]}`; dot.append(tip); svg.append(dot);
                    if (state.labels === 'on' && p[2]) {
                        const t = svn('text', {x: p[0], y: p[1] - 9, 'font-size': 12, 'font-weight': 800, 'text-anchor': 'middle', fill: col, stroke: '#fff', 'stroke-width': 3, 'paint-order': 'stroke'});
                        t.textContent = p[2]; svg.append(t);
                    }
                });
            });
        }
        host.replaceChildren(svg);
    }

    function drawRows(host, c) {
        const max = Math.max(1, ...c.per.flatMap(x => STATUS.map(s => x.counts[s[0]])));
        host.innerHTML = c.per.map(x => `<div class="ld-row"><div class="ld-rh"><strong>${esc(x.p.full)}</strong><span>${x.total ? x.total : 'No requests'}</span></div>${x.total ? STATUS.map(([code, label]) => `<div class="ld-line"><span>${label}</span><span class="cea-hbar" title="${esc(x.p.full + ' · ' + label + ': ' + x.counts[code])}"><b style="width:${x.counts[code] / max * 100}%;background:${colorOf(code)}"></b></span><strong style="color:${colorOf(code)}">${x.counts[code]}</strong></div>`).join('') : ''}</div>`).join('');
    }

    function values(c) {
        const short = {PENDING: 'Pend.', APPROVED: 'Appr.', RETURNED: 'Ret.', DECLINED: 'Decl.'};
        const head = '<th scope="col">Period</th>' + STATUS.map(s => `<th scope="col"><span class="ld-f">${s[1]}</span><span class="ld-s" aria-hidden="true">${short[s[0]]}</span></th>`).join('') + '<th scope="col">Total</th>';
        const body = c.per.map(x => `<tr><th scope="row">${esc(mon(x.p.full))}</th>${STATUS.map(s => `<td>${x.counts[s[0]]}</td>`).join('')}<td><strong>${x.total}</strong></td></tr>`).join('');
        const foot = `<tr><th scope="row">Total</th>${STATUS.map(s => `<td>${c.totals[s[0]]}</td>`).join('')}<td><strong>${c.total}</strong></td></tr>`;
        $('[data-ld-values]').innerHTML = c.per.length ? `<table class="ld-table"><caption>Period values (${c.per.length})</caption><thead><tr>${head}</tr></thead><tbody>${body}</tbody><tfoot>${foot}</tfoot></table>` : '';
    }

    function options() {
        const sel = (k, l, o) => `<label class="cov-type-label" data-gk-host="${k}">${l}<select data-gk="${k}" aria-label="${l}">${o.map(([x, y]) => `<option value="${x}"${String(state[k]) === x ? ' selected' : ''}>${y}</option>`).join('')}</select></label>`;
        const sw = (k, l, o) => `<div class="cov-label-controls" data-gk-host="${k}"><span>${l}</span><div role="group" aria-label="${l}">${o.map(([x, y]) => `<button type="button" data-gk="${k}" data-gv="${x}" aria-pressed="${String(state[k]) === x}">${y}</button>`).join('')}</div></div>`;
        const sections = [
            ['Chart', sel('type', 'Chart Type', TYPES) + sel('barStyle', 'Bar style', A.BAR_STYLES)],
            ['Display', sw('labels', 'Value labels', [['on', 'ON'], ['off', 'OFF']])],
            ['Colors', `<div class="adir-color-list"><span>Series colors</span>${STATUS.map(s => `<label><input type="color" data-gcol="${s[0]}" value="${colorOf(s[0])}" aria-label="${s[1]} color">${s[1]}</label>`).join('')}<button type="button" class="adir-color-reset" data-gcol-reset>Reset colors</button></div>`]
        ];
        const go = $('[data-go]');
        const open = go.querySelector('details[open]')?.dataset.t || 'Chart';
        go.innerHTML = sections.map(([t, h]) => `<details class="adir-accordion" data-t="${t}"${t === open ? ' open' : ''}><summary>${t}</summary><div class="adir-option-fields">${h}</div></details>`).join('');
        go.querySelectorAll('details').forEach(d => d.addEventListener('toggle', () => { if (d.open) go.querySelectorAll('details').forEach(o => { if (o !== d) o.open = false; }); }));
        const hide = (k, h) => { const el = go.querySelector(`[data-gk-host="${k}"]`); if (el) el.hidden = h; };
        hide('barStyle', state.type !== 'bar'); hide('labels', state.type === 'table');
    }

    let sync = null, lastW = 0;
    function render(rebuildOptions) {
        normalize();
        const c = compute();
        const rows = c.rows;
        $('[data-ld-title]').textContent = state.period === 'yearly' ? 'Requests Summary' : state.periodYear + ' Requests Summary';
        $('[data-ld-caption]').textContent = 'Requests per period by status. ' + A.periodCaption(model, state);
        $('[data-ld-legend]').innerHTML = STATUS.map(s => `<li><i style="background:${colorOf(s[0])}"></i>${s[1]}</li>`).join('');
        kpis(c);
        const host = $('[data-ld-chart]');
        const W = Math.floor(host.getBoundingClientRect().width) || 700;
        lastW = W;
        if (!rows.length) host.innerHTML = '<div class="cea-empty"><strong>No period selected.</strong>Pick at least one period, or press All.</div>';
        else if (state.type === 'table') host.replaceChildren();
        else if (W < 640) drawRows(host, c);
        else drawSvg(host, c, W);
        values(c);
        hbars($('[data-ld-type]'), c.byType, 'No requests in these periods.');
        hbars($('[data-ld-section]'), c.bySection, 'No requests in these periods.');
        if (rebuildOptions !== false) options();
        sync && sync();
        save();
    }

    function csv() {
        const c = compute();
        const q = v => '"' + String(v).replace(/"/g, '""') + '"';
        const lines = [['Period', ...STATUS.map(s => s[1]), 'Total'].map(q).join(',')];
        c.per.forEach(x => lines.push([x.p.full, ...STATUS.map(s => x.counts[s[0]]), x.total].map(q).join(',')));
        lines.push(['Total', ...STATUS.map(s => c.totals[s[0]]), c.total].map(q).join(','));
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + lines.join('\r\n')], {type: 'text/csv;charset=utf-8'}));
        a.download = 'lgt-requests-' + state.period + (state.period === 'yearly' ? '' : '-' + state.periodYear) + '.csv';
        document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    }

    root.addEventListener('click', e => {
        const gv = e.target.closest('[data-gv]');
        if (gv) { state[gv.dataset.gk] = gv.dataset.gv; render(); return; }
        if (e.target.closest('[data-gcol-reset]')) { state.colors = {}; render(); return; }
        if (e.target.closest('[data-ld-reset]')) { state = defaults(); render(); return; }
        if (e.target.closest('[data-ld-done]')) { root.querySelector('details.cov-options')?.removeAttribute('open'); return; }
        if (e.target.closest('[data-ld-csv]')) csv();
    });
    root.addEventListener('change', e => {
        const s = e.target.closest('select[data-gk]');
        if (s) { state[s.dataset.gk] = s.value; render(); return; }
        const col = e.target.closest('[data-gcol]');
        if (col) { state.colors[col.dataset.gcol] = col.value; render(false); }
    });
    normalize();
    sync = A.mountPeriods($('[data-ld-periods]'), model, () => state, () => render());
    const pk = $('details.cov-period-picker'); if (pk) { pk.open = true; const tt = $('.cov-period-picker-title', pk); if (tt) tt.textContent = 'Periods'; }
    render();
    let timer = 0;
    new ResizeObserver(() => { const w = Math.floor($('[data-ld-chart]').getBoundingClientRect().width); if (Math.abs(w - lastW) < 2) return; clearTimeout(timer); timer = setTimeout(() => render(false), 120); }).observe($('[data-ld-chart]'));
})();
