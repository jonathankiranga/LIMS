<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/functions/efficacy_report_support.php';

$userId = (int)($_SESSION['UserID'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo '<div class="alert alert-warning">Your session has expired. Please sign in again.</div>';
    exit;
}
if (!efficacy_user_can_access_menu($conn, $userId, 'efficacy_reports.php') && $userId !== 1) {
    http_response_code(403);
    echo '<div class="alert alert-danger">You are not authorised to access efficacy reports.</div>';
    exit;
}

$search = trim((string)($_GET['q'] ?? ''));
$sql = "
    SELECT es.StudyID, es.StudyCode, es.SampleID, es.StudyStartDate, es.StudyStatus,
           es.MethodNameSnapshot, es.ScheduleNameSnapshot,
           sh.DocumentNo, sh.CustomerName,
           COALESCE(observation_totals.ObservationCount, 0) AS ObservationCount,
           COALESCE(observation_totals.ApprovedObservationCount, 0) AS ApprovedObservationCount,
           email_totals.LastEmailedAt
    FROM efficacy_studies es
    INNER JOIN sample_tests st ON st.TestID = es.TestID
    INNER JOIN sample_header sh ON sh.HeaderID = st.HeaderID
    LEFT JOIN (
        SELECT StudyID, COUNT(*) AS ObservationCount,
               SUM(CASE WHEN ObservationStatus = 'approved' THEN 1 ELSE 0 END) AS ApprovedObservationCount
        FROM efficacy_observations GROUP BY StudyID
    ) observation_totals ON observation_totals.StudyID = es.StudyID
    LEFT JOIN (
        SELECT StudyID, MAX(SentAt) AS LastEmailedAt
        FROM efficacy_report_email_log GROUP BY StudyID
    ) email_totals ON email_totals.StudyID = es.StudyID
";
$params = [];
$types = '';
if ($search !== '') {
    $sql .= " WHERE es.StudyCode LIKE ? OR es.SampleID LIKE ? OR sh.DocumentNo LIKE ? OR sh.CustomerName LIKE ?";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
    $types = 'ssss';
}
$sql .= " ORDER BY es.CreatedAt DESC LIMIT 200";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo '<div class="alert alert-danger">Could not load efficacy reports. Please check the efficacy database migration.</div>';
    exit;
}
if ($types !== '') {
    $stmt->bind_param('ssss', $params[0], $params[1], $params[2], $params[3]);
}
$stmt->execute();
$studies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<div id="efficacyReports" style="font-family:Segoe UI,Arial,sans-serif;padding:14px;color:#1f2937">
<style>
#efficacyReports *{box-sizing:border-box}
#efficacyReports .er-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
#efficacyReports h2{font-size:21px;margin:0;color:#172554}
#efficacyReports .er-sub{font-size:12px;color:#64748b;margin-top:4px}
#efficacyReports .er-filter{display:flex;gap:8px;margin:12px 0;flex-wrap:wrap}
#efficacyReports input{border:1px solid #cbd5e1;border-radius:6px;padding:8px 10px;font-size:13px}
#efficacyReports button,#efficacyReports .er-link{border:1px solid #cbd5e1;border-radius:6px;padding:7px 10px;background:#fff;color:#334155;text-decoration:none;font-size:12px;cursor:pointer}
#efficacyReports .er-primary{background:#1d4ed8;color:#fff;border-color:#1d4ed8}
#efficacyReports .er-table-wrap{overflow:auto;border:1px solid #e2e8f0;border-radius:7px;background:#fff}
#efficacyReports table{width:100%;border-collapse:collapse;font-size:12px;min-width:980px}
#efficacyReports th{background:#f1f5f9;color:#475569;text-align:left;font-size:11px;padding:9px;border-bottom:1px solid #cbd5e1}
#efficacyReports td{padding:8px 9px;border-bottom:1px solid #e2e8f0;vertical-align:middle}
#efficacyReports tr:last-child td{border-bottom:0}
#efficacyReports .er-status{font-size:10px;font-weight:700;border-radius:12px;padding:3px 7px;background:#e2e8f0;color:#334155;white-space:nowrap}
#efficacyReports .er-approved{background:#dcfce7;color:#166534}
#efficacyReports .er-muted{color:#64748b}
#efficacyReports .er-modal{display:none;position:fixed;inset:0;background:rgba(15,23,42,.48);z-index:9999;align-items:center;justify-content:center;padding:16px}
#efficacyReports .er-modal.open{display:flex}
#efficacyReports .er-dialog{background:#fff;border-radius:9px;width:min(460px,100%);padding:18px;box-shadow:0 12px 35px rgba(0,0,0,.2)}
#efficacyReports .er-dialog h3{margin:0 0 12px;font-size:17px}
#efficacyReports .er-field{display:block;margin:10px 0;font-size:12px;color:#475569}
#efficacyReports .er-field input{display:block;width:100%;margin-top:4px}
#efficacyReports .er-message{font-size:12px;margin-top:10px}
</style>
<div class="er-head">
  <div><h2>Antimicrobial Efficacy Reports</h2><div class="er-sub">Study summaries, observation results and controlled report delivery.</div></div>
  <span class="er-status">LIMS Efficacy</span>
