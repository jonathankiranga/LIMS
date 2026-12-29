<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_observation_entry.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$studyId=(int)($_GET['study_id']??0);
try{$data=efficacy_get_study_report_data($conn,$studyId);$study=$data['study'];}catch(Throwable $e){http_response_code(404);echo efficacy_h($e->getMessage());exit;}
$points=$data['points'];
$organismStmt=$conn->prepare("SELECT StudyOrganismID,OrganismCode,OrganismName,RequiredReplicates FROM efficacy_study_organisms WHERE StudyID=? ORDER BY DisplayOrder,OrganismName");$organismStmt->bind_param('i',$studyId);$organismStmt->execute();$organisms=$organismStmt->get_result()->fetch_all(MYSQLI_ASSOC);$organismStmt->close();
$parameterStmt=$conn->prepare("SELECT StudyParameterID,ParameterCode,ParameterName,ValueType,UnitOfMeasure,IsMandatory,DayOffset FROM efficacy_study_parameters WHERE StudyID=? ORDER BY DisplayOrder,ParameterName");$parameterStmt->bind_param('i',$studyId);$parameterStmt->execute();$parameters=$parameterStmt->get_result()->fetch_all(MYSQLI_ASSOC);$parameterStmt->close();
?>
<div id="efficacyObservationEntry" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyObservationEntry *{box-sizing:border-box}#efficacyObservationEntry h2{font-size:21px;color:#172554;margin:0}#efficacyObservationEntry .eo-note{font-size:12px;color:#64748b;margin:4px 0 12px}#efficacyObservationEntry .eo-panel{background:#fff;border:1px solid #e2e8f0;border-radius:7px;padding:12px;margin:12px 0}#efficacyObservationEntry form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}#efficacyObservationEntry label{font-size:12px;color:#475569}#efficacyObservationEntry input,#efficacyObservationEntry select{display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:5px;margin-top:4px;font-size:12px}#efficacyObservationEntry button,#efficacyObservationEntry a{padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;color:#334155;text-decoration:none;cursor:pointer;font-size:12px}#efficacyObservationEntry .eo-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}#efficacyObservationEntry .eo-wide{grid-column:1/-1}#efficacyObservationEntry table{width:100%;border-collapse:collapse;font-size:12px}#efficacyObservationEntry th,#efficacyObservationEntry td{padding:7px;border-bottom:1px solid #e2e8f0;text-align:left}#efficacyObservationEntry th{background:#f1f5f9;color:#475569}
@media(max-width:700px){#efficacyObservationEntry form{grid-template-columns:1fr}}
</style>
<h2>Observation Entry — <?= efficacy_h($study['StudyCode']) ?></h2>
<div class="eo-note">Sample <?= efficacy_h($study['SampleID']) ?> · <?= efficacy_h($study['MethodNameSnapshot']) ?> · <?= efficacy_h($study['ScheduleNameSnapshot']) ?> · Start <?= efficacy_h($study['StudyStartDate']) ?></div>
<?php if($study['StudyStatus']!=='in_progress'):?><div class="eo-panel">This study is <?= efficacy_h(strtoupper($study['StudyStatus'])) ?>. New observations can only be entered while it is in progress.</div><?php else:?>
<div class="eo-panel">
<form id="eoForm">
<input type="hidden" name="study_id" value="<?= (int)$studyId ?>">
<label>Observation point<select name="study_point_id" required><option value="">Select period</option><?php foreach($points as $p):?><option value="<?= (int)$p['StudyPointID'] ?>" data-day-offset="<?= (int)$p['DayOffset'] ?>" <?= $p['PointStatus']==='waived'?'disabled':'' ?>><?= efficacy_h($p['PointLabel'].' — Due '.$p['DueDate']) ?></option><?php endforeach;?></select></label>
<label>Test organism<select name="study_organism_id" required><option value="">Select organism</option><?php foreach($organisms as $o):?><option value="<?= (int)$o['StudyOrganismID'] ?>"><?= efficacy_h($o['OrganismName'].' — '.$o['RequiredReplicates'].' required replicate(s)') ?></option><?php endforeach;?></select></label>
<label>Replicate number<input type="number" name="replicate_no" min="1" max="100" value="1" required></label>
<label>Observed microbial count<input type="number" name="count_value" min="0" step="any" placeholder="Enter count where exact"></label>
<label>Count qualifier<select name="count_qualifier"><option value="exact">Exact count</option><option value="below_detection">Below detection limit</option><option value="not_detected">Not detected</option><option value="too_numerous">Too numerous to count</option><option value="not_applicable">Not applicable</option></select></label>
<label>Detection limit<input type="number" name="detection_limit" min="0" step="any" placeholder="If method requires"></label>
<label>Count unit<input name="count_unit" maxlength="50" placeholder="e.g. CFU/mL or CFU/g"></label>
<label>Actual observation date<input type="datetime-local" name="observed_at" value="<?= date('Y-m-d\TH:i') ?>"></label>
<?php foreach($parameters as $p):?>
<label class="eo-parameter" data-day-offset="<?= $p['DayOffset']===null?'':(int)$p['DayOffset'] ?>" <?= $p['DayOffset']===null?'':'hidden' ?>><?= efficacy_h($p['ParameterName']) ?><?= (int)$p['IsMandatory']===1?' *':'' ?> <span class="eo-note"><?= efficacy_h($p['UnitOfMeasure']) ?><?= $p['DayOffset']===null?'':' · Day '.(int)$p['DayOffset'] ?></span>
<?php if($p['ValueType']==='numeric'):?><input type="number" step="any" name="values[<?= (int)$p['StudyParameterID'] ?>]" <?= (int)$p['IsMandatory']===1?'':'data-optional="1"' ?>><?php else:?><input type="text" name="values[<?= (int)$p['StudyParameterID'] ?>]" <?= (int)$p['IsMandatory']===1?'':'data-optional="1"' ?>><?php endif;?>
</label>
<?php endforeach;?>
<label class="eo-wide">Observation notes<input name="observation_notes" maxlength="2000"></label>
<div class="eo-wide"><button type="submit" name="action" value="save" class="eo-primary">Save draft</button> <button type="submit" name="action" value="submit">Submit for review</button> <span id="eoMessage" class="eo-note" aria-live="polite"></span></div>
</form>
</div><?php endif;?>
<div class="eo-panel"><strong>Scheduled observation points</strong><table><thead><tr><th>Period</th><th>Due date</th><th>Point status</th><th>Recorded results</th></tr></thead><tbody>
<?php foreach($points as $p):$pointCount=0;foreach($data['observations'] as $o){if((int)$o['StudyPointID']===(int)$p['StudyPointID'])$pointCount++;}?>
<tr><td><?= efficacy_h($p['PointLabel']) ?></td><td><?= efficacy_h($p['DueDate']) ?></td><td><?= efficacy_h(strtoupper($p['PointStatus'])) ?></td><td><?= (int)$pointCount ?></td></tr>
<?php endforeach;?>
</tbody></table></div>
<div class="eo-panel"><strong>Recorded observations</strong><table><thead><tr><th>Period</th><th>Organism</th><th>Replicate</th><th>Count</th><th>Log reduction</th><th>Status</th></tr></thead><tbody>
<?php if(!$data['observations']):?><tr><td colspan="6">No observations recorded.</td></tr><?php else:foreach($data['observations'] as $o):?><tr><td><?= efficacy_h($o['PointLabel']) ?></td><td><?= efficacy_h($o['OrganismName']) ?></td><td><?= (int)$o['ReplicateNo'] ?></td><td><?= efficacy_h($o['CountValue']) ?> <?= efficacy_h($o['CountUnit']) ?></td><td><?= $o['ReportLogReduction']===null?'—':number_format((float)$o['ReportLogReduction'],3) ?></td><td><?= efficacy_h(strtoupper($o['ObservationStatus'])) ?></td></tr><?php endforeach;endif;?>
</tbody></table></div>
</div>
<script>
(function(){const root=document.getElementById('efficacyObservationEntry');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';const pointSelect=root.querySelector('[name="study_point_id"]');const syncParameters=()=>{const day=pointSelect?.selectedOptions[0]?.dataset.dayOffset??'';root.querySelectorAll('.eo-parameter').forEach(label=>{const scope=label.dataset.dayOffset;label.hidden=scope!==''&&scope!==day})};pointSelect?.addEventListener('change',syncParameters);syncParameters();root.querySelector('#eoForm')?.addEventListener('submit',async e=>{e.preventDefault();const button=e.submitter;const action=button?.value||'save';const msg=root.querySelector('#eoMessage');button.disabled=true;msg.textContent='Saving observation…';const payload=new URLSearchParams(new FormData(e.target));payload.set('action',action);try{const r=await fetch('ajax/save_efficacy_observation.php',{method:'POST',body:payload});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Could not save observation.');msg.textContent=d.message;setTimeout(()=>location.reload(),700)}catch(err){msg.textContent=err.message}finally{button.disabled=false}});
})();
</script>
<?php $conn->close(); ?>
