<?php
if(session_status()===PHP_SESSION_NONE){session_name('BlockchainLIMS');session_start();}
require_once __DIR__.'/db_connection.php';
require_once __DIR__.'/functions/efficacy_report_support.php';
$userId=(int)($_SESSION['UserID']??0);
if($userId<=0){http_response_code(401);echo 'Session expired.';exit;}
if(!efficacy_user_can_access_menu($conn,$userId,'efficacy_parameters.php')&&$userId!==1){http_response_code(403);echo 'Not authorised.';exit;}
$result=$conn->query("SELECT m.MethodCode,m.MethodName,m.RevisionNo,m.MethodStatus,p.ParameterCode,p.ParameterName,p.ValueType,p.UnitOfMeasure,p.IsMandatory,p.DayOffset,p.DisplayOrder FROM efficacy_method_parameters p INNER JOIN efficacy_methods m ON m.MethodID=p.MethodID WHERE p.IsActive=1 ORDER BY m.MethodCode,m.RevisionNo DESC,p.DisplayOrder,p.ParameterName");
?>
<div style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<h2 style="font-size:21px;color:#172554;margin:0">Efficacy Parameters</h2>
<p style="font-size:12px;color:#64748b;margin:4px 0 14px">Parameters are defined as part of a controlled efficacy method revision. Create a new method revision to change its parameter set; approved study snapshots remain unchanged.</p>
<div style="overflow:auto;border:1px solid #e2e8f0;border-radius:7px;background:#fff">
<table style="width:100%;border-collapse:collapse;font-size:12px">
<thead><tr style="background:#f1f5f9;color:#475569;text-align:left"><th style="padding:9px">Method</th><th style="padding:9px">Code</th><th style="padding:9px">Parameter</th><th style="padding:9px">Type</th><th style="padding:9px">Unit</th><th style="padding:9px">Required</th><th style="padding:9px">Observation day</th><th style="padding:9px">Method status</th></tr></thead><tbody>
<?php if($result&&$result->num_rows):while($p=$result->fetch_assoc()):?>
<tr><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($p['MethodCode'].' Rev '.$p['RevisionNo']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($p['ParameterCode']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($p['ParameterName']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($p['ValueType']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h($p['UnitOfMeasure']) ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= (int)$p['IsMandatory']===1?'Yes':'No' ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= $p['DayOffset']===null?'Every observation':'Day '.(int)$p['DayOffset'] ?></td><td style="padding:8px;border-top:1px solid #e2e8f0"><?= efficacy_h(strtoupper($p['MethodStatus'])) ?></td></tr>
<?php endwhile;else:?><tr><td colspan="8" style="padding:18px;text-align:center;color:#64748b">No efficacy parameters have been configured. Add them while creating a method revision.</td></tr><?php endif;?>
</tbody></table></div>
</div>
<?php $conn->close(); ?>
