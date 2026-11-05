from pathlib import Path
p = Path('audit_calendar.php')
with p.open(encoding='utf-8', newline='') as f: s=f.read()
def replace(old,new):
    global s
    if s.count(old)!=1: raise ValueError(f'expected one match: {old[:80]!r}, found {s.count(old)}')
    s=s.replace(old,new,1)
nl='\r\n' if '\r\n' in s[:2000] else '\n'
replace('<!-- patch-v2.777-daily-activities -->','<!-- patch-v2.777-daily-activities -->\n<!-- patch-v2.778-calendar-privacy -->'.replace('\n',nl))
replace('            <div class="aud" id="aud" style="margin-bottom:12px" aria-label="Filter by auditor"></div>'+nl,'')
old='    $staffRows = [];'
new='''    $dailyCounts = null;
    if (!$isRecords && $staffId === '') {
        try {
            if (acd_ready($conn)) {
                $dailyCounts = [];
                $dailyMonths = acal_effective_months($f);
                $dailyRows = ($f['months'] && $f['quarters'] && !$dailyMonths) ? [] : acd_calendar_rows($conn, $f['year'], $dailyMonths, [], $f['q']);
                foreach ($dailyRows as $dailyRow) if ($dailyRow['employee_id'] !== null) {
                    $id = (string) $dailyRow['employee_id'];
                    $dailyCounts[$id] = ($dailyCounts[$id] ?? 0) + 1;
                }
            }
        } catch (Throwable $e) { error_log('ORDESK daily schedule count unavailable.'); }
    }
    $staffRows = [];'''.replace('\n',nl)
replace(old,new)
replace('<th scope="col">Matching assignments</th>','<th scope="col">Inventory assignments</th><th scope="col">Daily activities</th>')
replace("<?php echo $count; ?></td><td class=\"acal-staff-action\">", "<?php echo $count; ?></td><td><?php echo $dailyCounts === null ? 'Unavailable' : number_format($dailyCounts[(string)$id] ?? 0); ?></td><td class=\"acal-staff-action\">")
replace('assets/audit_calendar.js?v=2.777','assets/audit_calendar.js?v=2.778')
with p.open('w',encoding='utf-8',newline='') as f:f.write(s)
