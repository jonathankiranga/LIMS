-- Read-only CRM projection of laboratory sample TAT lifecycle events.
-- Apply to the CRM database before enabling the laboratory event projection.
CREATE TABLE IF NOT EXISTS crm_tat_samples (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    source_system VARCHAR(20) NOT NULL DEFAULT 'lims',
    sample_id VARCHAR(100) NOT NULL,
    header_id INT NULL,
    debtor_pkey BIGINT NULL,
    customer_code VARCHAR(50) NULL,
    customer_name VARCHAR(255) NULL,
    sample_document_no VARCHAR(50) NULL,
    quote_no VARCHAR(50) NULL,
    standard_id INT NULL,
    tat_days INT NULL,
    registered_at DATETIME NULL,
    received_at DATETIME NULL,
    report_issued_at DATETIME NULL,
    last_event_at DATETIME NOT NULL,
    last_event_type VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_crm_tat_source_sample (source_system, sample_id),
    KEY idx_crm_tat_debtor_received (debtor_pkey, received_at),
    KEY idx_crm_tat_received (received_at),
    KEY idx_crm_tat_report_issued (report_issued_at),
    KEY idx_crm_tat_quote (quote_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
