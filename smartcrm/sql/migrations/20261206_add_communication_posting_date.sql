-- SmartCRM communication posting date and report-to-log editing.
-- Existing records retain their original business date (the date they were recorded).
ALTER TABLE crm_communications
    ADD COLUMN posting_date DATE NULL AFTER created_by;

UPDATE crm_communications
SET posting_date = DATE(created_at)
WHERE posting_date IS NULL;

ALTER TABLE crm_communications
    MODIFY COLUMN posting_date DATE NOT NULL,
    ADD INDEX idx_posting_date (posting_date);
