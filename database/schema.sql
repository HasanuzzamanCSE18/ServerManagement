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
    notes TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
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
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_sites (
    user_id INT NOT NULL,
    site_id INT NOT NULL,
    PRIMARY KEY (user_id, site_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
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
