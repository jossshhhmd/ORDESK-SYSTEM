const fs = require('fs');
const vm = require('vm');
const assert = require('assert/strict');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'assets/audit_calendar.js'), 'utf8');
const payload = JSON.parse(fs.readFileSync(path.join(__dirname, 'fixture.json'), 'utf8'));
let code = source.slice(source.indexOf('/* V2.644: Calendar tab'), source.indexOf('/* V2.644: "More filters"'));
const end = code.lastIndexOf('})();');
code = code.slice(0,end) + 'globalThis.calendarTest={st,rows,monthView,weekView,agendaView,yearView,chip,openDay,openRow,render};\n' + code.slice(end);
const nodes = new Map();
const node = id => {
  if(!nodes.has(id)) nodes.set(id, {id,innerHTML:'',textContent:'',hidden:true,isConnected:true,querySelector:()=>null,contains:()=>false});
  return nodes.get(id);
};
node('acalCalData').textContent=JSON.stringify(payload);
const listeners={};
const context={window:{innerWidth:1280}, document:{getElementById:node,querySelectorAll:()=>[],addEventListener:(type,fn)=>{(listeners[type]??=[]).push(fn)},body:{contains:()=>false}},setTimeout:()=>0};
vm.createContext(context);vm.runInContext(code,context);
const t=context.calendarTest;
t.st.sel=payload.today; // Test the week containing the fixture events, not the month's opening week.
let checks=0;
const ok=(condition,message)=>{checks++;assert.ok(condition,message)};
const text=html=>html.replace(/<[^>]*>/g,'').replace(/&lt;/g,'<').replace(/&gt;/g,'>').replace(/&amp;/g,'&');
for(const [name,html] of [['Month',t.monthView()],['Week',t.weekView()],['Agenda',t.agendaView()]]){
  ok(text(html).includes('Assigned <A> & One / Former Staff / Fixture CHARLIE'),name+' assigned names');
  ok(!html.includes('<A>'),name+' HTML escaped');
  ok(text(html).includes('Unassigned'),name+' empty assignment');
  ok(html.includes('data-i="10"'),name+' stable row click identity');
}
ok(t.chip(t.rows.find(r=>r.id===10),'2026-10-23').includes(' 1/2</span>'),'Multi-day indicator retained');
t.openDay('2026-10-23');
ok(text(node('drawer').innerHTML).includes('Assigned <A> & One / Former Staff / Fixture CHARLIE'),'Year/day list staff label');
ok(t.yearView().includes('data-d="2026-10-23"'),'Year density click dates');
const eventClick=id=>listeners.click.forEach(handler=>handler({target:{closest:s=>s==='[data-i]'?{dataset:{i:String(id)}}:null},preventDefault:()=>{}}));
node('drawer').hidden=true;eventClick(10);
let detail=node('drawer').innerHTML;
ok(detail.includes('<dt>Branch name</dt><dd>Fixture Venice Branch</dd>'),'Click shows full branch name');
ok(detail.includes('<dt>Branch code</dt><dd>VENI</dd>'),'Click shows stable branch code');
ok(text(detail).includes('Assigned <A> & One / Former Staff / Fixture CHARLIE'),'Click shows all companions');
ok(detail.includes('<dt>Physical count</dt><dd>Assigned &lt;A&gt; &amp; One / Former Staff</dd>'),'Physical personnel detail');
ok(detail.includes('<dt>Reporting</dt><dd>Fixture CHARLIE</dd>'),'Reporting personnel detail');
ok(!detail.includes('data-edit=')&&!detail.includes('data-closereport='),'Read-only drawer actions remain absent');
node('drawer').hidden=true;eventClick(12);
ok(node('drawer').innerHTML.includes('<dt>Branch name</dt><dd>Not available</dd>'),'Unknown branch name honest fallback');
t.st.aud.add('103');
ok(t.monthView().includes('data-i="10"')&&!t.monthView().includes('data-i="11"'),'Staff-ID filter retained');
t.st.aud.clear();
// Mobile starts in Agenda using the same labels; evaluate this same fixture with phone width.
const mobile={...context,window:{innerWidth:390}};vm.createContext(mobile);vm.runInContext(code,mobile);
ok(mobile.calendarTest.st.view==='agenda','Phone starts in Agenda');
ok(text(node('calBody').innerHTML).includes('Assigned <A> & One / Former Staff / Fixture CHARLIE'),'Phone agenda assignment text');
const page=fs.readFileSync(path.join(root,'audit_calendar.php'),'utf8');
ok(page.includes('<!-- patch-v2.702 -->')&&page.includes('audit_calendar.js?v=2.702')&&page.includes('audit_calendar.css?v=2.702'),'Sentinel and both asset cache versions');
ok(page.includes("ordesk_require_module_access('AUDIT_CALENDAR'")&&page.includes("ordesk_require_module_manage_on_post('AUDIT_CALENDAR')")&&page.includes('require_csrf_for_post();'),'Existing server guards retained (static)');
const css=fs.readFileSync(path.join(root,'assets/audit_calendar.css'),'utf8');
ok(/\.mk \.ev span\.b\{[^}]*white-space:normal;overflow-wrap:anywhere/.test(css),'Month staff names wrap');
const result={scenario:3,result:'PASS',checks,scope:'Real Calendar closure in Node with synthetic DOM: event text, click handler/details, escaping, mobile default, filters, multi-day, static cache/guard/wrapping checks; no browser geometry verification'};
fs.writeFileSync(path.join(__dirname,'js_results.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result,null,2));
