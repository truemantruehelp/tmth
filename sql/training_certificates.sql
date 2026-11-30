CREATE TABLE IF NOT EXISTS tmth_training_certificates (
    request_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    certificate_id CHAR(37) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    recipient_name VARCHAR(100) NOT NULL,
    course_title VARCHAR(150) NOT NULL,
    batch VARCHAR(120) NOT NULL,
    completed_on DATE NOT NULL,
    issued_by INT NOT NULL,
    issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (request_id) REFERENCES tmth_program_requests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
