<?php
require 'helpers/audit_calendar_xlsx.php';
$file = acal_monitor_xlsx(['Branch'], [
    ['name'=>'Rosella / Example', 'id'=>1, 'rows'=>[['Shared'], ['Single']]],
    ['name'=>'Marjore', 'id'=>2, 'rows'=>[['Shared']]],
    ['name'=>'Marjore', 'id'=>3, 'rows'=>[]],
], [['Shared','Rosella','Arrived at Branch','2026-10-29']]);
copy($file, '.work/v748_fixture.xlsx'); unlink($file);
