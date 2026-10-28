from pathlib import Path
p=Path('assets/audit_field_operations.js')
s=p.read_bytes().decode('utf-8')
nl='\r\n' if '\r\n' in s else '\n'
s=s.replace('\r\n','\n')
a=s.index('    async function list() {')
b=s.index('    document.addEventListener(\'click\', async event => {',a)
s=s[:a]+'''    let calendarMonth = new Date();
    calendarMonth = new Date(calendarMonth.getFullYear(), calendarMonth.getMonth(), 1);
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
        return '<p class="af-muted">Assigned auditor: '+esc(data.person.full_name)+'</p><section aria-label="My assignment calendar"><div class="af-calendar-head"><button class="btn" type="button" data-af-month="-1" aria-label="Previous month">Previous</button><h2 aria-live="polite">'+esc(monthName)+'</h2><button class="btn" type="button" data-af-month="1" aria-label="Next month">Next</button></div><div class="af-calendar-week" aria-hidden="true">'+['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].map(d=>'<span>'+d+'</span>').join('')+'</div><div class="af-calendar-days">'+days+'</div>'+(!data.rows.length?'<p class="af-empty">No assignments this month.</p>':'')+'</section>';
    }
    async function list() {
        const mount = app.querySelector('[data-af-list]');
        const message = app.querySelector('[data-af-message]');
        const refresh = app.querySelector('[data-af-refresh]');
        mount.setAttribute('aria-busy','true'); refresh.disabled=true; message.className='';message.textContent='Loading schedules…';
        try {
            const data = await api({action:'month',year:calendarMonth.getFullYear(),month:calendarMonth.getMonth()+1});
            mount.innerHTML = data.mapping_required ? '<p class="af-empty">Your Audit account is not yet linked. Please contact your Audit Coordinator or System Administrator.</p>' : monthView(data);
            message.textContent='';
        } catch (error) {message.className='af-error';message.textContent=error.message;mount.innerHTML='<p class="af-empty">Assignments could not be refreshed.</p><button class="btn" type="button" data-af-refresh>Retry</button>';}
        finally {mount.setAttribute('aria-busy','false'); refresh.disabled=false;}
    }
''' + s[b:]
needle="        const menu=event.target.closest('[data-af-menu]');"
s=s.replace(needle,"        const monthButton=event.target.closest('[data-af-month]');\n        if(monthButton && app){calendarMonth=new Date(calendarMonth.getFullYear(),calendarMonth.getMonth()+Number(monthButton.dataset.afMonth),1);await list();return;}\n"+needle)
p.write_bytes(s.replace('\n',nl).encode('utf-8'))
