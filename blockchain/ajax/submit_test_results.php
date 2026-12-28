<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once '../db_connection.php'; 
require_once '../functions/functions.php';
require_once '../functions/crm_event_outbox.php';
require_once '../functions/subparameter_support.php'; 

// Retrieve and decode JSON data
$jsonInput = file_get_contents('php://input');
$data = json_decode($jsonInput, true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid data received.']);
    exit;
}

// Extract variables - removed integer casting to support alpha-numeric IDs
$username      = $data['username'] ?? ($data['user_name'] ?? (isset($data['user_id']) ? 'User ID ' . $data['user_id'] : 'System'));
$user_id       = $data['user_id'] ?? '';
$sessionUserID = (int)($_SESSION['UserID'] ?? 0);
$sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
$isSessionAdministrator = ($sessionUserID === 1 || $sessionDepartment === 'admin');

if ($sessionUserID <= 0 || $sessionUserID !== (int)$user_id) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your session is invalid or has expired. Please sign in again.']);
    exit;
}
if (!$isSessionAdministrator && !in_array($sessionDepartment, ['chemical', 'microbiological'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your account is not authorized for laboratory result entry.']);
    exit;
}

$resultsID     = $data['resultsid'] ?? '';
$componentResultID = (int)($data['componentResultID'] ?? 0); 
$sampleID      = $data['sampleID'] ?? '';
$parameterName = $data['parameterName'] ?? '';
$resultType    = $data['resultType'] ?? '';
$resultValue   = $data['resultValue'] ?? '';

// Validation
if (empty($resultType) || $resultValue === '' || empty($resultsID)) {
    echo json_encode(['success' => false, 'message' => 'Required fields (ID, Type, Value) are missing.']);
    exit;
}

if (!$isSessionAdministrator) {
    $assignmentStmt = $conn->prepare("SELECT COUNT(*) AS TotalAssignments,
        SUM(CASE WHEN user_id = ? OR subcontractor = ? THEN 1 ELSE 0 END) AS MatchingAssignments
        FROM test_assignments WHERE resultsID = ?");
    if (!$assignmentStmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to verify the result assignment.']);
        exit;
    }
    $assignmentResultsID = (int)$resultsID;
    $assignmentStmt->bind_param('iii', $sessionUserID, $sessionUserID, $assignmentResultsID);
    if (!$assignmentStmt->execute()) {
        $assignmentStmt->close();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to verify the result assignment.']);
        exit;
    }
    $assignment = $assignmentStmt->get_result()->fetch_assoc() ?: [];
    $assignmentStmt->close();
    if ((int)($assignment['TotalAssignments'] ?? 0) > 0
        && (int)($assignment['MatchingAssignments'] ?? 0) < 1) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'This test result is assigned to another analyst.']);
        exit;
    }
}

// Handle Keys
$dir = "userkeys/$user_id";
$privateKeyPath = "$dir/private_key.pem";

if (!file_exists($privateKeyPath)) {
    echo json_encode(['success' => false, 'message' => 'Error: Private key file does not exist.']);
    exit;
}

$privateKey = file_get_contents($privateKeyPath);

// Mapping logic - Handles both DB enum values (quantitativeField, qualitativeField, rangeField)
// and form field IDs (mrlResult, resultStatus, rangeResult)
$columnMap = [
    // DB enum values (from labresults_chemical.php, labresults_biological.php)
    'quantitativeField' => 'MRL_Result',
    'qualitativeField'  => 'ResultStatus',
    'rangeField'        => 'RangeResult',
    // Form field IDs (from reviewtestresults.php modal)
    'mrlResult'         => 'MRL_Result',
    'resultStatus'      => 'ResultStatus',
    'rangeResult'       => 'RangeResult'
];

$resultColumn = $columnMap[$resultType] ?? '';

if (empty($resultColumn)) {
    echo json_encode(['success' => false, 'message' => 'Invalid result type mapping.']);
    exit;
}

// Blockchain Payload Preparation
$testresults = [
    'resultsID'   => $resultsID,
    'componentResultID' => $componentResultID,
    'sampleID'    => $sampleID,
    'resultType'  => $resultType,
    'resultValue' => $resultValue,
    'username'    => $username
];

$conn->autocommit(FALSE);

