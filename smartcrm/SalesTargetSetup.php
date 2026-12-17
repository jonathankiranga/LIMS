<?php
$PageSecurity = 0;
$PathPrefix = './';
$AllowAnyone = false;
$inIframe = true;
error_reporting(E_ALL);
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
$Title = _('Sales Target Setup');
include($PathPrefix . 'includes/header.inc');
echo '<link rel="stylesheet" href="odoo-crm.css">';
echo '<script src="javascripts/crm-session.js"></script>';
$functionalCurrency = isset($_SESSION['CompanyRecord']['currencydefault']) ? $_SESSION['CompanyRecord']['currencydefault'] : 'KES';
?>
<style>
.sales-targets-page{padding:18px;max-width:1500px;margin:0 auto;color:#344054}
.sales-targets-header{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;background:#fff;border:1px solid #e5e9ed;border-radius:10px;padding:16px 18px;margin-bottom:16px}
.sales-targets-header h2{margin:0;color:#263746;font-size:21px}
.sales-targets-header p{margin:4px 0 0;color:#667085;font-size:13px}
.sales-targets-controls{display:flex;align-items:end;gap:10px;flex-wrap:wrap}
.sales-targets-controls label{display:block;font-size:12px;font-weight:600;color:#667085}
.sales-targets-controls input,.sales-targets-controls button{display:block;margin-top:4px;padding:9px 11px;border:1px solid #d8dfe4;border-radius:7px;font-size:13px}
.sales-targets-controls button{border:0;background:#315c75;color:#fff;cursor:pointer}
.sales-targets-cards{display:grid;grid-template-columns:repeat(4,minmax(150px,1fr));gap:12px;margin-bottom:16px}
.sales-target-card{background:#fff;border:1px solid #e5e9ed;border-radius:9px;padding:14px}
.sales-target-card .label{font-size:10px;font-weight:700;color:#6d7780;text-transform:uppercase;letter-spacing:.45px}
.sales-target-card .value{font-size:22px;font-weight:700;color:#263d4b;margin-top:5px;overflow-wrap:anywhere}
.sales-target-table-wrap{background:#fff;border:1px solid #e5e9ed;border-radius:9px;overflow-x:auto}
.sales-target-table{width:100%;border-collapse:collapse;font-size:13px}
.sales-target-table th{background:#f1f4f6;color:#4e5b64;text-align:left;padding:11px;white-space:nowrap}
.sales-target-table td{border-top:1px solid #edf0f2;padding:10px;vertical-align:middle}
.sales-target-table input{width:145px;max-width:100%;padding:8px;border:1px solid #d8dfe4;border-radius:6px}
.sales-target-save{background:#315c75;color:#fff;border:0;border-radius:6px;padding:8px 13px;cursor:pointer}
.sales-target-save:disabled{opacity:.55;cursor:wait}
.sales-target-status{min-height:22px;color:#68747c;font-size:12px;margin:10px 2px}
.sales-target-unassigned{color:#8a4b2c}
@media(max-width:850px){.sales-targets-cards{grid-template-columns:repeat(2,minmax(130px,1fr))}}
@media(max-width:520px){.sales-targets-page{padding:10px}.sales-targets-cards{grid-template-columns:1fr 1fr}.sales-target-card .value{font-size:17px}}
</style>
<div class="sales-targets-page">
 <div class="sales-targets-header">
  <div><h2>Sales Target Setup</h2><p>Configure monthly revenue targets for Accounting System sales representatives.</p></div>
  <div class="sales-targets-controls">
   <a href="SalesTargets.php" style="display:inline-block;background:#667085;color:#fff;padding:9px 11px;border-radius:7px;text-decoration:none;font-size:13px">View Performance</a>
   <label>Target month<input type="month" id="salesTargetMonth" value="<?php echo date('Y-m'); ?>"></label>
   <button type="button" id="refreshSalesTargets">Refresh</button>
  </div>
 </div>
 <section class="sales-target-entry" style="background:#fff;border:1px solid #e5e9ed;border-radius:10px;padding:16px 18px;margin-bottom:16px">
  <h3 style="margin:0 0 12px;color:#263746;font-size:16px">Enter Monthly Sales Target</h3>
  <form id="salesTargetEntryForm" style="display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:12px;align-items:end">
   <label style="display:block;font-size:12px;font-weight:600;color:#667085">Sales representative
    <select id="salesTargetRep" required style="display:block;width:100%;margin-top:5px;padding:10px;border:1px solid #d8dfe4;border-radius:7px"><option value="">Loading representatives…</option></select>
   </label>
   <label style="display:block;font-size:12px;font-weight:600;color:#667085">Target amount (<span id="salesTargetCurrencyLabel"></span>)
    <input type="number" id="salesTargetAmount" min="0" step="0.01" required placeholder="Enter monthly target" style="display:block;width:100%;margin-top:5px;padding:10px;border:1px solid #d8dfe4;border-radius:7px">
   </label>
   <button type="submit" id="saveSalesTargetEntry" style="padding:10px 16px;border:0;border-radius:7px;background:#315c75;color:#fff;font-weight:600;cursor:pointer">Save Monthly Target</button>
  </form>
  <p style="margin:9px 0 0;color:#667085;font-size:12px">Only active ERP sales representatives linked to an unblocked system user are selectable. Link a user to the representative in SmartERPLIMS User Maintenance under “Restrict to Sales Person”. Saving again for the same representative and month updates the existing target.</p>
 </section>
 <div class="sales-targets-cards">
  <div class="sales-target-card"><div class="label">Monthly target</div><div class="value" id="targetTotal">—</div></div>
  <div class="sales-target-card"><div class="label">Net actual sales</div><div class="value" id="actualTotal">—</div></div>
  <div class="sales-target-card"><div class="label">Variance</div><div class="value" id="varianceTotal">—</div></div>
  <div class="sales-target-card"><div class="label">Achievement</div><div class="value" id="achievementTotal">—</div></div>
 </div>
 <div class="sales-target-table-wrap">
  <table class="sales-target-table">
   <thead><tr><th>Sales Representative</th><th>Configured Monthly Target</th><th>Net Actual Sales</th><th>Variance</th><th>Achievement</th></tr></thead>
   <tbody id="salesTargetRows"><tr><td colspan="5">Loading sales targets…</td></tr></tbody>
  </table>
 </div>
 <div class="sales-target-status" id="salesTargetStatus" role="status"></div>
</div>
<script>
var SALES_TARGET_CURRENCY = <?php echo json_encode($functionalCurrency); ?>;
document.getElementById("salesTargetCurrencyLabel").textContent = SALES_TARGET_CURRENCY;
function salesTargetEscape(value) {
 return String(value == null ? '' : value).replace(/[&<>"']/g,function(ch){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];});
}
function salesTargetMoney(value) {
 return SALES_TARGET_CURRENCY+' '+Number(value||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
}
function loadSalesTargets() {
 var month=document.getElementById('salesTargetMonth').value;
 var status=document.getElementById('salesTargetStatus');
 var rows=document.getElementById('salesTargetRows');
 if(!/^\d{4}-\d{2}$/.test(month)){status.textContent='Select a valid target month.';return;}
 status.textContent='Loading sales targets…';
 fetch('api.php?action=getSalesKpi&month='+encodeURIComponent(month))
  .then(function(response){return response.json();})
  .then(function(result){
   if(!result.data)throw new Error(result.error||'Unable to load sales targets.');
   var data=result.data;
   document.getElementById('targetTotal').textContent=salesTargetMoney(data.total_target);
   document.getElementById('actualTotal').textContent=salesTargetMoney(data.total_actual);
   document.getElementById('varianceTotal').textContent=salesTargetMoney(data.total_actual-data.total_target);
   document.getElementById('achievementTotal').textContent=data.total_target>0?(Number(data.total_actual)/Number(data.total_target)*100).toFixed(1)+'%':'Not set';
   var repSelect=document.getElementById("salesTargetRep");
   if(!data.representatives||!data.representatives.length){
    repSelect.innerHTML='<option value="">No active sales representatives found</option>';
    document.getElementById("saveSalesTargetEntry").disabled=true;
    rows.innerHTML='<tr><td colspan="5">No active sales representatives found in the Accounting System.</td></tr>';
   }else{
    var targetableReps=data.representatives.filter(function(rep){return Number(rep.assigned_user_count||0)>0;});
    if(!targetableReps.length){
     repSelect.innerHTML='<option value="">No active users are assigned to an ERP sales representative</option>';
     document.getElementById("saveSalesTargetEntry").disabled=true;
    }else{
     repSelect.innerHTML='<option value="">Select a sales representative / user</option>'+targetableReps.map(function(rep){
      return '<option value="'+salesTargetEscape(rep.code)+'">'+salesTargetEscape(rep.salesman)+' — '+salesTargetEscape(rep.assigned_users)+'</option>';
     }).join("");
     document.getElementById("saveSalesTargetEntry").disabled=false;
    }
    rows.innerHTML=data.representatives.map(function(rep){
     var target=Number(rep.target_amount||0),actual=Number(rep.actual_sales||0),variance=actual-target;
     var achievement=target>0?(actual/target*100).toFixed(1)+"%":"Not set";
     return '<tr><td>'+salesTargetEscape(rep.salesman)+'</td>'+
      '<td>'+(target>0?salesTargetMoney(target):"Not set")+'</td>'+
      '<td>'+salesTargetMoney(actual)+'</td><td>'+salesTargetMoney(variance)+'</td><td>'+achievement+'</td></tr>';
    }).join("");
   }
   var unassigned=Number(data.unassigned_actual||0);
   if(unassigned!==0)rows.innerHTML+='<tr class="sales-target-unassigned"><td>Unassigned invoices</td><td>—</td><td>'+salesTargetMoney(unassigned)+'</td><td>Not attributed</td><td>—</td></tr>';
   status.textContent='Updated for '+month+'. '+Number(data.invoice_count||0)+' posted sales document(s) included. Amounts in '+(data.currency_code||SALES_TARGET_CURRENCY)+'.';
  }).catch(function(error){status.textContent=error.message||'Unable to load sales targets.';});
}
function saveSalesTargetEntry(event) {
 event.preventDefault();
 var rep=document.getElementById("salesTargetRep").value;
 var amount=document.getElementById("salesTargetAmount").value;
 var month=document.getElementById("salesTargetMonth").value;
 var status=document.getElementById("salesTargetStatus");
 if(!rep){status.textContent="Select a sales representative.";return;}
 if(amount===""||!isFinite(Number(amount))||Number(amount)<0){status.textContent="Enter a valid non-negative target amount.";return;}
 var button=document.getElementById("saveSalesTargetEntry");
 button.disabled=true;button.textContent="Saving…";
 var payload=new FormData();
 payload.append("action","saveSalesKpiTarget");payload.append("month",month);
 payload.append("salespersoncode",rep);payload.append("target_amount",amount);
 fetch("api.php",{method:"POST",body:payload})
  .then(function(response){return response.json();})
  .then(function(result){
   if(!result.ok)throw new Error(result.error||"Unable to save target.");
   status.textContent="Monthly target saved successfully.";
   document.getElementById("salesTargetAmount").value="";
   loadSalesTargets();
  })
  .catch(function(error){status.textContent=error.message||"Unable to save target.";})
  .then(function(){button.disabled=false;button.textContent="Save Monthly Target";});
}
document.getElementById('salesTargetEntryForm').addEventListener('submit',saveSalesTargetEntry);
document.getElementById('refreshSalesTargets').addEventListener('click',loadSalesTargets);
document.getElementById('salesTargetMonth').addEventListener('change',loadSalesTargets);
loadSalesTargets();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
