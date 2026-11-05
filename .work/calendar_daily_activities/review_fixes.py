from pathlib import Path
root=Path(__file__).resolve().parents[2]
def replace(relative,old,new):
    path=root/relative; raw=path.read_bytes(); nl=b'\r\n' if b'\r\n' in raw else b'\n'
    old=old.encode().replace(b'\n',nl); new=new.encode().replace(b'\n',nl)
    assert raw.count(old)==1,(relative,old)
    path.write_bytes(raw.replace(old,new,1))
replace('audit_calendar.php',
    "            if (in_array($requestedYear, $filters['years'], true)) $filters['year'] = $requestedYear;",
    "            if (in_array($requestedYear, $filters['years'], true)) $filters['year'] = $requestedYear;\n            elseif ($filters['years'] && !in_array($filters['year'], $filters['years'], true)) $filters['year'] = $filters['years'][0];")
replace('audit_calendar.php',
    "        if (acd_ready($conn)) $calPayload['activities'] = acd_calendar_rows($conn, $f['year'], acal_effective_months($f), $f['auditors'], $f['q']);\n        else $calPayload['dailyNotice'] = acd_notice();",
    "        if (acd_ready($conn)) {\n            $dailyMonths = acal_effective_months($f);\n            if (!($f['months'] && $f['quarters'] && !$dailyMonths)) $calPayload['activities'] = acd_calendar_rows($conn, $f['year'], $dailyMonths, $f['auditors'], $f['q']);\n        } else $calPayload['dailyNotice'] = acd_notice();")
replace('helpers/audit_field_view.php',
    '<p class="daily-text"><?=nl2br(acal_h($activity[\'text\']))?></p>',
    '<p style="white-space:pre-wrap"><?=acal_h($activity[\'text\'])?></p>\n                    <p class="af-muted">Original staff: <?=acal_h($activity[\'source_staff_name\'])?></p>')
print('Resolved empty period intersection, daily-only default year and own fallback provenance/whitespace.')
