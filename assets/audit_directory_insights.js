/* V2.706: Audit Directory adapters for ORDESK SVG, preferences and report snapshots.
 * V2.707: Employee Status Report draws the PHP history model (Headcount | Movement) with the
 * Charges chart engine geometry and Graph Options (same as Audit Calendar). No numbers are computed here. */
(() => {
    'use strict';
    try { console.info('ORDESK Audit Directory insights build V2.724'); } catch (e) { /* console unavailable */ }
    const statuses = {ACTIVE:'Active', RESIGN:'Resigned', AWOL:'AWOL', TERMINATED:'Terminated', TRANSFER:'Transferred'};
    const $ = (s, root=document) => root.querySelector(s);
    const $$ = (s, root=document) => [...root.querySelectorAll(s)];
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const copy = value => JSON.parse(JSON.stringify(value));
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
        const periods=Array.isArray(period)?period:[period];
        const rows=periods.flatMap(item=>historyDetails(item,key,view,positions).map(row=>({...row,detail_period:item.full})));
        const dialog=document.createElement('dialog');dialog.setAttribute('aria-label',label);
        dialog.style.cssText='width:min(680px,90vw);max-height:80vh;border:1px solid #dbe5f2;border-radius:10px;padding:20px;color:#243f64;';
        const mismatch=rows.length!==expected;
        // Multi-period totals list each employee once with all matched periods; count check above uses raw snapshots.
        const shown=periods.length>1?[...rows.reduce((m,r)=>{const k=r.employee_code+'|'+(r.position||'');const g=m.get(k);g?g.detail_period+=', '+r.detail_period:m.set(k,{...r});return m;},new Map()).values()]:rows;
        dialog.innerHTML=`<h2 style="margin:0 0 8px">${escape(label)}</h2><p>${mismatch?'Employee details could not be matched to the chart count.':escape(String(periods.length>1?shown.length:expected))+(periods.length>1?(shown.length===1?' employee':' employees')+' ('+expected+' period snapshots)':view==='movement'?' events':' employees')}</p>${mismatch?'':`<div style="max-height:55vh;overflow:auto"><table class="cov-values-table"><thead><tr><th>Employee Code</th><th>Employee Name</th><th>Position</th>${periods.length>1?'<th style="text-align:left">Period</th>':''}${view==='movement'||key!=='ACTIVE'?'<th>Event Date</th>':''}</tr></thead><tbody>${shown.map(r=>`<tr><td>${escape(r.employee_code)}</td><td>${escape(r.full_name)}</td><td>${escape(r.position||'Not Assigned')}</td>${periods.length>1?`<td style="text-align:left;min-width:190px"><span style="display:flex;flex-wrap:wrap;gap:4px">${String(r.detail_period||'').split(', ').filter(Boolean).map(t=>`<span style="white-space:nowrap;padding:2px 8px;border-radius:999px;background:#e8eefc;color:#1d4ed8;font-size:.78rem;font-weight:600">${escape(t)}</span>`).join('')}</span></td>`:''}${view==='movement'||key!=='ACTIVE'?`<td>${escape(r.event_date)}</td>`:''}</tr>`).join('')}</tbody></table></div>`}<button type="button" class="btn btn-light" data-close-detail style="margin-top:16px">Close</button>`;
        document.body.append(dialog);dialog.addEventListener('click',e=>{if(e.target.closest('[data-close-detail]'))dialog.close();});dialog.addEventListener('close',()=>dialog.remove(),{once:true});dialog.showModal();
    }
    const account = () => {try {return JSON.parse($('[data-ordesk-report-root]')?.dataset.reportContext || '{}').accountId || 0;} catch (_) {return 0;}};
    const prefKey = name => `ordesk.${$('[data-ordesk-report-root]')?.dataset.prefKey || 'audit_directory'}:${account()}:${name}.v2`;
    const readPref=name=>{try{return JSON.parse(window.ORDESKPrefs?.getItem(prefKey(name))||'{}')||{};}catch(_){return {};}};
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
        return {days:days(start,end),duration:parts.join(', ')||'0 days',bucket:months<1?0:months<3?1:months<6?2:months<12?3:months<24?4:months<60?5:6};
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
    // Same blend as shadeHex but returns #rrggbb, because drawTenurePlot only accepts hex colours.
    const rampHex=(value,f)=>{const m=/^#([0-9a-f]{6})$/i.exec(String(value));if(!m)return value;const n=parseInt(m[1],16);return '#'+[(n>>16)&255,(n>>8)&255,n&255].map(c=>Math.max(0,Math.min(255,Math.round(f>=0?c+(255-c)*f:c*(1+f)))).toString(16).padStart(2,'0')).join('');};
    // Readable text on top of a filled shape: white or near-black, whichever has the higher contrast.
    const onFill=value=>{if(!/^#[0-9a-f]{6}$/i.test(value||''))return '#243f64';const lum=[1,3,5].map(i=>{const v=parseInt(value.slice(i,i+2),16)/255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);return 1.05/(lum+.05)>=(lum+.05)/.0654?'#fff':'#14213a';};
    const CHART_TYPES={bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'};
    const SERIES_COLORS={HIRED:'#1765db',ACTIVE:'#16864a',RESIGN:'#64748b',AWOL:'#b7791f',TERMINATED:'#c63c50',TRANSFER:'#8054cc'};
    // V2.721: flat rounded-top bar (r 3) for stacked bars; single bars use drawBar (Charges 3D Bar style, default extruded).
    function roundedBar(x1,x2,top,base,fill,attrs={}) {
        const r=Math.max(0,Math.min(3,(x2-x1)/2,base-top));
        return svn('path',{d:`M${x1} ${base}V${top+r}Q${x1} ${top} ${x1+r} ${top}H${x2-r}Q${x2} ${top} ${x2} ${top+r}V${base}Z`,fill,...attrs});
    }
    // V2.721: Bar style is back (Charges): 3D faces equal to charges_overview.js decorateBars3d (BAR_DEPTHS, shadeHex -.28 side / +.28 top, pointer-events none).
    // Applies to single bars only (Status, Employment Duration, Position); stacked bars, lines and donuts stay flat.
    const BAR_DEPTHS={flat:0,extruded:8,deep:16,floor:9};
    const BAR_STYLES=[['extruded','Extruded 3D'],['deep','Deep block 3D'],['floor','Floor grid 3D'],['flat','Flat']];
    const barStyleOf=value=>Object.prototype.hasOwnProperty.call(BAR_DEPTHS,value)?value:'extruded';
    // Draws one bar into svg and returns the 3D depth used (0 = flat) so the caller can lift its value label by it.
    // face = {left,right,zero,done} for the Floor grid plane (once) and the Deep shadow; omit it for no floor/shadow.
    function drawBar(svg,style,x1,x2,top,base,fill,attrs,tip,face) {
        style=barStyleOf(style);
        const w=x2-x1,h=base-top,depth=BAR_DEPTHS[style],d=Math.min(depth,w*.5,h);
        if(!(d>0)){const flat=roundedBar(x1,x2,top,base,fill,attrs);if(tip)flat.append(tip);svg.append(flat);return 0;}
        const mark=node=>{node.setAttribute('data-cov-3d','1');node.style.pointerEvents='none';return node;};
        if(style==='floor'&&face&&!face.done){face.done=true;svg.append(mark(svn('polygon',{points:[face.left,face.zero,face.left+depth,face.zero-depth,face.right,face.zero-depth,face.right-depth,face.zero].join(' '),fill:'#8a97ad',opacity:.13})));}
        if(style==='deep'&&face&&Math.abs(base-face.zero)<2)svg.append(mark(svn('ellipse',{cx:x1+w/2+d/2,cy:base+d*.3,rx:w*.72+d/2,ry:Math.max(2,d*.45),fill:'#000',opacity:.12})));
        const rect=svn('rect',{x:x1,y:top,width:w,height:h,fill,...attrs});
        if(tip)rect.append(tip);
        svg.append(rect,
            mark(svn('polygon',{points:[x2,top,x2+d,top-d,x2+d,base-d,x2,base].join(' '),fill:shadeHex(fill,-.28)})),
            mark(svn('polygon',{points:[x1,top,x1+d,top-d,x2+d,top-d,x2,top].join(' '),fill:shadeHex(fill,.28)})));
        return d;
    }
    // Integer ticks; the top tick is the first nice multiple at or above the highest value (headroom < one step).
    function niceScale(high, percent) {
        if(percent)high=Math.min(100,high);
        if(!(high>0))return {step:1,top:4};
        for(let magnitude=1;;magnitude*=10)for(const base of [1,2,5]){const step=base*magnitude;if(Math.ceil(high/step)<=7)return {step,top:Math.ceil(high/step)*step};}
    }

    /* ---- V2.713: shared Positions picker (checkbox list) and Graph Options accordions ---- */
    // The picker only stores SINGLE positions. A mix (e.g. Audit Clerk (All)) is a shortcut chip that checks its members.
    function pickerStatusText(selected,singleCount) {
        if(!selected.length||selected.length>=singleCount)return 'All positions';
        return selected.length<=2?selected.join(' + '):selected.length+' positions selected';
    }
    // Empty text = every position (nothing to mention in a summary, file name or report).
    function pickerScopeText(selected,singleCount) {
        return !selected.length||selected.length>=singleCount?'':selected.join(', ');
    }
    function pickerFileSuffix(selected,singleCount) {
        if(!selected.length||selected.length>=singleCount)return '';
        const first=selected[0].replace(/[^A-Za-z0-9]+/g,'_').replace(/^_|_$/g,'');
        return '_'+first+(selected.length>1?'_plus_'+(selected.length-1):'');
    }
    // items: [{name, count, group, members}] - the markup is copied from the Charges period picker.
    function pickerHtml(items,countNoun) {
        const chips=items.map(item=>{
            const attr=item.group?'data-pos-mix':'data-pos-box';
            const hint=item.name+(item.group?' (shortcut: checks '+item.members.join(' and ')+')':'')+': '+item.count+' '+countNoun;
            return `<label class="cov-period-chip adir-pos-chip${item.group?' is-mix':''}" title="${escape(hint)}">`
                +`<input type="checkbox" ${attr}="${escape(item.name)}">`
                +`<span class="adir-pos-name">${escape(item.name)}</span>`
                +(item.group?'<em class="adir-mix-tag">mix</em>':'')
                +`<strong class="adir-pos-count">${item.count}</strong></label>`;
        }).join('');
        return '<details class="cov-period-picker adir-position-picker" data-pos-picker>'
            +'<summary><span class="cov-period-picker-title">Positions</span><span class="cov-period-picker-status" data-pos-status></span></summary>'
            +'<div class="cov-period-picker-actions">'
            +'<button type="button" data-pos-action="all" aria-label="Check all positions">All</button>'
            +'<button type="button" data-pos-action="clear" aria-label="Clear the selection and show all positions">Clear</button></div>'
            +`<fieldset class="cov-period-picker-grid"><legend class="cov-sr-only">Positions to include</legend>${chips}</fieldset>`
            +'<p class="cov-period-picker-hint">Check one or more positions. Nothing checked shows all positions. A mix checks all of its members.</p>'
            +'</details>';
    }
    // In place: checks, derived mix state and status text. The open details and the focus are never touched.
    function pickerSync(root,selected,mixes,singleCount) {
        const set=new Set(selected);
        $$('[data-pos-box]',root).forEach(input=>{
            input.checked=set.has(input.dataset.posBox);
            input.parentElement.dataset.selected=String(input.checked);
        });
        $$('[data-pos-mix]',root).forEach(input=>{
            const members=mixes[input.dataset.posMix]||[],hit=members.filter(name=>set.has(name)).length;
            input.checked=members.length>0&&hit===members.length;
            input.indeterminate=hit>0&&hit<members.length;
            input.parentElement.dataset.selected=String(input.checked);
        });
        const status=$('[data-pos-status]',root);
        if(status){status.textContent=pickerStatusText(selected,singleCount);status.title=selected.join(', ');}
    }
    // The new list of single positions for a checkbox or All / Clear event, or null when it is not a picker event.
    function pickerNext(target,selected,singles,mixes) {
        const order=list=>singles.filter(name=>list.includes(name));
        const button=target.closest?.('[data-pos-action]');
        if(button)return button.dataset.posAction==='all'?[...singles]:[];
        if(target.matches?.('[data-pos-box]')){
            const set=new Set(selected);
            if(target.checked)set.add(target.dataset.posBox);else set.delete(target.dataset.posBox);
            return order([...set]);
        }
        if(target.matches?.('[data-pos-mix]')){
            const set=new Set(selected);
            (mixes[target.dataset.posMix]||[]).forEach(name=>{if(target.checked)set.add(name);else set.delete(name);});
            return order([...set]);
        }
        return null;
    }
    // Graph Options accordions: turns every direct child [data-adir-section="Title"] into <details class="adir-accordion">.
    // The controls are MOVED, never re-created, so the scripts that own them keep working. One section open at a time.
    function buildOptionSections(root,memo) {
        const sections=[];
        $$(':scope > [data-adir-section]',root).forEach(wrap=>{
            const details=document.createElement('details');
            details.className='adir-accordion';details.dataset.adirTitle=wrap.dataset.adirSection;
            const summary=document.createElement('summary');summary.textContent=wrap.dataset.adirSection;
            const fields=document.createElement('div');fields.className='adir-option-fields';
            while(wrap.firstChild)fields.append(wrap.firstChild);
            details.append(summary,fields);wrap.replaceWith(details);sections.push(details);
        });
        sections.forEach(details=>{
            const title=details.dataset.adirTitle;
            details.open=memo.open===title;
            details.addEventListener('toggle',()=>{
                if(details.open){memo.open=title;sections.forEach(other=>{if(other!==details)other.open=false;});}
                else if(memo.open===title)memo.open='';
                // The Graph Options menu is docked by charges_overview.js; it refits on resize.
                if(details.closest('details.cov-options[open]'))window.dispatchEvent(new Event('resize'));
            });
        });
        return sections;
    }
    const sectionHtml=(title,html)=>`<div data-adir-section="${title}">${html}</div>`;

    /* V2.718: one period contract for the three Directory cards. null = All, [] = Clear. */
    const PERIOD_MODES=['monthly','quarterly','yearly'];
    const periodDefaults=()=>({period:'monthly',selectedPeriods:{monthly:null,quarterly:null,yearly:null}});
    function normalizePeriods(model,state) {
        if(!PERIOD_MODES.includes(state.period))state.period='monthly';
        state.periodYear=(model.years||[]).includes(Number(state.periodYear??state.year))?Number(state.periodYear??state.year):model.year;
        const saved=state.selectedPeriods;
        state.selectedPeriods=Object.fromEntries(PERIOD_MODES.map(mode=>[mode,Array.isArray(saved?.[mode])?[...new Set(saved[mode].map(String))]:null]));
        return state;
    }
    function periodChoices(model,state) {
        const rows=state.period==='yearly'?model.periods.yearly:(model.periods[state.period]?.[state.periodYear]||[]);
        const today=model.today;
        return rows.map(row=>({...row,id:String(row.id??row.start),asOf:row.state==='current'&&today?today:row.end}));
    }
    const chosenPeriods=(model,state)=>periodChoices(model,state).filter(row=>row.state!=='future'&&(state.selectedPeriods[state.period]===null||state.selectedPeriods[state.period].includes(row.id)));
    const periodCaption=(model,state)=>{
        const rows=chosenPeriods(model,state),mode=state.period[0].toUpperCase()+state.period.slice(1);
        return mode+(state.period==='yearly'?'':' '+state.periodYear)+' · '+(rows.map(row=>row.label).join(', ')||'No periods selected')+(rows.length?' · Period end'+(rows.some(row=>row.state==='current')?'; current through '+model.today:''):'');
    };
    function periodSettings(model,state) {
        const rows=chosenPeriods(model,state);
        return {...state,selectedLabels:rows.map(row=>row.full),asOfDates:rows.map(row=>row.asOf),periodLabel:periodCaption(model,state)};
    }
    function mountPeriods(mount,model,current,changed) {
        mount.innerHTML='<div class="adir-period-modes adir-switch" role="group" aria-label="Period">'+PERIOD_MODES.map(mode=>`<button type="button" data-period-mode="${mode}">${mode[0].toUpperCase()+mode.slice(1)}</button>`).join('')+'</div>'
            +`<label class="adir-tool" data-period-year-host><span>Year</span><select data-period-year aria-label="Period year">${[...model.years].reverse().map(year=>`<option value="${year}">${year}</option>`).join('')}</select></label>`
            +'<details class="cov-period-picker adir-period-picker" data-directory-period-picker><summary><span class="cov-period-picker-title">Compare periods</span><span class="cov-period-picker-status"></span></summary><div class="cov-period-picker-actions"><button type="button" data-period-action="all">All</button><button type="button" data-period-action="clear">Clear</button></div><fieldset class="cov-period-picker-grid"><legend class="cov-sr-only">Periods to compare</legend></fieldset></details>';
        let signature='';
        const sync=()=>{
            const state=current(),items=periodChoices(model,state),selection=new Set(chosenPeriods(model,state).map(row=>row.id));
            $$('[data-period-mode]',mount).forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.periodMode===state.period)));
            $('[data-period-year-host]',mount).hidden=state.period==='yearly';$('[data-period-year]',mount).value=state.periodYear;
            const next=state.period+':'+state.periodYear;
            if(next!==signature){
                signature=next;
                $('fieldset',mount).innerHTML='<legend class="cov-sr-only">Periods to compare</legend>'+items.map(row=>`<label class="cov-period-chip" title="${escape(row.full+' · As of '+row.asOf)}"><input type="checkbox" data-period-check value="${escape(row.id)}" aria-label="${escape(row.full+' · As of '+row.asOf)}"${row.state==='future'?' disabled':''}><span>${escape(row.label)}</span></label>`).join('');
            }
            $$('[data-period-check]',mount).forEach(input=>{input.checked=selection.has(input.value);input.parentElement.dataset.selected=String(input.checked);input.parentElement.dataset.unavailable=String(input.disabled);});
            $('.cov-period-picker-status',mount).textContent=selection.size?chosenPeriods(model,state).map(row=>row.label).join(', '):'None selected';
        };
        mount.addEventListener('click',event=>{
            const state=current(),mode=event.target.closest('[data-period-mode]'),action=event.target.closest('[data-period-action]');
            if(mode)state.period=mode.dataset.periodMode;
            else if(action)state.selectedPeriods[state.period]=action.dataset.periodAction==='all'?null:[];
            else return;
            sync();changed();
        });
        mount.addEventListener('change',event=>{
            const state=current(),input=event.target;
            if(input.matches('[data-period-year]'))state.periodYear=Number(input.value);
            else if(input.matches('[data-period-check]'))state.selectedPeriods[state.period]=$$('[data-period-check]',mount).filter(box=>box.checked&&!box.disabled).map(box=>box.value);
            else return;
            sync();changed();
        });
        sync();return sync;
    }

    /* ---- Employee Status Report ---- */
    const STATUS_VALID={view:['movement','headcount'],period:['monthly','quarterly','yearly'],type:Object.keys(CHART_TYPES),highlight:['on','off'],axis:['count','percent'],display:['total','percent','both'],labels:['on','off'],order:['cal','desc']};
    const statusDefaults=model=>({view:'movement',...periodDefaults(),year:model.year,type:'bar',barStyle:'extruded',highlight:'on',axis:'count',display:'total',labels:'on',order:'cal',positions:[],col:{}});
    // byPosition serializes as [] when empty, so every read is guarded.
    const positionList=model=>Array.isArray(model.positions)?model.positions:[];
    const positionData=model=>model.byPosition&&typeof model.byPosition==='object'&&!Array.isArray(model.byPosition)?model.byPosition:{};
    // Single positions only (a mix overlaps its members); mixes map to their member list.
    const positionSingles=model=>positionList(model).filter(item=>!item.group&&positionData(model)[item.name]).map(item=>item.name);
    const positionMixes=model=>{const out={};positionList(model).forEach(item=>{if(item.group&&Array.isArray(item.members))out[item.name]=item.members.filter(name=>positionData(model)[name]);});return out;};
    function normalizeStatus(model,raw) {
        const defaults=statusDefaults(model),state={...defaults,...(raw||{})};
        Object.entries(STATUS_VALID).forEach(([key,values])=>{if(!values.includes(state[key]))state[key]=defaults[key];});
        state.barStyle=barStyleOf(state.barStyle);// V2.721: Bar style restored; a V2.720 pref without one becomes Extruded.
        // V2.713: positions[] replaces the old position string (a mix becomes its members). Deduped, unknown names dropped.
        const singles=positionSingles(model),mixes=positionMixes(model);
        let wanted=Array.isArray(state.positions)?state.positions.filter(name=>typeof name==='string'):[];
        if(typeof state.position==='string'&&state.position){
            wanted=wanted.concat(mixes[state.position]||[state.position]);
        }
        delete state.position;
        state.positions=singles.filter(name=>wanted.includes(name));
        state.year=model.years.includes(Number(state.year))?Number(state.year):model.year;
        if(!state.col||typeof state.col!=='object'||Array.isArray(state.col))state.col={};
        return normalizePeriods(model,state);
    }
    // V2.713: the slice for the checked single positions = the sum of their own slices (each person is in exactly one
    // position, and every cell is additive). Empty or all checked = the whole directory. Future periods stay null.
    const sliceCache=new WeakMap();
    function sumMaps(list,pick) {
        const out={};
        list.forEach(item=>{const map=pick(item);if(map)Object.keys(map).forEach(key=>{out[key]=(out[key]||0)+(+map[key]||0);});});
        return out;
    }
    function mergeRowLists(lists) {
        const usable=lists.filter(list=>Array.isArray(list)&&list.length);
        if(!usable.length)return [];
        return usable[0].map((row,index)=>{
            if(row.state==='future')return {...row,movement:null,headcount:null,nodate:0};
            const same=usable.map(list=>list[index]).filter(Boolean);
            return {...row,movement:sumMaps(same,item=>item.movement),headcount:sumMaps(same,item=>item.headcount),nodate:same.reduce((total,item)=>total+(+item.nodate||0),0)};
        });
    }
    function positionSlice(model,positions) {
        const data=positionData(model),singles=positionSingles(model);
        const names=(Array.isArray(positions)?positions:[]).filter(name=>singles.includes(name));
        if(!names.length||names.length>=singles.length)return model;
        if(names.length===1)return data[names[0]];
        const key=names.join('\u0001');
        let cache=sliceCache.get(model);
        if(!cache){cache=new Map();sliceCache.set(model,cache);}
        if(cache.has(key))return cache.get(key);
        const parts=names.map(name=>data[name]);
        const yearsOf=pick=>Object.keys(parts[0].periods[pick]||{});
        const byYear=pick=>{const out={};yearsOf(pick).forEach(year=>{out[year]=mergeRowLists(parts.map(part=>(part.periods[pick]||{})[year]));});return out;};
        const merged={
            periods:{monthly:byYear('monthly'),quarterly:byYear('quarterly'),yearly:mergeRowLists(parts.map(part=>part.periods.yearly))},
            undated:sumMaps(parts,part=>part.undated),missing:sumMaps(parts,part=>part.missing),kpi:sumMaps(parts,part=>part.kpi),
            total:parts.reduce((total,part)=>total+(+part.total||0),0)
        };
        cache.set(key,merged);
        return merged;
    }
    // One drawing kit for the dashboard and the Download Report stage: same rules, report sizes only.
    function statusKit(model,current) {
        const label=key=>model.labels[key]||key;
        const keys=()=>model.series[current().view];
        const colorOf=key=>hex(current().col[key],SERIES_COLORS[key]);
        const totalOf=row=>row.v?keys().reduce((sum,key)=>sum+row.v[key],0):null;
        // The slice the chart reads: the whole directory, or one position (same shapes as the top level).
        const slice=()=>positionSlice(model,current().positions);
        function periodRows() {
            const state=current(),data=slice(),source=chosenPeriods(data,state);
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
        // V2.721: X-axis text follows the picked period like the Charges summary: Monthly = full month name, Quarterly = Q1..Q4, Yearly = the year.
        // Many or long names tilt (-35 deg, end-anchored) instead of overlapping; a bold year label sits under the ticks (Charges group label) for Monthly / Quarterly.
        const tickText=(row,period,abbr)=>period==='monthly'?(name=>abbr?name.slice(0,3):name)(String(row.full||row.label).replace(/\s+\d{4}$/,'')):String(row.label);
        function axisLayout(rows,font,report,W,period) {
            // V2.724: dashboard axis text = the Duration / Position cards (11 on the same 1000-unit drawing), so Q1 / January read the same size on every card.
            const fs=report?font:11,slot=(W-(report?Math.round(font*4.6):71))/Math.max(1,rows.length);
            // V2.723: in the Download Report a tilted label still collides with its neighbour (the stage gate measures the boxes), so a Monthly axis that does not fit there becomes Jan, Feb, ...
            const abbr=report&&period==='monthly'&&Math.max(0,...rows.map(row=>tickText(row,period).length))*fs*.58>slot-4,longest=Math.max(0,...rows.map(row=>tickText(row,period,abbr).length));
            const tilt=longest*fs*.58>slot-4,year=period!=='yearly',tiltPad=tilt?Math.ceil(longest*fs*.58*.58):0;
            // pad = extra height under the baseline compared with the old single-line axis.
            return {fs,tilt,abbr,year,pad:(tilt?tiltPad-Math.round(fs*.6):0)+(year?Math.round(font*1.5):0)};
        }
        // Dashboard: the Charges 640-unit plot. Report: real pixels of the 16:9 stage at the report minimum font.
        function drawPlot(box,rows,c,geom={}) {
            const state=current(),line=state.type==='line',list=keys(),report=!!geom.report;
            const W=geom.width||1000,font=geom.font||12,labelFont=geom.labelFont||11,lane=Math.round(labelFont*1.18),grow=report?font/12:1;
            const left=report?Math.round(font*3.4):56,right=W-(report?Math.round(font*1.2):15),plotH=geom.plotHeight||233,axis=axisLayout(rows,font,report,W,state.period);
            const values=rows.flatMap(row=>row.v?list.map(key=>c.plot(row,key)):[]);
            const scale=niceScale(Math.max(0,...values),c.axisPct);
            const build=top=>{
                const bottom=top+plotH,H=bottom+Math.round(font*3.5)+axis.pad,slot=(right-left)/Math.max(1,rows.length),x=i=>left+(i+.5)*slot,y=v=>bottom-v/scale.top*(bottom-top);
                const svg=svn('svg',{viewBox:`0 0 ${W} ${H}`,role:'img','aria-label':'Employee Status Report chart',...(report?{width:W,height:H}:{})});
                // Future periods: a light band, never text inside the plot.
                rows.forEach((row,i)=>{if(row.state==='future')svg.append(svn('rect',{x:left+i*slot,y:top,width:slot,height:bottom-top,fill:'#f2f5f9','data-future':'true'}));});
                for(let v=0;v<=scale.top+1e-9;v+=scale.step){svg.append(svn('line',{x1:left,x2:right,y1:y(v),y2:y(v),stroke:v===0?'#ccd9eb':'#edf1f7'}));const t=svn('text',{x:left-8*grow,y:y(v)+font/3,'text-anchor':'end',fill:'#627795','font-size':font});t.textContent=Math.round(v)+(c.axisPct?'%':'');svg.append(t);}
                rows.forEach((row,i)=>{
                    const tx=axis.tilt?x(i)+axis.fs*.3:x(i),ty=bottom+Math.round(font*(axis.tilt?1.1:1.85));
                    const t=svn('text',{x:tx,y:ty,'text-anchor':axis.tilt?'end':'middle',fill:row.state==='future'?'#9aa8bb':'#244a95','font-size':axis.fs,'font-weight':650,...(axis.tilt?{transform:`rotate(-35 ${tx} ${ty})`}:{})});
                    t.textContent=tickText(row,state.period,axis.abbr);const tip=svn('title',{});tip.textContent=row.full;t.append(tip);svg.append(t);
                });
                if(axis.year&&rows.length){const yt=svn('text',{x:(left+right)/2,y:bottom+Math.round(font*1.85)+(axis.tilt?axis.pad-Math.round(font*1.5)+Math.round(axis.fs*.6):0)+Math.round(font*1.45),'text-anchor':'middle',fill:'#244a95','font-size':report?font:12,'font-weight':700,'data-cov-group-label':'1'});yt.textContent=String(state.periodYear);svg.append(yt);}
                const labels=[],bars=[],face={left,right,zero:y(0)};
                list.forEach((key,si)=>{
                    const col=colorOf(key);let points=[];
                    const flush=()=>{if(points.length>1)svg.insertBefore(svn('polyline',{points:points.map(p=>p.join(',')).join(' '),fill:'none',stroke:col,'stroke-width':3*grow,'stroke-dasharray':si%3===1?'7 5':si%3===2?'2 4':'none'}),svg.querySelector('[data-cov-dot]')||null);points=[];};
                    rows.forEach((row,i)=>{
                        if(!row.v){if(line)flush();return;}
                        const v=c.plot(row,key),bw=Math.max(2,Math.min(28*grow,slot*.82/list.length-2*grow)),cx=x(i)+(line?0:(si-(list.length-1)/2)*(bw+2*grow));
                        const tip=svn('title',{});tip.textContent=`${row.full} · ${label(key)}: ${c.text(row,key)}`;
                        const hit=!report&&row.v[key]>0?{'data-status-period':row.id,'data-status-key':key,role:'button',tabindex:'0','aria-label':tip.textContent}:{};
                        let depth=0;
                        // V2.721: single bars take the Bar style; the label lifts by the 3D depth and its obstacle box holds the side/top faces.
                        if(line){points.push([cx,y(v)]);const dot=svn('circle',{cx,cy:y(v),r:4*grow,fill:col,'data-cov-dot':'true',...hit});dot.append(tip);svg.append(dot);}
                        else if(v>0){depth=drawBar(svg,state.barStyle,cx-bw/2,cx+bw/2,y(v),y(0),col,{'data-cov-bar':'true',...hit},tip,face);bars.push({x1:cx-bw/2,x2:cx+bw/2+depth,y1:y(v)-depth,y2:y(0),bar:bars.length});}
                        const ln=c.lines(row,key);if(ln.length)labels.push({x:cx+depth/2,y:y(v)-depth-(line?labelFont:Math.max(Math.round(labelFont*.73),3*grow)),lines:ln,col,bar:!line&&v>0?bars.length-1:-1});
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
        }
        return {label,keys,colorOf,totalOf,slice,periodRows,calc,legend,drawPlot,axisPad:(rows,font,W)=>axisLayout(rows,font,true,W,current().period).pad};
    }
    function initStatus(panel) {
        const model=JSON.parse(panel.dataset.statusModel);model.today=$('[data-directory-tenure]')?.dataset.today||$('[data-directory-position]')?.dataset.today;panel.dataset.statusModel=JSON.stringify(model);
        const defaults=statusDefaults(model);
        const stored=load('status3',load('status',defaults));
        // V2.724: a Flat Bar style saved by V2.720-V2.723 (the flat-only look) becomes the Charges 3D default once; a later pick is kept (cardV724 marks the migration).
        const oldLook=!stored.cardV724;
        if(oldLook){stored.cardV724=true;if(stored.barStyle==='flat')stored.barStyle='extruded';}
        const migrated='position' in stored||!('barStyle' in stored)||!readPref('status3').selectedPeriods||oldLook;
        let state=normalizeStatus(model,stored), snapshot={columns:[],rows:[],display:'total'};
        const {label,keys,colorOf,totalOf,slice,periodRows,calc,legend,drawPlot}=statusKit(model,()=>state);
        const singles=positionSingles(model),mixes=positionMixes(model),optionsMemo={open:'Chart'};
        function drawRows(box,rows,c) {
            const max=Math.max(1,...rows.flatMap(row=>row.v?keys().map(key=>Math.abs(c.plot(row,key))):[]));
            rows.forEach(row=>{const group=document.createElement('div');group.className='cov-row'+(row.state==='future'?' adir-future-row':'');
                group.innerHTML=`<div class="cov-row-heading"><h3 class="cov-name" title="${escape(row.full)}"><span>${escape(row.full)}</span></h3></div>`+keys().map(key=>{const v=row.v?c.plot(row,key):0;return `<div class="cov-series"><span class="cov-series-label">${escape(label(key))}</span><span class="cov-track" title="${escape(row.full+' · '+label(key)+': '+c.text(row,key))}"><i class="cov-fill" style="width:${Math.abs(v)/max*100}%;background:${colorOf(key)}"></i></span><span class="cov-value">${escape(c.text(row,key))}</span></div>`;}).join('');
                box.append(group);});
        }
        // One table builder for the Table chart type, the period values, CSV and the Excel snapshot.
        function buildTable(rows,c) {
            const headcount=state.view==='headcount',list=keys();
            const columns=[{key:'label',label:'Period'},{key:'as_of',label:'As-of Date'},...list.map(key=>({key,label:label(key),numeric:true,...(state.display!=='total'?{percentKey:key+'Pct'}:{})})),{key:'total',label:headcount?'Total employees':'Total movements',numeric:true},...(headcount?[{key:'nodate',label:'No date',numeric:true}]:[])];
            const cell=(row,key)=>{if(!row.v)return '—';const n=row.v[key],p=c.share(row,key);return state.display==='percent'?p.toFixed(1)+'%':state.display==='both'?n+' · '+p.toFixed(1)+'%':String(n);};
            const out=row=>{const o={label:row.full,as_of:row.asOf,total:totalOf(row)};list.forEach(key=>{o[key]=row.v?row.v[key]:null;o[key+'Pct']=row.v?c.share(row,key):null;});if(headcount)o.nodate=row.v?row.nodate:null;return o;};
            const calendar=state.order==='desc'?[...rows].sort((a,b)=>a.start<b.start?-1:1):rows;
            let footer=null;
            if(headcount){const last=[...calendar].reverse().find(row=>row.v);if(last)footer={...out(last),label:'Latest period · '+last.full,_row:last};}
            else{const dated=rows.filter(row=>row.v);if(dated.length){footer={label:'Total',total:0};list.forEach(key=>{footer[key]=dated.reduce((sum,row)=>sum+row.v[key],0);footer[key+'Pct']=c.columnTotals[key]?100:0;footer.total+=footer[key];});}}
            const head=columns.map(col=>`<th scope="col"${col.key==='total'?' class="ordesk-table-total"':''}>${escape(col.label)}</th>`).join('');
            const body=rows.map(row=>{const vs=list.map(key=>row.v?row.v[key]:null),top=Math.max(...vs.map(v=>v??-1)),low=Math.min(...vs.map(v=>v??Infinity));
                return `<tr${row.state==='future'?' class="adir-future-row"':''}><th scope="row">${escape(row.full)}</th><td>${escape(row.asOf)}</td>${list.map((key,i)=>`<td${state.highlight!=='off'&&row.v&&top>0&&top>low&&vs[i]===top?' class="cov-hi"':''}>${escape(cell(row,key))}</td>`).join('')}<td class="ordesk-table-total">${row.v?totalOf(row):'—'}</td>${headcount?`<td>${row.v?row.nodate:'—'}</td>`:''}</tr>`;}).join('');
            const foot=footer?`<tfoot><tr><th scope="row">${escape(footer.label)}</th><td>${escape(footer.as_of||'')}</td>${list.map(key=>`<td>${escape(headcount?cell(footer._row,key):state.display==='percent'?'100.0%':state.display==='both'?footer[key]+' · 100.0%':String(footer[key]))}</td>`).join('')}<td class="ordesk-table-total">${footer.total}</td>${headcount?`<td>${footer.nodate}</td>`:''}</tr></tfoot>`:'';
            const snapRows=rows.map(out);if(footer){const f={...footer};delete f._row;snapRows.push(f);}
            const undatedNow=slice().undated||{};
            if(!headcount&&Object.values(undatedNow).some(Boolean)){const u={label:'No date recorded (not in any period)',total:0};list.forEach(key=>{u[key]=undatedNow[key]||0;u[key+'Pct']=null;u.total+=u[key];});snapRows.push(u);}
            snapshot={columns,rows:snapRows,display:state.display};
            const table=document.createElement('table');table.className='cov-values-table cov-year-table ordesk-totals-table';
            table.innerHTML=`<thead><tr>${head}</tr></thead><tbody>${body}</tbody>${foot}`;
            table.dataset.ordeskTableSnapshot=JSON.stringify(snapshot);
            const wrap=document.createElement('div');wrap.className='cov-values-scroll';wrap.tabIndex=0;wrap.setAttribute('role','region');wrap.setAttribute('aria-label','Employee Status Report values');wrap.append(table);
            return wrap;
        }
        function undatedText() {
            const undatedNow=slice().undated||{};
            const parts=keys().map(key=>[key,state.view==='movement'?undatedNow[key]:0]).filter(([,n])=>n>0).map(([key,n])=>label(key)+' '+n);
            return parts.join(' · ');
        }
        const sel=(k,l,o)=>`<label class="cov-type-label" data-gk-host="${k}">${l}<select data-gk="${k}" aria-label="${l}">${o.map(([x,y])=>`<option value="${x}"${String(state[k])===x?' selected':''}>${y}</option>`).join('')}</select></label>`;
        const sw=(k,l,o)=>`<div class="cov-label-controls" data-gk-host="${k}"><span>${l}</span><div role="group" aria-label="${l}">${o.map(([x,y])=>`<button type="button" data-gk="${k}" data-gv="${x}" aria-pressed="${String(state[k])===x}">${y}</button>`).join('')}</div></div>`;
        // Graph Options: Chart / Display / Colors / Sort & Highlight (same sections as the Charges cards).
        function options() {
            const go=$('[data-go]',panel);
            go.innerHTML=sectionHtml('Chart',sel('type','Chart Type',Object.entries(CHART_TYPES))+sel('barStyle','Bar style',BAR_STYLES))
                +sectionHtml('Display',sw('axis','Side axis',[['count','Count'],['percent','%']])
                    +sw('display','Display',[['total','Total'],['percent','%'],['both','Total + %']])
                    +sw('labels','Value labels',[['on','ON'],['off','OFF']]))
                +sectionHtml('Colors',`<div class="adir-color-list" data-gk-host="col"><span>Series colors</span>${keys().map(key=>`<label><input type="color" data-gcol="${key}" value="${colorOf(key)}" aria-label="${escape(label(key))} color">${escape(label(key))}</label>`).join('')}<button type="button" class="adir-color-reset" data-gcol-reset>Reset colors</button></div>`)
                +sectionHtml('Sort & Highlight',sw('highlight','Highlight highest',[['on','ON'],['off','OFF']])
                    +sw('order','Order',[['cal','Calendar'],['desc','Highest total first']]));
            buildOptionSections(go,optionsMemo);
            const hide=(k,h)=>{const host=$(`[data-go] [data-gk-host="${k}"]`,panel);if(host)host.hidden=h;};
            hide('highlight',state.type!=='table');hide('barStyle',state.type!=='bar');hide('axis',!['bar','line'].includes(state.type));hide('labels',!['bar','line'].includes(state.type));
        }
        // View / Period / Year only. The Positions picker below is built once and synced in place.
        function renderToolbar() {
            const tool=(k,l,o)=>`<div class="adir-tool"><span>${l}</span><div class="adir-switch" role="group" aria-label="${l}">${o.map(([x,y])=>`<button type="button" data-st="${k}" data-sv="${x}" aria-pressed="${state[k]===x}">${y}</button>`).join('')}</div></div>`;
            $('[data-st-main]',panel).innerHTML=tool('view','View',[['movement','Movement'],['headcount','Headcount']]);
        }
        function buildPositions() {
            const items=positionList(model).filter(item=>item.group?(mixes[item.name]||[]).length>1:singles.includes(item.name)).map(item=>({name:item.name,count:item.active,group:!!item.group,members:mixes[item.name]||[]}));
            $('[data-status-toolbar]',panel).innerHTML='<div class="adir-toolbar-main" data-st-main></div><div class="adir-period-toolbar" data-status-periods></div>'
                +(singles.length?`<div class="adir-tool adir-position-tool" data-st-positions>${pickerHtml(items,'active')}</div>`:'');
        }
        // In place: never re-renders the picker, so an open list and the keyboard focus stay where they are.
        function syncPositions() {
            const host=$('[data-st-positions]',panel);
            if(host)pickerSync(host,state.positions,mixes,singles.length);
        }
        const positionText=()=>pickerScopeText(state.positions,singles.length);
        function render() {
            const rows=periodRows(),c=calc(rows),box=$('[data-status-chart]',panel),values=$('[data-status-values]',panel);
            $('[data-status-summary]',panel).textContent=(state.view==='movement'?'Movement':'Headcount')+' · '+periodCaption(model,state)+(positionText()?' · '+(state.positions.length===1?'Position: ':'Positions: ')+positionText():'');
            $('[data-status-definition]',panel).textContent=state.view==='movement'
                ?'Movement: employees hired and employees who left (Resigned, AWOL, Terminated, Transferred), counted in the period of the recorded date.'
                :'Headcount: Active at the end of each period, and the employees who left (Resigned, AWOL, Terminated, Transferred) during that period only. Period totals are not added together; the current period shows Active today.';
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
            if(state.type==='horizontal')$$('.cov-row',box).forEach((node,i)=>$$('.cov-track',node).forEach((track,j)=>{const row=rows[i],key=keys()[j];if(row?.v?.[key]>0){track.dataset.statusPeriod=row.id;track.dataset.statusKey=key;track.setAttribute('role','button');track.setAttribute('tabindex','0');}}));
            // Short notes under the chart: what is missing and where to fill it in.
            const gaps=slice().missing||model.missing,notes=[],missing=(gaps.hire||0)+(gaps.exit||0)+(gaps.return||0);
            const undated=undatedText();
            if(state.view==='movement'&&undated)notes.push('No date recorded (not counted in any period): '+undated+'.');
            if(state.view==='headcount'&&rows.some(row=>row.v&&row.nodate))notes.push('Past periods count employees with recorded dates only; the No date column shows employees who could not be placed.');
            if(rows.some(row=>row.state==='future')&&(hasData||state.type==='table'))notes.push('Grey periods are still in the future.');
            if(!model.ledger)notes.push('Status changes before this update were not recorded with a date; history uses the saved employment dates.');
            const note=$('[data-status-availability]',panel);
            note.hidden=!notes.length;
            note.innerHTML=escape(notes.join(' '))+(missing?` <a href="${escape(panel.dataset.backfillUrl)}">Fill in missing dates (${missing})</a>`:'');
            panel.dataset.recordDisplay=state.display;
            // positionsLabel is what the Download Report prints: "A, B" or "All Positions".
            panel.dataset.statusSettings=JSON.stringify({...periodSettings(model,state),positionsLabel:positionText()||'All Positions'});
        }
        // Keeps the keyboard focus on the same control when a toolbar or Graph Options block is rewritten.
        const keepFocus=work=>{
            const active=document.activeElement;let target='';
            if(active&&panel.contains(active)){
                if(active.dataset.st)target=`[data-st="${active.dataset.st}"][data-sv="${active.dataset.sv}"]`;
                else if(active.matches('[data-st-year]'))target='[data-st-year]';
                else if(active.dataset.gk)target=`[data-gk="${active.dataset.gk}"]`+(active.dataset.gv?`[data-gv="${active.dataset.gv}"]`:'');
            }
            work();
            if(target)$(target,panel)?.focus();
        };
        let syncPeriods=()=>{};
        const changed=()=>{state=normalizeStatus(model,state);syncPeriods();save('status3',state);keepFocus(()=>{renderToolbar();options();});syncPositions();render();};
        // Position checks only change the data: save, sync the picker in place and redraw the chart.
        const positionsChanged=list=>{state.positions=list;save('status3',state);syncPositions();render();};
        panel.addEventListener('click',event=>{
            const hit=event.target.closest('[data-status-period]');if(hit){const row=periodRows().find(r=>r.id===hit.dataset.statusPeriod),key=hit.dataset.statusKey;if(row&&row.v?.[key])showHistoryDetails(row,key,state.view,state.positions,row.v[key],row.full+' · '+label(key));return;}
            const pickerAction=event.target.closest('[data-pos-action]');if(pickerAction)return positionsChanged(pickerNext(pickerAction,state.positions,singles,mixes));
            const option=event.target.closest('[data-gv]');if(option){state[option.dataset.gk]=option.dataset.gv;return changed();}
            const tool=event.target.closest('[data-st]');if(tool){state[tool.dataset.st]=tool.dataset.sv;return changed();}
            if(event.target.closest('[data-status-reset]')){state={...copy(defaults),cardV724:true};return changed();}
            if(event.target.closest('[data-gcol-reset]')){state.col={};return changed();}
            if(event.target.closest('[data-status-done]')){const menu=event.target.closest('details');menu.open=false;$('summary',menu).focus();return;}
            if(event.target.closest('[data-status-download]')){
                const cols=[...snapshot.columns,...(state.display==='total'?keys().map(key=>({key:key+'Pct',label:label(key)+' (%)'})):[]),{key:'scope',label:'Report Scope'}];
                csv('Employee_Status_Report'+pickerFileSuffix(state.positions,singles.length)+'.csv',cols,snapshot.rows.map(row=>({...row,...Object.fromEntries(keys().map(key=>[key+'Pct',row[key+'Pct']==null?'':Number(row[key+'Pct']).toFixed(1)])),scope:$('[data-status-summary]',panel).textContent})));
            }
        });
        panel.addEventListener('change',event=>{
            const input=event.target;
            if(input.matches('select[data-gk]')){state[input.dataset.gk]=input.value;return changed();}
            if(input.matches('[data-st-year]')){state.year=Number(input.value);return changed();}
            if(input.matches('[data-pos-box],[data-pos-mix]'))return positionsChanged(pickerNext(input,state.positions,singles,mixes));
            if(input.matches('[data-gcol]')){state.col[input.dataset.gcol]=input.value;save('status3',state);render();}
        });
        panel.addEventListener('input',event=>{if(event.target.matches('[data-gcol]')){state.col[event.target.dataset.gcol]=event.target.value;render();}});
        panel.addEventListener('keydown',e=>{if((e.key==='Enter'||e.key===' ')&&e.target.matches('[data-status-period]')){e.preventDefault();e.target.dispatchEvent(new MouseEvent('click',{bubbles:true}));}});
        buildPositions();syncPeriods=mountPeriods($('[data-status-periods]',panel),model,()=>state,()=>{save('status3',state);render();});renderToolbar();options();syncPositions();render();
        if(migrated)save('status3',state);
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
    /* ---- V2.714: Employment Duration plot (Bar / Line). Same geometry and label rules as statusKit.drawPlot, tied to the 7 duration groups.
     * spec = {type, axisPct, keys:[{key,label,color}], rows:[{i,full,n,active,top,v:{key:{plot,text,lines}}}]}; the screen and the
     * Download Report both draw from the same spec (panel.dataset.tenurePlot), so they cannot drift. ---- */
    const TENURE_VALID={type:Object.keys(CHART_TYPES),barStyle:Object.keys(BAR_DEPTHS),display:['count','percent','both'],axis:['count','percent'],labels:['on','off'],highlight:['on','off']};
    // V2.723: Bar / Line read like the Charges Summary card: the x axis is the period (Monthly January..., Quarterly Q1..Q4), the series are the duration groups / positions
    // (summed over Internal / External), drawn as the same 3D Charges bars. The saved spec stays period-first, so the table, slices and every report format keep working.
    const SERIES_TONES=['#1765db','#d97706','#0f9f6e','#7c4dcc','#d6336c','#0891b2','#64748b'];
    function periodView(spec) {
        const list=Array.isArray(spec.keys)?spec.keys:[],rows=Array.isArray(spec.rows)?spec.rows:[];
        if(spec.periodView||!list.length||!rows.length)return spec;
        const num=value=>Number.isFinite(+value)?+value:0,idOf=key=>String(key.period??key.key);
        const ids=[...new Set(list.map(idOf))],groups=ids.map(id=>list.filter(key=>idOf(key)===id));
        const labels=groups.map(group=>String(group[0].periodLabel||group[0].label||''));
        const year=/ (\d{4})$/.exec(labels[0]||'')?.[1],sameYear=!!year&&labels.every(label=>label.endsWith(' '+year));
        const bucketed=spec.title==='Employment Duration',display=spec.display||'count',on=spec.labels!=='off';
        // V2.724: each series (duration group / position) keeps its own colour: the picked one (spec.seriesColors, by row.i) or its fixed default tone, so a report slice never shifts the colours.
        const toneOf=(row,index)=>{const at=Number.isInteger(row.i)?row.i:index;return hex(spec.seriesColors?.[at],SERIES_TONES[at%SERIES_TONES.length]);};
        const keys=rows.map((row,index)=>({key:'s'+index,label:String(row.full||''),color:toneOf(row,index)}));
        const view=groups.map((group,gi)=>({i:gi,full:sameYear?labels[gi].slice(0,-5):labels[gi],active:false,top:false,v:{}}));
        view.forEach((entry,gi)=>{
            rows.forEach((row,index)=>{
                const cells=groups[gi].map(key=>row.v?.[key.key]||{}),n=cells.reduce((t,cell)=>t+num(cell.n),0),share=cells.reduce((t,cell)=>t+num(cell.share),0),plot=cells.reduce((t,cell)=>t+num(cell.plot),0);
                const pct=share.toFixed(1)+'%';
                entry.v['s'+index]={n,share,plot,bucket:bucketed?row.i:undefined,periodId:ids[gi],seriesIndex:row.i,text:display==='percent'?pct:display==='both'?n+' · '+pct:String(n),lines:!n?[]:display==='percent'?[pct]:display==='both'?(on?[String(n),pct]:[pct]):on?[String(n)]:[]};
            });
            entry.n=Object.values(entry.v).reduce((t,cell)=>t+cell.n,0);
        });
        return {...spec,periodView:true,keys,rows:view};
    }
    function drawTenurePlot(box,spec,geom={}) {
        if(['bar','line'].includes(spec.type))spec=periodView(spec);
        const line=spec.type==='line',list=Array.isArray(spec.keys)?spec.keys:[],rows=Array.isArray(spec.rows)?spec.rows:[],report=!!geom.report,interactive=!!geom.interactive;
        const baseW=geom.width||(spec.periodView?1000:640),font=geom.font||12,labelFont=geom.labelFont||11,lane=Math.round(labelFont*1.18),grow=report?font/12:1;
        const left=report?Math.round(font*3.4):56,gap=report?Math.round(font*1.2):15,plotH=geom.plotHeight||233;
        const color=key=>hex(key.color,'#1765db'),num=value=>Number.isFinite(+value)?+value:0,labelSize=report?font:11;
        // V2.719: typed keys (Internal / External) over several periods draw one stacked bar (or one summed line) per period; a single period and the Position card keep one series per key.
        const periodIds=[...new Set(list.map(key=>key.period))],grouped=list.length>0&&periodIds.length>1&&list.every(key=>key.type),stack=grouped&&!line;
        const groups=grouped?periodIds.map(id=>list.filter(key=>key.period===id)):[];
        // On screen a stacked bar is never thinner than 8px: when the slots are too small the drawing gets wider and the section scrolls sideways.
        let W=baseW;if(spec.periodView&&!report)W=Math.max(W,Math.ceil(rows.length*Math.max(1,list.length)*10+left+gap+24));const slotNeed=Math.ceil((8+2*grow)*periodIds.length/.82);
        if(stack&&!report&&(W-gap-left)/Math.max(1,rows.length)<slotNeed)W=left+Math.max(1,rows.length)*slotNeed+gap;
        const right=W-gap;
        const sumCell=(row,group)=>{
            const cells=group.map(key=>row.v?.[key.key]||{}),n=cells.reduce((t,cell)=>t+num(cell.n),0),share=cells.reduce((t,cell)=>t+num(cell.share),0),plot=cells.reduce((t,cell)=>t+num(cell.plot),0);
            const display=spec.display||'count',pct=share.toFixed(1)+'%',on=spec.labels!=='off';
            return {n,share,plot,text:display==='percent'?pct:display==='both'?n+' · '+pct:String(n),lines:!n?[]:display==='percent'?[pct]:display==='both'?(on?[String(n),pct]:[pct]):on?[String(n)]:[]};
        };
        const items=grouped&&line?groups.map(group=>({key:group[0].period,label:group[0].periodLabel||group[0].label,color:group[0].color,sum:group})):list;
        const cellOf=(row,key)=>key.sum?sumCell(row,key.sum):(row.v?.[key.key]||{});
        const stackedHigh=grouped?Math.max(0,...rows.flatMap(row=>groups.map(group=>group.reduce((t,key)=>t+num(row.v?.[key.key]?.plot),0)))):null;
        const scale=niceScale(spec.scaleHigh??stackedHigh??Math.max(0,...rows.flatMap(row=>list.map(key=>num(row.v?.[key.key]?.plot)))),!!spec.axisPct);
        const build=top=>{
            const bottom=top+plotH,H=bottom+Math.round(font*4),slot=(right-left)/Math.max(1,rows.length),x=i=>left+(i+.5)*slot,y=v=>bottom-v/scale.top*(bottom-top);
            const svg=svn('svg',{viewBox:`0 0 ${W} ${H}`,role:'img','aria-label':spec.title||'Employment Duration chart',...(report?{width:W,height:H}:{})});
            for(let v=0;v<=scale.top+1e-9;v+=scale.step){svg.append(svn('line',{x1:left,x2:right,y1:y(v),y2:y(v),stroke:v===0?'#ccd9eb':'#edf1f7'}));const t=svn('text',{x:left-8*grow,y:y(v)+font/3,'text-anchor':'end',fill:'#627795','font-size':font});t.textContent=Math.round(v)+(spec.axisPct?'%':'');svg.append(t);}
            // Category labels: the full domain label on two lines (split at the last space), identical on screen and in the report.
            rows.forEach((row,i)=>{
                const full=String(row.full||''),cut=full.lastIndexOf(' '),parts=cut>0?[full.slice(0,cut),full.slice(cut+1)]:[full];
                const hot=!!row.active||!!row.top,usable=interactive&&num(row.n)>0&&!spec.periodView;
                // V2.720: highlight = weight 600 + darker ink; the picked bucket also gets a soft pill behind it (no underline). Labels sit ~2.1 lines under the baseline so a two-line name never touches the axis or the SVG edge.
                const baseY=bottom+Math.round(font*2.1),lineH=Math.round(labelSize*1.18);
                if(row.active){const pillW=Math.max(...parts.map(p=>p.length))*labelSize*.58+labelSize*1.2,pillH=labelSize*1.45+(parts.length-1)*lineH;svg.append(svn('rect',{x:x(i)-pillW/2,y:baseY-labelSize*1.1,width:pillW,height:pillH,rx:4,fill:'#e3ecfb','pointer-events':'none'}));}
                const t=svn('text',{x:x(i),y:baseY,'text-anchor':'middle',fill:hot?'#123c86':'#2b4f94','font-size':labelSize,'font-weight':hot?600:500,...(usable?{role:'button',tabindex:0,'data-tenure-bucket':row.i,'aria-pressed':!!row.active,'aria-label':`${full}: ${num(row.n)} ${num(row.n)===1?'employee':'employees'}. ${row.active?'Showing in the details table. Press to clear.':'Show these in the details table.'}`}:{})});
                parts.forEach((part,k)=>{const span=svn('tspan',{x:x(i),dy:k?lineH:0});span.textContent=part;t.append(span);});
                const tip=svn('title',{});tip.textContent=full;t.append(tip);svg.append(t);
            });
            const labels=[],bars=[],face={left,right,zero:y(0)};
            if(stack){
                // One bar per period, types stacked bottom to top (Internal, External, Other).
                // V2.720: same bar look as every other chart (rounded top, equal gap) and the value label above the bar from the shared label engine; segment values live in the tooltip and Period values.
                const bw=Math.max(report?2:8,Math.min(28*grow,slot*.82/groups.length-2*grow));
                rows.forEach((row,i)=>groups.forEach((group,si)=>{
                    const cx=x(i)+(si-(groups.length-1)/2)*(bw+2*grow),hit=interactive&&num(row.n)>0?{'data-tenure-bucket':row.i}:{};
                    const parts=group.map(key=>({key,cell:row.v?.[key.key]||{}})).filter(part=>num(part.cell.plot)>0);
                    let acc=0,topFill=null;
                    parts.forEach((part,k)=>{
                        const v=num(part.cell.plot),top=y(acc+v),base=y(acc),fill=color(part.key),tip=svn('title',{}),last=k===parts.length-1;
                        tip.textContent=`${row.full} · ${part.key.label}: ${part.cell.text??''}`;
                        const x1=cx-bw/2,x2=cx+bw/2;
                        const shape=last?roundedBar(x1,x2,top,base,fill,{'data-cov-bar':'true',...hit}):svn('rect',{x:x1,y:top,width:bw,height:base-top,fill,'data-cov-bar':'true',...hit});
                        shape.append(tip);svg.append(shape);
                        if(k>0)svg.append(svn('line',{x1,x2,y1:base,y2:base,stroke:'#fff','stroke-width':1,'pointer-events':'none'}));
                        acc+=v;topFill=fill;
                    });
                    if(!parts.length)return;
                    const total=sumCell(row,group);
                    bars.push({x1:cx-bw/2,x2:cx+bw/2,y1:y(acc),y2:y(0),bar:bars.length});
                    if(total.lines.length&&total.n>0)labels.push({x:cx,y:y(acc)-Math.max(Math.round(labelFont*.73),3*grow),lines:total.lines,col:topFill,bar:bars.length-1});
                }));
            }
            else items.forEach((key,si)=>{
                const col=color(key);let points=[];
                const flush=()=>{if(points.length>1)svg.insertBefore(svn('polyline',{points:points.map(p=>p.join(',')).join(' '),fill:'none',stroke:col,'stroke-width':3*grow,'stroke-dasharray':si%3===1?'7 5':si%3===2?'2 4':'none'}),svg.querySelector('[data-cov-dot]')||null);points=[];};
                rows.forEach((row,i)=>{
                    const cell=cellOf(row,key),v=num(cell.plot),bw=Math.max(2,Math.min(28*grow,slot*.82/items.length-2*grow)),cx=x(i)+(line?0:(si-(items.length-1)/2)*(bw+2*grow));
                    const tip=svn('title',{});tip.textContent=`${row.full} · ${key.label}: ${cell.text??''}`;
                    const bucket=spec.periodView?cell.bucket:row.i,hit=interactive&&num(cell.n??row.n)>0?(spec.periodView?{'data-plot-period':cell.periodId,'data-plot-series':cell.seriesIndex,role:'button',tabindex:'0','aria-label':tip.textContent}:bucket!==undefined?{'data-tenure-bucket':bucket}:{}):{};
                    let depth=0;
                    if(line){points.push([cx,y(v)]);const dot=svn('circle',{cx,cy:y(v),r:4*grow,fill:col,'data-cov-dot':'true',...hit});dot.append(tip);svg.append(dot);}
                    // V2.721: Bar style (spec.barStyle); the label lifts by the 3D depth and its obstacle box holds the faces.
                    else if(v>0){depth=drawBar(svg,spec.barStyle,cx-bw/2,cx+bw/2,y(v),y(0),col,{'data-cov-bar':'true',...hit},tip,face);bars.push({x1:cx-bw/2,x2:cx+bw/2+depth,y1:y(v)-depth,y2:y(0),bar:bars.length});}
                    const ln=Array.isArray(cell.lines)?cell.lines.map(String):[];
                    if(ln.length&&num(cell.n??1)>0)labels.push({x:cx+depth/2,y:y(v)-depth-(line?labelFont:Math.max(Math.round(labelFont*.73),3*grow)),lines:ln,col,bar:!line&&v>0?bars.length-1:-1});
                });
                if(line)flush();
            });
            const placed=bars.slice();let minY=Infinity;
            labels.sort((a,b)=>a.x-b.x).forEach(item=>{
                const width=Math.max(...item.lines.map(t=>t.length))*labelFont*.565+labelFont*.3,height=item.lines.length*lane,shift=width*.6;
                const area=(dx,ly)=>({x1:item.x+dx-width/2,x2:item.x+dx+width/2,y1:ly-height+2*grow,y2:ly+3*grow});
                const free=b=>!placed.some(p=>p.bar!==item.bar&&b.x1<p.x2&&b.x2>p.x1&&b.y1<p.y2&&b.y2>p.y1)&&b.x1>=left&&b.x2<=right+8*grow;
                let pick=null;
                for(let level=0;level<24&&!pick;level++)for(const dx of [0,shift,-shift]){const b=area(dx,item.y-level*lane);if(free(b)){pick={dx,ly:item.y-level*lane,box:b};break;}}
                pick=pick||{dx:0,ly:item.y,box:area(0,item.y)};
                placed.push(pick.box);minY=Math.min(minY,pick.box.y1);item.ly=pick.ly;item.lx=item.x+pick.dx;
            });
            return {svg,labels,minY,H};
        };
        const first=report?Math.round(labelFont*2.2):40;
        let out=build(first);
        if(out.minY<4)out=build(first+Math.ceil(4-out.minY));
        out.labels.forEach(item=>{const t=svn('text',{x:item.lx,y:item.ly-(item.lines.length-1)*lane,'text-anchor':'middle',fill:ink(item.col),'font-size':labelFont,'font-weight':650,stroke:'#fff','stroke-width':3*grow,'stroke-linejoin':'round','paint-order':'stroke'});item.lines.forEach((value,k)=>{const span=svn('tspan',{x:item.lx,dy:k?lane:0,'font-size':report?labelFont:k?10:11});span.textContent=value;t.append(span);});t.style.pointerEvents='none';out.svg.append(t);});
        const section=document.createElement('div');section.className='cov-plot-section';section.append(out.svg);box.append(section);
        // The drawing fills the card width (height follows the viewBox, no letterbox); a wider drawing keeps a 1:1 minimum width so the section scrolls sideways.
        if(W>baseW)section.style.setProperty('--tn-minw',Math.ceil(W)+'px');
    }
    const comparisonLegend=spec=>{
        const chip=(label,color)=>`<span class="cov-year-chip" style="--cov-year-color:${color}">${escape(label)}</span>`;
        // V2.723: Bar / Line show the duration groups / positions as the legend, like the Charges Summary chips.
        if(['bar','line'].includes(spec.type))return '<div class="cov-legend">'+periodView(spec).keys.map(key=>chip(key.label,key.color)).join('')+'</div>';
        const periods=[...new Map(spec.keys.map(key=>[key.period,key])).values()];
        // V2.720: Internal / External over several periods = separate lines: "Type" (round dot, base colour), "Periods" (square swatch, light to dark = earliest to latest) and, for stacked bars, the stack order.
        if(spec.keys.length&&periods.length>1&&spec.keys.every(key=>key.type)){
            const types=[...new Map(spec.keys.map(key=>[key.type,key])).values()],line=spec.type==='line';
            const swatch=(label,color)=>`<span class="adir-legend-period" style="--cov-year-color:${color}">${escape(label)}</span>`;
            const row=(name,body)=>`<div class="adir-legend-row"><b>${name}</b>${body}</div>`;
            const shown=periods.length<=4?periods.map(key=>swatch(key.periodLabel||key.label,key.color)).join('')+'<small class="adir-legend-note">(light to dark)</small>':`<small class="adir-legend-note">${periods.length} periods, light to dark = earliest to latest</small>`;
            const order=types.map((key,i)=>key.type+(i===0?' bottom':i===types.length-1?' top':' middle')).join(', ');
            return '<div class="cov-legend adir-legend-stacked">'+(line?'':row('Type:',types.map(key=>chip(key.type,key.base||key.color)).join('')))+row('Periods:',shown)+(line?'':row('Stack:',`<small class="adir-legend-note">${escape(order)}</small>`))+'</div>';
        }
        return '<div class="cov-legend">'+spec.keys.map(key=>chip(key.label,key.color)).join('')+'</div>';
    };
    function comparisonTable(spec,display='total',highlight='on',interactive=false) {
        const columns=[{key:'label',label:spec.title||'Group'},...spec.keys.map((key,i)=>({key:'p'+i,label:key.label,numeric:true,...(!['total','count'].includes(display)?{percentKey:'share'+i}:{})})),{key:'total',label:spec.reportSlice?'Total in full checked scope':spec.distinctTotal!==undefined?'Total persons':'Total across periods',numeric:true}];
        const values=spec.rows.map(row=>{
            const item={label:row.full,total:row.distinct??row.scopeN??row.n};
            spec.keys.forEach((key,i)=>{item['p'+i]=row.v[key.key].n;item['share'+i]=row.v[key.key].share;});
            return item;
        });
        const subtotal=spec.rows.reduce((sum,row)=>sum+row.n,0);
        const total={label:spec.reportSlice?'Slice subtotal / full checked scope':spec.distinctTotal!==undefined?'Total · persons':'Total · snapshot sum across periods',total:spec.distinctTotal??spec.scopeTotal??subtotal};
        spec.keys.forEach((key,i)=>{total['p'+i]=spec.rows.reduce((sum,row)=>sum+row.v[key.key].n,0);});
        const snapshot={columns,rows:[...values,total],display:display==='count'?'total':display};
        const line=(row,foot,index)=>{
            const action=(text,n,key)=>interactive&&n>0?`<button type="button" data-${interactive==='position'?'position':'tenure'}-cell="${foot?'all':index}" data-${interactive==='position'?'position':'tenure'}-key="${key}" aria-label="Show employees: ${escape(row.label)}, ${escape(key==='all'?'all periods':spec.keys[+key].label)}" style="border:0;background:transparent;color:#1559b7;text-decoration:underline;cursor:pointer;font:inherit;padding:6px">${escape(text)}</button>`:escape(text);
            const max=Math.max(0,...spec.keys.map((key,i)=>row['p'+i]||0));
            const cells=spec.keys.map((key,i)=>{const n=row['p'+i],share=row['share'+i];const text=foot||share==null||['total','count'].includes(display)?String(n):display==='percent'?share.toFixed(1)+'%':n+' · '+share.toFixed(1)+'%';return `<td${!foot&&highlight==='on'&&max>0&&n===max?' class="cov-hi"':''}>${action(text,n,i)}</td>`;}).join('');
            return `<tr><th scope="row">${escape(row.label)}</th>${cells}<td class="ordesk-table-total">${action(String(row.total),row.total,'all')}</td></tr>`;
        };
        return {snapshot,html:`${comparisonLegend(spec)}<div class="cov-values-scroll" tabindex="0" role="region" aria-label="${escape(spec.title)} values"><table class="cov-values-table cov-year-table" data-ordesk-table-snapshot="${escape(JSON.stringify(snapshot))}"><thead><tr>${columns.map(col=>`<th scope="col">${escape(col.label)}</th>`).join('')}</tr></thead><tbody>${values.map((row,i)=>line(row,false,i)).join('')}</tbody><tfoot>${line(total,true,0)}</tfoot></table></div>`};
    }
    function comparisonRows(spec,interactive=false) {
        const max=spec.plotMax??Math.max(1,...spec.rows.flatMap(row=>spec.keys.map(key=>row.v[key.key].plot)));
        return spec.rows.map(row=>`<div class="cov-row adir-comparison-row${row.active?' is-active':''}${row.top?' is-top':''}"><div class="cov-row-heading"><h3 class="cov-name">${interactive?`<span role="button" tabindex="0" class="adir-bucket-label" data-tenure-bucket="${row.i}" aria-pressed="${!!row.active}">${escape(row.full)}</span>`:escape(row.full)}</h3></div>`+spec.keys.map(key=>{const cell=row.v[key.key];return `<div class="cov-series"><span class="cov-series-label">${escape(key.label)}</span><span class="cov-track" title="${escape(key.label+': '+cell.text)}"><i class="cov-fill" style="width:${cell.plot/max*100}%;background:${key.color}"></i></span><span class="cov-value">${escape(cell.text)}</span></div>`;}).join('')+'</div>').join('');
    }
    function initTenure(panel) {
        const records=JSON.parse(panel.dataset.tenureRecords), today=panel.dataset.today;
        const periodModel=JSON.parse(panel.dataset.periodModel);periodModel.today=today;
        // V2.712: position mixes (Audit Clerk (All)) arrive as {name:[member positions]}; anything else is ignored.
        let positionGroups={};try{positionGroups=JSON.parse(panel.dataset.positionGroups||'{}')||{};}catch(_){positionGroups={};}
        // V2.713: Positions is a checkbox list (positions[]); the old position string is migrated below.
        // V2.714: Chart Type (default Horizontal Bar = the previous look), Charges bar styles, Side axis and Value labels like the status card.
        const defaults={status:'ALL',sort:'longest',asOf:today,...periodDefaults(),periodYear:periodModel.year,positions:[],year:'',search:'',bucket:'',type:'bar',barStyle:'extruded',axis:'count',labels:'on',display:'count',highlight:'on',col:{}};
        const stored=load('tenure',defaults),optionsMemo={open:'Chart'},oldPeriod=!readPref('tenure').selectedPeriods;
        if(oldPeriod&&date(stored.asOf)&&stored.asOf!==today){stored.period='monthly';stored.periodYear=Number(stored.asOf.slice(0,4));stored.selectedPeriods={monthly:periodModel.years.includes(stored.periodYear)?[String(Number(stored.asOf.slice(5,7)))]:[],quarterly:null,yearly:null};}
        // V2.721: Bar style is back; a V2.720 pref without one becomes Extruded and is saved back below.
        const noStyle=!('barStyle' in stored);
        if(noStyle)stored.barStyle='extruded';
        // V2.723: the saved V2.714-V2.722 default (Horizontal Bar) is replaced once by the Charges Summary look (3D Bar); a later pick is kept (cardV723 marks the migration).
        const oldLook=!stored.cardV723;
        if(oldLook){stored.cardV723=true;if(stored.type==='horizontal')stored.type='bar';}
        const migrated='position' in stored||noStyle||oldPeriod||oldLook;
        // page / pageSize stay out of state so saved prefs and tenureSettings (Download Report) do not change.
        let state=normalizePeriods(periodModel,stored), snapshot, pendingFocus='', cellSelection=null, page=0, pageSize=10, pageKey='';
        ['status','sort','asOf','year','search','bucket','type','axis','labels','display','highlight'].forEach(key=>{if(typeof state[key]!=='string')state[key]=defaults[key];});
        Object.entries(TENURE_VALID).forEach(([key,values])=>{if(!values.includes(state[key]))state[key]=defaults[key];});
        const positionOf=r=>r.position||'Not Assigned';
        // Picker items: every position that has people ('Not Assigned' last); a mix sits after its last member.
        const headcount=new Map();records.forEach(r=>headcount.set(positionOf(r),(headcount.get(positionOf(r))||0)+1));
        const singles=[...headcount.keys()].sort((a,b)=>(a==='Not Assigned')-(b==='Not Assigned'));
        const mixes={};
        Object.entries(positionGroups).forEach(([name,members])=>{if(!Array.isArray(members))return;const present=members.filter(member=>headcount.has(member));if(present.length>1)mixes[name]=present;});
        const items=singles.map(name=>({name,count:headcount.get(name),group:false,members:[]}));
        Object.entries(mixes).forEach(([name,members])=>{
            let at=0;items.forEach((item,index)=>{if(members.includes(item.name))at=index+1;});
            items.splice(at,0,{name,count:members.reduce((total,member)=>total+headcount.get(member),0),group:true,members});
        });
        let wanted=Array.isArray(state.positions)?state.positions.filter(name=>typeof name==='string'):[];
        if(typeof state.position==='string'&&state.position)wanted=wanted.concat(mixes[state.position]||[state.position]);
        delete state.position;
        state.positions=singles.filter(name=>wanted.includes(name));
        if(!state.col||typeof state.col!=='object'||Array.isArray(state.col))state.col={};
        const TONES={Internal:'#1765db',External:'#b7791f'};
        const tone=type=>hex(state.col[type],TONES[type]);
        const groupColor=index=>hex(state.col['g'+index],SERIES_TONES[index%SERIES_TONES.length]);
        if(!['longest','shortest','name_asc','name_desc'].includes(state.sort))state.sort=defaults.sort;
        if(!['ALL','LEFT',...Object.keys(statuses)].includes(state.status))state.status=defaults.status;
        if(state.bucket!==''&&!/^[0-6]$/.test(state.bucket))state.bucket=defaults.bucket;
        if(!date(state.asOf)||state.asOf>today)state.asOf=today;
        const groups=['Under 1 month','1–3 months','3–6 months','6–12 months','1–2 years','2–5 years','5+ years'];
        const LEFT=['RESIGN','AWOL','TERMINATED'];
        const statusName=value=>value==='ALL'?'All Employees':value==='LEFT'?'Left (Resigned, AWOL, Terminated)':statuses[value];
        // Internal / External comes from the position text only; anything else shows a dash.
        const typeOf=position=>{const m=/\((Internal|External)\)/i.exec(position||'');return m?m[1][0].toUpperCase()+m[1].slice(1).toLowerCase():'';};
        const backfillUrl=$('[data-directory-status]')?.dataset.backfillUrl||'';
        // Active-filter chips row (only while a filter is on), then the caption line, then the KPI strip.
        const tools=document.createElement('div');tools.className='adir-tenure-tools';tools.setAttribute('role','group');tools.setAttribute('aria-label','Active filters');tools.hidden=true;
        const gapNote=document.createElement('p');gapNote.className='adir-tenure-note';gapNote.hidden=true;
        const insights=document.createElement('div');insights.className='adir-tenure-insights';insights.hidden=true;
        $('.adir-tenure-caption',panel).before(tools);$('[data-tenure-chart]',panel).before(gapNote);$('[data-tenure-how]',panel).after(insights);
        const fmt=iso=>{const d=date(iso);return d?d.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric',timeZone:'UTC'}):'Not available';};
        $('[data-tenure-chart]',panel).setAttribute('role','group');
        const positionMount=$('[data-tenure-positions]',panel);
        positionMount.innerHTML=pickerHtml(items,'employees');
        // In place: the open picker and its focus are never rebuilt.
        const syncPositions=()=>pickerSync(positionMount,state.positions,mixes,singles.length);
        const positionText=()=>pickerScopeText(state.positions,singles.length);
        const sectionTone=type=>`<label><input type="color" data-tcol="${type}" value="${tone(type)}" aria-label="${type} color">${type}</label>`;
        const tg=(k,l,o)=>`<div class="cov-label-controls" data-tg-host="${k}"><span>${l}</span><div role="group" aria-label="${l}">${o.map(([x,y])=>`<button type="button" data-tg="${k}" data-tv="${x}" aria-pressed="${state[k]===x}">${y}</button>`).join('')}</div></div>`;
        const tsel=(k,l,o)=>`<label class="cov-type-label" data-tg-host="${k}">${l}<select data-tsel="${k}" aria-label="${l}">${o.map(([x,y])=>`<option value="${x}"${state[k]===x?' selected':''}>${y}</option>`).join('')}</select></label>`;
        // Graph Options: Chart / Display / Colors / Sort & Highlight (same sections as the Charges cards and the status card).
        function options() {
            const go=$('[data-tenure-go]',panel);
            go.innerHTML=sectionHtml('Chart',tsel('type','Chart Type',Object.entries(CHART_TYPES))+tsel('barStyle','Bar style',BAR_STYLES))
                +sectionHtml('Display',tg('axis','Side axis',[['count','Count'],['percent','%']])
                    +tg('display','Display',[['count','Count'],['percent','%'],['both','Count + %']])
                    +tg('labels','Value labels',[['on','ON'],['off','OFF']]))
                // V2.724: Bar / Line colour each duration group (the legend chips); Horizontal Bar keeps the Internal / External tones.
                +sectionHtml('Colors',`<div class="adir-color-list" data-tg-host="groupcolors"><span>Duration group colors</span>${groups.map((name,i)=>`<label><input type="color" data-tcol="g${i}" value="${groupColor(i)}" aria-label="${escape(name)} color">${escape(name)}</label>`).join('')}</div>`
                    +`<div class="adir-color-list" data-tg-host="typecolors"><span>Bar colors</span>${sectionTone('Internal')}${sectionTone('External')}</div>`
                    +'<button type="button" class="adir-color-reset" data-tenure-colors-reset>Reset colors</button>')
                +sectionHtml('Sort & Highlight',`<label class="cov-type-label">Sort By<select data-tenure-setting="sort" aria-label="Sort employee details by"><option value="longest">Longest Employment Duration</option><option value="shortest">Shortest Employment Duration</option><option value="name_asc">Employee Name A–Z</option><option value="name_desc">Employee Name Z–A</option></select></label>`
                    +tg('highlight','Highlight longest bar',[['on','ON'],['off','OFF']]));
            buildOptionSections(go,optionsMemo);
            // Side axis and Value labels need a plot (Bar or Line).
            const hide=(k,h)=>{const host=$(`[data-tenure-go] [data-tg-host="${k}"]`,panel);if(host)host.hidden=h;};
            hide('axis',!['bar','line'].includes(state.type));hide('labels',!['bar','line'].includes(state.type));hide('barStyle',state.type!=='bar');
            hide('groupcolors',!['bar','line'].includes(state.type));hide('typecolors',state.type!=='horizontal');
            syncInputs();
        }
        // V2.731: one row per employee (latest checked period). Service Period Start only appears when it differs from Date Hired; Type is already part of Position.
        const buildColumns=list=>[{key:'employee_code',label:'Employee Code'},{key:'name',label:'Employee Name'},{key:'position',label:'Position'},{key:'periods_text',label:'Periods'},{key:'as_of',label:'As-of Date'},{key:'date_hired',label:'Date Hired'},...(list.some(row=>row.service_start&&row.service_start!==row.date_hired)?[{key:'service_start',label:'Service Period Start'}]:[]),{key:'end_date',label:'Employment End Date'},{key:'duration',label:'Employment Duration'},{key:'status',label:'Employment Status'}];
        const render=()=>{
            const periods=chosenPeriods(periodModel,state);
            state.asOf=periods.at(-1)?.asOf||today;
            if(!date(state.asOf)||state.asOf>today) {
                $('[data-tenure-summary]',panel).textContent='Choose a valid as-of date on or before '+today+'.';
                $('[data-tenure-chart]',panel).replaceChildren();$('[data-tenure-table]',panel).innerHTML='<p class="empty">Choose a valid as-of date.</p>';$('[data-tenure-list]',panel).innerHTML='<div class="adir-tn-empty"><p>Choose a valid as-of date.</p></div>';$('[data-tenure-values]',panel).replaceChildren();gapNote.hidden=true;insights.hidden=true;insights.replaceChildren();delete panel.dataset.tenurePlot;
                $('[data-tenure-download]',panel).disabled=true;return;
            }
            $('[data-tenure-download]',panel).disabled=!periods.length;
            const counts=groups.map(()=>0), split=groups.map(()=>({Internal:0,External:0,other:0})), everyPosition=!state.positions.length||state.positions.length>=singles.length;
            // V2.714: the retention counts ignore the Employment Status filter (same positions, hire year, search and as-of date), so a Left or Active-only view cannot skew them.
            const inScope=(r,withStatus,period)=>(!withStatus||state.status==='ALL'||(state.status==='LEFT'?LEFT.includes(r.status):r.status===state.status))&&(everyPosition||state.positions.includes(positionOf(r)))&&(!state.year||(r.date_hired||'').slice(0,4)===state.year)&&(!date(r.date_hired)||r.date_hired<=period.asOf)&&(!state.search||(r.full_name+' '+r.employee_code).toLocaleLowerCase().includes(state.search.trim().toLocaleLowerCase()));
            // Undated or inconsistent status changes cannot establish period membership.
            const episodeFor=(r,period)=>{
                const eps=r.episodes||[];
                if(!eps.length||eps.some((e,i)=>!date(e.date)||(i&&e.date<eps[i-1].date)))return {unknown:true};
                let match=null;
                for(let i=0;i<eps.length;i++){
                    if(eps[i].status!=='ACTIVE')continue;
                    const end=eps[i+1]?.date||null;
                    if(eps[i].date<=period.asOf&&(!end||end>=period.start))match={start:eps[i].date,end,endStatus:eps[i+1]?.status||null};
                }
                return match;
            };
            const mapRow=(r,period,ep)=>{
                const calc=ep.unknown?{days:null,duration:'Not available',bucket:null}:service({date_hired:ep.start,status:ep.end?'RESIGN':'ACTIVE',resignation_date:ep.end},period.asOf,today);
                return {id:r.id,period:period.full,period_id:period.id,as_of:period.asOf,employee_code:r.employee_code,name:r.full_name,position:r.position||'Not Assigned',date_hired:date(r.date_hired)?r.date_hired:null,end_date:ep.end||null,status:statuses[r.status]||r.status,code:r.status,service_code:ep.unknown?null:(ep.end&&ep.end<=period.asOf?ep.endStatus:'ACTIVE'),service_start:ep.start||null,type:typeOf(r.position)||'—',...calc};
            };
            const periodRows=withStatus=>periods.flatMap(period=>records.filter(r=>inScope(r,withStatus,period)).flatMap(r=>{const ep=episodeFor(r,period);return ep?[mapRow(r,period,ep)]:[];}));
            let rows=periodRows(true);
            const byOrder=(a,b)=>state.sort.startsWith('name_')?(a.name.localeCompare(b.name)*(state.sort==='name_desc'?-1:1)||a.id-b.id):((a.days===null)-(b.days===null)||(state.sort==='shortest'?a.days-b.days:b.days-a.days)||a.id-b.id);
            // V2.731: one entry per employee from the latest checked period; the Periods text lists every checked period the person appears in.
            const collapse=list=>{const by=new Map();list.forEach(row=>{const item=by.get(row.id);if(!item){by.set(row.id,{...row,period_ids:[row.period_id],period_names:[row.period]});return;}item.period_ids.push(row.period_id);item.period_names.push(row.period);if(row.as_of>item.as_of)Object.assign(item,row,{period_ids:item.period_ids,period_names:item.period_names});});return [...by.values()].map(item=>({...item,periods_text:item.period_names.join(', ')})).sort(byOrder);};
            const allStatus=state.status==='ALL'?rows:periodRows(false);
            rows.sort(byOrder);
            rows.forEach(row=>{if(row.bucket!==null){counts[row.bucket]++;split[row.bucket][row.type==='—'?'other':row.type]++;}});
            const included=counts.reduce((a,b)=>a+b,0),people=collapse(rows),missing=people.filter(row=>row.days===null).length;
            // The bars always show the whole filtered set; a chosen bucket only narrows the details table below.
            const everyone=rows, picked=state.bucket===''?-1:+state.bucket;
            // V2.714 TC insights: the same filtered set and as-of date as the bars; nothing new is read from the server.
            const usable=people.filter(row=>row.days!==null),allUsable=collapse(allStatus).filter(row=>row.days!==null);
            // Same calendar day N months later; a 31st that has no such day in the target month becomes that month's last day.
            const addMonthsTo=(d,n)=>{const month=d.getUTCMonth()+n,last=new Date(Date.UTC(d.getUTCFullYear(),month+1,0)).getUTCDate();return new Date(Date.UTC(d.getUTCFullYear(),month,Math.min(d.getUTCDate(),last)));};
            const leftWithin=(row,n)=>{if(!LEFT.includes(row.service_code)||row.days===null)return false;const e=date(row.end_date),h=date(row.service_start);return !!(e&&h&&e<=date(row.as_of)&&e<=addMonthsTo(h,n));};
            // Cohort for "left within N months": employees hired at least N months before the as-of date, plus anyone who already left inside that window.
            const retention=list=>[3,6,12].map(n=>{const cohort=list.filter(row=>addMonthsTo(date(row.service_start),n)<=date(row.as_of)||leftWithin(row,n));return {months:n,total:cohort.length,left:cohort.filter(row=>leftWithin(row,n)).length};});
            const average=list=>list.length?Math.round(list.reduce((sum,row)=>sum+row.days,0)/list.length):null;
            const median=list=>{if(!list.length)return null;const sorted=list.map(row=>row.days).sort((a,b)=>a-b),mid=sorted.length>>1;return sorted.length%2?sorted[mid]:Math.round((sorted[mid-1]+sorted[mid])/2);};
            const dayText=value=>value===null?'—':value.toLocaleString('en-US')+(value===1?' day':' days');
            if(picked>=0)rows=rows.filter(row=>row.bucket===picked);
            if(cellSelection)rows=rows.filter(row=>row.bucket!==null&&(cellSelection.bucket==='all'||row.bucket===cellSelection.bucket)&&(!cellSelection.key||(row.period_id===cellSelection.key.period&&(!cellSelection.twoTone||(cellSelection.key.type==='Other'?row.type==='—':row.type===cellSelection.key.type)))));
            const summary=`${periodCaption(periodModel,state)} · ${people.length} ${people.length===1?'employee':'employees'} · Status: ${statusName(state.status)} · ${positionText()||'All Positions'} · Year hired: ${state.year||'All'}${picked>=0?' · Bucket: '+groups[picked]+' ('+collapse(rows).length+' shown)':''}${state.search?' · Search: '+state.search:''}`;
            $('[data-tenure-summary]',panel).textContent=summary;
            // Two tones (Internal / External) when several positions are in scope and those positions are present.
            // One checked position: a single tone, coloured by that position's type.
            const sum=key=>split.reduce((total,item)=>total+item[key],0);
            const several=everyPosition||state.positions.length>1;
            const twoTone=several&&(sum('Internal')+sum('External'))>0;
            // One position without an (Internal) / (External) suffix has no type: neutral grey and the plain label "Employees".
            const soleType=twoTone?'':((!several&&typeOf(state.positions[0]))||'');
            const soleKey=soleType||'Employees',soleColor=soleType?tone(soleType):'#8a97ad';
            const topCount=Math.max(0,...counts),topOn=state.highlight==='on'&&topCount>0&&counts.some(n=>n<topCount);
            // V2.719: with several periods each type colour becomes a ramp of its base: earliest period lightest, latest darkest (the base colour).
            const plotKeys=periods.flatMap((period,index)=>(twoTone?['Internal','External',...(sum('other')?['Other']:[])]:[soleKey]).map(type=>{
                const base=type==='Internal'?tone('Internal'):type==='External'?tone('External'):soleColor;
                return {key:period.id+':'+type,period:period.id,periodLabel:period.full,asOf:period.asOf,type,label:period.full+' · '+type,base,color:periods.length>1?rampHex(base,(1-index/(periods.length-1))*.55):base};
            }));
            const perCounts=new Map();
            periods.forEach(period=>{const list=everyone.filter(row=>row.period_id===period.id&&row.bucket!==null);perCounts.set(period.id,{total:list.length,groups:groups.map((_,i)=>list.filter(row=>row.bucket===i))});});
            const spec={title:'Employment Duration',type:state.type,axisPct:state.axis==='percent',keys:plotKeys,rows:groups.map((label,i)=>({i,full:label,n:counts[i],active:picked===i,top:topOn&&counts[i]===topCount,v:Object.fromEntries(plotKeys.map(key=>{
                const data=perCounts.get(key.period),n=data.groups[i].filter(row=>!twoTone||(key.type==='Other'?row.type==='—':row.type===key.type)).length,p=data.total?n/data.total*100:0,text=state.display==='percent'?p.toFixed(1)+'%':state.display==='both'?n+' · '+p.toFixed(1)+'%':String(n);
                return [key.key,{n,share:p,plot:state.axis==='percent'?p:n,text,lines:!n?[]:state.display==='percent'?[p.toFixed(1)+'%']:state.display==='both'?(state.labels==='off'?[p.toFixed(1)+'%']:[String(n),p.toFixed(1)+'%']):state.labels==='off'?[]:[String(n)]}];
            }))}))};
            // plotMax keeps the horizontal bars scaled per key; scaleHigh is the tallest stacked bar (all types of one period) so Bar / Line and the report slices share one axis.
            spec.display=state.display;spec.labels=state.labels;spec.barStyle=barStyleOf(state.barStyle);
            // V2.724: Bar / Line series = the 7 duration groups; their picked colours (state.col.g0..g6) travel with the spec, so the legend, tooltip, Period values and every report format match.
            spec.seriesColors=Object.fromEntries(groups.map((_,i)=>[i,groupColor(i)]));
            spec.plotMax=Math.max(1,...spec.rows.flatMap(row=>spec.keys.map(key=>row.v[key.key].plot)));
            if(periods.length>1)spec.scaleHigh=Math.max(0,...spec.rows.flatMap(row=>periods.map(period=>spec.keys.filter(key=>key.period===period.id).reduce((total,key)=>total+row.v[key.key].plot,0))));
            const legend=comparisonLegend(spec);
            const chart=$('[data-tenure-chart]',panel);
            chart.classList.toggle('has-selection',picked>=0);
            chart.dataset.type=state.type;
            // Colors and the value column width travel with the element, so the Download Report copy looks the same.
            chart.style.setProperty('--tn-internal',tone('Internal'));chart.style.setProperty('--tn-external',tone('External'));
            chart.style.setProperty('--tn-value-col',state.display==='both'?'108px':state.display==='percent'?'62px':'40px');
            // One comparison table/spec feeds the dashboard and every report format.
            const valuesTable=comparisonTable(spec,state.display,state.highlight,true).html;
            const holder=$('[data-tenure-values]',panel),wasOpen=$('details.cov-period-values',holder)?.open;
            panel.dataset.tenurePlot=JSON.stringify(spec);
            if(state.type==='table'){
                chart.innerHTML=valuesTable;holder.replaceChildren();
            }else if(state.type==='bar'||state.type==='line'){
                chart.innerHTML=legend;
                if(included>0)drawTenurePlot(chart,spec,{interactive:true});
                else chart.insertAdjacentHTML('beforeend','<p class="cov-empty">No employees with usable dates for these filters.</p>');
            }else chart.innerHTML=legend+comparisonRows(spec,true);
            if(state.type==='horizontal')$$('.cov-row',chart).forEach((node,i)=>$$('.cov-track',node).forEach((track,j)=>{if(spec.rows[i]?.v[spec.keys[j].key]?.n>0){track.dataset.tenureCell=String(i);track.dataset.tenureKey=String(j);track.setAttribute('role','button');track.setAttribute('tabindex','0');}}));
            if(!periods.length){chart.innerHTML='<p class="cov-empty">No periods selected.</p>';holder.replaceChildren();}
            if(state.type!=='table'&&periods.length){
                const values=document.createElement('details');values.className='cov-period-values';
                values.innerHTML=`<summary><strong>Period values</strong><span class="cov-period-count">${groups.length} duration groups</span><span class="adir-tn-values-state" aria-hidden="true"></span></summary>`;
                const valuesBox=document.createElement('div');valuesBox.className='cov-values-body';valuesBox.innerHTML=valuesTable;
                values.append(valuesBox);values.open=!!wasOpen;holder.replaceChildren(values);
            }
            // TC insight strip: average / median tenure, early leavers, and Active employees about to reach 3 / 6 / 12 months.
            if(usable.length||missing||everyone.length){
                const rate=(left,total)=>total?(100*left/total).toFixed(1)+'%':'—';
                const sumDays=usable.reduce((total,row)=>total+row.days,0),count=usable.length+' '+(usable.length===1?'employee':'employees');
                // Rough years / months under the exact day count (display only; the day counts are unchanged).
                const approx=d=>{const y=Math.floor(d/365.25),m=Math.floor((d-y*365.25)/30.44);return '≈ '+([y?y+(y===1?' yr':' yrs'):'',m?m+(m===1?' mo':' mos'):''].filter(Boolean).join(' ')||'under 1 mo');};
                const tile=(title,days,sub)=>`<div class="adir-ti-tile"><span class="adir-ti-label">${title}</span><strong>${dayText(days)}</strong>${days===null?'':`<span class="adir-ti-approx">${approx(days)}</span>`}<span class="adir-ti-sub">${sub}</span></div>`;
                const leftRows=retention(allUsable).map(item=>`<li><span>${item.months} months</span><strong>${item.left} of ${item.total}</strong><em>${rate(item.left,item.total)}</em></li>`).join('');
                // Average / median follow the Status filter; the Left counts use every status (see the note).
                insights.innerHTML=`<div class="adir-ti-strip">${tile('Average tenure',usable.length?average(usable):null,usable.length?escape(sumDays.toLocaleString('en-US')+' days ÷ '+count):'No usable dates')}${tile('Median tenure',usable.length?median(usable):null,usable.length?escape('Middle of '+count):'No usable dates')}`
                    +`<div class="adir-ti-tile"><span class="adir-ti-label">Left within</span><ul class="adir-ti-list adir-ti-cols">${leftRows}</ul></div></div>`;
                $('[data-tenure-how]',panel).innerHTML=`<p class="adir-ti-note">Tenure = as-of date − date hired (or end date if the employee left). One row per employee, using the latest checked period. “4 of 6” = 4 left within that time, among 6 employees hired at least that long before the as-of date or who already left. Left = Resigned, AWOL or Terminated; the Left counts include every status.${missing?` ${missing} ${missing===1?'employee is':'employees are'} excluded for missing dates.`:''}</p>`;
                insights.hidden=false;
            }else{insights.hidden=true;insights.replaceChildren();}
            // Chips row: one removable chip per active filter + Clear all; hidden when nothing is on. Badge = filters inside the Filters panel.
            const chips=[];
            if(state.status!=='ALL')chips.push(['status','Status: '+statusName(state.status)]);
            if(positionText())chips.push(['positions',positionText()]);
            if(state.year)chips.push(['year','Hired '+state.year]);
            if(state.search)chips.push(['search','Search: '+state.search]);
            const badge=$('[data-tenure-filter-count]',panel),inPanel=chips.filter(chip=>chip[0]!=='search').length;
            badge.textContent=String(inPanel);badge.hidden=!inPanel;
            const pick=cellSelection?`<button type="button" class="adir-tenure-chip" data-tenure-clear-cell>Showing: ${escape(cellSelection.label)} <span aria-hidden="true">×</span></button>`:picked>=0?`<button type="button" class="adir-tenure-chip" data-tenure-clear aria-label="Clear bucket filter: ${groups[picked]}">Bucket: ${groups[picked]} <span aria-hidden="true">×</span></button>`:'';
            tools.innerHTML=chips.map(([key,label])=>`<button type="button" class="adir-tenure-chip" data-tenure-chip="${key}" aria-label="Remove filter: ${escape(label)}">${escape(label)} <span aria-hidden="true">×</span></button>`).join('')+pick+(chips.length||pick?'<button type="button" class="adir-tc-btn adir-tc-btn-sm" data-tenure-reset-filters>Clear all</button>':'');
            tools.hidden=!tools.innerHTML;
            const mode=state.period[0].toUpperCase()+state.period.slice(1)+(state.period==='yearly'?'':' '+state.periodYear);
            $('[data-tenure-caption]',panel).textContent=periods.length?`${people.length} ${people.length===1?'employee':'employees'} · ${mode} · ${periods.some(p=>p.state==='current')?'current through '+fmt(today):'as of '+fmt(state.asOf)}`:'No periods selected';
            const available=periodChoices(periodModel,state).filter(row=>row.state!=='future').length,periodStatus=$('[data-tenure-periods-toggle] .cov-period-picker-status',panel);
            if(periodStatus)periodStatus.textContent=' · '+periods.length+' of '+available;
            gapNote.hidden=!missing;
            gapNote.innerHTML=missing?`<strong>${missing} ${missing===1?'employee has':'employees have'} no usable dates</strong><span>${missing===1?'It is':'They are'} left out of the chart, the averages and the retention counts.</span>`+(backfillUrl?` <a href="${escape(backfillUrl)}">Backfill Dates</a>`:''):'';
            const tableRows=collapse(rows),columns=buildColumns(tableRows);
            const total={employee_code:'Total',name:tableRows.length+(tableRows.length===1?' employee':' employees')};
            snapshot={columns,rows:tableRows.length?[...tableRows,total]:tableRows,display:'total'};
            const cell=(row,c)=>escape(row[c.key]??(c.key==='end_date'&&row.status==='Active'?'—':'Not available'));
            $('[data-tenure-table]',panel).innerHTML=tableRows.length?`<table data-ordesk-table-snapshot="${escape(JSON.stringify(snapshot))}"><thead><tr>${columns.map(c=>`<th scope="col">${c.label}</th>`).join('')}</tr></thead><tbody>${tableRows.map(row=>`<tr>${columns.map(c=>`<td data-label="${c.label}">${cell(row,c)}</td>`).join('')}</tr>`).join('')}</tbody><tfoot><tr><th scope="row" colspan="2">Total</th><td colspan="${columns.length-2}">${escape(total.name)}</td></tr></tfoot></table>`:'<p class="empty">No employees match these filters.</p>';
            // Screen list: 5 columns, client-side pages. The full table above stays for Download Report; CSV reads snapshot.
            const listKey=tableRows.map(row=>row.id).join()+'|'+state.sort;if(listKey!==pageKey){pageKey=listKey;page=0;}
            const pages=Math.max(1,Math.ceil(tableRows.length/pageSize));page=Math.min(Math.max(page,0),pages-1);
            const shown=tableRows.slice(page*pageSize,(page+1)*pageSize),longest=Math.max(1,...tableRows.map(row=>row.days||0));
            const unit=state.period==='monthly'?'months':state.period==='quarterly'?'quarters':'years';
            $('[data-tenure-dcaption]',panel).innerHTML=`${tableRows.length} ${tableRows.length===1?'employee':'employees'} · as of ${escape(fmt(state.asOf))}`+(periods.length<available?` <span class="adir-tn-chip">${periods.length} of ${available} ${unit}</span>`:'');
            const initials=name=>escape(String(name||'?').split(/\s+/).filter(Boolean).slice(0,2).map(word=>word[0]).join('').toUpperCase());
            const profileUrl=panel.dataset.profileUrl||'';
            const who=row=>profileUrl?`<a data-profile-open href="${escape(profileUrl+(profileUrl.includes('?')?'&':'?')+'id='+encodeURIComponent(row.id))}" aria-label="View profile: ${escape(row.name)}">${escape(row.name)}</a>`:escape(row.name);
            const pill=row=>{const left=LEFT.includes(row.code);return `<span class="adir-tn-pill ${row.code==='ACTIVE'?'is-active':left?'is-left':'is-other'}">${escape(row.status)}</span>${left&&row.end_date?`<small>Ended ${escape(fmt(row.end_date))}</small>`:''}`;};
            $('[data-tenure-list]',panel).innerHTML=tableRows.length?`<table class="adir-tn-table"><thead><tr><th scope="col">Employee</th><th scope="col">Position</th><th scope="col">Date hired</th><th scope="col">Employment duration</th><th scope="col">Status</th></tr></thead><tbody>${shown.map(row=>`<tr data-tenure-person><td data-label="Employee"><div class="adir-tn-who"><span class="adir-tn-avatar" aria-hidden="true">${initials(row.name)}</span><span><b>${who(row)}</b><small>${escape(row.employee_code||'—')}</small></span></div></td><td data-label="Position"><span class="adir-tn-pos">${escape(row.position)}</span></td><td data-label="Date hired">${row.date_hired?escape(fmt(row.date_hired)):'Not available'}</td><td data-label="Employment duration"><span>${escape(row.duration)}</span>${row.days!==null?`<i class="adir-tn-meter" aria-hidden="true"><i style="width:${Math.max(0,row.days/longest*100).toFixed(1)}%"></i></i>`:''}</td><td data-label="Status">${pill(row)}</td></tr>`).join('')}</tbody></table>`
                +(pages>1?`<div class="adir-tn-pager"><span>${page*pageSize+1}–${Math.min(tableRows.length,(page+1)*pageSize)} of ${tableRows.length}</span><button type="button" class="adir-tc-btn" data-tenure-page="-1"${page?'':' disabled'}>Previous</button><button type="button" class="adir-tc-btn" data-tenure-page="1"${page<pages-1?'':' disabled'}>Next</button></div>`:'')
                :'<div class="adir-tn-empty"><p>No employees match these filters.</p><button type="button" class="btn btn-light" data-tenure-reset-filters>Reset filters</button></div>';
            panel.dataset.tenureSettings=JSON.stringify(periodSettings(periodModel,state));
            if(pendingFocus){const target=panel.querySelector(pendingFocus);pendingFocus='';target?.focus();}
        };
        const syncInputs=()=>$$('[data-tenure-setting]',panel).forEach(input=>{
            const key=input.dataset.tenureSetting;
            input.value=state[key];
            if(input.tagName==='SELECT'&&input.selectedIndex<0){state[key]=defaults[key];input.value=state[key];}
        });
        const commit=focus=>{pendingFocus=focus||'';render();if(date(state.asOf)&&state.asOf<=today)save('tenure',state);};
        panel.addEventListener('click',event=>{
            const plot=event.target.closest('[data-plot-period]');
            if(plot){const spec=JSON.parse(panel.dataset.tenurePlot),period=spec.keys.find(k=>String(k.period)===plot.dataset.plotPeriod),bucket=+plot.dataset.plotSeries;if(period){state.bucket='';cellSelection={bucket,key:{period:period.period},twoTone:false,label:spec.rows.find(r=>r.i===bucket).full+' · '+period.periodLabel};render();$('[data-tenure-list]',panel).focus();}return;}
            const cell=event.target.closest('[data-tenure-cell]');
            if(cell){const spec=JSON.parse(panel.dataset.tenurePlot),bucket=cell.dataset.tenureCell,key=cell.dataset.tenureKey;state.bucket='';cellSelection={bucket:bucket==='all'?'all':+bucket,key:key==='all'?null:spec.keys[+key],twoTone:spec.keys.some(k=>k.type==='Internal'||k.type==='External'),label:(bucket==='all'?'All durations':spec.rows[+bucket].full)+' · '+(key==='all'?'All periods':spec.keys[+key].label)};render();$('[data-tenure-list]',panel).focus();return;}
            if(event.target.closest('[data-tenure-clear-cell]')){cellSelection=null;render();return;}
            // Periods / Filters / How-calculated: real buttons that open inline panels (no overlays).
            const toggle=event.target.closest('[data-tenure-periods-toggle],[data-tenure-filters-toggle],[data-tenure-how-toggle]');
            if(toggle){const box=document.getElementById(toggle.getAttribute('aria-controls'));if(box){box.hidden=!box.hidden;toggle.setAttribute('aria-expanded',String(!box.hidden));}return;}
            const chip=event.target.closest('[data-tenure-chip]');
            if(chip){cellSelection=null;const key=chip.dataset.tenureChip;if(key==='positions'){state.positions=[];syncPositions();}else state[key]=defaults[key];syncInputs();return commit();}
            const pager=event.target.closest('[data-tenure-page]');
            if(pager){page+=Number(pager.dataset.tenurePage);render();$('[data-tenure-list]',panel).focus();return;}
            // Row click opens the Employee Profile drawer through the name link (Ctrl/Cmd-click on the link still opens a tab).
            const person=event.target.closest('tr[data-tenure-person]');
            if(person&&!event.target.closest('a,button')){$('a[data-profile-open]',person)?.click();return;}
            const pickerAction=event.target.closest('[data-pos-action]');
            if(pickerAction){cellSelection=null;state.positions=pickerNext(pickerAction,state.positions,singles,mixes);syncPositions();return commit();}
            const graph=event.target.closest('[data-tg]');
            if(graph){state[graph.dataset.tg]=graph.dataset.tv;options();return commit(`[data-tg="${graph.dataset.tg}"][data-tv="${graph.dataset.tv}"]`);}
            if(event.target.closest('[data-tenure-reset]')){
                ['type','barStyle','axis','labels','display','highlight','sort'].forEach(key=>{state[key]=defaults[key];});state.col={};
                options();return commit();
            }
            if(event.target.closest('[data-tenure-colors-reset]')){state.col={};options();return commit();}
            if(event.target.closest('[data-tenure-done]')){const menu=event.target.closest('details');menu.open=false;$('summary',menu).focus();return;}
            if(event.target.closest('[data-tenure-reset-filters]')){
                cellSelection=null;['status','asOf','year','search','bucket'].forEach(key=>{state[key]=defaults[key];});state.positions=[];
                syncInputs();syncPositions();return commit();
            }
            // Focus goes back to the button or the axis label (never the <rect> with the same data attribute: it is not focusable).
            const bar=event.target.closest('[data-tenure-bucket]');
            if(bar&&!bar.disabled){cellSelection=null;const value=bar.dataset.tenureBucket;state.bucket=state.bucket===value?'':value;return commit(`.adir-bucket-label[data-tenure-bucket="${value}"],text[data-tenure-bucket="${value}"]`);}
            if(event.target.closest('[data-tenure-clear]')){const was=state.bucket;state.bucket='';return commit(was===''?'':`.adir-bucket-label[data-tenure-bucket="${was}"],text[data-tenure-bucket="${was}"]`);}
        });
        let timer;
        panel.addEventListener('input',event=>{
            if(event.target.matches('[data-tcol]')){state.col[event.target.dataset.tcol]=event.target.value;render();return;}
            const key=event.target.dataset.tenureSetting;if(!key)return;
            cellSelection=null;state[key]=event.target.value;clearTimeout(timer);
            timer=setTimeout(()=>{render();if(date(state.asOf)&&state.asOf<=today)save('tenure',state);},key==='search'?300:0);
        });
        panel.addEventListener('change',event=>{
            const input=event.target;
            if(input.matches('[data-pos-box],[data-pos-mix]')){state.positions=pickerNext(input,state.positions,singles,mixes);syncPositions();commit();return;}
            if(input.matches('[data-tenure-pagesize]')){pageSize=[10,25,50].includes(Number(input.value))?Number(input.value):10;page=0;render();return;}
            if(input.matches('[data-tcol]'))save('tenure',state);
            // Chart Type / Bar style: allowlist only; options() re-applies which controls apply to the chosen type.
            if(input.matches('select[data-tsel]')){
                const key=input.dataset.tsel;state[key]=(TENURE_VALID[key]||[]).includes(input.value)?input.value:defaults[key];
                options();commit(`[data-tsel="${key}"]`);
            }
        });
        // The Bar / Line axis labels are keyboard buttons (role=button on an SVG <text>).
        panel.addEventListener('keydown',event=>{
            const label=event.target;
            if((event.key==='Enter'||event.key===' ')&&label.matches?.('[role="button"][data-tenure-bucket],[role="button"][data-plot-period],[role="button"][data-tenure-cell]')){event.preventDefault();label.dispatchEvent(new MouseEvent('click',{bubbles:true}));}
        });
        $('[data-tenure-download]',panel).addEventListener('click',()=>{if(!chosenPeriods(periodModel,state).length)return;csv('Employment_Duration'+pickerFileSuffix(state.positions,singles.length)+'.csv',[...snapshot.columns,{key:'scope',label:'Filters'}],snapshot.rows.map(row=>({...row,scope:$('[data-tenure-summary]',panel).textContent})));});
        const periodMount=$('[data-tenure-periods]',panel);
        mountPeriods(periodMount,periodModel,()=>state,()=>{cellSelection=null;commit();});
        // One control bar: the shared picker's All/Clear + checklist move into an inline panel under the bar (still inside the mount, so its listeners keep working).
        const picker=$('[data-directory-period-picker]',periodMount),strip=document.createElement('div'),periodPanel=document.createElement('div'),periodButton=document.createElement('button');
        strip.className='adir-tenure-strip';periodPanel.className='adir-period-picker adir-tenure-periods-panel';periodPanel.id='adirTenurePeriods';periodPanel.hidden=true;
        periodPanel.append(...[...picker.children].filter(node=>node.tagName!=='SUMMARY'));
        periodButton.type='button';periodButton.className='adir-tc-btn';periodButton.dataset.tenurePeriodsToggle='';periodButton.setAttribute('aria-expanded','false');periodButton.setAttribute('aria-controls',periodPanel.id);
        periodButton.innerHTML='<span class="cov-period-picker-title">Periods</span><span class="cov-period-picker-status"></span>';
        picker.replaceWith(periodButton);strip.append(...periodMount.children,$('[data-tenure-bar-end]',panel));periodMount.append(strip,periodPanel);
        options();syncPositions();render();
        if(migrated)save('tenure',state);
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
            const url=new URL($('[data-ordesk-report-root]')?.dataset.route||'audit_directory.php',location.href);url.search=new URLSearchParams(new FormData(form));url.searchParams.set('page','1');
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
        document.addEventListener('keydown',event=>{
            if(event.key!=='Escape')return;
            $$('[data-cov-options-ui][open]').forEach(options=>{options.open=false;$(':scope > summary',options)?.focus();});
            // V2.713: the Positions picker closes on Escape and hands the focus back to its summary.
            $$('details[data-pos-picker][open],details[data-directory-period-picker][open]').forEach(picker=>{const inside=picker.contains(document.activeElement);picker.open=false;if(inside)$(':scope > summary',picker)?.focus();});
        });
    }
    // V2.713: Active Manpower by Position - Graph Options accordions and the header CSV (same snapshot the chart reads).
    function initPositionCard() {
        const panel=$('[data-directory-position]');if(!panel)return;
        const model=JSON.parse(panel.dataset.positionModel);model.today=panel.dataset.today;
        const scopeText=$('.panel-head .sub',panel)?.textContent||'';
        const defaults={...periodDefaults(),periodYear:model.year,type:'bar',barStyle:'extruded',donutStyle:'tilt',display:'total',sort:'default',highlight:'on',colors:{records:'#8054cc'},posColors:{},categoryColors:{},yearColors:{},quarterColors:{}};
        let legacy={};try{legacy=JSON.parse(window.ORDESKPrefs?.getItem(`ordesk.charges.visual.v519:${account()}:personnel-positions`)||'{}');}catch(_){}
        const loaded=load('positions', {...defaults,...legacy,...periodDefaults()});
        // V2.723: same one-time move from the saved V2.714-V2.722 Horizontal Bar default to the Charges Summary look (3D Bar); a later pick is kept.
        if(!readPref('positions').cardV723){loaded.cardV723=true;if(loaded.type==='horizontal')loaded.type='bar';}
        let state=normalizePeriods(model,loaded),snapshot;
        function normalize() {
            const allowed={type:['bar','horizontal','line','gauge','table'],barStyle:Object.keys(BAR_DEPTHS),donutStyle:['tilt','face','deep','flat'],display:['total','percent','both'],sort:['default','descending','ascending'],highlight:['on','off']};
            Object.entries(allowed).forEach(([key,values])=>{if(!values.includes(state[key]))state[key]=defaults[key];});
            // V2.721: Bar style restored; a V2.720 pref without one fails the allowlist above and becomes Extruded.
            ['colors','posColors','categoryColors','yearColors','quarterColors'].forEach(key=>{if(!state[key]||typeof state[key]!=='object'||Array.isArray(state[key]))state[key]={};});
            normalizePeriods(model,state);
        }
        normalize();
        const body=$('.cov-options-body',panel);if(body)buildOptionSections(body,{open:'Chart'});
        // Current-list links and a current-only empty notice do not describe historical headcounts.
        $('[data-position-links]',panel)?.setAttribute('hidden','');$('.directory-position-links',panel)?.setAttribute('hidden','');
        $$(':scope > p.empty',panel).forEach(note=>note.hidden=true);
        const colorHost=$('[data-position-colors]',panel),periodColorHost=$('[data-position-period-color]',panel),colorNames=positionSingles(model);
        // One picker per position (data-pcol = the position's index in the fixed model order, which is also the series index in the spec).
        colorHost.insertAdjacentHTML('beforeend',colorNames.map((name,i)=>`<label><input type="color" data-pcol="${i}" value="${hex(state.posColors[name],SERIES_TONES[i%SERIES_TONES.length])}" aria-label="${escape(name)} color">${escape(name)}</label>`).join(''));
        function render() {
            const periods=chosenPeriods(model,state),names=positionSingles(model),data=positionData(model);
            const keys=periods.map(period=>({key:period.id,period:period.id,label:period.full,asOf:period.asOf,color:hex(state.period==='quarterly'?state.quarterColors[period.id]:state.yearColors[period.id],hex(state.colors.records,'#8054cc'))}));
            const totals=Object.fromEntries(periods.map(period=>[period.id,names.reduce((sum,name)=>sum+(chosenPeriods(data[name],state).find(row=>row.id===period.id)?.headcount?.ACTIVE||0),0)]));
            let rows=names.map((name,i)=>({i,full:name,n:0,v:Object.fromEntries(periods.map(period=>{
                const n=chosenPeriods(data[name],state).find(row=>row.id===period.id)?.headcount?.ACTIVE||0,p=totals[period.id]?n/totals[period.id]*100:0;
                const text=state.display==='percent'?p.toFixed(1)+'%':state.display==='both'?n+' · '+p.toFixed(1)+'%':String(n);
                return [period.id,{n,share:p,plot:n,text,lines:n?[text]:[]}];
            }))}));
            rows.forEach(row=>row.n=keys.reduce((sum,key)=>sum+row.v[key.key].n,0));
            if(state.sort!=='default')rows.sort((a,b)=>(state.sort==='ascending'?a.n-b.n:b.n-a.n)||a.i-b.i);
            // V2.724: Bar / Line series = positions; each keeps its picked colour (state.posColors by name) or a fixed default tone, in the legend, the bars and the report.
            const seriesColors=Object.fromEntries(rows.map(row=>[row.i,hex(state.posColors[row.full],SERIES_TONES[row.i%SERIES_TONES.length])]));
            // V2.752: Total column = distinct persons active in any selected period (a person counts once); period columns stay snapshots.
            const people=positions=>new Set(periods.flatMap(period=>historyDetails(period,'ACTIVE','headcount',positions).map(r=>r.employee_code))).size;
            rows.forEach(row=>row.distinct=people([row.full]));
            const spec={title:'Position',type:state.type,barStyle:state.barStyle,donutStyle:state.donutStyle,keys,rows,seriesColors,distinctTotal:people(rows.map(r=>r.full))};
            const table=comparisonTable(spec,state.display,state.highlight,'position'),host=$('[data-position-chart]',panel);
            host.replaceChildren();
            if(!periods.length)host.innerHTML='<p class="cov-empty">No periods selected.</p>';
            else if(!rows.length||!rows.some(row=>row.n>0))host.innerHTML='<p class="cov-empty">No active employees for the selected periods.</p>'+table.html;
            else if(state.type==='table')host.innerHTML=table.html;
            else {
                host.innerHTML=comparisonLegend(spec);
                if(state.type==='horizontal')host.insertAdjacentHTML('beforeend',comparisonRows(spec));
                else if(state.type==='gauge')drawPositionGauges(host,spec);
                else drawTenurePlot(host,spec,{interactive:true});
                const values=document.createElement('details');values.className='cov-period-values';
                values.innerHTML='<summary><strong>Period values</strong></summary><div class="cov-values-body">'+table.html+'</div>';host.append(values);
            }
            if(state.type==='horizontal')$$('.cov-row',host).forEach((node,i)=>$$('.cov-track',node).forEach((track,j)=>{const row=spec.rows[i],key=spec.keys[j];if(row?.v[key.key]?.n>0){track.dataset.plotPeriod=key.period;track.dataset.plotSeries=row.i;track.setAttribute('role','button');track.setAttribute('tabindex','0');}}));
            $('[data-cov-type]',panel).value=state.type;$('[data-cov-donut-style]',panel).value=state.donutStyle;
            const barSelect=$('[data-cov-bar-style]',panel),barHost=$('[data-cov-bar-style-host]',panel);
            if(barSelect)barSelect.value=state.barStyle;if(barHost)barHost.hidden=state.type!=='bar';
            $('[data-cov-donut-style-host]',panel).hidden=state.type!=='gauge';
            colorHost.hidden=!['bar','line'].includes(state.type);periodColorHost.hidden=['bar','line'].includes(state.type)||state.type==='table';
            $$('[data-pcol]',panel).forEach(input=>{input.value=seriesColors[input.dataset.pcol]||input.value;});$('[data-cov-hi-controls]',panel).hidden=state.type!=='table';
            [['[data-charges-display]','chargesDisplay','display'],['[data-cov-sort]','covSort','sort'],['[data-cov-hi-btn]','covHiBtn','highlight']].forEach(([selector,attr,key])=>$$ (selector,panel).forEach(button=>button.setAttribute('aria-pressed',String(button.dataset[attr]===state[key]))));
            $('[data-charges-color="records"]',panel).value=hex(state.colors.records,'#8054cc');
            panel.dataset.positionPlot=JSON.stringify(spec);panel.dataset.covType=state.type;
            snapshot={rows:rows.map(row=>({label:row.full,employees:row.distinct})),settings:periodSettings(model,state),table:table.snapshot};
            panel.dataset.personnelSnapshot=JSON.stringify(snapshot);
            $('.panel-head .sub',panel).textContent=scopeText+' · '+periodCaption(model,state);
            $('[data-position-download]',panel).disabled=!periods.length;
        }
        const changed=()=>{normalize();syncPeriods();save('positions',state);render();};
        panel.addEventListener('click',event=>{const hit=event.target.closest('[data-position-cell]');if(!hit)return;const spec=JSON.parse(panel.dataset.positionPlot),row=hit.dataset.positionCell==='all'?null:spec.rows[+hit.dataset.positionCell],periods=chosenPeriods(model,state),selected=hit.dataset.positionKey==='all'?periods:[periods[+hit.dataset.positionKey]].filter(Boolean),positions=row?[row.full]:spec.rows.map(r=>r.full),expected=selected.reduce((sum,period)=>sum+(row?row.v[period.id]?.n||0:spec.rows.reduce((n,r)=>n+(r.v[period.id]?.n||0),0)),0);if(expected)showHistoryDetails(selected,'ACTIVE','headcount',positions,expected,(row?row.full:'All Positions')+' - '+(selected.length===1?selected[0].full:'Selected periods'));});
        panel.addEventListener('click',event=>{const hit=event.target.closest('[data-plot-period]');if(!hit)return;const spec=JSON.parse(panel.dataset.positionPlot),row=spec.rows.find(r=>String(r.i)===hit.dataset.plotSeries),period=chosenPeriods(model,state).find(r=>r.id===hit.dataset.plotPeriod);if(row&&period){const n=row.v[period.id]?.n||0;if(n)showHistoryDetails(period,'ACTIVE','headcount',[row.full],n,period.full+' · '+row.full);}});
        panel.addEventListener('keydown',e=>{if((e.key==='Enter'||e.key===' ')&&e.target.matches('[data-plot-period]')){e.preventDefault();e.target.dispatchEvent(new MouseEvent('click',{bubbles:true}));}});
        const syncPeriods=mountPeriods($('[data-position-periods]',panel),model,()=>state,changed);
        panel.addEventListener('click',event=>{
            for(const [selector,attr,key] of [['[data-charges-display]','chargesDisplay','display'],['[data-cov-sort]','covSort','sort'],['[data-cov-hi-btn]','covHiBtn','highlight']]){const button=event.target.closest(selector);if(button){state[key]=button.dataset[attr];return changed();}}
            if(event.target.closest('[data-charges-reset-colors]')){state.colors={...defaults.colors};state.posColors={};state.categoryColors={};state.yearColors={};state.quarterColors={};return changed();}
            if(event.target.closest('[data-cov-reset]')){state={...copy(defaults),cardV723:true,period:state.period,periodYear:state.periodYear,selectedPeriods:copy(state.selectedPeriods)};return changed();}
        });
        panel.addEventListener('change',event=>{const input=event.target;for(const [selector,key] of [['[data-cov-type]','type'],['[data-cov-bar-style]','barStyle'],['[data-cov-donut-style]','donutStyle']])if(input.matches(selector)){state[key]=input.value;changed();return;}if(input.matches('[data-charges-color]')){state.colors.records=input.value;changed();}if(input.matches('[data-pcol]')){state.posColors[colorNames[+input.dataset.pcol]]=input.value;changed();}});
        panel.addEventListener('input',event=>{if(event.target.matches('[data-charges-color]')){state.colors.records=event.target.value;render();}else if(event.target.matches('[data-pcol]')){state.posColors[colorNames[+event.target.dataset.pcol]]=event.target.value;render();}});
        $('[data-position-download]',panel)?.addEventListener('click',()=>{
            csv('Active_Manpower_by_Position.csv',snapshot.table.columns,snapshot.table.rows);
        });
        render();save('positions',state);
    }
    function drawPositionGauges(host,spec) {
        const styles={tilt:{ry:62,depth:9},face:{ry:80,depth:9},deep:{ry:62,depth:15,floor:true},flat:{ry:80,depth:0}},style=styles[spec.donutStyle]||styles.flat;
        const grid=document.createElement('div');grid.className='cov-gauges';
        spec.rows.forEach(row=>{
            const group=document.createElement('div');group.className='cov-gauge-group';group.innerHTML='<h3 class="cov-name">'+escape(row.full)+'</h3>';
            spec.keys.forEach((key,index)=>{
                const cell=row.v[key.key];
                if(index){group.insertAdjacentHTML('beforeend',`<div class="cov-gauge-year"><div class="cov-gauge-year-head"><b>${escape(key.label)}</b><span>${cell.share.toFixed(1)}%</span></div><span class="cov-track"><i class="cov-fill" style="width:${Math.min(100,cell.share)}%;background:${key.color}"></i></span><b class="cov-gauge-year-value">${escape(cell.text)}</b></div>`);return;}
                group.insertAdjacentHTML('beforeend','<span class="cov-gauge-period">'+escape(key.label)+'</span>');
                const svg=svn('svg',{viewBox:'0 0 200 '+(style.floor?134:110+style.depth),role:'img','aria-label':row.full+' · '+key.label+': '+cell.text}),d='M 20 95 A 80 '+style.ry+' 0 0 1 180 95';
                if(style.floor)svg.append(svn('ellipse',{cx:100,cy:119,rx:92,ry:8,fill:'#000',opacity:.11}));
                for(let depth=style.depth;depth>=0;depth-=3){svg.append(svn('path',{d,fill:'none',stroke:depth?'#cdd8e6':'#e6edf5','stroke-width':22,transform:'translate(0 '+depth+')'}));svg.append(svn('path',{d,fill:'none',stroke:depth?shadeHex(key.color,-.3):key.color,'stroke-width':22,pathLength:100,'stroke-dasharray':Math.min(100,cell.share)+' 100',transform:'translate(0 '+depth+')'}));}
                const value=svn('text',{x:100,y:84,'text-anchor':'middle',fill:'#244a95','font-size':23,'font-weight':700});value.textContent=cell.share.toFixed(1)+'%';svg.append(value);group.append(svg);group.insertAdjacentHTML('beforeend','<strong class="cov-gauge-value">'+escape(cell.text)+'</strong>');
            });grid.append(group);
        });host.append(grid);
    }
    // Visual continuations read an immutable drawing spec; no card initialization or preference writes.
    function comparisonReport(card) {
        const selector='[data-directory-tenure],[data-directory-position]';
        const panel=card.matches?.(selector)?card:card.querySelector?.(selector);
        if(!panel)return null;
        const tenure=panel.matches('[data-directory-tenure]');
        const spec=JSON.parse((tenure?panel.dataset.tenurePlot:panel.dataset.positionPlot)||'null');
        if(!spec||!Array.isArray(spec.keys)||!Array.isArray(spec.rows))return null;
        const state=JSON.parse(tenure?panel.dataset.tenureSettings||'{}':panel.dataset.personnelSnapshot||'{}');
        return {panel,tenure,spec,state:tenure?state:state.settings||{}};
    }
    function reportDomain(card) {
        const report=comparisonReport(card);
        return report?{periods:[...new Set(report.spec.keys.map(key=>String(key.period??key.key)))],rows:report.spec.rows.map(row=>row.i)}:null;
    }
    function reportSlice(card,periodIDs,rowIDs=null) {
        const report=comparisonReport(card);if(!report)return card;
        const {panel,tenure,state}=report,original=report.spec,spec=copy(original);
        const periods=new Set(periodIDs.map(String)),groups=rowIDs===null?null:new Set(rowIDs);
        spec.keys=spec.keys.filter(key=>periods.has(String(key.period??key.key)));
        spec.rows=spec.rows.filter(row=>!groups||groups.has(row.i));
        spec.reportSlice=true;
        spec.scopeTotal=original.scopeTotal??original.rows.reduce((sum,row)=>sum+row.n,0);
        spec.scopeMax=original.scopeMax??Math.max(0,...original.rows.map(row=>row.n));
        spec.scaleHigh=original.scaleHigh??Math.max(0,...original.rows.flatMap(row=>original.keys.map(key=>row.v[key.key].plot)));
        spec.plotMax=original.plotMax??Math.max(1,spec.scaleHigh);
        spec.rows.forEach(row=>{row.scopeN=row.scopeN??row.n;row.n=spec.keys.reduce((sum,key)=>sum+row.v[key.key].n,0);row.v=Object.fromEntries(spec.keys.map(key=>[key.key,row.v[key.key]]));});
        const table=comparisonTable(spec,state.display,state.highlight);
        const host=$(tenure?'[data-tenure-chart]':'[data-position-chart]',panel);
        host.replaceChildren();
        if(spec.type==='table')host.innerHTML=table.html;
        else{
            host.innerHTML=comparisonLegend(spec);
            if(spec.type==='horizontal')host.insertAdjacentHTML('beforeend',comparisonRows(spec,tenure));
            else if(spec.type==='gauge')drawPositionGauges(host,spec);
            else drawTenurePlot(host,spec);
        }
        if(tenure){
            panel.dataset.tenurePlot=JSON.stringify(spec);
            const values=$('[data-tenure-values]',panel);if(values)values.innerHTML=spec.type==='table'?'':'<div class="cov-export-values">'+table.html+'</div>';
            const details=$('.adir-tenure-details',panel),detailTable=$('[data-tenure-table] table',panel);
            if(detailTable){
                const snapshot=JSON.parse(detailTable.dataset.ordeskTableSnapshot||'{}'),source=Array.isArray(snapshot.rows)?snapshot.rows:[];
                const keep=row=>row?.id!==undefined&&(row.period_ids||[row.period_id]).some(id=>periods.has(String(id)))&&(!groups||(row.bucket===null?groups.has(original.rows[0]?.i):groups.has(row.bucket)));
                const rows=source.filter(keep),fullCount=source.filter(row=>row.id!==undefined).length;
                [...detailTable.querySelectorAll('tbody tr')].forEach((row,index)=>{if(!keep(source[index]))row.remove();});
                snapshot.rows=rows;detailTable.dataset.ordeskTableSnapshot=JSON.stringify(snapshot);
                const footer=detailTable.tFoot?.rows[0];
                if(footer){footer.cells[0].textContent='Slice subtotal';footer.cells[footer.cells.length-1].textContent=rows.length+(rows.length===1?' employee':' employees')+'; full checked scope: '+fullCount;}
                if(!rows.length)details?.remove();
            }
        }else{
            panel.dataset.positionPlot=JSON.stringify(spec);
            if(spec.type!=='table')host.insertAdjacentHTML('beforeend','<div class="cov-export-values">'+table.html+'</div>');
        }
        const caption=$('.report-card-settings',panel)||$('.report-card-settings',card);
        const labels=[...new Map(spec.keys.map(key=>[String(key.period??key.key),key.type?key.label.slice(0,-(' · '+key.type).length):key.label])).values()];
        if(caption)caption.textContent+=' · Period slice: '+labels.join(', ')+(groups?' · Groups: '+spec.rows.length+' of '+original.rows.length:'')+' · Table totals retain the full checked scope';
        return card;
    }
    // V2.714: Employment Duration Bar / Line. The spec saved by the screen is redrawn at report size (20px text) inside the padded chart box.
    // The report CSS puts the chart and the Period values side by side when the card is a grid; the plot starts at 160 and grows to the height of the values table
    // (and then into any free room left on the stage, max 420), so nothing overflows. If the stage frame forces a flex column, only the free room is used.
    function fitTenure(card) {
        const panel=card.matches?.('[data-directory-tenure]')?card:card.querySelector('[data-directory-tenure]');
        const section=panel?.querySelector('.cov-plot-section');if(!section)return;
        let spec;try{spec=JSON.parse(panel.dataset.tenurePlot||'null');}catch(_){spec=null;}
        if(!spec||!['bar','line'].includes(spec.type))return;
        const host=section.parentElement,css=getComputedStyle(host),width=Math.floor(host.getBoundingClientRect().width-parseFloat(css.paddingLeft||0)-parseFloat(css.paddingRight||0));
        if(width<200)return;
        const draw=height=>{const fresh=document.createElement('div');drawTenurePlot(fresh,spec,{report:true,width,font:20,labelFont:20,plotHeight:height});return fresh.firstElementChild;};
        const base=160;
        const current=draw(base);section.replaceWith(current);
        const frame=getComputedStyle(card),floor=card.getBoundingClientRect().bottom-parseFloat(frame.paddingBottom||0)-parseFloat(frame.borderBottomWidth||0);
        const used=Math.max(0,...[...card.querySelectorAll('*')].filter(node=>node.getClientRects().length&&!node.closest('[hidden]')).map(node=>node.getBoundingClientRect().bottom));
        const slack=Math.floor(floor-used-12);
        // The side-by-side values table sets the row height: the plot may grow to it for free, anything beyond that must fit in the slack.
        // Only when the card really is a grid: the shared stage frame can force display:flex inline, and then the values sit below the chart, not beside it.
        const values=panel.querySelector('[data-tenure-values]'),sideBySide=frame.display==='grid',need=sideBySide&&values&&values.getClientRects().length?Math.floor(values.getBoundingClientRect().height-host.getBoundingClientRect().height):0;
        const grow=Math.max(0,need)+Math.max(0,slack-24);
        if(grow>8)current.replaceWith(draw(Math.min(420,base+grow)));
    }
    // Pure data contract is exposed for scoped regression checks and the installed report adapter.
    // The status chart is a Charges .cov-plot-section, so the shared report stage fits it without a Directory step.
    // Download Report: the copied status card redraws its plot with the same kit at the stage's real size and minimum font.
    window.ORDESKAuditDirectory={service,niceScale,reportDomain,reportSlice,drawBar,BAR_STYLES,barStyleOf,mountPeriods,periodDefaults,normalizePeriods,chosenPeriods,periodCaption,fitReport(card) {
        if(card.matches?.('[data-directory-tenure]')||card.querySelector?.('[data-directory-tenure]')){fitTenure(card);return;}
        const position=card.matches?.('[data-directory-position]')?card:card.querySelector?.('[data-directory-position]');
        if(position){
            const section=position.querySelector('.cov-plot-section');if(!section)return;
            const spec=JSON.parse(position.dataset.positionPlot||'null');if(!spec||!['bar','line'].includes(spec.type))return;
            const width=Math.floor(section.parentElement.getBoundingClientRect().width);if(width<200)return;
            const fresh=document.createElement('div');drawTenurePlot(fresh,spec,{report:true,width,font:20,labelFont:20,plotHeight:300});section.replaceWith(fresh.firstElementChild);return;
        }
        const panel=card.matches?.('[data-directory-status]')?card:card.querySelector('[data-directory-status]');
        const section=panel?.querySelector('.cov-plot-section');if(!section)return;
        const model=JSON.parse(panel.dataset.statusModel),state=normalizeStatus(model,JSON.parse(panel.dataset.statusSettings||'{}'));
        if(!['bar','line'].includes(state.type))return;
        const kit=statusKit(model,()=>state),rows=kit.periodRows(),host=section.parentElement,width=Math.floor(host.getBoundingClientRect().width);
        if(width<200)return;
        // Use the height the grid row really offers (the period values table sets it), never more than the stage.
        const legend=host.querySelector('.cov-legend'),room=host.getBoundingClientRect().height-(legend?legend.getBoundingClientRect().height+12:0)-20*3.5-20*2.2-56-kit.axisPad(rows,20,width);
        const fresh=document.createElement('div');
        kit.drawPlot(fresh,rows,kit.calc(rows),{report:true,width,font:20,labelFont:20,plotHeight:Math.round(Math.max(300,Math.min(620,room)))});
        section.replaceWith(fresh.firstElementChild);
    }};
    initKpis();const status=$('[data-directory-status]');if(status)initStatus(status);
    const tenure=$('[data-directory-tenure]');if(tenure)initTenure(tenure);
    initDirectory();initOptions();initPositionCard();
})();
