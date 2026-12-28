<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require '../db_connection.php';

// --- Input ---
$page         = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
$filterColumn = isset($_POST['filterColumn']) ? $_POST['filterColumn'] : '';
$filterValue  = isset($_POST['filterValue']) ? trim($_POST['filterValue']) : '';
$category     = isset($_POST['category']) ? strtolower(trim((string)$_POST['category'])) : '';

$sessionUserID = (int)($_SESSION['UserID'] ?? 0);
$sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
$isSessionAdministrator = ($sessionUserID === 1 || $sessionDepartment === 'admin');
if ($sessionUserID <= 0) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('data' => array(), 'message' => 'Your session has expired. Please sign in again.'));
    exit;
}
if ($category !== 'subcontracted' && !$isSessionAdministrator && $category !== $sessionDepartment) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('data' => array(), 'message' => 'You are not authorized to view this laboratory department.'));
    exit;
}

$limit  = 10;
$offset = ($page - 1) * $limit;
$params = array();
$types  = '';

$componentTablesReady = false;
$componentTableCheck = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
$revisionTableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
$componentTablesReady = $componentTableCheck && $componentTableCheck->num_rows > 0
    && $revisionTableCheck && $revisionTableCheck->num_rows > 0;
$snapshotCategoryExpr = $componentTablesReady
    ? "COALESCE((SELECT rev.Category FROM test_result_component_results cr
                INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                WHERE cr.ParentResultsID = TR.resultsID LIMIT 1), tp.Category)"
    : "tp.Category";
$snapshotParameterNameExpr = $componentTablesReady
    ? "COALESCE((SELECT rev.ParameterName FROM test_result_component_results cr
                INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                WHERE cr.ParentResultsID = TR.resultsID LIMIT 1), tp.ParameterName)"
    : "tp.ParameterName";

/*
 * Subcontracted results use the existing assignment relationship and
 * eligibility rules from getassignedTestParameters2.php. The chemical and
 * biological grid query below remains unchanged in behaviour.
 */
if ($category === 'subcontracted') {
    $sampleID = isset($_POST['sampleID']) ? trim($_POST['sampleID']) : '';
    $userid   = isset($_POST['userid']) ? trim($_POST['userid']) : '';

    if (!$isSessionAdministrator && (int)$userid !== $sessionUserID) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('data' => array(), 'message' => 'You are not authorized to view this subcontracted work.'));
        exit;
    }

    if ($sampleID === '' || $userid === '') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array(
            'data' => array(),
            'pagination' => array('current' => $page, 'total' => 0),
            'message' => 'Select a sample assigned to a subcontractor.'
        ));
        exit;
    }

    $sql = "SELECT
                TR.resultsID,
                TR.TestID,
                TR.HeaderID,
                TR.SampleID,
                tp.StandardID,
                tp.ParameterID,
                tp.ParameterName,
                COALESCE(bp.ResultType, tp.ResultType, 'quantitativeField') AS ResultType,
                tp.UnitOfMeasure,
                tp.Method,
                tp.Limits,
                TR.MRL_Result,
                TR.ResultStatus,
                TR.RangeResult,
                TR.StatusID,
                EXISTS (SELECT 1 FROM test_result_audit_trail at WHERE at.resultsID = TR.resultsID) AS HasAuditTrail
            FROM test_results TR
            JOIN sample_tests ST
                ON ST.TestID = TR.TestID
               AND ST.SampleID = TR.SampleID
            JOIN test_assignments ta
                ON ta.resultsID = TR.resultsID
            JOIN testparameters tp
                ON TR.ParameterID = tp.ParameterID
               AND TR.StandardID = tp.StandardID
            LEFT JOIN baseparameters bp
                ON tp.BaseID = bp.ParameterID
            WHERE ST.SampleID = ?
              AND ta.subcontractor = ?
              AND tp.AccreditationStatus = 'contracted'
              AND TR.MRL_Result IS NULL
              AND TR.ResultStatus IS NULL
              AND TR.RangeResult IS NULL";

    $params = array($sampleID, $userid);
    $types = 'ss';
} else {
    $sql = "SELECT
                TR.resultsID,
                TR.TestID,
                TR.HeaderID,
                TR.SampleID,
                tp.StandardID,
                tp.ParameterID,
                tp.ParameterName,
                COALESCE(bp.ResultType, tp.ResultType, 'quantitativeField') AS ResultType,
                tp.UnitOfMeasure,
                tp.Method,
                tp.Limits,
                TR.MRL_Result,
                TR.ResultStatus,
                TR.RangeResult,
                TR.StatusID,
                EXISTS (SELECT 1 FROM test_result_audit_trail at WHERE at.resultsID = TR.resultsID) AS HasAuditTrail
            FROM test_results TR
            JOIN testparameters tp
                ON TR.ParameterID = tp.ParameterID
               AND TR.StandardID = tp.StandardID
            JOIN teststandards ts
                ON TR.StandardID = ts.StandardID
            LEFT JOIN baseparameters bp
                ON tp.BaseID = bp.ParameterID
            WHERE TR.StatusID = 1
              AND $snapshotCategoryExpr = ?";

    $params = array($category);
    $types = 's';
}

