<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/../db_connection.php';
require_once __DIR__.'/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
function efficacy_schedule_reply($ok,$message,$status=200){http_response_code($status);echo json_encode(['success'=>$ok,'message'=>$message]);exit;}
$userId=(int)($_SESSION['UserID']??0);$userName=trim((string)($_SESSION['full_name']??$_SESSION['User_name']??$_SESSION['username']??''));
if($userId<=0){efficacy_schedule_reply(false,'Session expired.',401);}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){efficacy_schedule_reply(false,'POST method required.',405);}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_schedules.php')&&$userId!==1){efficacy_schedule_reply(false,'Not authorised.',403);}
try{
 $action=trim((string)($_POST['action']??'create'));
 if($action==='retire'){
  $stmt=$conn->prepare("SELECT ScheduleStatus FROM efficacy_schedules WHERE ScheduleID=? LIMIT 1");$stmt->bind_param('i',$scheduleId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
  if(!$row||$row['ScheduleStatus']!=='approved')throw new RuntimeException('Only an approved schedule revision can be retired.');
  $conn->begin_transaction();
  $update=$conn->prepare("UPDATE efficacy_schedules SET ScheduleStatus='retired' WHERE ScheduleID=? AND ScheduleStatus='approved'");$update->bind_param('i',$scheduleId);$update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,OldStatus,NewStatus,Details,UserID,UserName) VALUES ('SCHEDULE',?,'RETIRED','approved','retired','Retired schedule revision for future study selection.',?,?)");$audit->bind_param('iis',$scheduleId,$userId,$userName);$audit->execute();$audit->close();
  $conn->commit();efficacy_schedule_reply(true,'Schedule revision retired. Existing studies retain their snapshots.');
 }
 if(in_array($action,['submit','approve'],true)){
  $scheduleId=(int)($_POST['schedule_id']??0);
  $stmt=$conn->prepare("SELECT ScheduleStatus,SubmittedBy FROM efficacy_schedules WHERE ScheduleID=? LIMIT 1");$stmt->bind_param('i',$scheduleId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
  if(!$row)throw new RuntimeException('Schedule revision not found.');
  $old=$row['ScheduleStatus'];
  if($action==='submit'&&$old==='draft')$new='under_review';
  elseif($action==='approve'&&$old==='under_review'){$new='approved';if((int)($row['SubmittedBy']??0)===$userId)throw new RuntimeException('A different authorised user must approve this schedule revision.');}
  else throw new RuntimeException('The schedule cannot perform that action from its current status.');
  $check=$conn->prepare("SELECT COUNT(*) total, SUM(DayOffset=0) has_day_zero FROM efficacy_schedule_points WHERE ScheduleID=?");$check->bind_param('i',$scheduleId);$check->execute();$pointStats=$check->get_result()->fetch_assoc();$check->close();
  if((int)$pointStats['total']<1||(int)$pointStats['has_day_zero']<1)throw new RuntimeException('The schedule must contain Day 0 and at least one observation point.');
  $conn->begin_transaction();
  $userColumn=$new==='approved'?'ApprovedBy':'SubmittedBy';$timeColumn=$new==='approved'?'ApprovedAt':'SubmittedAt';
  $update=$conn->prepare("UPDATE efficacy_schedules SET ScheduleStatus=?,{$userColumn}=?,{$timeColumn}=NOW() WHERE ScheduleID=? AND ScheduleStatus=?");$update->bind_param('siis',$new,$userId,$scheduleId,$old);$update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,OldStatus,NewStatus,Details,UserID,UserName) VALUES ('SCHEDULE',?,?,?,?,?,?,?)");
  $details=$action==='approve'?'Approved observation schedule revision.':'Submitted observation schedule revision for approval.';
  $audit->bind_param('issssis',$scheduleId,$action,$old,$new,$details,$userId,$userName);$audit->execute();$audit->close();
  $conn->commit();efficacy_schedule_reply(true,'Schedule revision '.$new.'.');
 }
 if($action!=='create')throw new RuntimeException('Unsupported action.');
 $code=strtoupper(trim((string)($_POST['schedule_code']??'')));$name=trim((string)($_POST['schedule_name']??''));$methodId=(int)($_POST['method_id']??0);
 $effectiveFrom=trim((string)($_POST['effective_from']??''));$effectiveTo=trim((string)($_POST['effective_to']??''));
 foreach([$effectiveFrom,$effectiveTo] as $dateValue){if($dateValue!==''&&(!DateTime::createFromFormat('Y-m-d',$dateValue)||DateTime::createFromFormat('Y-m-d',$dateValue)->format('Y-m-d')!==$dateValue))throw new RuntimeException('Invalid schedule effective date.');}
 if($effectiveFrom!==''&&$effectiveTo!==''&&$effectiveTo<$effectiveFrom)throw new RuntimeException('Effective-to date cannot be earlier than effective-from date.');
 $effectiveFrom=$effectiveFrom===''?null:$effectiveFrom;$effectiveTo=$effectiveTo===''?null:$effectiveTo;
 if($code===''||$name===''||$methodId<=0)throw new RuntimeException('Schedule code, name and approved method are required.');
 if(!preg_match('/^[A-Z0-9._-]{2,80}$/',$code))throw new RuntimeException('Invalid schedule code.');
 $method=$conn->prepare("SELECT MethodCode,MethodName,MethodStatus FROM efficacy_methods WHERE MethodID=? LIMIT 1");$method->bind_param('i',$methodId);$method->execute();$methodRow=$method->get_result()->fetch_assoc();$method->close();
 if(!$methodRow||$methodRow['MethodStatus']!=='approved')throw new RuntimeException('Select an approved efficacy method.');
 $raw=trim((string)($_POST['day_offsets']??''));$parts=preg_split('/[,;\s]+/',$raw,-1,PREG_SPLIT_NO_EMPTY);$days=[];
 foreach($parts as $part){if(!ctype_digit($part))throw new RuntimeException('Observation day offsets must be whole non-negative numbers.');$day=(int)$part;if($day>3650)throw new RuntimeException('Observation day offsets cannot exceed 3650 days.');$days[$day]=$day;}
 $days=array_values($days);sort($days,SORT_NUMERIC);if(!$days||$days[0]!==0)throw new RuntimeException('Day 0 must be included in every schedule.');
 $conn->begin_transaction();
 $rev=$conn->prepare("SELECT COALESCE(MAX(RevisionNo),0)+1 NextRevision FROM efficacy_schedules WHERE ScheduleCode=?");$rev->bind_param('s',$code);$rev->execute();$revision=(int)$rev->get_result()->fetch_assoc()['NextRevision'];$rev->close();
 $insert=$conn->prepare("INSERT INTO efficacy_schedules (MethodID,ScheduleCode,ScheduleName,RevisionNo,ScheduleStatus,CreatedBy,EffectiveFrom,EffectiveTo) VALUES (?,?,?,?,'draft',?,?,?)");$insert->bind_param('issiiss',$methodId,$code,$name,$revision,$userId,$effectiveFrom,$effectiveTo);$insert->execute();$scheduleId=(int)$insert->insert_id;$insert->close();
 $pointStmt=$conn->prepare("INSERT INTO efficacy_schedule_points (ScheduleID,PointCode,PointLabel,DayOffset,DisplayOrder) VALUES (?,?,?,?,?)");
 foreach($days as $index=>$day){$pointCode='D'.$day;$pointLabel='Day '.$day;$pointStmt->bind_param('issii',$scheduleId,$pointCode,$pointLabel,$day,$index);$pointStmt->execute();}
 $pointStmt->close();
 $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,NewStatus,Details,UserID,UserName) VALUES ('SCHEDULE',?,'CREATED','draft',?,?,?)");
 $details='Created schedule revision '.$revision.' with '.count($days).' observation points: '.implode(', ',$days).'.';$audit->bind_param('isis',$scheduleId,$details,$userId,$userName);$audit->execute();$audit->close();
 $conn->commit();efficacy_schedule_reply(true,'Schedule revision '.$revision.' saved as draft.');
}catch(Throwable $e){@$conn->rollback();error_log('Efficacy schedule save: '.$e->getMessage());efficacy_schedule_reply(false,$e->getMessage(),422);}
