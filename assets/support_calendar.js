/* patch-v2.805-support-calendar */
/* patch-v2.809-support-calendar-polish: inline selected-day panel (no drawer), in-place navigation, date ranges, keyboard, Gantt zoom, editor and list enhancements.
   The server page stays complete without JavaScript; everything below only enhances working links and forms. */

/* ---- Pure helpers (checked by tasks/support-ui-upgrade/ui.test.cjs) ---- */
function scAddDays(iso, n) {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d + n)).toISOString().slice(0, 10);
}
function scAddMonths(iso, n) {
  const [y, m, d] = iso.split('-').map(Number);
  const last = new Date(Date.UTC(y, m - 1 + n + 1, 0)).getUTCDate();
  return new Date(Date.UTC(y, m - 1 + n, Math.min(d, last))).toISOString().slice(0, 10);
}
function scMoveDate(iso, key) {
  switch (key) {
    case 'ArrowLeft': return scAddDays(iso, -1);
    case 'ArrowRight': return scAddDays(iso, 1);
    case 'ArrowUp': return scAddDays(iso, -7);
    case 'ArrowDown': return scAddDays(iso, 7);
    case 'PageUp': return scAddMonths(iso, -1);
    case 'PageDown': return scAddMonths(iso, 1);
    default: return null;
  }
}
function scRange(a, b, today) {
  const iso = /^\d{4}-\d{2}-\d{2}$/;
  if (!iso.test(a) || !iso.test(b)) return null;
  const [start, end] = a <= b ? [a, b] : [b, a];
  return start < today ? null : {start, end};
}
function scRangeHref(href, range) {
  const url = new URL(href, 'http://local/');
  url.searchParams.set('preferred_date', range.start);
  if (range.end !== range.start) url.searchParams.set('preferred_end_date', range.end); else url.searchParams.delete('preferred_end_date');
  return url.pathname.replace(/^\//, '') + url.search;
}
function scShortcut(event) {
  if (event.ctrlKey || event.metaKey || event.altKey) return null;
  const t = event.target || {};
  if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || '')) return null;
  return {t: 'today', T: 'today', n: 'request', N: 'request', PageUp: 'prev', PageDown: 'next'}[event.key] || null;
}
function scEditorFields(action) {
  const basics = ['entry_kind', 'public_title', 'department', 'start_date', 'end_date', 'publication_state', 'standalone_stage', 'parent_focus_id', 'public_note', 'request_ids[]', 'reason', 'public_text'];
  return {save: basics, update: ['public_text', 'public_blocker', 'public_next_step'], evidence: ['evidence_kind', 'public_text'],
    correct: ['supersedes_history_id', 'public_text'], cancel: ['reason', 'public_text']}[action] || null;
}
function scEscape(value) {
  return String(value).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
}
/* Public text only: upstream SVG labels accept HTML. */
function supportChartRows(rows, from, to) {
  return rows.filter(row => /^\d+$/.test(String(row.id)) && /^\d{4}-\d{2}-\d{2}$/.test(row.start_date) && /^\d{4}-\d{2}-\d{2}$/.test(row.end_date))
    .map(row => ({id: String(row.id), name: scEscape(row.public_title), start: row.start_date < from ? from : row.start_date,
      end: row.end_date > to ? to : row.end_date, progress: 0, dependencies: [],
      custom_class: row.publication_state === 'CANCELLED' ? 'support-cancelled' : Object.keys(row.progress).length > 1 ? 'support-mixed' : Object.keys(row.progress).some(stage => stage.startsWith('Completed')) ? 'support-completed' : 'support-active'}));
}

