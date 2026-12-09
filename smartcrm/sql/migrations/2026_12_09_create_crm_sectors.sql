-- SmartCRM migration: replace free-text Industry classification with managed Sectors.
-- Run once against the CRM database. Existing industry columns are intentionally retained
-- during the compatibility period; sector_id is the canonical relationship going forward.

CREATE TABLE IF NOT EXISTS crm_sectors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sector_name VARCHAR(150) NOT NULL,
    sector_key VARCHAR(150) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by VARCHAR(50) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_crm_sectors_key (sector_key),
    INDEX idx_crm_sectors_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @dbname = DATABASE();

SET @sql = (
    SELECT IF(
        COUNT(*) > 0,
        'SELECT 1',
        'ALTER TABLE crm_leads ADD COLUMN sector_id INT DEFAULT NULL, ADD INDEX idx_sector (sector_id)'
    )
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'crm_leads' AND COLUMN_NAME = 'sector_id'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) > 0,
        'SELECT 1',
        'ALTER TABLE newcontacts ADD COLUMN sector_id INT DEFAULT NULL, ADD INDEX idx_newcontacts_sector (sector_id)'
    )
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'newcontacts' AND COLUMN_NAME = 'sector_id'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Seed the shared sector list from legacy Industry values.
INSERT INTO crm_sectors (sector_name, sector_key)
SELECT TRIM(industry), LOWER(TRIM(industry))
FROM crm_leads
WHERE industry IS NOT NULL AND TRIM(industry) <> ''
GROUP BY LOWER(TRIM(industry)), TRIM(industry)
ON DUPLICATE KEY UPDATE sector_name = VALUES(sector_name);

SET @sql = (
    SELECT IF(
        COUNT(*) > 0,
        'INSERT INTO crm_sectors (sector_name, sector_key) SELECT TRIM(industry), LOWER(TRIM(industry)) FROM newcontacts WHERE industry IS NOT NULL AND TRIM(industry) <> '''' GROUP BY LOWER(TRIM(industry)), TRIM(industry) ON DUPLICATE KEY UPDATE sector_name = VALUES(sector_name)',
        'SELECT 1'
    )
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'newcontacts' AND COLUMN_NAME = 'industry'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Link existing lead records to their migrated Sector.
UPDATE crm_leads l
INNER JOIN crm_sectors s ON s.sector_key = LOWER(TRIM(l.industry))
SET l.sector_id = s.id
WHERE l.sector_id IS NULL
  AND l.industry IS NOT NULL
  AND TRIM(l.industry) <> '';

-- Link existing contact records where the legacy Industry field exists.
SET @sql = (
    SELECT IF(
        COUNT(*) > 0,
        'UPDATE newcontacts c INNER JOIN crm_sectors s ON s.sector_key = LOWER(TRIM(c.industry)) SET c.sector_id = s.id WHERE c.sector_id IS NULL AND c.industry IS NOT NULL AND TRIM(c.industry) <> ''''',
        'SELECT 1'
    )
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'newcontacts' AND COLUMN_NAME = 'industry'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
