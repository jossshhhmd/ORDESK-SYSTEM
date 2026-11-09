const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { compile } = require('@tailwindcss/node');
const { transform } = require('lightningcss');
const root = path.resolve(__dirname, '../..');
const pkg = path.join(__dirname, 'node_modules/frappe-gantt');
assert.equal(JSON.parse(fs.readFileSync(path.join(pkg, 'package.json'))).version, '1.2.2');
const lock = JSON.parse(fs.readFileSync(path.join(__dirname, 'package-lock.json')));
assert.equal(lock.packages['node_modules/frappe-gantt'].integrity, 'sha512-1+uPNRa92LBIeKiZCVhJMiGIifJk5ONaoerXI8eBREXWRZGGoTJR5ATpMpsnAQcyBA6Gnq5wIht4eL+e4eHMBA==');
const defaults = fs.readFileSync(path.join(pkg, 'src/defaults.js'), 'utf8');
for (const name of ['readonly', 'readonly_dates', 'readonly_progress', 'show_expected_progress']) assert.ok(defaults.includes(name), `Missing option: ${name}`);
const script = fs.readFileSync(path.join(pkg, 'dist/frappe-gantt.umd.js'), 'utf8');
const license = fs.readFileSync(path.join(pkg, 'license.txt'), 'utf8');
assert.ok(license.includes('MIT License'));
async function build() {
console.log('Compiling explicit Support source candidates...');
const compiler = await compile(fs.readFileSync(path.join(__dirname, 'support-input.css'), 'utf8'), { base: __dirname, onDependency() {} });
const source = ['support_calendar.php', 'system_support.php'].map(file => fs.readFileSync(path.join(root, file), 'utf8')).join('\n');
const candidates = [...new Set(source.match(/[\w:-]+/g))];
const generated = compiler.build(candidates);
// Scope parsed rules, including property initialization; keep at-rules valid.
function scope(css, roots, themes = false) {
  const flat = transform({ code: Buffer.from(css), targets: { chrome: 90 << 16, firefox: 90 << 16 } }).code;
  return transform({ code: flat, minify: true, visitor: { Selector(selector) {
    return roots.map(root => {
      const first = selector[0];
      if (themes && ((first.type === 'pseudo-class' && first.kind === 'root') || (first.type === 'type' && first.name === 'html'))) return [root, ...selector.slice(1)];
      return [root, {type: 'combinator', value: 'descendant'}, ...selector];
    });
  } } }).code.toString();
}
const scoped = scope(generated, [{type: 'class', name: 'sc'}, {type: 'class', name: 'ss-main'}]);
let vendor = fs.readFileSync(path.join(pkg, 'dist/frappe-gantt.css'), 'utf8');
assert.ok(vendor.startsWith(':root{'), 'Inspect changed upstream CSS before scoping');
const scopedVendor = scope(vendor, [{type: 'id', name: 'support-gantt'}], true);
assert.ok(!scopedVendor.includes(':root') && !scopedVendor.includes('html['));
assert.ok(scoped.includes('.sup-btn') && scopedVendor.includes('#support-gantt'));
fs.writeFileSync(path.join(root, 'assets/support_ui.css'), `/* ORDESK Support | Tailwind/daisyUI + Frappe Gantt 1.2.2 MIT | patch-v2.807 */\n${scoped}\n${scopedVendor}\n`);
fs.writeFileSync(path.join(root, 'assets/support_gantt.min.js'), `/* Frappe Gantt 1.2.2 | MIT | see support_gantt_LICENSE.txt */\n${script}`);
fs.writeFileSync(path.join(root, 'assets/support_gantt_LICENSE.txt'), license);
console.log('PASS: pinned local Support assets, scoped CSS and MIT license.');
}
build().catch(error => { console.error(error); process.exitCode = 1; });
