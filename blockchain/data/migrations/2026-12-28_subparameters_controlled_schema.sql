-- Sub-parameters: additive, revision-controlled schema.
-- Target: lims_encrpted. Review the selected database and take a backup before execution.
-- This migration does not alter or reinterpret existing testparameters, test_results,
-- quotations, ERP stock items or invoices. Existing standalone tests remain unchanged.
-- Run once after code review; do not execute automatically from the application.

CREATE TABLE IF NOT EXISTS testparameter_revisions (
    RevisionID INT NOT NULL AUTO_INCREMENT,
    ParameterID INT NOT NULL,
    RevisionNo INT NOT NULL,
    ParameterName VARCHAR(255) NOT NULL,
    Category ENUM('chemical','microbiological') DEFAULT 'chemical',
    ParentResultMode ENUM('grouping','independent','calculated') NOT NULL DEFAULT 'grouping',
    ParentResultType VARCHAR(40) DEFAULT NULL,
    ParentUnitOfMeasure VARCHAR(50) DEFAULT NULL,
    ParentMethod VARCHAR(255) DEFAULT NULL,
    ParentLimits VARCHAR(255) DEFAULT NULL,
    ParentMRL DECIMAL(18,6) DEFAULT NULL,
    ParentMRLUnit VARCHAR(50) DEFAULT NULL,
    ParentMinLimit DECIMAL(18,6) DEFAULT NULL,
    ParentMaxLimit DECIMAL(18,6) DEFAULT NULL,
    ParentCalculationExpression TEXT DEFAULT NULL,
    ParentRoundingScale TINYINT UNSIGNED NOT NULL DEFAULT 4,
    RevisionStatus ENUM('draft','under_review','approved','superseded','withdrawn') NOT NULL DEFAULT 'draft',
    RevisionNotes TEXT DEFAULT NULL,
    CreatedBy INT NOT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    SubmittedBy INT DEFAULT NULL,
    SubmittedAt DATETIME DEFAULT NULL,
    ApprovedBy INT DEFAULT NULL,
    ApprovedAt DATETIME DEFAULT NULL,
    EffectiveFrom DATETIME DEFAULT NULL,
    PRIMARY KEY (RevisionID),
    UNIQUE KEY uq_testparameter_revision (ParameterID, RevisionNo),
    KEY idx_testparameter_revision_status (ParameterID, RevisionStatus),
    CONSTRAINT fk_testparameter_revision_parameter
        FOREIGN KEY (ParameterID) REFERENCES testparameters (ParameterID)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS testparameter_component_revisions (
    ComponentRevisionID INT NOT NULL AUTO_INCREMENT,
    RevisionID INT NOT NULL,
    ComponentCode VARCHAR(60) NOT NULL,
    ComponentName VARCHAR(255) NOT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    ResultType ENUM('quantitativeField','qualitativeField','rangeField') NOT NULL DEFAULT 'quantitativeField',
    UnitOfMeasure VARCHAR(50) DEFAULT NULL,
    Method VARCHAR(255) DEFAULT NULL,
    Limits VARCHAR(255) DEFAULT NULL,
    MinLimit DECIMAL(18,6) DEFAULT NULL,
    MaxLimit DECIMAL(18,6) DEFAULT NULL,
    MRL DECIMAL(18,6) DEFAULT NULL,
    MRLUnit VARCHAR(50) DEFAULT NULL,
    IsMandatory TINYINT(1) NOT NULL DEFAULT 1,
    IsReportable TINYINT(1) NOT NULL DEFAULT 1,
    CalculationExpression TEXT DEFAULT NULL,
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ComponentRevisionID),
    UNIQUE KEY uq_component_code_per_revision (RevisionID, ComponentCode),
    KEY idx_component_revision_order (RevisionID, DisplayOrder),
    CONSTRAINT fk_component_revision_definition
        FOREIGN KEY (RevisionID) REFERENCES testparameter_revisions (RevisionID)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS test_result_component_results (
    ComponentResultID INT NOT NULL AUTO_INCREMENT,
    ParentResultsID INT NOT NULL,
    RevisionID INT NOT NULL,
    ComponentRevisionID INT NOT NULL,
    ComponentCode VARCHAR(60) NOT NULL,
    ComponentName VARCHAR(255) NOT NULL,
    ResultType ENUM('quantitativeField','qualitativeField','rangeField') NOT NULL,
    UnitOfMeasure VARCHAR(50) DEFAULT NULL,
    Method VARCHAR(255) DEFAULT NULL,
    Limits VARCHAR(255) DEFAULT NULL,
    MinLimit DECIMAL(18,6) DEFAULT NULL,
    MaxLimit DECIMAL(18,6) DEFAULT NULL,
    MRL DECIMAL(18,6) DEFAULT NULL,
    MRLUnit VARCHAR(50) DEFAULT NULL,
    IsMandatory TINYINT(1) NOT NULL DEFAULT 1,
    IsReportable TINYINT(1) NOT NULL DEFAULT 1,
    MRL_Result VARCHAR(255) DEFAULT NULL,
    ResultStatus VARCHAR(100) DEFAULT NULL,
    RangeResult VARCHAR(255) DEFAULT NULL,
    StatusID INT NOT NULL DEFAULT 1,
    User_name VARCHAR(255) DEFAULT NULL,
    EnteredAt DATETIME DEFAULT NULL,
    reviewedby INT DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    approvedby INT DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    PRIMARY KEY (ComponentResultID),
    UNIQUE KEY uq_parent_component_result (ParentResultsID, ComponentRevisionID),
    KEY idx_component_result_status (StatusID),
    KEY idx_component_result_revision (RevisionID, ComponentRevisionID),
    CONSTRAINT fk_component_result_parent
        FOREIGN KEY (ParentResultsID) REFERENCES test_results (resultsID)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_component_result_revision
        FOREIGN KEY (RevisionID) REFERENCES testparameter_revisions (RevisionID)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_component_result_component
        FOREIGN KEY (ComponentRevisionID) REFERENCES testparameter_component_revisions (ComponentRevisionID)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS testparameter_revision_audit (
    RevisionAuditID BIGINT NOT NULL AUTO_INCREMENT,
    RevisionID INT NOT NULL,
    ActionType VARCHAR(40) NOT NULL,
    OldStatus VARCHAR(30) DEFAULT NULL,
    NewStatus VARCHAR(30) DEFAULT NULL,
    Details LONGTEXT DEFAULT NULL,
    UserID INT NOT NULL,
    UserName VARCHAR(255) DEFAULT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (RevisionAuditID),
    KEY idx_revision_audit_revision (RevisionID, CreatedAt),
    CONSTRAINT fk_revision_audit_definition
        FOREIGN KEY (RevisionID) REFERENCES testparameter_revisions (RevisionID)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS test_result_parent_correction_audit (
    CorrectionAuditID BIGINT NOT NULL AUTO_INCREMENT,
    ParentResultsID INT(11) NOT NULL,
    ResultType VARCHAR(40) NOT NULL,
    OldValue VARCHAR(255) DEFAULT NULL,
    NewValue VARCHAR(255) NOT NULL,
    Reason TEXT NOT NULL,
    UserID INT(11) NOT NULL,
    UserName VARCHAR(255) DEFAULT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (CorrectionAuditID),
    KEY idx_parent_correction_results (ParentResultsID),
    KEY idx_parent_correction_created (CreatedAt),
    CONSTRAINT fk_parent_correction_result
        FOREIGN KEY (ParentResultsID) REFERENCES test_results(resultsID)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS test_result_component_audit (
    ComponentAuditID BIGINT NOT NULL AUTO_INCREMENT,
    ComponentResultID INT NOT NULL,
    ParentResultsID INT NOT NULL,
    ActionType VARCHAR(40) NOT NULL,
    ResultType VARCHAR(40) DEFAULT NULL,
    OldValue TEXT DEFAULT NULL,
    NewValue TEXT DEFAULT NULL,
    Reason TEXT DEFAULT NULL,
    UserID INT NOT NULL,
    UserName VARCHAR(255) DEFAULT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ComponentAuditID),
    KEY idx_component_audit_result (ComponentResultID, CreatedAt),
    KEY idx_component_audit_parent (ParentResultsID),
    CONSTRAINT fk_component_audit_result
        FOREIGN KEY (ComponentResultID) REFERENCES test_result_component_results (ComponentResultID)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_component_audit_parent
        FOREIGN KEY (ParentResultsID) REFERENCES test_results (resultsID)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
