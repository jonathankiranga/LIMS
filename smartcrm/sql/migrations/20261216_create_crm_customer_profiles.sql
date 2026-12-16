-- CRM-only metadata is keyed by the authoritative Accounting System debtor.
CREATE TABLE IF NOT EXISTS crm_customer_profiles (
    debtor_pkey INT NOT NULL,
    owner VARCHAR(50) NULL,
    client_category VARCHAR(32) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (debtor_pkey),
    KEY idx_crm_customer_profiles_owner (owner),
    KEY idx_crm_customer_profiles_category (client_category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Carry forward CRM owner/category values already attached to debtor-linked contacts.
INSERT INTO crm_customer_profiles (debtor_pkey, owner, client_category, created_at, updated_at)
SELECT migrated.debtor_pkey, migrated.owner, migrated.client_category, NOW(), NOW()
FROM (
    SELECT
        debtor_pkey,
        MAX(NULLIF(owner, '')) AS owner,
        MAX(NULLIF(client_category, '')) AS client_category
    FROM newcontacts
    WHERE debtor_pkey IS NOT NULL
    GROUP BY debtor_pkey
) AS migrated
ON DUPLICATE KEY UPDATE
    owner = COALESCE(crm_customer_profiles.owner, migrated.owner),
    client_category = COALESCE(crm_customer_profiles.client_category, migrated.client_category),
    updated_at = NOW();
