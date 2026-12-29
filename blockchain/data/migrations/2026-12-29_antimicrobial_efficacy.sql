-- Antimicrobial efficacy testing: configurable schedules, study snapshots, observations and reporting.
-- Additive migration only. Review and back up the target database before execution.
-- This migration does not alter existing sample, result, quotation, ERP or COA tables.

CREATE TABLE IF NOT EXISTS efficacy_methods (
    MethodID INT NOT NULL AUTO_INCREMENT,
    MethodCode VARCHAR(80) NOT NULL,
    MethodName VARCHAR(255) NOT NULL,
    StandardReference VARCHAR(255) DEFAULT NULL,
    RevisionNo INT NOT NULL DEFAULT 1,
    MethodStatus ENUM('draft','under_review','approved','retired') NOT NULL DEFAULT 'draft',
    MethodNotes TEXT DEFAULT NULL,
    CreatedBy INT NOT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    SubmittedBy INT DEFAULT NULL,
    SubmittedAt DATETIME DEFAULT NULL,
    ApprovedBy INT DEFAULT NULL,
    ApprovedAt DATETIME DEFAULT NULL,
    EffectiveFrom DATE DEFAULT NULL,
    EffectiveTo DATE DEFAULT NULL,
    PRIMARY KEY (MethodID),
    UNIQUE KEY uq_efficacy_method_revision (MethodCode, RevisionNo),
    KEY idx_efficacy_method_status (MethodStatus, MethodCode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_method_organisms (
    MethodOrganismID INT NOT NULL AUTO_INCREMENT,
    MethodID INT NOT NULL,
    OrganismCode VARCHAR(80) NOT NULL,
    OrganismName VARCHAR(255) NOT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    RequiredReplicates INT NOT NULL DEFAULT 1,
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (MethodOrganismID),
    UNIQUE KEY uq_efficacy_method_organism (MethodID, OrganismCode),
    CONSTRAINT fk_efficacy_organism_method FOREIGN KEY (MethodID)
        REFERENCES efficacy_methods (MethodID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_method_parameters (
    MethodParameterID INT NOT NULL AUTO_INCREMENT,
    MethodID INT NOT NULL,
    ParameterCode VARCHAR(80) NOT NULL,
    ParameterName VARCHAR(255) NOT NULL,
    ValueType ENUM('numeric','text') NOT NULL DEFAULT 'numeric',
    UnitOfMeasure VARCHAR(50) DEFAULT NULL,
    IsMandatory TINYINT(1) NOT NULL DEFAULT 1,
    DayOffset INT DEFAULT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (MethodParameterID),
    UNIQUE KEY uq_efficacy_method_parameter (MethodID, ParameterCode),
    CONSTRAINT fk_efficacy_parameter_method FOREIGN KEY (MethodID)
        REFERENCES efficacy_methods (MethodID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_acceptance_criteria (
    CriterionID INT NOT NULL AUTO_INCREMENT,
    MethodID INT NOT NULL,
    MethodOrganismID INT DEFAULT NULL,
    DayOffset INT DEFAULT NULL,
    MinimumLogReduction DECIMAL(18,6) DEFAULT NULL,
    MaximumLogReduction DECIMAL(18,6) DEFAULT NULL,
    ComparisonRule ENUM('minimum','maximum','range','informational') NOT NULL DEFAULT 'minimum',
    CriterionText TEXT DEFAULT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    IsActive TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (CriterionID),
    KEY idx_efficacy_criterion_method (MethodID, MethodOrganismID, DayOffset),
    CONSTRAINT fk_efficacy_criterion_method FOREIGN KEY (MethodID)
        REFERENCES efficacy_methods (MethodID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_criterion_organism FOREIGN KEY (MethodOrganismID)
        REFERENCES efficacy_method_organisms (MethodOrganismID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_schedules (
    ScheduleID INT NOT NULL AUTO_INCREMENT,
    MethodID INT NOT NULL,
    ScheduleCode VARCHAR(80) NOT NULL,
    ScheduleName VARCHAR(255) NOT NULL,
    RevisionNo INT NOT NULL DEFAULT 1,
    ScheduleStatus ENUM('draft','under_review','approved','retired') NOT NULL DEFAULT 'draft',
    ScheduleNotes TEXT DEFAULT NULL,
    CreatedBy INT NOT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    SubmittedBy INT DEFAULT NULL,
    SubmittedAt DATETIME DEFAULT NULL,
    ApprovedBy INT DEFAULT NULL,
    ApprovedAt DATETIME DEFAULT NULL,
    EffectiveFrom DATE DEFAULT NULL,
    EffectiveTo DATE DEFAULT NULL,
    PRIMARY KEY (ScheduleID),
    UNIQUE KEY uq_efficacy_schedule_revision (ScheduleCode, RevisionNo),
    KEY idx_efficacy_schedule_method (MethodID, ScheduleStatus),
    CONSTRAINT fk_efficacy_schedule_method FOREIGN KEY (MethodID)
        REFERENCES efficacy_methods (MethodID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_schedule_points (
    SchedulePointID INT NOT NULL AUTO_INCREMENT,
    ScheduleID INT NOT NULL,
    PointCode VARCHAR(60) NOT NULL,
    PointLabel VARCHAR(80) NOT NULL,
    DayOffset INT NOT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    PRIMARY KEY (SchedulePointID),
    UNIQUE KEY uq_efficacy_schedule_point (ScheduleID, PointCode),
    UNIQUE KEY uq_efficacy_schedule_day (ScheduleID, DayOffset),
    CONSTRAINT fk_efficacy_point_schedule FOREIGN KEY (ScheduleID)
        REFERENCES efficacy_schedules (ScheduleID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_studies (
    StudyID BIGINT NOT NULL AUTO_INCREMENT,
    StudyCode VARCHAR(80) NOT NULL,
    TestID INT NOT NULL,
    SampleID VARCHAR(20) NOT NULL,
    MethodID INT NOT NULL,
    ScheduleID INT NOT NULL,
    MethodRevisionNo INT NOT NULL,
    ScheduleRevisionNo INT NOT NULL,
    MethodCodeSnapshot VARCHAR(80) NOT NULL,
    MethodNameSnapshot VARCHAR(255) NOT NULL,
    StandardReferenceSnapshot VARCHAR(255) DEFAULT NULL,
    ScheduleCodeSnapshot VARCHAR(80) NOT NULL,
    ScheduleNameSnapshot VARCHAR(255) NOT NULL,
    StudyStartDate DATE NOT NULL,
    StudyStatus ENUM('draft','in_progress','under_review','approved','on_hold','cancelled') NOT NULL DEFAULT 'draft',
    StudyNotes TEXT DEFAULT NULL,
    CreatedBy INT NOT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    SubmittedBy INT DEFAULT NULL,
    SubmittedAt DATETIME DEFAULT NULL,
    ApprovedBy INT DEFAULT NULL,
    ApprovedAt DATETIME DEFAULT NULL,
    PRIMARY KEY (StudyID),
    UNIQUE KEY uq_efficacy_study_code (StudyCode),
    KEY idx_efficacy_study_sample (SampleID, TestID),
    KEY idx_efficacy_study_status (StudyStatus, StudyStartDate),
    CONSTRAINT fk_efficacy_study_test FOREIGN KEY (TestID)
        REFERENCES sample_tests (TestID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_study_method FOREIGN KEY (MethodID)
        REFERENCES efficacy_methods (MethodID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_study_schedule FOREIGN KEY (ScheduleID)
        REFERENCES efficacy_schedules (ScheduleID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- These rows are immutable study snapshots. Editing a setup schedule/method later
-- does not change the observation points or organisms already assigned to a study.
CREATE TABLE IF NOT EXISTS efficacy_study_points (
    StudyPointID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    SourceSchedulePointID INT DEFAULT NULL,
    PointCode VARCHAR(60) NOT NULL,
    PointLabel VARCHAR(80) NOT NULL,
    DayOffset INT NOT NULL,
    DueDate DATE NOT NULL,
    PointStatus ENUM('pending','due','overdue','completed','waived') NOT NULL DEFAULT 'pending',
    PRIMARY KEY (StudyPointID),
    UNIQUE KEY uq_efficacy_study_day (StudyID, DayOffset),
    KEY idx_efficacy_study_point_due (DueDate, PointStatus),
    CONSTRAINT fk_efficacy_study_point_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_study_point_source FOREIGN KEY (SourceSchedulePointID)
        REFERENCES efficacy_schedule_points (SchedulePointID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_study_organisms (
    StudyOrganismID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    SourceMethodOrganismID INT DEFAULT NULL,
    OrganismCode VARCHAR(80) NOT NULL,
    OrganismName VARCHAR(255) NOT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    RequiredReplicates INT NOT NULL DEFAULT 1,
    PRIMARY KEY (StudyOrganismID),
    UNIQUE KEY uq_efficacy_study_organism (StudyID, OrganismCode),
    CONSTRAINT fk_efficacy_study_organism_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_study_organism_source FOREIGN KEY (SourceMethodOrganismID)
        REFERENCES efficacy_method_organisms (MethodOrganismID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_study_parameters (
    StudyParameterID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    SourceMethodParameterID INT DEFAULT NULL,
    ParameterCode VARCHAR(80) NOT NULL,
    ParameterName VARCHAR(255) NOT NULL,
    ValueType ENUM('numeric','text') NOT NULL DEFAULT 'numeric',
    UnitOfMeasure VARCHAR(50) DEFAULT NULL,
    IsMandatory TINYINT(1) NOT NULL DEFAULT 1,
    DayOffset INT DEFAULT NULL,
    DisplayOrder INT NOT NULL DEFAULT 0,
    PRIMARY KEY (StudyParameterID),
    UNIQUE KEY uq_efficacy_study_parameter (StudyID, ParameterCode),
    CONSTRAINT fk_efficacy_study_parameter_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_study_parameter_source FOREIGN KEY (SourceMethodParameterID)
        REFERENCES efficacy_method_parameters (MethodParameterID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_observations (
    ObservationID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    StudyPointID BIGINT NOT NULL,
    StudyOrganismID BIGINT NOT NULL,
    ReplicateNo INT NOT NULL DEFAULT 1,
    ObservedAt DATETIME DEFAULT NULL,
    CountValue DECIMAL(24,8) DEFAULT NULL,
    CountQualifier ENUM('exact','below_detection','not_detected','too_numerous','not_applicable') NOT NULL DEFAULT 'exact',
    DetectionLimit DECIMAL(24,8) DEFAULT NULL,
    CountUnit VARCHAR(50) DEFAULT NULL,
    CalculatedLogReduction DECIMAL(18,6) DEFAULT NULL,
    CalculationStatus VARCHAR(80) DEFAULT NULL,
    ObservationNotes TEXT DEFAULT NULL,
    ObservationStatus ENUM('draft','submitted','reviewed','approved','rejected') NOT NULL DEFAULT 'draft',
    EnteredBy INT NOT NULL,
    EnteredAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ReviewedBy INT DEFAULT NULL,
    ReviewedAt DATETIME DEFAULT NULL,
    ApprovedBy INT DEFAULT NULL,
    ApprovedAt DATETIME DEFAULT NULL,
    PRIMARY KEY (ObservationID),
    UNIQUE KEY uq_efficacy_observation_replicate (StudyPointID, StudyOrganismID, ReplicateNo),
    KEY idx_efficacy_observation_study (StudyID, ObservationStatus),
    CONSTRAINT fk_efficacy_observation_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_observation_point FOREIGN KEY (StudyPointID)
        REFERENCES efficacy_study_points (StudyPointID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_observation_organism FOREIGN KEY (StudyOrganismID)
        REFERENCES efficacy_study_organisms (StudyOrganismID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_observation_values (
    ObservationValueID BIGINT NOT NULL AUTO_INCREMENT,
    ObservationID BIGINT NOT NULL,
    StudyParameterID BIGINT NOT NULL,
    NumericValue DECIMAL(24,8) DEFAULT NULL,
    TextValue TEXT DEFAULT NULL,
    UnitOfMeasure VARCHAR(50) DEFAULT NULL,
    PRIMARY KEY (ObservationValueID),
    UNIQUE KEY uq_efficacy_observation_parameter (ObservationID, StudyParameterID),
    CONSTRAINT fk_efficacy_value_observation FOREIGN KEY (ObservationID)
        REFERENCES efficacy_observations (ObservationID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_value_parameter FOREIGN KEY (StudyParameterID)
        REFERENCES efficacy_study_parameters (StudyParameterID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_acceptance_criteria_snapshots (
    CriterionSnapshotID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    StudyOrganismID BIGINT DEFAULT NULL,
    DayOffset INT DEFAULT NULL,
    MinimumLogReduction DECIMAL(18,6) DEFAULT NULL,
    MaximumLogReduction DECIMAL(18,6) DEFAULT NULL,
    ComparisonRule ENUM('minimum','maximum','range','informational') NOT NULL DEFAULT 'minimum',
    CriterionText TEXT DEFAULT NULL,
    PRIMARY KEY (CriterionSnapshotID),
    KEY idx_efficacy_criteria_snapshot (StudyID, StudyOrganismID, DayOffset),
    CONSTRAINT fk_efficacy_criteria_snapshot_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_criteria_snapshot_organism FOREIGN KEY (StudyOrganismID)
        REFERENCES efficacy_study_organisms (StudyOrganismID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_study_audit (
    AuditID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    EntityType VARCHAR(40) NOT NULL,
    EntityID BIGINT DEFAULT NULL,
    ActionType VARCHAR(40) NOT NULL,
    OldValue LONGTEXT DEFAULT NULL,
    NewValue LONGTEXT DEFAULT NULL,
    Reason TEXT DEFAULT NULL,
    UserID INT NOT NULL,
    UserName VARCHAR(255) DEFAULT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (AuditID),
    KEY idx_efficacy_audit_study (StudyID, CreatedAt),
    CONSTRAINT fk_efficacy_audit_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_study_amendments (
    AmendmentID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    OldScheduleID INT NOT NULL,
    NewScheduleID INT NOT NULL,
    OldScheduleRevisionNo INT NOT NULL,
    NewScheduleRevisionNo INT NOT NULL,
    Reason TEXT NOT NULL,
    OldScheduleSnapshot LONGTEXT NOT NULL,
    NewScheduleSnapshot LONGTEXT NOT NULL,
    AffectedObservations LONGTEXT DEFAULT NULL,
    AmendmentStatus ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    ProposedBy INT NOT NULL,
    ProposedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ReviewedBy INT DEFAULT NULL,
    ReviewedAt DATETIME DEFAULT NULL,
    ReviewReason TEXT DEFAULT NULL,
    PRIMARY KEY (AmendmentID),
    KEY idx_efficacy_amendment_study (StudyID, AmendmentStatus, ProposedAt),
    CONSTRAINT fk_efficacy_amendment_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_amendment_old_schedule FOREIGN KEY (OldScheduleID)
        REFERENCES efficacy_schedules (ScheduleID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_amendment_new_schedule FOREIGN KEY (NewScheduleID)
        REFERENCES efficacy_schedules (ScheduleID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_configuration_audit (
    ConfigAuditID BIGINT NOT NULL AUTO_INCREMENT,
    EntityType VARCHAR(40) NOT NULL,
    EntityID BIGINT NOT NULL,
    ActionType VARCHAR(40) NOT NULL,
    OldStatus VARCHAR(30) DEFAULT NULL,
    NewStatus VARCHAR(30) DEFAULT NULL,
    Details LONGTEXT DEFAULT NULL,
    UserID INT NOT NULL,
    UserName VARCHAR(255) DEFAULT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ConfigAuditID),
    KEY idx_efficacy_config_audit_entity (EntityType, EntityID, CreatedAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS efficacy_report_email_log (
    EmailLogID BIGINT NOT NULL AUTO_INCREMENT,
    StudyID BIGINT NOT NULL,
    ReportScope ENUM('study','observation') NOT NULL DEFAULT 'study',
    StudyPointID BIGINT DEFAULT NULL,
    RecipientEmail VARCHAR(255) NOT NULL,
    CcEmail VARCHAR(255) DEFAULT NULL,
    Subject VARCHAR(255) NOT NULL,
    DeliveryStatus ENUM('success','failure') NOT NULL,
    DeliveryMessage TEXT DEFAULT NULL,
    SentBy INT NOT NULL,
    SentAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (EmailLogID),
    KEY idx_efficacy_email_study (StudyID, SentAt),
    CONSTRAINT fk_efficacy_email_study FOREIGN KEY (StudyID)
        REFERENCES efficacy_studies (StudyID) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_efficacy_email_point FOREIGN KEY (StudyPointID)
        REFERENCES efficacy_study_points (StudyPointID) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add Efficacy Testing under the existing Sample Management/Laboratory menu.
-- Analyst access follows existing chemical/microbiology result-entry permissions.
-- Setup access follows existing test-standard/parameter maintenance permissions.
SET @lims_lab_parent := (
    SELECT id FROM menu_items
    WHERE parent_id IS NULL AND title IN ('Laboratory', 'Sample Management')
    ORDER BY CASE WHEN title = 'Laboratory' THEN 0 ELSE 1 END, id
    LIMIT 1
);

SET @lims_eff_parent := (
    SELECT id FROM menu_items
    WHERE title = 'Efficacy Testing' AND parent_id = @lims_lab_parent
    LIMIT 1
);

INSERT INTO menu_items (title, icon, url, parent_id, security_id)
SELECT 'Efficacy Testing', 'fas fa-vials', NULL, @lims_lab_parent, 0
WHERE @lims_lab_parent IS NOT NULL AND @lims_eff_parent IS NULL;

SET @lims_eff_parent := (
    SELECT id FROM menu_items WHERE title = 'Efficacy Testing' AND parent_id = @lims_lab_parent LIMIT 1
);

INSERT INTO menu_items (title, icon, url, parent_id, security_id)
SELECT menu_def.title, menu_def.icon, menu_def.url, @lims_eff_parent, 0
FROM (
    SELECT 'Efficacy Studies' AS title, 'fas fa-flask' AS icon, 'efficacy_studies.php' AS url
    UNION ALL SELECT 'Observation Entry', 'fas fa-clipboard-list', 'efficacy_observation_entry.php'
    UNION ALL SELECT 'Pending Observations', 'fas fa-calendar-check', 'efficacy_pending_observations.php'
    UNION ALL SELECT 'Efficacy Review', 'fas fa-user-check', 'efficacy_review.php'
    UNION ALL SELECT 'Efficacy Reports', 'fas fa-chart-line', 'efficacy_reports.php'
) AS menu_def
WHERE @lims_eff_parent IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM menu_items existing
      WHERE existing.parent_id = @lims_eff_parent AND existing.url = menu_def.url
  );

-- Give each role that can access existing lab result entry access to efficacy work menus.
INSERT INTO role_security (role_id, security_id)
SELECT DISTINCT rs.role_id, mi.id
FROM role_security rs
INNER JOIN menu_items existing ON existing.id = rs.security_id
INNER JOIN menu_items mi ON (mi.id = @lims_eff_parent OR mi.parent_id = @lims_eff_parent)
WHERE existing.url IN ('labresults_chemical.php','labresults_biological.php')
  AND COALESCE(mi.url, '') <> 'efficacy_review.php'
  AND NOT EXISTS (
      SELECT 1 FROM role_security already
      WHERE already.role_id = rs.role_id AND already.security_id = mi.id
  );

-- Efficacy review access follows the existing final/departmental result-review permissions.
INSERT INTO role_security (role_id, security_id)
SELECT DISTINCT rs.role_id, mi.id
FROM role_security rs
INNER JOIN menu_items existing ON existing.id = rs.security_id
INNER JOIN menu_items mi ON (mi.id = @lims_eff_parent OR mi.url IN ('efficacy_review.php','efficacy_reports.php'))
WHERE existing.url IN ('reviewtestresults.php','approvetestresultschemical.php','approvetestresultsbio.php')
  AND NOT EXISTS (
      SELECT 1 FROM role_security already
      WHERE already.role_id = rs.role_id AND already.security_id = mi.id
  );

-- Configuration menus remain separate from analyst work menus.
INSERT INTO menu_items (title, icon, url, parent_id, security_id)
SELECT 'Laboratory Setup', 'fas fa-cogs', NULL, @lims_lab_parent, 0
WHERE @lims_lab_parent IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM menu_items WHERE title = 'Laboratory Setup' AND parent_id = @lims_lab_parent
  );

SET @lims_setup_parent := (
    SELECT id FROM menu_items WHERE title = 'Laboratory Setup' AND parent_id = @lims_lab_parent LIMIT 1
);

INSERT INTO menu_items (title, icon, url, parent_id, security_id)
SELECT menu_def.title, menu_def.icon, menu_def.url, @lims_setup_parent, 0
FROM (
    SELECT 'Efficacy Schedules' AS title, 'fas fa-calendar-alt' AS icon, 'efficacy_schedules.php' AS url
    UNION ALL SELECT 'Efficacy Test Methods', 'fas fa-book-medical', 'efficacy_methods.php'
    UNION ALL SELECT 'Efficacy Parameters', 'fas fa-sliders-h', 'efficacy_parameters.php'
    UNION ALL SELECT 'Acceptance Criteria', 'fas fa-clipboard-check', 'efficacy_acceptance_criteria.php'
) AS menu_def
WHERE @lims_setup_parent IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM menu_items existing WHERE existing.url = menu_def.url);

INSERT INTO role_security (role_id, security_id)
SELECT DISTINCT rs.role_id, mi.id
FROM role_security rs
INNER JOIN menu_items existing ON existing.id = rs.security_id
INNER JOIN menu_items mi ON (mi.id = @lims_setup_parent OR mi.parent_id = @lims_setup_parent)
WHERE existing.url IN ('teststandards.php','parameters.php','Baseparameters.php','parametergroups.php')
  AND NOT EXISTS (
      SELECT 1 FROM role_security already
      WHERE already.role_id = rs.role_id AND already.security_id = mi.id
  )
  AND NOT EXISTS (
      SELECT 1 FROM role_security already
      WHERE already.role_id = rs.role_id AND already.security_id = mi.id
  );
