-- Employee self-service leave portal accounts and invitation tokens.
-- Run once in each payroll company database before enabling employee invitations.
CREATE TABLE IF NOT EXISTS employee_leave_portal_users (
    portal_user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pf_no VARCHAR(50) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) DEFAULT NULL,
    activation_token_hash CHAR(64) DEFAULT NULL,
    activation_expires DATETIME DEFAULT NULL,
    activated_at DATETIME DEFAULT NULL,
    last_login DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (portal_user_id),
    UNIQUE KEY uq_employee_leave_portal_pf (pf_no),
    KEY ix_employee_leave_portal_email (email),
    KEY ix_employee_leave_portal_activation (activation_token_hash),
    CONSTRAINT fk_employee_leave_portal_employee
        FOREIGN KEY (pf_no) REFERENCES prlemployeemaster (pf_no)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
