<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/functions/efficacy_report_support.php';
$userId = (int)($_SESSION['UserID'] ?? 0);
if ($userId <= 0) { http_response_code(401); echo 'Session expired.'; exit; }
if (!efficacy_user_can_access_menu($conn, $userId, 'efficacy_studies.php') && $userId !== 1) { http_response_code(403); echo 'Not authorised.'; exit; }
$studyId = (int)($_GET['study_id'] ?? 0);
$stmt = $conn->prepare("SELECT StudyID,StudyCode,SampleID,MethodID,MethodNameSnapshot,ScheduleNameSnapshot,ScheduleRevisionNo,StudyStartDate,StudyStatus FROM efficacy_studies WHERE StudyID=? LIMIT 1");
$stmt->bind_param('i', $studyId); $stmt->execute(); $study = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$study) { http_response_code(404); echo 'Efficacy study not found.'; exit; }
$schedules = $conn->prepare("SELECT ScheduleID,ScheduleCode,ScheduleName,RevisionNo FROM efficacy_schedules WHERE MethodID=? AND ScheduleStatus='approved' AND (EffectiveFrom IS NULL OR EffectiveFrom<=?) AND (EffectiveTo IS NULL OR EffectiveTo>=?) ORDER BY ScheduleCode,RevisionNo DESC");
$schedules->bind_param('iss', $study['MethodID'], $study['StudyStartDate'], $study['StudyStartDate']); $schedules->execute(); $scheduleRows = $schedules->get_result()->fetch_all(MYSQLI_ASSOC); $schedules->close();
$points = $conn->prepare("SELECT sp.PointLabel,sp.DayOffset,sp.DueDate,sp.PointStatus,COUNT(eo.ObservationID) ObservationCount FROM efficacy_study_points sp LEFT JOIN efficacy_observations eo ON eo.StudyPointID=sp.StudyPointID WHERE sp.StudyID=? GROUP BY sp.StudyPointID ORDER BY sp.DayOffset");
$points->bind_param('i', $studyId); $points->execute(); $pointRows = $points->get_result()->fetch_all(MYSQLI_ASSOC); $points->close();
$amendments = $conn->prepare("SELECT a.*,old.ScheduleName OldScheduleName,new.ScheduleName NewScheduleName,COALESCE(proposer.full_name,CAST(a.ProposedBy AS CHAR)) ProposerName,COALESCE(reviewer.full_name,CAST(a.ReviewedBy AS CHAR)) ReviewerName FROM efficacy_study_amendments a INNER JOIN efficacy_schedules old ON old.ScheduleID=a.OldScheduleID INNER JOIN efficacy_schedules new ON new.ScheduleID=a.NewScheduleID LEFT JOIN users proposer ON proposer.user_id=a.ProposedBy LEFT JOIN users reviewer ON reviewer.user_id=a.ReviewedBy WHERE a.StudyID=? ORDER BY a.ProposedAt DESC");
$amendments->bind_param('i', $studyId); $amendments->execute(); $amendmentRows = $amendments->get_result()->fetch_all(MYSQLI_ASSOC); $amendments->close();
?>
<div id="efficacyAmendment" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyAmendment *{box-sizing:border-box}#efficacyAmendment h2{font-size:21px;margin:0;color:#172554}#efficacyAmendment .ea-note{font-size:12px;color:#64748b;margin:4px 0 12px}#efficacyAmendment .ea-panel{background:#fff;border:1px solid #e2e8f0;border-radius:7px;padding:12px;margin:12px 0}#efficacyAmendment label{display:block;font-size:12px;color:#475569;margin:8px 0}#efficacyAmendment input,#efficacyAmendment select,#efficacyAmendment textarea{display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:5px;margin-top:4px;font:12px Segoe UI,Arial}#efficacyAmendment textarea{min-height:75px}#efficacyAmendment button,#efficacyAmendment a{display:inline-block;padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;color:#334155;text-decoration:none;cursor:pointer;font-size:12px}#efficacyAmendment .ea-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}#efficacyAmendment table{width:100%;border-collapse:collapse;font-size:12px}#efficacyAmendment th,#efficacyAmendment td{padding:7px;border-bottom:1px solid #e2e8f0;text-align:left}#efficacyAmendment th{background:#f1f5f9}
</style>
<a href="efficacy_studies.php">← Back to Efficacy Studies</a>
<h2>Amend efficacy study schedule</h2>
<div class="ea-note"><?= efficacy_h($study['StudyCode']) ?> · Sample <?= efficacy_h($study['SampleID']) ?> · <?= efficacy_h($study['MethodNameSnapshot']) ?> · Current schedule: <?= efficacy_h($study['ScheduleNameSnapshot']) ?> Rev <?= (int)$study['ScheduleRevisionNo'] ?> · <?= efficacy_h(strtoupper($study['StudyStatus'])) ?></div>
<div class="ea-panel"><strong>Current study observation points</strong>
<table><thead><tr><th>Period</th><th>Due date</th><th>Status</th><th>Recorded observations</th></tr></thead><tbody>
<?php foreach ($pointRows as $point): ?><tr><td><?= efficacy_h($point['PointLabel']) ?> (Day <?= (int)$point['DayOffset'] ?>)</td><td><?= efficacy_h($point['DueDate']) ?></td><td><?= efficacy_h(strtoupper($point['PointStatus'])) ?></td><td><?= (int)$point['ObservationCount'] ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if ($study['StudyStatus'] === 'in_progress'): ?>
<div class="ea-panel"><strong>Request a controlled amendment</strong>
<p class="ea-note">A different approved schedule for the same method can be requested. Existing observations are retained. Removed periods with no observations are waived; periods with observations remain in the study history. An independent reviewer must approve the amendment.</p>
<form id="eaForm">
<input type="hidden" name="study_id" value="<?= (int)$studyId ?>">
<label>Replacement approved schedule<select name="schedule_id" required><option value="">Select schedule revision</option><?php foreach ($scheduleRows as $schedule): ?><option value="<?= (int)$schedule['ScheduleID'] ?>"><?= efficacy_h($schedule['ScheduleCode'].' — '.$schedule['ScheduleName'].' Rev '.$schedule['RevisionNo']) ?></option><?php endforeach; ?></select></label>
<label>Reason for amendment<textarea name="reason" minlength="10" maxlength="2000" required placeholder="Explain why the active study schedule needs to change and what the laboratory has authorised."></textarea></label>
<button type="submit" class="ea-primary" id="eaSubmit">Submit amendment for review</button> <span id="eaMessage" class="ea-note" aria-live="polite"></span>
</form>
<?php else: ?><p class="ea-note">Only an in-progress study can request a schedule amendment.</p><?php endif; ?>
</div>
<div class="ea-panel"><strong>Amendment history</strong>
<table><thead><tr><th>Requested</th><th>From</th><th>To</th><th>Reason</th><th>Affected existing observations</th><th>Status</th><th>Reviewed by</th><th>Review reason</th></tr></thead><tbody>
<?php if (!$amendmentRows): ?><tr><td colspan="8">No schedule amendments recorded.</td></tr><?php else: foreach ($amendmentRows as $a): $affectedRows=json_decode((string)($a['AffectedObservations']??'[]'),true)?:[]; $affectedText=[]; foreach($affectedRows as $affectedRow){$affectedText[]=(string)($affectedRow['point']['PointLabel']??'Observation point').' (Day '.(int)($affectedRow['point']['DayOffset']??0).'): '.count($affectedRow['observations']??[]).' record(s) retained';} ?><tr><td><?= efficacy_h($a['ProposedAt']) ?><br><?= efficacy_h($a['ProposerName']) ?></td><td><?= efficacy_h($a['OldScheduleName']) ?></td><td><?= efficacy_h($a['NewScheduleName']) ?></td><td><?= efficacy_h($a['Reason']) ?></td><td><?= efficacy_h($affectedText?implode('; ',$affectedText):'None') ?></td><td><?= efficacy_h(strtoupper($a['AmendmentStatus'])) ?></td><td><?= efficacy_h($a['ReviewerName'] ?? '—') ?></td><td><?= efficacy_h($a['ReviewReason'] ?? '—') ?></td></tr><?php endforeach; endif; ?>
</tbody></table>
</div>
</div>
<script>
(function(){const root=document.getElementById('efficacyAmendment');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';root.querySelector('#eaForm')?.addEventListener('submit',async e=>{e.preventDefault();const btn=root.querySelector('#eaSubmit'),msg=root.querySelector('#eaMessage');btn.disabled=true;msg.textContent='Submitting amendment…';try{const r=await fetch('ajax/amend_efficacy_study_schedule.php',{method:'POST',body:new URLSearchParams(new FormData(e.target))});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Amendment could not be submitted.');msg.textContent=d.message;setTimeout(()=>location.reload(),700)}catch(err){msg.textContent=err.message}finally{btn.disabled=false}})})();
</script>
<?php $conn->close(); ?>
