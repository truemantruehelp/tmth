-- Donor-facing, administrator-curated project spending and recipient disclosures.
CREATE TABLE IF NOT EXISTS tmth_donor_audit_expenses (
    ledger_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    public_summary VARCHAR(500) NOT NULL,
    published_by INT NOT NULL,
    published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    unpublished_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX ix_tmth_donor_audit_expenses_public (unpublished_at, ledger_id),
    CONSTRAINT fk_tmth_donor_audit_expense_ledger
        FOREIGN KEY (ledger_id) REFERENCES tmth_ledger (id) ON DELETE CASCADE,
    CONSTRAINT fk_tmth_donor_audit_expense_user
        FOREIGN KEY (published_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tmth_donor_report_recipients (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT NOT NULL,
    application_id INT NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    public_summary VARCHAR(500) NOT NULL,
    profile_consent_method ENUM('written', 'verbal') NOT NULL,
    profile_consent_at DATETIME NOT NULL,
    phone_consent TINYINT(1) NOT NULL DEFAULT 0,
    phone_consent_method ENUM('written', 'verbal') NULL,
    phone_consent_at DATETIME NULL,
    recorded_by INT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    withdrawn_at DATETIME NULL,
    UNIQUE KEY uq_tmth_donor_report_recipient (campaign_id, application_id),
    INDEX ix_tmth_donor_report_recipient_campaign (campaign_id, withdrawn_at),
    CONSTRAINT fk_tmth_donor_report_recipient_campaign
        FOREIGN KEY (campaign_id) REFERENCES campaigns (id) ON DELETE CASCADE,
    CONSTRAINT fk_tmth_donor_report_recipient_application
        FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE,
    CONSTRAINT fk_tmth_donor_report_recipient_user
        FOREIGN KEY (recorded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tmth_donor_report_consent_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    recipient_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('consent_recorded', 'consent_updated', 'consent_withdrawn') NOT NULL,
    profile_consent TINYINT(1) NOT NULL,
    phone_consent TINYINT(1) NOT NULL,
    profile_consent_method ENUM('written', 'verbal') NULL,
    phone_consent_method ENUM('written', 'verbal') NULL,
    recorded_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_tmth_donor_report_consent_event (recipient_id, created_at),
    CONSTRAINT fk_tmth_donor_report_consent_recipient
        FOREIGN KEY (recipient_id) REFERENCES tmth_donor_report_recipients (id) ON DELETE CASCADE,
    CONSTRAINT fk_tmth_donor_report_consent_user
        FOREIGN KEY (recorded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
