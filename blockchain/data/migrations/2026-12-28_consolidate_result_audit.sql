-- Consolidate parent-result correction history into test_result_audit_trail.
-- Run after the existing result-audit and Subparameters schema migrations.
-- Existing correction records are copied before the redundant table is removed.

ALTER TABLE test_result_audit_trail
    MODIFY COLUMN ActionType VARCHAR(40) NOT NULL,
    ADD COLUMN OldValue TEXT DEFAULT NULL AFTER ActionType,
    ADD COLUMN NewValue TEXT DEFAULT NULL AFTER OldValue,
    ADD COLUMN CorrectionReason TEXT DEFAULT NULL AFTER NewValue;

DROP PROCEDURE IF EXISTS migrate_parent_correction_audit;
DELIMITER //
CREATE PROCEDURE migrate_parent_correction_audit()
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = 'test_result_parent_correction_audit'
    ) THEN
        INSERT INTO test_result_audit_trail
            (resultsID, SampleID, ParameterName, ResultType, ResultValue, ActionType,
             OldValue, NewValue, CorrectionReason, UserID, UserName, CreatedAt)
        SELECT
            CAST(pa.ParentResultsID AS CHAR),
            CAST(tr.SampleID AS CHAR),
            COALESCE(tp.ParameterName, 'Test'),
            pa.ResultType,
            pa.NewValue,
            'CORRECTED',
            pa.OldValue,
            pa.NewValue,
            pa.Reason,
            CAST(pa.UserID AS CHAR),
            COALESCE(pa.UserName, ''),
            pa.CreatedAt
        FROM test_result_parent_correction_audit pa
        INNER JOIN test_results tr ON tr.resultsID = pa.ParentResultsID
        LEFT JOIN testparameters tp
          ON tp.ParameterID = tr.ParameterID AND tp.StandardID = tr.StandardID;

        DROP TABLE test_result_parent_correction_audit;
    END IF;
END//
DELIMITER ;
CALL migrate_parent_correction_audit();
DROP PROCEDURE migrate_parent_correction_audit;
