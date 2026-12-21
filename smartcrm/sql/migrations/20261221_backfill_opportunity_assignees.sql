-- Backfill legacy opportunities whose assignee was never set.
-- Preserve any explicit assignee; only use the creator when assigned_to is NULL/empty.
UPDATE crm_opportunities
SET assigned_to = created_by
WHERE (assigned_to IS NULL OR TRIM(assigned_to) = '')
  AND created_by IS NOT NULL
  AND TRIM(created_by) <> '';
