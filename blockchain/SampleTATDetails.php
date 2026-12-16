<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once 'db_connection.php';
if (trim((string)($_SESSION['UserID'] ?? '')) === '') {
    header('Location: index.php');
    exit;
}
$sampleId = trim((string)($_GET['sample_id'] ?? ''));
if ($sampleId === '') { http_response_code(400); echo 'Sample ID is required.'; exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sample TAT Details</title>
<link rel="stylesheet" href="bootstrap-5.3.3-dist/css/bootstrap.min.css">
<style>
body{background:#f4f6f8;color:#263746}.tat-shell{max-width:1100px;margin:28px auto;padding:0 14px}.tat-panel{background:#fff;border:1px solid #e1e7ec;border-radius:10px;padding:18px;margin-bottom:16px}.tat-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.tat-field{background:#f7f9fb;border-radius:7px;padding:12px}.tat-label{font-size:11px;color:#687782;text-transform:uppercase;font-weight:700}.tat-value{font-size:16px;font-weight:650;margin-top:4px;overflow-wrap:anywhere}.tat-status{display:inline-block;padding:5px 9px;border-radius:5px;background:#e8eef7;color:#345b8c;font-weight:700}.tat-status.overdue,.tat-status.completed_late{background:#fbe5e5;color:#a12b2b}.tat-status.approaching_deadline{background:#fff0d9;color:#986515}.tat-status.completed_within_tat{background:#dff2e5;color:#216b3a}.tat-status.paused{background:#eee8ff;color:#6545a5}.tat-actions{display:flex;gap:9px;flex-wrap:wrap;align-items:end}.tat-actions label{flex:1;min-width:220px}.tat-actions textarea{width:100%;min-height:68px}.tat-muted{color:#71808b;font-size:13px}@media(max-width:700px){.tat-grid{grid-template-columns:1fr 1fr}}@media(max-width:460px){.tat-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="tat-shell">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div><h2 class="h4 mb-1">Sample TAT Details</h2><div class="tat-muted">Authoritative turnaround-time record from the laboratory.</div></div>
  <a class="btn btn-outline-secondary btn-sm" href="CertificateOfAssesment.php">Back to Approved Samples</a>
 </div>
 <div id="tatError" class="alert alert-danger d-none"></div>
 <section class="tat-panel">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
   <div><h3 class="h5 mb-1" id="sampleTitle"><?php echo htmlspecialchars($sampleId, ENT_QUOTES); ?></h3><div class="tat-muted" id="sampleCustomer"></div></div>
   <span id="tatStatus" class="tat-status">Loading…</span>
  </div>
  <div class="tat-grid" id="tatFields"></div>
  <p class="tat-muted mt-3 mb-0">The clock starts at physical receipt and stops only when the final approved report is formally issued. Email dispatch and preview do not stop the clock.</p>
 </section>
 <section class="tat-panel">
  <h3 class="h6">Authorised TAT pause / resume</h3>
  <p class="tat-muted">Pause only for a documented customer or operational hold. A reason is mandatory and every action is audited.</p>
  <div class="tat-actions">
   <label class="form-label">Reason<textarea id="pauseReason" class="form-control" maxlength="2000" placeholder="Enter the reason for pausing the TAT clock"></textarea></label>
   <button id="pauseButton" class="btn btn-warning btn-sm" type="button">Pause TAT</button>
   <button id="resumeButton" class="btn btn-primary btn-sm" type="button">Resume TAT</button>
  </div>
  <div id="pauseMessage" class="small mt-2"></div>
 </section>
 <section class="tat-panel">
  <h3 class="h6">Pause history</h3>
  <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Paused</th><th>Resumed</th><th>Reason</th><th>Paused by</th><th>Resumed by</th></tr></thead><tbody id="pauseRows"><tr><td colspan="5">Loading…</td></tr></tbody></table></div>
 </section>
</div>
<script>
(function(){
 const sampleId=<?php echo json_encode($sampleId); ?>;
 const fields=document.getElementById('tatFields');
 const status=document.getElementById('tatStatus');
 const error=document.getElementById('tatError');
 function esc(v){return String(v===null||v===undefined||v===''?'—':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];});}
 function duration(seconds){if(seconds===null||seconds===undefined)return '—';seconds=Math.abs(Number(seconds));const days=Math.floor(seconds/86400),hours=Math.floor((seconds%86400)/3600),mins=Math.floor((seconds%3600)/60);return (days?days+'d ':'')+(hours?hours+'h ':'')+mins+'m';}
 function field(label,value){return '<div class="tat-field"><div class="tat-label">'+esc(label)+'</div><div class="tat-value">'+esc(value)+'</div></div>';}
 function load(){
  fetch('ajax/get_sample_tat.php?sampleID='+encodeURIComponent(sampleId),{credentials:'same-origin'})
   .then(r=>r.json().then(d=>({ok:r.ok,data:d}))).then(result=>{
    if(!result.ok||!result.data.success)throw new Error(result.data.message||'Unable to load TAT details.');
    const d=result.data, t=d.tat, s=d.sample||{};
    error.classList.add('d-none');
    document.getElementById('sampleTitle').textContent=sampleId+' · '+(s.StandardName||'');
    document.getElementById('sampleCustomer').textContent=(s.CustomerName||'')+' ('+(s.CustomerID||'')+') · Batch '+(s.DocumentNo||'');
    status.className='tat-status '+t.tat_status;
    status.textContent=t.tat_status.replace(/_/g,' ');
    let remaining=t.remaining_seconds===null?'—':(t.remaining_seconds<0?duration(t.remaining_seconds)+' overdue':duration(t.remaining_seconds)+' remaining');
    fields.innerHTML=field('Quoted TAT',t.tat_days>0?t.tat_days+' days':'Not specified')+
      field('Day-count rule',t.day_count_mode)+field('Physical receipt / clock start',t.received_at)+
      field('Expected completion',t.deadline_at)+field('Elapsed active time',duration(t.elapsed_seconds))+
      field('Remaining / overdue',remaining)+field('Final report issued',t.report_issued_at)+
      field('Final TAT outcome',t.outcome||'Pending');
    const rows=d.pauses||[];
    document.getElementById('pauseRows').innerHTML=rows.length?rows.map(p=>'<tr><td>'+esc(p.paused_at)+'</td><td>'+esc(p.resumed_at)+'</td><td>'+esc(p.reason)+'</td><td>'+esc(p.paused_by)+'</td><td>'+esc(p.resumed_by)+'</td></tr>').join(''):'<tr><td colspan="5">No pause history.</td></tr>';
    document.getElementById('pauseButton').disabled=!!t.is_paused||!!t.report_issued_at;
    document.getElementById('resumeButton').disabled=!t.is_paused||!!t.report_issued_at;
   }).catch(e=>{error.textContent=e.message;error.classList.remove('d-none');});
 }
 function change(action){
  const reason=document.getElementById('pauseReason').value.trim();
  if(action==='pause'&&!reason){document.getElementById('pauseMessage').textContent='Enter a reason before pausing.';return;}
  const body=new URLSearchParams({sampleID:sampleId,action:action,reason:reason});
  fetch('ajax/manage_sample_tat_pause.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString(),credentials:'same-origin'})
   .then(r=>r.json().then(d=>({ok:r.ok,data:d}))).then(result=>{
    if(!result.ok||!result.data.success)throw new Error(result.data.message||'Unable to update TAT pause.');
    document.getElementById('pauseMessage').textContent=result.data.message;
    document.getElementById('pauseReason').value='';load();
   }).catch(e=>{document.getElementById('pauseMessage').textContent=e.message;});
 }
 document.getElementById('pauseButton').addEventListener('click',()=>change('pause'));
 document.getElementById('resumeButton').addEventListener('click',()=>change('resume'));
 load();
})();
</script>
</body>
</html>
