p='assets/audit_directory_insights.js'
s=open(p,encoding='utf-8').read()
def rep(old,new,count=1):
    global s
    assert s.count(old)==count,(s.count(old),old[:80])
    s=s.replace(old,new)
# 1 columns -> builder
i=s.index("        const columns=[{key:'period',label:'Period'},{key:'as_of'")
j=s.index("\n",i)+1
new="""        // V2.731: one row per employee (latest checked period). Service Period Start only appears when it differs from Date Hired; Type is already part of Position.
        const buildColumns=list=>[{key:'employee_code',label:'Employee Code'},{key:'name',label:'Employee Name'},{key:'position',label:'Position'},{key:'periods_text',label:'Periods'},{key:'as_of',label:'As-of Date'},{key:'date_hired',label:'Date Hired'},...(list.some(row=>row.service_start&&row.service_start!==row.date_hired)?[{key:'service_start',label:'Service Period Start'}]:[]),{key:'end_date',label:'Employment End Date'},{key:'duration',label:'Employment Duration'},{key:'status',label:'Employment Status'}];
"""
s=s[:i]+new+s[j:]
# 2 collapse + sort helper
rep("            let rows=periodRows(true);\n","""            let rows=periodRows(true);
            const byOrder=(a,b)=>state.sort.startsWith('name_')?(a.name.localeCompare(b.name)*(state.sort==='name_desc'?-1:1)||a.id-b.id):((a.days===null)-(b.days===null)||(state.sort==='shortest'?a.days-b.days:b.days-a.days)||a.id-b.id);
            // V2.731: one entry per employee from the latest checked period; the Periods text lists every checked period the person appears in.
            const collapse=list=>{const by=new Map();list.forEach(row=>{const item=by.get(row.id);if(!item){by.set(row.id,{...row,period_ids:[row.period_id],period_names:[row.period]});return;}item.period_ids.push(row.period_id);item.period_names.push(row.period);if(row.as_of>item.as_of)Object.assign(item,row,{period_ids:item.period_ids,period_names:item.period_names});});return [...by.values()].map(item=>({...item,periods_text:item.period_names.join(', ')})).sort(byOrder);};
""")
rep("            rows.sort((a,b)=>state.sort.startsWith('name_')?(a.name.localeCompare(b.name)*(state.sort==='name_desc'?-1:1)||a.id-b.id):((a.days===null)-(b.days===null)||(state.sort==='shortest'?a.days-b.days:b.days-a.days)||a.id-b.id));\n","            rows.sort(byOrder);\n")
# 3 missing / usable per employee
rep("const included=counts.reduce((a,b)=>a+b,0),missing=rows.length-included;","const included=counts.reduce((a,b)=>a+b,0),people=collapse(rows),missing=people.filter(row=>row.days===null).length;")
rep("const usable=everyone.filter(row=>row.days!==null),allUsable=allStatus.filter(row=>row.days!==null);","const usable=people.filter(row=>row.days!==null),allUsable=collapse(allStatus).filter(row=>row.days!==null);")
# 4 remove milestone sets/filters
i=s.index("            const milestoneSets={};");j=s.index("            if(picked>=0)rows=rows.filter(row=>row.bucket===picked);")
s=s[:i]+s[j:]
rep("            if(milestone)rows=rows.filter(row=>milestoneSets[milestone].has(row.id+':'+row.period_id));\n","")
# 5 summary
i=s.index("            const summary=`");j=s.index("\n",i)
s=s[:i]+"            const summary=`${periodCaption(periodModel,state)} · ${people.length} ${people.length===1?'employee':'employees'} · Status: ${statusName(state.status)} · ${positionText()||'All Positions'} · Year hired: ${state.year||'All'}${picked>=0?' · Bucket: '+groups[picked]+' ('+collapse(rows).length+' shown)':''}${state.search?' · Search: '+state.search:''}`;"+s[j:]
# 6 insights block
i=s.index("                const typed=name=>");j=s.index("                insights.hidden=false;")
block="""                const sumDays=usable.reduce((total,row)=>total+row.days,0),count=usable.length+' '+(usable.length===1?'employee':'employees');
                const tile=(title,value,sub)=>`<div class="adir-ti-tile"><span class="adir-ti-label">${title}</span><strong>${value}</strong><span class="adir-ti-sub">${sub}</span></div>`;
                const leftRows=retention(allUsable).map(item=>`<li><span>${item.months} months</span><strong>${item.left} of ${item.total}</strong><em>${rate(item.left,item.total)}</em></li>`).join('');
                // Average / median follow the Status filter; the Left counts use every status (see the note).
                insights.innerHTML=`<div class="adir-ti-strip">${tile('Average tenure',usable.length?dayText(average(usable)):'—',usable.length?escape(sumDays.toLocaleString('en-US')+' days ÷ '+count):'No usable dates')}${tile('Median tenure',usable.length?dayText(median(usable)):'—',usable.length?escape('Middle of '+count):'No usable dates')}`
                    +`<div class="adir-ti-tile"><span class="adir-ti-label">Left within</span><ul class="adir-ti-list">${leftRows}</ul></div></div>`
                    +`<p class="adir-ti-note">Tenure = as-of date − date hired (or end date if the employee left). One row per employee, using the latest checked period. “4 of 6” = 4 left within that time, among 6 employees hired at least that long before the as-of date or who already left. Left = Resigned, AWOL or Terminated; the Left counts include every status.${missing?` ${missing} ${missing===1?'employee is':'employees are'} excluded for missing dates.`:''}</p>`;
"""
s=s[:i]+block+s[j:]
# 7 tools
i=s.index("            tools.innerHTML=`<button");j=s.index("            gapNote.hidden")
s=s[:i]+"            tools.innerHTML=picked>=0?`<button type=\"button\" class=\"adir-tenure-chip\" data-tenure-clear aria-label=\"Clear bucket filter: ${groups[picked]}\">Bucket: ${groups[picked]} <span aria-hidden=\"true\">×</span></button>`:'';\n"+s[j:]
# 8 table
i=s.index("            const total={employee_code:'Total'");j=s.index("            panel.dataset.tenureSettings")
tbl="""            const tableRows=collapse(rows),columns=buildColumns(tableRows);
            const total={employee_code:'Total',name:tableRows.length+(tableRows.length===1?' employee':' employees')};
            snapshot={columns,rows:tableRows.length?[...tableRows,total]:tableRows,display:'total'};
            const cell=(row,c)=>escape(row[c.key]??(c.key==='end_date'&&row.status==='Active'?'—':'Not available'));
            $('[data-tenure-table]',panel).innerHTML=tableRows.length?`<table data-ordesk-table-snapshot="${escape(JSON.stringify(snapshot))}"><thead><tr>${columns.map(c=>`<th scope="col">${c.label}</th>`).join('')}</tr></thead><tbody>${tableRows.map(row=>`<tr>${columns.map(c=>`<td data-label="${c.label}">${cell(row,c)}</td>`).join('')}</tr>`).join('')}</tbody><tfoot><tr><th scope="row" colspan="2">Total</th><td colspan="${columns.length-2}">${escape(total.name)}</td></tr></tfoot></table>`:'<p class="empty">No employees match these filters.</p>';
"""
s=s[:i]+tbl+s[j:]
# 9 milestone var/state/handlers
rep(", pendingFocus='', milestone='';",", pendingFocus='';")
rep("state.positions=[];milestone='';","state.positions=[];")
i=s.index("            const stone=event.target.closest('[data-tenure-milestone]');");j=s.index("        });\n        let timer;")
s=s[:i]+s[j:]
# 10 slice filter
rep("periods.has(String(row.period_id))&&(!groups","(row.period_ids||[row.period_id]).some(id=>periods.has(String(id)))&&(!groups")
rep("rows.length+' employee-period snapshots; full checked scope: '+fullCount","rows.length+(rows.length===1?' employee':' employees')+'; full checked scope: '+fullCount")
open(p,'w',encoding='utf-8',newline='').write(s)
print('patched')
