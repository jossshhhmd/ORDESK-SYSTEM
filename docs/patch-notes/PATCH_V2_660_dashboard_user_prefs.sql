-- =====================================================================================================================
-- PATCH V2.660 - dashboard_user_prefs (saved chart colours / Graph Options per user)
--
-- PILIIN MUNA ANG DATABASE (hal. ordeskdb) sa phpMyAdmin bago mag-Import / SQL.
-- Kung hindi, lalabas ang error #1046 "No database selected".
--   phpMyAdmin: i-click muna ang pangalan ng database sa kaliwang listahan, TAPOS tab na Import (o SQL).
--
-- OPTIONAL ang file na ito: ang table ay kusang nalilikha sa unang load ng kahit anong dashboard kapag may CREATE permission
-- ang DB user ng live site. Patakbuhin lang ito kung walang CREATE permission ang user na iyon.
--
-- ADDITIVE LANG: isang CREATE TABLE IF NOT EXISTS. Walang DROP, DELETE, UPDATE o ALTER; walang ginagalaw na umiiral na table o data.
-- Ligtas ulitin: kung nandoon na ang table, walang mangyayari.
-- =====================================================================================================================

-- Kung mano-mano mong ipapatakbo ang buong file (mysql command line, o phpMyAdmin na walang napiling database),
-- tanggalin ang "-- " sa ibaba at palitan ang pangalan kung iba ang live database:
-- USE ordeskdb;

CREATE TABLE IF NOT EXISTS dashboard_user_prefs (
    user_id BIGINT UNSIGNED NOT NULL,
    pref_key VARCHAR(160) NOT NULL,
    module VARCHAR(32) NOT NULL DEFAULT '',
    pref_value MEDIUMTEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, pref_key),
    KEY idx_dashboard_user_prefs_module (user_id, module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pag-verify (read-only): dapat lumabas ang table na ito, at ang DESCRIBE ay magpapakita ng 5 column.
-- SHOW TABLES LIKE 'dashboard_user_prefs';
-- DESCRIBE dashboard_user_prefs;
