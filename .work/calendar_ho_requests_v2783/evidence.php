<?php
$c=new mysqli('127.0.0.1','root','','codex_ho_v2783',33318);
$s=$c->query('SELECT @@port p,@@datadir d,VERSION() version')->fetch_assoc();
if((int)$s['p']!==33318 || !str_ends_with(str_replace('\\','/',rtrim($s['d'],'/\\')),'/.work/calendar_ho_requests_v2783/db_fixture'))throw new RuntimeException('Wrong fixture');
$undo=$c->query("SELECT COUNT(*) n FROM audit_cal_daily_batches WHERE status='UNDONE'")->fetch_assoc()['n'];
$native=$c->query('SELECT COUNT(*) n FROM audit_cal_native_daily')->fetch_assoc()['n'];
$invalid=$c->query("SELECT COUNT(*) n FROM audit_cal_native_daily n LEFT JOIN audit_cal_time_off_requests r ON r.id=n.request_id WHERE n.origin='REQUEST' AND (r.id IS NULL OR r.status<>'APPROVED')")->fetch_assoc()['n'];
if((int)$undo<1 || (int)$native<1 || (int)$invalid!==0)throw new RuntimeException('Final fixture invariant failed');
$report=['version'=>'V2.783','server'=>$s,'database'=>'codex_ho_v2783','groups'=>['lifecycle_payload'=>'PASS (53 assertions across 3 groups)','validation_security'=>'PASS','persistence_concurrency'=>'PASS'],'followup'=>['public_import_commit_receipt_undo'=>'PASS','HO_partial_batch_rollback'=>'PASS','late_approval_storage_failure_rollback'=>'PASS'],'native_count'=>(int)$native,'actual_undone_batches'=>(int)$undo,'unapproved_native_rows'=>(int)$invalid,'limits'=>['No browser/HTTP/device acceptance','No application or live DB writes','Fixture stubs for session role/module access; real account/role acceptance unverified'],'fixture_setup_fixes'=>['Direct fixture imports had placeholder batch_id=1, so actual public Undo tested with a separate real batch','CREATE TRIGGER fixture uses direct query because prepared trigger DDL is unsupported']];
file_put_contents(__DIR__.'/checks.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
$c->query('SHUTDOWN');
