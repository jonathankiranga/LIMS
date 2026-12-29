<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_acceptance_criteria.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$methods=$conn->query("SELECT MethodID,MethodCode,MethodName,RevisionNo,MethodStatus FROM efficacy_methods ORDER BY MethodCode,RevisionNo DESC");
$organisms=$conn->query("SELECT o.MethodOrganismID,o.MethodID,o.OrganismName,m.MethodCode FROM efficacy_method_organisms o INNER JOIN efficacy_methods m ON m.MethodID=o.MethodID WHERE o.IsActive=1 ORDER BY m.MethodCode,o.DisplayOrder");
$criteria=$conn->query("SELECT c.*,m.MethodCode,o.OrganismName FROM efficacy_acceptance_criteria c INNER JOIN efficacy_methods m ON m.MethodID=c.MethodID LEFT JOIN efficacy_method_organisms o ON o.MethodOrganismID=c.MethodOrganismID ORDER BY m.MethodCode,c.DisplayOrder,c.CriterionID");
?>
<div id="efficacyCriteria" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyCriteria *{box-sizing:border-box}#efficacyCriteria h2{font-size:21px;margin:0;color:#172554}#efficacyCriteria .ec-note{font-size:12px;color:#64748b;margin:4px 0 14px}#efficacyCriteria form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;padding:12px;border:1px solid #e2e8f0;border-radius:7px;background:#fff;margin-bottom:14px}#efficacyCriteria label{font-size:12px;color:#475569}#efficacyCriteria input,#efficacyCriteria select{display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:5px;margin-top:4px;font-size:12px}#efficacyCriteria .ec-wide{grid-column:1/-1}#efficacyCriteria button{padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#1d4ed8;color:white;cursor:pointer;font-size:12px}#efficacyCriteria table{width:100%;border-collapse:collapse;background:#fff;font-size:12px}#efficacyCriteria th,#efficacyCriteria td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left}#efficacyCriteria th{background:#f1f5f9;color:#475569}
@media(max-width:700px){#efficacyCriteria form{grid-template-columns:1fr}}
</style>
<h2>Acceptance Criteria</h2>
<div class="ec-note">Criteria are method-specific. Configure them before the method revision is submitted and approved. Studies copy the approved criteria into their own immutable snapshot.</div>
<form id="ecForm">
<label>Method revision<select name="method_id" id="ecMethod" required><option value="">Select method</option><?php if($methods):while($m=$methods->fetch_assoc()):?><option value="<?= (int)$m['MethodID'] ?>" <?= $m['MethodStatus']!=='draft'?'disabled':'' ?>><?= efficacy_h($m['MethodCode'].' — '.$m['MethodName'].' Rev '.$m['RevisionNo'].' ('.$m['MethodStatus'].')') ?></option><?php endwhile;endif;?></select></label>
<label>Test organism<select name="method_organism_id" id="ecOrganism"><option value="">All organisms</option><?php if($organisms):while($o=$organisms->fetch_assoc()):?><option value="<?= (int)$o['MethodOrganismID'] ?>" data-method-id="<?= (int)$o['MethodID'] ?>"><?= efficacy_h($o['MethodCode'].' — '.$o['OrganismName']) ?></option><?php endwhile;endif;?></select></label>
<label>Observation day<input type="number" name="day_offset" min="0" max="3650" placeholder="Blank = all days"></label>
<label>Comparison rule<select name="comparison_rule" required><option value="minimum">Minimum log reduction</option><option value="maximum">Maximum log reduction</option><option value="range">Within range</option><option value="informational">Informational only</option></select></label>
<label>Minimum log reduction<input type="number" step="0.000001" min="0" name="minimum_log_reduction"></label>
<label>Maximum log reduction<input type="number" step="0.000001" min="0" name="maximum_log_reduction"></label>
<label class="ec-wide">Criterion / interpretation notes<input name="criterion_text" maxlength="1000" placeholder="Enter the approved method-specific criterion text"></label>
<div class="ec-wide"><button type="submit" id="ecSave">Add criterion</button> <span id="ecMessage" class="ec-note" aria-live="polite"></span></div>
</form>
<table><thead><tr><th>Method</th><th>Organism</th><th>Day</th><th>Rule</th><th>Minimum</th><th>Maximum</th><th>Criterion text</th></tr></thead><tbody>
<?php if($criteria):while($c=$criteria->fetch_assoc()):?><tr><td><?= efficacy_h($c['MethodCode']) ?></td><td><?= efficacy_h($c['OrganismName']?:'All organisms') ?></td><td><?= $c['DayOffset']===null?'All':(int)$c['DayOffset'] ?></td><td><?= efficacy_h($c['ComparisonRule']) ?></td><td><?= efficacy_h($c['MinimumLogReduction']) ?></td><td><?= efficacy_h($c['MaximumLogReduction']) ?></td><td><?= efficacy_h($c['CriterionText']) ?></td></tr><?php endwhile;else:?><tr><td colspan="7">No acceptance criteria configured.</td></tr><?php endif;?>
</tbody></table>
</div>
<script>
(function(){const root=document.getElementById('efficacyCriteria');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';const method=root.querySelector('#ecMethod'),organism=root.querySelector('#ecOrganism');method.addEventListener('change',()=>{Array.from(organism.options).forEach((o,i)=>{if(i===0)return;o.hidden=o.dataset.methodId!==method.value;if(o.hidden&&o.selected)organism.value=''})});
root.querySelector('#ecForm').addEventListener('submit',async e=>{e.preventDefault();const btn=root.querySelector('#ecSave'),msg=root.querySelector('#ecMessage');btn.disabled=true;msg.textContent='Saving…';try{const r=await fetch('ajax/save_efficacy_criterion.php',{method:'POST',body:new URLSearchParams(new FormData(e.target))});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Save failed');msg.textContent=d.message;setTimeout(()=>location.reload(),700)}catch(err){msg.textContent=err.message}finally{btn.disabled=false}});
})();
</script>
<?php $conn->close(); ?>
