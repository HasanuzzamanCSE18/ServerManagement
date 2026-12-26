-- Settings for the weekly summary report (email + Telegram digest of all
-- sites' status, sent once a week instead of only on-problem alerts).
-- Run this once against an existing database (new installs get it from schema.sql).

INSERT IGNORE INTO settings (`key`, `value`) VALUES
    ('weekly_summary_enabled', '1'),
    ('weekly_summary_day', '1'),
    ('last_weekly_summary_sent', '');
