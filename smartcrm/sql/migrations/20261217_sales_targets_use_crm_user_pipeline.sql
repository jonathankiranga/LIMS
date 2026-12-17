-- SmartCRM monthly sales targets are owned directly by CRM login users.
-- The userid column must contain www_users.userid values; ERP salesperson
-- codes are not used for target ownership or translated through www_users.salesman.
ALTER TABLE crm_sales_kpi_monthly_targets
    CHANGE COLUMN salespersoncode userid VARCHAR(50) NOT NULL;

-- Retain targets that already belong to a CRM login user. Remove legacy rows
-- whose old salespersoncode value is not a www_users.userid; those targets
-- must be re-entered against the correct CRM login user.
DELETE t
FROM crm_sales_kpi_monthly_targets t
LEFT JOIN www_users u
    ON BINARY u.userid = BINARY t.userid
WHERE u.userid IS NULL;
