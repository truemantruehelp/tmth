CREATE TABLE IF NOT EXISTS tmth_donor_tracking (
    user_id INT NOT NULL,
    tracking_code CHAR(14) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_tmth_donor_tracking_code (tracking_code),
    CONSTRAINT fk_tmth_donor_tracking_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
