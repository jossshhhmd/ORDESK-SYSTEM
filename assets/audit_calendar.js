/* V2.643: Audit Calendar page helpers - multi-select filter dropdowns, the import busy state,
 * branch auto-fill on the add / edit form, and the delete confirmation. */
(() => {
    'use strict';

    const fields = () => document.querySelectorAll('.ms-field');

    function refresh(field) {
        const boxes = [...field.querySelectorAll('.ms-value input[type="checkbox"]')];
        const checked = boxes.filter(box => box.checked);
        const all = field.querySelector('[data-select-all]');
        if (all) all.checked = boxes.length > 0 && checked.length === boxes.length;
        const summary = field.querySelector('.ms-summary');
        if (!summary) return;
        if (!checked.length || checked.length === boxes.length) summary.textContent = field.dataset.allLabel || 'All';
        else if (checked.length <= 2) summary.textContent = checked.map(box => box.nextElementSibling.textContent).join(', ');
        else summary.textContent = checked.length + ' ' + (field.dataset.plural || 'Selected');
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('.ms-trigger');
        const inside = event.target.closest('.ms-field');
        fields().forEach(field => { if (field !== inside) field.classList.remove('open'); });
        if (trigger) inside.classList.toggle('open');
    });

    document.addEventListener('change', event => {
        const field = event.target.closest('.ms-field');
        if (!field) return;
        if (event.target.matches('[data-select-all]')) {
            field.querySelectorAll('.ms-value input[type="checkbox"]').forEach(box => { box.checked = event.target.checked; });
        }
        refresh(field);
    });

    fields().forEach(refresh);

    document.querySelectorAll('form[data-busy-submit]').forEach(form => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('button[type="submit"]');
            if (button) { button.disabled = true; button.textContent = 'Working...'; }
        });
    });

    /* Typing a known branch code fills the area and company if they are still empty. */
    const entryForm = document.querySelector('.entry-form');
    if (entryForm) {
        let map = {};
        try { map = JSON.parse(entryForm.dataset.branchMap || '{}'); } catch (_) { map = {}; }
        const branch = entryForm.querySelector('[name="branch_code"]');
        const area = entryForm.querySelector('[name="area"]');
        const company = entryForm.querySelector('[name="company"]');
        if (branch) branch.addEventListener('change', () => {
            const known = map[branch.value.trim().toUpperCase()];
            if (!known) return;
            if (area && !area.value) area.value = known.area || '';
            if (company && !company.value) company.value = known.company || '';
        });
        const start = entryForm.querySelector('[name="inventory_date"]');
        const end = entryForm.querySelector('[name="inventory_end_date"]');
        if (start && end) start.addEventListener('change', () => { if (!end.value || end.value < start.value) end.value = ''; });
    }

    document.querySelectorAll('.acal-delete-form').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm('Delete this schedule row? This cannot be undone.')) event.preventDefault();
        });
    });
})();

/* V2.644: Calendar tab - Month / Week / Agenda / Year, the detail drawer, close report and the add / edit drawer.
 * The rows come from the server as JSON (already filtered by the page filters). Saving posts the same form fields
 * and the same handler as the Schedule tab, so the server stays the only place that validates and writes. */
