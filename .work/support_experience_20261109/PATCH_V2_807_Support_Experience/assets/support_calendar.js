/* patch-v2.805-support-calendar */
(() => {
  const form = document.querySelector('[data-sc-form], [data-support-request]');
  if (!form) return;
  let dirty = false;
  form.addEventListener('input', () => {
    dirty = true;
    const confirm = form.querySelector('[name="intent"][value="commit"]');
    if (confirm) confirm.disabled = true;
  });
  form.addEventListener('submit', () => { dirty = false; });
  const close = document.querySelector('[data-sc-cancel]');
  document.addEventListener('click', event => {
    if (!event.target.closest('a')) return;
    if (!dirty) return;
    if (!window.confirm('Discard unsaved changes?')) event.preventDefault();
    else dirty = false;
  }, true);
  window.addEventListener('beforeunload', event => {
    if (dirty) { event.preventDefault(); event.returnValue = ''; }
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && close) { event.preventDefault(); close.click(); }
  });
  if (form.matches('[data-sc-form]')) form.querySelector('select, input:not([type="hidden"])')?.focus({ preventScroll: true });
})();

/* Public text only: upstream SVG labels accept HTML. */
function supportChartRows(rows, from, to) {
  const escape = value => String(value).replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
  return rows.filter(row => /^\d+$/.test(String(row.id)) && /^\d{4}-\d{2}-\d{2}$/.test(row.start_date) && /^\d{4}-\d{2}-\d{2}$/.test(row.end_date))
    .map(row => ({id: String(row.id), name: escape(row.public_title), start: row.start_date < from ? from : row.start_date,
      end: row.end_date > to ? to : row.end_date, progress: 0, dependencies: [],
      custom_class: row.publication_state === 'CANCELLED' ? 'support-cancelled' : Object.keys(row.progress).length > 1 ? 'support-mixed' : Object.keys(row.progress).some(stage => stage.startsWith('Completed')) ? 'support-completed' : 'support-active'}));
}
(() => {
  let pending;
  const selectDay = async (url, push = true) => {
    if (pending) pending.abort();
    const request = new AbortController(); pending = request;
    const current = document.getElementById('day-list');
    if (!current) return;
    current.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, {signal: request.signal, credentials: 'same-origin'});
      if (!response.ok || new URL(response.url).pathname !== url.pathname) throw new Error('Selection unavailable');
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const panel = page.getElementById('day-list');
      if (!panel || request !== pending) throw new Error('Selection unavailable');
      current.replaceWith(document.importNode(panel, true));
      document.querySelectorAll('[data-sc-day]').forEach(cell => {
        const selected = cell.dataset.scDay === url.searchParams.get('day');
        cell.classList.toggle('selected', selected);
        if (selected) cell.setAttribute('aria-current', 'date'); else cell.removeAttribute('aria-current');
      });
      const headerAction = document.querySelector('main.sc > header [data-sc-request]');
      const nextAction = page.querySelector('main.sc > header [data-sc-request]');
      if (headerAction && nextAction) headerAction.replaceWith(document.importNode(nextAction, true));
      if (push) history.pushState(null, '', url);
      const selected = document.getElementById('day-list');
      selected.focus({preventScroll: true}); selected.scrollIntoView({block: 'start', behavior: 'auto'});
    } catch (error) {
      if (error.name !== 'AbortError' && request === pending) location.assign(url);
    } finally { if (request === pending) document.getElementById('day-list')?.removeAttribute('aria-busy'); }
  };
  document.addEventListener('click', event => {
    const link = event.target.closest('a[data-sc-day]');
    if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || document.querySelector('[data-sc-form]')) return;
    const url = new URL(link.href);
    if (url.origin !== location.origin) return;
    event.preventDefault(); selectDay(url);
  });
  window.addEventListener('popstate', () => {
    if (document.querySelector('[data-sc-day]')) location.reload();
  });
  const errors = document.getElementById('support-errors');
  if (errors) errors.focus({preventScroll: true});
  const container = document.getElementById('support-gantt');
  const data = document.getElementById('support-gantt-data');
  if (!container || !data) return;
  const status = document.getElementById('gantt-status');
  try {
    if (typeof Gantt !== 'function') throw new Error('Timeline library unavailable');
    const tasks = supportChartRows(JSON.parse(data.textContent), container.dataset.from, container.dataset.to);
    const chart = new Gantt(container, tasks, {readonly: true, readonly_dates: true, readonly_progress: true,
      move_dependencies: false, show_expected_progress: false, popup: () => false, holidays: {},
      infinite_padding: false, today_button: false, view_mode_select: false, scroll_to: 'start',
      view_mode: 'Support', view_modes: [{name: 'Support', padding: '0d', step: '1d', date_format: 'YYYY-MM-DD', lower_text: 'D', upper_text: 'MMMM YYYY'}],
      on_click: task => {
        if (!/^\d+$/.test(task.id)) return;
        document.querySelector(`[data-work-link="${task.id}"]`)?.click();
      }});
    // Use civil day components: browser timezone must not change Manila's Today date.
    const civil = value => { const parts = value.split('-').map(Number); return Date.UTC(parts[0], parts[1] - 1, parts[2]); };
    const start = chart.gantt_start;
    const index = (civil(container.dataset.today) - Date.UTC(start.getFullYear(), start.getMonth(), start.getDate())) / 86400000;
    const line = document.createElement('div'); line.className = 'support-today-line'; line.textContent = 'Today';
    line.style.left = `${index * chart.config.column_width}px`;
    if (index >= 0 && index < chart.dates.length) container.querySelector('.gantt-container').append(line);
    container.querySelector('svg')?.setAttribute('aria-hidden', 'true');
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) container.querySelectorAll('animate').forEach(node => node.remove());
    if (matchMedia('(max-width: 600px)').matches) document.querySelector('.sc-timeline-toggle')?.removeAttribute('open');
    status.textContent = 'Read-only timeline. Use the work list for full dates, stages and accessible details.';
  } catch (error) {
    container.replaceChildren();
    status.textContent = 'Timeline unavailable. All work remains available in the list below.';
  }
})();