if (typeof document !== 'undefined' && document.documentElement) (() => {
  document.documentElement.classList.add('sc-js');
  const make = (tag, cls, text) => { const el = document.createElement(tag); if (cls) el.className = cls; if (text !== undefined) el.textContent = text; return el; };
  const editorOpen = () => !!document.querySelector('[data-sc-form]');

  /* ---- Unsaved-change guard (V2.805) ---- */
  const form = document.querySelector('[data-sc-form], [data-support-request]');
  let dirty = false;
  if (form) {
    form.addEventListener('input', () => {
      dirty = true;
      const confirm = form.querySelector('[name="intent"][value="commit"]');
      if (confirm) confirm.disabled = true;
    });
    form.addEventListener('submit', () => { dirty = false; });
    document.addEventListener('click', event => {
      if (!event.target.closest('a') || !dirty) return;
      if (!window.confirm('Discard unsaved changes?')) event.preventDefault();
      else dirty = false;
    }, true);
    window.addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    if (form.matches('[data-sc-form]')) form.querySelector('input:not([type="hidden"]), select')?.focus({preventScroll: true});
  }

  /* ---- Toast: success messages float, errors stay inline and focused ---- */
  const toastHost = make('div', 'sc-toasts'); toastHost.setAttribute('aria-live', 'polite'); document.body.append(toastHost);
  document.querySelectorAll('.ss-alert.success').forEach(alert => {
    const toast = make('div', 'sc-toast', alert.textContent.trim());
    const close = make('button', 'sc-toast-close', '×'); close.type = 'button'; close.setAttribute('aria-label', 'Dismiss message');
    close.addEventListener('click', () => toast.remove()); toast.append(close); toastHost.append(toast);
    alert.classList.add('sc-sr-only');
    setTimeout(() => toast.remove(), 5000);
  });

  /* ---- Inline panel: a server-rendered section opens in normal page flow (no overlay, no slide, no focus trap) ---- */
  let panel = null, trigger = null;
  function closePanel() {
    if (!panel) return;
    panel.classList.remove('sc-panel-open'); panel.removeAttribute('role');
    panel.querySelector('.sc-panel-close')?.remove();
    const back = trigger; panel = null; trigger = null;
    if (back && document.contains(back)) back.focus({preventScroll: true});
  }
  function openPanel(section, from) {
    if (panel && panel !== section) closePanel();
    panel = section; trigger = from || trigger;
    section.classList.add('sc-panel-open'); section.setAttribute('role', 'region');
    const heading = section.querySelector('h2');
    if (heading) { heading.id = heading.id || section.id + '-title'; section.setAttribute('aria-labelledby', heading.id); }
    if (!section.querySelector('.sc-panel-close')) {
      const close = make('button', 'sup-btn sc-btn sc-panel-close', 'Close'); close.type = 'button'; close.setAttribute('aria-label', 'Close selected panel');
      close.addEventListener('click', closePanel); (section.querySelector('.sc-head .sc-actions') || section).append(close);
    }
    section.scrollIntoView({block: 'nearest'});
    section.focus({preventScroll: true});
  }
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      if (panel) { event.preventDefault(); closePanel(); return; }
      const cancel = document.querySelector('[data-sc-cancel]');
      if (cancel && editorOpen()) { event.preventDefault(); cancel.click(); }
      clearRange();
    }
  });

  /* ---- In-place loading: same server page, swap main or named sections; any failure falls back to normal navigation ---- */
  let pending;
  async function load(url, {ids = null, push = true, open = null, from = null, focusDay = null} = {}) {
    if (pending) pending.abort();
    const request = new AbortController(); pending = request;
    const main = document.querySelector('main.sc');
    if (!main) { location.assign(url); return; }
    const busy = ids ? ids.map(id => document.getElementById(id)).filter(Boolean) : [main];
    busy.forEach(el => el.setAttribute('aria-busy', 'true'));
    try {
      const response = await fetch(url, {signal: request.signal, credentials: 'same-origin', headers: {'X-Requested-With': 'fetch'}});
      if (!response.ok || new URL(response.url).pathname !== url.pathname) throw new Error('Unavailable');
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (request !== pending) return;
      if (ids) {
        for (const id of ids) {
          const next = page.getElementById(id); if (!next) throw new Error('Unavailable');
          const current = document.getElementById(id);
          const wasOpen = current && current === panel;
          if (wasOpen) closePanel();
          const node = document.importNode(next, true);
          if (current) current.replaceWith(node); else document.querySelector('main.sc').append(node);
          if (wasOpen && !open) open = id;
        }
        document.querySelectorAll('[data-sc-day]').forEach(cell => {
          const selected = cell.dataset.scDay === url.searchParams.get('day');
          cell.classList.toggle('selected', selected);
          if (selected) cell.setAttribute('aria-current', 'date'); else cell.removeAttribute('aria-current');
        });
        const headerAction = document.querySelector('main.sc > header [data-sc-request]');
        const nextAction = page.querySelector('main.sc > header [data-sc-request]');
        if (headerAction && nextAction) headerAction.replaceWith(document.importNode(nextAction, true));
      } else {
        closePanel();
        const next = page.querySelector('main.sc'); if (!next) throw new Error('Unavailable');
        main.replaceWith(document.importNode(next, true));
        document.title = page.title || document.title;
        initGantt();
      }
      if (push) history.pushState(null, '', url);
      clearRange();
      if (open && document.getElementById(open)) openPanel(document.getElementById(open), from);
      if (focusDay) document.querySelector(`[data-sc-day="${focusDay}"]`)?.focus();
    } catch (error) {
      if (error.name !== 'AbortError' && request === pending) location.assign(url);
    } finally { if (request === pending) document.querySelectorAll('[aria-busy="true"]').forEach(el => el.removeAttribute('aria-busy')); }
  }
  const sameOrigin = href => { const url = new URL(href, location.href); return url.origin === location.origin ? url : null; };
  const plainClick = event => !(event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.altKey);

  /* ---- Date range selection: drag, Shift+click, Shift+arrows ---- */
  let anchor = null, dragFrom = null, dragging = false, suppressClick = false, range = null;
  const today = () => document.querySelector('.sc-day.today')?.dataset.scDay || new Date().toISOString().slice(0, 10);
  const rangeBar = make('div', 'sc-range-bar'); rangeBar.setAttribute('role', 'status'); rangeBar.hidden = true; document.body.append(rangeBar);
  const fmt = iso => new Date(iso + 'T00:00:00Z').toLocaleDateString('en-GB', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});
  function paint(r) {
    document.querySelectorAll('[data-sc-day]').forEach(cell => cell.classList.toggle('in-range', !!r && cell.dataset.scDay >= r.start && cell.dataset.scDay <= r.end));
  }
  function showRange(a, b) {
    const base = document.querySelector('[data-sc-request]');
    range = scRange(a, b, today());
    paint(range);
    rangeBar.replaceChildren();
    if (!range || !base) {
      if (a !== b) { rangeBar.append(make('span', '', 'Past dates cannot be requested. Choose today or later.')); rangeBar.hidden = false; } else rangeBar.hidden = true;
      return;
    }
    if (range.start === range.end) { rangeBar.hidden = true; return; }
    const link = make('a', 'sup-btn sc-btn primary', 'Request schedule'); link.href = scRangeHref(base.getAttribute('href'), range);
    const clear = make('button', 'sup-btn sc-btn', 'Clear'); clear.type = 'button'; clear.addEventListener('click', clearRange);
    rangeBar.append(make('span', '', `Selected: ${fmt(range.start)} – ${fmt(range.end)} (tentative until confirmed)`), link, clear);
    rangeBar.hidden = false;
  }
  function clearRange() { range = null; anchor = null; paint(null); rangeBar.hidden = true; }
  document.addEventListener('pointerdown', event => {
    const cell = event.target.closest('a[data-sc-day]');
    if (!cell || event.button || event.pointerType === 'touch' || editorOpen()) return;
    dragFrom = cell.dataset.scDay; dragging = false;
  });
  document.addEventListener('pointerover', event => {
    if (!dragFrom) return;
    const cell = event.target.closest('a[data-sc-day]');
    if (!cell || cell.dataset.scDay === dragFrom && !dragging) return;
    dragging = true; showRange(dragFrom, cell.dataset.scDay);
  });
  document.addEventListener('pointerup', () => { if (dragging) { suppressClick = true; anchor = dragFrom; } dragFrom = null; dragging = false; });
  document.addEventListener('dragstart', event => { if (event.target.closest?.('a[data-sc-day]')) event.preventDefault(); });

  /* ---- Click routing ---- */
  document.addEventListener('click', event => {
    const day = event.target.closest('a[data-sc-day]');
    if (day && suppressClick) { suppressClick = false; event.preventDefault(); return; }
    if (editorOpen()) return;
    if (day && event.shiftKey && plainClick(event)) {
      event.preventDefault(); const from = anchor || document.querySelector('[data-sc-day][aria-current="date"]')?.dataset.scDay || day.dataset.scDay;
      anchor = from; showRange(from, day.dataset.scDay); return;
    }
    if (!plainClick(event) || event.shiftKey) return;
    const link = event.target.closest('a[data-sc-day], a[data-sc-entry], a[data-sc-fragment], a[data-sc-nav]');
    if (!link) return;
    const url = sameOrigin(link.href); if (!url) return;
    event.preventDefault();
    if (link.matches('[data-sc-day]')) { anchor = link.dataset.scDay; load(url, {ids: ['day-list'], open: 'day-list', from: link}); }
    else if (link.matches('[data-sc-entry]')) load(url, {ids: ['work-detail'], open: 'work-detail', from: link});
    else if (link.matches('[data-sc-fragment]')) load(url, {ids: [link.dataset.scFragment]});
    else load(url);
  });
  document.addEventListener('submit', event => {
    const filters = event.target.closest('form[data-sc-filters]');
    if (!filters || editorOpen()) return;
    event.preventDefault();
    const url = new URL(filters.getAttribute('action') || 'support_calendar.php', location.href);
    new FormData(filters).forEach((value, key) => { if (value !== '') url.searchParams.set(key, value); });
    load(url);
  });
  document.addEventListener('change', event => {
    const filters = event.target.closest('form[data-sc-filters]');
    if (filters && event.target.matches('select')) filters.requestSubmit();
  });
  window.addEventListener('popstate', () => { if (document.querySelector('main.sc') && !editorOpen()) load(new URL(location.href), {push: false}); });

  /* ---- Keyboard: grid movement and shortcuts ---- */
  document.addEventListener('keydown', event => {
    if (editorOpen() || !document.querySelector('[data-sc-day]')) return;
    const cell = event.target.closest?.('a[data-sc-day]');
    if (cell) {
      const next = scMoveDate(cell.dataset.scDay, event.key);
      if (next) {
        event.preventDefault();
        if (event.shiftKey) { anchor = anchor || cell.dataset.scDay; showRange(anchor, next); }
        const target = document.querySelector(`[data-sc-day="${next}"]`);
        if (target) target.focus();
        else { const url = new URL(location.href); url.searchParams.set('date', next); url.searchParams.set('day', next); url.searchParams.delete('day_page'); load(url, {focusDay: next}); }
        return;
      }
    }
    if (panel) return;
    const action = scShortcut(event);
    const targets = {today: '[data-sc-today]', request: '[data-sc-request]', prev: '[data-sc-prev]', next: '[data-sc-next]'};
    if (action && document.querySelector(targets[action])) { event.preventDefault(); document.querySelector(targets[action]).click(); }
  });

  /* ---- Project Gantt (V2.820): read-only timeline. Compact sticky task pane, month/day header, labelled bars, Today auto-scroll; Timeline/List switch (no dropdowns) ---- */
  function initGantt() {
    const container = document.getElementById('support-gantt');
    const data = document.getElementById('support-gantt-data');
    if (!container || !data) return;
    const status = document.getElementById('gantt-status');
    const panels = document.querySelectorAll('[data-gt-panel]'), btns = document.querySelectorAll('[data-gt-view]');
    const showView = v => {
      panels.forEach(p => { p.hidden = p.dataset.gtPanel !== v; });
      btns.forEach(b => { const on = b.dataset.gtView === v; b.setAttribute('aria-pressed', String(on)); b.classList.toggle('primary', on); });
      if (v === 'chart') container._scrollToday?.();
    };
    btns.forEach(b => { if (!b._gt) { b._gt = 1; b.addEventListener('click', () => showView(b.dataset.gtView)); } });
    try {
      const rows = JSON.parse(data.textContent).filter(r => /^\d+$/.test(String(r.id)) && /^\d{4}-\d{2}-\d{2}$/.test(r.start_date) && /^\d{4}-\d{2}-\d{2}$/.test(r.end_date)).sort((a, b) => (a.department || '').localeCompare(b.department || '') || a.start_date.localeCompare(b.start_date));
      // Civil UTC days: browser timezone must not change Manila's Today date.
      const civil = v => { const p = v.split('-').map(Number); return Date.UTC(p[0], p[1] - 1, p[2]); };
      const DAY = 86400000, from = civil(container.dataset.from), to = civil(container.dataset.to), today = civil(container.dataset.today);
      const days = []; for (let t = from; t <= to; t += DAY) days.push(t);
      // Fit the whole range in the panel (no sideways sliding); below 14px/day it scrolls instead.
      const paneW = matchMedia('(max-width: 600px)').matches ? 160 : 392, W = container.clientWidth ? Math.max(26, Math.min(44, Math.floor((container.clientWidth - paneW - 18) / days.length))) : 28;
      const dt = t => new Date(t), dow = t => (dt(t).getUTCDay() + 6) % 7; // Monday = 0
      const fmt = t => dt(t).toLocaleDateString('en-GB', {day: '2-digit', month: 'short', timeZone: 'UTC'});
      const table = make('table', 'sc-gt'); table.setAttribute('aria-hidden', 'true');
      const head = make('thead'), r1 = make('tr'), r2 = make('tr');
      [['Task', 'gt-c0'], ['Dates', 'gt-c1'], ['Days', 'gt-c2']].forEach(([h, c]) => { const e = make('th', 'gt-col ' + c, h); e.rowSpan = 2; r1.append(e); });
      for (let i = 0; i < days.length;) { // consecutive days of one month = one header cell with a sticky label
        const key = t => dt(t).getUTCFullYear() * 12 + dt(t).getUTCMonth(); let j = i; while (j + 1 < days.length && key(days[j + 1]) === key(days[i])) j++;
        const c = make('th', 'gt-top'), s = make('span', '', dt(days[i]).toLocaleDateString('en-GB', {month: 'long', year: 'numeric', timeZone: 'UTC'})); c.colSpan = j - i + 1; c.append(s); r1.append(c); i = j + 1;
      }
      days.forEach(t => { const c = make('th', 'gt-day' + (dow(t) > 4 ? ' gt-we' : '') + (dow(t) === 0 ? ' gt-mon' : '') + (t === today ? ' gt-today' : '')); c.append(make('b', '', String(dt(t).getUTCDate())), make('small', '', 'MTWTFSS'[dow(t)])); r2.append(c); });
      head.append(r1, r2); table.append(head);
      const body = make('tbody'), cnt = {}; rows.forEach(r => { const k = r.department || 'No department'; cnt[k] = (cnt[k] || 0) + 1; });
      let dept = null;
      rows.forEach(r => {
        const dname = r.department || 'No department';
        if (dname !== dept) { dept = dname; const g = make('tr', 'gt-group'), c = make('td', 'gt-gname'); c.colSpan = 3 + days.length; c.append(make('span', '', dname + ' · ' + cnt[dname])); g.append(c); body.append(g); }
        const s = civil(r.start_date), e = civil(r.end_date), tr = make('tr');
        const stages = Object.keys(r.progress || {}), done = stages.some(x => x.startsWith('Completed')), cancelled = r.publication_state === 'CANCELLED';
        const isReq = !!r.req, tone = isReq ? 'gt-req gt-req-' + (r.req_tone || 'neutral') : cancelled ? 'gt-cancel' : stages.length > 1 ? 'gt-mixed' : done ? 'gt-done' : 'gt-act';
        const stageText = isReq ? 'Requested dates' : cancelled ? 'Cancelled' : (stages.join(', ') || 'No linked tickets');
        const open = ev => { ev.preventDefault(); document.querySelector(`[data-work-link="${r.id}"]`)?.click(); };
        const title = make('td', 'gt-c0'), a = make(isReq ? 'span' : 'a', '', r.public_title); if (!isReq) { a.href = '#work-detail'; a.addEventListener('click', open); } else a.className = 'gt-reqt';
        title.append(a, make('small', '', stageText));
        const tot = stages.reduce((n, k) => n + (+r.progress[k] || 0), 0);
        if (tot) { const pb = make('span', 'gt-prog'); pb.title = stages.map(k => r.progress[k] + ' ' + k).join(', '); stages.forEach(k => { const seg = make('i', k.startsWith('Completed') ? 'gt-done' : k.startsWith('Cancel') ? 'gt-cancel' : 'gt-act'); seg.style.flex = String(+r.progress[k] || 0); pb.append(seg); }); title.append(pb); }
        const dates = make('td', 'gt-c1', fmt(s) + ' – ' + fmt(e)), nd = Math.round((e - s) / DAY) + 1;
        tr.append(title, dates, make('td', 'gt-c2', String(nd)));
        const bs = Math.max(s, from), be = Math.min(e, to);
        days.forEach(t => {
          const c = make('td', 'gt-cell' + (dow(t) > 4 ? ' gt-we' : '') + (dow(t) === 0 ? ' gt-mon' : '') + (t === today ? ' gt-today' : ''));
          if (t === bs && bs <= be) {
            const n = Math.round((be - bs) / DAY) + 1, b = make(isReq ? 'span' : 'a', 'gt-barx gt-on ' + tone); if (!isReq) b.href = '#work-detail'; b.style.setProperty('--n', n);
            b.title = `${r.public_title}\n${fmt(s)} to ${fmt(e)} (${nd} days)\n${stageText}`; if (!isReq) b.addEventListener('click', open);
            if (n >= 4) b.append(make('span', '', stageText));
            c.append(b);
          }
          tr.append(c);
        });
        body.append(tr);
      });
      table.append(body);
      container.replaceChildren(table);
      container.style.setProperty('--gt-w', W + 'px');
      container._scrollToday = () => { // open on Today (or the range start when Today is outside the range)
        if (!container.clientWidth) return;
        const idx = Math.round((today - from) / DAY), pane = table.querySelector('.gt-c0').offsetWidth + (table.querySelector('.gt-c1')?.offsetWidth || 0) + (table.querySelector('.gt-c2')?.offsetWidth || 0);
        container._todayLeft = idx >= 0 && idx < days.length ? Math.max(0, idx * W - (container.clientWidth - pane) / 2) : 0; container.scrollLeft = container._todayLeft;
      };
      container._scrollToday();
      const lg = document.querySelector('.gt-legend'); if (lg && !lg.querySelector('.gt-jump')) { const li = make('li', 'gt-jump'), jb = make('button', 'sup-btn sc-btn', 'Jump to Today'); jb.type = 'button'; jb.addEventListener('click', () => { container.scrollTo({left: container._todayLeft ?? 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'}); }); li.append(jb); lg.append(li); }
      status.textContent = 'Stages describe the work; uploaded and live accepted are separate release facts. Use List for full details.';
      if (matchMedia('(max-width: 600px)').matches) showView('list');
    } catch (error) {
      container.replaceChildren();
      showView('list');
      status.textContent = 'Timeline unavailable. All work remains available in the List view.';
    }
  }
  initGantt();

  /* ---- Owner editor: action-first fields, live preview, chips and inline ticket search ---- */
  const editor = document.querySelector('form[data-sc-form]');
  if (editor) {
    const syncFields = () => {
      const action = editor.querySelector('[name="action"]:checked')?.value || 'save';
      const visible = scEditorFields(action) || scEditorFields('save');
      editor.querySelectorAll('.sc-form-grid > label, form[data-sc-form] > label, form[data-sc-form] > details').forEach(block => {
        const names = [...block.querySelectorAll('[name]')].map(n => n.name);
        block.hidden = names.length > 0 && !names.some(name => visible.includes(name));
      });
    };
    const preview = make('aside', 'sc-live-preview'); preview.setAttribute('aria-live', 'polite');
    editor.before(preview);
    const value = name => editor.querySelector(`[name="${name}"]`)?.value?.trim() || '';
    const renderPreview = () => {
      preview.replaceChildren(make('p', 'sc-kicker', 'LIVE PREVIEW (not saved)'), make('h3', '', value('public_title') || 'Untitled work'),
        make('p', 'sc-muted', [value('department') || 'No department', [value('start_date'), value('end_date')].filter(Boolean).join(' to ')].join(' · ')),
        make('p', '', value('public_text') || value('public_note') || 'No public note.'));
    };
    const chips = editor.querySelector('[data-sc-ticket-chips]');
    const select = editor.querySelector('select[name="request_ids[]"]');
    const renderChips = () => {
      if (!chips || !select) return;
      chips.replaceChildren(...[...select.selectedOptions].map(option => {
        const chip = make('button', 'sc-filter-chip', option.textContent.split(' — ')[0] + ' ×'); chip.type = 'button';
        chip.setAttribute('aria-label', 'Unlink ' + option.textContent);
        chip.addEventListener('click', () => { option.selected = false; select.dispatchEvent(new Event('input', {bubbles: true})); renderChips(); });
        return chip;
      }));
    };
    editor.addEventListener('input', () => { renderPreview(); renderChips(); });
    editor.addEventListener('change', event => { if (event.target.name === 'action') syncFields(); renderChips(); });
    syncFields(); renderPreview(); renderChips();
    const search = document.querySelector('form[data-sc-ticket-search]');
    search?.addEventListener('submit', async event => {
      event.preventDefault();
      const status = search.querySelector('[data-sc-ticket-status]');
      const url = new URL('support_calendar.php', location.href);
      new FormData(search).forEach((v, k) => url.searchParams.set(k, v));
      status.textContent = 'Searching…';
      try {
        const response = await fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'fetch'}});
        if (!response.ok) throw new Error('Unavailable');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const options = page.querySelectorAll('select[name="request_ids[]"] option');
        let added = 0;
        options.forEach(option => { if (!select.querySelector(`option[value="${CSS.escape(option.value)}"]`)) { option.selected = false; select.append(document.importNode(option, true)); added++; } });
        page.querySelectorAll('form[data-sc-form] input[type="hidden"][name^="ticket_versions["], form[data-sc-form] input[type="hidden"][name^="move_versions["]').forEach(input => {
          if (!editor.querySelector(`input[name="${CSS.escape(input.name)}"]`)) editor.append(document.importNode(input, true));
        });
        status.textContent = options.length ? `${options.length} matching tickets shown; ${added} added to the list. Your edits are kept.` : 'No matching tickets.';
      } catch (error) { status.textContent = 'Search is unavailable right now. Your edits are kept; try again.'; }
    });
  }

  /* ---- Support request lists: instant search, status chips, phone cards ---- */
  document.querySelectorAll('.ss-table').forEach(table => {
    const labels = [...table.tHead?.rows[0]?.cells || []].map(th => th.textContent.trim());
    const rows = [...table.tBodies[0]?.rows || []].filter(row => row.cells.length > 1);
    rows.forEach(row => [...row.cells].forEach((cell, i) => { if (labels[i]) cell.dataset.label = labels[i]; }));
    table.classList.add('ss-cards');
    if (rows.length < 4) return;
    const bar = make('div', 'ss-list-tools');
    const input = make('input', 'ss-input'); input.type = 'search'; input.placeholder = 'Search this page'; input.setAttribute('aria-label', 'Search requests on this page');
    const statusOf = row => row.querySelector('.ss-chip, .ss-pill')?.textContent.trim();
    const statuses = [...new Set(rows.map(statusOf).filter(Boolean))];
    let status = '';
    const count = make('span', 'ss-muted'); count.setAttribute('role', 'status');
    const apply = () => {
      const q = input.value.trim().toLowerCase(); let shown = 0;
      rows.forEach(row => { const ok = (!q || row.textContent.toLowerCase().includes(q)) && (!status || statusOf(row) === status); row.hidden = !ok; if (ok) shown++; });
      count.textContent = `${shown} of ${rows.length} shown`;
    };
    const chipRow = make('div', 'ss-actions'); chipRow.setAttribute('role', 'group'); chipRow.setAttribute('aria-label', 'Filter by status');
    ['All', ...statuses].forEach(label => {
      const b = make('button', 'sc-filter-chip', label); b.type = 'button'; b.setAttribute('aria-pressed', String(label === 'All'));
      b.addEventListener('click', () => { status = label === 'All' ? '' : label; chipRow.querySelectorAll('button').forEach(x => x.setAttribute('aria-pressed', String(x === b))); apply(); });
      chipRow.append(b);
    });
    input.addEventListener('input', apply);
    bar.append(input, chipRow, count);
    table.closest('.ss-table-wrap')?.before(bar);
    apply();
  });

  // Links back from a request (#day-list) or a shared work link (#work-detail) open their panel directly.
  const linked = !editorOpen() && ['#work-detail', '#day-list'].includes(location.hash) && document.querySelector(location.hash);
  if (linked) openPanel(linked, document.querySelector('[data-sc-day][aria-current="date"]'));

  const errors = document.getElementById('support-errors');
  if (errors) errors.focus({preventScroll: true});
})();
