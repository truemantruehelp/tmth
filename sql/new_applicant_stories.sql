CREATE TABLE IF NOT EXISTS tmth_applicant_story_staff (
    user_id INT NOT NULL,
    granted_by INT NULL,
    granted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_tmth_applicant_story_staff_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_tmth_applicant_story_staff_grantor
        FOREIGN KEY (granted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_applicant_story_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NULL,
    actor_id INT NULL,
    action VARCHAR(32) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_tmth_applicant_story_audit_story (story_id, created_at),
    CONSTRAINT fk_tmth_applicant_story_audit_actor
        FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_applicant_stories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT NULL,
    created_by INT NOT NULL,
    display_name VARCHAR(100) NOT NULL DEFAULT 'TMTH applicant',
    summary TEXT NOT NULL,
    status ENUM('draft','submitted','approved','rejected','archived','withdrawn') NOT NULL DEFAULT 'draft',
    consent_recorded TINYINT(1) NOT NULL DEFAULT 0,
    consent_method ENUM('verbal','written') NULL,
    consent_recorded_by INT NULL,
    consent_recorded_at DATETIME NULL,
    consent_summary_public TINYINT(1) NOT NULL DEFAULT 0,
    consent_photos_public TINYINT(1) NOT NULL DEFAULT 0,
    consent_video_public TINYINT(1) NOT NULL DEFAULT 0,
    privacy_reviewed_by INT NULL,
    privacy_reviewed_at DATETIME NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    published_at DATETIME NULL,
    rejection_note VARCHAR(1000) NULL,
    withdrawn_by INT NULL,
    withdrawn_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_tmth_applicant_stories_status (status, published_at, id),
    KEY ix_tmth_applicant_stories_owner (created_by, status, id),
    KEY ix_tmth_applicant_stories_application (application_id),
    CONSTRAINT fk_tmth_applicant_stories_owner
        FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_tmth_applicant_stories_consent
        FOREIGN KEY (consent_recorded_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tmth_applicant_stories_privacy
        FOREIGN KEY (privacy_reviewed_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tmth_applicant_stories_approver
        FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tmth_applicant_stories_withdrawer
        FOREIGN KEY (withdrawn_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_applicant_story_media (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    story_id BIGINT UNSIGNED NOT NULL,
    media_type ENUM('photo','video') NOT NULL,
    storage_name VARCHAR(80) NOT NULL,
    mime_type VARCHAR(40) NOT NULL,
    alt_text VARCHAR(500) NOT NULL DEFAULT '',
    size_bytes INT UNSIGNED NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_tmth_applicant_story_media_story (story_id, sort_order, id),
    CONSTRAINT fk_tmth_applicant_story_media_story
        FOREIGN KEY (story_id) REFERENCES tmth_applicant_stories (id) ON DELETE CASCADE,
    CONSTRAINT fk_tmth_applicant_story_media_creator
        FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
