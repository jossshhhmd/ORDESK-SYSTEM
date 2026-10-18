/* V2.526: One delegated controller; isolated graph redraws on full-page and AJAX views. */
(function () {
  'use strict';
  if(window.ORDESKAdjustmentControlsLoaded)return;
  window.ORDESKAdjustmentControlsLoaded=true;
  const modes = new Set(['total', 'percent', 'both']);
  const storageKey = 'ordesk.adjustment.recordDisplay.v2.473';
  let mode = 'total';
  const metricStorageKey = 'ordesk.adjustment.summaryMetric.v2.484';
  const metrics = new Set(['qty', 'sku', 'records', 'both']);
  let metric = 'qty';
  try {
    const savedMetric = window.sessionStorage.getItem(metricStorageKey);
    if (metrics.has(savedMetric)) metric = savedMetric;
  } catch (_) { /* Graph selection still works without browser storage. */ }
  try {
    const saved = window.sessionStorage.getItem(storageKey);
    if (modes.has(saved)) mode = saved;
  } catch (_) { /* Display still works when browser storage is unavailable. */ }
  // V2.497: Choices belong to each graph, retained independently after tab replacement.
  const chartChoices = new Map();
  function chartChoice(summary) {
    const key = summary.dataset.summaryDomain || 'summary';
    if (!chartChoices.has(key)) {
      const choice = {metric:key === 'summary' ? metric : 'qty', display:key === 'summary' ? mode : 'total'};
      try {
        const saved = JSON.parse(window.sessionStorage.getItem('ordesk.adjustment.chart.v2.497.' + key) || 'null');
        if (saved && metrics.has(saved.metric)) choice.metric = saved.metric;
        if (saved && modes.has(saved.display)) choice.display = saved.display;
      } catch (_) {}
      chartChoices.set(key, choice);
    }
    const choice = chartChoices.get(key);
    // Records belongs only to graphs exposing an existing count aggregate.
    if (choice.metric === 'records' && !summary.hasAttribute('data-summary-records')) choice.metric = 'qty';
    return choice;
  }
  function saveChart(summary) {
    const key = summary.dataset.summaryDomain || 'summary';
    try { window.sessionStorage.setItem('ordesk.adjustment.chart.v2.497.' + key, JSON.stringify(chartChoice(summary))); } catch (_) {}
  }
  function dashboard() { return document.getElementById('adjustmentDashboardContent'); }
  function summaryText(value, total, percent, available = true, displayMode = mode) {
    if (!available) { value.textContent = '—'; return; }
    if (displayMode === 'both') {
      const share = document.createElement('small');
      share.className = 'summary-movement-share';
      share.textContent = '(' + percent + ')';
      value.replaceChildren(document.createTextNode(total), share);
    } else value.textContent = displayMode === 'percent' ? percent : total;
  }
  // V2.501: Fit only category names; preserve full text and native title tooltip.
  let categoryFitFrame = 0;
  function fitCategoryLabels() {
    const root = dashboard();
    if (!root) return;
    root.querySelectorAll('[data-summary-domain="category"] .summary-period-heading').forEach(label => {
      let text = label.querySelector('.summary-category-label');
      if (!text) {
        text = document.createElement('span');
        text.className = 'summary-category-label';
        text.textContent = label.textContent;
        label.replaceChildren(text);
      }
      const available = label.clientWidth - 4;
      if (available <= 0) return;
      text.style.transform = 'none';
      text.style.fontSize = '10px';
      let width = text.getBoundingClientRect().width;
      if (width > available) {
        text.style.fontSize = Math.max(8, 10 * available / width) + 'px';
        width = text.getBoundingClientRect().width;
      }
      text.style.transform = 'scaleX(' + Math.min(1, available / Math.max(1, width)) + ')';
    });
  }
  function scheduleCategoryLabels() {
    cancelAnimationFrame(categoryFitFrame);
    categoryFitFrame = requestAnimationFrame(fitCategoryLabels);
  }
  const categoryObserved = new WeakSet();
  const categoryResize = typeof ResizeObserver === 'function' ? new ResizeObserver(scheduleCategoryLabels) : null;
  window.addEventListener('resize', scheduleCategoryLabels);
  if (document.fonts) document.fonts.ready.then(scheduleCategoryLabels);
  // V2.507: Each Company period mode keeps its own multi-selection.
  function companyPeriodSelection(summary) {
    const quarterly=summary.dataset.companyPeriodMode==='quarterly';
    const key=quarterly?'companySelectedQuarters':'companySelectedMonths';
    const maximum=quarterly?4:12;
    const selected=new Set((summary.dataset[key]||'').split(',').filter(v=>/^\d+$/.test(v)).map(Number).filter(v=>v>=1&&v<=maximum));
    return {key, quarterly, selected};
  }
  function applyCompanyPeriod(summary, displayMode) {
    if(summary.dataset.summaryDomain !== 'company' || !summary.dataset.companyMonths || summary.dataset.companyMonths === 'null') return;
    let periods;try { periods=JSON.parse(summary.dataset.companyMonths); } catch (_) { return; }
    const {selected, quarterly}=companyPeriodSelection(summary);
    const selectionMode=summary.dataset.companyPeriodMode || 'monthly';
    const totals=new Map();let skuBase=0;
    Object.entries(periods).forEach(([m, rows])=>{
      const month=Number(m);
      if(selected.size && (month<1 || !selected.has(quarterly?Math.ceil(month/3):month)))return;
      rows.forEach(row=>{const t=totals.get(row.label)||{qty:0,sku:0,records:0,qtyRows:0};t.qty+=Number(row.qty_total)||0;t.sku+=Number(row.sku_total)||0;t.records+=Number(row.records)||0;t.qtyRows+=Number(row.numeric_qty_rows)||0;totals.set(row.label,t);skuBase+=Number(row.sku_total)||0;});
    });
    const qtyBase=[...totals.values()].reduce((n,t)=>n+Math.abs(t.qty),0);
    const num=n=>n.toLocaleString('en-US',{maximumFractionDigits:2});
    const pct=(n,base)=>(base>0?100*n/base:0).toFixed(2)+'%';
    summary.querySelectorAll('[data-summary-graph-period]').forEach(plot=>{
      const t=totals.get(plot.dataset.periodTitle)||{qty:0,sku:0,records:0,qtyRows:0};
      ['qty','sku'].forEach(key=>{plot.dataset[key]=String(t[key]);plot.dataset[key+'Total']=num(t[key]);plot.dataset[key+'Percent']=pct(t[key],key==='qty'?qtyBase:skuBase);plot.dataset[key+'Available']=key==='qty' && t.records>0 && !t.qtyRows?'0':'1';
        const cell=plot.closest('.summary-period-card').querySelector('[data-summary-'+key+'-total]');if(cell){cell.dataset['summary'+(key==='qty'?'Qty':'Sku')+'Total']=String(t[key]);const value=cell.querySelector('[data-adjustment-summary-value]');if(value){value.dataset.total=plot.dataset[key+'Available']==='0'?'—':num(t[key]);value.dataset.percent=plot.dataset[key+'Available']==='0'?'—':plot.dataset[key+'Percent'];}}});
    });
    const root=dashboard();root.querySelectorAll('[data-company-summary-name]').forEach(row=>{const t=totals.get(row.dataset.companySummaryName)||{qty:0,sku:0,records:0,qtyRows:0};row.querySelector('[data-company-summary-records]').textContent=num(t.records);
      ['qty','sku'].forEach(key=>{const value=row.querySelector('[data-company-summary-'+key+']');summaryText(value,num(t[key]),pct(t[key],key==='qty'?qtyBase:skuBase),key!=='qty'||!t.records||t.qtyRows>0,displayMode);value.classList.toggle('negative',t[key]<0);});});
    summary.querySelectorAll('button[data-company-period]').forEach(b=>{const token=b.dataset.companyPeriod;const active=token==='all'?selected.size===0:selected.has(Number(token.slice(1)))&&token[0]===(quarterly?'q':'m');b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    summary.querySelectorAll('[data-company-period-mode]').forEach(b=>{const active=b.dataset.companyPeriodMode===selectionMode;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    summary.querySelectorAll('[data-company-period-list]').forEach(list=>list.hidden=list.dataset.companyPeriodList!==selectionMode);
    const caption=summary.querySelector('[data-company-period-caption]');
    const labels=[...selected].sort((a,b)=>a-b).map(v=>quarterly?'Q'+v:new Date(2000,v-1,1).toLocaleString('en-US',{month:'short'}));
    if(caption)caption.textContent=(labels.length?labels.join(' + '):'All applied periods')+' · Click periods to add/remove · Company graph and Summary only';
  }
  function renderCompanySummaryBars(summary) {
    if(summary.dataset.summaryDomain!=='company')return;
    const plots=[...summary.querySelectorAll('[data-summary-graph-period]')];
    const byName=new Map(plots.map(plot=>[plot.dataset.periodTitle,plot]));
    const metric=chartChoice(summary).metric;
    const maxima={qty:Math.max(1,...plots.map(p=>Math.abs(Number(p.dataset.qty)||0))),sku:Math.max(1,...plots.map(p=>Math.abs(Number(p.dataset.sku)||0)))};
    const root=dashboard();const heading=root.querySelector('[data-company-summary-movement-label]');if(heading)heading.textContent='Movement · '+(metric==='both'?'Qty / SKU':metric==='sku'?'SKU':'Qty');
    root.querySelectorAll('[data-company-summary-name]').forEach(row=>{
      const plot=byName.get(row.dataset.companySummaryName);if(!plot)return;
      ['qty','sku'].forEach(key=>{const series=row.querySelector('[data-company-summary-bar-series="'+key+'"]');const bar=row.querySelector('[data-company-summary-bar="'+key+'"]');if(!series||!bar)return;
        series.hidden=metric!=='both'&&metric!==key;
        const available=plot.dataset[key+'Available']!=='0';const value=available?(Number(plot.dataset[key])||0):0;
        bar.style.width=(100*Math.abs(value)/maxima[key])+'%';bar.classList.toggle('negative',value<0);
        bar.title=(key==='sku'?'SKU ':'Qty ')+(available?plot.dataset[key+'Total']:'—');
      });
    });
  }
  // V2.510: Horizontal panels share rendering, but keep separate chart domains/state.
  function renderHorizontalBreakdown(summary) {
    const choice=chartChoice(summary);summary.dataset.recordDisplay=choice.display;summary.dataset.summaryMetric=choice.metric;
    const rows=[...summary.querySelectorAll('[data-location-row]')];
    const field=key=>key[0].toUpperCase()+key.slice(1);
    const available=(row,key)=>row.dataset['location'+field(key)+'Available']!=='0';
    const raw=(row,key)=>available(row,key)?Number(row.dataset['location'+field(key)])||0:0;
    const qtyBase=rows.reduce((n,r)=>n+Math.abs(raw(r,'qty')),0),skuBase=rows.reduce((n,r)=>n+raw(r,'sku'),0),recordBase=rows.reduce((n,r)=>n+raw(r,'records'),0);
    const maxima={qty:Math.max(1,...rows.map(r=>Math.abs(raw(r,'qty')))),sku:Math.max(1,...rows.map(r=>Math.abs(raw(r,'sku')))),records:Math.max(1,...rows.map(r=>raw(r,'records')))};
    summary.querySelectorAll('[data-adjustment-graph-metric]').forEach(b=>{const active=b.dataset.adjustmentGraphMetric===choice.metric;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    summary.querySelectorAll('[data-adjustment-display-mode]').forEach(b=>{const active=b.dataset.adjustmentDisplayMode===choice.display;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    const heading=summary.querySelector('[data-location-movement-heading]');if(heading)heading.textContent='Movement · '+(choice.metric==='both'?'Qty / SKU':choice.metric==='records'?'Records':choice.metric==='sku'?'SKU':'Qty');
    rows.forEach(row=>['qty','sku','records'].forEach(key=>{
      const value=raw(row,key),isAvailable=available(row,key),base=key==='qty'?qtyBase:key==='sku'?skuBase:recordBase;
      let ratio=base>0?100*value/base:0;if(Math.abs(ratio)<0.005)ratio=0;
      const total=row.dataset['location'+field(key)+'Total'];
      const output=row.querySelector('[data-location-value="'+key+'"]');if(!output)return;summaryText(output,total,ratio.toFixed(2)+'%',isAvailable,key==='records'&&choice.metric!=='records'?'total':choice.display);
      if(key==='records'){output.dataset.total=total;output.dataset.percent=ratio.toFixed(2)+'%';}
      if(key==='qty')output.parentElement.classList.toggle('negative',value<0);
      const series=row.querySelector('[data-location-series="'+key+'"]');if(series)series.hidden=choice.metric==='both'?key==='records':choice.metric!==key;
      const bar=row.querySelector('[data-location-bar="'+key+'"]');if(!bar)return;bar.style.width=(100*Math.abs(value)/maxima[key])+'%';bar.title=(key==='records'?'Records ':key==='qty'?'Qty ':'SKU ')+(isAvailable?total:'—');
    }));
  }

  const analysisPeriodChoices=new Map(),analysisPeriodOriginals=new WeakMap();
  function analysisPeriodChoice(panel){
    const key=panel.dataset.summaryDomain;
    if(!analysisPeriodChoices.has(key)){
      let saved;try{saved=JSON.parse(sessionStorage.getItem('ordesk.adjustment.period.v525.'+key)||'null');}catch(_){}
      const valid=(list,max)=>Array.isArray(list)?list.filter(v=>Number.isInteger(v)&&v>=1&&v<=max):[];
      analysisPeriodChoices.set(key,{mode:saved?.mode==='quarterly'?'quarterly':'monthly',months:valid(saved?.months,12),quarters:valid(saved?.quarters,4)});
    }
    return analysisPeriodChoices.get(key);
  }
  function periodRows(value){
    if(Array.isArray(value))return value;
    if(value && typeof value==='object')return Object.values(value);
    return [];
  }
  function applyAnalysisPeriod(panel){
    if(!panel.hasAttribute('data-analysis-periods'))return;
    let periods,bases;try{periods=JSON.parse(panel.dataset.analysisPeriods);bases=periodRows(JSON.parse(panel.dataset.analysisPeriodBases));}catch(error){throw new Error('Period data are unavailable. Refresh the dashboard.');}
    if(periods===null)return;
    const choice=analysisPeriodChoice(panel),quarterly=choice.mode==='quarterly',selected=new Set(quarterly?choice.quarters:choice.months);
    const plots=[...panel.querySelectorAll('[data-summary-graph-period]')];
    const keys=['qty','sku','records'];
    if(!analysisPeriodOriginals.has(panel))analysisPeriodOriginals.set(panel,plots.map(plot=>({plot,values:Object.fromEntries(keys.flatMap(key=>['','Total','Percent','Available'].map(suffix=>[key+suffix,plot.dataset[key+suffix]])))})));
    const originals=analysisPeriodOriginals.get(panel);
    const totals=new Map();let skuBase=0,recordBase=0,grossQty=0;
    const includes=m=>!selected.size || (m>=1&&m<=12&&selected.has(quarterly?Math.ceil(m/3):m));
    Object.entries(periods).forEach(([month,rows])=>{if(!includes(Number(month)))return;periodRows(rows).forEach(row=>{const t=totals.get(row.label)||{qty:0,sku:0,records:0,qtyRows:0};t.qty+=Number(row.qty_total)||0;t.sku+=Number(row.sku_total)||0;t.records+=Number(row.records)||0;t.qtyRows+=Number(row.numeric_qty_rows)||0;totals.set(row.label,t);});});
    (bases||[]).forEach(row=>{if(!includes(Number(row.report_month)))return;skuBase+=Number(row.sku_total)||0;recordBase+=Number(row.records)||0;grossQty+=Math.abs(Number(row.qty_positive)||0)+Math.abs(Number(row.qty_negative)||0);});
    const qtyBase=panel.dataset.summaryDomain==='alliance'?grossQty:[...totals.values()].reduce((n,t)=>n+Math.abs(t.qty),0);
    const format=n=>n.toLocaleString('en-US',{maximumFractionDigits:2});
    originals.forEach(({plot,values})=>{
      if(!selected.size){Object.entries(values).forEach(([key,value])=>{if(value===undefined)delete plot.dataset[key];else plot.dataset[key]=value;});}
      else{
        const t=totals.get(plot.dataset.periodTitle)||{qty:0,sku:0,records:0,qtyRows:0};
        keys.forEach(key=>{const available=key!=='qty'||!t.records||t.qtyRows>0,base=key==='qty'?qtyBase:key==='sku'?skuBase:recordBase;
          let share=base>0?100*t[key]/base:0;if(Math.abs(share)<0.005)share=0;
          plot.dataset[key]=String(t[key]);plot.dataset[key+'Available']=available?'1':'0';plot.dataset[key+'Total']=available?format(t[key]):'—';plot.dataset[key+'Percent']=available?share.toFixed(2)+'%':'—';
        });
      }
      keys.forEach(key=>{const cell=plot.closest('.summary-period-card').querySelector('[data-summary-'+key+'-total]');if(!cell)return;
        cell.dataset['summary'+key[0].toUpperCase()+key.slice(1)+'Total']=plot.dataset[key];
        let value=cell.querySelector('[data-adjustment-summary-value]');
        if(!value){value=document.createElement('span');value.className='adjustment-record-value';value.dataset.adjustmentSummaryValue='';value.dataset.adjustmentRecordValue='';cell.replaceChildren(value);}
        value.dataset.total=plot.dataset[key+'Total'];value.dataset.percent=plot.dataset[key+'Percent'];
        const groupCell=cell.closest('.summary-period-cell');groupCell.classList.toggle('negative',key==='qty'&&Number(plot.dataset.qty)<0);
        groupCell.setAttribute('aria-label',plot.dataset.periodTitle+' '+(key==='sku'?'SKU':key==='records'?'Records':'Qty')+' '+plot.dataset[key+'Total']);
        if(value)value.title=selected.size?'Share within selected periods and active filters':'Share within active filters';
      });
    });
    panel.querySelectorAll('[data-analysis-period-mode]').forEach(b=>{const active=b.dataset.analysisPeriodMode===choice.mode;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    panel.querySelectorAll('[data-analysis-period-list]').forEach(list=>list.hidden=list.dataset.analysisPeriodList!==choice.mode);
    panel.querySelectorAll('[data-analysis-period]').forEach(b=>{const token=b.dataset.analysisPeriod,active=token==='all'?!selected.size:selected.has(Number(token.slice(1)))&&token[0]===(quarterly?'q':'m');b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    const caption=panel.querySelector('[data-local-period-caption]'),labels=[...selected].sort((a,b)=>a-b).map(n=>quarterly?'Q'+n:new Date(2000,n-1,1).toLocaleString('en-US',{month:'short'}).toUpperCase());
    if(caption)caption.textContent=(labels.length?labels.join(' + '):'All applied periods')+' · Click periods to add/remove · This graph only';
  }
  // V2.527: Period-specific presentation over the existing selected-period bases.
  function renderAnalysisComparison(panel, periods, bases, selection) {
    const quarterly = selection.mode === 'quarterly';
    const selected = [...(quarterly ? selection.quarters : selection.months)].sort((a, b) => a - b);
    const cards = [...panel.querySelectorAll('.summary-period-card')];
    panel.classList.toggle('analysis-comparing', selected.length > 0);
    cards.forEach(card => card.querySelector('.analysis-comparison[data-analysis-comparison]')?.remove());
    if (!selected.length) {
      cards.forEach(card => delete card.querySelector('[data-summary-graph-period]').dataset.analysisComparison);
      return;
    }

    const label = key => ({qty: 'Qty', sku: 'SKU', records: 'Records'})[key];
    const format = value => value.toLocaleString('en-US', {maximumFractionDigits: 2});
    const enabled = chartChoice(panel).metric === 'both' ? ['qty', 'sku'] : [chartChoice(panel).metric];
    const display = chartChoice(panel).display;
    const matches = month => selected.includes(quarterly ? Math.ceil(month / 3) : month) && month >= 1 && month <= 12;
    const combined = new Map();
    const buckets = selected.map(number => ({
      number,
      period: quarterly ? 'Q' + number : ['JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC'][number - 1],
      groups: new Map()
    }));
    Object.entries(periods).forEach(([monthText, rows]) => {
      const month = Number(monthText);
      if (!matches(month)) return;
      const bucket = buckets.find(item => item.number === (quarterly ? Math.ceil(month / 3) : month));
      periodRows(rows).forEach(row => {
        const totals = bucket.groups.get(row.label) || {qty: 0, sku: 0, records: 0, qtyRows: 0};
        totals.qty += Number(row.qty_total) || 0;
        totals.sku += Number(row.sku_total) || 0;
        totals.records += Number(row.records) || 0;
        totals.qtyRows += Number(row.numeric_qty_rows) || 0;
        bucket.groups.set(row.label, totals);
        combined.set(row.label, (combined.get(row.label) || 0) + (Number(row.qty_total) || 0));
      });
    });
    // Preserve V2.525 denominators across the selected periods, including Alliance gross Qty.
    const denominators = {qty: 0, sku: 0, records: 0};
    bases.forEach(row => {
      if (!matches(Number(row.report_month))) return;
      denominators.sku += Number(row.sku_total) || 0;
      denominators.records += Number(row.records) || 0;
      denominators.qty += Math.abs(Number(row.qty_positive) || 0) + Math.abs(Number(row.qty_negative) || 0);
    });
    if (panel.dataset.summaryDomain !== 'alliance') {
      denominators.qty = [...combined.values()].reduce((sum, value) => sum + Math.abs(value), 0);
    }
    const maxima = {qty: 1, sku: 1, records: 1};
    buckets.forEach(bucket => bucket.groups.forEach(totals => {
      Object.keys(maxima).forEach(key => maxima[key] = Math.max(maxima[key], Math.abs(totals[key])));
    }));
    const element = (tag, className, content) => {
      const node = document.createElement(tag);
      node.className = className;
      if (content !== undefined) node.textContent = content;
      return node;
    };
    cards.forEach(card => {
      const plot = card.querySelector('[data-summary-graph-period]');
      const group = plot.dataset.periodTitle;
      const records = buckets.map(bucket => {
        const totals = bucket.groups.get(group) || {qty: 0, sku: 0, records: 0, qtyRows: 0};
        const record = {period: bucket.period};
        enabled.forEach(key => {
          const available = key !== 'qty' || !totals.records || totals.qtyRows > 0;
          let share = denominators[key] > 0 ? 100 * totals[key] / denominators[key] : 0;
          if (Math.abs(share) < 0.005) share = 0;
          record[key] = available ? totals[key] : null;
          record[key + 'Pct'] = available ? share : null;
        });
        return record;
      });
      plot.dataset.analysisComparison = JSON.stringify(records);
      const wrapper = element('div', 'analysis-comparison');
      wrapper.dataset.analysisComparison = '';
      wrapper.style.setProperty('--analysis-series-columns', Math.min(6, records.length * enabled.length));
      wrapper.style.setProperty('--analysis-value-height', display === 'both' ? '32px' : '17px');
      const chart = element('div', 'analysis-comparison-bars');
      chart.setAttribute('role', 'group');
      chart.setAttribute('aria-label', group + ' by selected ' + (quarterly ? 'quarters' : 'months'));
      const table = element('table', 'analysis-comparison-values');
      const caption = element('caption', 'analysis-comparison-caption', group);
      table.append(caption);
      const body = document.createElement('tbody');
      // Metric-first order keeps matching period values adjacent in the aligned table.
      enabled.forEach(key => records.forEach(record => {
        const identifier = record.period + ' ' + label(key);
        const available = record[key] !== null;
        const total = available ? format(record[key]) : '—';
        const percent = available ? record[key + 'Pct'].toFixed(2) + '%' : '—';
        const row = document.createElement('tr');
        row.dataset.analysisMetric = key;
        const heading = element('th', '', identifier);
        heading.scope = 'row';
        const valueCell = document.createElement('td');
        const value = element('strong', record[key] < 0 ? 'negative' : '');
        summaryText(value, total, percent, available, display);
        value.title = group + ' · ' + identifier + ' · ' + total + ' · ' + percent;
        valueCell.append(value);
        row.append(heading, valueCell);
        body.append(row);
      }));
      records.forEach(record => enabled.forEach(key => {
        const identifier = record.period + ' ' + label(key);
        const series = element('div', 'analysis-comparison-series');
        const bar = element('div', 'summary-period-bar');
        bar.dataset.analysisMetric = key;
        bar.dataset.analysisSign = record[key] < 0 ? 'negative' : 'positive';
        bar.style.height = (record[key] === null ? 0 : Math.max(record[key] === 0 ? 2 : 5, Math.abs(record[key]) / maxima[key] * 130)) + 'px';
        bar.title = group + ' · ' + identifier + ' · ' + (record[key] === null ? '—' : format(record[key]));
        const chip = element('small', 'analysis-period-chip', identifier);
        chip.dataset.analysisMetric = key;
        series.setAttribute('aria-label', bar.title);
        series.append(bar, chip);
        chart.append(series);
      }));
      table.append(body);
      wrapper.append(chart, table);
      card.append(wrapper);
    });
    const description = panel.querySelector('[data-summary-metric-description]');
    if (description) description.textContent = enabled.map(label).join(' and ') + ' by selected ' + (quarterly ? 'quarters' : 'months') + ' · separate metric scales';
    const note = panel.querySelector('[data-summary-percentage-description]');
    if (note) note.textContent = 'Each period is shown separately. Percentages keep the existing bases across selected periods and active filters. Compare exact values in the labelled rows.';
  }

  function graphError(panel,error){
    console.error('ORDESK dashboard controls:',panel.dataset.summaryDomain||'summary',error);
    let note=panel.querySelector('[data-graph-control-status]');
    if(!note){note=document.createElement('p');note.className='analysis-period-note';note.dataset.graphControlStatus='';note.setAttribute('role','status');(panel.querySelector('.panel-head')||panel).after(note);}
    note.textContent='This graph could not update. Refresh the dashboard and try again.';
  }
  // V2.592: Adjustment Summary period picker. Unselected periods are hidden; data and filters are unchanged.
  const summaryPeriodSelections = new Map();
  function summaryPeriodMode(summary) {
    const active = summary.querySelector('.trend-switch a.active');
    return active && /quarter/i.test(active.textContent) ? 'quarterly' : 'monthly';
  }
  function summaryPeriodSaved(mode) {
    if (!summaryPeriodSelections.has(mode)) {
      let saved = null;
      try { saved = JSON.parse(window.sessionStorage.getItem('ordesk.adjustment.summaryPeriods.v2.592.' + mode) || 'null'); } catch (_) {}
      summaryPeriodSelections.set(mode, Array.isArray(saved) ? saved.filter(item => typeof item === 'string') : null);
    }
    return summaryPeriodSelections.get(mode);
  }
  function summaryPeriodSave(mode, selection) {
    summaryPeriodSelections.set(mode, selection);
    try { window.sessionStorage.setItem('ordesk.adjustment.summaryPeriods.v2.592.' + mode, JSON.stringify(selection)); } catch (_) {}
  }
  function applySummaryPeriods(summary) {
    const grid = summary.querySelector('.summary-period-grid');
    const cards = Array.from(summary.querySelectorAll('.summary-period-card'));
    if (!grid || !cards.length) return;
    const mode = summaryPeriodMode(summary);
    const labels = cards.map(card => ((card.querySelector('.summary-period-heading') || {}).textContent || '').trim());
    const saved = summaryPeriodSaved(mode);
    const chosen = new Set(saved === null ? labels : saved.filter(label => labels.includes(label)));
    cards.forEach((card, index) => { card.hidden = !chosen.has(labels[index]); });
    const visible = cards.filter(card => !card.hidden);
    grid.style.setProperty('--summary-periods', String(Math.max(1, visible.length)));
    grid.removeAttribute('data-few');
    const plotOf = card => card.querySelector('[data-summary-graph-period]');
    // Qty % keeps its documented basis: signed period Qty / absolute net Qty across the displayed periods.
    const base = visible.reduce((total, card) => { const plot = plotOf(card); return total + (!plot || plot.dataset.qtyAvailable === '0' ? 0 : Math.abs(Number(plot.dataset.qty) || 0)); }, 0);
    cards.forEach(card => {
      const plot = plotOf(card);
      if (!plot) return;
      let percent = '—';
      if (plot.dataset.qtyAvailable !== '0') {
        let ratio = base > 0 ? 100 * (Number(plot.dataset.qty) || 0) / base : 0;
        if (Math.abs(ratio) < 0.005) ratio = 0;
        percent = ratio.toFixed(2) + '%';
      }
      plot.dataset.qtyPercent = percent;
      const cell = card.querySelector('.summary-qty-cell [data-adjustment-summary-value]');
      if (cell) cell.dataset.percent = percent;
    });
    summary.querySelectorAll('[data-summary-period-option]').forEach(box => { box.checked = chosen.has(box.value); });
    const count = summary.querySelector('[data-summary-period-count]');
    if (count) count.textContent = visible.length + ' of ' + cards.length + ' ' + (mode === 'quarterly' ? 'quarters' : 'months');
    const empty = summary.querySelector('[data-summary-period-empty]');
    if (empty) empty.hidden = visible.length > 0;
    summary.dataset.periodSubset = visible.length < cards.length ? visible.length + ' of ' + cards.length : '';
  }
  function renderGraph(root) {
    if (categoryResize && !categoryObserved.has(root)) { categoryResize.observe(root); categoryObserved.add(root); }
    scheduleCategoryLabels();
    const panels=root.matches('[data-adjustment-summary]')?[root]:[...root.querySelectorAll('[data-adjustment-summary]')];
    panels.forEach(summary => {
      try {
      const status=summary.querySelector('[data-graph-control-status]');if(status)status.remove();
      if(['locations','business_group'].includes(summary.dataset.summaryDomain)){renderHorizontalBreakdown(summary);return;}
      const choice = chartChoice(summary);
      const metric = choice.metric;
      const mode = choice.display;
      summary.dataset.recordDisplay = mode;
      try{applyAnalysisPeriod(summary);}catch(error){graphError(summary,error);}
      if(!summary.dataset.summaryDomain)applySummaryPeriods(summary);
      applyCompanyPeriod(summary, mode);
      renderCompanySummaryBars(summary);
      summary.querySelectorAll('[data-adjustment-summary-value]').forEach(value => summaryText(value, value.dataset.total, value.dataset.percent, true, mode));
      summary.querySelectorAll('[data-adjustment-graph-metric]').forEach(button => {
        const active = button.dataset.adjustmentGraphMetric === metric;
        button.classList.toggle('active', active);button.setAttribute('aria-pressed', String(active));
      });
      summary.querySelectorAll('[data-adjustment-display-mode]').forEach(button => {
        const active = button.dataset.adjustmentDisplayMode === mode;
        button.classList.toggle('active', active);button.setAttribute('aria-pressed', String(active));
      });
      summary.dataset.summaryMetric = metric;
      const legend = summary.querySelector('[data-summary-both-legend]');
      if (legend) legend.hidden = metric !== 'both';
      const plots = Array.from(summary.querySelectorAll('[data-summary-graph-period]'));
      const primaryMetric = metric === 'both' ? 'qty' : metric;
      const available = (plot, key = primaryMetric) => plot.dataset[key + 'Available'] !== '0';
      const rawValue = (plot, key = primaryMetric) => available(plot, key) ? Number(plot.dataset[key]) || 0 : 0;
      const maximum = Math.max(1, ...plots.map(plot => Math.abs(rawValue(plot))));
      const skuMaximum = Math.max(1, ...plots.map(plot => Math.abs(rawValue(plot, 'sku'))));
      plots.forEach(plot => {
        const raw = rawValue(plot);
        const total = plot.dataset[primaryMetric + 'Total'];
        const percent = plot.dataset[primaryMetric + 'Percent'];
        const label = primaryMetric === 'records' ? 'Records' : primaryMetric === 'sku' ? 'Total SKU' : 'Net Qty';
        const value = plot.querySelector('[data-adjustment-graph-value]');
        const bar = plot.querySelector('.summary-primary-series .summary-period-bar');
        if (value) summaryText(value, total, percent, available(plot), mode);
        if (bar) {
          bar.style.height = Math.max(7, Math.round(Math.abs(raw) / maximum * 175)) + 'px';
          bar.title = plot.dataset.periodTitle + ' • ' + label + ' ' + total + ' • ' + percent;
        }
        const secondary = plot.querySelector('.summary-secondary-series');
        const primaryLabel = plot.querySelector('[data-summary-primary-label]');
        if (primaryLabel) primaryLabel.hidden = metric !== 'both';
        if (secondary) {
          secondary.hidden = metric !== 'both';
          const skuRaw = rawValue(plot, 'sku');
          secondary.classList.toggle('negative', skuRaw < 0);
          const skuValue = secondary.querySelector('[data-adjustment-secondary-value]');
          const skuBar = secondary.querySelector('.summary-period-bar');
          if (skuValue) summaryText(skuValue, plot.dataset.skuTotal, plot.dataset.skuPercent, available(plot, 'sku'), mode);
          if (skuBar) {
            skuBar.style.height = Math.max(7, Math.round(Math.abs(skuRaw) / skuMaximum * 175)) + 'px';
            skuBar.title = plot.dataset.periodTitle + ' • Total SKU ' + plot.dataset.skuTotal + ' • ' + plot.dataset.skuPercent;
          }
        }
        plot.classList.toggle('negative', raw < 0);
        plot.setAttribute('aria-label', plot.dataset.periodTitle + ' ' + label + ' ' + total + ' (' + percent + ')' + (metric === 'both' ? ' • Total SKU ' + plot.dataset.skuTotal + ' (' + plot.dataset.skuPercent + ')' : ''));
      });
      summary.querySelectorAll('[data-summary-row-label]').forEach(label => label.classList.toggle('is-selected-summary-row', (metric === 'both' && ['qty','sku'].includes(label.dataset.summaryRowLabel)) || label.dataset.summaryRowLabel === metric));
      const chips = summary.querySelector('[data-summary-chips]');
      if (chips) {
        // V2.597: breakdown panels switch periods with [data-analysis-period-mode] buttons instead of
        // the Trend Period links, so read whichever control this panel actually has.
        const period = summary.querySelector('.trend-switch a.active')
          || summary.querySelector('[data-analysis-period-mode].active')
          || summary.querySelector('[data-company-period-mode].active');
        const parts = [];
        if (period) parts.push(period.textContent.trim() + (summary.dataset.periodSubset ? ' (' + summary.dataset.periodSubset + ')' : ''));
        parts.push(({qty:'Qty', sku:'SKU', records:'Records', both:'Both'})[metric] || 'Qty');
        parts.push(({total:'Total', percent:'%', both:'Total + %'})[mode] || 'Total');
        chips.textContent = parts.join(' · ');
      }
      const reasonDomain = summary.dataset.summaryDomain === 'reason';
      const description = summary.querySelector('[data-summary-metric-description]');
      if (description) description.textContent = metric === 'both' ? 'Qty and SKU by period · separate series scales' : metric === 'sku' ? 'SKU count by period · current filtered records' : 'Net Qty by period · signed inventory quantity';
      const percentageDescription = summary.querySelector('[data-summary-percentage-description]');
      if (percentageDescription) percentageDescription.textContent = metric === 'both' ? 'Qty % uses absolute net period Qty; SKU % uses filtered Total SKUs. Each series uses its own scale.' : metric === 'sku' ? 'SKU % uses period SKU count divided by Total SKUs in the current filtered results.' : 'Qty % uses signed period Qty divided by absolute net Qty across displayed periods.';
      if (summary.dataset.summaryDomain === 'alliance') {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by Alliance prefix · separate scales · current filters' : metric === 'sku' ? 'SKU count by Alliance prefix · current filters' : 'Net Qty by Alliance prefix · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Qty % = signed prefix Qty / positive plus absolute negative Qty in all filtered records. SKU % = prefix SKU / filtered Total SKUs. Percentages use all filtered records; each series uses its own scale.';
      }
      if (summary.dataset.summaryDomain === 'company') {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by company · separate scales · current filters' : metric === 'sku' ? 'SKU count by company · current filters' : 'Net Qty by company · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Qty % uses signed company Qty divided by absolute net Qty across companies. SKU % uses company SKU count divided by Total SKUs in the selected Company period. Each series uses its own scale.';
      }
      if (summary.dataset.summaryDomain === 'category') {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by inventory category · separate scales · current filters' : metric === 'sku' ? 'SKU count by inventory category · current filters' : 'Net Qty by inventory category · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Qty % uses signed category Qty divided by absolute net Qty across categories. SKU % uses category SKU count divided by filtered Total SKUs. Each series uses its own scale.';
      }
      if (reasonDomain) {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by reason · separate series scales · current filters' : metric === 'sku' ? 'SKU count by reason · current filters' : 'Net Qty by reason · signed inventory quantity · current filters';
        if (percentageDescription) percentageDescription.textContent = metric === 'both' ? 'Qty % uses signed reason Qty divided by absolute net Qty across reasons; SKU % uses filtered Total SKUs. Each series uses its own scale.' : metric === 'sku' ? 'SKU % uses reason SKU count divided by Total SKUs in the current filtered results.' : 'Qty % uses signed reason Qty divided by absolute net Qty across displayed reasons.';
      }
      if (metric === 'records') {
        const group = {reason:'adjustment type',alliance:'Alliance prefix',category:'inventory category'}[summary.dataset.summaryDomain] || 'period';
        if (description) description.textContent = 'Records by ' + group + ' · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Records % uses group record count divided by all records in the current filtered results. Records count posted rows, including rows without an Item or Quantity.';
      }
      if(summary.hasAttribute('data-analysis-periods') && summary.dataset.analysisPeriods!=='null'){
        const periodChoice=analysisPeriodChoice(summary),selected=periodChoice.mode==='quarterly'?periodChoice.quarters:periodChoice.months;
        if(selected.length && percentageDescription)percentageDescription.textContent=metric==='records'?'Records % uses group record count divided by all records in the selected periods and active filters.':metric==='sku'?'SKU % uses group SKU divided by all SKUs in the selected periods and active filters.':'Qty % uses signed group Qty divided by '+(summary.dataset.summaryDomain==='alliance'?'positive plus absolute negative Qty in selected periods':'absolute net Qty across groups in selected periods')+'. SKU and Records shares use the same selected periods. Each series uses its own scale.';
      }
      if (summary.hasAttribute('data-analysis-periods') && summary.dataset.analysisPeriods !== 'null') {
        renderAnalysisComparison(summary, JSON.parse(summary.dataset.analysisPeriods), periodRows(JSON.parse(summary.dataset.analysisPeriodBases)), analysisPeriodChoice(summary));
      }
      }catch(error){graphError(summary,error);}
    });
  }
  // V2.513: Colors are cosmetic, per user/browser/workspace/panel.
  const paletteDefaults={positive:'#4d82dd',negative:'#c55353',sku:'#8056cd',records:'#168a86'};
  const panelPalettes=new Map(),paletteOriginals=new WeakMap();
  const paletteHex=v=>typeof v==='string'&&/^#[0-9a-f]{6}$/i.test(v);
  const paletteBars='.summary-period-bar, .hbar-fill, .progress-track > i, [data-company-summary-bar]';
  function paletteKey(panel,root){
    const title=panel.querySelector('h2')?.textContent.trim()||'Graph';
    return 'ordesk.adjustment.colors.v2.513.'+root.dataset.paletteOwner+'.'+root.dataset.workspace+'.'+(panel.dataset.summaryDomain||panel.id||title);
  }
  function panelPalette(key){
    if(!panelPalettes.has(key)){let saved=null;try{const data=JSON.parse((window.ORDESKPrefs||localStorage).getItem(key)||'null');if(data&&['positive','negative','sku'].every(k=>paletteHex(data[k])))saved={...paletteDefaults,...data,records:paletteHex(data.records)?data.records:paletteDefaults.records};}catch(_){}panelPalettes.set(key,saved);}
    return panelPalettes.get(key);
  }
  function paletteSeries(bar,panel){
    if (bar.dataset.analysisMetric) return bar.dataset.analysisMetric === 'qty' ? bar.dataset.analysisSign : bar.dataset.analysisMetric;
    if(bar.classList.contains('legend-sku')||bar.dataset.companySummaryBar==='sku'||bar.dataset.locationBar==='sku'||bar.closest('.summary-secondary-series'))return 'sku';
    if(bar.classList.contains('legend-qty'))return 'positive';
    if(bar.classList.contains('summary-period-bar')){
      if(panel.dataset.summaryMetric==='records')return 'records';
      if(panel.dataset.summaryMetric==='sku')return 'sku';
      return bar.closest('.summary-period-plot')?.classList.contains('negative')?'negative':'positive';
    }
    if(bar.dataset.companySummaryBar==='qty')return bar.classList.contains('negative')?'negative':'positive';
    if(bar.dataset.locationBar==='records')return 'records';
    if(bar.dataset.locationBar==='qty'){const row=bar.closest('[data-location-row]');return Number(row?.dataset.locationQty)<0?'negative':'positive';}
    return bar.dataset.graphSign==='negative'?'negative':'positive';
  }
  function colorPanel(panel,palette){
    panel.querySelectorAll(paletteBars+', .legend-qty, .legend-sku').forEach(bar=>{
      if(!paletteOriginals.has(bar))paletteOriginals.set(bar,{value:bar.style.getPropertyValue('background'),priority:bar.style.getPropertyPriority('background')});
      if(palette){bar.style.setProperty('background',palette[paletteSeries(bar,panel)],'important');}
      else {const original=paletteOriginals.get(bar);if(original.value)bar.style.setProperty('background',original.value,original.priority);else bar.style.removeProperty('background');}
    });
  }
  function renderChartColors(root){
    root.querySelectorAll('section.panel').forEach(panel=>{
      if(!panel.querySelector(paletteBars))return;
      const head=panel.querySelector('.panel-head');if(!head)return;
      panel.classList.add('palette-panel');const key=paletteKey(panel,root);panel.dataset.colorPanelKey=key;
      let menu=panel.querySelector('.chart-color-menu');
      if(!menu){
        menu=document.createElement('details');menu.className='chart-color-menu';
        const summary=document.createElement('summary');summary.textContent='Colors';summary.setAttribute('aria-label','Customize '+(panel.querySelector('h2')?.textContent.trim()||'graph')+' colors');menu.append(summary);
        const fields=document.createElement('div');fields.className='chart-color-fields';
        const hasSku=!!panel.querySelector('[data-summary-graph-period], [data-location-bar="sku"], [data-company-summary-bar="sku"]');
        Object.entries({positive:'Positive Qty / Movement',negative:'Negative Qty / Movement',sku:'SKU',records:'Records'}).forEach(([series,labelText])=>{
          if(series==='sku'&&!hasSku)return;
          if(series==='records'&&!panel.hasAttribute('data-summary-records'))return;
          const label=document.createElement('label');label.className='chart-color-field';const text=document.createElement('span');text.textContent=labelText;
          const input=document.createElement('input');input.type='color';input.dataset.chartColorSeries=series;input.setAttribute('aria-label',labelText+' color');label.append(text,input);fields.append(label);
        });
        const reset=document.createElement('button');reset.type='button';reset.className='chart-color-reset';reset.dataset.chartColorReset='true';reset.textContent='Reset colors';fields.append(reset);
        const note=document.createElement('p');note.className='chart-color-note';note.textContent='For this graph only. Saved for your account in this browser.';fields.append(note);menu.append(fields);
        (head.querySelector('.trend-toolbar')||head).append(menu);
      }
      const palette=panelPalette(key);menu.querySelectorAll('[data-chart-color-series]').forEach(input=>input.value=(palette||paletteDefaults)[input.dataset.chartColorSeries]);colorPanel(panel,palette);
    });
  }
  document.addEventListener('input',event=>{
    const input=event.target;if(!input.matches?.('input[data-chart-color-series]')||!paletteHex(input.value))return;
    const panel=input.closest('.palette-panel'),root=dashboard();if(!panel||!root||!root.contains(panel))return;
    const key=paletteKey(panel,root),palette={...(panelPalette(key)||paletteDefaults),[input.dataset.chartColorSeries]:input.value};
    panelPalettes.set(key,palette);try{(window.ORDESKPrefs||localStorage).setItem(key,JSON.stringify(palette));}catch(_){}colorPanel(panel,palette);
  });
  document.addEventListener('click',event=>{
    const button=event.target.closest?.('button[data-chart-color-reset]');if(!button)return;
    const panel=button.closest('.palette-panel'),root=dashboard();if(!panel||!root||!root.contains(panel))return;
    const key=paletteKey(panel,root);panelPalettes.set(key,null);try{(window.ORDESKPrefs||localStorage).removeItem(key);}catch(_){}
    panel.querySelectorAll('[data-chart-color-series]').forEach(input=>input.value=paletteDefaults[input.dataset.chartColorSeries]);colorPanel(panel,null);
  });

  const dashWidgets=['kpi','summary','type','reason','category','company','company_summary','locations','business_group','calculation','management','warehouse','source'];
  const dashDefaults={style:'analytics',chart:'bar',size:'medium',widgets:dashWidgets.slice()};
  let dashLayout=null;
  function dashLayoutKey(root){return 'ordesk.adjustment.dashboard.layout.v2.515.'+(root.dataset.paletteOwner||'0');}
  function cleanDashLayout(raw){raw=raw&&typeof raw==='object'?raw:{};return {style:['executive','analytics','visual','compact','branch_focus','audit_matrix'].includes(raw.style)?raw.style:'analytics',chart:raw.chart==='table'?'table':'bar',size:['small','medium','large','full'].includes(raw.size)?raw.size:'medium',widgets:Array.isArray(raw.widgets)?dashWidgets.filter(k=>raw.widgets.includes(k)):dashWidgets.slice()};}
  function dashWidgetKey(panel){
    // V2.598: engine-drawn Overview panels name their own widget key.
    if(panel.dataset.aovWidget)return panel.dataset.aovWidget;
    if(panel.classList.contains('adjustment-kpi-panel'))return 'kpi';
    if(panel.hasAttribute('data-adjustment-summary')){const d=panel.dataset.summaryDomain;return ({reason:'type',alliance:'reason',category:'category',company:'company',locations:'locations',business_group:'business_group'})[d]||'summary';}
    const title=panel.querySelector('h2')?.textContent.trim()||'';
    if(/Calculation$/.test(title))return 'calculation';
    return ({'Type of Adjustment':'type','Reason of Adjustment':'reason','Reasons of Adjustment':'reason','Inventory Category Breakdown':'category','Company Performance':'company','Company Summary':'company_summary','Transacting Location Performance':'locations','All Transacting Locations':'locations','SW/Ocampos':'business_group','SW/Ocampos Breakdown':'business_group','Management Summary':'management','Warehouse Summary':'warehouse','Source Summary':'source'})[title]||null;
  }
  function applyDashLayout(root){
    root.dataset.dashStyle=dashLayout.style;root.dataset.dashChart=dashLayout.chart;root.dataset.dashSize=dashLayout.size;
    root.querySelectorAll('section.panel').forEach(panel=>{const key=dashWidgetKey(panel);if(!key)return;panel.dataset.dashWidget=key;panel.classList.toggle('dash-widget-hidden',!dashLayout.widgets.includes(key));});
    root.querySelectorAll('.overview-lower,.workspace-two-column').forEach(group=>{const panels=[...group.querySelectorAll('section.panel')];group.hidden=panels.length>0&&panels.every(panel=>panel.classList.contains('dash-widget-hidden'));});
  }
  function populateDashLayout(form){['style','chart','size'].forEach(k=>form.querySelectorAll('[name="dash_'+k+'"]').forEach(el=>el.checked=el.value===dashLayout[k]));form.querySelectorAll('[name="dash_widgets"]').forEach(el=>el.checked=dashLayout.widgets.includes(el.value));}
  function renderDashboardLayout(root){
    if(!dashLayout){let saved=null;try{saved=JSON.parse((window.ORDESKPrefs||localStorage).getItem(dashLayoutKey(root))||'null');}catch(e){}dashLayout=cleanDashLayout(saved);}
    applyDashLayout(root);
    const form=root.querySelector('#adjustmentLayoutForm');if(!form||form.dataset.layoutBound)return;
    form.dataset.layoutBound='1';populateDashLayout(form);
    const status=form.querySelector('#adjustmentLayoutStatus');
    function read(){return cleanDashLayout({style:form.querySelector('[name="dash_style"]:checked')?.value,chart:form.querySelector('[name="dash_chart"]:checked')?.value,size:form.querySelector('[name="dash_size"]:checked')?.value,widgets:[...form.querySelectorAll('[name="dash_widgets"]:checked')].map(el=>el.value)});}
    form.addEventListener('change',()=>{dashLayout=read();applyDashLayout(root);status.textContent='Preview updated. Save My Dashboard to keep these choices across dashboard tabs.';});
    form.addEventListener('submit',e=>{e.preventDefault();dashLayout=read();applyDashLayout(root);try{(window.ORDESKPrefs||localStorage).setItem(dashLayoutKey(root),JSON.stringify(dashLayout));status.textContent='Dashboard saved. These preferences apply across your dashboard tabs in this browser.';}catch(err){status.textContent='Preferences applied for this page. Browser storage is unavailable, so they could not be saved.';}});
    form.querySelector('#adjustmentResetLayout').addEventListener('click',()=>{dashLayout=cleanDashLayout(dashDefaults);populateDashLayout(form);applyDashLayout(root);try{(window.ORDESKPrefs||localStorage).removeItem(dashLayoutKey(root));status.textContent='Default layout restored. Your individual graph colors and data controls are preserved.';}catch(err){status.textContent='Defaults restored for this page. Browser storage is unavailable.';}});
  }

  function render(panel = null) {
    const root = dashboard();
    if (!root) return;
    root.dataset.recordDisplay = mode;
    root.querySelectorAll('[data-adjustment-record-value]').forEach(value => {
      if (value.closest('[data-adjustment-summary]')) return;
      const total = value.dataset.total;
      const percent = value.dataset.percent;
      // Summary columns keep large totals and percentages on separate lines.
      if (mode === 'both' && value.hasAttribute('data-adjustment-summary-value')) {
        const share = document.createElement('small');
        share.className = 'summary-movement-share';
        share.textContent = '(' + percent + ')';
        value.replaceChildren(document.createTextNode(total), share);
      } else {
        value.textContent = mode === 'percent' ? percent : mode === 'both' ? total + ' (' + percent + ')' : total;
      }
    });
    root.querySelectorAll('[data-adjustment-display-mode]').forEach(button => {
      if (button.closest('[data-adjustment-summary]')) return;
      const active = button.dataset.adjustmentDisplayMode === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    renderGraph(panel && root.contains(panel) ? panel : root);
    renderChartColors(root);
    renderDashboardLayout(root);
    window.ORDESKDashboardSort?.refresh(root);
  }
  const root = dashboard();
  if (!root) return;
  document.addEventListener('click', event => {
    const current = dashboard();
    const control=event.target.closest?.('[data-analysis-period],[data-analysis-period-mode],[data-company-period],[data-company-period-mode],[data-adjustment-graph-metric],[data-adjustment-display-mode]');
    if(control && current?.contains(control)){event.preventDefault();event.stopPropagation();}
    const analysisButton=event.target.closest?.('button[data-analysis-period],button[data-analysis-period-mode]');
    if(analysisButton&&current?.contains(analysisButton)){
      const panel=analysisButton.closest('[data-analysis-periods]');if(!panel)return;
      const choice=analysisPeriodChoice(panel);
      if(analysisButton.dataset.analysisPeriodMode)choice.mode=analysisButton.dataset.analysisPeriodMode;
      else{const quarterly=choice.mode==='quarterly',key=quarterly?'quarters':'months',token=analysisButton.dataset.analysisPeriod;
        if(token==='all')choice[key]=[];
        else{const n=Number(token.slice(1));if(token[0]!==(quarterly?'q':'m')||!Number.isInteger(n)||n<1||n>(quarterly?4:12))return;const selected=new Set(choice[key]);selected.has(n)?selected.delete(n):selected.add(n);choice[key]=[...selected];}
      }
      try{sessionStorage.setItem('ordesk.adjustment.period.v525.'+panel.dataset.summaryDomain,JSON.stringify(choice));}catch(_){}
      render(panel);return;
    }
    const periodButton=event.target.closest ? event.target.closest('button[data-company-period], button[data-company-period-mode]') : null;
    if(periodButton && current && current.contains(periodButton)){const company=periodButton.closest('[data-summary-domain="company"]');if(!company)return;
      if(periodButton.dataset.companyPeriodMode){company.dataset.companyPeriodMode=periodButton.dataset.companyPeriodMode;}
      else {
        const {key, quarterly, selected}=companyPeriodSelection(company);
        const token=periodButton.dataset.companyPeriod;
        if(token==='all')selected.clear();
        else {
          const number=Number(token.slice(1));
          if(token[0]!==(quarterly?'q':'m')||!Number.isInteger(number)||number<1||number>(quarterly?4:12))return;
          if(selected.has(number))selected.delete(number);else selected.add(number);
        }
        company.dataset[key]=[...selected].sort((a,b)=>a-b).join(',');
      }
      render(company);return;
    }
    const metricButton = event.target.closest ? event.target.closest('[data-adjustment-graph-metric]') : null;
    if (metricButton && current && current.contains(metricButton) && metrics.has(metricButton.dataset.adjustmentGraphMetric)) {
      const summary = metricButton.closest('[data-adjustment-summary]');
      if (!summary) return;
      chartChoice(summary).metric = metricButton.dataset.adjustmentGraphMetric;
      saveChart(summary);
      render(summary);
      return;
    }
    const button = event.target.closest ? event.target.closest('[data-adjustment-display-mode]') : null;
    if (!button || !current || !current.contains(button) || !modes.has(button.dataset.adjustmentDisplayMode)) return;
    const summary = button.closest('[data-adjustment-summary]');
    if (summary) {
      chartChoice(summary).display = button.dataset.adjustmentDisplayMode;
      saveChart(summary);render(summary);return;
    }
    mode = button.dataset.adjustmentDisplayMode;
    try { window.sessionStorage.setItem(storageKey, mode); } catch (_) {}
    render();
  }, true);
  // Shared tab navigation replaces this root; preserve the choice on the new content.
  if (window.MutationObserver && root.parentElement) {
    const observer = new window.MutationObserver(changes => {
      if (changes.some(change => Array.from(change.addedNodes).some(node => node.id === 'adjustmentDashboardContent'))) render();
    });
    observer.observe(root.parentElement, { childList: true });
  }
  // V2.592: Period checklist and All / Clear actions.
  document.addEventListener('change', event => {
    const box = event.target.closest ? event.target.closest('[data-summary-period-option]') : null;
    if (!box) return;
    const summary = box.closest('[data-adjustment-summary]');
    if (!summary) return;
    const boxes = Array.from(summary.querySelectorAll('[data-summary-period-option]'));
    const picked = boxes.filter(item => item.checked).map(item => item.value);
    summaryPeriodSave(summaryPeriodMode(summary), picked.length === boxes.length ? null : picked);
    render();
  });
  document.addEventListener('click', event => {
    const target = event.target.closest ? event.target.closest('[data-summary-period-all], [data-summary-period-none]') : null;
    if (!target) return;
    const summary = target.closest('[data-adjustment-summary]');
    if (!summary) return;
    summaryPeriodSave(summaryPeriodMode(summary), target.hasAttribute('data-summary-period-all') ? null : []);
    render();
  });
  // V2.591: Graph Options close on outside click and Escape.
  document.addEventListener('click', event => {
    document.querySelectorAll('details.adjustment-graph-options[open]').forEach(menu => { if (!menu.contains(event.target)) menu.open = false; });
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('details.adjustment-graph-options[open]').forEach(menu => { menu.open = false; const button = menu.querySelector('summary'); if (button) button.focus(); });
  });
  render();
}());
