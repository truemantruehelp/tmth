CREATE TABLE IF NOT EXISTS tmth_research_submissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    submission_key CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    title VARCHAR(200) NOT NULL,
    author_name VARCHAR(125) NOT NULL,
    author_email VARCHAR(254) NOT NULL,
    affiliation VARCHAR(160) NULL,
    abstract TEXT NOT NULL,
    manuscript_url VARCHAR(500) NOT NULL,
    status ENUM('pending','published','declined') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    published_at DATETIME NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_research_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
