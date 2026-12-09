-- SmartCRM: clean Sector schema.
-- Existing Industry data is intentionally discarded as requested.
-- Run once against the target CRM database.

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

-- Seed the approved CRM sector list. Re-running this block does not create duplicates.
INSERT INTO crm_sectors (sector_name, sector_key, is_active) VALUES
('Horticulture & Floriculture', 'horticulture-floriculture', 1),
('Meat & Meat Products', 'meat-meat-products', 1),
('Animal Feeds and Supplements', 'animal-feeds-and-supplements', 1),
('Dairy & Dairy Products', 'dairy-dairy-products', 1),
('Bakeries & Confectionaries', 'bakeries-confectionaries', 1),
('Beverages', 'beverages', 1),
('Edible Oils & Nuts', 'edible-oils-nuts', 1),
('Food Processing', 'food-processing', 1),
('HORECA & Estates', 'horeca-estates', 1),
('Human & Vet Pharmaceuticals', 'human-vet-pharmaceuticals', 1),
('Energy, Mining & Construction', 'energy-mining-construction', 1),
('Fertilizer & Agrochemicals Inputs', 'fertilizer-agrochemicals-inputs', 1),
('Water utilities & service providers', 'water-utilities-service-providers', 1),
('Hygiene products & Cosmetics', 'hygiene-products-cosmetics', 1),
('Retail & Supermarkets', 'retail-supermarkets', 1),
('Institutions, Consultancies & School', 'institutions-consultancies-school', 1)
ON DUPLICATE KEY UPDATE sector_name = VALUES(sector_name), is_active = 1;

SET @dbname = DATABASE();

-- Leads: add the Sector relationship if it does not already exist.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE crm_leads ADD COLUMN sector_id INT DEFAULT NULL, ADD INDEX idx_sector (sector_id)',
        'SELECT 1')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'crm_leads' AND COLUMN_NAME = 'sector_id'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Contacts: add Sector relationship if it does not already exist.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE newcontacts ADD COLUMN sector_id INT DEFAULT NULL, ADD INDEX idx_newcontacts_sector (sector_id)',
        'SELECT 1')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'newcontacts' AND COLUMN_NAME = 'sector_id'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Remove the obsolete Industry columns. No Industry data is migrated.
SET @sql = (
    SELECT IF(COUNT(*) > 0, 'ALTER TABLE crm_leads DROP COLUMN industry', 'SELECT 1')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'crm_leads' AND COLUMN_NAME = 'industry'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) > 0, 'ALTER TABLE newcontacts DROP COLUMN industry', 'SELECT 1')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'newcontacts' AND COLUMN_NAME = 'industry'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
