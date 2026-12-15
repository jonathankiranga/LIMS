<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');
$entryno = isset($_GET['entryno']) ? (int)$_GET['entryno'] : 0;
$Title = _('ERP Quotation');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
if ($entryno <= 0) {
    echo '<div style="padding:20px">Invalid ERP quotation reference.</div>';
    include($PathPrefix . 'includes/footer.inc');
    exit;
}
$scope = crm_scope_owner_clause("COALESCE(NULLIF(qr.assigned_to,''), qr.requested_by)");
$headerSQL = "SELECT sh.*
              FROM salesheader sh
              INNER JOIN crm_quotation_requests qr ON qr.erp_quote_entryno=sh.entryno
              WHERE sh.entryno=".$entryno." AND sh.documenttype=54"
              . ($scope !== '' ? ' AND '.$scope : '') . " LIMIT 1";
$headerResult = DB_query($headerSQL, $db, '', '', false, false);
if ($headerResult === false || DB_num_rows($headerResult) === 0) {
    http_response_code(404);
    echo '<div style="padding:20px">ERP quotation not found or outside your CRM access scope.</div>';
    include($PathPrefix . 'includes/footer.inc');
    exit;
}
$quote = DB_fetch_array($headerResult);
$docno = DB_escape_string((string)$quote['documentno']);
$docdate = DB_escape_string((string)$quote['docdate']);
$lineSQL = "SELECT code, description, unitofmeasure, Quantity, UnitPrice, vatamount, invoiceamount
            FROM salesline WHERE documenttype=54 AND documentno='".$docno."'
              AND docdate='".$docdate."'
            ORDER BY entryno";
$lineResult = DB_query($lineSQL, $db, '', '', false, false);
?>
<style>
.erp-quote-wrap{max-width:1200px;margin:0 auto;padding:20px}
.erp-quote-card{background:#fff;border:1px solid #e1e5e9;border-radius:9px;padding:20px;margin-bottom:16px}
.erp-quote-meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}
.erp-quote-meta label{display:block;color:#687782;font-size:12px;font-weight:600}
.erp-quote-meta strong{display:block;margin-top:4px;overflow-wrap:anywhere}
.erp-quote-table{width:100%;border-collapse:collapse;min-width:700px}
.erp-quote-table th,.erp-quote-table td{padding:10px;border-bottom:1px solid #e7ebef;text-align:left}
.erp-quote-table th{background:#f5f7f9}
.erp-quote-scroll{overflow-x:auto}
.erp-quote-note{font-size:12px;color:#687782;margin-top:12px}
</style>
<div class="erp-quote-wrap">
 <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px">
  <h2 style="margin:0">ERP Quotation <?php echo htmlspecialchars($quote['documentno'], ENT_QUOTES); ?></h2>
  <a href="QuotationRequests.php" style="padding:8px 12px;background:#687782;color:#fff;border-radius:5px;text-decoration:none">Back to Quotation Requests</a>
 </div>
 <div class="erp-quote-card">
  <div class="erp-quote-meta">
   <div><label>ERP Document No.</label><strong><?php echo htmlspecialchars($quote['documentno'], ENT_QUOTES); ?></strong></div>
   <div><label>Document Date</label><strong><?php echo htmlspecialchars((string)$quote['docdate'], ENT_QUOTES); ?></strong></div>
   <div><label>Customer</label><strong><?php echo htmlspecialchars($quote['customername'], ENT_QUOTES); ?></strong></div>
   <div><label>ERP Customer Code</label><strong><?php echo htmlspecialchars($quote['customercode'], ENT_QUOTES); ?></strong></div>
   <div><label>Currency</label><strong><?php echo htmlspecialchars($quote['currencycode'], ENT_QUOTES); ?></strong></div>
   <div><label>ERP Status</label><strong><?php echo htmlspecialchars((string)$quote['status'], ENT_QUOTES); ?></strong></div>
  </div>
  <div class="erp-quote-note">Read-only view of the original SmartERPLIMS quotation. Prices, tax and line values are read directly from the ERP sales records.</div>
 </div>
 <div class="erp-quote-card">
  <h3 style="margin-top:0">Quotation Lines</h3>
  <div class="erp-quote-scroll"><table class="erp-quote-table">
   <thead><tr><th>Item Code</th><th>Description</th><th>UOM</th><th>Quantity</th><th>Unit Price</th><th>VAT</th><th>Line Amount</th></tr></thead>
   <tbody>
   <?php if ($lineResult === false || DB_num_rows($lineResult) === 0): ?>
    <tr><td colspan="7">No quotation lines found.</td></tr>
   <?php else: while ($line = DB_fetch_array($lineResult)): ?>
    <tr>
     <td><?php echo htmlspecialchars((string)$line['code'], ENT_QUOTES); ?></td>
     <td><?php echo htmlspecialchars((string)$line['description'], ENT_QUOTES); ?></td>
     <td><?php echo htmlspecialchars((string)$line['unitofmeasure'], ENT_QUOTES); ?></td>
     <td><?php echo htmlspecialchars((string)$line['Quantity'], ENT_QUOTES); ?></td>
     <td><?php echo htmlspecialchars((string)$line['UnitPrice'], ENT_QUOTES); ?></td>
     <td><?php echo htmlspecialchars((string)$line['vatamount'], ENT_QUOTES); ?></td>
     <td><?php echo htmlspecialchars((string)$line['invoiceamount'], ENT_QUOTES); ?></td>
    </tr>
   <?php endwhile; endif; ?>
   </tbody>
  </table></div>
 </div>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
