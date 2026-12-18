<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'Customer Chatter';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'post_message') {
    $postDebtorPkey = isset($_POST['debtor_pkey']) ? (int)$_POST['debtor_pkey'] : 0;
    $postMessage = trim((string)($_POST['message'] ?? ''));
    $postType = isset($_POST['message_type']) && $_POST['message_type'] === 'note' ? 'note' : 'message';
    $postUser = isset($_SESSION['UserID']) ? trim((string)$_SESSION['UserID']) : '';
    if ($postDebtorPkey <= 0 || $postMessage === '' || strlen($postMessage) > 10000 || $postUser === '') {
        http_response_code(400);
        die('A customer, message and authenticated CRM user are required. Messages are limited to 10,000 characters.');
    }
    if (!isset($_POST['FormID'], $_SESSION['FormID']) || !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID'])) {
        http_response_code(403);
        die('The request could not be verified. Refresh the page and try again.');
    }
    $customerCheck = $db->prepare('SELECT pkey FROM debtors WHERE pkey = ? LIMIT 1');
    if (!$customerCheck) die('Unable to validate the customer account.');
    $customerCheck->bind_param('i', $postDebtorPkey);
    $customerCheck->execute();
    $customerCheck->store_result();
    $customerExists = ($customerCheck->num_rows > 0);
    $customerCheck->close();
    if (!$customerExists) {
        http_response_code(404);
        die('The ERP customer account could not be found.');
    }
    $createdBy = $postUser;
    $eventType = ($postType === 'note') ? 'crm_internal_note' : 'crm_message';
    $insert = $db->prepare(
        'INSERT INTO crm_chatter_messages
         (debtor_pkey, message_type, source_system, event_type, message, created_by, event_at)
         VALUES (?, ?, "crm", ?, ?, ?, NOW())'
    );
    if (!$insert) die('Unable to prepare the Chatter message.');
    $insert->bind_param('issss', $postDebtorPkey, $postType, $eventType, $postMessage, $createdBy);
    if (!$insert->execute()) {
        $insert->close();
        die('Unable to save the Chatter message.');
    }
    $insert->close();
    header('Location: CRMChatter.php?debtor_pkey=' . $postDebtorPkey . '&posted=1');
    exit;
}

$Title = _('Customer Chatter');
include($PathPrefix . 'includes/header.inc');

$debtorPkey = isset($_GET['debtor_pkey']) ? (int)$_GET['debtor_pkey'] : 0;
$messages = array();
$filterSearch = trim((string)($_GET['q'] ?? ''));
$filterSource = trim((string)($_GET['source'] ?? ''));
$filterEventType = trim((string)($_GET['event_type'] ?? ''));
$filterFrom = trim((string)($_GET['date_from'] ?? ''));
$filterTo = trim((string)($_GET['date_to'] ?? ''));
$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 25;
if (!in_array($perPage, array(25, 50, 100), true)) $perPage = 25;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

$whereParts = array();
if ($debtorPkey > 0) $whereParts[] = 'm.debtor_pkey = ' . $debtorPkey;
if ($filterSearch !== '') {
    $safeSearch = DB_escape_string($filterSearch);
    $whereParts[] = "(m.message LIKE '%" . $safeSearch . "%'
        OR m.source_document_no LIKE '%" . $safeSearch . "%'
        OR m.created_by LIKE '%" . $safeSearch . "%'
        OR d.customer LIKE '%" . $safeSearch . "%'
        OR d.itemcode LIKE '%" . $safeSearch . "%')";
}
$allowedSources = array('crm', 'smartcrm', 'erp', 'accounting', 'smarterplims', 'lims', 'smartlims', 'blockchain');
if ($filterSource !== '' && in_array($filterSource, $allowedSources, true)) {
    $whereParts[] = "LOWER(m.source_system) = '" . DB_escape_string($filterSource) . "'";
} else {
    $filterSource = '';
}
if ($filterEventType !== '') {
    $whereParts[] = "m.event_type = '" . DB_escape_string($filterEventType) . "'";
}
if ($filterFrom !== '' && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $filterFrom) && checkdate((int)substr($filterFrom, 5, 2), (int)substr($filterFrom, 8, 2), (int)substr($filterFrom, 0, 4))) {
    $whereParts[] = 'COALESCE(m.event_at, m.created_at) >= "' . DB_escape_string($filterFrom) . ' 00:00:00"';
} else {
    $filterFrom = '';
}
if ($filterTo !== '' && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $filterTo) && checkdate((int)substr($filterTo, 5, 2), (int)substr($filterTo, 8, 2), (int)substr($filterTo, 0, 4))) {
    $whereParts[] = 'COALESCE(m.event_at, m.created_at) < DATE_ADD("' . DB_escape_string($filterTo) . '", INTERVAL 1 DAY)';
} else {
    $filterTo = '';
}
$where = $whereParts ? ' WHERE ' . implode(' AND ', $whereParts) : '';

