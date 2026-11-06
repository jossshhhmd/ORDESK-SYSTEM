from pathlib import Path
import shutil
R=Path.cwd(); B=R/'_codex_backups/V2_791_KPI_UI_20261106'
p=R/'audit_calendar.php'; before=p.read_bytes(); B.mkdir(parents=True,exist_ok=True)
if (B/p.name).exists(): assert (B/p.name).read_bytes()==before, 'Source changed after backup'
else: shutil.copy2(p,B/p.name)
t=before.decode('utf-8').replace('\r\n','\n').replace('\n','\r\n')
def replace(a,b):
 global t
 assert t.count(a)==1, (a[:90],t.count(a))
 t=t.replace(a,b)
replace('<link rel="stylesheet" href="assets/audit_calendar.css?v=2.790">','<link rel="stylesheet" href="assets/audit_calendar.css?v=2.790">\r\n<link rel="stylesheet" href="assets/audit_calendar_kpi_ui.css?v=2.791">')
replace('<section id="acalKpiDetails" class="panel tc-details" aria-labelledby="acalKpiHeading">', '''<!-- patch-v2.791-kpi-ui -->
<section id="acalKpiDetails" class="panel tc-details" aria-labelledby="acalKpiHeading" x-data>'''.replace('\n','\r\n'))
a=t.index('<div class="tc-details-head"><div><h2 id="acalKpiHeading"')
b=t.index('<?php foreach ($g[\'rows\'] as $r): $names',a)
t=t[:a]+'''<div class="tc-details-head"><div><p class="tc-eyebrow">Branch overview</p><h2 id="acalKpiHeading" tabindex="-1"><?php echo acal_h($tcLabels[$tcKey]); ?></h2><p><?php echo number_format($tcPage['total']); ?> branch-periods · <?php echo acal_h($scopeLabel); ?> · Current card filters</p></div><a class="tw:kpi-btn" href="<?php echo acal_h($tcUrl('')); ?>#acalKpi-<?php echo $tcKey; ?>">Close details</a></div>
<?php if (!$tcPage['total']): ?><p class="tc-empty">No branch-periods match this card and the current filters.</p><?php else: ?>
<div class="tc-toolbar tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3"><p>Showing <?php echo ($tcPage['page'] - 1) * 20 + 1; ?>–<?php echo min($tcPage['page'] * 20, $tcPage['total']); ?> of <?php echo number_format($tcPage['total']); ?></p><div class="tw:flex tw:flex-wrap tw:gap-2" x-cloak><button class="tw:kpi-btn" type="button" x-on:click="$root.querySelectorAll('details.tc-inventory').forEach(item => item.open = true)">Expand page</button><button class="tw:kpi-btn" type="button" x-on:click="$root.querySelectorAll('details.tc-inventory').forEach(item => item.open = false)">Collapse page</button></div></div>
<?php endif; ?>
<div class="tc-detail-list">
<?php foreach ($tcPage['groups'] as $g): ?>
<article class="tc-detail-item tw:kpi-card">
<div class="tc-branch-overview"><div><div class="tw:flex tw:flex-wrap tw:items-center tw:gap-2"><h3><?php echo acal_h($g['code']); ?></h3><span class="tw:kpi-badge tc-neutral"><?php echo acal_h($g['group']); ?></span><span class="tw:kpi-badge tc-neutral"><?php echo acal_h($g['year'] . ' ' . $g['period']); ?></span></div>
<p class="tc-company"><?php echo acal_h(implode(' · ', array_unique(array_column($g['rows'], 'company')))); ?></p><p class="tc-area">Area · <?php echo acal_h(implode(', ', array_unique(array_column($g['rows'], 'area')))); ?></p></div>
<dl class="tc-statuses"><div><dt>Visit</dt><dd><span class="tw:kpi-badge <?php echo $g['visited'] ? 'tc-success' : 'tc-neutral'; ?>"><?php echo $g['visited'] ? 'Visited' : ($g['planned'] ? 'Planned visit' : 'Not scheduled'); ?></span></dd></div>
<div><dt>Initial report</dt><dd><span class="tw:kpi-badge <?php echo $g['submitted'] ? 'tc-success' : 'tc-pending'; ?>"><?php echo $g['submitted'] ? 'Submitted' : 'Not submitted'; ?></span></dd></div>
<div><dt>Final report</dt><dd><span class="tw:kpi-badge <?php echo $g['closed'] ? 'tc-success' : 'tc-neutral'; ?>"><?php echo $g['closed'] ? 'Closed' : 'Open'; ?></span><?php if ($g['closed_late']): ?><span class="tc-late">Closed late</span><?php endif; ?></dd></div></dl></div>
<details class="tc-inventory"><summary>View <?php echo count($g['rows']); ?> inventory record(s) · Dates, staff &amp; reports</summary><div class="tc-source-list">
'''.replace('\n','\r\n')+t[b:]
replace("<?php endforeach; ?></details></article>\r\n<?php endforeach; ?>\r\n<nav class=\"tc-details-head\"", "<?php endforeach; ?></div></details></article>\r\n<?php endforeach; ?>\r\n</div>\r\n<nav class=\"tc-details-head tc-pagination\"")
# Only replace the two pagination button classes inside this panel.
a=t.index('<nav class="tc-details-head tc-pagination"'); b=t.index('</nav>',a)
t=t[:a]+t[a:b].replace('class="btn btn-light"','class="tw:kpi-btn"').replace('<div>','<div class="tw:flex tw:flex-wrap tw:gap-2">')+t[b:]
replace('<script src="assets/audit_calendar.js?v=2.790" defer></script>', '<script src="assets/audit_calendar.js?v=2.790" defer></script>\r\n<?php if (!empty($tcPage)): ?><script src="assets/calendar_kpi_alpine.min.js?v=3.17.5" defer></script><?php endif; ?>')
p.write_bytes(t.replace('\r\n','\n').encode('utf-8'))
assert t.count('\r\n')==t.count('\n'), 'CRLF churn'
print('Patched audit_calendar.php; original backed up.')
