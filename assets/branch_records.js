/* patch-v2.751: per-document expiry and category-first Bulk Entry integration. */
'use strict';
(() => {
 const $=s=>document.querySelector(s),esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const mode=document.body.dataset.brMode,currentYear=new Date().getFullYear(),pageSize=10;
 let data=null,busy=false,page=1,selection={branch:'',type:'',year:String(currentYear)},linkedSourceKey='',drafts=new Map();
 // V2.912 overview view state lives here (not in the re-rendered HTML) so the 30 s refresh keeps it.
 let activeTab='overview',kpiFilter='all',expiryChip='all',sortKey='score',sortDir='asc',coverageSort='missing',problemsOnly=false,heatOpen=null,heatDoc=null;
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
  try{data=await api('permit_files.php?data=1');$('#brSetup').hidden=data.schemaReady;render();if(mode==='overview'&&$('#brUpdated'))$('#brUpdated').textContent='Live · last updated '+new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'})+' · refreshes every 30 seconds';if(announce)message('Records and Overview counts refreshed.');else message('');return true;}catch(e){message(e.message,true);if(mode==='overview'&&!data)$('#brContent').innerHTML='<div class="br-card br-error-card" role="alert"><h2>The dashboard could not load</h2><p>'+esc(e.message)+'</p><button type="button" class="pf-btn primary" data-br-retry>Refresh</button></div>';return false;}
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
 // V2.948: every date shows as "December 31 2026"; non-date text is left alone.
 function longDate(iso){const m=/^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso||''));return m?['January','February','March','April','May','June','July','August','September','October','November','December'][Number(m[2])-1]+' '+Number(m[3])+' '+m[1]:String(iso||'');}
 function showDate(value){const iso=calendarValue(value);return iso?longDate(iso):String(value??'');}
 function fieldHTML(label,value){
  const shown=value===null||value===undefined||value===''?'—':isDateField(label)?showDate(value):value;
  return '<div><dt>'+esc(label)+'</dt><dd>'+esc(shown)+'</dd></div>';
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
 function reminderDate(iso){return longDate(iso);}
 function renewalReminder(r){const info=expiryInfo(r);if(info.status!=='Expiring soon')return '';return '<p class="br-expiry-note" role="note">Reminder: expires '+esc(reminderDate(info.expiry))+' ('+(info.days===0?'today':info.days+' days remaining')+').</p>';}
 function renewalReminderPanel(records){const count=records.reduce((n,r)=>n+r.attachments.filter(a=>!a.superseded&&documentExpiryInfo(r,a).status==='Expiring soon').length,0);if(!count)return '';const params=new URLSearchParams(viewURL(filterState().type).split('?')[1]);params.set('status','Expiring soon');params.set('files_only','1');return '<div class="br-expiry-notice" role="note"><span><strong>Reminder:</strong> '+count+' document'+(count===1?'':'s')+' expire'+(count===1?'s':'')+' within 3 months.</span><span class="br-notice-actions"><a href="permit_files.php?'+esc(params.toString())+'">View documents</a><button type="button" class="pf-btn small" data-br-goto="expiry">Open expiry timeline</button></span></div>';}
 function analytics(asOf=manilaToday()){
  const f=filterState(),rows=filtered(),hist=asOf!==manilaToday(),byBranch=new Map(),recBy=new Map();data.records.forEach(r=>{(recBy.get(r.branchKey)||recBy.set(r.branchKey,[]).get(r.branchKey)).push(r);});rows.forEach(r=>{if(r.period!=='past'&&r.period!=='upcoming')(byBranch.get(r.branchKey)||byBranch.set(r.branchKey,[]).get(r.branchKey)).push(r);});const onFile=r=>r.attachments.length&&(!hist||r.attachments.some(x=>String(x.createdAt||'').slice(0,10)<=asOf)),branches=data.branches.filter(b=>(!f.branch||b.key===f.branch)&&(!f.area||b.area===f.area)&&(!f.company||companyKey(b)===f.company));
  const results=branches.map(b=>{
   const required=new Set([...Object.keys(b.sources||{}),...(recBy.get(b.key)||[]).map(r=>r.typeKey)].filter(k=>visibleTemplates().some(t=>t.key===k)&&(!f.type||k===f.type)));
   const active=byBranch.get(b.key)||[];
   const counts={existing:0,missing:0,valid:0,expired:0,soon:0,unknown:0,details:0},cells={};
   for(const key of required){const candidates=active.filter(r=>r.typeKey===key&&onFile(r)).sort((a,b)=>(Number(b.year||0)-Number(a.year||0))||String(b.updatedAt).localeCompare(String(a.updatedAt)));const r=candidates[0];if(!r){counts.missing++;cells[key]='missing';continue;}counts.existing++;if(hasDocumentDetails(r))counts.details++;const status=expiryInfo(r,asOf).status,cell=status==='Valid'?'valid':status==='Expired'?'expired':status==='Expiring soon'?'soon':'unknown';counts[cell]++;cells[key]=cell;}
   // cells: typeKey -> status for required types only (not-required types are absent); score = valid of required.
   return {b,required:required.size,...counts,cells,score:required.size?Math.round(counts.valid/required.size*100):null};
  });
  const sum=k=>results.reduce((n,r)=>n+r[k],0);return {results,sum,rows};
 }
 // V2.915 6 points: 5 previous Manila month ends + today (today reuses a). Call once per render.
 function trendSeries(a){
  const today=manilaToday(),[y,m]=today.split('-').map(Number),pt=(d,x)=>({d,missing:x.sum('missing'),expired:x.sum('expired'),soon:x.sum('soon')});
  return [5,4,3,2,1].map(i=>{const d=new Date(Date.UTC(y,m-i,0)).toISOString().slice(0,10);return pt(d,analytics(d));}).concat(pt(today,a));
 }
 function statusFromLabel(label){return ({'Valid':'Valid','Expired':'Expired','Expiring soon':'Expiring soon','Unknown validity':'Unknown validity','Unknown Validity':'Unknown validity','Active Documents':'Active','Total Valid Documents':'Valid','Total Expired Documents':'Expired','Total Valid Permits/Documents':'Valid','Total Expired Permits/Documents':'Expired','Total Expiring Soon':'Expiring soon','Total Unknown Validity':'Unknown validity','Missing file':'No file/document'})[label]||'';}
 function statusSelectorHTML(){return '<h3>Document status</h3><div class="br-year-buttons br-status-filters">'+['','Active','Valid','Expired','Expiring soon','Unknown validity','No file/document'].map(status=>'<button type="button" class="pf-btn small" data-br-select-status="'+status+'" aria-pressed="'+(selectedStatus===status)+'">'+(status||'All statuses')+'</button>').join('')+'</div>';}
 document.addEventListener('keydown',e=>{if(!['Enter',' '].includes(e.key))return;const target=e.target.closest('[data-br-status],[data-br-point],.br-summary-item');if(target&&(target.dataset.brStatus||statusFromLabel(target.dataset.brPoint||target.querySelector('span')?.textContent))){e.preventDefault();target.click();}});
 function statusBadge(r){const status=statusOf(r),style=status==='Expired'?'expired':status==='Expiring soon'?'soon':status==='Valid'?'valid':'unknown',label=status==='Expired'?'Expired':status==='Expiring soon'?'Expiring soon':status==='Valid'?'Valid':'Unknown validity';return '<span class="br-status br-status-'+style+'">'+label+'</span>'+renewalReminder(r);}
 function statusCounts(records){const noFiles=records.filter(r=>r.attachments.length===0).length;const counts={'Expired':0,'Expiring soon':0,'Valid':0,'Unknown validity':0};for(const r of records)counts[statusOf(r)]++;return '<span class="br-doc-statuses"><span class="br-status br-status-expired" data-br-status="Expired" role="button" tabindex="0">Expired '+counts.Expired+'</span><span class="br-status br-status-soon" data-br-status="Expiring soon" role="button" tabindex="0">Expiring soon '+counts['Expiring soon']+'</span><span class="br-status br-status-valid" data-br-status="Valid" role="button" tabindex="0">Valid '+counts.Valid+'</span>'+(counts['Unknown validity']?'<span class="br-status br-status-unknown" data-br-status="Unknown validity" role="button" tabindex="0">Unknown validity '+counts['Unknown validity']+'</span>':'')+'<span class="br-status br-status-unknown" data-br-status="No file/document" role="button" tabindex="0">No file/document '+noFiles+'</span></span>';}
 let viewRestored=false,documentChosen=false,yearChosen=false,selectedStatus='',statusFilesOnly=false;
 function viewURL(type,modeName='history'){const params=new URLSearchParams({mode:modeName});const f=filterState();for(const key of ['branch','company','area','year'])if(f[key])params.set(key,f[key]);if(type)params.set('type',type);else if(documentChosen)params.set('documents','all');if(yearChosen&&!f.year)params.set('all_years','1');if(selectedStatus)params.set('status',selectedStatus);if(statusFilesOnly)params.set('files_only','1');if(modeName==='history'){const incoming=new URLSearchParams(location.search),focused=record(incoming.get('record'));if(focused&&focused.typeKey===type&&focused.branchKey===f.branch&&(!f.year||String(focused.year)===f.year)){params.set('record',focused.key);const view=incoming.get('view_document');if(view&&focused.attachments.some(a=>a.id===view))params.set('view_document',view);}}return 'permit_files.php?'+params.toString();}
 function rememberView(){if(!viewRestored||!['overview','history'].includes(mode))return;const f=filterState();try{sessionStorage.setItem('ordesk-permit-view',JSON.stringify(f));}catch(_){}history.replaceState(null,'',viewURL(f.type,mode));}
 function restoreView(){const params=new URLSearchParams(location.search);selectedStatus=['Valid','Expired','Expiring soon','Unknown validity','Active','No file/document'].includes(params.get('status'))?params.get('status'):'';statusFilesOnly=!!selectedStatus&&selectedStatus!=='No file/document'&&params.get('files_only')==='1';documentChosen=visibleTemplates().some(t=>t.key===params.get('type'));yearChosen=params.has('year')||params.has('all_years');for(const key of ['area','company','branch','type','year']){const el=$('#brFilter'+key[0].toUpperCase()+key.slice(1));if(el)el.value=params.get(key)||'';}renderFilters();viewRestored=true;}
 function hasDocumentDetails(r){return (r.template||template(r.typeKey)?.fields||[]).some(f=>{if(f.shared||/^(?:AREA|BRANCH NAME|BRANCH CODE|COMPANY NAME|LEGAL COMPANY|ADDRESS|DOCUMENT NAME|DOCUMENT TYPE|PERMIT TYPE|YEAR)$/i.test(String(f.label).trim()))return false;const value=String(r.fields?.[f.key]??'').trim();return value!==''&&!/^(?:[-—–]+|n\/?a|not applicable|null)$/i.test(value);});}
 // V2.912 Documents tab coverage: branches that require a type vs branches with it on file (from analytics().cells).
 function coverageOf(a,key){const need=a.results.filter(x=>x.cells[key]).length,have=a.results.filter(x=>x.cells[key]&&x.cells[key]!=='missing').length;return {need,have,missing:need-have,pct:need?Math.round(have/need*100):null};}
 function coverageOrder(a){const list=visibleTemplates().map(t=>({t,c:coverageOf(a,t.key)}));list.sort((p,q)=>coverageSort==='name'?p.t.name.localeCompare(q.t.name):coverageSort==='coverage'?(p.c.pct??101)-(q.c.pct??101)||p.t.name.localeCompare(q.t.name):q.c.missing-p.c.missing||p.t.name.localeCompare(q.t.name));return list.map(x=>x.t);}
 function coverageHTML(c){return '<span class="br-coverage"><span class="br-score-bar" aria-hidden="true"><i style="width:'+(c.pct||0)+'%"></i></span>'+(c.need?'On file at '+c.have+' of '+c.need+' branches · '+c.pct+'% · '+c.missing+' missing':'Not required for these filters')+'</span>';}
 function documentBoxes(records,dashboard=false,a=null){const selected=filterState().type;return '<div class="br-document-grid">'+(!dashboard?'<button class="br-document-box" type="button" data-br-record-type="" aria-pressed="'+false+'"><span>Clear selection</span><strong class="br-doc-count">'+records.reduce((n,r)=>n+r.attachments.length,0)+'</strong></button>':'')+(dashboard&&a?coverageOrder(a):visibleTemplates()).map(t=>{const count=records.filter(r=>r.typeKey===t.key).reduce((n,r)=>n+r.attachments.length,0),active=selected===t.key;return dashboard?'<a class="br-document-box" href="'+esc(viewURL(t.key))+'" '+(active?'aria-current="true"':'')+'><span>'+esc(t.name)+'</span><strong class="br-doc-count" aria-label="'+count+' existing documents">'+count+'</strong>'+'<span class="br-detail-count">With details: '+records.filter(r=>r.typeKey===t.key&&hasDocumentDetails(r)).length+'</span>'+(a?coverageHTML(coverageOf(a,t.key)):'')+statusCounts(records.filter(r=>r.typeKey===t.key))+'</a>':'<button class="br-document-box" type="button" data-br-record-type="'+esc(t.key)+'" aria-pressed="'+active+'"><span>'+esc(t.name)+'</span><strong class="br-doc-count" aria-label="'+count+' existing documents">'+count+'</strong>'+statusCounts(records.filter(r=>r.typeKey===t.key))+'</button>';}).join('')+'</div>';}
 /* V2.910 Status graphs: one Charges bar design. Status is as of today, so the x-axis is the status (no period picker); only Bar style is offered. */
 const STATUS_STYLE_KEY='ordesk-permit-status-style',statusOpen=new Set(),statusCharts=[];
 const GRAPH_COLORS={completion:['#3b70d9','#22a75a','#e05c65'],files:['#3b70d9','#22a75a','#e05c65'],status:['#22a75a','#e8ad32','#e05c65','#8b9db5']};
 const axisLabel=label=>label.replace(/^Total /,'').replace(/ (Permits\/)?Documents$/,'');
 function svgNode(tag,attrs,text){const n=document.createElementNS('http://www.w3.org/2000/svg',tag);for(const k in attrs)n.setAttribute(k,String(attrs[k]));if(text!==undefined)n.textContent=text;return n;}
 function barStyleSelect(attr){return '<label class="adir-tool"><span>Bar style</span><select '+attr+'>'+window.ORDESKAuditDirectory.BAR_STYLES.map(([v,l])=>'<option value="'+esc(v)+'">'+esc(l)+'</option>').join('')+'</select></label>';}
 function graphOptions(name){return uploadsReady()?'<details class="br-docs-options" data-br-graph-options="'+esc(name)+'"><summary class="pf-btn small">Graph Options</summary><div class="br-docs-options-body">'+barStyleSelect('data-br-graph-style')+'</div></details>':'';}
 function dashboardChart(values,kind,total=values.reduce((n,v)=>n+v.value,0)){
  const colors=kind==='branches'?values.map(()=>'#3b70d9'):GRAPH_COLORS[kind]||GRAPH_COLORS.status;
  statusCharts.push({values,colors});
  return (uploadsReady()?'<div data-br-status-chart="'+(statusCharts.length-1)+'"></div>':'<p class="pf-empty">This chart could not load. Refresh the page.</p>')+'<p class="br-chart-sum">Total: <strong>'+total+'</strong></p><div class="br-graph-key">'+values.map((v,i)=>'<span><i class="br-chart-swatch" style="background:'+esc(colors[i])+'"></i>'+esc(v.label)+' <strong>'+v.value+'</strong></span>').join('')+'</div>';
 }
 function drawStatusBars(host,chart,style){
  const AD=window.ORDESKAuditDirectory,values=chart.values,W=440,H=230,left=40,right=W-14,top=24,base=H-36,slot=(right-left)/values.length,bw=Math.min(56,slot*.5),scale=AD.niceScale(Math.max(...values.map(v=>v.value))),y=v=>base-v/scale.top*(base-top);
  const svg=svgNode('svg',{class:'br-dashboard-chart',viewBox:'0 0 '+W+' '+H,role:'img','aria-label':values.map(v=>v.label+': '+v.value).join(', ')});
  for(let v=0;v<=scale.top;v+=scale.step)svg.append(svgNode('line',{x1:left,x2:right,y1:y(v),y2:y(v),stroke:'#e3eaf4'}),svgNode('text',{x:left-8,y:y(v)+4,'text-anchor':'end',class:'br-axis-text'},v));
  const face={left,right,zero:base},items=[],bars=[];
  values.forEach((v,i)=>{
   const x1=left+slot*i+(slot-bw)/2,t=y(v.value),g=svgNode('g',{'data-br-point':v.label,'data-br-value':v.value,tabindex:0,'aria-label':v.label+': '+v.value});
   // Transparent hit area keeps zero-value bars clickable/focusable like the old chart.
   g.append(svgNode('rect',{x:x1,y:Math.min(t,base-13),width:bw,height:Math.max(base-t,13),fill:'transparent'}));svg.append(g);
   const d=v.value?AD.drawBar(g,style,x1,x1+bw,t,base,chart.colors[i],{},svgNode('title',{},v.label+': '+v.value),face):0;
   // Axis label: one line if it fits the slot, else split at the last space; shrink (min 7) so 10+ categories never overlap.
   const full=axisLabel(v.label),cut=full.lastIndexOf(' '),room=slot-4,parts=full.length*6<=room||cut<0?[full]:[full.slice(0,cut),full.slice(cut+1)],size=Math.max(7,Math.min(10,room/(Math.max(...parts.map(p=>p.length))*.6)));
   const lbl=svgNode('text',{x:x1+bw/2,y:base+16,'text-anchor':'middle',class:'br-axis-text',style:'font-size:'+size.toFixed(1)+'px'});
   parts.forEach((p,k)=>lbl.append(svgNode('tspan',{x:x1+bw/2,dy:k?size*1.15:0},p)));lbl.append(svgNode('title',{},full));svg.append(lbl);
   bars.push({left:x1,right:x1+bw+d,top:t-d,bottom:base});
   items.push({node:svgNode('text',{'text-anchor':'middle',fill:'#234b7c','font-size':12,'font-weight':650,stroke:'#fff','stroke-width':3,'stroke-linejoin':'round','paint-order':'stroke'},v.value),x:x1+(bw+d)/2,y:t-d,width:String(v.value).length*7+6,height:14,negative:false});
  });
  const layout=window.ORDESKChargesGraphChoices.layoutLabels(items,bars,{left,right,top:8,bottom:base});
  items.forEach(item=>{const p=layout.positions.get(item.node);if(p){item.node.setAttribute('x',p.x);item.node.setAttribute('y',p.y);svg.append(item.node);}});
  host.replaceChildren(svg);
 }
 function mountStatusCharts(){
  if(!uploadsReady())return;
  const AD=window.ORDESKAuditDirectory;let styles={};try{styles=JSON.parse(sessionStorage.getItem(STATUS_STYLE_KEY)||'{}')||{};}catch(_){}
  document.querySelectorAll('[data-br-graph-options]').forEach(options=>{
   const name=options.dataset.brGraphOptions,select=options.querySelector('select'),host=options.closest('.br-graph-card').querySelector('[data-br-status-chart]');if(!host)return;
   const draw=()=>drawStatusBars(host,statusCharts[host.dataset.brStatusChart],AD.barStyleOf(styles[name]));
   select.value=AD.barStyleOf(styles[name]);options.open=statusOpen.has(name);
   select.addEventListener('change',()=>{styles[name]=AD.barStyleOf(select.value);try{sessionStorage.setItem(STATUS_STYLE_KEY,JSON.stringify(styles));}catch(_){}draw();});
   options.addEventListener('toggle',()=>{if(options.open)statusOpen.add(name);else statusOpen.delete(name);});
   draw();
  });
 }

 // V2.912 compliance ring: record-level statuses of required documents (same basis as "Permit Record Status").
 const RING=[['valid','Valid','#22a75a'],['soon','Expiring soon','#e8ad32'],['expired','Expired','#e05c65'],['unknown','Unknown validity','#8b9db5'],['missing','Missing','#cdd8e6']];
 function ringHTML(a){
  const required=a.sum('required'),C=2*Math.PI*46,pct=required?Math.round(a.sum('valid')/required*100):null;let at=0;
  const arcs=required?RING.map(([k,,color])=>{const len=a.sum(k)/required*C,arc=len?'<circle cx="60" cy="60" r="46" fill="none" stroke="'+color+'" stroke-width="14" stroke-dasharray="'+len.toFixed(2)+' '+(C-len).toFixed(2)+'" stroke-dashoffset="'+(-at).toFixed(2)+'" transform="rotate(-90 60 60)"/>':'';at+=len;return arc;}).join(''):'';
  const label='Compliance score '+(pct===null?'not available':pct+'% valid')+': '+RING.map(([k,l])=>l+' '+a.sum(k)).join(', ')+', of '+required+' required documents';
  return '<figure class="br-ring"><svg viewBox="0 0 120 120" role="img" aria-label="'+esc(label)+'"><circle cx="60" cy="60" r="46" fill="none" stroke="#eef3f9" stroke-width="14"/>'+arcs+'<text x="60" y="62" text-anchor="middle" class="br-ring-value">'+(pct===null?'—':pct+'%')+'</text><text x="60" y="80" text-anchor="middle" class="br-ring-label">valid</text></svg><figcaption><strong>Compliance score</strong><span>of '+required+' required document'+(required===1?'':'s')+'</span><ul class="br-ring-key">'+RING.map(([k,l,color])=>'<li><i style="background:'+color+'"></i>'+esc(l)+' <strong>'+a.sum(k)+'</strong></li>').join('')+'</ul></figcaption></figure>';
 }
 function summaryTotalsChart(head,more,a,trend){
  const tile=([label,value,title])=>'<article class="br-summary-kpi" data-br-point="'+esc(label)+'" data-br-value="'+value+'" tabindex="0" aria-label="'+esc(label)+': '+value+'"'+(title?' title="'+esc(title)+'"':'')+'><span>'+esc(label)+'</span><strong>'+value+'</strong></article>';
  const branches=head[0][1],kpis=['all','missing','expired','soon'],areas=new Set(a.results.map(r=>r.b.area).filter(Boolean)).size,withMissing=a.results.filter(r=>r.missing).length;
  const help=[areas+' area'+(areas===1?'':'s'),'Across '+withMissing+' branch'+(withMissing===1?'':'es'),'Renew as soon as possible','Within the next 3 months'];
  const since=trend?reminderDate(trend[4].d):'';
  // V2.915 trend tiles: spark line + badge (Missing/Expired up = bad, Soon up = warn, down = good, zero = flat).
  const trendBit=i=>{if(!trend||!i)return {svg:'',badge:'',say:''};const k=kpis[i],v=trend.map(p=>p[k]),d=v[5]-v[4],lo=Math.min(...v),hi=Math.max(...v),pts=v.map((n,j)=>(j*12.8).toFixed(1)+','+(hi===lo?10:(18-(n-lo)/(hi-lo)*16).toFixed(1))).join(' '),last=pts.split(' ')[5].split(','),cls=!d?'flat':d<0?'good':i===3?'warn':'bad';return {svg:'<svg class="br-spark" viewBox="0 0 66 20" aria-hidden="true" focusable="false"><polyline points="'+pts+'" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/><circle cx="'+last[0]+'" cy="'+last[1]+'" r="2" fill="currentColor"/></svg>',badge:'<b class="br-trend br-trend-'+cls+'">'+(d?'<i aria-hidden="true">'+(d>0?'↑':'↓')+'</i>'+Math.abs(d):'No change')+'</b>',say:'. '+(d>0?'Up '+d:d<0?'Down '+-d:'No change')+' since '+since};};
  const headline=([label,value],i)=>{const t=trendBit(i);return '<button type="button" class="br-summary-kpi br-headline" data-br-kpi="'+kpis[i]+'" aria-label="'+esc(label)+': '+value+'. Show in Branches tab'+esc(t.say)+'"><span>'+esc(label)+'</span><strong>'+value+'</strong>'+t.badge+t.svg+'<em class="br-kpi-help">'+esc(help[i])+'</em>'+(i||!branches?'':'<em class="br-kpi-help">'+withMissing+' with missing documents</em>')+'<small>'+(i?'Show branches':'View all branches')+' &rarr;</small></button>';};
  return '<section class="br-card br-graph-card br-summary-metrics" data-report-card="Summary KPIs" data-br-graph-name="Summary Totals"><h2>Summary Totals</h2><div class="br-summary-top">'+ringHTML(a)+'<div class="br-summary-kpi-grid br-summary-head">'+head.map(headline).join('')+'</div></div>'+(trend?'<p class="br-trend-note">Trends compare with '+esc(since)+'. Based on documents on file now; deleted files and edited dates are not reconstructed.</p>':'')+(branches?'':'<div class="pf-empty br-empty-state"><p>No branches match these filters.</p><button type="button" class="pf-btn small" data-br-clear>Clear filters</button></div>')+'<h3 class="br-sr">More totals</h3><div class="br-summary-kpi-grid br-summary-more">'+more.map(tile).join('')+'</div></section>';
 }
 /* V2.909 Documents Uploaded: Charges period picker + bar, shared from audit_directory_insights.js / charges_overview.js (loaded on overview only). */
 const MONTH_NAMES=['January','February','March','April','May','June','July','August','September','October','November','December'],UPLOAD_KEY='ordesk-permit-docs-uploaded',uploadUi={options:false};
 const uploadsReady=()=>{const AD=window.ORDESKAuditDirectory;return !!(AD&&AD.mountPeriods&&AD.drawBar&&AD.periodCaption&&AD.niceScale&&window.ORDESKChargesGraphChoices?.layoutLabels);};
 // Period rows in the audit_directory_history.php shape, counted from non-superseded upload dates (createdAt YYYY-MM).
 function uploadModel(rows){
  const now=new Date(),y=now.getFullYear(),m=now.getMonth()+1,pad=n=>String(n).padStart(2,'0'),counts={},years=new Set([y]);
  rows.forEach(r=>(r.attachments||[]).forEach(a=>{const k=String(a.createdAt||'').slice(0,7);if(!a.superseded&&/^\d{4}-\d{2}$/.test(k)){counts[k]=(counts[k]||0)+1;years.add(Number(k.slice(0,4)));}}));
  const row=(yy,first,last,label,full)=>{let value=0;for(let i=first;i<=last;i++)value+=counts[yy+'-'+pad(i)]||0;return {id:yy+'-'+pad(first),label,full,end:yy+'-'+pad(last)+'-'+pad(new Date(yy,last,0).getDate()),state:yy*12+last<y*12+m?'past':yy*12+first>y*12+m?'future':'current',value};};
  const list=[...years].sort((p,q)=>p-q),periods={monthly:{},quarterly:{},yearly:list.map(yy=>({...row(yy,1,12,String(yy),String(yy)),id:String(yy)}))};
  list.forEach(yy=>{periods.monthly[yy]=MONTH_NAMES.map((name,i)=>row(yy,i+1,i+1,name,name+' '+yy));periods.quarterly[yy]=[1,2,3,4].map(q=>row(yy,q*3-2,q*3,'Q'+q,'Q'+q+' '+yy));});
  return {years:list,year:y,today:y+'-'+pad(m)+'-'+pad(now.getDate()),periods};
 }
 function uploadsCard(){
  if(!uploadsReady())return '<section class="br-card br-docs-card"><h2>Documents Uploaded</h2><p class="pf-empty">The Documents Uploaded chart could not load. Refresh the page.</p></section>';
  return '<section class="br-card br-docs-card" id="brDocsCard" data-report-card="Documents Uploaded"><div class="br-docs-head"><div><h2>Documents Uploaded</h2><p class="br-graph-sub">Files uploaded per period, all document types.</p></div><details class="br-docs-options"><summary class="pf-btn small">Graph Options</summary><div class="br-docs-options-body">'+barStyleSelect('data-br-docs-style')+'<label class="adir-tool"><input type="checkbox" data-br-docs-values> Show values on bars</label><label class="adir-tool"><input type="checkbox" data-br-docs-avg> Show average line</label><div class="adir-tool br-swatches" role="group" aria-label="Bar color"><span>Bar color</span>'+BAR_COLORS.map(([c,l])=>'<button type="button" class="br-swatch" data-br-swatch="'+esc(c)+'" aria-pressed="false" aria-label="'+esc(l)+'" title="'+esc(l)+'" style="--br-swatch:'+esc(c)+'"></button>').join('')+'</div></div></details></div><div class="br-docs-periods" data-br-docs-periods></div><p class="br-muted-note" data-br-docs-caption></p><p class="br-muted-note br-partial-note" data-br-docs-partial hidden>Current period is still in progress.</p><dl class="br-stat-strip" data-br-docs-stats></dl><div data-br-docs-chart></div></section>';
 }
 // V2.912 Retail-only bar color/values/average choice; the period state stays in ordesk-permit-docs-uploaded.
 const BAR_COLOR_KEY='ordesk-permit-bar-color',BAR_COLORS=[['#3b70d9','Blue'],['#16a180','Teal'],['#e8ad32','Amber'],['#6b7c93','Slate']];
 function barPrefs(){let p=null;try{p=JSON.parse(sessionStorage.getItem(BAR_COLOR_KEY)||'null');}catch(_){}p=p&&typeof p==='object'?p:{};return {color:BAR_COLORS.some(([c])=>c===p.color)?p.color:BAR_COLORS[0][0],showValues:p.showValues!==false,showAvg:p.showAvg===true};}
 function uploadStats(rows){
  if(!rows.length)return '';
  const total=rows.reduce((n,r)=>n+r.value,0),high=rows.reduce((m,r)=>r.value>m.value?r:m,rows[0]),last=rows[rows.length-1],prev=rows[rows.length-2];
  const change=!prev||!prev.value?'n/a':(last.value>=prev.value?'+':'')+Math.round((last.value-prev.value)/prev.value*100)+'%';
  return [['Total',total],['Average per period',(total/rows.length).toFixed(1)],['Highest',high.value+' · '+high.full],['Change vs previous',change+(prev?' · '+prev.full+' to '+last.full:'')]].map(([k,v])=>'<div><dt>'+esc(k)+'</dt><dd>'+esc(v)+'</dd></div>').join('');
 }
 function drawUploads(host,rows,style,prefs=barPrefs()){
  if(!rows.length){host.innerHTML='<p class="pf-empty">None selected. Choose periods in Graph Options.</p>';return;}
  const total=rows.reduce((n,r)=>n+r.value,0);
  if(!total){host.innerHTML='<p class="pf-empty">No documents were uploaded in the selected periods.</p>';return;}
  const AD=window.ORDESKAuditDirectory,node=svgNode;
  const W=Math.max(640,rows.length*80),H=270,left=46,right=W-18,top=26,base=H-44,slot=(right-left)/rows.length,bw=Math.min(52,slot*.56),scale=AD.niceScale(Math.max(...rows.map(r=>r.value))),y=v=>base-v/scale.top*(base-top);
  const svg=node('svg',{class:'br-docs-chart',viewBox:'0 0 '+W+' '+H,role:'img','aria-label':'Documents uploaded: '+rows.map(r=>r.full+' '+r.value).join(', ')});
  for(let v=0;v<=scale.top;v+=scale.step)svg.append(node('line',{x1:left,x2:right,y1:y(v),y2:y(v),stroke:'#e3eaf4'}),node('text',{x:left-8,y:y(v)+4,'text-anchor':'end',class:'br-axis-text'},v));
  const face={left,right,zero:base},items=[],bars=[];
  rows.forEach((r,i)=>{
   const x1=left+slot*i+(slot-bw)/2,t=y(r.value),d=AD.drawBar(svg,style,x1,x1+bw,t,base,prefs.color,{},node('title',{},r.full+': '+r.value+' documents'),face);
   svg.append(node('text',{x:x1+bw/2,y:base+18,'text-anchor':'middle',class:'br-axis-text'},r.label));
   bars.push({left:x1,right:x1+bw+d,top:t-d,bottom:base});
   items.push({node:node('text',{'text-anchor':'middle',fill:'#234b7c','font-size':12,'font-weight':650,stroke:'#fff','stroke-width':3,'stroke-linejoin':'round','paint-order':'stroke'},r.value),x:x1+(bw+d)/2,y:t-d,width:String(r.value).length*7+6,height:14,negative:false});
  });
  if(prefs.showAvg){const avg=total/rows.length,ay=y(avg);svg.append(node('line',{x1:left,x2:right,y1:ay,y2:ay,stroke:'#234b7c','stroke-width':1.5,'stroke-dasharray':'6 4'}),node('text',{x:right,y:ay-6,'text-anchor':'end',fill:'#234b7c','font-size':11,'font-weight':650,stroke:'#fff','stroke-width':3,'paint-order':'stroke'},'Average '+avg.toFixed(1)));}
  if(prefs.showValues){const layout=window.ORDESKChargesGraphChoices.layoutLabels(items,bars,{left,right,top:8,bottom:base});
  items.forEach(item=>{const p=layout.positions.get(item.node);if(p){item.node.setAttribute('x',p.x);item.node.setAttribute('y',p.y);svg.append(item.node);}});}
  host.replaceChildren(svg);host.insertAdjacentHTML('beforeend','<p class="br-chart-sum">Total: <strong>'+total+'</strong> documents</p>');
 }
 function mountUploads(rows){
  const card=$('#brDocsCard');if(!card)return;
  const AD=window.ORDESKAuditDirectory,model=uploadModel(rows),options=card.querySelector('.br-docs-options'),style=card.querySelector('[data-br-docs-style]');
  let state=null;try{state=JSON.parse(sessionStorage.getItem(UPLOAD_KEY)||'null');}catch(_){}
  state=AD.normalizePeriods(model,state&&typeof state==='object'?state:AD.periodDefaults());state.barStyle=AD.barStyleOf(state.barStyle);
  const prefs=barPrefs(),values=card.querySelector('[data-br-docs-values]'),avg=card.querySelector('[data-br-docs-avg]'),swatches=[...card.querySelectorAll('[data-br-swatch]')];
  const draw=()=>{try{sessionStorage.setItem(UPLOAD_KEY,JSON.stringify(state));sessionStorage.setItem(BAR_COLOR_KEY,JSON.stringify(prefs));}catch(_){}card.querySelector('[data-br-docs-caption]').textContent=AD.periodCaption(model,state);const chosen=AD.chosenPeriods(model,state);card.querySelector('[data-br-docs-stats]').innerHTML=uploadStats(chosen);card.querySelector('[data-br-docs-partial]').hidden=!chosen.some(r=>r.state==='current');swatches.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.brSwatch===prefs.color)));drawUploads(card.querySelector('[data-br-docs-chart]'),chosen,state.barStyle,prefs);};
  values.checked=prefs.showValues;avg.checked=prefs.showAvg;
  values.addEventListener('change',()=>{prefs.showValues=values.checked;draw();});avg.addEventListener('change',()=>{prefs.showAvg=avg.checked;draw();});
  swatches.forEach(b=>b.addEventListener('click',()=>{prefs.color=b.dataset.brSwatch;draw();}));
  AD.mountPeriods(card.querySelector('[data-br-docs-periods]'),model,()=>state,draw);
  style.value=state.barStyle;style.addEventListener('change',()=>{state.barStyle=AD.barStyleOf(style.value);draw();});
  // The overview re-renders on refresh/filters; keep the inline options where the user left them.
  // Canvas: period checkboxes always visible (summary hidden in CSS), so the picker stays open.
  const picker=card.querySelector('[data-directory-period-picker]');options.open=uploadUi.options;if(picker)picker.open=true;
  options.addEventListener('toggle',()=>{uploadUi.options=options.open;});
  draw();
 }
 /* V2.912 overview tabs: tablist is static PHP; renderOverview fills the four mounts and re-applies activeTab. */
 function showTab(name,focus=false){if(mode!=='overview')return;activeTab=name;document.querySelectorAll('.br-tabs [role=tab]').forEach(tab=>{const on=tab.id==='brTab-'+name,panel=document.getElementById(tab.getAttribute('aria-controls'));tab.setAttribute('aria-selected',String(on));tab.tabIndex=on?0:-1;if(panel)panel.hidden=!on;if(on&&focus)tab.focus();});}
 // Re-rendering replaces the focused control; remember it by its data attribute and focus the new copy.
 function focusKey(el){for(const k of ['brDoc','brSort','brExpiryChip','brKpi','brCoverageSort','brProblems','brHeat','brSwatch'])if(el?.dataset?.[k]!==undefined)return '[data-'+k.replace(/[A-Z]/g,c=>'-'+c.toLowerCase())+'="'+CSS.escape(el.dataset[k])+'"]';return null;}
 function expiryList(rows){return rows.flatMap(r=>r.attachments.filter(x=>!x.superseded).map(x=>({r,x,info:documentExpiryInfo(r,x)}))).filter(e=>e.info.status==='Expired'||e.info.status==='Expiring soon').sort((p,q)=>String(p.info.expiry).localeCompare(String(q.info.expiry)));}
 const renewURL=r=>'permit_files.php?mode=history&branch='+encodeURIComponent(r.branchKey)+'&type='+encodeURIComponent(r.typeKey)+'&record='+encodeURIComponent(r.key)+(r.year?'&year='+encodeURIComponent(r.year):'');
 const daysText=d=>d<0?'Expired '+(-d)+' day'+(d===-1?'':'s')+' ago':d===0?'Expires today':d+' day'+(d===1?'':'s')+' left';
 function expiryRowHTML({r,x,info}){const b=branch(r.branchKey),t=template(r.typeKey),soon=info.status==='Expiring soon',name=t?.name||x.title;return '<li class="br-expiry-row"><time datetime="'+esc(info.expiry)+'">'+esc(reminderDate(info.expiry))+'</time><span class="br-expiry-days">'+esc(daysText(info.days))+'</span><span class="br-expiry-what"><strong>'+esc(b?.name)+'</strong><span>'+esc(name)+'</span></span><span class="br-status br-status-'+(soon?'soon':'expired')+'">'+esc(info.status)+'</span><a class="pf-btn small" href="'+esc(renewURL(r))+'" aria-label="Renew '+esc(name)+' for '+esc(b?.name)+'">Renew</a></li>';}
 const EXPIRY_CHIPS=[['all','All',()=>true],['expired','Expired',e=>e.info.status==='Expired'],['d30','Within 30 days',e=>e.info.status==='Expiring soon'&&e.info.days<=30],['d90','31 days to 3 months',e=>e.info.status==='Expiring soon'&&e.info.days>30]];
 function expiryHTML(list){const chip=EXPIRY_CHIPS.find(c=>c[0]===expiryChip)||EXPIRY_CHIPS[0],shown=list.filter(chip[2]);return '<section class="br-card br-expiry"><h2>Expiry timeline</h2><p class="br-muted-note">Expired documents and documents expiring within 3 months, earliest first.</p><div class="br-year-buttons" role="group" aria-label="Filter expiry timeline">'+EXPIRY_CHIPS.map(([k,l,test])=>'<button type="button" class="pf-btn small" data-br-expiry-chip="'+k+'" aria-pressed="'+(chip[0]===k)+'">'+l+' <strong>'+list.filter(test).length+'</strong></button>').join('')+'</div>'+(shown.length?'<ol class="br-expiry-list">'+shown.map(expiryRowHTML).join('')+'</ol>':'<p class="pf-empty">No expired or expiring documents for these filters.</p>')+'</section>';}
 function expiringNextHTML(list){const next=list.filter(e=>e.info.status==='Expiring soon').slice(0,4);return '<section class="br-card br-expiry"><div class="br-docs-head"><h2>Expiring next</h2><button type="button" class="pf-btn small" data-br-goto="expiry">View all '+list.length+' &rarr;</button></div>'+(next.length?'<ol class="br-expiry-list">'+next.map(expiryRowHTML).join('')+'</ol>':'<p class="pf-empty">No documents expire within the next 3 months.</p>')+'</section>';}
 function activityHTML(){const f=filterState(),list=data.history.filter(h=>{if(h.action==='Attachment year assigned')return false;const b=branch(h.branch_key);return b&&(!f.area||b.area===f.area)&&(!f.branch||b.key===f.branch)&&(!f.company||companyKey(b)===f.company);}).slice(0,6);return '<section class="br-card br-activity"><h2>Recent activity</h2>'+(list.length?'<ol class="br-activity-list">'+list.map(h=>'<li><strong>'+esc(h.action)+'</strong><span>'+esc(branch(h.branch_key)?.name)+' · '+esc(h.actor_name||'System')+'</span><time>'+esc(h.created_at)+'</time></li>').join('')+'</ol>':'<p class="pf-empty">No recent activity for these filters.</p>')+'</section>';}
 const CELL={valid:['✓','Valid'],soon:['!','Expiring soon'],expired:['×','Expired'],unknown:['?','Unknown validity'],missing:['–','Missing'],none:['','Not required']};
  // V2.941 click a document tile -> inline panel with the latest record's details and View/Download (same record pick as analytics()).
  function docPanelHTML(b,t){
   if(!t)return '';const head='<h3>'+esc(t.name)+' · '+esc(b.name)+'</h3>',r=data.records.filter(x=>x.branchKey===b.key&&x.typeKey===t.key&&x.period!=='past'&&x.period!=='upcoming'&&x.attachments.length).sort((p,q)=>(Number(q.year||0)-Number(p.year||0))||String(q.updatedAt).localeCompare(String(p.updatedAt)))[0];
   if(!r)return '<div class="br-heat-panel" id="brDocPanel" role="region" aria-label="'+esc(t.name)+'">'+head+'<p class="pf-empty">Not on file for this branch.</p></div>';
   const info=expiryInfo(r),k=info.status==='Valid'?'valid':info.status==='Expired'?'expired':info.status==='Expiring soon'?'soon':'unknown';
   const fields=(r.template||t.fields||[]).filter(f=>!f.shared&&!/^(?:AREA|BRANCH NAME|BRANCH CODE|COMPANY NAME|LEGAL COMPANY|ADDRESS|DOCUMENT NAME|DOCUMENT TYPE|PERMIT TYPE|YEAR)$/i.test(String(f.label).trim())&&String(r.fields?.[f.key]??'').trim());
   const files=r.attachments.filter(x=>!x.superseded).map(x=>{const xi=documentExpiryInfo(r,x);return '<li class="br-heat-file-row"><span class="br-heat-file-name"><strong>'+esc(x.title)+'</strong><span class="br-muted-note">'+esc(x.originalFilename||'')+' · Uploaded '+esc(longDate(String(x.createdAt||'').slice(0,10)))+(xi.expiry?' · Expires '+esc(reminderDate(xi.expiry)):'')+'</span></span>'+(x.viewable?'<a class="pf-btn small" href="'+esc(x.url)+'" target="_blank" rel="noopener">View</a>':'')+'<a class="pf-btn small" href="'+esc(x.downloadUrl)+'">Download</a></li>';}).join('');
   return '<div class="br-heat-panel" id="brDocPanel" role="region" aria-label="'+esc(t.name)+'">'+head+'<p><span class="br-cell br-cell-'+k+'">'+esc(info.status)+'</span> '+(info.expiry?'<span class="br-muted-note">Expires '+esc(reminderDate(info.expiry))+' · '+esc(daysText(info.days))+'</span>':'')+'</p>'+(fields.length?'<dl class="br-heat-fields">'+fields.map(f=>'<div><dt>'+esc(f.label)+'</dt><dd>'+esc(isDateField(f.label)?showDate(r.fields[f.key]):r.fields[f.key])+'</dd></div>').join('')+'</dl>':'')+(files?'<ul class="br-heat-files">'+files+'</ul>':'<p class="pf-empty">No files attached.</p>')+'</div>';
  }
  function heatmapHTML(a,full){
   // V2.935 mockup: accordion list, worst branches first, 10 rows + View all. Cells of one branch show only when its row is open.
   // V2.937 full=true is the Branches tab: same list, 20 per page with the shared pager, KPI chip filter kept.
   const types=visibleTemplates(),prob=r=>r.expired+r.missing,all=a.results.filter(r=>(!problemsOnly||prob(r)>0)&&(!full||kpiFilter==='all'||r[kpiFilter]>0)).sort((p,q)=>prob(q)-prob(p)||p.b.name.localeCompare(q.b.name)),per=full?20:10,pages=Math.max(1,Math.ceil(all.length/per));if(full)page=Math.min(page,pages);const rows=full?all.slice((page-1)*per,page*per):all.slice(0,per);
   const n=(v,k)=>'<span class="br-heat-n'+(v?' br-heat-'+k:'')+'">'+v+'</span>';
   const item=r=>{const open=heatOpen===r.b.key,pct=r.required?Math.round(r.valid/r.required*100):null,band=pct===null?'':pct>=80?'good':pct>=40?'mid':'bad';
    const detail=open?'<div class="br-heat-detail"><div class="br-heat-docs">'+types.map(t=>{const k=r.cells[t.key]||'none';const inner='<b>'+esc(t.name)+'</b><span class="br-cell br-cell-'+k+'">'+CELL[k][1]+'</span>';if(k==='none')return '<div class="br-heat-doc">'+inner+'</div>';const on=heatDoc===r.b.key+'|'+t.key;return '<button type="button" class="br-heat-doc br-heat-doc-btn'+(k==='missing'?' m':'')+(on?' on':'')+'" data-br-doc="'+esc(r.b.key+'|'+t.key)+'" aria-expanded="'+on+'" aria-controls="brDocPanel">'+inner+'</button>';}).join('')+'</div>'+(heatDoc&&heatDoc.startsWith(r.b.key+'|')?docPanelHTML(r.b,types.find(t=>t.key===heatDoc.slice(r.b.key.length+1))):'')+'<a class="pf-btn small" href="permit_files.php?mode=files&amp;area='+encodeURIComponent(r.b.area)+'&amp;branch='+encodeURIComponent(r.b.key)+'">Open '+esc(r.b.name)+' records</a>'+(data.canManage?' <button type="button" class="pf-btn small" data-br-close="'+esc(r.b.key)+'" data-br-closed="'+(r.b.closed?'0':'1')+'">'+(r.b.closed?'Reopen branch':'Mark as Closed')+'</button>':'')+'</div>':'';
    return '<div class="br-heat-row'+(open?' open':'')+(r.b.closed?' closed':'')+'"><button type="button" class="br-heat-cols br-heat-btn" data-br-heat="'+esc(r.b.key)+'" aria-expanded="'+open+'"><span class="br-heat-name">'+(r.b.code&&String(r.b.code).trim()!==r.b.name?esc(String(r.b.code).trim())+' <span class="br-heat-full">('+esc(r.b.name)+')</span>':esc(r.b.name))+(r.b.closed?' <span class="br-heat-closed">Closed</span>':'')+'</span><span class="br-heat-file"><span class="br-muted-note">'+r.existing+' of '+r.required+' on file</span><span class="br-heat-bar" aria-hidden="true"><i style="width:'+(r.required?Math.round(r.existing/r.required*100):0)+'%"></i></span></span>'+n(r.valid,'valid')+n(r.soon,'soon')+n(r.expired,'expired')+n(r.missing,'missing')+'<span class="br-heat-score br-heat-'+band+'">'+(pct===null?'—':pct+'%')+'</span></button>'+detail+'</div>';};
   return '<section class="br-card br-heatmap"><div class="br-docs-head"><div><h2>'+(full?'All branches':'Document status by branch')+'</h2>'+(full&&kpiFilter!=='all'?'<p class="br-kpi-chip" role="status">Showing branches with '+KPI_TEXT[kpiFilter]+' · <button type="button" class="pf-btn small" data-br-kpi="all">Show all</button></p>':'')+'<p class="br-graph-sub">Branches with the most problems come first. Select a branch to see all '+types.length+' documents.</p></div><div class="br-heatmap-tools"><div class="br-heatmap-key" aria-hidden="true">'+Object.keys(CELL).map(k=>'<span><i class="br-cell br-cell-'+k+'">'+CELL[k][0]+'</i>'+CELL[k][1]+'</span>').join('')+'</div><label class="adir-tool"><input type="checkbox" data-br-problems'+(problemsOnly?' checked':'')+'> Problems only</label></div></div>'+(rows.length?'<div class="br-heat-cols br-heat-head" aria-hidden="true"><span>Branch</span><span>On file</span><span>Valid</span><span>Expiring</span><span>Expired</span><span>Missing</span><span>Score</span></div>'+rows.map(item).join('')+'<div class="br-heat-foot"><span class="br-muted-note">Showing '+(full?(page-1)*per+1+'–'+((page-1)*per+rows.length):rows.length)+' of '+all.length+' branches</span>'+(!full&&all.length>rows.length?'<button type="button" class="pf-btn small br-heatmap-more" data-br-goto="branches">View all '+all.length+' branches &rarr;</button>':'')+'</div>'+(full?pager(page,pages):''):'<p class="pf-empty">'+(problemsOnly?'No branches with missing or expired documents.':'No branches match these filters.')+'</p>')+'</section>';
  }
 const rowStatus=r=>!r.required?'No required documents':r.missing||r.expired?'Needs action':r.soon?'Expiring soon':r.unknown?'Review':'Complete';
 const ROW_STYLE={'Needs action':'expired','Expiring soon':'soon','Complete':'valid','Review':'unknown','No required documents':'unknown'},KPI_TEXT={missing:'missing documents',expired:'expired documents',soon:'documents expiring soon'};
 function renderOverview(){
  statusCharts.length=0;
  // V2.913 every overview number counts each required document once (same basis as ring, charts, heatmap and Branches tab drill-down).
  const a=analytics(),f=filterState(),trend=a.results.length?trendSeries(a):null;
  const head=[['Number of Branches',a.results.length],['Total Missing Documents',a.sum('missing')],['Total Expired Documents',a.sum('expired')],['Total Expiring Soon',a.sum('soon')]];
  const more=[['Total Permit Types',visibleTemplates().length],['Total Required Documents',a.sum('required')],['Total Existing Documents',a.sum('existing')],['Total Valid Documents',a.sum('valid')],['Documents with Details',a.sum('details'),'Required documents on file with filled detail fields.'],['Total Unknown Validity',a.sum('unknown')],['Active Documents',a.sum('valid')+a.sum('soon')]];
  // V2.913 header badge from the chart's own data; total overrides the bar sum (Required already includes Existing + Missing).
  const pct=(n,d,word)=>d?Math.round(n/d*100)+'% '+word:'',areas=new Set(a.results.map(r=>r.b.area).filter(Boolean)).size;
  // Canvas "Total Branches" = branch count per area (one blue bar each); a placeholder bar keeps the chart drawable when nothing matches.
  const areaMap=new Map();a.results.forEach(r=>{const k=!r.b.area||r.b.area==='__UNASSIGNED_AREA__'?'Unassigned area':r.b.area;areaMap.set(k,(areaMap.get(k)||0)+1);});
  const areaBars=[...areaMap].sort((p,q)=>p[0].localeCompare(q[0])).map(([label,value])=>({label,value}));if(!areaBars.length)areaBars.push({label:'Branches',value:0});
  const graph=(name,sub,values,badge,total=values.reduce((n,v)=>n+v.value,0))=>'<section class="br-card br-graph-card" data-report-card="'+esc(name)+'" tabindex="0" data-br-graph-total="'+total+'" data-br-graph-name="'+esc(name)+'"><div class="br-docs-head"><div><h2>'+esc(name)+'</h2><p class="br-graph-sub">'+esc(sub)+'</p></div>'+(badge?'<span class="br-graph-badge">'+esc(badge)+'</span>':'')+graphOptions(name)+'</div>'+dashboardChart(values,name==='Total Required Documents'?'completion':name==='Total Branches'?'branches':name==='Document File Status'?'files':'status',total)+'</section>';
  const rows=data.records.filter(r=>{const b=branch(r.branchKey);return b&&(!f.branch||b.key===f.branch)&&(!f.area||b.area===f.area)&&(!f.company||companyKey(b)===f.company)&&(!f.year||(f.year==='unknown'?!r.year:String(r.year)===f.year));});
  const list=expiryList(a.rows),focus=focusKey(document.activeElement);
  $('#brContent').innerHTML='<div class="br-dashboard-layout"><div class="br-dashboard-main">'+renewalReminderPanel(a.rows)+summaryTotalsChart(head,more,a,trend)+uploadsCard()+heatmapHTML(a)+'<div class="br-graphs-grid">'+graph('Total Required Documents','Required vs existing vs missing',[{label:'Total Required Documents',value:a.sum('required')},{label:'Total Existing Documents',value:a.sum('existing')},{label:'Total Missing Documents',value:a.sum('missing')}],pct(a.sum('existing'),a.sum('required'),'on file'),a.sum('required'))+graph('Permit Record Status','Existing documents by validity',[{label:'Total Valid Permits/Documents',value:a.sum('valid')},{label:'Total Expiring Soon',value:a.sum('soon')},{label:'Total Expired Permits/Documents',value:a.sum('expired')},{label:'Unknown Validity',value:a.sum('unknown')}],pct(a.sum('valid'),a.sum('valid')+a.sum('expired')+a.sum('soon')+a.sum('unknown'),'valid'))+graph('Document File Status','Uploaded files and details',[{label:'With file',value:a.sum('existing')},{label:'With details',value:a.sum('details')},{label:'Missing file',value:a.sum('missing')}],pct(a.sum('details'),a.sum('existing'),'with details'),a.sum('required'))+graph('Total Branches','Branches per area',areaBars,areas?areas+' area'+(areas===1?'':'s'):'')+'</div><div class="br-overview-pair">'+expiringNextHTML(list)+activityHTML()+'</div><p class="br-muted-note br-footnote">Expiring soon = within 3 months. Score = valid documents out of required. Updates every 30 seconds.</p></div></div>';
  $('#brDocumentsMount').innerHTML='<section class="br-card br-documents-panel" data-report-card="Documents"><div class="br-docs-head"><h2>Documents</h2><label class="adir-tool"><span>Sort</span><select data-br-coverage-sort="1">'+[['missing','Most missing'],['name','Name'],['coverage','Lowest coverage']].map(([v,l])=>'<option value="'+v+'"'+(coverageSort===v?' selected':'')+'>'+l+'</option>').join('')+'</select></label></div>'+documentBoxes(rows,true,a)+'</section>';
  $('#brBranchesMount').innerHTML=heatmapHTML(a,true);
  $('#brExpiryMount').innerHTML=expiryHTML(list)+activityHTML();
  const badge=$('#brExpiryBadge');badge.textContent=list.length;badge.hidden=!list.length;$('#brTab-expiry').setAttribute('aria-label',list.length?'Expiry, '+list.length+' expired or expiring soon':'Expiry');
  mountUploads(a.rows);mountStatusCharts();rememberView();showTab(activeTab);if(focus)[...document.querySelectorAll(focus)].find(el=>!el.closest('[hidden]'))?.focus({preventScroll:true});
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

 function renderHistory(){const f=filterState(),rows=data.history.filter(h=>{if(!h.branch_key)return !f.area&&!f.branch&&!f.company&&!f.type&&!f.year;const b=branch(h.branch_key),r=record(h.record_key);return b&&(!f.area||b.area===f.area)&&(!f.branch||b.key===f.branch)&&(!f.company||companyKey(b)===f.company)&&(!f.type||r?.typeKey===f.type)&&(!f.year||(f.year==='unknown'?!r?.year:String(r?.year)===f.year));}),pages=Math.max(1,Math.ceil(rows.length/pageSize));page=Math.min(page,pages);$('#brContent').innerHTML='<section class="br-card"><p class="br-muted-note">Latest '+data.historyLimit+' retail document events. New changes are recorded from this module’s installation; earlier actions are not reconstructed.</p><div class="br-table-wrap"><table class="br-table"><thead><tr><th>Branch</th><th>Action</th><th>Details</th><th>Date and time (Asia/Manila)</th><th>User</th></tr></thead><tbody>'+rows.slice((page-1)*pageSize,page*pageSize).map(h=>'<tr><td>'+esc(branch(h.branch_key)?.name||'Document templates')+'</td><td>'+esc(h.action)+'</td><td>'+esc(h.detail)+'</td><td>'+esc(h.created_at)+'</td><td>'+esc(h.actor_name)+'</td></tr>').join('')+'</tbody></table></div>'+(rows.length?'':'<p class="pf-empty">No matching history yet.</p>')+pager(page,pages)+'</section>';}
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
  const cards=[...document.querySelectorAll('[data-report-card]')].flatMap(el=>{const clone=el.cloneNode(true);clone.querySelectorAll('select,.br-docs-options,.br-docs-periods').forEach(el=>el.remove());const grid=clone.querySelector('.br-type-count-grid'),items=grid?[...grid.children]:[],pages=Math.max(1,Math.ceil(items.length/6)),chunk=Math.ceil(items.length/pages);if(pages===1)return [{name:el.dataset.reportCard,html:clone.outerHTML}];return Array.from({length:pages},(_,index)=>{const slide=clone.cloneNode(true);slide.querySelector('.br-type-count-grid').innerHTML=items.slice(index*chunk,(index+1)*chunk).map(item=>item.outerHTML).join('');return {name:el.dataset.reportCard+' ('+(index+1)+'/'+pages+')',html:slide.outerHTML};});});
  const filterLabels=['Area','Branch','Company','Type','Year'].map(k=>$('#brFilter'+k)).filter(el=>el?.value).map(el=>el.selectedOptions?.[0]?.textContent||el.value).join(' · ')||'All records';
  win.document.write('<!doctype html><html><head><title>Retail Documents Report</title><link rel="stylesheet" href="'+location.origin+location.pathname.replace(/[^/]+$/,'')+'assets/branch_records.css?v=2.918"><style>@page{size:320mm 180mm;margin:0}body{margin:0;font:14px Arial;color:#234b7c;background:white}.slide{box-sizing:border-box;width:320mm;height:180mm;padding:12mm 14mm;break-after:page;position:relative;overflow:hidden}.slide>header{border-bottom:1px solid #dde7f3;margin-bottom:7mm;padding-bottom:4mm}h1{font-size:23px;margin:0 0 7px}.slide .br-card{border:0;padding:0;margin:0}.slide .br-kpis{margin-top:25mm;grid-template-columns:repeat(4,minmax(0,1fr))}.slide .br-type-count-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.slide .br-type-count{padding:16px}.slide .br-type-count h3{font-size:16px;line-height:1.4}.slide .br-type-count span{font-size:14px}.slide .br-muted-note{font-size:14px;line-height:1.4}.slide .br-table th,.slide .br-table td{padding:5px 8px;font-size:13px}.slide .br-chart{max-height:370px}.slide footer{position:absolute;bottom:8mm;left:14mm;right:14mm;font-size:12px;color:#71839a;display:flex;justify-content:space-between}.tools{padding:15px}@media print{.tools{display:none}}</style></head><body><div class="tools"><button onclick="window.print()">Print / Save as PDF</button></div>'+cards.map((c,i)=>'<section class="slide"><header><h1>Retail Documents · '+esc(c.name)+'</h1><div>'+esc(filterLabels)+'</div></header>'+c.html+'<footer><span>ORDESK · '+esc(new Date().toLocaleDateString('en-PH'))+'</span><span>'+(i+1)+' / '+cards.length+'</span></footer></section>').join('')+'</body></html>');win.document.close();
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
  const paging=event.target.closest('[data-br-page]');if(paging){page=Number(paging.dataset.brPage);if(mode==='overview')renderOverview();if(mode==='files')renderFiles();if(mode==='history')renderRecords();}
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
 document.addEventListener('click',async e=>{
  const cb=e.target.closest('[data-br-close]');
  if(cb&&mode==='overview'){if(busy)return;const closing=cb.dataset.brClosed==='1';if(!confirm(closing?'Mark this branch as Closed? It stays listed and counted, with a Closed badge.':'Reopen this branch?'))return;
   const body=new FormData();body.set('action','set_branch_closed');body.set('branch_key',cb.dataset.brClose);body.set('closed',cb.dataset.brClosed);body.set('csrf_token',data.csrfToken);busy=true;
   try{await api('permit_files.php',{method:'POST',body});await refresh();message(closing?'Branch marked as Closed.':'Branch reopened.');}catch(err){message(err.message,true);}finally{busy=false;}return;}
  if(mode!=='overview')return;const t=e.target.closest('[role=tab],[data-br-kpi],[data-br-heat],[data-br-doc],[data-br-goto],[data-br-sort],[data-br-expiry-chip],[data-br-retry],[data-br-clear]');if(!t)return;const d=t.dataset;
  if(t.matches('.br-tabs [role=tab]'))showTab(t.id.slice(6));
  else if(d.brKpi){kpiFilter=d.brKpi;page=1;renderOverview();showTab('branches',true);}
  else if(d.brHeat!==undefined){heatOpen=heatOpen===d.brHeat?null:d.brHeat;heatDoc=null;renderOverview();}
  else if(d.brDoc!==undefined){heatDoc=heatDoc===d.brDoc?null:d.brDoc;renderOverview();}
  else if(d.brGoto)showTab(d.brGoto,true);
  else if(d.brSort){sortDir=sortKey===d.brSort&&sortDir==='asc'?'desc':'asc';sortKey=d.brSort;page=1;renderOverview();}
  else if(d.brExpiryChip){expiryChip=d.brExpiryChip;renderOverview();}
  else if(d.brRetry!==undefined)$('#brRefresh').click();
  else if(d.brClear!==undefined)$('#brClearFilters')?.click();
 });
 document.addEventListener('keydown',e=>{const tab=e.target.closest?.('.br-tabs [role=tab]');if(!tab||!['ArrowLeft','ArrowRight','Home','End'].includes(e.key))return;e.preventDefault();const tabs=[...document.querySelectorAll('.br-tabs [role=tab]')],i=tabs.indexOf(tab),n=e.key==='Home'?0:e.key==='End'?tabs.length-1:(i+(e.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;showTab(tabs[n].id.slice(6),true);});
 document.addEventListener('change',e=>{if(mode!=='overview')return;const el=e.target;if(el.dataset.brCoverageSort){coverageSort=el.value;renderOverview();}if(el.dataset.brProblems!==undefined){problemsOnly=el.checked;renderOverview();}});
 $('#brClearFilters')?.addEventListener('click',()=>{kpiFilter='all';expiryChip='all';documentChosen=false;yearChosen=false;selectedStatus='';statusFilesOnly=false;document.querySelectorAll('.br-filters select').forEach(el=>el.value='');page=1;render();});
 $('#brPermitToggle')?.addEventListener('click',e=>{const b=e.currentTarget,open=b.getAttribute('aria-expanded')!=='true',list=$('#brPermitTables');b.setAttribute('aria-expanded',String(open));if(list)list.hidden=!open;b.textContent=open?'Hide list of permits':'Show list of permits';});
 $('#brReport')?.addEventListener('click',downloadReport);$('#brUpload').addEventListener('cancel',e=>{if(busy)e.preventDefault();});
 $('#brPreviewInfo').addEventListener('close',()=>{$('#brPreviewBody').innerHTML='';});
 window.addEventListener('ordesk-bulk-uploaded',()=>{if(mode==='add')message('Documents uploaded. Refresh before encoding another entry.');else if(!busy)refresh();});
 window.addEventListener('storage',e=>{if(e.key==='ordesk-branch-records-updated'&&!busy){if(mode==='add')message('Retail documents changed in another tab. Refresh before saving.');else refresh(true);}});
 setInterval(()=>{if(!busy&&['overview','history'].includes(mode)&&!document.hidden)refresh();},30000);
 (async()=>{if(await refresh()){if(['history','overview'].includes(mode)){restoreView();render();if(mode==='history'&&new URLSearchParams(location.search).has('type'))$('#brRecordResults')?.focus({preventScroll:true});if(mode==='history'){const wanted=new URLSearchParams(location.search).get('view_document');if(wanted)document.querySelector('[data-br-view="'+CSS.escape(wanted)+'"]')?.click();}}if(mode==='files'){const params=new URLSearchParams(location.search),b=branch(params.get('branch'));if(b&&b.area===params.get('area')){$('#brFilterArea').value=b.area;renderFilters();$('#brFilterBranch').value=b.key;renderFilters();$('#brFilterYear').value=params.get('year')||'';renderFilters();$('#brFilterType').value=params.get('type')||'';renderFilters();renderFiles();}}if(mode==='add'){const params=new URLSearchParams(location.search),r=record(params.get('record')),b=r?branch(r.branchKey):branch(params.get('branch'));if(r&&b){selection={branch:b.key,type:r.typeKey,year:r.year?String(r.year):String(currentYear)};linkedSourceKey=r.key;renderAdd();}else if(b){selection={branch:b.key,type:firstBranchPermit(b.key),year:String(currentYear)};renderAdd();}}}})();
})();
