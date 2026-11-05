TYPE=TRIGGERS
triggers='CREATE DEFINER=`root`@`localhost` TRIGGER acd_race_27 BEFORE INSERT ON audit_cal_daily_activities FOR EACH ROW SET @acd_fixture_delay=IF(NEW.batch_id IN (27,28),SLEEP(0.4),0)' 'CREATE DEFINER=`root`@`localhost` TRIGGER acd_race_33 BEFORE INSERT ON audit_cal_daily_activities FOR EACH ROW SET @acd_fixture_delay=IF(NEW.batch_id IN (33,34),SLEEP(0.4),0)'
sql_modes=1411383296 1411383296
definers='root@localhost' 'root@localhost'
client_cs_names='latin1' 'latin1'
connection_cl_names='latin1_swedish_ci' 'latin1_swedish_ci'
db_cl_names='utf8mb4_unicode_ci' 'utf8mb4_unicode_ci'
created=1793843479721279 1793843532004044