try {
    // 1. Ledger entry logic
    $lastBlockQuery = $conn->query("SELECT current_hash FROM blockchain_ledger ORDER BY block_id DESC LIMIT 1");
    $lastBlock = $lastBlockQuery->fetch_assoc();
    $previousHash = $lastBlock ? $lastBlock['current_hash'] : str_repeat("0", 64);
    
    $dataString = implode('|', array_values($testresults)) . '|' . $previousHash;
    $current_hash = hash('sha256', $dataString);
    $digital_signature = signData($current_hash, $privateKey);
    $encryptdata = encryptPrivateKey($dataString, $privateKey);

    $stmtLedger = $conn->prepare("INSERT INTO blockchain_ledger (timestamp, previous_hash, current_hash, digital_signature, encrypted_data, status, userid) VALUES (CURRENT_TIMESTAMP, ?, ?, ?, ?, 'active', ?)");
    $stmtLedger->bind_param("sssss", $previousHash, $current_hash, $digital_signature, $encryptdata, $user_id);
    $stmtLedger->execute();
    $blockId = $conn->insert_id;
    $stmtLedger->close();
    
    // 2. Store an immutable history row for every result-entry action.
    $saveAction = isset($data['saveAction']) ? $data['saveAction'] : 'review';
    if (!in_array($saveAction, array('continue', 'review'), true)) {
        throw new Exception('Invalid save action.');
    }

    $auditTable = 'test_result_audit_trail';
    $auditRecordID = $resultsID;
    $parentWasSubmitted = false;
    $draftSaved = false;

    if ($componentResultID > 0) {
        // Component result identity and its parent sample are checked under a row lock.
        $componentStmt = $conn->prepare("SELECT cr.ComponentResultID, cr.ParentResultsID, cr.ResultType,
                                                cr.StatusID, cr.IsMandatory, cr.MRL_Result, cr.ResultStatus, cr.RangeResult,
                                                tr.SampleID, tr.StatusID AS ParentStatus, rev.Category AS ParentCategory
                                         FROM test_result_component_results cr
                                         INNER JOIN test_results tr ON tr.resultsID = cr.ParentResultsID
                                         INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                                         WHERE cr.ComponentResultID = ? AND cr.ParentResultsID = ?
                                           AND tr.SampleID = ?
                                         FOR UPDATE");
        if (!$componentStmt) throw new Exception('Component result lookup failed: ' . $conn->error);
        $componentStmt->bind_param('iis', $componentResultID, $resultsID, $sampleID);
        if (!$componentStmt->execute()) throw new Exception('Component result lookup failed: ' . $componentStmt->error);
        $component = $componentStmt->get_result()->fetch_assoc();
        $componentStmt->close();

        if (!$component) throw new Exception('The selected component does not belong to this sample result.');
        if (!$isSessionAdministrator && strtolower((string)$component['ParentCategory']) !== $sessionDepartment) {
            throw new Exception('You are not authorized to enter results for this laboratory department.');
        }
        if ((int)$component['StatusID'] !== 1 || (int)$component['ParentStatus'] !== 1) {
            throw new Exception('This component or its parent test is no longer open for result entry.');
        }
        if ($resultType !== $component['ResultType']) {
            throw new Exception('The submitted result type does not match the approved component definition.');
        }
        $isNotTested = (strtolower(trim((string)$resultValue)) === 'not tested');
        if ($isNotTested && (int)$component['IsMandatory'] === 1) {
            throw new Exception('A mandatory component cannot be marked Not tested.');
        }
        if ($isNotTested) {
            $resultColumn = 'ResultStatus';
        } elseif ($resultType === 'quantitativeField' && !is_numeric($resultValue)) {
            throw new Exception('A quantitative component requires a numeric result.');
        }

        $oldValue = ($resultType === 'quantitativeField')
            ? (string)((($component['MRL_Result'] ?? '') !== '') ? $component['MRL_Result'] : ($component['ResultStatus'] ?? ''))
            : (($resultType === 'qualitativeField')
                ? (string)($component['ResultStatus'] ?? '')
                : (string)((($component['RangeResult'] ?? '') !== '') ? $component['RangeResult'] : ($component['ResultStatus'] ?? '')));
        $correctionReason = trim((string)($data['correctionReason'] ?? ''));
        $isCorrection = ($oldValue !== '' && $oldValue !== (string)$resultValue);
        if ($isCorrection && $correctionReason === '') {
            throw new Exception('A reason is required when correcting a previously entered component result.');
        }
        $auditAction = ($saveAction === 'continue')
            ? ($isCorrection ? 'DRAFT_CORRECTED' : 'CONTINUE')
            : ($isCorrection ? 'CORRECTED' : ($isNotTested ? 'NOT_TESTED' : 'SUBMITTED'));
        $stmtAudit = $conn->prepare("INSERT INTO test_result_component_audit
            (ComponentResultID, ParentResultsID, ActionType, ResultType, OldValue, NewValue, Reason, UserID, UserName, CreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
        if (!$stmtAudit) throw new Exception('Component audit prepare failed: ' . $conn->error);
        $stmtAudit->bind_param('iisssssis', $componentResultID, $resultsID, $auditAction, $resultType,
            $oldValue, $resultValue, $correctionReason, $user_id, $username);
        if (!$stmtAudit->execute()) throw new Exception('Component audit insert failed: ' . $stmtAudit->error);
        $stmtAudit->close();

        $auditTable = 'test_result_component_audit';
        $auditRecordID = $componentResultID;

        $targetComponentStatus = ($saveAction === 'review') ? 2 : 1;
        $clearColumns = array_values(array_diff(array('MRL_Result', 'ResultStatus', 'RangeResult'), array($resultColumn)));
        $clearSql = implode(' = NULL, ', $clearColumns) . ' = NULL';
        $updateQuery = "UPDATE test_result_component_results
                        SET $clearSql, $resultColumn = ?, User_name = ?, StatusID = ?, EnteredAt = NOW()
                        WHERE ComponentResultID = ? AND ParentResultsID = ? AND StatusID = 1";
        $stmtUpdate = $conn->prepare($updateQuery);
        if (!$stmtUpdate) throw new Exception('Component result update prepare failed: ' . $conn->error);
        $stmtUpdate->bind_param('ssiii', $resultValue, $username, $targetComponentStatus, $componentResultID, $resultsID);
        if (!$stmtUpdate->execute() || $stmtUpdate->affected_rows !== 1) {
            throw new Exception('Component result changed while it was being saved.');
        }
        $stmtUpdate->close();

        if ($saveAction === 'continue') {
            $draftSaved = true;
        } else {
            $completion = finalizeSubparameterParentIfReady($conn, $resultsID, $sampleID, $user_id, $username);
            $parentWasSubmitted = !empty($completion['parentSubmitted']);
            if ($parentWasSubmitted) {
                lims_queue_crm_sample_stage(
                    $conn,
                    'results_submitted_for_review',
                    $sampleID,
                    'All required component results for sample ' . $sampleID . ' were submitted for review.',
                    array('submitted_by' => $username, 'result_id' => (string)$resultsID, 'component_result_id' => $componentResultID)
                );
            }
        }
    } else {
        // An independent parent result may be entered only after all required
        // components are submitted. Grouping/calculated parents are system-controlled.
        $parentDefinition = getSubparameterParentDefinition($conn, (int)$resultsID);
        $resultDepartment = $parentDefinition['Category'] ?? '';
        if ($resultDepartment === '') {
            $departmentStmt = $conn->prepare("SELECT tp.Category
                FROM test_results tr
                INNER JOIN testparameters tp
                  ON tp.ParameterID = tr.ParameterID AND tp.StandardID = tr.StandardID
                WHERE tr.resultsID = ? AND tr.SampleID = ?
                LIMIT 1");
            if (!$departmentStmt) throw new Exception('Unable to verify the test department.');
            $departmentStmt->bind_param('is', $resultsID, $sampleID);
            if (!$departmentStmt->execute()) throw new Exception('Unable to verify the test department.');
            $departmentRow = $departmentStmt->get_result()->fetch_assoc();
            $departmentStmt->close();
            $resultDepartment = (string)($departmentRow['Category'] ?? '');
        }
        if (!$isSessionAdministrator && strtolower($resultDepartment) !== $sessionDepartment) {
            throw new Exception('You are not authorized to enter results for this laboratory department.');
        }
        if ($parentDefinition) {
            if (($parentDefinition['ParentResultMode'] ?? '') !== 'independent') {
                throw new Exception('This parent result is system-controlled. Enter or review its component results instead.');
            }
            if (($parentDefinition['ParentResultType'] ?? '') !== $resultType) {
                throw new Exception('The parent result type does not match its approved definition revision.');
            }
        }

        if ($saveAction === 'review') {
            assertSubparameterParentCanBeSubmitted($conn, (int)$resultsID);
        }

        $isIndependentParent = $parentDefinition
            && ($parentDefinition['ParentResultMode'] ?? '') === 'independent';
        $parentAuditAction = $saveAction;

        if ($isIndependentParent) {
            $existingStmt = $conn->prepare("SELECT MRL_Result, ResultStatus, RangeResult
                FROM test_results WHERE resultsID = ? AND SampleID = ? FOR UPDATE");
            if (!$existingStmt) throw new Exception('Unable to verify the previous parent result.');
            $existingStmt->bind_param('is', $resultsID, $sampleID);
            if (!$existingStmt->execute()) throw new Exception('Unable to read the previous parent result.');
            $existingParent = $existingStmt->get_result()->fetch_assoc();
            $existingStmt->close();

            $oldParentValue = '';
            if ($resultType === 'quantitativeField') $oldParentValue = (string)($existingParent['MRL_Result'] ?? '');
            elseif ($resultType === 'qualitativeField') $oldParentValue = (string)($existingParent['ResultStatus'] ?? '');
            else $oldParentValue = (string)($existingParent['RangeResult'] ?? '');

            $sameParentValue = ($oldParentValue === (string)$resultValue);
            if ($resultType === 'quantitativeField' && $oldParentValue !== '' && is_numeric($oldParentValue) && is_numeric($resultValue)) {
                $sameParentValue = ((float)$oldParentValue === (float)$resultValue);
            }
            if ($oldParentValue !== '' && !$sameParentValue) {
                $correctionReason = trim((string)($data['correctionReason'] ?? ''));
                if ($correctionReason === '') throw new Exception('A reason is required to correct an existing independent parent result.');
                $correctionStmt = $conn->prepare("INSERT INTO test_result_parent_correction_audit
                    (ParentResultsID, ResultType, OldValue, NewValue, Reason, UserID, UserName, CreatedAt)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                if (!$correctionStmt) throw new Exception('Unable to prepare parent correction audit.');
                $correctionStmt->bind_param('issssis', $resultsID, $resultType, $oldParentValue, $resultValue, $correctionReason, $user_id, $username);
                if (!$correctionStmt->execute()) throw new Exception('Unable to record the parent result correction.');
                $correctionStmt->close();
            }
        }

        $stmtAudit = $conn->prepare("INSERT INTO test_result_audit_trail
            (resultsID, SampleID, ParameterName, ResultType, ResultValue, ActionType, UserID, UserName, CreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
        if (!$stmtAudit) throw new Exception("Audit trail prepare failed: " . $conn->error);
        $stmtAudit->bind_param('ssssssss', $resultsID, $sampleID, $parameterName, $resultType, $resultValue, $parentAuditAction, $user_id, $username);
        if (!$stmtAudit->execute()) throw new Exception("Audit trail insert failed: " . $stmtAudit->error);
        $stmtAudit->close();

        if ($saveAction === 'review' || ($saveAction === 'continue' && $isIndependentParent)) {
            $targetParentStatus = ($saveAction === 'review') ? 2 : 1;
            $updateQuery = "UPDATE test_results
                            SET MRL_Result = NULL, ResultStatus = NULL, RangeResult = NULL,
                                $resultColumn = ?, User_name = ?, StatusID = ?
                            WHERE resultsID = ? AND StatusID = 1";
            $stmtUpdate = $conn->prepare($updateQuery);
            if (!$stmtUpdate) throw new Exception("Prepare failed: " . $conn->error);
            $stmtUpdate->bind_param('ssii', $resultValue, $username, $targetParentStatus, $resultsID);
            if (!$stmtUpdate->execute() || $stmtUpdate->affected_rows !== 1) throw new Exception("Result row changed while it was being saved.");
            $stmtUpdate->close();

            if ($saveAction === 'continue') {
                $draftSaved = true;
            } else {
                lims_queue_crm_sample_stage(
                    $conn,
                    'results_submitted_for_review',
                    $sampleID,
                    'Test results for sample ' . $sampleID . ' were submitted for review.',
                    array('submitted_by' => $username, 'result_id' => (string)$resultsID)
                );
            }
        }
    }

    // 3. Metadata and Actions
    log_transaction_metadata($conn, $blockId, $auditRecordID, $auditTable);
    logAction($conn, 'RESULT_SAVE_' . strtoupper($saveAction), $sampleID, $current_hash, $user_id, 'SUCCESS');

    $conn->commit();
    echo json_encode(['success' => true, 'saveAction' => $saveAction, 'message' => ($saveAction === 'continue' ? ($draftSaved ? 'Draft result saved. It remains pending and has not been sent for review.' : 'Entry recorded in the audit trail. Result remains pending.') : ($componentResultID > 0 && !$parentWasSubmitted ? 'Component result saved. Other required components or the independent parent result are still pending.' : 'Result saved and sent for review.'))]);

} catch (Exception $e) {
    $conn->rollback();
    logAction($conn, 'UPDATE', $sampleID, ($current_hash ?? 'N/A'), $user_id, 'FAILED', $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'System error: ' . $e->getMessage()]);
}

$conn->autocommit(TRUE);
$conn->close();
?>