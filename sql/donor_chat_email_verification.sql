CREATE TABLE IF NOT EXISTS tmth_chat_email_code_limits (
    address_key BINARY(32) PRIMARY KEY,
    next_send_at DATETIME NOT NULL,
    INDEX ix_tmth_chat_email_code_expiry (next_send_at)
) ENGINE=InnoDB;
