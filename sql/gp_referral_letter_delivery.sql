CREATE TABLE IF NOT EXISTS tmth_gp_referral_letter_shares (
    referral_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    used_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (referral_id) REFERENCES tmth_gp_government_referrals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
