CREATE TABLE IF NOT EXISTS tmth_gp_followups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    task_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    encounter_id BIGINT UNSIGNED NOT NULL,
    referral_id BIGINT UNSIGNED NULL UNIQUE,
    owner_id BIGINT UNSIGNED NOT NULL,
    due_on DATE NOT NULL,
    ordered_tests TEXT NULL,
    outcome VARCHAR(32) NOT NULL DEFAULT 'awaiting_contact',
    closed_at TIMESTAMP NULL DEFAULT NULL,
    delegate_id BIGINT UNSIGNED NULL,
    delegate_until DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_gp_followup_owner (owner_id, closed_at, due_on),
    KEY ix_gp_followup_delegate (delegate_id, closed_at, due_on),
    FOREIGN KEY (encounter_id) REFERENCES tmth_gp_encounters(id),
    FOREIGN KEY (referral_id) REFERENCES tmth_gp_government_referrals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_gp_followup_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    followup_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(32) NOT NULL,
    details TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_gp_followup_events (followup_id, id),
    FOREIGN KEY (followup_id) REFERENCES tmth_gp_followups(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_gp_followup_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    followup_id BIGINT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    report_label VARCHAR(160) NOT NULL,
    media_type VARCHAR(32) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_gp_followup_reports (followup_id, id),
    FOREIGN KEY (followup_id) REFERENCES tmth_gp_followups(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO tmth_gp_followups (task_key, encounter_id, referral_id, owner_id, due_on, ordered_tests)
SELECT CONCAT('referral:', r.id), r.encounter_id, r.id, e.doctor_id, r.follow_up_on, r.diagnostic_tests
FROM tmth_gp_government_referrals r
JOIN tmth_gp_encounters e ON e.id = r.encounter_id
WHERE r.status = 'pending'
ON DUPLICATE KEY UPDATE id = tmth_gp_followups.id;
