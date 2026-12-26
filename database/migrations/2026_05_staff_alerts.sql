-- Per-user alert contact info, so staff can get Telegram/email alerts only
-- for the sites they're assigned to, instead of everything going to the
-- single global admin Telegram chat / email list.
ALTER TABLE users
    ADD COLUMN telegram_chat_id VARCHAR(50) NULL AFTER role,
    ADD COLUMN notify_email VARCHAR(255) NULL AFTER telegram_chat_id;
