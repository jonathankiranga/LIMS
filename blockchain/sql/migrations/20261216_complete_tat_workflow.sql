-- Complete the sample-level TAT workflow.
-- Apply to the Laboratory database after 20261216_create_sample_tat_commitments.sql.
-- The initial policy is explicitly calendar days. Change day_count_mode to
-- working_days only after loading the laboratory's public-holiday calendar.
CREATE TABLE IF NOT EXISTS sample_tat_policy (
    policy_id TINYINT UNSIGNED NOT NULL,
    day_count_mode ENUM('calendar_days','working_days') NOT NULL DEFAULT 'calendar_days',
    warning_hours INT UNSIGNED NOT NULL DEFAULT 24,
    timezone_name VARCHAR(64) NOT NULL DEFAULT 'Africa/Nairobi',
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (policy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sample_tat_policy (policy_id, day_count_mode, warning_hours, timezone_name)
VALUES (1, 'calendar_days', 24, 'Africa/Nairobi')
ON DUPLICATE KEY UPDATE policy_id = VALUES(policy_id);

CREATE TABLE IF NOT EXISTS sample_tat_holidays (
    holiday_date DATE NOT NULL,
    holiday_name VARCHAR(150) NOT NULL,
    created_by VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sample_tat_pauses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sample_id VARCHAR(100) NOT NULL,
    paused_at DATETIME NOT NULL,
    resumed_at DATETIME NULL,
    reason VARCHAR(2000) NOT NULL,
    paused_by VARCHAR(100) NOT NULL,
    resumed_by VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sample_tat_pause_sample (sample_id, paused_at, resumed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sample_tat_runtime (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sample_id VARCHAR(100) NOT NULL,
    deadline_at DATETIME NULL,
    tat_status VARCHAR(40) NOT NULL,
    elapsed_seconds BIGINT NULL,
    remaining_seconds BIGINT NULL,
    outcome VARCHAR(40) NULL,
    calculated_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sample_tat_runtime_sample (sample_id),
    KEY idx_sample_tat_runtime_status (tat_status, deadline_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sample_tat_report_issues (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sample_id VARCHAR(100) NOT NULL,
    issued_at DATETIME NOT NULL,
    issued_by VARCHAR(100) NOT NULL,
    report_option TINYINT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sample_tat_report_issue_sample (sample_id, issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sample_tat_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sample_id VARCHAR(100) NOT NULL,
    notification_type VARCHAR(50) NOT NULL,
    deadline_at DATETIME NOT NULL,
    event_id VARCHAR(191) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sample_tat_notification (sample_id, notification_type, deadline_at),
    UNIQUE KEY uq_sample_tat_notification_event (event_id),
    KEY idx_sample_tat_notification_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
