<?php
// Isolated synthetic fixtures only; never copy application data.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$root = dirname(__DIR__, 2);
require $root.'/helpers/bootstrap.php';
$source = ordesk_env('ORDESK_DB_NAME', 'monitoring_system');
$db = 'ordesk_test_admin_2701_20261023';
if ($source === $db) throw new RuntimeException('Unexpected source database.');
$c = mysqli_connect(ordesk_env('ORDESK_DB_HOST', 'localhost'), ordesk_env('ORDESK_DB_USER', 'root'), ordesk_env('ORDESK_DB_PASS', ''), $source, (int)ordesk_env('ORDESK_DB_PORT', '3306'));
mysqli_set_charset($c, 'utf8mb4');
mysqli_query($c, "SET time_zone='+08:00'");
$tables = ['users','barcode_requests','barcode_request_logs','barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews','pouches','pouch_receipts','pouch_items','pouch_dispatch_items','stock_requests'];
function fingerprints($c, $source, $tables) {
    $out = [];
    foreach ($tables as $t) $out[$t] = mysqli_fetch_assoc(mysqli_query($c, "CHECKSUM TABLE `$source`.`$t`"))['Checksum'];
    return $out;
}
$before = fingerprints($c, $source, $tables);
mysqli_query($c, "CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
foreach ($tables as $t) mysqli_query($c, "CREATE TABLE `$db`.`$t` LIKE `$source`.`$t`");
mysqli_select_db($c, $db);
function seed($c, $table, $values) {
    $cols = mysqli_fetch_all(mysqli_query($c, "SHOW COLUMNS FROM `$table`"), MYSQLI_ASSOC);
    foreach ($cols as $col) {
        $name = $col['Field'];
        if (array_key_exists($name, $values) || $col['Null'] === 'YES' || $col['Default'] !== null || str_contains($col['Extra'], 'auto_increment')) continue;
        $values[$name] = preg_match('/int|decimal|float|double/', $col['Type']) ? 0 : (preg_match('/date|time/', $col['Type']) ? '2026-10-23 09:00:00' : 'TEST');
    }
    $names = implode(',', array_map(fn($n) => "`$n`", array_keys($values)));
    $marks = implode(',', array_fill(0, count($values), '?'));
    $s = mysqli_prepare($c, "INSERT INTO `$table` ($names) VALUES ($marks)");
    $v = array_values($values);
    mysqli_stmt_bind_param($s, str_repeat('s', count($v)), ...$v);
    mysqli_stmt_execute($s);
    return (int)mysqli_insert_id($c);
}
foreach ([1=>['ADMIN','ADMIN','Test Admin'],2=>['STOCK_CONTROL','STOCK CONTROL','Stock Control 1'],3=>['RETAIL','BRANCH','Test Branch'],4=>['STAFF','HR','Test HR'],5=>['STAFF','MIS','Test MIS'],6=>['ADMIN','ADMIN','Inactive Admin'],7=>['STOCK_CONTROL','STOCK CONTROL','Stock Control 2'],8=>['STOCK_CONTROL','STOCK CONTROL','View Stock']] as $id=>$u) {
    seed($c, 'users', ['id'=>$id,'full_name'=>$u[2],'email'=>"test$id@example.invalid",'role'=>$u[0],'department'=>$u[1],'branch'=>$id===3?'TEST':'','status'=>$id===6?'INACTIVE':'ACTIVE','password_hash'=>password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
}
seed($c, 'barcode_feedback_activation', ['id'=>1,'receipt_floor'=>0,'activated_at'=>'2026-10-23 09:00:00']);
seed($c, 'pouches', ['id'=>1,'pouch_code'=>'TEST-POUCH-2701','target_branch'=>'TEST','status'=>'COMPLETED']);
seed($c, 'pouch_receipts', ['id'=>1,'pouch_id'=>1,'receive_mode'=>'BRANCH','receiver_branch'=>'TEST','received_at'=>'2026-10-23 09:00:00']);
for ($id=1;$id<=25;$id++) {
    seed($c, 'barcode_requests', ['id'=>$id,'request_no'=>"TEST-BAR-2701-$id",'branch'=>'TEST','barcode_for_label'=>'Synthetic test','requested_qty'=>2,'prepared_qty'=>2,'pouch_id'=>1,'status'=>'RECEIVED']);
    seed($c, 'barcode_feedback', ['request_id'=>$id,'pouch_id'=>1,'receipt_id'=>1,'branch'=>'TEST','sent_qty'=>2,'verified_qty'=>0,'status'=>'FOR_REVIEW','version'=>1,'latest_submission_id'=>$id]);
    seed($c, 'barcode_feedback_submissions', ['id'=>$id,'request_id'=>$id,'installed_qty'=>2,'remarks'=>'Synthetic report','idempotency_key'=>hash('sha256',"submit-$id"),'actor_user_id'=>3,'actor_name'=>'Test Branch','actor_email'=>'test3@example.invalid','admin_actor_id'=>in_array($id,[2,3,4,5],true)?1:null,'admin_actor_email'=>in_array($id,[2,3,4,5],true)?'test1@example.invalid':null]);
    seed($c, 'barcode_feedback_photos', ['submission_id'=>$id,'stored_name'=>"synthetic-$id.png",'original_name'=>'synthetic.png','mime'=>'image/png','bytes'=>1,'sha256'=>hash('sha256',"photo-$id")]);
}
mysqli_query($c, "UPDATE barcode_feedback_submissions SET actor_user_id=2,actor_name='Stock Control 1',actor_email='test2@example.invalid' WHERE id IN (3,6)");
mysqli_query($c, "UPDATE barcode_feedback_submissions SET admin_actor_id=5,admin_actor_email='test5@example.invalid' WHERE id=7");
seed($c, 'barcode_requests', ['id'=>30,'request_no'=>'TEST-BAR-2701-30','branch'=>'TEST','barcode_for_label'=>'Regression','requested_qty'=>2,'status'=>'NEW']);
file_put_contents(__DIR__.'/FIXTURE.json', json_encode(['database'=>$db,'source'=>$source,'source_before'=>$before,'tables'=>$tables], JSON_PRETTY_PRINT));
file_put_contents(__DIR__.'/TOKEN', bin2hex(random_bytes(32)));
mkdir(__DIR__.'/sessions');
echo "Isolated database and synthetic fixtures created.\n";
