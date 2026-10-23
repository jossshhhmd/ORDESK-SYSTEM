from pathlib import Path
p=Path('assets/audit_field_operations.js');s=p.read_text(encoding='utf-8')
s=s.replace("'<p>Report: ' + esc(row.report_status) + '</p><span class=\"af-muted\">", "'<p>Report: ' + esc(row.report_status) + '</p>' + (row.blocked ? '<p class=\"af-muted\">' + esc(row.blocked) + '</p>' : '') + '<span class=\"af-muted\">")
s=s.replace("mount.innerHTML = '<p class=\"af-error\" role=\"alert\">'", "mount.innerHTML = (mount.hasAttribute('data-af-detail') ? '<button class=\"btn\" type=\"button\" data-af-back>← Back to assignments</button>' : '') + '<p class=\"af-error\" role=\"alert\">'")
p.write_text(s,encoding='utf-8',newline='\n')
