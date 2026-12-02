CREATE TABLE IF NOT EXISTS tmth_public_tracking (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    record_type ENUM('donation','request') NOT NULL,
    record_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_tracking_record (record_type, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_project_updates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    summary VARCHAR(1500) NOT NULL,
    next_step VARCHAR(500) NOT NULL,
    handover_id BIGINT UNSIGNED NULL,
    published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    withdrawn_at DATETIME NULL,
    created_by INT NOT NULL,
    KEY ix_project_updates (campaign_id, published_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
