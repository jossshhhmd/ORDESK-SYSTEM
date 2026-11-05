TYPE=TRIGGERS
triggers='CREATE DEFINER=`root`@`127.0.0.1` TRIGGER acn_fixture_failure BEFORE INSERT ON audit_cal_native_daily FOR EACH ROW BEGIN IF NEW.request_id=9 AND NEW.activity_date=\'2026-12-06\' THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT=\'fixture late failure\'; END IF; END'
sql_modes=1411383296
definers='root@127.0.0.1'
client_cs_names='latin1'
connection_cl_names='latin1_swedish_ci'
db_cl_names='utf8mb4_unicode_ci'
created=1793862226448232
