<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require '../db_connection.php';
require_once '../functions/functions.php';
require_once '../functions/crm_event_outbox.php';
require_once '../functions/subparameter_support.php';


header('Content-Type: application/json');

// Permit only basic formatting tags from the review rich-text editors.
function sanitizeCoaRichText($html) {
    $html = (string)$html;
    $html = str_replace(array("\r\n", "\r"), "\n", $html);

    // Keep Quill paragraph and line-break structure. Render paragraphs as
    // margin-free blocks so PDF layout does not inherit browser paragraph gaps.
    $html = strip_tags($html, '<sup><sub><b><strong><i><em><u><br><p><div><ul><ol><li><h1><h2>');

    return preg_replace_callback('/<\/?([a-zA-Z0-9]+)(?:\s[^>]*)?>/', function ($m) {
        $tag = strtolower($m[1]);
        $closing = (substr($m[0], 1, 1) === '/');
        $allowed = array('sup','sub','b','strong','i','em','u','br','p','div','ul','ol','li','h1','h2');
        if (!in_array($tag, $allowed, true)) return '';

        if ($tag === 'p') return $closing ? '</div>' : '<div>';
        if ($tag === 'h1' || $tag === 'h2') return $closing ? '</strong><br>' : '<strong>';

        return $closing ? '</' . $tag . '>' : '<' . $tag . '>';
    }, $html);
}

function getOrCreateSystemPrivateKey() {
    // One server-generated key pair shared by blockchain approval transactions.
    // Keep this directory outside the ajax folder and deny direct HTTP access.
    $keyDir = dirname(__DIR__) . "/systemkeys";
    $privateKeyPath = $keyDir . "/system_private_key.pem";
    $publicKeyPath = $keyDir . "/system_public_key.pem";

    if (!is_dir($keyDir) && !mkdir($keyDir, 0700, true) && !is_dir($keyDir)) {
        throw new Exception('Unable to create the system blockchain key directory.');
    }
    @chmod($keyDir, 0700);

    $privateKey = (is_file($privateKeyPath) && is_readable($privateKeyPath))
        ? file_get_contents($privateKeyPath)
        : false;

    if ($privateKey !== false && trim($privateKey) !== '') {
        $keyResource = openssl_pkey_get_private($privateKey);
        if ($keyResource !== false) {
            $details = openssl_pkey_get_details($keyResource);
            if ($details === false || empty($details['key'])) {
                throw new Exception('Unable to derive the system blockchain public key.');
            }
            if (!is_file($publicKeyPath) || !is_readable($publicKeyPath) ||
                trim((string)@file_get_contents($publicKeyPath)) === '') {
                if (file_put_contents($publicKeyPath, $details['key'], LOCK_EX) === false) {
                    throw new Exception('Unable to save the system blockchain public key.');
                }
                @chmod($publicKeyPath, 0644);
            }
            return $privateKey;
        }
    }

    $keyPair = openssl_pkey_new();
    if ($keyPair === false) {
        throw new Exception('Unable to generate the system blockchain key pair.');
    }

    $newPrivateKey = '';
    if (!openssl_pkey_export($keyPair, $newPrivateKey) || trim($newPrivateKey) === '') {
        throw new Exception('Unable to export the system blockchain private key.');
    }

    $details = openssl_pkey_get_details($keyPair);
    if ($details === false || empty($details['key'])) {
        throw new Exception('Unable to export the system blockchain public key.');
    }

    if (file_put_contents($privateKeyPath, $newPrivateKey, LOCK_EX) === false) {
        throw new Exception('Unable to save the system blockchain private key.');
    }
    @chmod($privateKeyPath, 0600);

    if (file_put_contents($publicKeyPath, $details['key'], LOCK_EX) === false) {
        throw new Exception('Unable to save the system blockchain public key.');
    }
    @chmod($publicKeyPath, 0644);

    return $newPrivateKey;
}

