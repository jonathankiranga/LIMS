<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/../db_connection.php';
require_once __DIR__.'/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
function efficacy_criterion_reply($ok,$message,$status=200){http_response_code($status);echo json_encode(['success'=>$ok,'message'=>$message]);exit;}
$userId=(int)($_SESSION['UserID']??0);$userName=trim((string)($_SESSION['full_name']??$_SESSION['User_name']??$_SESSION['username']??''));
if($userId<=0)efficacy_criterion_reply(false,'Session expired.',401);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')efficacy_criterion_reply(false,'POST method required.',405);
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_acceptance_criteria.php')&&$userId!==1)efficacy_criterion_reply(false,'Not authorised.',403);
try{
 $methodId=(int)($_POST['method_id']??0);$organismId=(int)($_POST['method_organism_id']??0);$dayRaw=trim((string)($_POST['day_offset']??''));$rule=trim((string)($_POST['comparison_rule']??''));$minRaw=trim((string)($_POST['minimum_log_reduction']??''));$maxRaw=trim((string)($_POST['maximum_log_reduction']??''));$text=trim((string)($_POST['criterion_text']??''));
 if($methodId<=0||!in_array($rule,['minimum','maximum','range','informational'],true))throw new RuntimeException('Select a method and valid comparison rule.');
 $m=$conn->prepare("SELECT MethodStatus FROM efficacy_methods WHERE MethodID=? LIMIT 1");$m->bind_param('i',$methodId);$m->execute();$method=$m->get_result()->fetch_assoc();$m->close();if(!$method||$method['MethodStatus']!=='draft')throw new RuntimeException('Acceptance criteria can only be added to a draft method revision.');
 $organismValue=$organismId>0?$organismId:null;
 if($organismValue!==null){$o=$conn->prepare("SELECT MethodOrganismID FROM efficacy_method_organisms WHERE MethodOrganismID=? AND MethodID=? LIMIT 1");$o->bind_param('ii',$organismValue,$methodId);$o->execute();$valid=$o->get_result()->num_rows>0;$o->close();if(!$valid)throw new RuntimeException('The selected organism does not belong to this method.');}
 $dayValue=$dayRaw===''?null:(int)$dayRaw;if($dayValue!==null&&($dayValue<0||$dayValue>3650))throw new RuntimeException('Observation day must be between 0 and 3650.');
 if(($minRaw!==''&&!is_numeric($minRaw))||($maxRaw!==''&&!is_numeric($maxRaw)))throw new RuntimeException('Acceptance limits must be numeric.');$min=$minRaw===''?null:(float)$minRaw;$max=$maxRaw===''?null:(float)$maxRaw;if(($min!==null&&!is_finite($min))||($max!==null&&!is_finite($max)))throw new RuntimeException('Acceptance limits must be finite numbers.');
 if($rule==='minimum'&&$min===null)throw new RuntimeException('Minimum log reduction is required for this rule.');
 if($rule==='maximum'&&$max===null)throw new RuntimeException('Maximum log reduction is required for this rule.');
 if($rule==='range'&&($min===null||$max===null||$min>$max))throw new RuntimeException('A valid minimum and maximum are required for the range rule.');
 if(($min!==null&&$min<0)||($max!==null&&$max<0))throw new RuntimeException('Log reduction criteria cannot be negative.');
 $check=$conn->prepare("SELECT CriterionID FROM efficacy_acceptance_criteria WHERE MethodID=? AND (MethodOrganismID <=> ?) AND (DayOffset <=> ?) LIMIT 1");$check->bind_param('iii',$methodId,$organismValue,$dayValue);$check->execute();$exists=$check->get_result()->num_rows>0;$check->close();if($exists)throw new RuntimeException('A criterion already exists for this method, organism and observation day.');
 $conn->begin_transaction();
 $insert=$conn->prepare("INSERT INTO efficacy_acceptance_criteria (MethodID,MethodOrganismID,DayOffset,MinimumLogReduction,MaximumLogReduction,ComparisonRule,CriterionText) VALUES (?,?,?,?,?,?,?)");
 $insert->bind_param('iiiddss',$methodId,$organismValue,$dayValue,$min,$max,$rule,$text);$insert->execute();$criterionId=(int)$insert->insert_id;$insert->close();
 $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,NewStatus,Details,UserID,UserName) VALUES ('CRITERION',?,'CREATED','draft',?,?,?)");
 $details=json_encode(['method_id'=>$methodId,'organism_id'=>$organismValue,'day_offset'=>$dayValue,'rule'=>$rule,'minimum'=>$min,'maximum'=>$max,'text'=>$text]);$audit->bind_param('isis',$criterionId,$details,$userId,$userName);$audit->execute();$audit->close();
 $conn->commit();efficacy_criterion_reply(true,'Acceptance criterion added to the draft method revision.');
}catch(Throwable $e){@$conn->rollback();error_log('Efficacy criterion save: '.$e->getMessage());efficacy_criterion_reply(false,$e->getMessage(),422);}
