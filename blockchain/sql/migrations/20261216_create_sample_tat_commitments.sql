-- Per-sample TAT commitment snapshot, sourced from the quoted ERP sales line.
-- Apply to the Laboratory database before deploying the registration/receipt changes.
-- TAT is stored in days exactly as quoted. Calendar-versus-working-day deadline
-- calculation is intentionally deferred until the service calendar rule is approved.
CREATE TABLE IF NOT EXISTS sample_tat_commitments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    TestID INT NOT NULL,
    HeaderID INT NOT NULL,
    SampleID VARCHAR(20) NOT NULL,
    QuoteNo VARCHAR(50) NOT NULL,
    StandardID INT NOT NULL,
    tat_days INT NULL,
    tat_unit VARCHAR(20) NOT NULL DEFAULT 'unspecified',
    received_at DATETIME NULL,
    report_issued_at DATETIME NULL,
    report_issue_source VARCHAR(40) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sample_tat_test (TestID),
    UNIQUE KEY uq_sample_tat_sample (SampleID),
    KEY idx_sample_tat_header (HeaderID),
    KEY idx_sample_tat_quote (QuoteNo),
    KEY idx_sample_tat_received (received_at),
    KEY idx_sample_tat_report_issued (report_issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
