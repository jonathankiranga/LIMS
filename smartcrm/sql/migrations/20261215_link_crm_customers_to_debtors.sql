-- Damaris: link CRM prospects and CRM company/contact records to ERP debtors.
-- SmartCRM and SmartERPLIMS both default to the mozillaerpv2 company database.
-- Use debtors.pkey as the relational key. debtors.itemcode is nullable and non-unique.
-- Safe to execute again: each column, index and foreign key is checked independently.

SET @dbname = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='crm_leads' AND COLUMN_NAME='debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE crm_leads ADD COLUMN debtor_pkey BIGINT NULL DEFAULT NULL AFTER company_name'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='crm_leads' AND INDEX_NAME='idx_crm_leads_debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE crm_leads ADD INDEX idx_crm_leads_debtor_pkey (debtor_pkey)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA=@dbname AND TABLE_NAME='crm_leads' AND CONSTRAINT_NAME='fk_crm_leads_debtor') > 0,
    'SELECT 1',
    'ALTER TABLE crm_leads ADD CONSTRAINT fk_crm_leads_debtor FOREIGN KEY (debtor_pkey) REFERENCES debtors (pkey) ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='newcontacts' AND COLUMN_NAME='debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD COLUMN debtor_pkey BIGINT NULL DEFAULT NULL AFTER pkey'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='newcontacts' AND INDEX_NAME='idx_newcontacts_debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD INDEX idx_newcontacts_debtor_pkey (debtor_pkey)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA=@dbname AND TABLE_NAME='newcontacts' AND CONSTRAINT_NAME='fk_newcontacts_debtor') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD CONSTRAINT fk_newcontacts_debtor FOREIGN KEY (debtor_pkey) REFERENCES debtors (pkey) ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
