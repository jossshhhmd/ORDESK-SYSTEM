// V2.808 Support UI pure-logic checks. Run: node --test tasks/support-ui-upgrade/ui.test.cjs
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const root = require('node:path').resolve(__dirname, '../..');
// V2.809: SC_ROOT lets the same checks run against a backup of the previous files (RED evidence).
const src = process.env.SC_ROOT || root;
const ctx = {URL, document: {querySelector: () => null, getElementById: () => null, addEventListener() {}}, window: {addEventListener() {}}};
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(src + '/assets/support_calendar.js', 'utf8'), ctx);

test('date math crosses month/year edges and clamps month ends', () => {
  assert.equal(ctx.scAddDays('2026-12-31', 1), '2027-01-01');
  assert.equal(ctx.scAddDays('2026-03-01', -1), '2026-02-28');
  assert.equal(ctx.scAddMonths('2026-01-31', 1), '2026-02-28');
  assert.equal(ctx.scAddMonths('2028-01-31', 1), '2028-02-29');
  assert.equal(ctx.scAddMonths('2026-01-15', -1), '2025-12-15');
});

test('keyboard moves focus by day, week and month', () => {
  assert.equal(ctx.scMoveDate('2026-11-09', 'ArrowRight'), '2026-11-10');
  assert.equal(ctx.scMoveDate('2026-11-09', 'ArrowLeft'), '2026-11-08');
  assert.equal(ctx.scMoveDate('2026-11-09', 'ArrowDown'), '2026-11-16');
  assert.equal(ctx.scMoveDate('2026-11-02', 'ArrowUp'), '2026-10-26');
  assert.equal(ctx.scMoveDate('2026-11-09', 'PageDown'), '2026-12-09');
  assert.equal(ctx.scMoveDate('2026-11-09', 'PageUp'), '2026-10-09');
  assert.equal(ctx.scMoveDate('2026-11-09', 'Enter'), null);
});

test('range selection orders dates and refuses past starts', () => {
  assert.deepEqual({...ctx.scRange('2026-11-15', '2026-11-12', '2026-11-09')}, {start: '2026-11-12', end: '2026-11-15'});
  assert.deepEqual({...ctx.scRange('2026-11-12', '2026-11-12', '2026-11-09')}, {start: '2026-11-12', end: '2026-11-12'});
  assert.equal(ctx.scRange('2026-11-08', '2026-11-12', '2026-11-09'), null);
  assert.equal(ctx.scRange('bad', '2026-11-12', '2026-11-09'), null);
});

test('range request link keeps calendar context and adds exact dates', () => {
  const href = 'system_support.php?mode=new&preferred_date=2026-11-10&calendar%5Bview%5D=month&calendar%5Bday%5D=2026-11-10';
  const url = new URL(ctx.scRangeHref(href, {start: '2026-11-12', end: '2026-11-15'}), 'http://x/');
  assert.equal(url.searchParams.get('preferred_date'), '2026-11-12');
  assert.equal(url.searchParams.get('preferred_end_date'), '2026-11-15');
  assert.equal(url.searchParams.get('calendar[view]'), 'month');
  const one = new URL(ctx.scRangeHref(href, {start: '2026-11-12', end: '2026-11-12'}), 'http://x/');
  assert.equal(one.searchParams.has('preferred_end_date'), false);
});

test('shortcuts never fire while typing or with modifier keys', () => {
  const div = {tagName: 'DIV'};
  assert.equal(ctx.scShortcut({key: 't', target: div}), 'today');
  assert.equal(ctx.scShortcut({key: 'N', target: div}), 'request');
  assert.equal(ctx.scShortcut({key: 'PageDown', target: div}), 'next');
  assert.equal(ctx.scShortcut({key: 't', target: {tagName: 'INPUT'}}), null);
  assert.equal(ctx.scShortcut({key: 't', target: {tagName: 'TEXTAREA'}}), null);
  assert.equal(ctx.scShortcut({key: 't', target: {tagName: 'DIV', isContentEditable: true}}), null);
  assert.equal(ctx.scShortcut({key: 't', ctrlKey: true, target: div}), null);
  assert.equal(ctx.scShortcut({key: 'x', target: div}), null);
});

test('editor shows only the chosen action fields', () => {
  const save = [...ctx.scEditorFields('save')];
  assert.ok(save.includes('public_title') && save.includes('start_date') && save.includes('request_ids[]'));
  assert.deepEqual([...ctx.scEditorFields('update')].sort(), ['public_blocker', 'public_next_step', 'public_text']);
  assert.ok([...ctx.scEditorFields('correct')].includes('supersedes_history_id'));
  assert.ok([...ctx.scEditorFields('evidence')].includes('evidence_kind'));
  assert.ok([...ctx.scEditorFields('cancel')].includes('reason'));
  assert.equal(ctx.scEditorFields('unknown'), null);
});

