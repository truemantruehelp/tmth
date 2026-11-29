CREATE TABLE IF NOT EXISTS tmth_board_members (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    position VARCHAR(100) NOT NULL,
    appointed_on DATE NULL,
    ended_on DATE NULL,
    notes VARCHAR(2000) NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (ended_on, position, full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
