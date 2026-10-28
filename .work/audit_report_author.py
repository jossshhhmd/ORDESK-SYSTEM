from pathlib import Path
p=Path('assets/audit_field_operations.js'); s=p.read_bytes(); a=b'Submitted \'+esc(report.submitted_at)'; b=b'Submitted by \'+esc(report.author || \'Reporting staff\')+\' - \'+esc(report.submitted_at)'; assert a in s; p.write_bytes(s.replace(a,b))
