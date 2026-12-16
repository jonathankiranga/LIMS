<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Help';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
unset($extraCrumb);
?>
<style>
.crm-help{max-width:1180px;margin:0 auto;padding:22px;color:#344054;line-height:1.6}
.crm-help h2{margin:0 0 6px;color:#263746}.crm-help .intro{color:#667085;margin:0 0 20px}
.crm-help .help-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:14px}
.crm-help .help-card{background:#fff;border:1px solid #e3e7eb;border-radius:8px;padding:16px}
.crm-help h3{font-size:16px;margin:0 0 8px;color:#344054}
.crm-help p{margin:6px 0}.crm-help ul,.crm-help ol{padding-left:20px;margin:8px 0}
.crm-help a{color:#245b87}.crm-help .flow{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}
.crm-help .flow span{background:#f3f6f8;border:1px solid #dce3e8;border-radius:5px;padding:7px 10px;font-size:13px}
.crm-help .note{background:#f7f9fb;border-left:4px solid #245b87;padding:12px 14px;margin:14px 0}
.crm-help table{width:100%;border-collapse:collapse;background:#fff}.crm-help th,.crm-help td{border-bottom:1px solid #e5e9ed;text-align:left;padding:9px;vertical-align:top}.crm-help th{background:#f4f6f8}
</style>
<div class="crm-help">
 <h2>SmartCRM Help</h2>
 <p class="intro">User guidance for Marketing and Business Development. Use this page to understand the CRM workspaces and the hand-off to Accounting System and Laboratory Management System.</p>
 <div class="help-grid">
  <section class="help-card"><h3>Dashboard</h3><p>Review CRM activity and read-only sales performance figures. Actual sales come from posted ERP invoices less posted credit notes, attributed using the salesperson on the ERP document.</p><p><a href="dashboard_content.php">Open Dashboard</a></p></section>
  <section class="help-card"><h3>Sales Targets</h3><p>Set monthly targets for each Accounting System sales representative. Actual sales, variance and achievement are calculated from posted ERP sales documents.</p><p><a href="SalesTargets.php">Open Sales Targets</a></p></section>
  <section class="help-card"><h3>Leads</h3><p>Capture prospective customers, contacts, sector, source, status, owner and next follow-up. Convert a qualified lead into an opportunity when active sales work begins.</p><p><a href="Leads.php">Open Leads</a></p></section>
  <section class="help-card"><h3>Customers</h3><p>Review CRM customer records and their related opportunities, activities, quotation requests and ERP quotation links. Customer classification does not change the ERP debtor account.</p><p><a href="Customers.php">Open Customers</a></p></section>
  <section class="help-card"><h3>Pipeline</h3><p>Manage active opportunities, stage, expected value, probability, close date, assigned marketer, description and next step. Archive completed or inactive pursuits to retain history outside the active pipeline.</p><p><a href="Opportunities.php">Open Pipeline</a></p></section>
  <section class="help-card"><h3>Quotation Requests</h3><p>Submit the client's requirements against an opportunity, track the request and link the formal quotation prepared in Accounting System. CRM does not calculate or create the quotation.</p><p><a href="QuotationRequests.php">Open Quotation Requests</a></p></section>
  <section class="help-card"><h3>Laboratory TAT Monitoring</h3><p>Review laboratory-calculated deadlines, approaching and overdue samples, final report issuance, and customer TAT history. The Laboratory Management System owns the clock and publishes status and alert events to CRM.</p><p><a href="TATMonitoring.php">Open TAT Monitoring</a></p></section>
  <section class="help-card"><h3>Communications</h3><p>Log emails, calls, meetings and notes. Record outcomes, next actions and follow-up dates so the customer history remains traceable.</p><p><a href="Communications.php">Open Communications</a></p></section>
  <section class="help-card"><h3>Reports</h3><p>Filter the communications report by visibility scope and date range, then export the result to Excel.</p><p><a href="Reports.php">Open Reports</a></p></section>
  <section class="help-card"><h3>Automation</h3><p>Configure triggers, optional conditions and actions, such as lead-status notifications or overdue-follow-up tasks. Verify the outcome after enabling a rule.</p><p><a href="Automation.php">Open Automation</a></p></section>
  <section class="help-card"><h3>Sector Setup</h3><p>Maintain the sector descriptions and tags available to Leads and lead imports.</p><p><a href="SectorSetup.php">Open Setup</a></p></section>
  <section class="help-card"><h3>Archived</h3><p>Review opportunities removed from the active pipeline. Archiving retains the record; it does not delete it.</p><p><a href="ArchivedOpportunities.php">Open Archived Opportunities</a></p></section>
 </div>

 <section class="help-card" style="margin-top:16px">
  <h3>Quotation request: end-to-end process</h3>
  <div class="flow"><span>1. Marketer submits request in SmartCRM</span><span>→</span><span>2. Finance prepares quotation in Accounting System</span><span>→</span><span>3. Marketer links ERP quotation in SmartCRM</span><span>→</span><span>4. Team views linked quotation</span></div>
  <ol>
   <li>Ensure the correct customer/opportunity is selected and its lead/contact is mapped to the correct ERP debtor account.</li>
   <li>In Quotation Requests, select the opportunity, request date and describe the scope in sufficient detail. Submit the request.</li>
   <li>The request receives a reference such as <code>QR-2026-000001</code>. Its requester is the logged-in user; its responsible marketer is inherited from the opportunity assignment.</li>
   <li>Finance prepares the actual quotation in Accounting System. The request itself does not contain prices, taxes or quotation lines.</li>
   <li>Back in the request register, choose Link ERP quotation. Select the existing quotation for the mapped debtor account and confirm Link quotation.</li>
   <li>The request becomes Quoted. Open the ERP document link to view the original quotation and its lines in read-only mode. Amendments must be made in Accounting System.</li>
  </ol>
  <div class="note"><strong>Important:</strong> a quotation request is not a quotation. CRM links an existing ERP quotation (document type 54). The same ERP quotation cannot be linked to multiple CRM requests. Cancelled requests cannot be linked.</div>
  <h3>Request statuses</h3>
  <table><thead><tr><th>Status</th><th>Meaning</th></tr></thead><tbody>
   <tr><td>Submitted</td><td>Request captured and awaiting work.</td></tr>
   <tr><td>In Progress</td><td>Request is being handled.</td></tr>
   <tr><td>Quoted</td><td>An ERP quotation has been linked; the status is controlled by the link.</td></tr>
   <tr><td>Cancelled</td><td>Request cancelled; it remains for history and cannot be linked.</td></tr>
  </tbody></table>
 </section>

 <section class="help-card" style="margin-top:16px">
  <h3>System boundaries</h3>
  <table><thead><tr><th>Work</th><th>Where it is done</th></tr></thead><tbody>
   <tr><td>Lead, opportunity, quotation request and customer follow-up</td><td>CRM</td></tr>
   <tr><td>Formal quotation, pricing, taxes, invoices, receipts and debtor balances</td><td>Accounting System</td></tr>
   <tr><td>Sample registration, physical receipt, laboratory processing and results</td><td>Laboratory Management System</td></tr>
  </tbody></table>
 </section>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
