-- CRM-side cache of laboratory-calculated TAT metrics.
-- Apply to the CRM database after 20261216_create_crm_tat_samples.sql.
CREATE TABLE IF NOT EXISTS crm_tat_sample_metrics (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    source_system VARCHAR(20) NOT NULL DEFAULT 'lims',
    sample_id VARCHAR(100) NOT NULL,
    deadline_at DATETIME NULL,
    tat_status VARCHAR(40) NOT NULL,
    elapsed_seconds BIGINT NULL,
    remaining_seconds BIGINT NULL,
    outcome VARCHAR(40) NULL,
    day_count_mode VARCHAR(30) NULL,
    calculated_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_crm_tat_metrics_source_sample (source_system, sample_id),
    KEY idx_crm_tat_metrics_status_deadline (tat_status, deadline_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
