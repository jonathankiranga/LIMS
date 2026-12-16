<?php
include('includes/session.inc');
include('includes/SQL_CommonFunctions.inc');
$Title = _('CRM Quotation Requests');
include('includes/header.inc');

$SQL = "SELECT qr.id, qr.request_ref, qr.request_date, qr.scope_description, qr.status,
               qr.requested_by, qr.assigned_to, qr.erp_quote_documentno, qr.erp_quote_entryno,
               o.opportunity_name, d.customer AS customer_name, d.itemcode AS debtor_code,
               ru.realname AS requester_name, au.realname AS assigned_name
        FROM crm_quotation_requests qr
        LEFT JOIN crm_opportunities o ON o.id=qr.opportunity_id
        LEFT JOIN debtors d ON d.pkey=qr.debtor_pkey
        LEFT JOIN www_users ru ON BINARY ru.userid=BINARY qr.requested_by
        LEFT JOIN www_users au ON BINARY au.userid=BINARY qr.assigned_to
        ORDER BY CASE qr.status WHEN 'submitted' THEN 0 WHEN 'in_progress' THEN 1 WHEN 'quoted' THEN 2 ELSE 3 END,
                 qr.created_at DESC, qr.id DESC";
$Result = DB_query($SQL, $db, '', '', false, false);
?>
<style>
.crm-qr-wrap{max-width:1500px;margin:18px auto;padding:0 16px}.crm-qr-wrap h2{margin:0 0 5px}.crm-qr-note{color:#687782;font-size:13px;margin-bottom:16px}.crm-qr-table-wrap{overflow-x:auto;background:#fff;border:1px solid #dce2e8;border-radius:8px}.crm-qr-table{width:100%;min-width:1100px;border-collapse:collapse}.crm-qr-table th,.crm-qr-table td{padding:10px 12px;border-bottom:1px solid #e8edf1;text-align:left;vertical-align:top}.crm-qr-table th{background:#f3f6f8;font-size:12px}.crm-qr-scope{white-space:pre-wrap;min-width:250px;max-width:420px}.crm-qr-status{display:inline-block;padding:3px 8px;border-radius:4px;background:#edf1f5;font-size:12px;font-weight:600}.crm-qr-status-submitted{background:#e8eef7;color:#345b8c}.crm-qr-status-in_progress{background:#fff0d9;color:#986515}.crm-qr-status-quoted{background:#dff2e5;color:#216b3a}.crm-qr-status-cancelled{background:#fbe5e5;color:#a33232}.crm-qr-action{display:inline-block;padding:7px 10px;border-radius:4px;background:#245b87;color:#fff;text-decoration:none;white-space:nowrap}.crm-qr-muted{color:#687782;font-size:12px}
</style>
<div class="crm-qr-wrap">
 <h2><?php echo _('CRM Quotation Requests'); ?></h2>
 <div class="crm-qr-note"><?php echo _('Requests submitted by CRM appear here for Accounting to prepare the actual sales quotation. Processing a request opens Sales Quotation with its debtor and request scope loaded. Saving the quotation links it back to this request.'); ?></div>
 <div class="crm-qr-table-wrap"><table class="crm-qr-table">
 <thead><tr><th>Request Ref</th><th>Date</th><th>Customer / Opportunity</th><th>Requested By</th><th>Scope / Requirements</th><th>Status</th><th>ERP Quotation</th><th>Action</th></tr></thead><tbody>
<?php
if ($Result === false) {
 echo '<tr><td colspan="8">' . _('Unable to load quotation requests. Confirm that the CRM quotation-request migration has been applied to this Accounting database.') . '</td></tr>';
} elseif (DB_num_rows($Result) === 0) {
 echo '<tr><td colspan="8">' . _('There are no quotation requests.') . '</td></tr>';
} else {
 while ($row = DB_fetch_array($Result)) {
  $status = (string)$row['status'];
  $statusClass = preg_replace('/[^a-z0-9_-]/i', '', $status);
  $customer = trim((string)$row['customer_name']);
  if ($customer === '') $customer = _('Customer is not linked to a debtor');
  $requester = trim((string)$row['requester_name']);
  if ($requester === '') $requester = (string)$row['requested_by'];
  $assigned = trim((string)$row['assigned_name']);
  if ($assigned === '') $assigned = trim((string)$row['assigned_to']) !== '' ? $row['assigned_to'] : _('Unassigned');
  $quote = !empty($row['erp_quote_entryno']) ? htmlspecialchars((string)$row['erp_quote_documentno'], ENT_QUOTES) : '<span class="crm-qr-muted">' . _('Not yet created') . '</span>';
  $action = '<span class="crm-qr-muted">' . _('No action available') . '</span>';
  if (empty($row['erp_quote_entryno']) && $status !== 'cancelled') {
   if (trim((string)$row['debtor_code']) !== '') $action = '<a class="crm-qr-action" href="SalesQuotation.php?crm_request_id=' . (int)$row['id'] . '">' . _('Prepare Sales Quotation') . '</a>';
   else $action = '<span class="crm-qr-muted">' . _('Link CRM customer to an Accounting debtor first') . '</span>';
  } elseif (!empty($row['erp_quote_entryno'])) {
   $action = '<a href="PDFPrintSalesQuote.php?No=' . rawurlencode((string)$row['erp_quote_documentno']) . '">' . _('View Sales Quotation') . '</a>';
  }
  echo '<tr><td><strong>' . htmlspecialchars((string)$row['request_ref'], ENT_QUOTES) . '</strong></td>';
  echo '<td>' . htmlspecialchars((string)$row['request_date'], ENT_QUOTES) . '</td>';
  echo '<td>' . htmlspecialchars($customer, ENT_QUOTES) . '<div class="crm-qr-muted">' . htmlspecialchars((string)$row['opportunity_name'], ENT_QUOTES) . '</div></td>';
  echo '<td>' . htmlspecialchars($requester, ENT_QUOTES) . '<div class="crm-qr-muted">Responsible: ' . htmlspecialchars($assigned, ENT_QUOTES) . '</div></td>';
  echo '<td class="crm-qr-scope">' . nl2br(htmlspecialchars((string)$row['scope_description'], ENT_QUOTES)) . '</td>';
  echo '<td><span class="crm-qr-status crm-qr-status-' . $statusClass . '">' . htmlspecialchars($status, ENT_QUOTES) . '</span></td>';
  echo '<td>' . $quote . '</td><td>' . $action . '</td></tr>';
 }
}
?>
 </tbody></table></div>
</div>
<?php include('includes/footer.inc'); ?>
