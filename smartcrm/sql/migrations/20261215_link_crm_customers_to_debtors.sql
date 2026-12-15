-- Damaris: link CRM prospects and CRM company/contact records to ERP debtors.
-- SmartCRM and SmartERPLIMS both default to the mozillaerpv2 company database.
-- Use debtors.pkey as the relational key. debtors.itemcode is nullable and non-unique.
-- Safe to execute again: each column, index and foreign key is checked independently.
--
-- BINARY comparisons are intentional: INFORMATION_SCHEMA metadata and the
-- connection/database variables may have different collations. Comparing them
-- as binary strings prevents ERROR 1267 (Illegal mix of collations).

SET @dbname = DATABASE();

-- crm_leads.debtor_pkey column
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'crm_leads'
       AND BINARY COLUMN_NAME = BINARY 'debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE crm_leads ADD COLUMN debtor_pkey BIGINT NULL DEFAULT NULL AFTER company_name'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- crm_leads.debtor_pkey index
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'crm_leads'
       AND BINARY INDEX_NAME = BINARY 'idx_crm_leads_debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE crm_leads ADD INDEX idx_crm_leads_debtor_pkey (debtor_pkey)'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- crm_leads.debtor_pkey foreign key
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
     WHERE BINARY CONSTRAINT_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'crm_leads'
       AND BINARY CONSTRAINT_NAME = BINARY 'fk_crm_leads_debtor') > 0,
    'SELECT 1',
    'ALTER TABLE crm_leads ADD CONSTRAINT fk_crm_leads_debtor FOREIGN KEY (debtor_pkey) REFERENCES debtors (pkey) ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- newcontacts.debtor_pkey column
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'newcontacts'
       AND BINARY COLUMN_NAME = BINARY 'debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD COLUMN debtor_pkey BIGINT NULL DEFAULT NULL AFTER pkey'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- newcontacts.debtor_pkey index
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
     WHERE BINARY TABLE_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'newcontacts'
       AND BINARY INDEX_NAME = BINARY 'idx_newcontacts_debtor_pkey') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD INDEX idx_newcontacts_debtor_pkey (debtor_pkey)'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- newcontacts.debtor_pkey foreign key
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
     WHERE BINARY CONSTRAINT_SCHEMA = BINARY @dbname
       AND BINARY TABLE_NAME = BINARY 'newcontacts'
       AND BINARY CONSTRAINT_NAME = BINARY 'fk_newcontacts_debtor') > 0,
    'SELECT 1',
    'ALTER TABLE newcontacts ADD CONSTRAINT fk_newcontacts_debtor FOREIGN KEY (debtor_pkey) REFERENCES debtors (pkey) ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
