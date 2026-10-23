-- PILIIN MUNA ANG DATABASE (hal. ordeskdb) sa phpMyAdmin bago mag-Import/SQL;
-- kung hindi, lalabas ang error #1046 No database selected.
-- USE ordeskdb; -- Palitan ng aktuwal na pangalan ng live database kung patatakbuhin nang mano-mano.
--
-- V2.707 Audit Directory status ledger. ADDITIVE LANG: gumagawa lang ng bagong table kung wala pa.
-- Walang DROP, DELETE, UPDATE o ALTER sa umiiral na data. Ligtas ulitin.
-- OPTIONAL: kusang nalilikha ng audit_directory.php ang table kapag may CREATE permission ang database user.
-- Kung walang permission, gumagana pa rin ang Directory; ang history ay galing lang sa mga naka-save na petsa.
--
-- Pag-verify pagkatapos:
--   SHOW TABLES LIKE 'audit_directory_status_ledger';
--   DESCRIBE audit_directory_status_ledger;

CREATE TABLE IF NOT EXISTS audit_directory_status_ledger (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    directory_id INT NOT NULL,
    employee_code VARCHAR(40) NOT NULL,
    status VARCHAR(10) NOT NULL,
    entry_kind VARCHAR(10) NOT NULL DEFAULT 'CHANGE',
    effective_date DATE NULL,
    source VARCHAR(12) NOT NULL DEFAULT 'EDIT',
    note VARCHAR(255) NOT NULL DEFAULT '',
    recorded_by INT NULL,
    recorded_by_name VARCHAR(160) NOT NULL DEFAULT '',
    recorded_via VARCHAR(190) NOT NULL DEFAULT '',
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_adsl_employee (directory_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
