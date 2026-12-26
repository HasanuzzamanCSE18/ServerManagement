-- Adds alert-dedupe tracking so the cron alert (Telegram/email) is sent only
-- when a site's risk state actually changes, instead of on every cron run.
-- Run this once against an existing database (new installs get it from schema.sql).

ALTER TABLE sites
    ADD COLUMN last_alert_level ENUM('green','yellow','red') DEFAULT NULL AFTER is_active,
    ADD COLUMN last_alert_at DATETIME DEFAULT NULL AFTER last_alert_level,
    ADD COLUMN last_renewal_alert_at DATETIME DEFAULT NULL AFTER last_alert_at;

INSERT IGNORE INTO settings (`key`, `value`) VALUES ('alert_repeat_hours', '24');