/* Whole-sample review block approval mode */
if (isset($_POST['reviewBlockApproval']) && (int)$_POST['reviewBlockApproval'] === 1) {
    $headerID=(int)($_POST['HeaderID']??0); $sampleID=trim($_POST['SampleID']??''); $flag=(int)($_POST['flag']??3); $approvalStatus=(int)($_POST['approvalStatus']??0); $userID=trim($_POST['user_id']??'');
    $sessionUserID = (int)($_SESSION['UserID'] ?? 0);
    $sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
    $isSessionAdministrator = ($sessionUserID === 1 || $sessionDepartment === 'admin');
    if($headerID<=0||$sampleID===''||$userID===''){echo json_encode(['success'=>false,'message'=>'Sample, header or user information is missing.']);exit;}
    if($sessionUserID<=0 || $sessionUserID !== (int)$userID){http_response_code(401);echo json_encode(['success'=>false,'message'=>'Your session is invalid or has expired. Please sign in again.']);exit;}
    if(!$isSessionAdministrator){http_response_code(403);echo json_encode(['success'=>false,'message'=>'Administrator authorization is required for final sample approval.']);exit;}
    if($flag!==3){echo json_encode(['success'=>false,'message'=>'Invalid review approval level.']);exit;}
    $statusMap=[1=>4,4=>0]; if(!isset($statusMap[$approvalStatus])){echo json_encode(['success'=>false,'message'=>'Invalid sample review decision.']);exit;}
    $statusID=$statusMap[$approvalStatus]; $decisionReason=trim((string)($_POST['decisionReason']??'')); if($approvalStatus===4 && $decisionReason===''){echo json_encode(['success'=>false,'message'=>'A reason is required for final rejection.']);exit;} $conn->begin_transaction();
    try {
        // Lock every result in this sample block. Final approval is allowed only
        // after every required departmental result has reached StatusID 3.
        $stmt = $conn->prepare("SELECT tr.resultsID, tr.TestID, tr.StatusID
                                FROM test_results tr
                                WHERE tr.HeaderID = ?
                                  AND tr.SampleID = ?
                                FOR UPDATE");
        if (!$stmt) throw new Exception('Failed to prepare sample review lookup: ' . $conn->error);
        $stmt->bind_param('is', $headerID, $sampleID);
        if (!$stmt->execute()) throw new Exception('Failed to load sample review tests: ' . $stmt->error);
        $rs = $stmt->get_result();
        $resultIDs = [];
        $testIDs = [];
        $notReadyCount = 0;
        while ($r = $rs->fetch_assoc()) {
            if ((int)$r['StatusID'] !== 3) {
                $notReadyCount++;
                continue;
            }
            $resultIDs[] = (int)$r['resultsID'];
            $testIDs[] = (int)$r['TestID'];
        }
        $stmt->close();

        if (!$resultIDs) {
            throw new Exception('No department-approved results were found for this sample block.');
        }
        if ($notReadyCount > 0) {
            throw new Exception('Final approval is not available. ' . $notReadyCount . ' test result(s) are still awaiting departmental approval, reanalysis, or resolution.');
        }

        // Update only the exact locked result rows. Never use SampleID alone
        // for the final transition.
        $placeholders = implode(',', array_fill(0, count($resultIDs), '?'));
        $sql = "UPDATE test_results
                SET approvedby = ?, StatusID = ?
                WHERE resultsID IN ($placeholders)
                  AND StatusID = 3";
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception('Failed to prepare sample review update: ' . $conn->error);
        $bind = array_merge(['ii' . str_repeat('i', count($resultIDs)), (int)$userID, (int)$statusID], $resultIDs);
        $refs = [];
        foreach ($bind as $k => $v) $refs[$k] = &$bind[$k];
        call_user_func_array([$stmt, 'bind_param'], $refs);
        if (!$stmt->execute()) throw new Exception('Failed to update sample review block: ' . $stmt->error);
        $updated = $stmt->affected_rows;
        $stmt->close();

        if ($updated !== count($resultIDs)) {
            throw new Exception('Sample review changed during approval. Expected ' . count($resultIDs) . ' result row(s), updated ' . $updated . '. No partial review block was committed.');
        }

        // Preserve the component-level final decision in the immutable audit history.
        auditSubparameterStatusTransition(
            $conn,
            $resultIDs,
            3,
            ($approvalStatus === 1) ? 'FINAL_APPROVED' : 'FINAL_REJECTED',
            $userID,
            ($decisionReason !== '') ? $decisionReason : 'Final laboratory authorization'
        );

        // Carry final authorization/rejection to every component result in the
        // same locked parent result set.
        $componentUpdate = $conn->prepare("UPDATE test_result_component_results
            SET approvedby = ?, approved_at = NOW(), StatusID = ?
            WHERE ParentResultsID IN ($placeholders) AND StatusID = 3");
        if (!$componentUpdate) throw new Exception('Failed to prepare component final authorization: ' . $conn->error);
        $componentBind = array_merge(['ii' . str_repeat('i', count($resultIDs)), (int)$userID, (int)$statusID], $resultIDs);
        $componentRefs = [];
        foreach ($componentBind as $k => $v) $componentRefs[$k] = &$componentBind[$k];
        call_user_func_array([$componentUpdate, 'bind_param'], $componentRefs);
        if (!$componentUpdate->execute()) throw new Exception('Failed to update component final authorization: ' . $componentUpdate->error);
        $componentUpdate->close();

        // Save the rich-text COA wording with this exact sample block.
        if ($approvalStatus === 1) {
            $interpretation = sanitizeCoaRichText($_POST['ResultsInterpretation'] ?? '');
            $conformity = sanitizeCoaRichText($_POST['StatementOfConformity'] ?? '');
            $notes = sanitizeCoaRichText($_POST['Notes'] ?? '');
            $stmt = $conn->prepare("INSERT INTO sample_coa_text
                (HeaderID, SampleID, ResultsInterpretation, StatementOfConformity, Notes, UpdatedBy)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    ResultsInterpretation = VALUES(ResultsInterpretation),
                    StatementOfConformity = VALUES(StatementOfConformity),
                    Notes = VALUES(Notes),
                    UpdatedBy = VALUES(UpdatedBy),
                    UpdatedAt = CURRENT_TIMESTAMP");
            if (!$stmt) throw new Exception('Failed to prepare COA text save: ' . $conn->error);
            $stmt->bind_param('isssss', $headerID, $sampleID, $interpretation, $conformity, $notes, $userID);
            if (!$stmt->execute()) throw new Exception('Failed to save COA text: ' . $stmt->error);
            $stmt->close();
        }

        // Blockchain audit is best-effort and must never block approval.
        $blockchainSavepoint = false;
        try {
            if (!$conn->query("SAVEPOINT blockchain_attempt")) throw new Exception('Unable to create blockchain savepoint: ' . $conn->error);
            $blockchainSavepoint = true;
            $privateKey = getOrCreateSystemPrivateKey();
            $decisionText=[1=>'APPROVED',4=>'REJECTED'][$approvalStatus];
            $ledgerPayload=['event'=>'SAMPLE_REVIEW_BLOCK_DECISION','sampleID'=>$sampleID,'HeaderID'=>$headerID,'decision'=>$approvalStatus,'decisionText'=>$decisionText,'testCount'=>$updated,'user_id'=>$userID,'timestamp'=>date('Y-m-d H:i:s')];
            $q=$conn->query("SELECT current_hash FROM blockchain_ledger ORDER BY block_id DESC LIMIT 1");
            if(!$q) throw new Exception('Unable to read previous blockchain block: '.$conn->error);
            $last=$q->fetch_assoc();$previousHash=$last?$last['current_hash']:str_repeat('0',64);
            $payloadJson=json_encode($ledgerPayload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if($payloadJson===false) throw new Exception('Unable to create blockchain payload.');
            $dataString=$payloadJson.'|'.$previousHash;$currentHash=hash('sha256',$dataString);
            $digitalSignature=signData($currentHash,$privateKey);
            if($digitalSignature===false||$digitalSignature===null||$digitalSignature==='') throw new Exception('Unable to sign blockchain transaction.');
            $encryptedData=encryptPrivateKey($dataString,$privateKey);
            if($encryptedData===false||$encryptedData===null||$encryptedData==='') throw new Exception('Unable to encrypt blockchain transaction.');
            $stmtLedger=$conn->prepare("INSERT INTO blockchain_ledger (timestamp,previous_hash,current_hash,digital_signature,encrypted_data,status,userid) VALUES (CURRENT_TIMESTAMP,?,?,?,?,'active',?)");
            if(!$stmtLedger) throw new Exception('Failed to prepare blockchain ledger entry: '.$conn->error);
            $stmtLedger->bind_param('sssss',$previousHash,$currentHash,$digitalSignature,$encryptedData,$userID);
            if(!$stmtLedger->execute()) throw new Exception('Failed to write blockchain ledger entry: '.$stmtLedger->error);
            $blockId=$conn->insert_id;$stmtLedger->close();
            foreach($resultIDs as $recordID) log_transaction_metadata($conn,$blockId,$recordID,'test_results');
            logAction($conn,'SAMPLE_REVIEW_BLOCK_'.$decisionText,$sampleID,$currentHash,$userID,'SUCCESS');
            $conn->query("RELEASE SAVEPOINT blockchain_attempt");
        } catch (Throwable $blockchainError) {
            if ($blockchainSavepoint) {
                $conn->query("ROLLBACK TO SAVEPOINT blockchain_attempt");
                $conn->query("RELEASE SAVEPOINT blockchain_attempt");
            }
            error_log('[LIMS blockchain approval audit failure] Sample review block ' . $sampleID . ', user ' . $userID . ': ' . $blockchainError->getMessage());
        }
        $finalDecision = ($approvalStatus === 1) ? 'approved' : 'rejected';
        $finalEventType = ($approvalStatus === 1) ? 'sample_final_approved' : 'sample_final_rejected';
        lims_queue_crm_sample_stage(
            $conn,
            $finalEventType,
            $sampleID,
            'Sample ' . $sampleID . ' was ' . $finalDecision . ' during final laboratory review.',
            array('decision' => $finalDecision, 'reviewed_by' => $userID, 'approval_status' => $approvalStatus, 'header_id' => $headerID)
        );
        $conn->commit();
        $word=[1=>'approved',4=>'rejected'][$approvalStatus];
        echo json_encode(['success'=>true,'message'=>'Sample '.$sampleID.' has been '.$word.' as a review block. '.$updated.' test result(s) updated.']);
        $conn->close();
        exit;
    }catch(Exception $e){$conn->rollback();$conn->close();echo json_encode(['success'=>false,'message'=>$e->getMessage()]);exit;}
}

/* Sample block approval mode */
if (isset($_POST['blockApproval']) && (int)$_POST['blockApproval'] === 1) {
    $headerID = (int)($_POST['HeaderID'] ?? 0);
    $sampleID = trim($_POST['SampleID'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $flag = (int)($_POST['flag'] ?? 3);
    $approvalStatus = (int)($_POST['approvalStatus'] ?? 0);
    $userID = trim($_POST['user_id'] ?? '');
    $sessionUserID = (int)($_SESSION['UserID'] ?? 0);
    $sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
    $isSessionAdministrator = ($sessionUserID === 1 || $sessionDepartment === 'admin');

    if ($sessionUserID <= 0 || $sessionUserID !== (int)$userID) {
        http_response_code(401);
        echo json_encode(['success'=>false,'message'=>'Your session is invalid or has expired. Please sign in again.']);
        exit;
    }

    /*
     * IMPORTANT: department is supplied by the calling approval program.
     * It is NOT taken from the logged-in user's department because a
     * super-user/admin may legitimately have no department assignment.
     */
    $department = strtolower($department);
    $isAdminApproval = ($department === 'admin');
    $allowedDepartments = ['microbiological', 'chemical', 'admin'];

    $statusMap = [1 => 3, 2 => 1, 4 => 0];

    if ($headerID <= 0 || $sampleID === '' || $userID === '') {
        echo json_encode(['success'=>false,'message'=>'Sample, header or user information is missing.']);
        exit;
    }
    if (!in_array($department, $allowedDepartments, true)) {
        echo json_encode(['success'=>false,'message'=>'Invalid department supplied by the calling program.']);
        exit;
    }
    if ($isAdminApproval && !$isSessionAdministrator) {
        http_response_code(403);
        echo json_encode(['success'=>false,'message'=>'Administrator authorization is required for this approval scope.']);
        exit;
    }
    if (!$isSessionAdministrator && $sessionDepartment !== $department) {
        http_response_code(403);
        echo json_encode(['success'=>false,'message'=>'You are not authorized to approve results for this department.']);
        exit;
    }
    if (!isset($statusMap[$approvalStatus])) {
        echo json_encode(['success'=>false,'message'=>'Invalid block decision.']);
        exit;
    }

    $statusID = $statusMap[$approvalStatus];
    $decisionReason = trim((string)($_POST['decisionReason'] ?? ''));
    if (in_array($approvalStatus, [2, 4], true) && $decisionReason === '') {
        echo json_encode(['success'=>false,'message'=>'A reason is required for reanalysis or rejection.']);
        exit;
    }
    $level = ($flag === 2) ? 'reviewedby' : 'approvedby';

    $conn->begin_transaction();

    try {
        // Resolve each result to one authoritative parameter category. Prefer
        // an exact ParameterID + StandardID match; use BaseID only when no
        // exact parameter row exists. This prevents a shared BaseID from
        // making the same result eligible for both departments.
        $sql = "SELECT tr.resultsID, tr.TestID
                FROM test_results tr
                WHERE tr.HeaderID = ?
                  AND tr.SampleID = ?
                  AND tr.StatusID = 2";
        $componentTableCheck = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
        $revisionTableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
        $componentTablesReady = $componentTableCheck && $componentTableCheck->num_rows > 0
            && $revisionTableCheck && $revisionTableCheck->num_rows > 0;

        // Component-controlled tests use the department captured in their
        // approved execution revision. Standalone tests retain the existing
        // exact ParameterID + StandardID mapping and safe BaseID fallback.
        $revisionDepartmentExpr = $componentTablesReady
            ? "(SELECT rev.Category
                FROM test_result_component_results cr
                INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                WHERE cr.ParentResultsID = tr.resultsID
                LIMIT 1)"
            : "NULL";
        $liveDepartmentExpr = "(CASE
            WHEN EXISTS (
                SELECT 1 FROM testparameters exact_tp
                WHERE exact_tp.ParameterID = tr.ParameterID
                  AND exact_tp.StandardID = tr.StandardID
            ) THEN (
                SELECT exact_tp.Category
                FROM testparameters exact_tp
                WHERE exact_tp.ParameterID = tr.ParameterID
                  AND exact_tp.StandardID = tr.StandardID
                LIMIT 1
            )
            ELSE (
                SELECT CASE
                    WHEN COUNT(DISTINCT category_check.Category) = 1
                    THEN MIN(category_check.Category)
                    ELSE NULL
                END
                FROM testparameters category_check
                WHERE category_check.BaseID = tr.ParameterID
                  AND category_check.StandardID = tr.StandardID
            )
        END)";
        $departmentExpr = "COALESCE(" . $revisionDepartmentExpr . ", " . $liveDepartmentExpr . ")";

        if (!$isAdminApproval) {
            $sql .= " AND " . $departmentExpr . " = ?";
        }
        $sql .= " FOR UPDATE";

        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception('Failed to prepare sample lookup: '.$conn->error);
        if ($isAdminApproval) {
            $stmt->bind_param('is', $headerID, $sampleID);
        } else {
            $stmt->bind_param('iss', $headerID, $sampleID, $department);
        }
        if (!$stmt->execute()) throw new Exception('Failed to load sample tests: '.$stmt->error);

        $rs = $stmt->get_result();
        $resultIDs = [];
        $testIDs = [];
        while ($r = $rs->fetch_assoc()) {
            $resultIDs[] = (int)$r['resultsID'];
            $testIDs[] = (int)$r['TestID'];
        }
        $stmt->close();

        if (!$resultIDs) throw new Exception('No pending tests were found for this sample block and department.');

        // Update only the result IDs selected for this department. The other
        // department's StatusID 2 rows cannot be included by a broad sample update.
        $placeholders = implode(',', array_fill(0, count($resultIDs), '?'));
        $sql = "UPDATE test_results
                SET `$level` = ?, StatusID = ?
                WHERE resultsID IN ($placeholders)
                  AND StatusID = 2";
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception('Failed to prepare block update: '.$conn->error);
        $bind = array_merge(['ii' . str_repeat('i', count($resultIDs)), (int)$userID, (int)$statusID], $resultIDs);
        $refs = [];
        foreach ($bind as $k => $v) $refs[$k] = &$bind[$k];
        call_user_func_array([$stmt, 'bind_param'], $refs);
        if (!$stmt->execute()) throw new Exception('Failed to update sample block: '.$stmt->error);
        $updated = $stmt->affected_rows;
        $stmt->close();

        if ($updated !== count($resultIDs)) {
            throw new Exception('Department approval changed during processing. Expected ' . count($resultIDs) . ' result row(s), updated ' . $updated . '. No partial department approval was committed.');
        }

        // Record the component-level review/rework/rejection decision before
        // carrying the parent workflow status to the component execution rows.
        $componentAction = ($approvalStatus === 1)
            ? 'DEPARTMENT_APPROVED'
            : (($approvalStatus === 2) ? 'REANALYSIS_REQUESTED' : 'DEPARTMENT_REJECTED');
        auditSubparameterStatusTransition(
            $conn,
            $resultIDs,
            2,
            $componentAction,
            $userID,
            ($decisionReason !== '') ? $decisionReason : 'Departmental approval'
        );

        // Component status and reviewer/approver identity follow the parent
        // result's existing departmental decision.
        $componentTimestamp = ($level === 'reviewedby') ? 'reviewed_at' : 'approved_at';
        $componentUpdate = $conn->prepare("UPDATE test_result_component_results
            SET `$level` = ?, `$componentTimestamp` = NOW(), StatusID = ?
            WHERE ParentResultsID IN ($placeholders) AND StatusID = 2");
        if (!$componentUpdate) throw new Exception('Failed to prepare component department decision: ' . $conn->error);
        $componentBind = array_merge(['ii' . str_repeat('i', count($resultIDs)), (int)$userID, (int)$statusID], $resultIDs);
        $componentRefs = [];
        foreach ($componentBind as $k => $v) $componentRefs[$k] = &$componentBind[$k];
        call_user_func_array([$componentUpdate, 'bind_param'], $componentRefs);
        if (!$componentUpdate->execute()) throw new Exception('Failed to update component department decision: ' . $componentUpdate->error);
        $componentUpdate->close();

        $placeholders = implode(',', array_fill(0, count($testIDs), '?'));
        $sql = "UPDATE sample_tests
                SET datetestended = NOW()
                WHERE TestID IN ($placeholders)
                  AND NOT EXISTS (
                      SELECT 1
                      FROM test_results remaining
                      WHERE remaining.TestID = sample_tests.TestID
                        AND remaining.StatusID NOT IN (3, 4)
                  )";
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception('Failed to prepare completion update: '.$conn->error);

        $types = str_repeat('i', count($testIDs));
        $bind = [$types];
        foreach ($testIDs as $id) $bind[] = $id;
        $refs = [];
        foreach ($bind as $k => $v) $refs[$k] = &$bind[$k];
        call_user_func_array([$stmt, 'bind_param'], $refs);

        if (!$stmt->execute()) throw new Exception('Failed to update completion dates: '.$stmt->error);
        $stmt->close();

        // Persist the editable COA wording only when the sample is approved.
        // The composite key keeps text tied to this exact HeaderID + SampleID.
        if ($approvalStatus === 1) {
            $interpretation = (string)($_POST['ResultsInterpretation'] ?? '');
            $conformity = (string)($_POST['StatementOfConformity'] ?? '');
            $notes = (string)($_POST['Notes'] ?? '');
            $stmt = $conn->prepare("INSERT INTO sample_coa_text
                (HeaderID, SampleID, ResultsInterpretation, StatementOfConformity, Notes, UpdatedBy)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    ResultsInterpretation = VALUES(ResultsInterpretation),
                    StatementOfConformity = VALUES(StatementOfConformity),
                    Notes = VALUES(Notes),
                    UpdatedBy = VALUES(UpdatedBy),
                    UpdatedAt = CURRENT_TIMESTAMP");
            if (!$stmt) throw new Exception('Failed to prepare COA text save: '.$conn->error);
            $stmt->bind_param('isssss', $headerID, $sampleID, $interpretation, $conformity, $notes, $userID);
            if (!$stmt->execute()) throw new Exception('Failed to save COA text: '.$stmt->error);
            $stmt->close();
        }

        // Blockchain audit is best-effort and must never block approval.
        $blockchainSavepoint = false;
        try {
            if (!$conn->query("SAVEPOINT blockchain_attempt")) throw new Exception('Unable to create blockchain savepoint: ' . $conn->error);
            $blockchainSavepoint = true;
            $privateKey = getOrCreateSystemPrivateKey();
            $ledgerPayload = [
                'event' => 'SAMPLE_TEST_BLOCK_DECISION',
                'sampleID' => $sampleID,
                'HeaderID' => $headerID,
                'department' => $isAdminApproval ? 'all_departments' : $department,
                'decision' => $approvalStatus,
                'decisionText' => [1=>'APPROVED',2=>'REANALYSIS_REQUIRED',4=>'REJECTED'][$approvalStatus],
                'testCount' => $updated,
                'user_id' => $userID,
                'timestamp' => date('Y-m-d H:i:s')
            ];
            $lastBlockQuery = $conn->query("SELECT current_hash FROM blockchain_ledger ORDER BY block_id DESC LIMIT 1");
            if (!$lastBlockQuery) throw new Exception('Unable to read previous blockchain block: ' . $conn->error);
            $lastBlock = $lastBlockQuery->fetch_assoc();
            $previousHash = $lastBlock ? $lastBlock['current_hash'] : str_repeat('0', 64);
            $payloadJson = json_encode($ledgerPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payloadJson === false) throw new Exception('Unable to create blockchain payload.');
            $dataString = $payloadJson . '|' . $previousHash;
            $currentHash = hash('sha256', $dataString);
            $digitalSignature = signData($currentHash, $privateKey);
            if ($digitalSignature === false || $digitalSignature === null || $digitalSignature === '') throw new Exception('Unable to sign blockchain transaction.');
            $encryptedData = encryptPrivateKey($dataString, $privateKey);
            if ($encryptedData === false || $encryptedData === null || $encryptedData === '') throw new Exception('Unable to encrypt blockchain transaction.');
            $stmtLedger = $conn->prepare("INSERT INTO blockchain_ledger (timestamp, previous_hash, current_hash, digital_signature, encrypted_data, status, userid) VALUES (CURRENT_TIMESTAMP, ?, ?, ?, ?, 'active', ?)");
            if (!$stmtLedger) throw new Exception('Failed to prepare blockchain ledger entry: ' . $conn->error);
            $stmtLedger->bind_param('sssss', $previousHash, $currentHash, $digitalSignature, $encryptedData, $userID);
            if (!$stmtLedger->execute()) throw new Exception('Failed to write blockchain ledger entry: ' . $stmtLedger->error);
            $blockId = $conn->insert_id;
            $stmtLedger->close();
            foreach ($testIDs as $recordID) log_transaction_metadata($conn, $blockId, $recordID, 'test_results');
            logAction($conn, 'SAMPLE_BLOCK_' . $ledgerPayload['decisionText'], $sampleID, $currentHash, $userID, 'SUCCESS');
            $conn->query("RELEASE SAVEPOINT blockchain_attempt");
        } catch (Throwable $blockchainError) {
            if ($blockchainSavepoint) {
                $conn->query("ROLLBACK TO SAVEPOINT blockchain_attempt");
                $conn->query("RELEASE SAVEPOINT blockchain_attempt");
            }
            error_log('[LIMS blockchain approval audit failure] Sample block ' . $sampleID . ', user ' . $userID . ': ' . $blockchainError->getMessage());
        }
        $stageWord = [1=>'approved by department', 2=>'sent for reanalysis', 4=>'rejected by department'][$approvalStatus];
        $stageType = ($approvalStatus === 1) ? 'department_approved' : (($approvalStatus === 4) ? 'department_rejected' : 'department_reanalysis_requested');
        lims_queue_crm_sample_stage(
            $conn,
            $stageType,
            $sampleID,
            'Sample ' . $sampleID . ' was ' . $stageWord . ' during departmental review.',
            array('decision' => $stageWord, 'reviewed_by' => $userID, 'department' => $department, 'header_id' => $headerID, 'updated_results' => $updated)
        );
        $conn->commit();
        $words = [1=>'approved',2=>'sent for reanalysis',4=>'rejected'];
        echo json_encode([
            'success'=>true,
            'message'=>'Sample '.$sampleID.' has been '.$words[$approvalStatus].' as a block. '.$updated.' test result(s) updated.'
        ]);
        $conn->close();
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        $conn->close();
        echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
        exit;
    }
}

/* Existing single-result mode retained for compatibility. */
$columnMap = [
    'quantitativeField'=>'MRL_Result',
    'qualitativeField'=>'ResultStatus',
    'rangeField'=>'RangeResult',
    'mrlResult'=>'MRL_Result',
    'resultStatus'=>'ResultStatus',
    'rangeResult'=>'RangeResult'
];

$selected = trim($_POST['resultType'] ?? '');
$resultColumn = $columnMap[$selected] ?? '';
$resultValue = $_POST[$selected] ?? '';
$flag = (int)($_POST['flag'] ?? 3);
$approvalStatus = (int)($_POST['approvalStatus'] ?? 0);

$statusMapping = [1=>4,2=>1,3=>4,4=>0];
$approvalMapping = [2=>'reviewedby',3=>'approvedby'];

if (!isset($statusMapping[$approvalStatus])) {
    echo json_encode(['success'=>false,'message'=>'Something is wrong']);
    exit;
}

$resultsID = (int)($_POST['resultsID'] ?? 0);
$userID = $_POST['user_id'] ?? '';
$sessionUserID = (int)($_SESSION['UserID'] ?? 0);
if ($sessionUserID <= 0 || $sessionUserID !== (int)$userID) {
    http_response_code(401);
    echo json_encode(['success'=>false,'message'=>'Your session is invalid or has expired. Please sign in again.']);
    exit;
}
$conn->begin_transaction();

try {
    $stmt = $conn->prepare("UPDATE sample_tests
                            JOIN test_results ON sample_tests.TestID = test_results.TestID
                            SET sample_tests.datetestended = NOW()
                            WHERE test_results.resultsID = ?");
    if (!$stmt) throw new Exception('Failed to prepare date update.');
    $stmt->bind_param('i',$resultsID);
    if (!$stmt->execute()) throw new Exception('Failed to update test completion date.');
    $stmt->close();

    $statusID = $statusMapping[$approvalStatus];
    $level = ($approvalStatus === 3) ? 'alteredby' : ($approvalMapping[$flag] ?? 'approvedby');

    $stmt = $conn->prepare("UPDATE test_results SET `$level`=?, StatusID=? WHERE resultsID=?");
    if (!$stmt) throw new Exception('Failed to prepare approval update.');
    $stmt->bind_param('sii',$userID,$statusID,$resultsID);
    if (!$stmt->execute()) throw new Exception('Failed to execute approval.');
    $stmt->close();

    if ($approvalStatus === 3 && $resultColumn !== '') {
        $stmt = $conn->prepare("UPDATE test_results
                                SET MRL_Result=NULL, ResultStatus=NULL, RangeResult=NULL,
                                    `$resultColumn`=?, StatusID=4
                                WHERE resultsID=?");
        if (!$stmt) throw new Exception('Failed to prepare correction update.');
        $stmt->bind_param('si',$resultValue,$resultsID);
        if (!$stmt->execute()) throw new Exception('Failed to execute correction.');
        $stmt->close();
    }

    $conn->commit();
    $conn->close();
    echo json_encode(['success'=>true,'message'=>'Results updated successfully.']);
} catch (Exception $e) {
    $conn->rollback();
    $conn->close();
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}