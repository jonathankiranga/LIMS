<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/../db_connection.php';
require_once __DIR__.'/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
function efficacy_review_reply($ok,$message,$status=200){http_response_code($status);echo json_encode(['success'=>$ok,'message'=>$message]);exit;}
$userId=(int)($_SESSION['UserID']??0);$userName=trim((string)($_SESSION['full_name']??$_SESSION['User_name']??$_SESSION['username']??''));
if($userId<=0)efficacy_review_reply(false,'Session expired.',401);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')efficacy_review_reply(false,'POST method required.',405);
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_review.php')&&$userId!==1)efficacy_review_reply(false,'Not authorised to review efficacy results.',403);
try{
 $action=trim((string)($_POST['action']??''));$studyId=(int)($_POST['study_id']??0);$observationId=(int)($_POST['observation_id']??0);$reason=trim((string)($_POST['reason']??''));
 $conn->begin_transaction();
 if(in_array($action,['review','approve','reject'],true)){
  $stmt=$conn->prepare("SELECT ObservationID,StudyID,ObservationStatus,EnteredBy,ReviewedBy FROM efficacy_observations WHERE ObservationID=? FOR UPDATE");$stmt->bind_param('i',$observationId);$stmt->execute();$ob=$stmt->get_result()->fetch_assoc();$stmt->close();
  if(!$ob)throw new RuntimeException('Observation not found.');
  $studyId=(int)$ob['StudyID'];$old=$ob['ObservationStatus'];
  if((int)$ob['EnteredBy']===$userId)throw new RuntimeException('Independent review is required. The analyst cannot review or approve their own observation.');
  if($action==='review'&&$old==='submitted'){$new='reviewed';$update=$conn->prepare("UPDATE efficacy_observations SET ObservationStatus='reviewed',ReviewedBy=?,ReviewedAt=NOW() WHERE ObservationID=? AND ObservationStatus='submitted'");$update->bind_param('ii',$userId,$observationId);}
  elseif($action==='approve'&&$old==='reviewed'){$new='approved';$update=$conn->prepare("UPDATE efficacy_observations SET ObservationStatus='approved',ApprovedBy=?,ApprovedAt=NOW() WHERE ObservationID=? AND ObservationStatus='reviewed'");$update->bind_param('ii',$userId,$observationId);}
  elseif($action==='reject'&&in_array($old,['submitted','reviewed'],true)){$new='rejected';if($reason==='')throw new RuntimeException('A rejection reason is required.');$update=$conn->prepare("UPDATE efficacy_observations SET ObservationStatus='rejected' WHERE ObservationID=?");$update->bind_param('i',$observationId);}
  else throw new RuntimeException('The observation cannot perform that action from its current status.');
  $update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,EntityID,ActionType,OldValue,NewValue,Reason,UserID,UserName) VALUES (?,'OBSERVATION',?,?,?,?,?,?,?)");
  $oldValue=json_encode(['status'=>$old]);$newValue=json_encode(['status'=>$new]);$auditAction='OBSERVATION_'.strtoupper($action);$audit->bind_param('iissssis',$studyId,$observationId,$auditAction,$oldValue,$newValue,$reason,$userId,$userName);$audit->execute();$audit->close();
  if($new==='approved'){
   $pointQuery=$conn->prepare("SELECT StudyPointID FROM efficacy_observations WHERE ObservationID=?");$pointQuery->bind_param('i',$observationId);$pointQuery->execute();$pointId=(int)$pointQuery->get_result()->fetch_assoc()['StudyPointID'];$pointQuery->close();
   $coverage=$conn->prepare("SELECT COUNT(*) total,SUM(CASE WHEN (SELECT COUNT(DISTINCT x.ReplicateNo) FROM efficacy_observations x WHERE x.StudyID=so.StudyID AND x.StudyPointID=? AND x.StudyOrganismID=so.StudyOrganismID AND x.ObservationStatus='approved')>=so.RequiredReplicates THEN 1 ELSE 0 END) approved FROM efficacy_study_organisms so WHERE so.StudyID=?");
   $coverage->bind_param('ii',$pointId,$studyId);$coverage->execute();$stats=$coverage->get_result()->fetch_assoc();$coverage->close();
   if((int)$stats['total']>0&&(int)$stats['approved']===(int)$stats['total']){$pointUpdate=$conn->prepare("UPDATE efficacy_study_points SET PointStatus='completed' WHERE StudyPointID=?");$pointUpdate->bind_param('i',$pointId);$pointUpdate->execute();$pointUpdate->close();}
  }
  $conn->commit();efficacy_review_reply(true,'Observation '.$new.'.');
 }
 if($action==='submit_study'){
  $studyStmt=$conn->prepare("SELECT StudyStatus,SubmittedBy FROM efficacy_studies WHERE StudyID=? FOR UPDATE");$studyStmt->bind_param('i',$studyId);$studyStmt->execute();$study=$studyStmt->get_result()->fetch_assoc();$studyStmt->close();
  if(!$study||$study['StudyStatus']!=='in_progress')throw new RuntimeException('Only an in-progress study can be submitted.');
  $coverage=$conn->prepare("SELECT COUNT(*) expected, SUM(CASE WHEN (SELECT COUNT(DISTINCT eo.ReplicateNo) FROM efficacy_observations eo WHERE eo.StudyID=sp.StudyID AND eo.StudyPointID=sp.StudyPointID AND eo.StudyOrganismID=so.StudyOrganismID AND eo.ObservationStatus IN ('submitted','reviewed','approved'))>=so.RequiredReplicates THEN 1 ELSE 0 END) complete FROM efficacy_study_points sp CROSS JOIN efficacy_study_organisms so WHERE sp.StudyID=? AND sp.PointStatus<>'waived' AND so.StudyID=?");
  $coverage->bind_param('ii',$studyId,$studyId);$coverage->execute();$stats=$coverage->get_result()->fetch_assoc();$coverage->close();
  $drafts=$conn->prepare("SELECT COUNT(*) total FROM efficacy_observations WHERE StudyID=? AND ObservationStatus IN ('draft','rejected')");$drafts->bind_param('i',$studyId);$drafts->execute();$draftCount=(int)$drafts->get_result()->fetch_assoc()['total'];$drafts->close();
  if((int)($stats['expected']??0)<=0||(int)($stats['complete']??0)!==(int)$stats['expected']||$draftCount>0)throw new RuntimeException('Every scheduled point and organism must have a submitted observation, and no draft or rejected observations may remain.');
  $update=$conn->prepare("UPDATE efficacy_studies SET StudyStatus='under_review',SubmittedBy=?,SubmittedAt=NOW() WHERE StudyID=?");$update->bind_param('ii',$userId,$studyId);$update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,ActionType,NewValue,UserID,UserName) VALUES (?,'STUDY','SUBMITTED','under_review',?,?)");$audit->bind_param('iis',$studyId,$userId,$userName);$audit->execute();$audit->close();
  $conn->commit();efficacy_review_reply(true,'Study submitted for final approval.');
 }
 if($action==='approve_study'){
  $studyStmt=$conn->prepare("SELECT StudyStatus,SubmittedBy FROM efficacy_studies WHERE StudyID=? FOR UPDATE");$studyStmt->bind_param('i',$studyId);$studyStmt->execute();$study=$studyStmt->get_result()->fetch_assoc();$studyStmt->close();
  if(!$study||$study['StudyStatus']!=='under_review')throw new RuntimeException('Only a study under review can be approved.');
  if((int)($study['SubmittedBy']??0)===$userId)throw new RuntimeException('A different authorised user must approve this study.');
  $coverage=$conn->prepare("SELECT COUNT(*) expected, SUM(CASE WHEN (SELECT COUNT(DISTINCT eo.ReplicateNo) FROM efficacy_observations eo WHERE eo.StudyID=sp.StudyID AND eo.StudyPointID=sp.StudyPointID AND eo.StudyOrganismID=so.StudyOrganismID AND eo.ObservationStatus='approved')>=so.RequiredReplicates THEN 1 ELSE 0 END) complete FROM efficacy_study_points sp CROSS JOIN efficacy_study_organisms so WHERE sp.StudyID=? AND sp.PointStatus<>'waived' AND so.StudyID=?");$coverage->bind_param('ii',$studyId,$studyId);$coverage->execute();$stats=$coverage->get_result()->fetch_assoc();$coverage->close();
  $unapproved=$conn->prepare("SELECT COUNT(*) total FROM efficacy_observations WHERE StudyID=? AND ObservationStatus<>'approved'");$unapproved->bind_param('i',$studyId);$unapproved->execute();$unapprovedCount=(int)$unapproved->get_result()->fetch_assoc()['total'];$unapproved->close();
  if((int)($stats['expected']??0)<=0||(int)($stats['complete']??0)!==(int)$stats['expected']||$unapprovedCount>0)throw new RuntimeException('All scheduled organism observations must be approved before the study can be approved.');
  $update=$conn->prepare("UPDATE efficacy_studies SET StudyStatus='approved',ApprovedBy=?,ApprovedAt=NOW() WHERE StudyID=?");$update->bind_param('ii',$userId,$studyId);$update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,ActionType,NewValue,UserID,UserName) VALUES (?,'STUDY','APPROVED','approved',?,?)");$audit->bind_param('iis',$studyId,$userId,$userName);$audit->execute();$audit->close();
  $conn->commit();efficacy_review_reply(true,'Efficacy study approved. The report can now be emailed.');
 }
 throw new RuntimeException('Unsupported review action.');
}catch(Throwable $e){@$conn->rollback();error_log('Efficacy review: '.$e->getMessage());efficacy_review_reply(false,$e->getMessage(),422);}
