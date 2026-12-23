/* V2.643: Audit Calendar page helpers - multi-select filter dropdowns, the import busy state,
 * branch auto-fill on the add / edit form, and the delete confirmation. */
// MIS Calendar reuses this script; the Audit literals are the fallback when the data attributes are missing. File scope: every IIFE below uses them.
const FCAL_ROOT = document.querySelector('[data-fcal-route]');
const FCAL_ROUTE = FCAL_ROOT?.dataset.fcalRoute || 'audit_calendar.php', FCAL_API = FCAL_ROOT?.dataset.fcalApi || 'audit_field_api.php';
const FCAL_LABEL = FCAL_ROOT?.dataset.fcalLabel || 'Audit', FCAL_STAFF = FCAL_ROOT?.dataset.fcalStaff || 'Auditor';
const FCAL_OUT = !!FCAL_ROOT?.dataset.fcalOutput; // MIS: Output block, Task-only Head Office form, TC locations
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

    const roster = new Map((data.roster || []).map(r=>[String(r.id),r.full_name+' ('+r.employee_code+')']));
    const personnelLabel = id => roster.get(String(id)) || String(id);
    const Y = data.year, TODAY = data.today, canManage = !!data.canManage, canReportManage = canManage && !!data.canReportManage, DUE = data.dueDays || 2;
    const MONTHS = data.months, SHORT = MONTHS.map(name => name.slice(0, 3));
    const DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    const LABEL = {PLANNED: 'Planned', TODAY: 'Today', REPORTING: 'Reporting', LATE: 'Late', CLOSED: 'Closed', OPEN: 'Not yet scheduled', MISSED: 'No schedule', CHECK: 'Check date'};
    const GROUP = {PLANNED: 'PLANNED', TODAY: 'TODAY', REPORTING: 'REPORTING', LATE: 'LATE', CLOSED: 'CLOSED', OPEN: 'OPEN', MISSED: 'OPEN', CHECK: 'OPEN'};
    const outGrp = g => g === 'LATE' ? 'PLANNED' : g; // calendar cells never show the Late colour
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
    const FOCUS = String(data.focus || '').trim();

    /* ---------- rows ---------- */
    const rows = data.rows.map(r => {
        const days = [];
        if (r.ds) { let d = r.ds; const last = r.de || r.ds; for (let k = 0; k < 62 && d <= last; k++) { days.push(d); d = addDays(d, 1); } }
        let names = [...new Set((r.names || [...(r.pn || []), ...(r.rn || [])]).map(n => String(n).trim()).filter(Boolean))];
        const status = r.s === 'PLANNED' && days.includes(TODAY) ? 'TODAY' : r.s;
        // V2.855: one-staff view (server already kept only their rows) shows that staff, never teammates.
        const team = {};
        if (FOCUS) { const own = list => (list || []).filter(n => String(n).trim().toUpperCase() === FOCUS.toUpperCase()); names = [data.focus]; team.pn = own(r.pn); team.rn = own(r.rn); }
        return Object.assign({}, r, team, {days: days, names: names, st: status, grp: GROUP[status] || 'OPEN'});
    });
    // Daily activities share only display/navigation; inventory calculations keep using rows.
    const activities = (data.activities || []).map(r => Object.assign({}, r, {
        days: [r.date], names: [r.staff_name || r.source_staff_name],
        aids: r.employee_id == null ? [] : [String(r.employee_id)], grp: 'DAILY', st: 'DAILY', ty: 'daily'
    }));
    const events = rows.concat(activities);
    const byId = new Map(events.map(r => [String(r.id), r]));
    STC.DAILY = '#63758b'; STB.DAILY = '#edf0f5'; LABEL.DAILY = 'Daily activity';

    /* ---------- state ---------- */
    const st = {view: 'month', m: 1, sel: TODAY, aud: new Set()};
    (function initial() {
        const start = data.monthStart >= 1 && data.monthStart <= 12 ? data.monthStart : 0;
        if (start) { st.m = start; st.sel = iso(Y, start, 1); return; }
        if (TODAY.slice(0, 4) === String(Y)) { st.m = parse(TODAY).m; st.sel = TODAY; return; }
        const first = events.filter(r => r.days.length).map(r => r.days[0]).sort()[0];
        st.m = first ? parse(first).m : 1;
        st.sel = iso(Y, st.m, 1);
    })();

    const vis = () => events.filter(r => !st.aud.size || (r.aids || []).some(n => st.aud.has(String(n))));
    // John 2026-11-25: inventory moves to another module; the calendar grids + Day details show daily activities only (converted On-site rows look daily too).
    // John 2026-12-17: MIS + Admin also show schedules added in the calendar as On-site chips.
    // John 2026-12-23: Audit too, but only those added/edited in the calendar (MANUAL); untouched imported inventories stay hidden.
    const VISITS_ON_GRID = FCAL_LABEL !== 'Audit';
    const onGrid = r => VISITS_ON_GRID || (r.src === 'MANUAL' && (r.own || !r.closed)); // closing an imported report also flips it to MANUAL
    const calVis = () => vis().filter(r => r.kind === 'daily' || r.cf || (onGrid(r) && r.names.length));
    const onDay = (list, d) => list.filter(r => r.days.includes(d));
    const eventCount = items => items.length + ' daily activit' + (items.length === 1 ? 'y' : 'ies');

    /* ---------- small builders ---------- */
    const av = name => '<span class="av" style="background:' + (AUC[name.toUpperCase()] || '#7a8aa3') + '" title="' + esc(name) + '">' + esc(name.charAt(0)) + '</span>';
    const avs = r => r.names.length ? '<span class="avs">' + r.names.slice(0, 3).map(av).join('') + '</span>' : '';
    // V2.703: full assigned names lead every path; compact cards keep the primary name and team count.
    const eventLabel = r => r.names.join(' / ') || 'Unassigned ' + FCAL_STAFF;
    const compactLabel = r => r.names.length ? r.names[0] + (r.names.length > 1 ? ' +' + (r.names.length - 1) + ' more' : '') : 'Unassigned ' + FCAL_STAFF;
    // V2.887: same buckets as ask_kind() in helpers/audit_schedule_kpi.php; branch work shows "On-site", the place is in the details.
    const dayKind = r => {
        const text = r.text || '';
        if (/\bleave\b/i.test(text)) return 'LEAVE';
        if (/\b(?:rd|rest\s*day)\b/i.test(text)) return 'RD';
        if (/\b(?:absent|awol)\b/i.test(text)) return 'ABSENT';
        return /^\s*H\.?\s?O\b|^\s*head\s+office\b/i.test(text) ? 'HO' : 'ONSITE';
    };
    const safeActivity = r => {
        if (r.kind !== 'daily') return r.cf || onGrid(r) ? 'On-site' : ''; // V2.930: converted Rest Day looks like a daily On-site pill
        const text = r.text || '', k = dayKind(r);
        if (k === 'LEAVE') return /without pay/i.test(text) ? 'Leave without pay' : /with pay/i.test(text) ? 'Leave with pay' : 'Leave (type not set)';
        if (k === 'HO') return /^\s*H\.?O\.?\s*(?:\d{1,2}\s*[-–]\s*\d{1,2})?\s*$/i.test(text) ? text : 'H.O';
        if (k === 'RD') { const m = /moved from ([A-Z][a-z]{2} \d{1,2})\s*$/.exec(text); return m ? 'Rest Day · moved from ' + m[1] : 'Rest Day'; } // badge written by acx_save() when the TC moves a Rest Day
        return k === 'ONSITE' && placeView() && r.b ? 'On-site · ' + r.b : {ABSENT: 'Absent', ONSITE: 'On-site'}[k];
    };
    // One-staff view (focus page or a single rail auditor): show where they are. All-staff stays plain.
    const placeView = () => !!FOCUS || st.aud.size === 1;
    const chipName = r => placeView() && r.kind !== 'daily' && r.b ? (r.tt ? '[' + r.tt + '] ' : '') + r.b : compactLabel(r);
    const LC = data.labelColors || {};
    const labelColor = r => /^#[0-9a-f]{6}$/i.test(LC[dayKind(r)] || '') ? LC[dayKind(r)] : STC.DAILY;
    // dark text on light TC colors, white on dark ones
    const inkOn = hex => { const n = parseInt(hex.slice(1), 16); return ((n >> 16) * 299 + ((n >> 8 & 255) * 587) + (n & 255) * 114) / 1000 > 150 ? '#14213d' : '#fff'; };
    const labelPill = r => '<span class="daily-text acal-lbl" style="--c:' + labelColor(r) + ';--ink:' + inkOn(labelColor(r)) + '">' + esc(safeActivity(r)) + '</span>';
    const chipTitle = r => eventLabel(r) + (safeActivity(r) ? ' · ' + safeActivity(r) : '') + (placeView() && r.b && ((data.branches || {})[r.b] || {}).name ? ' · ' + data.branches[r.b].name : '');
    function chip(r, d) {
        const part = r.days.length > 1 ? ' ' + (r.days.indexOf(d) + 1) + '/' + r.days.length : '';
        const dl = r.kind === 'daily' || !!r.cf || onGrid(r);
        return '<button type="button" class="ev' + (r.cf || onGrid(r) ? '' : ' t-' + r.ty) + (r.st === 'TODAY' && !onGrid(r) ? ' sT' : '') + '" style="--c:' + (dl ? labelColor(r) : STC[outGrp(r.grp)]) + '" data-d="' + esc(d) + '" title="' + esc(chipTitle(r)) + '"><span class="b">' + esc(chipName(r)) + part + (dl ? '<small class="daily-source">Daily activity</small>' + labelPill(r) : '') + '</span>' + '</button>'; // Late is shown only inside the drawer (John 2026-11-20)
    }
    function listEvent(r, details, date) {
        return '<button type="button" class="chip s-' + r.grp + ' t-' + r.ty + '" ' + (details ? 'data-i="' + esc(r.id) + '"' : 'data-d="' + esc(date) + '"') + ' title="' + esc(chipTitle(r)) + '">' + esc(eventLabel(r)) + ' — ' + esc(r.cf || r.kind === 'daily' || !VISITS_ON_GRID ? safeActivity(r) : LABEL[r.st] || r.st) + (r.kind === 'daily' ? (details ? (['ONSITE', 'HO'].includes(dayKind(r)) ? '<span class="daily-text">' + esc(r.text) + '</span>' : '') : labelPill(r)) : details ? '<span>' + esc(r.bn || r.b) + '</span>' : '') + '</button>';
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
        const list = calVis();
        let h = (list.some(r => r.days.some(d => d.startsWith(Y + '-' + String(st.m).padStart(2, '0')))) ? '' : '<p class="muted" role="status" style="margin:0 0 8px">No daily activities for ' + MONTHS[st.m - 1] + ' yet. Import the daily schedule workbook to fill this calendar.</p>') + '<div class="grid-scroll"><div class="month2">' + DOW.map(d => '<div class="dow2">' + d + '</div>').join('');
        for (let k = 0; k < cells; k++) {
            const day = k - lead + 1;
            if (day < 1 || day > len) { h += '<div class="day2 out" aria-hidden="true"></div>'; continue; }
            const date = iso(Y, st.m, day), items = onDay(list, date), wd = k % 7, cls = ['day2'];
            if (wd === 0 || wd === 6) cls.push('we');
            if (date === TODAY) cls.push('tod');
            if (date === st.day) cls.push('day-pick');
            const dots = [...new Set(items.map(r => outGrp(r.grp)))].map(g => '<i style="--c:' + STC[g] + '"></i>').join('');
            h += '<div class="' + cls.join(' ') + '" data-d="' + date + '" tabindex="0" role="button"' + (date === st.day ? ' aria-pressed="true"' : '') + ' aria-label="' + esc(MONTHS[st.m - 1] + ' ' + day + ', ' + eventCount(items)) + '"><div class="dh"><span class="dnum">' + day + '</span><span class="dots">' + dots + '</span></div>'
                + (items.length ? '<span class="mobile-count" aria-hidden="true">' + items.length + ' ' + (items.length === 1 ? 'activity' : 'activities') + '</span>' : '') + items.slice(0, 2).map(r => chip(r, date)).join('') + (items.length > 2 ? '<span class="more">+' + (items.length - 2) + ' more</span>' : '') + '</div>';
        }
        return h + '</div></div>';
    }
    function weekView() {
        const start = addDays(st.sel, -dow(st.sel)), list = calVis();
        let h = '<div class="grid-scroll"><div class="week">';
        for (let k = 0; k < 7; k++) {
            const date = addDays(start, k), inYear = date.slice(0, 4) === String(Y), items = inYear ? onDay(list, date) : [];
            h += '<div class="wcol' + (date === TODAY ? ' tod' : '') + '"><h4>' + DOW[k] + '<b>' + (inYear ? parse(date).d : '') + '</b></h4>'
                + items.map(r => '<button type="button" class="wcard" style="--c:' + (r.kind === 'daily' || r.cf || !VISITS_ON_GRID ? labelColor(r) : STC[outGrp(r.grp)]) + '" data-d="' + esc(date) + '" title="' + esc(chipTitle(r)) + '"><div class="row2"><b>' + esc(chipName(r)) + '</b>' + '</div>' + (r.kind === 'daily' || r.cf || !VISITS_ON_GRID ? labelPill(r) : '') + '<div class="row2"><span class="sp" style="--bg:' + STB[r.grp] + ';--c:' + (r.st === 'TODAY' ? '#fff' : STC[r.grp]) + (r.st === 'TODAY' ? ';background:#1767d5' : '') + '">' + (LABEL[r.st] || r.st) + '</span>' + (r.ty === 'S' ? '<small>T.O</small>' : r.ty === 'C' ? '<small>Closed branch</small>' : '') + '</div></button>').join('')
                + (inYear && !items.length ? '<small style="color:#9aa8bf;font-weight:700;padding:4px">No inventory or daily activity</small>' : '') + '</div>';
        }
        return h + '</div></div>';
    }
    function agendaView() {
        const list = calVis(), len = daysIn(Y, st.m);
        let h = '<div class="agenda">', any = false;
        for (let day = 1; day <= len; day++) {
            const date = iso(Y, st.m, day), items = onDay(list, date);
            if (!items.length) continue;
            any = true;
            h += '<div class="ag-day"><div class="d">' + day + '<small>' + DOW[dow(date)] + (date === TODAY ? ' · today' : '') + '</small></div><div class="ag-items">'
                + items.map(r => listEvent(r, false, date)).join('') + '</div></div>';
        }
        if (!any) h += '<div class="note">No dated inventory or daily activity in ' + MONTHS[st.m - 1] + ' ' + Y + '.</div>';
        return h + '</div>';
    }
    function yearView() {
        const list = calVis();
        let h = '<div class="note" style="margin-bottom:10px">Year view: one mini-month per month, each day shaded by how many inventories and daily activities fall on it. Use it to spot crowded weeks and empty months when planning a quarter. Click a month name to open it, or a day to see it.</div><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px">';
        for (let m = 1; m <= 12; m++) {
            const lead = dow(iso(Y, m, 1)), len = daysIn(Y, m);
            let g = '';
            for (let k = 0; k < lead; k++) g += '<span></span>';
            for (let day = 1; day <= len; day++) {
                const date = iso(Y, m, day), items = onDay(list, date), n = items.length;
                const summary = MONTHS[m - 1] + ' ' + day + ', ' + eventCount(items) + (n ? ': ' + items.map(r => r.kind === 'daily' ? chipTitle(r) : eventLabel(r)).join('; ') : '');
                g += '<button type="button" data-d="' + date + '" title="' + esc(summary) + '" aria-label="' + esc(summary) + '" style="aspect-ratio:1;border:0;padding:0;cursor:pointer;border-radius:3px;background:' + (n ? 'rgba(36,90,196,' + Math.min(0.2 + n * 0.2, 1) + ')' : '#eef2f8') + '"></button>';
            }
            h += '<div class="panel" style="padding:10px;box-shadow:none"><button type="button" data-month="' + m + '" style="border:0;background:none;padding:0;cursor:pointer;font:inherit"><b style="color:var(--title);font-size:12px">' + MONTHS[m - 1] + '</b></button><div style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px;margin-top:6px">' + g + '</div></div>';
        }
        return h + '</div>';
    }
    function monthRowsCount(m) { return calVis().filter(r => (r.days.length ? parse(r.days[0]).m === m : (r.m === m || (!r.m && r.q === Math.ceil(m / 3))))).length; }
    function emptyView() {
        return '<div class="empty-m"><b>No schedule for ' + MONTHS[st.m - 1] + ' ' + Y + '</b><p>Nothing is imported or added for this month yet' + (st.aud.size ? ' (a ' + FCAL_STAFF.toLowerCase() + ' filter is on).' : '.') + '</p><div class="row">'
            + (canManage ? '<a class="btn primary" href="' + esc(data.links.import) + '">Import Excel</a><button type="button" class="btn" data-addany>+ Add schedule</button>' : '')
            + '<button type="button" class="btn" data-backnow>Back to current month</button></div></div>';
    }

    /* ---------- rail ---------- */
    function rail() {
        const display = vis(), list = display.filter(r => r.kind !== 'daily');
        // mini month
        const lead = dow(iso(Y, st.m, 1)), len = daysIn(Y, st.m), weekStart = addDays(st.sel, -dow(st.sel));
        let mini = ['S', 'M', 'T', 'W', 'T', 'F', 'S'].map(d => '<span class="h">' + d + '</span>').join('');
        for (let k = 0; k < lead; k++) mini += '<span></span>';
        for (let day = 1; day <= len; day++) {
            const date = iso(Y, st.m, day), has = onDay(display, date).length > 0, inWeek = st.view === 'week' && date >= weekStart && date <= addDays(weekStart, 6);
            mini += '<button type="button" data-mini="' + date + '" class="' + (date === TODAY ? 'tdy' : has ? 'has' : '') + (inWeek ? ' sel' : '') + '" aria-label="' + esc(MONTHS[st.m - 1] + ' ' + day) + '">' + day + '</button>';
        }
        $('mini').innerHTML = mini;
        // today
        const n = g => list.filter(r => r.grp === g).length, todayRows = list.filter(r => r.st === 'TODAY');
        const tp = TODAY.slice(0, 4) === String(Y) ? short(TODAY) : String(Y);
        $('calTodayTitle').textContent = 'Today · ' + tp;
        $('todayList').innerHTML = [['Counting today', todayRows.map(eventLabel).join('; ') || 'None', 'blue'], ['Reports due (within ' + DUE + ' working days)', n('REPORTING'), 'purple'], ['Late reports', n('LATE'), 'red']]
            .map(x => '<div><span>' + x[0] + '</span><span class="pill ' + x[2] + '">' + esc(x[1]) + '</span></div>').join('');
        // tray
        const q = Math.ceil(st.m / 3);
        const open = list.filter(r => !r.days.length && (r.m === st.m || (!r.m && r.q === q)));
        $('trayCount').textContent = open.length ? open.length + ' branch' + (open.length === 1 ? '' : 'es') + ' due in ' + MONTHS[st.m - 1] + ' ' + (open.length === 1 ? 'has' : 'have') + ' no inventory date.' + (canManage ? ' Click Set date.' : '') : 'Nothing waiting in ' + MONTHS[st.m - 1] + '.';
        $('tray').innerHTML = open.slice(0, 60).map(r => '<div class="tray-item"><div><b>' + esc(compactLabel(r)) + '</b><small>' + esc(r.a || '') + '</small></div>' + (canManage ? '<button type="button" class="btn sm" data-edit="' + r.id + '">Set date</button>' : '<button type="button" class="btn sm" data-i="' + r.id + '">View</button>') + '</div>').join('')
            + (open.length > 60 ? '<div class="note">+' + (open.length - 60) + ' more. Narrow the filters to see them.</div>' : '') || '<div class="note">Everything has a date.</div>';
    }
    function auditors() {
        const counts = {};
        events.forEach(r => (r.aids || []).forEach(id=>{counts[id]=(counts[id]||0)+1;}));
        $('aud').innerHTML = [...roster].map(([id,name])=>'<button type="button" data-aud="'+esc(id)+'" class="'+(st.aud.has(id)?'on':'')+'" aria-pressed="'+st.aud.has(id)+'">'+av(name)+'<span>'+esc(name)+'</span><em>'+(counts[id]||0)+' events</em></button>').join('') || '<div class="note">No audit personnel yet. Add or import employees in Audit Directory.</div>';
        if(st.aud.size)$('aud').innerHTML+='<button type="button" data-audclear>Show everyone</button>';
    }

    /* ---------- render ---------- */
    function titleText() {
        if (st.view === 'year') return String(Y);
        if (st.view === 'week') { const start = addDays(st.sel, -dow(st.sel)); return 'Week of ' + short(start); }
        return MONTHS[st.m - 1] + ' ' + Y;
    }
    function render() {
        const empty = st.view !== 'month' && st.view !== 'week' && st.view !== 'year' && !(canManage && /[?&]auditors(%5B|\[)/.test(location.search)) && monthRowsCount(st.m) === 0;
        $('calBody').innerHTML = (data.dailyNotice ? '<p class="note" role="status">' + esc(data.dailyNotice) + '</p>' : '')
            + (empty ? emptyView() : st.view === 'month' ? monthView() : st.view === 'week' ? weekView() : st.view === 'agenda' ? agendaView() : yearView());
        $('calTitle').textContent = titleText();
        document.querySelectorAll('#viewSeg button').forEach(b => { const on = b.dataset.view === st.view; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); });
        $('prevBtn').disabled = st.view === 'year' || !hasYear(stepYear(-1));
        $('nextBtn').disabled = st.view === 'year' || !hasYear(stepYear(1));
        rail();
    }
    // The page holds one year of rows, so stepping past January or December loads the neighbouring year.
    const stepYear = dir => st.view === 'week' ? Number(addDays(st.sel, dir * 7).slice(0, 4)) : Y + Math.floor((st.m - 1 + dir) / 12);
    const hasYear = y => y === Y || (data.years || []).includes(y);
    function go(dir) {
        const y = stepYear(dir);
        if (y !== Y) {
            const url = new URL(location.href);
            url.searchParams.set('view', 'dashboard'); url.searchParams.set('year', y); url.searchParams.set('m', dir > 0 ? 1 : 12);
            ['edit', 'ho'].forEach(k => url.searchParams.delete(k));
            location.assign(url);
            return;
        }
        if (st.view === 'week') { st.sel = addDays(st.sel, dir * 7); st.m = parse(st.sel).m; }
        else { st.m += dir; st.sel = iso(Y, st.m, 1); }
        render();
    }
    function backNow() {
        if (TODAY.slice(0, 4) === String(Y)) { st.m = parse(TODAY).m; st.sel = TODAY; } else { st.m = 1; st.sel = iso(Y, 1, 1); }
        render();
    }

    /* ---------- drawer ---------- */
    const drawer = $('drawer'), scrim = $('scrim');
    let lastFocus = null, AD = null, HO = null, branchDraft = null, dirty = false, dateLock = false; // dateLock: new schedule from a clicked date keeps that date (Audit TC)
    const LOCK_ATTR = ' readonly title="Date is set from the calendar and cannot be changed here"';
    const inertNodes = new Map();
    let bodyOverflow = null;
    const activityDrafts = new Map();
    let savedOffice = null;
    // V2.830 Schedule Creation page: the same form, rendered inline (no modal, no scrim).
    const inline = drawer.classList.contains('acal-inline');
    function show(html, wide) {
        if (drawer.hidden) {
            lastFocus = document.activeElement; dirty = false;
            if (!inline) {
                bodyOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden';
                for (let node = drawer; node.parentElement; node = node.parentElement) {
                    for (const sibling of node.parentElement.children) {
                        if (sibling === node || sibling === scrim || /^(SCRIPT|STYLE|LINK)$/.test(sibling.tagName)) continue;
                        inertNodes.set(sibling, sibling.inert); sibling.inert = true;
                    }
                    if (node.parentElement === document.body) break;
                }
            }
        }
        drawer.className = 'drawer' + (wide ? ' wide acal-scheduling' : '') + (inline ? ' acal-inline' : '');
        drawer.innerHTML = html;
        drawer.hidden = false;
        scrim.hidden = inline;
        const target = drawer.querySelector('[data-focus]') || drawer.querySelector('button, input, select, textarea');
        if (target) target.focus();
    }
    function hide() {
        if (dirty && !window.confirm('Discard your unsaved assignment changes?')) return;
        if (inline) { dirty = false; location.href = '' + FCAL_ROUTE + '?view=dashboard&workspace=calendar&year=' + Y; return; }
        for (const [node, wasInert] of inertNodes) node.inert = wasInert;
        inertNodes.clear(); document.body.style.overflow = bodyOverflow || '';
        dirty = false; HO = null; branchDraft = null; savedOffice = null; dateLock = false;
        drawer.hidden = true;
        scrim.hidden = true;
        drawer.innerHTML = '';
        AD = null;
        activityDrafts.clear();
        if (lastFocus && document.body.contains(lastFocus)) lastFocus.focus();
    }
    const DEPTS = data.hoDepartments || {}, REASONS = data.hoReasons || {}, CHANGE_REASONS = data.changeReasons || {};
    const deptOf = code => Object.keys(DEPTS).find(d => code in DEPTS[d]) || '';
    // V2.857: Company/Location come from the Settings master list (read-only here).
    const SECINFO = data.hoSectionInfo || {};
    const sectionInfo = sel => [...sel].map(c => { const i = SECINFO[c] || {}, label = (DEPTS[deptOf(c)] || {})[c]; return label ? deptOf(c) + ' · ' + label + ' — Company: ' + (i.company || 'not set') + (i.location ? ' · Location: ' + i.location : '') : ''; }).filter(Boolean).join('\n');
    const optionsHtml = (list, sel, blank) => '<option value="">' + esc(blank) + '</option>' + Object.entries(list).map(([k, v]) => '<option value="' + esc(k) + '"' + (k === sel ? ' selected' : '') + '>' + esc(v) + '</option>').join('');
    // V2.834: one H.O. schedule can cover several sections; grouped checkbox dropdown like the personnel picker.
    function sectionsHtml(sel) {
        return '<details class="acal-pick" data-sec-pick><summary><span class="acal-pick-label" data-sec-summary>' + esc(sectionSummary(sel)) + '</span><span class="acal-pick-count" role="status" aria-live="polite" data-sec-count>Selected: ' + sel.size + '</span></summary>'
            + '<div class="acal-pick-panel"><div class="acal-pick-list">' + Object.entries(DEPTS).map(([dept, list]) => '<p class="acal-pick-group">' + esc(dept) + '</p>'
                + Object.entries(list).map(([code, label]) => '<label class="acal-pick-opt"><input type="checkbox" name="section_codes[]" value="' + esc(code) + '" data-sec-check' + (sel.has(code) ? ' checked' : '') + '> ' + esc(label) + '</label>').join('')).join('')
            + '</div></div></details><p class="acal-sec-info" data-sec-info aria-live="polite" style="white-space:pre-line">' + esc(sectionInfo(sel)) + '</p>';
    }
    function sectionSummary(sel) {
        const names = Object.entries(DEPTS).map(([dept, list]) => [dept, Object.keys(list).filter(c => sel.has(c)).map(c => list[c])]).filter(([, l]) => l.length).map(([dept, l]) => dept + ' · ' + l.join(', '));
        return names.length ? names.join(' + ') : 'Select sections';
    }
    function teamHtml(state, office) {
        const selected = state.selected;
        const roster = data.roster || [];
        // Multi-select dropdown: checkboxes live in the panel, selected people's fields render below it.
        const slim = office && FCAL_OUT; // MIS Head Office: just the picker, the Task field replaces per-person instructions
        return (slim ? '<section class="fsec acal-team"><h4><i>3</i>Who</h4>' : '<fieldset class="fsec acal-team"><legend>Personnel and work instructions</legend>')
            + '<details class="acal-pick" data-team-pick><summary><span class="acal-pick-label" data-team-summary>' + esc(teamSummary(selected)) + '</span><span class="acal-pick-count" role="status" aria-live="polite" data-team-count>Selected: ' + selected.size + (office ? '' : ' / 3') + '</span></summary>'
            + '<div class="acal-pick-panel"><input type="search" data-team-search aria-label="Search personnel" placeholder="Search name or employee code">'
            + (office ? '<div class="acal-pick-actions"><button type="button" class="btn" data-team-all>Select all</button><button type="button" class="btn" data-team-clear>Clear</button></div>' : '')
            + '<div class="acal-pick-list">' + roster.map(person => {
                const id = String(person.id);
                return '<label class="acal-pick-opt" data-team-opt data-search="' + esc(personnelLabel(id).toLowerCase()) + '"><input type="checkbox" name="staff_ids[]" value="' + esc(id) + '" data-team-check' + (selected.has(id) ? ' checked' : '') + '> ' + esc(personnelLabel(id)) + '</label>';
            }).join('') + '<p class="note" data-team-none hidden>No personnel match your search.</p></div></div></details><p data-team-error role="alert"></p>'
            + (slim ? [] : roster).map(person => {
                const id = String(person.id), on = selected.has(id);
                return '<div class="acal-person" data-team-person="' + esc(id) + '"' + (on ? '' : ' hidden') + '><p class="acal-person-choice">' + esc(personnelLabel(id)) + '</p><div class="acal-person-fields">'
                    + (office ? '' : '<label class="fld">Duty for ' + esc(person.full_name) + '<select class="tw:sched-select" name="duties[' + esc(id) + ']" data-team-duty="' + esc(id) + '"' + (on ? '' : ' disabled') + '>' + [['both','Inventory and Reporting'],['physical','Inventory'],['reporting','Reporting']].map(([key,label]) => '<option value="' + key + '"' + ((state.duties[id] || 'both') === key ? ' selected' : '') + '>' + label + '</option>').join('') + '</select></label>')
                    + '<label class="fld">Work instructions for ' + esc(person.full_name) + ' (optional)<textarea class="tw:sched-textarea" name="instructions[' + esc(id) + ']" data-team-remarks="' + esc(id) + '" maxlength="4000" rows="3"' + (on ? '' : ' disabled') + '>' + esc(state.instructions[id] || '') + '</textarea></label></div></div>';
            }).join('') + (!roster.length ? '<p class="note">No active ' + FCAL_LABEL + ' personnel available.</p>' : '') + (slim ? '</section>' : '</fieldset>');
    }
    function teamSummary(selected) {
        const names = [...selected].map(personnelLabel);
        return !names.length ? 'Select personnel' : names.slice(0, 2).join(', ') + (names.length > 2 ? ' +' + (names.length - 2) + ' more' : '');
    }
    function syncTeam() {
        const state = HO || AD;
        if (!state) return;
        if (!HO) {
            AD.p = new Set([...state.selected].filter(id => (state.duties[id] || 'both') !== 'reporting'));
            AD.rp = new Set([...state.selected].filter(id => (state.duties[id] || 'both') !== 'physical'));
            AD.replacePhysical = AD.replaceReporting = true;
            updForm();
        }
        drawer.querySelectorAll('[data-team-person]').forEach(card => {
            const id = card.dataset.teamPerson, on = state.selected.has(id);
            card.hidden = !on;
            card.querySelectorAll('select, textarea').forEach(field => {field.disabled = !on;});
        });
        const count = drawer.querySelector('[data-team-count]');
        if (count) count.textContent = 'Selected: ' + state.selected.size + (HO ? '' : ' / 3');
        drawer.querySelectorAll('[data-team-check]').forEach(box => {box.checked = state.selected.has(box.value);});
        const summary = drawer.querySelector('[data-team-summary]');
        if (summary) summary.textContent = teamSummary(state.selected);
    }
    // V2.924: the date picker is a month calendar; days that already have schedules get a dot.
    let pickM = 0;
    function drawPick() {
        const host = $('acalPick'); if (!host) return;
        const sel = $('assignmentDate').value, has = new Set(events.flatMap(e => e.days || [])), lead = new Date(Y, pickM, 1).getDay(), last = new Date(Y, pickM + 1, 0).getDate(), mm = String(pickM + 1).padStart(2, '0');
        let h = '<div class="acal-pk-head"><button type="button" class="btn" data-pk-nav="-1" aria-label="Previous month"' + (pickM === 0 && !hasYear(Y - 1) ? ' disabled' : '') + '>&lsaquo;</button><b>' + new Date(Y, pickM, 1).toLocaleDateString('en-US', {month: 'long'}) + ' ' + Y + '</b><button type="button" class="btn" data-pk-nav="1" aria-label="Next month"' + (pickM === 11 && !hasYear(Y + 1) ? ' disabled' : '') + '>&rsaquo;</button></div><div class="acal-pk-grid">';
        'SMTWTFS'.split('').forEach(w => { h += '<span class="acal-pk-w" aria-hidden="true">' + w + '</span>'; });
        for (let i = 0; i < lead; i++) h += '<span></span>';
        for (let d = 1; d <= last; d++) {
            const key = Y + '-' + mm + '-' + String(d).padStart(2, '0');
            h += '<button type="button" data-pk-day="' + key + '" class="' + (key === sel ? 'sel ' : '') + (has.has(key) ? 'has ' : '') + (key === TODAY ? 'tdy' : '') + '" aria-pressed="' + (key === sel) + '" aria-label="' + new Date(Y, pickM, d).toLocaleDateString('en-US', {weekday: 'long', month: 'long', day: 'numeric', year: 'numeric'}) + '">' + d + '</button>';
        }
        host.innerHTML = h + '</div>';
    }
    function assignmentChoice(date) {
        if (!canManage) return;
        // V2.924: Add assignment lives on the Schedule Creation page; other pages send the user there.
        if (!inline) { location.href = data.links.create + '&date=' + encodeURIComponent(date || st.sel || TODAY); return; }
        const d = /^\d{4}-\d{2}-\d{2}$/.test(date || '') && date.slice(0, 4) === String(Y) ? date : (TODAY.slice(0, 4) === String(Y) ? TODAY : Y + '-01-01');
        pickM = Number(d.slice(5, 7)) - 1;
        show('<div class="dhead"><div><h2>Add assignment</h2><p>Pick a date, then choose the assignment type.</p></div><button class="btn" type="button" data-close>Close</button></div><div class="dbody"><input type="hidden" id="assignmentDate" value="' + d + '"><div class="acal-pk" id="acalPick"></div><div class="acal-type-choice"><button class="tw:sched-btn" type="button" data-choice="office">Head Office assignment<span>' + (FCAL_OUT ? 'Time, task and personnel' : 'Section, personnel and individual work instructions') + '</span></button><button class="tw:sched-btn" type="button" data-choice="branch">On-site assignment<span>Branch, activity and 1-3 personnel</span></button></div></div>', true);
        drawPick();
        return;
    }
    // Rest Day panel: the TC picks what replaces the Rest Day and may move it to another date. A clash only shows a note, it never blocks Save.
    // V2.933: the same picker serves every daily row (Rest Day, On-site, H.O, Leave, Absent); the current kind is "Keep", the other four are the changes.
    const KIND_LABEL = {RD: 'Rest Day', ONSITE: 'On-site', HO: 'H.O', LEAVE: 'Leave', ABSENT: 'Absent'};
    const KIND_VAL = {RD: 'rd', ONSITE: 'onsite', HO: 'ho', LEAVE: 'leave', ABSENT: 'absent'};
    const KIND_DESC = {RD: 'a Rest Day', ONSITE: 'an on-site activity', HO: 'Head Office work', LEAVE: 'approved leave', ABSENT: 'an absence'};
    const rdChoices = cur => [['keep', 'Keep as ' + KIND_LABEL[cur], 'No change to the schedule.', '']].concat(['RD', 'ONSITE', 'HO', 'LEAVE', 'ABSENT'].filter(k => k !== cur).map(k => [KIND_VAL[k], 'Change to ' + KIND_LABEL[k], 'Replaces the ' + KIND_LABEL[cur] + ' with ' + KIND_DESC[k] + '.', k]));
    // On-site and H.O are saved from their own fields below the list (On-site = convert_activity, H.O = text built on the server); this text only matters for Leave/Absent.
    const RD_TEXT = {rd: 'Rest Day', onsite: 'On-site', ho: 'H.O', leave: 'Leave', absent: 'Absent'};
    // Boxes start hidden AND disabled: a disabled fieldset is skipped by validation and by the POST, so only the picked option is sent.
    const rdBox = (id, inner) => '<fieldset class="acal-rd-more acal-rd-box" id="' + id + '" hidden disabled>' + inner + '</fieldset>';
    const rdChoiceHtml = r =>'<p class="acal-rd-cur">Current: <span class="acal-lbl" style="--c:' + labelColor(r) + ';--ink:' + inkOn(labelColor(r)) + '">' + KIND_LABEL[dayKind(r)] + '</span></p><fieldset class="acal-rd-choice"><legend>What is this person doing on this day?</legend>'
        + rdChoices(dayKind(r)).map((c, i) => '<label class="acal-rd-opt' + (i ? '' : ' sel') + '"><input type="radio" name="rd_change" value="' + c[0] + '" data-rd-opt' + (i ? '' : ' checked') + '><span><b>' + (c[3] ? '<i class="acal-rd-dot" style="background:' + (/^#[0-9a-f]{6}$/i.test(LC[c[3]] || '') ? LC[c[3]] : '#7a8aa3') + '"></i>' : '') + esc(c[1]) + '</b><small>' + esc(c[2]) + '</small></span></label>').join('') + '</fieldset>'
        // On-site: same fields as Schedule Creation (When, Location, Reason, Checklist); the staff is the one picked above, so no Team section.
        + rdBox('rdOn', onsiteHtml(false) + adHidden() + '<span id="rdOnStaff"></span><input type="hidden" name="action" value="save_entry"><input type="hidden" name="entry_id" value="0"><input type="hidden" name="convert_activity" value="1"><input type="hidden" name="assignment_flow" value="1"><input type="hidden" name="onsite_v2" value="1"><input type="hidden" name="assignment_complete" value="1">' + staffFilter.map(id => '<input type="hidden" name="keep_auditors[]" value="' + esc(id) + '">').join(''))
        // H.O: same fields as Add schedule > Head Office; the date is the Rest Day being replaced (shown, not editable).
        + rdBox('rdHo', hoBody('<label class="fld">Date<input class="tw:sched-input" type="date" value="' + esc(r.date) + '" readonly></label>', true))
        + '<div class="acal-rd-more" id="rdMore" hidden>'
        + '<div class="fld"><label for="rdNew">Reschedule Rest Day to <span class="fld-hint">(optional)</span></label><input id="rdNew" type="date" name="rd_new_date" min="2000-01-01" max="2100-12-31"></div>'
        + '<label class="acal-rd-none"><input type="checkbox" name="rd_none" value="1" id="rdNone"> No replacement Rest Day</label><p class="note acal-rd-warn" id="rdWarn" role="status" hidden></p></div>';
    function rdSync() {
        const f = $('dailyCorrection');
        if (!f || !f.dataset.rdId) return;
        const v = f.elements.rd_change.value, keep = v === 'keep';
        $('rdMore').hidden = keep || f.dataset.rdKind !== 'RD'; // moving a Rest Day only applies when the Rest Day itself is replaced
        // Activity text + work instructions are only editable while the row is kept; a change writes its own text.
        f.querySelectorAll('[data-keep-only]').forEach(n => { n.hidden = !keep; n.querySelectorAll('textarea').forEach(t => { t.disabled = n.dataset.keepOnly === 'ins' && !keep; }); });
        [['rdOn', 'onsite'], ['rdHo', 'ho']].forEach(([id, pick]) => { $(id).hidden = $(id).disabled = v !== pick; });
        f.querySelectorAll('.acal-rd-opt').forEach(o => o.classList.toggle('sel', o.querySelector('input').checked));
        const at = f.elements.activity_text;
        if (f.dataset.rdKind !== 'RD') { if (f.dataset.prev === 'keep' && !keep) f._keepText = at.value; if (!keep) at.value = RD_TEXT[v]; else if (f._keepText != null) at.value = f._keepText; } else at.value = keep ? f.dataset.rdText : RD_TEXT[v];
        f.dataset.prev = v;
        // On-site follows the Staff field (no Team section).
        const sid = f.elements.employee_id.value, who = new Set(roster.has(sid) ? [sid] : []);
        AD.p = new Set(who); AD.rp = new Set(who); AD.selected = new Set(who);
        $('rdOnStaff').innerHTML = who.size ? '<input type="hidden" name="staff_ids[]" value="' + esc(sid) + '"><input type="hidden" name="duties[' + esc(sid) + ']" value="both"><input type="hidden" name="instructions[' + esc(sid) + ']" value="">' : '';
        if (v === 'onsite') updForm(); else $('adSave').disabled = false; // updForm disables Save until the On-site fields are complete
        if (f.dataset.rdConv) $('adSave').disabled = keep; // changing from On-site needs a pick; the date and staff are fixed by the server
        $('corDate').readOnly = !keep || !!f.dataset.rdConv; if (!keep) $('corDate').value = f.dataset.rdDate; // the day being replaced; the new Rest Day date has its own field
        $('rdNew').disabled = $('rdNone').checked;
        const d = $('rdNew').value;
        const clash = !keep && d && !$('rdNone').checked && [...byId.values()].some(x => x.kind === 'daily' ? String(x.employee_id) === sid && x.date === d : (x.days || []).includes(d) && (x.pids || []).map(String).includes(sid));
        $('rdWarn').hidden = !clash;
        if (clash) $('rdWarn').textContent = ((byId.get(f.dataset.rdId) || {}).staff_name || 'This staff member') + ' already has a schedule on this day. You can still save.';
    }
    function editDaily(id, fieldsOnly) {
        let r = byId.get(String(id));
        if (!r || r.kind !== 'daily' || !canReportManage) return;
        const match = /^daily:(?:(native):)?(\d+)$/.exec(String(r.id));
        if (!match) return;
        const kind = dayKind(r);
        const savedFields = activityDrafts.get('fields:' + r.id);
        if (savedFields) r = Object.assign({}, r, savedFields);
        const retry = data.correctionRetry;
        if (retry && retry.source_id === match[2] && retry.source_kind === (match[1] ? 'NATIVE' : 'IMPORTED')) {
            r = Object.assign({}, r, {date:retry.activity_date || r.date, employee_id:retry.employee_id || r.employee_id, text:r.text}); // the picker keeps the row's own text: the retry text is the picked replacement, not the day
            if (r.instruction && typeof retry.instruction_remarks === 'string') r.instruction = Object.assign({}, r.instruction, {remarks:retry.instruction_remarks});
            data.correctionRetry = null;
        }
        const currentMissing = r.employee_id != null && !roster.has(String(r.employee_id));
        const options = (currentMissing ? '<option value="' + esc(r.employee_id) + '" selected>' + esc(r.staff_name) + ' (inactive)</option>' : '') + (data.roster || []).map(person => '<option value="' + esc(person.id) + '"' + (String(person.id) === String(r.employee_id) ? ' selected' : '') + '>' + esc(personnelLabel(person.id)) + '</option>').join('');
        HO = null;
        if (AD && AD.activity) activityDrafts.set(AD.activity.id, AD);
        AD = null;
        { // every daily row: the On-site / H.O boxes reuse the creation form state and handlers
            const pid = String(r.employee_id), who = () => new Set(roster.has(pid) ? [pid] : []);
            AD = {activity: r, id: 0, bs: new Set(), b: '', a: '', co: '', t: '', vs: '', ve: '', vr: '', vc: new Set(), mode: 'date', d1: r.date, d2: '', multi: false, month: st.m, replacePhysical: true, replaceReporting: true, p: who(), rp: who(), selected: who(), instructions: {}, duties: {}, teamEdit: true, closed: '', remarks: ''};
            HO = {date: r.date, start: '', end: '', sections: new Set(), reason: '', remarks: '', selected: new Set(), instructions: {}, duties: {}, key: ''};
        }
        show('<form method="post" action="' + FCAL_ROUTE + '" id="dailyCorrection" class="acal-form-drawer acal-rd" style="display:flex;flex-direction:column;flex:1;min-height:0"' + ' data-rd-id="' + esc(r.id) + '" data-rd-kind="' + kind + '" data-rd-date="' + esc(r.date) + '" data-rd-text="' + esc(r.text) + '"' + (r.conv ? ' data-rd-conv="1"' : '') + '>' + data.csrf
            + '<input type="hidden" name="action" value="' + (r.conv ? 'revert_conversion' : 'correct_activity') + '">' + (r.conv ? '<input type="hidden" name="entry_id" value="' + esc(r.conv) + '">' : '') + '<input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="source_kind" value="' + (match[1] ? 'NATIVE' : 'IMPORTED') + '"><input type="hidden" name="source_id" value="' + esc(match[2]) + '"><input type="hidden" name="revision" value="' + esc(r.revision || '0') + '">'
            + '<div class="dhead"><div><h2>' + (r.conv ? 'Change from On-site' : 'Edit schedule') + '</h2><div class="sub">' + (r.conv ? 'Only ' + esc(r.staff_name) + ' changes. The On-site report and history are kept.' : 'The original source and history are kept.') + '</div></div><button type="button" class="btn sm" data-close aria-label="Close form">Close ✕</button></div>'
            + '<div class="dbody"><div class="fsec"><div class="fld"><label for="corDate">Date</label><input id="corDate" data-focus type="date" name="activity_date" required min="2000-01-01" max="2100-12-31" value="' + esc(r.date) + '"></div>'
            + '<div class="fld"><label for="corStaff">Staff</label><select id="corStaff" name="employee_id" required><option value="">Select staff</option>' + options + '</select></div>'
            + (kind === 'RD' ? '<input type="hidden" name="activity_text" value="' + esc(r.text) + '"></div>' : '<div class="fld" data-keep-only="txt"><label for="corText">Activity</label><textarea id="corText" name="activity_text" maxlength="65535" rows="3">' + esc(r.text) + '</textarea></div></div>') + rdChoiceHtml(r)
            + (!r.instruction ? '' : FCAL_OUT && !r.instruction.section ? '<div class="fsec" data-keep-only="ins"><label class="fld">Task<textarea name="instruction_remarks" maxlength="200" rows="2">' + esc(r.instruction.remarks) + '</textarea></label></div>' : '<div class="fsec" data-keep-only="ins"><p>Section: ' + esc(r.instruction.section) + '</p><label class="fld">Work instructions for selected staff<textarea name="instruction_remarks" maxlength="4000" rows="4">' + esc(r.instruction.remarks) + '</textarea></label><p>Changing staff requires instructions for the new person.</p></div>')
            + (r.native && /request/i.test(r.source_label || '') ? '<p class="note">This correction changes the Calendar entry; the original request and decision remain in history.</p>' : '')
            + '<div class="fsec"><h4>Reason of change</h4><div class="two"><label class="fld" for="corChg">Reason <span class="fld-hint">(required when the date or staff changes, and to remove)</span><select id="corChg" name="change_reason" class="tw:sched-select">' + optionsHtml(CHANGE_REASONS, '', 'Choose reason') + '</select></label><label class="fld" for="corChgRm">Reason remarks <span class="fld-hint">(required for Other)</span><input id="corChgRm" name="change_remarks" class="tw:sched-input" maxlength="255"></label></div></div>' + historyHtml(match[1] ? 'NATIVE' : 'IMPORTED', match[2])
            + (data.canDataDelete && !r.conv ? '<div class="acal-purge" id="acalPurge" hidden><h4>Delete permanently</h4><p>Deletes this activity, its staff reports with pictures, instructions and corrections. History is kept. Cannot be undone.</p><dl class="dl"><dt>Staff</dt><dd>' + esc(r.employee_id == null ? 'Unresolved' : eventLabel(r)) + '</dd><dt>Date</dt><dd>' + esc(r.date) + '</dd><dt>Activity</dt><dd class="daily-text">' + esc(r.text) + '</dd><dt>Report</dt><dd>' + (reportSeen.has(r.id) ? (reportSeen.get(r.id) ? 'Yes, it will be deleted' : 'No') : 'Unknown') + '</dd></dl><div class="fld"><label for="purgeConfirm">Type DELETE DATA to confirm</label><input id="purgeConfirm" autocomplete="off" spellcheck="false"></div><div class="acal-purge-actions"><button type="button" class="btn danger" data-purge-go>Delete for good</button><button type="button" class="btn" data-purge-keep>Keep</button></div></div>' : '')
            + '</div>'
            + '<div class="dfoot">' + (r.conv ? '' : '<button type="submit" name="correction_action" value="REMOVE" class="btn danger sm" formnovalidate>Remove</button>') + (data.canDataDelete && !r.conv ?'<button type="button" class="btn danger sm" data-daily-purge aria-expanded="false" aria-controls="acalPurge">Delete permanently</button>' : '') + '<span class="grow"></span><button type="button" class="btn" data-close>Cancel</button><button type="submit" name="correction_action" value="EDIT" class="btn primary" id="adSave">Save</button></div></form>', true);
        updForm(true); rdSync();
    }
    // V2.934: a Rest Day (or any daily) changed to On-site is changed again from its inventory: same picker, posted to revert_conversion. The source day is rebuilt from the server's cfs (the daily row itself is hidden).
    function editConv(id) {
        const r = byId.get(String(id)), c = r && r.cfs;
        if (!c) return;
        const sid = 'daily:' + (c.k === 'NATIVE' ? 'native:' : '') + c.i;
        byId.set(sid, {id: sid, kind: 'daily', date: c.d, text: 'On-site', staff_name: c.n, names: [c.n], employee_id: String(c.e), revision: String(c.rev), source_label: '', conv: r.id});
        editDaily(sid, true);
    }
    // V2.867: permanent delete posts its own small form (server re-checks TC/Admin and the typed confirm).
    function purgeDaily(btn) {
        const input = $('purgeConfirm'), f = $('dailyCorrection');
        if (input.value.trim().toUpperCase() !== 'DELETE DATA') { input.setCustomValidity('Type DELETE DATA to confirm.'); input.reportValidity(); input.addEventListener('input', () => input.setCustomValidity(''), {once: true}); return; }
        const form = document.createElement('form');
        form.method = 'post'; form.action = FCAL_ROUTE; form.hidden = true;
        form.innerHTML = data.csrf + '<input type="hidden" name="action" value="delete_activity_permanent"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="source_kind"><input type="hidden" name="source_id"><input type="hidden" name="delete_confirmation" value="DELETE DATA">';
        form.elements.source_kind.value = f.elements.source_kind.value;
        form.elements.source_id.value = f.elements.source_id.value;
        const d = document.createElement('input'); d.type = 'hidden'; d.name = 'activity_date'; d.value = f.elements.activity_date ? f.elements.activity_date.value : ''; form.appendChild(d);
        btn.disabled = true; btn.textContent = 'Deleting…'; dirty = false;
        document.body.appendChild(form); form.submit();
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
    /* V2.840 daily report: TC reads submitted reports and can reopen one (staff cannot). */
    const afFetch = (qs, post) => fetch(FCAL_API + (post ? '' : '?' + qs), Object.assign({credentials: 'same-origin', headers: Object.assign({Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, post ? {'Content-Type': 'application/x-www-form-urlencoded'} : {})}, post ? {method: 'POST', body: qs} : {}))
        .then(res => res.json().catch(() => ({})).then(j => { if (!res.ok || !j.ok) throw new Error(j.message || 'Reports could not be loaded. Reload and try again.'); return j.data; }));
    // V2.856: schedule History, loaded only when the panel is opened.
    const HIST_EVENTS = {CREATE: 'Created', EDIT: 'Edited', CANCEL: 'Cancelled', DATA_DELETE: 'Deleted permanently'};
    const reportSeen = new Map(); // activity id -> has a submitted report (filled when the detail view loads it)
    const historyHtml = (kind, id) => '<details class="fsec acal-hist" data-hist-kind="' + kind + '" data-hist-id="' + esc(id) + '"><summary>History</summary><div class="acal-hist-body" aria-live="polite">Loading history…</div></details>';
    function histRow(h) {
        const parts = [], pair = (label, a, b) => { if ((a || '') !== (b || '')) parts.push(label + ': ' + esc(a || '—') + ' → ' + esc(b || '—')); };
        if (h.event === 'EDIT') { pair('Date', h.date_old, h.date_new); pair('Staff', h.employee_old, h.employee_new); pair('Place', h.place_old, h.place_new); }
        else parts.push(esc([h.event === 'CREATE' ? h.date_new : h.date_old, h.event === 'CREATE' ? h.employee_new : h.employee_old, h.event === 'CREATE' ? h.place_new : h.place_old].filter(Boolean).join(' · ')));
        if (h.reason_label) parts.push('Reason: ' + esc(h.reason_label) + (h.reason_remarks ? ' — ' + esc(h.reason_remarks) : ''));
        const who = h.actor_name === h.effective_name ? h.actor_name : h.actor_name + ' for ' + h.effective_name;
        return '<li><p class="acal-hist-head"><strong>' + esc(HIST_EVENTS[h.event] || h.event) + '</strong> <span>' + esc(h.created_at) + ' · ' + esc(who) + '</span></p>' + parts.map(p => '<p>' + p + '</p>').join('') + '</li>';
    }
    function loadHist(d) {
        if (!d || !d.open || d.dataset.loaded) return;
        d.dataset.loaded = '1';
        const body = d.querySelector('.acal-hist-body');
        afFetch('action=schedule_history&kind=' + encodeURIComponent(d.dataset.histKind) + '&id=' + encodeURIComponent(d.dataset.histId))
            .then(x => {
                body.innerHTML = (x.notice ? '<p class="note">' + esc(x.notice) + '</p>' : x.rows.length ? '<ol class="acal-hist-list">' + x.rows.reverse().map(histRow).join('') + '</ol>' : '<p class="note">No changes recorded yet.</p>')
                    + '<p class="note">Newest first. Changes made before history was turned on are not listed.</p>';
            })
            .catch(err => { d.dataset.loaded = ''; body.textContent = err.message; });
    }
    document.addEventListener('toggle', e => { if (e.target.matches && e.target.matches('details.acal-hist')) loadHist(e.target); }, true);
    const reportPhtTime = t => esc(t) + ' PHT';
    function reportHtml(d) {
        const list = d.reports || [];
        if (!list.length) return '<p class="note">No report submitted yet.</p>';
        return list.map(x => '<article class="acal-report"><div class="acal-report-head"><strong>' + esc(x.employee_name) + '</strong><span>Submitted ' + reportPhtTime(x.created_at) + '</span>'
            + (x.reopened_at ? '<span class="pill orange">Reopened by TC ' + reportPhtTime(x.reopened_at) + '</span>' : '') + '</div>'
            + '<p class="daily-text">' + esc(x.remarks) + '</p>'
            + (x.picture_url ? '<a href="' + esc(x.picture_url) + '" target="_blank" rel="noopener"><img class="acal-report-pic" src="' + esc(x.picture_url) + '" alt="Picture attached to the report by ' + esc(x.employee_name) + '" loading="lazy"></a>' : '')
            + (x.can_reopen ? '<button type="button" class="btn sm" data-daily-reopen="' + esc(x.id) + '">Reopen report</button>' : '') + '</article>').join('');
    }
    function loadDailyReport(r) {
        const box = drawer.querySelector('[data-daily-report]');
        if (!box || !canReportManage) return;
        box.innerHTML = '<p class="note" role="status">Loading report…</p>';
        afFetch('action=daily_reports&activity=' + encodeURIComponent(r.id) + '&date=' + encodeURIComponent(r.date))
            .then(d => { reportSeen.set(r.id, (d.reports || []).length > 0); if (box.isConnected) box.innerHTML = reportHtml(d); })
            .catch(e => { if (box.isConnected) box.innerHTML = '<div class="note" role="alert">' + esc(e.message) + '</div>'; });
    }
    function reopenReport(btn, r) {
        if (!btn.dataset.armed) { btn.dataset.armed = '1'; btn.textContent = 'Confirm: staff can submit a new report'; return; }
        const token = (/value="([^"]*)"/.exec(data.csrf || '') || [])[1] || '';
        btn.disabled = true;
        afFetch(new URLSearchParams({action: 'daily_reopen', id: btn.dataset.dailyReopen, csrf_token: token}).toString(), true)
            .then(() => loadDailyReport(r))
            .catch(e => { btn.disabled = false; delete btn.dataset.armed; btn.textContent = 'Reopen report'; btn.insertAdjacentHTML('afterend', '<div class="note" role="alert">' + esc(e.message) + '</div>'); });
    }
    // John 2026-12-17: MIS + Admin On-site visit opens the Audit-style picker; Rest Day/H.O/Leave/Absent applies to the whole visit (server: visit_change_person).
    function editVisit(r) {
        const team = [...new Set([...(r.pids || []), ...(r.rids || [])].map(String))];
        show('<form method="post" action="' + FCAL_ROUTE + '" id="visitChange" class="acal-form-drawer acal-rd" style="display:flex;flex-direction:column;flex:1;min-height:0">' + data.csrf
            + '<input type="hidden" name="action" value="visit_change_person"><input type="hidden" name="entry_id" value="' + esc(r.id) + '"><input type="hidden" name="year" value="' + Y + '">'
            + '<div class="dhead"><div><h2>Edit schedule</h2><div class="sub">' + esc([r.b, r.bn, dateRange(r)].filter(Boolean).join(' · ')) + '. Only the chosen person changes, for every day of this visit. Reports and history are kept.</div></div><button type="button" class="btn sm" data-close aria-label="Close form">Close ✕</button></div>'
            + '<div class="dbody">' + (FCAL_OUT ? '<div data-fo="visit:' + esc(r.id) + '"></div>' : '') + '<div class="fsec"><div class="fld"><label for="vcStaff">Staff</label><select id="vcStaff" name="employee_id" required>' + (team.length > 1 ? '<option value="">Select staff</option>' : '') + team.map(id => '<option value="' + esc(id) + '">' + esc(roster.get(String(id)) || (team.length === 1 && r.names.length === 1 ? r.names[0] : personnelLabel(id))) + '</option>').join('') + '</select></div></div>'
            + '<p class="acal-rd-cur">Current: <span class="acal-lbl" style="--c:' + labelColor(r) + ';--ink:' + inkOn(labelColor(r)) + '">On-site</span></p><fieldset class="acal-rd-choice"><legend>What is this person doing on these days?</legend>'
            + rdChoices('ONSITE').map((c, i) => '<label class="acal-rd-opt' + (i ? '' : ' sel') + '"><input type="radio" name="rd_change" value="' + c[0] + '"' + (i ? '' : ' checked') + '><span><b>' + (c[3] ? '<i class="acal-rd-dot" style="background:' + (/^#[0-9a-f]{6}$/i.test(LC[c[3]] || '') ? LC[c[3]] : '#7a8aa3') + '"></i>' : '') + esc(c[1]) + '</b><small>' + esc(c[2]) + '</small></span></label>').join('') + '</fieldset>'
            + '<div class="fsec"><h4>Reason of change</h4><div class="two"><label class="fld" for="vcChg">Reason<select id="vcChg" name="change_reason" class="tw:sched-select" required>' + optionsHtml(CHANGE_REASONS, '', 'Choose reason') + '</select></label><label class="fld" for="vcChgRm">Reason remarks <span class="fld-hint">(required for Other)</span><input id="vcChgRm" name="change_remarks" class="tw:sched-input" maxlength="200"></label></div></div>' + historyHtml('INVENTORY', r.id) + '</div>'
            + '<div class="dfoot"><button type="button" class="btn sm" data-edit="' + esc(r.id) + '">Edit visit details</button><button type="button" class="btn sm" data-visit-info="' + esc(r.id) + '">Visit details</button><span class="grow"></span><button type="button" class="btn" data-close>Cancel</button><button type="submit" class="btn primary" id="vcSave" disabled>Save</button></div></form>', true);
    }
    function openRow(id, info) {
        const r = byId.get(String(id));
        if (!r) return;
        if (!info && r.kind !== 'daily' && VISITS_ON_GRID && data.canVisitChange && !r.cfs && !r.closed && r.days.length && (r.pids || []).concat(r.rids || []).length) { editVisit(r); return; }
        if (r.kind === 'daily') {
            const actions = canReportManage ? '<div class="dfoot"><span class="grow"></span><button type="button" class="btn primary" data-daily-edit="' + esc(r.id) + '">Edit / Remove</button></div>' : '';
            const changed = /\(corrected\)$/.test(r.source_label || ''), native = /^daily:native:/.test(r.id), rawId = String(r.id).replace(/^daily:(native:)?/, '');
            show('<div class="dhead"><div><span class="pill gray">Daily activity</span>' + (changed ? ' <span class="pill orange">Changed</span>' : '') + '<h2>' + esc(eventLabel(r)) + '</h2></div><button type="button" class="btn sm" data-close aria-label="Close details">Close ✕</button></div>'
                + '<div class="dbody"><dl class="dl"><dt>Date</dt><dd>' + esc(r.date) + '</dd><dt>Activity</dt><dd class="daily-text">' + esc(FCAL_OUT ? String(r.text).replace(/^H\.O \/ (\d\d:\d\d)-(\d\d:\d\d)$/, 'Head Office, $1 to $2') : r.text) + '</dd>' + (!r.instruction ? '' : FCAL_OUT && !r.instruction.section ? (r.instruction.remarks ? '<dt>Task</dt><dd class="daily-text">' + esc(r.instruction.remarks) + '</dd>' : '') : '<dt>H.O. section</dt><dd>' + esc(r.instruction.section) + '</dd><dt>Work instructions</dt><dd class="daily-text">' + esc(r.instruction.remarks) + '</dd>') + '<dt>Original staff label</dt><dd>' + esc(r.source_staff_name) + '</dd><dt>Assigned staff</dt><dd>' + esc(r.employee_id == null ? 'Unresolved (coordinator only)' : eventLabel(r)) + '</dd><dt>Source</dt><dd>' + esc(r.source_label || [r.source_sheet, r.source_cell].filter(Boolean).join(' · ')) + '</dd></dl>' + (FCAL_OUT ? '<div data-fo="' + esc(r.id) + '" data-date="' + esc(r.date) + '"></div>' : '') + (canReportManage ? historyHtml(native ? 'NATIVE' : 'IMPORTED', rawId) : '') + (canReportManage && !FCAL_OUT ? '<section class="acal-report-box" aria-label="Submitted report"><h3>Report</h3><div data-daily-report></div></section>' : '') + '</div>' + actions, false);
            loadDailyReport(r);
            const hd = drawer.querySelector('details.acal-hist');
            if (hd) { hd.open = true; loadHist(hd); } // History visible by default for the coordinator
            return;
        }
        const isOpen = r.grp === 'OPEN';
        let actions = '';
        if (canManage) {
            if (isOpen) actions = '<button type="button" class="btn primary" data-edit="' + r.id + '">Set inventory date</button>';
            else if (r.grp === 'CLOSED') actions = canReportManage ? '<button type="button" class="btn" data-edit="' + r.id + '">Edit</button>' : '';
            else if (r.grp === 'PLANNED' || r.grp === 'TODAY') actions = '<button type="button" class="btn primary" data-edit="' + r.id + '">Reschedule</button><button type="button" class="btn" data-edit="' + r.id + '">Edit</button>';
            else actions = (canReportManage ? '<button type="button" class="btn green" data-closereport="' + r.id + '">Close report…</button>' : '') + '<button type="button" class="btn" data-edit="' + r.id + '">Edit</button>';
        }
        if (r.cfs && canReportManage) actions += '<button type="button" class="btn" data-conv-edit="' + r.id + '">Change from On-site</button>';
        show('<div class="dhead"><div><span class="pill ' + PILL[r.grp] + '">' + esc(LABEL[r.st] || r.st) + (r.cl ? ' · closed late' : '') + '</span><h2 style="margin-top:8px">' + esc(r.b) + ' · ' + esc(r.co) + '</h2><div class="sub">' + esc([r.a, r.t, r.tyRaw || TYPE_LABEL[r.ty]].filter(Boolean).join(' · ')) + '</div></div><button type="button" class="btn sm" data-close aria-label="Close details">Close ✕</button></div>'
            + '<div class="dbody">' + timeline(r)
            + '<dl class="dl"><dt>Location code</dt><dd>' + esc(r.b) + '</dd>' + (visitSummary(r) ? '<dt>Visit</dt><dd>' + esc(visitSummary(r)) + '</dd>' : '') + '<dt>Assigned staff</dt><dd>' + esc(eventLabel(r)) + '</dd><dt>Company</dt><dd>' + esc(r.co || 'Not available') + '</dd>' + (r.rm ? '<dt>Remarks</dt><dd>' + esc(r.rm) + '</dd>' : '') + '</dl>' + (FCAL_OUT ? '<div data-fo="visit:' + esc(r.id) + '"></div>' : '')
            + (r.cf && r.cfh ? '<section class="acal-hist acal-hist-conv" aria-label="History"><h3>History</h3><ol class="acal-hist-list"><li><span class="pill blue">On-site</span> <span class="pill gray">Latest</span><p>' + esc([r.b, r.bn, r.vs && r.ve ? r.vs + '–' + r.ve : ''].filter(Boolean).join(' · ')) + '</p></li><li><span class="pill gray">' + esc(r.cf) + '</span> original<p>Changed to On-site by ' + esc(r.cfh.by) + ' · ' + esc(r.cfh.at) + '</p></li></ol></section>' : '')
            + (r.st === 'LATE' ? '<div class="note">Late because the report is not closed ' + DUE + ' working days after the last count day.</div>' : '')
            + (!canManage ? '<div class="note">You can view this schedule but not change it.</div>' : '')
            + '<div class="row" id="rowActions" data-row="' + r.id + '">' + actions + '</div></div>', false);
    }
    function instructionList(instructions) {
        const entries = Object.entries(instructions || {});
        return entries.some(([, item]) => item.remarks) ? '<section class="acal-instructions"><h3>Personnel work instructions</h3>' + entries.map(([id, item]) => '<article><strong>' + esc(personnelLabel(id)) + '</strong><p class="daily-text">' + esc(item.remarks) + '</p></article>').join('') + '</section>' : '';
    }
    function openClose(id) {
        const r = byId.get(String(id));
        if (!r || r.kind === 'daily' || !canReportManage) return;
        const min = r.days[0] || '', val = TODAY >= min ? TODAY : min;
        const box = $('rowActions');
        box.innerHTML = '<form method="post" action="' + FCAL_ROUTE + '" class="row" style="width:100%">' + data.csrf + '<input type="hidden" name="action" value="close_report"><input type="hidden" name="entry_id" value="' + r.id + '"><div class="fld" style="flex:1;min-width:160px"><label for="calCloseDate">Closed report date</label><input id="calCloseDate" type="date" name="closed_report_date" value="' + esc(val) + '" min="' + esc(min) + '" aria-describedby="calCloseHint" data-focus><small id="calCloseHint" style="display:block;margin-top:3px;font-size:11px;color:#5e6879;font-weight:650">Blank = today</small></div><button type="submit" class="btn green" style="align-self:flex-end">Save closed date</button></form>';
        const input = $('calCloseDate');
        if (input) input.focus();
    }
    function openDay(date) {
        // V2.904: Day details render in the rail panel (#dayPanel), not the drawer.
        const items = onDay(calVis(), date), panel = $('dayPanel'), body = $('dayPanelBody'), title = $('dayPanelTitle');
        if (!body) return;
        st.day = date;
        document.querySelectorAll('.day2.day-pick').forEach(c => { c.classList.remove('day-pick'); c.removeAttribute('aria-pressed'); });
        const cell = document.querySelector('.day2[data-d="' + CSS.escape(date) + '"]');
        if (cell) { cell.classList.add('day-pick'); cell.setAttribute('aria-pressed', 'true'); }
        title.textContent = 'Day details · ' + DOW[dow(date)] + ', ' + short(date);
        const shown = items; // John 2026-11-20: Day details lists every scheduled person, same as the grid
        body.innerHTML = '<div class="sub">' + esc(eventCount(shown)) + '</div><div class="ag-items">' + (shown.map(r => listEvent(r, true)).join('') || '<div class="note">No inventory or work activity on this day.</div>') + '</div>'
            + (canManage ? '<div class="acal-type-choice"><button type="button" class="btn primary" data-day-office="' + esc(date) + '">Head Office assignment</button><button type="button" class="btn" data-day-branch="' + esc(date) + '">On-site assignment</button>' + (canReportManage ? '<button type="button" class="btn" data-day-daily="' + esc(date) + '">Rest Day / Leave / Absent</button>' : '') + '</div>' : '');
        if (matchMedia('(max-width:1250px)').matches) { panel.scrollIntoView({block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'}); title.focus({preventScroll: true}); }
        // John 2026-11-25: report-status tint (rep-ok/rep-miss) removed; Day details rows use the normal chip color.
    }

    /* ---------- add / edit drawer ---------- */
    const TYPES = [['R', 'Regular Inventory', 'REGULAR INVENTORY'], ['T', 'Turnover Inventory', 'TURNOVER INVENTORY'], ['S', 'Special Inventory', 'SPECIAL INVENTORY']];
    /* V2.842 on-site form: reason of visit replaces the type buttons; codes match acal_clean_visit(). */
    /* V2.1061: both lists come from the server (Audit/Admin built-in, MIS from the Team Coordinator's Settings lists). An empty checklist hides section 4. */
    const VISIT_REASONS = data.visitReasons || [];
    const VISIT_CHECKS = data.visitChecks || [];
    const VISIT_CHECK_HINTS = Object.fromEntries(VISIT_CHECKS.map(x => [x[0], x[2] || '']));
    const reasonOf = raw => { const c = /TURNOVER/i.test(raw) ? 'TURNOVER' : /SPECIAL/i.test(raw) ? 'SPECIAL' : /REGULAR/i.test(raw) ? 'REGULAR' : raw ? 'OTHER' : ''; return VISIT_REASONS.some(x => x[0] === c) ? c : ''; };
    const visitSummary = r => [r.vs && r.ve ? r.vs + '–' + r.ve : '', (VISIT_REASONS.find(x => x[0] === r.vr) || [])[1] || '', (r.vc || '').split(',').filter(Boolean).map(c => (VISIT_CHECKS.find(x => x[0] === c) || [0, c])[1]).join(', ')].filter(Boolean).join(' · ');
    function shellHead(title, sub) {
        return '<div class="dhead"><div><h2>' + title + '</h2><div class="sub">' + sub + '</div></div><button type="button" class="btn sm" data-close aria-label="Close form">Close ✕</button></div>';
    }
    const SHELL_SUB = 'Choose when, where and who. Head Office and On-site share the same steps.';
    const shellTabs = onsite => '<nav class="tabs" aria-label="Assignment type">' + (onsite ? '<button type="button" class="tab" data-ho>Head Office</button><span class="tab active">On-site</span>' : '<span class="tab active">Head Office</span><button class="tab" type="button" data-branch>On-site</button>') + '</nav>';
    const splitNames = s => String(s || '').split('/').map(x => x.trim()).filter(Boolean).map(x => x.charAt(0).toUpperCase() + x.slice(1).toLowerCase());
    /* V2.765: calendar opened for one staff (auditors filter) -> new schedules start with that staff in both teams. */
    const staffFilter = Array.from(new URLSearchParams(location.search)).filter(kv => /^auditors(\[\d*\])?$/.test(kv[0])).map(kv => kv[1]).filter(id => /^\d+$/.test(id));
    function openForm(o) {
        if (!canManage) return;
        o = o || {};
        HO = null;
        const r = o.row ? byId.get(String(o.row)) : null;
        if (o.row && (!r || r.kind === 'daily')) return;
        if (r && r.closed && !canReportManage) { openRow(r.id); return; }
        const pool = (data.pool || []).map(String);
        const activity = o.activity ? byId.get(String(o.activity)) : null;
        const preset = activity && activity.employee_id && roster.has(String(activity.employee_id)) ? [String(activity.employee_id)] : staffFilter.filter(id => roster.has(id));
        AD = {activity: activity, pool: pool, id: r ? r.id : 0, bs: new Set(), b: r ? r.b : '', a: r ? r.a : '', co: r ? r.co : '', t: r ? r.t : '', vs: r && r.vs || '', ve: r && r.ve || '', vr: r ? (r.vr || reasonOf(r.tyRaw)) : '', vc: new Set(r && r.vc ? r.vc.split(',') : []),
            mode: 'date', d1: r && r.days.length ? r.days[0] : (o.date || ''), d2: r && r.days.length > 1 ? r.days[r.days.length - 1] : '', multi: !!(r && r.days.length > 1),
            month: r && r.m ? r.m : st.m, replacePhysical: !r, replaceReporting: !r, historyP:r?r.p:'', historyR:r?r.rp:'', p: new Set(r ? (r.pids||[]).map(String).filter(id=>roster.has(id)) : preset), rp: new Set(r ? (r.rids||[]).map(String).filter(id=>roster.has(id)) : preset), closed: r && r.closed ? r.closed : '', remarks: r ? r.rm : '', focusDate: !!o.focusDate};
        AD.selected = new Set([...AD.p, ...AD.rp]); AD.instructions = {}; AD.duties = {};
        for (const id of AD.selected) { AD.instructions[id] = (r && r.instructions && r.instructions[id] || {}).remarks || ''; AD.duties[id] = AD.p.has(id) ? (AD.rp.has(id) ? 'both' : 'physical') : 'reporting'; }
        AD.teamEdit = !r;
        const retry = data.branchRetry;
        if (retry && Number(retry.entry_id || 0) === AD.id) {
            Object.assign(AD, {mode:retry.inventory_date ? 'date' : 'month', month:Number(retry.month_no) || AD.month, closed:retry.closed_report_date || '', b: retry.branch_code || '', d1: retry.inventory_date || '', d2: retry.inventory_end_date || '', multi: !!retry.inventory_end_date && retry.inventory_end_date !== retry.inventory_date, remarks: retry.remarks || '', vs: retry.start_time || '', ve: retry.end_time || '', vr: retry.visit_reason || reasonOf(retry.inventory_type), vc: new Set(retry.visit_checklist || [])});
            AD.mode = 'date'; AD.teamEdit = retry.assignment_flow === '1';
            AD.selected = new Set(retry.staff_ids || []); AD.instructions = retry.instructions || {}; AD.duties = retry.duties || {};
            AD.p = new Set([...AD.selected].filter(id => AD.duties[id] !== 'reporting')); AD.rp = new Set([...AD.selected].filter(id => AD.duties[id] !== 'physical'));
            data.branchRetry = null;
        } else if (!r && branchDraft) AD = branchDraft;
        if (AD.b && data.branches[AD.b]) Object.assign(AD, {a: data.branches[AD.b].a, co: data.branches[AD.b].co, t: data.branches[AD.b].t});
        if (activity && activityDrafts.has(activity.id)) AD = activityDrafts.get(activity.id);
        renderForm();
    }
    /* V2.1065: Team Coordinator enters Rest Day / Leave / Absent for one day. Staff who already have something that day show it, and it is replaced (kept in History), never deleted. */
    const DAILY_KINDS = [['absent', 'Absent'], ['lwp', 'Leave with pay'], ['lwop', 'Leave without pay'], ['rd', 'Rest Day']];
    function openDailyEntry(date) {
        if (!canReportManage) return;
        const now = {}; // staff id -> {text, locked}
        for (const r of onDay(vis(), date)) {
            if (r.kind === 'daily') { if (r.employee_id != null) now[String(r.employee_id)] = {text: String(r.text || 'Daily activity').slice(0, 40)}; continue; }
            const note = r.closed ? ' (closed, cannot change)' : r.days.length > 1 ? ' (several days: Edit that schedule first)' : '';
            for (const id of new Set([...(r.pids || []), ...(r.rids || [])].map(String))) now[id] = {text: 'On-site ' + r.b + note, locked: !!note};
        }
        const key = Array.from(crypto.getRandomValues(new Uint8Array(32)), b => b.toString(16).padStart(2, '0')).join('');
        const people = data.roster || [];
        show('<form method="post" action="' + FCAL_ROUTE + '" id="dailyForm" class="acal-form-drawer">' + data.csrf
            + '<input type="hidden" name="action" value="manual_daily"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="request_key" value="' + key + '">'
            + shellHead('Rest Day / Leave / Absent', 'Enter what staff did on ' + esc(DOW[dow(date)] + ', ' + short(date)) + '. Anything they already had that day is replaced, and the earlier schedule stays in History.')
            + '<div class="dbody"><section class="fsec"><h4><i>1</i>Date</h4><label class="fld">Date<input class="tw:sched-input" name="activity_date" type="date" value="' + esc(date) + '" readonly title="Date is set from the calendar and cannot be changed here" required></label></section>'
            + '<section class="fsec"><h4><i>2</i>Activity</h4><div class="acal-rd-choices" role="radiogroup" aria-label="Activity">' + DAILY_KINDS.map(([v, l], i) => '<label class="acal-pick-opt"><input type="radio" name="daily_kind" value="' + v + '"' + (i ? '' : ' checked') + '> ' + l + '</label>').join('') + '</div></section>'
            + '<fieldset class="fsec acal-team"><legend><i>3</i> Staff</legend><details class="acal-pick" open><summary><span class="acal-pick-label">Select staff</span><span class="acal-pick-count" role="status" aria-live="polite" data-dd-count>Selected: 0</span></summary>'
            + '<div class="acal-pick-panel"><input type="search" data-team-search aria-label="Search personnel" placeholder="Search name or employee code"><div class="acal-pick-list">'
            + people.map(p => { const id = String(p.id), n = now[id]; return '<label class="acal-pick-opt" data-team-opt data-search="' + esc(personnelLabel(id).toLowerCase()) + '"><input type="checkbox" name="staff_ids[]" value="' + esc(id) + '" data-dd-check' + (n && n.locked ? ' disabled' : '') + '> <span>' + esc(personnelLabel(id)) + (n ? ' <small class="acal-pick-now">Now: ' + esc(n.text) + '</small>' : '') + '</span></label>'; }).join('')
            + '<p class="note" data-team-none hidden>No personnel match your search.</p></div></div></details>' + (!people.length ? '<p class="note">No active ' + FCAL_LABEL + ' personnel available.</p>' : '') + '</fieldset>'
            + '<section class="fsec"><h4><i>4</i>Reason of change</h4><div class="two"><label class="fld">Reason<select class="tw:sched-select" name="change_reason" id="ddReason" required><option value="">Choose reason</option>' + Object.entries(CHANGE_REASONS).map(([c, l]) => '<option value="' + esc(c) + '">' + esc(l) + '</option>').join('') + '</select></label>'
            + '<label class="fld">Remarks<input class="tw:sched-input" name="change_remarks" id="ddRemarks" maxlength="200" placeholder="Optional, e.g. Family emergency"></label></div></section>'
            + '<p class="note">If a person is on an On-site schedule, only that person leaves it. The other staff and the reports stay.</p><p data-dd-error role="alert"></p></div>'
            + '<div class="dfoot"><span class="grow"></span><button class="btn" type="button" data-close>Cancel</button><button class="tw:sched-btn tw:sched-btn-primary" type="submit">Save</button></div></form>', true);
    }
    // H.O sections 1-3 (When, Where, Reason): shared by Add schedule > Head Office and the Rest Day > H.O box. dateFld is the Date field markup.
    function hoBody(dateFld, noTask) {
        if (FCAL_OUT) return '<section class="fsec"><h4><i>1</i>When</h4>' + dateFld + '<div class="two"><label class="fld">Start time<input class="tw:sched-input" data-ho-field="start" name="start_time" type="time" value="' + esc(HO.start) + '" required></label><label class="fld">End time<input class="tw:sched-input" data-ho-field="end" name="end_time" type="time" value="' + esc(HO.end) + '" required></label></div></section>'
            + (noTask ? '' : '<section class="fsec"><h4><i>2</i>Task</h4><label class="fld">What will they work on? (optional)<input class="tw:sched-input" data-ho-field="task" name="task" maxlength="200" placeholder="Example: Check payroll PC and printer" value="' + esc(HO.task || '') + '"></label></section>');
        const pi = HO.reason === 'PI';
        return '<section class="fsec"><h4><i>1</i>When</h4><div class="three">' + dateFld
            + '<label class="fld">Start time<input class="tw:sched-input" data-ho-field="start" name="start_time" type="time" value="' + esc(HO.start) + '" required></label><label class="fld">End time<input class="tw:sched-input" data-ho-field="end" name="end_time" type="time" value="' + esc(HO.end) + '" required></label></div></section>'
            + '<section class="fsec"><h4><i>2</i>Where</h4><div class="fld"><span>Department and sections <span class="fld-hint">(choose one or more)</span></span>' + sectionsHtml(HO.sections) + '</div></section>'
            + '<section class="fsec"><h4><i>3</i>Reason</h4><div class="two"><label class="fld">Reason of visit<select class="tw:sched-select" data-ho-field="reason" name="reason_code" required>' + optionsHtml(REASONS, HO.reason, 'Choose reason') + '</select></label><label class="fld"><span>Remarks <span class="fld-hint" data-ho-remarks-hint>' + (pi ? '(required)' : '(optional)') + '</span></span><input class="tw:sched-input" data-ho-field="remarks" name="reason_remarks" maxlength="60" placeholder="Up to 60 characters" value="' + esc(HO.remarks) + '"' + (pi ? ' required' : '') + '></label></div></section>';
    }
    function openHeadOffice(retry) {
        if (!data.canHeadOffice) return;
        if (AD) branchDraft = AD;
        const date = (retry && retry.activity_date) || (AD && AD.d1) || st.sel || TODAY;
        if (!HO && !retry && savedOffice) HO = savedOffice;
        if (!HO || retry) {
            const r = retry || {};
            HO = {date, start: r.start_time || '', end: r.end_time || '', sections: new Set((r.section_codes || []).filter(c => deptOf(c))), reason: r.reason_code || '', remarks: r.reason_remarks || '', task: r.task || '', selected: new Set(r.staff_ids || staffFilter), instructions: r.instructions || {}, duties: {}, key: /^[a-f0-9]{64}$/.test(r.request_key || '') ? r.request_key : data.hoKey};
        }
        AD = null;
        show('<form method="post" action="' + FCAL_ROUTE + '" id="hoForm" class="acal-form-drawer">' + data.csrf
            + '<input type="hidden" name="action" value="create_ho_drawer"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="request_key" value="' + esc(HO.key) + '">' + (inline ? '<input type="hidden" name="return_to" value="create">' : '')
            + shellHead('Add schedule', FCAL_OUT ? 'Choose when and who.' : SHELL_SUB) + '<div class="dbody">' + shellTabs(false)
            + (data.hoError && retry ? '<p role="alert" class="note">' + esc(data.hoError) + '</p>' : '')
            + hoBody('<label class="fld">Date<input class="tw:sched-input" data-ho-field="date" name="activity_date" type="date" min="2000-01-01" max="2100-12-31" value="' + esc(HO.date) + '" required' + (dateLock ? LOCK_ATTR : '') + '></label>')
            + teamHtml(HO, true) + (FCAL_OUT ? '' : '<p class="note">The selected sections set the work scope for everyone on this schedule. Select personnel separately. Existing schedule conflicts must be resolved before saving.</p>') + '<div data-assignment-review hidden></div></div>'
            + '<div class="dfoot"><span class="grow"></span><button class="btn" type="button" data-close>Cancel</button><button class="tw:sched-btn tw:sched-btn-primary" type="submit">Save assignment</button></div><input type="hidden" name="assignment_complete" value="1"></form>', true);
    }
    // On-site sections 1-4 (When, Location, Reason, Checklist): shared by Schedule Creation and the Rest Day > On-site box.
    function onsiteHtml(edit) {
        const reasonOpts = '<option value="">Choose reason</option>' + VISIT_REASONS.map(x => '<option value="' + x[0] + '"' + (AD.vr === x[0] ? ' selected' : '') + '>' + x[1] + '</option>').join('');
        const checkBoxes = VISIT_CHECKS.map(x => '<label class="vcard"><input type="checkbox" name="visit_checklist[]" value="' + x[0] + '" data-vc' + (AD.vc.has(x[0]) ? ' checked' : '') + '><span class="vtick" aria-hidden="true"></span><span class="vtxt"><b>' + x[1] + '</b><small>' + VISIT_CHECK_HINTS[x[0]] + '</small></span></label>').join('');
        return '<div class="fsec"><h4><i>1</i>When</h4><div id="adWhen"></div></div>'
            + '<div class="fsec"><h4><i>2</i>Location</h4><div class="fld sugwrap">' + (FCAL_OUT && data.canAddCheck && !edit ? '<div class="fo-loc-head"><label for="adB">Locations (add one or more)</label><button type="button" class="fo-loc-btn" data-loc-manage>Manage locations</button></div>' : '<label for="adB">' + (edit ? 'Location code' : 'Locations <span class="fld-hint">(add one or more)</span>') + '</label>') + '<input id="adB" ' + (edit ? 'name="branch_code" required ' : '') + 'role="combobox" aria-expanded="false" aria-controls="adSug" aria-describedby="adLock" autocomplete="off" maxlength="30" placeholder="Type or pick a location, for example MLAO" value="' + esc(AD.b) + '"' + (edit ? ' readonly' : '') + ' data-focus><div class="sug" id="adSug" role="listbox" hidden></div></div>' + (FCAL_OUT && data.canAddCheck && !edit ? '<p class="note">Type the name only. No location code needed.</p><p class="note" id="adLocMsg" role="alert" hidden></p><div id="adLoc" hidden></div>' : '') + '<p class="note" id="adLock" hidden>Enter the visited date, start time and end time first. Then choose the location.</p><div id="adMeta"></div></div>'
            + '<div class="fsec"><h4><i>3</i>Reason</h4><div class="two"><div><label class="fld" for="adVr">Reason of visit<select id="adVr" name="visit_reason" class="tw:sched-select" required>' + reasonOpts + '</select></label>'
                + (data.canAddCheck ? '<div style="display:flex;gap:8px;margin-top:8px"><input id="adVrNew" style="flex:1;min-width:0" maxlength="120" placeholder="Not in the list? Type a new reason" aria-label="New reason of visit"><button type="button" class="btn" data-vr-add>Add reason</button></div><p class="note" id="adVrMsg" role="alert" hidden></p>' : '') + '</div><div class="fld"><label for="adRm">Remarks <span class="fld-hint" id="adRmHint"></span></label><textarea id="adRm" name="remarks" rows="2" maxlength="500">' + esc(AD.remarks) + '</textarea></div></div></div>'
            + (VISIT_CHECKS.length || data.canAddCheck ? '<fieldset class="fsec vc-set"><legend><i>4</i>Checklist' + (VISIT_CHECKS.length ? ' <span class="fld-hint">Select at least one</span>' : '') + '</legend>'
                + (VISIT_CHECKS.length ? '<div class="vc-grid" id="adVc">' + checkBoxes + '</div>' : '<p class="note">No checklist items yet.' + (data.canAddCheck ? ' Type one below to add it.' : '') + '</p>')
                + (data.canAddCheck ? '<div style="display:flex;gap:8px;margin-top:10px"><input id="adVcNew" style="flex:1;min-width:0" maxlength="120" placeholder="Add a checklist item, for example Network Cabling" aria-label="New checklist item"><button type="button" class="btn" data-vc-add>Add item</button></div><p class="note" id="adVcMsg" role="alert" hidden></p>' : '') + '</fieldset>' : '');
    }
    const adHidden = () => '<input type="hidden" name="physical_ids" id="adPVal"><input type="hidden" name="reporting_ids" id="adRVal"><input type="hidden" name="replace_physical" value="' + (AD.replacePhysical ? '1' : '0') + '"><input type="hidden" name="replace_reporting" value="' + (AD.replaceReporting ? '1' : '0') + '">';
    function renderForm() {
        const edit = AD.id > 0;
        const body =shellHead(edit || AD.activity ? 'Edit schedule' : 'Add schedule', SHELL_SUB)
            + '<div class="dbody"><input type="hidden" name="onsite_v2" value="1">'
            + (AD.activity ? '<nav class="tabs" aria-label="Schedule type"><span class="tab active">Branch inventory</span><button type="button" class="tab" data-daily-fields="' + esc(AD.activity.id) + '">Daily / Head Office activity</button></nav><p class="note">Choose a branch to replace this daily activity with an inventory schedule. The original activity and history are kept. Cancel leaves it unchanged.</p>' : '')
            + (!edit && !AD.activity ? data.canHeadOffice ? shellTabs(true) : '' : '')
            + onsiteHtml(edit)
            + (AD.teamEdit ? teamHtml(AD, false) : '<section class="fsec"><h3>Current team</h3><p>Physical: ' + esc(AD.historyP || 'None') + '</p><p>Reporting: ' + esc(AD.historyR || 'None') + '</p>' + instructionList((byId.get(String(AD.id)) || {}).instructions) + '<button type="button" class="btn" data-team-replace>Replace team and instructions</button><p>Historical teams are preserved until explicitly replaced.</p></section>')
            + (edit && canReportManage ? '<div class="fsec"><h4><i>5</i>Report</h4><div class="fld"><label for="adCl">Closed report date</label><input id="adCl" type="date" name="closed_report_date" value="' + esc(AD.closed) + '" min="' + Y + '-01-01"></div></div>' : '')
            + (edit ? '<div class="fsec"><h4>Reason of change</h4><div class="two"><label class="fld" for="adChg">Reason <span class="fld-hint">(required when the date or team changes, and to delete)</span><select id="adChg" name="change_reason" class="tw:sched-select">' + optionsHtml(CHANGE_REASONS, '', 'Choose reason') + '</select></label><label class="fld" for="adChgRm">Reason remarks <span class="fld-hint">(required for Other)</span><input id="adChgRm" name="change_remarks" class="tw:sched-input" maxlength="255"></label></div></div>' + historyHtml('INVENTORY', AD.id) : '')
            + '<div data-assignment-review hidden></div></div>'
            + '<div class="dfoot">' + (edit ? '<button type="submit" class="btn danger sm" form="acalDelForm">Delete row</button>' : '') + '<span class="grow"></span><button type="button" class="btn" data-close>Cancel</button>' + '<button type="submit" class="btn primary" id="adSave">' + (edit ? 'Save' : 'Save assignment') + '</button></div>';
        show('<form method="post" action="' + FCAL_ROUTE + '" id="acalForm" class="acal-form-drawer" style="display:flex;flex-direction:column;flex:1;min-height:0">' + data.csrf
            + '<input type="hidden" name="assignment_flow" value="' + (AD.teamEdit ? '1' : '0') + '"><input type="hidden" name="action" value="save_entry"><input type="hidden" name="entry_id" value="' + AD.id + '"><input type="hidden" name="year" value="' + Y + '">'
            + (AD.activity ? '<input type="hidden" name="convert_activity" value="1"><input type="hidden" name="source_kind" value="' + (AD.activity.native ? 'NATIVE' : 'IMPORTED') + '"><input type="hidden" name="source_id" value="' + esc(AD.activity.id.split(':').pop()) + '"><input type="hidden" name="revision" value="' + esc(AD.activity.revision || '0') + '">' : '')
            + staffFilter.map(id => '<input type="hidden" name="keep_auditors[]" value="' + esc(id) + '">').join('') + adHidden() + body + '<input type="hidden" name="assignment_complete" value="1"></form>'
            + (edit ? '<form method="post" action="' + FCAL_ROUTE + '" id="acalDelForm">' + data.csrf + '<input type="hidden" name="action" value="delete_entry"><input type="hidden" name="entry_id" value="' + AD.id + '"><input type="hidden" name="year" value="' + Y + '"><input type="hidden" name="change_reason"><input type="hidden" name="change_remarks"></form>' : ''), true);
        if (AD.teamEdit) syncTeam();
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
        const known = AD.id ? !!data.branches[AD.b] : AD.bs.size > 0;
        const endDay = AD.multi && AD.d2 ? AD.d2 : AD.d1, overnight = !!AD.d1 && endDay > AD.d1; // multi-day: a later end date makes any end time valid
        const timeBad = !!(AD.vs && AD.ve) && !overnight && AD.ve <= AD.vs, dateBad = !!AD.d1 && endDay < AD.d1;
        const longBad = !!AD.d1 && !dateBad && (Date.parse(endDay) - Date.parse(AD.d1)) / 864e5 >= 62; // same 62-day cap as adDays and the server
        const when = AD.d1 && AD.vs && AD.ve && !timeBad && !dateBad && !longBad, lock = !AD.id && !when;
        const bIn = $('adB'); bIn.readOnly = lock || !!AD.id; bIn.setAttribute('aria-disabled', lock ? 'true' : 'false'); bIn.classList.toggle('is-locked', lock); $('adLock').hidden = !(lock || timeBad || dateBad || longBad);
        $('adLock').textContent = longBad ? 'A visit can last up to 62 days. Shorten the end date.' : dateBad ? 'The end date must not be before the start date.' : timeBad ? 'The end time must be after the start time.' : 'Enter the visited date, start time and end time first. Then choose the location.';
        $('adRm').required = AD.vr === 'OTHER'; $('adRmHint').textContent = AD.vr === 'OTHER' ? '(required)' : '(optional)';
        $('adPVal').value = [...AD.p].join(',');
        $('adRVal').value = [...AD.rp].join(',');
        const physicalReplace = document.querySelector('#adPVal').form.elements.namedItem('replace_physical');
        const reportingReplace = document.querySelector('#adRVal').form.elements.namedItem('replace_reporting');
        if (physicalReplace) physicalReplace.value = AD.replacePhysical ? '1' : '0';
        if (reportingReplace) reportingReplace.value = AD.replaceReporting ? '1' : '0';
        // branch meta
        const meta = $('adMeta'), keepFocus = document.activeElement && meta.contains(document.activeElement);
        if (!keepFocus || !AD.id) {
            if (!AD.id) {
                const ho = ['H.O','H.O.','HEAD OFFICE'].includes(AD.b.trim().toUpperCase());
                meta.innerHTML = (AD.bs.size ? '<div class="bchips" aria-label="Selected locations">' + [...AD.bs].map(c => '<span class="bchip">' + esc(c) + '<button type="button" data-bx="' + esc(c) + '" aria-label="Remove ' + esc(c) + '">×</button><input type="hidden" name="branch_codes[]" value="' + esc(c) + '"></span>').join('') + '</div>' : '')
                    + (ho ? '<p class="note">For Head Office work, <button type="button" class="btn sm" data-ho>add a Head Office activity</button>.</p>' : '');
            } else if (['H.O','H.O.','HEAD OFFICE'].includes(AD.b.trim().toUpperCase())) meta.innerHTML = '<p class="note">For Head Office work, <button type="button" class="btn sm" data-ho>add a Head Office activity</button>.</p>';
            else if (known) meta.innerHTML = '<div class="bcard"><div><b>' + esc(AD.b) + ' · ' + esc(AD.co) + '</b><small>' + esc([AD.a, AD.t].filter(Boolean).join(' · ')) + ' (filled in automatically)</small></div></div><input type="hidden" name="area" value="' + esc(AD.a) + '"><input type="hidden" name="company" value="' + esc(AD.co) + '"><input type="hidden" name="outlet_type" value="' + esc(AD.t) + '">';
            else if (AD.b) meta.innerHTML = '<div class="note" style="margin-bottom:8px">Choose an existing location code from the suggestions.</div><div class="two"><div class="fld"><label for="adA">Area</label><input id="adA" name="area" maxlength="40" value="' + esc(AD.a) + '"></div><div class="fld"><label for="adC">Company</label><input id="adC" name="company" maxlength="190" value="' + esc(AD.co) + '"></div></div><div class="fld" style="margin-top:8px"><label for="adT">Store / Kiosk</label><select id="adT" name="outlet_type">' + ['', 'STORE', 'KIOSK', 'SM'].map(x => '<option value="' + x + '"' + (AD.t === x ? ' selected' : '') + '>' + (x ? x.charAt(0) + x.slice(1).toLowerCase() : '—') + '</option>').join('') + '</select></div>';
            else meta.innerHTML = '';
        }
        // when
        const w = $('adWhen'), key = AD.multi ? '1' : '0';
        if (force || w.dataset.m !== key) {
            w.dataset.m = key;
            w.innerHTML = '<div class="three"><div class="fld"><label for="adD1">' + (AD.multi ? 'Start date' : 'Visited date') + '</label><input id="adD1" class="tw:sched-input" type="date" name="inventory_date" min="' + Y + '-01-01" max="' + Y + '-12-31" value="' + esc(AD.d1) + '" required' + (dateLock && !AD.id ? LOCK_ATTR : '') + '></div>'
                + '<div class="fld"><label for="adVs">Start time</label><input id="adVs" class="tw:sched-input" type="time" name="start_time" value="' + esc(AD.vs) + '" required></div><div class="fld"><label for="adVe">End time</label><input id="adVe" class="tw:sched-input" type="time" name="end_time" value="' + esc(AD.ve) + '" required></div></div>'
                + (AD.multi ? '<div class="fld" style="margin-top:8px"><label for="adD2">End date</label><input id="adD2" type="date" name="inventory_end_date" min="' + Y + '-01-01" max="' + Y + '-12-31" value="' + esc(AD.d2) + '"></div>' : '') + '<label class="chk"><input type="checkbox" id="adMulti"' + (AD.multi ? ' checked' : '') + '>Takes more than one day</label>';
        }
        const days = adDays();
        const save = $('adSave'), again = $('adAgain');
        const bad = (!AD.id && !known) || (AD.teamEdit && (!AD.selected.size || AD.selected.size > 3)) || (AD.id && (!AD.b || ['H.O','H.O.','HEAD OFFICE'].includes(AD.b.trim().toUpperCase()))) || !days.length || !when || !AD.vr || (VISIT_CHECKS.length && !AD.vc.size) || (AD.vr === 'OTHER' && !AD.remarks.trim());
        save.disabled = bad;
        if (again) again.disabled = bad;
    }
    function showSug() {
        const input = $('adB'), el = $('adSug');
        if (!input || !el || AD.id || input.readOnly) return;
        const q = input.value.trim().toUpperCase();
        const isHo = k => [k.a, k.t, k.g].some(x => /^(HO|HEADOFFICE)/.test(String(x || '').toUpperCase().replace(/[^A-Z]/g, '')));
        const hit = b => { const k = data.branches[b]; return !k.x && !isHo(k) && !AD.bs.has(b) && (!q || b.indexOf(q) === 0 || [k.co, k.name, k.g, k.a].some(x => String(x || '').toUpperCase().includes(q))); };
        const found = Object.keys(data.branches).filter(hit).slice(0, 40);
        const exact = data.branches[q] && !data.branches[q].x, add = FCAL_OUT && data.canAddCheck && q && !exact;
        el.hidden = !add && (!found.length || (found.length === 1 && found[0] === q));
        input.setAttribute('aria-expanded', String(!el.hidden));
        el.innerHTML = found.map(b => '<button type="button" role="option" data-sug="' + esc(b) + '"><span>' + esc(b) + '</span><small>' + esc([data.branches[b].name, data.branches[b].co, data.branches[b].g, data.branches[b].a].filter(Boolean).join(' · ')) + '</small></button>').join('') + (add ? '<div class="fo-loc-none">No location matches this name.</div><button type="button" class="fo-loc-add" data-loc-op="add" data-loc-name="' + esc(q) + '">+ Add location "' + esc(q) + '"</button>' : '');
    }

    /* MIS: the Team Coordinator manages the location list by name (saved to the MIS master list; Charges data is never touched). */
    let locView = {removed: false, q: '', page: 0};
    function drawLoc(keepFocus) {
        const box = $('adLoc');
        if (!box || box.hidden) return;
        const isHo = k => [k.a, k.t, k.g].some(x => /^(HO|HEADOFFICE)/.test(String(x || '').toUpperCase().replace(/[^A-Z]/g, '')));
        const names = Object.keys(data.branches).filter(b => !isHo(data.branches[b]) && !!data.branches[b].x === locView.removed && b.includes(locView.q.trim().toUpperCase())).sort();
        const pages = Math.max(1, Math.ceil(names.length / 20));
        locView.page %= pages;
        box.innerHTML = '<div class="fo-loc"><div class="fo-loc-head"><h4>Manage locations</h4><button type="button" data-loc-manage>Done</button></div>'
            + '<div class="fo-loc-head" style="justify-content:flex-start"><button type="button" data-loc-tab="0" aria-pressed="' + !locView.removed + '">In the list</button><button type="button" data-loc-tab="1" aria-pressed="' + locView.removed + '">Removed</button></div>'
            + '<input type="search" data-loc-search aria-label="Search locations" placeholder="Search locations" value="' + esc(locView.q) + '">'
            + (names.slice(locView.page * 20, locView.page * 20 + 20).map(b => '<div class="fo-loc-row"><b>' + esc(b) + '</b><button type="button" data-loc-op="' + (locView.removed ? 'restore' : 'remove') + '" data-loc-name="' + esc(b) + '">' + (locView.removed ? 'Restore' : 'Remove') + '</button></div>').join('') || '<p class="note">' + (locView.q ? 'No location matches your search.' : locView.removed ? 'Nothing removed.' : 'No locations yet.') + '</p>')
            + '<div class="fo-loc-head"><span class="note">20 per page</span><button type="button" data-loc-next' + (pages > 1 ? '' : ' disabled') + '>Next</button></div>'
            + '<p class="note">Remove hides it from the MIS list only. Past schedules keep it, and you can restore it under Removed.</p></div>';
        box.oninput = e => { e.stopPropagation(); if (e.target.matches('[data-loc-search]')) { locView.q = e.target.value; locView.page = 0; drawLoc(true); } };
        box.onchange = e => e.stopPropagation();
        box.onkeydown = e => { if (e.key === 'Enter' && e.target.matches('input')) e.preventDefault(); };
        if (keepFocus) { const s = box.querySelector('[data-loc-search]'); s.focus(); s.setSelectionRange(s.value.length, s.value.length); }
    }
    function locClick(t) {
        let n;
        if (t.closest('[data-loc-manage]')) { const box = $('adLoc'); box.hidden = !box.hidden; locView = {removed: false, q: '', page: 0}; drawLoc(); return true; }
        if ((n = t.closest('[data-loc-tab]'))) { locView.removed = n.dataset.locTab === '1'; locView.page = 0; drawLoc(); return true; }
        if (t.closest('[data-loc-next]')) { locView.page++; drawLoc(); return true; }
        if (!(n = t.closest('[data-loc-op]'))) return false;
        const op = n.dataset.locOp, msg = $('adLocMsg'), token = (/value="([^"]*)"/.exec(data.csrf || '') || [])[1] || '';
        n.disabled = true; msg.hidden = true;
        fetch(FCAL_ROUTE, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, body: new URLSearchParams({action: 'location_item', op, name: n.dataset.locName, csrf_token: token})})
            .then(res => res.json().catch(() => ({})).then(j => { if (!res.ok || !j.ok) throw new Error(j.message || 'Could not save the location. Please retry.'); return j.data.name; }))
            .then(name => {
                const item = data.branches[name] || (data.branches[name] = {a: '', co: '', t: '', g: ''});
                if (op === 'remove') item.x = 1; else delete item.x;
                if (op === 'add') { if (!$('adB').readOnly) AD.bs.add(name); AD.b = ''; $('adB').value = ''; $('adSug').hidden = true; updForm(); }
                drawLoc();
            })
            .catch(err => { n.disabled = false; msg.textContent = err.message; msg.hidden = false; });
        return true;
    }

    /* V2.1061: the MIS Team Coordinator adds a checklist item right in the form; it is saved to the MIS list and then shows for everyone. */
    function addVisitItem(kind) {
        const reason = kind === 'reason', inp = $(reason ? 'adVrNew' : 'adVcNew'), name = inp ? inp.value.trim() : '', msg = $(reason ? 'adVrMsg' : 'adVcMsg'), btn = drawer.querySelector(reason ? '[data-vr-add]' : '[data-vc-add]');
        if (!name) { if (inp) inp.focus(); return; }
        const token = (/value="([^"]*)"/.exec(data.csrf || '') || [])[1] || '';
        btn.disabled = true;
        fetch(FCAL_ROUTE, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams({action: 'add_visit_item', kind: kind, label: name, csrf_token: token}).toString()})
            .then(res => res.json().catch(() => ({})).then(j => { if (!res.ok || !j.ok) throw new Error(j.message || 'Could not add the item. Please retry.'); return j.data; }))
            .then(list => {
                const target = reason ? VISIT_REASONS : VISIT_CHECKS; target.length = 0; list.forEach(x => { target.push(x); if (!reason) VISIT_CHECK_HINTS[x[0]] = x[2] || ''; });
                const added = list.filter(x => x[1] === name).pop();
                if (added) { if (reason) AD.vr = added[0]; else AD.vc.add(added[0]); }
                renderForm();
            })
            .catch(err => { btn.disabled = false; if (msg) { msg.textContent = err.message; msg.hidden = false; } });
    }
    document.addEventListener('keydown', e => { const id = e.target && e.target.id; if ((id === 'adVcNew' || id === 'adVrNew') && e.key === 'Enter') { e.preventDefault(); addVisitItem(id === 'adVrNew' ? 'reason' : 'check'); } });
    document.addEventListener('click', e => { const b = e.target.closest && e.target.closest('[data-vc-add],[data-vr-add]'); if (b) addVisitItem(b.hasAttribute('data-vr-add') ? 'reason' : 'check'); });

    /* ---------- events ---------- */
    document.addEventListener('click', e => {
        drawer.querySelectorAll('.acal-pick[open]').forEach(pick => {if (!pick.contains(e.target)) pick.open = false;});
        if (!holder.isConnected) return;
        const t = e.target;
        const q = sel => t.closest(sel);
        let n;
        if (q('[data-acal-add]') && canManage) { e.preventDefault(); assignmentChoice(st.sel); return; }
        if ((n = q('#viewSeg button'))) { st.view = n.dataset.view; if (st.view === 'week' && parse(st.sel).m !== st.m) st.sel = iso(Y, st.m, 1); render(); return; }
        if (q('#prevBtn')) { go(-1); return; }
        if (q('#nextBtn')) { go(1); return; }
        if (q('#todayBtn')) { backNow(); return; }
        if (q('[data-backnow]')) { backNow(); return; }
        if (q('[data-addany]')) { assignmentChoice(st.sel); return; }
        if ((n = q('[data-audclear]'))) { st.aud.clear(); render(); return; }
        if ((n = q('[data-aud]'))) { const name = n.dataset.aud; if (st.aud.has(name)) st.aud.delete(name); else st.aud.add(name); render(); return; }
        if ((n = q('[data-month]'))) { st.m = Number(n.dataset.month); st.sel = iso(Y, st.m, 1); st.view = 'month'; render(); return; }
        if ((n = q('[data-mini]'))) { st.sel = n.dataset.mini; st.m = parse(st.sel).m; st.view = 'week'; render(); return; }
        if ((n = q('#dayPanel [data-day-office]'))) { dateLock = true; openHeadOffice({activity_date:n.dataset.dayOffice}); return; }
        if ((n = q('#dayPanel [data-day-branch]'))) { dateLock = true; openForm({date:n.dataset.dayBranch}); return; }
        if ((n = q('#dayPanel [data-day-daily]'))) { openDailyEntry(n.dataset.dayDaily); return; }
        if (!drawer.hidden && drawer.contains(t)) {
            if ((n = q('[data-day-office]'))) { dateLock = true; openHeadOffice({activity_date:n.dataset.dayOffice}); return; }
            if ((n = q('[data-day-branch]'))) { dateLock = true; openForm({date:n.dataset.dayBranch}); return; }
            if ((n = q('[data-pk-nav]'))) {
                const dir = Number(n.dataset.pkNav), m = pickM + dir;
                if (m < 0 || m > 11) location.href = data.links.create.replace(/year=\d+/, 'year=' + (Y + dir)) + '&date=' + (Y + dir) + (dir > 0 ? '-01-01' : '-12-01');
                else { pickM = m; drawPick(); }
                return;
            }
            if ((n = q('[data-pk-day]'))) { $('assignmentDate').value = n.dataset.pkDay; drawPick(); return; }
            if ((n = q('[data-choice]'))) {
                const input = $('assignmentDate'); if (!input.reportValidity()) return;
                const date = input.value;
                dateLock = true;
                if (n.dataset.choice === 'office') openHeadOffice({activity_date: date}); else openForm({date});
                return;
            }
            if (q('[data-team-replace]') && AD) { AD.teamEdit = true; AD.replacePhysical = AD.replaceReporting = true; renderForm(); syncTeam(); dirty = true; return; }
            if (q('[data-team-all]') && HO) { delete $('hoForm').dataset.reviewed; HO.selected = new Set((data.roster || []).map(p => String(p.id))); syncTeam(); dirty = true; return; }
            if (q('[data-team-clear]') && HO) { delete $('hoForm').dataset.reviewed; HO.selected.clear(); syncTeam(); dirty = true; return; }
            if (q('[data-close]')) { hide(); return; }
            if ((n = q('[data-daily-fields]'))) { editDaily(n.dataset.dailyFields, true); return; }
            if ((n = q('[data-daily-branch]'))) { activityDrafts.set('fields:' + n.dataset.dailyBranch, {date: $('corDate').value, employee_id: $('corStaff').value, text: $('corText').value}); editDaily(n.dataset.dailyBranch); return; }
            if (q('[data-ho]')) { if (AD && AD.activity) editDaily(AD.activity.id, true); else openHeadOffice(); return; }
            if (q('[data-branch]')) { const date = HO && HO.date; const officeDraft = HO; openForm({date}); HO = null; savedOffice = officeDraft; return; }
            if ((n = q('[data-daily-reopen]'))) { const r = byId.get(String((drawer.querySelector('[data-daily-edit]') || {dataset: {}}).dataset.dailyEdit)); if (r) reopenReport(n, r); return; }
            if ((n = q('[data-daily-purge]'))) { const p = $('acalPurge'); p.hidden = !p.hidden; n.setAttribute('aria-expanded', String(!p.hidden)); if (!p.hidden) { p.scrollIntoView({block: 'nearest'}); $('purgeConfirm').focus(); } return; }
            if (q('[data-purge-keep]')) { $('acalPurge').hidden = true; const b = drawer.querySelector('[data-daily-purge]'); b.setAttribute('aria-expanded', 'false'); b.focus(); return; }
            if ((n = q('[data-purge-go]'))) { purgeDaily(n); return; }
            if ((n = q('[data-daily-edit]'))) { editDaily(n.dataset.dailyEdit, true); return; }
            if ((n = q('[data-conv-edit]'))) { editConv(n.dataset.convEdit); return; }
            if ((n = q('[data-visit-info]'))) { openRow(n.dataset.visitInfo, true); return; }
            if ((n = q('[data-i]'))) { openRow(n.dataset.i); return; }
            if ((n = q('[data-edit]'))) { openForm({row: n.dataset.edit, focusDate: true}); return; }
            if ((n = q('[data-closereport]'))) { openClose(n.dataset.closereport); return; }
            if ((n = q('[data-addday]'))) { assignmentChoice(n.dataset.addday); return; }
            if (AD) formClick(e);
            return;
        }
        if (q('#scrim')) { hide(); return; }
        if ((n = q('[data-edit]'))) { openForm({row: n.dataset.edit, focusDate: true}); return; }
        if ((n = q('[data-i]'))) { openRow(n.dataset.i); return; }
        if ((n = q('[data-d]'))) { if (!n.classList.contains('out')) openDay(n.dataset.d); }
    });
    function formClick(e) {
        const currentForm = drawer.querySelector('form'); if (currentForm) delete currentForm.dataset.reviewed;
        dirty = true;
        const t = e.target;
        if (FCAL_OUT && locClick(t)) return;
        let n = t.closest('[data-sug]');
        if (t.id === 'adB' && AD && !AD.id) showSug();
        if (n) { AD.bs.add(n.dataset.sug); AD.b = ''; $('adB').value = ''; $('adSug').hidden = true; updForm(); $('adB').focus(); return; }
        if ((n = t.closest('[data-bx]'))) { AD.bs.delete(n.dataset.bx); updForm(); return; }
        if ($('adSug') && !t.closest('.sugwrap')) $('adSug').hidden = true;
    }
    document.addEventListener('input', e => {
        if (!AD || drawer.hidden) return;
        const t = e.target;
        if (t.id === 'adB') { AD.b = t.value.trim().toUpperCase(); t.value = AD.b; const k = data.branches[AD.b]; if (k && AD.id) Object.assign(AD, {a: k.a, co: k.co, t: k.t}); showSug(); updForm(); }
        else if (t.id === 'adD1') { AD.d1 = t.value; if (AD.multi && AD.d2 && AD.d2 < AD.d1) { AD.d2 = AD.d1; if ($('adD2')) $('adD2').value = AD.d2; } updForm(); }
        else if (t.id === 'adD2') { AD.d2 = t.value; updForm(); }
        else if (t.id === 'adVs') { AD.vs = t.value; updForm(); }
        else if (t.id === 'adVe') { AD.ve = t.value; updForm(); }
        else if (t.id === 'adA') AD.a = t.value;
        else if (t.id === 'adC') AD.co = t.value;
        else if (t.id === 'adCl') AD.closed = t.value;
        else if (t.id === 'adRm') { AD.remarks = t.value; updForm(); }
    });
    document.addEventListener('change', e => {
        if (!AD || drawer.hidden) return;
        const t = e.target;
        if (t.id === 'adT') AD.t = t.value;
        else if (t.id === 'adVr') { AD.vr = t.value; updForm(); }
        else if (t.hasAttribute('data-vc')) { t.checked ? AD.vc.add(t.value) : AD.vc.delete(t.value); updForm(); }
        else if (t.id === 'adMo') { AD.month = Number(t.value); updForm(); }
        else if (t.id === 'adMulti') { AD.multi = t.checked; if (!AD.multi) AD.d2 = ''; updForm(true); }
    });
    document.addEventListener('input', e => {
        if (drawer.hidden || !drawer.contains(e.target)) return;
        const t = e.target, state = HO || AD;
        dirty = true;
        const form = t.closest('form'); if (form) {delete form.dataset.reviewed; const review = form.querySelector('[data-assignment-review]'); if (review) review.hidden = true;}
        if (t.hasAttribute('data-team-search')) {
            let shown = 0;
            drawer.querySelectorAll('[data-team-opt]').forEach(opt => {opt.hidden = !opt.dataset.search.includes(t.value.trim().toLowerCase()); if (!opt.hidden) shown++;});
            drawer.querySelector('[data-team-none]').hidden = shown > 0;
        }
        if (state && t.dataset.teamRemarks) state.instructions[t.dataset.teamRemarks] = t.value;
        if (state && t.dataset.teamDuty) {state.duties[t.dataset.teamDuty] = t.value; syncTeam();}
        if (HO && t.dataset.hoField) {
            const field = t.dataset.hoField, ctl = name => drawer.querySelector('[data-ho-field="' + name + '"]');
            HO[field] = t.value;
            if (field === 'reason') { ctl('remarks').required = HO.reason === 'PI'; drawer.querySelector('[data-ho-remarks-hint]').textContent = HO.reason === 'PI' ? '(required)' : '(optional)'; }
            if (field === 'start' || field === 'end') ctl('end').setCustomValidity(HO.start && HO.end && HO.end <= HO.start ? 'End time must be after start time.' : '');
        }
    });
    document.addEventListener('change', e => {
        if (drawer.hidden || !drawer.contains(e.target)) return;
        dirty = true;
        const t = e.target, state = HO || AD, form = t.closest('form');
        if (form) delete form.dataset.reviewed;
        if (t.hasAttribute('data-dd-check')) drawer.querySelector('[data-dd-count]').textContent = 'Selected: ' + drawer.querySelectorAll('[data-dd-check]:checked').length;
        if (t.id === 'ddReason') { const o = $('ddRemarks'); o.required = t.value === 'OTHER'; o.placeholder = t.value === 'OTHER' ? 'Required for Other' : 'Optional, e.g. Family emergency'; }
        if (state && t.hasAttribute('data-team-check')) {
            const id = t.value;
            if (t.checked && !HO && state.selected.size >= 3) {t.checked = false; drawer.querySelector('[data-team-error]').textContent = 'On-site assignments allow a maximum of three people.'; return;}
            if (t.checked) state.selected.add(id); else state.selected.delete(id);
            syncTeam();
        }
        if (HO && t.hasAttribute('data-sec-check')) {
            if (t.checked) HO.sections.add(t.value); else HO.sections.delete(t.value);
            drawer.querySelector('[data-sec-summary]').textContent = sectionSummary(HO.sections);
            drawer.querySelector('[data-sec-count]').textContent = 'Selected: ' + HO.sections.size;
            drawer.querySelector('[data-sec-info]').textContent = sectionInfo(HO.sections);
        }
    });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Enter' || !AD || AD.id || e.target.id !== 'adB') return;
        e.preventDefault();
        if (data.branches[AD.b] && !data.branches[AD.b].x && !e.target.readOnly) { AD.bs.add(AD.b); AD.b = ''; e.target.value = ''; $('adSug').hidden = true; updForm(); }
    });
    document.addEventListener('focusin', e => {
        if (!AD || e.target.id !== 'adB' || AD.id) return;
        if (!e.target.readOnly) return; // list opens on click/typing only, not on auto-focus
        // locked: explain and jump to the first missing When field instead of a dead click
        const hint = $('adLock'), miss = ['adD1', 'adVs', 'adVe'].map($).find(f => f && !f.value);
        hint.hidden = false; hint.classList.remove('nudge'); void hint.offsetWidth; hint.classList.add('nudge');
        if (miss) miss.focus();
    });
    document.addEventListener('keydown', e => {
        // Enter in the typed confirm must not submit the correction form (its first button is Remove).
        if (e.key === 'Enter' && e.target.id === 'purgeConfirm') { e.preventDefault(); purgeDaily(drawer.querySelector('[data-purge-go]')); return; }
        if (!drawer.hidden && !inline && e.key === 'Tab') {
            const focusable = [...drawer.querySelectorAll('button, input, select, textarea, a[href], [tabindex="0"]')].filter(el => !el.disabled && el.getClientRects().length);
            const first = focusable[0], last = focusable.at(-1);
            if (e.shiftKey && document.activeElement === first) {e.preventDefault(); last.focus();}
            else if (!e.shiftKey && document.activeElement === last) {e.preventDefault(); first.focus();}
        }
        const openPick = e.key === 'Escape' && drawer.querySelector('.acal-pick[open]');
        if (openPick) { e.preventDefault(); openPick.open = false; openPick.querySelector('summary').focus(); return; }
        if (e.key === 'Escape' && !drawer.hidden && !inline) { e.preventDefault(); hide(); return; }
        const day = e.target && e.target.closest ? e.target.closest('.day2[data-d]') : null;
        if (day && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openDay(day.dataset.d); }
    });
    document.addEventListener('change', e => { const f = e.target.closest && e.target.closest('#visitChange'); if (f && e.target.name === 'rd_change') { $('vcSave').disabled = f.elements.rd_change.value === 'keep'; f.querySelectorAll('.acal-rd-opt').forEach(o => o.classList.toggle('sel', o.querySelector('input').checked)); } });
    document.addEventListener('change', e => { if (e.target.closest && e.target.closest('#dailyCorrection.acal-rd')&& e.target.matches('[data-rd-opt],#rdNew,#rdNone,#corStaff')) rdSync(); });
    document.addEventListener('submit', e => {
        const f = e.target;
        if (e.target.id === 'dailyCorrection' && e.target.dataset.rdConv && !$('corChg').value) { e.preventDefault(); toast('Choose a reason of change before saving.'); $('corChg').focus(); return; }
        if (e.target.id === 'dailyCorrection' && e.submitter && e.submitter.value === 'REMOVE' && !$('corChg').value) { e.preventDefault(); toast('Choose a reason of change before removing.'); $('corChg').focus(); return; }
        if (e.target.id === 'dailyCorrection' && e.submitter && e.submitter.value === 'REMOVE' && !window.confirm('Remove this activity from the Calendar? The original history will be kept.')) e.preventDefault();
        // Remove must never carry the On-site / H.O boxes (the On-site box posts a conversion).
        else if (f.id === 'dailyCorrection' && f.dataset.rdId && e.submitter && e.submitter.value === 'REMOVE') $('rdOn').disabled = $('rdHo').disabled = true;
        if (e.target.id === 'acalDelForm') {
            // The reason fields live in the edit form; copy them into the separate delete form.
            const chg = $('adChg'), del = e.target;
            if (!chg || !chg.value) { e.preventDefault(); toast('Choose a reason of change before deleting.'); if (chg) chg.focus(); return; }
            del.elements.change_reason.value = chg.value; del.elements.change_remarks.value = $('adChgRm').value;
            if (!window.confirm('Delete this schedule row? Its history is kept.')) e.preventDefault();
        }
        if (['acalForm','hoForm'].includes(e.target.id)) {
            const state = HO || AD, form = e.target;
            if (HO && !FCAL_OUT && !HO.sections.size) {e.preventDefault(); toast('Select at least one section.'); return;}
            if ((HO || AD.teamEdit) && !state.selected.size) {e.preventDefault(); toast('Select at least one person.'); return;}
        }
        if (e.target.id === 'acalForm' && AD) {
            if (AD.activity && !window.confirm('Replace this daily activity with the branch inventory shown? The original activity and its history will be kept.')) { e.preventDefault(); return; }
            // an unticked "more than one day" must not send a stale end date
            if (!AD.multi && $('adD2')) $('adD2').value = '';
        }
    });

    render();
    const open = data.open || {};
    if (data.createPage) { if (!data.canHeadOffice || data.branchRetry) openForm({date: open.date || ''}); else if (open.ho && data.hoRetry) openHeadOffice(data.hoRetry); else assignmentChoice(open.date); }
    else if (canManage && open.ho) openHeadOffice(data.hoRetry);
    else if (data.correctionRetry && canReportManage) editDaily('daily:' + (data.correctionRetry.source_kind === 'NATIVE' ? 'native:' : '') + data.correctionRetry.source_id, true);
    else if (canManage && open.add) {if (data.branchRetry) openForm({date:open.date || ''}); else assignmentChoice(open.date || st.sel);}
    else if (open.edit) {
        if (byId.has(String(open.edit))) { if (canManage) openForm({row: open.edit, focusDate: false}); else openRow(open.edit); }
        else toast('That row is hidden by the current filters.');
    }
})();

/* The "/" shortcut that focuses the search box. */
(() => {
    'use strict';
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

/* V2.647: Report tab - Charges Monitoring chart engine (same chart types, geometry and Graph Options as assets/charges_overview.js). Replaces the V2.646 stacked-bar block. */
(() => {
    'use strict';
    const root = document.getElementById('acalReportContent');
    const dataEl = document.getElementById('acalRepData');
    if (!root || !dataEl) return;
    let DATA;
    try { DATA = JSON.parse(dataEl.textContent); } catch (e) { return; }
    const ROWS = DATA.rows || [];
    const DUE = Number(DATA.due) || 0;
    const panelOf = w => root.querySelector('[data-w="' + w + '"]');
    const boxEl = w => panelOf(w).querySelector('[data-box]');
    const goEl = w => panelOf(w).querySelector('[data-go]');
const MS=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const NS='http://www.w3.org/2000/svg',BAR_DEPTHS={flat:0,extruded:8,deep:16,floor:9},DONUT_STYLES={tilt:{ry:62,depth:9,floor:false},face:{ry:80,depth:9,floor:false},deep:{ry:62,depth:15,floor:true},flat:{ry:80,depth:0,floor:false}};
const svn=(t,a)=>{const n=document.createElementNS(NS,t);for(const k in a)n.setAttribute(k,String(a[k]));return n;};
const shadeHex=(hex,f)=>{const m=/^#([0-9a-f]{6})$/i.exec(String(hex));if(!m)return hex;const n=parseInt(m[1],16);return 'rgb('+[(n>>16)&255,(n>>8)&255,n&255].map(c=>Math.max(0,Math.min(255,Math.round(f>=0?c+(255-c)*f:c*(1+f))))).join(',')+')';};
const SCOL={closed:'#1f9d63',open:'#7c4dff',ahead:'#8aa4c8',nos:'#e0a100',counted:'#1765db',planned:'#8aa4c8',phys:'#1765db',rep:'#7c4dff',on:'#1f9d63',late:'#e5484d',q1:'#1765db',q2:'#7c4dff',q3:'#e0a100',q4:'#1f9d63'};
const SLAB={closed:'Report closed',open:'Counted, report open',ahead:'Planned (date ahead)',nos:'Not yet scheduled',counted:'Counted',planned:'Planned',phys:'Physical count',rep:'Reporting',on:'On time',late:'Late'};
/* V2.862 Schedule KPI series (Onsite, H.O, Cancelled / Changed, Personnel) */
Object.assign(SCOL,{vis:'#1f9d63',rem:'#e0a100',rvREGULAR:'#1765db',rvTURNOVER:'#7c4dff',rvSPECIAL:'#0f9aa8',rvOTHER:'#e0a100',rvNONE:'#8aa4c8',hNONE:'#8aa4c8',cons:'#1765db',cho:'#7c4dff',cday:'#e0a100',pho:'#7c4dff',pons:'#1765db',pabs:'#e5484d',plwp:'#0f9aa8',plwop:'#c25ab0',plv:'#8a6d3b',prd:'#8aa4c8',ppres:'#1f9d63',aHO:'#7c4dff',aONS:'#1f9d63',aACT:'#1765db',aRD:'#8aa4c8',aABS:'#e5484d',aLV:'#8a6d3b',aLWP:'#0f9aa8',aLWOP:'#c25ab0'});
Object.assign(SLAB,{vis:'Visited',rem:'Remaining',rvREGULAR:'Regular inventory',rvTURNOVER:'Turnover inventory',rvSPECIAL:'Special inventory',rvOTHER:'Other',rvNONE:'Reason not recorded',hNONE:'Reason not recorded',cons:'Onsite',cho:'H.O',cday:'Other daily',pho:'H.O',pons:'Onsite',pabs:'Absent',plwp:'Leave with pay',plwop:'Leave without pay',plv:'Leave (type not set)',prd:'Rest Day',ppres:'Present',aHO:'Head Office',aONS:'Branch work',aACT:'Other activity',aRD:'Rest day',aABS:'Absent',aLV:'Leave',aLWP:'Leave with pay',aLWOP:'Leave without pay'});
/* V2.1061: MIS has its own reasons of visit (Team Coordinator list); Audit/Admin keep the four built-in ones. */
const RV_OLD=['REGULAR','TURNOVER','SPECIAL','OTHER'],RV_ALL=DATA.visitReasons||[],RVL=RV_ALL.some(x=>RV_OLD.includes(x[0]))||!RV_ALL.length?RV_OLD:RV_ALL.map(x=>x[0]),RV_PAL=['#1765db','#7c4dff','#0f9aa8','#e0a100','#1f9d63','#c25ab0','#e5484d','#8a6d3b'];
RVL.forEach((c,i)=>{if(!RV_OLD.includes(c)){SCOL['rv'+c]=RV_PAL[i%RV_PAL.length];SLAB['rv'+c]=(RV_ALL.find(x=>x[0]===c)||[0,c])[1];}});
/* V2.900 Summary per Audit Personnel attendance: one Leave column = with pay + without pay + type not set (distinct days) */
Object.assign(SCOL,{pleave:'#8a6d3b'});Object.assign(SLAB,{pleave:'Leave'});
const ATT={ABS:'pabs',RD:'prd',LWP:'pleave',LWOP:'pleave',LV:'pleave'};
/* same rule as the Personnel panel: Present = H.O / Onsite / other work days minus Absent, leave and Rest Day; series -> Map(date -> rows) */
function attOf(R){const M={ppres:new Map(),pabs:new Map(),pleave:new Map(),prd:new Map()},off=new Set(R.filter(r=>ATT[r.k]).map(r=>r.dt));
 R.forEach(r=>{const s=ATT[r.k]||(['HO','ONS','ACT'].includes(r.k)&&!off.has(r.dt)?'ppres':'');if(!s)return;if(!M[s].has(r.dt))M[s].set(r.dt,[]);M[s].get(r.dt).push(r);});return M;}
const HOS=Object.keys(DATA.hoReasons||{}).map(k=>'h'+k).concat('hNONE'),HOC=['#1765db','#7c4dff','#0f9aa8','#e0a100','#c25ab0'];
Object.entries(DATA.hoReasons||{}).forEach(([k,l],i)=>{SLAB['h'+k]=l;SCOL['h'+k]=HOC[i%HOC.length];});
const KD=(DATA.kpi&&DATA.kpi.days)||[],KC=(DATA.kpi&&DATA.kpi.chg)||[],up=s=>String(s||'').trim().toUpperCase(),RN={};
const SN=Object.assign({},DATA.staffAll,DATA.roster); /* id -> 'NAME (code)', inactive staff included */
Object.entries(SN).forEach(([id,n])=>{const plain=up(n.replace(/\s*\([^)]*\)$/,''));if(!(plain in RN)||id in (DATA.roster||{}))RN[plain]=id;RN[up(n)]=id;}); /* plain name too: inventory rows carry names without the code; active staff win a shared name */
/* name -> staff id; a short legacy name ("Janelle", alias "Anne" = ANNIE) maps only when exactly one staff name starts with it (active staff first, then all); 2+ = stays unlinked */
const lk=s=>up(s).replace(/[^A-Z ]/g,'').replace(/\s+/g,' ').trim();
const rid=nm=>{const u=up(nm);if(!u)return '';if(!(u in RN)){
 const c=new Set([lk(u)]);Object.entries(DATA.alias||{}).forEach(([raw,to])=>{if(up(to)===u||lk(raw)===lk(u))c.add(lk(raw));});c.delete('');
 const hit=src=>{const ids=Object.keys(src||{}).filter(id=>{const p=lk(String(src[id]).replace(/\s*\([^)]*\)$/,''));return [...c].some(k=>p.startsWith(k+' '));});return ids.length===1?ids[0]:ids.length?'':null;};
 const a=hit(DATA.roster);RN[u]=a!==null?a:(hit(SN)||'');}return RN[u];};
/* change reasons that are days away from work */
const OFFK={ABSENT:'ABS',LWP:'LWP',LWOP:'LWOP'};
const spanDays=(a,b)=>{const out=[],e=Date.parse((b&&b>a?b:a)+'T00:00:00Z');for(let t=Date.parse(a+'T00:00:00Z');t<=e&&out.length<62;t+=864e5)out.push(new Date(t).toISOString().slice(0,10));return out;};
let PDC=null;
/* one row per staff-day: daily activities, onsite inventory days (physical counters) and Absent / leave from reasons of change; up to today only */
function pdays(){if(PDC)return PDC;const a=[],add=(id,n,dt,k,x)=>{if(!dt||dt>DATA.today)return;id=id?String(id):'';a.push(Object.assign({id:id||'n:'+up(n),n:(id&&SN[id])||n||'Unassigned staff',dt,k,y:+dt.slice(0,4),m:+dt.slice(5,7)-1},x));};
 KD.forEach(r=>add(r.e||rid(r.n),r.n,r.dt,r.k,{secs:r.secs,pl:r.pl,b:r.b,a:r.a,c:r.c,g:r.g}));
 /* inventory staff: roster ids, else the name resolved through the roster, else n:NAME (same key as daily rows) */
 ROWS.forEach(r=>{if(!r.dt)return;const ids=(r.pids||[]).length?r.pids.map(id=>[id,'']):(r.p||[]).map(nm=>[rid(nm),nm]);spanDays(r.dt,r.de).forEach(d=>ids.forEach(([id,nm])=>add(id,nm,d,'ONS',{a:r.a,c:r.c,g:r.g,b:r.b})));});
 KC.forEach(r=>{const k=OFFK[r.rc];if(k&&r.d0&&r.n0)add(rid(r.n0),r.n0,r.d0,k);});
 return PDC=a;}
/* H.O sections; rows without one fall back to the place from the import text */
const hoSecs=r=>r.secs&&r.secs.length?r.secs:[[r.pl||'H.O (place not recorded)','','']];
const base=(extra)=>Object.assign({type:'bar',barStyle:'extruded',donutStyle:'tilt',highlight:'on',axis:'count',display:'total',labels:'on',topn:'all',col:{}},extra);
const DEF={fun:base({gby:'per'}),fap:base({order:'size'}),hod:base({order:'size'}),brd:base({order:'size'}),acc:base({}),trend:base({data:'status',order:'cal'}),area:base({order:'az',gby:'per',sm:'counted'}),aud:base({order:'work',topn:'10',gby:'per',sm:'phys'}),tim:base({type:'bar',group:'per',order:'az'}),qtr:base({type:'bar',metric:'counted',by:'q',order:'az'}),ons:base({data:'status',gby:'area',order:'size'}),ho:base({gby:'dep',order:'size'}),chg:base({order:'size'}),per:base({order:'az'}),act:base({})};
let OPT=JSON.parse(JSON.stringify(DEF));
const store=()=>window.ORDESKPrefs||localStorage;
let oldPer=null;
try{const sv=JSON.parse(store().getItem('acal_rep_opts2')||'null');if(sv&&store().getItem('acal_rep_style3')!=='1'){['tim','qtr'].forEach(k=>{if(sv[k]&&(sv[k].type==='gauge'||sv[k].type==='table'))delete sv[k].type;});if(sv.tim)delete sv.tim.group;store().setItem('acal_rep_style3','1');}if(sv){oldPer=sv.trend&&sv.trend.per&&sv.trend.per.m;for(const w in DEF)if(sv[w])OPT[w]=Object.assign({},DEF[w],sv[w]);}}catch(e){}
const save=()=>{try{store().setItem('acal_rep_opts2',JSON.stringify(OPT));}catch(e){}};
/*PERIOD-CORE: Monthly / Quarterly / Yearly selection kept PER PANEL (kpi, trend, area, aud, tim, qtr); null = All, [] = Clear. use(w) points PER at that panel's state. */
const MFULL=['January','February','March','April','May','June','July','August','September','October','November','December'];
const YEARS=(DATA.years&&DATA.years.length?DATA.years:[DATA.year]).map(Number).sort((a,b)=>a-b);
const newPer=()=>({mode:'m',sel:{m:null,q:null,y:null}}),PKEYS=['kpi','trend','area','aud','tim','qtr'].concat(DATA.kpi?['ons','ho','chg','per','act','fun','hod']:[],['brd','acc']),PERS={};
/* V2.893 filters are PER PANEL too (Area, Company, Group SW/OCAMPOS, Date From/To); fap shares fun's period + filters */
const newF=()=>({a:'All',c:'All',g:'All',u:'All',f:'',t:''}),RFS={},FKEYS=['kpi','fun','hod','brd','acc'];
PKEYS.forEach(k=>{PERS[k]=newPer();RFS[k]=newF();});
let PER=PERS.kpi,rF=RFS.kpi;
const use=w=>{const k=w==='fap'?'fun':w;PER=PERS[k]||PERS.kpi;rF=RFS[k]||RFS.kpi;};
const pAll=()=>PER.mode==='m'?MFULL.map((_,i)=>i):PER.mode==='q'?[0,1,2,3]:YEARS;
const pPick=()=>PER.sel[PER.mode]||pAll();
const pOf=r=>PER.mode==='y'?r.y:PER.mode==='q'?Math.floor(r.m/3):r.m;
const plabel=id=>PER.mode==='m'?MFULL[id]:PER.mode==='q'?'Q'+(id+1):String(id);
const plab=id=>PER.mode==='m'?MS[id].toUpperCase():plabel(id);
const pUnit=()=>PER.mode==='m'?'months':PER.mode==='q'?'quarters':'years';
// Monthly/Quarterly show the Year filter's year; undated rows count only while All is picked. Yearly spans every year.
function inPer(r){const s=PER.sel[PER.mode];if(PER.mode==='y')return !s||s.includes(r.y);if(r.y!==DATA.year)return false;return !s||(r.m>=0&&s.includes(pOf(r)));}
/* V2.862 Period date From-To: applies on top of the picker; undated rows drop out while it is set */
const inRange=r=>(!rF.f||(r.dt&&r.dt>=rF.f))&&(!rF.t||(r.dt&&r.dt<=rF.t));
/*END-PERIOD-CORE*/
function loadPer(p,sp){if(!sp||!['m','q','y'].includes(sp.mode))return;p.mode=sp.mode;['m','q','y'].forEach(k=>{const a=sp.sel&&sp.sel[k];p.sel[k]=Array.isArray(a)&&a.length?a:null;});/* a saved Clear ([]) must not reopen as an empty dashboard: reload = All */
 if(p.sel.y){p.sel.y=p.sel.y.filter(y=>YEARS.includes(y));if(p.sel.y.length===YEARS.length)p.sel.y=null;}}
try{const s2=JSON.parse(store().getItem('acal_rep_period2')||'null'),s1=JSON.parse(store().getItem('acal_rep_period')||'null');
 if(s2)PKEYS.forEach(k=>loadPer(PERS[k],s2[k]));
 else if(s1)PKEYS.forEach(k=>loadPer(PERS[k],s1));/* V2.766 shared selection: copy once to every panel */
 else if(Array.isArray(oldPer)&&oldPer.length)PERS.trend.sel.m=oldPer;}catch(e){}
const savePer=()=>{try{store().setItem('acal_rep_period2',JSON.stringify(PERS));}catch(e){}};
const perTag=()=>{const ps=pPick(),all=ps.length===pAll().length;if(PER.mode==='y')return ps.join(' + ');return DATA.year+' · '+(PER.mode==='q'?ps.map(i=>'Q'+(i+1)).join(' + '):all?'January – December':ps.map(i=>MFULL[i].slice(0,3)).join(' + '));};
const perText=()=>{const n=pPick().length,t=pAll().length;return (PER.mode==='m'?'Monthly':PER.mode==='q'?'Quarterly':'Yearly')+' · '+(n===t?'all '+t+' '+pUnit():n+' of '+t+' '+pUnit());};
const perNames=()=>pPick().map(plabel).join(', ')||'None';
/* Charges layout: Area / Auditor charts put the periods on the x-axis (Group by Period, default); splitOn = that layout. ENT = entity names that become the bars. */
const ENT={};
const splitOn=w=>(w==='area'||w==='aud')&&OPT[w].gby!=='ent';
function qCols(){use('qtr');const by=PER.mode==='y'?'y':OPT.qtr.by,ps=pPick();
 if(by==='y')return ps.map((y,i)=>({id:'y'+(i+1),label:String(y),t:r=>r.y===y}));
 const ms=PER.mode==='m'?ps:PER.mode==='q'?ps.flatMap(q=>[q*3,q*3+1,q*3+2]):MFULL.map((_,i)=>i);
 if(by==='m')return ms.map(m=>({id:'m'+m,label:MS[m].toUpperCase(),t:r=>r.m===m}));
 const qs=PER.mode==='q'?ps:[...new Set(ms.map(m=>Math.floor(m/3)))];
 return qs.map(q=>({id:'q'+(q+1),label:'Q'+(q+1),t:r=>r.m>=0&&Math.floor(r.m/3)===q}));}
const TYPES={bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table',gauge:'Semi-donut'};
const T4=['bar','horizontal','line','table'],TG=['gauge','bar','horizontal','line','table'];
const W={
 trend:{t:'Inventory Trend',types:T4,s:'Report status per period',q:[['data','Trend Data',[['status','Report status'],['cov','Coverage']]]],opts:['type','barStyle','highlight','axis','display','labels',['order','Order',[['cal','Calendar'],['size','Most slots first']]],'col']},
 area:{t:'Area Coverage',s:'Counted vs planned slots per area',q:[['gby','Group by',[['per','Period'],['ent','Area']]],['sm','Compare',[['counted','Counted'],['planned','Planned']],2]],types:T4,opts:['type','barStyle','highlight','axis',['topn','Show',[['all','All'],['5','Top 5'],['10','Top 10']]],'display','labels',['order','Order',[['az','Area A-Z'],['hi','Highest coverage'],['lo','Lowest coverage'],['size','Most slots']]],'col']},
 aud:{t:FCAL_STAFF+' Workload',s:'Physical counts plus reports handled',q:[['gby','Group by',[['per','Period'],['ent',FCAL_STAFF]]],['sm','Compare',[['phys','Physical count'],['rep','Reporting']],2]],types:T4,opts:['type','barStyle','highlight','axis',['topn','Show',[['all','All'],['5','Top 5'],['10','Top 10']]],'display','labels',['order','Order',[['work','Most work'],['az','Name A-Z']]],'col']},
 tim:{t:'Report Timeliness',s:'Closed reports vs the '+DUE+' working day rule',types:TG,opts:['type','barStyle','donutStyle','highlight','axis',['group','Group by',[['all','Overall'],['per','Period'],['area','Area'],['rep','Reporting auditor']]],'display','labels','col']},
 qtr:{t:'QTR Report',s:'Counted and planned slots by area and period',types:T4,opts:['type','barStyle','highlight','axis',['metric','Metric',[['counted','Counted'],['planned','Planned'],['cov','Coverage %']]],['by','Compare by',[['q','Quarter'],['m','Month'],['y','Year']]],['topn','Show',[['all','All'],['5','Top 5']]],'display','labels',['order','Order',[['az','Area A-Z'],['hi','Highest coverage'],['size','Most slots']]],'col']}};
const TOPN=['topn','Show',[['all','All'],['5','Top 5'],['10','Top 10']]];
if(DATA.kpi)Object.assign(W,{
 ons:{t:'Onsite Visits',s:'Branch inventories: visited (count day passed) vs remaining',types:T4,q:[['data','Show',[['status','Visited vs remaining'],['reason','Reason of visit']]],['gby','Group by',[['area','Area'],['co','Company']]]],opts:['type','barStyle','highlight','axis',TOPN,'display','labels',['order','Order',[['size','Most branches'],['az','A-Z']]],'col']},
 ho:{t:'Head Office Visits',s:'H.O visits by reason of visit; one visit = one section on one day',types:T4,q:[['gby','Group by',[['dep','Department'],['co','Company'],['sec','Section']]]],opts:['type','barStyle','highlight','axis',TOPN,'display','labels',['order','Order',[['size','Most visits'],['az','A-Z']]],'col']},
 chg:{t:'Cancelled / Changed',s:'Schedule changes by reason of change. Open Change records for the full list.',types:T4,opts:['type','barStyle','highlight','axis','display','labels',['order','Order',[['size','Most changes'],['az','A-Z']]],'col']},
 per:{t:'Personnel',s:'Days per staff up to today. Present = days with H.O, Onsite or other work, minus Absent, leave and Rest Day.',types:T4,opts:['type','barStyle','highlight','axis',TOPN,'display','labels',['order','Order',[['az','Name A-Z'],['size','Most present days']]],'col']},
 act:{t:'Daily Activities',s:'Staff-days by activity type from the Daily Schedule import and Calendar entries',types:T4,opts:['type','barStyle','highlight','axis','display','labels','col']},
 fun:{t:'Functional Assignments',s:'H.O + Onsite staff-days; one staff on one day counts once per type',types:T4,q:[['gby','Group by',[['per','Period'],['area','Area'],['co','Company'],['grp','SW / Ocampos']]]],opts:['type','barStyle','highlight','axis','display','labels','col']},
 fap:{t:'Summary per '+FCAL_LABEL+' Personnel',s:'Staff-days per staff; follows the Functional Assignments period and filters',types:T4,opts:['type','barStyle','highlight','axis',TOPN,'display','labels',['order','Order',[['size','Most staff-days'],['az','Name A-Z']]],'col']},
 hod:{t:'H.O Assignment',s:'H.O staff-days per department; pick a department below to see its sections',types:T4,opts:['type','barStyle','highlight','axis',TOPN,'display','labels',['order','Order',[['size','Most staff-days'],['az','A-Z']]],'col']}});
/* V2.893 branch KPIs (every dashboard viewer): DATA.br = one row per roster branch-period, same source as Branch Overview */
Object.assign(W,{
 brd:{t:'Branches',s:'Visited vs for visit branches; pick a status, then an area below',types:T4,opts:['type','barStyle','highlight','axis',TOPN,'display','labels',['order','Order',[['size','Most branches'],['az','A-Z']]],'col']},
 acc:{t:'Accomplishment',s:'Visited share of target branches: SW per quarter, Ocampos per month',types:T4,opts:['type','barStyle','highlight','display','labels','col']}});
Object.assign(SCOL,{bvis:'#1f9d63',brem:'#e0a100',asw:'#1765db',aoc:'#7c4dff'});Object.assign(SLAB,{bvis:'Visited',brem:'For visit',asw:'SW %',aoc:'Ocampos %'});
const BR=DATA.br||[],DR={brd:{st:'',area:''},hod:{dept:''}},isSW=r=>String(r.p||'')[0]==='Q',grpName=g=>g==='SW'?'SW':'Ocampos';
/* D6: Monthly = OCAMPOS month picked, SW quarter containing any picked month; Quarterly = quarter picked; Yearly = year picked */
function brIn(r,s){if(PER.mode==='y')return !s||s.includes(r.y);if(r.y!==DATA.year)return false;if(!s)return true;return PER.mode==='q'?s.includes(Math.floor(r.m/3)):(isSW(r)?[r.m,r.m+1,r.m+2]:[r.m]).some(m=>s.includes(m));}
const inDates=d=>(!rF.f||d>=rF.f)&&(!rF.t||d<=rF.t);
function brRows(){const s=PER.sel[PER.mode];return BR.filter(r=>brIn(r,s)&&(rF.a==='All'||r.a===rF.a)&&(rF.c==='All'||r.c===rF.c)&&(rF.g==='All'||r.g===rF.g)).map(r=>Object.assign({},r,{v:r.v&&(!rF.f&&!rF.t||(r.d||[]).some(inDates))?1:0}));}
/* Group SW/Ocampos: Ocampos = these 4 companies only, SW = every other company; with a group picked the Branches chart shows one series per branch code across the periods */
const OCO=c=>/ALMANDITE|CRYSSOBERYL|OCAMPO|ARTCHIC/i.test(c||''),coOK=(c,g)=>g==='All'||(g==='OCAMPOS')===OCO(c),bm=()=>rF.g!=='All'&&!DR.brd.st&&!DR.brd.area,BCOL=['#1765db','#7c4dff','#e0a100','#1f9d63','#e5484d','#0f9aa8','#c25ab0','#8a6d3b','#4a6fa5','#7a8b99'],bCodes=()=>[...new Set(BR.filter(r=>r.g===rF.g&&(rF.a==='All'||r.a===rF.a)&&(rF.c==='All'||r.c===rF.c)).map(r=>r.b))].sort();
const brAgg=R=>{const m={};R.forEach(r=>{const x=m[r.b]=m[r.b]||{b:r.b,a:r.a||'Area not set',c:r.c,g:r.g,v:0,d:new Set(),p:new Set(),r:new Set()};if(r.v){x.v=1;(r.d||[]).filter(inDates).forEach(d=>{x.d.add(d);const s=(r.sd||{})[d]||[[],[]];s[0].forEach(n=>x.p.add(n));s[1].forEach(n=>x.r.add(n));});}});return Object.values(m);};
/* V2.896: Staff cell = Physical and Reporting kept apart so no one is hidden */
const brStaff=b=>[[b.p,'Physical'],[b.r,'Reporting']].filter(([s])=>s.size).map(([s,l])=>[...s].sort().join(', ')+' ('+l+')').join(' · ')||'—';
/* the ONE formula for cards, fun, fap, hod and export: distinct (staff, date) per type; H.O has no area/group so only Company narrows it */
function kpiCalc(w){use(w);const H=[],O=[],hs=new Set(),os=new Set();
 pdays().forEach(r=>{if(!inPer(r)||!inRange(r))return;
  if(r.k==='HO'&&(rF.c==='All'||(r.secs||[]).some(s=>s[2]===rF.c))){H.push(r);hs.add(r.id+'|'+r.dt);}
  else if(r.k==='ONS'&&(rF.a==='All'||r.a===rF.a)&&(rF.c==='All'||r.c===rF.c)&&(rF.g==='All'||r.g===rF.g)){O.push(r);os.add(r.id+'|'+r.dt);}});
 const R=brRows(),A=brAgg(R),vis=A.filter(b=>b.v).length,cm=DATA.year<+String(DATA.today).slice(0,4)?11:+String(DATA.today).slice(5,7)-1;
 const last=t=>{const x=R.filter(r=>t(r)&&r.y===DATA.year&&r.m<=cm);if(!x.length)return null;const m=Math.max(...x.map(r=>r.m)),y=x.filter(r=>r.m===m);return{l:t===isSW?'Q'+(Math.floor(m/3)+1):MS[m],p:pc(y.filter(r=>r.v).length,y.length)};};
 return{H,O,ho:hs.size,ons:os.size,fun:hs.size+os.size,nb:A.length,vis,rem:A.length-vis,sw:last(isSW),oc:last(r=>!isSW(r))};}
const ROWHEAD={fun:()=>({area:'Area',co:'Company',grp:'Group'})[OPT.fun.gby]||'Period',fap:()=>'Staff',hod:()=>DR.hod.dept?'Section':'Department',brd:()=>bm()?'Period':DR.brd.area?(DR.brd.st==='vis'?'Branch':'Company'):DR.brd.st?'Area':'Group',acc:()=>'Period',ons:()=>OPT.ons.gby==='co'?'Company':'Area',ho:()=>({co:'Company',sec:'Section'})[OPT.ho.gby]||'Department',chg:()=>'Reason of change',per:()=>'Staff',act:()=>'Period'};
const rowHead=w=>ROWHEAD[w]?ROWHEAD[w]():w==='trend'||splitOn(w)?'Period':w==='aud'?FCAL_STAFF:w==='tim'?'Group':'Area';
const sel=(w,k,l,o)=>`<label class="cov-type-label" data-gk-host="${k}">${l}<select data-gw="${w}" data-gk="${k}" aria-label="${l} for ${W[w].t}">${o.map(([x,y])=>`<option value="${x}"${String(OPT[w][k])===x?' selected':''}>${y}</option>`).join('')}</select></label>`;
const sw=(w,k,l,o,host)=>`<div class="cov-label-controls" data-gk-host="${k}"><span>${l}</span><div role="group" aria-label="${l}">${o.map(([x,y])=>`<button type="button" data-gw="${w}" data-gk="${k}" data-gv="${x}" aria-pressed="${String(OPT[w][k])===x}">${y}</button>`).join('')}</div></div>`;
function optHtml(w,o){const d=W[w];
 if(o==='type')return sel(w,'type','Chart Type',d.types.map(t=>[t,TYPES[t]]));
 if(o==='barStyle')return sel(w,'barStyle','Bar style',[['extruded','Extruded 3D'],['deep','Deep block 3D'],['floor','Floor grid 3D'],['flat','Flat']]);
 if(o==='donutStyle')return sel(w,'donutStyle','Donut style',[['tilt','Tilted 3D'],['face','Face-on 3D'],['deep','Deep block + floor 3D'],['flat','Flat']]);
 if(o==='highlight')return sw(w,'highlight','Highlight highest',[['on','ON'],['off','OFF']]);
 if(o==='axis')return sw(w,'axis','Side axis',[['count','Count'],['percent','%']])+'<small class="cov-note" data-gk-host="axis">Count keeps the numbers on the side in counts. % draws the bars by share and shows % on the side.</small>';
 if(o==='display')return sw(w,'display','Display',[['total','Total'],['percent','%'],['both','Total + %']]);
 if(o==='labels')return sw(w,'labels','Value labels',[['on','ON'],['off','OFF']]);
 if(o==='col'){return `<div class="cov-colors" data-gk-host="col"><span>Colors</span><div class="gcol">${seriesOf(w).map(sid=>`<label><input type="color" data-gw="${w}" data-gcol="${sid}" value="${colorOf(w,sid)}" aria-label="${slab(w,sid)} color">${slab(w,sid)}</label>`).join('')}</div></div>`;}
 return sel(w,o[0],o[1],o[2]);}
const slab=(w,sid)=>splitOn(w)?(ENT[w]||[])[+sid.slice(1)-1]||sid:splitOn(w)&&/^pd+$/.test(sid)?plabel(pPick()[+sid.slice(1)-1]):w==='qtr'?(qCols().find(c=>c.id===sid)||{label:sid}).label:SLAB[sid];
const colorOf=(w,sid)=>OPT[w].col[sid]||SCOL[sid]||['#1765db','#7c4dff','#e0a100','#1f9d63','#e5484d','#5d7493','#d43e49','#0f9aa8','#c25ab0','#8a6d3b','#4a6fa5','#7a8b99'][(((+sid.slice(1)||0)-(sid[0]==='m'?0:1))%12+12)%12];
function seriesOf(w){if(w==='fun')return['pho','pons'];if(w==='fap')return['pho','pons','ppres','pabs','pleave','prd'];if(w==='hod')return['pho'];if(w==='brd'){use('brd');return bm()?bCodes().map((c,i)=>{SCOL['x'+c]=BCOL[i%BCOL.length];SLAB['x'+c]=c;return 'x'+c;}):DR.brd.st?['b'+DR.brd.st]:['bvis','brem'];}if(w==='acc')return['asw','aoc'];
 if(splitOn(w)){model(w,repRows(w));return (ENT[w]||[]).map((_,i)=>'e'+(i+1));}if(w==='trend')return OPT.trend.data==='status'?['closed','open','ahead','nos']:['counted','planned'];if(w==='area')return['counted','planned'];if(w==='aud')return['phys','rep'];if(w==='tim')return['on','late'];
 if(w==='ons')return OPT.ons.data==='reason'?RVL.map(c=>'rv'+c).concat('rvNONE'):['vis','rem'];
 if(w==='ho')return HOS;if(w==='chg')return['cons','cho','cday'];
 if(w==='per')return['pho','pons','pabs','plwp','plwop'].concat(pdays().some(r=>r.k==='LV')?['plv']:[],['prd','ppres']);
 if(w==='act')return['HO','ONS','ACT','RD','ABS','LV','LWP','LWOP'].filter(k=>KD.some(r=>r.y===DATA.year&&r.k===k)).map(k=>'a'+k);
 return qCols().map(c=>c.id);}
const wid=w=>document.querySelector(`[data-gopt="${w}"]`);

const KICON={list:'<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',check:'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',file:'<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h5"/>',clock:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',blank:'<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',pct:'<path d="M19 5 5 19M7 7h.01M17 17h.01"/><circle cx="7" cy="7" r="2"/><circle cx="17" cy="17" r="2"/>'};
const esc=t=>String(t).replace(/[&<>"]/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[ch]));
const kpiHtml=([l,val,sub,t,ic])=>'<article class="adjustment-kpi ordesk-kpi-card '+t+'"><span class="kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24">'+KICON[ic]+'</svg></span><div><span>'+esc(l)+'</span><strong>'+esc(val)+'</strong><small>'+esc(sub)+'</small></div></article>';
const isCounted=r=>r.s==='C'||r.s==='R',isClosed=r=>r.s==='C';
const pc=(a,b)=>b?Math.round(100*a/b):0;
function repRows(w){use(w);const U=rF.u==='All';
 if(w==='ho')return KD.filter(r=>r.k==='HO'&&inPer(r)&&inRange(r)&&(U||r.e===rF.u));
 if(w==='chg')return KC.filter(r=>inPer(r)&&inRange(r)&&(U||rid(r.n0)===rF.u||rid(r.n1)===rF.u));
 if(w==='per')return pdays().filter(r=>inPer(r)&&inRange(r)&&(U||r.id===rF.u));
 if(w==='act')return KD.filter(r=>inPer(r)&&inRange(r)&&(U||r.e===rF.u));
 return ROWS.filter(r=>inPer(r)&&inRange(r)&&(rF.a==='All'||r.a===rF.a)&&(rF.c==='All'||r.c===rF.c)&&(rF.g==='All'||r.g===rF.g)&&(rF.u==='All'||(r.aids||[]).map(String).includes(rF.u)));}
function setOptions(id,all,list){const e=document.getElementById(id);if(!e)return;e.innerHTML='<option value="All">All '+all+'</option>'+list.map(x=>'<option>'+esc(x)+'</option>').join('');}
function repFilters(){const u=k=>[...new Set(ROWS.map(r=>r[k]))].filter(Boolean).sort();const au=Object.keys(DATA.roster||{});setOptions('acalFArea','areas',u('a'));setOptions('acalFCo','companies',u('c'));const ae=document.getElementById('acalFAud');if(ae)ae.innerHTML='<option value="All">All staff</option>'+au.map(id=>'<option value="'+esc(id)+'">'+esc(DATA.roster[id])+'</option>').join('');}
const rangeText=()=>rF.f||rF.t?(rF.f||'start')+' to '+(rF.t||'end'):'';
function filterText(){return DATA.year+' • '+(rF.a==='All'?'All areas':rF.a)+' • '+(rF.c==='All'?'All companies':rF.c)+' • '+(rF.u==='All'?'All staff':(DATA.roster||{})[rF.u]||rF.u)+(rangeText()?' • '+rangeText():'');}
const fTxt=()=>[rF.a==='All'?'All areas':rF.a,rF.c==='All'?'All companies':rF.c,rF.g==='All'?'SW + Ocampos':grpName(rF.g)].concat(rangeText()?[rangeText()]:[]).join(' · ');
const shown=k=>{if(k==='kpi')return true;const p=panelOf(k),s=p&&p.closest('[data-drill]');return !!p&&!(s&&s.hidden);};
function syncContext(){try{const c=JSON.parse(root.dataset.reportContext||'{}');c.filters=[{label:'Year',value:String(DATA.year)}].concat(PKEYS.filter(shown).map(k=>{use(k);return{label:'Period · '+(k==='kpi'?FCAL_LABEL+' KPIs':W[k].t),value:perText()+(PER.sel[PER.mode]?' ('+perNames()+')':'')+(FKEYS.includes(k)?' · '+fTxt():'')};}));root.dataset.reportContext=JSON.stringify(c);}catch(e){}}
/* V2.893 Audit KPI cards: numbers from kpiCalc('kpi') (strip period + filters); PHP prints the branch numbers first */
/* V2.1038 Closed branches: not counted in Target / Visited / For visit. Closed in this period = no counted row in that month (Ocampos) or quarter (SW). */
let CLSC='p';
function clIn(b,all){use('kpi');if(rF.a!=='All'&&b.a!==rF.a)return false;if(rF.c!=='All'&&b.c!==rF.c)return false;if(rF.g!=='All'&&b.g!==rF.g)return false;
 const sw=b.g==='SW',q=m=>Math.floor(m/3),cl=new Set(b.cm.filter(m=>!(sw&&b.am.some(a=>q(a)===q(m)))).map(m=>sw?q(m):m));
 if(all)return b.cm.length>0||b.vm.length>0;if(!cl.size)return false;if(PER.mode==='y')return true;
 const s=PER.sel[PER.mode],M=s&&s.length?s:(PER.mode==='q'?[0,1,2,3]:[0,1,2,3,4,5,6,7,8,9,10,11]),Q=PER.mode==='q'?M:[...new Set(M.map(q))];
 return [...cl].some(x=>sw?Q.includes(x):PER.mode==='q'?Q.includes(q(x)):M.includes(x));}
function closedKpi(){use('kpi');const L=(DATA.closed||[]).filter(b=>clIn(b,false)),e=root.querySelector('[data-cl-card]');
 if(e){e.querySelector('strong').textContent=Number(L.length).toLocaleString('en-US');e.querySelector('small').textContent=PER.mode==='y'?'Not counted · closed this year':'Not counted · closed this period';}
 const nt=document.getElementById('acalSchedNote');if(nt){const part=PER.mode!=='y'&&pPick().length<pAll().length;nt.hidden=!part;nt.textContent=part?'Counts only the branches scheduled in '+perNames()+'. A branch with no schedule in this period is not counted as "No visit yet".':'';}
 closedPanel();}
function closedPanel(){const sec=document.getElementById('acalClosed'),e=root.querySelector('[data-cl-card]');if(!sec)return;const open=!!e&&e.getAttribute('aria-expanded')==='true';sec.hidden=!open;if(!open)return;
 const L=(DATA.closed||[]).filter(b=>clIn(b,CLSC==='y'));
 sec.innerHTML='<div class="cl-head"><div><h3>Closed branches · '+(CLSC==='y'||pPick().length===pAll().length?DATA.year:esc(perNames()))+'</h3><p>For awareness only. These are not in Target, Visited or Branch for visit.</p></div><div class="cl-sc" role="group" aria-label="Closed branches scope"><button type="button" class="btn sm" data-cl-scope="p" aria-pressed="'+(CLSC==='p')+'">This period</button><button type="button" class="btn sm" data-cl-scope="y" aria-pressed="'+(CLSC==='y')+'">Whole year</button></div></div>'
 +(L.length?'<div class="cl-tw"><table class="cl-t"><thead><tr><th>Branch</th><th>Company</th><th>Area</th><th>Status</th><th>Last visit</th></tr></thead><tbody>'+L.map(b=>'<tr><td data-l="Branch"><b>'+esc(b.b)+'</b></td><td data-l="Company">'+esc(b.c||'—')+'</td><td data-l="Area">'+esc(b.a||'—')+'</td><td data-l="Status"><span class="cl-pill">'+esc(b.label)+'</span></td><td data-l="Last visit">'+(b.last?esc(sdt(b.last)):'No visit this year')+'</td></tr>').join('')+'</tbody></table></div>':'<p class="cl-none">No closed branch '+(CLSC==='y'?'this year':'in this period')+'.</p>');}
function repKpis(){const k=kpiCalc('kpi'),n=x=>Number(x).toLocaleString('en-US'),set=(c,v,s)=>{const e=root.querySelector('[data-kcard="'+c+'"]');if(!e)return;e.querySelector('strong').textContent=v;if(s)e.querySelector('small').textContent=s;};
 if(DATA.kpi){set('fun',n(k.fun));set('ho',n(k.ho));set('ons',n(k.ons));}
 if(BR.length){set('br',n(k.nb));set('vis',n(k.vis),pc(k.vis,k.nb)+'% of target branches');set('rem',n(k.rem));set('acc',(k.sw?k.sw.p+'%':'—')+' · '+(k.oc?k.oc.p+'%':'—'),'SW '+(k.sw?k.sw.l:'—')+' · Ocampos '+(k.oc?k.oc.l:'—'));}
 closedKpi();
 const fs=document.getElementById('acalRepFs');if(fs)fs.textContent=filterText();syncContext();}
/* per-panel filters (D5): Date From/To, Area, Company, Group; H.O has no area or group */
function fHtml(w){use(w);const u=k=>[...new Set(ROWS.map(r=>r[k]))].filter(Boolean).sort(),nm=w==='kpi'?FCAL_LABEL+' KPIs':W[w].t,ho=w==='hod',
  s=(k,l,all,list)=>'<label class="cov-type-label">'+l+'<select data-fw="'+w+'" data-fk="'+k+'" aria-label="'+l+' for '+esc(nm)+'"><option value="All">All '+all+'</option>'+list.map(x=>'<option'+(rF[k]===x?' selected':'')+'>'+esc(x)+'</option>').join('')+'</select></label>',
  d=(k,l)=>'<label class="cov-type-label">'+l+'<input type="date" data-fw="'+w+'" data-fk="'+k+'" value="'+esc(rF[k])+'" aria-label="'+l+' for '+esc(nm)+'"></label>';
 return '<div class="acal-fx" data-gk-host="filters">'+d('f','Date from')+d('t','Date to')+(ho?'':s('a','Area','areas',u('a')))+s('c','Company','companies',u('c').filter(x=>coOK(x,rF.g)))
  +(ho?'':'<div class="cov-label-controls"><span>Group</span><div role="group" aria-label="Group for '+esc(nm)+'">'+[['All','All'],['SW','SW'],['OCAMPOS','Ocampos']].map(([x,y])=>'<button type="button" data-fw="'+w+'" data-fk="g" data-fv="'+x+'" aria-pressed="'+(rF.g===x)+'">'+y+'</button>').join('')+'</div></div>')
  +(w==='kpi'||w==='fun'||w==='fap'||ho?'<small class="cov-note">Area and Group do not narrow H.O staff-days; Company narrows H.O by the section company.'+(w==='fap'?' Present, Absent, Leave and Rest Day have no area or company: with a filter on, only the staff listed keep them.':'')+(w==='fun'||w==='fap'?' Shared by Functional Assignments and Summary per '+FCAL_LABEL+' Personnel.':'')+'</small>':'')+'</div>';}
/* V2.893 drill controller: one inline section open at a time, ?kpi= kept in the URL */
const DRILL={fun:'fun',ho:'hod',ons:'brd',br:'brd',vis:'brd',rem:'brd',acc:'acc'},KNAME={fun:'Functional Assignment',ho:'H.O Assignment',ons:'Onsite Assignment',br:'No. of Branch',vis:'Visited Branch',rem:'Branch for Visit',acc:'Accomplishment'};
let OPEN='',VALL=false;
const dsec=k=>root.querySelector('[data-drill="'+k+'"]');
/* fun View All: H.O (hod) and Onsite (brd) sections open inline under fun, each at its top level */
function setVall(on){VALL=on;const b=root.querySelector('[data-viewall="fun"]');if(b){b.textContent=(on?'Hide':'Show')+' H.O and Onsite '+(on?'\u25b4':'\u25be');b.setAttribute('aria-expanded',String(on));}
 if(on){DR.brd={st:'',area:''};DR.hod.dept='';}['hod','brd'].forEach(k=>{const s=dsec(k);if(s)s.hidden=!on;});
 /* on: H.O + Onsite sit right under the Functional chart (above Summary per Audit Personnel); off: back after the fun section so card drills still work */
 const fs=dsec('fun'),h=dsec('hod'),o=dsec('brd'),fap=fs&&fs.querySelector('[data-w="fap"]');if(fs&&h&&o){if(on&&fap)fap.before(h,o);else if(!on&&h.parentNode!==fs.parentNode)fs.after(h,o);}}
const cardOf=sk=>sk===DRILL[OPEN]?OPEN:sk==='hod'?'ho':'ons';
function openDrill(card,quiet){if(card&&!(root.querySelector('[data-kcard="'+card+'"]')&&dsec(DRILL[card])))card='';setVall(false);OPEN=card;
 if(card==='vis'||card==='rem')DR.brd={st:card,area:''};else if(card==='ons'||card==='br')DR.brd={st:'',area:''};else if(card==='ho')DR.hod.dept='';
 root.querySelectorAll('[data-drill]').forEach(s=>{s.hidden=s.dataset.drill!==DRILL[card];});
 root.querySelectorAll('[data-kcard]').forEach(c=>{const on=c.dataset.kcard===card;c.classList.toggle('on',on);if(c.tagName==='A'){if(on)c.setAttribute('aria-current','true');else c.removeAttribute('aria-current');}else c.setAttribute('aria-pressed',String(on));});
 try{const u=new URL(location.href);if(card)u.searchParams.set('kpi',card);else u.searchParams.delete('kpi');history.replaceState(history.state,'',u.toString());}catch(e){}
 if(!quiet)drawDrill(false);else syncContext();}
/* only = one section key to redraw (the one clicked); its top stays put on screen */
function drawDrill(focus,skip,only){syncContext();const ks=only?[only]:[DRILL[OPEN]].concat(VALL?['hod','brd']:[]),an=dsec(only||DRILL[OPEN]),y0=an?an.getBoundingClientRect().top:0;
 ks.forEach(sk=>{const sec=sk&&dsec(sk),cd=cardOf(sk);if(!sec||sec.hidden)return;
 if(!skip){sec.querySelectorAll('[data-w]').forEach(p=>{const w=p.dataset.w;buildOpts(w);renderW(w,repRows(w));});multiVis();}
 const p=[KNAME[cd]];if(sk==='brd'){if(DR.brd.st&&!['vis','rem'].includes(cd))p.push(DR.brd.st==='vis'?'Visited':'For visit');if(DR.brd.area)p.push(DR.brd.area);}if(sk==='hod'&&DR.hod.dept)p.push(DR.hod.dept);
 sec.querySelector('[data-crumbs]').innerHTML=p.map((x,i)=>'<span'+(i===p.length-1?' aria-current="location"':'')+'>'+esc(x)+'</span>').join('<span aria-hidden="true">›</span>');
 const bl=sec.querySelector('[data-bo-link]');if(bl)bl.href=DR.brd.st==='rem'?bl.dataset.hrefRem:bl.dataset.hrefVis;
 if(focus){const b=sec.querySelector('[data-drill-back]');if(b)b.focus({preventScroll:true});}});
 if(an&&!an.hidden){const dy=an.getBoundingClientRect().top-y0;if(Math.abs(dy)>1)window.scrollBy(0,dy);}}
/* ---- Graph Options bodies and quick controls ---- */
function qHtml(w){const d=W[w];return d.q?'<div class="ctl">'+d.q.map(([k,l,o,m])=>'<div class="c"'+(m?' data-multi="'+m+'" data-mw="'+w+'"':'')+'>'+l+' <div class="csw" role="group" aria-label="'+l+'">'+o.map(([x,y])=>'<button type="button" data-gw="'+w+'" data-gk="'+k+'" data-gv="'+x+'" aria-pressed="'+(OPT[w][k]===x)+'">'+y+'</button>').join('')+'</div></div>').join('')+'</div>':''}
function heads(){for(const w in W){const qk=panelOf(w).querySelector('[data-qk]');qk.innerHTML='';
  buildOpts(w);}}
/* per-panel Period: first item of every Graph Options (Charges order: Period, Periods checklist, All / Clear) */
function perHtml(w){use(w);const all=pAll(),on=pPick(),mo=[['m','Monthly'],['q','Quarterly'],['y','Yearly']],nm=W[w].t;
 return '<div class="cov-label-controls" data-gk-host="period"><span>Period</span><div role="group" aria-label="Period for '+esc(nm)+'">'+mo.map(([k,l])=>'<button type="button" data-pw="'+w+'" data-pmode="'+k+'" aria-pressed="'+(PER.mode===k)+'">'+l+'</button>').join('')+'</div></div>'
 +'<div class="gchk" role="group" aria-label="'+esc(nm)+' '+pUnit()+'">'+all.map(id=>'<label><input type="checkbox" data-pw="'+w+'" data-pi="'+id+'"'+(on.includes(id)?' checked':'')+'>'+esc(plabel(id))+'</label>').join('')+'</div>'
 +'<div class="per-act"><button type="button" class="btn sm" data-pw="'+w+'" data-pall>All</button><button type="button" class="btn sm" data-pw="'+w+'" data-pnone>Clear</button><span>'+on.length+' of '+all.length+' '+pUnit()+'</span></div>'
 +'<small class="cov-note">'+(PER.mode==='y'?'Yearly compares every year; the Year filter is not used.':'Showing '+DATA.year+'. Change the Year filter to view another year.')+'</small>';}
/* fun and fap share one key per row: fap = staff, fun = its Group by */
function funKey(w,o){if(w==='fap')return r=>r.n;
 return {per:r=>plab(pOf(r)),area:r=>r.k==='HO'?'H.O (no area)':r.a||'Area not set',co:r=>r.k==='HO'?hoSecs(r)[0][2]||'Company not set':r.c||'Company not set',grp:r=>r.k==='HO'?'H.O (no group)':grpName(r.g)}[o.gby]||(r=>plab(pOf(r)));}
function buildOpts(w){goEl(w).innerHTML=qHtml(w)+perHtml(w)+(FKEYS.includes(w)||w==='fap'?fHtml(w):'')+W[w].opts.map(o=>optHtml(w,o)).join('');optVis(w);}
function optVis(w){const t=OPT[w].type,g=k=>goEl(w).querySelector('[data-gk-host="'+k+'"]'),hide=(k,h)=>{const e=g(k);if(e)e.hidden=h;};
 hide('barStyle',t!=='bar');hide('donutStyle',t!=='gauge');hide('highlight',t!=='table');hide('axis',!['bar','line'].includes(t));hide('labels',t==='table');hide('display',t==='table');hide('topn',false);
 if(w==='tim'){hide('axis',true);}}
function sync(w){const p=panelOf(w);p.querySelectorAll('[data-gw="'+w+'"][data-gv]').forEach(b=>b.setAttribute('aria-pressed',String(String(OPT[w][b.dataset.gk])===b.dataset.gv)));p.querySelectorAll('select[data-gw="'+w+'"]').forEach(e=>e.value=OPT[w][e.dataset.gk]);optVis(w);}
/* ---- models: rows [{label,v:{seriesId:n}}] ---- */
const UNL={};/* V2.903 per-staff charts: workbook names not linked to the Audit Directory (id 'n:NAME') */
function model(w,rs){use(w);const o=OPT[w];let rows=[];const lnk=new Set(),unl=r=>String(r.id).startsWith('n:');
 if(w==='trend'){const idx=new Map();rows=pPick().map((id,k)=>{idx.set(id,k);return{i:id,label:PER.mode==='m'?MS[id].toUpperCase():plabel(id),v:{closed:0,open:0,ahead:0,nos:0,counted:0,planned:0}};});
  rs.forEach(r=>{if(r.m<0&&PER.mode!=='y')return;const b=rows[idx.get(pOf(r))];if(!b)return;const x=b.v;x.planned++;if(r.s==='C')x.closed++;else if(r.s==='R')x.open++;else if(r.s==='P')x.ahead++;else x.nos++;if(isCounted(r))x.counted++;});
  if(o.order==='size')rows.sort((a,b)=>b.v.planned-a.v.planned);}
 else if(w==='area'||w==='qtr'){const ar=[...new Set(rs.map(r=>r.a))];rows=ar.map(a=>{const x=rs.filter(r=>r.a===a),c=x.filter(isCounted).length;const v={counted:c,planned:x.length};
   if(w==='area'&&splitOn(w))pPick().forEach((id,k)=>{const y=x.filter(r=>pOf(r)===id&&(r.m>=0||PER.mode==='y'));v['p'+(k+1)]=o.sm==='planned'?y.length:y.filter(isCounted).length;});
   if(w==='qtr')qCols().forEach(cc=>{const y=x.filter(cc.t),n=y.filter(isCounted).length;v[cc.id]=o.metric==='planned'?y.length:o.metric==='cov'?pc(n,y.length):n;});
   return{label:a,v,cov:pc(c,x.length)};});
  const cmp={az:(a,b)=>a.label.localeCompare(b.label),hi:(a,b)=>b.cov-a.cov,lo:(a,b)=>a.cov-b.cov,size:(a,b)=>b.v.planned-a.v.planned}[o.order]||((a,b)=>a.label.localeCompare(b.label));rows.sort(cmp);}
 else if(w==='aud'){const c={},ps=pPick(),sp=splitOn(w),mk=()=>{const v={phys:0,rep:0};if(sp)ps.forEach((_,k)=>v['p'+(k+1)]=0);return v;};rs.forEach(r=>{const k=sp&&(r.m>=0||PER.mode==='y')?ps.indexOf(pOf(r)):-1,add=(n,f)=>{const v=c[n]=c[n]||mk();v[f]++;if(k>=0&&o.sm===f)v['p'+(k+1)]++;};r.p.forEach(n=>add(n,'phys'));r.r.forEach(n=>add(n,'rep'));});rows=Object.entries(c).map(([n,v])=>({label:n,v}));rows.sort(o.order==='az'?(a,b)=>a.label.localeCompare(b.label):(a,b)=>(b.v.phys+b.v.rep)-(a.v.phys+a.v.rep));}
 else if(w==='tim'){const m=rs.filter(r=>r.s==='C'&&r.d>=0),key=r=>o.group==='area'?r.a:(r.r[0]||'Unassigned');const gr=o.group==='all'?[['All areas',m]]:o.group==='per'?pPick().map(id=>[plab(id),m.filter(r=>pOf(r)===id)]).filter(g=>g[1].length):[...new Set(m.map(key))].sort().map(k=>[k,m.filter(r=>key(r)===k)]);
  rows=gr.map(([k,x])=>{const on=x.filter(r=>r.d<=DUE).length;return{label:k,v:{on,late:x.length-on},rate:pc(on,x.length),n:x.length};});}
 else if(w==='act'){const ks=seriesOf('act'),seen=new Set();/* one staff-day = distinct (staff, date, kind); calendar order */
  if(ks.length)rows=pPick().map(id=>{const v=Object.fromEntries(ks.map(k=>[k,0]));rs.forEach(r=>{const k='a'+r.k,u=(r.e||'n:'+up(r.n))+'|'+r.dt+'|'+r.k;if(pOf(r)!==id||!(k in v)||seen.has(u))return;seen.add(u);v[k]++;});return{label:plab(id),v};});}
 else if(w==='ons'||w==='ho'||w==='chg'||w==='per'){const g={},seen=new Set(),add=(lab,k,init)=>{const x=g[lab]=g[lab]||init();x[k]++;};
  if(w==='ons'){const key=o.gby==='co'?r=>r.c||'Company not set':r=>r.a,mk=()=>{const o={vis:0,rem:0,rvNONE:0};RVL.forEach(c=>{o['rv'+c]=0;});return o;};
   rs.forEach(r=>{if(!isCounted(r))return add(key(r),'rem',mk);add(key(r),'vis',mk);g[key(r)]['rv'+(RVL.includes(r.vr)?r.vr:'NONE')]++;});}
  else if(w==='ho'){const mk=()=>Object.fromEntries(HOS.map(k=>[k,0]));
   rs.forEach(r=>hoSecs(r).forEach(s=>{const id=r.dt+'|'+(r.t||'')+'|'+s[0]+'|'+s[1];if(seen.has(id))return;seen.add(id);
    add(o.gby==='co'?s[2]||'Company not set':o.gby==='sec'?s[0]+(s[1]?' · '+s[1]:''):s[0],HOS.includes('h'+r.rv)?'h'+r.rv:'hNONE',mk);}));}
  else if(w==='chg')rs.forEach(r=>add(r.rl||r.rc,'c'+r.src,()=>({cons:0,cho:0,cday:0})));
  else{const p={};rs.forEach(r=>{const x=p[r.id]=p[r.id]||{n:r.n,s:{}};if(!unl(r))lnk.add(x.n);(x.s[r.k]=x.s[r.k]||new Set()).add(r.dt);});
   Object.values(p).forEach(x=>{const S=k=>x.s[k]||new Set(),off=new Set(['ABS','RD','LWP','LWOP','LV'].flatMap(k=>[...S(k)])),work=new Set(['HO','ONS','ACT'].flatMap(k=>[...S(k)]));
    g[x.n]={pho:S('HO').size,pons:S('ONS').size,pabs:S('ABS').size,plwp:S('LWP').size,plwop:S('LWOP').size,plv:S('LV').size,prd:S('RD').size,ppres:[...work].filter(d=>!off.has(d)).length};});}
  rows=Object.entries(g).map(([label,v])=>({label,v}));const sum=r=>w==='per'?r.v.ppres:w==='ons'?r.v.vis+r.v.rem:Object.values(r.v).reduce((a,b)=>a+b,0);
  rows.sort(o.order==='az'?(a,b)=>a.label.localeCompare(b.label):(a,b)=>sum(b)-sum(a)||a.label.localeCompare(b.label));}
 else if(w==='fun'||w==='fap'||w==='hod'){const k=kpiCalc(w),g={},D=DR.hod.dept,add=(lab,s,u,r)=>{const x=g[lab]=g[lab]||{v:{pho:0,pons:0},u:new Set(),b:new Set(),n:new Set()};if(w==='fap'&&!unl(r))lnk.add(lab);if(r.b)x.b.add(r.b);if(w==='hod'&&D)x.n.add(r.n);if(x.u.has(s+u))return;x.u.add(s+u);x.v[s]++;};
  let fbD=false;/* fallback place (no sections): level 2 lists dates, newest first */
  if(w==='hod')k.H.forEach(r=>{const fb=!(r.secs&&r.secs.length);hoSecs(r).forEach(s=>{if(rF.c!=='All'&&s[2]!==rF.c||D&&s[0]!==D)return;if(D&&fb)fbD=true;add(D?(fb?r.dt:s[1]):s[0],'pho',r.id+'|'+r.dt,r);});});
  else{const key=funKey(w,o);
   k.H.forEach(r=>add(key(r),'pho',r.id+'|'+r.dt,r));k.O.forEach(r=>add(key(r),'pons',r.id+'|'+r.dt,r));
   /* V2.900 attendance has no area/company/group: with one of those filters on, only staff already listed get it */
   if(w==='fap'){const on=rF.a!=='All'||rF.c!=='All'||rF.g!=='All',p={};pdays().forEach(r=>{if(!inPer(r)||!inRange(r))return;const l=key(r);if(on&&!g[l])return;if(!unl(r))lnk.add(l);(p[l]=p[l]||[]).push(r);});
    Object.entries(p).forEach(([l,R])=>{const a=attOf(R),x=g[l]=g[l]||{v:{pho:0,pons:0},u:new Set(),b:new Set(),n:new Set()};for(const s in a)x.v[s]=a[s].size;});
    Object.values(g).forEach(x=>{for(const s of ['ppres','pabs','pleave','prd'])x.v[s]=x.v[s]||0;});}}
  if(w==='fun'&&o.gby==='per')rows=pPick().map(id=>({label:plab(id),v:(g[plab(id)]||{v:{pho:0,pons:0}}).v}));
  else{rows=Object.entries(g).map(([label,x])=>({label,v:x.v,nb:x.b.size,staff:[...x.n].sort()}));const sum=r=>r.v.pho+r.v.pons;rows.sort(fbD?(a,b)=>b.label.localeCompare(a.label):o.order==='az'?(a,b)=>a.label.localeCompare(b.label):(a,b)=>sum(b)-sum(a)||a.label.localeCompare(b.label));}}
 /* area level: Visited = one bar per branch (visit days), For visit = branches per Company */
 else if(w==='brd'&&bm()){const R=brRows();rows=pPick().map(id=>{const v={};brAgg(R.filter(r=>brIn(r,[id]))).forEach(b=>{v['x'+b.b]=b.d.size;});return{label:plab(id),v};});}
 else if(w==='brd'){const st=DR.brd.st,ar=DR.brd.area,g={};brAgg(brRows()).forEach(b=>{if(st&&(st==='vis')!==!!b.v||ar&&b.a!==ar)return;const l=ar?(st==='vis'?b.b:b.c||'Company not set'):st?b.a:grpName(b.g),x=g[l]=g[l]||{bvis:0,brem:0};if(ar&&st==='vis')x.bvis+=b.d.size;else x[b.v?'bvis':'brem']++;});
  rows=Object.entries(g).map(([label,v])=>({label,v}));rows.sort(o.order==='az'?(a,b)=>a.label.localeCompare(b.label):(a,b)=>(b.v.bvis+b.v.brem)-(a.v.bvis+a.v.brem)||a.label.localeCompare(b.label));}
 else if(w==='acc'){const R=brRows();rows=BR.length?pPick().map(id=>{const v={};[['asw',isSW],['aoc',r=>!isSW(r)]].forEach(([s,t])=>{const x=R.filter(r=>t(r)&&brIn(r,[id]));v[s]=pc(x.filter(r=>r.v).length,x.length);});return{label:plab(id),v};}):[];}
 if(w==='per'||w==='fap'){UNL[w]=rows.filter(r=>!lnk.has(r.label)).map(r=>r.label);rows=rows.filter(r=>lnk.has(r.label));}
 if(o.topn&&o.topn!=='all')rows=rows.slice(0,+o.topn);
 if(splitOn(w)){ENT[w]=rows.map(r=>r.label);rows=pPick().map((id,k)=>({i:id,label:plab(id),v:Object.fromEntries(rows.map((r,j)=>['e'+(j+1),r.v['p'+(k+1)]||0]))}));}
 return rows;}
/* ---- numbers behind the chart: read by Download Report (PNG / PDF / Excel), never shown ---- */
function exportTable(w,box,rows,series,c){const o=c.o,pct=w==='qtr'&&o.metric==='cov'||w==='acc',extra=w==='area'&&!splitOn(w)?['Coverage %']:w==='tim'?['Closed reports','On-time rate %']:pct?[]:[w==='fap'?'H.O + Onsite':'Total'];
 const head=[rowHead(w)].concat(series.map(s=>slab(w,s)),extra);
 const body=rows.map(r=>{const vals=series.map(s=>c.val(r,s)),tot=vals.reduce((a,b)=>a+b,0);const ex=w==='area'&&!splitOn(w)?[r.cov]:w==='tim'?[r.n,r.rate]:pct?[]:[w==='trend'&&o.data!=='status'?r.v.planned:w==='fap'?r.v.pho+r.v.pons:tot];return [r.label].concat(vals,ex);});
 const t=document.createElement('table');t.className='acal-export';t.hidden=true;t.setAttribute('data-export-only','');
 t.innerHTML='<thead><tr>'+head.map(h=>'<th>'+esc(h)+'</th>').join('')+'</tr></thead><tbody>'+body.map(r=>'<tr>'+r.map(x=>'<td>'+esc(x)+'</td>').join('')+'</tr>').join('')+'</tbody>';box.append(t);}

/* ---- shared helpers (Charges: valueOf, share, formatted, barLabelLines) ---- */
function ctx(w,rows,series){const o=OPT[w],tot={};series.forEach(s=>tot[s]=rows.reduce((a,r)=>a+Math.abs(r.v[s]||0),0));
 const covM=w==='qtr'&&o.metric==='cov'||w==='acc';
 const share=(r,s)=>covM?(r.v[s]||0):(tot[s]?100*(r.v[s]||0)/tot[s]:0),val=(r,s)=>r.v[s]||0,axisPct=o.axis==='percent'&&!covM;
 const fmtN=n=>covM?n+'%':String(n),pcs=(r,s)=>share(r,s).toFixed(1)+'%';
 const text=(r,s)=>covM?fmtN(val(r,s)):o.display==='percent'?pcs(r,s):o.display==='both'?val(r,s)+' · '+pcs(r,s):String(val(r,s));
 const lines=(r,s)=>{const t=fmtN(val(r,s)),p=pcs(r,s);if(covM)return[t];return o.display==='percent'?[p]:o.display==='both'?(o.labels==='off'?[p]:[t,p]):(o.labels==='off'?[]:[t]);};
 return{o,tot,share,val,axisPct,text,lines,covM,title:(r,s)=>`${esc(r.label)} · ${slab(w,s)}: ${text(r,s)}`};}
function legend(w,series){const o=OPT[w];const yr=['area','aud','tim','qtr'].includes(w)&&use(w)===undefined&&PER.mode!=='y'&&o.type!=='gauge'?`<span class="cov-year-chip"><svg class="dot" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="5" fill="#5d7493"/></svg>${DATA.year}</span>`:'';return `<div class="cov-legend">${yr}${series.map((s,i)=>{const c=colorOf(w,s);const m=o.type==='line'?`<svg width="36" height="16" viewBox="0 0 36 16" aria-hidden="true"><line x1="2" x2="34" y1="8" y2="8" stroke="${c}" stroke-width="2.5" stroke-dasharray="${i%3===1?'7 5':i%3===2?'2 4':'none'}"/><circle cx="18" cy="8" r="4" fill="${c}"/></svg>`:o.type==='gauge'?`<svg width="36" height="16" viewBox="0 0 36 16" aria-hidden="true"><path d="M 9 13 A 9 9 0 0 1 27 13" fill="none" stroke="${c}" stroke-width="3"/></svg>`:`<svg class="dot" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="5" fill="${c}"/></svg>`;return `<span class="cov-year-chip">${m}${slab(w,s)}</span>`;}).join('')}</div>`;}
/* ---- Bar / Line plot: identical geometry to charges_overview.js drawPlot ---- */
function drawPlot(w,box,rows,series,c,opt={}){const o=c.o,line=o.type==='line',pw=box.getBoundingClientRect?Math.round(box.getBoundingClientRect().width):0,fit=pw>=320,W_=fit?pw:640,left0=fit?Math.min(80,Math.max(68,W_/8)):80,right=fit?W_-12:625,slot00=(right-left0)/Math.max(1,rows.length),nfs=rows.length>6?11:14,cpl=Math.max(6,Math.floor((slot00-10)/(nfs*.75))),cut=t=>t.length>cpl?t.slice(0,Math.max(1,cpl-1))+'…':t,wrap=l=>{const m=/^(.+?)\s*(\(\d+\))$/.exec(String(l)),max=m?2:3,out=[''];(m?m[1]:String(l)).split(/\s+/).forEach(x=>{const k=out.length-1;if(!out[k]||(out[k]+' '+x).length<=cpl)out[k]=(out[k]?out[k]+' ':'')+x;else out.push(x);});if(out.length>max)out.splice(max-1,out.length,out.slice(max-1).join(' '));if(m)out.push(m[2]);return out.map(cut);},lines=rows.map(r=>wrap(r.label)),left=left0,xs=(right-left)/545,slot0=(right-left)/Math.max(1,rows.length),H=350+(Math.max(1,...lines.map(a=>a.length))-1)*(nfs+3),top=52,bottom=285; /* names wrap onto up to 3 horizontal lines, numbers stay horizontal: no rotated text (V2.883) */
 const values=rows.flatMap(r=>series.map(s=>c.axisPct?c.share(r,s):c.val(r,s))),low=opt.range?opt.range.low:Math.min(0,...values),high=opt.range?opt.range.high:Math.max(1,...values);
 const mag=Math.pow(10,Math.floor(Math.log10(Math.max(1,high-low)))),step=Math.max(c.axisPct||c.covM?.01:1,Math.ceil((high-low)/4/mag*10)/10*mag),min=Math.floor(low/step)*step,max=Math.ceil(high/step)*step;
 const y=v=>bottom-(v-min)/Math.max(.01,max-min)*(bottom-top),slot=(right-left)/Math.max(1,rows.length),x=i=>left+(i+.5)*slot;
 const svg=svn('svg',{viewBox:`0 0 ${W_} ${H}`,role:'img','aria-label':`${W[opt.w||'trend'].t} chart`});
 for(let v=min;v<=max+step/100;v+=step){svg.append(svn('line',{x1:left,x2:right,y1:y(v),y2:y(v),stroke:Math.abs(v)<.001?'#ccd9eb':'#edf1f7'}));const t=svn('text',{x:left-8,y:y(v)+4,'text-anchor':'end',fill:'#627795','font-size':12});t.textContent=c.axisPct||c.covM?v.toFixed(step<1?2:0)+'%':String(Math.round(v));svg.append(t);}
 rows.forEach((r,i)=>{const t=svn('text',{x:x(i),y:310,'text-anchor':'middle',fill:'#244a95','font-size':nfs,'font-weight':650});const show=opt.allNames||rows.length<=6||i%Math.ceil(rows.length/6)===0;(show?lines[i]:[]).forEach((u,k)=>{const sp=svn('tspan',{x:x(i),dy:k?nfs+3:0});sp.textContent=u;t.append(sp);});const tt=svn('title',{});tt.textContent=r.label;t.append(tt);svg.append(t);});
 series.forEach((s,si)=>{const pts=[],col=colorOf(w,s);rows.forEach((r,i)=>{const v=c.axisPct?c.share(r,s):c.val(r,s),bw=Math.min(28*xs,slot/(series.length+1)*.8),cx=x(i)+(line?0:(si-(series.length-1)/2)*(bw+2)),tip=svn('title',{});tip.textContent=c.title(r,s);
   if(line){pts.push(`${cx},${y(v)}`);const d=svn('circle',{cx,cy:y(v),r:4,fill:col});d.append(tip);svg.append(d);const lt=c.lines(r,s);if(lt.length&&o.labels!=='off'||c.lines(r,s).length){const l=svn('text',{x:cx,y:y(v)-12,'text-anchor':'middle',fill:col,'font-size':11,'font-weight':650});l.textContent=c.text(r,s);l.style.pointerEvents='none';svg.append(l);}}
   else{const rect=svn('rect',{x:cx-bw/2,y:Math.min(y(v),y(0)),width:bw,height:Math.abs(y(v)-y(0)),rx:3,fill:col});rect.dataset.covBar='true';Object.assign(rect.dataset,{covRow:i,covSeries:slab(w,s),covValue:c.text(r,s),covLabel:r.label,covSid:s});if(detOn(w))detAttrs(rect,r.label,slab(w,s),c.text(r,s));rect.append(tip);svg.append(rect);
    const ln=c.lines(r,s),pitch=bw+2;if(ln.length&&pitch<ln[0].length*8.5){const l=svn('text',{x:cx,y:y(v)-6,'text-anchor':'middle',fill:col,'font-size':pitch<ln[0].length*7?9:10,'font-weight':650,stroke:'#fff','stroke-width':3,'stroke-linejoin':'round','paint-order':'stroke'});l.textContent=ln[0];svg.append(l);}else if(ln.length){const l=svn('text',{x:cx,y:y(v)-8,'text-anchor':'middle',fill:col,'font-size':11,'font-weight':650,stroke:'#fff','stroke-width':3,'stroke-linejoin':'round','paint-order':'stroke'});ln.forEach((t,k)=>{const sp=svn('tspan',{x:cx,dy:k?14:0,'font-size':k?10:11});sp.textContent=t;l.append(sp);});svg.append(l);}}});
  if(line)svg.insertBefore(svn('polyline',{points:pts.join(' '),fill:'none',stroke:col,'stroke-width':3,'stroke-dasharray':si%3===1?'7 5':si%3===2?'2 4':'none'}),svg.firstChild);});
 const sec=document.createElement('div');sec.className='cov-plot-section'+(opt.cls?' '+opt.cls:'');sec.append(svg);box.append(sec);if(!line)bars3d(svg,o.barStyle);}
function bars3d(svg,style){const depth=BAR_DEPTHS[style]||0;if(!depth)return;const rects=[...svg.querySelectorAll('rect[data-cov-bar]')].filter(r=>+r.getAttribute('height')>.5);if(!rects.length)return;
 let zero=null;svg.querySelectorAll('line').forEach(l=>{if(l.getAttribute('stroke')==='#ccd9eb')zero=l;});
 if(style==='floor'&&zero){const z=+zero.getAttribute('y1'),l=+zero.getAttribute('x1'),r=+zero.getAttribute('x2');svg.insertBefore(svn('polygon',{points:[l,z,l+depth,z-depth,r,z-depth,r-depth,z].join(' '),fill:'#8a97ad',opacity:.13}),rects[0]);}
 rects.forEach(rect=>{const x=+rect.getAttribute('x'),y=+rect.getAttribute('y'),w=+rect.getAttribute('width'),h=+rect.getAttribute('height');if(!(w>0))return;const d=Math.min(depth,w*.5),f=rect.getAttribute('fill');rect.setAttribute('rx','0');
  const side=svn('polygon',{points:[x+w,y,x+w+d,y-d,x+w+d,y+h-d,x+w,y+h].join(' '),fill:shadeHex(f,-.28)}),top=svn('polygon',{points:[x,y,x+d,y-d,x+w+d,y-d,x+w,y].join(' '),fill:shadeHex(f,.28)});side.style.pointerEvents=top.style.pointerEvents='none';rect.after(side,top);
  if(style==='deep'&&zero&&Math.abs(y+h-+zero.getAttribute('y1'))<2)svg.insertBefore(svn('ellipse',{cx:x+w/2+d/2,cy:y+h+d*.3,rx:w*.72+d/2,ry:Math.max(2,d*.45),fill:'#000',opacity:.12}),rect);});}
/* ---- Horizontal Bar: Charges drawRows (.cov-row) ---- */
function drawRows(w,box,rows,series,c,ranked){const mx=Math.max(1,...rows.flatMap(r=>series.map(s=>Math.abs(c.o.display==='percent'?c.share(r,s):c.val(r,s)))));
 rows.forEach((r,i)=>{const g=document.createElement('div');g.className='cov-row';g.innerHTML=`<div class="cov-row-heading"><h3 class="cov-name" title="${esc(r.label)}">${ranked?`<span class="cov-rank">${i+1}.</span> `:''}<span>${esc(r.label)}</span></h3></div>`+series.map(s=>{const v=c.o.display==='percent'?c.share(r,s):c.val(r,s);return `<div class="cov-series"${detOn(w)?` data-det-l="${esc(r.label)}" data-det-s="${s}" role="button" tabindex="0" aria-label="${esc(r.label+', '+slab(w,s)+': '+c.text(r,s)+'. Show details')}"`:''}><span class="cov-series-label">${slab(w,s)}</span><span class="cov-track" title="${c.title(r,s)}"><i class="cov-fill" style="width:${Math.abs(v)/mx*100}%;background:${colorOf(w,s)}"></i></span><span class="cov-value" title="${c.title(r,s)}">${c.text(r,s)}</span></div>`}).join('');box.append(g);});}
/* ---- Table: Charges .cov-values-table ---- */
function drawTable(w,box,rows,series,c){const o=c.o,wrap=document.createElement('div');wrap.className='cov-values-scroll';wrap.tabIndex=0;wrap.setAttribute('role','region');wrap.setAttribute('aria-label',W[w].t+' values');
 const fx=w==='fap',hdr=series.map(s=>`<th scope="col">${slab(w,s)}</th>`).join('')+(fx?'<th scope="col">H.O + Onsite</th><th scope="col">Branches visited</th>':'');
 wrap.innerHTML=`<table class="cov-values-table cov-year-table"><thead><tr><th scope="col">${rowHead(w)}</th>${hdr}</tr></thead><tbody>${rows.map(r=>{const vs=series.map(s=>c.val(r,s)),top=Math.max(...vs),lowv=Math.min(...vs);return `<tr><th scope="row">${esc(r.label)}</th>${series.map((s,i)=>`<td title="${c.title(r,s)}"${o.highlight!=='off'&&series.length>1&&top>0&&top>lowv&&vs[i]===top?' class="cov-hi"':''}>${c.text(r,s)}</td>`).join('')}${fx?'<td>'+(r.v.pho+r.v.pons)+'</td><td>'+(r.nb||0)+'</td>':''}</tr>`}).join('')}</tbody>${fx&&o.topn==='all'?'<tfoot><tr><th scope="row">Total</th>'+series.map(s=>'<td>'+rows.reduce((a,r)=>a+r.v[s],0)+'</td>').join('')+'<td>'+rows.reduce((a,r)=>a+r.v.pho+r.v.pons,0)+'</td><td></td></tr></tfoot>':''}</table>`;box.append(wrap);}
/* ---- Semi-donut: Charges gauge3d / drawGauge ---- */
function gauge3d(svg,arc,pct,style){const st=DONUT_STYLES[style]||DONUT_STYLES.flat,len=Math.min(100,Math.abs(pct)),path=a=>svn('path',Object.assign({fill:'none','stroke-width':22},a)),d='M 20 95 A 80 '+st.ry+' 0 0 1 180 95',L=Math.PI*(3*(80+st.ry)-Math.sqrt((3*80+st.ry)*(80+3*st.ry)))/2,da=len/100*L+' '+L; /* real-unit dash: the Download Report rasteriser ignores pathLength and drew only a third of the arc */
 if(!st.depth){svg.append(path({d,stroke:'#e6edf5'}));svg.append(path({d,stroke:arc,'stroke-dasharray':da}));return;}
 const top=Math.max(0,95-st.ry-13),bottom=95+11+st.depth+(st.floor?14:3);svg.setAttribute('viewBox','0 0 200 '+(bottom-top)); /* the drawing is shifted by -top below: the Download Report rasteriser (html2canvas) misplaces a viewBox that does not start at 0 0 */
 if(st.floor)svg.append(svn('ellipse',{cx:100,cy:95+st.depth+9,rx:92,ry:8,fill:'#000',opacity:.11}));const copies=Math.ceil(st.depth/3);
 for(let i=copies;i>=1;i--)svg.append(path({d,stroke:'#cdd8e6',transform:'translate(0 '+i*3+')'}));svg.append(path({d,stroke:'#e6edf5'}));const dash={'stroke-dasharray':da};
 for(let i=copies;i>=1;i--)svg.append(path(Object.assign({d,stroke:shadeHex(arc,-.3),transform:'translate(0 '+i*3+')'},dash)));svg.append(path(Object.assign({d,stroke:arc},dash)));svg.append(path(Object.assign({d,stroke:shadeHex(arc,.38),'stroke-width':3,transform:'translate(0 -9)',opacity:.9},dash)));const sh=svn('g',{transform:'translate(0 '+(-top)+')'});[...svg.childNodes].forEach(n=>sh.append(n));svg.append(sh);}
function drawGauge(w,box,rows,c){const g=document.createElement('div');g.className='cov-gauges';rows.forEach(r=>{const grp=document.createElement('div');grp.className='cov-gauge-group';const tot=r.v.on+r.v.late,p=pc(r.v.on,tot);
  grp.innerHTML=`<h3 class="cov-name">${esc(r.label)}</h3><span class="cov-gauge-period">On-time rate · Gauge</span>`;const svg=svn('svg',{viewBox:'0 0 200 110',role:'img','aria-label':`${r.label}: ${p}% on time`});gauge3d(svg,colorOf('tim','on'),p,OPT.tim.donutStyle);
  const t=svn('text',{x:100,y:84,'text-anchor':'middle',fill:'#244a95','font-size':23,'font-weight':700});t.textContent=p.toFixed(1)+'%';svg.append(t);grp.append(svg);
  const v=document.createElement('strong');v.className='cov-gauge-value';v.textContent=c.o.display==='percent'?p.toFixed(1)+'% on time':c.o.display==='both'?`${r.v.on} of ${tot} · ${p.toFixed(1)}%`:`${r.v.on} of ${tot} on time`;grp.append(v);
  const cap=document.createElement('small');cap.className='cov-gauge-caption';cap.textContent=r.v.late+' closed late';grp.append(cap);g.append(grp);});box.append(g);}
/* ---- panel render ---- */
function drawW(w,rs){use(w);const o=OPT[w],box=boxEl(w),series=seriesOf(w),rows=model(w,rs);use(w);box.innerHTML='';
 const sub=panelOf(w).querySelector('[data-sub]');if(sub)sub.textContent=W[w].s;const cap=(w==='trend'?(o.data==='status'?'Report status':'Counted vs planned'):W[w].t)+' · '+perText()+' · '+perTag()+(splitOn(w)?' · '+(o.sm==='planned'||o.sm==='phys'?(w==='aud'?'physical counts':'planned slots'):(w==='aud'?'reporting':'counted slots')):'');
 if(!rows.length){box.innerHTML='<p class="cov-empty">'+(PER.sel[PER.mode]&&!PER.sel[PER.mode].length?'Select at least one period in Graph Options.':(w==='brd'||w==='acc')&&DATA.brNote?esc(DATA.brNote):'No data for these filters.')+'</p>';return;}
 const c=ctx(w,rows,series),type=o.type;exportTable(w,box,rows,series,c);box.insertAdjacentHTML('beforeend','<p class="cov-data-scope">'+esc(cap)+'</p>');
 if(type==='gauge'){if(w!=='tim'){o.type='bar';}else{box.insertAdjacentHTML('beforeend',legend(w,['on']));drawGauge(w,box,rows,c);return;}}
 box.insertAdjacentHTML('beforeend',legend(w,series));
 if(type==='table')return drawTable(w,box,rows,series,c);
 if(type==='horizontal')return drawRows(w,box,rows,series,c,w==='area'||w==='aud'||w==='qtr');
 const ranked=w!=='trend'&&w!=='act'&&w!=='acc'&&!(w==='fun'&&OPT.fun.gby==='per')&&!splitOn(w),perRow=series.length<=1?14:series.length<=2?12:series.length<=4?8:series.length<=8?4:3;
 if(!ranked||rows.length<=perRow)return drawPlot(w,box,rows,series,c,{w,allNames:true,dense:series.length>6});
 const vals=rows.flatMap(r=>series.map(s=>c.axisPct?c.share(r,s):c.val(r,s))),range={low:Math.min(0,...vals),high:Math.max(1,...vals)};
 const nm={aud:FCAL_STAFF+'s',per:'Staff',fap:'Staff',chg:'Reasons',ho:'Groups',hod:DR.hod.dept?'Sections':'Departments',fun:'Groups',brd:bm()?'Periods':DR.brd.area?(DR.brd.st==='vis'?'Branches':'Companies'):DR.brd.st?'Areas':'Groups'}[w]||(w==='ons'&&OPT.ons.gby==='co'?'Companies':'Areas'),per=Math.ceil(rows.length/Math.ceil(rows.length/perRow)); /* equal pages: 9 rows = 5+4, never 8+1 */
 for(let st=0;st<rows.length;st+=per){const e=Math.min(rows.length,st+per),h=document.createElement('h4');h.className='cov-rank-caption';h.textContent=nm+' '+(st+1)+(e>st+1?'–'+e:'')+' of '+rows.length;box.append(h);drawPlot(w,box,rows.slice(st,e),series,c,{w,allNames:true,dense:series.length>6,range,cls:'cov-rank-section'});}}

/* Charges panel frame: caption (drawW), Period values expander and footnote; View All opens the expander */
const VOPEN={},VLAB={trend:'Period values',area:'Area values',aud:FCAL_STAFF+' values',tim:'Group values',qtr:'Area values',ons:'Values',ho:'Values',chg:'Change records',per:'Staff values',act:'Period values',fun:'Values',fap:'Staff values',hod:'Values',brd:'Values',acc:'Period values'},VUNIT={trend:'periods',area:'areas',aud:'auditors',tim:'groups',qtr:'areas',ons:'groups',ho:'groups',chg:'changes',per:'staff',act:'periods',fun:'groups',fap:'staff',hod:'groups',brd:'groups',acc:'periods'};
/* V2.862 Cancelled / Changed: every change with reason, old vs new, staff, who changed it and when (newest first) */
function chgList(bd,rs){const fmt=(a,b)=>a&&b&&a!==b?a+' → '+b:a||b||'—',src={ons:'Onsite',ho:'H.O',day:'Other daily'},list=rs.slice().sort((a,b)=>(b.at||'').localeCompare(a.at||'')),top=list.slice(0,300);
 bd.innerHTML=(list.length>top.length?'<p class="cov-note">Showing the newest 300 of '+list.length+'. Narrow the period to see older changes.</p>':'')+'<div class="cov-values-scroll" tabindex="0" role="region" aria-label="Change records"><table class="acal-chg"><thead><tr><th>Schedule date</th><th>Type</th><th>Staff</th><th>Place</th><th>Reason of change</th><th>Changed by</th></tr></thead><tbody>'
  +top.map(r=>'<tr><td>'+esc(fmt(r.d0,r.d1))+'</td><td>'+esc(src[r.src]+' · '+(r.ev==='CANCEL'?'Cancelled':'Changed'))+'</td><td>'+esc(fmt(r.n0,r.n1))+'</td><td>'+esc(fmt(r.p0,r.p1))+'</td><td><strong>'+esc(r.rl||r.rc)+'</strong>'+(r.rm?'<br>'+esc(r.rm):'')+'</td><td>'+esc(r.by)+'<br><small>'+esc(r.at)+'</small></td></tr>').join('')+'</tbody></table></div>';}
function renderW(w,rs){drawW(w,rs);const box=boxEl(w);if(UNL[w]&&UNL[w].length&&(w==='per'||w==='fap'))box.insertAdjacentHTML('beforeend','<p class="cov-note" role="note">Not linked to the '+FCAL_LABEL+' Directory, so left out of this chart: '+esc(UNL[w].join(', '))+'. Their days still count in the totals. Link them in Records (Original staff).</p>');if(w==='brd'&&VALL)box.insertAdjacentHTML('afterbegin','<p class="cov-data-scope">Onsite staff-days: '+kpiCalc('fun').ons+'</p>');if(!box.querySelector('.cov-legend'))return;use(w);
 const rows=model(w,rs),series=seriesOf(w);
 if(OPT[w].type!=='table'||w==='chg'){const d=document.createElement('details');d.className='cov-period-values';d.open=!!VOPEN[w];d.addEventListener('toggle',()=>{VOPEN[w]=d.open;});
  d.innerHTML='<summary><span class="cov-values-chevron" aria-hidden="true">&rsaquo;</span><strong>'+VLAB[w]+'</strong><span class="cov-period-count">('+(w==='chg'?rs.length:rows.length)+' '+VUNIT[w]+')</span></summary>';
  const bd=document.createElement('div');bd.className='cov-values-body';d.append(bd);if(w==='chg')chgList(bd,rs);else drawTable(w,bd,rows,series,ctx(w,rows,series));box.append(d);}
 box.insertAdjacentHTML('beforeend','<p class="cov-foot">'+(w==='per'?'Counts follow the selected periods and filters; each staff-day counts once per column.':w==='act'?'Counts follow the selected periods, Period date and '+FCAL_STAFF+' filter; each staff-day counts once per type.':w==='chg'||w==='ho'?'Counts follow the selected periods, Period date and '+FCAL_STAFF+' filter.':'Counts follow the selected periods and filters. Closed or not-open branches are not counted.')+' Exact values are in '+VLAB[w]+'.</p>');if(w==='brd'||w==='hod')box.insertAdjacentHTML('beforeend',lvHtml(w,rows)+(w==='brd'&&DR.brd.area?brTable():''));}
/* V2.893 drill: level lists are real buttons under the chart; the last level is a plain list or table */
const lvBtns=(w,a)=>'<ul class="acal-lv" aria-label="'+esc(W[w].t)+' levels">'+a.map(([v,l,n])=>'<li><button type="button" data-drill-to="'+esc(v)+'" data-dw="'+w+'"><span>'+esc(l)+'</span><strong>'+n+'</strong></button></li>').join('')+'</ul>';
function lvHtml(w,rows){if(w==='brd'&&DR.brd.area)return '';if(w==='brd'&&!DR.brd.st){const k=kpiCalc('brd');return lvBtns(w,[['vis','Visited',k.vis],['rem','For visit',k.rem]]);}
 if(w==='brd')return lvBtns(w,rows.map(r=>[r.label,r.label,r.v['b'+DR.brd.st]]));
 if(!DR.hod.dept)return lvBtns(w,rows.map(r=>[r.label,r.label,r.v.pho]));
 return '<ul class="acal-lv" aria-label="Sections">'+rows.map(r=>'<li><div><span>'+esc(r.label)+'</span><strong>'+r.v.pho+'</strong><small>'+esc(r.staff.join(', ')||'No staff recorded')+'</small></div></li>').join('')+'</ul>';}
function brTable(){use('brd');const st=DR.brd.st,A=brAgg(brRows()).filter(b=>(st==='vis')===!!b.v&&b.a===DR.brd.area).sort((a,b)=>String(a.b).localeCompare(String(b.b)));
 if(!A.length)return '<p class="cov-empty">No branches for these filters.</p>';
 const sd=d=>{const x=new Date(d+'T00:00');return isNaN(x)?d:x.toLocaleDateString('en-US',{month:'short',day:'numeric'});};
 return '<p class="cov-data-scope">'+esc((st==='vis'?'Visited':'For visit')+' · '+DR.brd.area+' · '+A.length+' branches · '+DATA.year)+'</p><div class="cov-values-scroll" tabindex="0" role="region" aria-label="Branches"><table class="cov-values-table acal-brt"><thead><tr><th scope="col">Branch</th><th scope="col">Company</th><th scope="col">Group</th><th scope="col">Visits</th><th scope="col">Dates visited</th><th scope="col">Staff</th></tr></thead><tbody>'
  +A.map(b=>'<tr><th scope="row">'+esc(b.b)+'</th><td data-l="Company">'+esc(b.c||'—')+'</td><td data-l="Group">'+grpName(b.g)+'</td><td data-l="Visits">'+b.d.size+'</td><td data-l="Dates">'+(b.v?esc([...b.d].sort().map(sd).join(', ')||'—'):'Not yet visited')+'</td><td data-l="Staff">'+esc(brStaff(b))+'</td></tr>').join('')+'</tbody></table></div>';}
/* ---- shared period bar ---- */
/* small Period picker for the summary cards only (the cards have no Graph Options); every chart panel has its own in Graph Options */
function buildPer(){const el=document.getElementById('acalPerBody');if(!el)return;use('kpi');const all=pAll(),on=pPick(),mo=[['m','Monthly'],['q','Quarterly'],['y','Yearly']];
 el.innerHTML='<div class="per-row"><div class="csw" role="group" aria-label="Summary period mode">'+mo.map(([k,l])=>'<button type="button" data-pw="kpi" data-pmode="'+k+'" aria-pressed="'+(PER.mode===k)+'">'+l+'</button>').join('')+'</div><div class="gchk" role="group" aria-label="Summary '+esc(pUnit())+'">'+all.map(id=>'<label><input type="checkbox" data-pw="kpi" data-pi="'+id+'"'+(on.includes(id)?' checked':'')+'>'+esc(plabel(id))+'</label>').join('')+'</div><div class="per-act"><button type="button" class="btn sm" data-pw="kpi" data-pall>All</button><button type="button" class="btn sm" data-pw="kpi" data-pnone>Clear</button><span>'+on.length+' of '+all.length+' '+pUnit()+'</span></div></div><small class="per-note">'+(PER.mode==='y'?'Yearly compares every year; the Year filter is not used.':'Showing '+DATA.year+'. Change the Year filter to view another year.')+'</small>';const kf=document.getElementById('acalKF');if(kf)kf.innerHTML=fHtml('kpi');const cp=document.getElementById('acalPerCap');if(cp)cp.textContent=perText()+(PER.sel[PER.mode]?' ('+perNames()+')':'')+' · '+fTxt()+' · '+DATA.year;const sm=document.querySelector('#acalPerBar>summary');if(sm)sm.textContent='Change period';}
function multiVis(){root.querySelectorAll('[data-multi]').forEach(e=>{const w=e.dataset.mw;use(w);e.hidden=e.dataset.multi==='2'&&!splitOn(w);});}
/* V2.900 click (or Enter on) a bar -> inline table of the records behind it; same period and filters as the chart. Split view (one bar per entity) has no details. */
const DETW=['fun','fap','hod','brd','acc'],detOn=w=>DETW.includes(w)&&!splitOn(w),uniq=a=>[...new Set(a.filter(Boolean))];
function detAttrs(n,l,s,v){n.setAttribute('tabindex','0');n.setAttribute('role','button');n.setAttribute('aria-label',l+', '+s+': '+v+'. Show details');n.classList.add('acal-det-bar');}
const sdt=d=>{const x=new Date(d+'T00:00');return isNaN(x)?d:x.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'});};
const dType=r=>SLAB['a'+r.k]||r.k,dPlace=r=>r.k==='HO'?hoSecs(r).map(s=>s[0]+(s[1]?' · '+s[1]:'')).join('; '):r.k==='ONS'?r.b||'':'',dCo=r=>r.k==='HO'?uniq(hoSecs(r).map(s=>s[2])).join(', '):uniq([r.a,r.c]).join(' · ');
const BRH=['Branch','Company','Area','Group','Visits','Dates visited','Staff'],brCells=b=>[b.b,b.c||'—',b.a,grpName(b.g),String(b.d.size),b.v?[...b.d].sort().map(sdt).join(', ')||'—':'Not yet visited',brStaff(b)];
function detail(w,label,sid){use(w);
 /* one row per staff-day and type, newest first: the bar counts the same distinct (staff, date) */
 const days=(R,staff)=>{const seen=new Set();return R.filter(r=>{const id=r.id+'|'+r.dt+'|'+r.k;return !seen.has(id)&&seen.add(id);}).sort((a,b)=>b.dt.localeCompare(a.dt)||String(a.n).localeCompare(String(b.n))).map(r=>[sdt(r.dt)].concat(staff?[r.n]:[],[dType(r),dPlace(r)||'—',dCo(r)||'—']));},
  DH=staff=>['Date'].concat(staff?['Staff']:[],['Type','Branch / Section','Area · Company']),brs=A=>({h:BRH,r:A.sort((a,b)=>String(a.b).localeCompare(String(b.b))).map(brCells),u:'branches'});
 if(w==='fun'||w==='fap'){const k=kpiCalc(w),key=funKey(w,OPT[w]),st=w==='fun';
  if(sid==='pho'||sid==='pons')return{h:DH(st),r:days((sid==='pho'?k.H:k.O).filter(r=>key(r)===label),st),u:'staff-days'};
  const M=attOf(pdays().filter(r=>inPer(r)&&inRange(r)&&key(r)===label))[sid];if(!M)return null;
  return{h:['Date','Type','Branch / Section','Area · Company'],r:[...M.entries()].sort((a,b)=>b[0].localeCompare(a[0])).map(([dt,R])=>[sdt(dt),uniq(R.map(dType)).join(' + '),uniq(R.map(dPlace)).join('; ')||'—',uniq(R.map(dCo)).join('; ')||'—']),u:'days'};}
 if(w==='hod'){const D=DR.hod.dept;return{h:DH(true),r:days(kpiCalc('hod').H.filter(r=>{const fb=!(r.secs&&r.secs.length);return hoSecs(r).some(s=>(rF.c==='All'||s[2]===rF.c)&&(D?s[0]===D&&(fb?r.dt:s[1])===label:s[0]===label));}),true),u:'staff-days'};}
 if(w==='brd'&&bm()){const id=pPick().find(i=>plab(i)===label);return brs(brAgg(brRows().filter(r=>r.b===sid.slice(1)&&brIn(r,[id]))).filter(b=>b.d.size));}
 if(w==='brd'){const st=DR.brd.st,ar=DR.brd.area;return brs(brAgg(brRows()).filter(b=>{if(st&&(st==='vis')!==!!b.v||ar&&b.a!==ar)return false;const l=ar?(st==='vis'?b.b:b.c||'Company not set'):st?b.a:grpName(b.g);return l===label&&(ar&&st==='vis'||(sid==='bvis')===!!b.v);}));}
 if(w==='acc'){const id=pPick().find(x=>plab(x)===label);if(id===undefined)return null;const t=sid==='asw'?isSW:r=>!isSW(r);return brs(brAgg(brRows().filter(r=>t(r)&&brIn(r,[id]))));}
 return null;}
function showDet(w,label,sid){const box=boxEl(w),old=box.querySelector('[data-det]');if(old)old.remove();const d=detail(w,label,sid);if(!d)return;
 box.insertAdjacentHTML('beforeend','<section class="acal-det" data-det aria-label="'+esc(label+' details')+'"><div class="acal-det-head"><h3>'+esc(label)+' · '+esc(slab(w,sid))+'</h3><span class="meta">'+d.r.length+' '+d.u+'</span><button type="button" class="btn sm" data-det-close>Close</button></div>'
  +(d.r.length?'<div class="cov-values-scroll" tabindex="0" role="region" aria-label="'+esc(label+' details table')+'"><table class="cov-values-table acal-det-t"><thead><tr>'+d.h.map(h=>'<th scope="col">'+esc(h)+'</th>').join('')+'</tr></thead><tbody>'+d.r.map(c=>'<tr>'+c.map((x,i)=>i?'<td data-l="'+esc(d.h[i])+'">'+esc(x)+'</td>':'<th scope="row">'+esc(x)+'</th>').join('')+'</tr>').join('')+'</tbody></table></div>':'<p class="cov-empty">No records behind this bar.</p>')+'</section>');
 const s=box.querySelector('[data-det]');s.scrollIntoView({block:'nearest',behavior:'smooth'});s.querySelector('[data-det-close]').focus({preventScroll:true});}
root.addEventListener('click',e=>{const x=e.target.closest('[data-det-close]');if(x){x.closest('[data-det]').remove();return;}
 const b=e.target.closest('[data-cov-bar],[data-det-s]'),p=b&&b.closest('[data-w]');if(!p||!detOn(p.dataset.w))return;const l=b.dataset.covLabel!==undefined?b.dataset.covLabel:b.dataset.detL,s=b.dataset.covSid||b.dataset.detS;if(l!==undefined&&s)showDet(p.dataset.w,l,s);});
root.addEventListener('keydown',e=>{if(e.key!=='Enter'&&e.key!==' ')return;const b=e.target.closest&&e.target.closest('.acal-det-bar,[data-det-s]');if(!b)return;e.preventDefault();b.dispatchEvent(new MouseEvent('click',{bubbles:true}));});
root.addEventListener('click',e=>{const b=e.target.closest('[data-viewall]');if(!b)return;if(b.dataset.viewall==='fun'){setVall(!VALL);if(VALL){['hod','brd'].forEach(k=>drawDrill(false,false,k));dsec('hod').scrollIntoView({behavior:'smooth',block:'start'});}return;}const d=panelOf(b.dataset.viewall).querySelector('.cov-period-values');if(d){d.open=true;d.scrollIntoView({block:'nearest',behavior:'smooth'});}});
let LASTW=0;if(window.ResizeObserver)new ResizeObserver(()=>{const w0=Math.round(root.getBoundingClientRect().width);if(w0&&LASTW&&Math.abs(w0-LASTW)>8){LASTW=w0;report();}}).observe(root);
function perChanged(w){savePer();if(w==='kpi'){buildPer();return repKpis();}(w==='fun'||w==='fap'?['fun','fap']:[w]).forEach(x=>{buildOpts(x);renderW(x,repRows(x));});if(VALL&&(w==='fun'||w==='fap'))renderW('brd',repRows('brd'));multiVis();syncContext();}
function report(){LASTW=root.getBoundingClientRect?Math.round(root.getBoundingClientRect().width||0):0;repKpis();for(const w in W){const p=panelOf(w),s=p.closest('[data-drill]');if(p.hidden||s&&s.hidden)continue;renderW(w,repRows(w));}multiVis();} /* hidden drill panels draw when opened (no 640px fallback) */
window.ORDESKAcalRedraw=report; /* the report dialog redraws every chart once its tabs are shown: charts drawn in a hidden tab use a 640-wide fallback that leaves a narrow plot on the slide */
function gChanged(w){save();sync(w);const wasType=OPT[w].type;renderW(w,repRows(w));if(wasType!==OPT[w].type)sync(w);}
root.addEventListener('click',e=>{const t=e.target;
  const cc=t.closest('[data-cl-card]');if(cc){const on=cc.getAttribute('aria-expanded')!=='true';cc.setAttribute('aria-expanded',String(on));cc.classList.toggle('on',on);return closedPanel();}
  const cs=t.closest('[data-cl-scope]');if(cs){CLSC=cs.dataset.clScope;return closedPanel();}
  const fv=t.closest('[data-fv]');if(fv){use(fv.dataset.fw);rF.g=fv.dataset.fv;if(!coOK(rF.c,rF.g)&&rF.c!=='All')rF.c='All';return perChanged(fv.dataset.fw);}
  const kc=t.closest('[data-kcard]');if(kc){if(kc.tagName==='A'&&(e.button||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey))return;e.preventDefault();return openDrill(OPEN===kc.dataset.kcard?'':kc.dataset.kcard);}
  const dt=t.closest('[data-drill-to]');if(dt){const v=dt.dataset.drillTo;if(dt.dataset.dw==='hod')DR.hod.dept=v;else if(!DR.brd.st)DR.brd.st=v;else DR.brd.area=v;return drawDrill(true,false,dt.closest('[data-drill]').dataset.drill);}
  const bk=t.closest('[data-drill-back]');if(bk){const sk=bk.closest('[data-drill]').dataset.drill,cd=cardOf(sk);if(sk==='brd'&&DR.brd.area)DR.brd.area='';else if(sk==='brd'&&DR.brd.st&&!['vis','rem'].includes(cd))DR.brd.st='';else if(sk==='hod'&&DR.hod.dept)DR.hod.dept='';
   else if(sk!==DRILL[OPEN]){setVall(false);const v=root.querySelector('[data-viewall="fun"]');if(v)v.focus();return;}
   else{const c=root.querySelector('[data-kcard="'+OPEN+'"]');openDrill('');if(c)c.focus();return;}return drawDrill(true,false,sk);}
  const pm=t.closest('[data-pmode]');if(pm){use(pm.dataset.pw);PER.mode=pm.dataset.pmode;return perChanged(pm.dataset.pw);}
  const pa=t.closest('[data-pall]');if(pa){use(pa.dataset.pw);PER.sel[PER.mode]=null;return perChanged(pa.dataset.pw);}
  const pn=t.closest('[data-pnone]');if(pn){use(pn.dataset.pw);PER.sel[PER.mode]=[];return perChanged(pn.dataset.pw);}
  const gv=t.closest('[data-gv]');if(gv){const w=gv.dataset.gw;OPT[w][gv.dataset.gk]=gv.dataset.gv;if(['sm','gby','data'].includes(gv.dataset.gk))buildOpts(w);gChanged(w);return report();}
  const rs_=t.closest('[data-greset]');if(rs_){const w=rs_.dataset.greset;OPT[w]=JSON.parse(JSON.stringify(DEF[w]));PERS[w]=newPer();savePer();buildOpts(w);heads_q(w);sync(w);return gChanged(w);}
  if(t.closest('[data-gdone]')){const d=t.closest('details');d.open=false;d.querySelector('summary').focus();return;}});
function heads_q(w){const d=W[w],qk=panelOf(w).querySelector('[data-qk]');if(!d.q)return;qk.querySelectorAll('[data-gv]').forEach(b=>b.setAttribute('aria-pressed',String(OPT[w][b.dataset.gk]===b.dataset.gv)));}
document.addEventListener('click',e=>{const t=e.target;
  if(t.isConnected&&!t.closest('.gopt'))root.querySelectorAll('.gopt[open]').forEach(d=>d.open=false);
  if(!t.closest('.dlmenu')){const p=document.getElementById('acalDlPop'),b=document.getElementById('acalDlBtn');if(p&&!p.hidden){p.hidden=true;b.setAttribute('aria-expanded','false');}}});
root.addEventListener('change',e=>{const t=e.target,w=t.dataset&&t.dataset.gw;
  if(t.dataset&&t.dataset.pi!==undefined){use(t.dataset.pw);const all=pAll(),id=+t.dataset.pi,nx=pPick().filter(x=>x!==id);if(t.checked)nx.push(id);nx.sort((a,b)=>a-b);PER.sel[PER.mode]=nx.length===all.length?null:nx;return perChanged(t.dataset.pw);}
  if(t.dataset&&t.dataset.fw){const fw=t.dataset.fw,k=t.dataset.fk;use(fw);rF[k]=k==='f'||k==='t'?(/^\d{4}-\d{2}-\d{2}$/.test(t.value)?t.value:''):t.value;return perChanged(fw);}
  if(t.id==='acalFYear'){const u=new URL(location.href);u.searchParams.set('year',t.value);u.searchParams.set('workspace','report');location.href=u.toString();return;}
  if(t.id==='acalFArea'){rF.a=t.value;return report();}if(t.id==='acalFCo'){rF.c=t.value;return report();}if(t.id==='acalFAud'){rF.u=t.value;return report();}
  if(t.id==='acalFFrom'||t.id==='acalFTo'){rF[t.id==='acalFFrom'?'f':'t']=/^\d{4}-\d{2}-\d{2}$/.test(t.value)?t.value:'';return report();}
  if(!w)return;
  if(t.dataset.gk){OPT[w][t.dataset.gk]=t.value;if(w==='qtr'&&t.dataset.gk==='by')buildOpts('qtr');if(t.dataset.gk==='gby'||splitOn(w)&&(t.dataset.gk==='topn'||t.dataset.gk==='order'))buildOpts(w);return gChanged(w);}
  if(t.dataset.gcol){OPT[w].col[t.dataset.gcol]=t.value;return gChanged(w);}});
document.addEventListener('keydown',e=>{if(e.key==='Escape'){const p=document.getElementById('acalDlPop'),b=document.getElementById('acalDlBtn');if(p&&!p.hidden){p.hidden=true;b.setAttribute('aria-expanded','false');b.focus();}root.querySelectorAll('.gopt[open]').forEach(d=>d.open=false);}});
/* Download Report: the menu items pre-select the format in the shared Preview & Download dialog. */
const dlBtn=document.getElementById('acalDlBtn'),dlPop=document.getElementById('acalDlPop');
if(dlBtn&&dlPop){
  dlBtn.addEventListener('click',()=>{dlPop.hidden=!dlPop.hidden;dlBtn.setAttribute('aria-expanded',String(!dlPop.hidden));});
  dlPop.addEventListener('click',e=>{const b=e.target.closest('[data-fmt]');if(!b)return;dlPop.hidden=true;dlBtn.setAttribute('aria-expanded','false');const fmt=b.dataset.fmt;
    setTimeout(()=>{const r=document.querySelector('dialog input[name="report-format"][value="'+fmt+'"]');if(r&&!(r.closest('label')&&r.closest('label').hidden)){r.checked=true;r.dispatchEvent(new Event('change',{bubbles:true}));}},0);});
}
repFilters();(function(){const i=DATA.init||{};[['a','acalFArea'],['c','acalFCo'],['u','acalFAud']].forEach(function(m){const e=document.getElementById(m[1]);if(e&&i[m[0]]&&i[m[0]]!=='All'&&[...e.options].some(function(o){return (o.value||o.text)===i[m[0]];})){e.value=i[m[0]];rF[m[0]]=i[m[0]];}});})();buildPer();heads();const q0=new URL(location.href).searchParams.get('kpi');openDrill(Object.prototype.hasOwnProperty.call(DRILL,q0||'')?q0:(DATA.kpi?'fun':''),true);report();drawDrill(false,true);
})();

/* V2.804: alternate server form shares the same personnel contract. */
(() => {
    const team = document.querySelector('[data-entry-team]');
    if (!team) return;
    const replacement = team.querySelector('[data-entry-replace]');
    const people = [...team.querySelectorAll('[data-entry-person]')];
    function sync(changed) {
        const enabled = !replacement || replacement.checked;
        if (changed && changed.matches('[data-entry-person]') && changed.checked && people.filter(p => p.checked).length > 3) {
            changed.checked = false; team.querySelector('[data-entry-count]').textContent = 'On-site assignments allow 1-3 personnel.'; return;
        }
        people.forEach(person => {
            person.disabled = !enabled;
            const fields = person.closest('.acal-entry-person').querySelector('[data-entry-fields]');
            fields.hidden = !enabled || !person.checked;
            fields.querySelectorAll('select,textarea').forEach(field => {field.disabled = !enabled || !person.checked;});
        });
        team.querySelector('[data-entry-count]').textContent = enabled ? 'Selected: ' + people.filter(p => p.checked).length + ' / 3' : 'Team unchanged';
    }
    team.addEventListener('change', e => sync(e.target)); sync();
})();

/* V2.863: Transpo live totals (display only; server totals win) + period picker All / Clear. */
(function () {
    const cents = v => /^\d{1,5}(\.\d{1,2})?$/.test(v = String(v || '').trim()) ? Math.round(parseFloat(v) * 100) : 0;
    document.addEventListener('input', e => {
        const scope = e.target.closest('[data-atr-total-scope]');
        if (!scope || !e.target.matches('[data-atr-fare],[data-atr-meal]')) return;
        const out = scope.querySelector('[data-atr-total]');
        if (!out) return;
        const sum = cents((scope.querySelector('[data-atr-fare]') || {}).value) + cents((scope.querySelector('[data-atr-meal]') || {}).value);
        out.textContent = (sum / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    });
    // Period boxes fill From-To with the widest checked range; none checked = download disabled.
    const syncPeriod = form => {
        const on = [...form.querySelectorAll('input[data-from]')].filter(c => c.checked);
        form.querySelector('[data-atr-download]').disabled = !on.length;
        form.querySelector('[data-atr-period-msg]').textContent = on.length ? '' : 'Choose at least one period to download.';
        if (!on.length) return;
        form.elements.from.value = on.map(c => c.dataset.from).sort()[0];
        form.elements.to.value = on.map(c => c.dataset.to).sort().pop();
    };
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-atr-all],[data-atr-clear]');
        if (!b) return;
        const form = b.closest('[data-atr-period]');
        form.querySelectorAll('input[data-from]').forEach(c => { c.checked = b.hasAttribute('data-atr-all'); });
        syncPeriod(form);
    });
    document.addEventListener('change', e => { if (e.target.matches('[data-atr-period] input[data-from]')) syncPeriod(e.target.closest('[data-atr-period]')); });
    /* V2.963: Cancel closes the open rate row. */
    document.addEventListener('click', e => {
        const c = e.target.closest('[data-atr-cancel]');
        const d = c && c.closest('details');
        if (!d) return;
        d.open = false;
        const s = d.querySelector('summary');
        if (s) s.focus();
    });
    /* V2.962: "Show route" toggle (rate list + import preview). */
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-atr-route-toggle]');
        if (!b) return;
        const panel = document.getElementById(b.getAttribute('aria-controls'));
        if (!panel) return;
        const open = panel.hidden;
        panel.hidden = !open;
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
        b.textContent = open ? 'Hide route' : 'Show route';
    });
})();

/* V2.867: Import page - drag-and-drop file zone, daily staff matching, Delete data live count. */
(() => {
    document.querySelectorAll('.acal-drop').forEach(zone => {
        const input = zone.querySelector('input[type="file"]'), name = zone.querySelector('[data-drop-name]');
        if (!input) return;
        const show = msg => { if (name) name.textContent = msg || (input.files.length ? input.files[0].name : 'No file chosen'); };
        input.addEventListener('change', () => show());
        ['dragenter', 'dragover'].forEach(type => zone.addEventListener(type, e => { e.preventDefault(); zone.classList.add('is-over'); }));
        zone.addEventListener('dragleave', e => { if (!zone.contains(e.relatedTarget)) zone.classList.remove('is-over'); });
        zone.addEventListener('drop', e => {
            e.preventDefault(); zone.classList.remove('is-over');
            const file = e.dataTransfer.files[0];
            if (!file) return;
            if (!/\.xlsx$/i.test(file.name)) { show('Only .xlsx files can be read.'); return; }
            const dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; show();
        });
    });
    const box = document.querySelector('[data-acd-import]'), rows = box ? [...box.querySelectorAll('[data-acd-row]')] : [];
    if (rows.length) {
        const sel = r => r.querySelector('select'), count = box.querySelector('[data-acd-count]'), ack = box.querySelector('[data-acd-ack]'), none = box.querySelector('[data-acd-none]'), accept = box.querySelector('[data-acd-accept]'), unres = box.querySelector('[data-acd-unres]');
        const sync = () => {
            const n = rows.filter(r => sel(r).value).length;
            count.textContent = n + ' of ' + rows.length + ' matched';
            rows.forEach(r => r.classList.toggle('is-matched', !!sel(r).value));
            if (ack) { ack.hidden = n === rows.length; if (ack.hidden) ack.querySelector('input').checked = false; }
            if (unres) { const left = rows.filter(r => !sel(r).value).map(r => r.querySelector('strong').textContent); unres.hidden = !left.length; unres.textContent = 'Not linked yet (' + left.length + '): ' + left.join(', ') + '. Pick their Directory employee in step 3. If you keep them unresolved, their days still count in totals but they are left out of the per-staff dashboard charts.'; }
            if (accept) accept.disabled = !rows.some(r => !sel(r).value && sel(r).dataset.suggest);
        };
        box.addEventListener('change', e => { if (e.target.closest('[data-acd-row]')) sync(); });
        if (accept) accept.addEventListener('click', () => {
            rows.forEach(r => { const s = sel(r); if (!s.value && s.dataset.suggest) { s.value = s.dataset.suggest; s.dispatchEvent(new Event('change', {bubbles: true})); } });
            sync();
        });
        box.querySelector('[data-acd-filter]').addEventListener('input', e => {
            const v = e.target.value.trim().toLowerCase();
            let shown = 0;
            rows.forEach(r => { r.hidden = !r.dataset.search.includes(v); if (!r.hidden) shown++; });
            none.hidden = shown > 0;
        });
        sync();
    }
    const del = document.querySelector('[data-acx-del]');
    if (del) {
        const boxes = [...del.querySelectorAll('input[name="keys[]"]:not(:disabled)')], all = del.querySelector('[data-acx-all]'), btn = del.querySelector('[data-acx-del-btn]');
        const sync = () => {
            const n = boxes.filter(b => b.checked).length;
            btn.textContent = 'Delete ' + n + (n === 1 ? ' record' : ' records');
            btn.disabled = !n;
            if (all) { all.checked = n === boxes.length && n > 0; all.indeterminate = n > 0 && n < boxes.length; }
        };
        del.addEventListener('change', e => { if (e.target === all) boxes.forEach(b => { b.checked = all.checked; }); sync(); });
        sync();
    }
})();
/* V2.879 Dashboard tabs: switch panels, keep ?tab= in the URL, arrow keys move between tabs. */
(function(){const bar=document.querySelector('.acal-tabs');if(!bar)return;const tabs=[...bar.querySelectorAll('[role=tab]')];
 const show=t=>{tabs.forEach(b=>{const on=b===t;b.setAttribute('aria-selected',on);b.tabIndex=on?0:-1;const p=document.getElementById(b.getAttribute('aria-controls'));if(p)p.hidden=!on;});
  try{const u=new URL(location.href);u.searchParams.set('tab',t.dataset.tab);history.replaceState(null,'',u);}catch(e){}};
 tabs.forEach((b,i)=>{b.addEventListener('click',()=>show(b));b.addEventListener('keydown',e=>{const n={ArrowRight:i+1,ArrowLeft:i-1,Home:0,End:tabs.length-1}[e.key];if(n===undefined)return;e.preventDefault();const t=tabs[(n+tabs.length)%tabs.length];show(t);t.focus();});});})();
/* V2.879 Download Report reads every panel of the page, so while the report dialog is open all tabs are shown; the active tab comes back on close. */
(function(){const bar=document.querySelector('.acal-tabs');if(!bar)return;
 const all=()=>[...document.querySelectorAll('.acal-tabpanel')];
 const restore=()=>{const on=bar.querySelector('[aria-selected=true]');all().forEach(p=>{p.hidden=!on||p.id!==on.getAttribute('aria-controls');});};
 document.addEventListener('click',e=>{if(e.target.closest('[data-open-report]')){all().forEach(p=>{p.hidden=false;});if(window.ORDESKAcalRedraw)window.ORDESKAcalRedraw();}},true);
 document.addEventListener('close',e=>{if(e.target&&e.target.tagName==='DIALOG')restore();},true);})();
/* V2.1065 Rest Day / Leave / Absent form: at least one staff must be ticked. */
document.addEventListener('submit', e => {
    const f = e.target;
    if (!f || f.id !== 'dailyForm' || f.querySelector('[data-dd-check]:checked')) return;
    e.preventDefault();
    f.querySelector('[data-dd-error]').textContent = 'Select at least one staff.';
});
