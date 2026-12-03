CREATE TABLE IF NOT EXISTS tmth_gp_encounter_safety (
    encounter_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    allergies TEXT NOT NULL,
    current_medicines TEXT NOT NULL,
    consent_confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    prescription_reviewed TINYINT UNSIGNED NOT NULL,
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_gp_clinical_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    doctor_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    request_id BIGINT UNSIGNED NULL,
    encounter_id BIGINT UNSIGNED NULL,
    patient_id BIGINT UNSIGNED NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_gp_audit_doctor (doctor_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_gp_encounter_addenda (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    encounter_id BIGINT UNSIGNED NOT NULL,
    submission_key CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    reason VARCHAR(255) NOT NULL,
    correction TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_gp_addenda_encounter (encounter_id, id),
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_gp_prescription_shares (
    encounter_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    used_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
