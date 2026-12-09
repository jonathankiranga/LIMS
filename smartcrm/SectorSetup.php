<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
$Title = _('Sector Setup');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
?>
<style>
.crm-page{max-width:1100px;margin:24px auto;padding:0 18px;font-family:Arial,sans-serif;color:#263445}
.crm-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.crm-panel{background:#fff;border:1px solid #e5eaf0;border-radius:10px;padding:18px;margin-bottom:16px}
.crm-table{width:100%;border-collapse:collapse}.crm-table th,.crm-table td{padding:12px;border-bottom:1px solid #edf0f4;text-align:left}
.crm-table th{background:#f6f8fb}.crm-btn{border:0;border-radius:6px;padding:8px 12px;cursor:pointer}.primary{background:#315edc;color:#fff}.muted{background:#e9edf3;color:#344054}.success{background:#16834a;color:#fff}
.crm-input{padding:9px 11px;border:1px solid #ccd4df;border-radius:6px;min-width:260px}
.crm-status{font-size:12px;padding:4px 8px;border-radius:12px;background:#e7f5ec;color:#176b3a}.crm-status.off{background:#f1f2f4;color:#596273}
</style>
<div class="crm-page">
 <div class="crm-head"><div><h2>Sector Setup</h2><div>Manage the Sector classifications used by Leads and Excel imports.</div></div><a href="Leads.php">Back to Leads</a></div>
 <div class="crm-panel">
  <form id="sectorForm"><input type="hidden" id="sectorId" value="0"><input class="crm-input" id="sectorName" maxlength="150" required placeholder="Sector name"><button class="crm-btn primary" type="submit">Save Sector</button><button class="crm-btn muted" type="button" onclick="resetSectorForm()">Clear</button></form>
  <p id="sectorMessage" role="status"></p>
 </div>
 <div class="crm-panel"><table class="crm-table"><thead><tr><th>Sector</th><th>Key</th><th>Status</th><th>Actions</th></tr></thead><tbody id="sectorRows"><tr><td colspan="4">Loading sectors...</td></tr></tbody></table></div>
</div>
<script>
function sectorRequest(data){var fd=new FormData();Object.keys(data).forEach(function(k){fd.append(k,data[k]);});return fetch('api.php',{method:'POST',body:fd}).then(function(r){return r.json();});}
function loadSectors(){sectorRequest({action:'manageSectors',mode:'list'}).then(function(r){var body=document.getElementById('sectorRows');if(r.error){body.innerHTML='<tr><td colspan="4">'+r.error+'</td></tr>';return;}body.innerHTML=(r.data||[]).map(function(s){return '<tr><td>'+escapeSector(s.sector_name)+'</td><td>'+escapeSector(s.sector_key)+'</td><td><span class="crm-status '+(s.is_active?'':'off')+'">'+(s.is_active?'Active':'Inactive')+'</span></td><td><button class="crm-btn muted" onclick="editSector('+s.id+',\''+escapeSector(s.sector_name).replace(/\\/g,'\\\\').replace(/'/g,\"\\\\'\")+'\')">Edit</button> <button class="crm-btn '+(s.is_active?'muted':'success')+'" onclick="toggleSector('+s.id+','+(s.is_active?0:1)+')">'+(s.is_active?'Deactivate':'Activate')+'</button></td></tr>';}).join('')||'<tr><td colspan="4">No sectors configured.</td></tr>';}).catch(function(){document.getElementById('sectorRows').innerHTML='<tr><td colspan="4">Unable to load sectors.</td></tr>';});}
function escapeSector(v){return String(v==null?'':v).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function editSector(id,name){document.getElementById('sectorId').value=id;document.getElementById('sectorName').value=name;document.getElementById('sectorName').focus();}
function resetSectorForm(){document.getElementById('sectorId').value='0';document.getElementById('sectorForm').reset();}
function toggleSector(id,active){sectorRequest({action:'manageSectors',mode:'toggle',id:id,is_active:active}).then(function(r){if(r.error){document.getElementById('sectorMessage').textContent=r.error;return;}document.getElementById('sectorMessage').textContent='Sector status updated.';loadSectors();});}
document.getElementById('sectorForm').addEventListener('submit',function(e){e.preventDefault();sectorRequest({action:'manageSectors',mode:'save',id:document.getElementById('sectorId').value,sector_name:document.getElementById('sectorName').value}).then(function(r){document.getElementById('sectorMessage').textContent=r.error||'Sector saved.';if(!r.error){resetSectorForm();loadSectors();}});});
loadSectors();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>