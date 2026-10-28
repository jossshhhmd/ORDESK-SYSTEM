from pathlib import Path
p=Path('assets/audit_directory_insights.js');s=p.read_bytes().decode('utf-8')
def rep(a,b):
 global s
 if s.count(a)!=1: raise Exception(str(s.count(a))+a[:50])
 s=s.replace(a,b,1)
rep("            // Short notes under the chart: what is missing and where to fill it in.","""            if(state.type==='horizontal')$$('.cov-row',box).forEach((node,i)=>$$('.cov-track',node).forEach((track,j)=>{const row=rows[i],key=keys()[j];if(row?.v?.[key]>0){track.dataset.statusPeriod=row.id;track.dataset.statusKey=key;track.setAttribute('role','button');track.setAttribute('tabindex','0');}}));
            // Short notes under the chart: what is missing and where to fill it in.""")
rep("            if(!periods.length){chart.innerHTML=", """            if(state.type==='horizontal')$$('.cov-row',chart).forEach((node,i)=>$$('.cov-track',node).forEach((track,j)=>{if(spec.rows[i]?.v[spec.keys[j].key]?.n>0){track.dataset.tenureCell=String(i);track.dataset.tenureKey=String(j);track.setAttribute('role','button');track.setAttribute('tabindex','0');}}));
            if(!periods.length){chart.innerHTML=""")
rep("            $('[data-cov-type]',panel).value=state.type;", """            if(state.type==='horizontal')$$('.cov-row',host).forEach((node,i)=>$$('.cov-track',node).forEach((track,j)=>{const row=spec.rows[i],key=spec.keys[j];if(row?.v[key.key]?.n>0){track.dataset.plotPeriod=key.period;track.dataset.plotSeries=row.i;track.setAttribute('role','button');track.setAttribute('tabindex','0');}}));
            $('[data-cov-type]',panel).value=state.type;""")
rep("label.matches?.('[role=\"button\"][data-tenure-bucket],[role=\"button\"][data-plot-period]')", "label.matches?.('[role=\"button\"][data-tenure-bucket],[role=\"button\"][data-plot-period],[role=\"button\"][data-tenure-cell]')")
p.write_bytes(s.encode('utf-8'))