$fromSql = ' FROM crm_chatter_messages m LEFT JOIN debtors d ON d.pkey = m.debtor_pkey ';
$countResult = DB_query('SELECT COUNT(*) AS total' . $fromSql . $where, $db);
$countRow = DB_fetch_array($countResult);
$totalMessages = (int)($countRow['total'] ?? 0);
$totalPages = max(1, (int)ceil($totalMessages / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$sql = "SELECT m.id, m.debtor_pkey, m.source_system, m.event_type, m.source_document_no,
               m.message, m.metadata_json, m.created_by, m.event_at, m.created_at,
               d.customer AS customer_name, d.itemcode AS customer_code
        " . $fromSql . $where . "
        ORDER BY COALESCE(m.event_at, m.created_at) DESC, m.id DESC
        LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
$result = DB_query($sql, $db);
while ($row = DB_fetch_array($result)) $messages[] = $row;

$eventTypes = array();
$eventTypeResult = DB_query("SELECT DISTINCT event_type FROM crm_chatter_messages WHERE event_type IS NOT NULL AND event_type <> '' ORDER BY event_type", $db);
while ($eventTypeRow = DB_fetch_array($eventTypeResult)) $eventTypes[] = $eventTypeRow['event_type'];

$paginationParams = $_GET;
unset($paginationParams['page']);
$paginationBase = 'CRMChatter.php?' . http_build_query($paginationParams);

$customerName = '';
$accountSummaries = array();
$accountMappingWarning = '';
if ($debtorPkey > 0) {
    $customerResult = DB_query("SELECT customer, itemcode FROM debtors WHERE pkey = " . $debtorPkey . " LIMIT 1", $db);
    if ($customerRow = DB_fetch_array($customerResult)) {
        $customerName = $customerRow['customer'];
        $accountCode = DB_escape_string((string)$customerRow['itemcode']);
        if ($accountCode !== '') {
            $mappingCheck = DB_query("SELECT COUNT(*) AS total FROM debtors WHERE itemcode = '" . $accountCode . "'", $db);
            $mappingRow = DB_fetch_array($mappingCheck);
            if ((int)($mappingRow['total'] ?? 0) !== 1) {
                $accountMappingWarning = 'Accounting balance snapshot is hidden because this ERP customer code is not unique. The customer timeline remains available by canonical debtor key.';
            } else {
            $summarySql = "SELECT
                cs.Currency,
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
                WHERE cs.Accountno = '" . $accountCode . "'
                GROUP BY cs.Currency ORDER BY cs.Currency";
            $summaryResult = DB_query($summarySql, $db);
            while ($summaryRow = DB_fetch_array($summaryResult)) $accountSummaries[] = $summaryRow;
            }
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
.crm-chatter-filters{margin-bottom:14px}
.crm-chatter-filter-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}
.crm-chatter-filter-grid label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600;color:#52616b}
.crm-chatter-filter-grid input,.crm-chatter-filter-grid select{width:100%;min-width:0;box-sizing:border-box;padding:8px;border:1px solid #ccd3da;border-radius:5px;background:#fff;color:#263238}
.crm-chatter-filter-actions{display:flex;gap:8px;align-items:center;margin-top:12px}
.crm-chatter-list-summary{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;color:#697782;font-size:12px;padding:0 2px 10px}
.crm-chatter-pagination{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:14px 0 20px}
.crm-chatter-pagination-links{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.crm-chatter-pagination a,.crm-chatter-pagination span{display:inline-block;padding:7px 11px;border:1px solid #d7dee3;border-radius:5px;text-decoration:none;background:#fff;color:#34434c}
.crm-chatter-pagination .current{background:#eaf1f6;font-weight:700}
.crm-chatter-customer{font-weight:600;color:#34434c}
@media(max-width:600px){.crm-chatter-wrap{padding:10px}.crm-chatter-pagination{align-items:flex-start}}
</style>
<div class="crm-chatter-wrap">
 <div class="crm-chatter-head">
  <div>
   <h2 style="margin:0">Chatter<?php echo $customerName !== '' ? ' — ' . htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') : ''; ?></h2>
   <div style="color:#697782;font-size:13px">Customer history from the CRM, Accounting and Laboratory Management systems.</div>
  </div>
  <?php if ($debtorPkey > 0) { ?>
   <a class="btn btn-default" href="Customers.php">Back to Customers</a>
  <?php } ?>
 </div>
 <?php if ($debtorPkey === 0) { ?>
  <form method="get" class="crm-chatter-card crm-chatter-filters">
   <div class="crm-chatter-filter-grid">
    <label>Search customer, message or reference
     <input type="search" name="q" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Customer, message, document or user">
    </label>
    <label>Source system
     <select name="source">
      <option value="">All systems</option>
      <?php foreach (array('crm'=>'CRM','smartcrm'=>'SmartCRM','erp'=>'Accounting','accounting'=>'Accounting','smarterplims'=>'Accounting','lims'=>'Laboratory','smartlims'=>'Laboratory','blockchain'=>'Laboratory') as $sourceValue => $sourceLabel) { ?>
       <option value="<?php echo htmlspecialchars($sourceValue, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filterSource === $sourceValue ? 'selected' : ''; ?>><?php echo htmlspecialchars($sourceLabel . ' (' . $sourceValue . ')', ENT_QUOTES, 'UTF-8'); ?></option>
      <?php } ?>
     </select>
    </label>
    <label>Event type
     <select name="event_type">
      <option value="">All event types</option>
      <?php foreach ($eventTypes as $eventType) { ?>
       <option value="<?php echo htmlspecialchars($eventType, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filterEventType === $eventType ? 'selected' : ''; ?>><?php echo htmlspecialchars(str_replace('_', ' ', $eventType), ENT_QUOTES, 'UTF-8'); ?></option>
      <?php } ?>
     </select>
    </label>
    <label>From date
     <input type="date" name="date_from" value="<?php echo htmlspecialchars($filterFrom, ENT_QUOTES, 'UTF-8'); ?>">
    </label>
    <label>To date
     <input type="date" name="date_to" value="<?php echo htmlspecialchars($filterTo, ENT_QUOTES, 'UTF-8'); ?>">
    </label>
    <label>Rows per page
     <select name="per_page">
      <?php foreach (array(25, 50, 100) as $pageSize) { ?>
       <option value="<?php echo $pageSize; ?>" <?php echo $perPage === $pageSize ? 'selected' : ''; ?>><?php echo $pageSize; ?></option>
      <?php } ?>
     </select>
    </label>
   </div>
   <div class="crm-chatter-filter-actions">
    <button class="btn btn-primary" type="submit">Apply filters</button>
    <a class="btn btn-default" href="CRMChatter.php">Clear filters</a>
   </div>
  </form>
 <?php } ?>
 <div class="crm-chatter-list-summary">
  <span>Showing <?php echo $totalMessages ? ($offset + 1) : 0; ?>–<?php echo min($offset + $perPage, $totalMessages); ?> of <?php echo number_format($totalMessages); ?> entries</span>
  <span>Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
 </div>
 <?php if ($debtorPkey > 0) { ?>
  <form method="post" class="crm-chatter-card">
   <input type="hidden" name="action" value="post_message">
   <input type="hidden" name="debtor_pkey" value="<?php echo (int)$debtorPkey; ?>">
   <input type="hidden" name="FormID" value="<?php echo htmlspecialchars($_SESSION['FormID'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
   <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
    <strong>Post to customer Chatter</strong>
    <select name="message_type" style="padding:6px;border:1px solid #ccd3da;border-radius:4px">
     <option value="message">Message</option>
     <option value="note">Internal note</option>
    </select>
   </div>
   <textarea name="message" required maxlength="10000" rows="3" style="width:100%;padding:9px;border:1px solid #ccd3da;border-radius:5px;box-sizing:border-box" placeholder="Record a customer update, discussion or internal note..."></textarea>
   <div style="text-align:right;margin-top:8px"><button class="btn btn-primary" type="submit">Post message</button></div>
  </form>
 <?php } ?>
 <?php if ($accountMappingWarning !== '') { ?>
  <div class="crm-chatter-card" style="color:#8a5a00"><?php echo htmlspecialchars($accountMappingWarning, ENT_QUOTES, 'UTF-8'); ?></div>
 <?php } ?>
 <?php if ($accountSummaries) { ?>
  <div class="crm-chatter-card">
   <div class="crm-chatter-meta"><span class="crm-chatter-source">ACCOUNTING SNAPSHOT</span><span>Live values from SmartERPLIMS · grouped by currency</span></div>
   <?php foreach ($accountSummaries as $summary) { ?>
    <div style="display:flex;gap:28px;flex-wrap:wrap;padding:8px 0;border-top:1px solid #edf0f2">
     <div><div class="crm-chatter-meta">Currency</div><strong><?php echo htmlspecialchars((string)$summary['Currency'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
     <div><div class="crm-chatter-meta">Net account balance</div><strong><?php echo number_format((float)$summary['net_balance'], 2); ?></strong></div>
     <div><div class="crm-chatter-meta">Open invoices</div><strong><?php echo number_format((float)$summary['open_invoices'], 2); ?></strong></div>
     <div><div class="crm-chatter-meta">Overdue invoices</div><strong><?php echo number_format((float)$summary['overdue'], 2); ?></strong></div>
    </div>
   <?php } ?>
  </div>
 <?php } ?>
 <?php if (!$messages) { ?>
  <div class="crm-chatter-empty">No Chatter entries have been recorded for this customer yet.</div>
 <?php } ?>
 <?php foreach ($messages as $message) { ?>
  <div class="crm-chatter-card">
   <div class="crm-chatter-meta">
    <span class="crm-chatter-source"><?php
     $sourceLabels = array('crm' => 'CRM', 'smartcrm' => 'CRM', 'erp' => 'Accounting', 'accounting' => 'Accounting', 'smarterplims' => 'Accounting', 'lims' => 'Laboratory', 'smartlims' => 'Laboratory', 'blockchain' => 'Laboratory');
     $sourceKey = strtolower(trim((string)$message['source_system']));
     echo htmlspecialchars(isset($sourceLabels[$sourceKey]) ? $sourceLabels[$sourceKey] : 'System', ENT_QUOTES, 'UTF-8');
    ?></span>
    <span><?php echo htmlspecialchars(str_replace('_', ' ', (string)$message['event_type']), ENT_QUOTES, 'UTF-8'); ?></span>
    <?php if (!empty($message['customer_name'])) { ?><span class="crm-chatter-customer"><?php echo htmlspecialchars((string)$message['customer_name'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
    <span><?php echo htmlspecialchars((string)($message['event_at'] ?: $message['created_at']), ENT_QUOTES, 'UTF-8'); ?></span>
    <span>By <?php echo htmlspecialchars((string)$message['created_by'], ENT_QUOTES, 'UTF-8'); ?></span>
   </div>
   <div class="crm-chatter-message"><?php
    $displayMessage = (string)$message['message'];
    $displayMessage = str_ireplace(array('SmartERPLIMS', 'SmartLIMS (Blockchain)', 'SmartLIMS', 'Blockchain'), array('Accounting System', 'Laboratory Management System', 'Laboratory Management System', 'Laboratory Management System'), $displayMessage);
    echo htmlspecialchars($displayMessage, ENT_QUOTES, 'UTF-8');
   ?></div>
   <?php
    $messageMetadata = json_decode((string)($message['metadata_json'] ?? ''), true);
    if (!is_array($messageMetadata)) $messageMetadata = array();
   ?>
   <?php if (!empty($message['source_document_no']) || !empty($message['debtor_pkey']) || !empty($messageMetadata['customer_code'])) { ?>
    <div class="crm-chatter-ref">
     <?php if (!empty($message['source_document_no'])) echo 'Source reference: ' . htmlspecialchars($message['source_document_no'], ENT_QUOTES, 'UTF-8') . ' · '; ?>
     <?php if (!empty($message['debtor_pkey'])) echo 'ERP customer key: ' . (int)$message['debtor_pkey']; ?>
     <?php if (empty($message['debtor_pkey'])) echo 'Customer mapping pending'; ?>
     <?php if (!empty($messageMetadata['customer_code'])) echo ' · ERP customer code: ' . htmlspecialchars((string)$messageMetadata['customer_code'], ENT_QUOTES, 'UTF-8'); ?>
    </div>
   <?php } ?>
  </div>
 <?php } ?>
 <?php if ($totalPages > 1) { ?>
  <nav class="crm-chatter-pagination" aria-label="Customer Chatter pages">
   <div class="crm-chatter-pagination-links">
    <?php if ($page > 1) { ?><a href="<?php echo htmlspecialchars($paginationBase . '&page=1', ENT_QUOTES, 'UTF-8'); ?>">First</a><a href="<?php echo htmlspecialchars($paginationBase . '&page=' . ($page - 1), ENT_QUOTES, 'UTF-8'); ?>">Previous</a><?php } ?>
    <span class="current"><?php echo $page; ?> / <?php echo $totalPages; ?></span>
    <?php if ($page < $totalPages) { ?><a href="<?php echo htmlspecialchars($paginationBase . '&page=' . ($page + 1), ENT_QUOTES, 'UTF-8'); ?>">Next</a><a href="<?php echo htmlspecialchars($paginationBase . '&page=' . $totalPages, ENT_QUOTES, 'UTF-8'); ?>">Last</a><?php } ?>
   </div>
   <span><?php echo number_format($totalMessages); ?> matching entries</span>
  </nav>
 <?php } ?>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
