<?php
require '../db_connection.php';
header('Content-Type: application/json; charset=utf-8');
$page = isset($_POST['page']) ? max(1, (int) $_POST['page']) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;
$search = isset($_POST['search']) ? trim((string) $_POST['search']) : '';
$userFilter = isset($_POST['user']) ? trim((string) $_POST['user']) : '';
$where = array(); $params = array(); $types = '';
if ($userFilter !== '') {
    $where[] = '(UserName LIKE ? OR UserID LIKE ?)';
    $likeUser = '%' . $userFilter . '%';
    $params[] = $likeUser; $params[] = $likeUser; $types .= 'ss';
}
if ($search !== '') {
    $where[] = '(CAST(AuditID AS CHAR) LIKE ? OR CAST(resultsID AS CHAR) LIKE ? OR CAST(SampleID AS CHAR) LIKE ? OR ParameterName LIKE ? OR ResultType LIKE ? OR ResultValue LIKE ? OR ActionType LIKE ? OR UserName LIKE ? OR UserID LIKE ? OR CAST(CreatedAt AS CHAR) LIKE ?)';
    $like = '%' . $search . '%';
    for ($i = 0; $i < 10; $i++) { $params[] = $like; $types .= 's'; }
}
$whereSql = count($where) ? ' WHERE ' . implode(' AND ', $where) : '';

$componentAuditTable = $conn->query("SHOW TABLES LIKE 'test_result_component_audit'");
$componentResultTable = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
$revisionTable = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
$revisionAuditTable = $conn->query("SHOW TABLES LIKE 'testparameter_revision_audit'");
$efficacyAuditTable = $conn->query("SHOW TABLES LIKE 'efficacy_study_audit'");
$efficacyStudyTable = $conn->query("SHOW TABLES LIKE 'efficacy_studies'");
$efficacyConfigAuditTable = $conn->query("SHOW TABLES LIKE 'efficacy_configuration_audit'");
$efficacyMethodTable = $conn->query("SHOW TABLES LIKE 'efficacy_methods'");
$efficacyScheduleTable = $conn->query("SHOW TABLES LIKE 'efficacy_schedules'");
$efficacyCriteriaTable = $conn->query("SHOW TABLES LIKE 'efficacy_acceptance_criteria'");

