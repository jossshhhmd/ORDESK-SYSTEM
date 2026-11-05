const assert=require('assert'),fs=require('fs'),vm=require('vm');
const source=fs.readFileSync('assets/audit_field_operations.js','utf8');
const start=source.indexOf('    function monthView(data) {'),end=source.indexOf('    async function list()',start);
const ctx={calendarMonth:new Date(2026,10,1),labels:{},esc:String,dailyActivity:r=>'<details>'+r.text+'</details>',cards:()=>''};vm.createContext(ctx);vm.runInContext(source.slice(start,end),ctx);
const empty=ctx.monthView({rows:[],activities:[],person:{full_name:'Test'}});assert.equal((empty.match(/class="af-day"/g)||[]).length,30);assert.match(empty,/No assignments or daily activities/);
const busy=ctx.monthView({rows:[{id:9,date:'2026-11-01',end_date:'2026-11-02',branch_code:'BR',activity:'SCHEDULED'}],activities:Array.from({length:12},(_,i)=>({date:'2026-11-01',text:'Activity '+i})),person:{full_name:'Test'}});
assert.match(busy,/aria-label="2026-11-01, 13 activities"/);assert.match(busy,/aria-hidden="true">13<\/span>/);assert.match(busy,/Activity 11/);assert.match(busy,/data-af-open="9"/);assert.match(busy,/af-day-desktop/);
const handler=source.slice(source.indexOf('        if(dayButton && app)'),source.indexOf("        if(event.target.closest('[data-af-back]')"));
const buttons=[{setAttribute:(k,v)=>buttons[0][k]=v},{setAttribute:(k,v)=>buttons[1][k]=v}];buttons[0].dataset={afDay:'2026-11-05'};buttons[0].parentElement={querySelector:()=>({innerHTML:'ALL DETAILS'})};const panel={focus(){this.focused=true}};const app={querySelector:()=>panel,querySelectorAll:()=>buttons};
vm.runInNewContext('(function(){'+handler+'})()',{dayButton:buttons[0],app,esc:String,Date});assert.equal(buttons[0]['aria-pressed'],'true');assert.equal(buttons[1]['aria-pressed'],'false');assert.match(panel.innerHTML,/Thursday, November 5, 2026/);assert.match(panel.innerHTML,/ALL DETAILS/);assert.equal(panel.hidden,false);assert(panel.focused);
console.log('PASS: empty month; busy mixed counts/details and desktop markup; selected day/accessibility/date');

