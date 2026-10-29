<?php
require 'helpers/audit_calendar_xlsx.php';
$p=acal_monitor_xlsx(['Branch'],[['=1+1']],[['B','Staff','On the Way','2026-01-01 09:00:00']]);
$z=new ZipArchive(); if ($z->open($p)!==true) throw new Exception('zip open');
$book=$z->getFromName('xl/workbook.xml'); $sheet=$z->getFromName('xl/worksheets/sheet1.xml'); $activity=$z->getFromName('xl/worksheets/sheet2.xml');
if (strpos($book,'name="Monitoring"')===false || strpos($book,'name="Staff Activity"')===false || strpos($sheet,'t="inlineStr"')===false || strpos($sheet,'<f>')!==false || strpos($activity,'On the Way')===false) throw new Exception('fixture failed');
$z->close(); unlink($p); echo "XLSX fixture PASS\n";
