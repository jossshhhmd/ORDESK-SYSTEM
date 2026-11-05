const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

// Execute the shipped renderers in a bounded DOM harness; no browser or production hooks.
function node() {
    return {innerHTML:'', textContent:'', hidden:true, dataset:{}, isConnected:true,
        classList:{toggle(){},add(){},remove(){}},setAttribute(){},querySelector(){return null;},
        querySelectorAll(){return [];},focus(){},contains(){return false;}};
}
const daily = (id, employee='42') => ({id:'daily:'+id,kind:'daily',date:'2026-11-05',
    text:'H.O 8-5\n<script>alert(1)</script>',staff_name:'Glaiza <assigned>',source_staff_name:'GLAIZA',
    source_sheet:'DAILY SCHEDULE',source_cell:'F101',employee_id:employee});
const inventory = {id:1,ds:'2026-11-05',de:'',names:['Inventory staff'],pn:['Inventory staff'],rn:[],
    aids:['42'],s:'PLANNED',b:'ABCD',bn:'Branch',co:'Company',ty:'R',p:'',rp:''};
function calendar(payload) {
    const elements=new Map();
    const get=id=>{if(!elements.has(id)) elements.set(id,node());return elements.get(id);};
    get('acalCalData').textContent=JSON.stringify({year:2026,today:'2026-11-05',monthStart:11,
        months:['January','February','March','April','May','June','July','August','September','October','November','December'],
        branches:{},pool:['42'],canManage:true,canReportManage:true,canHeadOffice:true,hoKey:'a'.repeat(64),csrf:'<input name="csrf" value="x">',roster:[{id:42,full_name:'Glaiza',employee_code:'A42'}],links:{import:'import'},...payload});
    const listeners={};
    const context={document:{getElementById:get,querySelector:()=>({form:{elements:{namedItem:()=>({})}}}),querySelectorAll:()=>[],activeElement:null,
        addEventListener:(type,fn)=>(listeners[type] ||= []).push(fn),body:{contains:()=>false}},
        window:{innerWidth:1200},location:{search:''},URLSearchParams,console};
    vm.createContext(context);
    const raw=fs.readFileSync('assets/audit_calendar.js','utf8');
    const start=raw.indexOf('(() => {',raw.indexOf('/* V2.644: Calendar tab'));
    const end=raw.indexOf('/* V2.644: "More filters"',start);
    const code=raw.slice(start,end).replace(/    render\(\);\r?\n    const open = data.open \|\| \{\};/,
        '    globalThis.api={st,monthView,weekView,agendaView,yearView,openRow,openDay,openForm,openClose,editDaily,openHeadOffice,render,vis,rail,auditors};\n    const open = data.open || {};');
    vm.runInContext(code,context);
    assert.ok(context.api,'calendar harness attaches to actual renderers');
    return {api:context.api,get,listeners};
}

