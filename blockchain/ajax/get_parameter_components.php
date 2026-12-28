<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once '../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

$userID = (int)($_SESSION['UserID'] ?? 0);
$isAdministrator = ($userID === 1)
    || (isset($_SESSION['role']) && strtolower((string)$_SESSION['role']) === 'admin')
    || (isset($_SESSION['department']) && strtolower((string)$_SESSION['department']) === 'admin');
if (!$isAdministrator) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Administrator access is required.']);
    exit;
}

$requiredTables = array('testparameter_revisions', 'testparameter_component_revisions');
foreach ($requiredTables as $requiredTable) {
    $tableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($requiredTable) . "'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'The sub-parameter database migration is incomplete or has not been applied.']);
        exit;
    }
}

$parameterID = filter_input(INPUT_GET, 'parameterID', FILTER_VALIDATE_INT);
$standardID = filter_input(INPUT_GET, 'standardID', FILTER_VALIDATE_INT);
if (!$parameterID || !$standardID) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid parameter and standard are required.']);
    exit;
}

$stmt = $conn->prepare("SELECT tp.ParameterID, tp.StandardID, tp.ParameterName, tp.Category, tp.UnitOfMeasure,
                               COALESCE(NULLIF(sm.standard_method, ''), tp.Method) AS Method, tp.Limits, tp.MinLimit, tp.MaxLimit, tp.MRL, tp.MRLUnit,
                               COALESCE(bp.ResultType, tp.ResultType, 'quantitativeField') AS ParentResultType
                        FROM testparameters tp
                        LEFT JOIN baseparameters bp ON bp.ParameterID = tp.BaseID
                        LEFT JOIN teststandards ts ON ts.StandardID = tp.StandardID
                        LEFT JOIN standard_methods sm ON sm.MethodID = ts.sm
                        WHERE tp.ParameterID = ? AND tp.StandardID = ?
                        LIMIT 1");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to prepare parameter lookup.']);
    exit;
}
$stmt->bind_param('ii', $parameterID, $standardID);
$stmt->execute();
$parameter = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$parameter) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'The selected parameter was not found for this standard.']);
    exit;
}

$stmt = $conn->prepare("SELECT * FROM testparameter_revisions
                        WHERE ParameterID = ?
                        ORDER BY RevisionNo DESC
                        LIMIT 1");
$stmt->bind_param('i', $parameterID);
$stmt->execute();
$revision = $stmt->get_result()->fetch_assoc();
$stmt->close();

$components = [];
if ($revision) {
    $stmt = $conn->prepare("SELECT ComponentRevisionID, ComponentCode, ComponentName, DisplayOrder,
                                   ResultType, UnitOfMeasure, Method, Limits, MinLimit, MaxLimit,
                                   MRL, MRLUnit, IsMandatory, IsReportable, CalculationExpression, IsActive
                            FROM testparameter_component_revisions
                            WHERE RevisionID = ?
                            ORDER BY DisplayOrder, ComponentRevisionID");
    $stmt->bind_param('i', $revision['RevisionID']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $components[] = $row;
    }
    $stmt->close();
}

echo json_encode([
    'success' => true,
    'parameter' => $parameter,
    'revision' => $revision,
    'components' => $components,
    'canEditDraft' => !$revision || in_array($revision['RevisionStatus'], ['approved','superseded','withdrawn'], true) || ($revision['RevisionStatus'] === 'draft' && (int)$revision['CreatedBy'] === $userID),
    'canApprove' => $revision && $revision['RevisionStatus'] === 'under_review' && (int)$revision['CreatedBy'] !== $userID
]);
$conn->close();
?>