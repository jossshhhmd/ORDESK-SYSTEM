const http = require('http');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'audit_calendar.php'), 'utf8');
let markup = source.slice(source.indexOf('<section id="acalCal"'), source.indexOf('<script type="application/json" id="acalCalData">'));
markup = markup.replace(/<\?php echo intval\(\$f\['year'\]\); \?>/g, '2026');
if (markup.includes('<?')) throw new Error('Unrendered PHP in harness');
http.createServer((req, res) => {
  const url = new URL(req.url, 'http://127.0.0.1');
  if (req.method !== 'GET') { res.writeHead(405).end(); return; }
  res.setHeader('Cache-Control', 'no-store');
  if (['/assets/audit_calendar.js', '/assets/audit_calendar.css'].includes(url.pathname)) {
    res.setHeader('Content-Type', url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css');
    res.end(fs.readFileSync(path.join(root, url.pathname))); return;
  }
  if (!['/real', '/fixture'].includes(url.pathname)) { res.writeHead(404).end(); return; }
  const data = JSON.parse(fs.readFileSync(path.join(__dirname, url.pathname === '/real' ? 'real-payload.json' : 'fixture-payload.json')));
  data.monthStart = Number(url.searchParams.get('m')) || 10;
  const json = JSON.stringify(data).replace(/</g, '\\u003c');
  res.setHeader('Content-Type', 'text/html;charset=utf-8');
  res.end('<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Calendar V2.703 isolated UI verification</title><link rel="stylesheet" href="/assets/audit_calendar.css?v=2.703"></head><body style="margin:0;padding:16px;background:#edf2fa"><div class="mk">' + markup + '<script id="acalCalData" type="application/json">' + json + '</script></div><script src="/assets/audit_calendar.js?v=2.703"></script></body></html>');
}).listen(8763, '127.0.0.1', () => console.log('Read-only UI harness: http://127.0.0.1:8763/fixture (loopback only)'));
