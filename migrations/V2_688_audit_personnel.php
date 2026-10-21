<?php
/* V2.689: compatibility CLI entry point for the same standalone phpMyAdmin SQL.
 * Back up the correct database privately before either installation method.
 * No database dump is written under the public application root. */
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Command-line access only.');}
if(!in_array('--apply',$argv,true)||!in_array('--backup-confirmed',$argv,true))exit("Back up the selected database privately first. Then run:\nphp migrations/V2_688_audit_personnel.php --apply --backup-confirmed\nOr import migrations/V2_688_audit_personnel_update.sql in phpMyAdmin (preferred). Do not run both methods.\n");
require __DIR__.'/../config/database.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
try {
 $sql=file_get_contents(__DIR__.'/V2_688_audit_personnel_update.sql');
 if($sql===false)throw new RuntimeException('The standalone personnel SQL update file is missing.');
 mysqli_multi_query($conn,$sql);
 do{if($r=mysqli_store_result($conn)){while($row=mysqli_fetch_assoc($r))echo json_encode($row,JSON_UNESCAPED_UNICODE).PHP_EOL;mysqli_free_result($r);}if(!mysqli_more_results($conn))break;mysqli_next_result($conn);}while(true);
 require __DIR__.'/../helpers/audit_personnel_schema.php';
 if(!aper_schema_ready($conn))throw new RuntimeException('Setup incomplete. Review reported duplicates, errors and required indexes.');
 echo "Personnel schema verified; no personnel or Calendar history reset.\n";
}catch(Throwable $e){fwrite(STDERR,"Personnel setup stopped: ".$e->getMessage().PHP_EOL);exit(1);}
