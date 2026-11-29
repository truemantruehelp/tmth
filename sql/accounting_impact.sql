CREATE TABLE IF NOT EXISTS tmth_accountants (
    user_id INT NOT NULL PRIMARY KEY,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_ledger (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entry_date DATE NOT NULL,
    kind ENUM('donation','income','expense') NOT NULL,
    category VARCHAR(80) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_method VARCHAR(24) NOT NULL,
    reference VARCHAR(255) NOT NULL,
    notes VARCHAR(2000) NOT NULL,
    campaign_id INT NULL,
    campaign_title VARCHAR(255) NULL,
    donor_id INT NULL,
    donation_id INT NULL UNIQUE,
    receipt_key CHAR(64) NULL UNIQUE,
    submission_key CHAR(64) NOT NULL UNIQUE,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    posted_by INT NULL,
    posted_at DATETIME NULL,
    reversal_by INT NULL,
    reversal_at DATETIME NULL,
    reversal_date DATE NULL,
    reversal_reason VARCHAR(500) NULL,
    INDEX (entry_date),
    INDEX (reversal_date),
    FOREIGN KEY (donation_id) REFERENCES donations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_completed_activities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(100) NOT NULL UNIQUE,
    title VARCHAR(180) NOT NULL,
    completed_on DATE NOT NULL,
    recorded_by INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
