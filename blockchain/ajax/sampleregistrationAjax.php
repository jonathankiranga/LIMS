<?php
require_once '../db_connection.php';
require_once '../functions/functions.php';
require_once '../functions/crm_event_outbox.php';
require_once '../functions/tasks.php';
require_once 'getrefferencesfunction.inc';

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'success' => false, 'message' => 'Invalid request method.']);
    exit;
}

// --- Basic required inputs ---
$username = trim($_POST['username'] ?? '');
$user_id  = trim($_POST['user_id'] ?? '');

if ($username === '' || $user_id === '') {
    echo json_encode(['status' => 'error', 'success' => false, 'message' => 'Missing username or user_id.']);
    exit;
}

// Blockchain signing is optional for sample registration. A missing or invalid
// key must not prevent the sample from being saved or synchronized to the ERP.
$dir = __DIR__ . "/userkeys/$user_id";
$privateKeyPath = "$dir/private_key.pem";
$publicKeyPath  = "$dir/public_key.pem";
$privateKey = '';
if (is_file($privateKeyPath) && is_readable($privateKeyPath)) {
    $keyContents = file_get_contents($privateKeyPath);
    if ($keyContents !== false) {
        $privateKey = $keyContents;
    }
}
$publicKey = (is_file($publicKeyPath) && is_readable($publicKeyPath))
    ? file_get_contents($publicKeyPath)
    : null;

// --- Required form fields validation (explicit keys) ---
$requiredKeys = [
    'date' => $_POST['date'] ?? null,
    'documentno' => $_POST['documentno'] ?? null,
    'CustomerName' => $_POST['CustomerName'] ?? null,
    'CustomerID' => $_POST['CustomerID'] ?? null,
    'sampledby' => $_POST['sampledby'] ?? null,
    'SamplingMethod' => $_POST['SamplingMethod'] ?? null,
    'samplingdate' => $_POST['samplingdate'] ?? null,
    'Orderno' => $_POST['Orderno'] ?? null
];

$missing = [];
foreach ($requiredKeys as $label => $val) {
    if ($val === null || trim((string)$val) === '') {
        $missing[] = $label;
    }
}

if (!empty($missing)) {
    echo json_encode(['status' => 'error', 'success' => false, 'message' => 'Missing required fields: ' . implode(', ', $missing)]);
    exit;
}

// sanitize/assign top-level fields
$date           = $_POST['date'];
$documentNo     = $_POST['documentno'];
$customerName   = $_POST['CustomerName'];
$customerId     = $_POST['CustomerID'];
$sampledBy      = $_POST['sampledby'];
$samplingMethod = $_POST['SamplingMethod'];
$samplingDate   = $_POST['samplingdate'];
$orderNo        = $_POST['Orderno'];
$quoteNo        = trim((string) ($_POST['quoteno'] ?? ''));

