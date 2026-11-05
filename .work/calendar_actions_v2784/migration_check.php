<?php
require_once __DIR__.'/../../helpers/audit_field_operations.php';
$c=new mysqli('127.0.0.1','root','','codex_actions_v2784f',33318);
$server=aper_query($c,'SELECT @@port p,@@datadir d')[0];
if((int)$server['p']!==33318 || !str_ends_with(str_replace('\\','/',rtrim($server['d'],'/\\')),'/.work/calendar_ho_requests_v2783/db_fixture'))throw new RuntimeException('Wrong fixture server');
$before=aper_query($c,'SELECT * FROM audit_cal_activity_corrections ORDER BY id');
$sql=file_get_contents(__DIR__.'/../../migrations/audit_calendar_activity_corrections.sql');
$c->multi_query($sql);
do {if($r=$c->store_result())$r->free();} while($c->more_results()&&$c->next_result());
if($before!==aper_query($c,'SELECT * FROM audit_cal_activity_corrections ORDER BY id')||!acx_ready($c))throw new RuntimeException('Repeat changed corrections or failed schema checks');
echo "Migration repeat and preserved correction rows: PASS\n";
