-- Durable outbox for SmartLIMS -> SmartCRM lifecycle notifications.
CREATE TABLE IF NOT EXISTS crm_event_outbox (
    id BIGINT NOT NULL AUTO_INCREMENT,
    event_id VARCHAR(191) NOT NULL,
    payload_json JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    attempts INT NOT NULL DEFAULT 0,
    last_attempt_at DATETIME NULL,
    last_error TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_crm_event_outbox_event_id (event_id),
    KEY idx_crm_event_outbox_pending (sent_at, attempts, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
