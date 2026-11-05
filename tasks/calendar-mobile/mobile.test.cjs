const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
function calendar(rows, activities, width) {
    const elements = new Map();
    const get = id => { if (!elements.has(id)) elements.set(id, {innerHTML:'',textContent:'',hidden:true,isConnected:true,dataset:{},classList:{toggle(){}},setAttribute(){},querySelector(){return null},focus(){},contains(){return false}}); return elements.get(id); };
    get('acalCalData').textContent = JSON.stringify({year:2026,today:'2026-11-05',monthStart:11,months:['January','February','March','April','May','June','July','August','September','October','November','December'],canManage:false,roster:[],links:{},rows,activities});
    const context = {document:{getElementById:get,querySelectorAll:()=>[],activeElement:null,addEventListener(){},body:{contains:()=>false}},window:{innerWidth:width},location:{search:''},URLSearchParams,console};
    vm.createContext(context);
    const raw = fs.readFileSync('assets/audit_calendar.js','utf8');
    const start = raw.indexOf('(() => {',raw.indexOf('/* V2.644: Calendar tab'));
    const end = raw.indexOf('/* V2.644: "More filters"',start);
    const code = raw.slice(start,end).replace(/    render\(\);\r?\n    const open = data.open \|\| \{\};/,'    render(); globalThis.api={openDay};\n    const open = data.open || {};');
    vm.runInContext(code,context);
    return {get,api:context.api};
}
const empty = calendar([],[],375);
assert.equal((empty.get('calBody').innerHTML.match(/class="day2(?: [^"]*)?" data-d=/g)||[]).length,30,'empty month contains all dates');
const entries = Array.from({length:4},(_,i)=>({id:'daily:'+i,kind:'daily',date:'2026-11-05',text:'Activity '+i,staff_name:'Staff',source_staff_name:'Staff',employee_id:'1'}));
const busy = calendar([],entries,375);
assert.match(busy.get('calBody').innerHTML,/4 activities/,'busy day has a visible count');
busy.api.openDay('2026-11-05');
for(let i=0;i<4;i++) assert.match(busy.get('drawer').innerHTML,new RegExp('Activity '+i));
console.log('PASS: empty month, activity count and complete date details');
