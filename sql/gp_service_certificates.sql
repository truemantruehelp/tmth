CREATE TABLE IF NOT EXISTS tmth_gp_service_certificates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    certificate_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    doctor_id INT NOT NULL,
    doctor_name VARCHAR(150) NOT NULL,
    registration_number VARCHAR(60) NOT NULL,
    service_role VARCHAR(150) NOT NULL,
    served_from DATE NOT NULL,
    served_until DATE NOT NULL,
    issued_by INT NOT NULL,
    issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gp_service_period (doctor_id, served_from, served_until),
    KEY ix_gp_service_registration (registration_number, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
