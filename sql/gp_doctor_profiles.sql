CREATE TABLE IF NOT EXISTS tmth_gp_doctor_profiles (
    user_id INT NOT NULL,
    professional_name VARCHAR(150) NOT NULL,
    qualifications VARCHAR(255) NULL,
    specialty VARCHAR(120) NULL,
    designation VARCHAR(120) NULL,
    registration_number VARCHAR(60) NULL,
    verified_at DATETIME NULL,
    joined_on DATE NULL,
    service_mode VARCHAR(30) NULL,
    availability VARCHAR(255) NULL,
    work_email VARCHAR(150) NULL,
    work_phone VARCHAR(40) NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_gp_doctor_registration (registration_number),
    CONSTRAINT fk_gp_doctor_profile_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
