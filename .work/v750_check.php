<?php
require 'helpers/audit_calendar.php';
$f=['months'=>[],'quarters'=>[],'q'=>'','areas'=>[],'companies'=>[],'types'=>[],'statuses'=>[],'auditors'=>[]];
$base=['inactive'=>0,'month_no'=>1,'quarter_no'=>1,'area'=>'A','company'=>'C','type_group'=>'REGULAR','status'=>'PLANNED','auditor_ids'=>[],'branch_code'=>'B','remarks'=>''];
$rows=[array_merge($base,['id'=>1,'inventory_date'=>'2024-01-01']),array_merge($base,['id'=>2,'inventory_date'=>null]),array_merge($base,['id'=>3,'inventory_date'=>'2026-03-01'])];
$filtered=acal_apply_filters($rows,$f); if(count($filtered)!==3) exit(1);
$sorted=acal_sort_monitor($filtered,'latest'); if(array_column($sorted,'id')!==[3,1,2]) exit(2);
$f['q']='B'; if(count(acal_apply_filters($rows,$f))!==3) exit(3);
echo "PASS: filtered dated/undated rows and latest sort\n";
