-- Apply to the existing TMTH database after accounting_impact.sql.
CREATE TABLE IF NOT EXISTS tmth_ledger_receipts (
    ledger_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    file_type ENUM('pdf', 'jpg', 'png') NOT NULL,
    file_data MEDIUMBLOB NOT NULL,
    uploaded_by INT NOT NULL,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ledger_id) REFERENCES tmth_ledger(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
