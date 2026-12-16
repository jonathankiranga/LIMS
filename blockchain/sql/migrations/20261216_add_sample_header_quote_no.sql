-- Preserve the ERP quotation reference selected during sample registration.
-- The registration handler already writes QuoteNo; this migration makes the
-- column explicit on installations whose sample_header table predates that field.
SET @quote_no_column_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'sample_header'
      AND COLUMN_NAME = 'QuoteNo'
);
SET @quote_no_sql = IF(
    @quote_no_column_exists = 0,
    'ALTER TABLE sample_header ADD COLUMN QuoteNo VARCHAR(50) NULL AFTER OrderNo',
    'SELECT 1'
);
PREPARE quote_no_stmt FROM @quote_no_sql;
EXECUTE quote_no_stmt;
DEALLOCATE PREPARE quote_no_stmt;
