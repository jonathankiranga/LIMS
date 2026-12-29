<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_methods.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$methods=$conn->query("SELECT m.*, (SELECT COUNT(*) FROM efficacy_method_organisms o WHERE o.MethodID=m.MethodID AND o.IsActive=1) OrganismCount, (SELECT COUNT(*) FROM efficacy_method_parameters p WHERE p.MethodID=m.MethodID AND p.IsActive=1) ParameterCount FROM efficacy_methods m ORDER BY m.MethodCode,m.RevisionNo DESC");
?>
<div id="efficacyMethods" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyMethods *{box-sizing:border-box}#efficacyMethods h2{font-size:21px;margin:0;color:#172554}#efficacyMethods .em-note{font-size:12px;color:#64748b;margin:4px 0 14px}#efficacyMethods .em-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;padding:12px;border:1px solid #e2e8f0;background:#fff;border-radius:7px;margin-bottom:14px}#efficacyMethods label{font-size:12px;color:#475569}#efficacyMethods input,#efficacyMethods textarea{display:block;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:5px;margin-top:4px;font:12px Segoe UI,Arial}#efficacyMethods textarea{min-height:105px;resize:vertical}#efficacyMethods .em-wide{grid-column:1/-1}#efficacyMethods button{padding:7px 10px;border:1px solid #cbd5e1;border-radius:5px;background:#fff;cursor:pointer;font-size:12px}#efficacyMethods .em-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}#efficacyMethods table{width:100%;border-collapse:collapse;background:#fff;font-size:12px}#efficacyMethods th,#efficacyMethods td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left}#efficacyMethods th{background:#f1f5f9;color:#475569}#efficacyMethods .em-status{font-size:10px;font-weight:700}#efficacyMethods .em-actions{display:flex;gap:5px;flex-wrap:wrap}
@media(max-width:700px){#efficacyMethods .em-form{grid-template-columns:1fr}}
</style>
<h2>Efficacy Test Methods</h2>
<div class="em-note">Create a controlled method revision. Define organisms and method-specific parameters; approved revisions are not edited in place.</div>
<form id="emCreate" class="em-form">
<label>Method code<input name="method_code" required maxlength="80" placeholder="e.g. AET-01"></label>
<label>Method name<input name="method_name" required maxlength="255" placeholder="Antimicrobial efficacy method"></label>
<label class="em-wide">Standard / procedure reference<input name="standard_reference" maxlength="255" placeholder="Enter the applicable approved standard or SOP reference"></label>
<label>Effective from<input type="date" name="effective_from"></label>
<label>Effective to<input type="date" name="effective_to"></label>
<label>Test organisms <span class="em-note">One per line: CODE|Organism name|Required replicates (default 1)</span><textarea name="organisms" placeholder="ECOLI|Escherichia coli|1&#10;SAUREUS|Staphylococcus aureus|2"></textarea></label>
<label>Method parameters <span class="em-note">One per line: CODE|Name|numeric or text|Unit|mandatory 1/0|Day offset (blank = every observation)</span><textarea name="parameters" placeholder="TVC|Total viable count|numeric|CFU/mL|1|&#10;PH|pH|numeric|pH|0|0"></textarea></label>
<label class="em-wide">Method notes<textarea name="method_notes" style="min-height:55px" placeholder="Method-specific instructions or notes"></textarea></label>
<div class="em-wide"><button type="submit" class="em-primary" id="emSave">Save method revision</button> <span id="emMessage" aria-live="polite" class="em-note"></span></div>
</form>
<table><thead><tr><th>Method</th><th>Reference</th><th>Revision</th><th>Organisms</th><th>Parameters</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php if($methods): while($m=$methods->fetch_assoc()): ?>
<tr><td><strong><?= efficacy_h($m['MethodCode']) ?></strong><br><?= efficacy_h($m['MethodName']) ?></td><td><?= efficacy_h($m['StandardReference']) ?></td><td><?= (int)$m['RevisionNo'] ?></td><td><?= (int)$m['OrganismCount'] ?></td><td><?= (int)$m['ParameterCount'] ?></td><td class="em-status"><?= efficacy_h(strtoupper($m['MethodStatus'])) ?></td><td><div class="em-actions">
<?php if($m['MethodStatus']==='draft'): ?><button data-method-id="<?= (int)$m['MethodID'] ?>" data-action="submit">Submit</button><?php elseif($m['MethodStatus']==='under_review'): ?><button data-method-id="<?= (int)$m['MethodID'] ?>" data-action="approve" class="em-primary">Approve</button><?php elseif($m['MethodStatus']==='approved'): ?><button data-method-id="<?= (int)$m['MethodID'] ?>" data-action="retire">Retire</button><?php endif; ?>
</div></td></tr>
<?php endwhile; else: ?><tr><td colspan="7">No efficacy methods configured.</td></tr><?php endif; ?>
</tbody></table>
</div>
<script>
(function(){const root=document.getElementById('efficacyMethods');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';
const msg=root.querySelector('#emMessage'),save=root.querySelector('#emSave');
root.querySelector('#emCreate').addEventListener('submit',async e=>{e.preventDefault();save.disabled=true;msg.textContent='Saving…';try{const r=await fetch('ajax/save_efficacy_method.php',{method:'POST',body:new URLSearchParams(new FormData(e.target))});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Save failed');msg.textContent=d.message;setTimeout(()=>location.reload(),700)}catch(err){msg.textContent=err.message}finally{save.disabled=false}});
root.querySelectorAll('[data-method-id]').forEach(btn=>btn.addEventListener('click',async()=>{btn.disabled=true;try{const r=await fetch('ajax/save_efficacy_method.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:btn.dataset.action,method_id:btn.dataset.methodId})});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Action failed');location.reload()}catch(err){alert(err.message);btn.disabled=false}}));
})();
</script>
<?php $conn->close(); ?>
