-- Damaris quotation-request tracking. ERP quotations remain in salesheader/salesline.
-- A CRM request is not a quotation and contains no copied price/line totals.
CREATE TABLE IF NOT EXISTS crm_quotation_requests (
    id INT NOT NULL AUTO_INCREMENT,
    request_ref VARCHAR(30) NULL,
    opportunity_id INT NOT NULL,
    lead_id INT NULL,
    contact_id INT NULL,
    debtor_pkey BIGINT NULL,
    requested_by VARCHAR(50) NOT NULL,
    assigned_to VARCHAR(50) NULL,
    request_date DATE NOT NULL,
    scope_description TEXT NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'submitted',
    erp_quote_entryno BIGINT NULL,
    erp_quote_documentno VARCHAR(20) NULL,
    erp_customercode VARCHAR(20) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_crm_quotation_request_ref (request_ref),
    KEY idx_crm_qr_opportunity (opportunity_id),
    KEY idx_crm_qr_lead (lead_id),
    KEY idx_crm_qr_contact (contact_id),
    KEY idx_crm_qr_debtor (debtor_pkey),
    KEY idx_crm_qr_requested_by (requested_by),
    UNIQUE KEY uq_crm_qr_erp_quote (erp_quote_entryno),
    CONSTRAINT fk_crm_qr_opportunity FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_crm_qr_lead FOREIGN KEY (lead_id) REFERENCES crm_leads(id) ON DELETE SET NULL,
    CONSTRAINT fk_crm_qr_contact FOREIGN KEY (contact_id) REFERENCES newcontacts(pkey) ON DELETE SET NULL,
    CONSTRAINT fk_crm_qr_debtor FOREIGN KEY (debtor_pkey) REFERENCES debtors(pkey) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
\n\n-- Currency selected on the CRM quotation request. Used when an ERP debtor\n-- must be created; an already-linked debtor keeps its existing currency.\nSET @dbname = DATABASE();\nSET @sql = IF(\n    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS\n     WHERE BINARY TABLE_SCHEMA = BINARY @dbname\n       AND BINARY TABLE_NAME = BINARY 'crm_quotation_requests'\n       AND BINARY COLUMN_NAME = BINARY 'curr_cod') > 0,\n    'SELECT 1',\n    'ALTER TABLE crm_quotation_requests ADD COLUMN curr_cod VARCHAR(10) NULL AFTER debtor_pkey'\n);\nPREPARE stmt FROM @sql;\nEXECUTE stmt;\nDEALLOCATE PREPARE stmt;\n