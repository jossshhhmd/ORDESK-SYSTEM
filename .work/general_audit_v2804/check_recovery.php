<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db='ordesk_test_recovery_'.bin2hex(random_bytes(6));
$c=new mysqli('127.0.0.1','root','');$created=false;
try {
    $c->query("CREATE DATABASE `$db`");$created=true;$c->select_db($db);
    if(!preg_match('/^ordesk_test_recovery_[a-f0-9]{12}$/D',$db)||$c->query('SELECT DATABASE()')->fetch_row()[0]!==$db)throw new RuntimeException('Unsafe test database');
    $sql=str_replace('`ordeskdb`.','`'.$db.'`.',file_get_contents(__DIR__.'/CREATE_ONLY_V2_804_Assignment_Instructions.sql'));
    for($i=0;$i<2;$i++){$c->multi_query($sql);do{if($r=$c->store_result())$r->free();}while($c->more_results()&&$c->next_result());}
    $ddl=$c->query('SHOW CREATE TABLE audit_cal_assignment_instructions')->fetch_row()[1];
    if($c->query('SHOW COLUMNS FROM audit_cal_assignment_instructions')->num_rows!==11||!str_contains($ddl,'ENGINE=InnoDB')||!str_contains($ddl,'idx_acai_employee'))throw new RuntimeException('Incomplete recovery schema');
    echo 'PASS recovery SQL initial/repeat import in isolated DB; 11 columns, InnoDB and indexes. No app/live DB writes.'.PHP_EOL;
}finally{if($created&&preg_match('/^ordesk_test_recovery_[a-f0-9]{12}$/D',$db)){$c->select_db('information_schema');$c->query("DROP DATABASE `$db`");}}
