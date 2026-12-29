<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/../db_connection.php';
require_once __DIR__.'/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
function efficacy_study_reply($ok,$message,$data=[],$status=200){http_response_code($status);echo json_encode(array_merge(['success'=>$ok,'message'=>$message],$data));exit;}
$userId=(int)($_SESSION['UserID']??0);$userName=trim((string)($_SESSION['full_name']??$_SESSION['User_name']??$_SESSION['username']??''));
if($userId<=0)efficacy_study_reply(false,'Session expired.',[],401);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')efficacy_study_reply(false,'POST method required.',[],405);
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_studies.php')&&$userId!==1)efficacy_study_reply(false,'Not authorised.',[],403);
try{
 $testId=(int)($_POST['test_id']??0);$methodId=(int)($_POST['method_id']??0);$scheduleId=(int)($_POST['schedule_id']??0);$startDate=trim((string)($_POST['study_start_date']??''));
 $date=DateTime::createFromFormat('Y-m-d',$startDate);
 if($testId<=0||$methodId<=0||$scheduleId<=0||!$date||$date->format('Y-m-d')!==$startDate)throw new RuntimeException('Select a registered test, approved method, approved schedule and valid study start date.');
 $testStmt=$conn->prepare("SELECT st.TestID,st.SampleID,st.StandardID FROM sample_tests st WHERE st.TestID=? LIMIT 1");$testStmt->bind_param('i',$testId);$testStmt->execute();$test=$testStmt->get_result()->fetch_assoc();$testStmt->close();if(!$test)throw new RuntimeException('The selected sample test was not found.');
 $methodStmt=$conn->prepare("SELECT MethodCode,MethodName,StandardReference,RevisionNo,MethodStatus,EffectiveFrom,EffectiveTo FROM efficacy_methods WHERE MethodID=? LIMIT 1");$methodStmt->bind_param('i',$methodId);$methodStmt->execute();$method=$methodStmt->get_result()->fetch_assoc();$methodStmt->close();
 if(!$method||$method['MethodStatus']!=='approved')throw new RuntimeException('The selected method is not approved.');
 if(($method['EffectiveFrom']!==null&&$startDate<$method['EffectiveFrom'])||($method['EffectiveTo']!==null&&$startDate>$method['EffectiveTo']))throw new RuntimeException('The selected method is not effective on the study start date.');
 $scheduleStmt=$conn->prepare("SELECT ScheduleCode,ScheduleName,RevisionNo,ScheduleStatus,MethodID,EffectiveFrom,EffectiveTo FROM efficacy_schedules WHERE ScheduleID=? LIMIT 1");$scheduleStmt->bind_param('i',$scheduleId);$scheduleStmt->execute();$schedule=$scheduleStmt->get_result()->fetch_assoc();$scheduleStmt->close();
 if(!$schedule||$schedule['ScheduleStatus']!=='approved'||(int)$schedule['MethodID']!==$methodId)throw new RuntimeException('Select an approved schedule belonging to the selected method.');
 if(($schedule['EffectiveFrom']!==null&&$startDate<$schedule['EffectiveFrom'])||($schedule['EffectiveTo']!==null&&$startDate>$schedule['EffectiveTo']))throw new RuntimeException('The selected schedule is not effective on the study start date.');
 $pointsStmt=$conn->prepare("SELECT SchedulePointID,PointCode,PointLabel,DayOffset FROM efficacy_schedule_points WHERE ScheduleID=? ORDER BY DayOffset ASC");$pointsStmt->bind_param('i',$scheduleId);$pointsStmt->execute();$points=$pointsStmt->get_result()->fetch_all(MYSQLI_ASSOC);$pointsStmt->close();
 $organismsStmt=$conn->prepare("SELECT MethodOrganismID,OrganismCode,OrganismName,DisplayOrder,RequiredReplicates FROM efficacy_method_organisms WHERE MethodID=? AND IsActive=1 ORDER BY DisplayOrder,OrganismName");$organismsStmt->bind_param('i',$methodId);$organismsStmt->execute();$organisms=$organismsStmt->get_result()->fetch_all(MYSQLI_ASSOC);$organismsStmt->close();
 if(!$points||!$organisms)throw new RuntimeException('The approved method must have organisms and the schedule must have observation points.');
 $conn->begin_transaction();
 $studyCode='EFF-'.date('Ymd').'-'.$testId.'-'.substr(str_replace('.','',(string)microtime(true)),-6);
 $insert=$conn->prepare("INSERT INTO efficacy_studies (StudyCode,TestID,SampleID,MethodID,ScheduleID,MethodRevisionNo,ScheduleRevisionNo,MethodCodeSnapshot,MethodNameSnapshot,StandardReferenceSnapshot,ScheduleCodeSnapshot,ScheduleNameSnapshot,StudyStartDate,StudyStatus,CreatedBy) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'in_progress',?)");
 $insert->bind_param('sisiiiissssssi',$studyCode,$testId,$test['SampleID'],$methodId,$scheduleId,$method['RevisionNo'],$schedule['RevisionNo'],$method['MethodCode'],$method['MethodName'],$method['StandardReference'],$schedule['ScheduleCode'],$schedule['ScheduleName'],$startDate,$userId);
 $insert->execute();$studyId=(int)$insert->insert_id;$insert->close();
 $pointInsert=$conn->prepare("INSERT INTO efficacy_study_points (StudyID,SourceSchedulePointID,PointCode,PointLabel,DayOffset,DueDate) VALUES (?,?,?,?,?,?)");
 foreach($points as $point){$offset=(int)$point['DayOffset'];$due=clone $date;$due->modify('+'.$offset.' days');$dueDate=$due->format('Y-m-d');$pointInsert->bind_param('iissis',$studyId,$point['SchedulePointID'],$point['PointCode'],$point['PointLabel'],$offset,$dueDate);$pointInsert->execute();}
 $pointInsert->close();
 $organismMap=[];$orgInsert=$conn->prepare("INSERT INTO efficacy_study_organisms (StudyID,SourceMethodOrganismID,OrganismCode,OrganismName,DisplayOrder,RequiredReplicates) VALUES (?,?,?,?,?,?)");
 foreach($organisms as $organism){$orgInsert->bind_param('iissii',$studyId,$organism['MethodOrganismID'],$organism['OrganismCode'],$organism['OrganismName'],$organism['DisplayOrder'],$organism['RequiredReplicates']);$orgInsert->execute();$organismMap[(int)$organism['MethodOrganismID']]=(int)$orgInsert->insert_id;}
 $orgInsert->close();
 $paramsStmt=$conn->prepare("SELECT MethodParameterID,ParameterCode,ParameterName,ValueType,UnitOfMeasure,IsMandatory,DayOffset,DisplayOrder FROM efficacy_method_parameters WHERE MethodID=? AND IsActive=1 ORDER BY DisplayOrder,ParameterName");$paramsStmt->bind_param('i',$methodId);$paramsStmt->execute();$methodParams=$paramsStmt->get_result()->fetch_all(MYSQLI_ASSOC);$paramsStmt->close();
 $scheduleDays=array_map(static function($point){return (int)$point['DayOffset'];},$points);
 foreach($methodParams as $methodParameter){if($methodParameter['DayOffset']!==null&&!in_array((int)$methodParameter['DayOffset'],$scheduleDays,true))throw new RuntimeException('Method parameter '.$methodParameter['ParameterName'].' is assigned to Day '.(int)$methodParameter['DayOffset'].', which is not included in the selected schedule.');}
 $paramInsert=$conn->prepare("INSERT INTO efficacy_study_parameters (StudyID,SourceMethodParameterID,ParameterCode,ParameterName,ValueType,UnitOfMeasure,IsMandatory,DayOffset,DisplayOrder) VALUES (?,?,?,?,?,?,?,?,?)");
 foreach($methodParams as $p){$paramInsert->bind_param('iissssiii',$studyId,$p['MethodParameterID'],$p['ParameterCode'],$p['ParameterName'],$p['ValueType'],$p['UnitOfMeasure'],$p['IsMandatory'],$p['DayOffset'],$p['DisplayOrder']);$paramInsert->execute();}
 $paramInsert->close();
 $criteriaStmt=$conn->prepare("SELECT MethodOrganismID,DayOffset,MinimumLogReduction,MaximumLogReduction,ComparisonRule,CriterionText FROM efficacy_acceptance_criteria WHERE MethodID=? AND IsActive=1");
 $criteriaStmt->bind_param('i',$methodId);$criteriaStmt->execute();$criteria=$criteriaStmt->get_result()->fetch_all(MYSQLI_ASSOC);$criteriaStmt->close();
 $criteriaInsert=$conn->prepare("INSERT INTO efficacy_acceptance_criteria_snapshots (StudyID,StudyOrganismID,DayOffset,MinimumLogReduction,MaximumLogReduction,ComparisonRule,CriterionText) VALUES (?,?,?,?,?,?,?)");
 foreach($criteria as $criterion){$studyOrganismId=$criterion['MethodOrganismID']===null?null:($organismMap[(int)$criterion['MethodOrganismID']]??null);$day=$criterion['DayOffset']===null?null:(int)$criterion['DayOffset'];$min=$criterion['MinimumLogReduction'];$max=$criterion['MaximumLogReduction'];$rule=$criterion['ComparisonRule'];$text=$criterion['CriterionText'];$criteriaInsert->bind_param('iiiddss',$studyId,$studyOrganismId,$day,$min,$max,$rule,$text);$criteriaInsert->execute();}
 $criteriaInsert->close();
 $audit=$conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,ActionType,NewValue,UserID,UserName) VALUES (?,'STUDY','CREATED',?,?,?)");$summary=json_encode(['method_id'=>$methodId,'schedule_id'=>$scheduleId,'point_count'=>count($points),'organism_count'=>count($organisms)]);$audit->bind_param('isis',$studyId,$summary,$userId,$userName);$audit->execute();$audit->close();
 $conn->commit();efficacy_study_reply(true,'Efficacy study created with a fixed schedule, method, organism and parameter snapshot.',['study_id'=>$studyId,'study_code'=>$studyCode]);
}catch(Throwable $e){@$conn->rollback();error_log('Create efficacy study: '.$e->getMessage());efficacy_study_reply(false,$e->getMessage(),[],422);}
