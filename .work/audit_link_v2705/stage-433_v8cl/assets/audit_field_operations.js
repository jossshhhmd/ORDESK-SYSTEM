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
            mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class="btn" type="button" data-af-back>← Back to assignments</button>' : '') + '<h2>Assignment details</h2><dl class="af-facts"><dt>Branch</dt><dd>' + esc(row.branch_name || 'Branch name not available') + ' · ' + esc(row.branch_code) + '</dd><dt>Inventory date</dt><dd>' + dates(row) + '</dd><dt>Company</dt><dd>' + esc(row.company || 'Not available') + '</dd><dt>Report progress</dt><dd>' + esc(row.report_status) + (row.report_due ? ' · Due ' + esc(row.report_due) : '') + '</dd><dt>Assigned staff</dt><dd>' + esc(data.team.map(m=>m.full_name).join(' / ') || data.legacy_physical || data.legacy_reporting || 'Unassigned Auditor') + '</dd><dt>Remarks</dt><dd>' + esc(row.remarks || 'None') + '</dd></dl><p class="af-notice">Individual field activity does not change report progress. Times: Asia/Manila.</p>' + (row.blocked ? '<p class="af-muted">' + esc(row.blocked) + '</p>' : '') + (!data.team.length ? '<p class="af-empty">No employee-ID assignments. An authorized coordinator must explicitly select Directory personnel when editing this schedule. Historical names are not account links.</p>' : data.team.map(m=>memberHtml(m,row)).join('')) + '<button class="btn" type="button" data-af-reload>Refresh activity</button>';
        } catch (error) { if (mount.dataset.ticket === ticket) mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class="btn" type="button" data-af-back>← Back to assignments</button>' : '') + '<p class="af-error" role="alert">' + esc(error.message) + '</p><button class="btn" type="button" data-af-reload>Try again</button>'; }
        finally { if (mount.dataset.ticket === ticket) mount.setAttribute('aria-busy','false'); }
    }
    function cards(data, group) {
        return data.rows.map(row => '<a class="af-card" href="audit_calendar.php?view=mine&amp;assignment=' + row.id + '" data-af-open="' + row.id + '"><span class="af-muted">' + dates(row) + '</span><strong>' + esc(row.branch_name || row.branch_code) + '</strong><p>' + esc([row.branch_code,row.company].filter(Boolean).join(' · ')) + '</p>' + pill(row.activity) + '<p>Report: ' + esc(row.report_status) + '</p>' + (row.blocked ? '<p class="af-muted">' + esc(row.blocked) + '</p>' : '') + '<span class="af-muted">Open assignment and teammates →</span></a>').join('') + (data.more ? '<button type="button" class="btn" data-af-more="' + group + '" data-page="' + (data.page+1) + '">Load more assignments</button>' : '');
    }
    const app = document.getElementById('afApp');
    async function list() {
        const mount = app.querySelector('[data-af-list]');
        const message = app.querySelector('[data-af-message]');
        const refresh = app.querySelector('[data-af-refresh]');
        mount.setAttribute('aria-busy','true'); refresh.disabled=true; message.className='';message.textContent='Loading schedules…';
        try {
            const data = await api({action:'list'});
            mount.innerHTML = data.mapping_required ? '<p class="af-empty">Your Audit account is not yet linked. Please contact your Audit Coordinator or System Administrator.</p>' : '<p class="af-muted">Assigned auditor: ' + esc(data.person.full_name) + '</p>' + Object.entries({today:"Today's Assignments",upcoming:'Upcoming Assignments',previous:'Previous Assignments'}).map(([group,title])=>'<section><h2>'+title+' <span class="af-muted">('+data.groups[group].total+')</span></h2><div class="af-grid" data-af-group="'+group+'">'+(data.groups[group].rows.length ? cards(data.groups[group],group) : '<p class="af-empty">No '+group+' assignments.</p>')+'</div></section>').join('');
            message.textContent='';
        } catch (error) {message.className='af-error';message.textContent=error.message;mount.innerHTML='<p class="af-empty">Assignments could not be refreshed.</p><button class="btn" type="button" data-af-refresh>Retry</button>';}
        finally {mount.setAttribute('aria-busy','false'); refresh.disabled=false;}
    }
    document.addEventListener('click', async event => {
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
