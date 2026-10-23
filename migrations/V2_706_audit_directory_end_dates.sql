-- V2.706. Additive, rerunnable. Back up audit_directory before applying.
-- No records/statuses are updated and no historical dates are inferred.
SET @adir_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_directory' AND COLUMN_NAME='awol_date')=0,
 'ALTER TABLE audit_directory ADD COLUMN awol_date DATE NULL', 'SELECT 1');
PREPARE adir_stmt FROM @adir_sql; EXECUTE adir_stmt; DEALLOCATE PREPARE adir_stmt;
SET @adir_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_directory' AND COLUMN_NAME='termination_date')=0,
 'ALTER TABLE audit_directory ADD COLUMN termination_date DATE NULL', 'SELECT 1');
PREPARE adir_stmt FROM @adir_sql; EXECUTE adir_stmt; DEALLOCATE PREPARE adir_stmt;
-- Rollback: restore code first, retain the two nullable columns to preserve entered dates.
-- Drop columns only after a separate verified export and explicit data-retention review.
