// Self-check of the shared period core (extracted from assets/audit_calendar.js). Run: node .work/audit_period_v2766/period.test.js
const fs=require('fs'),assert=require('assert');
const src=fs.readFileSync(__dirname+'/../../assets/audit_calendar.js','utf8');
const core=src.slice(src.indexOf('/*PERIOD-CORE'),src.indexOf('/*END-PERIOD-CORE*/'));
const mk=()=>new Function('DATA',core+';return{PER,pPick,pAll,inPer,plabel};')({year:2026,years:[2025,2026]});
const rows=[{y:2026,m:0},{y:2026,m:3},{y:2026,m:10},{y:2026,m:-1},{y:2025,m:3}];
const n=(p)=>rows.filter(p.inPer).length;
let p=mk();assert.equal(n(p),4,'default Monthly/All = selected year incl. undated');
p.PER.sel.m=[0];assert.equal(n(p),1,'Monthly January');
p.PER.sel.m=[];assert.equal(n(p),0,'Clear = nothing');
p=mk();p.PER.mode='q';p.PER.sel.q=[1];assert.equal(n(p),1,'Q2 of 2026');assert.equal(p.plabel(1),'Q2');
p=mk();p.PER.mode='y';assert.equal(n(p),5,'Yearly All = every year');p.PER.sel.y=[2025];assert.equal(n(p),1);
p=mk();assert.equal(p.plabel(0),'January');assert.deepEqual(p.pAll().length,12);
{const q=new Function('DATA',core+';return{PERS,use,pPick};')({year:2026,years:[2025,2026]});
 q.use('trend');q.PERS.trend.sel.m=[0,1];q.use('area');assert.equal(q.pPick().length,12,'area unaffected by trend period');q.use('trend');assert.equal(q.pPick().length,2,'trend keeps its own period');}
console.log('period core OK');
