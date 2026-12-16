<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once '../db_connection.php';
require_once '../functions/tat_support.php';
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(array('success'=>false,'message'=>'POST required.')); exit; }
$userId=trim((string)($_SESSION['UserID'] ?? ''));
if ($userId==='') { http_response_code(401); echo json_encode(array('success'=>false,'message'=>'Your session has expired. Please sign in again.')); exit; }
$sampleId=trim((string)($_POST['sampleID'] ?? ''));
$action=strtolower(trim((string)($_POST['action'] ?? '')));
$reason=trim((string)($_POST['reason'] ?? ''));
if ($sampleId==='' || !in_array($action,array('pause','resume'),true)) { http_response_code(400); echo json_encode(array('success'=>false,'message'=>'A sample and valid pause/resume action are required.')); exit; }
if ($action==='pause' && $reason==='') { http_response_code(400); echo json_encode(array('success'=>false,'message'=>'A reason is required to pause TAT.')); exit; }
if (strlen($reason)>2000) { http_response_code(400); echo json_encode(array('success'=>false,'message'=>'The reason cannot exceed 2,000 characters.')); exit; }
try {
    $conn->begin_transaction();
    $commitmentCheck = $conn->prepare('SELECT received_at, report_issued_at FROM sample_tat_commitments WHERE SampleID=? LIMIT 1 FOR UPDATE');
    if (!$commitmentCheck) throw new RuntimeException('Unable to inspect the sample TAT commitment.');
    $commitmentCheck->bind_param('s', $sampleId);
    if (!$commitmentCheck->execute()) throw new RuntimeException('Unable to inspect the sample TAT commitment.');
    $commitmentCheck->bind_result($receivedAt, $reportIssuedAt);
    $hasCommitment = $commitmentCheck->fetch();
    $commitmentCheck->close();
    if (!$hasCommitment || !$receivedAt) throw new RuntimeException('TAT can only be paused after physical sample receipt.');
    if ($reportIssuedAt) throw new RuntimeException('TAT cannot be paused after final report issuance.');
    if ($action==='pause') {
        $check=$conn->prepare('SELECT id FROM sample_tat_pauses WHERE sample_id=? AND resumed_at IS NULL FOR UPDATE');
        $check->bind_param('s',$sampleId); $check->execute(); $active=$check->get_result()->fetch_assoc(); $check->close();
        if ($active) throw new RuntimeException('This sample TAT clock is already paused.');
        $stmt=$conn->prepare('INSERT INTO sample_tat_pauses (sample_id,paused_at,reason,paused_by) VALUES (?,CURRENT_TIMESTAMP,?,?)');
        if (!$stmt) throw new RuntimeException('Unable to prepare TAT pause.');
        $stmt->bind_param('sss',$sampleId,$reason,$userId);
    } else {
        $stmt=$conn->prepare('UPDATE sample_tat_pauses SET resumed_at=CURRENT_TIMESTAMP,resumed_by=? WHERE sample_id=? AND resumed_at IS NULL ORDER BY paused_at DESC LIMIT 1');
        if (!$stmt) throw new RuntimeException('Unable to prepare TAT resume.');
        $stmt->bind_param('ss',$userId,$sampleId);
    }
    if (!$stmt->execute()) throw new RuntimeException('Unable to save TAT pause action: '.$stmt->error);
    if ($action==='resume' && $stmt->affected_rows!==1) throw new RuntimeException('There is no active TAT pause to resume.');
    $stmt->close();
    $metrics=tat_evaluate_sample($conn,$sampleId);
    if (!$metrics) throw new RuntimeException('No TAT commitment exists for this sample.');
    tat_store_runtime($conn,$metrics);
    tat_publish_metrics($conn,$metrics);
    $conn->commit();
    echo json_encode(array('success'=>true,'message'=>$action==='pause'?'TAT clock paused.':'TAT clock resumed.','tat'=>$metrics));
} catch(Throwable $e) { $conn->rollback(); http_response_code(400); echo json_encode(array('success'=>false,'message'=>$e->getMessage())); }
$conn->close();
?>