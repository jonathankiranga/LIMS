-- Persistent, passwordless employee leave application links.
-- Run once in each company payroll database.
-- No expiry is stored: links remain valid until HR replaces or revokes them.
CREATE TABLE IF NOT EXISTS prlemployeeleavelinks (
    link_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pf_no VARCHAR(20) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    issued_at DATETIME NOT NULL,
    issued_by VARCHAR(100) NOT NULL DEFAULT '',
    revoked_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (link_id),
    UNIQUE KEY uq_prlemployeeleavelinks_pfno (pf_no),
    UNIQUE KEY uq_prlemployeeleavelinks_token_hash (token_hash),
    KEY ix_prlemployeeleavelinks_revoked_at (revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
