const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync('assets/audit_calendar.js','utf8');
const start = source.indexOf('    // Restore focus only');
const code = source.slice(start, source.indexOf('    const fields', start));
for (const workspace of ['calendar','schedule','records']) {
  for (const [hash, expected] of [['#acalKpiDetails','acalKpiHeading'],['#acalKpi-visited','acalKpi-visited'],['#acalKpi-remaining','acalKpi-remaining'],['#acalKpi-submitted','acalKpi-submitted'],['#acalKpi-closed','acalKpi-closed'],['#other',null],['',null]]) {
    let focused = null;
    vm.runInNewContext(code,{location:{hash},document:{getElementById:id=>({focus(){focused=id;}})}});
    assert.equal(focused, expected,workspace+hash);
  }
}
const php=fs.readFileSync('audit_calendar.php','utf8');
assert(php.includes("acal_kpis($rows, null, null, $tcSummary)"));
assert(php.includes("acal_tc_detail_page($tcSummary"));
assert(php.includes('patch-v2.790-kpi-details'));
assert(php.includes('audit_calendar.js?v=2.790'));
console.log('PASS 21 focus cases and shared-template contracts; no browser.');
