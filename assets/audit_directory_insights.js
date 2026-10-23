/* V2.706: Audit Directory adapters for ORDESK SVG, preferences and report snapshots.
 * V2.707: Employee Status Report draws the PHP history model (Headcount | Movement) with the
 * Charges chart engine geometry and Graph Options (same as Audit Calendar). No numbers are computed here. */
(() => {
    'use strict';
    const statuses = {ACTIVE:'Active', RESIGN:'Resigned', AWOL:'AWOL', TERMINATED:'Terminated', TRANSFER:'Transferred'};
    const $ = (s, root=document) => root.querySelector(s);
    const $$ = (s, root=document) => [...root.querySelectorAll(s)];
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const copy = value => JSON.parse(JSON.stringify(value));
    const account = () => {try {return JSON.parse($('[data-ordesk-report-root]')?.dataset.reportContext || '{}').accountId || 0;} catch (_) {return 0;}};
    const prefKey = name => `ordesk.audit_directory:${account()}:${name}.v2`;
    const load = (name, defaults) => {try {return {...copy(defaults), ...JSON.parse(window.ORDESKPrefs?.getItem(prefKey(name)) || '{}')};} catch (_) {return copy(defaults);}};
    const save = (name, state) => window.ORDESKPrefs?.setItem(prefKey(name), JSON.stringify(state));
    const hex = (value, fallback) => /^#[0-9a-f]{6}$/i.test(value || '') ? value : fallback;
    const ink = value => {
        if(!/^#[0-9a-f]{6}$/i.test(value||''))return '#243f64';
        let rgb=[1,3,5].map(i=>parseInt(value.slice(i,i+2),16));
        const luminance=()=>rgb.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
        while(1.05/(luminance()+.05)<4.5)rgb=rgb.map(v=>Math.floor(v*.9));
        return '#'+rgb.map(v=>v.toString(16).padStart(2,'0')).join('');
    };
    const endFields = {RESIGN:'resignation_date', AWOL:'awol_date', TERMINATED:'termination_date', TRANSFER:'transfer_date'};
    const date = value => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '') || value.startsWith('0000')) return null;
        const d = new Date(value+'T00:00:00Z');
        return Number.isFinite(+d) && d.toISOString().slice(0,10)===value ? d : null;
    };
    const days = (a,b) => Math.round((b-a)/86400000);
    function service(record, asOf, today=asOf) {
        const start=date(record.date_hired), limit=date(asOf), rawEnd=endFields[record.status] ? date(record[endFields[record.status]]) : record.status==='ACTIVE'?limit:null;
        if (!start || !limit || !rawEnd || rawEnd<start || (endFields[record.status] && rawEnd>date(today))) return {days:null, duration:'Not available', bucket:null};
        const end=rawEnd>limit?limit:rawEnd;
        if(end<start) return {days:null, duration:'Not available', bucket:null};
        let months=(end.getUTCFullYear()-start.getUTCFullYear())*12+end.getUTCMonth()-start.getUTCMonth();
        const addMonths = count => {const d=new Date(+start);d.setUTCMonth(d.getUTCMonth()+count);return d;};
        if(addMonths(months)>end) months--;
        const rest=days(addMonths(months),end), years=Math.floor(months/12), remainder=months%12;
        const parts=[[years,'year'],[remainder,'month'],[rest,'day']].filter(([n])=>n).map(([n,s])=>n+' '+s+(n===1?'':'s'));
        return {days:days(start,end),duration:parts.join(', ')||'0 days',bucket:months<6?0:months<12?1:months<24?2:months<60?3:4};
    }
    function csv(filename, columns, rows) {
        const cell=v=>'"'+String(v??'').replace(/^[=+@-]/,"'$&").replace(/"/g,'""')+'"';
        const text='﻿'+[columns.map(c=>c.label),...rows.map(row=>columns.map(c=>row[c.key]))].map(row=>row.map(cell).join(',')).join('\r\n');
        const url=URL.createObjectURL(new Blob([text],{type:'text/csv;charset=utf-8'}));
        const anchor=document.createElement('a');anchor.href=url;anchor.download=filename;anchor.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
    }

    /* ---- Charges chart engine pieces (identical geometry to charges_overview.js / audit_calendar.js) ---- */
    const NS='http://www.w3.org/2000/svg';
    const svn=(t,a)=>{const n=document.createElementNS(NS,t);for(const k in a)n.setAttribute(k,String(a[k]));return n;};
    const shadeHex=(value,f)=>{const m=/^#([0-9a-f]{6})$/i.exec(String(value));if(!m)return value;const n=parseInt(m[1],16);return 'rgb('+[(n>>16)&255,(n>>8)&255,n&255].map(c=>Math.max(0,Math.min(255,Math.round(f>=0?c+(255-c)*f:c*(1+f))))).join(',')+')';};
    const BAR_DEPTHS={flat:0,extruded:8,deep:16,floor:9};
    const CHART_TYPES={bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'};
    const SERIES_COLORS={HIRED:'#1765db',ACTIVE:'#16864a',RESIGN:'#64748b',AWOL:'#b7791f',TERMINATED:'#c63c50',TRANSFER:'#8054cc'};
    function bars3d(svg,style){const depth=BAR_DEPTHS[style]||0;if(!depth)return;const rects=[...svg.querySelectorAll('rect[data-cov-bar]')].filter(r=>+r.getAttribute('height')>.5);if(!rects.length)return;
        let zero=null;svg.querySelectorAll('line').forEach(l=>{if(l.getAttribute('stroke')==='#ccd9eb')zero=l;});
        if(style==='floor'&&zero){const z=+zero.getAttribute('y1'),l=+zero.getAttribute('x1'),r=+zero.getAttribute('x2');svg.insertBefore(svn('polygon',{points:[l,z,l+depth,z-depth,r,z-depth,r-depth,z].join(' '),fill:'#8a97ad',opacity:.13}),rects[0]);}
        rects.forEach(rect=>{const x=+rect.getAttribute('x'),y=+rect.getAttribute('y'),w=+rect.getAttribute('width'),h=+rect.getAttribute('height');if(!(w>0))return;const d=Math.min(depth,w*.5),f=rect.getAttribute('fill');rect.setAttribute('rx','0');
            const side=svn('polygon',{points:[x+w,y,x+w+d,y-d,x+w+d,y+h-d,x+w,y+h].join(' '),fill:shadeHex(f,-.28)}),top=svn('polygon',{points:[x,y,x+d,y-d,x+w+d,y-d,x+w,y].join(' '),fill:shadeHex(f,.28)});side.style.pointerEvents=top.style.pointerEvents='none';rect.after(side,top);
            if(style==='deep'&&zero&&Math.abs(y+h-+zero.getAttribute('y1'))<2)svg.insertBefore(svn('ellipse',{cx:x+w/2+d/2,cy:y+h+d*.3,rx:w*.72+d/2,ry:Math.max(2,d*.45),fill:'#000',opacity:.12}),rect);});}
    // Integer ticks; the top tick is the first nice multiple at or above the highest value (headroom < one step).
    function niceScale(high, percent) {
        if(percent)high=Math.min(100,high);
        if(!(high>0))return {step:1,top:4};
        for(let magnitude=1;;magnitude*=10)for(const base of [1,2,5]){const step=base*magnitude;if(Math.ceil(high/step)<=7)return {step,top:Math.ceil(high/step)*step};}
    }

    /* ---- Employee Status Report ---- */
    const STATUS_VALID={view:['movement','headcount'],period:['monthly','quarterly','yearly'],type:Object.keys(CHART_TYPES),barStyle:Object.keys(BAR_DEPTHS),highlight:['on','off'],axis:['count','percent'],display:['total','percent','both'],labels:['on','off'],order:['cal','desc']};
    const statusDefaults=model=>({view:'movement',period:'monthly',year:model.year,type:'bar',barStyle:'extruded',highlight:'on',axis:'count',display:'total',labels:'on',order:'cal',col:{}});
    function normalizeStatus(model,raw) {
        const defaults=statusDefaults(model),state={...defaults,...(raw||{})};
        Object.entries(STATUS_VALID).forEach(([key,values])=>{if(!values.includes(state[key]))state[key]=defaults[key];});
        state.year=model.years.includes(Number(state.year))?Number(state.year):model.year;
        if(!state.col||typeof state.col!=='object'||Array.isArray(state.col))state.col={};
        return state;
    }
    // One drawing kit for the dashboard and the Download Report stage: same rules, report sizes only.
    function statusKit(model,current) {
        const label=key=>model.labels[key]||key;
        const keys=()=>model.series[current().view];
        const colorOf=key=>hex(current().col[key],SERIES_COLORS[key]);
        const totalOf=row=>row.v?keys().reduce((sum,key)=>sum+row.v[key],0):null;
        function periodRows() {
            const state=current(),source=state.period==='yearly'?model.periods.yearly:(model.periods[state.period][state.year]||[]);
            const rows=source.map(row=>({...row,v:row[state.view]}));
            return state.order==='desc'?[...rows].sort((a,b)=>(totalOf(b)??-1)-(totalOf(a)??-1)):rows;
        }
        function calc(rows) {
            const state=current(),columnTotals={};keys().forEach(key=>columnTotals[key]=rows.reduce((sum,row)=>sum+(row.v?row.v[key]:0),0));
            // Movement %: the Charges share of each status total. Headcount %: share of that period's employees (never summed over periods).
            const share=(row,key)=>{if(!row.v)return null;if(state.view==='headcount'){const total=totalOf(row);return total?100*row.v[key]/total:0;}return columnTotals[key]?100*row.v[key]/columnTotals[key]:0;};
            const val=(row,key)=>row.v?row.v[key]:null;
            const axisPct=state.axis==='percent';
            const plot=(row,key)=>axisPct?share(row,key):val(row,key);
            const pct=(row,key)=>share(row,key).toFixed(1)+'%';
            const text=(row,key)=>row.v?state.display==='percent'?pct(row,key):state.display==='both'?val(row,key)+' · '+pct(row,key):String(val(row,key)):'—';
            const lines=(row,key)=>{if(!row.v||!row.v[key])return[];const t=String(val(row,key)),p=pct(row,key);return state.display==='percent'?[p]:state.display==='both'?(state.labels==='off'?[p]:[t,p]):(state.labels==='off'?[]:[t]);};
            return {share,val,plot,text,lines,axisPct,columnTotals};
        }
        function legend() {
            // Charges overview legend: a coloured dot per series from --cov-year-color.
            return `<div class="cov-legend">${keys().map(key=>`<span class="cov-year-chip" style="--cov-year-color:${colorOf(key)}">${escape(label(key))}</span>`).join('')}</div>`;
        }
        // Dashboard: the Charges 640-unit plot. Report: real pixels of the 16:9 stage at the report minimum font.
        function drawPlot(box,rows,c,geom={}) {
            const state=current(),line=state.type==='line',list=keys(),report=!!geom.report;
            const W=geom.width||640,font=geom.font||12,labelFont=geom.labelFont||11,lane=Math.round(labelFont*1.18),grow=report?font/12:1;
            const left=report?Math.round(font*3.4):56,right=W-(report?Math.round(font*1.2):15),plotH=geom.plotHeight||233;
            const values=rows.flatMap(row=>row.v?list.map(key=>c.plot(row,key)):[]);
            const scale=niceScale(Math.max(0,...values),c.axisPct);
            const build=top=>{
                const bottom=top+plotH,H=bottom+Math.round(font*3.5),slot=(right-left)/Math.max(1,rows.length),x=i=>left+(i+.5)*slot,y=v=>bottom-v/scale.top*(bottom-top);
                const svg=svn('svg',{viewBox:`0 0 ${W} ${H}`,role:'img','aria-label':'Employee Status Report chart',...(report?{width:W,height:H}:{})});
                // Future periods: a light band, never text inside the plot.
                rows.forEach((row,i)=>{if(row.state==='future')svg.append(svn('rect',{x:left+i*slot,y:top,width:slot,height:bottom-top,fill:'#f2f5f9','data-future':'true'}));});
                for(let v=0;v<=scale.top+1e-9;v+=scale.step){svg.append(svn('line',{x1:left,x2:right,y1:y(v),y2:y(v),stroke:v===0?'#ccd9eb':'#edf1f7'}));const t=svn('text',{x:left-8*grow,y:y(v)+font/3,'text-anchor':'end',fill:'#627795','font-size':font});t.textContent=Math.round(v)+(c.axisPct?'%':'');svg.append(t);}
                rows.forEach((row,i)=>{const t=svn('text',{x:x(i),y:bottom+Math.round(font*1.85),'text-anchor':'middle',fill:row.state==='future'?'#9aa8bb':'#244a95','font-size':report?font:rows.length>12?10:12,'font-weight':650});t.textContent=row.label;const tip=svn('title',{});tip.textContent=row.full;t.append(tip);svg.append(t);});
                const labels=[],bars=[],depth=line?0:(BAR_DEPTHS[state.barStyle]||0);
                list.forEach((key,si)=>{
                    const col=colorOf(key);let points=[];
                    const flush=()=>{if(points.length>1)svg.insertBefore(svn('polyline',{points:points.map(p=>p.join(',')).join(' '),fill:'none',stroke:col,'stroke-width':3*grow,'stroke-dasharray':si%3===1?'7 5':si%3===2?'2 4':'none'}),svg.querySelector('[data-cov-dot]')||null);points=[];};
                    rows.forEach((row,i)=>{
                        if(!row.v){if(line)flush();return;}
                        const v=c.plot(row,key),bw=Math.max(2,Math.min(28*grow,(slot*.82/list.length-2*grow)/(depth?1.5:1))),cx=x(i)+(line?0:(si-(list.length-1)/2)*(bw+Math.min(depth,bw*.5)+2*grow));
                        const tip=svn('title',{});tip.textContent=`${row.full} · ${label(key)}: ${c.text(row,key)}`;
                        if(line){points.push([cx,y(v)]);const dot=svn('circle',{cx,cy:y(v),r:4*grow,fill:col,'data-cov-dot':'true'});dot.append(tip);svg.append(dot);}
                        else if(v>0){const rect=svn('rect',{x:cx-bw/2,y:y(v),width:bw,height:y(0)-y(v),rx:3,fill:col,'data-cov-bar':'true'});rect.append(tip);svg.append(rect);bars.push({x1:cx-bw/2,x2:cx+bw/2+Math.min(depth,bw*.5),y1:y(v)-Math.min(depth,bw*.5),y2:y(0),bar:bars.length});}
                        const ln=c.lines(row,key);if(ln.length)labels.push({x:cx,y:y(v)-(line?labelFont:Math.max(Math.round(labelFont*.73),depth+3*grow)),lines:ln,col,bar:!line&&v>0?bars.length-1:-1});
                    });
                    if(line)flush();
                });
                // One label per bar with a value; a label that would touch a neighbour moves up a lane.
                // Bars and their 3D faces are obstacles too (each bar's pitch holds its own 3D face), except the label's own bar.
                const placed=bars.slice();let minY=Infinity;
                labels.sort((a,b)=>a.x-b.x).forEach(item=>{
                    // Bold digits are about 0.565 of the font size wide, plus a small gap so 1 and 1 never read as 11.
                    const width=Math.max(...item.lines.map(t=>t.length))*labelFont*.565+labelFont*.3,height=item.lines.length*lane,shift=width*.6;
                    const area=(dx,ly)=>({x1:item.x+dx-width/2,x2:item.x+dx+width/2,y1:ly-height+2*grow,y2:ly+3*grow});
                    const free=box=>!placed.some(p=>p.bar!==item.bar&&box.x1<p.x2&&box.x2>p.x1&&box.y1<p.y2&&box.y2>p.y1)&&box.x1>=left&&box.x2<=right+8*grow;
                    // Stay on the bar: a small side step first, then one lane up at a time.
                    let pick=null;
                    for(let level=0;level<24&&!pick;level++)for(const dx of [0,shift,-shift]){const box=area(dx,item.y-level*lane);if(free(box)){pick={dx,ly:item.y-level*lane,box};break;}}
                    pick=pick||{dx:0,ly:item.y,box:area(0,item.y)};
                    placed.push(pick.box);minY=Math.min(minY,pick.box.y1);item.ly=pick.ly;item.lx=item.x+pick.dx;
                });
                return {svg,labels,minY};
            };
            const first=report?Math.round(labelFont*2.2):40;
            let out=build(first);
            if(out.minY<4)out=build(first+Math.ceil(4-out.minY));
            out.labels.forEach(item=>{const t=svn('text',{x:item.lx,y:item.ly-(item.lines.length-1)*lane,'text-anchor':'middle',fill:ink(item.col),'font-size':labelFont,'font-weight':650,stroke:'#fff','stroke-width':3*grow,'stroke-linejoin':'round','paint-order':'stroke'});item.lines.forEach((value,k)=>{const span=svn('tspan',{x:item.lx,dy:k?lane:0,'font-size':report?labelFont:k?10:11});span.textContent=value;t.append(span);});t.style.pointerEvents='none';out.svg.append(t);});
            const section=document.createElement('div');section.className='cov-plot-section';section.append(out.svg);box.append(section);
            if(!line)bars3d(out.svg,state.barStyle);
        }
        return {label,keys,colorOf,totalOf,periodRows,calc,legend,drawPlot};
    }
    function initStatus(panel) {
        const model=JSON.parse(panel.dataset.statusModel);
        const defaults=statusDefaults(model);
        let state=normalizeStatus(model,load('status3',defaults)), snapshot={columns:[],rows:[],display:'total'};
        const {label,keys,colorOf,totalOf,periodRows,calc,legend,drawPlot}=statusKit(model,()=>state);
        function drawRows(box,rows,c) {
            const max=Math.max(1,...rows.flatMap(row=>row.v?keys().map(key=>Math.abs(c.plot(row,key))):[]));
            rows.forEach(row=>{const group=document.createElement('div');group.className='cov-row'+(row.state==='future'?' adir-future-row':'');
                group.innerHTML=`<div class="cov-row-heading"><h3 class="cov-name" title="${escape(row.full)}"><span>${escape(row.full)}</span></h3></div>`+keys().map(key=>{const v=row.v?c.plot(row,key):0;return `<div class="cov-series"><span class="cov-series-label">${escape(label(key))}</span><span class="cov-track" title="${escape(row.full+' · '+label(key)+': '+c.text(row,key))}"><i class="cov-fill" style="width:${Math.abs(v)/max*100}%;background:${colorOf(key)}"></i></span><span class="cov-value">${escape(c.text(row,key))}</span></div>`;}).join('');
                box.append(group);});
        }
        // One table builder for the Table chart type, the period values, CSV and the Excel snapshot.
        function buildTable(rows,c) {
            const headcount=state.view==='headcount',list=keys();
            const columns=[{key:'label',label:'Period'},...list.map(key=>({key,label:label(key),numeric:true,...(state.display!=='total'?{percentKey:key+'Pct'}:{})})),{key:'total',label:headcount?'Total employees':'Total movements',numeric:true},...(headcount?[{key:'nodate',label:'No date',numeric:true}]:[])];
            const cell=(row,key)=>{if(!row.v)return '—';const n=row.v[key],p=c.share(row,key);return state.display==='percent'?p.toFixed(1)+'%':state.display==='both'?n+' · '+p.toFixed(1)+'%':String(n);};
            const out=row=>{const o={label:row.full,total:totalOf(row)};list.forEach(key=>{o[key]=row.v?row.v[key]:null;o[key+'Pct']=row.v?c.share(row,key):null;});if(headcount)o.nodate=row.v?row.nodate:null;return o;};
            const calendar=state.order==='desc'?[...rows].sort((a,b)=>a.start<b.start?-1:1):rows;
            let footer=null;
            if(headcount){const last=[...calendar].reverse().find(row=>row.v);if(last)footer={...out(last),label:'Latest period · '+last.full,_row:last};}
            else{const dated=rows.filter(row=>row.v);if(dated.length){footer={label:'Total',total:0};list.forEach(key=>{footer[key]=dated.reduce((sum,row)=>sum+row.v[key],0);footer[key+'Pct']=c.columnTotals[key]?100:0;footer.total+=footer[key];});}}
            const head=columns.map(col=>`<th scope="col"${col.key==='total'?' class="ordesk-table-total"':''}>${escape(col.label)}</th>`).join('');
            const body=rows.map(row=>{const vs=list.map(key=>row.v?row.v[key]:null),top=Math.max(...vs.map(v=>v??-1)),low=Math.min(...vs.map(v=>v??Infinity));
                return `<tr${row.state==='future'?' class="adir-future-row"':''}><th scope="row">${escape(row.full)}</th>${list.map((key,i)=>`<td${state.highlight!=='off'&&row.v&&top>0&&top>low&&vs[i]===top?' class="cov-hi"':''}>${escape(cell(row,key))}</td>`).join('')}<td class="ordesk-table-total">${row.v?totalOf(row):'—'}</td>${headcount?`<td>${row.v?row.nodate:'—'}</td>`:''}</tr>`;}).join('');
            const foot=footer?`<tfoot><tr><th scope="row">${escape(footer.label)}</th>${list.map(key=>`<td>${escape(headcount?cell(footer._row,key):state.display==='percent'?'100.0%':state.display==='both'?footer[key]+' · 100.0%':String(footer[key]))}</td>`).join('')}<td class="ordesk-table-total">${footer.total}</td>${headcount?`<td>${footer.nodate}</td>`:''}</tr></tfoot>`:'';
            const snapRows=rows.map(out);if(footer){const f={...footer};delete f._row;snapRows.push(f);}
            if(!headcount&&Object.values(model.undated).some(Boolean)){const u={label:'No date recorded (not in any period)',total:0};list.forEach(key=>{u[key]=model.undated[key]||0;u[key+'Pct']=null;u.total+=u[key];});snapRows.push(u);}
            snapshot={columns,rows:snapRows,display:state.display};
            const table=document.createElement('table');table.className='cov-values-table cov-year-table ordesk-totals-table';
            table.innerHTML=`<thead><tr>${head}</tr></thead><tbody>${body}</tbody>${foot}`;
            table.dataset.ordeskTableSnapshot=JSON.stringify(snapshot);
            const wrap=document.createElement('div');wrap.className='cov-values-scroll';wrap.tabIndex=0;wrap.setAttribute('role','region');wrap.setAttribute('aria-label','Employee Status Report values');wrap.append(table);
            return wrap;
        }
        function undatedText() {
            const parts=keys().map(key=>[key,state.view==='movement'?model.undated[key]:0]).filter(([,n])=>n>0).map(([key,n])=>label(key)+' '+n);
            return parts.join(' · ');
        }
        const sel=(k,l,o)=>`<label class="cov-type-label" data-gk-host="${k}">${l}<select data-gk="${k}" aria-label="${l}">${o.map(([x,y])=>`<option value="${x}"${String(state[k])===x?' selected':''}>${y}</option>`).join('')}</select></label>`;
        const sw=(k,l,o)=>`<div class="cov-label-controls" data-gk-host="${k}"><span>${l}</span><div role="group" aria-label="${l}">${o.map(([x,y])=>`<button type="button" data-gk="${k}" data-gv="${x}" aria-pressed="${String(state[k])===x}">${y}</button>`).join('')}</div></div>`;
        function options() {
            $('[data-go]',panel).innerHTML=sel('type','Chart Type',Object.entries(CHART_TYPES))
                +sel('barStyle','Bar style',[['extruded','Extruded 3D'],['deep','Deep block 3D'],['floor','Floor grid 3D'],['flat','Flat']])
                +sw('highlight','Highlight highest',[['on','ON'],['off','OFF']])
                +sw('axis','Side axis',[['count','Count'],['percent','%']])
                +sw('display','Display',[['total','Total'],['percent','%'],['both','Total + %']])
                +sw('labels','Value labels',[['on','ON'],['off','OFF']])
                +sw('order','Order',[['cal','Calendar'],['desc','Highest total first']])
                +`<div class="adir-color-list" data-gk-host="col"><span>Colors</span>${keys().map(key=>`<label><input type="color" data-gcol="${key}" value="${colorOf(key)}" aria-label="${escape(label(key))} color">${escape(label(key))}</label>`).join('')}</div>`;
            const hide=(k,h)=>{const host=$(`[data-go] [data-gk-host="${k}"]`,panel);if(host)host.hidden=h;};
            hide('barStyle',state.type!=='bar');hide('highlight',state.type!=='table');hide('axis',!['bar','line'].includes(state.type));hide('labels',!['bar','line'].includes(state.type));
            const tool=(k,l,o)=>`<div class="adir-tool"><span>${l}</span><div class="adir-switch" role="group" aria-label="${l}">${o.map(([x,y])=>`<button type="button" data-st="${k}" data-sv="${x}" aria-pressed="${state[k]===x}">${y}</button>`).join('')}</div></div>`;
            $('[data-status-toolbar]',panel).innerHTML=tool('view','View',[['movement','Movement'],['headcount','Headcount']])+tool('period','Period',[['monthly','Monthly'],['quarterly','Quarterly'],['yearly','Yearly']])
                +(state.period==='yearly'?'':`<label class="adir-tool"><span>Year</span><select data-st-year aria-label="Year">${[...model.years].reverse().map(y=>`<option value="${y}"${y===state.year?' selected':''}>${y}</option>`).join('')}</select></label>`);
        }
        function render() {
            const rows=periodRows(),c=calc(rows),box=$('[data-status-chart]',panel),values=$('[data-status-values]',panel);
            const periodName={monthly:'Monthly',quarterly:'Quarterly',yearly:'Yearly'}[state.period];
            $('[data-status-summary]',panel).textContent=(state.view==='movement'?'Movement':'Headcount')+' · '+periodName+(state.period==='yearly'?' · '+model.years[0]+'–'+model.years.at(-1):' · '+state.year);
            $('[data-status-definition]',panel).textContent=state.view==='movement'
                ?'Movement: employees hired and employees who left (Resigned, AWOL, Terminated, Transferred), counted in the period of the recorded date.'
                :'Headcount: employees by status at the end of each period. Period totals are not added together; the current period shows today and matches the cards above.';
            box.replaceChildren();values.replaceChildren();
            const hasData=rows.some(row=>row.v&&keys().some(key=>row.v[key]>0));
            if(state.type==='table'){box.append(buildTable(rows,c));}
            else{
                box.insertAdjacentHTML('beforeend',legend());
                if(!hasData)box.insertAdjacentHTML('beforeend','<p class="cov-empty">No dated records for these periods.</p>');
                else if(state.type==='horizontal')drawRows(box,rows,c);else drawPlot(box,rows,c);
                const details=document.createElement('details');details.className='cov-period-values';
                details.innerHTML=`<summary><span class="cov-values-chevron" aria-hidden="true">›</span><strong>Period values</strong><span class="cov-period-count">(${rows.length} periods)</span></summary>`;
                const body=document.createElement('div');body.className='cov-values-body';body.append(buildTable(rows,c));details.append(body);values.append(details);
            }
            // Short notes under the chart: what is missing and where to fill it in.
            const notes=[],missing=model.missing.hire+model.missing.exit+model.missing.return;
            const undated=undatedText();
            if(state.view==='movement'&&undated)notes.push('No date recorded (not counted in any period): '+undated+'.');
            if(state.view==='headcount'&&rows.some(row=>row.v&&row.nodate))notes.push('Past periods count employees with recorded dates only; the No date column shows employees who could not be placed.');
            if(rows.some(row=>row.state==='future')&&(hasData||state.type==='table'))notes.push('Grey periods are still in the future.');
            if(!model.ledger)notes.push('Status changes before this update were not recorded with a date; history uses the saved employment dates.');
            const note=$('[data-status-availability]',panel);
            note.hidden=!notes.length;
            note.innerHTML=escape(notes.join(' '))+(missing?` <a href="${escape(panel.dataset.backfillUrl)}">Fill in missing dates (${missing})</a>`:'');
            panel.dataset.recordDisplay=state.display;
            panel.dataset.statusSettings=JSON.stringify(state);
        }
        const changed=()=>{save('status3',state);options();render();};
        panel.addEventListener('click',event=>{
            const option=event.target.closest('[data-gv]');if(option){state[option.dataset.gk]=option.dataset.gv;return changed();}
            const tool=event.target.closest('[data-st]');if(tool){state[tool.dataset.st]=tool.dataset.sv;return changed();}
            if(event.target.closest('[data-status-reset]')){state=copy(defaults);return changed();}
            if(event.target.closest('[data-status-done]')){const menu=event.target.closest('details');menu.open=false;$('summary',menu).focus();return;}
            if(event.target.closest('[data-status-download]')){
                const cols=[...snapshot.columns,...(state.display==='total'?keys().map(key=>({key:key+'Pct',label:label(key)+' (%)'})):[]),{key:'scope',label:'Report Scope'}];
                csv('Employee_Status_Report.csv',cols,snapshot.rows.map(row=>({...row,...Object.fromEntries(keys().map(key=>[key+'Pct',row[key+'Pct']==null?'':Number(row[key+'Pct']).toFixed(1)])),scope:$('[data-status-summary]',panel).textContent})));
            }
        });
        panel.addEventListener('change',event=>{
            const input=event.target;
            if(input.matches('select[data-gk]')){state[input.dataset.gk]=input.value;return changed();}
            if(input.matches('[data-st-year]')){state.year=Number(input.value);return changed();}
            if(input.matches('[data-gcol]')){state.col[input.dataset.gcol]=input.value;save('status3',state);render();}
        });
        panel.addEventListener('input',event=>{if(event.target.matches('[data-gcol]')){state.col[event.target.dataset.gcol]=event.target.value;render();}});
        options();render();
    }

    /* ---- KPI cards: Charges markup; colors use the Graph Options style ---- */
    function initKpis() {
        const panel=$('.directory-kpis');if(!panel)return;
        const ids=['ALL','ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER'];
        // ORDESK Default = the Charges card tints from assets/dashboard_kpi.css.
        const presets={default:['#1764d2','#16884c','#5d7493','#d39200','#d43e49','#7745c8'],evergreen:['#164f3b','#146c43','#337c67','#6b8e47','#8b5e47','#446b77'],soft:['#456b96','#42795e','#7a6e91','#9b772e','#a05561','#6660a0']};
        let state=load('kpis',{preset:'default',colors:{}});
        if(!presets[state.preset])state.preset='default';
        if(Array.isArray(state.colors))state.colors=Object.fromEntries(ids.map((id,i)=>[id,state.colors[i]]).filter(([,c])=>/^#[0-9a-f]{6}$/i.test(c||'')&&state.preset!=='default'));
        if(!state.colors||typeof state.colors!=='object')state.colors={};
        const colorOf=(id,i)=>hex(state.colors[id],presets[state.preset][i]);
        const render=()=>{
            ids.forEach((id,i)=>{
                const card=$(`[data-kpi-card="${id}"]`,panel),color=colorOf(id,i);
                const custom=state.preset!=='default'||state.colors[id];
                ['--kpi-card-tint','--kpi-icon-tint','--kpi-icon-color'].forEach(name=>card.style.removeProperty(name));
                if(custom){card.style.setProperty('--kpi-card-tint',color+'12');card.style.setProperty('--kpi-icon-tint',color+'26');card.style.setProperty('--kpi-icon-color',ink(color));}
                $(`[data-kpi-color="${id}"]`,panel).value=color;
            });
            $('[data-kpi-preset]',panel).value=state.preset;
        };
        panel.addEventListener('input',event=>{if(event.target.matches('[data-kpi-color]')){state.colors[event.target.dataset.kpiColor]=event.target.value;render();save('kpis',state);}});
        panel.addEventListener('change',event=>{if(event.target.matches('[data-kpi-preset]')){state={preset:event.target.value,colors:{}};render();save('kpis',state);}});
        panel.addEventListener('click',event=>{
            if(event.target.closest('[data-kpi-reset]')){state={preset:'default',colors:{}};render();save('kpis',state);}
            if(event.target.closest('[data-kpi-done]')){const menu=event.target.closest('details');menu.open=false;$('summary',menu).focus();}
        });
        render();
    }
    function initTenure(panel) {
        const records=JSON.parse(panel.dataset.tenureRecords), today=panel.dataset.today;
        const defaults={status:'ALL',sort:'longest',asOf:today,position:'',year:'',search:''};
        let state=load('tenure',defaults), snapshot;
        Object.keys(defaults).forEach(key=>{if(typeof state[key]!=='string')state[key]=defaults[key];});
        if(!['longest','shortest','name_asc','name_desc'].includes(state.sort))state.sort=defaults.sort;
        if(!date(state.asOf)||state.asOf>today)state.asOf=today;
        const groups=['Under 6 months','6–12 months','1–2 years','2–5 years','5+ years'];
        const columns=[{key:'employee_code',label:'Employee Code'},{key:'name',label:'Employee Name'},{key:'position',label:'Position'},{key:'date_hired',label:'Date Hired'},{key:'end_date',label:'Employment End Date'},{key:'duration',label:'Employment Duration'},{key:'status',label:'Employment Status'}];
        const render=()=>{
            if(!date(state.asOf)||state.asOf>today) {
                $('[data-tenure-summary]',panel).textContent='Choose a valid as-of date on or before '+today+'.';
                $('[data-tenure-chart]',panel).replaceChildren();$('[data-tenure-table]',panel).innerHTML='<p class="empty">Choose a valid as-of date.</p>';
                $('[data-tenure-download]',panel).disabled=true;return;
            }
            $('[data-tenure-download]',panel).disabled=false;
            const counts=groups.map(()=>0);
            let rows=records.filter(r=>(state.status==='ALL'||r.status===state.status)&&(!state.position||(r.position||'Not Assigned')===state.position)&&(!state.year||(r.date_hired||'').slice(0,4)===state.year)&&(!date(r.date_hired)||r.date_hired<=state.asOf)&&(!state.search||(r.full_name+' '+r.employee_code).toLocaleLowerCase().includes(state.search.trim().toLocaleLowerCase()))).map(r=>({id:r.id,employee_code:r.employee_code,name:r.full_name,position:r.position||'Not Assigned',date_hired:date(r.date_hired)?r.date_hired:null,end_date:date(r[endFields[r.status]])?r[endFields[r.status]]:null,status:statuses[r.status]||r.status,...service(r,state.asOf,today)}));
            rows.sort((a,b)=>state.sort.startsWith('name_')?(a.name.localeCompare(b.name)*(state.sort==='name_desc'?-1:1)||a.id-b.id):((a.days===null)-(b.days===null)||(state.sort==='shortest'?a.days-b.days:b.days-a.days)||a.id-b.id));
            rows.forEach(row=>{if(row.bucket!==null)counts[row.bucket]++;});
            const included=counts.reduce((a,b)=>a+b,0),missing=rows.length-included,max=Math.max(1,...counts);
            const summary=`Tenure as of ${state.asOf} · ${rows.length} employees · ${included} included · ${missing} missing / invalid dates · Current status: ${state.status==='ALL'?'All Employees':statuses[state.status]} · ${state.position||'All Positions'} · Hire Year: ${state.year||'All'}${state.search?' · Search: '+state.search:''}`;
            $('[data-tenure-summary]',panel).textContent=summary;
            $('[data-tenure-chart]',panel).innerHTML=groups.map((label,i)=>`<div class="adir-tenure-bar"><span>${label}</span><div><i style="width:${counts[i]/max*100}%"></i></div><strong>${counts[i]}</strong></div>`).join('');
            snapshot={columns,rows,display:'total'};
            $('[data-tenure-table]',panel).innerHTML=rows.length?`<table data-ordesk-table-snapshot="${escape(JSON.stringify(snapshot))}"><thead><tr>${columns.map(c=>`<th scope="col">${c.label}</th>`).join('')}</tr></thead><tbody>${rows.map(row=>`<tr>${columns.map(c=>`<td data-label="${c.label}">${escape(row[c.key]??(c.key==='end_date'&&row.status==='Active'?'—':'Not available'))}</td>`).join('')}</tr>`).join('')}</tbody></table>`:'<p class="empty">No employees match these filters.</p>';
            panel.dataset.tenureSettings=JSON.stringify(state);
        };
        $$('[data-tenure-setting]',panel).forEach(input=>{input.value=state[input.dataset.tenureSetting];if(input.tagName==='SELECT'&&input.selectedIndex<0){state[input.dataset.tenureSetting]=defaults[input.dataset.tenureSetting];input.value=state[input.dataset.tenureSetting];}});
        let timer;
        panel.addEventListener('input',event=>{const key=event.target.dataset.tenureSetting;if(!key)return;state[key]=event.target.value;clearTimeout(timer);timer=setTimeout(()=>{render();if(date(state.asOf)&&state.asOf<=today)save('tenure',state);},key==='search'?300:0);});
        $('[data-tenure-download]',panel).addEventListener('click',()=>{if(!date(state.asOf)||state.asOf>today)return;csv('Employment_Duration.csv',[...columns,{key:'as_of',label:'As-of Date'},{key:'scope',label:'Filters'}],snapshot.rows.map(row=>({...row,as_of:state.asOf,scope:$('[data-tenure-summary]',panel).textContent})));});render();
    }
    function initDirectory() {
        let request, timer, generation=0;
        $('[data-directory-menu]')?.addEventListener('click',event=>{
            const open=document.body.classList.toggle('adir-navigation-open');
            event.currentTarget.setAttribute('aria-expanded',String(open));event.currentTarget.textContent=open?'Close Menu':'Menu';
        });
        const scheduleSearch=event=>{
            if(!event.target.closest('[data-directory-search-form]')||event.target.name!=='q')return;
            clearTimeout(timer);request?.abort();generation++;
            if(event.isComposing)return;
            const form=event.target.form;timer=setTimeout(()=>refresh(form),300);
        };
        document.addEventListener('input',scheduleSearch);
        document.addEventListener('compositionend',scheduleSearch);
        document.addEventListener('change',event=>{if(event.target.closest('[data-directory-search-form]')&&event.target.name!=='q'){clearTimeout(timer);refresh(event.target.form);}});
        document.addEventListener('click',event=>{if(event.target.closest('[data-directory-clear]')){const form=event.target.closest('form');form.elements.q.value='';clearTimeout(timer);refresh(form);}});
        async function refresh(form) {
            if(!form || form.querySelector('input:invalid'))return;
            const url=new URL('audit_directory.php',location.href);url.search=new URLSearchParams(new FormData(form));url.searchParams.set('page','1');
            request?.abort();request=new AbortController();const seq=++generation,input=document.activeElement,focused=input?.name,caret=input?.selectionStart;
            const list=$('.directory-list');list.setAttribute('aria-busy','true');
            let note=$('[data-directory-state]',list);if(!note){note=document.createElement('p');note.dataset.directoryState='';note.setAttribute('role','status');list.prepend(note);}note.textContent='Loading employees…';
            try {
                const response=await fetch(url,{credentials:'same-origin',signal:request.signal});const doc=new DOMParser().parseFromString(await response.text(),'text/html');const fresh=$('.directory-list',doc);
                if(!response.ok||!fresh)throw new Error('Unable to load employees. Reload or try again.');
                if(seq!==generation)return;
                list.replaceWith(fresh);history.replaceState({},'',url);
                const control=focused?$(`[name="${CSS.escape(focused)}"]`,fresh):null;
                if(control){control.focus({preventScroll:true});if(caret!==null&&control.setSelectionRange&&control.type==='text')control.setSelectionRange(caret,caret);}
                const state=document.createElement('p');state.dataset.directoryState='';state.setAttribute('role','status');state.textContent=$('.section-title .meta',fresh)?.textContent||'Employees loaded.';fresh.prepend(state);
            } catch(error) {if(error.name!=='AbortError'&&seq===generation)note.textContent=error.message;} finally {if(seq===generation)$('.directory-list')?.removeAttribute('aria-busy');}
        }
        const drawer=$('[data-profile-drawer]');if(!drawer)return;
        let trigger,profileRequest;
        document.addEventListener('click',async event=>{
            const link=event.target.closest('[data-profile-open]');if(!link||event.ctrlKey||event.metaKey)return;
            event.preventDefault();trigger=link;profileRequest?.abort();profileRequest=new AbortController();
            $('[data-profile-content]',drawer).innerHTML='<p role="status">Loading employee profile…</p>';if(!drawer.open){document.body.classList.add('adir-profile-open');drawer.showModal();}
            try {
                const response=await fetch(link.href,{credentials:'same-origin',signal:profileRequest.signal});const doc=new DOMParser().parseFromString(await response.text(),'text/html');const article=$('.directory-details',doc);
                if(!response.ok||!article)throw new Error('Unable to load this profile. Reload and try again.');
                $('[data-profile-content]',drawer).replaceChildren(article);
            } catch(error) {if(error.name!=='AbortError')$('[data-profile-content]',drawer).textContent=error.message;}
        });
        $('[data-profile-close]',drawer).addEventListener('click',()=>drawer.close());
        drawer.addEventListener('close',()=>{document.body.classList.remove('adir-profile-open');profileRequest?.abort();trigger?.focus();});
        drawer.addEventListener('click',event=>{if(event.target===drawer&&event.clientX<drawer.getBoundingClientRect().left)drawer.close();});
    }
    function initOptions() {
        // Charges (charges_overview.js) docks and closes every .cov-options menu; only one stays open.
        $$('[data-cov-options-ui]').forEach(options=>options.addEventListener('toggle',()=>{
            if(!options.open)return;
            $$('[data-cov-options-ui][open]').filter(other=>other!==options).forEach(other=>other.open=false);
            requestAnimationFrame(()=>window.dispatchEvent(new Event('resize')));
        }));
        document.addEventListener('keydown',event=>{if(event.key==='Escape')$$('[data-cov-options-ui][open]').forEach(options=>{options.open=false;$(':scope > summary',options)?.focus();});});
    }
    // Pure data contract is exposed for scoped regression checks and the installed report adapter.
    // The status chart is a Charges .cov-plot-section, so the shared report stage fits it without a Directory step.
    // Download Report: the copied status card redraws its plot with the same kit at the stage's real size and minimum font.
    window.ORDESKAuditDirectory={service,niceScale,fitReport(card) {
        const panel=card.matches?.('[data-directory-status]')?card:card.querySelector('[data-directory-status]');
        const section=panel?.querySelector('.cov-plot-section');if(!section)return;
        const model=JSON.parse(panel.dataset.statusModel),state=normalizeStatus(model,JSON.parse(panel.dataset.statusSettings||'{}'));
        if(!['bar','line'].includes(state.type))return;
        const kit=statusKit(model,()=>state),rows=kit.periodRows(),host=section.parentElement,width=Math.floor(host.getBoundingClientRect().width);
        if(width<200)return;
        // Use the height the grid row really offers (the period values table sets it), never more than the stage.
        const legend=host.querySelector('.cov-legend'),room=host.getBoundingClientRect().height-(legend?legend.getBoundingClientRect().height+12:0)-20*3.5-20*2.2-56;
        const fresh=document.createElement('div');
        kit.drawPlot(fresh,rows,kit.calc(rows),{report:true,width,font:20,labelFont:20,plotHeight:Math.round(Math.max(300,Math.min(620,room)))});
        section.replaceWith(fresh.firstElementChild);
    }};
    initKpis();const status=$('[data-directory-status]');if(status)initStatus(status);
    const tenure=$('[data-directory-tenure]');if(tenure)initTenure(tenure);
    initDirectory();initOptions();
})();
