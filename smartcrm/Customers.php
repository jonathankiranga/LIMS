<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Customers';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');
$Title = _('Customers');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
unset($extraCrumb);
?>
<style>
.cust-wrap{max-width:1250px;margin:0 auto;padding:20px}
.cust-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.cust-table{width:100%;border-collapse:collapse;background:#fff}
.cust-table th,.cust-table td{padding:11px;border-bottom:1px solid #e6eaee;text-align:left}
.cust-table th{background:#f5f7f9}
.cust-table select{padding:7px;border:1px solid #ccd3da;border-radius:5px}
.cust-save{background:#245b87;color:#fff;border:0;border-radius:5px;padding:7px 11px;cursor:pointer}
.cust-muted{font-size:12px;color:#687782}
.cust-status{font-size:12px;margin-left:7px}
.cust-scroll{overflow-x:auto}
</style>
<div class="cust-wrap">
 <div class="cust-head">
  <div><h2 style="margin:0">Customers</h2><div class="cust-muted">Classify customer records without changing their ERP debtor accounts.</div></div>
  <a href="Opportunities.php" style="background:#687782;color:#fff;padding:9px 13px;border-radius:5px;text-decoration:none">Opportunities</a>
 </div>
 <div class="cust-scroll">
  <table class="cust-table">
   <thead><tr><th>Customer / Company</th><th>Customer Category</th><th>CRM Owner</th><th>Customer Smart Buttons</th><th>Action</th></tr></thead>
   <tbody id="customerRows"><tr><td colspan="5">Loading customers...</td></tr></tbody>
  </table>
 </div>
 <div id="customerMessage" role="status" style="margin-top:12px"></div>
</div>
<script>
(function(){
'use strict';
function esc(v){return String(v===null||v===undefined?'':v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');}
function loadCustomers(){
 var params=new URLSearchParams({action:'listContacts'});
 fetch('api.php?'+params.toString(),{cache:'no-store'}).then(function(r){return r.json();}).then(function(res){
  if(res.error)throw new Error(res.error);
  var data=res.data||[],tbody=document.getElementById('customerRows');
  if(!data.length){tbody.innerHTML='<tr><td colspan="5">No customer records found in this CRM scope.</td></tr>';return;}
  tbody.innerHTML=data.map(function(c){
   var selected=c.client_category||'';
   return '<tr><td><strong>'+esc(c.name||'(Unnamed customer)')+'</strong><div class="cust-muted">CRM contact #'+Number(c.id)+'</div></td>'+
    '<td><select id="category_'+Number(c.id)+'"><option value="">Unclassified</option><option value="New Client" '+(selected==='New Client'?'selected':'')+'>New Client</option><option value="Existing Client" '+(selected==='Existing Client'?'selected':'')+'>Existing Client</option></select></td>'+
    '<td>'+esc(c.owner||'Unassigned')+'</td><td>'+
    '<a href="Opportunities.php?contact_id='+Number(c.id)+'">Opportunities ('+Number(c.opportunity_count||0)+')</a> · '+
    '<a href="Communications.php?contact_id='+Number(c.id)+'">Activities ('+Number(c.activity_count||0)+')</a> · '+
    '<a href="QuotationRequests.php?contact_id='+Number(c.id)+'">Quotation Requests ('+Number(c.quotation_request_count||0)+')</a> · '+
    '<a href="QuotationRequests.php?contact_id='+Number(c.id)+'&linked_only=1">ERP Quotations ('+Number(c.erp_quotation_count||0)+')</a></td>'+
    '<td><button class="cust-save" type="button" onclick="window.saveCustomerCategory('+Number(c.id)+')">Save</button><span class="cust-status" id="status_'+Number(c.id)+'"></span></td></tr>';
  }).join('');
 }).catch(function(e){document.getElementById('customerRows').innerHTML='<tr><td colspan="4">'+esc(e.message)+'</td></tr>';});
}
window.saveCustomerCategory=function(id){
 var category=document.getElementById('category_'+id).value;
 var status=document.getElementById('status_'+id);
 if(!category){status.textContent='Choose a category';return;}
 var body=new URLSearchParams({action:'saveContact',id:String(id),client_category:category});
 fetch('api.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()}).then(function(r){return r.json();}).then(function(res){
  if(!res.ok)throw new Error(res.error||'Unable to save category');
  status.textContent='Saved';status.style.color='#16794b';
 }).catch(function(e){status.textContent=e.message;status.style.color='#b42318';});
};
loadCustomers();
})();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
