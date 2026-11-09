/* patch-v2.808-support-ui-upgrade: Support Dashboard charts.
   Support-only: it draws its own Charges-style bars and never loads or changes the shared Charges engine.
   The server already renders a complete "Period values" table, so the page stays useful without JavaScript. */

/* ---- Pure helpers (checked by tasks/support-ui-upgrade/ui.test.cjs) ---- */
const SD_MODES = ['monthly', 'quarterly', 'yearly'];
const SD_BARS = ['extruded', 'flat'];
const SD_COLORS = ['#1766cf', '#2f9e63', '#d99a14', '#d24b4b', '#7a5af8', '#0e8f9c', '#c2410c', '#6b7f95'];

function sdState(raw) {
  let saved = {};
  try { saved = JSON.parse(raw || '{}') || {}; } catch (_) { saved = {}; }
  const state = {mode: SD_MODES.includes(saved.mode) ? saved.mode : 'monthly', bar: SD_BARS.includes(saved.bar) ? saved.bar : 'extruded', selected: {}};
  SD_MODES.forEach(mode => {
    const ids = saved.selected && saved.selected[mode];
    if (Array.isArray(ids)) state.selected[mode] = ids.filter(id => typeof id === 'string' && id.length <= 12).slice(0, 60);
  });
  return state;
}
/* Past and ongoing periods only; an empty saved choice means All. */
function sdSelection(periods, saved) {
  const allowed = periods.filter(period => !period.future).map(period => period.id);
  if (Array.isArray(saved)) {
    const picked = allowed.filter(id => saved.includes(id));
    if (picked.length) return picked;
  }
  return allowed;
}
function sdChartRows(model, mode, ids) {
  const periods = (model.modes[mode] || []).filter(period => ids.includes(period.id));
  const series = model.series.map(item => ({key: item.key, label: item.label, values: periods.map(period => Number(period.values[item.key] || 0))}));
  return {labels: periods.map(period => period.label), series, max: Math.max(0, ...series.flatMap(item => item.values))};
}
function sdNiceMax(max) {
  if (!(max > 0)) return 1;
  if (max <= 10) return Math.ceil(max / 2) * 2;
  if (max <= 50) return Math.ceil(max / 5) * 5;
  const step = Math.pow(10, Math.floor(Math.log10(max))) / 2;
  return Math.ceil(max / step) * step;
}
function sdCell(value) {
  let text = String(value);
  if (/^[=+\-@\t\r]/.test(text)) text = "'" + text; // spreadsheets would run these as formulas
  return /[",\n]/.test(text) ? '"' + text.replace(/"/g, '""') + '"' : text;
}
function sdCsv(model, mode, ids) {
  const chart = sdChartRows(model, mode, ids);
  const lines = [['Period', ...chart.series.map(item => item.label)].map(sdCell).join(',')];
  chart.labels.forEach((label, i) => lines.push([label, ...chart.series.map(item => item.values[i])].map(sdCell).join(',')));
  return lines.join('\n');
}
function sdShade(hex, factor) {
  const channel = i => Math.max(0, Math.min(255, Math.round(parseInt(hex.slice(1 + i * 2, 3 + i * 2), 16) * factor)));
  return '#' + [0, 1, 2].map(i => channel(i).toString(16).padStart(2, '0')).join('');
}

if (typeof document !== 'undefined' && document.querySelectorAll) document.querySelectorAll('[data-sd-panel]').forEach(panel => {
  const SVG = 'http://www.w3.org/2000/svg';
  const el = (tag, attrs = {}, text) => { const node = document.createElement(tag); Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v)); if (text !== undefined) node.textContent = text; return node; };
  const svg = (tag, attrs = {}, text) => { const node = document.createElementNS(SVG, tag); Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v)); if (text !== undefined) node.textContent = text; return node; };
  let model;
  try { model = JSON.parse(panel.dataset.sdModel); } catch (_) { return; }
  if (!model || !model.available) return;
  const key = 'ordesk:support-dashboard:' + panel.dataset.sdPanel;
  const store = window.ORDESKPrefs || {getItem: k => { try { return localStorage.getItem(k); } catch (_) { return null; } }, setItem: (k, v) => { try { localStorage.setItem(k, v); } catch (_) { /* optional */ } }};
  const state = sdState(store.getItem(key));
  const ids = () => sdSelection(model.modes[state.mode], state.selected[state.mode]);
  const save = () => store.setItem(key, JSON.stringify(state));
  const body = panel.querySelector('[data-sd-body]');
  const mount = el('div', {'class': 'sd-mount'});
  const periodLabels = {monthly: 'Monthly', quarterly: 'Quarterly', yearly: 'Yearly'};

  function options() {
    const details = el('details', {'class': 'sd-options'}); details.append(el('summary', {}, 'Graph Options'));
    const box = el('div', {'class': 'sd-options-body'});
    const modes = el('div', {'class': 'sc-actions sc-segmented', role: 'group', 'aria-label': 'Period for ' + model.title});
    SD_MODES.forEach(mode => {
      const button = el('button', {type: 'button', 'class': 'sup-btn sc-btn', 'aria-pressed': String(state.mode === mode)}, periodLabels[mode]);
      button.addEventListener('click', () => { state.mode = mode; save(); draw(); });
      modes.append(button);
    });
    const checks = el('fieldset', {'class': 'sd-periods'}); checks.append(el('legend', {}, 'Periods'));
    const chosen = ids();
    model.modes[state.mode].forEach(period => {
      const label = el('label', {'class': period.future ? 'is-future' : ''});
      const input = el('input', {type: 'checkbox', value: period.id});
      input.checked = chosen.includes(period.id); input.disabled = !!period.future;
      input.addEventListener('change', () => {
        const next = [...checks.querySelectorAll('input:checked')].map(box => box.value);
        state.selected[state.mode] = next.length ? next : undefined; if (!next.length) delete state.selected[state.mode];
        save(); draw();
      });
      label.append(input, ' ' + period.label + (period.future ? ' (not started)' : ''));
      checks.append(label);
    });
    const all = el('button', {type: 'button', 'class': 'sc-filter-chip'}, 'All');
    const clear = el('button', {type: 'button', 'class': 'sc-filter-chip'}, 'Clear');
    all.addEventListener('click', () => { delete state.selected[state.mode]; save(); draw(); });
    clear.addEventListener('click', () => { // Clear keeps the first past period so the chart is never blank.
      const first = model.modes[state.mode].find(period => !period.future); state.selected[state.mode] = first ? [first.id] : []; save(); draw();
    });
    const style = el('label', {'class': 'sd-style'}, 'Bar style '); const select = el('select', {'aria-label': 'Bar style for ' + model.title});
    [['extruded', 'Extruded 3D'], ['flat', 'Flat']].forEach(([value, text]) => { const option = el('option', {value}, text); option.selected = state.bar === value; select.append(option); });
    select.addEventListener('change', () => { state.bar = SD_BARS.includes(select.value) ? select.value : 'extruded'; save(); draw(); });
    style.append(select);
    const csv = el('button', {type: 'button', 'class': 'sup-btn sc-btn'}, 'Download CSV');
    csv.addEventListener('click', () => {
      const link = el('a', {href: URL.createObjectURL(new Blob([sdCsv(model, state.mode, ids())], {type: 'text/csv'})), download: 'support-' + panel.dataset.sdPanel + '-' + state.mode + '.csv'});
      document.body.append(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    });
    box.append(modes, checks, el('div', {'class': 'sc-actions'}), style, csv);
    box.children[2].append(all, clear); details.append(box);
    return details;
  }

  function chartSvg(chart) {
    const W = 900, H = 320, left = 46, right = 14, top = 28, bottom = 44, plotW = W - left - right, plotH = H - top - bottom;
    const max = sdNiceMax(chart.max), n = Math.max(1, chart.labels.length), k = Math.max(1, chart.series.length);
    const group = plotW / n, bw = Math.min(38, group * 0.78 / k), depth = state.bar === 'extruded' ? Math.min(9, bw * 0.28) : 0;
    const root = svg('svg', {viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': model.title + ', ' + periodLabels[state.mode] + ' bar chart. The Period values table below has every number.', 'class': 'sd-svg'});
    for (let i = 0; i <= 4; i++) {
      const y = top + plotH - plotH * i / 4;
      root.append(svg('line', {x1: left, x2: W - right, y1: y, y2: y, 'class': 'sd-grid'}), svg('text', {x: left - 8, y: y + 4, 'text-anchor': 'end', 'class': 'sd-axis'}, String(Math.round(max * i / 4 * 10) / 10)));
    }
    chart.labels.forEach((label, p) => {
      const x0 = left + group * p + (group - bw * k) / 2;
      root.append(svg('text', {x: left + group * p + group / 2, y: H - 18, 'text-anchor': 'middle', 'class': 'sd-axis'}, label));
      chart.series.forEach((item, s) => {
        const value = item.values[p], h = plotH * value / max, x = x0 + s * bw, y = top + plotH - h, color = SD_COLORS[s % SD_COLORS.length];
        const bar = svg('g', {}); bar.append(svg('title', {}, `${item.label}, ${label}: ${value}`));
        if (h > 0) {
          bar.append(svg('rect', {x, y, width: bw, height: h, fill: color}));
          if (depth) {
            bar.append(svg('polygon', {points: `${x},${y} ${x + depth},${y - depth} ${x + bw + depth},${y - depth} ${x + bw},${y}`, fill: sdShade(color, 1.18)}),
              svg('polygon', {points: `${x + bw},${y} ${x + bw + depth},${y - depth} ${x + bw + depth},${y + h - depth} ${x + bw},${y + h}`, fill: sdShade(color, 0.78)}));
          }
          bar.append(svg('text', {x: x + bw / 2 + depth / 2, y: y - depth - 5, 'text-anchor': 'middle', 'class': 'sd-value'}, String(value)));
        }
        root.append(bar);
      });
    });
    return root;
  }

  function legend() {
    const list = el('ul', {'class': 'sd-legend'});
    model.series.forEach((item, s) => { const li = el('li'); const swatch = el('i'); swatch.style.background = SD_COLORS[s % SD_COLORS.length]; li.append(swatch, ' ' + item.label); list.append(li); });
    return list;
  }

  function table(chart) {
    const wrap = el('div', {'class': 'ss-table-wrap'}); const t = el('table', {'class': 'ss-table sd-values'});
    t.append(el('caption', {'class': 'sc-sr-only'}, 'Period values for ' + model.title));
    const head = el('tr'); ['Period', ...chart.series.map(item => item.label), 'Total'].forEach(text => head.append(el('th', {scope: 'col'}, text)));
    const thead = el('thead'); thead.append(head); t.append(thead);
    const tbody = el('tbody'); const grand = chart.series.map(() => 0);
    chart.labels.forEach((label, p) => {
      const row = el('tr'); row.append(el('th', {scope: 'row'}, label));
      let sum = 0; chart.series.forEach((item, s) => { row.append(el('td', {}, String(item.values[p]))); sum += item.values[p]; grand[s] += item.values[p]; });
      row.append(el('td', {}, String(sum))); tbody.append(row);
    });
    const foot = el('tr'); foot.append(el('th', {scope: 'row'}, 'Grand total')); grand.forEach(v => foot.append(el('td', {}, String(v)))); foot.append(el('td', {}, String(grand.reduce((a, b) => a + b, 0))));
    const tfoot = el('tfoot'); tfoot.append(foot); t.append(tbody, tfoot); wrap.append(t);
    return wrap;
  }

  function draw() {
    const chart = sdChartRows(model, state.mode, ids());
    const scroll = el('div', {'class': 'sd-scroll'}); scroll.append(chartSvg(chart));
    const note = el('p', {'class': 'sc-muted'}, `${periodLabels[state.mode]} view, ${chart.labels.length} period${chart.labels.length === 1 ? '' : 's'}. Counts are as of today (${model.asOf}); periods that have not started are not counted.`);
    mount.replaceChildren(options(), legend(), scroll, note, table(chart));
  }
  body.replaceChildren(mount); draw();
});
