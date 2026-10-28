const state={sort:'longest'};
const byOrder=(a,b)=>((a.days===null)-(b.days===null)||b.days-a.days||a.id-b.id);
const collapse=list=>{const by=new Map();list.forEach(row=>{const item=by.get(row.id);if(!item){by.set(row.id,{...row,period_ids:[row.period_id],period_names:[row.period]});return;}item.period_ids.push(row.period_id);item.period_names.push(row.period);if(row.as_of>item.as_of)Object.assign(item,row,{period_ids:item.period_ids,period_names:item.period_names});});return [...by.values()].map(item=>({...item,periods_text:item.period_names.join(', ')})).sort(byOrder);};
const r=[{id:1,period:'Q3 2026',period_id:'q3',as_of:'2026-09-30',days:21},{id:1,period:'Q4 2026',period_id:'q4',as_of:'2026-10-28',days:49},{id:2,period:'Q3 2026',period_id:'q3',as_of:'2026-09-30',days:40}];
const c=collapse(r);console.log(JSON.stringify(c));
const ok=c.length===2&&c[0].id===1&&c[0].periods_text==='Q3 2026, Q4 2026'&&c[0].days===49&&c[0].period_ids.join()==='q3,q4';console.log(ok?'PASS':'FAIL');
