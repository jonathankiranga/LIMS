<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_pending_observations.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$sql="SELECT sp.StudyPointID,sp.PointLabel,sp.DayOffset,sp.DueDate,sp.PointStatus,es.StudyID,es.StudyCode,es.SampleID,es.StudyStatus,es.MethodNameSnapshot,COALESCE(required.RequiredReplicates,0) ReplicateTotal,COUNT(DISTINCT CASE WHEN eo.ObservationStatus IN ('submitted','reviewed','approved') THEN CONCAT(eo.StudyOrganismID,':',eo.ReplicateNo) END) ReplicatesRecorded,COUNT(eo.ObservationID) ObservationCount FROM efficacy_study_points sp INNER JOIN efficacy_studies es ON es.StudyID=sp.StudyID INNER JOIN efficacy_study_organisms so ON so.StudyID=es.StudyID LEFT JOIN efficacy_observations eo ON eo.StudyPointID=sp.StudyPointID AND eo.StudyOrganismID=so.StudyOrganismID LEFT JOIN (SELECT StudyID,SUM(RequiredReplicates) RequiredReplicates FROM efficacy_study_organisms GROUP BY StudyID) required ON required.StudyID=es.StudyID WHERE es.StudyStatus IN ('in_progress','under_review') AND sp.PointStatus<>'waived' GROUP BY sp.StudyPointID,sp.PointLabel,sp.DayOffset,sp.DueDate,sp.PointStatus,es.StudyID,es.StudyCode,es.SampleID,es.StudyStatus,es.MethodNameSnapshot,required.RequiredReplicates ORDER BY sp.DueDate,es.StudyCode";
$result=$conn->query($sql);
?>
<div style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<h2 style="font-size:21px;color:#172554;margin:0">Pending Observations</h2>
<p style="font-size:12px;color:#64748b;margin:4px 0 12px">Observation periods are generated from each study's approved schedule and start date.</p>
<div style="overflow:auto;border:1px solid #e2e8f0;border-radius:7px;background:#fff">
<table style="width:100%;min-width:900px;border-collapse:collapse;font-size:12px">
<thead><tr style="background:#f1f5f9;color:#475569;text-align:left"><th style="padding:9px">Study / sample</th><th style="padding:9px">Observation point</th><th style="padding:9px">Due date</th><th style="padding:9px">Progress</th><th style="padding:9px">Status</th><th style="padding:9px">Action</th></tr></thead><tbody>
<?php $hasRows=false;if($result):while($r=$result->fetch_assoc()):$hasRows=true;$displayStatus=$r['PointStatus']==='completed'?'Completed':($r['PointStatus']==='waived'?'Waived':((strtotime($r['DueDate'])<strtotime(date('Y-m-d')))?'Overdue':((strtotime($r['DueDate'])===strtotime(date('Y-m-d')))?'Due':'Upcoming')));?>
<tr><td style="padding:8px;border-top:1px solid #e2e8f0"><strong><?= efficacy_h($r['StudyCode']) ?></strong><br><?= efficacy_h($r['SampleID']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($r['PointLabel']) ?> (Day <?= (int)$r['DayOffset'] ?>)</td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($r['DueDate']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= (int)$r['ReplicatesRecorded'] ?> / <?= (int)$r['ReplicateTotal'] ?> required replicates recorded · <?= (int)$r['ObservationCount'] ?> observations</td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($displayStatus) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><a style="padding:6px 9px;border:1px solid #cbd5e1;border-radius:5px;text-decoration:none;color:#1d4ed8" href="efficacy_observation_entry.php?study_id=<?= (int)$r['StudyID'] ?>">Open study</a></td></tr>
<?php endwhile;endif;if(!$hasRows):?><tr><td colspan="6" style="padding:20px;text-align:center;color:#64748b">No pending efficacy observations.</td></tr><?php endif;?>
</tbody></table></div></div>
<?php $conn->close(); ?>
