-- Monthly sales targets by SmartERPLIMS sales representative.
-- Apply once to the shared mozillaerpv2 database used by SmartCRM and SmartERPLIMS.
CREATE TABLE IF NOT EXISTS crm_sales_kpi_monthly_targets (
    salespersoncode VARCHAR(50) NOT NULL,
    target_month DATE NOT NULL,
    target_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    created_by VARCHAR(100) DEFAULT NULL,
    updated_by VARCHAR(100) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (salespersoncode, target_month),
    KEY idx_crm_sales_kpi_target_month (target_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
