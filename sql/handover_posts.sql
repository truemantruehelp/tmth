CREATE TABLE IF NOT EXISTS tmth_handover_posts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    caption VARCHAR(2000) NOT NULL,
    photo MEDIUMBLOB NOT NULL,
    created_by INT NOT NULL,
    published_at DATETIME NULL,
    INDEX (published_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
