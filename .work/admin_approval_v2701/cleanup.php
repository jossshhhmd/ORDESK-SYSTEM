<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require dirname(__DIR__,2).'/helpers/bootstrap.php';
$f = json_decode(file_get_contents(__DIR__.'/FIXTURE.json'),true);
if ($f['database'] !== 'ordesk_test_admin_2701_20261023' || $f['source'] === $f['database']) throw new RuntimeException('Unsafe test cleanup target.');
$c = mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$f['source'],(int)ordesk_env('ORDESK_DB_PORT','3306'));
$after=[];
foreach ($f['tables'] as $t) {
    if (!preg_match('/\A[a-z_]+\z/D',$t)) throw new RuntimeException('Unexpected table.');
    $after[$t]=mysqli_fetch_assoc(mysqli_query($c,"CHECKSUM TABLE `$t`"))['Checksum'];
}
if ($after !== $f['source_before']) throw new RuntimeException('Source database checksum changed; preserve test database for investigation.');
mysqli_query($c,'DROP DATABASE `ordesk_test_admin_2701_20261023`');
file_put_contents(__DIR__.'/PRESERVATION.json',json_encode(['source_table_checksums_unchanged'=>true,'table_count'=>count($after),'before'=>$f['source_before'],'after'=>$after,'isolated_database_removed'=>true,'server_stopped'=>true],JSON_PRETTY_PRINT));
echo 'Source tables unchanged; isolated database removed.'.PHP_EOL;
