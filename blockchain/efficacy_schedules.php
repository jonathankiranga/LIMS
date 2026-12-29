<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_schedules.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$methods=$conn->query("SELECT MethodID,MethodCode,MethodName,RevisionNo FROM efficacy_methods WHERE MethodStatus='approved' ORDER BY MethodCode,RevisionNo DESC");
$schedules=$conn->query("SELECT s.*,m.MethodCode,m.MethodName,(SELECT GROUP_CONCAT(PointLabel ORDER BY DayOffset SEPARATOR ', ') FROM efficacy_schedule_points p WHERE p.ScheduleID=s.ScheduleID) Points FROM efficacy_schedules s INNER JOIN efficacy_methods m ON m.MethodID=s.MethodID ORDER BY s.ScheduleCode,s.RevisionNo DESC");
?>
<div id="efficacySchedules" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacySchedules *{box-sizing:border-box}#efficacySchedules h2{font-size:21px;margin:0;color:#172554}#efficacySchedules .es-note{font-size:12px;color:#64748b;margin:4px 0 14px}#efficacySchedules form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;padding:12px;border:1px solid #e2e8f0;border-radius:7px;background:#fff;margin-bottom:14px}#efficacySchedules label{font-size:12px;color:#475569}#efficacySchedules input,#efficacySchedules select{display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:5px;margin-top:4px;font-size:12px}#efficacySchedules button{padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;cursor:pointer;font-size:12px}#efficacySchedules .es-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}#efficacySchedules .es-wide{grid-column:1/-1}#efficacySchedules table{width:100%;border-collapse:collapse;background:#fff;font-size:12px}#efficacySchedules th,#efficacySchedules td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left}#efficacySchedules th{background:#f1f5f9;color:#475569}
@media(max-width:700px){#efficacySchedules form{grid-template-columns:1fr}}
</style>
<h2>Efficacy Schedules</h2>
<div class="es-note">Schedules are versioned. Each new study receives a fixed copy of the approved observation points.</div>
<form id="esCreate">
<label>Schedule code<input name="schedule_code" required maxlength="80" placeholder="e.g. AET-28D"></label>
<label>Schedule name<input name="schedule_name" required maxlength="255" placeholder="28-day observation schedule"></label>
<label class="es-wide">Approved test method<select name="method_id" required><option value="">Select method</option><?php if($methods):while($m=$methods->fetch_assoc()):?><option value="<?= (int)$m['MethodID'] ?>"><?= efficacy_h($m['MethodCode'].' — '.$m['MethodName'].' (Rev '.$m['RevisionNo'].')') ?></option><?php endwhile;endif;?></select></label>
<label>Effective from<input type="date" name="effective_from"></label>
<label>Effective to<input type="date" name="effective_to"></label>
<label class="es-wide">Observation day offsets<input name="day_offsets" required placeholder="0, 7, 14, 28"><span class="es-note">Enter whole days from the study start. Day 0 is required. The list may contain any number of distinct periods.</span></label>
<div class="es-wide"><button type="submit" class="es-primary" id="esSave">Save schedule revision</button> <span id="esMessage" class="es-note" aria-live="polite"></span></div>
</form>
<table><thead><tr><th>Schedule</th><th>Method</th><th>Revision</th><th>Observation points</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php if($schedules):while($s=$schedules->fetch_assoc()):?>
<tr><td><strong><?= efficacy_h($s['ScheduleCode']) ?></strong><br><?= efficacy_h($s['ScheduleName']) ?></td><td><?= efficacy_h($s['MethodCode'].' — '.$s['MethodName']) ?></td><td><?= (int)$s['RevisionNo'] ?></td><td><?= efficacy_h($s['Points']) ?></td><td><?= efficacy_h(strtoupper($s['ScheduleStatus'])) ?></td><td><?php if($s['ScheduleStatus']==='draft'):?><button data-schedule-id="<?= (int)$s['ScheduleID'] ?>" data-action="submit">Submit</button><?php elseif($s['ScheduleStatus']==='under_review'):?><button class="es-primary" data-schedule-id="<?= (int)$s['ScheduleID'] ?>" data-action="approve">Approve</button><?php elseif($s['ScheduleStatus']==='approved'):?><button data-schedule-id="<?= (int)$s['ScheduleID'] ?>" data-action="retire">Retire</button><?php endif;?></td></tr>
<?php endwhile;else:?><tr><td colspan="6">No schedules configured.</td></tr><?php endif;?>
</tbody></table>
</div>
<script>
(function(){const root=document.getElementById('efficacySchedules');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';const msg=root.querySelector('#esMessage'),save=root.querySelector('#esSave');
root.querySelector('#esCreate').addEventListener('submit',async e=>{e.preventDefault();save.disabled=true;msg.textContent='Saving…';try{const r=await fetch('ajax/save_efficacy_schedule.php',{method:'POST',body:new URLSearchParams(new FormData(e.target))});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Save failed');msg.textContent=d.message;setTimeout(()=>location.reload(),700)}catch(err){msg.textContent=err.message}finally{save.disabled=false}});
root.querySelectorAll('[data-schedule-id]').forEach(btn=>btn.addEventListener('click',async()=>{btn.disabled=true;try{const r=await fetch('ajax/save_efficacy_schedule.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:btn.dataset.action,schedule_id:btn.dataset.scheduleId})});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Action failed');location.reload()}catch(err){alert(err.message);btn.disabled=false}}));
})();
</script>
<?php $conn->close(); ?>
