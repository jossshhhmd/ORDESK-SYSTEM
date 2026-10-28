/* V2.705: bounded loading with retry; server-rendered state survives missing assets. */
(() => {
    'use strict';
    const config = document.getElementById('afConfig');
    let cfg;
    try {
        cfg = JSON.parse(config?.textContent || '');
        if (!cfg || !cfg.labels || !cfg.csrf) throw new Error('Invalid field configuration');
    } catch (error) {
        const mount=document.querySelector('[data-af-message]');
        if(mount){mount.className='af-error';mount.textContent='Schedule controls could not start. Reload this page or contact your System Administrator.';const retry=document.createElement('a');retry.className='btn';retry.href='audit_calendar.php?view=mine';retry.textContent='Retry';mount.append(retry);}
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
            const encoded = new URLSearchParams(params);
            const response = await fetch('audit_field_api.php' + (post ? '' : '?' + encoded), {
                method: post ? 'POST' : 'GET', credentials:'same-origin', cache:'no-store', signal:controller.signal,
                headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}, ...(post ? {body:encoded} : {})
            });
            const body = await response.json().catch(() => {throw new Error('Your session may have ended. Reload this page and sign in before retrying.');});
            if (!response.ok || !body.ok) throw new Error(body.message || 'The request could not be completed.');
            return body.data;
        } catch (error) {
            if (error.name === 'AbortError' || error instanceof TypeError) throw new Error('Connection interrupted. A save may still have reached the server. Retry the same action or refresh to confirm its status.');
            throw error;
        } finally { clearTimeout(timer); }
    }
    function history(events) {
        return '<ol class="af-timeline">' + events.map(event => '<li><strong>' + esc(labels[event.to_status]) + '</strong><p class="af-muted">' + time(event.created_at) + '</p><p class="af-muted">' + esc(event.actor_name) + (String(event.actor_user_id) !== String(event.effective_user_id) ? ' acting as ' + esc(event.effective_name) : '') + '</p>' + (Number(event.is_correction) ? '<p>Correction: ' + esc(event.reason) + '</p>' : '') + '</li>').join('') + '</ol>';
    }
    function memberHtml(member, row) {
        const next = steps[steps.indexOf(member.activity)+1];
        const update = member.can_update && next ? '<form data-af-update><input type="hidden" name="status" value="' + esc(next) + '"><button class="btn af-primary" type="submit">Mark ' + esc(labels[next]) + '</button></form>' : '';
        const correction = member.can_correct ? '<details class="af-correct"><summary>Correct field activity</summary><form data-af-correct><label>Correct status<select name="status">' + steps.filter(s => s !== member.activity).map(s=>'<option value="'+s+'">'+esc(labels[s])+'</option>').join('') + '</select></label><label>Reason<textarea name="reason" minlength="5" maxlength="500" rows="3" required></textarea></label><button class="btn" type="submit">Save correction</button></form></details>' : '';
        const more = member.history.length === 30 ? '<button type="button" class="btn" data-af-older data-before="' + esc(member.history.at(-1).id) + '">Load earlier activity</button>' : '';
        return '<article class="af-person" data-af-member="' + esc(member.employee_id) + '" data-version="' + esc(member.version) + '"><h3>' + esc(member.full_name) + (member.mine ? ' · You' : '') + '</h3><p class="af-muted">' + esc(member.kinds.replace('physical','Physical count').replace('reporting','Reporting').replace(',',' / ')) + '</p>' + pill(member.activity) + '<p class="af-muted">' + time(member.updated_at) + '</p>' + (cfg.coordinator && !member.user_id ? '<p class="af-error">No linked login account. Review the employee account link.</p>' : '') + '<div role="status" aria-live="polite" data-af-save-message></div><div class="af-actions">' + update + '</div>' + correction + '<div data-af-history>' + (member.history.length ? history(member.history) : (member.mine || cfg.coordinator ? '<p class="af-muted">Scheduled · No activity changes recorded.</p>' : '')) + '</div>' + more + '</article>';
    }
    function attachment(url) {
        if (!/^audit_field_api\.php\?action=attachment&id=\d+$/.test(String(url || ''))) return '';
        return '<p><a href="'+esc(url)+'" target="_blank" rel="noopener">View picture</a></p>';
    }
    function reportPanel(data) {
        if (data.report_unavailable) return '<section class="af-report-panel"><h2>Progress and report</h2><p class="af-error" role="alert">'+esc(data.report_unavailable)+'</p></section>';
        const report=data.report;
        if (!report && !Array.isArray(data.notes) && !data.can_note) return '';
        const notes=(data.notes || []).map(note=>'<li><strong>'+esc(note.employee_name || 'Assigned staff')+'</strong><p>'+esc(note.remarks)+'</p><small>'+esc(note.created_at || '')+'</small>'+attachment(note.attachment_url)+'</li>').join('');
        const progress=data.can_note ? '<form class="af-report-form" data-af-note enctype="multipart/form-data"><h3>Add progress update</h3><label>Remarks<textarea name="remarks" rows="3" maxlength="4000" required></textarea></label><label>Picture (optional; JPG, PNG or WebP, up to 5 MB)<input type="file" name="picture" accept="image/jpeg,image/png,image/webp"></label><button class="btn" type="submit">Save progress update</button><p role="status" aria-live="polite" data-af-form-message></p></form>' : '';
        const reportDetails=report ? '<h3>Report submission</h3><p><strong>'+esc(report.historical ? (data.schedule && data.schedule.report_status === 'Closed' ? 'Previous reporter submission retained.' : 'Previous submission - current assigned reporter must submit before closure.') : (report.status === 'SUBMITTED' ? 'Submitted for TC review' : 'Not submitted'))+'</strong></p>'+(report.submitted_at?'<p>'+esc(report.remarks || '')+'</p><p class="af-muted">Submitted by '+esc(report.author || 'Reporting staff')+' - '+esc(report.submitted_at)+'</p>'+attachment(report.attachment_url):'')+(report.can_submit?'<form class="af-report-form" data-af-report enctype="multipart/form-data"><label>Report remarks<textarea name="remarks" rows="4" maxlength="4000" required></textarea></label><label>Picture (optional; JPG, PNG or WebP, up to 5 MB)<input type="file" name="picture" accept="image/jpeg,image/png,image/webp"></label><button class="btn af-primary" type="submit">Submit report for TC review</button><p role="status" aria-live="polite" data-af-form-message></p></form>':'') : '';
        return '<section class="af-report-panel"><h2>Progress and report</h2>'+progress+(notes?'<h3>Progress updates</h3><ol class="af-report-notes">'+notes+'</ol>':'')+reportDetails+'</section>';
    }
    async function multipart(form, action, id) {
        const payload=new FormData(form); payload.set('action',action); payload.set('id',id); payload.set('csrf_token',cfg.csrf);
        let response;
        try {response=await fetch('audit_field_api.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:payload});}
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
            mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class="btn" type="button" data-af-back>← Back to assignments</button>' : '') + '<h2>Assignment details</h2><dl class="af-facts"><dt>Branch</dt><dd>' + esc(row.branch_name || 'Branch name not available') + ' · ' + esc(row.branch_code) + '</dd><dt>Inventory date</dt><dd>' + dates(row) + '</dd><dt>Company</dt><dd>' + esc(row.company || 'Not available') + '</dd><dt>Report progress</dt><dd>' + esc(row.report_status) + (row.report_due ? ' · Due ' + esc(row.report_due) : '') + '</dd><dt>Assigned staff</dt><dd>' + esc(data.team.map(m=>m.full_name).join(' / ') || data.legacy_physical || data.legacy_reporting || 'Unassigned Auditor') + '</dd><dt>Remarks</dt><dd>' + esc(row.remarks || 'None') + '</dd></dl><p class="af-notice">Individual field activity does not change report progress. Times: Asia/Manila.</p>' + (row.blocked ? '<p class="af-muted">' + esc(row.blocked) + '</p>' : '') + (!data.team.length ? '<p class="af-empty">No employee-ID assignments. An authorized coordinator must explicitly select Directory personnel when editing this schedule. Historical names are not account links.</p>' : data.team.map(m=>memberHtml(m,row)).join('')) + reportPanel(data) + '<button class="btn" type="button" data-af-reload>Refresh activity</button>';
        } catch (error) { if (mount.dataset.ticket === ticket) mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class="btn" type="button" data-af-back>← Back to assignments</button>' : '') + '<p class="af-error" role="alert">' + esc(error.message) + '</p><button class="btn" type="button" data-af-reload>Try again</button>'; }
        finally { if (mount.dataset.ticket === ticket) mount.setAttribute('aria-busy','false'); }
    }
    function cards(data, group) {
        return data.rows.map(row => '<a class="af-card" href="audit_calendar.php?view=mine&amp;assignment=' + row.id + '" data-af-open="' + row.id + '"><span class="af-muted">' + dates(row) + '</span><strong>' + esc(row.branch_name || row.branch_code) + '</strong><p>' + esc([row.branch_code,row.company].filter(Boolean).join(' · ')) + '</p>' + pill(row.activity) + '<p>Report: ' + esc(row.report_status) + '</p>' + (row.blocked ? '<p class="af-muted">' + esc(row.blocked) + '</p>' : '') + '<span class="af-muted">Open assignment and teammates →</span></a>').join('') + (data.more ? '<button type="button" class="btn" data-af-more="' + group + '" data-page="' + (data.page+1) + '">Load more assignments</button>' : '');
    }
    const app = document.getElementById('afApp');
    let calendarMonth = new Date();
    calendarMonth = new Date(calendarMonth.getFullYear(), calendarMonth.getMonth(), 1);
    let monthRequest = 0;
    function monthView(data) {
        const year=calendarMonth.getFullYear(), month=calendarMonth.getMonth();
        const first=new Date(year,month,1).getDay(), count=new Date(year,month+1,0).getDate();
        const monthName=calendarMonth.toLocaleDateString('en-US',{month:'long',year:'numeric'});
        const prefix=year+'-'+String(month+1).padStart(2,'0')+'-';
        let days='';
        for(let i=0;i<first;i++) days+='<div class="af-day af-day-empty" aria-hidden="true"></div>';
        for(let day=1;day<=count;day++) {
            const date=prefix+String(day).padStart(2,'0');
            const events=data.rows.filter(row=>row.date && row.date<=date && (row.end_date || row.date)>=date);
            days+='<div class="af-day"><span class="af-day-number">'+day+'</span>'+events.map(row=>'<a href="audit_calendar.php?view=mine&amp;assignment='+Number(row.id)+'" data-af-open="'+Number(row.id)+'" class="af-day-event" aria-label="'+esc(date+' '+row.branch_code+' '+row.activity)+'"><strong>'+esc(row.branch_code)+'</strong><span>'+esc(labels[row.activity] || row.activity)+'</span></a>').join('')+'</div>';
        }
        return '<p class="af-muted">Assigned auditor: '+esc(data.person.full_name)+'</p><section aria-label="My assignment calendar"><div class="af-calendar-head"><button class="btn" type="button" data-af-month="-1" aria-label="Previous month">Previous</button><h2 aria-live="polite">'+esc(monthName)+'</h2><button class="btn" type="button" data-af-month="1" aria-label="Next month">Next</button></div><div class="af-calendar-week" aria-hidden="true">'+['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].map(d=>'<span>'+d+'</span>').join('')+'</div><div class="af-calendar-days">'+days+'</div>'+(!data.rows.length?'<p class="af-empty">No assignments this month.</p>':'')+'</section>'+((data.undated || []).length?'<section><h2>Not yet scheduled</h2><div class="af-grid">'+cards({rows:data.undated,more:false},'undated')+'</div></section>':'');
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
            mount.innerHTML = data.mapping_required ? '<p class="af-empty">Your Audit account is not yet linked. Please contact your Audit Coordinator or System Administrator.</p>' : monthView(data);
            message.textContent='';
        } catch (error) {if (request !== monthRequest) return; message.className='af-error';message.textContent=error.message;mount.innerHTML='<p class="af-empty">Assignments could not be refreshed.</p><button class="btn" type="button" data-af-refresh>Retry</button>';}
        finally {if (request === monthRequest) {mount.setAttribute('aria-busy','false'); refresh.disabled=false;}}
    }
    document.addEventListener('click', async event => {
        const monthButton=event.target.closest('[data-af-month]');
        if(monthButton && app){calendarMonth=new Date(calendarMonth.getFullYear(),calendarMonth.getMonth()+Number(monthButton.dataset.afMonth),1);await list();return;}
        const menu=event.target.closest('[data-af-menu]');
        if(menu){const expanded=document.body.classList.toggle('af-menu-open');menu.setAttribute('aria-expanded',String(expanded));return;}
        if(event.target.closest('[data-af-back]') && app){app.querySelector('[data-af-list]').hidden=false;app.querySelector('[data-af-detail]').hidden=true;window.history.replaceState(null,'','audit_calendar.php?view=mine');app.querySelector('[data-af-refresh]').focus();return;}
        const open = event.target.closest('[data-af-open]');
        if (open && app) {
            event.preventDefault(); const mount=app.querySelector('[data-af-detail]'); mount.hidden=false;app.querySelector('[data-af-list]').hidden=true;
            await detail(mount,open.dataset.afOpen); mount.focus(); mount.scrollIntoView({block:'start',behavior:'smooth'});
            window.history.replaceState(null,'','audit_calendar.php?view=mine&assignment='+open.dataset.afOpen); return;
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
        const payload=form.afPending || Object.assign(Object.fromEntries(new FormData(form)),{action:'update',id:mount.dataset.scheduleId,employee_id:member.dataset.afMember,version:member.dataset.version,request_key:key(),csrf_token:cfg.csrf,correction:form.hasAttribute('data-af-correct')?'1':'0'});
        form.afPending=payload; form.dataset.busy='1';
        const controls=Array.from(member.querySelectorAll('button,input,select,textarea')); controls.forEach(c=>c.disabled=true);
        message.className='af-muted'; message.textContent='Saving field activity…';
        try {
            await api(payload,true); delete form.afPending;
            await detail(mount,mount.dataset.scheduleId);
            const success=document.createElement('p');success.className='af-success';success.setAttribute('role','status');success.textContent='Field activity saved and confirmed by the server.';mount.prepend(success);
            if(app) list();
        } catch(error) {message.className='af-error';message.textContent=error.message;}
        finally {form.dataset.busy='0';controls.forEach(c=>c.disabled=false);}
    });
    const scan=() => document.querySelectorAll('[data-af-monitor]:not([data-af-loaded])').forEach(mount=>{mount.dataset.afLoaded='1';mount.classList.add('af-monitor');detail(mount,mount.dataset.afMonitor);});
    new MutationObserver(scan).observe(document.body,{childList:true,subtree:true}); scan();
    if(app) {
        const sidebar=document.querySelector('.sidebar');if(sidebar)sidebar.id='afMobileSidebar';
        list();
        if(Number(app.dataset.schedule)>0){const mount=app.querySelector('[data-af-detail]');mount.hidden=false;app.querySelector('[data-af-list]').hidden=true;detail(mount,app.dataset.schedule);}
        const diagnostics=app.querySelector('[data-af-diagnostics]');
        if(diagnostics) api({action:'diagnostics'}).then(rows=>{diagnostics.innerHTML=rows.length?rows.map(r=>'<p>'+esc(r.full_name)+' · '+esc(r.issue)+'</p>').join(''):'<p>No missing active account links found.</p>';}).catch(error=>{diagnostics.textContent=error.message;});
    }
})();
