/* V2.705: bounded loading with retry; server-rendered state survives missing assets. */
(() => {
    'use strict';
    const FCAL_ROOT = document.querySelector('[data-fcal-route]'); // MIS Calendar reuses this script; Audit literals are the fallback
    const FCAL_ROUTE = FCAL_ROOT?.dataset.fcalRoute || 'audit_calendar.php', FCAL_API = FCAL_ROOT?.dataset.fcalApi || 'audit_field_api.php';
    const FCAL_LABEL = FCAL_ROOT?.dataset.fcalLabel || 'Audit', FCAL_STAFF = FCAL_ROOT?.dataset.fcalStaff || 'Auditor';
    const FCAL_OUT = !!FCAL_ROOT?.dataset.fcalOutput; // MIS: Output block replaces report submission
    const config = document.getElementById('afConfig');
    let cfg;
    try {
        cfg = JSON.parse(config?.textContent || '');
        if (!cfg || !cfg.labels || !cfg.csrf) throw new Error('Invalid field configuration');
    } catch (error) {
        const mount=document.querySelector('[data-af-message]');
        if(mount){mount.className='af-error';mount.textContent='Schedule controls could not start. Reload this page or contact your System Administrator.';const retry=document.createElement('a');retry.className='btn';retry.href='' + FCAL_ROUTE + '?view=mine';retry.textContent='Retry';mount.append(retry);}
        return;
    }
    const labels = cfg.labels;
    const steps = Object.keys(labels);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const pill = status => '<span class="af-status" data-status="' + esc(status) + '">' + esc(labels[status] || status) + '</span>';
    const time = value => value ? esc(value) + ' PHT' : 'No field update yet';
    const dates = row => esc(row.date || 'Date not set') + (row.end_date && row.end_date !== row.date ? ' to ' + esc(row.end_date) : '');
    const key = () => Array.from(crypto.getRandomValues(new Uint8Array(32)), n => n.toString(16).padStart(2,'0')).join('');
    async function api(params, post = false) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 20000);
        try {
            const encoded = params instanceof FormData ? params : new URLSearchParams(params);
            const response = await fetch(FCAL_API + (post ? '' : '?' + encoded), {
                method: post ? 'POST' : 'GET', credentials:'same-origin', cache:'no-store', signal:controller.signal,
                headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}, ...(post ? {body:encoded} : {})
            });
            const body = await response.json().catch(() => {throw new Error('Your session may have ended. Reload this page and sign in before retrying.');});
            if (!response.ok || !body.ok) { const error=new Error(body.message || 'The request could not be completed.'); error.definitive=true; throw error; }
            return body.data;
        } catch (error) {
            if (error.name === 'AbortError' || error instanceof TypeError) throw new Error('Connection interrupted. A save may still have reached the server. Retry the same action or refresh to confirm its status.');
            throw error;
        } finally { clearTimeout(timer); }
    }
    function history(events) {
        return '<ol class="af-timeline">' + events.map(event => '<li><strong>' + esc(labels[event.to_status] || event.to_status) + '</strong><p class="af-muted">' + time(event.created_at) + '</p><p class="af-muted">' + esc(event.actor_name) + (String(event.actor_user_id) !== String(event.effective_user_id) ? ' acting as ' + esc(event.effective_name) : '') + '</p>' + (Number(event.is_correction) ? '<p>Correction: ' + esc(event.reason) + '</p>' : '') + (event.picture_urls || (event.attachment_url ? [event.attachment_url] : [])).map(url=>'<a href="'+esc(url)+'" target="_blank" rel="noopener"><img class="af-history-picture" src="'+esc(url)+'" alt="Activity picture" loading="lazy"></a>').join('') + '</li>').join('') + '</ol>';
    }
    function instructionHtml(item) {
        return item && (item.section || item.remarks) ? '<section class="af-instruction"><h3>Work instructions</h3>' + (item.section ? '<p>' + esc(item.section) + '</p>' : '') + '<p style="white-space:pre-wrap;overflow-wrap:anywhere">' + esc(item.remarks) + '</p></section>' : '';
    }
    function memberHtml(member, row) {
        const next = steps[steps.indexOf(member.activity)+1];
        const update = member.can_update && next ? '<form data-af-update><input type="hidden" name="status" value="' + esc(next) + '">' + picturePicker(true) + '<button class="btn af-primary" type="submit">Mark ' + esc(labels[next]) + '</button></form>' : '';
        const correction = member.can_correct ? '<details class="af-correct"><summary>Correct field activity</summary><form data-af-correct><label>Correct status<select name="status">' + steps.filter(s => s !== member.activity).map(s=>'<option value="'+s+'">'+esc(labels[s])+'</option>').join('') + '</select></label><label>Reason<textarea name="reason" minlength="5" maxlength="500" rows="3" required></textarea></label><button class="btn" type="submit">Save correction</button></form></details>' : '';
        const more = member.history.length === 30 ? '<button type="button" class="btn" data-af-older data-before="' + esc(member.history.at(-1).id) + '">Load earlier activity</button>' : '';
        return '<article class="af-person" data-af-member="' + esc(member.employee_id) + '" data-version="' + esc(member.version) + '"><h3>' + esc(member.full_name) + (member.mine ? ' · You' : '') + '</h3><p class="af-muted">' + esc(member.kinds.replace('physical','Physical count').replace('reporting','Reporting').replace(',',' / ')) + '</p>' + instructionHtml(member.instruction) + pill(member.activity) + '<p class="af-muted">' + time(member.updated_at) + '</p>' + (cfg.coordinator && !member.user_id ? '<p class="af-error">No linked login account. Review the employee account link.</p>' : '') + '<div role="status" aria-live="polite" data-af-save-message></div><div class="af-actions">' + update + '</div>' + correction + '<div data-af-history>' + (member.history.length ? history(member.history) : (member.mine || cfg.coordinator ? '<p class="af-muted">Scheduled · No activity changes recorded.</p>' : '')) + '</div>' + more + '</article>';
    }
    function attachment(url) {
        if (!/^audit_field_api\.php\?action=(?:attachment|event_picture)&id=\d+$/.test(String(url || ''))) return '';
        return '<p><a href="'+esc(url)+'" target="_blank" rel="noopener">View picture</a></p>';
    }
    function reportPanel(data) {
        if (data.report_unavailable) return '<section class="af-report-panel"><h2>Progress and report</h2><p class="af-error" role="alert">'+esc(data.report_unavailable)+'</p></section>';
        const report=data.report;
        if (!report && !Array.isArray(data.notes) && !data.can_note) return '';
        const notes=(data.notes || []).map(note=>'<li><strong>'+esc(note.employee_name || 'Assigned staff')+'</strong><p>'+esc(note.remarks)+'</p><small>'+esc(note.created_at || '')+'</small>'+attachment(note.attachment_url)+'</li>').join('');
        const progress=data.can_note ? '<form class="af-report-form" data-af-note enctype="multipart/form-data"><h3>Add progress update</h3><label>Remarks<textarea name="remarks" rows="3" maxlength="4000" required></textarea></label>' + picturePicker(false) + '<button class="btn" type="submit">Save progress update</button><p role="status" aria-live="polite" data-af-form-message></p></form>' : '';
        const reportDetails=report ? '<h3>Report submission</h3><p><strong>'+esc(report.historical ? (data.schedule && data.schedule.report_status === 'Closed' ? 'Previous reporter submission retained.' : 'Previous submission - current assigned reporter must submit before closure.') : (report.status === 'SUBMITTED' ? 'Submitted for TC review' : 'Not submitted'))+'</strong></p>'+(report.submitted_at?'<p>'+esc(report.remarks || '')+'</p><p class="af-muted">Submitted by '+esc(report.author || 'Reporting staff')+' - '+esc(report.submitted_at)+'</p>'+attachment(report.attachment_url):'')+(report.can_submit?'<form class="af-report-form" data-af-report enctype="multipart/form-data"><label>Report remarks<textarea name="remarks" rows="4" maxlength="4000" required></textarea></label>' + picturePicker(false) + '<button class="btn af-primary" type="submit">Submit report for TC review</button><p role="status" aria-live="polite" data-af-form-message></p></form>':'') : '';
        return '<section class="af-report-panel"><h2>Progress and report</h2>'+progress+(notes?'<h3>Progress updates</h3><ol class="af-report-notes">'+notes+'</ol>':'')+reportDetails+'</section>';
    }
    function picturePicker(required) {
        if (required) return '<fieldset class="af-picture"><legend>Photos (minimum 1, maximum 5)</legend><div class="af-picture-buttons"><label class="btn">Take Photo<input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" data-ordesk-file-preview="off" data-af-multi></label></div><div data-af-previews></div><p class="af-muted" data-af-picture-message>Take at least 1 photo and up to 5 photos.</p></fieldset>';
        return '<fieldset class="af-picture"><legend>Picture ' + (required ? '(required)' : '(optional)') + '</legend><div class="af-picture-buttons"><label class="btn">Take Photo<input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" data-ordesk-file-preview="off" data-af-picture></label></div><img data-af-preview alt="Selected picture preview" hidden><p class="af-muted" data-af-picture-message>JPG, PNG or WebP.</p></fieldset>';
    }
    async function compressPicture(file) {
        if (!['image/jpeg','image/png','image/webp'].includes(file.type)) throw new Error('Choose a JPG, PNG or WebP picture.');
        const url=URL.createObjectURL(file);
        try {
            const img=new Image();
            await new Promise((resolve,reject)=>{img.onload=resolve;img.onerror=()=>reject(new Error('Picture could not be processed. Choose another picture.'));img.src=url;});
            let scale=Math.min(1,2200/Math.max(img.naturalWidth,img.naturalHeight));
            for (let attempt=0;attempt<7;attempt++) {
                const canvas=document.createElement('canvas'); canvas.width=Math.max(1,Math.round(img.naturalWidth*scale)); canvas.height=Math.max(1,Math.round(img.naturalHeight*scale));
                const ctx=canvas.getContext('2d'); if (!ctx) throw new Error('Picture processing is unavailable on this device.');
                ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,0,0,canvas.width,canvas.height);
                for (const quality of [0.9,0.82,0.74]) {
                    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',quality));
                    if (!blob) throw new Error('Picture could not be processed. Choose another picture.');
                    if (blob.size<=1024*1024) return blob;
                }
                scale*=0.8;
            }
            throw new Error('Picture could not be compressed. Choose another picture.');
        } finally { URL.revokeObjectURL(url); }
    }
    document.addEventListener('change', async event => {
        const input=event.target.closest('[data-af-multi]'); if (!input || !input.files.length) return;
        const form=input.closest('form'), box=form.querySelector('[data-af-previews]'), message=form.querySelector('[data-af-picture-message]');
        form.afPictures=form.afPictures || [];
        if (form.afPictures.length >= 5) {message.textContent='Maximum five photos.'; input.value=''; return;}
        form.afProcessing=true; input.disabled=true; message.textContent='Processing picture...';
        try {const blob=await compressPicture(input.files[0]); const url=URL.createObjectURL(blob); const item=document.createElement('div');
            const img=document.createElement('img'); img.src=url; img.alt='Selected photo'; const remove=document.createElement('button'); remove.type='button'; remove.textContent='Remove photo';
            const entry={blob,url,item}; form.afPictures.push(entry); remove.addEventListener('click',()=>{form.afPictures=form.afPictures.filter(x=>x!==entry); URL.revokeObjectURL(url); item.remove(); message.textContent=form.afPictures.length+' photo(s) selected.';}); item.append(img,remove); box.append(item); message.textContent=form.afPictures.length+' photo(s) selected.';
        } catch(error) {message.textContent=error.message;} finally {form.afProcessing=false;input.disabled=false;input.value='';}
    });
    document.addEventListener('change', async event => {
        const input=event.target.closest('[data-af-picture]'); if (!input || !input.files.length) return;
        const picker=input.closest('.af-picture'), form=input.closest('form'), preview=picker.querySelector('[data-af-preview]'), message=picker.querySelector('[data-af-picture-message]');
        const sequence=(form.afPictureSequence || 0)+1; form.afPictureSequence=sequence;
        form.afPicture=null; form.afPictureError=false; form.afProcessing=true; preview.hidden=true; message.className='af-muted'; message.textContent='Processing picture…';
        try { const blob=await compressPicture(input.files[0]); if (form.afPictureSequence!==sequence) return; form.afPicture=blob; if (form.afPreviewUrl) URL.revokeObjectURL(form.afPreviewUrl); form.afPreviewUrl=URL.createObjectURL(blob); preview.src=form.afPreviewUrl; preview.hidden=false; message.textContent='Picture ready. Choose another to replace it.'; }
        catch(error) { if (form.afPictureSequence===sequence) {form.afPictureError=true; message.textContent=error.message; message.className='af-error';} }
        finally { if (form.afPictureSequence===sequence) form.afProcessing=false; input.value=''; }
    });
    async function multipart(form, action, id) {
        if (form.afProcessing) throw new Error('Wait for picture processing to finish.');
        if (form.afPictureError) throw new Error('Picture processing failed. Choose another picture before saving.');
        const payload=new FormData(form); if (form.afPicture) payload.set('picture',form.afPicture,'picture.jpg'); payload.set('action',action); payload.set('id',id); payload.set('csrf_token',cfg.csrf);
        let response;
        try {response=await fetch(FCAL_API,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:payload});}
        catch(error){throw new Error('Connection interrupted. The update may have been saved; refresh activity to check before trying again.');}
        const body=await response.json().catch(()=>{throw new Error('Your session may have ended. Reload and sign in before retrying.');});
        if (!response.ok || !body.ok) throw new Error(body.message || 'The update could not be saved.');
        return body.data;
    }
    async function detail(mount, id) {
        const ticket = String(Date.now()) + Math.random();
        mount.dataset.ticket = ticket;
        mount.dataset.scheduleId = id;
        mount.setAttribute('aria-busy','true');
        mount.innerHTML = '<p role="status">Loading field activity…</p>';
        try {
            const data = await api({action:'detail',id});
            if (!mount.isConnected || mount.dataset.ticket !== ticket) return;
            const row = data.schedule;
            mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class="btn" type="button" data-af-back>← Back to assignments</button>' : '') + '<h2>Assignment details</h2><dl class="af-facts"><dt>Branch</dt><dd>' + esc(row.branch_name || 'Branch name not available') + ' · ' + esc(row.branch_code) + '</dd><dt>Inventory date</dt><dd>' + dates(row) + '</dd><dt>Company</dt><dd>' + esc(row.company || 'Not available') + '</dd><dt>Report progress</dt><dd>' + esc(row.report_status) + (row.report_due ? ' · Due ' + esc(row.report_due) : '') + '</dd><dt>Assigned staff</dt><dd>' + esc(data.team.map(m=>m.full_name).join(' / ') || data.legacy_physical || data.legacy_reporting || 'Unassigned ' + FCAL_STAFF) + '</dd><dt>Legacy shared remarks</dt><dd>' + esc(row.remarks || 'None') + '</dd></dl>' + (FCAL_OUT ? '<div data-fo="visit:' + esc(row.id) + '"></div>' : '') + '<p class="af-notice">Individual field activity does not change report progress. Times: Asia/Manila.</p>' + (row.blocked ? '<p class="af-muted">' + esc(row.blocked) + '</p>' : '') + (!data.team.length ? '<p class="af-empty">No employee-ID assignments. An authorized coordinator must explicitly select Directory personnel when editing this schedule. Historical names are not account links.</p>' : data.team.map(m=>memberHtml(m,row)).join('')) + reportPanel(data) + '<button class="btn" type="button" data-af-reload>Refresh activity</button>';
        } catch (error) { if (mount.dataset.ticket === ticket) mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class="btn" type="button" data-af-back>← Back to assignments</button>' : '') + '<p class="af-error" role="alert">' + esc(error.message) + '</p><button class="btn" type="button" data-af-reload>Try again</button>'; }
        finally { if (mount.dataset.ticket === ticket) mount.setAttribute('aria-busy','false'); }
    }
    function cards(data, group) {
        return data.rows.map(row => '<a class="af-card" href="' + FCAL_ROUTE + '?view=mine&amp;assignment=' + row.id + '" data-af-open="' + row.id + '"><span class="af-muted">' + dates(row) + '</span><strong>' + esc(row.branch_name || row.branch_code) + '</strong><p>' + esc([row.branch_code,row.company].filter(Boolean).join(' · ')) + '</p>' + pill(row.activity) + '<p>Report: ' + esc(row.report_status) + '</p>' + (row.blocked ? '<p class="af-muted">' + esc(row.blocked) + '</p>' : '') + instructionHtml(row.instruction) + '<span class="af-muted">Open assignment and teammates →</span></a>').join('') + (data.more ? '<button type="button" class="btn" data-af-more="' + group + '" data-page="' + (data.page+1) + '">Load more assignments</button>' : '');
    }
    const dailyRows = {};
    function dailyActivity(row) {
        dailyRows[row.id] = row;
        return '<button type="button" class="af-day-event af-day-daily" data-af-daily="' + esc(row.id) + '" title="' + esc(row.text) + '"><strong>' + esc(row.text) + '</strong></button>';
    }
    function dailyDetail(row) {
        const src = row.source_label || [row.source_sheet, row.source_cell].filter(Boolean).join(' · ');
        const orig = row.source_staff_name && row.source_staff_name !== row.staff_name ? row.source_staff_name : '';
        const when = new Date(row.date + 'T12:00:00').toLocaleDateString('en-US', {weekday:'long', month:'long', day:'numeric', year:'numeric'});
        const tm = String(row.text).match(/\s*\/?\s*(\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2})\s*$/);
        const title = FCAL_OUT && String(row.text).startsWith('H.O /') ? 'Head Office' : tm ? String(row.text).slice(0, tm.index) : row.text;
        const info = (row.instruction && row.instruction.section ? '<div><span>Section</span><strong>' + esc(row.instruction.section) + '</strong></div>' : '')
            + (orig ? '<div><span>Original staff</span><strong>' + esc(orig) + '</strong></div>' : '') + (src ? '<div><span>Source</span><strong>' + esc(src) + '</strong></div>' : '');
        return '<button class="btn" type="button" data-af-back>← Back to calendar</button><h2>Daily activity <span class="af-badge" data-af-daily-badge hidden></span></h2>'
            + '<section class="af-hero"><div class="af-chips"><span class="af-chip">📅 ' + esc(when) + '</span>' + (tm ? '<span class="af-chip af-chip-time">🕒 ' + esc(tm[1]) + '</span>' : '') + '</div><p class="af-hero-title">' + esc(title) + '</p>'
            + (info ? '<div class="af-info">' + info + '</div>' : '') + '</section>'
            + (row.instruction && row.instruction.remarks ? '<section class="af-callout"><h3>' + (FCAL_OUT && !row.instruction.section ? 'Task' : 'Work instructions') + '</h3><p>' + esc(row.instruction.remarks) + '</p></section>' : '')
            + (FCAL_OUT ? '<div data-fo="' + esc(row.id) + '" data-date="' + esc(row.date) + '"></div>' : '<section class="af-panel" data-af-daily-reports data-activity="' + esc(row.id) + '" data-date="' + esc(row.date) + '"><h3>Report</h3><p class="af-muted">Loading reports…</p></section>');
    }
    async function loadDailyReports(mount) {
        const box=mount.querySelector('[data-af-daily-reports]'); if(!box) return;
        try {
            const d=await api({action:'daily_reports',activity:box.dataset.activity,date:box.dataset.date});
            const badge=mount.querySelector('[data-af-daily-badge]');
            if(badge&&!d.unavailable&&!d.viewer){badge.hidden=false;badge.className='af-badge '+(d.submitted?'af-badge-ok':'af-badge-wait');badge.textContent=d.submitted?'Report submitted':'Report pending';}
            const items=(d.reports||[]).map(r=>'<li><strong>'+esc(r.employee_name)+'</strong> <span class="af-muted">Submitted '+time(r.created_at)+'</span>'+(r.reopened_at?' <span class="af-badge af-badge-wait">Reopened by TC '+time(r.reopened_at)+'</span>':'')+'<p style="white-space:pre-wrap">'+esc(r.remarks)+'</p>'+(r.picture_url?'<a href="'+esc(r.picture_url)+'" target="_blank" rel="noopener"><img class="af-history-picture" src="'+esc(r.picture_url)+'" alt="Report picture" loading="lazy"></a>':'')+'</li>').join('');
            box.innerHTML='<h3>Report</h3>'+(d.unavailable?'<p class="af-error">'+esc(d.unavailable)+'</p>':'')
                +(d.can_report?'<form data-af-daily-form><input type="hidden" name="activity" value="'+esc(box.dataset.activity)+'"><input type="hidden" name="date" value="'+esc(box.dataset.date)+'"><label>What was done<textarea name="remarks" rows="4" maxlength="4000" required></textarea></label>'+picturePicker(false)+'<button class="btn btn-primary" type="submit">Submit report</button> <span class="af-muted" data-af-daily-msg>This report is final. You cannot edit it after you submit.</span></form>':(d.submitted?'<p class="af-note">Your report is submitted and final. Ask your Team Coordinator if it needs to be reopened.</p>':''))
                +(items?'<ol class="af-timeline">'+items+'</ol>':'<p class="af-muted">No reports submitted yet.</p>');
        } catch(error) { box.innerHTML='<h3>Report</h3><p class="af-error">'+esc(error.message)+'</p>'; }
    }

    const app = document.getElementById('afApp');
    let calendarMonth = new Date();
    calendarMonth = new Date(calendarMonth.getFullYear(), calendarMonth.getMonth(), 1);
    let monthRequest = 0;
    function monthView(data) {
        const activities=data.activities || [];
        const year=calendarMonth.getFullYear(), month=calendarMonth.getMonth();
        const first=new Date(year,month,1).getDay(), count=new Date(year,month+1,0).getDate();
        const monthName=calendarMonth.toLocaleDateString('en-US',{month:'long',year:'numeric'});
        const prefix=year+'-'+String(month+1).padStart(2,'0')+'-';
        const now=new Date(), today=now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0')+'-'+String(now.getDate()).padStart(2,'0');
        let days='';
        for(let i=0;i<first;i++) days+='<div class="af-day af-day-empty" aria-hidden="true"></div>';
        for(let day=1;day<=count;day++) {
            const date=prefix+String(day).padStart(2,'0');
            const events=data.rows.filter(row=>row.date && row.date<=date && (row.end_date || row.date)>=date);
            const daily=activities.filter(row=>row.date===date), total=events.length+daily.length;
            const dayContent=events.map(row=>'<a href="' + FCAL_ROUTE + '?view=mine&amp;assignment='+Number(row.id)+'" data-af-open="'+Number(row.id)+'" class="af-day-event"><strong>'+esc(row.branch_code)+'</strong><span>'+esc(labels[row.activity] || row.activity)+'</span></a>').join('')+daily.map(dailyActivity).join('');
            days+='<div class="af-day'+(date===today?' af-day-today" aria-current="date':'')+(total?' af-day-busy':'')+'">'+(total?'<button type="button" class="af-day-mobile" aria-pressed="false" data-af-day="'+date+'" aria-label="'+date+', '+total+' '+(total===1?'activity':'activities')+'">'+day+'<span class="af-day-count" aria-hidden="true">'+total+'</span></button><template>'+dayContent+'</template>':'<span class="af-day-number">'+day+'</span>')+'<span class="af-day-number af-day-desktop">'+(total?day:'')+'</span>'+events.map(row=>'<a href="' + FCAL_ROUTE + '?view=mine&amp;assignment='+Number(row.id)+'" data-af-open="'+Number(row.id)+'" class="af-day-event" aria-label="'+esc(date+' '+row.branch_code+' '+row.activity)+'"><strong>'+esc(row.branch_code)+'</strong><span>'+esc(labels[row.activity] || row.activity)+'</span></a>').join('')+daily.map(dailyActivity).join('')+'</div>';
        }
        return (data.dailyNotice?'<p class="af-muted" role="status">'+esc(data.dailyNotice)+'</p>':'')+'<section aria-label="My assignment calendar"><div class="af-calendar-head"><h2 aria-live="polite">'+esc(monthName)+'</h2><div class="af-calendar-nav"><button class="btn" type="button" data-af-month="-1" aria-label="Previous month">‹</button><button class="btn" type="button" data-af-month="0">Today</button><button class="btn" type="button" data-af-month="1" aria-label="Next month">›</button></div></div><div class="af-calendar-week" aria-hidden="true">'+['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].map(d=>'<span>'+d+'</span>').join('')+'</div><p class="af-calendar-legend">Badge = number of activities. Tap a date for details.</p><div class="af-calendar-days">'+days+'</div><section class="af-day-panel" data-af-day-panel tabindex="-1" hidden aria-live="polite"></section>'+(!data.rows.length&&!activities.length?'<p class="af-empty">No assignments or daily activities this month.</p>':'')+'</section>'+((data.undated || []).length?'<section><h2>Not yet scheduled</h2><div class="af-grid">'+cards({rows:data.undated,more:false},'undated')+'</div></section>':'');
    }
    async function list() {
        const mount = app.querySelector('[data-af-list]');
        const message = app.querySelector('[data-af-message]');
        const refresh = app.querySelector('[data-af-refresh]');
        const request = ++monthRequest;
        mount.setAttribute('aria-busy','true'); refresh.disabled=true; message.className='';message.textContent='Loading schedules…';
        try {
            const data = await api({action:'month',year:calendarMonth.getFullYear(),month:calendarMonth.getMonth()+1});
            if (request !== monthRequest) return;
            mount.innerHTML = data.mapping_required ? '<p class="af-empty">Your account is not yet linked. Please contact your ' + FCAL_LABEL + ' Coordinator or System Administrator.</p>' : monthView(data);
            message.textContent='';
        } catch (error) {if (request !== monthRequest) return; message.className='af-error';message.textContent=error.message;mount.innerHTML='<p class="af-empty">Assignments could not be refreshed.</p><button class="btn" type="button" data-af-refresh>Retry</button>';}
        finally {if (request === monthRequest) {mount.setAttribute('aria-busy','false'); refresh.disabled=false;}}
    }
    document.addEventListener('click', async event => {
        const monthButton=event.target.closest('[data-af-month]');
        if(monthButton && app){const step=Number(monthButton.dataset.afMonth), base=step?calendarMonth:new Date();calendarMonth=new Date(base.getFullYear(),base.getMonth()+step,1);await list();return;}
        const daily=event.target.closest('[data-af-daily]');
        if(daily && app && dailyRows[daily.dataset.afDaily]){const mount=app.querySelector('[data-af-detail]');mount.removeAttribute('data-schedule-id');mount.innerHTML=dailyDetail(dailyRows[daily.dataset.afDaily]);mount.hidden=false;app.querySelector('[data-af-list]').hidden=true;loadDailyReports(mount);mount.focus();mount.scrollIntoView({block:'start',behavior:'smooth'});return;}
        const dayButton=event.target.closest('[data-af-day]');
        if(dayButton && app){const panel=app.querySelector('[data-af-day-panel]');app.querySelectorAll('[data-af-day]').forEach(button=>button.setAttribute('aria-pressed',String(button===dayButton)));const date=new Date(dayButton.dataset.afDay+'T12:00:00');panel.innerHTML='<h3>'+esc(date.toLocaleDateString('en-US',{weekday:'long',month:'long',day:'numeric',year:'numeric'}))+'</h3>'+dayButton.parentElement.querySelector('template').innerHTML;panel.hidden=false;panel.focus();return;}
        if(event.target.closest('[data-af-back]') && app){app.querySelector('[data-af-list]').hidden=false;app.querySelector('[data-af-detail]').hidden=true;window.history.replaceState(null,'','' + FCAL_ROUTE + '?view=mine');app.querySelector('[data-af-refresh]').focus();return;}
        const open = event.target.closest('[data-af-open]');
        if (open && app) {
            event.preventDefault(); const mount=app.querySelector('[data-af-detail]'); mount.hidden=false;app.querySelector('[data-af-list]').hidden=true;
            await detail(mount,open.dataset.afOpen); mount.focus(); mount.scrollIntoView({block:'start',behavior:'smooth'});
            window.history.replaceState(null,'','' + FCAL_ROUTE + '?view=mine&assignment='+open.dataset.afOpen); return;
        }
        if (event.target.closest('[data-af-refresh]') && app) {list(); return;}
        const reload = event.target.closest('[data-af-reload]');
        if (reload) {const mount=reload.closest('[data-schedule-id]'); detail(mount,mount.dataset.scheduleId); return;}
        const more = event.target.closest('[data-af-more]');
        if (more) {
            more.disabled=true;
            try {const data=await api({action:'list',group:more.dataset.afMore,page:more.dataset.page});more.insertAdjacentHTML('beforebegin',cards(data.groups[more.dataset.afMore],more.dataset.afMore));more.remove();}
            catch(error){more.disabled=false;app.querySelector('[data-af-message]').textContent=error.message;} return;
        }
        const older=event.target.closest('[data-af-older]');
        if (older) {
            older.disabled=true; const member=older.closest('[data-af-member]'); const mount=older.closest('[data-schedule-id]');
            try {const events=await api({action:'history',id:mount.dataset.scheduleId,employee_id:member.dataset.afMember,before:older.dataset.before});member.querySelector('[data-af-history]').insertAdjacentHTML('beforeend',history(events));if(events.length===30){older.dataset.before=events.at(-1).id;older.disabled=false;}else older.remove();}
            catch(error){older.disabled=false;member.querySelector('[data-af-save-message]').textContent=error.message;}
        }
    });
    document.addEventListener('submit', async event => {
        const dform=event.target.closest('[data-af-daily-form]');
        if(dform){event.preventDefault();const msg=dform.querySelector('[data-af-daily-msg]'),btn=dform.querySelector('button[type=submit]');btn.disabled=true;msg.className='af-muted';msg.textContent='Saving…';try{await multipart(dform,'daily_report',0);await loadDailyReports(dform.closest('[data-af-detail]'));}catch(error){msg.className='af-error';msg.textContent=error.message;btn.disabled=false;}return;}
        const reportForm=event.target.closest('[data-af-note],[data-af-report]');
        if(reportForm) {
            event.preventDefault(); if(reportForm.dataset.busy==='1') return;
            const mount=reportForm.closest('[data-schedule-id]'), message=reportForm.querySelector('[data-af-form-message]');
            reportForm.dataset.busy='1'; const button=reportForm.querySelector('button[type="submit"]'); button.disabled=true; message.textContent='Saving…';
            try {await multipart(reportForm,reportForm.hasAttribute('data-af-report')?'submit_report':'progress_note',mount.dataset.scheduleId); await detail(mount,mount.dataset.scheduleId); if(app) list();}
            catch(error) {message.className='af-error';message.textContent=error.message;}
            finally {reportForm.dataset.busy='0';button.disabled=false;} return;
        }
        const form=event.target.closest('[data-af-update],[data-af-correct]'); if(!form) return;
        event.preventDefault(); if(form.dataset.busy==='1') return;
        const member=form.closest('[data-af-member]'); const mount=form.closest('[data-schedule-id]');
        const message=member.querySelector('[data-af-save-message]');
        mount.querySelectorAll(':scope > .af-success').forEach(el=>el.remove());
        // Keep exact payload after an interrupted response; do not turn a retry into another transition.
        if (form.afProcessing) {message.textContent='Wait for picture processing to finish.';return;}
        if (form.afPictureError) {message.textContent='Picture processing failed. Choose another picture before saving.';return;}
        if (form.hasAttribute('data-af-update') && !(form.afPictures || []).length && !form.afPending) {message.className='af-error';message.textContent='Take at least 1 photo before saving (maximum 5).';return;}
        let payload=form.afPending;
        if (!payload) {
            payload=new FormData(form);
            for (const [name,value] of Object.entries({action:'update',id:mount.dataset.scheduleId,employee_id:member.dataset.afMember,version:member.dataset.version,request_key:key(),csrf_token:cfg.csrf,correction:form.hasAttribute('data-af-correct')?'1':'0'})) payload.set(name,value);
            for (const photo of (form.afPictures || [])) payload.append('pictures[]',photo.blob,'picture.jpg');
        }
        form.afPending=payload; form.dataset.busy='1';
        const controls=Array.from(member.querySelectorAll('button,input,select,textarea')); controls.forEach(c=>c.disabled=true);
        message.className='af-muted'; message.textContent='Saving field activity…';
        try {
            await api(payload,true); delete form.afPending;
            await detail(mount,mount.dataset.scheduleId);
            const success=document.createElement('p');success.className='af-success';success.setAttribute('role','status');success.textContent='Field activity saved and confirmed by the server.';mount.prepend(success);
            if(app) list();
        } catch(error) {if (error.definitive) delete form.afPending; message.className='af-error';message.textContent=error.message;}
        finally {form.dataset.busy='0';controls.forEach(c=>c.disabled=!!form.afPending && (c.form !== form || c.type !== 'submit'));}
    });
    // V2.742: read-only report summary dialog (Branch Inventory Monitoring "View report").
    function thumb(url, alt) {
        if (!/^audit_field_api\.php\?action=attachment&id=\d+$/.test(String(url || ''))) return '';
        return '<a class="af-sum-pic" href="'+esc(url)+'" target="_blank" rel="noopener" aria-label="Open picture in a new tab"><img src="'+esc(url)+'" alt="'+esc(alt)+'" loading="lazy"></a>';
    }
    function summaryBody(data) {
        const row=data.schedule || {};
        const head='<div class="af-sum-head"><strong>'+esc([row.branch_code,row.company].filter(Boolean).join(' · ') || 'Branch')+'</strong><span class="af-muted">'+dates(row)+'</span>'+(row.report_status?'<span class="af-status">'+esc(row.report_status)+'</span>':'')+'</div>';
        let reportBlock;
        if (data.report_unavailable) reportBlock='<p class="af-empty" role="status">Staff reports unavailable. '+esc(data.report_unavailable)+'</p>';
        else if (data.report && data.report.submitted_at) {
            const r=data.report;
            reportBlock='<section class="af-sum-block"><h3>Report</h3><p class="af-sum-text">'+esc(r.remarks || 'No remarks.')+'</p><p class="af-muted">Submitted by '+esc(r.author || 'Reporting staff')+' - '+esc(r.submitted_at)+'</p>'+thumb(r.attachment_url,'Report picture')+'</section>';
        } else if (!data.report) reportBlock='<p class="af-empty" role="status">Report details are not available for your role.</p>';
        else reportBlock='<p class="af-empty" role="status">No report submitted yet.</p>';
        const notes=Array.isArray(data.notes) ? data.notes : [];
        const notesBlock=notes.length ? '<section class="af-sum-block"><h3>Progress updates</h3><ol class="af-sum-notes">'+notes.map(n=>'<li><strong>'+esc(n.employee_name || 'Assigned staff')+'</strong> <small class="af-muted">'+esc(n.created_at || '')+'</small><p class="af-sum-text">'+esc(n.remarks)+'</p>'+thumb(n.attachment_url,'Progress update picture')+'</li>').join('')+'</ol></section>' : '';
        const team=Array.isArray(data.team) ? data.team : [];
        const activity='<section class="af-sum-block"><h3>Staff activity</h3>'+ (team.length ? team.map(m=>'<article class="af-person"><h3>'+esc(m.full_name)+'</h3>'+pill(m.activity)+'<p class="af-muted">'+time(m.updated_at)+'</p>'+(m.history && m.history.length ? '<div data-sum-history>'+history(m.history)+'</div>'+'' : '<p class="af-muted">No activity history available.</p>')+'</article>').join('') : '<p class="af-muted">No assigned staff.</p>')+'</section>';
        return head+activity+reportBlock+notesBlock;
    }
    function closeSummary(modal) {
        const back=modal.afReturn; modal.remove(); document.body.classList.remove('af-sum-open');
        document.removeEventListener('keydown', modal.afKey, true);
        if (back && back.isConnected) back.focus();
    }
    async function openSummary(trigger) {
        const id=trigger.dataset.afSummary;
        const modal=document.createElement('div');
        modal.className='af-sum-overlay';
        modal.innerHTML='<div class="af-sum" role="dialog" aria-modal="true" aria-labelledby="afSumTitle" tabindex="-1"><div class="af-sum-top"><h2 id="afSumTitle">Inventory report</h2><button type="button" class="btn" data-af-sum-close>Close</button></div><div class="af-sum-body" aria-live="polite"></div></div>';
        const box=modal.firstElementChild, body=modal.querySelector('.af-sum-body');
        modal.afReturn=trigger;
        modal.afKey=e=>{
            if (e.key==='Escape') {e.preventDefault(); e.stopPropagation(); closeSummary(modal); return;}
            if (e.key!=='Tab') return;
            const items=Array.from(box.querySelectorAll('a[href],button:not([disabled])'));
            if (!items.length) {e.preventDefault(); box.focus(); return;}
            const first=items[0], last=items[items.length-1];
            if (e.shiftKey && (document.activeElement===first || document.activeElement===box)) {e.preventDefault(); last.focus();}
            else if (!e.shiftKey && document.activeElement===last) {e.preventDefault(); first.focus();}
        };
        modal.addEventListener('click', e=>{ if (e.target===modal || e.target.closest('[data-af-sum-close]')) closeSummary(modal); });
        body.addEventListener('click', async e=>{ const button=e.target.closest('[data-sum-older]'); if (!button) return; button.disabled=true; try { const events=await api({action:'history',id,employee_id:button.dataset.sumOlder,before:button.dataset.before}); button.previousElementSibling.insertAdjacentHTML('beforeend',history(events)); if(events.length===30){button.dataset.before=events[events.length-1].id;button.disabled=false;} else button.remove(); } catch(error) {button.disabled=false; button.textContent='Retry earlier activity';} });
        document.addEventListener('keydown', modal.afKey, true);
        document.body.append(modal); document.body.classList.add('af-sum-open');
        box.querySelector('[data-af-sum-close]').focus();
        const load=async()=>{
            body.setAttribute('aria-busy','true');
            body.innerHTML='<p role="status" class="af-muted">Loading report…</p>';
            try {
                const data=await api({action:'detail',id});
                for (const member of (data.team || [])) { let page=member.history || []; const events=page.slice(); while (page.length===30) { page=await api({action:'history',id,employee_id:member.employee_id,before:page[page.length-1].id}); events.push(...page); } member.history=events.sort((a,b)=>String(a.created_at).localeCompare(String(b.created_at)) || Number(a.id)-Number(b.id)); }
                if (!modal.isConnected) return;
                body.innerHTML=summaryBody(data);
            } catch (error) {
                if (!modal.isConnected) return;
                body.innerHTML='<p class="af-error" role="alert">'+esc(error.message)+'</p><button type="button" class="btn" data-af-sum-retry>Retry</button>';
                body.querySelector('[data-af-sum-retry]').addEventListener('click', load);
            } finally { body.setAttribute('aria-busy','false'); }
        };
        load();
    }
    document.addEventListener('click', event => {
        const trigger=event.target.closest('[data-af-summary]');
        if (!trigger || document.querySelector('.af-sum-overlay')) return;
        event.preventDefault(); openSummary(trigger);
    });
    const scan=() => document.querySelectorAll('[data-af-monitor]:not([data-af-loaded])').forEach(mount=>{mount.dataset.afLoaded='1';mount.classList.add('af-monitor');detail(mount,mount.dataset.afMonitor);});
    new MutationObserver(scan).observe(document.body,{childList:true,subtree:true}); scan();
    if(app) {
        list();
        if(Number(app.dataset.schedule)>0){const mount=app.querySelector('[data-af-detail]');mount.hidden=false;app.querySelector('[data-af-list]').hidden=true;detail(mount,app.dataset.schedule);}
        const diagnostics=app.querySelector('[data-af-diagnostics]');
        if(diagnostics) api({action:'diagnostics'}).then(rows=>{diagnostics.innerHTML=rows.length?rows.map(r=>'<p>'+esc(r.full_name)+' · '+esc(r.issue)+'</p>').join(''):'<p>No missing active account links found.</p>';}).catch(error=>{diagnostics.textContent=error.message;});
    }
})();
