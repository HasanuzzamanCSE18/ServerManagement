-- Hosting renewal cost tracking: a recurring-cost estimate per site, plus
-- an actual payment history log so the admin can see what was paid, when.
ALTER TABLE sites
    ADD COLUMN hosting_cost DECIMAL(10,2) NULL AFTER hosting_renewal_date,
    ADD COLUMN hosting_cost_currency VARCHAR(10) NOT NULL DEFAULT 'BDT' AFTER hosting_cost,
    ADD COLUMN billing_cycle ENUM('monthly', 'yearly', 'one_time') NULL AFTER hosting_cost_currency;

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