if ($componentAuditTable && $componentAuditTable->num_rows > 0
    && $componentResultTable && $componentResultTable->num_rows > 0
    && $revisionTable && $revisionTable->num_rows > 0
    && $revisionAuditTable && $revisionAuditTable->num_rows > 0
    && $efficacyAuditTable && $efficacyAuditTable->num_rows > 0
    && $efficacyStudyTable && $efficacyStudyTable->num_rows > 0
    && $efficacyConfigAuditTable && $efficacyConfigAuditTable->num_rows > 0
    && $efficacyMethodTable && $efficacyMethodTable->num_rows > 0
    && $efficacyScheduleTable && $efficacyScheduleTable->num_rows > 0
    && $efficacyCriteriaTable && $efficacyCriteriaTable->num_rows > 0) {
    $auditSourceSql = "(
        SELECT AuditID, CreatedAt, UserID, UserName, SampleID, ParameterName,
               ResultType,
               CASE
                   WHEN OldValue IS NOT NULL OR CorrectionReason IS NOT NULL
                   THEN CONCAT('Old: ', COALESCE(OldValue, ''), ' | New: ', COALESCE(NewValue, ResultValue),
                               ' | Reason: ', COALESCE(CorrectionReason, ''))
                   ELSE ResultValue
               END AS ResultValue,
               ActionType, resultsID
        FROM test_result_audit_trail
        UNION ALL
        SELECT CONCAT('C-', ca.ComponentAuditID) AS AuditID,
               ca.CreatedAt, ca.UserID, ca.UserName, tr.SampleID,
               CONCAT(COALESCE(rev.ParameterName, 'Test'), ' / ', cr.ComponentName) AS ParameterName,
               ca.ResultType,
               CASE
                   WHEN ca.OldValue IS NOT NULL OR ca.Reason IS NOT NULL
                   THEN CONCAT('Old: ', COALESCE(ca.OldValue, ''), ' | New: ', COALESCE(ca.NewValue, ''),
                               ' | Reason: ', COALESCE(ca.Reason, ''))
                   ELSE COALESCE(ca.NewValue, '')
               END AS ResultValue,
               ca.ActionType, ca.ParentResultsID AS resultsID
        FROM test_result_component_audit ca
        INNER JOIN test_result_component_results cr ON cr.ComponentResultID = ca.ComponentResultID
        INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
        INNER JOIN test_results tr ON tr.resultsID = ca.ParentResultsID
        UNION ALL
        SELECT CONCAT('R-', ra.RevisionAuditID) AS AuditID,
               ra.CreatedAt, ra.UserID, COALESCE(ra.UserName, '') AS UserName,
               '' AS SampleID, rev.ParameterName,
               'DEFINITION' AS ResultType,
               CONCAT('Revision ', rev.RevisionNo, ' | ', ra.ActionType,
                      ' | ', COALESCE(ra.Details, ''),
                      ' | Old status: ', COALESCE(ra.OldStatus, ''),
                      ' | New status: ', COALESCE(ra.NewStatus, '')) AS ResultValue,
               ra.ActionType, CONCAT('REV-', rev.RevisionID) AS resultsID
        FROM testparameter_revision_audit ra
        INNER JOIN testparameter_revisions rev ON rev.RevisionID = ra.RevisionID
        UNION ALL
        SELECT CONCAT('E-', ea.AuditID) AS AuditID,
               ea.CreatedAt, ea.UserID, COALESCE(ea.UserName, '') AS UserName,
               es.SampleID,
               CONCAT('Efficacy ', ea.EntityType, ' / ', es.StudyCode) AS ParameterName,
               'EFFICACY' AS ResultType,
               CONCAT(COALESCE(ea.ActionType, ''), ' | Old: ', COALESCE(ea.OldValue, ''),
                      ' | New: ', COALESCE(ea.NewValue, ''),
                      ' | Reason: ', COALESCE(ea.Reason, '')) AS ResultValue,
               ea.ActionType, CONCAT('EFF-', es.StudyID) AS resultsID
        FROM efficacy_study_audit ea
        INNER JOIN efficacy_studies es ON es.StudyID = ea.StudyID
        UNION ALL
        SELECT CONCAT('EC-', ca.ConfigAuditID) AS AuditID,
               ca.CreatedAt, ca.UserID, COALESCE(ca.UserName, '') AS UserName,
               '' AS SampleID,
               CONCAT('Efficacy configuration / ',
                      COALESCE(em.MethodCode, sch.ScheduleCode, CONCAT(ca.EntityType, ' #', ca.EntityID))) AS ParameterName,
               'DEFINITION' AS ResultType,
               CONCAT(ca.ActionType, ' | Old status: ', COALESCE(ca.OldStatus, ''),
                      ' | New status: ', COALESCE(ca.NewStatus, ''),
                      ' | Details: ', COALESCE(ca.Details, '')) AS ResultValue,
               ca.ActionType, CONCAT('EFFCFG-', ca.EntityType, '-', ca.EntityID) AS resultsID
        FROM efficacy_configuration_audit ca
        LEFT JOIN efficacy_methods em ON ca.EntityType = 'METHOD' AND em.MethodID = ca.EntityID
        LEFT JOIN efficacy_schedules sch ON ca.EntityType = 'SCHEDULE' AND sch.ScheduleID = ca.EntityID
        LEFT JOIN efficacy_acceptance_criteria ec ON ca.EntityType = 'CRITERION' AND ec.CriterionID = ca.EntityID
    ) AS audit_records";
} elseif ($efficacyAuditTable && $efficacyAuditTable->num_rows > 0
    && $efficacyStudyTable && $efficacyStudyTable->num_rows > 0
    && $efficacyConfigAuditTable && $efficacyConfigAuditTable->num_rows > 0
    && $efficacyMethodTable && $efficacyMethodTable->num_rows > 0
    && $efficacyScheduleTable && $efficacyScheduleTable->num_rows > 0
    && $efficacyCriteriaTable && $efficacyCriteriaTable->num_rows > 0) {
    // Keep efficacy audit visible even on installations without the optional
    // component-result or parameter-revision audit tables.
    $auditSourceSql = "(
        SELECT AuditID, CreatedAt, UserID, UserName, SampleID, ParameterName,
               ResultType, ResultValue, ActionType, resultsID
        FROM test_result_audit_trail
        UNION ALL
        SELECT CONCAT('E-', ea.AuditID) AS AuditID,
               ea.CreatedAt, ea.UserID, COALESCE(ea.UserName, '') AS UserName,
               es.SampleID,
               CONCAT('Efficacy ', ea.EntityType, ' / ', es.StudyCode) AS ParameterName,
               'EFFICACY' AS ResultType,
               CONCAT(COALESCE(ea.ActionType, ''), ' | Old: ', COALESCE(ea.OldValue, ''),
                      ' | New: ', COALESCE(ea.NewValue, ''),
                      ' | Reason: ', COALESCE(ea.Reason, '')) AS ResultValue,
               ea.ActionType, CONCAT('EFF-', es.StudyID) AS resultsID
        FROM efficacy_study_audit ea
        INNER JOIN efficacy_studies es ON es.StudyID = ea.StudyID
        UNION ALL
        SELECT CONCAT('EC-', ca.ConfigAuditID) AS AuditID,
               ca.CreatedAt, ca.UserID, COALESCE(ca.UserName, '') AS UserName,
               '' AS SampleID,
               CONCAT('Efficacy configuration / ',
                      COALESCE(em.MethodCode, sch.ScheduleCode, CONCAT(ca.EntityType, ' #', ca.EntityID))) AS ParameterName,
               'DEFINITION' AS ResultType,
               CONCAT(ca.ActionType, ' | Old status: ', COALESCE(ca.OldStatus, ''),
                      ' | New status: ', COALESCE(ca.NewStatus, ''),
                      ' | Details: ', COALESCE(ca.Details, '')) AS ResultValue,
               ca.ActionType, CONCAT('EFFCFG-', ca.EntityType, '-', ca.EntityID) AS resultsID
        FROM efficacy_configuration_audit ca
        LEFT JOIN efficacy_methods em ON ca.EntityType = 'METHOD' AND em.MethodID = ca.EntityID
        LEFT JOIN efficacy_schedules sch ON ca.EntityType = 'SCHEDULE' AND sch.ScheduleID = ca.EntityID
        LEFT JOIN efficacy_acceptance_criteria ec ON ca.EntityType = 'CRITERION' AND ec.CriterionID = ca.EntityID
    ) AS audit_records";
} else {
    $auditSourceSql = "test_result_audit_trail";
}

