const assert = require('assert');
const fs = require('fs');
const js = fs.readFileSync('assets/audit_calendar.js', 'utf8');
const php = fs.readFileSync('audit_calendar.php', 'utf8');
assert.match(js, /function openHeadOffice\(/, 'Head Office must open inside the drawer');
assert.match(php, /\$action === 'create_ho_drawer'/, 'Calendar must handle the drawer submission');
assert.match(php, /acn_create_ho\(\$conn,\s*\$_POST\)/, 'Reuse the server-side Head Office save');
console.log('Head Office drawer wiring: PASS');
