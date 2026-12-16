-- Harden the Laboratory Management System -> CRM event outbox.
-- Apply once after 20261215_create_crm_event_outbox.sql.
ALTER TABLE crm_event_outbox
    ADD COLUMN next_attempt_at DATETIME NULL AFTER last_attempt_at,
    ADD COLUMN claim_token VARCHAR(64) NULL AFTER next_attempt_at,
    ADD COLUMN claim_until DATETIME NULL AFTER claim_token,
    ADD COLUMN dead_lettered_at DATETIME NULL AFTER claim_until;

UPDATE crm_event_outbox
SET next_attempt_at = created_at
WHERE sent_at IS NULL AND next_attempt_at IS NULL;

CREATE INDEX idx_crm_event_outbox_ready
    ON crm_event_outbox (sent_at, dead_lettered_at, next_attempt_at, claim_until, attempts, id);
