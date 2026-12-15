-- Reusable ERP Chatter storage.
-- Transactions are linked by their stable header entryno, never by display document number.
-- document_type + document_entryno form a polymorphic transaction reference.

CREATE TABLE IF NOT EXISTS erp_chatter_messages (
    id BIGINT NOT NULL AUTO_INCREMENT,
    document_type INT NOT NULL,
    document_entryno BIGINT NOT NULL,
    message_type ENUM('message','note','system') NOT NULL DEFAULT 'message',
    message TEXT NOT NULL,
    created_by VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_erp_chatter_messages_document (document_type, document_entryno, id),
    KEY idx_erp_chatter_messages_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_chatter_activities (
    id BIGINT NOT NULL AUTO_INCREMENT,
    document_type INT NOT NULL,
    document_entryno BIGINT NOT NULL,
    activity_type VARCHAR(30) NOT NULL DEFAULT 'follow_up',
    subject VARCHAR(255) NOT NULL,
    description TEXT NULL,
    assigned_to VARCHAR(50) NULL,
    due_at DATETIME NULL,
    status ENUM('open','done','cancelled') NOT NULL DEFAULT 'open',
    created_by VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_by VARCHAR(50) NULL,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_erp_chatter_activities_document (document_type, document_entryno, status, due_at),
    KEY idx_erp_chatter_activities_assignee (assigned_to, status, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
