<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');
function efficacy_method_reply($ok,$message,$code=200){http_response_code($code);echo json_encode(['success'=>$ok,'message'=>$message]);exit;}
$userId=(int)($_SESSION['UserID']??0);
$userName=trim((string)($_SESSION['full_name']??$_SESSION['User_name']??$_SESSION['username']??''));
if($userId<=0){efficacy_method_reply(false,'Session expired.',401);}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){efficacy_method_reply(false,'POST method required.',405);}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_methods.php')&&$userId!==1){efficacy_method_reply(false,'Not authorised.',403);}
$action=trim((string)($_POST['action']??'create'));
try{
 if($action==='retire'){
  $stmt=$conn->prepare("SELECT MethodStatus FROM efficacy_methods WHERE MethodID=? LIMIT 1");$stmt->bind_param('i',$methodId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
  if(!$row||$row['MethodStatus']!=='approved')throw new RuntimeException('Only an approved method revision can be retired.');
  $conn->begin_transaction();
  $update=$conn->prepare("UPDATE efficacy_methods SET MethodStatus='retired' WHERE MethodID=? AND MethodStatus='approved'");$update->bind_param('i',$methodId);$update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,OldStatus,NewStatus,Details,UserID,UserName) VALUES ('METHOD',?,'RETIRED','approved','retired','Retired method revision for future study selection.',?,?)");$audit->bind_param('iis',$methodId,$userId,$userName);$audit->execute();$audit->close();
  $conn->commit();efficacy_method_reply(true,'Method revision retired. Existing studies retain their snapshots.');
 }
 if($action==='submit'||$action==='approve'){
  $methodId=(int)($_POST['method_id']??0);
  $stmt=$conn->prepare("SELECT MethodStatus,SubmittedBy FROM efficacy_methods WHERE MethodID=? LIMIT 1");
  $stmt->bind_param('i',$methodId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
  if(!$row){throw new RuntimeException('Method revision not found.');}
  $old=$row['MethodStatus'];
  if($action==='submit'&&$old==='draft'){$new='under_review';}
  elseif($action==='approve'&&$old==='under_review'){$new='approved';if((int)($row['SubmittedBy']??0)===$userId)throw new RuntimeException('A different authorised user must approve this method revision.');}
  else{throw new RuntimeException('This method revision cannot perform that action from its current status.');}
  if($new==='approved'){
   $count=$conn->query("SELECT COUNT(*) total FROM efficacy_method_organisms WHERE MethodID=".(int)$methodId." AND IsActive=1")->fetch_assoc();
   if((int)($count['total']??0)<1){throw new RuntimeException('Add at least one test organism before approving this method.');}
  }
  $conn->begin_transaction();
  $userColumn=$new==='approved'?'ApprovedBy':'SubmittedBy';
  $timeColumn=$new==='approved'?'ApprovedAt':'SubmittedAt';
  $sql="UPDATE efficacy_methods SET MethodStatus=?, {$userColumn}=?, {$timeColumn}=NOW() WHERE MethodID=? AND MethodStatus=?";
  $update=$conn->prepare($sql);$update->bind_param('siis',$new,$userId,$methodId,$old);$update->execute();$update->close();
  $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,OldStatus,NewStatus,Details,UserID,UserName) VALUES ('METHOD',?,?,?,?,?,?,?)");
  $details=$action==='approve'?'Approved efficacy method revision.':'Submitted efficacy method revision for approval.';
  $audit->bind_param('issssis',$methodId,$action,$old,$new,$details,$userId,$userName);$audit->execute();$audit->close();
  $conn->commit();
  efficacy_method_reply(true,'Method revision '.$new.'.');
 }
 if($action!=='create'){throw new RuntimeException('Unsupported action.');}
 $code=strtoupper(trim((string)($_POST['method_code']??'')));
 $name=trim((string)($_POST['method_name']??''));
 $reference=trim((string)($_POST['standard_reference']??''));
 $notes=trim((string)($_POST['method_notes']??''));
 $effectiveFrom=trim((string)($_POST['effective_from']??''));$effectiveTo=trim((string)($_POST['effective_to']??''));
 foreach(['effectiveFrom'=>$effectiveFrom,'effectiveTo'=>$effectiveTo] as $dateName=>$dateValue){if($dateValue!==''&&(!DateTime::createFromFormat('Y-m-d',$dateValue)||DateTime::createFromFormat('Y-m-d',$dateValue)->format('Y-m-d')!==$dateValue))throw new RuntimeException('Invalid method effective date.');}
 if($effectiveFrom!==''&&$effectiveTo!==''&&$effectiveTo<$effectiveFrom)throw new RuntimeException('Effective-to date cannot be earlier than effective-from date.');
 $effectiveFrom=$effectiveFrom===''?null:$effectiveFrom;$effectiveTo=$effectiveTo===''?null:$effectiveTo;
 if($code===''||$name===''){throw new RuntimeException('Method code and method name are required.');}
 if(!preg_match('/^[A-Z0-9._-]{2,80}$/',$code)){throw new RuntimeException('Method code may contain letters, numbers, dots, underscores and hyphens.');}
 $organismLines=preg_split('/\r\n|\r|\n/',trim((string)($_POST['organisms']??'')));
 $parameterLines=preg_split('/\r\n|\r|\n/',trim((string)($_POST['parameters']??'')));
 $organisms=[];$parameters=[];
 foreach($organismLines as $line){$line=trim($line);if($line==='')continue;$parts=array_map('trim',explode('|',$line,3));if(count($parts)<2||$parts[0]===''||$parts[1]==='')throw new RuntimeException('Each organism line must be CODE|Organism name|Required replicates.');$replicates=isset($parts[2])&&$parts[2]!==''?(int)$parts[2]:1;if($replicates<1||$replicates>100)throw new RuntimeException('Required replicates must be between 1 and 100.');$organisms[]=['code'=>$parts[0],'name'=>$parts[1],'replicates'=>$replicates];}
 foreach($parameterLines as $line){$line=trim($line);if($line==='')continue;$parts=array_map('trim',explode('|',$line,6));if(count($parts)<3||$parts[0]===''||$parts[1]===''||!in_array(strtolower($parts[2]),['numeric','text'],true))throw new RuntimeException('Each parameter line must be CODE|Name|numeric or text|Unit|mandatory 1/0|Day offset.');$mandatoryRaw=$parts[4]??'1';if($mandatoryRaw==='' )$mandatoryRaw='1';if(!in_array($mandatoryRaw,['0','1'],true))throw new RuntimeException('Parameter mandatory flag must be 1 or 0.');$mandatory=(int)$mandatoryRaw;$dayRaw=$parts[5]??'';if($dayRaw!==''&&(!ctype_digit($dayRaw)||(int)$dayRaw>3650))throw new RuntimeException('Parameter day offset must be a whole day between 0 and 3650, or blank for every observation.');$parameters[]=['code'=>$parts[0],'name'=>$parts[1],'type'=>strtolower($parts[2]),'unit'=>$parts[3]??'','mandatory'=>$mandatory,'day_offset'=>$dayRaw===''?null:(int)$dayRaw];}
 if(!$organisms){throw new RuntimeException('Enter at least one test organism.');}
 $conn->begin_transaction();
 $revStmt=$conn->prepare("SELECT COALESCE(MAX(RevisionNo),0)+1 AS NextRevision FROM efficacy_methods WHERE MethodCode=?");
 $revStmt->bind_param('s',$code);$revStmt->execute();$revision=(int)$revStmt->get_result()->fetch_assoc()['NextRevision'];$revStmt->close();
 $insert=$conn->prepare("INSERT INTO efficacy_methods (MethodCode,MethodName,StandardReference,RevisionNo,MethodStatus,MethodNotes,CreatedBy,EffectiveFrom,EffectiveTo) VALUES (?,?,?,?,'draft',?,?,?,?)");
 $insert->bind_param('sssisiss',$code,$name,$reference,$revision,$notes,$userId,$effectiveFrom,$effectiveTo);$insert->execute();$methodId=(int)$insert->insert_id;$insert->close();
 $orgStmt=$conn->prepare("INSERT INTO efficacy_method_organisms (MethodID,OrganismCode,OrganismName,DisplayOrder,RequiredReplicates) VALUES (?,?,?,?,?)");
 foreach($organisms as $index=>$organism){$orgStmt->bind_param('issii',$methodId,$organism['code'],$organism['name'],$index,$organism['replicates']);$orgStmt->execute();}
 $orgStmt->close();
 $paramStmt=$conn->prepare("INSERT INTO efficacy_method_parameters (MethodID,ParameterCode,ParameterName,ValueType,UnitOfMeasure,IsMandatory,DayOffset,DisplayOrder) VALUES (?,?,?,?,?,?,?,?)");
 foreach($parameters as $index=>$parameter){$paramStmt->bind_param('issssiii',$methodId,$parameter['code'],$parameter['name'],$parameter['type'],$parameter['unit'],$parameter['mandatory'],$parameter['day_offset'],$index);$paramStmt->execute();}
 $paramStmt->close();
 $audit=$conn->prepare("INSERT INTO efficacy_configuration_audit (EntityType,EntityID,ActionType,NewStatus,Details,UserID,UserName) VALUES ('METHOD',?,'CREATED','draft',?,?,?)");
 $details='Created method revision '.$revision.' with '.count($organisms).' organism(s) and '.count($parameters).' parameter(s).';$audit->bind_param('isis',$methodId,$details,$userId,$userName);$audit->execute();$audit->close();
 $conn->commit();
 efficacy_method_reply(true,'Method revision '.$revision.' saved as draft.');
}catch(Throwable $e){@$conn->rollback();error_log('Efficacy method save: '.$e->getMessage());efficacy_method_reply(false,$e->getMessage(),422);}