// Honour existing result-level assignments without forcing a new assignment
// workflow: unassigned work remains visible to the department; explicitly
// assigned work is visible only to its assigned analyst.
if ($category !== 'subcontracted' && !$isSessionAdministrator) {
    $sql .= " AND (
        NOT EXISTS (SELECT 1 FROM test_assignments ta_any WHERE ta_any.resultsID = TR.resultsID)
        OR EXISTS (
            SELECT 1 FROM test_assignments ta_user
            WHERE ta_user.resultsID = TR.resultsID
              AND ta_user.user_id = ?
        )
    )";
    $params[] = $sessionUserID;
    $types .= 'i';
}

// --- Filtering ---
if ($filterColumn && $filterValue !== '') {
    switch ($filterColumn) {
        case 'SampleID':
            $sql .= " AND TR.SampleID LIKE ?";
            $params[] = '%' . $filterValue . '%';
            $types .= 's';
            break;

        case 'ParameterName':
            $sql .= " AND $snapshotParameterNameExpr LIKE ?";
            $params[] = '%' . $filterValue . '%';
            $types .= 's';
            break;
    }
}

// Count unique result rows, including protection against duplicate assignment joins.
$countSql = "SELECT COUNT(*) FROM (" . $sql . " GROUP BY TR.resultsID) AS total";
$stmt = $conn->prepare($countSql);
if (!$stmt) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode(array('data' => array(), 'message' => 'Unable to prepare result count.'));
    exit;
}

$countTypes = $types;
$countParams = $params;
$stmt->bind_param($countTypes, ...$countParams);
$stmt->execute();
$stmt->bind_result($totalRows);
$stmt->fetch();
$stmt->close();

$totalPages = (int) ceil($totalRows / $limit);

// --- Final query with pagination ---
$sql .= " GROUP BY TR.resultsID ORDER BY TR.SampleID DESC, $snapshotParameterNameExpr ASC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode(array('data' => array(), 'message' => 'Unable to prepare result query.'));
    exit;
}

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$data = array();
while ($row = $result->fetch_assoc()) {
    $data[] = array(
        'SampleID' => $row['SampleID'],
        'ParameterName' => $row['ParameterName'],
        'TestID' => $row['TestID'],
        'ParameterID' => $row['ParameterID'],
        'StandardID' => $row['StandardID'],
        'resultsID' => $row['resultsID'],
        'ResultType' => $row['ResultType'],
        'UnitOfMeasure' => $row['UnitOfMeasure'],
        'Method' => $row['Method'] ?? '',
        'Limits' => $row['Limits'],
        'MRL_Result' => $row['MRL_Result'],
        'ResultStatus' => $row['ResultStatus'],
        'RangeResult' => $row['RangeResult'],
        'StatusID' => $row['StatusID'],
        'HasAuditTrail' => (bool)$row['HasAuditTrail']
    );
}
$stmt->close();

