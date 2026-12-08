-- SmartCRM: add reversible archive support to existing opportunity records.
-- Run this once against the SmartCRM database before deploying the application changes.
ALTER TABLE crm_opportunities
    ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0 AFTER next_step,
    ADD COLUMN archived_at DATETIME DEFAULT NULL AFTER is_archived,
    ADD COLUMN archived_by VARCHAR(50) DEFAULT NULL AFTER archived_at;

CREATE INDEX idx_opportunities_archived ON crm_opportunities (is_archived);
