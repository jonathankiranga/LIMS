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
.cust-toolbar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 12px}
.cust-search{width:min(360px,100%);padding:8px 10px;border:1px solid #cfcfcf;border-radius:3px}
.cust-smart-buttons{display:flex;gap:5px;flex-wrap:wrap;min-width:290px}
.cust-smart-buttons a{display:inline-flex;align-items:center;gap:5px;padding:5px 8px;border:1px solid #ddd;border-radius:3px;background:#fff;font-size:12px;white-space:nowrap}
.cust-smart-buttons a:hover{background:#f4eef2;border-color:#cbb9c5;text-decoration:none}
.cust-smart-buttons strong{color:#714b67;font-size:13px}
.cust-category{min-width:145px}
.cust-owner{font-size:12px;color:#777}
.cust-category-cell{min-width:190px}
.crm-category-badge{display:inline-flex;align-items:center;padding:4px 9px;border-radius:999px;font-size:11px;font-weight:700;line-height:1.35;white-space:nowrap;border:1px solid transparent}
.crm-category-new{background:#e8f1ff;color:#174ea6;border-color:#c7dcff}
.crm-category-existing{background:#e7f5ec;color:#176b3a;border-color:#bfe4cc}
.crm-category-expansion{background:#f1eaff;color:#6236a4;border-color:#d9c8ff}
.crm-category-unclassified{background:#f1f3f5;color:#59636e;border-color:#dce1e6}
.cust-category-control{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.cust-category-filter,.cust-page-size{padding:8px 10px;border:1px solid #cfcfcf;border-radius:3px;background:#fff}
.cust-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:14px}
.cust-page-controls{display:flex;align-items:center;gap:8px}
.cust-page-btn{padding:7px 12px;border:1px solid #ccd3da;border-radius:4px;background:#fff;cursor:pointer}
.cust-page-btn:disabled{opacity:.45;cursor:not-allowed}
</style>
<div class="cust-wrap">
 <div class="cust-head">
  <div><h2 style="margin:0">Customers</h2><div class="cust-muted">Accounting debtor master with CRM ownership and customer classification.</div></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
   <a href="Opportunities.php" style="background:#687782;color:#fff;padding:9px 13px;border-radius:5px;text-decoration:none">Opportunities</a>
  </div>
 </div>
 <div class="cust-toolbar">
  <div style="display:flex;gap:8px;flex-wrap:wrap"><input type="search" id="customerSearch" class="cust-search" placeholder="Search customers..." oninput="window.searchCustomers()"><select id="customerCategoryFilter" class="cust-category-filter" onchange="window.changeCustomerFilter()"><option value="">All customer categories</option><option value="New Client">New Clients</option><option value="Existing Client">Existing Clients</option><option value="__unclassified__">Unclassified</option></select></div>
  <span class="cust-muted">Customer records · CRM workspace</span>
 </div>
 <div class="cust-scroll">
  <table class="cust-table">
   <thead><tr><th>Customer / Company</th><th>Account Details</th><th>Customer Category</th><th>CRM Owner</th><th>Customer Smart Buttons</th><th>Action</th></tr></thead>
   <tbody id="customerRows"><tr><td colspan="6">Loading customers...</td></tr></tbody>
  </table>
 </div>
 <div class="cust-pagination"><span id="customerPageInfo" class="cust-muted">Loading customer records...</span><div class="cust-page-controls"><label for="customerPageSize" class="cust-muted">Rows per page</label><select id="customerPageSize" class="cust-page-size" onchange="window.changeCustomerPageSize()"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select><button type="button" id="customerPrev" class="cust-page-btn" onclick="window.changeCustomerPage(-1)" disabled>Previous</button><button type="button" id="customerNext" class="cust-page-btn" onclick="window.changeCustomerPage(1)" disabled>Next</button></div></div>
 <div id="customerMessage" role="status" style="margin-top:12px"></div>
</div>
<script>
(function(){
'use strict';
var currentPage=1, totalPages=1, searchTimer=null;
function esc(v){return String(v===null||v===undefined?'':v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');}
function loadCustomers(){
 var pageSize=document.getElementById('customerPageSize').value;
 var params=new URLSearchParams({action:'listContacts',page:String(currentPage),per_page:pageSize,search:document.getElementById('customerSearch').value,category:document.getElementById('customerCategoryFilter').value});
 var tbody=document.getElementById('customerRows');
 tbody.innerHTML='<tr><td colspan="6">Loading customers...</td></tr>';
 fetch('api.php?'+params.toString(),{cache:'no-store'}).then(function(r){return r.json();}).then(function(res){
  if(res.error)throw new Error(res.error);
  var data=res.data||[],pg=res.pagination||{};
  currentPage=Number(pg.page||1);totalPages=Number(pg.total_pages||1);
  if(!data.length){tbody.innerHTML='<tr><td colspan="6">No debtor customer accounts found for this search and CRM scope.</td></tr>';}
  else tbody.innerHTML=data.map(function(c){
   var selected=c.client_category||'';
   var categoryClass=selected==='New Client'?'crm-category-new':(selected==='Existing Client'?'crm-category-existing':'crm-category-unclassified');
   var categoryLabel=selected||'Unclassified', contactId=Number(c.contact_id||0), links='';
   if(contactId>0){
    links='<a href="Opportunities.php?contact_id='+contactId+'"><strong>'+Number(c.opportunity_count||0)+'</strong> Opportunities</a>'+
     '<a href="Communications.php?contact_id='+contactId+'"><strong>'+Number(c.activity_count||0)+'</strong> Activities</a>'+
     '<a href="QuotationRequests.php?contact_id='+contactId+'"><strong>'+Number(c.quotation_request_count||0)+'</strong> Requests</a>'+
     '<a href="QuotationRequests.php?contact_id='+contactId+'&linked_only=1"><strong>'+Number(c.erp_quotation_count||0)+'</strong> ERP Quotes</a>';
   } else links='<span class="cust-muted">No CRM contact linked</span>';
   links+='<a href="TATMonitoring.php?debtor_pkey='+Number(c.debtor_pkey)+'">Laboratory TAT</a><a href="CRMChatter.php?debtor_pkey='+Number(c.debtor_pkey)+'">Customer Chatter</a><a href="CustomerPayments.php?debtor_pkey='+Number(c.debtor_pkey)+'">Payments &amp; Follow-ups</a>';
   return '<tr data-category="'+esc(selected)+'"><td><strong>'+esc(c.name||'(Unnamed debtor)')+'</strong><div class="cust-muted">ERP account '+esc(c.debtor_itemcode||'')+' · Debtor #'+Number(c.debtor_pkey)+'</div></td>'+
    '<td>'+esc(c.phone||'')+'<div>'+esc(c.email||'')+'</div><div class="cust-muted">'+esc([c.city,c.country].filter(Boolean).join(', '))+'</div><div class="cust-muted">Currency: '+esc(c.currency||'')+' · Posting group: '+esc(c.posting_group||'')+(String(c.inactive)==='1'?' · Inactive':'')+'</div></td>'+
    '<td class="cust-category-cell"><div class="cust-category-control"><span id="category_badge_'+Number(c.id)+'" class="crm-category-badge '+categoryClass+'">'+esc(categoryLabel)+'</span><select id="category_'+Number(c.id)+'" aria-label="Customer category"><option value="">Unclassified</option><option value="New Client" '+(selected==='New Client'?'selected':'')+'>New Client</option><option value="Existing Client" '+(selected==='Existing Client'?'selected':'')+'>Existing Client</option></select></div></td>'+
    '<td>'+esc(c.owner||'Unassigned')+'</td><td><div class="cust-smart-buttons">'+links+'</div></td>'+
    '<td><button class="cust-save" type="button" onclick="window.saveCustomerCategory('+Number(c.id)+')">Save</button><span class="cust-status" id="status_'+Number(c.id)+'"></span></td></tr>';
  }).join('');
  var total=Number(pg.total||0),first=total?((currentPage-1)*Number(pg.per_page)+1):0,last=Math.min(currentPage*Number(pg.per_page),total);
  document.getElementById('customerPageInfo').textContent='Showing '+first+'–'+last+' of '+total+' customers · Page '+currentPage+' of '+totalPages;
  document.getElementById('customerPrev').disabled=currentPage<=1;
  document.getElementById('customerNext').disabled=currentPage>=totalPages;
 }).catch(function(e){tbody.innerHTML='<tr><td colspan="6">'+esc(e.message)+'</td></tr>';document.getElementById('customerPageInfo').textContent='Unable to load customer records';});
}
window.searchCustomers=function(){if(searchTimer)clearTimeout(searchTimer);searchTimer=setTimeout(function(){currentPage=1;loadCustomers();},300);};
window.changeCustomerFilter=function(){currentPage=1;loadCustomers();};
window.changeCustomerPageSize=function(){currentPage=1;loadCustomers();};
window.changeCustomerPage=function(delta){var next=currentPage+delta;if(next>=1&&next<=totalPages){currentPage=next;loadCustomers();}};
window.saveCustomerCategory=function(id){
 var category=document.getElementById('category_'+id).value;
 var status=document.getElementById('status_'+id);
 if(!category){status.textContent='Choose a category';return;}
 var body=new URLSearchParams({action:'saveCustomerCategory',debtor_pkey:String(id),client_category:category});
 fetch('api.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()}).then(function(r){return r.json();}).then(function(res){
  if(!res.ok)throw new Error(res.error||'Unable to save category');
  status.textContent='Saved';status.style.color='#16794b';
  loadCustomers();
 }).catch(function(e){status.textContent=e.message;status.style.color='#b42318';});
};
loadCustomers();
})();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
