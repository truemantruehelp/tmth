-- Private applicant status tracking. Apply after the existing applications table is installed.
CREATE TABLE IF NOT EXISTS tmth_application_tracking (
    application_id INT NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    public_status ENUM(
        'received',
        'under_review',
        'contacting_applicant',
        'approved',
        'awaiting_support',
        'assistance_in_progress',
        'completed',
        'not_approved'
    ) NOT NULL DEFAULT 'received',
    status_updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (application_id),
    UNIQUE KEY uq_tmth_application_tracking_token (token_hash),
    CONSTRAINT fk_tmth_application_tracking_application
        FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
