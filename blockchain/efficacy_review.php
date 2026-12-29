<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_review.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$studies=$conn->query("SELECT es.StudyID,es.StudyCode,es.SampleID,es.StudyStatus,es.StudyStartDate,es.MethodNameSnapshot,es.ScheduleNameSnapshot,COUNT(eo.ObservationID) ObservationCount,SUM(CASE WHEN eo.ObservationStatus='approved' THEN 1 ELSE 0 END) ApprovedCount FROM efficacy_studies es LEFT JOIN efficacy_observations eo ON eo.StudyID=es.StudyID WHERE es.StudyStatus IN ('in_progress','under_review') OR eo.ObservationStatus IN ('submitted','reviewed') GROUP BY es.StudyID ORDER BY es.CreatedAt DESC LIMIT 150");
$amendments=$conn->query("SELECT a.AmendmentID,a.StudyID,a.Reason,a.AffectedObservations,a.ProposedAt,a.ProposedBy,es.StudyCode,es.SampleID,old.ScheduleName OldScheduleName,new.ScheduleName NewScheduleName,COALESCE(u.full_name,CAST(a.ProposedBy AS CHAR)) ProposerName FROM efficacy_study_amendments a INNER JOIN efficacy_studies es ON es.StudyID=a.StudyID INNER JOIN efficacy_schedules old ON old.ScheduleID=a.OldScheduleID INNER JOIN efficacy_schedules new ON new.ScheduleID=a.NewScheduleID LEFT JOIN users u ON u.user_id=a.ProposedBy WHERE a.AmendmentStatus='pending' AND es.StudyStatus='in_progress' ORDER BY a.ProposedAt ASC");
$observations=$conn->query("SELECT eo.ObservationID,eo.StudyID,eo.ReplicateNo,eo.CountValue,eo.CountUnit,eo.CountQualifier,eo.ObservationStatus,eo.EnteredBy,eo.EnteredAt,sp.PointLabel,sp.DayOffset,so.OrganismName,es.StudyCode,es.SampleID FROM efficacy_observations eo INNER JOIN efficacy_studies es ON es.StudyID=eo.StudyID INNER JOIN efficacy_study_points sp ON sp.StudyPointID=eo.StudyPointID INNER JOIN efficacy_study_organisms so ON so.StudyOrganismID=eo.StudyOrganismID WHERE eo.ObservationStatus IN ('submitted','reviewed') ORDER BY eo.EnteredAt ASC LIMIT 250");
?>
<div id="efficacyReview" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyReview *{box-sizing:border-box}#efficacyReview h2{font-size:21px;color:#172554;margin:0}#efficacyReview .ev-note{font-size:12px;color:#64748b;margin:4px 0 12px}#efficacyReview table{width:100%;border-collapse:collapse;background:#fff;font-size:12px}#efficacyReview th,#efficacyReview td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left;vertical-align:middle}#efficacyReview th{background:#f1f5f9;color:#475569}#efficacyReview button,#efficacyReview a{padding:6px 9px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;color:#334155;text-decoration:none;cursor:pointer;font-size:11px}#efficacyReview .ev-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}#efficacyReview .ev-danger{color:#b91c1c;border-color:#fecaca}#efficacyReview .ev-panel{border:1px solid #e2e8f0;border-radius:7px;background:#fff;padding:12px;margin:12px 0}#efficacyReview .ev-actions{display:flex;gap:5px;flex-wrap:wrap}
</style>
<h2>Efficacy Review</h2>
<div class="ev-note">Review observations independently and approve a study only after all scheduled organism observations have been approved.</div>
<div class="ev-panel"><strong>Observations awaiting review</strong>
<table><thead><tr><th>Study / Sample</th><th>Observation</th><th>Organism</th><th>Replicate</th><th>Count</th><th>Entered</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php if($observations):while($o=$observations->fetch_assoc()):?>
<tr><td><?= efficacy_h($o['StudyCode']) ?><br><?= efficacy_h($o['SampleID']) ?></td><td><?= efficacy_h($o['PointLabel']) ?> (Day <?= (int)$o['DayOffset'] ?>)</td><td><?= efficacy_h($o['OrganismName']) ?></td><td><?= (int)$o['ReplicateNo'] ?></td><td><?= efficacy_h($o['CountValue']) ?> <?= efficacy_h($o['CountUnit']) ?><br><?= efficacy_h($o['CountQualifier']) ?></td><td><?= efficacy_h($o['EnteredAt']) ?></td><td><?= efficacy_h(strtoupper($o['ObservationStatus'])) ?></td><td><div class="ev-actions">
<?php if($o['ObservationStatus']==='submitted'):?><button data-observation-id="<?= (int)$o['ObservationID'] ?>" data-action="review">Mark reviewed</button><?php endif;?>
<button class="ev-primary" data-observation-id="<?= (int)$o['ObservationID'] ?>" data-action="approve" <?= ($o['ObservationStatus']!=='reviewed'||(int)$o['EnteredBy']===$userId)?'disabled title="Observation must be reviewed by someone other than the analyst before approval"':'' ?>>Approve</button>
<button class="ev-danger" data-observation-id="<?= (int)$o['ObservationID'] ?>" data-action="reject">Reject</button>
</div></td></tr>
<?php endwhile;else:?><tr><td colspan="8">No observations are currently awaiting review.</td></tr><?php endif;?>
</tbody></table></div>
<div class="ev-panel"><strong>Active-study schedule amendments awaiting approval</strong>
<table><thead><tr><th>Study / Sample</th><th>Current schedule</th><th>Proposed schedule</th><th>Requested by / date</th><th>Reason</th><th>Existing observations affected</th><th>Action</th></tr></thead><tbody>
<?php if($amendments&&$amendments->num_rows):while($a=$amendments->fetch_assoc()):$affectedRows=json_decode((string)($a['AffectedObservations']??'[]'),true)?:[];$affectedText=[];foreach($affectedRows as $affectedRow){$affectedText[]=(string)($affectedRow['point']['PointLabel']??'Observation point').' (Day '.(int)($affectedRow['point']['DayOffset']??0).'): '.count($affectedRow['observations']??[]).' record(s)';}?>
<tr><td><?= efficacy_h($a['StudyCode']) ?><br><?= efficacy_h($a['SampleID']) ?></td><td><?= efficacy_h($a['OldScheduleName']) ?></td><td><?= efficacy_h($a['NewScheduleName']) ?></td><td><?= efficacy_h($a['ProposerName']) ?><br><?= efficacy_h($a['ProposedAt']) ?></td><td><?= efficacy_h($a['Reason']) ?></td><td><?= efficacy_h($affectedText?implode('; ',$affectedText):'None recorded at request time') ?></td><td><div class="ev-actions"><button class="ev-primary" data-amendment-id="<?= (int)$a['AmendmentID'] ?>" data-action="approve_amendment">Approve</button><button class="ev-danger" data-amendment-id="<?= (int)$a['AmendmentID'] ?>" data-action="reject_amendment">Reject</button></div></td></tr>
<?php endwhile;else:?><tr><td colspan="7">No schedule amendments are awaiting approval.</td></tr><?php endif;?>
</tbody></table></div>
<div class="ev-panel"><strong>Study approval</strong><table><thead><tr><th>Study</th><th>Sample</th><th>Method / schedule</th><th>Study status</th><th>Approved observations</th><th>Action</th></tr></thead><tbody>
<?php if($studies):while($s=$studies->fetch_assoc()):?>
<tr><td><?= efficacy_h($s['StudyCode']) ?></td><td><?= efficacy_h($s['SampleID']) ?></td><td><?= efficacy_h($s['MethodNameSnapshot']) ?><br><?= efficacy_h($s['ScheduleNameSnapshot']) ?></td><td><?= efficacy_h(strtoupper($s['StudyStatus'])) ?></td><td><?= (int)$s['ApprovedCount'] ?> / <?= (int)$s['ObservationCount'] ?></td><td><div class="ev-actions">
<?php if($s['StudyStatus']==='in_progress'):?><button data-study-id="<?= (int)$s['StudyID'] ?>" data-action="submit_study">Submit study</button><?php elseif($s['StudyStatus']==='under_review'):?><button class="ev-primary" data-study-id="<?= (int)$s['StudyID'] ?>" data-action="approve_study">Approve study</button><?php endif;?>
<a href="efficacy_report_view.php?study_id=<?= (int)$s['StudyID'] ?>" target="_blank">View report</a>
</div></td></tr>
<?php endwhile;else:?><tr><td colspan="6">No studies require final approval.</td></tr><?php endif;?>
</tbody></table></div>
<div id="evMessage" class="ev-note" aria-live="polite"></div>
</div>
<script>
(function(){const root=document.getElementById('efficacyReview');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';const msg=root.querySelector('#evMessage');
root.querySelectorAll('[data-observation-id],[data-study-id]').forEach(btn=>btn.addEventListener('click',async()=>{if(btn.dataset.action==='reject'&&!confirm('Reject this observation? The analyst will need to correct and resubmit it.'))return;const reason=btn.dataset.action==='reject'?prompt('Enter the rejection reason:'):'';if(btn.dataset.action==='reject'&&!reason)return;btn.disabled=true;msg.textContent='Processing…';const body=new URLSearchParams({action:btn.dataset.action,observation_id:btn.dataset.observationId||'',study_id:btn.dataset.studyId||'',reason:reason||''});try{const r=await fetch('ajax/review_efficacy_observation.php',{method:'POST',body});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Review action failed');msg.textContent=d.message;setTimeout(()=>location.reload(),650)}catch(e){msg.textContent=e.message;btn.disabled=false}}));
root.querySelectorAll('[data-amendment-id]').forEach(btn=>btn.addEventListener('click',async()=>{const reject=btn.dataset.action==='reject_amendment';const reason=reject?prompt('Enter the reason for rejecting this amendment (at least 10 characters):'):'';if(reject&&(!reason||reason.trim().length<10))return;btn.disabled=true;msg.textContent='Processing schedule amendment…';try{const r=await fetch('ajax/amend_efficacy_study_schedule.php',{method:'POST',body:new URLSearchParams({action:reject?'reject':'approve',amendment_id:btn.dataset.amendmentId,reason:reason||''})});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Amendment review failed.');msg.textContent=d.message;setTimeout(()=>location.reload(),650)}catch(e){msg.textContent=e.message;btn.disabled=false}}));
})();
</script>
<?php $conn->close(); ?>
