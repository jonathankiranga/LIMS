-- SmartCRM: run once against an existing CRM database before deploying the PHP changes.
ALTER TABLE crm_communications
    ADD COLUMN expected_business_value DECIMAL(15,2) DEFAULT NULL AFTER task_id,
    ADD COLUMN pipeline_stage_id INT DEFAULT NULL AFTER expected_business_value,
    ADD INDEX idx_pipeline_stage (pipeline_stage_id),
    ADD CONSTRAINT fk_crm_communications_pipeline_stage
        FOREIGN KEY (pipeline_stage_id) REFERENCES crm_pipeline_stages(id)
        ON DELETE SET NULL;
