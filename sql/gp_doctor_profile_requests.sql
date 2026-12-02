CREATE TABLE IF NOT EXISTS tmth_gp_doctor_profile_requests (
    user_id INT NOT NULL,
    request_key CHAR(32) NOT NULL,
    proposed_fields TEXT NOT NULL,
    linkedin_url VARCHAR(500) NULL,
    cv_filename VARCHAR(32) NULL,
    cv_data MEDIUMBLOB NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_gp_doctor_profile_request_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
