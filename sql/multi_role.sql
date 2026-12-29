-- Additive migration: existing users, legacy assignments and settings remain intact.
CREATE TABLE IF NOT EXISTS tmth_role_overrides (
    user_id INT NOT NULL,
    role_key VARCHAR(32) NOT NULL,
    enabled TINYINT(1) NOT NULL,
    assignment VARCHAR(500) NOT NULL DEFAULT '',
    updated_by INT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role_key),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tmth_role_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    actor_id INT NOT NULL,
    active_role VARCHAR(32) NOT NULL,
    event_name VARCHAR(40) NOT NULL,
    target_id INT NULL,
    detail VARCHAR(500) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (actor_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
