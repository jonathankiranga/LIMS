-- Inventory / reagent request workflow.
-- Additive migration: does not modify or post to existing stock/purchasing ledgers.
-- All new table and column names are lowercase.
-- Run once against the SmartERP/LIMS database after taking a backup.

CREATE TABLE IF NOT EXISTS inventoryrequestheader (
    request_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_no VARCHAR(30) NOT NULL,
    request_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    requested_by VARCHAR(50) NOT NULL,
    department VARCHAR(100) NULL,
    store_code VARCHAR(20) NULL,
    purpose TEXT NOT NULL,
    required_date DATE NULL,
    status ENUM('draft','pending','approved','rejected','partially_fulfilled','fulfilled','cancelled')
        NOT NULL DEFAULT 'draft',
    approved_by VARCHAR(50) NULL,
    approved_at DATETIME NULL,
    rejected_by VARCHAR(50) NULL,
    rejected_at DATETIME NULL,
    rejection_reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id),
    UNIQUE KEY uq_inventoryrequestheader_request_no (request_no),
    KEY idx_inventoryrequestheader_status_date (status, request_date),
    KEY idx_inventoryrequestheader_requester (requested_by),
    KEY idx_inventoryrequestheader_store (store_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventoryrequestline (
    line_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    line_no INT UNSIGNED NOT NULL,
    itemcode VARCHAR(50) NOT NULL,
    location_code VARCHAR(50) NULL,
    item_description VARCHAR(255) NOT NULL,
    unit_code VARCHAR(30) NULL,
    base_unit_code VARCHAR(30) NULL,
    part_per_unit DECIMAL(18,4) NOT NULL DEFAULT 1,
    requested_qty DECIMAL(18,4) NOT NULL,
    requested_base_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    available_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    approved_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    issue_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    issued_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    purchase_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    received_qty DECIMAL(18,4) NOT NULL DEFAULT 0,
    issue_documentno VARCHAR(30) NULL,
    rfq_id BIGINT UNSIGNED NULL,
    purchase_documentno VARCHAR(30) NULL,
    fulfilment_status ENUM('pending','ready_to_issue','ready_to_purchase','partially_fulfilled','fulfilled','cancelled')
        NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (line_id),
    UNIQUE KEY uq_inventoryrequestline_request_item (request_id, itemcode),
    UNIQUE KEY uq_inventoryrequestline_request_line (request_id, line_no),
    KEY idx_inventoryrequestline_itemcode (itemcode),
    KEY idx_inventoryrequestline_location (location_code),
    KEY idx_inventoryrequestline_issue_document (issue_documentno),
    KEY idx_inventoryrequestline_rfq (rfq_id),
    KEY idx_inventoryrequestline_purchase_document (purchase_documentno),
    CONSTRAINT fk_inventoryrequestline_header FOREIGN KEY (request_id)
        REFERENCES inventoryrequestheader (request_id) ON DELETE CASCADE,
    CONSTRAINT chk_inventoryrequestline_requested_qty CHECK (requested_qty > 0),
    CONSTRAINT chk_inventoryrequestline_quantities CHECK (
        available_qty >= 0 AND approved_qty >= 0 AND issue_qty >= 0
        AND issued_qty >= 0 AND purchase_qty >= 0 AND received_qty >= 0
        AND part_per_unit > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reuse the existing page-security tokens rather than granting broad access.
-- Requesters inherit the current stock-issue page permission.
-- Approvers inherit the current stock-issue approval page permission.
INSERT IGNORE INTO scripts (script, pagesecurity, description)
SELECT 'InventoryRequest.php', pagesecurity, 'Submit reagent and inventory requests'
FROM scripts WHERE script='StockConsuptionIssues.php';

INSERT IGNORE INTO scripts (script, pagesecurity, description)
SELECT 'ApproveInventoryRequests.php', pagesecurity, 'Approve reagent and inventory requests'
FROM scripts WHERE script='ApproveStcokissues.php';

-- Store-by-store issue history, including repeated partial issues.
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

-- Idempotency records for individual stock issue submissions.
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