// Attach approved component execution rows to each parent result. The table
// check keeps the existing standalone grid operational before the additive
// sub-parameter migration is installed.
$componentTable = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
if ($componentTable && $componentTable->num_rows > 0 && $revisionTableCheck && $revisionTableCheck->num_rows > 0 && count($data) > 0) {
    $parentIDs = array_values(array_unique(array_map(function($row) {
        return (int)$row['resultsID'];
    }, $data)));
    $placeholders = implode(',', array_fill(0, count($parentIDs), '?'));
    $componentSql = "SELECT cr.*, rev.ParentResultMode, rev.ParentCalculationExpression,
                            rev.ParameterName AS RevisionParameterName, rev.Category AS RevisionCategory,
                            rev.ParentResultType, rev.ParentUnitOfMeasure, rev.ParentMethod, rev.ParentLimits,
                            rev.ParentMRL, rev.ParentMRLUnit, rev.ParentMinLimit, rev.ParentMaxLimit
                     FROM test_result_component_results cr
                     INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                     WHERE cr.ParentResultsID IN ($placeholders)
                     ORDER BY cr.ParentResultsID, cr.RevisionID, cr.ComponentRevisionID";
    $componentStmt = $conn->prepare($componentSql);
    if (!$componentStmt) {
        http_response_code(500);
        echo json_encode(array('data' => array(), 'message' => 'Unable to prepare component result lookup.'));
        exit;
    }
    $componentTypes = str_repeat('i', count($parentIDs));
    $componentBind = array($componentTypes);
    foreach ($parentIDs as $index => $parentID) {
        $componentBind[] = &$parentIDs[$index];
    }
    call_user_func_array(array($componentStmt, 'bind_param'), $componentBind);
    if (!$componentStmt->execute()) {
        http_response_code(500);
        echo json_encode(array('data' => array(), 'message' => 'Unable to load component results.'));
        exit;
    }
    $componentResult = $componentStmt->get_result();
    $componentsByParent = array();
    while ($component = $componentResult->fetch_assoc()) {
        $parentID = (int)$component['ParentResultsID'];
        if (!isset($componentsByParent[$parentID])) {
            $componentsByParent[$parentID] = array();
        }
        $componentsByParent[$parentID][] = $component;
    }
    $componentStmt->close();

    foreach ($data as &$row) {
        $parentID = (int)$row['resultsID'];
        $row['components'] = $componentsByParent[$parentID] ?? array();
        if (!empty($row['components'])) {
            $revision = $row['components'][0];
            $row['ParentResultMode'] = $revision['ParentResultMode'];
            $row['ParentCalculationExpression'] = $revision['ParentCalculationExpression'];
            $row['ParameterName'] = $revision['RevisionParameterName'];
            $row['ResultType'] = $revision['ParentResultType'];
            $row['Category'] = $revision['RevisionCategory'] ?? ($row['Category'] ?? '');
            if ($row['ParentResultMode'] !== 'grouping') {
                $row['UnitOfMeasure'] = $revision['ParentUnitOfMeasure'];
                $row['Method'] = $revision['ParentMethod'] ?? ($row['Method'] ?? '');
                $row['Limits'] = $revision['ParentLimits'];
                $row['MRL'] = $revision['ParentMRL'] ?? null;
                $row['MRLUnit'] = $revision['ParentMRLUnit'] ?? null;
                $row['MinLimit'] = $revision['ParentMinLimit'] ?? null;
                $row['MaxLimit'] = $revision['ParentMaxLimit'] ?? null;
            }
        }
    }
    unset($row);
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(array(
    'data' => $data,
    'pagination' => array(
        'current' => $page,
        'total' => $totalPages
    )
));
?>