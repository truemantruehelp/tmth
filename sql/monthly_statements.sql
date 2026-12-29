CREATE TABLE IF NOT EXISTS tmth_monthly_statement (
    period CHAR(7) PRIMARY KEY,
    body LONGTEXT NOT NULL,
    approved_by INT NOT NULL,
    approved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_statement_delivery (
    period CHAR(7) NOT NULL,
    recipient_hash CHAR(64) NOT NULL,
    user_id INT NOT NULL,
    state ENUM('queued','sending','sent','failed','skipped') NOT NULL DEFAULT 'queued',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (period,recipient_hash),
    INDEX (period,state),
    FOREIGN KEY (period) REFERENCES tmth_monthly_statement(period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
