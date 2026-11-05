from pathlib import Path
import shutil
root=Path.cwd()
files=['assets/audit_field_operations.js','assets/audit_field_operations.css','audit_calendar.php']
backup=root/'_codex_backups/V2_782_Calendar_Readability_20261105'
for f in files:
    dest=backup/f
    assert not dest.exists(), 'Backup already exists'
    dest.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(root/f,dest)
def edit(f,old,new):
    p=root/f
    b=p.read_bytes(); a=old.encode(); c=new.encode()
    assert b.count(a)==1,(f,old[:70],b.count(a))
    p.write_bytes(b.replace(a,c))
js=files[0]
edit(js, "class=\"af-day-mobile\" data-af-day=", "class=\"af-day-mobile\" aria-pressed=\"false\" data-af-day=")
edit(js,"'+day+'<span>'+total+' '+(total===1?'activity':'activities')+'</span></button>","'+day+'<span class=\"af-day-count\" aria-hidden=\"true\">'+total+'</span></button>")
edit(js,"<div class=\"af-calendar-days\">'+days", "<p class=\"af-calendar-legend\">Badge = number of activities. Tap a date for details.</p><div class=\"af-calendar-days\">'+days")
edit(js,"panel.innerHTML='<h3>'+esc(dayButton.dataset.afDay)+'</h3>'+dayButton.parentElement.querySelector('template').innerHTML;panel.hidden=false;panel.focus();", "app.querySelectorAll('[data-af-day]').forEach(button=>button.setAttribute('aria-pressed',String(button===dayButton)));const date=new Date(dayButton.dataset.afDay+'T12:00:00');panel.innerHTML='<h3>'+esc(date.toLocaleDateString('en-US',{weekday:'long',month:'long',day:'numeric',year:'numeric'}))+'</h3>'+dayButton.parentElement.querySelector('template').innerHTML;panel.hidden=false;panel.focus();")
edit(files[1],'.af-day-mobile,.af-day-panel{display:none}', '.af-day-mobile,.af-day-panel,.af-calendar-legend{display:none}')
edit(files[1],'.af-day-mobile span{display:block;font-size:10px;line-height:1.2}', '.af-day-mobile .af-day-count{display:block;width:max-content;max-width:100%;margin:4px auto 0;padding:2px 5px;box-sizing:border-box;border-radius:10px;background:#eaf2ff;color:#174793;font-size:10px;font-weight:700;line-height:1.2;white-space:nowrap}.af-day-mobile[aria-pressed="true"]{background:#eaf2ff;border-radius:5px;outline:2px solid #2563eb;outline-offset:-2px}.af-calendar-legend{display:block;margin:0 0 10px;color:#536783;font-size:12px;line-height:1.4}.af-day-panel h3{margin:0 0 12px;font-size:18px;line-height:1.35}')
edit(files[2],'assets/audit_field_operations.css?v=2.780','assets/audit_field_operations.css?v=2.782')
edit(files[2],'assets/audit_field_operations.js?v=2.780','assets/audit_field_operations.js?v=2.782')
edit(files[2],'<!-- patch-v2.738 -->','<!-- patch-v2.738 --><!-- patch-v2.782 -->')
print('Backed up and edited 3 runtime files; byte replacements preserve line endings')
