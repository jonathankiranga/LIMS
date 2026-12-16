<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once '../db_connection.php';
require_once '../functions/tat_support.php';
header('Content-Type: application/json; charset=utf-8');
if (trim((string)($_SESSION['UserID'] ?? '')) === '') {
    http_response_code(401); echo json_encode(array('success'=>false,'message'=>'Your session has expired. Please sign in again.')); exit;
}
$sampleId = trim((string)($_GET['sampleID'] ?? ''));
if ($sampleId === '') { http_response_code(400); echo json_encode(array('success'=>false,'message'=>'Sample ID is required.')); exit; }
try {
    $metrics = tat_evaluate_sample($conn, $sampleId);
    if (!$metrics) { http_response_code(404); echo json_encode(array('success'=>false,'message'=>'No TAT commitment was found for this sample.')); exit; }
    $stmt = $conn->prepare("SELECT h.DocumentNo, h.CustomerName, h.CustomerID, ts.StandardName
        FROM sample_tests st JOIN sample_header h ON h.HeaderID=st.HeaderID
        LEFT JOIN teststandards ts ON ts.StandardID=st.StandardID
        WHERE st.SampleID=? LIMIT 1");
    if (!$stmt) throw new RuntimeException('Unable to load sample details.');
    $stmt->bind_param('s',$sampleId); $stmt->execute(); $details=$stmt->get_result()->fetch_assoc(); $stmt->close();
    $pauses=array();
    $pauseStmt=$conn->prepare("SELECT paused_at,resumed_at,reason,paused_by,resumed_by FROM sample_tat_pauses WHERE sample_id=? ORDER BY paused_at DESC");
    if ($pauseStmt) {
        $pauseStmt->bind_param('s',$sampleId); $pauseStmt->execute(); $pr=$pauseStmt->get_result();
        while($row=$pr->fetch_assoc()) $pauses[]=$row;
        $pauseStmt->close();
    }
    echo json_encode(array('success'=>true,'sample'=>$details,'tat'=>$metrics,'pauses'=>$pauses));
} catch(Throwable $e) { http_response_code(500); echo json_encode(array('success'=>false,'message'=>$e->getMessage())); }
$conn->close();
?>