</div>
<form class="er-filter" method="get">
  <input type="search" name="q" value="<?= efficacy_h($search) ?>" placeholder="Search study, sample, batch or customer" style="min-width:280px;flex:1">
  <button type="submit" class="er-primary">Search</button>
  <button type="button" id="erClear">Clear</button>
</form>
<div class="er-table-wrap">
<table>
<thead><tr><th>Study</th><th>Sample / Batch</th><th>Method</th><th>Schedule</th><th>Start date</th><th>Observations</th><th>Status</th><th>Last email attempt</th><th>Reports</th></tr></thead>
<tbody>
<?php if (!$studies): ?>
<tr><td colspan="9" class="er-muted" style="text-align:center;padding:24px">No efficacy studies found. Create a study before generating an observation report.</td></tr>
<?php else: foreach ($studies as $study):
    $pointStmt = $conn->prepare("SELECT sp.StudyPointID, sp.PointLabel, sp.DayOffset FROM efficacy_study_points sp WHERE sp.StudyID = ? AND sp.PointStatus <> 'waived' AND EXISTS (SELECT 1 FROM efficacy_observations eo WHERE eo.StudyPointID = sp.StudyPointID AND eo.ObservationStatus = 'approved') ORDER BY sp.DayOffset ASC");
    $pointStmt->bind_param('i', $study['StudyID']);
    $pointStmt->execute();
    $reportPoints = $pointStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pointStmt->close();
    $reportPointsJson = htmlspecialchars(json_encode($reportPoints), ENT_QUOTES, 'UTF-8');
?>
<tr>
<td><strong><?= efficacy_h($study['StudyCode']) ?></strong></td>
<td><?= efficacy_h($study['SampleID']) ?><br><span class="er-muted"><?= efficacy_h($study['DocumentNo']) ?></span></td>
<td><?= efficacy_h($study['MethodNameSnapshot']) ?></td>
<td><?= efficacy_h($study['ScheduleNameSnapshot']) ?></td>
<td><?= efficacy_h($study['StudyStartDate']) ?></td>
<td><?= (int)$study['ApprovedObservationCount'] ?> / <?= (int)$study['ObservationCount'] ?> approved</td>
<td><span class="er-status <?= $study['StudyStatus'] === 'approved' ? 'er-approved' : '' ?>"><?= efficacy_h(strtoupper($study['StudyStatus'])) ?></span></td>
<td><?= efficacy_h($study['LastEmailedAt'] ?: '—') ?></td>
<td style="white-space:nowrap">
<a class="er-link" target="_blank" rel="noopener" href="efficacy_report_view.php?study_id=<?= (int)$study['StudyID'] ?>">View</a>
<button type="button" class="er-primary er-email" data-study-id="<?= (int)$study['StudyID'] ?>" data-study-code="<?= efficacy_h($study['StudyCode']) ?>" data-points="<?= $reportPointsJson ?>" <?= $study['StudyStatus'] !== 'approved' ? 'disabled title="Only approved studies can be emailed"' : '' ?>>Email PDF</button>
<button type="button" class="er-history" data-study-id="<?= (int)$study['StudyID'] ?>" data-study-code="<?= efficacy_h($study['StudyCode']) ?>">History</button>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div>
<div id="erEmailModal" class="er-modal" role="dialog" aria-modal="true" aria-labelledby="erEmailTitle">
  <div class="er-dialog">
    <h3 id="erEmailTitle">Email efficacy report</h3>
    <form id="erEmailForm">
      <input type="hidden" name="study_id" id="erStudyId">
      <label class="er-field">Recipient email<input type="email" name="recipient" id="erRecipient" required maxlength="255" placeholder="customer@example.com"></label>
      <label class="er-field">CC (optional)<input type="email" name="cc" id="erCc" maxlength="255" placeholder="quality@example.com"></label>
      <label class="er-field">Report scope<select name="report_scope" id="erScope" style="display:block;width:100%;margin-top:4px;padding:8px;border:1px solid #cbd5e1;border-radius:6px"><option value="study">Complete study report</option></select></label>
      <input type="hidden" name="study_point_id" id="erStudyPointId" value="">
      <div class="er-message" id="erEmailMessage" aria-live="polite"></div>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
        <button type="button" id="erCancel">Cancel</button>
        <button type="submit" class="er-primary" id="erSend">Send PDF</button>
      </div>
    </form>
  </div>
</div>
<div id="erHistoryModal" class="er-modal" role="dialog" aria-modal="true" aria-labelledby="erHistoryTitle">
  <div class="er-dialog" style="width:min(850px,100%)">
    <h3 id="erHistoryTitle">Efficacy report email history</h3>
    <div id="erHistoryBody" style="font-size:12px;max-height:60vh;overflow:auto">Loading…</div>
    <div style="display:flex;justify-content:flex-end;margin-top:12px"><button type="button" id="erHistoryClose">Close</button></div>
  </div>
