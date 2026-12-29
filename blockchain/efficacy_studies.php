<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_studies.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$tests=$conn->query("SELECT st.TestID,st.SampleID,sh.DocumentNo,sh.CustomerName FROM sample_tests st INNER JOIN sample_header sh ON sh.HeaderID=st.HeaderID ORDER BY st.TestID DESC LIMIT 250");
$methods=$conn->query("SELECT MethodID,MethodCode,MethodName,RevisionNo FROM efficacy_methods WHERE MethodStatus='approved' ORDER BY MethodCode,RevisionNo DESC");
$schedules=$conn->query("SELECT s.ScheduleID,s.MethodID,s.ScheduleCode,s.ScheduleName,s.RevisionNo,m.MethodCode FROM efficacy_schedules s INNER JOIN efficacy_methods m ON m.MethodID=s.MethodID WHERE s.ScheduleStatus='approved' AND m.MethodStatus='approved' ORDER BY s.ScheduleCode,s.RevisionNo DESC");
$studies=$conn->query("SELECT es.StudyID,es.StudyCode,es.SampleID,es.StudyStartDate,es.StudyStatus,es.MethodNameSnapshot,es.ScheduleNameSnapshot,sh.DocumentNo FROM efficacy_studies es INNER JOIN sample_tests st ON st.TestID=es.TestID INNER JOIN sample_header sh ON sh.HeaderID=st.HeaderID ORDER BY es.CreatedAt DESC LIMIT 100");
?>
<div id="efficacyStudies" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyStudies *{box-sizing:border-box}#efficacyStudies h2{font-size:21px;margin:0;color:#172554}#efficacyStudies .es-note{font-size:12px;color:#64748b;margin:4px 0 14px}#efficacyStudies form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;padding:12px;border:1px solid #e2e8f0;border-radius:7px;background:#fff;margin-bottom:14px}#efficacyStudies label{font-size:12px;color:#475569}#efficacyStudies input,#efficacyStudies select{display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:5px;margin-top:4px;font-size:12px}#efficacyStudies button,#efficacyStudies a{padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;color:#334155;text-decoration:none;cursor:pointer;font-size:12px}#efficacyStudies .es-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}#efficacyStudies .es-wide{grid-column:1/-1}#efficacyStudies table{width:100%;border-collapse:collapse;background:#fff;font-size:12px}#efficacyStudies th,#efficacyStudies td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left}#efficacyStudies th{background:#f1f5f9;color:#475569}
@media(max-width:700px){#efficacyStudies form{grid-template-columns:1fr}}
</style>
<h2>Efficacy Studies</h2>
<div class="es-note">Start a study against an existing registered sample/test. Approved method and schedule revisions are snapshotted into the study.</div>
<form id="efficacyStudyForm">
<label class="es-wide">Registered sample / test<select name="test_id" required><option value="">Select sample test</option><?php if($tests):while($t=$tests->fetch_assoc()):?><option value="<?= (int)$t['TestID'] ?>"><?= efficacy_h($t['SampleID'].' — '.$t['DocumentNo'].' — '.$t['CustomerName'].' (Test '.$t['TestID'].')') ?></option><?php endwhile;endif;?></select></label>
<label>Approved method<select name="method_id" id="esMethod" required><option value="">Select method</option><?php if($methods):while($m=$methods->fetch_assoc()):?><option value="<?= (int)$m['MethodID'] ?>"><?= efficacy_h($m['MethodCode'].' — '.$m['MethodName'].' (Rev '.$m['RevisionNo'].')') ?></option><?php endwhile;endif;?></select></label>
<label>Approved schedule<select name="schedule_id" id="esSchedule" required><option value="">Select schedule</option><?php if($schedules):while($s=$schedules->fetch_assoc()):?><option value="<?= (int)$s['ScheduleID'] ?>" data-method-id="<?= (int)$s['MethodID'] ?>"><?= efficacy_h($s['ScheduleCode'].' — '.$s['ScheduleName'].' (Rev '.$s['RevisionNo'].')') ?></option><?php endwhile;endif;?></select></label>
<label>Study start date<input type="date" name="study_start_date" required value="<?= date('Y-m-d') ?>"></label>
<div class="es-wide"><button type="submit" class="es-primary" id="esCreateStudy">Create efficacy study</button> <span id="esStudyMessage" class="es-note" aria-live="polite"></span></div>
</form>
<table><thead><tr><th>Study</th><th>Sample / Batch</th><th>Method</th><th>Schedule</th><th>Start date</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php if($studies):while($s=$studies->fetch_assoc()):?>
<tr><td><strong><?= efficacy_h($s['StudyCode']) ?></strong></td><td><?= efficacy_h($s['SampleID']) ?><br><span class="es-note"><?= efficacy_h($s['DocumentNo']) ?></span></td><td><?= efficacy_h($s['MethodNameSnapshot']) ?></td><td><?= efficacy_h($s['ScheduleNameSnapshot']) ?></td><td><?= efficacy_h($s['StudyStartDate']) ?></td><td><?= efficacy_h(strtoupper($s['StudyStatus'])) ?></td><td><a class="es-primary" href="efficacy_observation_entry.php?study_id=<?= (int)$s['StudyID'] ?>">Open observations</a> <a href="efficacy_report_view.php?study_id=<?= (int)$s['StudyID'] ?>" target="_blank">Report</a> <?php if($s['StudyStatus']==='in_progress'): ?><a href="efficacy_study_amendment.php?study_id=<?= (int)$s['StudyID'] ?>">Amend schedule</a><?php endif; ?></td></tr>
<?php endwhile;else:?><tr><td colspan="7">No efficacy studies created.</td></tr><?php endif;?>
</tbody></table>
</div>
<script>
(function(){const root=document.getElementById('efficacyStudies');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';
const method=root.querySelector('#esMethod'),schedule=root.querySelector('#esSchedule');
method.addEventListener('change',()=>{Array.from(schedule.options).forEach((o,i)=>{if(i===0)return;o.hidden=o.dataset.methodId!==method.value;if(o.hidden&&o.selected)schedule.value=''})});
root.querySelector('#efficacyStudyForm').addEventListener('submit',async e=>{e.preventDefault();const btn=root.querySelector('#esCreateStudy'),msg=root.querySelector('#esStudyMessage');btn.disabled=true;msg.textContent='Creating study and snapshotting configuration…';try{const r=await fetch('ajax/create_efficacy_study.php',{method:'POST',body:new URLSearchParams(new FormData(e.target))});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Study creation failed');msg.textContent=d.message;setTimeout(()=>location.reload(),900)}catch(err){msg.textContent=err.message}finally{btn.disabled=false}});
})();
</script>
<?php $conn->close(); ?>
