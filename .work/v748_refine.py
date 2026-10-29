from pathlib import Path
p=Path('audit_calendar.php'); b=p.read_bytes(); crlf=b'\r\n' in b; s=b.decode().replace('\r\n','\n')
s=s.replace('$hasData = (bool) $years;', "$hasData = (bool) $years || $workspace === 'schedule';")
s=s.replace("    $staffRows = [];\n", "    $legacyCount = count(array_filter($rows, function ($row) { return empty($row['auditor_ids']) && (trim((string)$row['physical_by']) !== '' || trim((string)$row['reporting_by']) !== ''); }));\n    $staffRows = [];\n",1)
s=s.replace('    <?php if ($staffId === \'\'): ?>\n    <div class="table-wrap">', '    <?php if ($staffId === \'\'): ?>\n    <?php if ($legacyCount): ?><p class="meta"><?php echo $legacyCount; ?> name-only assignment(s) need identity review and are not included in staff sheets.</p><?php endif; ?>\n    <div class="table-wrap">',1)
s=s.replace("<div class=\"sub\"><?php echo $listRows ? ($pageOffset + 1)", "<div class=\"sub\"><?php if ($staffId === ''): ?><?php echo count($staffRoster); ?> active staff<?php else: ?><?php echo $listRows ? ($pageOffset + 1)",1)
s=s.replace("<?php echo $showUndated ? '' : ' · rows with an inventory date only'; ?></div><div class=\"sub\">Live system records", "<?php echo $showUndated ? '' : ' · rows with an inventory date only'; ?><?php endif; ?></div><div class=\"sub\">Live system records",1)
p.write_bytes(s.replace('\n','\r\n').encode() if crlf else s.encode())
