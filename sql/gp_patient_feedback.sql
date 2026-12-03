CREATE TABLE IF NOT EXISTS tmth_gp_patient_feedback (
    encounter_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    invited_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    rating TINYINT UNSIGNED NULL,
    next_steps_clear TINYINT UNSIGNED NULL,
    responded_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