function resultAuditBindParams($stmt, $types, &$values) {
    $bind = array();
    $bind[] = $types;
    foreach ($values as $key => &$value) {
        $bind[] = &$value;
    }
    return call_user_func_array(array($stmt, 'bind_param'), $bind);
}
$countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM ' . $auditSourceSql . $whereSql);
if (!$countStmt) { http_response_code(500); echo json_encode(array('success'=>false,'message'=>'Could not prepare audit count query.')); exit; }
if ($types !== '') resultAuditBindParams($countStmt, $types, $params);
$countStmt->execute();
$countResult = $countStmt->get_result()->fetch_assoc();
$total = (int) ($countResult['total'] ?? 0);
$countStmt->close();
$sql = 'SELECT AuditID, CreatedAt, UserID, UserName, SampleID, ParameterName, ResultType, ResultValue, ActionType, resultsID FROM ' . $auditSourceSql . $whereSql . ' ORDER BY CreatedAt DESC, AuditID DESC LIMIT ? OFFSET ?';
$stmt = $conn->prepare($sql);
if (!$stmt) { http_response_code(500); echo json_encode(array('success'=>false,'message'=>'Could not prepare result audit query.')); exit; }
if ($types !== '') {
    $allParams = $params; $allParams[] = $perPage; $allParams[] = $offset;
    $allTypes = $types . 'ii'; resultAuditBindParams($stmt, $allTypes, $allParams);
} else { $stmt->bind_param('ii', $perPage, $offset); }
if (!$stmt->execute()) { http_response_code(500); echo json_encode(array('success'=>false,'message'=>'Could not read result audit records.')); exit; }
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close(); $conn->close();
echo json_encode(array('success'=>true,'records'=>$rows,'page'=>$page,'perPage'=>$perPage,'total'=>$total,'totalPages'=>max(1,(int)ceil($total/$perPage))));
?>