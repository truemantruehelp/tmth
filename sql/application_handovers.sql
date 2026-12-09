CREATE TABLE IF NOT EXISTS tmth_application_handovers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT UNSIGNED NOT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    request_token CHAR(64) NOT NULL UNIQUE,
    handover_date DATE NOT NULL,
    category VARCHAR(30) NOT NULL,
    items VARCHAR(500) NOT NULL,
    recipient_name VARCHAR(120) NOT NULL DEFAULT '',
    recipient_summary VARCHAR(500) NOT NULL DEFAULT '',
    shared_at DATETIME DEFAULT NULL,
    sharing_updated_by BIGINT UNSIGNED DEFAULT NULL,
    sharing_updated_at DATETIME DEFAULT NULL,
    share_photos TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (application_id, handover_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_handover_allocations (
    handover_id BIGINT UNSIGNED NOT NULL,
    donation_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (handover_id, donation_id),
    INDEX (donation_id),
    FOREIGN KEY (handover_id) REFERENCES tmth_application_handovers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_handover_photos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    handover_id BIGINT UNSIGNED NOT NULL,
    storage_name CHAR(36) NOT NULL UNIQUE,
    INDEX (handover_id),
    FOREIGN KEY (handover_id) REFERENCES tmth_application_handovers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
