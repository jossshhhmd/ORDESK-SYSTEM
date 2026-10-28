from pathlib import Path
p=Path('assets/audit_field_operations.js'); s=p.read_bytes().decode('utf-8'); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
s=s.replace("'<li><p>'+esc(note.remarks)+'</p><small>'+esc(note.created_at || '')+'</small>'", "'<li><strong>'+esc(note.employee_name || 'Assigned staff')+'</strong><p>'+esc(note.remarks)+'</p><small>'+esc(note.created_at || '')+'</small>'")
s=s.replace('maxlength="2000"','maxlength="4000"').replace('Picture (optional)<input','Picture (optional; JPG, PNG or WebP, up to 5 MB)<input')
s=s.replace("'<p class=\"af-muted\">Submitted '+esc(report.submitted_at)+'</p>'", "'<p class=\"af-muted\">Submitted by '+esc(report.author || 'Reporting staff')+' · '+esc(report.submitted_at)+'</p>'")
s=s.replace("const response=await fetch('audit_field_api.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:payload});", "let response;\n        try {response=await fetch('audit_field_api.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:payload});}\n        catch(error){throw new Error('Connection interrupted. The update may have been saved; refresh activity to check before trying again.');}")
p.write_bytes(s.replace('\n',nl).encode('utf-8'))
