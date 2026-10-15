// V2.548: Audit template bundled with the primary exporter to avoid silent dependency fallback.
(function () {
    'use strict';
    const moneyReal = new Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'});
    // V2.619: a panel with Peso sign OFF exports without the sign (pesoOn is set around each panel render).
    let pesoOn = true;
    const money = {format: amount => pesoOn ? moneyReal.format(amount) : moneyReal.format(amount).replace('₱', '')};
    // V2.634: peso OFF writes amounts in full (no K / M).
    const compactNumber = (number, metric) => metric === 'amount' && !pesoOn ? new Intl.NumberFormat('en-PH', {maximumFractionDigits: 0}).format(Math.round(number)) : new Intl.NumberFormat('en-PH', {notation: 'compact', maximumFractionDigits: 1}).format(number);
    function withPeso(setting, render) { const previous = pesoOn; pesoOn = !setting || setting.peso !== 'off'; try { return render(); } finally { pesoOn = previous; } }
    const count = new Intl.NumberFormat('en-PH', {maximumFractionDigits:0});
    const colors = ['#4c80df', '#eb8a2f', '#169a9a', '#8054cc', '#ac7623'];
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const value = (row, year) => row.years?.[year.id] || {amount:0, records:0};
    const moduleOf = root => { try { return JSON.parse(root?.dataset?.reportContext || '{}').module || ''; } catch (_) { return ''; } };
    // V2.656: the Adjustment Audit Report uses the panels of the page itself as its manifest sources (the other tabs are copied from the live dashboard).
    const sources = root => moduleOf(root) === 'adjustment'
        ? [...root.querySelectorAll('[data-report-section-id]')].filter(panel => !panel.hidden && !panel.classList.contains('dash-widget-hidden') && getComputedStyle(panel).display !== 'none')
        : [...root.querySelectorAll('[data-audit-part]')];
    // Availability comes from the report context, not an optional script or node count.
    const eligible = root => {
        if (!root) return false;
        try {
            const context = JSON.parse(root.dataset.reportContext || '{}');
            return context.module === 'adjustment' || (context.module === 'charges' && context.workspace === 'overview');
        } catch (_) { return false; }
    };

    const copy = object => JSON.parse(JSON.stringify(object));
    // V2.649: the KPI Peso toggle on the dashboard (live attribute first, then its saved value). Read every time the report is built.
    let kpiPesoLive = null;
    function readKpiPeso(root) {
        const live = root?.querySelector('[data-kpi-peso]')?.getAttribute('data-kpi-peso');
        if (live === 'on' || live === 'off') return live;
        try { return localStorage.getItem('ordesk.kpiPeso.v1') === 'off' ? 'off' : 'on'; } catch (_) { return 'on'; }
    }
    const chartKeys = ['trend','category','business','summary','branch','area'];
    const chartTitles = {trend:'Charges Trend',category:'Category Breakdown',business:'SW / Ocampos Breakdown',summary:'Charges Summary',branch:'Branch / Section Performance',area:'Area / H.O Performance'};
    function overviewSettings(root) {
        const context=JSON.parse(root.dataset.reportContext);
        const selectedPeriod=context.filters.find(item=>item.label==='Trend Period')?.value;
        const period=selectedPeriod==='quarterly'?'quarterly':'monthly';
        const selectedMode=context.filters.find(item=>item.label==='Trend Series')?.value;
        const result={};
        const kpiPeso=readKpiPeso(root);kpiPesoLive=kpiPeso;
        const ids={category:'categories',business:'business-groups',summary:'detail-summary',branch:'branches',area:'areas'};
        chartKeys.forEach(key=>{
            const match=key==='trend'?'[data-cov-id^="summary-"]':'[data-cov-id="'+ids[key]+'"]';
            const chart=root.querySelector(match),panel=chart?.closest('section');
            const id=key==='trend'?(chart?.dataset.covId||(selectedMode==='employee'?'summary-employee':'summary-total')):ids[key];
            const tab=['summary','branch'].includes(key)?'Trends':key==='area'?'Branch & Company':'Overview';
            const setting={axis:'amount',valueLabels:'on',type:key==='category'?'gauge':'bar',barStyle:'extruded',donutStyle:'tilt',topN:'default',rowMode:'total',highlight:'on',peso:kpiPeso,metric:'amount',display:'total',sort:'default',period,periodScope:'all',
                trendData:selectedMode==='employee'?'employee':'total',colors:{positive:'#4c80df',negative:'#c65054',records:'#8054cc'},yearColors:{},categoryColors:{},source:'Report default'};
            const prepared=JSON.parse(root.querySelector('[data-audit-part="'+key+'"]')?.dataset.auditModel||'{}').graphChoices;
            if(prepared){setting.period=prepared.defaultPeriod;setting.trendData=prepared.defaultData;}
            // Current DOM wins. Absent charts read their saved tab controls, never report overrides.
            try {
                const saved=JSON.parse(localStorage.getItem('ordesk.charges.visual.v519:'+(context.accountId||0)+':overview-'+id)||'{}');
                const types=key==='category'?['gauge','bar','horizontal','line','table']:['bar','horizontal','line','table'];
                const allowed={rowMode:['total','every'],barStyle:['extruded','deep','floor','flat'],donutStyle:['tilt','face','deep','flat'],topN:['default','10','20','50','all'],highlight:['on','off'],peso:['on','off'],axis:['amount','percent'],valueLabels:['on','off'],type:types,metric:['amount','records','both'],display:['total','percent','both'],sort:['default','descending','ascending'],period:['monthly','quarterly'],trendData:['total','employee']};
                Object.entries(allowed).forEach(([name,choices])=>{if(choices.includes(saved[name]))setting[name]=saved[name];});
                if(typeof saved.periodScope==='string')setting.periodScope=saved.periodScope;
                ['colors','yearColors','categoryColors'].forEach(map=>Object.entries(saved[map]||{}).forEach(([name,color])=>{if(/^#[0-9a-f]{6}$/i.test(color))setting[map][name]=color;}));
                if(Object.keys(saved).length)setting.source='Saved '+tab+' settings';
            } catch (_) { /* Valid defaults remain available if storage is unavailable. */ }
            if(panel) {
                Object.assign(setting,{highlight:panel.dataset.covHiMode||'on',axis:panel.dataset.covAxisMode||setting.axis,peso:panel.dataset.covPeso||setting.peso,valueLabels:panel.dataset.covValueLabels||setting.valueLabels,type:panel.dataset.covType||setting.type,metric:panel.dataset.chargesMetric||'amount',display:panel.dataset.chargesDisplay||'total',sort:panel.dataset.dashboardSortOrder||'default',source:context.workspace==='overview'?'Overview':'Current tab'});
                // V2.648: Bar style, Donut style and Top N follow the live dashboard card.
                const pick=(selector,list,fallback)=>{const found=panel.querySelector(selector)?.value;return list.includes(found)?found:fallback;};
                setting.barStyle=pick('[data-cov-bar-style]',['extruded','deep','floor','flat'],setting.barStyle);
                setting.donutStyle=pick('[data-cov-donut-style]',['tilt','face','deep','flat'],setting.donutStyle);
                setting.topN=pick('[data-cov-topn]',['default','10','20','50','all'],setting.topN);
                panel.querySelectorAll('[data-charges-color]').forEach(input=>setting.colors[input.dataset.chargesColor]=input.value);
                panel.querySelectorAll('[data-cov-year-color]').forEach(input=>setting.yearColors[input.dataset.covYearColor]=input.value);
                panel.querySelectorAll('[data-cov-category-color]').forEach(input=>setting.categoryColors[input.dataset.covCategoryColor]=input.value);
                setting.period=panel.dataset.covPeriod||setting.period;setting.trendData=panel.dataset.covTrendData||setting.trendData;setting.periodScope=panel.dataset.covPeriodScope||setting.periodScope;
            }
            result[key]=setting;
        });
        return result;
    }
    const metricName = metric => metric === 'records' ? 'Records' : 'Amount';
    const metricsFor = settings => settings.metric === 'both' ? ['amount','records'] : [settings.metric];
    function sortedRows(part, setting, limit = 0) {
        const metric = setting.metric === 'records' ? 'records' : 'amount';
        const rows = (part.visibleRows || part.rows).map((row,index) => ({...row,index}));
        if (setting.sort !== 'default') rows.sort((a,b) => (setting.sort === 'descending' ? b[metric]-a[metric] : a[metric]-b[metric]) || a.index-b.index);
        const top=['bar','horizontal','table'].includes(setting.type)&&/^\d+$/.test(String(setting.topN||''))?Number(setting.topN):0;
        const cap=limit||top;
        return cap ? rows.slice(0,cap) : rows;
    }
    function shareOf(part,row,year,metric) {
        const base = part.rows.reduce((sum,item) => sum + Math.abs(value(item,year)[metric]),0);
        return base ? value(row,year)[metric] / base * 100 : 0;
    }
    function exactValue(part,row,year,metric,setting) {
        const amount = metric === 'amount' ? money.format(value(row,year).amount) : count.format(value(row,year).records);
        const percent = shareOf(part,row,year,metric).toFixed(2)+'%';
        return setting.display === 'percent' ? percent : amount + (setting.display === 'both' ? ' ('+percent+')' : '');
    }
    function seriesColor(part,row,year,index,metric,setting,series) {
        if (part.key === 'category') return metric === 'records' ? setting.colors.records : setting.categoryColors[row.label]
            || (/lost/i.test(row.label)?'#d95b66':/^sr/i.test(row.label)?'#8054cc':/account/i.test(row.label)?'#d49c22':'#8197b5');
        return series.length > 1 ? setting.yearColors[year.id] || colors[index % colors.length]
            : metric === 'records' ? setting.colors.records : value(row,year).amount < 0 ? setting.colors.negative : setting.colors.positive;
    }
    function reportLegend(series,setting) {
        return '<div class="ar-legend">'+series.map((year,index)=>{
            const shade=series.length>1?setting.yearColors[year.id]||colors[index%colors.length]:setting.metric==='records'?setting.colors.records:setting.colors.positive;
            const style=setting.type==='line'?'width:24px;height:0;border-radius:0;border-top:3px '+(index%3===1?'dashed':index%3===2?'dotted':'solid')+' '+escape(shade):'background:'+escape(shade);
            return '<span><i style="'+style+'"></i>'+escape(year.label)+'</span>';
        }).join('')+'</div>';
    }
    // Compact labels get a free lane; crowded values remain available in exact-value tooltips/tables.
    // V2.617: 3D bar for the audit report plots (same faces as the dashboard: front, darker right, lighter top).
    function drawBar3d(ctx,x,y,w,h,style,zero) {
        const depth=Math.min({flat:0,extruded:8,deep:16,floor:9}[style]??8,w*.5);
        if(!depth||!(h>0)){ctx.fillRect(x,y,w,h);return;}
        if(style==='deep'&&zero!==undefined&&Math.abs(y+h-zero)<2){ctx.save();ctx.globalAlpha=.12;ctx.fillStyle='#000';ctx.beginPath();ctx.ellipse(x+w/2+depth/2,y+h+depth*.3,w*.72+depth/2,Math.max(2,depth*.45),0,0,Math.PI*2);ctx.fill();ctx.restore();}
        const base=ctx.fillStyle;
        const match=/^#([0-9a-f]{6})$/i.exec(String(base));
        const shade=factor=>{if(!match)return base;const n=parseInt(match[1],16);return 'rgb('+[(n>>16)&255,(n>>8)&255,n&255].map(c=>Math.max(0,Math.min(255,Math.round(factor>=0?c+(255-c)*factor:c*(1+factor))))).join(',')+')';};
        ctx.fillRect(x,y,w,h);
        ctx.fillStyle=shade(-.28);ctx.beginPath();ctx.moveTo(x+w,y);ctx.lineTo(x+w+depth,y-depth);ctx.lineTo(x+w+depth,y+h-depth);ctx.lineTo(x+w,y+h);ctx.closePath();ctx.fill();
        ctx.fillStyle=shade(.28);ctx.beginPath();ctx.moveTo(x,y);ctx.lineTo(x+depth,y-depth);ctx.lineTo(x+w+depth,y-depth);ctx.lineTo(x+w,y);ctx.closePath();ctx.fill();
        ctx.fillStyle=base;
    }
    function placeValueLabel(x,y,width,occupied,bounds) {
        const height=14,gap=3;
        for(const dy of [-12,-29,-46,20,37,54]) {
            for(const dx of [0,-width/2,width/2]) {
                const cx=Math.max(bounds.left+width/2,Math.min(bounds.right-width/2,x+dx));
                const bottom=y+dy,box={left:cx-width/2,right:cx+width/2,top:bottom-height,bottom};
                if(width>bounds.right-bounds.left||box.top<bounds.top||box.bottom>bounds.bottom)continue;
                if(occupied.some(other=>box.left<other.right+gap&&box.right>other.left-gap&&box.top<other.bottom+gap&&box.bottom>other.top-gap))continue;
                occupied.push(box);return {x:cx,y:bottom};
            }
        }
        return null;
    }
    function reportPlot(part,series,setting) {
        const rows = sortedRows(part,setting);
        const company = ['company','branch','area','business'].includes(part.key);
        return reportLegend(series,setting) + metricsFor(setting).map(metric => {
            const canvas = document.createElement('canvas');
            const plotWidth=setting.plotWidth||600,plotHeight=setting.plotHeight||240;
            const ratio=setting.pixelRatio||2;canvas.width=plotWidth*ratio;canvas.height=plotHeight*ratio;
            const ctx=canvas.getContext('2d');ctx.scale(ratio,ratio);
            const vals=rows.flatMap(row => series.map(year => setting.axis === 'percent' ? shareOf(part,row,year,metric) : value(row,year)[metric]));
            const low=Math.min(0,...vals),high=Math.max(1,...vals),left=94,right=plotWidth-18,top=62,bottom=plotHeight-32;
            const y=amount => bottom-(amount-low)/(high-low)*(bottom-top);
            const step=(right-left)/Math.max(1,rows.length),x=index=>left+(index+.5)*step;
            ctx.font='14px Segoe UI, Arial';ctx.lineWidth=1;
            for(let i=0;i<=4;i++) {
                const amount=low+(high-low)*i/4,position=y(amount);
                ctx.strokeStyle='#e4ecf7';ctx.beginPath();ctx.moveTo(left,position);ctx.lineTo(right,position);ctx.stroke();
                ctx.textAlign='right';ctx.fillStyle='#63758e';
                ctx.fillText(setting.axis==='percent'?amount.toFixed(1)+'%':(metric==='amount'&&pesoOn?'₱':'')+compactNumber(amount,metric),left-8,position+3);
            }
            rows.forEach((row,index)=>{ctx.textAlign='center';ctx.fillStyle='#244a95';ctx.fillText(company?(index%Math.max(1,Math.ceil(rows.length/6))===0?row.label.slice(0,17)+(row.label.length>17?'…':''):''):row.label,x(index),plotHeight-10);});
            const occupied=[],barLabels=[];
            if(setting.type==='bar'&&setting.barStyle==='floor'){const fd=9,zero=y(0);ctx.save();ctx.globalAlpha=.13;ctx.fillStyle='#8a97ad';ctx.beginPath();ctx.moveTo(left,zero);ctx.lineTo(left+fd,zero-fd);ctx.lineTo(right,zero-fd);ctx.lineTo(right-fd,zero);ctx.closePath();ctx.fill();ctx.restore();}
            series.forEach((year,yearIndex)=>{
                const barWidth=Math.min(24,step/(series.length+1));
                if(setting.type==='line') {
                    ctx.strokeStyle=seriesColor(part,rows[0]||{years:{}},year,yearIndex,metric,setting,series);ctx.lineWidth=2;
                    ctx.setLineDash(yearIndex%3===1?[7,5]:yearIndex%3===2?[2,4]:[]);ctx.beginPath();
                    rows.forEach((row,index)=>{
                        const amount=setting.axis==='percent'?shareOf(part,row,year,metric):value(row,year)[metric];
                        index?ctx.lineTo(x(index),y(amount)):ctx.moveTo(x(index),y(amount));
                    });ctx.stroke();ctx.setLineDash([]);
                }
                rows.forEach((row,index)=>{
                    const amount=setting.axis==='percent'?shareOf(part,row,year,metric):value(row,year)[metric];
                    ctx.fillStyle=seriesColor(part,row,year,yearIndex,metric,setting,series);
                    const label = setting.display==='percent' ? shareOf(part,row,year,metric).toFixed(1)+'%' : compactNumber(value(row,year)[metric],metric);
                    ctx.font='13px Segoe UI, Arial';ctx.textAlign='center';
                    const labelX=setting.type==='line'?x(index):x(index)+(yearIndex-series.length/2+.5)*barWidth;
                    if(setting.type==='line'&&(setting.valueLabels!=='off'||setting.display!=='total')) {
                        const percentText=shareOf(part,row,year,metric).toFixed(1)+'%';
                        const text=setting.display==='percent'?label:setting.valueLabels==='off'?percentText:(metric==='amount'&&pesoOn?'₱':'')+label+(setting.display==='both'?' · '+percentText:'');
                        const position=placeValueLabel(labelX,y(amount),ctx.measureText(text).width+4,occupied,{left,right,top:8,bottom:bottom+12});
                        if(position)ctx.fillText(text,position.x,position.y);
                    }
                    if(setting.type==='line') {ctx.beginPath();ctx.arc(x(index),y(amount),3,0,Math.PI*2);ctx.fill();}
                    else {
                        drawBar3d(ctx,x(index)+(yearIndex-series.length/2)*barWidth,Math.min(y(0),y(amount)),Math.max(1,barWidth-2),Math.abs(y(amount)-y(0)),setting.barStyle||'extruded',y(0));
                        if ((setting.valueLabels!=='off'||setting.display!=='total')&&step / Math.max(1,series.length) >= 34) barLabels.push({x:labelX,amount,label:setting.valueLabels==='off'&&setting.display==='both'?'':label,share:setting.display==='both'?shareOf(part,row,year,metric).toFixed(1)+'%':'',yearIndex,index,color:seriesColor(part,row,year,yearIndex,metric,setting,series)});
                    }
                });
            });
            if(barLabels.length) {
                // Labels are drawn after every bar, with a white halo, stacked above (or below a negative) bar; neighbours that would touch are staggered.
                const slot=step/Math.max(1,series.length),lineHeight=14;
                ctx.font=(slot>=52?13:11)+'px Segoe UI, Arial';ctx.textAlign='center';ctx.lineJoin='round';ctx.lineWidth=3;ctx.strokeStyle='#ffffff';
                for(const item of barLabels) {
                    const lines=(item.share?[item.label,item.share]:[item.label]).filter(Boolean);
                    const widest=Math.max(...lines.map(text=>ctx.measureText(text).width));
                    const lift=(widest>slot-1&&item.index%2?lines.length*lineHeight:0)+item.yearIndex*lines.length*lineHeight*(widest>slot-1?1:0);
                    ctx.fillStyle=item.color;
                    lines.forEach((text,lineIndex)=>{
                        const fromBar=lines.length-1-lineIndex;
                        const baseline=item.amount>=0?y(item.amount)-8-fromBar*lineHeight-lift:y(item.amount)+lineHeight+lineIndex*lineHeight+lift;
                        const clamped=Math.min(plotHeight-4,Math.max(12,baseline));
                        ctx.strokeText(text,item.x,clamped);ctx.fillText(text,item.x,clamped);
                    });
                }
            }
            const image=canvas.toDataURL('image/png');canvas.width=0;canvas.height=0;
            return '<h3 class="ar-metric-title">'+metricName(metric)+(setting.metric==='both'?' · independent scale':'')+'</h3><img class="ar-plot-image" width="'+plotWidth+'" height="'+plotHeight+'" src="'+image+'" alt="'+escape(part.title+' '+metricName(metric)+' by selected year')+'">';
        }).join('')+(company?'<ol class="ar-company-key">'+rows.map(row=>'<li>'+escape(row.label)+'</li>').join(''):'')+
            '<p class="ar-note">'+escape(setting.period === 'quarterly' ? 'Quarterly' : 'Monthly')+' · '+escape(setting.display === 'percent' ? 'Share %' : setting.display === 'both' ? 'Total + share %' : 'Total')+'</p>';
    }
    function reportValueTable(part,rows,series,setting) { return withPeso(setting,()=>reportValueTableRaw(part,rows,series,setting)); }
    function reportValueTableRaw(part,rows,series,setting) {
        if (series.length > 3) {
            return '<table class="ar-chart-values"><thead><tr><th>Period / Group</th><th>Year</th>'+metricsFor(setting).map(metric=>'<th>'+metricName(metric)+'</th>').join('')+'</tr></thead><tbody>'+rows.flatMap(row=>series.map(year=>'<tr><th>'+escape(row.label)+'</th><th>'+escape(year.label)+'</th>'+metricsFor(setting).map(metric=>'<td>'+escape(exactValue(part,row,year,metric,setting))+'</td>').join('')+'</tr>')).join('')+'</tbody></table>';
        }
        return '<table class="ar-chart-values"><thead><tr><th>Period / Group</th>'+metricsFor(setting).flatMap(metric=>series.map(year=>'<th>'+escape(year.label+' '+metricName(metric))+'</th>')).join('')+'</tr></thead><tbody>'+rows.map(row=>'<tr><th>'+escape(row.label)+'</th>'+metricsFor(setting).flatMap(metric=>{const numbers=series.map(year=>value(row,year)[metric]),top=Math.max(...numbers);return series.map((year,index)=>'<td'+(setting.highlight!=='off'&&series.length>1&&top>0&&top>Math.min(...numbers)&&numbers[index]===top?' class="ar-hi"':'')+'>'+escape(exactValue(part,row,year,metric,setting))+'</td>');}).join('')+'</tr>').join('')+'</tbody></table>';
    }
    function reportBars(part,series,setting) {
        const rows=sortedRows(part,setting);
        return reportLegend(series,setting)+metricsFor(setting).map(metric=>{
            const scaleRows=part.visibleRows?part.rows:rows;
            const maximum=Math.max(1,...scaleRows.flatMap(row => series.map(year => Math.abs(setting.display==='percent'?shareOf(part,row,year,metric):value(row,year)[metric]))));
            return '<h3 class="ar-metric-title">'+metricName(metric)+(setting.metric==='both'?' · independent scale':'')+'</h3>'+rows.map((row,index)=>'<div class="ar-bar-row"><h3>'+(part.key==='company'?(row.exportRank||index+1)+'. ':'')+escape(row.label)+'</h3>'+series.map((year,i)=>{
                const amount=setting.display==='percent'?shareOf(part,row,year,metric):value(row,year)[metric];
                return '<div class="ar-bar-series"><small>'+escape(year.label)+'</small><div class="ar-track"><span style="width:'+(Math.abs(amount)/maximum*100)+'%;background:'+escape(seriesColor(part,row,year,i,metric,setting,series))+'"></span></div><b>'+escape(exactValue(part,row,year,metric,setting))+'</b></div>';
            }).join('')+'</div>').join('');
        }).join('');
    }
    function reportGauges(part,series,setting) {
        const rows=sortedRows(part,setting);
        return metricsFor(setting).map(metric=>'<h3 class="ar-metric-title">'+metricName(metric)+'</h3><div class="ar-gauges">'+rows.map(row=>{
            const share=shareOf(part,row,series[0],metric);
            return '<div><h3>'+escape(row.label)+'</h3><p class="ar-note">'+escape(series[0].label)+' share</p><div class="ar-gauge-drawing" role="img" aria-label="'+escape(row.label+' '+share.toFixed(2)+'%')+'"><img width="115" height="65" alt="" src="'+gaugeImage(Math.min(100,Math.abs(share)),seriesColor(part,row,series[0],0,metric,setting,series),setting.donutStyle)+'"><strong>'+share.toFixed(1)+'%</strong></div>'+series.map((year,i)=>'<p class="ar-gauge-value'+(i?' ar-secondary':'')+'">'+escape(year.label)+': '+escape(exactValue(part,row,year,metric,setting))+'</p>').join('')+'</div>';
        }).join('')+'</div>').join('');
    }
    function reportChart(part,series,setting) { return withPeso(setting,()=>reportChartRaw(part,series,setting)); }
    function reportChartRaw(part,series,setting) {
        if(!part.rows.length)return '<p class="ar-note">No activity matches the selected filters.</p>';
        if(setting.type==='table')return reportValueTable(part,sortedRows(part,setting),series,setting);
        if(setting.type==='gauge')return reportGauges(part,series,setting);
        if(setting.type==='bar'||setting.type==='line')return reportPlot(part,series,setting);
        return reportBars(part,series,setting);
    }

    // The dashboard fits and decorates (3D faces) a chart when the card is laid out, so each card is brought into view first, then copied.
    // V2.656 (Adjustment): options.parallel loads every needed tab at once; spec.find(doc) finds a panel without a selector; spec.override sets the
    // panel's own Graph Options inside an off-screen copy of the page (never the dashboard on screen) and options.lockStorage switches off that copy's
    // storage writes, so saved dashboard settings are not touched; options.extract(panel, doc, spec) reads the panel's rows (Excel) while the copy is alive.
    function driveAov(panel, setting) {
        const win = panel.ownerDocument.defaultView;
        const fire = (element, type) => element.dispatchEvent(new win.Event(type, {bubbles: true}));
        const choose = (selector, value) => {
            const element = panel.querySelector(selector);
            if (element && value && [...element.options].some(option => option.value === value)) { element.value = value; fire(element, 'change'); }
        };
        const press = selector => { panel.querySelector(selector)?.click(); };
        choose('[data-aov-type]', setting.type);
        choose('[data-aov-bar-style]', setting.barStyle);
        choose('[data-aov-donut-style]', setting.donutStyle);
        if (setting.period) press('[data-aov-pmode="' + setting.period + '"]');
        if (setting.metric) press('[data-aov-metric="' + setting.metric + '"]');
        if (setting.display) press('[data-aov-display="' + setting.display + '"]');
        if (setting.highlight) press('[data-aov-hi="' + setting.highlight + '"]');
        Object.entries(setting.colors || {}).forEach(([name, color]) => {
            const input = panel.querySelector('[data-aov-color="' + name + '"]');
            if (input && /^#[0-9a-f]{6}$/i.test(color)) { input.value = color; fire(input, 'input'); }
        });
    }
    async function resolveLive(root, specs, options = {}) {
        const result = {};
        const x = window.scrollX, y = window.scrollY;
        const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
        const frames = () => Promise.race([new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))), sleep(400)]);
        const frameFor = new Map();
        const here = root?.dataset?.workspace || 'overview';
        // Cards that live on another tab (Charges Summary, Branch / Section, Area / H.O) are read from that tab, loaded off-screen with the same filters and saved Graph Options.
        const openFrame = async workspace => {
            if (frameFor.has(workspace)) return frameFor.get(workspace);
            const url = new URL(location.href);
            url.searchParams.set('workspace', workspace);
            url.hash = '';
            const frame = document.createElement('iframe');
            frame.setAttribute('aria-hidden', 'true');
            frame.tabIndex = -1;
            frame.style.cssText = 'position:fixed;left:0;top:0;width:1480px;height:900px;border:0;opacity:0;pointer-events:none;z-index:-1;';
            document.body.append(frame);
            const loaded = new Promise(resolve => { frame.addEventListener('load', resolve, {once: true}); setTimeout(resolve, 25000); });
            frame.src = url.toString();
            await loaded;
            if (options.lockStorage) { try { frame.contentWindow.Storage.prototype.setItem = function () {}; } catch (_) { /* the copy may stay writable */ } }
            const entry = {frame, doc: frame.contentDocument};
            frameFor.set(workspace, entry);
            return entry;
        };
        const wantsFrame = spec => Boolean(spec.override && Object.keys(spec.override).length) || Boolean(spec.workspace && spec.workspace !== here);
        try {
            if (options.parallel) await Promise.all([...new Set(Object.values(specs || {}).filter(spec => spec && wantsFrame(spec)).map(spec => spec.workspace || here))].map(workspace => openFrame(workspace).catch(() => null)));
            for (const [key, spec] of Object.entries(specs || {})) {
                if (!spec || !root?.isConnected) { result[key] = null; continue; }
                let doc = document;
                if (wantsFrame(spec)) {
                    try { doc = (await openFrame(spec.workspace || here)).doc; } catch (_) { result[key] = null; continue; }
                    if (!doc) { result[key] = null; continue; }
                }
                let found = null;
                for (let attempt = 0; attempt < 48 && !found; attempt++) { found = spec.find ? spec.find(doc) : doc.querySelector(spec.selector); if (!found) await sleep(250); }
                const panel = spec.kind === 'kpi' || spec.find ? found : found?.closest('section');
                if (panel && spec.override) driveAov(panel, spec.override);
                if (panel) {
                    panel.scrollIntoView({block: 'center', behavior: 'instant'});
                    // Wait until the dashboard has finished fitting / decorating the chart (its SVG stops changing).
                    let previous = -1;
                    for (let attempt = 0; attempt < 14; attempt++) {
                        await frames(); await sleep(150);
                        const size = panel.querySelectorAll('svg *').length + ':' + panel.querySelectorAll('tbody tr, .cov-row').length + ':' + [...panel.querySelectorAll('svg')].map(svg => svg.getAttribute('viewBox') || '').join('|');
                        const needs3d = panel.dataset.covType === 'bar' && panel.dataset.covBar3d && panel.dataset.covBar3d !== 'flat';
                        const plots = [...panel.querySelectorAll('.cov-plot-section > svg')];
                        const decorated = !needs3d || !plots.length || plots.every(svg => svg.querySelector('polygon') || !svg.querySelector('rect[data-cov-bar]'));
                        if (size === previous && attempt >= 2 && (decorated || attempt >= 13)) break;
                        previous = size;
                    }
                }
                result[key] = liveCard(doc, spec.selector, spec.kind, panel);
                if (result[key] && options.extract) { try { result[key].block = options.extract(panel, doc, spec); } catch (_) { result[key].block = null; } }
            }
        } finally {
            frameFor.forEach(entry => entry.frame.remove());
            window.scrollTo(x, y);
        }
        return result;
    }
    // V2.650: the KPI strip, Charges Trend, Category Breakdown and SW / Ocampos cards are copied from the live dashboard (same SVG, 3D, labels,
    // colors, peso), so the slide is the card the user sees. A card falls back to the report renderer only when the dialog changed its settings.
    function liveCard(root, selector, kind, element) {
        const doc = root.nodeType === 9 ? root : root.ownerDocument, win = doc.defaultView || window;
        const found = element || root.querySelector(selector);
        const panel = element || (kind === 'kpi' ? found : found?.closest('section'));
        if (!panel || panel.hidden || panel.classList.contains('dash-widget-hidden') || win.getComputedStyle(panel).display === 'none') return null;
        const rect = panel.getBoundingClientRect();
        if (rect.width < 80 || rect.height < 40) return null;
        const clone = panel.cloneNode(true);
        clone.querySelectorAll('.cov-head-actions, details, button, input, select, textarea, form, script, noscript, [data-cov-options-ui], .view-all, .kpi-peso-switch, .kpi-peso-segment, [data-kpi-peso-btn]').forEach(element => element.remove());
        clone.querySelectorAll('[id]').forEach(element => element.removeAttribute('id'));
        const chain = [];
        for (let element = panel.parentElement; element && element !== doc.body && element !== doc.documentElement; element = element.parentElement) {
            chain.unshift({width: Math.round(element.getBoundingClientRect().width), tag: element.tagName.toLowerCase(), cls: String(element.getAttribute('class') || ''), data: Object.fromEntries([...element.attributes].filter(attribute => /^data-(workspace|report-module|dash)/.test(attribute.name)).map(attribute => [attribute.name, attribute.value]))});
        }
        const vars = {};
        const computed = win.getComputedStyle(panel);
        for (const property of computed) if (property.startsWith('--')) vars[property] = computed.getPropertyValue(property);
        return {html: clone.outerHTML, width: Math.round(rect.width), chain, vars, kind};
    }
    function liveCards(root, charts, settings) {
        const baseline = overviewSettings(root);
        const live = {kpi: {selector: '.approved-kpi-panel, [data-cov-kpis]', kind: 'kpi'}};
        const selectors = {trend:['[data-cov-id^="summary-"]'], category:['[data-cov-id="categories"]'], business:['[data-cov-id="business-groups"]'],
            summary:['[data-cov-id="detail-summary"]', 'trends'], area:['[data-cov-id="areas"]', 'branch_company'], branch:['[data-cov-id="branches"]', 'branch_company']};
        Object.entries(selectors).forEach(([key, [selector, workspace]]) => {
            const changed = settings && JSON.stringify(settings[key]) !== JSON.stringify(baseline[key]);
            live[key] = changed ? null : {selector, kind: 'chart', workspace};
        });
        return live;
    }
    function snapshot(root, context, settings) {
        kpiPesoLive = readKpiPeso(root);
        const panels = sources(root);
        const required = ['kpi','trend','category','company_kpi','business','summary','branch','area'];
        const allowed = new Set(context.sections.map(section => section.id));
        if (panels.length !== required.length || required.some(key => panels.filter(panel => panel.dataset.auditPart === key).length !== 1)
            || panels.some(panel => !allowed.has(panel.dataset.reportSectionId))) {
            throw new Error('Report data is incomplete. Upload the latest audit_dashboard.php and helpers/charges_audit_report.php, then reload the dashboard.');
        }
        const parts = panels.map(panel => ({id:panel.dataset.reportSectionId, ...JSON.parse(panel.dataset.auditModel)}));
        const series = parts[0].series;
        const charts = copy(settings || overviewSettings(root));
        // Excel number format: no peso sign only when the KPI strip and every chart have it OFF.
        window.ORDESKChargesAuditReports.workbookPesoOff = kpiPesoLive === 'off' && Object.values(charts).every(item => item.peso === 'off');
        const trendPart = parts.find(part => part.key === 'trend');
        const summaryPart = parts.find(part => part.key === 'summary');
        parts.forEach(part=>{
            if(!part.graphChoices||!charts[part.key])return;
            const choice=window.ORDESKChargesGraphChoices.resolve(part.graphChoices,charts[part.key]);
            part.rows=choice.rows;part.title+=' · '+choice.caption;
        });
        const blocks = parts.map(part => {
            const columns = [{key:'label', label:part.key === 'summary' ? 'Period' : part.key === 'company_kpi' ? 'Company' : 'Indicator / Group'}];
            series.forEach(year => columns.push({key:'amount_' + year.id, label:year.label + ' Amount (PHP)', numeric:true},
                {key:'records_' + year.id, label:year.label + ' Records', numeric:true}));
            if (charts[part.key] && charts[part.key].display !== 'total') metricsFor(charts[part.key]).forEach(metric => series.forEach(year => columns.push({key:metric+'_share_'+year.id,label:year.label+' '+metricName(metric)+' share %',numeric:true})));
            return {title:part.title, subtitle:'Audit Report · selected years and applied filters'+(charts[part.key]?' · '+charts[part.key].type+' · '+charts[part.key].metric+' · '+charts[part.key].display+' · '+charts[part.key].sort+' · Colors: '+JSON.stringify({base:charts[part.key].colors,years:charts[part.key].yearColors,categories:charts[part.key].categoryColors})+(['trend','summary'].includes(part.key)?' · '+charts[part.key].period+' · '+charts[part.key].trendData:''):''), display:charts[part.key]?.display || 'total', columns,
                rows:part.rows.map(row => {
                    const result = {label:row.label};
                    series.forEach(year => {result['amount_' + year.id] = value(row, year).amount; result['records_' + year.id] = value(row, year).records;});
                    if (charts[part.key] && charts[part.key].display !== 'total') metricsFor(charts[part.key]).forEach(metric => series.forEach(year => result[metric+'_share_'+year.id]=shareOf(part,row,year,metric)));
                    return result;
                }), empty:'No activity matches the selected filters.'};
        });
        if (blocks.reduce((sum, block) => sum + block.rows.length, 0) > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return {context:{...context, reportLayout:'audit', chartView:'Audit Report', dataScope:'Selected Charges years and applied filters; canonical totals, complete detailed group rows.'},
            blocks, auditParts:parts, series, charts, live:liveCards(root, charts, settings), liveRoot:root, visualCards:[]};
    }

    function legend(series) {
        return '<div class="ar-legend">' + series.map((year, index) => '<span><i style="background:' + colors[index % colors.length] + '"></i>' + escape(year.label) + '</span>').join('') + '</div>';
    }
    function kpis(part, series) {
        // V2.648: the same cards as the dashboard (icon tile, label, value, records), one value block per selected year.
        const look = [['total','<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v5c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 11v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5"/>'],
            ['employee','<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3.5 19c.7-3.3 2.6-5 5.5-5s4.8 1.7 5.5 5M14 15c2.8-.7 5.2.7 6.5 4"/>'],
            ['lost','<path d="m4 8 8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8"/>'],
            ['sr','<path d="M6 3h9l3 3v15H6zM15 3v4h4M9 11h6M9 15h6"/>'],
            ['account','<path d="M12 3 5 6v5c0 4.5 2.8 7.8 7 10 4.2-2.2 7-5.5 7-10V6zM9 12l2 2 4-4"/>'],
            ['other','<circle cx="6" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="18" cy="12" r="1.5"/>']];
        return '<div class="ar-kpi-cards">' + part.rows.map((row, index) => {
            const tone = look[Math.min(index, look.length - 1)];
            return '<article class="ar-kpi-card ar-kpi-' + tone[0] + '"><span class="ar-kpi-icon"><svg viewBox="0 0 24 24">' + tone[1] + '</svg></span><div><span class="ar-kpi-label">' + escape(row.label) + '</span>' +
                series.map((year, i) => '<div class="ar-kpi-year' + (i ? ' ar-secondary' : '') + '">' + (series.length > 1 ? '<small>' + escape(year.label) + '</small>' : '') + '<strong>' + money.format(value(row, year).amount) + '</strong><span>' + count.format(value(row, year).records) + ' records</span></div>').join('') + '</div></article>';
        }).join('') + '</div>';
    }
    function trend(part, series) {
        const rows = part.rows;
        const max = Math.max(1, ...rows.flatMap(row => series.map(year => Math.abs(value(row, year).amount))));
        const step = 510 / Math.max(1, rows.length), bar = Math.min(25, step / (series.length + 1));
        let svg = '<svg viewBox="0 0 600 230" role="img" aria-label="Charges Trend by selected year">';
        for (let i = 0; i <= 4; i++) {
            const y = 180 - i * 38;
            svg += '<line x1="75" x2="585" y1="' + y + '" y2="' + y + '" stroke="#e4ecf7"/><text x="67" y="' + (y + 4) + '" text-anchor="end" font-size="10" fill="#63758e">' + escape(new Intl.NumberFormat('en-PH',{notation:'compact',maximumFractionDigits:1}).format(max * i / 4)) + '</text>';
        }
        rows.forEach((row, index) => {
            const center = 75 + (index + .5) * step;
            svg += '<text x="' + center + '" y="202" text-anchor="middle" font-size="10" fill="#244a95">' + escape(row.label) + '</text>';
            series.forEach((year, i) => {
                const amount = value(row, year).amount, height = Math.abs(amount) / max * 152;
                svg += '<rect x="' + (center + (i - series.length / 2) * bar) + '" y="' + (180 - height) + '" width="' + Math.max(1, bar - 2) + '" height="' + height + '" rx="2" fill="' + colors[i % colors.length] + '"><title>' + escape(row.label + ' · ' + year.label + ' · ' + money.format(amount)) + '</title></rect>';
            });
        });
        return legend(series) + '<p class="ar-note">Amount (PHP) · bar height shows magnitude; signed values in Charges Summary.</p>' + svg + '</svg>';
    }
    function gaugeImage(magnitude, shade, style) {
        // V2.648: same shapes as the dashboard semi-donut: tilted ring, darker extruded copies, light top edge, floor shadow for Deep.
        const st = {tilt:{ry:70, depth:10, floor:false, cy:108}, face:{ry:90, depth:10, floor:false, cy:108}, deep:{ry:70, depth:17, floor:true, cy:100}, flat:{ry:90, depth:0, floor:false, cy:113}}[style] || {ry:90, depth:0, floor:false, cy:113};
        const canvas = document.createElement('canvas');
        canvas.width = 920;
        canvas.height = 520;
        const ctx = canvas.getContext('2d');
        ctx.scale(4, 4);
        ctx.lineWidth = 22;
        ctx.lineCap = 'butt';
        const shadeOf = (hex, factor) => {
            const match = /^#([0-9a-f]{6})$/i.exec(String(hex));
            if (!match) return hex;
            const n = parseInt(match[1], 16);
            return 'rgb(' + [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(c => Math.max(0, Math.min(255, Math.round(factor >= 0 ? c + (255 - c) * factor : c * (1 + factor))))).join(',') + ')';
        };
        const arc = (dy, fraction, color, width) => {
            ctx.strokeStyle = color; ctx.lineWidth = width || 22;
            ctx.beginPath(); ctx.ellipse(115, st.cy + dy, 90, st.ry, 0, Math.PI, Math.PI + fraction * Math.PI); ctx.stroke();
        };
        const fraction = Math.max(0, Math.min(1, magnitude / 100));
        if (st.floor) { ctx.save(); ctx.globalAlpha = .11; ctx.fillStyle = '#000'; ctx.beginPath(); ctx.ellipse(115, st.cy + st.depth + 9, 104, 8, 0, 0, Math.PI * 2); ctx.fill(); ctx.restore(); }
        const copies = Math.ceil(st.depth / 3);
        for (let i = copies; i >= 1; i--) arc(i * 3, 1, '#cdd8e6');
        arc(0, 1, '#e6edf5');
        if (fraction > 0) {
            for (let i = copies; i >= 1; i--) arc(i * 3, fraction, shadeOf(shade, -.3));
            arc(0, fraction, shade);
            if (st.depth) { ctx.save(); ctx.globalAlpha = .9; arc(-9, fraction, shadeOf(shade, .38), 3); ctx.restore(); }
        }
        const url = canvas.toDataURL('image/png');
        canvas.width = 0;
        canvas.height = 0;
        return url;
    }
    function category(part, series) {
        const shadeFor = label => /lost/i.test(label) ? '#df5968' : /^sr/i.test(label) ? '#8056cd'
            : /accountability/i.test(label) ? '#e8b22e' : '#8299b4';
        return '<div class="ar-gauges">' + part.rows.map(row => {
            const base = part.rows.reduce((sum, item) => sum + Math.abs(value(item, series[0]).amount), 0);
            const share = base ? value(row, series[0]).amount / base * 100 : 0;
            const magnitude = Math.min(100, Math.abs(share));
            const description = row.label + ' ' + series[0].label + ' share ' + share.toFixed(1) + '%';
            return '<div><h3>' + escape(row.label) + '</h3><div class="ar-gauge-drawing" role="img" aria-label="' + escape(description) + '"><img src="' + gaugeImage(magnitude, shadeFor(row.label)) + '" width="115" height="63" alt=""><strong>' + share.toFixed(1) + '%</strong></div>' +
                series.map((year, i) => '<p class="ar-gauge-value' + (i ? ' ar-secondary' : '') + '">' + escape(year.label) + ': ' + money.format(value(row, year).amount) + '</p>').join('') + '</div>';
        }).join('') + '</div><p class="ar-note">Share of ' + escape(series[0].label) + ' Charges · signed amount / sum of absolute category amounts.</p>';
    }
    function bars(part, series, limit) {
        const rows = part.rows.slice(0, limit);
        const max = Math.max(1, ...rows.flatMap(row => series.map(year => Math.abs(value(row, year).amount))));
        return legend(series) + (rows.length ? rows.map((row, index) => '<div class="ar-bar-row"><h3>' + (part.key === 'company' ? (index + 1) + '. ' : '') + escape(row.label) + '</h3>' + series.map((year, i) => '<div class="ar-bar-series"><small>' + escape(year.label) + '</small><div class="ar-track"><span style="width:' + (Math.abs(value(row, year).amount) / max * 100) + '%;background:' + colors[i % colors.length] + '"></span></div><b>' + money.format(value(row, year).amount) + '</b></div>').join('') + '</div>').join('') : '<p class="ar-note">No activity matches the selected filters.</p>');
    }
    function table(part, rows, series, continuation) {
        // Long names wrap; amounts and records always keep their own aligned columns.
        return '<section class="ar-table-section"><h2>' + escape(part.title) + (continuation ? ' · continued' : '') + '</h2><table><thead><tr><th>' + (part.key === 'summary' ? 'Period' : part.title.replace(' Performance', '')) + '</th>' + series.map(year => '<th>' + escape(year.label) + ' Amount</th><th>' + escape(year.label) + ' Records</th>').join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(row => '<tr><th scope="row">' + escape(row.label) + '</th>' + series.map(year => '<td>' + money.format(value(row, year).amount) + '</td><td>' + count.format(value(row, year).records) + '</td>').join('') + '</tr>').join('') : '<tr><td colspan="' + (1 + series.length * 2) + '">No activity matches the selected filters.</td></tr>') + '</tbody></table></section>';
    }
    /* V2.585: Company KPI Cards report pages. Presents the prepared, filtered company model; no recalculation of financial rules. */
    const cardSettings = {show:null, sort:null, trend:null};
    const CARD_PALETTE = ['#d95b66','#8054cc','#d49c22','#3b70d9','#168a86','#a34e94','#bd6526','#257b80','#78851a','#b4485f','#577342','#794f31','#8197b5'];
    const CARD_YEAR_COLORS = ['#3b70d9','#d49c22','#168a86','#8056cd','#bb557a','#78851a'];
    // V2.637: a year keeps its colour (newest first) whatever order the years are shown in.
    const cardYearRank = (years, year) => Math.max(0, years.map(Number).sort((a, b) => b - a).indexOf(Number(year)));
    const CARD_CATEGORY_COLORS = {EMPLOYEE:'#3b70d9',LOST_PRODUCT:'#d95b66',SR:'#8054cc',ACCOUNTABILITY:'#d49c22',SERVICES:'#168a86',OTHER_CHARGES:'#8197b5'};
    const CARDS_PER_PAGE = 8;
    const sumOf = list => list.reduce((total, item) => total + (Number(item) || 0), 0);
    function compactMoney(amount) {
        if (!pesoOn) return (amount < 0 ? '-' : '') + Math.round(Math.abs(Number(amount) || 0)).toLocaleString('en-PH');
        const abs = Math.abs(Number(amount) || 0), sign = amount < 0 ? '-' : '';
        if (abs >= 1e9) return sign + (pesoOn ? '₱' : '') + (abs / 1e9).toFixed(1) + 'B';
        if (abs >= 1e6) return sign + (pesoOn ? '₱' : '') + (abs / 1e6).toFixed(1) + 'M';
        if (abs >= 1e3) return sign + (pesoOn ? '₱' : '') + (abs / 1e3).toFixed(1) + 'K';
        return sign + (pesoOn ? '₱' : '') + Math.round(abs);
    }
    function cardChoices(model, multi) {
        let saved = {};
        try { saved = JSON.parse(localStorage.getItem('ordesk.companyKpiCards.v1') || '{}'); } catch (_) { /* defaults */ }
        const sorts = ['amount_desc','amount_asc','records_desc','name_asc'].concat(multi ? ['change_desc','change_asc'] : []);
        const show = cardSettings.show || (saved.show === 'active' ? 'active' : 'all');
        let sort = cardSettings.sort || saved.sort;
        if (!sorts.includes(sort)) sort = 'amount_desc';
        let trend = cardSettings.trend || saved.period;
        if (!['monthly','quarterly','off'].includes(trend)) trend = model.defaultPeriod === 'quarterly' ? 'quarterly' : 'monthly';
        return {show, sort, trend};
    }
    function companyCards(part) {
        const model = part.cards || {years:[], periods:{}, companies:[]};
        const years = model.years || [];
        const multi = years.length > 1;
        // V2.635: years can be shown in any order; changes compare the newest year with the one before it.
        const byNewest = years.slice().sort((a, b) => b - a), newestYear = byNewest[0], previousYear = byNewest[1];
        const choice = cardChoices(model, multi);
        const all = (model.companies || []).map(company => ({...company, active:company.records > 0 || Math.abs(company.amount) > 0.004}));
        const absTotal = sumOf(all.map(company => Math.abs(company.amount)));
        all.forEach((company, index) => {
            company.rank = index + 1;
            company.color = CARD_PALETTE[index % CARD_PALETTE.length];
            company.share = absTotal > 0 ? company.amount / absTotal * 100 : 0;
            company.change = null;
            if (multi) {
                const current = company.years[newestYear].amount, previous = company.years[previousYear].amount;
                company.change = {amount:current - previous, percent:Math.abs(previous) > 0.000001 ? (current - previous) / Math.abs(previous) * 100 : null};
            }
        });
        const byName = (a, b) => a.name.localeCompare(b.name, undefined, {numeric:true, sensitivity:'base'});
        const changeOf = company => company.change ? company.change.amount : 0;
        const sorters = {
            amount_desc:(a, b) => (b.amount - a.amount) || (b.records - a.records) || byName(a, b),
            amount_asc:(a, b) => (a.amount - b.amount) || (a.records - b.records) || byName(a, b),
            records_desc:(a, b) => (b.records - a.records) || (b.amount - a.amount) || byName(a, b),
            name_asc:byName,
            change_desc:(a, b) => (changeOf(b) - changeOf(a)) || byName(a, b),
            change_asc:(a, b) => (changeOf(a) - changeOf(b)) || byName(a, b)
        };
        const list = all.filter(company => choice.show === 'all' || company.active).sort(sorters[choice.sort]);
        return {model, years, multi, choice, all, list, pageCount:Math.max(1, Math.ceil(list.length / CARDS_PER_PAGE))};
    }
    function cardSpark(company, layout, height) {
        const kind = layout.choice.trend;
        const names = (layout.model.periods || {})[kind] || [];
        if (!names.length) return '';
        const width = 330, scale = 2, canvas = document.createElement('canvas');
        canvas.width = width * scale; canvas.height = height * scale;
        const ctx = canvas.getContext('2d');
        if (!ctx) return '';
        ctx.scale(scale, scale);
        const series = layout.years.map(year => ((company[kind] || {})[year] || []).map(Number));
        const flat = [].concat(...series), min = Math.min(0, ...flat), max = Math.max(0, ...flat), range = (max - min) || 1;
        const y = amount => height - 3 - ((amount - min) / range) * (height - 6);
        const step = width / names.length;
        ctx.strokeStyle = '#dfe7f2'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(0, y(0)); ctx.lineTo(width, y(0)); ctx.stroke();
        if (!layout.multi) {
            const bar = Math.max(3, step * 0.62);
            series[0].forEach((amount, index) => {
                ctx.fillStyle = amount < 0 ? '#c65054' : company.color;
                ctx.fillRect(index * step + (step - bar) / 2, Math.min(y(amount), y(0)), bar, Math.max(1.5, Math.abs(y(amount) - y(0))));
            });
        } else {
            series.forEach((values, index) => {
                ctx.strokeStyle = CARD_YEAR_COLORS[cardYearRank(layout.years, layout.years[index]) % CARD_YEAR_COLORS.length]; ctx.lineWidth = 2.6; ctx.lineJoin = 'round';
                ctx.setLineDash(index ? [7, 5] : []); ctx.beginPath();
                values.forEach((amount, position) => { const x = position * step + step / 2; if (position) ctx.lineTo(x, y(amount)); else ctx.moveTo(x, y(amount)); });
                ctx.stroke();
            });
            ctx.setLineDash([]);
        }
        return '<img class="ar-co-spark" alt="" src="' + canvas.toDataURL('image/png') + '" style="height:' + height + 'px">';
    }
    function cardChange(change) {
        if (!change) return '';
        const direction = change.amount > 0.004 ? 'up' : change.amount < -0.004 ? 'down' : 'flat';
        const text = change.percent == null ? 'New' : (change.percent > 0 ? '+' : '') + change.percent.toFixed(1) + '%';
        return '<span class="ar-co-chip ar-co-' + direction + '">' + (direction === 'up' ? '▲ ' : direction === 'down' ? '▼ ' : '■ ') + escape(text) + '</span>';
    }
    function companyCardHtml(company, layout) {
        const accent = company.active ? company.color : '#cfd8e5';
        let html = '<div class="ar-co-card' + (company.active ? '' : ' is-zero') + '" style="border-top-color:' + accent + '">' +
            '<div class="ar-co-top"><span>#' + company.rank + ' Company</span><span class="ar-co-share">' + company.share.toFixed(1) + '%</span></div>' +
            '<div class="ar-co-name"><i class="ar-co-dot" style="background:' + company.color + '"></i>' + escape(company.name) + '</div>' +
            '<div class="ar-co-amount">' + money.format(company.amount) + '</div>' +
            '<div class="ar-co-meta">' + count.format(company.records) + ' records · ' + count.format(company.branches) + ' branches' + (layout.multi ? ' ' + cardChange(company.change) : '') + '</div>';
        if (!company.active) return html + '<div class="ar-co-none">No activity in the selected filters</div></div>';
        if (layout.multi) {
            html += layout.years.map((year, index) => '<div class="ar-co-year"><span><i class="ar-co-dot" style="background:' + CARD_YEAR_COLORS[cardYearRank(layout.years, year) % CARD_YEAR_COLORS.length] + ';width:9px;height:9px;margin-right:6px"></i>' + escape(year) + '</span><b>' + money.format(company.years[year].amount) + '</b></div>').join('');
        } else {
            html += '<div class="ar-co-bar"><span style="width:' + Math.min(100, Math.abs(company.share)).toFixed(2) + '%;background:' + company.color + '"></span></div>';
        }
        if (layout.choice.trend !== 'off') {
            const kind = layout.choice.trend, names = (layout.model.periods || {})[kind] || [];
            const totals = names.map((name, index) => sumOf(layout.years.map(year => ((company[kind] || {})[year] || [])[index])));
            let best = -1;
            totals.forEach((amount, index) => { if (Math.abs(amount) > 0.004 && (best < 0 || amount > totals[best])) best = index; });
            html += cardSpark(company, layout, layout.multi ? 30 : 46) + '<div class="ar-co-peak">' + (best < 0 ? 'No positive period' : 'Peak <b>' + escape(names[best]) + '</b> · ' + escape(compactMoney(totals[best]))) + '</div>';
        }
        const base = sumOf(company.categories.map(item => Math.abs(item.amount)));
        html += '<div class="ar-co-mix">' + (base > 0 ? company.categories.map(item => '<span style="width:' + (Math.abs(item.amount) / base * 100).toFixed(2) + '%;background:' + (CARD_CATEGORY_COLORS[item.key] || '#63758e') + '"></span>').join('') : '') + '</div>';
        return html + '</div>';
    }
    function companyStrip(layout) { return withPeso(kpiPesoSetting(), () => companyStripRaw(layout)); }
    function companyStripRaw(layout) {
        const active = layout.all.filter(company => company.active);
        const total = sumOf(layout.all.map(company => company.amount)), records = sumOf(layout.all.map(company => company.records));
        const top = active[0];
        const tile = (label, value, note) => '<div class="ar-co-tile"><span>' + escape(label) + '</span><b>' + escape(value) + '</b><small>' + escape(note) + '</small></div>';
        let fourth;
        if (layout.multi) {
            const newest = layout.years.slice().sort((a, b) => b - a), current = sumOf(layout.all.map(company => company.years[newest[0]].amount));
            const previous = sumOf(layout.all.map(company => company.years[newest[1]].amount));
            const percent = Math.abs(previous) > 0.000001 ? (current - previous) / Math.abs(previous) * 100 : null;
            fourth = tile('Year change · ' + newest[0] + ' vs ' + newest[1], (current - previous > 0 ? '+' : '') + money.format(current - previous), percent == null ? '% unavailable (zero base)' : (percent > 0 ? '+' : '') + percent.toFixed(1) + '%');
        } else {
            fourth = tile('Average per active company', money.format(active.length ? total / active.length : 0), active.length + ' active companies');
        }
        return '<div class="ar-co-strip">' + tile('Combined amount', money.format(total), count.format(records) + ' records') +
            tile('Companies with activity', active.length + ' of ' + layout.all.length, 'in the selected filters') +
            tile('Top company', top ? top.name : '—', top ? money.format(top.amount) + ' · ' + top.share.toFixed(1) + '% share' : 'No activity') + fourth + '</div>';
    }
    function kpiPesoSetting() { if (kpiPesoLive) return {peso: kpiPesoLive}; try { return {peso: localStorage.getItem('ordesk.kpiPeso.v1') === 'off' ? 'off' : 'on'}; } catch (error) { return {peso: 'on'}; } }
    function companyGrid(layout, pageIndex) { return withPeso(kpiPesoSetting(), () => companyGridRaw(layout, pageIndex)); }
    function companyGridRaw(layout, pageIndex) {
        const grid = document.createElement('div');
        grid.className = 'ar-co-grid';
        const slice = layout.list.slice(pageIndex * CARDS_PER_PAGE, (pageIndex + 1) * CARDS_PER_PAGE);
        grid.innerHTML = slice.length ? slice.map(company => companyCardHtml(company, layout)).join('') : '<div class="ar-co-empty">No company matches the selected report options.</div>';
        return grid;
    }
    function companyNote(layout) {
        const seen = new Map();
        layout.all.forEach(company => company.categories.forEach(item => { if (!seen.has(item.key)) seen.set(item.key, item.label); }));
        const keys = [...seen.entries()].map(([key, label]) => '<span><i style="background:' + (CARD_CATEGORY_COLORS[key] || '#63758e') + '"></i>' + escape(label) + '</span>').join('');
        const trend = layout.choice.trend === 'off' ? 'off' : layout.choice.trend + (layout.multi ? ' · solid = ' + layout.years[0] + ', dashed = ' + layout.years[1] : '');
        return '<div class="ar-co-note"><div class="ar-co-keys"><strong>Category mix:</strong>' + keys + '</div>' +
            'Share = company amount ÷ combined amount of all companies. Mini trend: ' + escape(trend) + '. Companies with no activity show as No activity.</div>';
    }

    /* V2.621: one panel per full 16:9 slide. No header, filter line, footer or page number on the slide;
       the filters and generation details travel in the PowerPoint notes / file properties instead. */
    async function* render(snapshot) {
        const parts = Object.fromEntries((snapshot.auditParts || []).map(part => [part.key,part]));
        const staging=document.createElement('div');staging.className='ar-staging';
        staging.style.cssText='position:absolute;left:-20000px;top:0;width:1920px;background:#fff;pointer-events:none;';
        staging.setAttribute('aria-hidden','true');document.body.append(staging);
        const AREA_W=1840,AREA_H=1000,MARGIN=40;
        const cardLayout=parts.company_kpi?companyCards(parts.company_kpi):null;
        let number=0;
        function makeSlide(cls) {
            number+=1;
            const page=document.createElement('article');page.className='ar-page ar-slide ar-slide-full '+cls;
            const content=document.createElement('div');content.className='ar-slide-content';page.append(content);
            staging.replaceChildren(page);return {page,content};
        }
        function totalFor(part) {
            const total={label:'Total',years:{}};
            snapshot.series.forEach(year=>total.years[year.id]=part.rows.reduce((sum,row)=>({amount:sum.amount+value(row,year).amount,records:sum.records+value(row,year).records}),{amount:0,records:0}));
            return total;
        }
        function metricColumns(card,key) {
            if(snapshot.charts[key].metric!=='both'||snapshot.charts[key].type==='table')return;
            const columns=document.createElement('div');columns.className='ar-metric-columns';let column;
            for(const child of [...card.children]) {
                if(child.matches('.ar-metric-title')) {column=document.createElement('div');column.className='ar-metric-column';columns.append(column);}
                if(column)column.append(child);
            }
            if(columns.children.length)card.append(columns);
        }
        function cardFor(key,width,plotHeight,options={}) {
            const part=options.rows?{...parts[key],visibleRows:options.rows}:parts[key];
            const card=document.createElement('section');card.className='ar-card ar-slide-card ar-section-'+key;
            const setting={...snapshot.charts[key],plotWidth:snapshot.charts[key].metric==='both'?Math.floor((width-64)/2):width-40,plotHeight,pixelRatio:2.5};
            if(options.rows)setting.sort='default';
            card.innerHTML='<h2>'+escape(parts[key].title)+(options.suffix||'')+'</h2>';
            const listRows=options.rows||sortedRows(parts[key],setting);
            if(['horizontal','table'].includes(setting.type)&&listRows.length>12) {
                // Long lists run in up to three columns so a slide stays readable.
                const columns=Math.min(3,Math.ceil(listRows.length/12)),per=Math.ceil(listRows.length/columns);
                const grid=document.createElement('div');grid.className='ar-company-columns';grid.style.gridTemplateColumns='repeat('+columns+',minmax(0,1fr))';
                for(let offset=0;offset<listRows.length;offset+=per) {
                    const column=document.createElement('div'),subset=listRows.slice(offset,offset+per);
                    column.innerHTML=setting.type==='table'?reportValueTable(parts[key],subset,snapshot.series,setting):reportChart({...parts[key],visibleRows:subset},snapshot.series,{...setting,sort:'default'});
                    grid.append(column);
                }
                card.append(grid);
            } else card.insertAdjacentHTML('beforeend',reportChart(part,snapshot.series,setting));
            metricColumns(card,key);
            card.querySelectorAll('.ar-gauges').forEach(grid=>{grid.style.gridTemplateColumns='repeat('+(grid.children.length>4?3:2)+',minmax(0,1fr))';});
            if(options.totals)card.insertAdjacentHTML('beforeend',reportValueTable(parts[key],[totalFor(parts[key])],snapshot.series,setting));
            return card;
        }
        // Long group lists continue on the next slide (header and title repeat) instead of shrinking below readable size.
        function chunksFor(key) {
            const setting=snapshot.charts[key];
            const rows=sortedRows(parts[key],setting);
            const limit=['bar','line'].includes(setting.type)?20:36;
            if(rows.length<=limit)return [{rows:null,suffix:'',last:true}];
            const total=Math.ceil(rows.length/limit);
            return Array.from({length:total},(_,index)=>({rows:rows.slice(index*limit,(index+1)*limit),suffix:' · '+(index+1)+' of '+total,last:index===total-1}));
        }
        // Count text boxes that overlap each other or are cut by their own column (measured at natural size).
        function collisions(content) {
            const boxes=[];
            for(const el of [content,...content.querySelectorAll('*')]) {
                if(['SCRIPT','STYLE','CANVAS','IMG','svg','path','rect','line','title'].includes(el.tagName))continue;
                if(![...el.childNodes].some(node=>node.nodeType===3&&node.nodeValue.trim()))continue;
                const box=el.getBoundingClientRect();
                if(box.width<1||box.height<1)continue;
                boxes.push({el,box});
            }
            let bad=0;
            for(const item of boxes)if(item.el.clientWidth>0&&item.el.scrollWidth>item.el.clientWidth+1&&getComputedStyle(item.el).display!=='inline')bad++;
            for(let i=0;i<boxes.length;i++)for(let j=i+1;j<boxes.length;j++) {
                const a=boxes[i],b=boxes[j];
                if(a.el.contains(b.el)||b.el.contains(a.el))continue;
                if(Math.min(a.box.right,b.box.right)-Math.max(a.box.left,b.box.left)>1.5&&Math.min(a.box.bottom,b.box.bottom)-Math.max(a.box.top,b.box.top)>2)bad++;
            }
            return bad;
        }
        // Scale the natural layout up (or down) to fill the slide area, centred; text stays proportionally large.
        function fitSlide(slide,requested) {
            const {page,content}=slide;
            let natural=requested,best={natural,bad:Infinity};
            for(let attempt=0;attempt<6;attempt++) {
                content.style.cssText='position:absolute;left:0;top:0;width:'+natural+'px;transform-origin:top left;';
                const bad=collisions(content);
                if(bad<best.bad)best={natural,bad};
                if(!bad)break;
                natural=Math.round(natural*1.15);
            }
            natural=best.natural;
            content.style.cssText='position:absolute;left:0;top:0;width:'+natural+'px;transform-origin:top left;';
            // V2.654: the fallback Category Breakdown (gauge grids) gets the same stage-covering layout search as the live-card copy.
            const gaugeGrids=best.bad===0&&page.classList.contains('ar-slide-category')?[...content.querySelectorAll('.ar-gauges')]:[];
            if(gaugeGrids.length&&content.firstElementChild) {
                const setWidth=width=>{content.style.width=width+'px';};
                const chosen=fillGauges({grids:gaugeGrids,card:content.firstElementChild,content,setWidth,baseWidth:natural,cap:1.9});
                natural=chosen.width;
                page.dataset.arColumns=String(chosen.columns||getComputedStyle(gaugeGrids[0]).gridTemplateColumns.split(' ').length);
                page.dataset.arZoom=chosen.zoom.toFixed(1);
                content.style.width=natural+'px';
            } else if(best.bad===0) {
                const fillOf=width=>{const h=content.getBoundingClientRect().height;return h*Math.min(AREA_W/width,AREA_H/h,1.9)/AREA_H;};
                let fill=fillOf(natural);
                while(fill<0.84&&natural>840) {
                    const smaller=Math.max(840,Math.round(natural*0.88));
                    content.style.width=smaller+'px';
                    const height=content.getBoundingClientRect().height;
                    if(collisions(content)||height*Math.min(AREA_W/smaller,1.9)>AREA_H*0.96){content.style.width=natural+'px';break;}
                    natural=smaller;fill=fillOf(natural);
                }
            }
            const height=content.getBoundingClientRect().height;
            if(!height)throw new Error('Report slide dimensions could not be measured. Reload after uploading all report files.');
            const scale=Math.min(AREA_W/natural,AREA_H/height,1.9);
            if(scale<0.6){const dense=new Error('This selection is too dense for readable slides. Reduce the selected years/groups or choose Excel for the complete data.');dense.dense=true;throw dense;}
            const left=MARGIN+(AREA_W-natural*scale)/2,top=MARGIN+(AREA_H-height*scale)/2;
            content.style.transform='translate('+left+'px,'+top+'px) scale('+scale+')';
        }
        // A copy of a live dashboard card: same ancestors (so the dashboard CSS applies), card width = its width on the dashboard.
        // Long lists continue on the next slide (title "1 of N") with the same card, never smaller text.
        function splitLive(item) {
            if (item.kind === 'kpi') return [item];
            const box = document.createElement('div');
            box.innerHTML = item.html;
            const card = box.firstElementChild;
            card.querySelectorAll('.cov-values-scroll, .cov-company-list, [data-cov-rows], .cov-list-scroll').forEach(element => { element.style.maxHeight = 'none'; element.style.height = 'auto'; element.style.overflow = 'visible'; });
            card.querySelectorAll('thead th').forEach(cell => { cell.style.position = 'static'; });
            const groups = [{selector: 'table tbody tr', limit: 13}, {selector: '.cov-row', limit: 6}, {selector: '.cov-rank-section', limit: 3}, {selector: '.cov-category-card', limit: 12}, {selector: '.aov-row', limit: 10}, {selector: '.company-summary-row', limit: 10}];
            const group = groups.find(entry => card.querySelectorAll(entry.selector).length > entry.limit);
            if (!group) return [{...item, html: card.outerHTML}];
            const total = Math.ceil(card.querySelectorAll(group.selector).length / group.limit);
            return Array.from({length: total}, (_, index) => {
                const part = card.cloneNode(true);
                [...part.querySelectorAll(group.selector)].forEach((row, number) => {
                    if (number >= index * group.limit && number < (index + 1) * group.limit) return;
                    if (row.previousElementSibling?.classList.contains('cov-rank-caption')) row.previousElementSibling.remove();
                    row.remove();
                });
                const title = part.querySelector('h2');
                if (title) title.textContent += ' · ' + (index + 1) + ' of ' + total;
                return {...item, html: part.outerHTML};
            });
        }
        function liveSlide(item, cls) {
            const slide = makeSlide(cls);
            let parent = slide.content;
            if (item.kind === 'kpi') item = {...item, width: 980, chain: item.chain.map(entry => ({...entry, width: 980}))};
            // Amount and Records (two metric plots) sit side by side instead of one under the other; the card is made twice as wide so each plot keeps its dashboard width.
            const probe = document.createElement('div');
            probe.innerHTML = item.html;
            const plots = [...probe.querySelectorAll('.cov-plot-section')].filter(plot => !plot.classList.contains('cov-rank-section'));
            const pair = item.kind !== 'kpi' && plots.length === 2 && plots[0].parentElement === plots[1].parentElement;
            if (pair) {
                const wide = item.width * 2 - 12, delta = wide - item.width;
                item = {...item, width: wide, chain: item.chain.map(entry => ({...entry, width: (entry.width || item.width) + delta}))};
            }
            const chainElements = [];
            item.chain.forEach(entry => {
                const element = document.createElement(entry.tag);
                chainElements.push({element, width: entry.width || item.width});
                element.className = entry.cls;
                Object.entries(entry.data).forEach(([name, text]) => element.setAttribute(name, text));
                element.style.cssText = 'display:block;width:' + (entry.width || item.width) + 'px;height:auto;margin:0;padding:0;border:0;background:none;box-shadow:none;position:static;overflow:visible;';
                parent.append(element);
                parent = element;
            });
            const holder = document.createElement('div');
            holder.innerHTML = item.html;
            const card = holder.firstElementChild;
            // html2canvas misplaces an SVG whose viewBox does not start at 0 0 (the 3D semi-donut), so those are shifted into a 0 0 viewBox first.
            card.querySelectorAll('svg[viewBox]').forEach(svg => {
                const box = svg.getAttribute('viewBox').trim().split(/[s,]+/).map(Number);
                if (box.length !== 4 || box.some(number => !isFinite(number)) || (!box[0] && !box[1])) return;
                const group = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                group.setAttribute('transform', 'translate(' + (-box[0]) + ' ' + (-box[1]) + ')');
                while (svg.firstChild) group.append(svg.firstChild);
                svg.append(group);
                svg.setAttribute('viewBox', '0 0 ' + box[2] + ' ' + box[3]);
            });
            Object.entries(item.vars).forEach(([name, text]) => card.style.setProperty(name, text));
            card.style.cssText += ';width:' + item.width + 'px;max-width:none;margin:0;';
            if (pair) {
                const side = [...card.querySelectorAll('.cov-plot-section')].filter(plot => !plot.classList.contains('cov-rank-section'));
                const host = side[0].parentElement;
                host.style.display = 'grid'; host.style.gridTemplateColumns = 'repeat(2, minmax(0, 1fr))'; host.style.gap = '28px'; host.style.alignItems = 'start';
            }
            if (item.kind === 'kpi') card.querySelectorAll('.approved-kpi-grid').forEach(grid => { grid.style.gridTemplateColumns = 'repeat(3, minmax(0, 1fr))'; grid.style.gap = '14px'; });
            if (item.adj) card.querySelectorAll('.adjustment-kpi-grid').forEach(grid => { if (grid.classList.contains('adjustment-records-grid')) return; grid.style.gridTemplateColumns = 'repeat(3, minmax(0, 1fr))'; grid.style.gap = '14px'; });
            parent.append(card);
            // The dashboard sizes these SVGs with CSS only; html2canvas needs real width / height attributes to place them.
            card.querySelectorAll('svg').forEach(svg => {
                const box = svg.getBoundingClientRect();
                if (box.width > 0 && box.height > 0) {
                    svg.setAttribute('width', String(Math.round(box.width * 100) / 100));
                    svg.setAttribute('height', String(Math.round(box.height * 100) / 100));
                    svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                }
            });
            // html2canvas draws some dashboard SVGs (the 3D semi-donut) in the wrong place, so each chart SVG becomes a plain image of itself.
            card.querySelectorAll('svg').forEach(svg => {
                const box = svg.getBoundingClientRect();
                if (!(box.width > 0 && box.height > 0)) return;
                const computed = getComputedStyle(svg);
                const copy = svg.cloneNode(true);
                copy.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
                copy.setAttribute('width', String(box.width));
                copy.setAttribute('height', String(box.height));
                // The dashboard CSS is not available inside an image, so the inherited paint settings are written on the root.
                copy.setAttribute('style', ['font-family:' + computed.fontFamily, 'color:' + computed.color, 'fill:' + computed.fill, 'stroke:' + computed.stroke, 'stroke-width:' + computed.strokeWidth, 'stroke-linecap:' + computed.strokeLinecap, 'stroke-linejoin:' + computed.strokeLinejoin, 'overflow:visible'].join(';'));
                const image = document.createElement('img');
                image.alt = '';
                image.width = box.width; image.height = box.height;
                image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(copy).replace(/currentColor/g, computed.color));
                image.style.cssText = 'display:' + (computed.display === 'inline' ? 'inline-block' : computed.display) + ';width:' + box.width + 'px;height:' + box.height + 'px;max-width:none;margin:' + computed.margin + ';';
                svg.replaceWith(image);
            });
            slide.card = card;
            slide.chainElements = chainElements;
            // V2.654: the Category Breakdown gauge grid is re-flowed to cover the stage (see fillGauges / fitLive).
            slide.categoryGrid = card.querySelector('.cov-category-gauges');
            slide.natural = item.width;
            return slide;
        }
        // V2.654: gauge-card grids (Category Breakdown: one gauge card per category) are laid out to cover the whole 1840x1000 stage, not
        // just scaled. A 2x2 grid is nearly square and a 4-column row is 3:1, so neither fills a 16:9 slide. The search below tries
        // columns x card width x text zoom, measures the real card box and keeps the layout that covers the most of the stage. Text and
        // gauge sizes are zoomed with inline styles (no CSS zoom / transform, which html2canvas draws unreliably); data is never touched.
        // Used for the live-card copy (fitLive) and for the fallback renderer's .ar-gauges grids (fitSlide).
        const zoomBases = new WeakMap();
        function zoomGauges(grids, zoom) {
            const items = grids.flatMap(grid => [...grid.querySelectorAll('*')]).filter(element => !element.closest('svg'));
            const px = value => { const number = parseFloat(value); return Number.isFinite(number) ? number : null; };
            items.forEach(element => {
                if (zoomBases.has(element)) return;
                const css = getComputedStyle(element);
                const base = {font: px(css.fontSize), mt: px(css.marginTop), mb: px(css.marginBottom), pt: px(css.paddingTop), pb: px(css.paddingBottom), rg: px(css.rowGap), cg: px(css.columnGap)};
                if (element.tagName === 'IMG' || element.classList.contains('ar-gauge-drawing')) { base.w = px(css.width); base.h = px(css.height); }
                if (element.classList.contains('cov-cat-bar')) { base.h = px(css.height); base.mw = px(css.maxWidth); }
                if (css.position === 'absolute') base.bottom = px(css.bottom);
                if (element.classList.contains('cov-cat-year')) base.col = px(css.gridTemplateColumns);
                zoomBases.set(element, base);
            });
            const size = value => (value * zoom).toFixed(2) + 'px';
            items.forEach(element => {
                const base = zoomBases.get(element), style = element.style;
                if (base.font) style.fontSize = size(base.font);
                if (base.mt !== null) style.marginTop = size(base.mt);
                if (base.mb !== null) style.marginBottom = size(base.mb);
                if (base.pt !== null) style.paddingTop = size(base.pt);
                if (base.pb !== null) style.paddingBottom = size(base.pb);
                if (base.rg !== null) style.rowGap = size(base.rg);
                if (base.cg !== null) style.columnGap = size(base.cg);
                if (base.bottom !== undefined && base.bottom !== null) style.bottom = size(base.bottom);
                if (base.w) style.setProperty('width', size(base.w), 'important');
                if (base.h) style.setProperty('height', size(base.h), 'important');
                if (base.mw) style.maxWidth = size(base.mw);
                if (base.col) style.gridTemplateColumns = size(base.col) + ' minmax(0, 1fr)';
                // A chart image keeps side margins from the card width it was cut at; centring is left to its flex / block parent.
                if (element.tagName === 'IMG') { style.marginLeft = '0px'; style.marginRight = '0px'; }
            });
        }
        // grids: the gauge grids inside `card`; setWidth(px) sets the card width (the caller keeps ancestors in step); baseWidth: current width.
        // Returns {width, columns, zoom} of the layout it left in place (zoom 1 and columns 0 when the starting layout is kept).
        function fillGauges({grids, card, content, setWidth, baseWidth, cap}) {
            const first = grids[0];
            const count = Math.max(...grids.map(grid => grid.children.length));
            const startColumns = first.style.gridTemplateColumns;
            const gap = parseFloat(getComputedStyle(first).columnGap) || 16;
            const measure = () => {
                const box = card.getBoundingClientRect();
                if (!box.width || !box.height) return null;
                const scale = Math.min(AREA_W / box.width, AREA_H / box.height, cap);
                return {scale, fill: Math.min(1, box.width * scale / AREA_W) * Math.min(1, box.height * scale / AREA_H)};
            };
            const columnsOf = columns => { grids.forEach(grid => { grid.style.gridTemplateColumns = 'repeat(' + columns + ', minmax(0, 1fr))'; }); };
            setWidth(baseWidth);
            const start = measure();
            if (!count || !start) return {width: baseWidth, columns: 0, zoom: 1};
            const startBad = collisions(content);
            const baseCell = Math.max(200, first.children[0].getBoundingClientRect().width);
            // How far the grid grows per px of card width (1 for a plain card, about 0.5 when two metric columns share the card).
            const grid0 = first.clientWidth;
            setWidth(baseWidth + 100);
            const slope = Math.max(0.2, (first.clientWidth - grid0) / 100);
            setWidth(baseWidth);
            const widthFor = (columns, cell) => baseWidth + (columns * cell + gap * (columns - 1) - grid0) / slope;
            const layouts = [];
            for (const zoom of [1, 1.2, 1.4, 1.7, 2, 2.3]) {
                zoomGauges(grids, zoom);
                for (let columns = 1; columns <= Math.min(8, count); columns++) {
                    columnsOf(columns);
                    for (const wide of [1, 1.2, 1.4, 1.6, 1.8, 2, 2.2, 2.5, 2.8, 3.2]) {
                        const width = Math.round(widthFor(columns, baseCell * zoom * wide));
                        if (width < 200 || width > 6000) continue;
                        setWidth(width);
                        const result = measure();
                        // Text may not end up much smaller on the slide than it is in the starting layout.
                        if (!result || result.scale < 0.7 || result.scale * zoom < start.scale * 0.75) continue;
                        // Wide cells are only used as far as needed to match the 16:9 shape and empty grid cells are avoided (small penalties); bigger text is preferred.
                        const cells = columns * Math.ceil(count / columns);
                        layouts.push({zoom, columns, width, fill: result.fill, score: result.fill + 0.04 * result.scale * zoom - 0.05 * (wide - 1) - 0.25 * (cells - count) / cells});
                    }
                }
            }
            layouts.sort((a, b) => b.score - a.score);
            for (const layout of layouts.slice(0, 8)) {
                if (layout.fill < start.fill + 0.02) break;
                zoomGauges(grids, layout.zoom); columnsOf(layout.columns); setWidth(layout.width);
                if (collisions(content) <= startBad) return layout;
            }
            zoomGauges(grids, 1);
            grids.forEach(grid => { grid.style.gridTemplateColumns = startColumns; });
            setWidth(baseWidth);
            return {width: baseWidth, columns: 0, zoom: 1};
        }
        function reflowCategory(slide) {
            const {content, card, categoryGrid: grid} = slide;
            const base = Math.round(card.getBoundingClientRect().width);
            const setWidth = width => {
                card.style.width = width + 'px';
                (slide.chainElements || []).forEach(entry => { entry.element.style.width = (entry.width + (width - base)) + 'px'; });
            };
            const chosen = fillGauges({grids: [grid], card, content, setWidth, baseWidth: base, cap: 2.6});
            slide.page.dataset.arColumns = String(chosen.columns || getComputedStyle(grid).gridTemplateColumns.split(' ').length);
            slide.page.dataset.arZoom = chosen.zoom.toFixed(1);
        }
        function fitLive(slide) {
            const {content, card} = slide;
            content.style.cssText = 'position:absolute;left:0;top:0;width:auto;transform-origin:top left;';
            if (slide.categoryGrid) reflowCategory(slide);
            const box = card.getBoundingClientRect(), origin = content.getBoundingClientRect();
            if (!box.height || !box.width) throw new Error('Report slide dimensions could not be measured. Reload after uploading all report files.');
            const scale = Math.min(AREA_W / box.width, AREA_H / box.height, 2.6);
            const left = MARGIN + (AREA_W - box.width * scale) / 2 - (box.left - origin.left) * scale;
            const top = MARGIN + (AREA_H - box.height * scale) / 2 - (box.top - origin.top) * scale;
            content.style.transform = 'translate(' + left + 'px,' + top + 'px) scale(' + scale + ')';
            // How much of the slide the card covers (1 = fills the stage); visible in the browser console for checking slide sizes.
            // arFill = area; arWidth / arHeight = share of the 1840x1000 stage in each direction (one should be ~100%, the other 85%+).
            slide.page.dataset.arScale = scale.toFixed(2);
            slide.page.dataset.arWidth = Math.round(box.width * scale / AREA_W * 100) + '%';
            slide.page.dataset.arHeight = Math.round(box.height * scale / AREA_H * 100) + '%';
            slide.page.dataset.arFill = Math.round(box.width * scale * box.height * scale / (AREA_W * AREA_H) * 100) + '%';
            try { console.info('[ORDESK report] slide ' + number + ' ' + (slide.page.className.match(/ar-slide-(\w+)/)?.[1] || '') + ': scale ' + scale.toFixed(2) + ', fill ' + slide.page.dataset.arFill + ' (w ' + slide.page.dataset.arWidth + ', h ' + slide.page.dataset.arHeight + ')' + (slide.page.dataset.arColumns ? ', columns ' + slide.page.dataset.arColumns + ', zoom ' + slide.page.dataset.arZoom : '')); } catch (_) { /* console is optional */ }
        }
        async function capture(slide,natural,fit) {
            await Promise.all([...slide.page.querySelectorAll('img')].map(image=>image.decode?Promise.race([image.decode().catch(()=>{}),new Promise(resolve=>setTimeout(resolve,2500))]):Promise.resolve()));
            if(document.fonts?.ready)await document.fonts.ready;
            try { (fit||fitSlide)(slide,natural); }
            catch(error) { const wrapped=new Error('Report slide '+number+': '+String(error.message||'Layout could not be measured.'));wrapped.dense=Boolean(error.dense);throw wrapped; }
            try { return await window.html2canvas(slide.page,{scale:1.5,width:1920,height:1080,backgroundColor:'#ffffff',logging:false,windowWidth:2000,windowHeight:1200,scrollX:0,scrollY:0,useCORS:false,allowTaint:false,removeContainer:true}); }
            catch(error) { throw new Error('Report slide '+number+' image: '+String(error.message||'Image rendering failed.').slice(0,240)); }
        }
        // V2.656: Adjustment deck = the same engine as Charges (live copy of each dashboard panel, same fit / fill, long lists continue on the next slide).
        async function* adjustmentDeck() {
            let made = 0;
            for (const spec of ADJ_PANELS) {
                const item = snapshot.adjustmentLive[spec.key];
                if (!item) continue;
                for (const part of splitLive(item)) {
                    made += 1;
                    const slide = liveSlide(part, 'ar-slide-' + spec.key.replace(/-/g, '_') + ' ar-slide-live');
                    yield await capture(slide, part.width, fitLive);
                }
            }
            if (!made) throw new Error('No Adjustment panels are visible. Enable widgets in Management, then update the preview.');
        }
        try {
            if(document.fonts?.ready)await document.fonts.ready;
            if (snapshot.adjustmentLive) { yield* adjustmentDeck(); return; }
            const live = await resolveLive(snapshot.liveRoot, snapshot.live);
            let slide;
            if (live.kpi) { slide = liveSlide(live.kpi, 'ar-slide-kpi ar-slide-live'); yield await capture(slide, live.kpi.width, fitLive); }
            else {
            slide=makeSlide('ar-slide-kpi');
            const kpiCard=document.createElement('section');kpiCard.className='ar-card ar-slide-card ar-section-kpi';
            kpiCard.innerHTML='<h2>'+escape(parts.kpi.title||'Key Indicators')+'</h2>'+withPeso(kpiPesoSetting(),()=>kpis(parts.kpi,snapshot.series));
            slide.content.append(kpiCard);
            yield await capture(slide,1100);
            }
            for(const key of ['trend','category','business']) {
                if (live[key]) { for (const part of splitLive(live[key])) { slide = liveSlide(part, 'ar-slide-' + key + ' ar-slide-live'); yield await capture(slide, part.width, fitLive); } continue; }
                slide=makeSlide('ar-slide-'+key);
                slide.content.append(cardFor(key,1200,460));
                yield await capture(slide,1200);
            }
            for(const key of ['summary','area','branch']) {
                if (live[key]) { for (const part of splitLive(live[key])) { slide = liveSlide(part, 'ar-slide-' + key + ' ar-slide-live'); yield await capture(slide, part.width, fitLive); } continue; }
                // A slide that is still too dense is split in two (more slides, never smaller text).
                const queue=chunksFor(key);
                const renumber=()=>queue.forEach((item,index)=>{item.suffix=queue.length>1?' · '+(index+1)+' of '+queue.length:'';item.last=index===queue.length-1;});
                for(let index=0;index<queue.length;) {
                    const chunk=queue[index];
                    slide=makeSlide('ar-slide-'+key);
                    slide.content.append(cardFor(key,1200,420,{rows:chunk.rows,suffix:chunk.suffix,totals:chunk.last}));
                    let shot;
                    try { shot=await capture(slide,1200); }
                    catch(error) {
                        const rows=chunk.rows||sortedRows(parts[key],snapshot.charts[key]);
                        if(!error.dense||rows.length<2)throw error;
                        const half=Math.ceil(rows.length/2);
                        queue.splice(index,1,{rows:rows.slice(0,half)},{rows:rows.slice(half)});
                        renumber();continue;
                    }
                    yield shot;index++;
                }
            }
            for(let pageIndex=0;pageIndex<cardLayout.pageCount;pageIndex++) {
                slide=makeSlide('ar-slide-companies');
                const title=document.createElement('h2');title.className='ar-slide-title';
                title.textContent='Company KPI Cards'+(cardLayout.pageCount>1?' · '+(pageIndex+1)+' of '+cardLayout.pageCount:'');
                slide.content.append(title);
                slide.content.insertAdjacentHTML('beforeend',companyStrip(cardLayout));slide.content.append(companyGrid(cardLayout,pageIndex));
                slide.content.insertAdjacentHTML('beforeend',companyNote(cardLayout));
                yield await capture(slide,1840);
            }
        } finally {staging.remove();}
    }
    // V2.656: Adjustment Audit Report. Slides follow the page order of the dashboard tabs; every slide is a live copy of the dashboard panel.
    const aovPanel = id => doc => doc.querySelector('[data-aov-id="' + id + '"]')?.closest('section.panel');
    const headed = pattern => doc => [...doc.querySelectorAll('section.panel')].find(panel => pattern.test((panel.querySelector('h2')?.textContent || '').replace(/\s+/g, ' ').trim()));
    const ADJ_PANELS = [
        {key: 'kpi', workspace: 'overview', kind: 'kpi', find: doc => doc.querySelector('.adjustment-kpi-panel')},
        {key: 'summary', workspace: 'overview', find: aovPanel('summary')},
        {key: 'business-group', workspace: 'overview', find: aovPanel('business-group')},
        {key: 'calculation', workspace: 'trends', find: headed(/^(Monthly|Quarterly) Calculation$/)},
        {key: 'company', workspace: 'location_company', find: aovPanel('company')},
        {key: 'company-summary', workspace: 'location_company', find: doc => doc.querySelector('#company-summary')},
        {key: 'locations', workspace: 'location_company', find: aovPanel('locations')},
        {key: 'business-group-breakdown', workspace: 'location_company', find: aovPanel('business-group-breakdown')},
        {key: 'type', workspace: 'analysis', find: aovPanel('type')},
        {key: 'reason', workspace: 'analysis', find: aovPanel('reason')},
        {key: 'category', workspace: 'analysis', find: aovPanel('category')},
        {key: 'management', workspace: 'management', find: headed(/^Management Summary$/)},
        {key: 'warehouse', workspace: 'management', find: aovPanel('warehouse')},
        {key: 'source', workspace: 'management', find: aovPanel('source')}
    ];
    const ADJ_CHARTS = ['summary', 'business-group', 'company', 'locations', 'business-group-breakdown', 'type', 'reason', 'category', 'warehouse', 'source'];
    const ADJ_CHOICES = {type: ['bar', 'horizontal', 'line', 'gauge', 'table'], metric: ['qty', 'sku', 'records', 'both'], display: ['total', 'percent', 'both'], barStyle: ['extruded', 'deep', 'floor', 'flat'], donutStyle: ['tilt', 'face', 'deep', 'flat'], highlight: ['on', 'off'], period: ['monthly', 'quarterly']};
    // Settings each Adjustment chart starts from: the dashboard card on screen first, then what the dashboard saved for it, then its default.
    // Type 'auto' = "as the dashboard draws it" (the default depends on how many rows the card has, which only its own tab knows).
    function adjustmentSettings(root) {
        const context = JSON.parse(root.dataset.reportContext);
        const result = {};
        ADJ_CHARTS.forEach(key => {
            const setting = {type: 'auto', metric: 'qty', display: ['summary', 'business-group'].includes(key) ? 'both' : 'total', barStyle: 'extruded', donutStyle: 'tilt', highlight: 'on', period: 'monthly',
                colors: {qty: '#4c80df', negative: '#c65054', sku: '#8054cc', records: '#2f8f6b'}, source: 'Report default'};
            const take = (name, value) => { if (ADJ_CHOICES[name].includes(value)) setting[name] = value; };
            try {
                const saved = JSON.parse(localStorage.getItem(['ordesk.adjustment.visual.v617', context.accountId || 0, key].join(':')) || 'null');
                if (saved && typeof saved === 'object') {
                    ['type', 'metric', 'display', 'barStyle', 'donutStyle', 'highlight'].forEach(name => take(name, saved[name]));
                    take('period', saved.pmode);
                    Object.keys(setting.colors).forEach(name => { if (/^#[0-9a-f]{6}$/i.test(saved.colors?.[name] || '')) setting.colors[name] = saved.colors[name]; });
                    setting.source = 'Saved dashboard settings';
                }
            } catch (_) { /* Valid defaults remain available if storage is unavailable. */ }
            const panel = aovPanel(key)(root);
            if (panel) {
                take('type', panel.dataset.aovChartType);
                take('metric', panel.querySelector('[data-aov-metric][aria-pressed="true"]')?.dataset.aovMetric);
                take('display', panel.querySelector('[data-aov-display][aria-pressed="true"]')?.dataset.aovDisplay);
                take('highlight', panel.querySelector('[data-aov-hi][aria-pressed="true"]')?.dataset.aovHi);
                take('period', panel.querySelector('[data-aov-pmode][aria-pressed="true"]')?.dataset.aovPmode);
                take('barStyle', panel.querySelector('[data-aov-bar-style]')?.value);
                take('donutStyle', panel.querySelector('[data-aov-donut-style]')?.value);
                panel.querySelectorAll('[data-aov-color]').forEach(input => { if (setting.colors[input.dataset.aovColor] !== undefined && /^#[0-9a-f]{6}$/i.test(input.value)) setting.colors[input.dataset.aovColor] = input.value; });
                setting.source = 'Current tab';
            }
            result[key] = setting;
        });
        return result;
    }
    // Only what the reader changed in the Report pages editor is applied; everything else stays exactly as the dashboard draws it.
    function adjustmentOverrides(settings, baseline) {
        const out = {};
        Object.keys(settings || {}).forEach(key => {
            const diff = {}, now = settings[key], was = baseline[key] || {};
            ['type', 'metric', 'display', 'barStyle', 'donutStyle', 'highlight', 'period'].forEach(name => { if (now[name] && now[name] !== 'auto' && now[name] !== was[name]) diff[name] = now[name]; });
            Object.keys(now.colors || {}).forEach(name => { if (now.colors[name] !== was.colors?.[name]) (diff.colors = diff.colors || {})[name] = now.colors[name]; });
            if (Object.keys(diff).length) out[key] = diff;
        });
        return out;
    }
    function adjustmentLive(root, overrides, extract) {
        const specs = {};
        ADJ_PANELS.forEach(spec => { specs[spec.key] = {workspace: spec.workspace, kind: spec.kind, find: spec.find, override: overrides[spec.key]}; });
        return resolveLive(root, specs, {parallel: true, lockStorage: true, extract}).then(live => { if (live.kpi) live.kpi.adj = true; return live; });
    }
    window.ORDESKChargesAuditReports = {eligible,sources,snapshot,render,overviewSettings,cardSettings,adjustmentSettings,adjustmentOverrides,adjustmentLive,adjustmentOrder:ADJ_PANELS.map(spec => spec.key)};
})();


(function () {
    'use strict';

    const scriptUrl = new URL(document.currentScript.src, window.location.href);
    const palette = { positive: '#4d82dd', negative: '#c55353', sku: '#8056cd', records: '#168a86' };
    const dependencies = new Map();

    function text(element) {
        return element ? element.textContent.replace(/\s+/g, ' ').trim() : '';
    }

    function ownText(element) {
        if (!element) return '';
        const copy = element.cloneNode(true);
        copy.querySelectorAll('small, svg, button').forEach(child => child.remove());
        return text(copy);
    }

    function numeric(value) {
        if (value === undefined || value === null || value === '' || value === '—') return null;
        const cleaned = String(value).replace(/[,₱\s]/g, '').replace(/^\((.*)\)$/, '-$1');
        return /^-?\d+(?:\.\d+)?$/.test(cleaned) ? Number(cleaned) : null;
    }

    function sourceValue(element) {
        const value = element?.matches('[data-total]') ? element : element?.querySelector('[data-total]');
        return numeric(value ? value.dataset.total : ownText(element));
    }

    function percentage(element) {
        const value = element?.matches('[data-percent]') ? element : element?.querySelector('[data-percent]');
        return value ? numeric(value.dataset.percent.replace('%', '')) : null;
    }

    function selectedText(panel, attribute) {
        return text(panel.querySelector('[' + attribute + '][aria-pressed="true"]'));
    }

    function colors(panel) {
        const color = (selector, fallback) => {
            const element = panel.querySelector(selector);
            return element ? getComputedStyle(element).backgroundColor : fallback;
        };
        return {
            positive: panel.querySelector('[data-chart-color-series="positive"]')?.value || color('.summary-period-plot:not(.negative) .summary-primary-series .summary-period-bar, [data-location-qty]:not([data-location-qty^="-"]) [data-location-bar="qty"], [data-graph-sign="positive"]', palette.positive),
            negative: panel.querySelector('[data-chart-color-series="negative"]')?.value || color('.summary-period-plot.negative .summary-primary-series .summary-period-bar, [data-location-qty^="-"] [data-location-bar="qty"], [data-graph-sign="negative"]', palette.negative),
            sku: panel.querySelector('[data-chart-color-series="sku"]')?.value || color('.summary-secondary-series .summary-period-bar, [data-location-bar="sku"], [data-company-summary-bar="sku"]', palette.sku),
            records: panel.querySelector('[data-chart-color-series="records"]')?.value || palette.records
        };
    }

    function metricColumns(includeRecords) {
        const columns = [
            { key: 'label', label: 'Period / Group' },
            { key: 'qty', label: 'Qty', numeric: true, percentKey: 'qtyPct' },
            { key: 'sku', label: 'SKU', numeric: true, percentKey: 'skuPct' }
        ];
        if (includeRecords) columns.push({ key: 'records', label: 'Records', numeric: true });
        return columns;
    }

    function extractPanel(panel, root, context) {
        const heading = panel.querySelector('h2');
        const block = {
            title: text(heading) || 'KPI Summary',
            subtitle: text(panel.querySelector('.panel-head .sub')),
            columns: [],
            rows: [],
            chart: null,
            display: panel.dataset.recordDisplay || root.dataset.recordDisplay || 'total'
        };
        const choice = {
            metric: panel.dataset.summaryMetric || 'qty',
            display: panel.dataset.recordDisplay || root.dataset.recordDisplay || 'total',
            colors: colors(panel)
        };
        const caption = panel.querySelector('[data-company-period-caption], [data-local-period-caption]');
        if (caption) {
            block.subtitle += ' · ' + text(caption).split(' · ')[0];
        }

        // V2.598: panels drawn by the Adjustment chart engine publish exactly what is on screen in
        // data-adj-shown, so the report uses the same rows, metrics and order the reader sees.
        const adjustmentChart = panel.querySelector('[data-adj-shown]');
        if (adjustmentChart) {
            let shown = null;
            try { shown = JSON.parse(adjustmentChart.dataset.adjShown); } catch (_) { shown = null; }
            if (shown && Array.isArray(shown.rows) && Array.isArray(shown.metricDefs)) {
                const keys = shown.metricDefs.map(def => def.key);
                const bases = {};
                keys.forEach(key => {
                    bases[key] = shown.rows.reduce((total, row) => total + (row[key] === null || row[key] === undefined ? 0 : Math.abs(Number(row[key]))), 0);
                });
                block.columns = [{ key: 'label', label: shown.seriesNoun === 'group' ? 'Group' : 'Period' }].concat(
                    shown.metricDefs.map(def => ({ key: def.key, label: def.label, numeric: true, percentKey: def.key + 'Pct' }))
                );
                block.rows = shown.rows.map(row => {
                    const out = { label: row.full_label || row.label };
                    keys.forEach(key => {
                        const value = row[key] === null || row[key] === undefined ? null : Number(row[key]);
                        out[key] = value;
                        out[key + 'Pct'] = value === null || bases[key] <= 0 ? '' : (100 * value / bases[key]).toFixed(2) + '%';
                    });
                    return out;
                });
                if (shown.period) block.subtitle += ' · ' + shown.period;
                choice.metric = shown.metric === 'both' ? 'qty' : shown.metric;
                choice.display = shown.display || choice.display;
                block.display = choice.display;
                block.chart = choice;
                return block;
            }
        }

        if (panel.classList.contains('adjustment-kpi-panel')) {
            block.title = 'KPI Summary';
            block.columns = [{ key: 'label', label: 'Indicator' }, { key: 'value', label: 'Value', numeric: true, percentKey: 'valuePct' }, { key: 'basis', label: 'Basis' }];
            panel.querySelectorAll('.adjustment-kpi-grid').forEach((grid, index) => {
                grid.querySelectorAll('.adjustment-kpi').forEach(card => {
                    const body = card.querySelector('div');
                    const label = text(body?.querySelector('span'));
                    block.rows.push({
                        label: /^(Total )?Records$/.test(label) ? label : (grid.classList.contains('adjustment-sku-grid') ? 'SKU · ' : grid.hasAttribute('data-label-plain') ? '' : 'Quantity · ') + label,
                        value: sourceValue(body?.querySelector('strong')),
                        valuePct: percentage(body?.querySelector('strong')),
                        basis: text(body?.querySelector('small'))
                    });
                });
            });
        } else if (panel.querySelector('[data-summary-graph-period]')) {
            const hasRecords = panel.hasAttribute('data-summary-records');
            block.columns = metricColumns(false);
            if (hasRecords) block.columns.push({key:'records',label:'Records',numeric:true,percentKey:'recordsPct'});
            [...panel.querySelectorAll('[data-summary-graph-period]')].filter(plot => panel.dataset.summaryDomain || !(plot.closest('.summary-period-card') || {}).hidden).forEach(plot => {
                block.rows.push({
                    label: plot.dataset.periodTitle || text(plot.nextElementSibling),
                    qty: plot.dataset.qtyAvailable === '0' ? null : numeric(plot.dataset.qty),
                    sku: plot.dataset.skuAvailable === '0' ? null : numeric(plot.dataset.sku),
                    qtyPct: numeric((plot.dataset.qtyPercent || '').replace('%', '')),
                    skuPct: numeric((plot.dataset.skuPercent || '').replace('%', '')),
                    records: hasRecords && plot.dataset.recordsAvailable !== '0' ? numeric(plot.dataset.records) : null,
                    recordsPct: hasRecords && plot.dataset.recordsAvailable !== '0' ? numeric((plot.dataset.recordsPercent || '').replace('%', '')) : null
                });
            });
            block.chart = choice;
        } else if (panel.querySelector('[data-location-row]')) {
            block.columns = metricColumns(true);
            if(panel.hasAttribute('data-summary-records'))block.columns.find(c=>c.key==='records').percentKey='recordsPct';
            const elements = [...panel.querySelectorAll('[data-location-row]')];
            const recordBase = elements.reduce((sum,row)=>sum+(numeric(row.dataset.locationRecords)||0),0);
            const qtyBase = elements.reduce((sum, row) => sum + (row.dataset.locationQtyAvailable === '0' ? 0 : Math.abs(numeric(row.dataset.locationQty) || 0)), 0);
            const skuBase = elements.reduce((sum, row) => sum + (row.dataset.locationSkuAvailable === '0' ? 0 : numeric(row.dataset.locationSku) || 0), 0);
            elements.forEach(row => {
                const qty = row.dataset.locationQtyAvailable === '0' ? null : numeric(row.dataset.locationQty);
                const sku = row.dataset.locationSkuAvailable === '0' ? null : numeric(row.dataset.locationSku);
                block.rows.push({
                    label: ownText(row.querySelector('.hbar-name')),
                    qty, sku,
                    qtyPct: qty === null ? null : qtyBase ? 100 * qty / qtyBase : 0,
                    skuPct: sku === null ? null : skuBase ? 100 * sku / skuBase : 0,
                    records: sourceValue(row.querySelector('.location-records')),
                    recordsPct: recordBase?100*(numeric(row.dataset.locationRecords)||0)/recordBase:0
                });
            });
            block.chart = choice;
        } else if (panel.querySelector('[data-company-summary-name]')) {
            block.columns = metricColumns(true);
            const company = root.querySelector('[data-summary-domain="company"]');
            const plots = new Map([...company?.querySelectorAll('[data-summary-graph-period]') || []].map(plot => [plot.dataset.periodTitle, plot]));
            panel.querySelectorAll('[data-company-summary-name]').forEach(row => {
                const plot = plots.get(row.dataset.companySummaryName);
                block.rows.push({
                    label: row.dataset.companySummaryName,
                    qty: plot?.dataset.qtyAvailable === '0' ? null : numeric(plot?.dataset.qty),
                    sku: plot?.dataset.skuAvailable === '0' ? null : numeric(plot?.dataset.sku),
                    qtyPct: numeric((plot?.dataset.qtyPercent || '').replace('%', '')),
                    skuPct: numeric((plot?.dataset.skuPercent || '').replace('%', '')),
                    records: sourceValue(row.querySelector('[data-company-summary-records]'))
                });
            });
            block.chart = { metric: company?.dataset.summaryMetric || 'qty', display: company?.dataset.recordDisplay || 'total', colors: colors(panel) };
        } else if (panel.querySelector('table')) {
            const table = panel.querySelector('table');
            block.columns = [...table.querySelectorAll('thead th')].map((cell, index) => ({ key: 'c' + index, label: text(cell) }));
            table.querySelectorAll('tbody tr').forEach(row => {
                const cells = [...row.querySelectorAll('td')];
                if (cells.length !== block.columns.length) return;
                const result = {};
                cells.forEach((cell, index) => {
                    const value = sourceValue(cell);
                    result['c' + index] = index > 0 && value !== null ? value : text(cell);
                    if (index > 0 && value !== null) block.columns[index].numeric = true;
                    const share = percentage(cell);
                    if (share !== null) {
                        block.columns[index].percentKey = 'p' + index;
                        result['p' + index] = share;
                    }
                });
                block.rows.push(result);
            });
        } else if (panel.querySelector('.summary-box')) {
            block.columns = [{ key: 'label', label: 'Indicator' }, { key: 'value', label: 'Value', numeric: true }, { key: 'basis', label: 'Context' }];
            panel.querySelectorAll('.summary-box').forEach(box => {
                block.rows.push({ label: text(box.querySelector('span')), value: sourceValue(box.querySelector('b')), basis: text(box.querySelector('small')) });
            });
        } else {
            block.columns = metricColumns(true);
            panel.querySelectorAll('.hbar-row, .rank-row:not(.rank-head), .breakdown-row:not(.breakdown-head)').forEach(row => {
                const name = row.querySelector('.hbar-name, .breakdown-name') || row.querySelector('b');
                const value = row.querySelector('.hbar-value, strong');
                const skuText = text(row.querySelector('.hbar-name small')).match(/SKU:\s*([\d,.-]+)/i);
                const cells = [...row.children];
                const sku = skuText ? numeric(skuText[1]) : row.matches('.rank-row, .breakdown-row') ? sourceValue(cells[row.matches('.rank-row') ? 2 : 1]) : null;
                block.rows.push({
                    label: ownText(name),
                    qty: sourceValue(value),
                    qtyPct: percentage(value),
                    sku,
                    skuPct: sku === null ? null : context.skuTotal ? 100 * sku / context.skuTotal : 0,
                    records: numeric((text(name?.querySelector('small')).match(/([\d,]+) records/) || [])[1])
                });
            });
            if (block.rows.length) block.chart = choice;
        }
        if (block.chart) {
            block.subtitle += ' · Graph Data: ' + (selectedText(panel, 'data-adjustment-graph-metric') || block.chart.metric.toUpperCase());
            block.subtitle += ' · Display: ' + ({ total: 'Total', percent: '%', both: 'Total + %' }[block.chart.display] || 'Total');
        }
        if (!block.rows.length) block.empty = text(panel.querySelector('.empty')) || 'No data match the current filters.';
        return block;
    }

    function collectSnapshot(root) {
        if (!root || root.getAttribute('aria-busy') === 'true') throw new Error('Wait for the dashboard to finish loading.');
        const context = JSON.parse(root.dataset.reportContext || '{}');
        if (context.version !== 1 || !context.sections || !['adjustment','charges','dorm','audit_calendar'].includes(context.module) || context.workspace !== root.dataset.workspace) {
            throw new Error('Reload the dashboard before downloading this report.');
        }
        const generated = new Date();
        context.generated = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', dateStyle: 'long', timeStyle: 'short' }).format(generated);
        context.filenameStamp = generated.toISOString().replace(/[:.]/g, '-');
        context.chartView = context.module === 'charges' ? context.chartView : root.dataset.dashChart === 'table' ? 'Table' : 'Bar';
        context.rootData = Object.fromEntries(Object.entries(root.dataset).filter(([key]) => key.startsWith('dash') || key === 'recordDisplay'));
        if (auditMode(root)) return window.ORDESKChargesAuditReports.snapshot(root, context, reportChartSettings);
        const panels = selectedPanels(root);
        if (!panels.length) throw new Error('Select at least one report section.');
        const blocks = panels.map(panel => {
            const block = context.module === 'charges' ? extractCharges(panel, root, context) : extractPanel(panel, root, context);
            const order = panel.querySelector('[data-dashboard-sort]');
            if (order) block.subtitle += ' · Sort: ' + order.selectedOptions[0].textContent;
            return block;
        });
        if (!blocks.length) blocks.push({ title: 'No visible widgets', columns: [], rows: [], empty: 'All widgets are hidden. Enable widgets in Management to include them in this report.' });
        const rowCount = blocks.reduce((sum, block) => sum + block.rows.length, 0);
        if (rowCount > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return { context, blocks, visualCards: visualCards(panels, blocks, context) };
    }

    function loadDependency(name) {
        if (name === 'zip' && window.JSZip) return Promise.resolve();
        if (name === 'canvas' && window.html2canvas) return Promise.resolve();
        if (name === 'pdf' && window.PDFLib) return Promise.resolve();
        if (name === 'pptx' && window.PptxGenJS) return Promise.resolve();
        if (!dependencies.has(name)) {
            const files = { canvas: 'vendor/report/html2canvas-1.4.1.min.js', zip: 'vendor/report/jszip-3.10.1.min.js', pdf: 'vendor/report/pdf-lib-1.17.1.min.js', pptx: 'vendor/report/pptxgenjs-4.0.1.min.js' };
            dependencies.set(name, new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = new URL(files[name], scriptUrl).href;
                const failure = () => {
                    clearTimeout(timeout);
                    dependencies.delete(name);
                    script.remove();
                    reject(new Error('Report assets could not load. Please reload and retry.'));
                };
                const timeout = setTimeout(failure, 20000);
                script.onload = () => { clearTimeout(timeout); resolve(); };
                script.onerror = failure;
                document.head.append(script);
            }));
        }
        return dependencies.get(name);
    }

    function xml(value) {
        return String(value ?? '').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\uFFFE\uFFFF]/g, '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' }[character]));
    }

    function columnName(index) {
        let result = '';
        for (index += 1; index > 0; index = Math.floor((index - 1) / 26)) result = String.fromCharCode(65 + (index - 1) % 26) + result;
        return result;
    }

    function excelStyle(column, value, module) {
        if (column?.percentage) return 3;
        if (typeof value !== 'number') return 0;
        if (/records|sku|count|blank quantity/i.test(column?.label || '')) return 4;
        if (module === 'charges' && /amount|charges|outstanding|settled|^Q[1-4]$|^Total$/i.test(column?.label || '')) return 5;
        return 2;
    }

    function cell(value, reference, style) {
        if (value === null || value === undefined || value === '') return '<c r="' + reference + '" s="' + style + '"/>';
        if (typeof value === 'number' && Number.isFinite(value)) return '<c r="' + reference + '" s="' + style + '"><v>' + value + '</v></c>';
        return '<c r="' + reference + '" s="' + style + '" t="inlineStr"><is><t xml:space="preserve">' + xml(value) + '</t></is></c>';
    }

    function workbookSheets(snapshot) {
        const metadataRows = [
            ['Report', 'ORDESK ' + snapshot.context.reportTitle],
            ['Workspace', snapshot.context.workspaceName],
            ['Generated (Asia/Manila)', snapshot.context.generated],
            ['Generated By', snapshot.context.generatedBy],
            ['Scope', snapshot.context.dataScope],
            ['Chart View', snapshot.context.chartView],
            ...snapshot.context.filters.map(filter => [filter.label, filter.value]),
            ...snapshot.blocks.map(block => [block.title + ' settings', block.subtitle + ' · Display: ' + (block.chart?.display || block.display)])
        ];
        const sheets = [{ name: 'Summary', columns: [{ label: 'Field' }, { label: 'Value' }], rows: metadataRows }];
        const usedNames = new Set(['Summary']);
        snapshot.blocks.forEach(block => {
            const columns = [];
            block.columns.forEach(column => {
                columns.push(column);
                if (column.percentKey) columns.push({ key: column.percentKey, label: column.label + ' %', percentage: true });
            });
            let name = block.title.replace(/[\\/*?:[\]]/g, ' ').slice(0, 31) || 'Data';
            const original = name;
            let suffix = 2;
            while (usedNames.has(name)) name = original.slice(0, 27) + ' ' + suffix++;
            usedNames.add(name);
            sheets.push({
                name,
                columns: columns.length ? columns : [{ key: 'message', label: 'Message' }],
                rows: block.rows.length ? block.rows.map(row => columns.map(column => column.percentage && row[column.key] !== null && row[column.key] !== undefined ? row[column.key] / 100 : row[column.key])) : [[block.empty]]
            });
        });
        return sheets;
    }

    async function createExcel(snapshot) {
        await loadDependency('zip');
        const zip = new window.JSZip();
        const sheets = workbookSheets(snapshot);
        let types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        let workbook = '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        let relationships = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        sheets.forEach((sheet, index) => {
            const id = index + 1;
            types += '<Override PartName="/xl/worksheets/sheet' + id + '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            workbook += '<sheet name="' + xml(sheet.name) + '" sheetId="' + id + '" r:id="rId' + id + '"/>';
            relationships += '<Relationship Id="rId' + id + '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' + id + '.xml"/>';
            let content = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
            sheet.columns.forEach((column, columnIndex) => {
                const width = index === 0 ? columnIndex === 0 ? 30 : 100 : column.numeric || column.percentage ? 20 : columnIndex === 0 ? 46 : 65;
                content += '<col min="' + (columnIndex + 1) + '" max="' + (columnIndex + 1) + '" width="' + width + '" customWidth="1"/>';
            });
            content += '</cols><sheetData><row r="1" ht="28" customHeight="1">' + sheet.columns.map((column, i) => cell(column.label, columnName(i) + '1', 1)).join('') + '</row>';
            sheet.rows.forEach((row, rowIndex) => {
                const number = rowIndex + 2;
                content += '<row r="' + number + '">' + row.map((value, i) => cell(value, columnName(i) + number, excelStyle(sheet.columns[i], value, snapshot.context.module))).join('') + '</row>';
            });
            content += '</sheetData><autoFilter ref="A1:' + columnName(sheet.columns.length - 1) + Math.max(1, sheet.rows.length + 1) + '"/></worksheet>';
            zip.file('xl/worksheets/sheet' + id + '.xml', content);
        });
        relationships += '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        zip.file('[Content_Types].xml', types + '</Types>');
        zip.file('xl/workbook.xml', workbook + '</sheets></workbook>');
        zip.file('xl/_rels/workbook.xml.rels', relationships);
        zip.file('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        zip.file('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="'+(window.ORDESKChargesAuditReports?.workbookPesoOff?'#,##0.00;[Red]-#,##0.00':'₱#,##0.00;[Red]-₱#,##0.00')+'"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF244A95"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        return zip.generateAsync({ type: 'blob', compression: 'DEFLATE', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    }

    function wrappedLines(ctx, value, width) {
        const lines = [];
        let current = '';
        for (const word of String(value ?? '—').split(/\s+/)) {
            if (ctx.measureText(word).width > width) {
                if (current) lines.push(current);
                current = '';
                for (const character of word) {
                    if (ctx.measureText(current + character).width > width && current) { lines.push(current); current = ''; }
                    current += character;
                }
            } else if (ctx.measureText(current ? current + ' ' + word : word).width > width && current) {
                lines.push(current);
                current = word;
            } else current = current ? current + ' ' + word : word;
        }
        if (current) lines.push(current);
        return lines.length ? lines : [''];
    }

    const selections = new Map();
    function reportRoot() { return document.querySelector('[data-ordesk-report-root]'); }
    function selectionKey(root) {
        const context = JSON.parse(root.dataset.reportContext);
        return 'ordesk-report-v518:' + context.accountId + ':' + context.module + ':' + context.workspace;
    }
    function visiblePanels(root) {
        return [...root.querySelectorAll('[data-report-section-id]')].filter(panel => !panel.hidden && !panel.classList.contains('dash-widget-hidden') && getComputedStyle(panel).display !== 'none');
    }
    function currentSelection(root) {
        const key = selectionKey(root);
        if (!selections.has(key)) {
            let saved;
            try { saved = JSON.parse(sessionStorage.getItem(key)); } catch (_) { /* private browser storage may be unavailable */ }
            const available = visiblePanels(root).map(panel => panel.dataset.reportSectionId);
            selections.set(key, new Set(Array.isArray(saved) ? saved.filter(id => available.includes(id)) : available.slice(0, 3)));
        }
        return selections.get(key);
    }
    function remember(root) {
        try { sessionStorage.setItem(selectionKey(root), JSON.stringify([...currentSelection(root)])); } catch (_) { /* selection still works for this page */ }
    }
    function auditMode(root) {
        return Boolean(root && dialog?.open && dialog.querySelector('input[name="report-layout"]:checked')?.value === 'audit'
            && window.ORDESKChargesAuditReports?.eligible(root));
    }
    function selectedPanels(root) {
        return auditMode(root) ? window.ORDESKChargesAuditReports.sources(root)
            : visiblePanels(root).filter(panel => currentSelection(root).has(panel.dataset.reportSectionId));
    }
    let reportChartSettings = {}, reportChartBaseline = {}, reportGraph = 'trend';
    let reportGraphTypes = {trend:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},category:{gauge:'Semi-donut',bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},business:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},summary:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},branch:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},area:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'}};
    let reportGraphTitles = {trend:'Charges Trend',category:'Category Breakdown',business:'SW / Ocampos Breakdown',summary:'Charges Summary',branch:'Branch / Section Performance',area:'Area / H.O Performance'};
    /* V2.586: Page-first report options. Pick a page, then change only what that page shows. */
    let reportPageDefs = [
        {id:1, title:'Executive Overview', summary:'KPIs · Charges Trend · SW / Ocampos', graphs:['trend','business']},
        {id:2, title:'Category & Summary', summary:'Category Breakdown · Charges Summary', graphs:['category','summary']},
        {id:3, title:'Area & Branch', summary:'Area / H.O · Branch / Section', graphs:['area','branch']},
        {id:4, title:'Company KPI Cards', summary:'One card for every company', cards:true}
    ];
    let reportGraphShort = {trend:'Charges Trend', business:'SW / Ocampos', category:'Category', summary:'Charges Summary', area:'Area / H.O', branch:'Branch / Section'};
    // V2.656: the Adjustment Report pages. Same editor, same behaviour; the pages group the Adjustment dashboard tabs and the settings are the
    // panels' own Graph Options (Chart Type, Bar / Donut style, Graph Data Qty / SKU / Records, Display, period, colors).
    const adjustmentPageDefs = [
        {id:1, title:'Executive Overview', summary:'KPIs · Adjustment Summary · SW / Ocampos', graphs:['summary','business-group']},
        {id:2, title:'Trends', summary:'Monthly / Quarterly Calculation', graphs:[], note:'This page is the Monthly / Quarterly Calculation table. It follows your dashboard (Trend Period) and has no chart settings.'},
        {id:3, title:'Company & Location', summary:'Company Performance · Company Summary · Locations · SW / Ocampos Breakdown', graphs:['company','locations','business-group-breakdown']},
        {id:4, title:'Analysis', summary:'Type · Reason · Inventory Category', graphs:['type','reason','category']},
        {id:5, title:'Management', summary:'Management Summary · Warehouse · Source', graphs:['warehouse','source']}
    ];
    const adjustmentGraphShort = {summary:'Adjustment Summary','business-group':'SW / Ocampos',company:'Company Performance',locations:'Locations','business-group-breakdown':'SW / Ocampos Breakdown',type:'Type',reason:'Reason',category:'Category',warehouse:'Warehouse',source:'Source'};
    function useReportProfile() {
        if (reportModule() !== 'adjustment') return;
        reportPageDefs = adjustmentPageDefs;
        reportGraphShort = adjustmentGraphShort;
        reportGraphTitles = adjustmentGraphShort;
        reportGraphTypes = Object.fromEntries(Object.keys(adjustmentGraphShort).map(key => [key, {bar:'Bar',horizontal:'Horizontal Bar',line:'Line',gauge:'Semi-donut',table:'Table'}]));
    }
    function adjustmentControlsMarkup() {
        const switchOf = (name, pairs) => '<div class="report-chart-switch">' + pairs.map(([key, label]) => '<button type="button" data-report-setting="' + name + '" data-report-value="' + key + '">' + label + '</button>').join('') + '</div>';
        return '<div class="report-chart-editor report-page-controls" data-page-controls>'
            + '<p data-chart-source></p>'
            + '<label>Chart Type<select data-report-setting="type"></select></label>'
            + '<label data-report-bar-style hidden>Bar style<select data-report-setting="barStyle"><option value="extruded">Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>'
            + '<label data-report-donut-style hidden>Donut style<select data-report-setting="donutStyle"><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>'
            + '<fieldset data-report-highlight hidden><legend>Highlight highest</legend>' + switchOf('highlight', [['on', 'ON'], ['off', 'OFF']]) + '</fieldset>'
            + '<fieldset><legend>Graph Data</legend>' + switchOf('metric', [['qty', 'Qty'], ['sku', 'SKU'], ['records', 'Records'], ['both', 'Qty + SKU']]) + '</fieldset>'
            + '<fieldset><legend>Display</legend>' + switchOf('display', [['total', 'Total'], ['percent', '%'], ['both', 'Total + %']]) + '</fieldset>'
            + '<details class="report-more"><summary>More options</summary>'
            + '<fieldset data-report-period hidden><legend>Compare by</legend>' + switchOf('period', [['monthly', 'Monthly'], ['quarterly', 'Quarterly']]) + '</fieldset>'
            + '<details class="report-chart-colors"><summary>Colors</summary><div data-report-colors></div></details></details>'
            + '<div class="report-chart-actions"><button class="btn btn-light" type="button" data-reset-report-page>Reset graph</button><button class="btn btn-light" type="button" data-report-done>Done</button></div></div>';
    }
    let activeReportPage = 0;
    function reportEditorMarkup() {
        useReportProfile();
        const controls = `<div class="report-chart-editor report-page-controls" data-page-controls>
            <p data-chart-source></p>
            <label>Chart Type<select data-report-setting="type"></select></label>
            <label data-report-bar-style hidden>Bar style<select data-report-setting="barStyle"><option value="extruded">Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>
            <label data-report-donut-style hidden>Donut style<select data-report-setting="donutStyle"><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>
            <fieldset data-report-highlight hidden><legend>Highlight highest</legend><div class="report-chart-switch">${[['on','ON'],['off','OFF']].map(([key,label])=>`<button type="button" data-report-setting="highlight" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <fieldset data-report-axis hidden><legend>Side axis</legend><div class="report-chart-switch">${[['amount','Amount'],['percent','%']].map(([key,label])=>`<button type="button" data-report-setting="axis" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <fieldset><legend>Show</legend><div class="report-chart-switch">${[['amount','Amount'],['records','Records'],['both','Both']].map(([key,label])=>`<button type="button" data-report-setting="metric" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <fieldset><legend>Values</legend><div class="report-chart-switch">${[['total','Total'],['percent','%'],['both','Total + %']].map(([key,label])=>`<button type="button" data-report-setting="display" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <details class="report-more"><summary>More options</summary>
                <fieldset data-report-line-labels hidden><legend>Value labels</legend><div class="report-chart-switch">${[['on','ON'],['off','OFF']].map(([key,label])=>`<button type="button" data-report-setting="valueLabels" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
                <label data-report-topn hidden>Show<select data-report-setting="topN"><option value="default">Default</option><option value="10">Top 10</option><option value="20">Top 20</option><option value="50">Top 50</option><option value="all">All</option></select></label>
                <fieldset data-report-peso hidden><legend>Peso sign</legend><div class="report-chart-switch">${[['on','ON'],['off','OFF']].map(([key,label])=>`<button type="button" data-report-setting="peso" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
                <div data-report-trend-settings><label>Compare by<select data-report-setting="period"><option value="monthly">Monthly</option><option value="quarterly">Quarterly</option></select></label><label hidden>Period scope<select data-report-setting="periodScope" data-report-period-scope></select></label><label data-report-dataset-control>Data<select data-report-setting="trendData"><option value="total">Total Charges</option><option value="employee">Employee Charges</option></select></label></div>
                <label>Order<select data-report-setting="sort"><option value="default">Default order</option><option value="descending">Highest to Lowest</option><option value="ascending">Lowest to Highest</option></select></label>
                <details class="report-chart-colors"><summary>Colors</summary><div data-report-colors></div></details>
            </details>
            <div class="report-chart-actions"><button class="btn btn-light" type="button" data-reset-report-page>Reset graph</button><button class="btn btn-light" type="button" data-report-done>Done</button></div></div>`;
        const editorControls = reportModule() === 'adjustment' ? adjustmentControlsMarkup() : controls;
        const cardsControls = `<div class="report-chart-editor report-page-controls report-cards-editor">
            <p>By default this page follows what you chose in Company KPI Cards.</p>
            <label>Show<select data-report-cards="show"><option value="">Follow Company KPI Cards</option><option value="all">All companies</option><option value="active">With activity only</option></select></label>
            <label>Sort<select data-report-cards="sort"><option value="">Follow Company KPI Cards</option><option value="amount_desc">Highest amount</option><option value="amount_asc">Lowest amount</option><option value="records_desc">Most records</option><option value="name_asc">Company A–Z</option><option value="change_desc">Biggest increase (2+ years)</option><option value="change_asc">Biggest decrease (2+ years)</option></select></label>
            <label>Mini trend<select data-report-cards="trend"><option value="">Follow Company KPI Cards</option><option value="monthly">Monthly</option><option value="quarterly">Quarterly</option><option value="off">Off</option></select></label>
            <button class="btn btn-light" type="button" data-reset-report-cards>Reset this page</button></div>`;
        return `<div data-report-chart-tools hidden><h3 class="report-pages-title">Report pages</h3>
            <p class="report-chart-status" data-chart-status></p>
            <div class="report-pages">${reportPageDefs.map(page=>`<section class="report-page-card" data-report-page="${page.id}">
                <button type="button" class="report-page-head" data-report-page-toggle="${page.id}" aria-expanded="false" aria-controls="reportPageBody${page.id}"><span class="report-page-num">${page.id}</span><span class="report-page-text"><strong>${page.title}</strong><small data-page-summary>${page.summary}</small></span><span class="report-page-badge" data-page-badge hidden>Edited</span><span class="report-page-chev" aria-hidden="true"></span></button>
                <div class="report-page-body" id="reportPageBody${page.id}" data-page-body hidden>${page.cards ? cardsControls : page.note ? '<p class="report-chart-status">' + page.note + '</p>' : ''}</div></section>`).join('')}</div>
            <div hidden data-controls-store>${editorControls}</div></div>`;
    }
    function pageEdited(page) {
        if (page.cards) {
            const settings = window.ORDESKChargesAuditReports.cardSettings;
            return Boolean(settings.show || settings.sort || settings.trend);
        }
        return page.graphs.some(key => JSON.stringify(reportChartSettings[key]) !== JSON.stringify(reportChartBaseline[key]));
    }
    function updateReportPages() {
        const tools = dialog.querySelector('[data-report-chart-tools]');
        if (!tools || !currentRoot) return;
        let edited = 0;
        reportPageDefs.forEach(page => {
            const on = pageEdited(page);
            if (on) edited++;
            const badge = tools.querySelector('[data-report-page="' + page.id + '"] [data-page-badge]');
            if (badge) badge.hidden = !on;
        });
        tools.querySelector('[data-chart-status]').textContent = edited
            ? edited + ' page' + (edited === 1 ? '' : 's') + ' customized for this report. The other pages follow your dashboard.'
            : 'Every page follows your dashboard settings. Open a page to change how it looks.';
        let companyCount = NaN;
        try { companyCount = (JSON.parse(currentRoot.querySelector('[data-audit-part="company_kpi"]')?.dataset.auditModel || '{}').cards?.companies || []).length; } catch (_) { /* summary stays generic */ }
        const summary = tools.querySelector('[data-report-page="4"] [data-page-summary]');
        if (summary && companyCount > 0) summary.textContent = companyCount + ' compan' + (companyCount === 1 ? 'y' : 'ies') + ' · up to 15 cards per page';
    }
    function openReportPage(id) {
        const tools = dialog.querySelector('[data-report-chart-tools]');
        activeReportPage = id;
        tools.querySelectorAll('[data-report-page]').forEach(card => {
            const open = Number(card.dataset.reportPage) === id;
            card.classList.toggle('is-open', open);
            card.querySelector('[data-report-page-toggle]').setAttribute('aria-expanded', String(open));
            card.querySelector('[data-page-body]').hidden = !open;
        });
        const page = reportPageDefs.find(item => item.id === id);
        if (!page) return;
        if (!page.cards && page.graphs.length) {
            if (!page.graphs.includes(reportGraph)) reportGraph = page.graphs[0];
            const body = tools.querySelector('[data-report-page="' + id + '"] [data-page-body]');
            body.querySelector('[data-page-picker]')?.remove();
            if (page.graphs.length > 1) {
                const picker = element('div', 'report-page-picker');
                picker.dataset.pagePicker = '';
                picker.setAttribute('role', 'group');
                picker.setAttribute('aria-label', 'Chart on this page');
                page.graphs.forEach(key => { const button = element('button', '', reportGraphShort[key]); button.type = 'button'; button.dataset.pageGraph = key; picker.append(button); });
                body.prepend(picker);
            }
            const controls = tools.querySelector('[data-page-controls]');
            if (controls) body.append(controls);
            populateReportEditor();
        }
        // Show the page being edited when a current preview exists.
        const previewPages = dialog.querySelectorAll('.report-preview-page').length;
        if (id && previewPages) { previewIndex = Math.min(id - 1, previewPages - 1); navigatePreview(); }
    }
    function populateAdjustmentEditor() {
        const setting = reportChartSettings[reportGraph];
        if (!setting) return;
        const tools = dialog.querySelector('[data-report-chart-tools]');
        tools.querySelectorAll('[data-page-graph]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.pageGraph === reportGraph)));
        tools.querySelector('[data-chart-source]').textContent = setting.source === 'Report default' ? 'Using the dashboard default for this chart.' : 'Starts from your ' + String(setting.source).toLowerCase() + '.';
        const showFor = (selector, types) => { const holder = tools.querySelector(selector); if (holder) holder.hidden = !types.includes(setting.type); };
        showFor('[data-report-bar-style]', ['bar', 'auto']);
        showFor('[data-report-donut-style]', ['gauge']);
        showFor('[data-report-highlight]', ['table']);
        const period = tools.querySelector('[data-report-period]');
        if (period) period.hidden = reportGraph === 'summary';
        const types = tools.querySelector('[data-report-setting="type"]');
        types.replaceChildren();
        Object.entries({auto:'As the dashboard draws it',bar:'Bar',horizontal:'Horizontal Bar',line:'Line',gauge:'Semi-donut',table:'Table'})
            .filter(([key]) => key !== 'auto' || reportChartBaseline[reportGraph]?.type === 'auto')
            .forEach(([key, label]) => { const option = element('option', '', label); option.value = key; types.append(option); });
        tools.querySelectorAll('select[data-report-setting]').forEach(select => { select.value = setting[select.dataset.reportSetting]; });
        tools.querySelectorAll('button[data-report-setting]').forEach(button => button.setAttribute('aria-pressed', String(setting[button.dataset.reportSetting] === button.dataset.reportValue)));
        updateReportPages();
        const colorList = tools.querySelector('[data-report-colors]');
        colorList.replaceChildren();
        [['qty', 'Qty'], ['negative', 'Negative Qty'], ['sku', 'SKU'], ['records', 'Records']].forEach(([key, label]) => {
            const wrap = element('label', '', label), input = element('input');
            input.type = 'color'; input.value = setting.colors[key];
            input.dataset.reportColorMap = 'colors'; input.dataset.reportColorKey = key;
            input.setAttribute('aria-label', label + ' report color');
            wrap.append(input); colorList.append(wrap);
        });
    }
    function populateReportEditor() {
        if (reportModule() === 'adjustment') { populateAdjustmentEditor(); return; }
        const setting = reportChartSettings[reportGraph];
        if (!setting) return;
        const tools=dialog.querySelector('[data-report-chart-tools]');
        tools.querySelectorAll('[data-page-graph]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.pageGraph===reportGraph)));
        tools.querySelector('[data-chart-source]').textContent=setting.source==='Report default'?'Using the report default for this chart.':'Starts from your '+String(setting.source).replace(/^Saved /,'').replace(/ settings$/i,'').toLowerCase()+' settings.';
        const showFor=(selector,types)=>{const holder=tools.querySelector(selector);if(holder)holder.hidden=!types.includes(setting.type);};
        showFor('[data-report-line-labels]',['bar','line']);showFor('[data-report-bar-style]',['bar']);showFor('[data-report-donut-style]',['gauge']);showFor('[data-report-highlight]',['table']);showFor('[data-report-axis]',['bar','line']);showFor('[data-report-topn]',['bar','horizontal','table']);
        const peso=tools.querySelector('[data-report-peso]');if(peso)peso.hidden=setting.metric==='records';
        const types=tools.querySelector('[data-report-setting="type"]');types.replaceChildren();
        Object.entries(reportGraphTypes[reportGraph]).forEach(([key,label])=>{const option=element('option','',label);option.value=key;types.append(option);});
        tools.querySelectorAll('select[data-report-setting]').forEach(select=>select.value=setting[select.dataset.reportSetting]);
        tools.querySelectorAll('button[data-report-setting]').forEach(button=>button.setAttribute('aria-pressed',String(setting[button.dataset.reportSetting]===button.dataset.reportValue)));
        tools.querySelector('[data-report-trend-settings]').hidden=false;
        tools.querySelector('[data-report-dataset-control]').hidden = reportGraph !== 'trend';
        const graph=JSON.parse(currentRoot.querySelector('[data-audit-part="'+reportGraph+'"]')?.dataset.auditModel||'{}').graphChoices;
        const scope=tools.querySelector('[data-report-period-scope]');scope.replaceChildren();scope.closest('label').hidden=true;setting.periodScope='all';
        const all=element('option','','All filtered periods');all.value='all';scope.append(all);
        Object.entries(graph?.periodOptions?.[setting.period]||{}).forEach(([value,label])=>{const option=element('option','',label);option.value=value;scope.append(option);});
        if(![...scope.options].some(option=>option.value===setting.periodScope))setting.periodScope='all';scope.value=setting.periodScope;

        updateReportPages();
        const colorList=tools.querySelector('[data-report-colors]');colorList.replaceChildren();
        const addColor=(map,key,label,value)=>{
            const wrap=element('label','',label),input=element('input');input.type='color';input.value=value;
            input.dataset.reportColorMap=map;input.dataset.reportColorKey=key;input.setAttribute('aria-label',label+' report color');wrap.append(input);colorList.append(wrap);
        };
        const model=JSON.parse(currentRoot.querySelector('[data-audit-part="kpi"]')?.dataset.auditModel || '{"series":[]}');
        Object.entries(setting.colors).forEach(([key,value])=>addColor('colors',key,key==='positive'?'Positive Amount':key==='negative'?'Negative Amount':'Records',value));
        model.series.forEach((year,index)=>addColor('yearColors',year.id,year.label,setting.yearColors[year.id]||['#4c80df','#a6c2f1','#168a86','#8056cd','#d9a22b'][index%5]));
        if(reportGraph==='category') {
            const categories=JSON.parse(currentRoot.querySelector('[data-audit-part="category"]')?.dataset.auditModel || '{"rows":[]}');
            categories.rows.forEach(row=>addColor('categoryColors',row.label,row.label,setting.categoryColors[row.label]||(/lost/i.test(row.label)?'#d95b66':/^sr/i.test(row.label)?'#8054cc':/account/i.test(row.label)?'#d49c22':'#8197b5')));
        }
    }
    function resetCardSettings() {
        const settings=window.ORDESKChargesAuditReports.cardSettings;settings.show=settings.sort=settings.trend=null;
        dialog.querySelectorAll('[data-report-cards]').forEach(select=>{select.value='';});
        updateReportPages();
    }
    function initializeReportEditor() {
        if(!window.ORDESKChargesAuditReports.eligible(currentRoot))return;
        const adjustment=reportModule()==='adjustment';
        reportChartBaseline=adjustment?window.ORDESKChargesAuditReports.adjustmentSettings(currentRoot):window.ORDESKChargesAuditReports.overviewSettings(currentRoot);
        reportChartSettings=JSON.parse(JSON.stringify(reportChartBaseline));reportGraph=adjustment?reportPageDefs[0].graphs[0]:'trend';resetCardSettings();
        populateReportEditor();
    }

    async function adjustmentSnapshot(root) {
        if (!root || root.getAttribute('aria-busy') === 'true') throw new Error('Wait for the dashboard to finish loading.');
        const context = JSON.parse(root.dataset.reportContext || '{}');
        if (context.version !== 1 || !context.sections || context.module !== 'adjustment' || context.workspace !== root.dataset.workspace) throw new Error('Reload the dashboard before downloading this report.');
        const engine = window.ORDESKChargesAuditReports;
        const generated = new Date();
        context.generated = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', dateStyle: 'long', timeStyle: 'short' }).format(generated);
        context.filenameStamp = generated.toISOString().replace(/[:.]/g, '-');
        context.chartView = 'Audit Report';
        context.rootData = Object.fromEntries(Object.entries(root.dataset).filter(([key]) => key.startsWith('dash') || key === 'recordDisplay'));
        const overrides = engine.adjustmentOverrides(reportChartSettings, reportChartBaseline);
        const live = await engine.adjustmentLive(root, overrides, (panel, doc) => extractPanel(panel, doc.querySelector('[data-ordesk-report-root]') || root, context));
        if (!engine.adjustmentOrder.some(key => live[key])) throw new Error('No Adjustment panels are visible. Enable widgets in Management, then update the preview.');
        const blocks = engine.adjustmentOrder.map(key => live[key]?.block).filter(Boolean);
        if (blocks.reduce((sum, block) => sum + block.rows.length, 0) > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return {context: {...context, reportLayout: 'audit', dataScope: 'Current applied dashboard filters and visible widgets, copied from the Adjustment dashboard tabs. Dashboard records follow the existing posted-record scope.'}, blocks, visualCards: [], adjustmentLive: live};
    }
    // V2.655: modules whose Download Report can make PowerPoint / JPEG slides (one panel per slide). Same list as odr_validate_request().
    function reportSlides() { return ['charges', 'adjustment'].includes(reportModule()); }
    function reportModule() { try { return JSON.parse(currentRoot.dataset.reportContext || '{}').module || ''; } catch (_) { return ''; } }
    function syncLayout() {
        const audit = auditMode(currentRoot);
        const charges=reportModule()==='charges',slides=reportSlides();
        dialog.querySelector('[data-ppt-format]').hidden=!slides;
        dialog.querySelector('[data-jpg-format]').hidden=!slides;
        dialog.querySelector('[data-png-format]').hidden=charges;
        if(dialog.querySelector('input[name="report-format"]:checked').closest('label').hidden)dialog.querySelector('input[name="report-format"][value="'+(slides?'pptx':'pdf')+'"]').checked=true;
        dialog.querySelector('[data-audit-included]').hidden = !audit;
        dialog.querySelector('[data-custom-content]').hidden = audit;
        dialog.querySelector('[data-content-title]').textContent = audit ? 'Report filters' : 'Report content';
        dialog.querySelector('[data-report-chart-tools]').hidden = !audit;
    }
    let previewIndex = 0;
    function navigatePreview(delta = 0) {
        const pages = [...dialog.querySelectorAll('.report-preview-page')];
        previewIndex = Math.max(0, Math.min(pages.length - 1, previewIndex + delta));
        const paginated = dialog.dataset.auditEnabled === 'true';
        pages.forEach((page, index) => {page.hidden = paginated && index !== previewIndex;});
        const nav = dialog.querySelector('[data-page-navigation]');
        nav.hidden = !paginated || !pages.length;
        nav.querySelector('[data-page-position]').textContent = 'Page ' + (previewIndex + 1) + ' of ' + pages.length;
        nav.querySelector('[data-page-prev]').disabled = previewIndex === 0;
        nav.querySelector('[data-page-next]').disabled = previewIndex >= pages.length - 1;
        if (paginated) dialog.querySelector('.report-preview').scrollTop = 0;
    }

    function visualCards(panels, blocks, context) {
        return panels.flatMap((panel, index) => {
            const clone = panel.cloneNode(true);
            preserveDrawing(panel, clone);
            // Calculation tables that only feed Excel / PDF (Audit Calendar chart cards) are never drawn on a card.
            clone.querySelectorAll('[data-export-only]').forEach(element => element.remove());
            // Exact period and KPI year tables remain in official output even if collapsed on screen.
            clone.querySelectorAll('details.cov-period-values, details.cov-kpi-breakdown').forEach(details => {
                const values = document.createElement('div');
                values.className = 'cov-export-values';
                details.querySelector('summary')?.remove();
                while (details.firstChild) values.append(details.firstChild);
                values.querySelectorAll('.cov-values-scroll').forEach(wrapper => {
                    wrapper.style.maxHeight = 'none'; wrapper.style.overflow = 'visible';
                });
                values.querySelectorAll('thead th').forEach(cell => { cell.style.position = 'static'; });
                details.replaceWith(values);
            });
            clone.querySelectorAll('[data-dashboard-sort-ui], .charges-controls, .charges-trend-toolbar, .trend-toolbar, .trend-control, .chart-color-menu, .view-all, .btn, button, form, input, select, textarea, .branch-head, .trend-head-actions, .trend-switch, [data-company-period-list], [data-company-period-caption], .company-period-buttons, details').forEach(element => element.remove());
            const trendNote = clone.querySelector('.trend-note');
            if (trendNote) trendNote.textContent = text(trendNote).replace('Switch data view to compare separately.', '').trim();
            clone.querySelectorAll('.cov-company-list, .cov-company-list>[data-cov-rows]').forEach(list=>{list.style.maxHeight='none';list.style.overflow='visible';});
            clone.querySelectorAll('.cov-list-header').forEach(header=>header.style.position='static');
            clone.querySelectorAll('[id]').forEach(element => element.removeAttribute('id'));
            clone.removeAttribute('id');
            const computed = getComputedStyle(panel);
            for (const property of computed) {
                if (property.startsWith('--')) clone.style.setProperty(property, computed.getPropertyValue(property));
            }
            clone.classList.add('report-visual-card');
            clone.style.width = '100%';
            clone.style.maxWidth = 'none';
            const settings = document.createElement('p');
            settings.className = 'report-card-settings';
            const block = blocks[index];
            const displayName = { total: 'Total', percent: '%', both: 'Total + %' };
            settings.textContent = block.chart ? 'Graph Data: ' + ({qty:'Qty',sku:'SKU',amount:'Amount',records:'Records',both:'Both'}[block.chart.metric]) + ' · Display: ' + displayName[block.chart.display] : 'Display: ' + (displayName[block.display] || 'Total');
            const localPeriod = panel.querySelector('[data-company-period-caption], [data-local-period-caption]');
            if (localPeriod) settings.textContent = 'Period: ' + text(localPeriod).split(' · ')[0] + ' · ' + settings.textContent;
            const chargesPeriod = panel.querySelector('[data-charges-period-control] .active');
            if (chargesPeriod) settings.textContent = 'Period: ' + text(chargesPeriod) + ' · ' + settings.textContent;
            const period = context.module === 'charges' ? [...panel.querySelectorAll('.trend-control')].find(control => text(control.querySelector('.trend-control-label')) === 'Trend Period')?.querySelector('.active') : panel.querySelector('.trend-switch .active');
            if (period) settings.textContent = 'Period: ' + text(period) + ' · ' + settings.textContent;
            const sortControl = panel.querySelector('[data-dashboard-sort]');
            if (sortControl) settings.textContent += ' · Sort: ' + sortControl.selectedOptions[0].textContent;
            (clone.querySelector('.panel-head') || clone).append(settings);
            const rows = [...clone.querySelectorAll('.cov-company-list .cov-row, .full-breakdown-list .hbar-row, .company-summary-row, [data-location-row], table tbody tr')];
            // Long rankings keep their original row design and continue on another card.
            if (rows.length > 12 && !clone.querySelector('[data-summary-graph-period]') && !clone.querySelector('[data-charges-kind="trend"]')) {
                const cards = [];
                for (let start = 0; start < rows.length; start += 12) {
                    const part = clone.cloneNode(true);
                    const partRows = [...part.querySelectorAll('.cov-company-list .cov-row, .full-breakdown-list .hbar-row, .company-summary-row, [data-location-row], table tbody tr')];
                    partRows.forEach((row, number) => { if (number < start || number >= start + 12) row.remove(); });
                    const caption = part.querySelector('.report-card-settings');
                    if (caption) caption.textContent += ' · Rows ' + (start + 1) + '–' + Math.min(start + 12, rows.length) + ' of ' + rows.length;
                    cards.push(part.outerHTML);
                }
                return cards;
            }
            return [clone.outerHTML];
        });
    }

    function reportHeader(ctx, snapshot) {
        ctx.fillStyle = '#244a95';
        ctx.font = '700 30px "Segoe UI", Arial, sans-serif';
        ctx.fillText('ORDESK', 54, 48);
        ctx.font = '16px "Segoe UI", Arial, sans-serif';
        ctx.fillStyle = '#60718b';
        ctx.fillText('Office Request & Dispatch System', 54, 74);
        ctx.font = '700 24px "Segoe UI", Arial, sans-serif';
        ctx.fillStyle = '#183b75';
        ctx.fillText(snapshot.context.reportTitle.toUpperCase() + ' · ' + snapshot.context.workspaceName, 54, 113);
        ctx.font = '16px "Segoe UI", Arial, sans-serif';
        ctx.fillStyle = '#60718b';
        ctx.fillText('Generated ' + snapshot.context.generated + ' (Asia/Manila)', 54, 140);
        wrappedLines(ctx, 'Generated By: ' + snapshot.context.generatedBy, 520).forEach((line, index) => ctx.fillText(line, 1000, 47 + 23 * index));
        const filters = snapshot.context.filters.filter(filter => filter.value !== 'All').map(filter => filter.label + ': ' + filter.value);
        const lines = wrappedLines(ctx, 'Filters: ' + (filters.join(' · ') || 'All applied filters') + ' · Other filters: All', 1492);
        let y = 172;
        for (const line of lines) { ctx.fillText(line, 54, y); y += 23; }
        return y + 18;
    }

    // V2.655: one dashboard panel per 16:9 slide (Adjustment; same 1840x1000 stage as the Charges slides). A panel is not a fixed shape: a KPI strip
    // is wide and short, a ranking list is tall and narrow. So the card is laid out at the width (720-1760px) whose shape covers the most of the
    // stage, measured on the real card. Widths where the card overflows (a chart that scrolls sideways) are skipped, and 1280px (the old width)
    // is the fallback. Only the layout width changes; the panel, its numbers and its colours are the dashboard's. The console shows each slide.
    function fitPanelSlide(staging, card, number) {
        const AREA_W = 1840, AREA_H = 1000;
        let best = null;
        for (const width of [720, 840, 960, 1080, 1200, 1280, 1400, 1560, 1760]) {
            staging.style.width = width + 'px';
            const box = card.getBoundingClientRect();
            if (!box.width || !box.height || card.scrollWidth > card.clientWidth + 2) continue;
            const scale = Math.min(AREA_W / box.width, AREA_H / box.height, 2.6);
            if (scale < 1) continue;
            const wide = Math.min(1, box.width * scale / AREA_W), tall = Math.min(1, box.height * scale / AREA_H);
            // Prefer the best fill; at equal fill stay close to the dashboard width.
            const score = wide * tall - 0.1 * Math.abs(Math.log(width / 1280));
            if (!best || score > best.score) best = {width, scale, wide, tall, score};
        }
        staging.style.width = (best ? best.width : 1280) + 'px';
        try { console.info('[ORDESK report] slide ' + number + ' ' + (card.querySelector('h2')?.textContent.trim().slice(0, 40) || '') + ': width ' + (best ? best.width : 1280) + ', scale ' + (best ? best.scale.toFixed(2) : '?') + ', fill ' + (best ? Math.round(best.wide * best.tall * 100) : '?') + '% (w ' + (best ? Math.round(best.wide * 100) : '?') + '%, h ' + (best ? Math.round(best.tall * 100) : '?') + '%)'); } catch (_) { /* console is optional */ }
    }

    async function* renderReportPages(snapshot, maxHeight = 1700) {
        await loadDependency('canvas');
        if (snapshot.context.reportLayout === 'audit') { yield* window.ORDESKChargesAuditReports.render(snapshot); return; }
        const staging = document.createElement('div');
        staging.className = 'adjustment-dashboard dashboard-content report-export-mode style-' + (snapshot.context.style || 'executive');
        Object.assign(staging.dataset, snapshot.context.rootData || {});
        staging.dataset.reportModule = snapshot.context.module;
        staging.dataset.dashChart = snapshot.context.chartView.toLowerCase();
        staging.style.cssText = 'position:absolute;left:-20000px;top:0;width:1280px;padding:0;background:#fff;pointer-events:none;';
        staging.setAttribute('aria-hidden', 'true');
        document.body.append(staging);
        if (snapshot.context.slides) {
            let slideNumber = 0;
            try {
                if (document.fonts?.ready) await document.fonts.ready;
                if (!snapshot.visualCards.length) throw new Error('Select at least one report section.');
                for (const html of snapshot.visualCards) {
                    staging.innerHTML = html;
                    const card = staging.firstElementChild;
                    card.querySelectorAll('.full-breakdown-list, .location-performance-list, .table-wrap, .responsive-table').forEach(element => {
                        element.style.maxHeight = 'none'; element.style.height = 'auto'; element.style.overflow = 'visible';
                    });
                    slideNumber += 1;
                    // Charges custom-section slides keep their V2.622 behaviour; the stage fit is for the other slide modules (Adjustment).
                    const stageFit = snapshot.context.module !== 'charges';
                    if (stageFit) fitPanelSlide(staging, card, slideNumber);
                    const shot = await window.html2canvas(card, {scale: 2.2, backgroundColor: '#ffffff', logging: false, windowWidth: Math.max(1600, Math.ceil(card.getBoundingClientRect().width) + 40), windowHeight: 1000, scrollX: 0, scrollY: 0, useCORS: false, allowTaint: false, removeContainer: true});
                    const slide = document.createElement('canvas');
                    slide.width = 2880; slide.height = 1620;
                    const ctx = slide.getContext('2d');
                    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, slide.width, slide.height);
                    // Same 1840x1000 stage (40px margin) as the Charges slides, at 1.5x; a very small card is not blown up past 2.6x.
                    const scale = Math.min((slide.width - 120) / shot.width, (slide.height - 120) / shot.height, stageFit ? 2.6 * 1.5 / 2.2 : Infinity);
                    const width = shot.width * scale, height = shot.height * scale;
                    ctx.imageSmoothingQuality = 'high';
                    ctx.drawImage(shot, (slide.width - width) / 2, (slide.height - height) / 2, width, height);
                    shot.width = 0; shot.height = 0;
                    yield slide;
                    await new Promise(resolve => setTimeout(resolve, 0));
                }
            } finally { staging.remove(); }
            return;
        }
        const probe = document.createElement('canvas').getContext('2d');
        const headerHeight = reportHeader(probe, snapshot);
        let pieces = [];
        let used = headerHeight;
        let number = 0;
        function completePage() {
            number += 1;
            const canvas = document.createElement('canvas');
            canvas.width = 3200;
            canvas.height = Math.ceil((used + 60) * 2);
            const ctx = canvas.getContext('2d');
            ctx.scale(2, 2);
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, 1600, canvas.height / 2);
            let y = reportHeader(ctx, snapshot);
            for (const piece of pieces) {
                ctx.drawImage(piece.canvas, 54, y, 1492, piece.height);
                y += piece.height + 20;
                piece.canvas.width = 0;
                piece.canvas.height = 0;
            }
            ctx.font = '14px "Segoe UI", Arial, sans-serif';
            ctx.fillStyle = '#60718b';
            ctx.fillText('ORDESK ' + snapshot.context.reportTitle + ' · ' + snapshot.context.workspaceName, 54, used + 34);
            ctx.textAlign = 'right';
            ctx.fillText('Page ' + number, 1546, used + 34);
            pieces = [];
            used = headerHeight;
            return canvas;
        }
        try {
            if (document.fonts?.ready) await document.fonts.ready;
            for (const html of snapshot.visualCards) {
                staging.innerHTML = html;
                const card = staging.firstElementChild;
                card.querySelectorAll('.full-breakdown-list, .location-performance-list, .table-wrap, .responsive-table').forEach(element => {
                    element.style.maxHeight = 'none';
                    element.style.height = 'auto';
                    element.style.overflow = 'visible';
                });
                const canvas = await window.html2canvas(card, {
                    scale: 2,
                    backgroundColor: '#ffffff',
                    logging: false,
                    windowWidth: 1600,
                    windowHeight: 1000,
                    scrollX: 0,
                    scrollY: 0,
                    useCORS: false,
                    allowTaint: false,
                    removeContainer: true
                });
                const height = canvas.height / canvas.width * 1492;
                if (height > 3000) { canvas.width = 0; throw new Error('Narrow the selected sections before exporting this visual report.'); }
                if (pieces.length && used + height + 80 > maxHeight) yield completePage();
                pieces.push({ canvas, height });
                used += height + 20;
                await new Promise(resolve => setTimeout(resolve, 0));
            }
            if (!pieces.length && number === 0) throw new Error('Select at least one report section.');
            if (pieces.length) yield completePage();
        } finally {
            staging.remove();
            pieces.forEach(piece => { piece.canvas.width = 0; piece.canvas.height = 0; });
        }
    }

    function canvasBlob(canvas, type = 'image/png') {
        return new Promise((resolve, reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('The report image could not be generated.')), type, type === 'image/jpeg' ? .92 : .96));
    }

    async function createPdf(snapshot, pages) {
        await loadDependency('pdf');
        const pdf = await window.PDFLib.PDFDocument.create();
        pdf.setTitle('ORDESK ' + snapshot.context.reportTitle + ' — ' + snapshot.context.workspaceName);
        pdf.setAuthor(snapshot.context.generatedBy);
        // Exact page images already approved in the preview. No second render.
        for (const item of pages) {
            const image = item.blob.type === 'image/jpeg' ? await pdf.embedJpg(await item.blob.arrayBuffer()) : await pdf.embedPng(await item.blob.arrayBuffer());
            const dimensions = snapshot.context.reportLayout === 'audit' ? [960,960*item.height/item.width] : item.width >= item.height ? [841.89,595.28] : [595.28,841.89];
            const page = pdf.addPage(dimensions);
            const padding=snapshot.context.reportLayout==='audit'?0:32;
            const scale = Math.min((dimensions[0]-padding)/image.width,(dimensions[1]-padding)/image.height);
            page.drawImage(image,{x:(dimensions[0]-image.width*scale)/2,y:(dimensions[1]-image.height*scale)/2,width:image.width*scale,height:image.height*scale});
        }
        return new Blob([await pdf.save()],{type:'application/pdf'});
    }

    async function createPowerPoint(snapshot,pages) {
        await loadDependency('zip');
        await loadDependency('pptx');
        if(typeof window.PptxGenJS!=='function')throw new Error('PowerPoint assets are incomplete. Upload the latest report vendor files and reload.');
        const pptx=new window.PptxGenJS();pptx.layout='LAYOUT_WIDE';
        pptx.author=snapshot.context.generatedBy;pptx.company='ORDESK';
        pptx.subject='Selected filters and chart settings';pptx.title='ORDESK '+snapshot.context.reportTitle;
        for(const [index,page] of pages.entries()) {
            const data=await new Promise((resolve,reject)=>{
                const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=()=>reject(new Error('A report slide image could not be read.'));reader.readAsDataURL(page.blob);
            });
            const slide=pptx.addSlide();slide.background={color:'FFFFFF'};
            const slideWidth=13.333333,slideHeight=7.5;
            const scale=Math.min(slideWidth/page.width,slideHeight/page.height),w=page.width*scale,h=page.height*scale;
            slide.addImage({data,x:(slideWidth-w)/2,y:(slideHeight-h)/2,w,h,altText:'ORDESK report slide '+(index+1)});
            slide.addNotes('ORDESK '+snapshot.context.reportTitle+' · '+snapshot.context.workspaceName+' · slide '+(index+1)+' of '+pages.length+'. Filters: '+(snapshot.context.filters||[]).map(filter=>filter.label+': '+filter.value).join(' · ')+'. Generated '+snapshot.context.generated+' (Asia/Manila) by '+snapshot.context.generatedBy+'.');
        }
        return pptx.write({outputType:'blob',compression:true});
    }

    function saveBlob(blob, name) {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = name;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
    }


    function extractCharges(panel, root, context) {
        const block = {title:text(panel.querySelector('h2')) || 'KPI Summary',subtitle:text(panel.querySelector('.sub')),display:'total',columns:[],rows:[],chart:null};
        if (panel.hasAttribute('data-cov-kpis')) {
            const model = JSON.parse(panel.dataset.covKpis);
            block.columns = [{key:'label', label:'Indicator'}];
            if (model.series.length > 1) {
                block.columns.push({key:'amount', label:'Selected Years Total (PHP)', numeric:true}, {key:'records', label:'Selected Years Records', numeric:true});
            }
            model.series.forEach(year => {
                block.columns.push({key:'year_' + year.id + '_amount', label:year.label + ' Amount (PHP)', numeric:true},
                    {key:'year_' + year.id + '_records', label:year.label + ' Records', numeric:true});
            });
            if (model.series.length === 2) {
                const pair = model.series.slice().sort((a, b) => Number(b.label) - Number(a.label)), label = pair[0].label + ' vs ' + pair[1].label;
                block.columns.push({key:'change', label:label + ' Change (PHP)', numeric:true}, {key:'change_percent', label:label + ' Change %', percentage:true});
            }
            block.rows = model.rows.map(row => {
                const value = {label:row.label, amount:row.amount, records:row.records};
                model.series.forEach(year => {
                    value['year_' + year.id + '_amount'] = row.years[year.id].amount;
                    value['year_' + year.id + '_records'] = row.years[year.id].records;
                });
                if (model.series.length === 2) {
                    const pair = model.series.slice().sort((a, b) => Number(b.label) - Number(a.label)); const current = row.years[pair[0].id].amount, previous = row.years[pair[1].id].amount;
                    value.change = current - previous;
                    value.change_percent = Math.abs(previous) > .000001 ? value.change / Math.abs(previous) * 100 : null;
                }
                return value;
            });
            return block;
        }
        if (panel.querySelector('.cov-year-matrix')) {
            const table = panel.querySelector('.cov-year-matrix');
            block.columns = [...table.querySelectorAll('thead th')].map((cell, index) => ({key:'c' + index, label:text(cell), numeric:index > 1}));
            table.querySelectorAll('tbody tr').forEach(row => {
                const cells = [...row.children];
                if (cells.length !== block.columns.length) return;
                block.rows.push(Object.fromEntries(cells.map((cell, index) => ['c' + index, index > 1 ? sourceValue(cell) : text(cell)])));
            });
            return block;
        }
        if (panel.querySelector('[data-cov-chart]')) {
            const element = panel.querySelector('[data-cov-chart]');
            const model = JSON.parse(element.dataset.covChart);
            const rows = JSON.parse(panel.dataset.chargesSortedModel || '[]');
            block.display = panel.dataset.chargesDisplay || 'total';
            block.chart = {metric: panel.dataset.chargesMetric || 'amount', display: block.display};
            block.columns = [{key:'label', label:'Period / Group'}];
            if (Array.isArray(model.series) && model.series.length) {
                ['amount', 'records'].forEach(metric => model.series.forEach(year => {
                    const key = 'year_' + year.id + '_' + metric;
                    block.columns.push({key, label:year.scope + ' ' + (metric === 'amount' ? 'Amount (PHP)' : 'Records'), numeric:true});
                    block.columns.push({key:key + '_share', label:year.scope + ' ' + metric + ' share %', percentage:true});
                }));
                block.rows = rows.map(row => {
                    const value = {label:row.label};
                    ['amount', 'records'].forEach(metric => model.series.forEach(year => {
                        const key = 'year_' + year.id + '_' + metric;
                        const base = model.rows.reduce((sum, item) => sum + Math.abs(item.years[year.id][metric]), 0);
                        value[key] = row.years[year.id][metric];
                        value[key + '_share'] = base ? value[key] / base * 100 : 0;
                    }));
                    return value;
                });
                block.subtitle += ' · Selected years: ' + model.series.map(year => year.label).join(', ')
                    + ' · Chart: ' + panel.dataset.covType + ' · Graph Data: ' + block.chart.metric + ' · Display: ' + block.display;
                if (!rows.length) block.empty = 'No activity matches the selected filters.';
                return block;
            }
            const prefixes = model.compare ? ['', 'previous_'] : [''];
            // Excel retains both numeric metrics, irrespective of visible graph selection.
            ['amount', 'records'].forEach(metric => prefixes.forEach(prefix => {
                const key = prefix + metric;
                const period = prefix ? model.previous : model.current;
                block.columns.push({key, label:period + ' ' + (metric === 'amount' ? 'Amount (PHP)' : 'Records'), numeric:true});
                block.columns.push({key:key + '_share', label:period + ' ' + metric + ' share %', percentage:true});
            }));
            block.rows = rows.map(row => {
                const result = {...row};
                ['amount', 'records'].forEach(metric => prefixes.forEach(prefix => {
                    const key = prefix + metric;
                    const base = model.rows.reduce((sum, item) => sum + Math.abs(item[key]), 0);
                    result[key + '_share'] = base ? row[key] / base * 100 : 0;
                }));
                return result;
            });
            block.subtitle += ' · Chart: ' + panel.dataset.covType + ' · Graph Data: ' + block.chart.metric + ' · Display: ' + block.display;
            if (!rows.length) block.empty = 'No activity matches the current filters.';
            return block;
        }
        if (panel.hasAttribute('data-charges-panel')) {
            const modelElement = panel.querySelector('[data-charges-model]') || panel;
            const rows = JSON.parse(panel.dataset.chargesSortedModel || modelElement.dataset.chargesModel || '[]');
            const amountBase = rows.reduce((sum, row) => sum + Math.abs(row.amount), 0);
            const recordsBase = rows.reduce((sum, row) => sum + row.records, 0);
            block.display = panel.dataset.chargesDisplay || 'total';
            block.chart = { metric: panel.dataset.chargesMetric || 'amount', display: block.display };
            block.columns = [
                { key: 'label', label: 'Period / Group' },
                { key: 'amount', label: 'Amount (PHP)', numeric: true },
                { key: 'records', label: 'Records', numeric: true },
                { key: 'amountShare', label: 'Amount share %', percentage: true },
                { key: 'recordsShare', label: 'Records share %', percentage: true }
            ];
            block.rows = rows.map(row => ({
                ...row,
                amountShare: amountBase ? row.amount / amountBase * 100 : 0,
                recordsShare: recordsBase ? row.records / recordsBase * 100 : 0
            }));
            block.subtitle += ' · Graph Data: ' + ({amount:'Amount', records:'Records', both:'Both'}[block.chart.metric]);
            block.subtitle += ' · Colors: ' + [...panel.querySelectorAll('[data-charges-color]')].map(input => input.dataset.chargesColor + ' ' + input.value).join(', ');
            block.subtitle += ' · ' + text(panel.querySelector('.charges-basis'));
            if (!rows.length) block.empty = 'No activity matches the current filters.';
            return block;
        }
        const valueColumns = [{key:'label',label:'Indicator / Group'},{key:'value',label:'Value'},{key:'records',label:'Records',numeric:true},{key:'amount',label:'Amount (PHP)',numeric:true},{key:'share',label:'Share %',percentage:true}];
        block.columns=valueColumns;
        const count = value => numeric((String(value).match(/([\d,]+)\s*records/i)||[])[1]);
        const append = (label, value, records=null, share=null, basis='') => {
            const amount=numeric(value);
            block.rows.push({label,value:amount===null?value:'',records,amount,share,basis});
        };
        if (panel.querySelector('.kpi')) {
            panel.querySelectorAll('.kpi').forEach(card=>append(text(card.querySelector('div > span')),text(card.querySelector('strong')),count(text(card.querySelector('small')))));
        } else if (panel.querySelector('table')) {
            // Existing authorised, bounded table; retain text identifiers and numeric amounts/counts.
            return extractPanel(panel,root,context);
        } else if (panel.classList.contains('trend-panel')) {
            const display=text(panel.querySelector('.donut-display-form .active'));
            block.display=display==='%'?'percent':display==='Total + %'?'both':'total';
            const donut=panel.querySelectorAll('.trend-donut-list .mini-row');
            const line=panel.querySelectorAll('.trend-label-grid > div');
            const bars=panel.querySelectorAll('.bar-col');
            if(donut.length) donut.forEach(row=>append(text(row.querySelector('.trend-period-label')).replace(/:$/,''),row.querySelector('.trend-period-value').dataset.total,count(text(row)),numeric(row.querySelector('.trend-period-value').dataset.percent)));
            else if(line.length) line.forEach(row=>append(text(row.querySelector('b')),text(row.querySelector('span')),count(text(row.querySelector('small')))));
            else if(bars.length) bars.forEach(row=>append(ownText(row.querySelector('.bar-label')),row.dataset.reportValue,numeric(row.dataset.reportRecords)));
            else panel.querySelectorAll('.summary-box').forEach(row=>append(text(row.querySelector('span')),text(row.querySelector('b')),count(text(row.querySelector('small')))));
            block.subtitle+=' · Chart: '+context.chartView+' · '+text(panel.querySelector('.trend-toolbar'));
        } else {
            panel.querySelectorAll('.hbar-row, .rank-row:not(.rank-head), .category-row:not(.category-head)').forEach(row=>{
                const cells=[...row.children];
                const name=row.querySelector('.hbar-name,.category-name') || cells[1];
                const value=row.querySelector('.hbar-value,strong') || cells[3];
                append(ownText(name),ownText(value),row.matches('.hbar-row')?count(text(name)):sourceValue(cells[row.matches('.rank-row')?2:1]), numeric(text(row.querySelector('.share-cell b')).replace('%','')));
            });
            panel.querySelectorAll('.summary-box').forEach(box=>{
                const label=text(box.querySelector('span')); const value=text(box.querySelector('b')); const basis=text(box.querySelector('small'));
                const money=value.includes('₱')?numeric(value):basis.includes('₱')?numeric((basis.match(/₱\s*[-\d,.]+/)||[])[0]):null;
                block.rows.push({label,value:value.includes('₱')?'':numeric(value)??value,amount:money,records:null,share:value.endsWith('%')?numeric(value.replace('%','')):null,basis});
            });
            panel.querySelectorAll('.month-bars .bar-col').forEach(row=>append('Monthly Trend · '+text(row.querySelector('.bar-label')),row.dataset.reportValue,numeric(row.dataset.reportRecords)));
            panel.querySelectorAll('.mini-list .mini-row').forEach(row=>append(ownText(row.firstElementChild.querySelector('b')||row.firstElementChild),text(row.lastElementChild),count(text(row.firstElementChild))));
        }
        block.columns.push({key:'basis',label:'Context'});
        if(!block.rows.length) block.empty=text(panel.querySelector('.empty'))||'No data match the current filters.';
        return block;
    }

    function preserveDrawing(original, clone) {
        // html2canvas serialises SVG separately; embed the live drawing styles.
        const originals=[...original.querySelectorAll('svg,svg *')];
        clone.querySelectorAll('svg,svg *').forEach((node,index)=>{
            const style=getComputedStyle(originals[index]);
            ['fill','stroke','stroke-width','stroke-linecap','stroke-linejoin','opacity','font-family','font-size'].forEach(property=>node.style.setProperty(property,style.getPropertyValue(property)));
        });
        const originalsDonut=[...original.querySelectorAll('.donut')];
        clone.querySelectorAll('.donut').forEach((node,index)=>{
            // Draw the already calculated colour stops; no financial calculation here.
            const gradient=originalsDonut[index].getAttribute('style') || getComputedStyle(originalsDonut[index]).backgroundImage;
            const stops=[...gradient.matchAll(/(#[\da-f]{3,8}|rgba?\([^)]+\))\s+([-\d.]+)%\s+([-\d.]+)%/gi)];
            if(!stops.length) return;
            const canvas=document.createElement('canvas');canvas.width=400;canvas.height=400;const ctx=canvas.getContext('2d');
            stops.forEach(stop=>{ctx.beginPath();ctx.moveTo(200,200);ctx.arc(200,200,200,(Number(stop[2])/100)*Math.PI*2-Math.PI/2,(Number(stop[3])/100)*Math.PI*2-Math.PI/2);ctx.closePath();ctx.fillStyle=stop[1];ctx.fill();});
            node.style.background='url("'+canvas.toDataURL('image/png')+'") center/cover no-repeat';
            canvas.width=0;
        });
    }

    let dialog, currentRoot, cached, generation=0, busy=false, opener, toastTimer;
    function element(tag, className, content) { const node=document.createElement(tag);if(className)node.className=className;if(content!==undefined)node.textContent=content;return node; }
    function toast(message) {
        let node=document.querySelector('.ordesk-report-toast');
        if(!node){node=element('div','ordesk-report-toast');node.setAttribute('role','status');document.body.append(node);}
        (dialog?.open ? dialog : document.body).append(node);node.textContent=message;node.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>node.hidden=true,4500);
    }
    function releasePreview() {
        if(cached)cached.pages.forEach(page=>URL.revokeObjectURL(page.url));
        cached=null;
    }
    function reportError(error) {
        const message=String(error?.message || '');
        return /^(Reload|Report |Your |Invalid |Choose |Select |Wait |Narrow |The report|No report|This selection|PowerPoint |A report)/.test(message) ? message : 'Unable to prepare this report. Please try again.';
    }
    function setMessage(message,error=false) {
        const node=dialog.querySelector('[data-preview-status]');node.textContent=message;node.dataset.error=String(error);
    }
    function format() { return dialog.querySelector('input[name="report-format"]:checked').value; }
    function countSelection() { return selectedPanels(currentRoot).length; }
    function updateButtons() {
        const count=countSelection();dialog.querySelector('[data-selected-count]').textContent=auditMode(currentRoot)?'Audit Report'+(cached?.pages.length?' · '+cached.pages.length+' slides':''):count+' section'+(count===1?'':'s')+' selected';
        dialog.querySelector('[data-update-preview]').disabled=busy||(!count&&!auditMode(currentRoot));
        dialog.querySelector('[data-download]').disabled=busy||!count||!cached;
        dialog.querySelectorAll('[data-report-section-id],input[name="report-format"],input[name="report-layout"],[data-selection-action],[data-reset-report],[data-reset-report-charts],[data-report-setting],[data-report-graph],[data-report-color-map],[data-report-cards],[data-reset-report-cards],[data-reset-report-page],[data-page-graph]').forEach(node=>node.disabled=busy);
    }
    function dirty() {
        generation++;dialog.dataset.stale='true';releasePreview();dialog.querySelector('[data-preview-pages]').replaceChildren();previewIndex=0;navigatePreview();
        setMessage((countSelection()||auditMode(currentRoot))?'Preview has changes. Click Update Preview.':'Select at least one section to preview or download.');
        updateButtons();
    }
    async function authorize(root,chosenFormat,ids) {
        const context=JSON.parse(root.dataset.reportContext);
        const body=new URLSearchParams({csrf_token:root.dataset.reportCsrf,manifest:root.dataset.reportManifest,module:context.module,workspace:context.workspace,format:chosenFormat});
        ids.forEach(id=>body.append('sections[]',id));
        const response=await fetch(new URL('../dashboard_report_authorize.php',scriptUrl),{method:'POST',credentials:'same-origin',body,headers:{'Accept':'application/json'}});
        let result;try{result=await response.json();}catch(_){throw new Error('Your report session changed. Reload the dashboard and retry.');}
        if(!response.ok||!result.ok)throw new Error(result.message||'Report access could not be confirmed.');
    }
    async function updatePreview() {
        if(busy||(!countSelection()&&!auditMode(currentRoot)))return;
        const run=++generation;busy=true;releasePreview();updateButtons();
        const pane=dialog.querySelector('[data-preview-pages]');pane.replaceChildren();setMessage('Preparing preview…');
        const pages=[];const selectedFormat=format();let previewPhase='data';
        try {
            const root=currentRoot;
            let snapshot;
            if(auditMode(root)&&reportModule()==='adjustment') {
                setMessage('Loading the other Adjustment tabs… this can take up to a minute.');
                snapshot=await adjustmentSnapshot(root);
                if(run!==generation||!dialog.open)return;
                setMessage('Preparing preview…');
            } else snapshot=collectSnapshot(root);
            const ids=selectedPanels(root).map(panel=>panel.dataset.reportSectionId);
            previewPhase='authorization';
            await authorize(root,selectedFormat,ids);
            previewPhase='rendering';
            if(run!==generation||!dialog.open)return;
            if(selectedFormat==='xlsx') {
                const sheets=workbookSheets(snapshot);
                const list=element('div','report-sheet-preview');
                list.append(element('h3','', 'Excel workbook · '+sheets.length+' sheets'));
                sheets.forEach(sheet=>{const row=element('div','report-sheet');row.append(element('strong','',sheet.name),element('small','',sheet.rows.length+' rows · '+sheet.columns.map(column=>column.label).join(', ')));list.append(row);});
                pane.append(list);
                setMessage('Ready · Excel contains only the selected sections and filter summary.');
            } else {
                const slideMode=auditMode(root)||['pptx','jpg'].includes(selectedFormat);
                snapshot.context.slides=!auditMode(root)&&['pptx','jpg'].includes(selectedFormat);
                for await(const canvas of renderReportPages(snapshot,selectedFormat==='pdf'?1050:1700)) {
                    if(run!==generation||!dialog.open){canvas.width=0;break;}
                    const blob=await canvasBlob(canvas,slideMode?'image/jpeg':'image/png');const item={blob,width:canvas.width,height:canvas.height,url:URL.createObjectURL(blob)};
                    canvas.width=0;canvas.height=0;pages.push(item);
                    if(pages.length>100)throw new Error('Choose fewer sections to keep the report readable.');
                    const page=element('figure','report-preview-page');const image=element('img');image.src=item.url;image.alt='Report page '+pages.length;
                    page.append(element('figcaption','', (slideMode?'Slide ':'Page ')+pages.length),image);pane.append(page);navigatePreview();setMessage('Preparing preview · '+pages.length+(slideMode?' slide':' page')+(pages.length===1?'':'s')+'…');
                }
                if(run===generation&&dialog.open)setMessage('Ready · '+pages.length+(slideMode?' slide':' page')+(pages.length===1?'':'s')+((selectedFormat==='png'||selectedFormat==='jpg')&&pages.length>1?' · Images download as a ZIP.': ' · Download matches this preview.'));
            }
            if(run!==generation||!dialog.open){pages.forEach(page=>URL.revokeObjectURL(page.url));return;}
            cached={snapshot,pages,format:selectedFormat,ids,root};delete dialog.dataset.stale;previewIndex=0;navigatePreview();
        } catch(error) {
            pages.forEach(page=>URL.revokeObjectURL(page.url));pane.replaceChildren();
            console.error('[ORDESK report preview]',{phase:previewPhase,error});
            const known=reportError(error);
            const detail=previewPhase!=='authorization'&&known==='Unable to prepare this report. Please try again.'
                ? 'Report preview ('+previewPhase+'): '+String(error?.message||error?.name||'Unknown error').replace(/[\r\n]+/g,' ').slice(0,240)
                : known;
            if(run===generation)setMessage(detail,true);
        } finally { busy=false;if(dialog.open)updateButtons(); }
    }
    async function download() {
        if(busy||!cached)return;
        const ready=cached;busy=true;updateButtons();setMessage('Preparing download…');
        try {
            await authorize(ready.root,ready.format,ready.ids);
            const name='ORDESK-'+ready.snapshot.context.module+'-'+ready.snapshot.context.workspace+'-'+ready.snapshot.context.filenameStamp;
            let blob,extension=ready.format;
            if(ready.format==='xlsx')blob=await createExcel(ready.snapshot);
            else if(ready.format==='pdf')blob=await createPdf(ready.snapshot,ready.pages);
            else if(ready.format==='pptx')blob=await createPowerPoint(ready.snapshot,ready.pages);
            else if(ready.pages.length===1)blob=ready.pages[0].blob;
            else {
                await loadDependency('zip');const zip=new window.JSZip();ready.pages.forEach((page,index)=>zip.file(name+(ready.format==='jpg'?'-slide-':'-page-')+(index+1)+'.'+(ready.format==='jpg'?'jpg':'png'),page.blob));blob=await zip.generateAsync({type:'blob',compression:'STORE'});extension='zip';
            }
            saveBlob(blob,name+'.'+extension);setMessage('Ready · Download matches this preview.');toast('Report ready. Download started.');
        } catch(error){setMessage(reportError(error),true);}finally{busy=false;if(dialog.open)updateButtons();}
    }
    function makeDialog() {
        dialog=element('dialog','ordesk-report-dialog');dialog.setAttribute('aria-labelledby','ordeskReportTitle');
        dialog.innerHTML=`<div class="report-dialog-shell">
            <header class="report-dialog-header"><div><h2 id="ordeskReportTitle">Preview &amp; Download Report</h2><p data-report-subtitle></p></div><button type="button" data-close-report aria-label="Close report preview">✕</button></header>
            <div class="report-dialog-body"><aside class="report-options" aria-label="Report options">
                <fieldset class="report-layouts" data-report-layouts hidden><legend>Report layout</legend><label><input type="radio" name="report-layout" value="audit"><strong>Audit Report</strong><small>Standard layout for Audit</small></label><label><input type="radio" name="report-layout" value="custom" checked><strong>Custom Sections</strong><small>Choose report sections</small></label></fieldset>
                <h3 data-content-title>Report content</h3><details class="report-filter-details"><summary>View active filters</summary><dl data-report-filters></dl></details>
                <div data-custom-content><div class="report-selection-actions"><button type="button" data-selection-action="all">Select all</button><button type="button" data-selection-action="none">Clear</button></div>
                <div class="report-section-list" data-section-list></div></div>
                <span data-audit-included hidden></span>
                ${reportEditorMarkup()}
                <fieldset class="report-formats"><legend>File format</legend><label data-ppt-format hidden><input type="radio" name="report-format" value="pptx"> PowerPoint <small>One panel per full slide</small></label><label><input type="radio" name="report-format" value="pdf" checked> PDF <small>Page preview</small></label><label data-jpg-format hidden><input type="radio" name="report-format" value="jpg"> JPEG <small>Slides as images / ZIP</small></label><label data-png-format><input type="radio" name="report-format" value="png"> PNG <small>Pages as images / ZIP</small></label><label><input type="radio" name="report-format" value="xlsx"> Excel <small>Selected sheets</small></label></fieldset>
                <button class="btn btn-light" type="button" data-update-preview>Update Preview</button>
            </aside><section class="report-preview" aria-label="Report output preview"><div class="report-preview-heading"><h3>Output preview</h3><p data-preview-status role="status" aria-live="polite"></p></div><nav class="report-page-navigation" data-page-navigation aria-label="Report pages" hidden><span data-page-position></span><button type="button" data-page-prev>‹ Previous</button><button type="button" data-page-next>Next ›</button><span>Fit page</span></nav><div data-preview-pages></div></section></div>
            <footer class="report-dialog-footer"><div class="report-footer-info"><button type="button" data-reset-report>Reset</button><span data-selected-count></span></div><div><button class="btn btn-light" type="button" data-close-report>Cancel</button><button class="btn btn-primary" type="button" data-download disabled>Download</button></div></footer>
        </div>`;
        document.body.append(dialog);
        dialog.addEventListener('click',event=>{
            if(event.target.closest('[data-close-report]'))dialog.close();
            if(event.target.closest('[data-update-preview]'))updatePreview();
            if(event.target.closest('[data-download]'))download();
            if(event.target.closest('[data-report-done]')){dialog.querySelector('[data-report-page].is-open [data-report-page-toggle]')?.click();return;}
            const settingButton=event.target.closest('button[data-report-setting]');
            if(settingButton&&!busy) {reportChartSettings[reportGraph][settingButton.dataset.reportSetting]=settingButton.dataset.reportValue;populateReportEditor();dirty();}
            if(event.target.closest('[data-reset-report-charts]')&&!busy) {initializeReportEditor();dirty();}
            if(event.target.closest('[data-reset-report-cards]')&&!busy) {resetCardSettings();dirty();}
            const pageToggle=event.target.closest('[data-report-page-toggle]');
            if(pageToggle&&!busy) {const id=Number(pageToggle.dataset.reportPageToggle);openReportPage(id===activeReportPage?0:id);}
            const graphPick=event.target.closest('[data-page-graph]');
            if(graphPick&&!busy) {reportGraph=graphPick.dataset.pageGraph;populateReportEditor();}
            if(event.target.closest('[data-reset-report-page]')&&!busy) {const page=reportPageDefs.find(item=>item.id===activeReportPage);if(page&&page.graphs){page.graphs.forEach(key=>{reportChartSettings[key]=JSON.parse(JSON.stringify(reportChartBaseline[key]));});populateReportEditor();dirty();}}
            if(event.target.closest('[data-page-prev]'))navigatePreview(-1);
            if(event.target.closest('[data-page-next]'))navigatePreview(1);
            if(event.target.closest('[data-reset-report]')){dialog.querySelector('input[name="report-layout"][value="'+(window.ORDESKChargesAuditReports?.eligible(currentRoot)?'audit':'custom')+'"]').checked=true;initializeReportEditor();syncLayout();const set=currentSelection(currentRoot);set.clear();visiblePanels(currentRoot).slice(0,3).forEach(panel=>set.add(panel.dataset.reportSectionId));dialog.querySelectorAll('input[data-report-section-id]').forEach(input=>input.checked=set.has(input.dataset.reportSectionId));dialog.querySelector('input[name="report-format"][value="pdf"]').checked=true;remember(currentRoot);dirty();}
            const action=event.target.closest('[data-selection-action]');
            if(action){const set=currentSelection(currentRoot);set.clear();if(action.dataset.selectionAction==='all')visiblePanels(currentRoot).forEach(panel=>set.add(panel.dataset.reportSectionId));dialog.querySelectorAll('input[data-report-section-id]').forEach(input=>input.checked=set.has(input.dataset.reportSectionId));remember(currentRoot);dirty();}
        });
        dialog.addEventListener('change',event=>{
            const input=event.target;
            if(input.matches('[data-report-graph]')) {reportGraph=input.value;populateReportEditor();return;}
            if(input.matches('select[data-report-setting]')) {reportChartSettings[reportGraph][input.dataset.reportSetting]=input.value;populateReportEditor();}
            if(input.matches('[data-report-color-map]')) {reportChartSettings[reportGraph][input.dataset.reportColorMap][input.dataset.reportColorKey]=input.value;populateReportEditor();}
            if(input.matches('[data-report-cards]')){window.ORDESKChargesAuditReports.cardSettings[input.dataset.reportCards]=input.value||null;updateReportPages();}
            if(input.matches('input[name="report-layout"]'))syncLayout();
            if(input.matches('input[data-report-section-id]')){const set=currentSelection(currentRoot);input.checked?set.add(input.dataset.reportSectionId):set.delete(input.dataset.reportSectionId);remember(currentRoot);}
            dirty();
        });
        dialog.addEventListener('close',()=>{generation++;releasePreview();dialog.querySelector('[data-preview-pages]').replaceChildren();document.body.classList.remove('report-modal-open');opener?.focus();});
        dialog.addEventListener('keydown',event=>{
            if(event.key!=='Tab')return;
            const nodes=[...dialog.querySelectorAll('button:not(:disabled),input:not(:disabled),select:not(:disabled),summary,a[href]')].filter(node=>node.getClientRects().length);
            const first=nodes[0],last=nodes[nodes.length-1];if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
        });
    }
    function openReport(trigger) {
        if(busy){toast('Please wait for the report operation to finish.');return;}
        currentRoot=reportRoot();if(!currentRoot){toast('Wait for the dashboard to finish loading.');return;}
        if(!dialog)makeDialog();opener=trigger;releasePreview();
        const context=JSON.parse(currentRoot.dataset.reportContext);
        dialog.querySelector('[data-report-subtitle]').textContent=context.reportTitle+' · '+context.workspaceName;
        const filters=dialog.querySelector('[data-report-filters]');filters.replaceChildren();
        context.filters.forEach(filter=>filters.append(element('dt','',filter.label),element('dd','',filter.value)));
        const list=dialog.querySelector('[data-section-list]');list.replaceChildren();
        const chosen=currentSelection(currentRoot);
        visiblePanels(currentRoot).forEach(panel=>{const label=element('label');const input=element('input');input.type='checkbox';input.dataset.reportSectionId=panel.dataset.reportSectionId;input.checked=chosen.has(panel.dataset.reportSectionId);const item=context.sections.find(section=>section.id===panel.dataset.reportSectionId);label.append(input,element('span','',item?.name||text(panel.querySelector('h2'))||'KPI Summary'));list.append(label);});
        const auditEnabled=Boolean(window.ORDESKChargesAuditReports?.eligible(currentRoot));
        dialog.dataset.auditEnabled=String(auditEnabled);
        dialog.querySelector('[data-report-layouts]').hidden=!auditEnabled;
        dialog.querySelector('input[name="report-layout"][value="'+(auditEnabled?'audit':'custom')+'"]').checked=true;
        dialog.querySelector('input[name="report-format"][value="'+(reportSlides()?'pptx':'pdf')+'"]').checked=true;
        document.body.classList.add('report-modal-open');dialog.showModal();initializeReportEditor();openReportPage(0);dialog.querySelector('.report-options').scrollTop=0;syncLayout();dirty();if(countSelection()||auditMode(currentRoot))updatePreview();
    }
    document.addEventListener('click',event=>{const trigger=event.target.closest('[data-open-report]');if(trigger)openReport(trigger);});
    window.ORDESKDashboardReports={collectSnapshot,workbookSheets,createExcel,renderReportPages};
})();
