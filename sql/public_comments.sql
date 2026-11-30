CREATE TABLE IF NOT EXISTS tmth_public_comments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    submission_key CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    display_name VARCHAR(80) NOT NULL,
    mobile VARCHAR(16) NOT NULL,
    comment_text TEXT NOT NULL,
    status ENUM('pending','published','hidden') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME NULL,
    reviewed_by INT NULL,
    KEY ix_tmth_comments_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
