const fs=require('node:fs'),vm=require('node:vm');
const window={addEventListener(){}};
const document={querySelector(){return null},querySelectorAll(){return []},addEventListener(){}};
vm.runInNewContext(fs.readFileSync('assets/audit_directory_insights.js','utf8'),{window,document,console});
const model={today:'2026-10-23',counts:{ACTIVE:5,RESIGN:0,AWOL:0,TERMINATED:0,TRANSFER:0},total:6,unknown_statuses:1,years:[2026],events:[]};
const state={year:2026,period:'monthly',mode:'snapshot',selected:{monthly:['10']}};
const result=window.ORDESKAuditDirectory.statusRows(model,state)[0];
if(result.total!==6||result.values.ACTIVE!==5)throw Error('Unclassified person must remain in true population denominator');
console.log('PASS: unknown-status snapshot keeps full population total and denominator');
