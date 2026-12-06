-- One-time owner assignment audit for historical SmartCRM communication logs.
-- Run once against the SmartCRM database before deploying the assignment UI/API.
CREATE TABLE IF NOT EXISTS crm_communication_log_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    communication_id INT NOT NULL,
    assigned_user_id VARCHAR(50) NOT NULL,
    assigned_by VARCHAR(50) NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_communication_log_assignment (communication_id),
    INDEX idx_assigned_user (assigned_user_id),
    INDEX idx_assigned_by (assigned_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
