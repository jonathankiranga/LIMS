<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require '../db_connection.php';

$statusID = isset($_GET['statusID']) ? (int)$_GET['statusID'] : 0;
$department = strtolower(trim($_GET['department'] ?? ''));
$groupBySample = isset($_GET['groupBySample']) && (int)$_GET['groupBySample'] === 1;
$wholeSample = isset($_GET['wholeSample']) && (int)$_GET['wholeSample'] === 1;

$sessionUserID = (int)($_SESSION['UserID'] ?? 0);
$sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
$isSessionAdministrator = ($sessionUserID === 1 || $sessionDepartment === 'admin');
if ($sessionUserID <= 0) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Your session has expired. Please sign in again.']);
    exit;
}
if ($wholeSample && !$isSessionAdministrator) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Administrator authorization is required for whole-sample review.']);
    exit;
}
if (!$wholeSample && !$isSessionAdministrator && $department !== $sessionDepartment) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'You are not authorized to view this laboratory department.']);
    exit;
}

$allowedDepartments = ['microbiological', 'chemical'];
$componentTableCheck = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
$revisionTableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
$componentTablesReady = $componentTableCheck && $componentTableCheck->num_rows > 0
    && $revisionTableCheck && $revisionTableCheck->num_rows > 0;
$departmentExpr = $componentTablesReady
    ? "COALESCE((SELECT rev.Category FROM test_result_component_results cr
                INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                WHERE cr.ParentResultsID = tr.resultsID LIMIT 1), tp.Category)"
    : "tp.Category";
if (!$wholeSample && !in_array($department, $allowedDepartments, true)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid department supplied by the calling program.']);
    exit;
}

$sql = "
    SELECT
        sp.*,
        tr.*,
        tp.*,
        ts.*,
        COALESCE(bp.ResultType, tp.ResultType, 'quantitativeField') AS ResultType,
        $departmentExpr AS ParamCategory
    FROM test_results tr
    JOIN sample_header sp ON tr.HeaderID = sp.HeaderID
    LEFT JOIN testparameters tp
      ON tp.StandardID = tr.StandardID
     AND tp.ParameterID = COALESCE(
          (
              SELECT exact_tp.ParameterID
              FROM testparameters exact_tp
              WHERE exact_tp.ParameterID = tr.ParameterID
                AND exact_tp.StandardID = tr.StandardID
              LIMIT 1
          ),
          (
              SELECT MIN(base_tp.ParameterID)
              FROM testparameters base_tp
              WHERE base_tp.BaseID = tr.ParameterID
                AND base_tp.StandardID = tr.StandardID
                AND (
                    SELECT COUNT(DISTINCT category_check.Category)
                    FROM testparameters category_check
                    WHERE category_check.BaseID = tr.ParameterID
                      AND category_check.StandardID = tr.StandardID
                ) = 1
          )
     )
    LEFT JOIN teststandards ts ON ts.StandardID = tr.StandardID
    LEFT JOIN baseparameters bp ON tp.BaseID = bp.ParameterID
    WHERE tr.StatusID = ?
";

$params = [$statusID];
$types = 'i';

if (!$wholeSample) {
    $sql .= " AND $departmentExpr = ?";
    $params[] = $department;
    $types .= 's';
}

$sql .= " ORDER BY tr.HeaderID, tr.resultsID";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Query prepare failed: ' . $conn->error]);
    exit;
}

$bindParams = [$types];
foreach ($params as $paramKey => $paramValue) {
    $bindParams[] = &$params[$paramKey];
}
call_user_func_array([$stmt, 'bind_param'], $bindParams);

if (!$stmt->execute()) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Query execute failed: ' . $stmt->error]);
    exit;
}

$result = $stmt->get_result();
$groups = [];

while ($row = $result->fetch_assoc()) {
    if (!$groupBySample) {
        $groups[] = $row;
        continue;
    }

    /*
     * Group by both HeaderID and SampleID. A single registration header can
     * contain multiple samples, and their approval decisions must remain
     * independent.
     */
    $key = (string)$row['HeaderID'] . '|' . (string)$row['SampleID'];

    if (!isset($groups[$key])) {
        $groups[$key] = [
            'HeaderID' => $row['HeaderID'],
            'SampleID' => $row['SampleID'],
            'DocumentNo' => $row['DocumentNo'] ?? '',
            'Date' => $row['Date'] ?? '',
            'tests' => []
        ];
    }

    $groups[$key]['tests'][] = $row;
}

if ($groupBySample) {
    $groups = array_values($groups);
}

// Attach component observations to their parent result for departmental and
// final reviewers. Existing standalone results simply have an empty component list.
$parentIDs = array();
if ($groupBySample) {
    foreach ($groups as $sampleGroup) {
        foreach (($sampleGroup['tests'] ?? array()) as $testRow) {
            $parentIDs[] = (int)$testRow['resultsID'];
        }
    }
} else {
    foreach ($groups as $testRow) $parentIDs[] = (int)$testRow['resultsID'];
}
$parentIDs = array_values(array_unique(array_filter($parentIDs)));

