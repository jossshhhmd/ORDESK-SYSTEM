from pathlib import Path
def mod(path, replacements):
    p=Path(path);s=p.read_bytes().decode('utf-8');nl='\r\n' if '\r\n' in s else '\n';s=s.replace('\r\n','\n')
    for a,b,count in replacements:
        if s.count(a)!=count:raise RuntimeError(path+' '+str(s.count(a))+' matches')
        s=s.replace(a,b)
    p.write_bytes(s.replace('\n',nl).encode('utf-8'))
target='audit_calendar.php?view=dashboard&amp;workspace=calendar&amp;ho=1'
mod('audit_calendar.php', [('href="audit_time_off.php?view=ho"','href="'+target+'"',2)])
mod('audit_time_off.php', [('href="audit_time_off.php?view=ho"','href="'+target+'"',1)])
mod('assets/audit_calendar.js', [('<a href="audit_time_off.php?view=ho">add a Head Office activity</a>','<button type="button" class="btn sm" data-ho>add a Head Office activity</button>',1),('name="activity_text" maxlength="1000"','name="activity_text" maxlength="65535"',1)])
