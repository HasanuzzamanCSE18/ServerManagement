-- Adds backup-status tracking per check (cPanel-native backup only — see
-- the caveat in includes/functions.php's cpanel_backup_status()).
-- Run this once against an existing database (new installs get it from schema.sql).

ALTER TABLE site_checks
    ADD COLUMN backup_status VARCHAR(20) DEFAULT NULL AFTER wp_core_integrity_json,
    ADD COLUMN backup_last_date DATE DEFAULT NULL AFTER backup_status,
    ADD COLUMN backup_days_old INT DEFAULT NULL AFTER backup_last_date;

INSERT IGNORE INTO settings (`key`, `value`) VALUES ('backup_warn_days', '7');
