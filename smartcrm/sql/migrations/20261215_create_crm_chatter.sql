-- CRM customer timeline / Chatter.
-- Accounting and SmartLIMS remain authoritative; CRM stores only event summaries and source references.
CREATE TABLE IF NOT EXISTS crm_chatter_messages (
    id BIGINT NOT NULL AUTO_INCREMENT,
    debtor_pkey BIGINT NULL,
    opportunity_id INT NULL,
    lead_id INT NULL,
    contact_id INT NULL,
    message_type ENUM('message','note','system') NOT NULL DEFAULT 'message',
    source_system ENUM('crm','accounting','lims') NOT NULL DEFAULT 'crm',
    event_type VARCHAR(80) NULL,
    source_event_key VARCHAR(191) NULL,
    source_record_type VARCHAR(50) NULL,
    source_record_id VARCHAR(100) NULL,
    source_document_no VARCHAR(100) NULL,
    message TEXT NOT NULL,
    metadata_json JSON NULL,
    created_by VARCHAR(50) NULL,
    event_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_crm_chatter_source_event (source_event_key),
    KEY idx_crm_chatter_debtor (debtor_pkey, id),
    KEY idx_crm_chatter_opportunity (opportunity_id, id),
    KEY idx_crm_chatter_lead (lead_id, id),
    KEY idx_crm_chatter_contact (contact_id, id),
    KEY idx_crm_chatter_source (source_system, event_type, event_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
