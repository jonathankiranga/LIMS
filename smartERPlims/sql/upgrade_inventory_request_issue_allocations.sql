-- Run once after create_inventory_request_tables.sql.
-- Preserves every store allocation for each partial or complete stock issue.
CREATE TABLE IF NOT EXISTS inventoryrequestissueallocation (
    allocation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    request_line_id BIGINT UNSIGNED NOT NULL,
    issue_documentno VARCHAR(30) NOT NULL,
    store_code VARCHAR(50) NOT NULL,
    quantity_base DECIMAL(18,4) NOT NULL,
    salesline_entryno BIGINT UNSIGNED NOT NULL,
    created_by VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (allocation_id),
    KEY idx_iria_request_line (request_id, request_line_id),
    KEY idx_iria_issue_document (issue_documentno),
    KEY idx_iria_store (store_code),
    UNIQUE KEY uq_iria_salesline (salesline_entryno),
    CONSTRAINT chk_iria_quantity CHECK (quantity_base > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A browser retry or double-submit of the same issue form must not post twice.
CREATE TABLE IF NOT EXISTS inventoryrequestissuebatch (
    issue_batch_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    submission_token CHAR(64) NOT NULL,
    issue_documentno VARCHAR(30) NOT NULL,
    created_by VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (issue_batch_id),
    UNIQUE KEY uq_irib_request_token (request_id, submission_token),
    UNIQUE KEY uq_irib_document (issue_documentno)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
