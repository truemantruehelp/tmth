CREATE TABLE IF NOT EXISTS tmth_funding_opportunities (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    funder VARCHAR(160) NOT NULL,
    opportunity VARCHAR(200) NOT NULL,
    programme VARCHAR(40) NOT NULL,
    application_url VARCHAR(500) NOT NULL,
    stage VARCHAR(30) NOT NULL,
    deadline DATE NULL,
    budget_amount DECIMAL(13,2) NULL,
    currency CHAR(3) NOT NULL,
    next_step VARCHAR(2000) NULL,
    created_by INT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX tmth_funding_deadline (deadline)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
