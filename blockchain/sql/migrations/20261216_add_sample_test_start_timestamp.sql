-- Record the first actual laboratory result-entry action separately from sample receipt.
-- Apply once to the SmartLIMS database. Existing test start dates remain NULL;
-- they are not backfilled from test_results.created_at because those rows are
-- created during sample registration, before laboratory work begins.
SET @has_start_column = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'sample_tests'
      AND COLUMN_NAME = 'dateteststarted'
);
SET @ddl = IF(
    @has_start_column = 0,
    'ALTER TABLE sample_tests ADD COLUMN dateteststarted DATETIME NULL AFTER datetestended',
    'SELECT 1'
);
PREPARE tat_start_stmt FROM @ddl;
EXECUTE tat_start_stmt;
DEALLOCATE PREPARE tat_start_stmt;
