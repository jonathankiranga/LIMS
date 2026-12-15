<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');
$Title = _('Archived Opportunities');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
?>
<style>
.crm-page{max-width:1200px;margin:24px auto;padding:0 18px;font-family:Arial,sans-serif;color:#263445}
.crm-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.crm-panel{background:#fff;border:1px solid #e5eaf0;border-radius:10px;padding:18px}
.crm-table{width:100%;border-collapse:collapse}.crm-table th,.crm-table td{padding:12px;border-bottom:1px solid #edf0f4;text-align:left}.crm-table th{background:#f6f8fb}
.crm-btn{border:0;border-radius:6px;padding:8px 12px;cursor:pointer}.primary{background:#315edc;color:#fff}.muted{background:#e9edf3;color:#344054}.crm-input{padding:9px 11px;border:1px solid #ccd4df;border-radius:6px;min-width:250px}
</style>
<div class="crm-page">
 <div class="crm-head"><div><h2>Archived Opportunities</h2><div>Archived opportunities are retained and can be restored to the active pipeline.</div></div><a href="Opportunities.php">Back to Pipeline</a></div>
 <div class="crm-panel">
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px"><input class="crm-input" id="archiveSearch" placeholder="Search opportunity name or description"><button class="crm-btn primary" onclick="loadArchived()">Search</button></div>
  <table class="crm-table"><thead><tr><th>Opportunity</th><th>Pipeline Stage</th><th>Expected Value</th><th>Archived On</th><th>Archived By</th><th>Action</th></tr></thead><tbody id="archiveRows"><tr><td colspan="6">Loading archived opportunities...</td></tr></tbody></table>
  <p id="archiveMessage" role="status"></p>
 </div>
</div>
<script>
function loadArchived(){var q=document.getElementById('archiveSearch').value;fetch('api.php?action=listArchivedOpportunities&search='+encodeURIComponent(q)).then(function(r){return r.json();}).then(function(r){var body=document.getElementById('archiveRows');if(r.error){body.innerHTML='<tr><td colspan="6">'+r.error+'</td></tr>';return;}body.innerHTML=(r.data||[]).map(function(o){return '<tr><td>'+archiveEscape(o.opportunity_name)+'</td><td>'+archiveEscape(o.stage_name||'—')+'</td><td>'+Number(o.expected_value||0).toLocaleString()+'</td><td>'+archiveEscape(o.archived_at||'')+'</td><td>'+archiveEscape(o.archived_by||'')+'</td><td><button class="crm-btn primary" onclick="restoreOpportunity('+Number(o.id)+')">Restore</button></td></tr>';}).join('')||'<tr><td colspan="6">No archived opportunities found.</td></tr>';}).catch(function(){document.getElementById('archiveRows').innerHTML='<tr><td colspan="6">Unable to load archived opportunities.</td></tr>';});}
function archiveEscape(v){return String(v==null?'':v).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function restoreOpportunity(id){if(!confirm('Restore this opportunity to the active pipeline?'))return;var fd=new FormData();fd.append('action','restoreOpportunity');fd.append('id',id);fetch('api.php',{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(r){document.getElementById('archiveMessage').textContent=r.error||'Opportunity restored.';if(!r.error)loadArchived();});}
loadArchived();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>