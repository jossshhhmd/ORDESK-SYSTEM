from pathlib import Path
p=Path('assets/audit_directory_insights.js');s=p.read_bytes().decode('utf-8')
def rep(a,b):
 global s
 n=s.count(a)
 if n!=1: raise Exception(str(n)+' '+a[:100])
 s=s.replace(a,b,1)
rep("    const copy = value => JSON.parse(JSON.stringify(value));", """    const copy = value => JSON.parse(JSON.stringify(value));
    // The same episode sequence used by adir_history_slice; preserve repeated movement events.
    function historyDetails(period, key, view, positions) {
        const raw=$('[data-directory-tenure]')?.dataset.tenureRecords;
        const people=raw?JSON.parse(raw):[], out=[];
        people.forEach(person=>{
            const position=person.position||'Not Assigned';
            if(positions.length&&!positions.includes(position))return;
            const eps=person.episodes||[];
            if(view==='movement'||key!=='ACTIVE'){
                eps.forEach(ep=>{const type=ep.status==='ACTIVE'?'HIRED':ep.status;
                    if(type===key&&ep.date&&ep.date>=period.start&&ep.date<=period.end)out.push({...person,event_date:ep.date});});
            }else if(period.state==='current'){
                if(person.status==='ACTIVE')out.push(person);
            }else{
                let current=null;
                if(!eps.length||!eps[0].date)current='?';
                else for(const ep of eps){if(!ep.date){if(current!==null)current='?';continue;}if(ep.date>period.end)break;current=ep.status;}
                if(current==='ACTIVE')out.push(person);
            }
        });
        return out;
    }
    function showHistoryDetails(period,key,view,positions,expected,label) {
        const rows=historyDetails(period,key,view,positions);
        const dialog=document.createElement('dialog');dialog.setAttribute('aria-label',label);
        dialog.style.cssText='width:min(680px,90vw);max-height:80vh;border:1px solid #dbe5f2;border-radius:10px;padding:20px;color:#243f64;';
        const mismatch=rows.length!==expected;
        dialog.innerHTML=`<h2 style="margin:0 0 8px">${escape(label)}</h2><p>${mismatch?'Employee details could not be matched to the chart count.':escape(String(expected))+(view==='movement'?' events':' employees')}</p>${mismatch?'':`<div style="max-height:55vh;overflow:auto"><table class="cov-values-table"><thead><tr><th>Employee Code</th><th>Employee Name</th><th>Position</th>${view==='movement'||key!=='ACTIVE'?'<th>Event Date</th>':''}</tr></thead><tbody>${rows.map(r=>`<tr><td>${escape(r.employee_code)}</td><td>${escape(r.full_name)}</td><td>${escape(r.position||'Not Assigned')}</td>${view==='movement'||key!=='ACTIVE'?`<td>${escape(r.event_date)}</td>`:''}</tr>`).join('')}</tbody></table></div>`}<button type="button" class="btn btn-light" data-close-detail style="margin-top:16px">Close</button>`;
        document.body.append(dialog);dialog.addEventListener('click',e=>{if(e.target.closest('[data-close-detail]'))dialog.close();});dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.showModal();
    }""")
