-- Preserve the contractual turnaround time entered on ERP sales quotation lines.
-- The field is read by the LIMS quotation API and copied to the LIMS sample commitment.
SET @has_salesline_tat = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'salesline'
      AND COLUMN_NAME = 'TAT'
);
SET @ddl = IF(
    @has_salesline_tat = 0,
    'ALTER TABLE salesline ADD COLUMN TAT INT NULL AFTER PartPerUnit',
    'SELECT 1'
);
PREPARE salesline_tat_stmt FROM @ddl;
EXECUTE salesline_tat_stmt;
DEALLOCATE PREPARE salesline_tat_stmt;