test('live preview text is escaped', () => {
  assert.equal(ctx.scEscape('<img src=x onerror=1>&"\''), '&lt;img src=x onerror=1&gt;&amp;&quot;&#39;');
});

test('status chip colors meet WCAG AA contrast (4.5:1)', () => {
  const css = fs.readFileSync(src + '/assets/support_calendar.css', 'utf8');
  const lum = hex => { const c = hex.replace('#', '').match(/../g).map(h => parseInt(h, 16) / 255).map(v => v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]; };
  const tones = ['neutral', 'info', 'success', 'warning', 'danger'];
  for (const tone of tones) {
    const m = css.match(new RegExp('\\.tone-' + tone + '\\{background:(#[0-9a-f]{6});color:(#[0-9a-f]{6})'));
    assert.ok(m, 'tone ' + tone + ' defined');
    const [a, b] = [lum(m[1]), lum(m[2])].sort((x, y) => y - x);
    assert.ok((a + 0.05) / (b + 0.05) >= 4.5, tone + ' contrast');
  }
});

test('new client code never writes data through innerHTML', () => {
  const js = fs.readFileSync(src + '/assets/support_calendar.js', 'utf8');
  assert.ok(js.includes('patch-v2.809'));
  assert.ok(!/innerHTML\s*=/.test(js));
  assert.ok(!/localStorage/.test(js), 'calendar keeps filters in the URL only');
});

// ---- Support Dashboard client logic (assets/support_dashboard.js) ----
const dash = {document: {querySelector: () => null, querySelectorAll: () => [], getElementById: () => null, addEventListener() {}}, window: {}};
vm.createContext(dash);
vm.runInContext(fs.readFileSync(root + '/assets/support_dashboard.js', 'utf8'), dash);
const model = {series: [{key: 'A', label: 'Open'}, {key: 'B', label: 'Done'}], modes: {
  monthly: [{id: '2026-01', label: 'January', future: false, values: {A: 2, B: 1}}, {id: '2026-02', label: 'February', future: false, values: {A: 0, B: 0}}, {id: '2026-12', label: 'December', future: true, values: {A: 0, B: 0}}],
  quarterly: [], yearly: []}};

test('period selection defaults to every past period and never selects the future', () => {
  assert.deepEqual([...dash.sdSelection(model.modes.monthly, null)], ['2026-01', '2026-02']);
  assert.deepEqual([...dash.sdSelection(model.modes.monthly, ['2026-02', '2026-12', 'bad'])], ['2026-02']);
  assert.deepEqual([...dash.sdSelection(model.modes.monthly, [])], ['2026-01', '2026-02'], 'empty saved choice falls back to All');
});

test('chart rows keep zero periods and report the true maximum', () => {
  const c = dash.sdChartRows(model, 'monthly', ['2026-01', '2026-02']);
  assert.deepEqual([...c.labels], ['January', 'February']);
  assert.deepEqual([...c.series[0].values], [2, 0]);
  assert.equal(c.max, 2);
  assert.equal(dash.sdNiceMax(0), 1);
  assert.equal(dash.sdNiceMax(7), 8);
  assert.equal(dash.sdNiceMax(23), 25);
});

test('CSV export escapes quotes and neutralises spreadsheet formulas', () => {
  const m = {series: [{key: 'A', label: '=SUM(1)'}, {key: 'B', label: 'Say "hi", now'}], modes: {monthly: [{id: '1', label: 'January', future: false, values: {A: 1, B: 2}}], quarterly: [], yearly: []}};
  const csv = dash.sdCsv(m, 'monthly', ['1']);
  assert.equal(csv.split('\n')[0], 'Period,\'=SUM(1),"Say ""hi"", now"');
  assert.equal(csv.split('\n')[1], 'January,1,2');
});

test('saved dashboard options are validated before use', () => {
  const d = dash.sdState(null);
  assert.equal(d.mode, 'monthly'); assert.equal(d.bar, 'extruded');
  const ok = dash.sdState(JSON.stringify({mode: 'yearly', bar: 'flat', selected: {yearly: ['2025']}}));
  assert.equal(ok.mode, 'yearly'); assert.equal(ok.bar, 'flat'); assert.deepEqual([...ok.selected.yearly], ['2025']);
  const bad = dash.sdState('{"mode":"<script>","bar":"evil","selected":{"monthly":"x"}}');
  assert.equal(bad.mode, 'monthly'); assert.equal(bad.bar, 'extruded'); assert.equal(bad.selected.monthly, undefined);
  assert.equal(dash.sdState('not json').mode, 'monthly');
});