rep("const tip=svn('title',{});tip.textContent=`${row.full} · ${label(key)}: ${c.text(row,key)}`;\n                        let depth=0;", "const tip=svn('title',{});tip.textContent=`${row.full} · ${label(key)}: ${c.text(row,key)}`;\n                        const hit=!report&&row.v[key]>0?{'data-status-period':row.id,'data-status-key':key,role:'button',tabindex:'0','aria-label':tip.textContent}:{};\n                        let depth=0;")
rep("r:4*grow,fill:col,'data-cov-dot':'true'});dot.append(tip);svg.append(dot);}\n                        else if(v>0){depth=drawBar(svg,state.barStyle,cx-bw/2,cx+bw/2,y(v),y(0),col,{'data-cov-bar':'true'},tip,face);", "r:4*grow,fill:col,'data-cov-dot':'true',...hit});dot.append(tip);svg.append(dot);}\n                        else if(v>0){depth=drawBar(svg,state.barStyle,cx-bw/2,cx+bw/2,y(v),y(0),col,{'data-cov-bar':'true',...hit},tip,face);")
rep("panel.addEventListener('click',event=>{\n            const pickerAction=event.target.closest('[data-pos-action]');if(pickerAction)return positionsChanged", "panel.addEventListener('click',event=>{\n            const hit=event.target.closest('[data-status-period]');if(hit){const row=periodRows().find(r=>r.id===hit.dataset.statusPeriod),key=hit.dataset.statusKey;if(row&&row.v?.[key])showHistoryDetails(row,key,state.view,state.positions,row.v[key],row.full+' · '+label(key));return;}\n            const pickerAction=event.target.closest('[data-pos-action]');if(pickerAction)return positionsChanged")
rep("        buildPositions();syncPeriods=mountPeriods($('[data-status-periods]'", "        panel.addEventListener('keydown',e=>{if((e.key==='Enter'||e.key===' ')&&e.target.matches('[data-status-period]')){e.preventDefault();e.target.dispatchEvent(new MouseEvent('click',{bubbles:true}));}});\n        buildPositions();syncPeriods=mountPeriods($('[data-status-periods]'")
rep("entry.v['s'+index]={n,share,plot,bucket:bucketed?row.i:undefined,", "entry.v['s'+index]={n,share,plot,bucket:bucketed?row.i:undefined,periodId:ids[gi],seriesIndex:row.i,")
rep("const bucket=spec.periodView?cell.bucket:row.i,hit=interactive&&num(cell.n??row.n)>0&&bucket!==undefined?{'data-tenure-bucket':bucket}:{};", "const bucket=spec.periodView?cell.bucket:row.i,hit=interactive&&num(cell.n??row.n)>0?(spec.periodView?{'data-plot-period':cell.periodId,'data-plot-series':cell.seriesIndex,role:'button',tabindex:'0','aria-label':tip.textContent}:bucket!==undefined?{'data-tenure-bucket':bucket}:{}):{};")
rep("const cell=event.target.closest('[data-tenure-cell]');\n            if(cell)", "const plot=event.target.closest('[data-plot-period]');\n            if(plot){const spec=JSON.parse(panel.dataset.tenurePlot),period=spec.keys.find(k=>String(k.period)===plot.dataset.plotPeriod),bucket=+plot.dataset.plotSeries;if(period){state.bucket='';cellSelection={bucket,key:{period:period.period},twoTone:false,label:spec.rows.find(r=>r.i===bucket).full+' · '+period.periodLabel};render();$('[data-tenure-table]',panel).focus();}return;}\n            const cell=event.target.closest('[data-tenure-cell]');\n            if(cell)")
rep("label.matches?.('[role=\"button\"][data-tenure-bucket]')", "label.matches?.('[role=\"button\"][data-tenure-bucket],[role=\"button\"][data-plot-period]')")
rep("else drawTenurePlot(host,spec);\n                const values=", "else drawTenurePlot(host,spec,{interactive:true});\n                const values=")
rep("        const syncPeriods=mountPeriods($('[data-position-periods]',panel),model,()=>state,changed);", """        panel.addEventListener('click',event=>{const hit=event.target.closest('[data-plot-period]');if(!hit)return;const spec=JSON.parse(panel.dataset.positionPlot),row=spec.rows.find(r=>String(r.i)===hit.dataset.plotSeries),period=chosenPeriods(model,state).find(r=>r.id===hit.dataset.plotPeriod);if(row&&period){const n=row.v[period.id]?.n||0;if(n)showHistoryDetails(period,'ACTIVE','headcount',[row.full],n,period.full+' · '+row.full);}});
        panel.addEventListener('keydown',e=>{if((e.key==='Enter'||e.key===' ')&&e.target.matches('[data-plot-period]')){e.preventDefault();e.target.dispatchEvent(new MouseEvent('click',{bubbles:true}));}});
        const syncPeriods=mountPeriods($('[data-position-periods]',panel),model,()=>state,changed);""")
p.write_bytes(s.encode('utf-8'))
p=Path('audit_directory.php');s=p.read_bytes().decode('utf-8');s=s.replace('<!-- patch-v2.733 -->','<!-- patch-v2.733 -->\n<!-- patch-v2.734 -->').replace('assets/audit_directory_insights.js?v=2.733','assets/audit_directory_insights.js?v=2.734');p.write_bytes(s.encode('utf-8'))