// Resolve contractual TAT from the authoritative ERP quotation, never from
// browser-posted tat_days values. A failed lookup leaves the commitment NULL
// and is logged; it does not prevent laboratory sample registration.
$config = include '../include/config.php';
$erpApiUrl = trim((string)($config['ERP_API_URL'] ?? ''));
$quotedTatByStandard = array();
if ($quoteNo !== '' && $erpApiUrl !== '' && function_exists('curl_init')) {
    $quotePayload = json_encode(array('action' => 'get_quote', 'documentno' => $quoteNo));
    if ($quotePayload !== false) {
        $quoteCurl = curl_init($erpApiUrl);
        if ($quoteCurl !== false) {
            curl_setopt($quoteCurl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($quoteCurl, CURLOPT_POST, true);
            curl_setopt($quoteCurl, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'Accept: application/json'));
            curl_setopt($quoteCurl, CURLOPT_POSTFIELDS, $quotePayload);
            curl_setopt($quoteCurl, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($quoteCurl, CURLOPT_TIMEOUT, 20);
            $quoteResponse = curl_exec($quoteCurl);
            $quoteHttpCode = (int)curl_getinfo($quoteCurl, CURLINFO_HTTP_CODE);
            $quoteCurlError = curl_error($quoteCurl);
            curl_close($quoteCurl);

            $quoteData = is_string($quoteResponse) ? json_decode($quoteResponse, true) : null;
            $quoteCustomerCode = is_array($quoteData) ? trim((string)($quoteData['quote']['customercode'] ?? '')) : '';
            if ($quoteResponse !== false && $quoteCurlError === '' && $quoteHttpCode >= 200 && $quoteHttpCode < 300 &&
                is_array($quoteData) && !empty($quoteData['success']) &&
                $quoteCustomerCode !== '' && strcasecmp($quoteCustomerCode, trim((string)$customerId)) === 0 &&
                !empty($quoteData['lines']) && is_array($quoteData['lines'])) {
                foreach ($quoteData['lines'] as $quoteLine) {
                    $standardId = (int)($quoteLine['standard_id'] ?? 0);
                    $lineTatDays = (int)($quoteLine['tat'] ?? 0);
                    if ($standardId > 0 && $lineTatDays > 0) {
                        $quotedTatByStandard[$standardId] = max(
                            $quotedTatByStandard[$standardId] ?? 0,
                            $lineTatDays
                        );
                    }
                }
            } else {
                error_log('[SampleRegistrationERP] Could not retrieve authoritative quotation TAT. Quote=' . $quoteNo
                    . '; HTTP=' . $quoteHttpCode . '; cURL=' . $quoteCurlError
                    . '; response=' . substr((string)$quoteResponse, 0, 1000));
            }
        } else {
            error_log('[SampleRegistrationERP] Could not initialize quotation TAT lookup for quote ' . $quoteNo);
        }
    }
}
$rowsposted     = (int) ($_POST['tablecount'] ?? 0);
$shouldSendSampleReceivedEmail = isset($_POST['send_sample_received_email']) && (string)$_POST['send_sample_received_email'] === '1';

// Format dates as Y-m-d H:i:s (inline to avoid opcache issues)
$dateFormatted = ($date !== null && $date !== '' && $date !== '0000-00-00' && $date !== '0000-00-00 00:00:00') ? date('Y-m-d', strtotime($date)) : null;
$samplingDateFormatted = ($samplingDate !== null && $samplingDate !== '' && $samplingDate !== '0000-00-00' && $samplingDate !== '0000-00-00 00:00:00') ? date('Y-m-d', strtotime($samplingDate)) : null;

// date validation (ensure sampling date is NOT later than registration date)
try {
    // Use raw date for validation, formatted for storage
    $registrationDate = new DateTime($date);
    $sampleDate = new DateTime($samplingDate);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Invalid date format.']);
    exit;
}
if ($sampleDate > $registrationDate) { // sampleDate later than registration is invalid
    echo json_encode(['success' => false, 'message' => 'The sampling date cannot be later than the registration date.']);
    exit;
}

// ensure upload dir exists
$uploadDir = __DIR__ . '/../uploads/';
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
        echo json_encode(['success' => false, 'message' => 'Failed to create upload directory.']);
        exit;
    }
}

// --- Prepare structures to store rows ---
$parameterData = []; // per row metadata that goes into sample_tests insert
$testData = [];      // nested test results data

// Accept uploaded file array if provided
$sampleFiles = $_FILES['sample_images'] ?? null;

