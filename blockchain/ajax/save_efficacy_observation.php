<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/../db_connection.php';
require_once __DIR__.'/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
function efficacy_observation_reply($ok,$message,$extra=[],$status=200){http_response_code($status);echo json_encode(array_merge(['success'=>$ok,'message'=>$message],$extra));exit;}
$userId=(int)($_SESSION['UserID']??0);$userName=trim((string)($_SESSION['full_name']??$_SESSION['User_name']??$_SESSION['username']??''));
if($userId<=0)efficacy_observation_reply(false,'Session expired.',[],401);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')efficacy_observation_reply(false,'POST method required.',[],405);
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_observation_entry.php')&&$userId!==1)efficacy_observation_reply(false,'Not authorised.',[],403);
try{
 $studyId=(int)($_POST['study_id']??0);$pointId=(int)($_POST['study_point_id']??0);$organismId=(int)($_POST['study_organism_id']??0);$replicate=(int)($_POST['replicate_no']??1);$action=trim((string)($_POST['action']??'save'));
 if($studyId<=0||$pointId<=0||$organismId<=0||$replicate<1||$replicate>100||!in_array($action,['save','submit'],true))throw new RuntimeException('Select a study, observation point, organism and valid replicate number.');
 $studyStmt=$conn->prepare("SELECT StudyStartDate,StudyStatus FROM efficacy_studies WHERE StudyID=? LIMIT 1");$studyStmt->bind_param('i',$studyId);$studyStmt->execute();$study=$studyStmt->get_result()->fetch_assoc();$studyStmt->close();
 if(!$study||$study['StudyStatus']!=='in_progress')throw new RuntimeException('The study is not open for observation entry.');
 $pointStmt=$conn->prepare("SELECT StudyPointID,DayOffset,DueDate,PointStatus FROM efficacy_study_points WHERE StudyPointID=? AND StudyID=? LIMIT 1");$pointStmt->bind_param('ii',$pointId,$studyId);$pointStmt->execute();$point=$pointStmt->get_result()->fetch_assoc();$pointStmt->close();if(!$point)throw new RuntimeException('The observation point does not belong to this study.');if($point['PointStatus']==='waived')throw new RuntimeException('This observation period was waived by an approved schedule amendment and is closed to new entries.');
 $pendingAmendment=$conn->prepare("SELECT 1 FROM efficacy_study_amendments a INNER JOIN efficacy_schedule_points nsp ON nsp.ScheduleID=a.NewScheduleID AND nsp.DayOffset=? WHERE a.StudyID=? AND a.AmendmentStatus='pending' LIMIT 1");$pendingDay=(int)$point['DayOffset'];$pendingAmendment->bind_param('ii',$pendingDay,$studyId);$pendingAmendment->execute();$periodRetained=$pendingAmendment->get_result()->num_rows>0;$pendingAmendment->close();if(!$periodRetained&&$conn->query("SELECT 1 FROM efficacy_study_amendments WHERE StudyID=".(int)$studyId." AND AmendmentStatus='pending' LIMIT 1")->num_rows>0)throw new RuntimeException('This period is being removed by a pending schedule amendment. New observations are paused until the amendment is reviewed.');
 $orgStmt=$conn->prepare("SELECT StudyOrganismID,OrganismName FROM efficacy_study_organisms WHERE StudyOrganismID=? AND StudyID=? LIMIT 1");$orgStmt->bind_param('ii',$organismId,$studyId);$orgStmt->execute();$organism=$orgStmt->get_result()->fetch_assoc();$orgStmt->close();if(!$organism)throw new RuntimeException('The organism does not belong to this study.');
 $qualifier=trim((string)($_POST['count_qualifier']??'exact'));$allowedQualifiers=['exact','below_detection','not_detected','too_numerous','not_applicable'];if(!in_array($qualifier,$allowedQualifiers,true))throw new RuntimeException('Invalid count qualifier.');
 $countRaw=trim((string)($_POST['count_value']??''));$limitRaw=trim((string)($_POST['detection_limit']??''));if($countRaw!==''&&!is_numeric($countRaw))throw new RuntimeException('Microbial count must be numeric.');if($limitRaw!==''&&!is_numeric($limitRaw))throw new RuntimeException('Detection limit must be numeric.');$countValue=$countRaw===''?null:(float)$countRaw;$detectionLimit=$limitRaw===''?null:(float)$limitRaw;
 if($countValue!==null&&(!is_finite($countValue)||$countValue<0))throw new RuntimeException('Microbial count must be a non-negative number.');
 if($detectionLimit!==null&&(!is_finite($detectionLimit)||$detectionLimit<=0))throw new RuntimeException('Detection limit must be greater than zero.');
 if($qualifier==='exact'&&$countValue===null)throw new RuntimeException('Enter the observed count for an exact-count result.');
 if(in_array($qualifier,['below_detection','not_detected'],true)&&$detectionLimit===null)throw new RuntimeException('Enter the method-defined detection limit for this count qualifier.');
 if($qualifier==='not_applicable'){$countValue=null;$detectionLimit=null;}
 $observedRaw=trim((string)($_POST['observed_at']??''));$observedAt=$observedRaw!==''?str_replace('T',' ',$observedRaw).(strlen($observedRaw)===16?':00':''):date('Y-m-d H:i:s');
 $observedDate=DateTime::createFromFormat('Y-m-d H:i:s',$observedAt);if(!$observedDate||$observedDate->format('Y-m-d H:i:s')!==$observedAt)throw new RuntimeException('Enter a valid observation date and time.');
 $unit=trim((string)($_POST['count_unit']??''));$notes=trim((string)($_POST['observation_notes']??''));if($qualifier!=='not_applicable'&&$unit==='')throw new RuntimeException('Enter the microbial count unit for this observation.');
 if(substr($observedAt,0,10)!==$point['DueDate']&&$notes==='')throw new RuntimeException('The actual observation date differs from the scheduled due date. Enter a note explaining the deviation.');
 $logReduction=null;$calculationStatus='Awaiting baseline';
 if((int)$point['DayOffset']===0&&$qualifier==='exact'&&$countValue!==null&&$countValue>0){$logReduction=0.0;$calculationStatus='Baseline';}
 elseif((int)$point['DayOffset']>0&&$qualifier==='exact'&&$countValue!==null&&$countValue>0){
  $base=$conn->prepare("SELECT CountValue FROM efficacy_observations eo INNER JOIN efficacy_study_points sp ON sp.StudyPointID=eo.StudyPointID WHERE eo.StudyID=? AND eo.StudyOrganismID=? AND eo.ReplicateNo=? AND sp.DayOffset=0 AND eo.CountQualifier='exact' AND eo.CountValue>0 AND eo.ObservationStatus IN ('submitted','reviewed','approved') ORDER BY eo.ObservationID DESC LIMIT 1");
  $base->bind_param('iii',$studyId,$organismId,$replicate);$base->execute();$baselineRow=$base->get_result()->fetch_assoc();$base->close();
  if($baselineRow){$logReduction=log10((float)$baselineRow['CountValue'])-log10($countValue);$calculationStatus='Calculated from matching Day 0 replicate';}
  else{$calculationStatus='Not calculated: matching exact Day 0 baseline unavailable';}
 }elseif($qualifier!=='exact'){$calculationStatus='Not calculated: method-specific qualifier/detection rule required';}
 elseif($countValue===0.0){$calculationStatus='Not calculated: zero count requires method-specific detection-limit rule';}
 $valuesInput=$_POST['values']??[];if(!is_array($valuesInput))$valuesInput=[];
 $paramsStmt=$conn->prepare("SELECT StudyParameterID,ParameterName,ValueType,IsMandatory,UnitOfMeasure,DayOffset FROM efficacy_study_parameters WHERE StudyID=? ORDER BY DisplayOrder");$paramsStmt->bind_param('i',$studyId);$paramsStmt->execute();$parameters=$paramsStmt->get_result()->fetch_all(MYSQLI_ASSOC);$paramsStmt->close();
 $validatedValues=[];
 foreach($parameters as $parameter){$id=(int)$parameter['StudyParameterID'];$raw=isset($valuesInput[$id])?trim((string)$valuesInput[$id]):'';$applies=$parameter['DayOffset']===null||(int)$parameter['DayOffset']===(int)$point['DayOffset'];if(!$applies&&$raw!=='')throw new RuntimeException('Parameter '.$parameter['ParameterName'].' is not applicable to this observation day.');if(!$applies)continue;if($raw===''&&(int)$parameter['IsMandatory']===1&&$action==='submit')throw new RuntimeException('Complete required parameter: '.$parameter['ParameterName']);if($raw==='')continue;if($parameter['ValueType']==='numeric'){if(!is_numeric($raw)||!is_finite((float)$raw))throw new RuntimeException('Enter a valid numeric value for '.$parameter['ParameterName']);$validatedValues[]=['id'=>$id,'numeric'=>(float)$raw,'text'=>null,'unit'=>$parameter['UnitOfMeasure']];}else{$validatedValues[]=['id'=>$id,'numeric'=>null,'text'=>$raw,'unit'=>$parameter['UnitOfMeasure']];}}
 $newStatus=$action==='submit'?'submitted':'draft';
 $conn->begin_transaction();
 $existingStmt=$conn->prepare("SELECT ObservationID,ObservationStatus,EnteredBy,CountValue,CountQualifier FROM efficacy_observations WHERE StudyPointID=? AND StudyOrganismID=? AND ReplicateNo=? FOR UPDATE");$existingStmt->bind_param('iii',$pointId,$organismId,$replicate);$existingStmt->execute();$existing=$existingStmt->get_result()->fetch_assoc();$existingStmt->close();
 if($existing&&(!in_array($existing['ObservationStatus'],['draft','rejected'],true)||(int)$existing['EnteredBy']!==$userId))throw new RuntimeException('This observation has already been submitted or is owned by another analyst. Contact the reviewer for a controlled correction.');
 if($existing){
  $observationId=(int)$existing['ObservationID'];$update=$conn->prepare("UPDATE efficacy_observations SET ObservedAt=?,CountValue=?,CountQualifier=?,DetectionLimit=?,CountUnit=?,CalculatedLogReduction=?,CalculationStatus=?,ObservationNotes=?,ObservationStatus=?,ReviewedBy=NULL,ReviewedAt=NULL,ApprovedBy=NULL,ApprovedAt=NULL,EnteredAt=NOW() WHERE ObservationID=?");
  $update->bind_param('sdsdsdsssi',$observedAt,$countValue,$qualifier,$detectionLimit,$unit,$logReduction,$calculationStatus,$notes,$newStatus,$observationId);$update->execute();$update->close();
  $conn->query("DELETE FROM efficacy_observation_values WHERE ObservationID=".(int)$observationId);
 }else{
  $insert=$conn->prepare("INSERT INTO efficacy_observations (StudyID,StudyPointID,StudyOrganismID,ReplicateNo,ObservedAt,CountValue,CountQualifier,DetectionLimit,CountUnit,CalculatedLogReduction,CalculationStatus,ObservationNotes,ObservationStatus,EnteredBy) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
  $insert->bind_param('iiiisdsdsdsssi',$studyId,$pointId,$organismId,$replicate,$observedAt,$countValue,$qualifier,$detectionLimit,$unit,$logReduction,$calculationStatus,$notes,$newStatus,$userId);$insert->execute();$observationId=(int)$insert->insert_id;$insert->close();
 }
 if($validatedValues){$valueInsert=$conn->prepare("INSERT INTO efficacy_observation_values (ObservationID,StudyParameterID,NumericValue,TextValue,UnitOfMeasure) VALUES (?,?,?,?,?)");foreach($validatedValues as $value){$valueInsert->bind_param('iidss',$observationId,$value['id'],$value['numeric'],$value['text'],$value['unit']);$valueInsert->execute();}$valueInsert->close();}
 $oldJson=$existing?json_encode($existing):null;$newJson=json_encode(['point_id'=>$pointId,'organism_id'=>$organismId,'replicate'=>$replicate,'count'=>$countValue,'qualifier'=>$qualifier,'log_reduction'=>$logReduction,'status'=>$newStatus,'values'=>$validatedValues]);
 $audit=$conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,EntityID,ActionType,OldValue,NewValue,Reason,UserID,UserName) VALUES (?,'OBSERVATION',?,?,?,?,?,?,?)");$auditAction=$action==='submit'?'OBSERVATION_SUBMITTED':'OBSERVATION_SAVED';$audit->bind_param('iissssis',$studyId,$observationId,$auditAction,$oldJson,$newJson,$notes,$userId,$userName);$audit->execute();$audit->close();
 $conn->commit();efficacy_observation_reply(true,$action==='submit'?'Observation submitted for review.':'Observation draft saved.',['observation_id'=>$observationId]);
}catch(Throwable $e){@$conn->rollback();error_log('Efficacy observation save: '.$e->getMessage());efficacy_observation_reply(false,$e->getMessage(),[],422);}