$componentTable = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
$componentsByParent = array();
if ($componentTable && $componentTable->num_rows > 0 && $revisionTableCheck && $revisionTableCheck->num_rows > 0 && count($parentIDs) > 0) {
    $placeholders = implode(',', array_fill(0, count($parentIDs), '?'));
    $componentSql = "SELECT cr.ComponentResultID, cr.ParentResultsID, cr.ComponentCode,
                            cr.ComponentName, cr.ResultType, cr.UnitOfMeasure, cr.Limits,
                            cr.MRL_Result, cr.ResultStatus, cr.RangeResult, cr.StatusID,
                            cr.IsMandatory, cr.IsReportable, cr.Method, cr.MRL, cr.MRLUnit, cr.MinLimit, cr.MaxLimit,
                            rev.ParentResultMode, rev.ParameterName AS RevisionParameterName,
                            rev.Category AS RevisionCategory, rev.ParentResultType,
                            rev.ParentUnitOfMeasure, rev.ParentMethod, rev.ParentLimits,
                            rev.ParentMRL, rev.ParentMRLUnit, rev.ParentMinLimit, rev.ParentMaxLimit
                     FROM test_result_component_results cr
                     INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                     WHERE cr.ParentResultsID IN ($placeholders)
                     ORDER BY cr.ParentResultsID, cr.ComponentRevisionID";
    $componentStmt = $conn->prepare($componentSql);
    if (!$componentStmt) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to prepare component review lookup.']);
        exit;
    }
    $types = str_repeat('i', count($parentIDs));
    $bind = array($types);
    foreach ($parentIDs as $index => $id) $bind[] = &$parentIDs[$index];
    call_user_func_array(array($componentStmt, 'bind_param'), $bind);
    if (!$componentStmt->execute()) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to load component review results.']);
        exit;
    }
    $componentResult = $componentStmt->get_result();
    while ($component = $componentResult->fetch_assoc()) {
        $parentID = (int)$component['ParentResultsID'];
        if (!isset($componentsByParent[$parentID])) $componentsByParent[$parentID] = array();
        $componentsByParent[$parentID][] = $component;
    }
    $componentStmt->close();
}

if ($groupBySample) {
    foreach ($groups as &$sampleGroup) {
        foreach ($sampleGroup['tests'] as &$testRow) {
            $testRow['components'] = $componentsByParent[(int)$testRow['resultsID']] ?? array();
            if (!empty($testRow['components'])) {
                $revision = $testRow['components'][0];
                $testRow['ParameterName'] = $revision['RevisionParameterName'];
                $testRow['ParamCategory'] = $revision['RevisionCategory'];
                $testRow['Category'] = $testRow['ParamCategory'];
                if ($revision['ParentResultMode'] !== 'grouping') {
                    $testRow['ResultType'] = $revision['ParentResultType'];
                    $testRow['UnitOfMeasure'] = $revision['ParentUnitOfMeasure'];
                    $testRow['Method'] = $revision['ParentMethod'] ?? ($testRow['Method'] ?? '');
                    $testRow['Limits'] = $revision['ParentLimits'];
                    $testRow['MRL'] = $revision['ParentMRL'] ?? null;
                    $testRow['MRLUnit'] = $revision['ParentMRLUnit'] ?? null;
                    $testRow['MinLimit'] = $revision['ParentMinLimit'] ?? null;
                    $testRow['MaxLimit'] = $revision['ParentMaxLimit'] ?? null;
                }
            }
        }
        unset($testRow);
    }
    unset($sampleGroup);
} else {
    foreach ($groups as &$testRow) {
        $testRow['components'] = $componentsByParent[(int)$testRow['resultsID']] ?? array();
        if (!empty($testRow['components'])) {
            $revision = $testRow['components'][0];
            $testRow['ParameterName'] = $revision['RevisionParameterName'] ?? $testRow['ParameterName'];
            $testRow['ParamCategory'] = $revision['RevisionCategory'] ?? $testRow['ParamCategory'];
            $testRow['Category'] = $testRow['ParamCategory'];
            if ($revision['ParentResultMode'] !== 'grouping') {
                $testRow['ResultType'] = $revision['ParentResultType'] ?? $testRow['ResultType'];
                $testRow['UnitOfMeasure'] = $revision['ParentUnitOfMeasure'] ?? $testRow['UnitOfMeasure'];
                $testRow['Method'] = $revision['ParentMethod'] ?? ($testRow['Method'] ?? '');
                $testRow['Limits'] = $revision['ParentLimits'] ?? $testRow['Limits'];
                $testRow['MRL'] = $revision['ParentMRL'] ?? null;
                $testRow['MRLUnit'] = $revision['ParentMRLUnit'] ?? null;
                $testRow['MinLimit'] = $revision['ParentMinLimit'] ?? null;
                $testRow['MaxLimit'] = $revision['ParentMaxLimit'] ?? null;
            }
        }
    }
    unset($testRow);
}

header('Content-Type: application/json');
echo json_encode([
    'success' => count($groups) > 0,
    'message' => count($groups) > 0 ? '' : 'No test results found for StatusID ' . $statusID . '. The query returned no matching rows.',
    'results' => $groups
]);

$stmt->close();
$conn->close();