(() => {
    'use strict';
    const holder = document.getElementById('acalCal');
    const dataNode = document.getElementById('acalCalData');
    if (!holder || !dataNode) return;
    let data;
    try { data = JSON.parse(dataNode.textContent); } catch (_) { return; }

    const Y = data.year, TODAY = data.today, canManage = !!data.canManage, DUE = data.dueDays || 2;
    const MONTHS = data.months, SHORT = MONTHS.map(name => name.slice(0, 3));
    const DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    const LABEL = {PLANNED: 'Planned', TODAY: 'Today', REPORTING: 'Reporting', LATE: 'Late', CLOSED: 'Closed', OPEN: 'Not yet scheduled', MISSED: 'No schedule', CHECK: 'Check date'};
    const GROUP = {PLANNED: 'PLANNED', TODAY: 'TODAY', REPORTING: 'REPORTING', LATE: 'LATE', CLOSED: 'CLOSED', OPEN: 'OPEN', MISSED: 'OPEN', CHECK: 'OPEN'};
    const STC = {PLANNED: '#4c80df', TODAY: '#1767d5', REPORTING: '#8054cc', LATE: '#c65054', CLOSED: '#2f8f6b', OPEN: '#9aa8bf'};
    const STB = {PLANNED: '#e4efff', TODAY: '#1767d5', REPORTING: '#efe7ff', LATE: '#ffe2e2', CLOSED: '#dcf7e8', OPEN: '#edf0f5'};
    const STF = {PLANNED: '#1851a4', TODAY: '#ffffff', REPORTING: '#6a3fc0', LATE: '#a82121', CLOSED: '#13733c', OPEN: '#5e6879'};
    const PILL = {PLANNED: 'blue', TODAY: 'blue', REPORTING: 'purple-p', LATE: 'red-p', CLOSED: 'green-p', OPEN: 'gray-p'};
    const TYPE_LABEL = {R: 'Regular', S: 'T.O / Special', C: 'Closed branch', O: 'Other'};
    const AUC = {ANNE: '#e0668a', BEATRICE: '#8054cc', JANELLE: '#2f9e8f', ROSELLA: '#d98a1c', HAYDEN: '#245ac4', GLAIZA: '#c65054', JESSA: '#6b7d3f', NEO: '#4a6485', JOEL: '#9a5b2e', MARJORE: '#b24fa0', AKYZZA: '#3d8bd6'};

    /* ---------- dates ---------- */
    const pad = n => String(n).padStart(2, '0');
    const iso = (y, m, d) => y + '-' + pad(m) + '-' + pad(d);
    const parse = s => { const p = String(s).split('-').map(Number); return {y: p[0], m: p[1], d: p[2]}; };
    const utc = s => { const p = parse(s); return Date.UTC(p.y, p.m - 1, p.d); };
    const fromUtc = t => { const d = new Date(t); return iso(d.getUTCFullYear(), d.getUTCMonth() + 1, d.getUTCDate()); };
    const addDays = (s, n) => fromUtc(utc(s) + n * 86400000);
    const dow = s => new Date(utc(s)).getUTCDay();
    const daysIn = (y, m) => new Date(Date.UTC(y, m, 0)).getUTCDate();
    const short = s => { const p = parse(s); return SHORT[p.m - 1] + ' ' + p.d; };
    const long = s => short(s) + ' (' + DOW[dow(s)] + ')';
    const workingAfter = (s, n) => { let d = s, left = n; while (left > 0) { d = addDays(d, 1); const w = dow(d); if (w !== 0 && w !== 6) left--; } return d; };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, m => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[m]));
    const $ = id => document.getElementById(id);

    /* ---------- rows ---------- */
    const rows = data.rows.map(r => {
        const days = [];
        if (r.ds) { let d = r.ds; const last = r.de || r.ds; for (let k = 0; k < 62 && d <= last; k++) { days.push(d); d = addDays(d, 1); } }
        const names = [...new Set([...(r.pn || []), ...(r.rn || [])])];
        const status = r.s === 'PLANNED' && days.includes(TODAY) ? 'TODAY' : r.s;
        return Object.assign({}, r, {days: days, names: names, st: status, grp: GROUP[status] || 'OPEN'});
    });
    const byId = new Map(rows.map(r => [r.id, r]));

    /* ---------- state ---------- */
    const st = {view: window.innerWidth < 700 ? 'agenda' : 'month', m: 1, sel: TODAY, aud: new Set()};
    (function initial() {
        const start = data.monthStart >= 1 && data.monthStart <= 12 ? data.monthStart : 0;
        if (start) { st.m = start; st.sel = iso(Y, start, 1); return; }
        if (TODAY.slice(0, 4) === String(Y)) { st.m = parse(TODAY).m; st.sel = TODAY; return; }
        const first = rows.filter(r => r.days.length).map(r => r.days[0]).sort()[0];
        st.m = first ? parse(first).m : 1;
        st.sel = iso(Y, st.m, 1);
    })();

    const vis = () => rows.filter(r => !st.aud.size || r.names.some(n => st.aud.has(n)));
    const onDay = (list, d) => list.filter(r => r.days.includes(d));

    /* ---------- small builders ---------- */
    const av = name => '<span class="av" style="background:' + (AUC[name.toUpperCase()] || '#7a8aa3') + '" title="' + esc(name) + '">' + esc(name.charAt(0)) + '</span>';
    const avs = r => r.names.length ? '<span class="avs">' + r.names.slice(0, 3).map(av).join('') + '</span>' : '';
    const chipTitle = r => r.b + ' · ' + r.co + ' · ' + (LABEL[r.st] || r.st) + (r.ty === 'S' ? ' · T.O / Special' : r.ty === 'C' ? ' · Closed branch' : '');
    function chip(r, d) {
        const part = r.days.length > 1 ? ' ' + (r.days.indexOf(d) + 1) + '/' + r.days.length : '';
        return '<button type="button" class="ev t-' + r.ty + (r.st === 'TODAY' ? ' sT' : '') + '" style="--c:' + STC[r.grp] + '" data-i="' + r.id + '" title="' + esc(chipTitle(r)) + '"><span class="b">' + esc(r.b) + part + '</span>' + (r.st === 'LATE' ? '<i class="tag" aria-label="Late">!</i>' : '') + avs(r) + '</button>';
    }
    function toast(text) {
        const el = document.createElement('div');
        el.className = 'toast';
        el.setAttribute('role', 'status');
        el.textContent = text;
        document.body.appendChild(el);
        setTimeout(() => el.remove(), 2600);
    }

    /* ---------- views ---------- */
    function monthView() {
        const first = iso(Y, st.m, 1), lead = dow(first), len = daysIn(Y, st.m), cells = Math.ceil((lead + len) / 7) * 7;
        const list = vis();
        let h = '<div class="grid-scroll"><div class="month2">' + DOW.map(d => '<div class="dow2">' + d + '</div>').join('');
        for (let k = 0; k < cells; k++) {
            const day = k - lead + 1;
            if (day < 1 || day > len) { h += '<div class="day2 out" aria-hidden="true"></div>'; continue; }
            const date = iso(Y, st.m, day), items = onDay(list, date), wd = k % 7, cls = ['day2'];
            if (wd === 0 || wd === 6) cls.push('we');
            if (date === TODAY) cls.push('tod');
            const dots = [...new Set(items.map(r => r.grp))].map(g => '<i style="--c:' + STC[g] + '"></i>').join('');
            h += '<div class="' + cls.join(' ') + '" data-d="' + date + '" tabindex="0" role="button" aria-label="' + esc(MONTHS[st.m - 1] + ' ' + day + ', ' + items.length + ' inventories') + '"><div class="dh"><span class="dnum">' + day + '</span><span class="dots">' + dots + '</span></div>'
                + items.slice(0, 3).map(r => chip(r, date)).join('') + (items.length > 3 ? '<span class="more">+' + (items.length - 3) + ' more</span>' : '') + '</div>';
        }
        return h + '</div></div>';
    }
    function weekView() {
        const start = addDays(st.sel, -dow(st.sel)), list = vis();
        let h = '<div class="grid-scroll"><div class="week">';
        for (let k = 0; k < 7; k++) {
            const date = addDays(start, k), inYear = date.slice(0, 4) === String(Y), items = inYear ? onDay(list, date) : [];
            h += '<div class="wcol' + (date === TODAY ? ' tod' : '') + '"><h4>' + DOW[k] + '<b>' + (inYear ? parse(date).d : '') + '</b></h4>'
                + items.map(r => '<button type="button" class="wcard" style="--c:' + STC[r.grp] + '" data-i="' + r.id + '" title="' + esc(chipTitle(r)) + '"><div class="row2"><b>' + esc(r.b) + '</b>' + avs(r) + '</div><small>' + esc(r.co) + (r.t ? ' · ' + esc(r.t) : '') + '</small><div class="row2"><span class="sp" style="--bg:' + STB[r.grp] + ';--c:' + (r.st === 'TODAY' ? '#fff' : STC[r.grp]) + (r.st === 'TODAY' ? ';background:#1767d5' : '') + '">' + (LABEL[r.st] || r.st) + '</span>' + (r.ty === 'S' ? '<small>T.O</small>' : r.ty === 'C' ? '<small>Closed branch</small>' : '') + '</div></button>').join('')
                + (inYear && !items.length ? '<small style="color:#9aa8bf;font-weight:700;padding:4px">No inventory</small>' : '') + '</div>';
        }
        return h + '</div></div>';
    }
    function agendaView() {
        const list = vis(), len = daysIn(Y, st.m);
        let h = '<div class="agenda">', any = false;
        for (let day = 1; day <= len; day++) {
            const date = iso(Y, st.m, day), items = onDay(list, date);
            if (!items.length) continue;
            any = true;
            h += '<div class="ag-day"><div class="d">' + day + '<small>' + DOW[dow(date)] + (date === TODAY ? ' · today' : '') + '</small></div><div class="ag-items">'
                + items.map(r => '<button type="button" class="chip s-' + r.grp + ' t-' + r.ty + '" data-i="' + r.id + '">' + esc(r.b) + ' · ' + esc(r.co) + (r.t ? ' ' + esc(r.t) : '') + ' — ' + (LABEL[r.st] || r.st) + (r.names.length ? ' · ' + esc(r.names.join(' / ')) : '') + '</button>').join('') + '</div></div>';
        }
        if (!any) h += '<div class="note">No dated inventory in ' + MONTHS[st.m - 1] + ' ' + Y + '.</div>';
        return h + '</div>';
    }
    function yearView() {
        const list = vis();
        let h = '<div class="note" style="margin-bottom:10px">Year view: one mini-month per month, each day shaded by how many inventories fall on it. Use it to spot crowded weeks and empty months when planning a quarter. Click a month name to open it, or a day to see it.</div><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px">';
        for (let m = 1; m <= 12; m++) {
            const lead = dow(iso(Y, m, 1)), len = daysIn(Y, m);
            let g = '';
            for (let k = 0; k < lead; k++) g += '<span></span>';
            for (let day = 1; day <= len; day++) {
                const date = iso(Y, m, day), n = onDay(list, date).length;
                g += '<button type="button" data-d="' + date + '" title="' + esc(SHORT[m - 1] + ' ' + day + ': ' + n) + '" aria-label="' + esc(MONTHS[m - 1] + ' ' + day + ', ' + n + ' inventories') + '" style="aspect-ratio:1;border:0;padding:0;cursor:pointer;border-radius:3px;background:' + (n ? 'rgba(36,90,196,' + Math.min(0.2 + n * 0.2, 1) + ')' : '#eef2f8') + '"></button>';
            }
            h += '<div class="panel" style="padding:10px;box-shadow:none"><button type="button" data-month="' + m + '" style="border:0;background:none;padding:0;cursor:pointer;font:inherit"><b style="color:var(--title);font-size:12px">' + MONTHS[m - 1] + '</b></button><div style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px;margin-top:6px">' + g + '</div></div>';
        }
        return h + '</div>';
    }
    function monthRowsCount(m) { return vis().filter(r => (r.days.length ? parse(r.days[0]).m === m : (r.m === m || (!r.m && r.q === Math.ceil(m / 3))))).length; }
    function emptyView() {
        return '<div class="empty-m"><b>No schedule for ' + MONTHS[st.m - 1] + ' ' + Y + '</b><p>Nothing is imported or added for this month yet' + (st.aud.size ? ' (an auditor filter is on).' : '.') + '</p><div class="row">'
            + (canManage ? '<a class="btn primary" href="' + esc(data.links.import) + '">Import Excel</a><button type="button" class="btn" data-addany>+ Add schedule</button>' : '')
            + '<button type="button" class="btn" data-backnow>Back to current month</button></div></div>';
    }

    /* ---------- rail ---------- */
    function rail() {
        const list = vis();
        // mini month
        const lead = dow(iso(Y, st.m, 1)), len = daysIn(Y, st.m), weekStart = addDays(st.sel, -dow(st.sel));
        let mini = ['S', 'M', 'T', 'W', 'T', 'F', 'S'].map(d => '<span class="h">' + d + '</span>').join('');
        for (let k = 0; k < lead; k++) mini += '<span></span>';
        for (let day = 1; day <= len; day++) {
            const date = iso(Y, st.m, day), has = onDay(list, date).length > 0, inWeek = st.view === 'week' && date >= weekStart && date <= addDays(weekStart, 6);
            mini += '<button type="button" data-mini="' + date + '" class="' + (date === TODAY ? 'tdy' : has ? 'has' : '') + (inWeek ? ' sel' : '') + '" aria-label="' + esc(MONTHS[st.m - 1] + ' ' + day) + '">' + day + '</button>';
        }
        $('mini').innerHTML = mini;
        // today
        const n = g => list.filter(r => r.grp === g).length, todayRows = list.filter(r => r.st === 'TODAY');
        const tp = TODAY.slice(0, 4) === String(Y) ? short(TODAY) : String(Y);
        $('calTodayTitle').textContent = 'Today · ' + tp;
        $('todayList').innerHTML = [['Counting today', todayRows.map(r => r.b).join(', ') || 'None', 'blue'], ['Reports due (within ' + DUE + ' working days)', n('REPORTING'), 'purple'], ['Late reports', n('LATE'), 'red']]
            .map(x => '<div><span>' + x[0] + '</span><span class="pill ' + x[2] + '">' + esc(x[1]) + '</span></div>').join('');
        // tray
        const q = Math.ceil(st.m / 3);
        const open = list.filter(r => !r.days.length && (r.m === st.m || (!r.m && r.q === q)));
        $('trayCount').textContent = open.length ? open.length + ' branch' + (open.length === 1 ? '' : 'es') + ' due in ' + MONTHS[st.m - 1] + ' ' + (open.length === 1 ? 'has' : 'have') + ' no inventory date.' + (canManage ? ' Click Set date.' : '') : 'Nothing waiting in ' + MONTHS[st.m - 1] + '.';
        $('tray').innerHTML = open.slice(0, 60).map(r => '<div class="tray-item"><div><b>' + esc(r.b) + '</b><small>' + esc([r.a, r.co, r.t].filter(Boolean).join(' · ')) + '</small></div>' + (canManage ? '<button type="button" class="btn sm" data-edit="' + r.id + '">Set date</button>' : '<button type="button" class="btn sm" data-i="' + r.id + '">View</button>') + '</div>').join('')
            + (open.length > 60 ? '<div class="note">+' + (open.length - 60) + ' more. Narrow the filters to see them.</div>' : '') || '<div class="note">Everything has a date.</div>';
    }
    function auditors() {
        const counts = {};
        rows.forEach(r => r.names.forEach(n => { counts[n] = (counts[n] || 0) + 1; }));
        const names = Object.keys(counts).sort((a, b) => counts[b] - counts[a]).slice(0, 12);
        $('aud').innerHTML = names.map(n => '<button type="button" data-aud="' + esc(n) + '" class="' + (st.aud.has(n) ? 'on' : '') + ' ' + (st.aud.size && !st.aud.has(n) ? 'off' : '') + '" aria-pressed="' + (st.aud.has(n) ? 'true' : 'false') + '">' + av(n) + '<span>' + esc(n) + '</span><em>' + counts[n] + '</em></button>').join('')
            + (st.aud.size ? '<button type="button" data-audclear>Show everyone</button>' : '');
    }

    /* ---------- render ---------- */
    function titleText() {
        if (st.view === 'year') return String(Y);
        if (st.view === 'week') { const start = addDays(st.sel, -dow(st.sel)); return 'Week of ' + short(start); }
        return MONTHS[st.m - 1] + ' ' + Y;
    }
    function render() {
        const empty = st.view !== 'week' && st.view !== 'year' && monthRowsCount(st.m) === 0;
        $('calBody').innerHTML = empty ? emptyView() : st.view === 'month' ? monthView() : st.view === 'week' ? weekView() : st.view === 'agenda' ? agendaView() : yearView();
        $('calTitle').textContent = titleText();
        document.querySelectorAll('#viewSeg button').forEach(b => { const on = b.dataset.view === st.view; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); });
        $('prevBtn').disabled = st.view === 'year' || (st.view !== 'week' && st.m <= 1) || (st.view === 'week' && addDays(st.sel, -7).slice(0, 4) !== String(Y));
        $('nextBtn').disabled = st.view === 'year' || (st.view !== 'week' && st.m >= 12) || (st.view === 'week' && addDays(st.sel, 7).slice(0, 4) !== String(Y));
        auditors();
        rail();
    }
    function go(dir) {
        if (st.view === 'week') { st.sel = addDays(st.sel, dir * 7); st.m = parse(st.sel).m; }
        else { st.m = Math.min(12, Math.max(1, st.m + dir)); st.sel = iso(Y, st.m, 1); }
        render();
    }
    function backNow() {
        if (TODAY.slice(0, 4) === String(Y)) { st.m = parse(TODAY).m; st.sel = TODAY; } else { st.m = 1; st.sel = iso(Y, 1, 1); }
        render();
    }

    /* ---------- drawer ---------- */
    const drawer = $('drawer'), scrim = $('scrim');
    let lastFocus = null, AD = null;
    function show(html, wide) {
        lastFocus = document.activeElement;
        drawer.className = 'drawer' + (wide ? ' wide' : '');
        drawer.innerHTML = html;
        drawer.hidden = false;
        scrim.hidden = false;
        const target = drawer.querySelector('[data-focus]') || drawer.querySelector('button, input, select, textarea');
        if (target) target.focus();
    }
    function hide() {
        drawer.hidden = true;
        scrim.hidden = true;
        drawer.innerHTML = '';
        AD = null;
        if (lastFocus && document.body.contains(lastFocus)) lastFocus.focus();
    }
    function dateRange(r) { return r.days.length ? (r.days.length > 1 ? long(r.days[0]) + ' to ' + long(r.days[r.days.length - 1]) : long(r.days[0])) : (r.dtext ? r.dtext + ' (could not be read as a date)' : 'Not set'); }
    function timeline(r) {
        const last = r.days.length ? r.days[r.days.length - 1] : null, due = r.due;
        const s1 = last ? 'ok' : '';
        const s2 = !last ? '' : last < TODAY ? 'ok' : r.days.includes(TODAY) ? 'now' : '';
        const s3 = r.grp === 'CLOSED' ? 'ok' : r.st === 'LATE' ? 'bad' : r.st === 'REPORTING' ? 'now' : '';
        const s4 = r.closed ? 'ok' : '';
        return '<div class="tl"><div class="' + s1 + '">Scheduled<small>' + esc(last ? dateRange(r) : 'No inventory date yet') + '</small></div>'
            + '<div class="' + s2 + '">Inventory count<small>' + esc(r.pn.join(' / ') || 'Nobody named yet') + '</small></div>'
            + '<div class="' + s3 + '">Report due<small>' + esc(due ? long(due) + ' (' + DUE + ' working days after the count)' : '—') + '</small></div>'
            + '<div class="' + s4 + '">Report closed<small>' + esc(r.closed ? long(r.closed) + (r.cl ? ' · closed late' : '') : 'Not yet') + (r.rn.length ? ' · ' + esc(r.rn.join(' / ')) : '') + '</small></div></div>';
    }
    function openRow(id) {
        const r = byId.get(Number(id));
        if (!r) return;
        const isOpen = r.grp === 'OPEN';
        let actions = '';
        if (canManage) {
            if (isOpen) actions = '<button type="button" class="btn primary" data-edit="' + r.id + '">Set inventory date</button>';
            else if (r.grp === 'CLOSED') actions = '<button type="button" class="btn" data-edit="' + r.id + '">Edit</button>';
            else if (r.grp === 'PLANNED' || r.grp === 'TODAY') actions = '<button type="button" class="btn primary" data-edit="' + r.id + '">Reschedule</button><button type="button" class="btn" data-edit="' + r.id + '">Edit</button>';
            else actions = '<button type="button" class="btn green" data-closereport="' + r.id + '">Close report…</button><button type="button" class="btn" data-edit="' + r.id + '">Edit</button>';
        }
        const overdue = r.st === 'LATE' && r.due ? Math.max(1, Math.round((utc(TODAY) - utc(r.due)) / 86400000)) : 0;
        show('<div class="dhead"><div><span class="pill ' + PILL[r.grp] + '">' + esc(LABEL[r.st] || r.st) + (r.cl ? ' · closed late' : '') + '</span><h2 style="margin-top:8px">' + esc(r.b) + ' · ' + esc(r.co) + '</h2><div class="sub">' + esc([r.a, r.t, TYPE_LABEL[r.ty] + (r.ty === 'O' && r.tyRaw ? ' (' + r.tyRaw + ')' : '')].filter(Boolean).join(' · ')) + '</div></div><button type="button" class="btn sm" data-close aria-label="Close details">Close ✕</button></div>'
            + '<div class="dbody">' + timeline(r)
            + '<dl class="dl"><dt>Inventory date</dt><dd>' + esc(dateRange(r)) + '</dd><dt>Physical count</dt><dd>' + esc(r.p || '—') + '</dd><dt>Reporting</dt><dd>' + esc(r.rp || '—') + '</dd><dt>Report due</dt><dd>' + esc(r.due ? long(r.due) : '—') + '</dd><dt>Report closed</dt><dd>' + esc(r.closed ? long(r.closed) : 'Not yet') + '</dd>' + (overdue ? '<dt>Days overdue</dt><dd style="color:#a82121">' + overdue + '</dd>' : '') + (r.rm ? '<dt>Remarks</dt><dd>' + esc(r.rm) + '</dd>' : '') + '<dt>From</dt><dd>' + esc(r.src === 'IMPORT' ? 'Excel import (' + r.freq + ')' : 'Added or edited here') + '</dd></dl>'
            + (r.st === 'LATE' ? '<div class="note">Late because the report is not closed ' + DUE + ' working days after the last count day.</div>' : '')
            + (!canManage ? '<div class="note">You can view this schedule but not change it.</div>' : '')
            + '<div class="row" id="rowActions" data-row="' + r.id + '">' + actions + '</div></div>', false);
    }
    function openClose(id) {
        const r = byId.get(Number(id));
        if (!r || !canManage) return;
        const min = r.days[0] || '', val = TODAY >= min ? TODAY : min;
        const box = $('rowActions');
        box.innerHTML = '<form method="post" action="audit_calendar.php" class="row" style="width:100%">' + data.csrf + '<input type="hidden" name="action" value="close_report"><input type="hidden" name="entry_id" value="' + r.id + '"><div class="fld" style="flex:1;min-width:160px"><label for="calCloseDate">Closed report date</label><input id="calCloseDate" type="date" name="closed_report_date" value="' + esc(val) + '" min="' + esc(min) + '" required data-focus></div><button type="submit" class="btn green" style="align-self:flex-end">Save closed date</button></form>';
        const input = $('calCloseDate');
        if (input) input.focus();
    }
    function openDay(date) {
        const items = onDay(vis(), date);
        show('<div class="dhead"><div><span class="pill gray">' + esc(DOW[dow(date)] + ', ' + short(date)) + '</span><h2 style="margin-top:8px">' + items.length + ' inventor' + (items.length === 1 ? 'y' : 'ies') + '</h2></div><button type="button" class="btn sm" data-close aria-label="Close details">Close ✕</button></div>'
            + '<div class="dbody"><div class="ag-items">' + (items.map(r => '<button type="button" class="chip s-' + r.grp + ' t-' + r.ty + '" data-i="' + r.id + '">' + esc(r.b) + ' · ' + esc(r.co) + ' — ' + (LABEL[r.st] || r.st) + (r.names.length ? ' · ' + esc(r.names.join(' / ')) : '') + '</button>').join('') || '<div class="note">No inventory on this day.</div>') + '</div>'
            + (canManage ? '<div class="row"><button type="button" class="btn primary" data-addday="' + date + '">+ Add schedule on ' + esc(short(date)) + '</button></div>' : '') + '</div>', false);
    }

    /* ---------- add / edit drawer ---------- */
    const TYPES = [['R', 'Regular', 'REGULAR'], ['S', 'T.O / Special', 'T.O/SPECIAL'], ['C', 'Closed branch', 'CLOSED BRANCH INVENTORY']];
    const typeValue = ty => (TYPES.find(t => t[0] === ty) || [0, 0, ''])[2];
    const splitNames = s => String(s || '').split('/').map(x => x.trim()).filter(Boolean).map(x => x.charAt(0).toUpperCase() + x.slice(1).toLowerCase());
    function openForm(o) {
        if (!canManage) return;
        o = o || {};
        const r = o.row ? byId.get(Number(o.row)) : null;
        const pool = [...new Set([...data.pool, ...(r ? r.names : [])])].sort();
        AD = {pool: pool, id: r ? r.id : 0, b: r ? r.b : '', a: r ? r.a : '', co: r ? r.co : '', t: r ? r.t : '', ty: r ? r.ty : 'R', tyRaw: r ? r.tyRaw : '',
            mode: r && !r.days.length && !o.focusDate ? 'month' : (o.mode || 'date'), d1: r && r.days.length ? r.days[0] : (o.date || ''), d2: r && r.days.length > 1 ? r.days[r.days.length - 1] : '', multi: !!(r && r.days.length > 1),
            month: r && r.m ? r.m : st.m, p: new Set(r ? r.pn : []), rp: new Set(r ? r.rn : []), closed: r && r.closed ? r.closed : '', remarks: r ? r.rm : '', focusDate: !!o.focusDate};
        if (AD.b && data.branches[AD.b]) Object.assign(AD, {a: data.branches[AD.b].a, co: data.branches[AD.b].co, t: data.branches[AD.b].t});
        renderForm();
    }
    function pickRow(key) {
        return '<div class="pick" data-pick="' + key + '">' + AD.pool.map(n => '<button type="button" class="' + (AD[key].has(n) ? 'on' : '') + '" data-pk="' + key + ':' + esc(n) + '" aria-pressed="' + (AD[key].has(n) ? 'true' : 'false') + '">' + av(n) + esc(n) + '</button>').join('') + '</div>';
    }
    function renderForm() {
        const edit = AD.id > 0;
        const typeButtons = TYPES.map(t => '<button type="button" data-ad="ty:' + t[0] + '" class="' + (AD.ty === t[0] ? 'on' : '') + '">' + t[1] + '</button>').join('') + (AD.ty === 'O' && AD.tyRaw ? '<button type="button" class="on" data-ad="ty:O">' + esc(AD.tyRaw) + '</button>' : '');
        const body = '<div class="dhead"><div><h2>' + (edit ? 'Edit schedule' : 'Add schedule') + '</h2><div class="sub">One branch inventory: when, who counts, who reports.</div></div><button type="button" class="btn sm" data-close aria-label="Close form">Close ✕</button></div>'
            + '<div class="dbody">'
            + '<div class="fsec"><h4><i>1</i>Branch</h4><div class="fld sugwrap"><label for="adB">Branch code</label><input id="adB" name="branch_code" autocomplete="off" maxlength="30" placeholder="Type a code, for example MLAO" value="' + esc(AD.b) + '"' + (edit ? ' readonly' : '') + ' required data-focus><div class="sug" id="adSug" hidden></div></div><div id="adMeta"></div></div>'
            + '<div class="fsec"><h4><i>2</i>When</h4><div class="opt" id="adMode"><button type="button" data-ad="mode:date" class="' + (AD.mode === 'date' ? 'on' : '') + '">Specific date</button><button type="button" data-ad="mode:month" class="' + (AD.mode === 'month' ? 'on' : '') + '">Month only (no date yet)</button></div><div id="adWhen"></div></div>'
            + '<div class="fsec"><h4><i>3</i>Type of inventory</h4><div class="opt" id="adType">' + typeButtons + '</div></div>'
            + '<div class="fsec"><h4><i>4</i>Team</h4><div class="fld"><label>Physical inventory by</label>' + pickRow('p') + '</div><div class="fld"><label>Reporting by</label>' + pickRow('rp') + '</div></div>'
            + '<div class="fsec"><h4><i>5</i>Checks</h4><div class="checks" id="adChecks"></div></div>'
            + (edit ? '<div class="fsec"><h4><i>6</i>Report</h4><div class="fld"><label for="adCl">Closed report date</label><input id="adCl" type="date" name="closed_report_date" value="' + esc(AD.closed) + '" min="' + Y + '-01-01"></div></div>' : '')
            + '<div class="fsec"><h4><i>' + (edit ? 7 : 6) + '</i>Remarks</h4><div class="fld"><label for="adRm">Audit TC remarks</label><textarea id="adRm" name="remarks" rows="3" maxlength="500" placeholder="Optional">' + esc(AD.remarks) + '</textarea></div></div>'
            + '<div class="fsec"><h4>Preview</h4><div class="prev" id="adPrev"></div></div></div>'
            + '<div class="dfoot">' + (edit ? '<button type="submit" class="btn danger sm" form="acalDelForm">Delete row</button>' : '') + '<span class="grow"></span><button type="button" class="btn" data-close>Cancel</button>' + (edit ? '' : '<button type="submit" class="btn" name="again" value="1" id="adAgain">Save and add another</button>') + '<button type="submit" class="btn primary" id="adSave">Save</button></div>';
        show('<form method="post" action="audit_calendar.php" id="acalForm" class="acal-form-drawer" style="display:flex;flex-direction:column;flex:1;min-height:0">' + data.csrf
            + '<input type="hidden" name="action" value="save_entry"><input type="hidden" name="entry_id" value="' + AD.id + '"><input type="hidden" name="year" value="' + Y + '">'
            + '<input type="hidden" name="inventory_type" id="adTypeVal" value=""><input type="hidden" name="physical_by" id="adPVal"><input type="hidden" name="reporting_by" id="adRVal">' + body + '</form>'
            + (edit ? '<form method="post" action="audit_calendar.php" id="acalDelForm">' + data.csrf + '<input type="hidden" name="action" value="delete_entry"><input type="hidden" name="entry_id" value="' + AD.id + '"><input type="hidden" name="year" value="' + Y + '"></form>' : ''), true);
        updForm(true);
        if (AD.focusDate && $('adD1')) $('adD1').focus();
        else if (edit && $('adD1')) $('adD1').focus();
    }
    function adDays() {
        if (AD.mode !== 'date' || !AD.d1) return [];
        const end = AD.multi && AD.d2 && AD.d2 >= AD.d1 ? AD.d2 : AD.d1, out = [];
        for (let d = AD.d1, k = 0; d <= end && k < 62; d = addDays(d, 1), k++) out.push(d);
        return out;
    }
    function updForm(force) {
        const known = !!data.branches[AD.b];
        const tyVal = AD.ty === 'O' ? AD.tyRaw : typeValue(AD.ty);
        $('adTypeVal').value = tyVal;
        $('adPVal').value = [...AD.p].join('/');
        $('adRVal').value = [...AD.rp].join('/');
        // branch meta
        const meta = $('adMeta'), keepFocus = document.activeElement && meta.contains(document.activeElement);
        if (!keepFocus) {
            if (known) meta.innerHTML = '<div class="bcard"><div><b>' + esc(AD.b) + ' · ' + esc(AD.co) + '</b><small>' + esc([AD.a, AD.t].filter(Boolean).join(' · ')) + ' (filled in automatically)</small></div></div><input type="hidden" name="area" value="' + esc(AD.a) + '"><input type="hidden" name="company" value="' + esc(AD.co) + '"><input type="hidden" name="outlet_type" value="' + esc(AD.t) + '">';
            else if (AD.b) meta.innerHTML = '<div class="note" style="margin-bottom:8px">New branch code. Fill in its details.</div><div class="two"><div class="fld"><label for="adA">Area</label><input id="adA" name="area" maxlength="40" value="' + esc(AD.a) + '"></div><div class="fld"><label for="adC">Company</label><input id="adC" name="company" maxlength="190" value="' + esc(AD.co) + '"></div></div><div class="fld" style="margin-top:8px"><label for="adT">Store / Kiosk</label><select id="adT" name="outlet_type">' + ['', 'STORE', 'KIOSK', 'SM'].map(x => '<option value="' + x + '"' + (AD.t === x ? ' selected' : '') + '>' + (x ? x.charAt(0) + x.slice(1).toLowerCase() : '—') + '</option>').join('') + '</select></div>';
            else meta.innerHTML = '';
        }
        // when
        const w = $('adWhen'), key = AD.mode + (AD.multi ? '1' : '0');
        if (force || w.dataset.m !== key) {
            w.dataset.m = key;
            w.innerHTML = AD.mode === 'date'
                ? '<div class="two"><div class="fld"><label for="adD1">' + (AD.multi ? 'Start date' : 'Inventory date') + '</label><input id="adD1" type="date" name="inventory_date" min="' + Y + '-01-01" max="' + Y + '-12-31" value="' + esc(AD.d1) + '"></div>' + (AD.multi ? '<div class="fld"><label for="adD2">End date</label><input id="adD2" type="date" name="inventory_end_date" min="' + Y + '-01-01" max="' + Y + '-12-31" value="' + esc(AD.d2) + '"></div>' : '') + '</div><label class="chk"><input type="checkbox" id="adMulti"' + (AD.multi ? ' checked' : '') + '>Takes more than one day</label>'
                : '<div class="fld"><label for="adMo">Month</label><select id="adMo" name="month_no">' + MONTHS.map((name, i) => '<option value="' + (i + 1) + '"' + (AD.month === i + 1 ? ' selected' : '') + '>' + name + '</option>').join('') + '</select></div><div class="note">It stays in the Not yet scheduled tray until you set a date.</div>';
        }
        // checks
        const days = adDays(), C = [], list = rows.filter(r => r.id !== AD.id);
        if (AD.mode === 'date' && !days.length) C.push(['i', 'Pick a date to see conflicts.']);
        days.slice(0, 7).forEach(d => {
            const wd = dow(d);
            if (wd === 0 || wd === 6) C.push(['i', short(d) + ' is a ' + (wd ? 'Saturday' : 'Sunday') + '.']);
            const same = onDay(list, d);
            if (same.length >= 3) C.push(['i', same.length + ' other inventories are already on ' + short(d) + '.']);
        });
        if (AD.b) {
            const dup = list.filter(r => r.b === AD.b && r.days.length);
            if (dup.length) C.push(['i', AD.b + ' already has an inventory on ' + dup.slice(0, 4).map(r => short(r.days[0])).join(', ') + '.']);
        }
        if (![...AD.p, ...AD.rp].length) C.push(['i', 'Nobody assigned yet. You can add auditors later.']);
        if (!C.some(c => c[0] === 'w') && days.length) C.push(['g', 'No scheduling conflicts found.']);
        $('adChecks').innerHTML = C.slice(0, 8).map(c => '<div class="ck ' + c[0] + '">' + esc(c[1]) + '</div>').join('');
        // preview
        const last = days.length ? days[days.length - 1] : null;
        const stt = AD.mode === 'date' && days.length ? (last >= TODAY ? (days.includes(TODAY) ? 'TODAY' : 'PLANNED') : (workingAfter(last, DUE) < TODAY ? 'LATE' : 'REPORTING')) : 'OPEN';
        const names = [...new Set([...AD.p, ...AD.rp])];
        $('adPrev').innerHTML = '<div class="ev t-' + AD.ty + (stt === 'TODAY' ? ' sT' : '') + '" style="--c:' + STC[GROUP[stt]] + '"><span class="b">' + esc(AD.b || 'CODE') + '</span>' + (names.length ? '<span class="avs">' + names.slice(0, 3).map(av).join('') + '</span>' : '') + '</div><small>' + (days.length ? (days.length > 1 ? short(days[0]) + ' to ' + short(last) : short(last)) + ' · report due on or before ' + short(workingAfter(last, DUE)) : (AD.mode === 'month' ? 'No date yet · it will appear in the Not yet scheduled tray' : 'Pick a date')) + '</small>';
        const save = $('adSave'), again = $('adAgain');
        const bad = !AD.b || (AD.mode === 'date' && !days.length);
        save.disabled = bad;
        if (again) again.disabled = bad;
    }
    function showSug() {
        const input = $('adB'), el = $('adSug');
        if (!input || !el || AD.id) return;
        const q = input.value.trim().toUpperCase();
        const found = Object.keys(data.branches).filter(b => !q || b.indexOf(q) === 0 || data.branches[b].co.toUpperCase().indexOf(q) >= 0).slice(0, 8);
        el.hidden = !found.length || (found.length === 1 && found[0] === q);
        el.innerHTML = found.map(b => '<button type="button" data-sug="' + esc(b) + '"><span>' + esc(b) + '</span><small>' + esc(data.branches[b].co + ' · ' + data.branches[b].a) + '</small></button>').join('');
    }

    /* ---------- events ---------- */
    document.addEventListener('click', e => {
        if (!holder.isConnected) return;
        const t = e.target;
        const q = sel => t.closest(sel);
        let n;
        if (q('[data-acal-add]') && canManage) { e.preventDefault(); openForm({}); return; }
        if ((n = q('#viewSeg button'))) { st.view = n.dataset.view; if (st.view === 'week' && parse(st.sel).m !== st.m) st.sel = iso(Y, st.m, 1); render(); return; }
        if (q('#prevBtn')) { go(-1); return; }
        if (q('#nextBtn')) { go(1); return; }
        if (q('#todayBtn')) { backNow(); return; }
        if (q('[data-backnow]')) { backNow(); return; }
        if (q('[data-addany]')) { openForm({}); return; }
        if ((n = q('[data-audclear]'))) { st.aud.clear(); render(); return; }
        if ((n = q('[data-aud]'))) { const name = n.dataset.aud; if (st.aud.has(name)) st.aud.delete(name); else st.aud.add(name); render(); return; }
        if ((n = q('[data-month]'))) { st.m = Number(n.dataset.month); st.sel = iso(Y, st.m, 1); st.view = 'month'; render(); return; }
        if ((n = q('[data-mini]'))) { st.sel = n.dataset.mini; st.m = parse(st.sel).m; st.view = 'week'; render(); return; }
        if (!drawer.hidden && drawer.contains(t)) {
            if (q('[data-close]')) { hide(); return; }
            if ((n = q('[data-i]'))) { openRow(n.dataset.i); return; }
            if ((n = q('[data-edit]'))) { openForm({row: n.dataset.edit, focusDate: true}); return; }
            if ((n = q('[data-closereport]'))) { openClose(n.dataset.closereport); return; }
            if ((n = q('[data-addday]'))) { openForm({date: n.dataset.addday}); return; }
            if (AD) formClick(e);
            return;
        }
        if (q('#scrim')) { hide(); return; }
        if ((n = q('[data-edit]'))) { openForm({row: n.dataset.edit, focusDate: true}); return; }
        if ((n = q('[data-i]'))) { openRow(n.dataset.i); return; }
        if ((n = q('[data-d]'))) { if (!n.classList.contains('out')) openDay(n.dataset.d); }
    });
    function formClick(e) {
        const t = e.target;
        let n = t.closest('[data-sug]');
        if (n) { AD.b = n.dataset.sug; const k = data.branches[AD.b]; if (k) Object.assign(AD, {a: k.a, co: k.co, t: k.t}); $('adB').value = AD.b; $('adSug').hidden = true; updForm(); return; }
        if ($('adSug') && !t.closest('.sugwrap')) $('adSug').hidden = true;
        n = t.closest('[data-pk]');
        if (n) { const parts = n.dataset.pk.split(':'), g = parts[0], name = parts.slice(1).join(':'); if (AD[g].has(name)) AD[g].delete(name); else AD[g].add(name); n.classList.toggle('on'); n.setAttribute('aria-pressed', String(AD[g].has(name))); updForm(); return; }
        n = t.closest('[data-ad]');
        if (!n) return;
        const bits = n.dataset.ad.split(':');
        if (bits[0] === 'mode') { AD.mode = bits[1]; if (AD.mode === 'month') { AD.d1 = ''; AD.d2 = ''; AD.multi = false; } document.querySelectorAll('#adMode button').forEach(b => b.classList.toggle('on', b === n)); updForm(true); }
        else if (bits[0] === 'ty') { AD.ty = bits[1]; document.querySelectorAll('#adType button').forEach(b => b.classList.toggle('on', b === n)); updForm(); }
    }
    document.addEventListener('input', e => {
        if (!AD || drawer.hidden) return;
        const t = e.target;
        if (t.id === 'adB') { AD.b = t.value.trim().toUpperCase(); t.value = AD.b; const k = data.branches[AD.b]; if (k) Object.assign(AD, {a: k.a, co: k.co, t: k.t}); showSug(); updForm(); }
        else if (t.id === 'adD1') { AD.d1 = t.value; if (AD.multi && AD.d2 && AD.d2 < AD.d1) { AD.d2 = AD.d1; if ($('adD2')) $('adD2').value = AD.d2; } updForm(); }
        else if (t.id === 'adD2') { AD.d2 = t.value; updForm(); }
        else if (t.id === 'adA') AD.a = t.value;
        else if (t.id === 'adC') AD.co = t.value;
        else if (t.id === 'adCl') AD.closed = t.value;
        else if (t.id === 'adRm') AD.remarks = t.value;
    });
    document.addEventListener('change', e => {
        if (!AD || drawer.hidden) return;
        const t = e.target;
        if (t.id === 'adT') AD.t = t.value;
        else if (t.id === 'adMo') { AD.month = Number(t.value); updForm(); }
        else if (t.id === 'adMulti') { AD.multi = t.checked; if (!AD.multi) AD.d2 = ''; updForm(true); }
    });
    document.addEventListener('focusin', e => { if (AD && e.target.id === 'adB' && !AD.id) showSug(); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !drawer.hidden) { hide(); return; }
        const day = e.target && e.target.closest ? e.target.closest('.day2[data-d]') : null;
        if (day && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openDay(day.dataset.d); }
    });
    document.addEventListener('submit', e => {
        if (e.target.id === 'acalDelForm' && !window.confirm('Delete this schedule row? This cannot be undone.')) e.preventDefault();
        if (e.target.id === 'acalForm' && AD) {
            // an unticked "more than one day" must not send a stale end date
            if (!AD.multi && $('adD2')) $('adD2').value = '';
        }
    });

    render();
    const open = data.open || {};
    if (canManage && open.add) openForm({date: open.date || ''});
    else if (open.edit) {
        if (byId.has(open.edit)) { if (canManage) openForm({row: open.edit, focusDate: false}); else openRow(open.edit); }
        else toast('That row is hidden by the current filters.');
    }
})();

/* V2.644: "More filters" panel and the "/" shortcut that focuses the search box. */
(() => {
    'use strict';
    const button = document.getElementById('acalMoreBtn');
    const panel = document.getElementById('acalMore');
    if (button && panel) {
        button.addEventListener('click', () => {
            const open = panel.hidden;
            panel.hidden = !open;
            button.setAttribute('aria-expanded', String(open));
            button.textContent = open ? 'Hide filters' : 'More filters';
        });
    }
    const search = document.getElementById('acalSearch');
    if (search) {
        document.addEventListener('keydown', event => {
            if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
            const tag = (event.target && event.target.tagName) || '';
            if (/^(INPUT|TEXTAREA|SELECT)$/.test(tag) || (event.target && event.target.isContentEditable)) return;
            event.preventDefault();
            search.focus();
        });
    }
})();
