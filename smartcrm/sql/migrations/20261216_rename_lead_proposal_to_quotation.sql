-- Rename the CRM lead status Proposal to Quotation.
-- Update existing lead records and the configurable lead-status lookup.
-- The opportunity pipeline-stage rename is handled by
-- 20261216_rename_pipeline_proposal_to_quotation.sql.

UPDATE crm_leads
SET status = 'quotation'
WHERE LOWER(TRIM(status)) = 'proposal';

INSERT INTO crm_lead_statuses (status_name, status_order, is_converted, color)
SELECT 'quotation', status_order, is_converted, color
FROM crm_lead_statuses
WHERE status_name = 'proposal'
ON DUPLICATE KEY UPDATE
    status_order = VALUES(status_order),
    is_converted = VALUES(is_converted),
    color = VALUES(color);

DELETE FROM crm_lead_statuses
WHERE status_name = 'proposal';