// Loop over posted rows (supports per-header `sample_headers` blocks posted by the UI)
$globalIndex = 0;
for ($i = 0; $i < $rowsposted; $i++) {
    $sampletype   = isset($_POST['standard_id'][$i]) ? (int)$_POST['standard_id'][$i] : null;
    $matrix_id    = isset($_POST['matrix_id'][$i]) ? (int)$_POST['matrix_id'][$i] : null;
    $samplesCount = isset($_POST['samples'][$i]) ? (int)$_POST['samples'][$i] : 0;
    $sku          = $_POST['kit_units'][$i] ?? null;
    $batchNo      = $_POST['batch_no'][$i] ?? null;
    $batchSize    = isset($_POST['batch_size'][$i]) ? (int)$_POST['batch_size'][$i] : 0;
    $mandate      = $_POST['date_mfg'][$i] ?? null;
    $expDate      = $_POST['date_exp'][$i] ?? null;
    $externalSample = $_POST['sample_source'][$i] ?? null;
    $sampleName = $_POST['sample_name'][$i] ?? null;
    $sampleMethod = $_POST['sample_method'][$i] ?? null;
    $conditionOfSample = $_POST['condition_of_sample'][$i] ?? null;
    $chilledDateExp = $_POST['chilled_date_exp'][$i] ?? null;
    $frozenDateExp = $_POST['frozen_date_exp'][$i] ?? null;

    // Individual sample images are uploaded in sample order and processed
    // inside the sample_headers loop below.
    $uploadedFile = null;

    // Determine parameters for this row
    $filteredParameters = [];
    if (!empty($matrix_id)) {
        $filteredParameters = gettestparameters($sampletype, $matrix_id);
    } else {
        $filteredParameters = gettestparametersALL($sampletype);
        if (isset($_POST['selected_params'][$i]) && is_array($_POST['selected_params'][$i])) {
            $paramsFromFrontend = [];
            foreach ($_POST['selected_params'][$i] as $rowParam) {
                $parameterId = isset($rowParam['parameterId']) ? (int)$rowParam['parameterId'] : (isset($rowParam['ParameterID']) ? (int)$rowParam['ParameterID'] : null);
                $standardId  = isset($rowParam['standardId']) ? $rowParam['standardId'] : (isset($rowParam['StandardID']) ? $rowParam['StandardID'] : null);
                $baseId      = isset($rowParam['baseId']) ? (int)$rowParam['baseId'] : (isset($rowParam['BaseID']) ? (int)$rowParam['BaseID'] : null);
                if ($parameterId !== null) {
                    $paramsFromFrontend[] = [
                        'ParameterID' => $parameterId,
                        'StandardID'  => $standardId,
                        'BaseID'      => $baseId
                    ];
                }
            }
            if (!empty($paramsFromFrontend)) {
                $filteredParameters = $paramsFromFrontend;
            }
        }
    }

    // If UI posted explicit headers for this row, create one sample_tests entry per header
    if (isset($_POST['sample_headers'][$i]) && is_array($_POST['sample_headers'][$i])) {
        foreach ($_POST['sample_headers'][$i] as $hdrIndex => $hdr) {
            $imageNo = GetTempBarcoderfNo(19, $globalIndex + 1);
            $headerUploadedFile = null;
            if ($sampleFiles && isset($sampleFiles['name'][$globalIndex]) &&
                $sampleFiles['error'][$globalIndex] === UPLOAD_ERR_OK) {
                $originalFileName = $sampleFiles['name'][$globalIndex];
                $fileExtension = pathinfo($originalFileName, PATHINFO_EXTENSION);
                $newFileName = $imageNo . '.' . $fileExtension;
                $destination = $uploadDir . $newFileName;
                if (move_uploaded_file($sampleFiles['tmp_name'][$globalIndex], $destination)) {
                    $headerUploadedFile = $destination;
                }
            }
            $hdrSku = $hdr['sku'] ?? $sku;
            $hdrBatch = $hdr['batchNo'] ?? $batchNo;
            $hdrSize = $hdr['batchSize'] ?? $batchSize;
            $hdrMfg = $hdr['date_mfg'] ?? $mandate;
            $hdrExp = $hdr['date_exp'] ?? $expDate;
            $hdrExt = $hdr['externalSample'] ?? $externalSample;

            $parameterData[$globalIndex] = [
                'imageno' => $imageNo,
                'sampleType' => $sampletype,
                'matrixID' => $matrix_id,
                'sku' => $hdrSku,
                'batchNo' => $hdrBatch,
                'batchSize' => $hdrSize,
                'mandate' => $hdrMfg,
                'expDate' => $hdrExp,
                'externalSample' => $hdrExt,
                'sampleFileKey' => $headerUploadedFile,
                'tat_days' => isset($quotedTatByStandard[(int)$sampletype]) ? (int)$quotedTatByStandard[(int)$sampletype] : null,
                'User_name' => $username,
                'sample_name' => $hdr['sample_name'] ?? $sampleName,
                'sample_method' => $hdr['sample_method'] ?? $sampleMethod,
                'condition_of_sample' => $hdr['condition_of_sample'] ?? $conditionOfSample,
                'chilled_date_exp' => $hdr['chilled_date_exp'] ?? $chilledDateExp,
                'frozen_date_exp' => $hdr['frozen_date_exp'] ?? $frozenDateExp
            ];

            // parameters for this header: prefer explicit header parameters, else fall back to filteredParameters
            $headerParams = [];
            if (isset($hdr['parameters']) && is_array($hdr['parameters']) && count($hdr['parameters']) > 0) {
                foreach ($hdr['parameters'] as $hp) {
                    $paramId = (int)$hp;
                    if ($paramId) $headerParams[] = ['ParameterID' => $paramId, 'StandardID' => $hdr['StandardID'] ?? $sampletype, 'BaseID' => null];
                }
} else {
                foreach ($filteredParameters as $parameter) {
                    $pid = isset($parameter['ParameterID']) ? (int)$parameter['ParameterID'] : (isset($parameter['parameterId']) ? (int)$parameter['parameterId'] : null);
                    $std = $parameter['StandardID'] ?? $parameter['standardID'] ?? $sampletype;
                    $base = 0;
                    if (isset($parameter['BaseID'])) {
                        $base = (int)$parameter['BaseID'];
                    } elseif (isset($parameter['BasePID'])) {
                        $base = (int)$parameter['BasePID'];
                    }
                    if ($pid !== null) $headerParams[] = ['ParameterID' => $pid, 'StandardID' => $std, 'BaseID' => $base];
                }
            }

            $testData[$globalIndex] = [];
            foreach ($headerParams as $parameter) {
                $testData[$globalIndex][] = [
                    'parameterId' => (int)$parameter['ParameterID'],
                    'sampleType' => $parameter['StandardID'] ?? $sampletype,
                    'User_name' => $username,
                    'BasePID' => $parameter['BaseID'] ?? null
                ];
            }

            $globalIndex++;
        }
    } else {
        // No explicit headers - create one sample_tests entry for the row with the row-level values
        $imageNo = GetTempBarcoderfNo(19, $globalIndex + 1);
        $parameterData[$globalIndex] = [
            'imageno' => $imageNo,
            'sampleType' => $sampletype,
            'matrixID' => $matrix_id,
            'sku' => $sku,
            'batchNo' => $batchNo,
            'batchSize' => $batchSize,
            'mandate' => $mandate,
            'expDate' => $expDate,
            'externalSample' => $externalSample,
            'sampleFileKey' => $uploadedFile,
            'tat_days' => isset($quotedTatByStandard[(int)$sampletype]) ? (int)$quotedTatByStandard[(int)$sampletype] : null,
            'User_name' => $username,
            'sample_name' => $sampleName,
            'sample_method' => $sampleMethod,
            'condition_of_sample' => $conditionOfSample,
            'chilled_date_exp' => $chilledDateExp,
            'frozen_date_exp' => $frozenDateExp
        ];

        $testData[$globalIndex] = [];
        foreach ($filteredParameters as $parameter) {
            $pid = isset($parameter['ParameterID']) ? (int)$parameter['ParameterID'] : (isset($parameter['parameterId']) ? (int)$parameter['parameterId'] : null);
            $std = $parameter['StandardID'] ?? $parameter['standardID'] ?? $sampletype;
            $base = 0;
            if (isset($parameter['BaseID'])) {
                $base = (int)$parameter['BaseID'];
            } elseif (isset($parameter['BasePID'])) {
                $base = (int)$parameter['BasePID'];
            }
            if ($pid !== null) {
                $testData[$globalIndex][] = [
                    'parameterId' => $pid,
                    'sampleType' => $std,
                    'User_name' => $username,
                    'BasePID' => $base
                ];
            }
        }

        $globalIndex++;
    }
}

