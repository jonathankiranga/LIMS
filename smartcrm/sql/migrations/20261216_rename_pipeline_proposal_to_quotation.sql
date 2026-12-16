-- Rename the CRM opportunity pipeline stage without changing its identity,
-- stage order, probability, or linked opportunities.
-- Lead status values (including the separate 'proposal' lead status) are unchanged.

UPDATE crm_pipeline_stages
SET stage_name = 'Quotation'
WHERE LOWER(TRIM(stage_name)) = 'proposal';