</div>
</div>
<script>
(function(){
 const root=document.getElementById('efficacyReports');if(!root||root.dataset.ready==='1')return;root.dataset.ready='1';
 const modal=root.querySelector('#erEmailModal'),form=root.querySelector('#erEmailForm'),message=root.querySelector('#erEmailMessage'),send=root.querySelector('#erSend');
 const historyModal=root.querySelector('#erHistoryModal'),historyBody=root.querySelector('#erHistoryBody');
 root.querySelectorAll('.er-email').forEach(btn=>btn.addEventListener('click',()=>{
   root.querySelector('#erStudyId').value=btn.dataset.studyId;
   root.querySelector('#erEmailTitle').textContent='Email efficacy report — '+btn.dataset.studyCode;
   const scope=root.querySelector('#erScope');scope.innerHTML='<option value="study">Complete study report</option>';
   try{JSON.parse(btn.dataset.points||'[]').forEach(point=>{const option=document.createElement('option');option.value='observation:'+point.StudyPointID;option.textContent='Observation report — '+point.PointLabel+' (Day '+point.DayOffset+')';scope.appendChild(option)})}catch(error){}
   root.querySelector('#erStudyPointId').value='';
   scope.onchange=()=>{const value=scope.value;root.querySelector('#erStudyPointId').value=value.startsWith('observation:')?value.split(':')[1]:'';};
   root.querySelector('#erRecipient').value='';root.querySelector('#erCc').value='';
   message.textContent='The report will be attached as a PDF. Only approved studies can be emailed.';
   message.style.color='#475569';modal.classList.add('open');
 }));
 function close(){modal.classList.remove('open')}
 root.querySelector('#erCancel').addEventListener('click',close);
 root.querySelector('#erHistoryClose').addEventListener('click',()=>historyModal.classList.remove('open'));
 historyModal.addEventListener('click',e=>{if(e.target===historyModal)historyModal.classList.remove('open')});
 root.querySelectorAll('.er-history').forEach(btn=>btn.addEventListener('click',async()=>{
   historyModal.classList.add('open');root.querySelector('#erHistoryTitle').textContent='Email history — '+btn.dataset.studyCode;historyBody.textContent='Loading history…';
   try{const response=await fetch('ajax/get_efficacy_email_history.php?study_id='+encodeURIComponent(btn.dataset.studyId));const data=await response.json();if(!response.ok||!data.success)throw new Error(data.message||'Could not load history.');
     if(!data.records.length){historyBody.textContent='No email attempts have been recorded.';return}
     const table=document.createElement('table');table.style.cssText='width:100%;border-collapse:collapse;font-size:12px';
     const head=document.createElement('thead');head.innerHTML='<tr><th style="text-align:left;padding:7px;background:#f1f5f9">Sent</th><th style="text-align:left;padding:7px;background:#f1f5f9">Report</th><th style="text-align:left;padding:7px;background:#f1f5f9">Recipient</th><th style="text-align:left;padding:7px;background:#f1f5f9">CC</th><th style="text-align:left;padding:7px;background:#f1f5f9">Subject</th><th style="text-align:left;padding:7px;background:#f1f5f9">Status</th><th style="text-align:left;padding:7px;background:#f1f5f9">Sent by</th><th style="text-align:left;padding:7px;background:#f1f5f9">Message</th></tr>';table.appendChild(head);
     const body=document.createElement('tbody');data.records.forEach(row=>{const tr=document.createElement('tr');[row.SentAt,(row.ReportScope==='observation'?(row.PointLabel||'Observation'):'Complete study'),row.RecipientEmail,row.CcEmail,row.Subject,row.DeliveryStatus,row.SentByName,row.DeliveryMessage].forEach(value=>{const td=document.createElement('td');td.style.cssText='padding:7px;border-top:1px solid #e2e8f0;vertical-align:top';td.textContent=value||'—';tr.appendChild(td)});body.appendChild(tr)});table.appendChild(body);historyBody.replaceChildren(table);
   }catch(error){historyBody.textContent=error.message}
 }));
 modal.addEventListener('click',e=>{if(e.target===modal)close()});
 root.querySelector('#erClear').addEventListener('click',()=>{window.location.href='efficacy_reports.php'});
 form.addEventListener('submit',async e=>{
   e.preventDefault();
   const selectedScope=root.querySelector('#erScope').value;
   const payload=new URLSearchParams(new FormData(form));
   if(selectedScope.startsWith('observation:')){payload.set('report_scope','observation');payload.set('study_point_id',selectedScope.split(':')[1]);}
   else{payload.set('report_scope','study');payload.set('study_point_id','');}
   send.disabled=true;send.textContent='Sending…';message.textContent='Preparing PDF and sending email…';message.style.color='#475569';
   try{
     const response=await fetch('ajax/email_efficacy_report.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:payload});
     const data=await response.json();
     if(!response.ok||!data.success)throw new Error(data.message||'Email could not be sent.');
     message.textContent=data.message+' Recipient: '+data.recipient;message.style.color='#166534';
     setTimeout(()=>{close();window.location.reload()},1200);
   }catch(error){message.textContent=error.message;message.style.color='#b91c1c'}
   finally{send.disabled=false;send.textContent='Send PDF'}
 });
})();
</script>
<?php $conn->close(); ?>
