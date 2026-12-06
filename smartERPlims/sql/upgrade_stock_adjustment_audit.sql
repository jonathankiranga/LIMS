-- Stock adjustment audit trail. Run once on the SmarterPLIMS company database.
CREATE TABLE IF NOT EXISTS stockadjustment_audit (
    audit_id BIGINT NOT NULL AUTO_INCREMENT,
    document_no VARCHAR(20) NOT NULL,
    journal_no VARCHAR(20) DEFAULT NULL,
    itemcode CHAR(20) NOT NULL,
    store_code CHAR(10) NOT NULL,
    adjustment_type VARCHAR(24) NOT NULL,
    description VARCHAR(255) NOT NULL,
    quantity_before DECIMAL(18,4) NOT NULL,
    counted_quantity DECIMAL(18,4) NOT NULL,
    quantity_delta DECIMAL(18,4) NOT NULL,
    value_before DECIMAL(18,4) NOT NULL,
    value_after DECIMAL(18,4) NOT NULL,
    unit_cost DECIMAL(18,6) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_by VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (audit_id),
    KEY idx_stockadjustment_audit_document (document_no),
    KEY idx_stockadjustment_audit_item_store (itemcode, store_code, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
