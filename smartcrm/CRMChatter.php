<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Customer Chatter';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
$Title = _('Customer Chatter');
include($PathPrefix . 'includes/header.inc');

$debtorPkey = isset($_GET['debtor_pkey']) ? (int)$_GET['debtor_pkey'] : 0;
$messages = array();
$where = $debtorPkey > 0 ? ' WHERE debtor_pkey = ' . $debtorPkey : '';
$sql = "SELECT id, debtor_pkey, source_system, event_type, source_document_no,
               message, created_by, event_at, created_at
        FROM crm_chatter_messages" . $where . "
        ORDER BY COALESCE(event_at, created_at) DESC, id DESC LIMIT 300";
$result = DB_query($sql, $db);
while ($row = DB_fetch_array($result)) $messages[] = $row;

$customerName = '';
$accountSummary = null;
if ($debtorPkey > 0) {
    $customerResult = DB_query("SELECT customer, itemcode FROM debtors WHERE pkey = " . $debtorPkey . " LIMIT 1", $db);
    if ($customerRow = DB_fetch_array($customerResult)) {
        $customerName = $customerRow['customer'];
        $accountCode = DB_escape_string((string)$customerRow['itemcode']);
        if ($accountCode !== '') {
            $summarySql = "SELECT
                COALESCE(SUM(cs.Grossamount),0) AS net_balance,
                COALESCE(SUM(CASE WHEN cs.Documenttype = 10 THEN
                    GREATEST(cs.Grossamount + IFNULL((
                        SELECT SUM(ra.amount) FROM receiptsallocation ra
                        WHERE ra.itemcode = cs.Accountno
                          AND ra.invoiceno = cs.Documentno
                          AND ra.journalno = cs.JournalNo
                    ),0),0) ELSE 0 END),0) AS open_invoices,
                COALESCE(SUM(CASE WHEN cs.Documenttype = 10 AND sh.duedate < CURDATE() THEN
                    GREATEST(cs.Grossamount + IFNULL((
                        SELECT SUM(ra.amount) FROM receiptsallocation ra
                        WHERE ra.itemcode = cs.Accountno
                          AND ra.invoiceno = cs.Documentno
                          AND ra.journalno = cs.JournalNo
                    ),0),0) ELSE 0 END),0) AS overdue
                FROM customerstatement cs
                LEFT JOIN salesheader sh ON sh.documentno = cs.Documentno AND sh.documenttype = cs.Documenttype
                WHERE cs.Accountno = '" . $accountCode . "'";
            $summaryResult = DB_query($summarySql, $db);
            $accountSummary = DB_fetch_array($summaryResult);
        }
    }
}
?>
<link rel="stylesheet" href="odoo-crm.css">
<style>
.crm-chatter-wrap{max-width:1200px;margin:0 auto;padding:20px}
.crm-chatter-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.crm-chatter-card{background:#fff;border:1px solid #e2e7eb;border-radius:8px;padding:14px;margin-bottom:10px}
.crm-chatter-meta{display:flex;gap:9px;align-items:center;flex-wrap:wrap;color:#697782;font-size:12px;margin-bottom:8px}
.crm-chatter-source{font-weight:700;text-transform:uppercase;letter-spacing:.04em}
.crm-chatter-message{white-space:pre-wrap;overflow-wrap:anywhere}
.crm-chatter-ref{font-size:12px;color:#697782;margin-top:8px}
.crm-chatter-empty{padding:30px;text-align:center;color:#697782;background:#fff;border:1px dashed #ccd4da;border-radius:8px}
</style>
<div class="crm-chatter-wrap">
 <div class="crm-chatter-head">
  <div>
   <h2 style="margin:0">Chatter<?php echo $customerName !== '' ? ' — ' . htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') : ''; ?></h2>
   <div style="color:#697782;font-size:13px">Customer history from SmartCRM, Accounting and SmartLIMS.</div>
  </div>
  <?php if ($debtorPkey > 0) { ?>
   <a class="btn btn-default" href="Customers.php">Back to Customers</a>
  <?php } ?>
 </div>
 <?php if ($accountSummary) { ?>
  <div class="crm-chatter-card">
   <div class="crm-chatter-meta"><span class="crm-chatter-source">ACCOUNTING SNAPSHOT</span><span>Live values from SmartERPLIMS</span></div>
   <div style="display:flex;gap:28px;flex-wrap:wrap">
    <div><div class="crm-chatter-meta">Net account balance</div><strong><?php echo number_format((float)$accountSummary['net_balance'], 2); ?></strong></div>
    <div><div class="crm-chatter-meta">Open invoices</div><strong><?php echo number_format((float)$accountSummary['open_invoices'], 2); ?></strong></div>
    <div><div class="crm-chatter-meta">Overdue invoices</div><strong><?php echo number_format((float)$accountSummary['overdue'], 2); ?></strong></div>
   </div>
  </div>
 <?php } ?>
 <?php if (!$messages) { ?>
  <div class="crm-chatter-empty">No Chatter entries have been recorded for this customer yet.</div>
 <?php } ?>
 <?php foreach ($messages as $message) { ?>
  <div class="crm-chatter-card">
   <div class="crm-chatter-meta">
    <span class="crm-chatter-source"><?php echo htmlspecialchars($message['source_system'], ENT_QUOTES, 'UTF-8'); ?></span>
    <span><?php echo htmlspecialchars(str_replace('_', ' ', (string)$message['event_type']), ENT_QUOTES, 'UTF-8'); ?></span>
    <span><?php echo htmlspecialchars((string)($message['event_at'] ?: $message['created_at']), ENT_QUOTES, 'UTF-8'); ?></span>
    <span>By <?php echo htmlspecialchars((string)$message['created_by'], ENT_QUOTES, 'UTF-8'); ?></span>
   </div>
   <div class="crm-chatter-message"><?php echo htmlspecialchars($message['message'], ENT_QUOTES, 'UTF-8'); ?></div>
   <?php if (!empty($message['source_document_no']) || !empty($message['debtor_pkey'])) { ?>
    <div class="crm-chatter-ref">
     <?php if (!empty($message['source_document_no'])) echo 'Source reference: ' . htmlspecialchars($message['source_document_no'], ENT_QUOTES, 'UTF-8') . ' · '; ?>
     <?php if (!empty($message['debtor_pkey'])) echo 'ERP customer key: ' . (int)$message['debtor_pkey']; ?>
    </div>
   <?php } ?>
  </div>
 <?php } ?>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