try {
    $lastBlockQuery = $conn->query("SELECT current_hash FROM blockchain_ledger ORDER BY block_id DESC LIMIT 1");
    $lastBlock = $lastBlockQuery ? $lastBlockQuery->fetch_assoc() : null;
    $previousHash = $lastBlock ? $lastBlock['current_hash'] : str_repeat("0", 64);

    // Merge header / parameter and a small stable string for hashing.
    $sampleHeader = [
        'date' => $date,
        'documentNo' => $documentNo,
        'customerName' => $customerName,
        'customerId' => $customerId,
        'sampledBy' => $sampledBy,
        'samplingMethod' => $samplingMethod,
        'samplingDate' => $samplingDate,
        'orderNo' => $orderNo,
        'quoteNo' => $quoteNo,
        'User_name' => $username
    ];

    // For the purpose of creating a deterministic string to hash, serialize JSON
    $dataToHash = json_encode([
        'header' => $sampleHeader,
        'parameterData' => $parameterData,
        'testData' => $testData,
        'previousHash' => $previousHash
    ], JSON_UNESCAPED_UNICODE);

    $current_hash = hash('sha256', $dataToHash);

    // Digital signatures are only a blockchain feature. If signing is
    // unavailable, continue registration and explicitly mark this ledger
    // entry unsigned instead of aborting the sample/ERP workflow.
    $digital_signature = signData($current_hash, $privateKey);
    $signatureValid = ($digital_signature !== false);
    $blockId = 0;

    // Start transaction
    $conn->autocommit(false);

    // Only write a blockchain ledger block when its digital signature is valid.
    // Sample registration itself continues if signing is unavailable.
    if ($signatureValid) {
        $encryptdata = encryptPrivateKey($dataToHash, $privateKey);
        $stmt = $conn->prepare("INSERT INTO `blockchain_ledger` (`timestamp`, `previous_hash`, `current_hash`, `digital_signature`, `encrypted_data`, `status`, `userid`) VALUES (CURRENT_TIMESTAMP, ?, ?, ?, ?, 'active', ?)");
        if (!$stmt) throw new Exception("Prepare blockchain insert failed: " . $conn->error);
        $stmt->bind_param("sssss", $previousHash, $current_hash, $digital_signature, $encryptdata, $user_id);
        if (!$stmt->execute()) throw new Exception("Blockchain ledger insert failed: " . $stmt->error);
        $blockId = $conn->insert_id;
        $stmt->close();
    }

    // Now insert into sample_header
    $documentNo = GetNextLabrefNo('10'); // looks like you reset documentNo here intentionally
    $stmt = $conn->prepare("INSERT INTO sample_header (Date, DocumentNo, CustomerName, CustomerID, SampledBy, SamplingMethod, SamplingDate, OrderNo, QuoteNo, User_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) throw new Exception("Prepare statement sample_header failed: " . $conn->error);
    $stmt->bind_param("ssssssssss", $dateFormatted, $documentNo, $customerName, $customerId, $sampledBy, $samplingMethod, $samplingDateFormatted, $orderNo, $quoteNo, $username);
    if (!$stmt->execute()) throw new Exception("Execute sample_header failed: " . $stmt->error);
    $HeaderID = $conn->insert_id;
    $stmt->close();

    // Link the sample to the blockchain only when a signed block was created.
    if ($blockId > 0) {
        log_transaction_metadata($conn, $blockId, $HeaderID, 'sample_header');
    }

    // Prepare sample_tests insert
    $stmt = $conn->prepare("INSERT INTO `sample_tests` "
            . "(`HeaderID`,`SampleID`,`StandardID`,`SampleFileKey`,`SKU`,`BatchNo`,"
            . "`BatchSize`,`ManufactureDate`,`ExpDate`,`ExternalSample`,`User_name`,`BaseID`,"
            . "`sample_name`,`sample_method`,`condition_of_sample`,`chilled_date_of_expiry`,`frozen_date_of_expiry`)"
            . " VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    if (!$stmt) throw new Exception("Prepare sample_tests failed: " . $conn->error);

    // Prepare test_results insert
    $teststmt = $conn->prepare("INSERT INTO `test_results` (`TestID`,`HeaderID`,`SampleID`,`StandardID`,`ParameterID`,`User_name`,`StatusID`,`BaseID`) VALUES (?,?,?,?,?,?,1,?)");
    if (!$teststmt) throw new Exception("Prepare test_results failed: " . $conn->error);

    // Loop through parameterData and testData and insert
    foreach ($parameterData as $id => $datarows) {
        $SampleID_for_tests = GetNextLabrefNo(19);
        $datarows['imageno']= $SampleID_for_tests;
        
        // Format dates (inline to avoid opcache issues)
        $mandateFormatted = (!empty($datarows['mandate']) && $datarows['mandate'] !== '0000-00-00') ? date('Y-m-d', strtotime($datarows['mandate'])) : null;
        $expDateFormatted = (!empty($datarows['expDate']) && $datarows['expDate'] !== '0000-00-00') ? date('Y-m-d', strtotime($datarows['expDate'])) : null;
        $chilledDateFormatted = (!empty($datarows['chilled_date_exp']) && $datarows['chilled_date_exp'] !== '0000-00-00') ? date('Y-m-d', strtotime($datarows['chilled_date_exp'])) : null;
        $frozenDateFormatted = (!empty($datarows['frozen_date_exp']) && $datarows['frozen_date_exp'] !== '0000-00-00') ? date('Y-m-d', strtotime($datarows['frozen_date_exp'])) : null;
        
        // Bind and execute sample_tests
        $stmt->bind_param(
            "isisssissssisssss",
            $HeaderID,
            $datarows['imageno'],
            $datarows['sampleType'],
            $datarows['sampleFileKey'],
            $datarows['sku'],
            $datarows['batchNo'],
            $datarows['batchSize'],
            $mandateFormatted,
            $expDateFormatted,
            $datarows['externalSample'],
            $datarows['User_name'],
            $datarows['matrixID'],
            $datarows['sample_name'],
            $datarows['sample_method'],
            $datarows['condition_of_sample'],
            $chilledDateFormatted,
            $frozenDateFormatted
        );
        if (!$stmt->execute()) {
            throw new Exception("Error executing sample_tests: " . $stmt->error);
        }
        $TestID = $conn->insert_id;

        // Preserve the quoted TAT commitment against the exact registered sample/test.
        // A missing or zero quotation TAT remains NULL; it is not silently defaulted.
        $tatDays = isset($datarows['tat_days']) && (int)$datarows['tat_days'] > 0 ? (int)$datarows['tat_days'] : null;
        $tatStmt = $conn->prepare(
            "INSERT INTO sample_tat_commitments (TestID, HeaderID, SampleID, QuoteNo, StandardID, tat_days) VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$tatStmt) throw new Exception("Prepare sample TAT commitment failed: " . $conn->error);
        $tatStmt->bind_param('iissii', $TestID, $HeaderID, $SampleID_for_tests, $quoteNo, $datarows['sampleType'], $tatDays);
        if (!$tatStmt->execute()) {
            $tatError = $tatStmt->error;
            $tatStmt->close();
            throw new Exception("Save sample TAT commitment failed: " . $tatError);
        }
        $tatStmt->close();

        // Start the chain-of-custody history as part of sample registration.
        // This insert shares the registration transaction and rolls back with the sample.
        $initialCustodyHandler = trim((string)$sampledBy) !== '' ? trim((string)$sampledBy) : $username;
        $initialCustodyAction = 'Sample Registered - Initial Custody Record';
        $initialCustodyLocation = 'Sample Registration';
        $initialCustodyNotes = 'Document No: ' . $documentNo
            . '; Customer: ' . $customerName
            . '; Registered by: ' . $username
            . '; Sampling date: ' . (string)$samplingDateFormatted;
        $custodyStmt = $conn->prepare(
            "INSERT INTO sample_custody (SampleID, HandlerName, Action, Location, Notes, DateTime) "
            . "VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
        );
        if (!$custodyStmt) {
            throw new Exception("Prepare initial chain-of-custody record failed: " . $conn->error);
        }
        $custodyStmt->bind_param(
            "sssss",
            $SampleID_for_tests,
            $initialCustodyHandler,
            $initialCustodyAction,
            $initialCustodyLocation,
            $initialCustodyNotes
        );
        if (!$custodyStmt->execute()) {
            $custodyError = $custodyStmt->error;
            $custodyStmt->close();
            throw new Exception("Create initial chain-of-custody record failed: " . $custodyError);
        }
        $custodyStmt->close();

        // Queue a durable CRM notification in the same SmartLIMS transaction.
        $eventQueued = lims_queue_crm_event(
            $conn,
            'sample_registered',
            $SampleID_for_tests,
            $customerId,
            $customerName,
            $documentNo,
            'Sample ' . $SampleID_for_tests . ' was registered in SmartLIMS.',
            array('header_id' => (int)$HeaderID, 'registered_by' => $username, 'sampling_date' => $samplingDateFormatted, 'quote_no' => $quoteNo, 'standard_id' => (int)$datarows['sampleType'], 'tat_days' => $tatDays)
        );
        if (!$eventQueued) throw new Exception('Unable to queue sample_registered CRM event for ' . $SampleID_for_tests . '. Registration was rolled back.');

        // Insert parameters once per row (do not multiply per sample instance)
        if (isset($testData[$id]) && is_array($testData[$id])) {
            // Use the sample identifier created for the sample_tests row (imageno) as the SampleID
            $SampleID = $datarows['imageno'] ?? null;
            foreach ($testData[$id] as $tedata) {
                // Guard fields
                $std = $tedata['sampleType'] ?? null;
                $param = $tedata['parameterId'] ?? null;
                $user_here = $tedata['User_name'] ?? $username;
                $basepid = $tedata['BasePID'] ?? null;

                $teststmt->bind_param("iisiisi", $TestID, $HeaderID, $SampleID, $std, $param, $user_here, $basepid);
                if (!$teststmt->execute()) {
                    throw new Exception("Error executing test_results: " . $teststmt->error);
                }
            }
        }
    }

    $teststmt->close();
    $stmt->close();

    // Always track user's email decision/action
    // Use SUCCESS for skip so this remains compatible with strict enum schemas.
    $emailLogStatus = 'SUCCESS';
    $emailLogError = 'Email skipped by user selection.';

    if ($shouldSendSampleReceivedEmail) {
        $emailLogStatus = 'FAILED';
        $emailLogError = null;

        if (!class_exists('EventManager')) {
            $emailLogError = 'Event manager unavailable.';
        } else {
            $customerEmail = null;
            $emailStmt = $conn->prepare("SELECT email FROM debtors WHERE itemcode = ? LIMIT 1");
            if ($emailStmt) {
                $emailStmt->bind_param("s", $customerId);
                $emailStmt->execute();
                $emailRes = $emailStmt->get_result();
                if ($emailRes && ($emailRow = $emailRes->fetch_assoc())) {
                    $candidateEmail = trim((string)($emailRow['email'] ?? ''));
                    if ($candidateEmail !== '') {
                        $customerEmail = $candidateEmail;
                    }
                }
                $emailStmt->close();
            }

            if ($customerEmail !== null) {
                $Alertdata = ['test_id' => $documentNo, 'customer_id' => $customerId];
                try {
                    $eventManager = new EventManager();
                    $eventManager->trigger_event('sample_received', $Alertdata);
                    $emailLogStatus = 'SUCCESS';
                } catch (Throwable $emailEx) {
                    $emailLogStatus = 'FAILED';
                    $emailLogError = 'Email trigger error: ' . $emailEx->getMessage();
                }
            } else {
                $emailLogStatus = 'FAILED';
                $emailLogError = 'Customer email not found.';
            }
        }
    } else {
        // Also record skipped choice in event logs so it is visible in alert reports
        if (class_exists('EventManager')) {
            try {
                $eventManager = new EventManager();
                $eventManager->log_event_decision(
                    'sample_received',
                    $documentNo,
                    'success',
                    'Email not sent because user selected "Skip Email".'
                );
            } catch (Throwable $skipLogEx) {
                // keep registration successful even if secondary logging fails
            }
        }
    }

    // Track email action outcome in audit_log for both send and skip choices
    logAction($conn, 'EMAIL_SAMPLE_RECEIVED', $documentNo, $current_hash, $user_id, $emailLogStatus, $emailLogError);
    logAction($conn, 'INSERT', $documentNo, $current_hash, $user_id, 'SUCCESS');

    $conn->commit();
    $conn->autocommit(true);

    // --- ERP API sync (step-by-step diagnostic logging) ---
    $erpApiUrl = $config['ERP_API_URL'] ?? null;
    $erpTraceId = 'LIMS-ERP-' . date('Ymd-His') . '-' . substr(uniqid('', true), -6);
    $erpLog = function ($stage, $details = []) use ($erpTraceId) {
        error_log('[SampleRegistrationERP][' . $erpTraceId . '] ' . $stage . ' ' . json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    };
    $erpSyncResult = [
        'success' => false,
        'http_code' => 0,
        'response' => null,
        'error' => '',
        'message' => '',
        'trace_id' => $erpTraceId
    ];

    $erpLog('sync_start', [
        'documentno' => $documentNo,
        'header_id' => (int)$HeaderID,
        'quote_no' => $quoteNo,
        'api_configured' => !empty($erpApiUrl),
        'api_host' => $erpApiUrl ? (parse_url($erpApiUrl, PHP_URL_HOST) ?: 'unparsed') : null
    ]);

    if (!empty($erpApiUrl)) {
        $payload = [
            'action' => 'sync_sample',
            'documentno' => $documentNo,
            'docdate' => $dateFormatted,
            'oderdate' => $dateFormatted,
            'duedate' => $dateFormatted,
            'customercode' => $customerId,
            'customername' => $customerName,
            'yourreference' => $orderNo,
            'externaldocumentno' => $HeaderID,
            'userid' => $username,
            'quoteno' => $quoteNo,
            'lines' => []
        ];

        $jsonPayload = json_encode($payload);
        $erpLog('request_prepared', [
            'action' => 'sync_sample',
            'payload_bytes' => is_string($jsonPayload) ? strlen($jsonPayload) : 0,
            'documentno' => $documentNo,
            'quote_no' => $quoteNo,
            'json_encode_error' => json_last_error_msg()
        ]);

        $ch = curl_init($erpApiUrl);
        if ($ch !== false) {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json', 'X-Request-ID: ' . $erpTraceId]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);

            $erpLog('http_request_sending', ['timeout_seconds' => 15]);
            $erpResp = curl_exec($ch);
            $erpHttp = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $erpErr = curl_error($ch);
            $erpInfo = [
                'http_code' => $erpHttp,
                'total_time_seconds' => curl_getinfo($ch, CURLINFO_TOTAL_TIME),
                'connect_time_seconds' => curl_getinfo($ch, CURLINFO_CONNECT_TIME),
                'content_type' => curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
                'response_bytes' => is_string($erpResp) ? strlen($erpResp) : 0
            ];
            curl_close($ch);

            $erpJson = is_string($erpResp) ? json_decode($erpResp, true) : null;
            $apiSuccess = is_array($erpJson) && !empty($erpJson['success']);
            $transportSuccess = ($erpResp !== false && $erpErr === '' && $erpHttp >= 200 && $erpHttp < 300);

            $erpLog('http_response_received', $erpInfo + [
                'curl_error' => $erpErr,
                'json_valid' => is_array($erpJson),
                'api_success' => $apiSuccess,
                'api_trace_id' => is_array($erpJson) ? ($erpJson['trace_id'] ?? null) : null,
                'response_body_excerpt' => is_string($erpResp) ? substr($erpResp, 0, 3000) : null
            ]);

            $erpSyncResult = [
                'success' => ($transportSuccess && $apiSuccess),
                'http_code' => $erpHttp,
                'response' => $erpResp,
                'error' => $erpErr,
                'trace_id' => $erpTraceId,
                'api_trace_id' => is_array($erpJson) ? ($erpJson['trace_id'] ?? null) : null,
                'message' => ($transportSuccess && $apiSuccess)
                    ? ($erpJson['message'] ?? 'Sales Order synchronized.')
                    : ($erpErr !== '' ? $erpErr : (is_array($erpJson) ? ($erpJson['message'] ?? 'ERP rejected the Sales Order sync.') : 'ERP API returned HTTP ' . $erpHttp . ' or an invalid response.'))
            ];
        } else {
            $erpSyncResult['message'] = 'Could not initialize cURL for the ERP request.';
            $erpLog('curl_init_failed');
        }
    } else {
        $erpSyncResult['message'] = 'ERP_API_URL is not configured; no Sales Order sync was attempted.';
        $erpLog('configuration_failed', ['reason' => 'ERP_API_URL is empty']);
    }
    $erpLog('sync_finished', ['success' => !empty($erpSyncResult['success']), 'http_code' => $erpSyncResult['http_code'], 'message' => $erpSyncResult['message']]);

    $erpSyncOk = !empty($erpSyncResult['success']);
    $registrationMessage = "Sample Registration no: $documentNo Successful";
    if (!$erpSyncOk) {
        $registrationMessage .= ". WARNING: sample saved, but Sales Order sync failed: " . ($erpSyncResult['message'] ?? 'Unknown ERP error');
    }

    $responsePayload = [
        // LIMS registration is already committed. Keep success true to prevent
        // the user from retrying and accidentally registering the sample twice.
        'success' => true,
        'message' => $registrationMessage,
        'email_status' => $emailLogStatus,
        'email_note' => $emailLogError,
        'header_id' => (int)$HeaderID,
        'document_no' => (string)$documentNo
    ];

    $responsePayload['erp_sync'] = $erpSyncResult;

    echo json_encode($responsePayload);
    exit;
} catch (Exception $e) {
    // rollback, log and return error
    if ($conn) {
        $conn->rollback();
        $conn->autocommit(true);
    }
    logAction($conn, 'INSERT', $documentNo ?? '', $current_hash ?? '', $user_id ?? '', 'FAILED', $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    exit;
}
