CREATE TABLE IF NOT EXISTS tmth_site_settings (
    setting_key VARCHAR(190) NOT NULL,
    setting_value TEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmth_site_settings (setting_key, setting_value) VALUES
    ('site_name', 'True Man True Help'),
    ('site_description', 'Join True Man True Help in supporting people through education, healthcare, emergency relief and community programmes.')
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);
