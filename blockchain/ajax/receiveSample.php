<?php
require_once '../db_connection.php';
require_once '../functions/functions.php';
require_once '../functions/crm_event_outbox.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$username = trim((string)($_POST['username'] ?? ''));
$user_id = trim((string)($_POST['user_id'] ?? ''));
$sampleId = trim((string)($_POST['sampleId'] ?? ''));
$storageLocation = trim((string)($_POST['storageLocation'] ?? ''));
$remarks = trim((string)($_POST['remarks'] ?? ''));
// A physical receipt is recorded at company level, never against a testing department.
$assignedDepartment = 'admin';
$condition = trim((string)($_POST['condition'] ?? ''));
$physicalReceiptDate = trim((string)($_POST['physicalReceiptDate'] ?? ''));
$physicalReceiptTime = trim((string)($_POST['physicalReceiptTime'] ?? ''));

// The form captures the actual arrival time in Kenya time. This is distinct
// from the blockchain ledger timestamp, which records when the transaction
// was entered into the system.
$receiptDateTime = null;
try {
    if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $physicalReceiptDate) ||
        !preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/', $physicalReceiptTime)) {
        throw new Exception('Enter a valid physical receipt date and time.');
    }
    $receiptTimezone = new DateTimeZone('Africa/Nairobi');
    $receiptDateTimeObject = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $physicalReceiptDate . ' ' . $physicalReceiptTime,
        $receiptTimezone
    );
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$receiptDateTimeObject ||
        ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
        $receiptDateTimeObject->format('Y-m-d H:i') !== $physicalReceiptDate . ' ' . $physicalReceiptTime) {
        throw new Exception('Enter a valid physical receipt date and time.');
    }
    $nowKenya = new DateTimeImmutable('now', $receiptTimezone);
    if ($receiptDateTimeObject > $nowKenya) {
        throw new Exception('Physical receipt date and time cannot be in the future.');
    }
    $receiptDateTime = $receiptDateTimeObject->format('Y-m-d H:i:s');
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

$requiredFields = [
    'username' => $username,
    'user_id' => $user_id,
    'sampleId' => $sampleId,
    'condition' => $condition
];

$missingFields = [];
foreach ($requiredFields as $field => $value) {
    if ($value === '') {
        $missingFields[] = $field;
    }
}
if (!empty($missingFields)) {
    echo json_encode([
        'success' => false,
        'message' => 'Missing required fields: ' . implode(', ', $missingFields)
    ]);
    exit;
}

$dir = "userkeys/$user_id";
$privateKeyPath = "$dir/private_key.pem";
if (!is_file($privateKeyPath) || !is_readable($privateKeyPath)) {
    echo json_encode(['success' => false, 'message' => 'Private key file is unavailable.']);
    exit;
}

$privateKey = file_get_contents($privateKeyPath);
if ($privateKey === false || $privateKey === '') {
    echo json_encode(['success' => false, 'message' => 'Unable to read private key file.']);
    exit;
}

$receiveSamples = [
    'sampleId' => $sampleId,
    'physicalReceiptAt' => $receiptDateTime,
    'storageLocation' => $storageLocation,
    'remarks' => $remarks,
    'assignedDepartment' => $assignedDepartment,
    'condition' => $condition,
    'User_name' => $username
];

$blockId = 0;
$current_hash = '';
$conn->autocommit(false);

