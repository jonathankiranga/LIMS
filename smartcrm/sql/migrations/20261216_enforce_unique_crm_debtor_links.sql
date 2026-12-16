-- Enforce one CRM customer record per ERP debtor account.
-- Multiple NULL values remain valid for CRM-only prospects and contacts.
SET @dbname = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'newcontacts'
       AND BINARY INDEX_NAME = BINARY 'uq_newcontacts_debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD UNIQUE KEY uq_newcontacts_debtor_pkey (debtor_pkey)'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
