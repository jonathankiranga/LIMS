<?php
require_once '../db_connection.php'; 
require_once '../functions/functions.php';
require_once '../functions/crm_event_outbox.php'; 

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
$resultsID     = $data['resultsid'] ?? ''; 
$sampleID      = $data['sampleID'] ?? '';
$parameterName = $data['parameterName'] ?? '';
$resultType    = $data['resultType'] ?? '';
$resultValue   = $data['resultValue'] ?? '';

// Validation
if (empty($resultType) || $resultValue === '' || empty($resultsID) || trim((string)$sampleID) === '') {
    echo json_encode(['success' => false, 'message' => 'Required fields (ID, Type, Value) are missing.']);
    exit;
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
    'sampleID'    => $sampleID,
    'resultType'  => $resultType,
    'resultValue' => $resultValue,
    'username'    => $username
];

$saveAction = isset($data['saveAction']) ? $data['saveAction'] : 'review';
if (!in_array($saveAction, array('continue', 'review'), true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid save action.']);
    exit;
}

$conn->autocommit(FALSE);

try {
    // Resolve and lock the exact result/sample relationship before recording the first real testing action.
    $startLookup = $conn->prepare("SELECT st.TestID, st.dateteststarted
        FROM sample_tests st
        INNER JOIN test_results tr ON tr.TestID = st.TestID
        WHERE tr.resultsID = ? AND tr.SampleID = ?
        LIMIT 1 FOR UPDATE");
    if (!$startLookup) throw new Exception('Unable to prepare testing start lookup: ' . $conn->error);
    $startLookup->bind_param('ss', $resultsID, $sampleID);
    if (!$startLookup->execute()) throw new Exception('Unable to resolve the test result to its sample: ' . $startLookup->error);
    $startLookup->bind_result($testID, $testStartedAt);
    $sampleTestFound = $startLookup->fetch();
    $startLookup->close();
    if (!$sampleTestFound) throw new Exception('The selected result does not belong to the supplied sample.');

    if ($testStartedAt === null || $testStartedAt === '') {
        $startUpdate = $conn->prepare("UPDATE sample_tests SET dateteststarted = CURRENT_TIMESTAMP WHERE TestID = ? AND dateteststarted IS NULL");
        if (!$startUpdate) throw new Exception('Unable to prepare testing start timestamp: ' . $conn->error);
        $startUpdate->bind_param('i', $testID);
        if (!$startUpdate->execute()) throw new Exception('Unable to record testing start timestamp: ' . $startUpdate->error);
        $startUpdate->close();

        $startRead = $conn->prepare("SELECT dateteststarted FROM sample_tests WHERE TestID = ? LIMIT 1");
        if (!$startRead) throw new Exception('Unable to read testing start timestamp: ' . $conn->error);
        $startRead->bind_param('i', $testID);
        if (!$startRead->execute()) throw new Exception('Unable to read testing start timestamp: ' . $startRead->error);
        $startRead->bind_result($testStartedAt);
        $startRead->fetch();
        $startRead->close();
        if (!$testStartedAt) throw new Exception('Testing start timestamp was not persisted.');

        $eventQueued = lims_queue_crm_sample_stage(
            $conn,
            'testing_started',
            $sampleID,
            'Laboratory testing started for sample ' . $sampleID . '.',
            array('started_at' => $testStartedAt, 'started_by' => $username, 'result_id' => (string)$resultsID)
        );
        if (!$eventQueued) throw new Exception('Unable to queue testing_started CRM event. The first testing action was rolled back.');
    }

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

    $stmtAudit = $conn->prepare("INSERT INTO test_result_audit_trail
        (resultsID, SampleID, ParameterName, ResultType, ResultValue, ActionType, UserID, UserName, CreatedAt)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
    if (!$stmtAudit) throw new Exception("Audit trail prepare failed: " . $conn->error);
    $stmtAudit->bind_param('ssssssss', $resultsID, $sampleID, $parameterName, $resultType, $resultValue, $saveAction, $user_id, $username);
    if (!$stmtAudit->execute()) throw new Exception("Audit trail insert failed: " . $stmtAudit->error);
    $stmtAudit->close();

    // Save and Continue must leave the result record and pending status unchanged.
    // Save and Review commits the value and moves it to the existing review-queue state.
    if ($saveAction === 'review') {
        $updateQuery = "UPDATE test_results SET MRL_Result = NULL, ResultStatus = NULL, RangeResult = NULL, $resultColumn = ?, User_name = ?, StatusID = 2 WHERE resultsID = ?";
        $stmtUpdate = $conn->prepare($updateQuery);
        if (!$stmtUpdate) throw new Exception("Prepare failed: " . $conn->error);
        $stmtUpdate->bind_param('sss', $resultValue, $username, $resultsID);
        if (!$stmtUpdate->execute()) throw new Exception("Execute failed: " . $stmtUpdate->error);
        $stmtUpdate->close();
    }

    if ($saveAction === 'review') {
        $eventQueued = lims_queue_crm_sample_stage(
            $conn,
            'results_submitted_for_review',
            $sampleID,
            'Test results for sample ' . $sampleID . ' were submitted for review.',
            array('submitted_by' => $username, 'result_id' => (string)$resultsID)
        );
        if (!$eventQueued) throw new Exception('Unable to queue results_submitted_for_review CRM event. Submission was rolled back.');
    }

    // 3. Metadata and Actions
    log_transaction_metadata($conn, $blockId, $resultsID, 'test_result_audit_trail');
    logAction($conn, 'RESULT_SAVE_' . strtoupper($saveAction), $sampleID, $current_hash, $user_id, 'SUCCESS');

    $conn->commit();
    echo json_encode(['success' => true, 'saveAction' => $saveAction, 'message' => ($saveAction === 'continue' ? 'Entry recorded in the audit trail. Result remains pending.' : 'Result saved and sent for review.')]);

} catch (Exception $e) {
    $conn->rollback();
    logAction($conn, 'UPDATE', $sampleID, ($current_hash ?? 'N/A'), $user_id, 'FAILED', $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'System error: ' . $e->getMessage()]);
}

$conn->autocommit(TRUE);
$conn->close();
?>