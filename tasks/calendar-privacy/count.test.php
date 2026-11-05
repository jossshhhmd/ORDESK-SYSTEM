<?php
$php = file_get_contents(__DIR__ . '/../../audit_calendar.php');
$start = strpos($php, '    $dailyCounts = null;');
$end = strpos($php, '    $staffRows = [];', $start);
if ($start === false || $end === false) throw new Exception('Count block not found');
$block = substr($php, $start, $end - $start);
$ready = true; $fail = false; $calls = [];
function acd_ready($conn) { global $ready; return $ready; }
function acal_effective_months($f) { return $f['effective']; }
function acd_calendar_rows($conn,$year,$months,$ids,$q) { global $calls,$fail; $calls=[$year,$months,$ids,$q]; if ($fail) throw new Exception('fixture'); return [['employee_id'=>'1'],['employee_id'=>'1'],['employee_id'=>'2'],['employee_id'=>null]]; }
$conn=null; $isRecords=false; $staffId=''; $f=['year'=>2026,'months'=>[11],'quarters'=>[],'effective'=>[11],'q'=>'search'];
eval($block);
if ($dailyCounts !== ['1'=>2,'2'=>1] || $calls !== [2026,[11],[],'search']) throw new Exception('Mapped counts or filter scope incorrect');
$fail=true; eval($block); if ($dailyCounts !== null) throw new Exception('Query failure reported as zero');
$fail=false; $f['quarters']=[1]; $f['effective']=[]; eval($block); if ($dailyCounts !== []) throw new Exception('Disjoint period did not stay empty');
echo "PASS: mapped counts, period scope and unavailable state\n";