(async()=>{
    const c=calendar({rows:[inventory],activities:[daily(1),daily(2),daily(3),daily(4,null)]});
    for(const view of ['monthView','weekView','agendaView','yearView']) {
        const html=c.api[view]();
        assert.match(html,/Glaiza|daily/i,view+' includes the daily activity');
        assert.doesNotMatch(html,/<script>/,view+' escapes source text');
        assert.doesNotMatch(html,/undefined/,view+' has valid daily labels/colors');
    }
    assert.match(c.api.monthView(),/\+2 more/);
    assert.match(c.api.monthView(),/1 inventory, 4 daily activities/);
    c.api.openDay('2026-11-05');
    assert.match(c.get('drawer').innerHTML,/daily:4/,'overflow day drawer includes unresolved activity');
    c.api.openRow('daily:1');
    const details=c.get('drawer').innerHTML;
    assert.match(details,/DAILY SCHEDULE/);assert.match(details,/F101/);assert.match(details,/GLAIZA/);
    assert.match(details,/H\.O 8-5\n&lt;script&gt;/,'detail preserves escaped multiline source');
    assert.doesNotMatch(details,/data-edit|data-closereport|data-af-monitor|<form/,'daily has no inventory mutation');
    c.api.openForm({row:'daily:1'});assert.equal(c.get('drawer').innerHTML,details,'daily edit ignored');
    c.api.openClose('daily:1');assert.equal(c.get('drawer').innerHTML,details,'daily close ignored');
    assert.match(details,/data-daily-edit="daily:1"/,'TC sees correction action');
    c.api.editDaily('daily:1');
    assert.match(c.get('drawer').innerHTML,/name="convert_activity"/);
    assert.match(c.get('drawer').innerHTML,/data-daily-fields/);
    assert.match(c.get('adWhen').innerHTML,/2026-11-05/);
    c.api.editDaily('daily:1',true);
    assert.match(c.get('drawer').innerHTML,/name="correction_action" value="EDIT"/,'edit action present');
    assert.match(c.get('drawer').innerHTML,/name="correction_action" value="REMOVE"/,'remove action present');
    assert.match(c.get('drawer').innerHTML,/&lt;script&gt;/,'edit form escapes imported content');
    c.api.openHeadOffice();
    assert.match(c.get('drawer').innerHTML,/name="action" value="create_ho_drawer"/,'HO form stays in drawer');
    assert.match(c.get('drawer').innerHTML,/name="staff_ids\[\]"/,'HO staff selector present');
    assert.doesNotMatch(c.get('drawer').innerHTML,/audit_time_off\.php\?view=ho/,'no standalone form navigation');
    const noTC=calendar({rows:[],activities:[daily(1)],canReportManage:false});noTC.api.openRow('daily:1');
    assert.doesNotMatch(noTC.get('drawer').innerHTML,/data-daily-edit/,'non-TC sees no edit action');

    c.api.openRow('1');assert.match(c.get('drawer').innerHTML,/data-edit="1"/,'numeric inventory detail still editable');
    assert.match(c.get('drawer').innerHTML,/data-af-monitor="1"/,'inventory field monitor remains inventory-only');
    c.api.st.aud.add('42');assert.equal(c.api.vis().length,4,'only mapped staff included');
    c.api.rail();assert.doesNotMatch(c.get('todayList').innerHTML,/H\.O|Glaiza/,'inventory rail ignores daily');
    assert.match(c.get('todayList').innerHTML,/Inventory staff/);
    c.api.auditors();assert.match(c.get('aud').innerHTML,/4 events/,'staff count includes only mapped events');
    const only=calendar({rows:[],activities:[daily(1)],dailyNotice:'Setup <missing>'});only.api.render();
    assert.match(only.get('calBody').innerHTML,/Daily activity|daily activit/i,'daily-only month is not empty');
    assert.match(only.get('calBody').innerHTML,/Setup &lt;missing&gt;/,'notice survives normal inventory render');
    only.api.st.m=12;only.api.render();assert.match(only.get('calBody').innerHTML,/December 1, 0 inventories/);
    const e={key:'Enter',target:{closest:()=>({dataset:{d:'2026-11-05'}})},preventDefault(){}};
    only.listeners.keydown[0](e);assert.match(only.get('drawer').innerHTML,/daily:1/,'keyboard day opens daily');

    const ownNodes=new Map();const get=id=>{if(!ownNodes.has(id))ownNodes.set(id,node());return ownNodes.get(id);};
    get('afConfig').textContent=JSON.stringify({csrf:'fixture',labels:{PLANNED:'Planned'}});
    const mounts=new Map();get('afApp').querySelector=key=>{if(!mounts.has(key))mounts.set(key,node());return mounts.get(key);};
    const own={document:{getElementById:get,querySelector:()=>({form:{elements:{namedItem:()=>({})}}}),querySelectorAll:()=>[],querySelector:()=>null,addEventListener(){}},
        console,Date,URLSearchParams,FormData,AbortController,setTimeout,clearTimeout,fetch:async()=>({ok:true,json:async()=>({ok:true,data:own.payload})})};
    vm.createContext(own);
    let ownCode=fs.readFileSync('assets/audit_field_operations.js','utf8');
    const stop=ownCode.indexOf('    const scan=() =>');assert.ok(stop>0);
    ownCode=ownCode.slice(0,stop)+' globalThis.api={monthView,list,setMonth:d=>{calendarMonth=d;}};\n})();';
    vm.runInContext(ownCode,own);own.api.setMonth(new Date(2026,10,1));
    own.payload={person:{full_name:'Glaiza'},rows:[],activities:[daily(1)],undated:[],dailyNotice:'Setup <missing>'};
    const mine=own.api.monthView(own.payload);
    assert.match(mine,/H\.O 8-5/);assert.match(mine,/F101/);assert.match(mine,/DAILY SCHEDULE/);
    assert.doesNotMatch(mine,/No assignments this month|data-af-open|data-af-update|<script>/);
    assert.match(mine,/Setup &lt;missing&gt;/);
    const unavailable=own.api.monthView({...own.payload,activities:[],rows:[{id:1,date:'2026-11-05',branch_code:'ABCD',activity:'PLANNED'}]});
    assert.match(unavailable,/Setup &lt;missing&gt;/);assert.match(unavailable,/data-af-open="1"/,'missing daily setup leaves inventory usable');
    await own.api.list();assert.match(mounts.get('[data-af-list]').innerHTML,/H\.O 8-5/,'refresh keeps daily');
    own.payload={...own.payload,activities:[],dailyNotice:''};await own.api.list();
    assert.match(mounts.get('[data-af-list]').innerHTML,/No assignments or daily activities this month/,'empty after refresh');
    console.log('PASS scenario 3: coordinator four views/details/overflow/keyboard/scope/metrics and own month/refresh/escaping');
})().catch(error=>{console.error(error);process.exitCode=1;});