try {
    $lastBlockQuery = $conn->query("SELECT current_hash FROM blockchain_ledger ORDER BY block_id DESC LIMIT 1");
    if (!$lastBlockQuery) {
        throw new Exception('Unable to read the previous blockchain record: ' . $conn->error);
    }
    $lastBlock = $lastBlockQuery->fetch_assoc();
    $previousHash = $lastBlock ? $lastBlock['current_hash'] : str_repeat('0', 64);

    $dataString = implode('|', array_values($receiveSamples)) . '|' . $previousHash;
    $current_hash = hash('sha256', $dataString);
    $digital_signature = signData($current_hash, $privateKey);
    $encryptdata = encryptPrivateKey($dataString, $privateKey);

    $stmt = $conn->prepare(
        "INSERT INTO blockchain_ledger
        (timestamp, previous_hash, current_hash, digital_signature, encrypted_data, status, userid)
        VALUES (CURRENT_TIMESTAMP, ?, ?, ?, ?, 'active', ?)"
    );
    if (!$stmt) {
        throw new Exception('Prepare blockchain insert failed: ' . $conn->error);
    }
    $stmt->bind_param('sssss', $previousHash, $current_hash, $digital_signature, $encryptdata, $user_id);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new Exception('Blockchain insert failed: ' . $error);
    }
    $blockId = $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare(
        "INSERT INTO samples_received
        (sample_id, storage_location, remarks, assigned_department, `condition`, received_at)
        VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        throw new Exception('Prepare samples_received insert failed: ' . $conn->error);
    }
    $stmt->bind_param('ssssss', $sampleId, $storageLocation, $remarks, $assignedDepartment, $condition, $receiptDateTime);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new Exception('Sample receipt insert failed: ' . $error);
    }
    $samplesReceivedId = $conn->insert_id;
    $stmt->close();

    // The physical receipt timestamp is the authoritative TAT clock start.
    $tatStmt = $conn->prepare("UPDATE sample_tat_commitments SET received_at = ? WHERE SampleID = ? AND received_at IS NULL");
    if (!$tatStmt) throw new Exception('Prepare TAT clock start failed: ' . $conn->error);
    $tatStmt->bind_param('ss', $receiptDateTime, $sampleId);
    if (!$tatStmt->execute()) {
        $tatError = $tatStmt->error;
        $tatStmt->close();
        throw new Exception('Record TAT clock start failed: ' . $tatError);
    }
    $tatStmt->close();

    $tatReceivedAt = null;
    $tatReadStmt = $conn->prepare("SELECT received_at FROM sample_tat_commitments WHERE SampleID = ? LIMIT 1");
    if (!$tatReadStmt) throw new Exception('Prepare TAT receipt timestamp lookup failed: ' . $conn->error);
    $tatReadStmt->bind_param('s', $sampleId);
    if (!$tatReadStmt->execute()) {
        $tatReadError = $tatReadStmt->error;
        $tatReadStmt->close();
        throw new Exception('Read TAT receipt timestamp failed: ' . $tatReadError);
    }
    $tatReadStmt->bind_result($tatReceivedAt);
    $tatReadStmt->fetch();
    $tatReadStmt->close();

    log_transaction_metadata($conn, $blockId, $samplesReceivedId, 'samples_received');

    // Append the physical departmental handover to the same custody history
    // that was initiated automatically when the sample was registered.
    $custodyAction = 'Received for Lab Testing';
    $stmt = $conn->prepare(
        "INSERT INTO sample_custody
        (SampleID, HandlerName, Action, Location, Notes, DateTime)
        VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        throw new Exception('Prepare sample custody insert failed: ' . $conn->error);
    }
    $stmt->bind_param('ssssss', $sampleId, $username, $custodyAction, $storageLocation, $remarks, $receiptDateTime);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new Exception('Sample custody insert failed: ' . $error);
    }
    $custodyId = $conn->insert_id;
    $stmt->close();
    log_transaction_metadata($conn, $blockId, $custodyId, 'sample_custody');

    $eventQueued = lims_queue_crm_sample_stage(
        $conn,
        'sample_physically_received',
        $sampleId,
        'Sample ' . $sampleId . ' was physically received by the laboratory.',
        array('received_by' => $username, 'department' => $assignedDepartment, 'storage_location' => $storageLocation, 'condition' => $condition, 'received_at' => $receiptDateTime)
    );
    if (!$eventQueued) throw new Exception('Unable to queue sample_physically_received CRM event. Receipt was rolled back.');

    logAction($conn, 'INSERT', $sampleId, $current_hash, $user_id, 'SUCCESS');

    $conn->commit();
    $conn->autocommit(true);

    echo json_encode([
        'success' => true,
        'message' => 'Sample received successfully.',
        'sample_id' => $sampleId,
        'samples_received_id' => (int)$samplesReceivedId,
        'custody_id' => (int)$custodyId
    ]);
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    $conn->autocommit(true);
    logAction($conn, 'INSERT', $sampleId, $current_hash, $user_id, 'FAILED', $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Sample receipt failed: ' . $e->getMessage()
    ]);
    exit;
}
?>