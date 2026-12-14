CREATE TABLE IF NOT EXISTS tmth_gp_letters (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    encounter_id BIGINT UNSIGNED NOT NULL,
    doctor_id BIGINT UNSIGNED NOT NULL,
    submission_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    document_json MEDIUMTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY gp_letter_visit (doctor_id, encounter_id, id),
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
