-- A per-site token so a client can view a read-only status page
-- without logging in. NULL means sharing is off for that site; MySQL/
-- MariaDB's UNIQUE index allows any number of NULLs, so this is safe.
ALTER TABLE sites
    ADD COLUMN share_token VARCHAR(64) DEFAULT NULL UNIQUE AFTER billing_cycle;
