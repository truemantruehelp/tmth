CREATE TABLE IF NOT EXISTS tmth_gp_government_referrals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    encounter_id BIGINT UNSIGNED NOT NULL,
    submission_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    specialty VARCHAR(32) NOT NULL,
    patient_district VARCHAR(80) NOT NULL,
    facility_profile_id INT UNSIGNED NULL,
    facility_name VARCHAR(180) NOT NULL,
    facility_district VARCHAR(80) NOT NULL,
    priority ENUM('routine','time_sensitive','immediate') NOT NULL,
    reason TEXT NOT NULL,
    patient_instructions TEXT NOT NULL,
    follow_up_on DATE NOT NULL,
    status ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at TIMESTAMP NULL DEFAULT NULL,
    KEY ix_gp_referral_visit (encounter_id, id),
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
