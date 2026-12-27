CREATE DATABASE IF NOT EXISTS server_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE server_management;

-- A "server" is a hosting account the owner actually controls (cPanel access).
-- Every site belongs to one: sites are only ever added by discovering, or
-- manually naming, a domain that lives under a server you've connected —
-- never a bare, unverified URL.
CREATE TABLE IF NOT EXISTS servers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    provider VARCHAR(100) NOT NULL DEFAULT '',
    panel_type ENUM('cpanel','plesk') NOT NULL DEFAULT 'cpanel',
    cpanel_host VARCHAR(255) DEFAULT NULL,
    cpanel_username VARCHAR(100) DEFAULT NULL,
    cpanel_api_token VARCHAR(255) DEFAULT NULL,
    plesk_host VARCHAR(255) DEFAULT NULL,
    plesk_username VARCHAR(100) DEFAULT NULL,
    plesk_password VARCHAR(255) DEFAULT NULL,
    notes TEXT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    server_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    url VARCHAR(255) NOT NULL,
    cms VARCHAR(50) NOT NULL DEFAULT 'unknown',
    domain_type VARCHAR(20) DEFAULT NULL,
    api_key VARCHAR(100) DEFAULT NULL,
    hosting_renewal_date DATE DEFAULT NULL,
    hosting_cost DECIMAL(10,2) DEFAULT NULL,
    hosting_cost_currency VARCHAR(10) NOT NULL DEFAULT 'BDT',
    billing_cycle ENUM('monthly', 'yearly', 'one_time') DEFAULT NULL,
    share_token VARCHAR(64) DEFAULT NULL UNIQUE,
    notes TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_alert_level ENUM('green','yellow','red') DEFAULT NULL,
    last_alert_at DATETIME DEFAULT NULL,
    last_renewal_alert_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (server_id) REFERENCES servers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS site_checks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    http_status INT DEFAULT NULL,
    is_up TINYINT(1) NOT NULL DEFAULT 0,
    response_time_ms INT DEFAULT NULL,
    ssl_valid TINYINT(1) DEFAULT NULL,
    ssl_expires_at DATE DEFAULT NULL,
    ssl_days_left INT DEFAULT NULL,
    cms_detected VARCHAR(50) DEFAULT NULL,
    cms_version VARCHAR(50) DEFAULT NULL,
    wp_core_latest VARCHAR(20) DEFAULT NULL,
    wp_plugin_updates_count INT DEFAULT NULL,
    wp_theme_updates_count INT DEFAULT NULL,
    wp_details_json LONGTEXT DEFAULT NULL,
    domain_expiry_date DATE DEFAULT NULL,
    domain_days_left INT DEFAULT NULL,
    security_headers_missing TEXT DEFAULT NULL,
    exposed_paths_json TEXT DEFAULT NULL,
    php_version VARCHAR(20) DEFAULT NULL,
    magento_version VARCHAR(30) DEFAULT NULL,
    blacklisted TINYINT(1) DEFAULT NULL,
    blacklist_reason VARCHAR(255) DEFAULT NULL,
    open_ports_json TEXT DEFAULT NULL,
    wp_core_integrity_json TEXT DEFAULT NULL,
    backup_status VARCHAR(20) DEFAULT NULL,
    backup_last_date DATE DEFAULT NULL,
    backup_days_old INT DEFAULT NULL,
    risk_level ENUM('green','yellow','red') NOT NULL DEFAULT 'green',
    risk_reason TEXT,
    checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
    INDEX idx_site_checked (site_id, checked_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'staff') NOT NULL DEFAULT 'admin',
    telegram_chat_id VARCHAR(50) NULL,
    notify_email VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Failed login attempts, kept outside the session so a brute-force
-- lockout can't be bypassed by simply dropping the session cookie.
-- Old rows are pruned opportunistically by attempt_login().
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_username (username, created_at),
    INDEX idx_login_attempts_ip (ip_address, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_sites (
    user_id INT NOT NULL,
    site_id INT NOT NULL,
    PRIMARY KEY (user_id, site_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Actual payments logged against a site's hosting cost, for budgeting/history.
CREATE TABLE IF NOT EXISTS site_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'BDT',
    paid_at DATE NOT NULL,
    note VARCHAR(255) NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX (site_id)
) ENGINE=InnoDB;

-- Audit trail of who changed what — users.php, sites.php, settings.php and
-- account.php each log here on every state-changing action, so "কে কখন কী
-- পরিবর্তন করল" always has an answer. username/ip are kept even if the user
-- row is later deleted (ON DELETE SET NULL), so old entries stay readable.
CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    username VARCHAR(100) NOT NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(50) DEFAULT NULL,
    target_id INT DEFAULT NULL,
    details TEXT,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_activity_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(100) PRIMARY KEY,
    `value` TEXT
) ENGINE=InnoDB;

INSERT IGNORE INTO settings (`key`, `value`) VALUES
    ('telegram_bot_token', ''),
    ('telegram_chat_id', ''),
    ('ssl_warn_days', '14'),
    ('update_warn_days', '60'),
    ('domain_warn_days', '30'),
    ('hosting_renewal_warn_days', '14'),
    ('alert_repeat_hours', '24'),
    ('backup_warn_days', '7'),
    ('weekly_summary_enabled', '1'),
    ('weekly_summary_day', '1'),
    ('last_weekly_summary_sent', ''),
    ('magento_latest_version', ''),
    ('google_safe_browsing_api_key', ''),
    ('smtp_host', ''),
    ('smtp_port', '587'),
    ('smtp_encryption', 'tls'),
    ('smtp_username', ''),
    ('smtp_password', ''),
    ('smtp_from_email', ''),
    ('smtp_from_name', 'Server Management'),
    ('alert_email_to', '');
