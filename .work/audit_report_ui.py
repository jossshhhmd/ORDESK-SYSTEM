from pathlib import Path
p=Path('assets/audit_field_operations.js'); s=p.read_bytes().decode('utf-8'); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
marker='    async function detail(mount, id) {'
insert='''    function attachment(url) {
        if (!/^audit_field_api\\.php\\?action=attachment&id=\\d+$/.test(String(url || ''))) return '';
        return '<p><a href="'+esc(url)+'" target="_blank" rel="noopener">View picture</a></p>';
    }
    function reportPanel(data) {
        const report=data.report;
        if (!report && !Array.isArray(data.notes) && !data.can_note) return '';
        const notes=(data.notes || []).map(note=>'<li><p>'+esc(note.remarks)+'</p><small>'+esc(note.created_at || '')+'</small>'+attachment(note.attachment_url)+'</li>').join('');
        const progress=data.can_note ? '<form class="af-report-form" data-af-note enctype="multipart/form-data"><h3>Add progress update</h3><label>Remarks<textarea name="remarks" rows="3" maxlength="2000" required></textarea></label><label>Picture (optional)<input type="file" name="picture" accept="image/jpeg,image/png,image/webp"></label><button class="btn" type="submit">Save progress update</button><p role="status" aria-live="polite" data-af-form-message></p></form>' : '';
        const reportDetails=report ? '<h3>Report submission</h3><p><strong>'+esc(report.status === 'SUBMITTED' ? 'Submitted for TC review' : 'Not submitted')+'</strong></p>'+(report.submitted_at?'<p>'+esc(report.remarks || '')+'</p><p class="af-muted">Submitted '+esc(report.submitted_at)+'</p>'+attachment(report.attachment_url):'')+(report.can_submit?'<form class="af-report-form" data-af-report enctype="multipart/form-data"><label>Report remarks<textarea name="remarks" rows="4" maxlength="2000" required></textarea></label><label>Picture (optional)<input type="file" name="picture" accept="image/jpeg,image/png,image/webp"></label><button class="btn af-primary" type="submit">Submit report for TC review</button><p role="status" aria-live="polite" data-af-form-message></p></form>':'') : '';
        return '<section class="af-report-panel"><h2>Progress and report</h2>'+progress+(notes?'<h3>Progress updates</h3><ol class="af-report-notes">'+notes+'</ol>':'')+reportDetails+'</section>';
    }
    async function multipart(form, action, id) {
        const payload=new FormData(form); payload.set('action',action); payload.set('id',id); payload.set('csrf_token',cfg.csrf);
        const response=await fetch('audit_field_api.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:payload});
        const body=await response.json().catch(()=>{throw new Error('Your session may have ended. Reload and sign in before retrying.');});
        if (!response.ok || !body.ok) throw new Error(body.message || 'The update could not be saved.');
        return body.data;
    }
'''
assert marker in s;s=s.replace(marker,insert+marker)
s=s.replace("data.team.map(m=>memberHtml(m,row)).join('')) + '<button class=\"btn\" type=\"button\" data-af-reload>","data.team.map(m=>memberHtml(m,row)).join('')) + reportPanel(data) + '<button class=\"btn\" type=\"button\" data-af-reload>")
marker2="        const form=event.target.closest('[data-af-update],[data-af-correct]'); if(!form) return;"
replacement='''        const reportForm=event.target.closest('[data-af-note],[data-af-report]');
        if(reportForm) {
            event.preventDefault(); if(reportForm.dataset.busy==='1') return;
            const mount=reportForm.closest('[data-schedule-id]'), message=reportForm.querySelector('[data-af-form-message]');
            reportForm.dataset.busy='1'; const button=reportForm.querySelector('button[type="submit"]'); button.disabled=true; message.textContent='Saving…';
            try {await multipart(reportForm,reportForm.hasAttribute('data-af-report')?'submit_report':'progress_note',mount.dataset.scheduleId); await detail(mount,mount.dataset.scheduleId); if(app) list();}
            catch(error) {message.className='af-error';message.textContent=error.message;}
            finally {reportForm.dataset.busy='0';button.disabled=false;} return;
        }
''' + marker2
assert marker2 in s;s=s.replace(marker2,replacement);p.write_bytes(s.replace('\n',nl).encode('utf-8'))
