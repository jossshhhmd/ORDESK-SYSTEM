/* patch-v2.751: per-document expiry and category-first Bulk Entry integration. */
'use strict';
(() => {
 const $=s=>document.querySelector(s),esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const mode=document.body.dataset.brMode,currentYear=new Date().getFullYear(),pageSize=10;
 let data=null,busy=false,page=1,selection={branch:'',type:'',year:String(currentYear)},linkedSourceKey='',drafts=new Map(),chartTypes={types:'table'},showValues=true;
 const branch=key=>data.branches.find(b=>b.key===key),template=key=>data.templates.find(t=>t.key===key),record=key=>data.records.find(r=>r.key===key);
 const periodRank=p=>({current:0,upcoming:1,past:2,reference:3}[p]??4);
 const possibleSources=()=>data.records.filter(r=>r.branchKey===selection.branch&&r.typeKey===selection.type).sort((a,b)=>periodRank(a.period)-periodRank(b.period)||(Number(b.year||0)-Number(a.year||0)));
 const sourceRecord=()=>{
  const sources=possibleSources();
  return sources.find(r=>r.key===linkedSourceKey)||sources[0]||null;
 };
 const branchPermits=key=>{const seen=new Set();return data.records.filter(r=>r.branchKey===key&&visibleTemplates().some(t=>t.key===r.typeKey)).sort((a,b)=>periodRank(a.period)-periodRank(b.period)||(Number(b.year||0)-Number(a.year||0))).filter(r=>{if(seen.has(r.typeKey))return false;seen.add(r.typeKey);return true;}).map(r=>r.typeKey);};
 const firstBranchPermit=key=>branchPermits(key)[0]||visibleTemplates()[0]?.key||'';
 const message=(text,error=false)=>{$('#brMessage').textContent=text;$('#brMessage').classList.toggle('br-error',error);};
 const option=(value,label)=>'<option value="'+esc(value)+'">'+esc(label)+'</option>';
 const branchLabel=b=>b.code.trim()+' — '+(b.name||b.code);
 const size=n=>n>=1048576?(n/1048576).toFixed(1)+' MB':Math.max(1,Math.round(n/1024))+' KB';
 const profile=b=>b;
 const companyKey=b=>(String(b?.companyName??'').trim()||'__UNASSIGNED__');
 const visibleTemplates=()=>data.templates.filter(t=>t.name.trim().toLowerCase()!=='permit details pdf');
 const rulesText=()=>data.uploadRules.extensions.map(e=>e.toUpperCase()).join(', ')+' · Maximum '+data.uploadRules.maxLabel+' per file.';
 async function api(url,options={}){
  const response=await fetch(url,{credentials:'same-origin',cache:'no-store',...options});if(response.redirected){location.href='login.php';throw Error('Please sign in again.');}
  const text=await response.text();let result;try{result=JSON.parse(text);}catch(_){throw Error(response.status===403?'Security check failed. Refresh and sign in again.':'Unable to complete the request.');}
  if(!response.ok||result.ok===false)throw Error(result.message||'Unable to complete the request.');return result;
 }
 async function refresh(announce=false){
  try{data=await api('permit_files.php?data=1');$('#brSetup').hidden=data.schemaReady;render();if(announce)message('Records and Overview counts refreshed.');else message('');return true;}catch(e){message(e.message,true);return false;}
 }
 function filterState(){
  const f=Object.fromEntries(['Area','Branch','Type','Year'].map(k=>[k.toLowerCase(),$('#brFilter'+k)?.value||'']));
  f.company=$('#brFilterCompany')?.value||'';f.status=selectedStatus;f.filesOnly=statusFilesOnly;
  const selected=branch(f.branch);if(selected)f.company=companyKey(selected);
  return f;
 }
 function renderFilters(){
  if(mode==='add'||mode==='bulk')return;
  const f=filterState(),areas=[...new Set(data.branches.map(b=>b.area))].sort();
  $('#brFilterArea').innerHTML=option('',mode==='files'?'All areas':'All areas')+areas.map(a=>option(a,a==='__UNASSIGNED_AREA__'?'Unassigned area':a)).join('');
  $('#brFilterArea').value=areas.includes(f.area)?f.area:'';
  const companies=[...new Set(data.branches.map(companyKey))].sort((a,b)=>a.localeCompare(b));
  $('#brFilterCompany').innerHTML=option('',mode==='files'?'Choose a legal company':'All legal companies')+companies.map(c=>option(c,c==='__UNASSIGNED__'?'Unassigned company':c)).join('');
  $('#brFilterCompany').value=companies.includes(f.company)?f.company:'';
  const candidates=data.branches;
  $('#brFilterBranch').innerHTML=option('',mode==='files'?'All branches (optional)':'All branches')+candidates.map(b=>option(b.key,branchLabel(b))).join('');
  if(candidates.some(b=>b.key===f.branch))$('#brFilterBranch').value=f.branch;
  const selected=branch($('#brFilterBranch').value);
  if(selected){$('#brFilterCompany').value=companyKey(selected);$('#brFilterArea').value=selected.area;}
  $('#brFilterCompany').disabled=!!selected;$('#brFilterArea').disabled=!!selected;
  if(mode==='files'){
   const scope=filterState();
   const records=data.records.filter(r=>{const b=branch(r.branchKey);return b&&(!scope.area||b.area===scope.area)&&(!scope.company||companyKey(b)===scope.company)&&(!scope.branch||b.key===scope.branch);});
   const years=[...new Set(records.map(r=>r.year?String(r.year):'unknown'))].sort((a,b)=>a==='unknown'?1:b==='unknown'?-1:Number(b)-Number(a));
   const chosen=years.includes(f.year)?f.year:'';
   const available=visibleTemplates().filter(t=>records.some(r=>r.typeKey===t.key));
   const activeType=available.some(t=>t.key===f.type)?f.type:'';
   $('#brFilterType').value=activeType;
   $('#brFileTypes').hidden=false;
   $('#brFileTypes').innerHTML='<div class="br-chart-head"><h3>Select a permit or document type</h3><p class="br-muted-note">One permit at a time. Selected card is highlighted.</p></div><div class="pf-permit-grid">'+(available.map(t=>{const matches=records.filter(r=>r.typeKey===t.key&&(!chosen||(chosen==='unknown'?!r.year:String(r.year)===chosen))),files=matches.reduce((n,r)=>n+r.attachments.length,0);return '<button type="button" class="pf-title-card" data-br-file-type="'+esc(t.key)+'" aria-pressed="'+(activeType===t.key)+'"><span><strong>'+esc(t.name)+'</strong><small>'+matches.length+' records · '+files+' files</small></span><span class="pf-card-check" aria-hidden="true">'+(activeType===t.key?'✓':'›')+'</span></button>';}).join('')||'<p class="pf-empty">No permit types for this selection.</p>')+'</div>';
   $('#brFilterYear').value=chosen;$('#brFileYears').hidden=!(scope.company||scope.branch);
   $('#brFileYears').innerHTML='<h3>Available years</h3><div class="br-year-buttons">'+[['','All years'],...years.map(y=>[y,y==='unknown'?'Year not set':y])].map(([value,label])=>'<button type="button" class="pf-btn small" data-br-year="'+esc(value)+'" aria-pressed="'+(chosen===value)+'">'+esc(label)+'</button>').join('')+'</div>';return;
  }
  $('#brFilterType').innerHTML=option('','All document types')+visibleTemplates().map(t=>option(t.key,t.name)).join('');
  $('#brFilterYear').innerHTML=option('','All years')+option('unknown','Year not set')+[...new Set(data.records.map(r=>r.year).filter(Boolean))].sort((a,b)=>b-a).map(y=>option(y,y)).join('');
  for(const key of ['type','year']){const el=$('#brFilter'+key[0].toUpperCase()+key.slice(1));if([...el.options].some(o=>o.value===f[key]))el.value=f[key];}
 }
 function filtered(){const f=filterState();return data.records.filter(r=>{const b=branch(r.branchKey);return b&&(!f.area||b.area===f.area)&&(!f.branch||b.key===f.branch)&&(!f.company||companyKey(b)===f.company)&&(!f.type||r.typeKey===f.type)&&(!f.status||(f.status==='No file/document'?r.attachments.length===0:(r.attachments.length?r.attachments.some(a=>documentStatusMatches(r,a,f.status)):(!f.filesOnly&&statusOf(r)===f.status))))&&(!f.filesOnly||f.status==='No file/document'||r.attachments.length>0)&&(!f.year||(f.year==='unknown'?!r.year:String(r.year)===f.year));});}
 function fieldHTML(label,value){
  return '<div><dt>'+esc(label)+'</dt><dd>'+esc(value===null||value===undefined||value===''?'—':value)+'</dd></div>';
 }
 function permitDetailsHTML(r,t){
  // The uploaded permit checklist defines these labels. Legacy schema names
  // (including the old/current AREA (SQM) override) remain stored unchanged.
  const pdfFields=data.pdfChecklist?.[t.key]||[];
  const pdfLabels=new Map(pdfFields.map(f=>[f.key,f.label]));
  const b=branch(r.branchKey),snapshot=r.branchSnapshot||b?.checklist||{};
  const normalize=v=>String(v??'').trim().replace(/\s+/g,' ').toUpperCase();
  const map=new Map(),add=(f,value)=>{
   const label=String(pdfLabels.get(f.key)||f.label||f.key),key=normalize(label);
   const v=String(value??'').trim();
   // Historical branch-only area aliases are already represented by the branch
   // snapshot. Show the permit AREA (SQM) only when its value differs.
   if(['AREA (SQM) OLD','AREA (SQM) CURRENT'].includes(key))return;
   if(key==='AREA (SQM)'&&normalize(v)===normalize(snapshot.currentSqm))return;
   if(key==='COMPANY NAME'&&(!v||normalize(v)===normalize(b?.companyName)))return;
   if(key==='ADDRESS'&&(!v||normalize(v)===normalize(b?.address)))return;
   if(f.shared&&!['COMPANY NAME','ADDRESS'].includes(key))return;
   const entry=map.get(key)||{label,value:''};
   if(!entry.value&&v)entry.value=v;
   map.set(key,entry);
  };
  for(const f of (r.template||t.fields))add(f,r.fields[f.key]);
  if(r.latestReference)for(const f of r.latestReference.template)add(f,r.latestReference.fields[f.key]);
  return [...map.values()].map(e=>fieldHTML(e.label,e.value)).join('');
 }
 function branchHTML(b,r){
  const d=r?.branchSnapshot||b.checklist||{};
  const ownArea=label=>{const field=(r?.template||[]).find(f=>String(f.label).trim().toUpperCase()===label);return field?String(r.fields?.[field.key]??'').trim():'';};
  const oldSqm=r?.branchSnapshot?d.oldSqm:(ownArea('AREA (SQM) OLD')||d.oldSqm);
  const currentSqm=r?.branchSnapshot?d.currentSqm:(ownArea('AREA (SQM) CURRENT')||d.currentSqm||ownArea('AREA (SQM)'));
  return fieldHTML('Area',b.area==='__UNASSIGNED_AREA__'?'Unassigned area':b.area)+fieldHTML('Branch name',b.name)+fieldHTML('Company name',b.companyName)+fieldHTML('Address',b.address)+fieldHTML('Old branch type',d.oldType)+fieldHTML('Old area (sqm)',oldSqm)+fieldHTML('Current branch type',d.currentType)+fieldHTML('Current area (sqm)',currentSqm)+(d.oldNotes?fieldHTML('Other old details',d.oldNotes):'')+(d.currentNotes?fieldHTML('Other current details',d.currentNotes):'');
 }
 function documentExpiryInfo(r,a){if(a.superseded)return {status:'Superseded',expiry:a.expiresOn||null,days:null};if(a.expiryExplicit)return expiryInfo({template:[{key:'expiry',label:'EXPIRATION DATE'}],fields:{expiry:a.expiresOn||''}});return expiryInfo(r);}
 function documentStatusMatches(r,a,status){if(a.superseded)return false;const s=documentExpiryInfo(r,a).status;return status==='Active'?['Valid','Expiring soon'].includes(s):s===status;}
 function documentStatusBadge(r,a){const info=documentExpiryInfo(r,a),style=info.status==='Expired'?'expired':info.status==='Expiring soon'?'soon':info.status==='Valid'?'valid':'unknown';return '<span class="br-status br-status-'+style+'" '+(info.status!=='Superseded'?'data-br-status="'+esc(info.status)+'" data-br-file-status="1" role="button" tabindex="0"':'')+'>'+esc(info.status)+'</span>'+(info.expiry?'<p class="br-muted-note">Expiration: '+esc(reminderDate(info.expiry))+'</p>':'')+(info.status==='Expiring soon'?'<p class="br-expiry-note">Reminder: expires in '+info.days+' days.</p>':'');}
 function openDocumentDate(key,id){if(busy||!data.canManage)return;const r=record(key),a=r?.attachments.find(a=>a.id===id);if(!a)return;let dialog=$('#brDocumentDate');if(!dialog){dialog=document.createElement('dialog');dialog.id='brDocumentDate';dialog.className='pf-upload-dialog';dialog.setAttribute('aria-labelledby','brDocumentDateTitle');document.body.append(dialog);dialog.addEventListener('cancel',e=>{if(busy)e.preventDefault();});}const info=documentExpiryInfo(r,a);dialog.innerHTML='<div class="pf-dialog-head"><h2 id="brDocumentDateTitle">Document Expiration Date</h2><button type="button" class="pf-btn" data-br-close="brDocumentDate">Close</button></div><p>'+esc(a.originalFilename||a.title)+'</p><form id="brDocumentDateForm"><input type="hidden" name="record_key" value="'+esc(key)+'"><input type="hidden" name="attachment_id" value="'+esc(id)+'"><input type="hidden" name="document_version" value="'+esc(a.documentVersion||0)+'"><label>Expiration Date<input name="expires_on" type="date" value="'+esc(info.expiry||'')+'"></label><p class="pf-muted">Leave blank if no expiration date applies. This changes only this file, not the permit record or other documents.</p><p class="br-form-error" role="alert"></p><button type="submit" class="pf-btn primary">Save Expiration Date</button></form>';dialog.showModal();}
 document.addEventListener('click',e=>{const edit=e.target.closest('[data-br-document-date]');if(edit)openDocumentDate(edit.dataset.brRecordKey,edit.dataset.brDocumentDate);});
 document.addEventListener('submit',async e=>{const form=e.target;if(form.id!=='brDocumentDateForm')return;e.preventDefault();if(busy||!data.canManage)return;const body=new FormData(form);body.set('action','save_document_expiry');body.set('csrf_token',data.csrfToken);busy=true;form.querySelector('[type=submit]').disabled=true;try{await api('permit_files.php',{method:'POST',body});$('#brDocumentDate').close();await saved();message('Document expiration date updated.');}catch(error){form.querySelector('.br-form-error').textContent=error.message;}finally{busy=false;form.querySelector('[type=submit]').disabled=false;}});

 function attachmentHTML(a,r){
  const view='<button class="pf-btn small" type="button" data-br-view="'+esc(a.id)+'">View</button>';
  const preview=r?documentStatusBadge(r,a):'';
  return '<article class="br-file"><div class="br-file-top"><span class="pf-format">'+esc(a.format)+'</span><div><h4>'+esc(a.title)+'</h4><p>'+esc(a.format)+' · '+esc(size(a.size))+'</p>'+(a.description?'<p>'+esc(a.description)+'</p>':'')+(a.legacy?'<p>Existing attachment · year not set</p>':'')+'</div></div><div class="pf-actions">'+view+'<a class="pf-btn small" href="'+esc(a.downloadUrl)+'">Download</a>'+(r&&data.canManage?'<button type="button" class="pf-btn small" data-br-document-date="'+esc(a.id)+'" data-br-record-key="'+esc(r.key)+'">Edit Expiration</button><button type="button" class="pf-btn small" data-br-delete-document="'+esc(a.id)+'" data-br-record-key="'+esc(r.key)+'">Delete Document</button>':'')+'</div>'+preview+'</article>';
 }
 function referenceWarning(b){return b.referenceArea&&b.referenceArea.trim().toUpperCase()!==b.area.trim().toUpperCase()?'<p class="br-form-error">Another recorded area is '+esc(b.referenceArea)+'; this branch remains linked to '+esc(b.area)+'. Review before updating.</p>':'';}
 function recordHTML(r){
  const documents=selectedStatus?r.attachments.filter(a=>documentStatusMatches(r,a,selectedStatus)):r.attachments;
  const b=branch(r.branchKey),t=template(r.typeKey),period=r.period==='reference'?'Imported reference':(r.period||'current')[0].toUpperCase()+(r.period||'current').slice(1);
  return '<article class="br-card" data-br-record="'+esc(r.key)+'"><header class="br-record-head"><div><span class="pf-overline">'+esc(b.companyName||'Unassigned company')+'</span><h2>'+esc([b.code.trim(),b.name].filter(Boolean).join(' — '))+'</h2>'+statusBadge(r)+'<p>'+esc(t.name)+' · '+esc(r.year||'Year not set')+' · Period: '+esc(period)+'</p></div><a class="pf-btn small" href="permit_files.php?mode=add&record='+encodeURIComponent(r.key)+'">Create new record from this</a><button type="button" class="pf-btn small" data-br-edit="'+esc(r.key)+'" '+(!data.canManage?'disabled':'')+'>Edit Details</button><button type="button" class="pf-btn small" data-br-delete="'+esc(r.key)+'" '+(!data.canManage?'disabled':'')+'>Delete Record</button></header>'+referenceWarning(b)+'<h3>Permit details</h3><dl class="br-record-fields">'+branchHTML(b,r)+permitDetailsHTML(r,t)+'</dl><section class="br-attachments" aria-label="Files for '+esc(t.name)+'"><h3>Files ('+documents.length+')</h3><div class="br-attachment-list">'+(documents.map(a=>attachmentHTML(a,r)).join('')||'<p class="pf-empty">No attachments yet.</p>')+'</div></section><section class="br-upload-area" aria-label="Upload for '+esc(t.name)+'"><h3>Add a document to this permit</h3><button type="button" class="pf-btn pf-add" data-br-upload="'+esc(r.key)+'" '+(!data.schemaReady||!data.canManage?'disabled':'')+'>+ Add File / Document</button></section></article>';
 }
 function renderFiles(){const f=filterState();if(!f.company&&!f.branch){$('#brContent').innerHTML='<p class="pf-empty">Choose a legal company or branch to view its permit details and files.</p>';return;}if(!f.type){$('#brContent').innerHTML='<p class="pf-empty">Choose a permit type above to display its details and files.</p>';return;}const focus=new URLSearchParams(location.search).get('record'),rows=filtered().sort((a,b)=>(Number(b.key===focus)-Number(a.key===focus))||(periodRank(a.period)-periodRank(b.period))||(Number(b.year||0)-Number(a.year||0))||(Number(!!b.attachments.length)-Number(!!a.attachments.length))),pages=Math.max(1,Math.ceil(rows.length/pageSize));page=Math.min(page,pages);$('#brContent').innerHTML='<p class="br-muted-note">'+rows.length+' encoded document records for this legal company and selected permit. Select a year above to filter.</p><div class="br-record-list">'+(rows.slice((page-1)*pageSize,page*pageSize).map(recordHTML).join('')||'<p class="pf-empty">No encoded records for this selection.</p>')+'</div>'+pager(page,pages);}
 function pager(n,total){return total>1?'<div class="br-pager"><span>Page '+n+' of '+total+'</span><div class="pf-actions"><button class="pf-btn small" data-br-page="'+(n-1)+'" '+(n<=1?'disabled':'')+'>Previous</button><button class="pf-btn small" data-br-page="'+(n+1)+'" '+(n>=total?'disabled':'')+'>Next</button></div></div>':'';}
 function overviewData(){const f=filterState(),scopedBranches=data.branches.filter(b=>(!f.area||b.area===f.area)&&(!f.branch||b.key===f.branch)&&(!f.company||companyKey(b)===f.company)),withFiles=filtered().filter(r=>r.attachments.length),withCount=new Set(withFiles.map(r=>r.branchKey)).size;return {totalBranches:scopedBranches.length,branches:withCount,withoutFiles:scopedBranches.length-withCount,files:withFiles.reduce((n,r)=>n+r.attachments.length,0),types:data.templates.map(t=>({label:t.name,value:new Set(withFiles.filter(r=>r.typeKey===t.key).map(r=>r.branchKey)).size}))};}
 function chartHTML(values,type,totalLabel,total){
  if(type==='table')return '<div class="br-table-wrap"><table class="br-table"><thead><tr><th>Document type / period</th><th class="br-count">Count</th></tr></thead><tbody>'+values.map(v=>'<tr><td>'+esc(v.label)+'</td><td class="br-count">'+v.value+'</td></tr>').join('')+'</tbody><tfoot><tr><td>'+esc(totalLabel)+'</td><td class="br-count">'+total+'</td></tr></tfoot></table></div>';
  const max=Math.max(1,...values.map(v=>v.value)),step=650/Math.max(1,values.length),points=values.map((v,i)=>({x:45+step*(i+.5),y:245-v.value/max*205,v}));
  const graphic=type==='bar'?points.map(p=>'<rect x="'+(p.x-step*.3)+'" y="'+p.y+'" width="'+step*.6+'" height="'+(245-p.y)+'" rx="3" fill="#3478cc"><title>'+esc(p.v.label)+': '+p.v.value+'</title></rect>').join(''):'<polyline points="'+points.map(p=>p.x+','+p.y).join(' ')+'" fill="none" stroke="#3478cc" stroke-width="3"/>'+points.map(p=>'<circle cx="'+p.x+'" cy="'+p.y+'" r="4" fill="#3478cc"><title>'+esc(p.v.label)+': '+p.v.value+'</title></circle>').join('');
  return '<svg class="br-chart" viewBox="0 0 740 300" role="img" aria-label="'+esc(totalLabel)+' '+total+'"><line x1="35" y1="245" x2="710" y2="245" stroke="#dce6f2"/>'+graphic+points.map((p,i)=>(showValues?'<text x="'+p.x+'" y="'+Math.max(22,p.y-12)+'" text-anchor="middle" fill="#234b7c" font-size="13">'+p.v.value+'</text>':'')+'<text x="'+p.x+'" y="270" text-anchor="middle" fill="#71839a" font-size="12">'+esc(values.length>12?'T'+(i+1):p.v.label)+'</text>').join('')+'</svg>'+(values.length>12?'<div class="br-chart-legend">'+values.map((v,i)=>'<span>T'+(i+1)+' '+esc(v.label)+'</span>').join('')+'</div>':'')+'<p class="br-muted-note">'+esc(totalLabel)+': '+total+'</p>';
 }
 function chartControls(key){return '<select aria-label="Chart type" data-br-chart="'+key+'">'+['table','bar','line'].map(t=>'<option value="'+t+'" '+(chartTypes[key]===t?'selected':'')+'>'+t[0].toUpperCase()+t.slice(1)+'</option>').join('')+'</select>';}
 function syncSave(){const form=$('#brRecordForm');if(!form)return;const button=form.querySelector('[type=submit]'),file=form.elements.document?.files[0];if(button)button.disabled=busy||!file||file.size>data.uploadRules.maxBytes||!form.checkValidity();const error=form.querySelector('.br-form-error');if(error&&!file)error.textContent='A supporting scanned document or PDF is required.';else if(error)error.textContent='';}
 let renewalDayCache={minute:-1,value:''};
 function manilaToday(){const minute=Math.floor(Date.now()/60000);if(renewalDayCache.minute===minute)return renewalDayCache.value;const parts=Object.fromEntries(new Intl.DateTimeFormat('en',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(p=>[p.type,p.value]));renewalDayCache={minute,value:parts.year+'-'+parts.month+'-'+parts.day};return renewalDayCache.value;}
 function threeMonthsBefore(iso){const [year,month,day]=iso.split('-').map(Number),index=year*12+month-1-3,y=Math.floor(index/12),m=index-y*12,last=new Date(Date.UTC(y,m+1,0)).getUTCDate();return y+'-'+String(m+1).padStart(2,'0')+'-'+String(Math.min(day,last)).padStart(2,'0');}
 function expiryInfo(r,today=manilaToday()){
  const schema=r.template||template(r.typeKey)?.fields||[],values=r.fields||{};
  const dates=schema.filter(f=>/EXPIR|VALID\s*(UNTIL|TO)|VALIDITY.*(END|TO)/i.test(f.label)).map(f=>String(values[f.key]||'').trim()).filter(Boolean);
  const iso=dates.map(v=>calendarValue(v)).filter(v=>/^\d{4}-\d{2}-\d{2}$/.test(v)&&!Number.isNaN(Date.parse(v))&&new Date(v).toISOString().slice(0,10)===v);
  if(!iso.length)return {status:'Unknown validity',expiry:null,remindOn:null,days:null};
  const expiry=iso.sort()[0],remindOn=threeMonthsBefore(expiry),days=Math.round((Date.parse(expiry)-Date.parse(today))/86400000);
  return {status:days<0?'Expired':today>=remindOn?'Expiring soon':'Valid',expiry,remindOn,days};
 }
 function statusOf(r){return expiryInfo(r).status;}
 function reminderDate(iso){return new Intl.DateTimeFormat('en-PH',{year:'numeric',month:'short',day:'numeric',timeZone:'UTC'}).format(new Date(iso+'T00:00:00Z'));}
 function renewalReminder(r){const info=expiryInfo(r);if(info.status!=='Expiring soon')return '';return '<p class="br-expiry-note" role="note">Reminder: expires '+esc(reminderDate(info.expiry))+' ('+(info.days===0?'today':info.days+' days remaining')+').</p>';}
 function renewalReminderPanel(records){const count=records.reduce((n,r)=>n+r.attachments.filter(a=>!a.superseded&&documentExpiryInfo(r,a).status==='Expiring soon').length,0);if(!count)return '';const params=new URLSearchParams(viewURL(filterState().type).split('?')[1]);params.set('status','Expiring soon');params.set('files_only','1');return '<div class="br-expiry-notice" role="note"><span><strong>Reminder:</strong> '+count+' document'+(count===1?'':'s')+' expire'+(count===1?'s':'')+' within 3 months.</span><a href="permit_files.php?'+esc(params.toString())+'">View documents</a></div>';}
 function analytics(){
  const f=filterState(),rows=filtered(),branches=data.branches.filter(b=>(!f.branch||b.key===f.branch)&&(!f.area||b.area===f.area)&&(!f.company||companyKey(b)===f.company));
  const results=branches.map(b=>{
   const required=new Set([...Object.keys(b.sources||{}),...data.records.filter(r=>r.branchKey===b.key).map(r=>r.typeKey)].filter(k=>visibleTemplates().some(t=>t.key===k)&&(!f.type||k===f.type)));
   const active=rows.filter(r=>r.branchKey===b.key&&r.period!=='past'&&r.period!=='upcoming');
   const counts={existing:0,missing:0,valid:0,expired:0,soon:0,unknown:0};
   for(const key of required){const candidates=active.filter(r=>r.typeKey===key&&r.attachments.length).sort((a,b)=>(Number(b.year||0)-Number(a.year||0))||String(b.updatedAt).localeCompare(String(a.updatedAt)));const r=candidates[0];if(!r){counts.missing++;continue;}counts.existing++;const status=statusOf(r);counts[status==='Valid'?'valid':status==='Expired'?'expired':status==='Expiring soon'?'soon':'unknown']++;}
   return {b,required:required.size,...counts};
  });
  const sum=k=>results.reduce((n,r)=>n+r[k],0);return {results,sum,rows};
 }
 function statusFromLabel(label){return ({'Valid':'Valid','Expired':'Expired','Expiring soon':'Expiring soon','Unknown validity':'Unknown validity','Unknown Validity':'Unknown validity','Active Documents':'Active','Total Valid Documents':'Valid','Total Expired Documents':'Expired','Total Valid Permits/Documents':'Valid','Total Expired Permits/Documents':'Expired','Total Expiring Soon':'Expiring soon','Total Unknown Validity':'Unknown validity'})[label]||'';}
 function statusSelectorHTML(){return '<h3>Document status</h3><div class="br-year-buttons br-status-filters">'+['','Active','Valid','Expired','Expiring soon','Unknown validity','No file/document'].map(status=>'<button type="button" class="pf-btn small" data-br-select-status="'+status+'" aria-pressed="'+(selectedStatus===status)+'">'+(status||'All statuses')+'</button>').join('')+'</div>';}
 document.addEventListener('keydown',e=>{if(!['Enter',' '].includes(e.key))return;const target=e.target.closest('[data-br-status],[data-br-point],.br-summary-item');if(target&&(target.dataset.brStatus||statusFromLabel(target.dataset.brPoint||target.querySelector('span')?.textContent))){e.preventDefault();target.click();}});
 function statusBadge(r){const status=statusOf(r),style=status==='Expired'?'expired':status==='Expiring soon'?'soon':status==='Valid'?'valid':'unknown',label=status==='Expired'?'Expired':status==='Expiring soon'?'Expiring soon':status==='Valid'?'Valid':'Unknown validity';return '<span class="br-status br-status-'+style+'">'+label+'</span>'+renewalReminder(r);}
 function statusCounts(records){const noFiles=records.filter(r=>r.attachments.length===0).length;const counts={'Expired':0,'Expiring soon':0,'Valid':0,'Unknown validity':0};for(const r of records)counts[statusOf(r)]++;return '<span class="br-doc-statuses"><span class="br-status br-status-expired" data-br-status="Expired" role="button" tabindex="0">Expired '+counts.Expired+'</span><span class="br-status br-status-soon" data-br-status="Expiring soon" role="button" tabindex="0">Expiring soon '+counts['Expiring soon']+'</span><span class="br-status br-status-valid" data-br-status="Valid" role="button" tabindex="0">Valid '+counts.Valid+'</span>'+(counts['Unknown validity']?'<span class="br-status br-status-unknown" data-br-status="Unknown validity" role="button" tabindex="0">Unknown validity '+counts['Unknown validity']+'</span>':'')+'<span class="br-status br-status-unknown" data-br-status="No file/document" role="button" tabindex="0">No file/document '+noFiles+'</span></span>';}
 let viewRestored=false,documentChosen=false,yearChosen=false,selectedStatus='',statusFilesOnly=false;
 function viewURL(type,modeName='history'){const params=new URLSearchParams({mode:modeName});const f=filterState();for(const key of ['branch','company','area','year'])if(f[key])params.set(key,f[key]);if(type)params.set('type',type);else if(documentChosen)params.set('documents','all');if(yearChosen&&!f.year)params.set('all_years','1');if(selectedStatus)params.set('status',selectedStatus);if(statusFilesOnly)params.set('files_only','1');if(modeName==='history'){const incoming=new URLSearchParams(location.search),focused=record(incoming.get('record'));if(focused&&focused.typeKey===type&&focused.branchKey===f.branch&&(!f.year||String(focused.year)===f.year)){params.set('record',focused.key);const view=incoming.get('view_document');if(view&&focused.attachments.some(a=>a.id===view))params.set('view_document',view);}}return 'permit_files.php?'+params.toString();}
 function rememberView(){if(!viewRestored||!['overview','history'].includes(mode))return;const f=filterState();try{sessionStorage.setItem('ordesk-permit-view',JSON.stringify(f));}catch(_){}history.replaceState(null,'',viewURL(f.type,mode));}
 function restoreView(){const params=new URLSearchParams(location.search);selectedStatus=['Valid','Expired','Expiring soon','Unknown validity','Active','No file/document'].includes(params.get('status'))?params.get('status'):'';statusFilesOnly=!!selectedStatus&&selectedStatus!=='No file/document'&&params.get('files_only')==='1';documentChosen=visibleTemplates().some(t=>t.key===params.get('type'));yearChosen=params.has('year')||params.has('all_years');for(const key of ['area','company','branch','type','year']){const el=$('#brFilter'+key[0].toUpperCase()+key.slice(1));if(el)el.value=params.get(key)||'';}renderFilters();viewRestored=true;}
 function hasDocumentDetails(r){return (r.template||template(r.typeKey)?.fields||[]).some(f=>{if(f.shared||/^(?:AREA|BRANCH NAME|BRANCH CODE|COMPANY NAME|LEGAL COMPANY|ADDRESS|DOCUMENT NAME|DOCUMENT TYPE|PERMIT TYPE|YEAR)$/i.test(String(f.label).trim()))return false;const value=String(r.fields?.[f.key]??'').trim();return value!==''&&!/^(?:[-—–]+|n\/?a|not applicable|null)$/i.test(value);});}
 function documentBoxes(records,dashboard=false){const selected=filterState().type;return '<div class="br-document-grid">'+(!dashboard?'<button class="br-document-box" type="button" data-br-record-type="" aria-pressed="'+false+'"><span>Clear selection</span><strong class="br-doc-count">'+records.reduce((n,r)=>n+r.attachments.length,0)+'</strong></button>':'')+visibleTemplates().map(t=>{const count=records.filter(r=>r.typeKey===t.key).reduce((n,r)=>n+r.attachments.length,0),active=selected===t.key;return dashboard?'<a class="br-document-box" href="'+esc(viewURL(t.key))+'" '+(active?'aria-current="true"':'')+'><span>'+esc(t.name)+'</span><strong class="br-doc-count" aria-label="'+count+' existing documents">'+count+'</strong>'+'<span class="br-detail-count">With details: '+records.filter(r=>r.typeKey===t.key&&hasDocumentDetails(r)).length+'</span>'+statusCounts(records.filter(r=>r.typeKey===t.key))+'</a>':'<button class="br-document-box" type="button" data-br-record-type="'+esc(t.key)+'" aria-pressed="'+active+'"><span>'+esc(t.name)+'</span><strong class="br-doc-count" aria-label="'+count+' existing documents">'+count+'</strong>'+statusCounts(records.filter(r=>r.typeKey===t.key))+'</button>';}).join('')+'</div>';}
 function dashboardChart(values,kind){
  const total=values.reduce((n,v)=>n+v.value,0),colors=kind==='status'?['#22a75a','#e05c65','#e8ad32','#8b9db5']:['#16a180','#a5d64c'];
  const marks=(v,i,body)=>'<g data-br-point="'+esc(v.label)+'" data-br-value="'+v.value+'" tabindex="0" aria-label="'+esc(v.label)+': '+v.value+'"><title>'+esc(v.label)+': '+v.value+'</title>'+body+'</g>';
  let content='';
  if(kind==='completion'){
   let offset=0;const radius=65,circumference=2*Math.PI*radius;
   content='<circle cx="180" cy="108" r="65" fill="none" stroke="#edf2f8" stroke-width="30"/>';
   values.forEach((v,i)=>{if(!v.value||!total)return;const length=v.value/total*circumference;content+=marks(v,i,'<circle cx="180" cy="108" r="65" fill="none" stroke="'+colors[i]+'" stroke-width="30" stroke-dasharray="'+length+' '+(circumference-length)+'" stroke-dashoffset="'+(-offset)+'" transform="rotate(-90 180 108)"/>');offset+=length;});
   content+='<text x="180" y="105" text-anchor="middle" class="br-chart-total">'+total+'</text><text x="180" y="126" text-anchor="middle" class="br-chart-caption">'+(total?'Required documents':'No data')+'</text>';
  }else if(kind==='status'){
   const max=Math.max(1,...values.map(v=>v.value)),ceiling=Math.max(1,Math.ceil(max/4)*4),short=['Valid','Expired','Expiring soon','Unknown'];
   for(let i=0;i<=4;i++){const y=174-i*36;content+='<line x1="35" y1="'+y+'" x2="350" y2="'+y+'" stroke="#e7edf5"/><text x="28" y="'+(y+4)+'" text-anchor="end" class="br-axis-text">'+(ceiling*i/4)+'</text>';}
   values.forEach((v,i)=>{const height=v.value/ceiling*144,x=55+i*78,y=174-height;content+=marks(v,i,'<rect x="'+x+'" y="'+(v.value?y:161)+'" width="40" height="'+Math.max(height,13)+'" fill="transparent"/><rect x="'+x+'" y="'+y+'" width="40" height="'+height+'" rx="3" fill="'+colors[i]+'"/><text x="'+(x+20)+'" y="'+Math.max(19,y-8)+'" text-anchor="middle" class="br-value-text">'+v.value+'</text>');content+='<text x="'+(x+20)+'" y="197" text-anchor="middle" class="br-axis-text">'+short[i]+'</text>';});
  }else{
   let x=25;content='<rect x="25" y="72" width="310" height="54" rx="5" fill="#edf2f8"/>';
   values.forEach((v,i)=>{const width=total?v.value/total*310:0;if(width){content+=marks(v,i,'<rect x="'+x+'" y="72" width="'+width+'" height="54" fill="'+colors[i]+'"/>'+(width>45?'<text x="'+(x+width/2)+'" y="104" text-anchor="middle" class="br-stack-value">'+Math.round(v.value/total*100)+'%</text>':''));x+=width;}});
   [0,25,50,75,100].forEach(percent=>{const x=25+percent/100*310;content+='<line x1="'+x+'" y1="132" x2="'+x+'" y2="137" stroke="#bfccdc"/><text x="'+x+'" y="154" text-anchor="middle" class="br-axis-text">'+percent+'%</text>';});
   content+='<text x="180" y="192" text-anchor="middle" class="br-chart-caption">'+(total?total+' branches':'No branches in this selection')+'</text>';
  }
  return '<svg class="br-dashboard-chart" viewBox="0 0 370 215" role="img" aria-label="'+esc(values.map(v=>v.label+': '+v.value).join(', '))+'">'+content+'</svg>'+(kind==='completion'?'<div class="br-missing-highlight" data-br-point="Total Missing Documents" data-br-value="'+(values.find(v=>v.label==='Total Missing Documents')?.value??0)+'" tabindex="0"><span>Missing Documents</span><strong>'+(values.find(v=>v.label==='Total Missing Documents')?.value??0)+'</strong></div>':'')+'<p class="br-chart-sum">Total: <strong>'+total+'</strong></p><div class="br-graph-key">'+values.map((v,i)=>'<span><i class="br-chart-swatch" style="background:'+colors[i]+'"></i>'+esc(v.label)+' <strong>'+v.value+'</strong></span>').join('')+'</div>';
 }

 function documentFileTotals(records){const counts={'Valid':0,'Expired':0,'Expiring soon':0,'Unknown validity':0};for(const r of records){for(const a of r.attachments)if(!a.superseded)counts[documentExpiryInfo(r,a).status]++;};return counts;}
 function summaryTotalsChart(cards){return '<section class="br-card br-graph-card br-summary-metrics" data-report-card="Summary KPIs" data-br-graph-name="Summary Totals"><h2>Summary Totals</h2><div class="br-summary-kpi-grid">'+cards.map(([label,value])=>'<article class="br-summary-kpi" data-br-point="'+esc(label)+'" data-br-value="'+value+'" tabindex="0" aria-label="'+esc(label)+': '+value+'"><span>'+esc(label)+'</span><strong>'+value+'</strong></article>').join('')+'</div></section>';}
 function renderOverview(){
  const a=analytics(),f=filterState(),cards=[['Total Branches',a.results.length],['Total Permit Types',visibleTemplates().length],['Total Required Documents',a.sum('required')],['Total Existing Documents',a.sum('existing')],['Total Missing Documents',a.sum('missing')],['Total Valid Documents',documentFileTotals(a.rows).Valid],['Total Expired Documents',documentFileTotals(a.rows).Expired],['Total Expiring Soon',documentFileTotals(a.rows)['Expiring soon']],['Documents with Details',a.rows.filter(hasDocumentDetails).length],['Total Unknown Validity',documentFileTotals(a.rows)['Unknown validity']],['Active Documents',documentFileTotals(a.rows).Valid+documentFileTotals(a.rows)['Expiring soon']]];
  const fileTotals=documentFileTotals(a.rows),fileCards=[['Valid',fileTotals.Valid],['Expired',fileTotals.Expired],['Expiring soon',fileTotals['Expiring soon']],['Unknown validity',fileTotals['Unknown validity']]];
  const graph=(name,values)=>'<section class="br-card br-graph-card" data-report-card="'+esc(name)+'" tabindex="0" data-br-graph-total="'+values.reduce((n,v)=>n+v.value,0)+'" data-br-graph-name="'+esc(name)+'"><h2>'+esc(name)+'</h2>'+dashboardChart(values,name==='Total Required Documents'?'completion':name==='Total Branches'?'branches':'status')+'</section>';
  const rows=data.records.filter(r=>{const b=branch(r.branchKey);return b&&(!f.branch||b.key===f.branch)&&(!f.area||b.area===f.area)&&(!f.company||companyKey(b)===f.company)&&(!f.year||(f.year==='unknown'?!r.year:String(r.year)===f.year));});
  $('#brContent').innerHTML='<div class="br-dashboard-layout"><div class="br-dashboard-main">'+renewalReminderPanel(a.rows)+'<section class="br-card br-documents-panel" data-report-card="Documents"><h2>Documents</h2>'+documentBoxes(rows,true)+'</section>'+summaryTotalsChart(cards)+'<div class="br-graphs-grid">'+graph('Total Required Documents',[{label:'Total Existing Documents',value:a.sum('existing')},{label:'Total Missing Documents',value:a.sum('missing')}])+graph('Permit Record Status',[{label:'Total Valid Permits/Documents',value:a.sum('valid')},{label:'Total Expired Permits/Documents',value:a.sum('expired')},{label:'Total Expiring Soon',value:a.sum('soon')},{label:'Unknown Validity',value:a.sum('unknown')}])+graph('Document File Status',fileCards.map(([label,value])=>({label,value})))+graph('Total Branches',[{label:'Complete and valid',value:a.results.filter(r=>r.required&&r.valid===r.required).length},{label:'Needs review',value:a.results.filter(r=>!r.required||r.valid!==r.required).length}])+'</div><p class="br-muted-note">Latest attached current/reference permit per requirement. Expiring soon: 3 calendar months before expiry. Unknown validity: '+a.sum('unknown')+'. Updates every 30 seconds. Documents with Details counts permit records with filled detail fields, including historical/reference records.</p><section class="br-card br-monitoring"><h2>Branch monitoring</h2><div class="br-table-wrap" tabindex="0" aria-label="Branch compliance table"><table class="br-table"><thead><tr>'+['Branch','Legal company','Area','Required','Existing','Missing','Valid','Expired','Soon','Unknown'].map(x=>'<th scope="col">'+x+'</th>').join('')+'</tr></thead><tbody>'+a.results.map(r=>'<tr><th scope="row">'+esc(r.b.name)+'</th>'+[r.b.companyName,r.b.area,r.required,r.existing,r.missing,r.valid,r.expired,r.soon,r.unknown].map(x=>'<td>'+esc(x)+'</td>').join('')+'</tr>').join('')+'</tbody><tfoot><tr><th scope="row">Total</th><td></td><td></td>'+['required','existing','missing','valid','expired','soon','unknown'].map(k=>'<td>'+a.sum(k)+'</td>').join('')+'</tr></tfoot></table></div></section></div><aside class="br-summary-panel br-card" aria-label="Summary totals"><h2>Summary totals</h2><div class="br-summary-list" data-report-card="Summary">'+cards.map(([label,n])=>'<div class="br-summary-item" '+(statusFromLabel(label)?'tabindex="0" role="button"':'')+'><span>'+label+'</span><strong>'+n+'</strong></div>').join('')+'</div><h3>Document File Totals</h3><p class="br-muted-note">Uploaded files in the selected records, including historical periods.</p><div class="br-summary-list br-file-status-totals">'+fileCards.map(([label,n])=>'<div class="br-summary-item" tabindex="0" role="button"><span>'+esc(label)+'</span><strong>'+n+'</strong></div>').join('')+'</div></aside></div>';rememberView();
 }
 let recordSearch='';
 function auditHTML(){return '<details class="br-card"><summary>Activity log</summary>'+data.history.slice(0,100).map(h=>'<p>'+esc(h.created_at)+' · '+esc(h.action)+' · '+esc(h.detail)+'</p>').join('')+'</details>';}
 function renderRecords(){
  const f=filterState(),scope=data.records.filter(r=>{const b=branch(r.branchKey);return b&&(!f.branch||b.key===f.branch)&&(!f.area||b.area===f.area)&&(!f.company||companyKey(b)===f.company)&&(!f.type||r.typeKey===f.type);});
  const years=[...new Set(scope.map(r=>r.year?String(r.year):'unknown'))].sort((a,b)=>a==='unknown'?1:b==='unknown'?-1:Number(b)-Number(a));
  if(f.year&&!years.includes(f.year)){$('#brFilterYear').value='';f.year='';}
  const focus=new URLSearchParams(location.search).get('record'),rows=filtered().sort((a,b)=>(Number(b.key===focus)-Number(a.key===focus))||(periodRank(a.period)-periodRank(b.period))||(Number(b.year||0)-Number(a.year||0))||String(b.updatedAt||'').localeCompare(String(a.updatedAt||''))),pages=Math.max(1,Math.ceil(rows.length/pageSize));page=Math.min(page,pages);
  $('#brContent').innerHTML='<section class="br-card br-record-selectors" aria-label="Document and year selection"><h2>Document files</h2>'+documentBoxes(data.records.filter(r=>{const b=branch(r.branchKey);return b&&(!f.branch||b.key===f.branch)&&(!f.area||b.area===f.area)&&(!f.company||companyKey(b)===f.company)&&(!f.year||(f.year==='unknown'?!r.year:String(r.year)===f.year));}))+statusSelectorHTML()+'<h3>Year</h3><div class="br-year-buttons">'+[['','All years'],...years.map(y=>[y,y==='unknown'?'Year not set':y])].map(([value,label])=>'<button type="button" class="pf-btn small" data-br-record-year="'+esc(value)+'" aria-pressed="'+(f.year===value&&(!!value||yearChosen))+'">'+esc(label)+'</button>').join('')+'</div></section><section id="brRecordResults" tabindex="-1" aria-label="Filtered permit records">'+(!selectedStatus&&(!documentChosen||!visibleTemplates().some(t=>t.key===f.type))?'<p class="pf-empty">Select a document file to view its records.</p>':rows.length?rows.slice((page-1)*pageSize,page*pageSize).map(r=>recordHTML(r)).join(''):'<p class="pf-empty">No records for this selection.</p>')+'</section>'+((documentChosen&&f.type)||selectedStatus?pager(page,pages)+auditHTML():'');rememberView();
 }

 function renderHistory(){const f=filterState(),rows=data.history.filter(h=>{if(!h.branch_key)return !f.area&&!f.branch&&!f.company&&!f.type&&!f.year;const b=branch(h.branch_key),r=record(h.record_key);return b&&(!f.area||b.area===f.area)&&(!f.branch||b.key===f.branch)&&(!f.company||companyKey(b)===f.company)&&(!f.type||r?.typeKey===f.type)&&(!f.year||(f.year==='unknown'?!r?.year:String(r?.year)===f.year));}),pages=Math.max(1,Math.ceil(rows.length/pageSize));page=Math.min(page,pages);$('#brContent').innerHTML='<section class="br-card"><p class="br-muted-note">Latest '+data.historyLimit+' Permit Files events. New changes are recorded from this module’s installation; earlier actions are not reconstructed.</p><div class="br-table-wrap"><table class="br-table"><thead><tr><th>Branch</th><th>Action</th><th>Details</th><th>Date and time (Asia/Manila)</th><th>User</th></tr></thead><tbody>'+rows.slice((page-1)*pageSize,page*pageSize).map(h=>'<tr><td>'+esc(branch(h.branch_key)?.name||'Document templates')+'</td><td>'+esc(h.action)+'</td><td>'+esc(h.detail)+'</td><td>'+esc(h.created_at)+'</td><td>'+esc(h.actor_name)+'</td></tr>').join('')+'</tbody></table></div>'+(rows.length?'':'<p class="pf-empty">No matching history yet.</p>')+pager(page,pages)+'</section>';}
 const draftKey=()=>selection.branch+'|'+selection.type+'|'+(linkedSourceKey||'default');
 function captureForm(){
  const form=$('#brRecordForm');if(!form||!selection.branch)return;
  const fields={};form.querySelectorAll('[data-br-field]').forEach(el=>fields[el.dataset.brField]=(el.type==='date'&&el.dataset.brOriginalDate&&!el.dataset.brDateChanged)?el.dataset.brOriginalDate:el.value);
  drafts.set(draftKey(),{fields,year:form.elements.year.value});
 }
 function isDateField(label){return /\bDATE\b|^(?:VALID|VALD)\s+(?:UNTIL|ISSUED)$/i.test(label.trim());}
 function calendarValue(value){const raw=String(value??'').trim();if(/^\d{4}-\d{2}-\d{2}$/.test(raw))return raw;const numeric=raw.match(/^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$/);if(numeric){const a=Number(numeric[1]),b=Number(numeric[2]);if(a>12||b>12||a===b){const day=a>12?a:b,month=a>12?b:a,candidate=numeric[3]+'-'+String(month).padStart(2,'0')+'-'+String(day).padStart(2,'0'),parsed=new Date(candidate+'T12:00:00');if(!isNaN(parsed)&&parsed.getDate()===day&&parsed.getMonth()===month-1)return candidate;}}const day=raw.match(/\b\d{1,2}\b/);if(/[a-z]/i.test(raw)&&day&&/\b\d{4}\b/.test(raw)){const date=new Date(raw);if(!isNaN(date)&&date.getDate()===Number(day[0]))return date.getFullYear()+'-'+String(date.getMonth()+1).padStart(2,'0')+'-'+String(date.getDate()).padStart(2,'0');}return '';}
 function inputHTML(f,value){const kind=isDateField(f.label)?'date':f.input,date=kind==='date',raw=String(value??''),shown=date?calendarValue(raw):raw,attrs=' data-br-field="'+esc(f.key)+'" '+(f.required?'required':'')+(date?' data-br-original-date="'+esc(raw)+'"':''),previous=date&&raw&&!shown?'<span class="pf-muted">Existing value: '+esc(raw)+' (kept unless you choose or clear a date)</span>':'';return '<label class="br-field-label">'+esc(f.label)+(f.required?' *':'')+(kind==='textarea'?'<textarea rows="3" maxlength="4000"'+attrs+'>'+esc(raw)+'</textarea>':'<input type="'+esc(kind)+'" '+(kind==='number'?'step="any"':kind==='date'?'':'maxlength="4000"')+' value="'+esc(shown)+'"'+attrs+'>')+previous+'</label>';}
 function renderAdd(){
  const b=branch(selection.branch),t=template(selection.type),r=sourceRecord(),draft=drafts.get(draftKey());
  // Use only verified PDF column labels for PDF checklist permits; keys remain stable.
  // Existing, non-checklist document types keep their previous editable schema.
  const pdfSchema=t?(data.pdfChecklist?.[t.key]||null):null;
  const baseSchema=r?.template||t?.fields||[];
  const schema=t?(Array.isArray(pdfSchema)?pdfSchema:[...baseSchema,...t.fields.filter(f=>!baseSchema.some(g=>g.key===f.key))]):[];
  const initialValues={...(r?.fields||{})};if(r?.latestReference)for(const [key,value] of Object.entries(r.latestReference.fields||{}))if(!String(initialValues[key]??'').trim())initialValues[key]=value;
  // Fill missing company and address fields from this branch's profile.
  if(b)for(const f of schema){
   const label=String(f.label||'').trim().toUpperCase();
   if(!String(initialValues[f.key]??'').trim()&&label==='COMPANY NAME')initialValues[f.key]=b.companyName||'';
   if(!String(initialValues[f.key]??'').trim()&&label==='ADDRESS')initialValues[f.key]=b.address||'';
  }
  const values=draft?.fields??initialValues;
  // Keep a single option per branch ID and use the PDF directory order.
  const branches=[...new Map(data.branches.map(b=>[b.key,b])).values()]
   .sort((a,b)=>(a.pdfOrder??Infinity)-(b.pdfOrder??Infinity));
  const mappingIssue=b?.mappingIssue||'';
  const companyLabel=b?(b.companyName||'Unassigned company'):'Select a branch first';
  const areaLabel=b?(b.area==='__UNASSIGNED_AREA__'?'Unassigned area':b.area):'Select a branch first';
  const onBranch=branchPermits(selection.branch),otherTypes=visibleTemplates().filter(x=>!onBranch.includes(x.key));
  const permitOptions='<option value="">Choose a permit / document type</option>'+(onBranch.length?'<optgroup label="Saved or imported permits for this branch">'+onBranch.map(key=>{const x=template(key);return option(x.key,x.name);}).join('')+'</optgroup>':'')+(otherTypes.length?'<optgroup label="Other document types">'+otherTypes.map(x=>option(x.key,x.name)).join('')+'</optgroup>':'');
  let html='<section class="br-card br-branch-select"><h2>Select branch</h2><p class="br-muted-note">Choose the branch first. Its legal company and area will load automatically and remain linked to every new permit record.</p><div class="br-form-grid br-branch-select-grid"><label>Branch name<select id="brBranch">'+option('','Choose a branch')+branches.map(x=>option(x.key,branchLabel(x))).join('')+'</select></label><label>Legal company<input id="brCompany" type="text" readonly aria-readonly="true" value="'+esc(companyLabel)+'"></label><label>Area<input id="brArea" type="text" readonly aria-readonly="true" value="'+esc(areaLabel)+'"></label></div></section>';
  if(!b)html+='<p class="pf-empty">Choose a branch above to load its legal company, area, permits and saved details.</p>';
  else html+='<form id="brRecordForm" class="br-card"><fieldset '+(!data.schemaReady||!data.canManage||!data.periodReady||data.branchDirectoryReady===false||mappingIssue?'disabled':'')+'><section class="br-form-section"><h2>Permit details</h2><p class="br-muted-note">An independent record will be created. Existing records, including the current record and older history, will not be updated or replaced.</p><div class="br-form-grid"><label>Permit / document type<select id="brType">'+permitOptions+'</select></label><label>Record period<select name="record_period"><option value="past">Previous</option><option value="current" selected>Current</option><option value="upcoming">Upcoming</option></select></label><label>Document year<input name="year" id="brYear" type="number" min="1900" max="2199" value="'+esc(draft?.year??selection.year)+'" required></label></div>'+(t?'<div id="brDocumentFields">'+[...new Set(schema.filter(f=>!f.shared||['COMPANY NAME','ADDRESS'].includes(String(f.label||'').trim().toUpperCase())).map(f=>f.group||'Document details'))].map(group=>'<h3>'+esc(group)+'</h3><div class="br-form-grid">'+schema.filter(f=>!f.shared&&(f.group||'Document details')===group).map(f=>inputHTML(f,values[f.key]??'')).join('')+'</div>').join('')+'</div>':'<p class="br-muted-note">Choose a permit type to load editable permit details.</p>')+'</section>'+(t?'<section class="br-form-section"><h2>Supporting scan / PDF (required)</h2><p class="br-muted-note">This required file belongs to the new record you are creating, not the original permit.</p><div class="br-form-grid"><label>Document type<input readonly value="'+esc(t.name)+'"></label><label>File title<input name="document_name" maxlength="160" value="'+esc(t.name)+'"></label><label>File<input data-ordesk-file-preview="off" name="document" required type="file" accept="'+esc(data.uploadRules.extensions.map(e=>'.'+e).join(','))+'"><span class="pf-muted">'+esc(rulesText())+'</span></label><label class="br-full">Description (optional)<textarea name="description" rows="3" maxlength="1000"></textarea></label></div></section><p class="br-form-error" role="alert"></p><div class="br-submit-row"><button type="submit" class="pf-btn primary">Save new record</button><span class="pf-muted">A new record ID, history entry and separate file list will be created.</span></div>':'')+'</fieldset></form>';
  if(data.branchDirectoryReady===false)html+='<p class="pf-error">The verified PDF branch directory has not been installed. Deploy the branch directory file before creating records.</p>';
  if(mappingIssue)html+='<p class="pf-error" role="alert">'+esc(mappingIssue)+' Verify the branch mapping before creating a record.</p>';
  if(!data.periodReady&&b)html+='<p class="pf-error">Independent period records need migration V2.719 before creating new entries. Existing records and files remain available.</p>';
  $('#brContent').innerHTML=html;syncSave();
  // These visible values are read-only: branch selection is the only identity input.
  // Save requests still use the immutable branch key, area and legal company validated on the server.
  $('#brBranch').value=selection.branch;
  if($('#brType'))$('#brType').value=selection.type;
 }
 function render(){renderFilters();if(mode==='overview')renderOverview();if(mode==='files')renderFiles();if(mode==='history')renderRecords();if(mode==='add'){renderAdd();}if(mode==='exchange')renderExchange();document.querySelectorAll('.br-upload-rules').forEach(el=>el.textContent=rulesText());}
 async function save(form,extra={}){
  if(busy)return null;const file=form.querySelector('input[type=file]')?.files[0];if(file&&file.size>data.uploadRules.maxBytes)throw Error('Maximum file size is '+data.uploadRules.maxLabel+'.');
  if(!file)throw Error('Upload a supporting scan or PDF before saving.');if(!/\.(pdf|jpe?g|png|webp)$/i.test(file.name))throw Error('Use a scanned image or PDF.');
  const body=new FormData(form);body.set('csrf_token',data.csrfToken);for(const[k,v]of Object.entries(extra))body.set(k,v);
  busy=true;document.querySelectorAll('button[type=submit]').forEach(el=>el.disabled=true);
  try{return await api('permit_files.php',{method:'POST',body});}finally{busy=false;document.querySelectorAll('button[type=submit]').forEach(el=>el.disabled=!data.schemaReady||!data.canManage);}
 }
 async function saved(){window.dispatchEvent(new CustomEvent('ordesk-permit-documents-updated'));drafts.clear();await refresh();message('Saved. Document Files, History and Overview counts are up to date.');try{localStorage.setItem('ordesk-branch-records-updated',String(Date.now()));}catch(_){} }
 function editableDetail(f){return !f.shared&&!/^(?:BRANCH NAME|BRANCH CODE|LEGAL COMPANY|COMPANY NAME|AREA|DOCUMENT NAME|DOCUMENT TYPE|PERMIT TYPE|YEAR)$/i.test(String(f.label).trim());}
 function openEditDetails(key){
  const r=record(key);if(!r||busy||!data.canManage)return;let dialog=$('#brEditDialog');
  if(!dialog){dialog=document.createElement('dialog');dialog.id='brEditDialog';dialog.className='pf-upload-dialog';dialog.setAttribute('aria-labelledby','brEditTitle');document.body.append(dialog);dialog.addEventListener('cancel',e=>{if(busy)e.preventDefault();});}
  const b=branch(r.branchKey),t=template(r.typeKey),schema=(r.template||t.fields).filter(editableDetail);
  const fields=schema.map(f=>{let value=r.fields[f.key]??'';if(!r.editRevision&&!String(value).trim())value=r.latestReference?.fields?.[f.key]??value;return inputHTML(f,value);}).join('');
  dialog.innerHTML='<div class="pf-dialog-head"><h2 id="brEditTitle">Edit Record Details</h2><button type="button" class="pf-btn" data-br-close="brEditDialog">Close</button></div><p class="pf-muted">'+esc(b.code)+' — '+esc(b.name)+' · '+esc(t.name)+' · '+esc(r.year||'Year not set')+'</p><p class="pf-muted">Branch, legal company, area, permit type and record period remain linked to this record.</p><form id="brEditForm"><input name="record_key" type="hidden" value="'+esc(r.key)+'"><input name="version" type="hidden" value="'+esc(r.version)+'"><input name="edit_revision" type="hidden" value="'+esc(r.editRevision||0)+'"><div class="br-form-grid">'+(fields||'<p>No editable permit detail fields are available.</p>')+'</div><p class="br-form-error" role="alert"></p><button type="submit" class="pf-btn primary" '+(!schema.length?'disabled':'')+'>Save Changes</button></form>';
  dialog.showModal();
 }
 document.addEventListener('click',async event=>{
  const edit=event.target.closest('[data-br-edit]');if(edit){openEditDetails(edit.dataset.brEdit);return;}
  const remove=event.target.closest('[data-br-delete-document]');if(!remove||busy||!data.canManage)return;
  const r=record(remove.dataset.brRecordKey),a=r?.attachments.find(a=>a.id===remove.dataset.brDeleteDocument);if(!r||!a)return;
  if(!confirm('Delete this uploaded document from the record? Record details and other attachments will remain.'))return;
  const body=new FormData();body.set('action','delete_document');body.set('record_key',r.key);body.set('attachment_id',a.id);body.set('csrf_token',data.csrfToken);busy=true;
  try{await api('permit_files.php',{method:'POST',body});if($('#brPreviewInfo').open){$('#brPreviewInfo').close();}await saved();message('Document deleted. Record details retained.');}catch(e){message(e.message,true);}finally{busy=false;}
 });
 document.addEventListener('submit',async event=>{
  const form=event.target;if(form.id!=='brEditForm')return;event.preventDefault();if(busy||!data.canManage)return;
  const fields={};form.querySelectorAll('[data-br-field]').forEach(input=>fields[input.dataset.brField]=input.type==='date'&&input.dataset.brOriginalDate&&!input.dataset.brDateChanged?input.dataset.brOriginalDate:input.value);
  const body=new FormData(form);body.set('action','edit_details');body.set('fields',JSON.stringify(fields));body.set('csrf_token',data.csrfToken);busy=true;const submit=form.querySelector('[type=submit]');submit.disabled=true;
  try{await api('permit_files.php',{method:'POST',body});$('#brEditDialog').close();await saved();message('Record details updated.');}catch(e){form.querySelector('.br-form-error').textContent=e.message;}finally{busy=false;submit.disabled=false;}
 });

 function openUpload(key){
  const r=record(key),f=mode==='files'?filterState():null,b=r?branch(r.branchKey):null;
  if(!r||!b||busy||(f&&((f.branch&&f.branch!==b.key)||(f.company&&f.company!==companyKey(b))||(f.type&&f.type!==r.typeKey))))return;
  const imported=!!(r.legacyPermitId||r.referenceOnly);
  
  const form=$('#brUploadForm');form.reset();form.dataset.referenceKey=r.key;form.elements.action.value='upload_attachment';form.elements.record_key.value=r.key;
  form.elements.permit_type.value=template(r.typeKey).name;form.elements.document_name.value=template(r.typeKey).name;
  form.elements.attachment_year.readOnly=false;form.elements.attachment_year.value=r.year||currentYear;
  $('#brUploadPeriodWrap').hidden=true;form.elements.record_period.value='current';
  form.elements.document.accept=data.uploadRules.extensions.map(e=>'.'+e).join(',');
  $('#brUploadContext').textContent=b.name+' · '+(b.companyName||'Unassigned company')+' · '+template(r.typeKey).name+' · '+(imported?'File will be added to this existing record. No new permit record will be created.':'Saved '+r.period+' record · '+r.year);
  form.querySelector('.br-form-error').textContent='';$('#brUpload').showModal();form.elements.document.focus();
 }
 function downloadReport(){
  const win=window.open('','_blank');if(!win){message('Allow the report preview window to open.',true);return;}
  const cards=[...document.querySelectorAll('[data-report-card]')].flatMap(el=>{const clone=el.cloneNode(true);clone.querySelectorAll('select').forEach(el=>el.remove());const grid=clone.querySelector('.br-type-count-grid'),items=grid?[...grid.children]:[],pages=Math.max(1,Math.ceil(items.length/6)),chunk=Math.ceil(items.length/pages);if(pages===1)return [{name:el.dataset.reportCard,html:clone.outerHTML}];return Array.from({length:pages},(_,index)=>{const slide=clone.cloneNode(true);slide.querySelector('.br-type-count-grid').innerHTML=items.slice(index*chunk,(index+1)*chunk).map(item=>item.outerHTML).join('');return {name:el.dataset.reportCard+' ('+(index+1)+'/'+pages+')',html:slide.outerHTML};});});
  const filterLabels=['Area','Branch','Company','Type','Year'].map(k=>$('#brFilter'+k)).filter(el=>el?.value).map(el=>el.selectedOptions?.[0]?.textContent||el.value).join(' · ')||'All records';
  win.document.write('<!doctype html><html><head><title>Permit Files Report</title><link rel="stylesheet" href="'+location.origin+location.pathname.replace(/[^/]+$/,'')+'assets/branch_records.css?v=2.742"><style>@page{size:320mm 180mm;margin:0}body{margin:0;font:14px Arial;color:#234b7c;background:white}.slide{box-sizing:border-box;width:320mm;height:180mm;padding:12mm 14mm;break-after:page;position:relative;overflow:hidden}.slide>header{border-bottom:1px solid #dde7f3;margin-bottom:7mm;padding-bottom:4mm}h1{font-size:23px;margin:0 0 7px}.slide .br-card{border:0;padding:0;margin:0}.slide .br-kpis{margin-top:25mm;grid-template-columns:repeat(4,minmax(0,1fr))}.slide .br-type-count-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.slide .br-type-count{padding:16px}.slide .br-type-count h3{font-size:16px;line-height:1.4}.slide .br-type-count span{font-size:14px}.slide .br-muted-note{font-size:14px;line-height:1.4}.slide .br-table th,.slide .br-table td{padding:5px 8px;font-size:13px}.slide .br-chart{max-height:370px}.slide footer{position:absolute;bottom:8mm;left:14mm;right:14mm;font-size:12px;color:#71839a;display:flex;justify-content:space-between}.tools{padding:15px}@media print{.tools{display:none}}</style></head><body><div class="tools"><button onclick="window.print()">Print / Save as PDF</button></div>'+cards.map((c,i)=>'<section class="slide"><header><h1>Permit Files · '+esc(c.name)+'</h1><div>'+esc(filterLabels)+'</div></header>'+c.html+'<footer><span>ORDESK · '+esc(new Date().toLocaleDateString('en-PH'))+'</span><span>'+(i+1)+' / '+cards.length+'</span></footer></section>').join('')+'</body></html>');win.document.close();
 }
 document.addEventListener('input',e=>{if(e.target.id==='brExchangeSearch')recordSearch=e.target.value;});
 document.addEventListener('input',()=>syncSave());
 document.addEventListener('change',()=>syncSave());
 document.addEventListener('input',event=>{if(event.target.matches('[data-br-field][type=date]'))event.target.dataset.brDateChanged='1';});
 document.addEventListener('change',event=>{
  const el=event.target;if(el.id.startsWith('brFilter')){if(el.id==='brFilterBranch'){const b=branch(el.value);if(b){$('#brFilterArea').value=b.area;$('#brFilterCompany').value=companyKey(b);}else{document.querySelectorAll('[id^=brFilter]').forEach(x=>x.value='');}}if(el.id==='brFilterCompany'){const b=branch($('#brFilterBranch').value);if(b&&companyKey(b)!==el.value)$('#brFilterBranch').value='';}if(mode==='files'&&['brFilterArea','brFilterBranch','brFilterCompany'].includes(el.id)){$('#brFilterYear').value='';$('#brFilterType').value='';}page=1;renderFilters();if(mode==='files')renderFiles();if(mode==='history')renderRecords();if(mode==='overview')renderOverview();}
  if(['brBranch','brType','brYear'].includes(el.id)){
   if(busy)return;
   captureForm();
   if(el.id==='brBranch'){drafts.clear();const b=branch(el.value);selection={branch:b?.key||'',type:b?(branchPermits(b.key).includes(selection.type)?selection.type:firstBranchPermit(b.key)):'',year:String(currentYear)};linkedSourceKey='';}
   if(el.id==='brType'){selection.type=el.value;linkedSourceKey='';}
   if(el.id==='brYear'){selection.year=el.value;}
   renderAdd();
  }
  if(el.dataset.brChart){chartTypes[el.dataset.brChart]=el.value;renderOverview();}if(el.id==='brShowValues'){showValues=el.checked;renderOverview();}
 });
 document.addEventListener('click',event=>{
  const remove=event.target.closest('[data-br-delete]');if(remove){const r=record(remove.dataset.brDelete);if(!r||busy||!data.canManage)return;if(!confirm('Delete this entire encoded record? It will be removed from Records and Dashboard. Stored files and history will be retained.'))return;const body=new FormData();body.set('action','delete_record');body.set('record_key',r.key);body.set('version',r.version);body.set('csrf_token',data.csrfToken);busy=true;api('permit_files.php',{method:'POST',body}).then(async()=>{await saved();message('Record deleted.');}).catch(e=>message(e.message,true)).finally(()=>{busy=false;});return;}

  const chooseStatus=event.target.closest('[data-br-select-status]');if(chooseStatus){selectedStatus=chooseStatus.dataset.brSelectStatus;if(!selectedStatus||selectedStatus==='No file/document')statusFilesOnly=false;page=1;renderRecords();return;}
  const targetStatus=event.target.closest('[data-br-status],[data-br-point],.br-summary-item'),status=targetStatus?(targetStatus.dataset.brStatus||statusFromLabel(targetStatus.dataset.brPoint||targetStatus.querySelector('span')?.textContent)):'';
  if(status){event.preventDefault();const box=targetStatus.closest('[data-br-record-type],a.br-document-box'),type=box?.dataset.brRecordType||(box?.getAttribute('href')?new URL(box.href,location.href).searchParams.get('type'):'')||filterState().type;selectedStatus=status;const filePanel=targetStatus.closest('.br-file-status-totals');statusFilesOnly=!!filePanel||targetStatus.closest('.br-graph-card')?.dataset.brGraphName==='Document File Status'||targetStatus.dataset.brFileStatus==='1'||targetStatus.dataset.brPoint==='Active Documents'||(targetStatus.closest('.br-graph-card')?.dataset.brGraphName!=='Permit Record Status'&&['Total Valid Documents','Total Expired Documents','Total Expiring Soon','Total Unknown Validity'].includes(targetStatus.dataset.brPoint||targetStatus.querySelector('span')?.textContent));if(mode==='history'){if(type)$('#brFilterType').value=type;page=1;renderRecords();}else location.href=viewURL(type);return;}

  const doc=event.target.closest('[data-br-record-type]'),year=event.target.closest('[data-br-record-year]');
  if(doc||year){if(doc)documentChosen=visibleTemplates().some(t=>t.key===doc.dataset.brRecordType);if(year)yearChosen=true;if(doc)$('#brFilterType').value=doc.dataset.brRecordType;if(year)$('#brFilterYear').value=year.dataset.brRecordYear;page=1;renderRecords();}

  const permitButton=event.target.closest('[data-br-file-type]');if(permitButton){const key=permitButton.dataset.brFileType;$('#brFilterType').value=$('#brFilterType').value===key?'':key;page=1;renderFilters();renderFiles();}
  const yearButton=event.target.closest('[data-br-year]');if(yearButton){$('#brFilterYear').value=yearButton.dataset.brYear;page=1;renderFilters();renderFiles();}
  const upload=event.target.closest('[data-br-upload]');if(upload)openUpload(upload.dataset.brUpload);
  const close=event.target.closest('[data-br-close]');if(close&&!busy)document.getElementById(close.dataset.brClose).close();
  const view=event.target.closest('[data-br-view]');if(view){const a=(mode==='files'?filtered():data.records).flatMap(r=>r.attachments).find(a=>a.id===view.dataset.brView);if(a){$('#brPreviewTitle').textContent=a.title;$('#brOfficeDownload').href=a.downloadUrl;$('#brPreviewBody').innerHTML=a.viewable?(a.format==='PDF'?'<iframe class="br-inline-preview br-pdf" title="'+esc(a.title)+'" src="'+esc(a.url)+'"></iframe>':'<img class="br-inline-preview br-image" src="'+esc(a.url)+'" alt="'+esc(a.title)+'">'):'<p>This format cannot be previewed in the browser. Download the file to open it in its associated app.</p>';$('#brPreviewInfo').showModal();}}
  const paging=event.target.closest('[data-br-page]');if(paging){page=Number(paging.dataset.brPage);if(mode==='files')renderFiles();if(mode==='history')renderRecords();}
 });

 let graphTooltip;
 function hideGraphTooltip(){if(graphTooltip)graphTooltip.hidden=true;}
 function showGraphTooltip(event){const card=event.target.closest('.br-graph-card');if(!card){hideGraphTooltip();return;}if(!graphTooltip){graphTooltip=document.createElement('div');graphTooltip.className='br-graph-tooltip';graphTooltip.id='brGraphTooltip';graphTooltip.setAttribute('role','tooltip');document.body.append(graphTooltip);}const mark=event.target.closest('[data-br-point]'),detail=mark?mark.dataset.brPoint+': '+mark.dataset.brValue:'';graphTooltip.textContent=(detail?detail+' · ':'')+card.dataset.brGraphName+(card.dataset.brGraphTotal!==undefined?' — Total: '+card.dataset.brGraphTotal:'');graphTooltip.hidden=false;const box=card.getBoundingClientRect(),x=Number.isFinite(event.clientX)?event.clientX:box.left,y=Number.isFinite(event.clientY)?event.clientY:box.top;graphTooltip.style.left=Math.max(8,Math.min(x+12,innerWidth-graphTooltip.offsetWidth-8))+'px';graphTooltip.style.top=Math.max(8,Math.min(y+12,innerHeight-graphTooltip.offsetHeight-8))+'px';}
 document.addEventListener('pointermove',showGraphTooltip);
 document.addEventListener('focusin',showGraphTooltip);
 document.addEventListener('focusout',hideGraphTooltip);
 document.addEventListener('pointerout',e=>{if(!e.relatedTarget?.closest?.('.br-graph-card'))hideGraphTooltip();});
 document.addEventListener('keydown',e=>{if(e.key==='Escape')hideGraphTooltip();});
 window.addEventListener('scroll',hideGraphTooltip,true);

 let importRows=[];
 function renderExchange(){ $('#brContent').innerHTML='<section class="br-card"><h2>Import Excel / PDF</h2><p>Use column headings: Branch Name, Permit Type, Year, Period, Supporting File, and the existing permit field labels. Use YYYY-MM-DD text for dates. Company and area are derived from the branch; supplied values must match. Up to 500 rows, 10 MB.</p><p>Each row needs its own matching scanned PDF or image. Preview first, then confirm. Binary XLS requires conversion to XLSX. PDFs require manual verification in New Entry.</p><form id="brImportPreview"><label>Workbook / PDF<input data-ordesk-file-preview="off" name="workbook" type="file" accept=".xlsx,.xls,.pdf" required></label><button class="pf-btn" type="submit">Validate and preview</button></form><div id="brImportRows"></div></section><section class="br-card"><h2>Export Excel</h2><label>Search records<input id="brExchangeSearch" type="search" value="'+esc(recordSearch)+'" placeholder="Search encoded details"></label><p>Export preserves all encoded fields and includes branch, company, area, permit, period, status and attachment details. Scanned files remain available through Records.</p><button class="pf-btn" id="brExportAll">Export all records</button><button class="pf-btn" id="brExportRecords">Export filtered records</button></section>'; }
 function exportExcel(rows){
  const labels=[...new Set(data.templates.flatMap(t=>t.fields.map(f=>f.label)))];
  const headers=['Branch Name','Branch Code','Legal Company','Area','Permit Type','Year','Period','Status','Supporting File','Record ID','Created','Updated',...labels,'Attachments'];
  const matrix=[headers,...rows.map(r=>{const b=branch(r.branchKey),t=template(r.typeKey),fields=new Map((r.template||t.fields).map(f=>[f.label,r.fields[f.key]||'']));return [b.name,b.code,b.companyName,b.area,t.name,r.year||'',r.period,statusOf(r),r.attachments.map(a=>a.title).join('; '),r.key,r.createdAt,r.updatedAt,...labels.map(l=>fields.get(l)||''),JSON.stringify(r.attachments.map(a=>({title:a.title,filename:a.originalFilename,url:new URL(a.downloadUrl,location.href).href,expiresOn:documentExpiryInfo(r,a).expiry,status:documentExpiryInfo(r,a).status})))];})];
  const xml='<?xml version="1.0"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Records"><Table>'+matrix.map(row=>'<Row>'+row.map(v=>'<Cell><Data ss:Type="String">'+esc(String(v??'').replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g,''))+'</Data></Cell>').join('')+'</Row>').join('')+'</Table></Worksheet></Workbook>';
  const url=URL.createObjectURL(new Blob([xml],{type:'application/vnd.ms-excel'})),link=document.createElement('a');link.href=url;link.download='ORDESK-records.xls';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
 }
 document.addEventListener('click',e=>{if(e.target.id==='brExportAll')exportExcel(data.records);if(e.target.id==='brExportRecords'){const term=recordSearch.toLowerCase();exportExcel(filtered().filter(r=>!term||JSON.stringify([branch(r.branchKey),template(r.typeKey)?.name,r.fields,r.year,r.period,statusOf(r)]).toLowerCase().includes(term)));}});
 document.addEventListener('submit',async e=>{
  if(e.target.id==='brImportPreview'){
   e.preventDefault();if(busy)return;const body=new FormData(e.target);body.set('action','preview_import');body.set('csrf_token',data.csrfToken);busy=true;
   try{const result=await api('permit_files.php',{method:'POST',body});if(result.manual){$('#brImportRows').innerHTML='<p>'+esc(result.message)+'</p><a class="pf-btn" href="permit_files.php?mode=add">Verify in New Entry</a>';return;}importRows=result.rows;$('#brImportRows').innerHTML='<form id="brConfirmImport"><h3>Preview · '+importRows.length+' rows</h3><p>Review all details and attach the matching scan to each valid row. Invalid rows cannot be imported. Confirmation saves each valid row independently and reports its result.</p>'+importRows.map((r,i)=>'<section class="br-card"><h4>Row '+r.row+' · '+esc(r.branch?.name||'Unknown branch')+' · '+esc(r.type?.name||'Unknown permit')+'</h4><p>'+esc(r.branch?.companyName)+' · '+esc(r.branch?.area)+' · '+esc(r.year)+' · '+esc(r.period)+'</p><dl>'+Object.entries(r.fields).map(([key,value])=>fieldHTML(r.type?.fields.find(f=>f.key===key)?.label||key,value)).join('')+'</dl>'+(r.errors.length?'<p class="br-form-error">'+esc(r.errors.join(' '))+'</p>':'<label>Supporting scan / PDF '+esc(r.attachment)+'<input data-ordesk-file-preview="off" data-import-file="'+i+'" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required></label>')+'<p id="brImportResult'+i+'" role="status"></p></section>').join('')+'<button class="pf-btn primary" type="submit" '+(!data.canManage?'disabled':'')+'>Confirm validated entries</button></form>';
   }catch(error){message(error.message,true);}finally{busy=false;}
  }
  if(e.target.id==='brConfirmImport'){
   e.preventDefault();if(busy)return;const form=e.target;busy=true;form.querySelector('button').disabled=true;let savedCount=0;
   try{for(let i=0;i<importRows.length;i++){const r=importRows[i];if(r.errors.length||r.saved)continue;const file=form.querySelector('[data-import-file="'+i+'"]')?.files[0];const output=$('#brImportResult'+i);try{if(!file)throw Error('Supporting scan required.');if(file.size>data.uploadRules.maxBytes||!/\.(pdf|jpe?g|png|webp)$/i.test(file.name))throw Error('Check supporting file type and size.');const body=new FormData();const values={action:'create_record',csrf_token:data.csrfToken,branch_key:r.branch.key,area:r.branch.area,company_key:companyKey(r.branch),type_key:r.type.key,year:r.year,record_period:r.period,attachment_year:r.year,document_name:r.type.name,fields:JSON.stringify(r.fields)};for(const [k,v]of Object.entries(values))body.set(k,v);body.set('document',file);await api('permit_files.php',{method:'POST',body});r.saved=true;savedCount++;output.textContent='Saved to Records.';}catch(error){output.textContent=error.message;}}message(savedCount+' entries saved. Review individual row results.');try{localStorage.setItem('ordesk-branch-records-updated',String(Date.now()));}catch(_){}data=await api('permit_files.php?data=1');}finally{busy=false;form.querySelector('button').disabled=false;}
  }
 });

 document.addEventListener('submit',async event=>{
  const form=event.target;if(!['brRecordForm','brUploadForm'].includes(form.id))return;event.preventDefault();if(busy)return;
  try{
   if(form.id==='brRecordForm'){
    const b=branch(selection.branch);
    if(!b||!selection.type)throw Error('Choose a branch and permit type.');
    if(b.mappingIssue)throw Error(b.mappingIssue);
    if(!data.periodReady)throw Error('Install migration V2.719 to create independent period records.');
    captureForm();
    const draft=drafts.get(draftKey())||{},result=await save(form,{action:'create_record',area:b.area,branch_key:b.key,company_key:companyKey(b),type_key:selection.type,source_record_key:sourceRecord()?.key||'',year:draft.year||selection.year,record_period:form.elements.record_period.value,attachment_year:draft.year||selection.year,fields:JSON.stringify(draft.fields||{})});
    if(result){const year=draft.year||selection.year;await saved();location.href='permit_files.php?mode=files&area='+encodeURIComponent(b.area)+'&branch='+encodeURIComponent(b.key)+'&year='+encodeURIComponent(year)+'&type='+encodeURIComponent(selection.type)+'&record='+encodeURIComponent(result.key);}
   }else if(form.id==='brUploadForm'){
    const current=record(form.elements.record_key.value);if(!current)throw Error('Selected record is no longer available. Refresh and try again.');
    const result=await save(form,{action:'upload_attachment',record_key:current.key});
    if(result){$('#brUpload').close();await saved();}

   }
  }catch(e){message(e.message,true);const error=form.querySelector('.br-form-error');if(error)error.textContent=e.message;}
 });
 $('#brRefresh').onclick=()=>{if(!busy){captureForm();refresh(true);}};
 $('#brClearFilters')?.addEventListener('click',()=>{documentChosen=false;yearChosen=false;selectedStatus='';statusFilesOnly=false;document.querySelectorAll('.br-filters select').forEach(el=>el.value='');page=1;render();});
 $('#brReport')?.addEventListener('click',downloadReport);$('#brUpload').addEventListener('cancel',e=>{if(busy)e.preventDefault();});
 $('#brPreviewInfo').addEventListener('close',()=>{$('#brPreviewBody').innerHTML='';});
 window.addEventListener('ordesk-bulk-uploaded',()=>{if(mode==='add')message('Documents uploaded. Refresh before encoding another entry.');else if(!busy)refresh();});
 window.addEventListener('storage',e=>{if(e.key==='ordesk-branch-records-updated'&&!busy){if(mode==='add')message('Permit Files changed in another tab. Refresh before saving.');else refresh(true);}});
 setInterval(()=>{if(!busy&&['overview','history'].includes(mode)&&!document.hidden)refresh();},30000);
 (async()=>{if(await refresh()){if(['history','overview'].includes(mode)){restoreView();render();if(mode==='history'&&new URLSearchParams(location.search).has('type'))$('#brRecordResults')?.focus({preventScroll:true});if(mode==='history'){const wanted=new URLSearchParams(location.search).get('view_document');if(wanted)document.querySelector('[data-br-view="'+CSS.escape(wanted)+'"]')?.click();}}if(mode==='files'){const params=new URLSearchParams(location.search),b=branch(params.get('branch'));if(b&&b.area===params.get('area')){$('#brFilterArea').value=b.area;renderFilters();$('#brFilterBranch').value=b.key;renderFilters();$('#brFilterYear').value=params.get('year')||'';renderFilters();$('#brFilterType').value=params.get('type')||'';renderFilters();renderFiles();}}if(mode==='add'){const params=new URLSearchParams(location.search),r=record(params.get('record')),b=r?branch(r.branchKey):branch(params.get('branch'));if(r&&b){selection={branch:b.key,type:r.typeKey,year:r.year?String(r.year):String(currentYear)};linkedSourceKey=r.key;renderAdd();}else if(b){selection={branch:b.key,type:firstBranchPermit(b.key),year:String(currentYear)};renderAdd();}}}})();
})();