test('dashboard script never writes data through innerHTML', () => {
  const js = fs.readFileSync(root + '/assets/support_dashboard.js', 'utf8');
  assert.ok(!/innerHTML\s*=/.test(js));
});
// ---- V2.809 inline selected-day panel (no drawer, no slide, no overlay) ----
const ruleBody = (css, selector) => {
  const at = css.indexOf(selector + '{');
  return at < 0 ? null : css.slice(at, css.indexOf('}', at));
};

test('V2.809 CSS has no fixed drawer, backdrop, slide animation or bottom sheet', () => {
  const css = fs.readFileSync(src + '/assets/support_calendar.css', 'utf8');
  assert.ok(!css.includes('sc-drawer') && !css.includes('sc-backdrop'), 'drawer/backdrop selectors removed');
  assert.ok(!css.includes('@keyframes sc-up'), 'bottom-sheet slide removed');
  const panel = ruleBody(css, '.sc-panel-open');
  assert.ok(panel && !panel.includes('position:fixed'), 'panel stays in normal page flow');
});

test('V2.809 panel actions wrap and never force horizontal scroll', () => {
  const css = fs.readFileSync(src + '/assets/support_calendar.css', 'utf8');
  assert.ok((ruleBody(css, '.sc-panel-open .sc-head') || '').includes('flex-wrap:wrap'), 'head wraps');
  assert.ok((ruleBody(css, '.sc-panel-open .sup-btn') || '').includes('white-space:normal'), 'buttons may wrap');
  assert.ok((ruleBody(css, '.sc-panel-open') || '').includes('overflow-wrap:anywhere'), 'long text wraps');
  assert.ok((ruleBody(css, '.sc .sc-panel-close') || '').includes('min-height:44px'), 'close target is 44px');
  assert.ok(css.includes('#day-list:not(.sc-panel-open){display:none}'), 'panel hidden until opened (JS mode)');
});

test('V2.809 JS opens the panel inline with a visible Close button and focus return', () => {
  const js = fs.readFileSync(src + '/assets/support_calendar.js', 'utf8');
  assert.ok(!/sc-drawer|sc-backdrop|aria-modal|Drawer/.test(js), 'no drawer/modal code left');
  assert.ok(js.includes("classList.add('sc-panel-open')"));
  assert.ok(js.includes("scrollIntoView({block: 'nearest'})"), 'no smooth scrolling animation');
  assert.ok(js.includes("'sup-btn sc-btn sc-panel-close', 'Close'"), 'text Close button');
  assert.ok(js.includes('back.focus('), 'focus returns to the day cell');
  const esc = js.indexOf("event.key === 'Escape'");
  assert.ok(esc > 0 && js.slice(esc, esc + 160).includes('closePanel()'), 'Esc closes the panel');
});

test('V2.809 selected-day panel renders under the grid and assets use ?v=2.809', () => {
  const page = fs.readFileSync(src + '/support_calendar.php', 'utf8');
  const sup = fs.readFileSync(src + '/system_support.php', 'utf8');
  assert.ok(page.indexOf('id="day-list"') > page.indexOf('sc-calendar'), 'panel after the calendar grid');
  assert.ok(page.includes('assets/support_calendar.css?v=2.809') && page.includes('assets/support_calendar.js?v=2.809'));
  assert.ok(sup.includes('assets/support_calendar.css?v=2.809') && sup.includes('assets/support_calendar.js?v=2.809'));
});

test('V2.809 admin banner and Support content start at the real sidebar edge (293px / 105px collapsed)', () => {
  const sidebar = fs.readFileSync(src + '/sidebar.php', 'utf8');
  const css = fs.readFileSync(src + '/assets/support_calendar.css', 'utf8');
  assert.ok(sidebar.includes('position:fixed;left:293px;right:0;top:0;z-index:10050'), 'banner starts where the sidebar ends');
  assert.ok(sidebar.includes('html.ordesk-sidebar-collapsed .ordesk-admin-mode-bar{left:105px}'), 'collapsed banner offset');
  assert.ok(css.includes('.sc{margin-left:293px;padding:28px;') && css.includes('@media(min-width:761px){.sc{margin-left:293px}'), 'content clears the sidebar');
  assert.ok(css.includes('html.ordesk-sidebar-collapsed .sc{margin-left:105px}'), 'collapsed content offset');
  assert.ok(!css.includes('margin-left:260px'), 'no stale 260px offset');
});
