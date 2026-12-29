<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/../db_connection.php';
require_once __DIR__.'/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo json_encode(['success'=>false,'message'=>'Session expired.']);exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_reports.php')&&$userId!==1){http_response_code(403);echo json_encode(['success'=>false,'message'=>'Not authorised.']);exit;}
$studyId=(int)($_GET['study_id']??0);
if($studyId<=0){http_response_code(422);echo json_encode(['success'=>false,'message'=>'Invalid study.']);exit;}
$stmt=$conn->prepare("SELECT l.ReportScope,l.StudyPointID,l.RecipientEmail,l.CcEmail,l.Subject,l.DeliveryStatus,l.DeliveryMessage,l.SentAt,COALESCE(u.full_name,CAST(l.SentBy AS CHAR)) SentByName,sp.PointLabel FROM efficacy_report_email_log l LEFT JOIN users u ON u.user_id=l.SentBy LEFT JOIN efficacy_study_points sp ON sp.StudyPointID=l.StudyPointID WHERE l.StudyID=? ORDER BY l.SentAt DESC LIMIT 100");
if(!$stmt){http_response_code(500);echo json_encode(['success'=>false,'message'=>'Could not load email history.']);exit;}
$stmt->bind_param('i',$studyId);$stmt->execute();$rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();$conn->close();
echo json_encode(['success'=>true,'records'=>$rows]);
