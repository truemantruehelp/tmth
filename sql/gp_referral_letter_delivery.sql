CREATE TABLE IF NOT EXISTS tmth_gp_referral_letter_shares (
    referral_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    used_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (referral_id) REFERENCES tmth_gp_government_referrals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_gp_referral_letter_issuers (
    referral_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    professional_name VARCHAR(150) NOT NULL,
    registration_number VARCHAR(60) NOT NULL,
    qualifications VARCHAR(255) NULL,
    designation VARCHAR(120) NULL,
    specialty VARCHAR(120) NULL,
    issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (referral_id) REFERENCES tmth_gp_government_referrals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
