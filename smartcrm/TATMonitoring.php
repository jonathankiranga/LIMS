<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Laboratory TAT Monitoring';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');
$Title = _('Laboratory TAT Monitoring');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
$contactId = isset($_GET['contact_id']) ? (int)$_GET['contact_id'] : 0;
unset($extraCrumb);
?>
<style>
.tat-wrap{max-width:1500px;margin:0 auto;padding:20px;color:#2f3540}
.tat-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:16px}
.tat-head h2{margin:0 0 5px;font-size:22px;color:#263746}
.tat-head p{margin:0;color:#687782;font-size:13px}
.tat-link{display:inline-block;background:#315c75;color:#fff!important;text-decoration:none;padding:9px 13px;border-radius:6px;font-size:13px}
.tat-notice{background:#fff8e8;border:1px solid #f0d9a7;border-left:4px solid #d49b2a;padding:12px 14px;border-radius:7px;color:#70551d;font-size:13px;margin-bottom:16px}
.tat-cards{display:grid;grid-template-columns:repeat(5,minmax(130px,1fr));gap:12px;margin-bottom:16px}
.tat-card{background:#fff;border:1px solid #e6eaee;border-radius:9px;padding:15px;box-shadow:0 2px 6px rgba(0,0,0,.035)}
.tat-card .label{font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:#77838c}
.tat-card .value{font-size:27px;font-weight:700;color:#314958;margin-top:5px}
.tat-card .hint{font-size:11px;color:#87919a;margin-top:3px}
.tat-panel{background:#fff;border:1px solid #e6eaee;border-radius:9px;padding:16px;margin-bottom:16px}
.tat-panel h3{font-size:16px;margin:0 0 12px;color:#314958}
.tat-filters{display:grid;grid-template-columns:repeat(4,minmax(150px,1fr));gap:10px}
.tat-filters label{display:block;font-size:11px;color:#65727c;font-weight:600}
.tat-filters input,.tat-filters select{display:block;width:100%;margin-top:5px;padding:9px;border:1px solid #d9e0e5;border-radius:6px;background:#f8fafb;color:#75818a}
.tat-filter-note{font-size:11px;color:#89939a;margin-top:10px}
.tat-table-wrap{overflow-x:auto}
.tat-table{width:100%;border-collapse:collapse;min-width:1050px;font-size:12px}
.tat-table th{text-align:left;background:#f3f6f8;color:#52616b;padding:11px 9px;white-space:nowrap}
.tat-table td{padding:13px 9px;border-bottom:1px solid #edf0f2;color:#687782}
.tat-empty{text-align:center!important;padding:34px 14px!important;color:#53636d!important}
.tat-empty strong{display:block;color:#344b59;font-size:14px;margin-bottom:5px}
.tat-footer{font-size:11px;color:#89939a;margin-top:12px}
@media(max-width:900px){.tat-cards{grid-template-columns:repeat(2,minmax(130px,1fr))}.tat-filters{grid-template-columns:repeat(2,minmax(130px,1fr))}}
@media(max-width:520px){.tat-wrap{padding:12px}.tat-cards{grid-template-columns:1fr 1fr}.tat-filters{grid-template-columns:1fr}}
</style>
<div class="tat-wrap">
 <div class="tat-head">
  <div><h2>Laboratory TAT Monitoring</h2><p>Customer commitments, laboratory progress and turnaround performance.</p></div>
  <a class="tat-link" href="Customers.php">Back to Customers</a>
 </div>
 <div class="tat-notice" role="status"><strong>Design screen — live integration pending.</strong> The TAT data service, laboratory event feed and deadline calculations have not yet been implemented. This screen intentionally shows no sample counts or invented sample records.</div>
 <section class="tat-cards" aria-label="TAT summary">
  <div class="tat-card"><div class="label">In progress</div><div class="value">—</div><div class="hint">Live data pending</div></div>
  <div class="tat-card"><div class="label">Within TAT</div><div class="value">—</div><div class="hint">Live data pending</div></div>
  <div class="tat-card"><div class="label">Approaching deadline</div><div class="value">—</div><div class="hint">Live data pending</div></div>
  <div class="tat-card"><div class="label">Overdue</div><div class="value">—</div><div class="hint">Live data pending</div></div>
  <div class="tat-card"><div class="label">Completed</div><div class="value">—</div><div class="hint">Live data pending</div></div>
 </section>
 <section class="tat-panel">
  <h3>Monitoring filters</h3>
  <div class="tat-filters">
   <label>Sales representative<input type="text" value="Available when connected" disabled></label>
   <label>Customer<input type="text" value="<?php echo $contactId > 0 ? 'Customer #' . $contactId : 'All customers'; ?>" disabled></label>
   <label>Received from<input type="text" value="Date filter pending" disabled></label>
   <label>TAT status<select disabled><option>All statuses</option></select></label>
  </div>
  <div class="tat-filter-note">Filters will become active when the CRM receives the authoritative TAT feed from the Laboratory Management System.</div>
 </section>
 <section class="tat-panel">
  <h3>Samples requiring attention</h3>
  <div class="tat-table-wrap">
   <table class="tat-table">
    <thead><tr><th>Customer</th><th>Opportunity</th><th>Sample reference</th><th>Test / service</th><th>Received</th><th>Agreed TAT</th><th>Expected completion</th><th>Laboratory stage</th><th>Elapsed</th><th>Remaining / overdue</th><th>TAT outcome</th></tr></thead>
    <tbody><tr><td colspan="11" class="tat-empty"><strong>No live TAT records available</strong>Sample information will appear here after the quotation-to-sample commitment transfer and laboratory event integration are implemented.</td></tr></tbody>
   </table>
  </div>
  <div class="tat-footer">TAT start: physical sample receipt. TAT stop: issuance of the final approved report, subject to the agreed contractual service rule.</div>
 </section>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
