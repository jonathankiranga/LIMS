-- Add the selected currency to CRM quotation requests.
-- A new debtor uses this currency; an already-linked debtor retains its own.
SET @dbname = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'crm_quotation_requests'
       AND BINARY COLUMN_NAME = BINARY 'curr_cod') > 0,
    'SELECT 1',
    'ALTER TABLE crm_quotation_requests ADD COLUMN curr_cod VARCHAR(10) NULL AFTER debtor_pkey'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
