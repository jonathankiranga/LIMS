<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
$debtorPkey = isset($_GET['debtor_pkey']) ? (int)$_GET['debtor_pkey'] : 0;
if ($debtorPkey <= 0) {
    echo '<div class="alert alert-danger">A valid customer account is required.</div>';
    include($PathPrefix . 'includes/footer.inc');
    exit;
}
$Title = _('Customer Payment Follow-ups');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
?>
<style>
.pay-wrap{max-width:1350px;margin:0 auto;padding:20px}
.pay-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.pay-muted{color:#687782;font-size:12px}
.pay-summary{display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:12px;margin:18px 0}
.pay-card{background:#fff;border:1px solid #e1e6eb;border-radius:6px;padding:15px}
.pay-card span{display:block;color:#687782;font-size:12px}
.pay-card strong{display:block;font-size:22px;margin-top:5px}
.pay-section{background:#fff;border:1px solid #e1e6eb;border-radius:6px;padding:16px;margin:16px 0}
.pay-section h3{margin:0 0 12px}
.pay-table{width:100%;border-collapse:collapse;font-size:13px}
.pay-table th,.pay-table td{padding:9px;border-bottom:1px solid #e8edf1;text-align:left;vertical-align:top}
.pay-table th{background:#f5f7f9}
.pay-scroll{overflow-x:auto}
.pay-overdue{color:#b42318;font-weight:700}
.pay-open{color:#8a5a00;font-weight:700}
.pay-form{display:grid;grid-template-columns:repeat(2,minmax(220px,1fr));gap:12px}
.pay-form label{display:block;font-size:12px;color:#52616d}
.pay-form input,.pay-form select,.pay-form textarea{display:block;width:100%;box-sizing:border-box;padding:8px;border:1px solid #ccd3da;border-radius:4px;margin-top:4px}
.pay-form textarea{min-height:76px}
.pay-form .wide{grid-column:1/-1}
.pay-submit{background:#245b87;color:#fff;border:0;border-radius:4px;padding:9px 14px;cursor:pointer}
@media(max-width:700px){.pay-summary{grid-template-columns:1fr}.pay-form{grid-template-columns:1fr}}
</style>
<div class="pay-wrap">
 <div class="pay-head">
  <div><h2 style="margin:0">Customer Payment Follow-ups</h2><div class="pay-muted" id="payCustomer">Loading ERP customer account...</div></div>
  <a href="Customers.php">Back to Customers</a>
 </div>
 <div class="pay-summary">
  <div class="pay-card"><span>ERP Account Balance</span><strong id="accountBalance">—</strong><small class="pay-muted">Net customer statement balance</small></div>
  <div class="pay-card"><span>Open Invoice Balance</span><strong id="openBalance">—</strong><small class="pay-muted">Unsettled sales invoices</small></div>
  <div class="pay-card"><span>Overdue Invoice Balance</span><strong id="overdueBalance" class="pay-overdue">—</strong><small class="pay-muted">Open invoices past due date</small></div>
 </div>
 <section class="pay-section">
  <h3>Sales Invoices</h3>
  <div class="pay-scroll"><table class="pay-table"><thead><tr><th>Invoice</th><th>Invoice Date</th><th>Due Date</th><th>Currency</th><th>Invoice Total</th><th>Outstanding</th><th>Status</th></tr></thead><tbody id="invoiceRows"><tr><td colspan="7">Loading...</td></tr></tbody></table></div>
 </section>
 <section class="pay-section">
  <h3>Customer Receipts</h3>
  <div class="pay-scroll"><table class="pay-table"><thead><tr><th>Receipt</th><th>Date</th><th>Amount</th><th>Allocated</th><th>Unallocated</th></tr></thead><tbody id="receiptRows"><tr><td colspan="5">Loading...</td></tr></tbody></table></div>
 </section>
 <section class="pay-section">
  <h3>Record Marketer Follow-up</h3>
  <p class="pay-muted">This records a customer communication and next action in CRM. It does not post a receipt, allocate payment or change an ERP balance.</p>
  <form id="paymentFollowupForm" class="pay-form">
   <input type="hidden" name="action" value="savePaymentFollowup">
   <input type="hidden" name="debtor_pkey" value="<?php echo (int)$debtorPkey; ?>">
   <input type="hidden" name="invoice_no" id="invoiceNo">
   <input type="hidden" name="invoice_journal" id="invoiceJournal">
   <label>Related invoice<select id="invoiceSelect"><option value="">Customer-level follow-up (not invoice-specific)</option></select></label>
   <label>Contact method<select name="communication_type"><option value="call">Call</option><option value="email">Email</option><option value="meeting">Meeting</option><option value="note">Note</option></select></label>
   <label>Direction<select name="direction"><option value="outbound">Outbound</option><option value="inbound">Inbound</option></select></label>
   <label>Subject<input name="subject" maxlength="255" required placeholder="e.g. Invoice payment follow-up"></label>
   <label class="wide">Details<textarea name="content" placeholder="Person contacted, response and payment discussion"></textarea></label>
   <label>Outcome<input name="outcome" maxlength="100" placeholder="e.g. Payment promised"></label>
   <label>Result<input name="result" maxlength="255" placeholder="Short result"></label>
   <label>Next action<input name="next_action" placeholder="e.g. Confirm bank transfer"></label>
   <label>Next follow-up date<input name="next_followup" type="date"></label>
   <div class="wide"><button class="pay-submit" type="submit">Save Follow-up</button><span id="followupMessage" class="pay-muted" style="margin-left:10px"></span></div>
  </form>
 </section>
 <section class="pay-section">
  <h3>Payment Follow-up History</h3>
  <div class="pay-scroll"><table class="pay-table"><thead><tr><th>Date</th><th>Invoice</th><th>Activity</th><th>Subject / Details</th><th>Outcome</th><th>Next Action</th><th>Next Follow-up</th><th>Logged By</th></tr></thead><tbody id="followupRows"><tr><td colspan="8">Loading...</td></tr></tbody></table></div>
 </section>
</div>
<script>
(function(){
'use strict';
var debtorPkey=<?php echo (int)$debtorPkey; ?>;
function esc(v){return String(v===null||v===undefined?'':v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');}
function money(v,currency){var n=Number(v||0);return esc(currency||'')+' '+n.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}
function load(){
 fetch('api.php?action=listCustomerPaymentData&debtor_pkey='+encodeURIComponent(debtorPkey),{cache:'no-store'})
 .then(function(r){return r.json();}).then(function(res){
  if(res.error)throw new Error(res.error);
  var c=res.customer||{},s=res.summary||{},invoices=res.invoices||[],receipts=res.receipts||[],followups=res.followups||[];
  document.getElementById('payCustomer').textContent=(c.customer_name||'')+' · ERP account '+(c.account_code||'')+' · '+(c.currency||'');
  document.getElementById('accountBalance').textContent=money(s.account_balance,c.currency);
  document.getElementById('openBalance').textContent=money(s.open_invoice_balance,c.currency);
  document.getElementById('overdueBalance').textContent=money(s.overdue_invoice_balance,c.currency);
  var invoiceRows=document.getElementById('invoiceRows'),invoiceSelect=document.getElementById('invoiceSelect');
  invoiceRows.innerHTML=invoices.length?invoices.map(function(x){
   var open=Number(x.outstanding)>0.005,overdue=!!x.is_overdue;
   return '<tr><td>'+esc(x.invoice_no)+'</td><td>'+esc(x.invoice_date)+'</td><td>'+esc(x.due_date)+'</td><td>'+esc(x.currency||c.currency)+'</td><td>'+money(x.invoice_total,x.currency||c.currency)+'</td><td>'+money(x.outstanding,x.currency||c.currency)+'</td><td class="'+(overdue?'pay-overdue':(open?'pay-open':''))+'">'+(overdue?'Overdue':(open?'Open':'Paid'))+'</td></tr>';
  }).join(''):'<tr><td colspan="7">No posted sales invoices found.</td></tr>';
  invoiceSelect.innerHTML='<option value="">Customer-level follow-up (not invoice-specific)</option>'+invoices.filter(function(x){return Number(x.outstanding)>0.005;}).map(function(x){return '<option value="'+esc(x.invoice_no)+'|'+esc(x.journal_no)+'">'+esc(x.invoice_no)+' · '+money(x.outstanding,x.currency||c.currency)+'</option>';}).join('');
  document.getElementById('receiptRows').innerHTML=receipts.length?receipts.map(function(x){return '<tr><td>'+esc(x.receipt_no)+'</td><td>'+esc(x.receipt_date)+'</td><td>'+money(x.receipt_total,c.currency)+'</td><td>'+money(x.allocated_total,c.currency)+'</td><td>'+money(x.unallocated_total,c.currency)+'</td></tr>';}).join(''):'<tr><td colspan="5">No posted customer receipts found.</td></tr>';
  document.getElementById('followupRows').innerHTML=followups.length?followups.map(function(x){return '<tr><td>'+esc(x.posting_date)+'</td><td>'+esc(x.invoice_no||'Customer-level')+'</td><td>'+esc(x.communication_type)+' · '+esc(x.direction)+'</td><td><strong>'+esc(x.subject)+'</strong><div>'+esc(x.content)+'</div></td><td>'+esc(x.outcome)+'<div>'+esc(x.result)+'</div></td><td>'+esc(x.next_action)+'</td><td>'+esc(x.next_followup)+'</td><td>'+esc(x.logged_by)+'</td></tr>';}).join(''):'<tr><td colspan="8">No payment follow-ups recorded.</td></tr>';
 }).catch(function(e){
  document.getElementById('payCustomer').textContent=e.message;
  ['invoiceRows','receiptRows','followupRows'].forEach(function(id){document.getElementById(id).innerHTML='<tr><td colspan="8">'+esc(e.message)+'</td></tr>';});
 });
}
document.getElementById('invoiceSelect').addEventListener('change',function(){
 var p=this.value.split('|');document.getElementById('invoiceNo').value=p[0]||'';document.getElementById('invoiceJournal').value=p[1]||'';
});
document.getElementById('paymentFollowupForm').addEventListener('submit',function(e){
 e.preventDefault();var msg=document.getElementById('followupMessage'),body=new URLSearchParams(new FormData(this));
 msg.textContent='Saving...';
 fetch('api.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()})
 .then(function(r){return r.json();}).then(function(res){if(!res.ok)throw new Error(res.error||'Unable to save follow-up');msg.textContent='Follow-up saved.';document.getElementById('paymentFollowupForm').reset();document.getElementById('invoiceNo').value='';document.getElementById('invoiceJournal').value='';load();})
 .catch(function(err){msg.textContent=err.message;});
});
load();
})();
</script>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
