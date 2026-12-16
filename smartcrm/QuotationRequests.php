<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Quotation Requests';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');
$Title = _('Quotation Requests');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
unset($extraCrumb);
$OpportunityId = isset($_GET['opportunity_id']) ? (int)$_GET['opportunity_id'] : 0;
$LinkedOnly = isset($_GET['linked_only']) && (string)$_GET['linked_only'] === '1';
?>
<style>
.qr-wrap{max-width:1450px;margin:0 auto;padding:20px}
.qr-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.qr-head h2{margin:0;color:#273746}
.qr-panel{background:#fff;border:1px solid #e1e5e9;border-radius:9px;padding:18px;margin-bottom:18px}
.qr-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.qr-field label{display:block;font-weight:600;font-size:13px;margin-bottom:5px}
.qr-field input,.qr-field select,.qr-field textarea{width:100%;padding:9px;border:1px solid #ccd3da;border-radius:5px;box-sizing:border-box}
.qr-field textarea{min-height:95px}
.qr-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
.qr-btn{border:0;border-radius:5px;padding:9px 14px;cursor:pointer;background:#245b87;color:#fff}
.qr-btn.secondary{background:#687782}
.qr-btn:disabled{opacity:.55;cursor:not-allowed}
.qr-table-wrap{overflow-x:auto}
.qr-table{width:100%;border-collapse:collapse;min-width:1100px}
.qr-table th,.qr-table td{padding:10px;border-bottom:1px solid #e7ebef;text-align:left;vertical-align:top}
.qr-table th{background:#f5f7f9;font-size:12px}
.qr-status{display:inline-block;padding:3px 8px;border-radius:3px;background:#eee;font-size:11px;font-weight:600;text-transform:capitalize}.qr-status-submitted{background:#e8eef7;color:#345b8c}.qr-status-in_progress{background:#fff0d9;color:#986515}.qr-status-quoted{background:#dff2e5;color:#216b3a}.qr-status-cancelled{background:#fbe5e5;color:#a33232}
.qr-error{color:#b42318;margin-top:10px}
.qr-muted{color:#687782;font-size:12px}
#qrQuotePicker{display:none;margin-top:12px;padding:12px;border:1px solid #dce3e8;border-radius:6px}
 .qr-scope{display:flex;align-items:center;gap:7px;font-size:12px;color:#687782}.qr-scope select{padding:8px;border:1px solid #ccd3da;border-radius:5px;background:#fff}
@media(max-width:700px){.qr-wrap{padding:10px}.qr-panel{padding:12px}.qr-scope{width:100%}}
</style>
<div class="qr-wrap">
  <div class="qr-head">
    <div><h2>Quotation Requests</h2><div class="qr-muted">Track requests here; prepare and issue the actual quotation in the Accounting System.</div></div>
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
      <label class="qr-scope" for="qrScope">Visibility
        <select id="qrScope" onchange="setCrmScope(this.value)">
          <?php echo crm_scope_options('My Requests', 'All Requests', 'Unassigned Requests'); ?>
        </select>
      </label>
      <a class="qr-btn secondary" href="Opportunities.php" style="text-decoration:none">Back to Opportunities</a>
    </div>
  </div>
  <div class="qr-panel" style="display:<?php echo $LinkedOnly ? 'none' : 'block'; ?>">
    <h3 style="margin-top:0">Submit a quotation request</h3>
    <form id="qrForm">
      <div class="qr-form-grid">
        <div class="qr-field"><label for="qrRequestRef">Quotation request reference</label><input type="text" id="qrRequestRef" value="Loading next reference..." readonly aria-readonly="true"><div class="qr-muted">Preview only. The permanent number is allocated when you submit.</div></div>
        <div class="qr-field"><label for="qrOpportunity">Opportunity *</label><select id="qrOpportunity" name="opportunity_id" required><option value="">Loading opportunities...</option></select></div>
        <div class="qr-field"><label for="qrCurrency">Customer currency *</label><select id="qrCurrency" name="currency_code" required><option value="">Loading currencies...</option></select><div class="qr-muted">Used only when CRM must create a new Accounting debtor. Existing debtor currency is retained.</div></div>\n        <div class="qr-field"><label for="qrDate">Request date *</label><input type="date" id="qrDate" name="request_date" required value="<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES); ?>"></div>
      </div>
      <div class="qr-field" style="margin-top:14px"><label for="qrScope">Quotation scope / requirements *</label><textarea id="qrScope" name="scope_description" required maxlength="10000" placeholder="Describe the tests, services, quantities, locations, client requirements and any other information Finance needs to prepare the quotation."></textarea></div>
      <div class="qr-actions"><button class="qr-btn" type="submit">Submit Request</button></div>
      <div id="qrFormMessage" class="qr-error" role="alert"></div>
    </form>
  </div>
  <div class="qr-panel">
    <h3 style="margin-top:0"><?php echo $LinkedOnly ? 'Linked ERP Quotations' : 'Request register'; ?></h3>
    <div class="qr-table-wrap"><table class="qr-table">
      <thead><tr><th>Request Ref</th><th>Date</th><th>Customer / Opportunity</th><th>Requested By / Responsible Marketer</th><th>Scope</th><th>Status</th><th>ERP Quotation</th><th>Actions</th></tr></thead>
      <tbody id="qrRows"><tr><td colspan="8">Loading quotation requests...</td></tr></tbody>
    </table></div>
  </div>
  <div id="qrQuotePicker">
    <strong id="qrQuotePickerTitle">Link an ERP quotation</strong>
    <div class="qr-muted">Only existing the Accounting System quotations for the uniquely mapped debtor account are listed. CRM does not create or copy quotation lines or values.</div>
    <div class="qr-form-grid" style="margin-top:10px">
      <div class="qr-field"><label for="qrQuoteSelect">Existing ERP quotation</label><select id="qrQuoteSelect"><option value="">Select quotation...</option></select></div>
    </div>
    <div class="qr-actions"><button type="button" class="qr-btn" id="qrLinkQuote">Link quotation</button><button type="button" class="qr-btn secondary" onclick="document.getElementById('qrQuotePicker').style.display='none'">Close</button></div>
    <div id="qrQuoteMessage" class="qr-error" role="alert"></div>
  </div>
</div>
<script>
<?php echo crm_scope_js(); ?>
(function(){
'use strict';
var opportunityId = <?php echo (int)$OpportunityId; ?>;
var currentLinkRequestId = 0;
function esc(value){return String(value===null||value===undefined?'':value).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');}
function apiGet(action, params){
  var q=new URLSearchParams(params||{});q.set('action',action);
  return fetch('api.php?'+q.toString(),{cache:'no-store'}).then(function(r){return r.json();}).then(function(x){if(x.error)throw new Error(x.error);return x;});
}
function apiPost(action, params){
  var body=new URLSearchParams(params||{});body.set('action',action);
  return fetch('api.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()}).then(function(r){return r.json();}).then(function(x){if(!x.ok)throw new Error(x.error||'Request failed');return x;});
}
function loadRequestReference(){
 var field=document.getElementById('qrRequestRef');
 field.value='Loading next reference...';
 return apiGet('previewQuotationRequestNumber').then(function(res){
   field.value=(res.data&&res.data.request_ref)?res.data.request_ref:'Unavailable';
 }).catch(function(e){
   field.value='Unavailable';
   document.getElementById('qrFormMessage').textContent=e.message;
 });
}
function loadCurrencies(){\n return apiGet('listQuotationCurrencies').then(function(res){var select=document.getElementById('qrCurrency');select.innerHTML='<option value=\"\">Select currency...</option>';(res.data||[]).forEach(function(c){var o=document.createElement('option');o.value=c.code;o.textContent=c.code+' — '+c.name;select.appendChild(o);});}).catch(function(e){document.getElementById('qrFormMessage').textContent=e.message;});\n}\nfunction loadOpportunities(){
 return apiGet('listOpportunities').then(function(res){
   var select=document.getElementById('qrOpportunity');select.innerHTML='<option value="">Select opportunity...</option>';
   (res.data||[]).forEach(function(o){var option=document.createElement('option');option.value=o.id;option.textContent=o.opportunity_name+' (#'+o.id+')';select.appendChild(option);});
   if(opportunityId){select.value=String(opportunityId);select.disabled=true;}
 }).catch(function(e){document.getElementById('qrFormMessage').textContent=e.message;});
}
function loadRequests(){
 var params=opportunityId?{opportunity_id:String(opportunityId)}:{};
  var customerId=new URLSearchParams(window.location.search).get('contact_id');
  if(customerId) params.contact_id=customerId;
  if(<?php echo $LinkedOnly ? 'true' : 'false'; ?>) params.linked_only='1';
  return apiGet('listQuotationRequests',params).then(function(res){
   var rows=document.getElementById('qrRows'),data=res.data||[];
   if(!data.length){rows.innerHTML='<tr><td colspan="8">No quotation requests found.</td></tr>';return;}
   rows.innerHTML=data.map(function(r){
     var quote='<span class="qr-muted">Not linked</span>';
     if(r.erp_quote_entryno){
       var quoteNo=r.live_erp_quote_documentno||r.erp_quote_documentno||('Entry '+r.erp_quote_entryno);
       var quoteMeta=[];
       if(r.live_erp_quote_date) quoteMeta.push(r.live_erp_quote_date);
       if(r.live_erp_currency) quoteMeta.push(r.live_erp_currency);
       if(r.live_erp_quote_status!==null && r.live_erp_quote_status!==undefined) quoteMeta.push('ERP status '+r.live_erp_quote_status);
       quote='<a href="ERPQuotationView.php?entryno='+Number(r.erp_quote_entryno)+'">'+esc(quoteNo)+'</a>'+(quoteMeta.length?'<div class="qr-muted">'+esc(quoteMeta.join(' · '))+'</div>':'');
     }
     var actions='';
     if(r.erp_quote_entryno){actions='<span class="qr-muted">Linked to ERP</span>';}
     else if(r.status!=='cancelled'){
       actions='<button type="button" class="qr-btn" onclick="window.openQuotePicker('+Number(r.id)+')">Link ERP quotation</button>';
       if(r.status==='submitted') actions+=' <button type="button" class="qr-btn secondary" onclick="window.changeRequestStatus('+Number(r.id)+',\'in_progress\')">Mark in progress</button>';
       actions+=' <button type="button" class="qr-btn secondary" onclick="window.changeRequestStatus('+Number(r.id)+',\'cancelled\')">Cancel</button>';
     } else { actions='<span class="qr-muted">Cancelled</span>'; }
     var responsible=esc(r.requested_by_name||r.requested_by||'');
     var assigned=esc(r.assigned_to_name||'Unassigned');
     var statusKey=String(r.status||'submitted').toLowerCase().replace(/[^a-z0-9_-]/g,'');
     return '<tr><td><strong>'+esc(r.request_ref)+'</strong></td><td>'+esc(r.request_date)+'</td><td>'+esc(r.customer_name)+'<div class="qr-muted">'+esc(r.opportunity_name)+'</div></td><td>'+responsible+'<div class="qr-muted">Responsible: '+assigned+'</div></td><td>'+esc(r.scope_description)+'</td><td><span class="qr-status qr-status-'+statusKey+'">'+esc(r.status)+'</span></td><td>'+quote+'</td><td>'+actions+'</td></tr>';
   }).join(''); }).catch(function(e){document.getElementById('qrRows').innerHTML='<tr><td colspan="8" class="qr-error">'+esc(e.message)+'</td></tr>';});
}
window.openQuotePicker=function(id){
 currentLinkRequestId=id;
 var box=document.getElementById('qrQuotePicker'),select=document.getElementById('qrQuoteSelect'),msg=document.getElementById('qrQuoteMessage');
 box.style.display='block';msg.textContent='';select.innerHTML='<option value="">Loading quotations...</option>';
 apiGet('listErpQuotesForRequest',{id:String(id)}).then(function(res){
   select.innerHTML='<option value="">Select quotation...</option>';
   (res.data||[]).forEach(function(q){var o=document.createElement('option');o.value=q.entryno;o.textContent=q.documentno+' — '+(q.docdate||'')+' — '+(q.customername||'')+' — '+(q.currencycode||'')+' — ERP status '+(q.status===null?'':q.status);select.appendChild(o);});
   if(!(res.data||[]).length) msg.textContent='No unlinked ERP quotations were found for this customer.';
 }).catch(function(e){select.innerHTML='<option value="">Unavailable</option>';msg.textContent=e.message;});
};
window.changeRequestStatus=function(id,status){
 if(status==='cancelled' && !window.confirm('Cancel this quotation request? This cannot be undone from the request register.')) return;
 apiPost('updateQuotationRequestStatus',{id:String(id),status:status}).then(loadRequests).catch(function(e){alert(e.message);});
};
document.getElementById('qrLinkQuote').addEventListener('click',function(){
 var entry=document.getElementById('qrQuoteSelect').value;
 if(!entry){document.getElementById('qrQuoteMessage').textContent='Select an ERP quotation first.';return;}
 apiPost('linkErpQuotation',{id:String(currentLinkRequestId),erp_quote_entryno:entry}).then(function(){
   document.getElementById('qrQuotePicker').style.display='none';loadRequests();
 }).catch(function(e){document.getElementById('qrQuoteMessage').textContent=e.message;});
});
document.getElementById('qrForm').addEventListener('submit',function(e){
 e.preventDefault();var msg=document.getElementById('qrFormMessage');msg.textContent='';
 var fd=new FormData(this);
 apiPost('saveQuotationRequest',{opportunity_id:fd.get('opportunity_id'),currency_code:fd.get('currency_code'),request_date:fd.get('request_date'),scope_description:fd.get('scope_description')}).then(function(res){
   msg.style.color='#16794b';msg.textContent='Request '+res.request_ref+' submitted.';
   document.getElementById('qrScope').value='';
   loadRequestReference();
   loadRequests();
 }).catch(function(err){msg.style.color='#b42318';msg.textContent=err.message;});
});
loadRequestReference();loadCurrencies();loadOpportunities();loadRequests();
})();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
