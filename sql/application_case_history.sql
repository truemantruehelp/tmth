CREATE TABLE IF NOT EXISTS tmth_application_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    actor_id BIGINT UNSIGNED DEFAULT NULL,
    event_type VARCHAR(40) NOT NULL,
    public_status VARCHAR(40) DEFAULT NULL,
    reference_id BIGINT UNSIGNED DEFAULT NULL,
    internal_note VARCHAR(300) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (application_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_application_repeat_reviews (
    application_id INT NOT NULL,
    related_application_id INT NOT NULL,
    decision ENUM('repeat_request', 'duplicate', 'different_applicant') NOT NULL,
    reason VARCHAR(300) NOT NULL,
    reviewed_by BIGINT UNSIGNED NOT NULL,
    reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (application_id, related_application_id),
    INDEX (related_application_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_handover_projects (
    handover_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    campaign_id BIGINT UNSIGNED NOT NULL,
    linked_by BIGINT UNSIGNED NOT NULL,
    linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (campaign_id),
    FOREIGN KEY (handover_id) REFERENCES tmth_application_handovers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_application_feedback (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    message VARCHAR(1000) NOT NULL,
    status ENUM('received', 'reviewing', 'resolved') NOT NULL DEFAULT 'received',
    response VARCHAR(500) DEFAULT NULL,
    reviewed_by BIGINT UNSIGNED DEFAULT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (application_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
