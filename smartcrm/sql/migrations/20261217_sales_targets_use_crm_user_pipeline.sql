-- SmartCRM monthly pipeline targets are owned by CRM login users.
-- Existing ERP salesperson-code targets are mapped to the first matching user,
-- where a User Maintenance salesperson assignment exists.
ALTER TABLE crm_sales_kpi_monthly_targets
    CHANGE COLUMN salespersoncode userid VARCHAR(50) NOT NULL;

UPDATE crm_sales_kpi_monthly_targets t
INNER JOIN (
    SELECT salesman, MIN(userid) AS userid
    FROM www_users
    WHERE salesman IS NOT NULL AND TRIM(salesman) <> ''
    GROUP BY salesman
) user_map
    ON BINARY user_map.salesman = BINARY t.userid
SET t.userid = user_map.userid
WHERE BINARY t.userid <> BINARY user_map.userid;
