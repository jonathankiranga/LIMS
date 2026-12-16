-- Remove the one-to-one debtor-link constraint introduced for the retired
-- bulk-import customer design. Keep newcontacts.debtor_pkey itself for legacy
-- CRM relationship resolution until those references are migrated separately.
SET @dbname = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'newcontacts'
       AND BINARY INDEX_NAME = BINARY 'uq_newcontacts_debtor_pkey') > 0,
    'ALTER TABLE newcontacts DROP INDEX uq_newcontacts_debtor_pkey',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
