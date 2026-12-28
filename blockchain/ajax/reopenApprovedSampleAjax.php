<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}

require '../db_connection.php';
require_once '../functions/crm_event_outbox.php';
require_once '../functions/subparameter_support.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$userID = isset($_SESSION['UserID']) ? trim((string)$_SESSION['UserID']) : '';
$sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
$isSessionAdministrator = ((int)$userID === 1 || $sessionDepartment === 'admin');
if ($userID === '') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your session has expired. Please sign in again.']);
    exit;
}
if (!$isSessionAdministrator) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Administrator authorization is required to reopen an approved sample.']);
    exit;
}

$sampleID = isset($_POST['sampleID']) ? trim((string)$_POST['sampleID']) : '';
$reason = isset($_POST['reason']) ? trim((string)$_POST['reason']) : '';

if ($sampleID === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Sample ID is required.']);
    exit;
}
if ($reason === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A reason is required before returning the sample to Analysis.']);
    exit;
}
if (strlen($reason) > 2000) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The reason cannot exceed 2,000 characters.']);
    exit;
}

try {
    $conn->begin_transaction();

    // Lock and inspect every result row belonging to this sample.
    $checkStmt = $conn->prepare(
        "SELECT resultsID, StatusID
         FROM test_results
         WHERE SampleID = ?
         FOR UPDATE"
    );
    if (!$checkStmt) {
        throw new RuntimeException('Failed to prepare sample validation: ' . $conn->error);
    }

    $checkStmt->bind_param('s', $sampleID);
    if (!$checkStmt->execute()) {
        throw new RuntimeException('Failed to inspect sample results: ' . $checkStmt->error);
    }

    $checkResult = $checkStmt->get_result();
    $totalRows = 0;
    $approvedRows = 0;
    $resultIDs = [];
    while ($row = $checkResult->fetch_assoc()) {
        $totalRows++;
        $resultIDs[] = (int)$row['resultsID'];
        if ((int)$row['StatusID'] === 4) {
            $approvedRows++;
        }
    }
    $checkStmt->close();

    if ($totalRows === 0) {
        throw new RuntimeException('No result records were found for this sample.');
    }
    if ($approvedRows === 0) {
        throw new RuntimeException('This sample no longer has approved results to roll back.');
    }

    // Reset the complete sample block to Analysis (StatusID 1).
    $updateStmt = $conn->prepare(
        "UPDATE test_results
         SET StatusID = 1,
             rollback = IFNULL(rollback, 0) + 1
         WHERE SampleID = ?
           AND StatusID <> 1"
    );
    if (!$updateStmt) {
        throw new RuntimeException('Failed to prepare the sample-block reset: ' . $conn->error);
    }

    $updateStmt->bind_param('s', $sampleID);
    if (!$updateStmt->execute()) {
        throw new RuntimeException('Failed to reset the sample block: ' . $updateStmt->error);
    }

    $updatedRows = (int)$updateStmt->affected_rows;
    $updateStmt->close();

    if ($updatedRows < 1) {
        throw new RuntimeException('No result records required resetting. The sample may already be in Analysis.');
    }

    // Reopen the component execution rows with their parent results. Preserve
    // every entered observation; the next analyst submission is recorded as a
    // new audit event and any changed value requires a correction reason.
    $componentRowsUpdated = 0;
    $componentTableCheck = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
    if ($componentTableCheck && $componentTableCheck->num_rows > 0) {
        if (!subparameterSchemaReady($conn)) {
            throw new RuntimeException('The sub-parameter database migration is incomplete; component results cannot be safely reopened.');
        }

        foreach ([0, 2, 3, 4] as $previousComponentStatus) {
            auditSubparameterStatusTransition(
                $conn,
                $resultIDs,
                $previousComponentStatus,
                'SAMPLE_REOPENED',
                $userID,
                $reason
            );
        }

        $placeholders = implode(',', array_fill(0, count($resultIDs), '?'));
        $componentSql = "UPDATE test_result_component_results
                         SET StatusID = 1,
                             reviewedby = NULL,
                             reviewed_at = NULL,
                             approvedby = NULL,
                             approved_at = NULL
                         WHERE ParentResultsID IN ($placeholders)";
        $componentStmt = $conn->prepare($componentSql);
        if (!$componentStmt) {
            throw new RuntimeException('Failed to prepare component result reset: ' . $conn->error);
        }

        $componentTypes = str_repeat('i', count($resultIDs));
        $componentBind = array_merge([$componentTypes], $resultIDs);
        $componentRefs = [];
        foreach ($componentBind as $key => $value) {
            $componentRefs[$key] = &$componentBind[$key];
        }
        call_user_func_array([$componentStmt, 'bind_param'], $componentRefs);

        if (!$componentStmt->execute()) {
            throw new RuntimeException('Failed to reopen component results: ' . $componentStmt->error);
        }
        $componentRowsUpdated = (int)$componentStmt->affected_rows;
        $componentStmt->close();
    }

    // Keep the business audit record in the same transaction as the status reset.
    $previousStatus = 4;
    $newStatus = 1;
    $auditStmt = $conn->prepare(
        "INSERT INTO sample_rollback_audit
            (sample_id, reason, initiated_by, previous_status, new_status, affected_rows)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$auditStmt) {
        throw new RuntimeException('Failed to prepare sample rollback audit: ' . $conn->error);
    }

    $auditStmt->bind_param('sssiii', $sampleID, $reason, $userID, $previousStatus, $newStatus, $updatedRows);
    if (!$auditStmt->execute()) {
        throw new RuntimeException('Failed to record sample rollback audit: ' . $auditStmt->error);
    }
    $auditID = (int)$auditStmt->insert_id;
    $auditStmt->close();

    // Publish the reversal in the Workspace-wide activity stream. SampleID is
    // intentionally stored as plain text; it is not linked to a workspace card.
    $activityStmt = $conn->prepare(
        "INSERT INTO workspace_activity (sample_id, action_type, details, user_id)
         VALUES (?, 'customer_complaint', ?, ?)"
    );
    if (!$activityStmt) {
        throw new RuntimeException('Failed to prepare Workspace activity entry: ' . $conn->error);
    }
    $activityStmt->bind_param('sss', $sampleID, $reason, $userID);
    if (!$activityStmt->execute()) {
        throw new RuntimeException('Failed to publish Workspace activity: ' . $activityStmt->error);
    }
    $activityID = (int)$activityStmt->insert_id;
    $activityStmt->close();

    lims_queue_crm_sample_stage(
        $conn,
        'sample_reopened_for_analysis',
        $sampleID,
        'Sample ' . $sampleID . ' was reopened and returned to Analysis.',
        array('reason' => $reason, 'reopened_by' => $userID, 'previous_status' => $previousStatus, 'new_status' => $newStatus, 'updated_results' => $updatedRows)
    );

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'The complete sample block has been returned to Analysis and the reason has been recorded.',
        'sampleID' => $sampleID,
        'auditID' => $auditID,
        'activityID' => $activityID,
        'approvedRows' => $approvedRows,
        'updatedRows' => $updatedRows,
        'componentRowsUpdated' => $componentRowsUpdated,
        'newStatus' => $newStatus
    ]);
} catch (Throwable $throwable) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $throwable->getMessage()]);
}

$conn->close();
?>
