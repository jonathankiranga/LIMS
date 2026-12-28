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
$parentCorrectionTable = $conn->query("SHOW TABLES LIKE 'test_result_parent_correction_audit'");
if ($componentAuditTable && $componentAuditTable->num_rows > 0
    && $componentResultTable && $componentResultTable->num_rows > 0
    && $revisionTable && $revisionTable->num_rows > 0
    && $parentCorrectionTable && $parentCorrectionTable->num_rows > 0) {
    $auditSourceSql = "(
        SELECT AuditID, CreatedAt, UserID, UserName, SampleID, ParameterName,
               ResultType, ResultValue, ActionType, resultsID
        FROM test_result_audit_trail
        UNION ALL
        SELECT CONCAT('C-', ca.ComponentAuditID) AS AuditID,
               ca.CreatedAt, ca.UserID, ca.UserName, tr.SampleID,
               CONCAT(COALESCE(rev.ParameterName, 'Test'), ' / ', cr.ComponentName) AS ParameterName,
               ca.ResultType,
               CASE
                   WHEN ca.NewValue IS NOT NULL AND ca.NewValue <> '' THEN ca.NewValue
                   WHEN ca.OldValue IS NOT NULL AND ca.OldValue <> '' THEN ca.OldValue
                   ELSE COALESCE(ca.Reason, '')
               END AS ResultValue,
               ca.ActionType, ca.ParentResultsID AS resultsID
        FROM test_result_component_audit ca
        INNER JOIN test_result_component_results cr ON cr.ComponentResultID = ca.ComponentResultID
        INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
        INNER JOIN test_results tr ON tr.resultsID = ca.ParentResultsID
        UNION ALL
        SELECT CONCAT('P-', pa.CorrectionAuditID) AS AuditID,
               pa.CreatedAt, pa.UserID, pa.UserName, tr.SampleID,
               COALESCE(rev.ParameterName, tp.ParameterName, 'Test') AS ParameterName,
               pa.ResultType,
               CONCAT('Old: ', COALESCE(pa.OldValue, ''), ' | New: ', pa.NewValue, ' | Reason: ', pa.Reason) AS ResultValue,
               'CORRECTED' AS ActionType, pa.ParentResultsID AS resultsID
        FROM test_result_parent_correction_audit pa
        INNER JOIN test_results tr ON tr.resultsID = pa.ParentResultsID
        LEFT JOIN testparameters tp
          ON tp.ParameterID = tr.ParameterID AND tp.StandardID = tr.StandardID
        LEFT JOIN testparameter_revisions rev
          ON rev.RevisionID = (
              SELECT cr.RevisionID
              FROM test_result_component_results cr
              WHERE cr.ParentResultsID = pa.ParentResultsID
              LIMIT 1
          )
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