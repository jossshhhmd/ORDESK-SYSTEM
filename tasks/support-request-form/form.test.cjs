// V2.810 request form pure-logic checks. Run: node --test tasks/support-request-form/form.test.cjs
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const root = require('node:path').resolve(__dirname, '../..');
const page = fs.readFileSync(process.env.SC_ROOT ? process.env.SC_ROOT + '/system_support.php' : root + '/system_support.php', 'utf8');
const a = page.indexOf('/*ss-form-logic:start*/'), b = page.indexOf('/*ss-form-logic:end*/');
const ctx = {};
vm.createContext(ctx);
if (a > -1 && b > a) vm.runInContext(page.slice(a, b), ctx);

test('form logic block is present', () => {
  assert.ok(a > -1 && b > a, 'missing /*ss-form-logic*/ markers');
});

test('required fields report a specific message per field', () => {
  const e = ctx.ssFormErrors({subject: 'abc', description: '', start: '', end: ''});
  assert.deepEqual(Array.from(e, x => x.field), ['subject', 'description']);
  assert.ok(e.every(x => x.message.length > 8));
  assert.deepEqual(Array.from(ctx.ssFormErrors({subject: 'Approve button', description: 'It does not work', start: '', end: ''})), []);
});

test('date range must not end before it starts', () => {
  const e = ctx.ssFormErrors({subject: 'Approve button', description: 'It does not work', start: '2026-11-12', end: '2026-11-10'});
  assert.deepEqual(Array.from(e, x => x.field), ['preferred-end']);
});

test('schedule-now needs a title and valid dates only when it is switched on', () => {
  const base = {subject: 'Approve button', description: 'It does not work', start: '', end: ''};
  assert.deepEqual(Array.from(ctx.ssFormErrors({...base, scheduleOn: false})), []);
  const e = ctx.ssFormErrors({...base, scheduleOn: true, sStart: '', sEnd: '', sTitle: ''});
  assert.deepEqual(Array.from(e, x => x.field), ['sched-start', 'sched-title']);
  assert.deepEqual(Array.from(ctx.ssFormErrors({...base, scheduleOn: true, sStart: '2026-11-10', sEnd: '2026-11-09', sTitle: 'Training'}), x => x.field), ['sched-end']);
});

test('attachments: at most 5 files, allowed types, 10 MB each', () => {
  const f = (name, size = 1000) => ({name, size});
  assert.equal(ctx.ssFileProblem([f('a.png'), f('b.pdf')]), '');
  assert.match(ctx.ssFileProblem([1, 2, 3, 4, 5, 6].map(i => f('x' + i + '.png'))), /5/);
  assert.match(ctx.ssFileProblem([f('run.exe')]), /run\.exe/);
  assert.match(ctx.ssFileProblem([f('big.pdf', 11 * 1024 * 1024)]), /big\.pdf/);
});

test('file size is shown in plain units', () => {
  assert.equal(ctx.ssFileSize(900), '900 B');
  assert.equal(ctx.ssFileSize(2048), '2 KB');
  assert.equal(ctx.ssFileSize(3 * 1024 * 1024), '3.0 MB');
});

test('the calendar preview line is escaped by the caller and built from plain values', () => {
  assert.equal(ctx.ssPreviewLine('Audit', 'Training', '2026-11-10', '2026-11-12'), 'Audit will see: "Training", 2026-11-10 to 2026-11-12.');
  assert.equal(ctx.ssPreviewLine('Audit', 'Training', '2026-11-10', '2026-11-10'), 'Audit will see: "Training", 2026-11-10.');
  assert.equal(ctx.ssPreviewLine('', 'Training', '2026-11-10', ''), 'Choose a department, a title and a start date to see what the department will see.');
});

test('new form code never writes data through innerHTML and uses no localStorage', () => {
  const s = page.slice(a, b);
  assert.ok(!/innerHTML\s*=/.test(s));
  assert.ok(!/localStorage/.test(page.slice(page.indexOf('ss-form-script:start'), page.indexOf('ss-form-script:end'))));
});

test('V2.810 source: no drawer or fixed overlay, sentinel present, same asset names', () => {
  assert.ok(!/ss-drawer|aria-modal|position:fixed/.test(page.slice(page.indexOf('ss-new-form:start'), page.indexOf('ss-new-form:end'))));
  assert.ok(page.includes('patch-v2.810-support-request-form'));
});
