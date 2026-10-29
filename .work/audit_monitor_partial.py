from pathlib import Path
p=Path('audit_calendar.php')
b=p.read_bytes()
old=b"</strong><small><?php echo acal_h(implode('"
pos=b.find(old,b.find(b'<table class="acal-table acal-monitor"'))
if pos<0: raise SystemExit('branch marker missing')
end=b.find(b'</small></td>',pos)
if end<0: raise SystemExit('branch end missing')
end+=len(b'</small>')
addition=b"<small><b>Assigned staff:</b> <?php echo acal_h(implode(', ', array_unique(array_merge($names['pn'] ?? [], $names['rn'] ?? []))) ?: 'Not assigned'); ?></small>"
b=b[:end]+addition+b[end:]
start=b.index(b'<table class="acal-table acal-monitor"'); stop=b.index(b'</tbody></table>',start)
part=b[start:stop]
labels=[b'No',b'Branch',b'Company',b'Inventory date',b'Audit status',b'Types of inventory',b'Physical inventory',b'Reporting',b'Closed report date',b'Audit TC remarks',b'Activity / report']
import re
idx=0
def label(m):
 global idx
 if idx>=len(labels): raise ValueError('too many cells')
 label=labels[idx];idx+=1
 return b'<td data-label="'+label+b'"'+m.group(1)+b'>'
part=re.sub(rb'<td([^>]*)>',label,part)
if idx!=len(labels): raise SystemExit('unexpected cell count '+str(idx))
b=b[:start]+part+b[stop:]
b=b.replace(b'assets/audit_calendar.css?v=2.741',b'assets/audit_calendar.css?v=2.745')
b=b.replace(b'assets/audit_field_operations.css?v=2.743',b'assets/audit_field_operations.css?v=2.745')
b=b.replace(b'<!-- patch-v2.744 -->',b'<!-- patch-v2.744 --><!-- patch-v2.745 -->')
p.write_bytes(b)
p=Path('assets/audit_calendar.css'); b=p.read_bytes(); nl=b'\r\n' if b'\r\n' in b else b'\n'; b+=nl+b'/* V2.745: readable monitoring cards on narrow screens. */'+nl+b'@media(max-width:900px){.acal-table-panel .table-wrap{overflow:visible}.acal-monitor{display:block;min-width:0;table-layout:auto}.acal-monitor thead{display:none}.acal-monitor tbody,.acal-monitor tr{display:block}.acal-monitor tr{margin:0 0 14px;border:1px solid #d5e0f2;border-radius:10px;overflow:hidden}.acal-monitor td{display:grid;grid-template-columns:minmax(100px,35%) minmax(0,1fr);gap:8px;padding:8px 10px;white-space:normal}.acal-monitor td:before{content:attr(data-label);font-weight:700;color:#244e96}.acal-monitor td>*{min-width:0}.acal-monitor td.acal-date{white-space:normal}}'+nl; p.write_bytes(b)
p=Path('assets/audit_field_operations.css');b=p.read_bytes();nl=b'\r\n' if b'\r\n' in b else b'\n';b+=nl+b'/* V2.745: keep dialog controls visible within the available viewport. */'+nl+b'.af-sum{max-height:calc(100dvh - 32px)}.af-sum-top{flex-shrink:0}.af-sum-body{overscroll-behavior:contain}@media(max-width:480px){.af-sum{max-height:calc(100dvh - 16px)}}'+nl;p.write_bytes(b)
