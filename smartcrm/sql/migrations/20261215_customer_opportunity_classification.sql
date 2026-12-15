-- Damaris: separate customer category from opportunity classification.
-- Existing records remain NULL (Unclassified) so legacy customers are not
-- silently assigned an inaccurate category.
SET @dbname = DATABASE();

SET @columnname = 'client_category';
SET @sql = (
 SELECT IF(COUNT(*) > 0, 'SELECT 1',
  'ALTER TABLE newcontacts ADD COLUMN client_category VARCHAR(30) NULL DEFAULT NULL')
 FROM INFORMATION_SCHEMA.COLUMNS
 WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='newcontacts' AND COLUMN_NAME=@columnname
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @columnname = 'opportunity_type';
SET @sql = (
 SELECT IF(COUNT(*) > 0, 'SELECT 1',
  'ALTER TABLE crm_opportunities ADD COLUMN opportunity_type VARCHAR(40) NULL DEFAULT NULL')
 FROM INFORMATION_SCHEMA.COLUMNS
 WHERE TABLE_SCHEMA=@dbname AND TABLE_NAME='crm_opportunities' AND COLUMN_NAME=@columnname
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
