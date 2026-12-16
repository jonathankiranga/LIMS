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
$customerFilter = isset($_GET['customer']) ? trim((string)$_GET['customer']) : '';
$ownerFilter = isset($_GET['salesperson']) ? trim((string)$_GET['salesperson']) : '';
$dateFrom = isset($_GET['date_from']) ? trim((string)$_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) ? trim((string)$_GET['date_to']) : '';
$statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : 'all';
$records = array();
$queryError = '';
$projectionReady = false;
$tableCheck = $db->query("SHOW TABLES LIKE 'crm_tat_samples'");
$metricsCheck = $db->query("SHOW TABLES LIKE 'crm_tat_sample_metrics'");
$baseProjectionReady = $tableCheck instanceof mysqli_result && $tableCheck->num_rows > 0;
$metricsProjectionReady = $metricsCheck instanceof mysqli_result && $metricsCheck->num_rows > 0;
if ($tableCheck instanceof mysqli_result) $tableCheck->free();
if ($metricsCheck instanceof mysqli_result) $metricsCheck->free();
if ($baseProjectionReady && $metricsProjectionReady) {
    $projectionReady = true;
    $conditions = array();
    $scope = crm_scope();
    $userId = crm_user_id();
    if ($scope === 'my') {
        if ($userId === '') {
            $conditions[] = '1=0';
        } else {
            $safeUser = $db->real_escape_string($userId);
            $conditions[] = "EXISTS (SELECT 1 FROM newcontacts ns WHERE ns.debtor_pkey=t.debtor_pkey AND ns.owner='{$safeUser}')";
        }
    } elseif ($scope === 'unassigned') {
        $conditions[] = "NOT EXISTS (SELECT 1 FROM newcontacts ns WHERE ns.debtor_pkey=t.debtor_pkey AND ns.owner IS NOT NULL AND TRIM(ns.owner)<>'')";
    }
    if ($contactId > 0) {
        $conditions[] = 'EXISTS (SELECT 1 FROM newcontacts nc WHERE nc.pkey=' . $contactId . ' AND nc.debtor_pkey=t.debtor_pkey)';
    }
    if ($customerFilter !== '') {
        $safeCustomer = $db->real_escape_string($customerFilter);
        $conditions[] = "(t.customer_name LIKE '%{$safeCustomer}%' OR t.customer_code LIKE '%{$safeCustomer}%' OR t.sample_id LIKE '%{$safeCustomer}%')";
    }
    if ($ownerFilter !== '') {
        $safeOwner = $db->real_escape_string($ownerFilter);
        $conditions[] = "EXISTS (SELECT 1 FROM newcontacts no WHERE no.debtor_pkey=t.debtor_pkey AND no.owner LIKE '%{$safeOwner}%')";
    }
    if ($dateFrom !== '' && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dateFrom)) {
        $conditions[] = "t.received_at >= '" . $db->real_escape_string($dateFrom) . " 00:00:00'";
    }
    if ($dateTo !== '' && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dateTo)) {
        $conditions[] = "t.received_at < DATE_ADD('" . $db->real_escape_string($dateTo) . "', INTERVAL 1 DAY)";
    }
    if ($statusFilter === 'registered') {
        $conditions[] = 't.received_at IS NULL';
    } elseif ($statusFilter === 'received') {
        $conditions[] = 't.received_at IS NOT NULL AND t.report_issued_at IS NULL';
    } elseif ($statusFilter === 'issued') {
        $conditions[] = 't.report_issued_at IS NOT NULL';
    } elseif ($statusFilter === 'missing_target') {
        $conditions[] = '(t.tat_days IS NULL OR t.tat_days<=0)';
    } elseif (in_array($statusFilter, array('within_tat','approaching_deadline','overdue','paused','completed_within_tat','completed_late'), true)) {
        $conditions[] = "m.tat_status='" . $db->real_escape_string($statusFilter) . "'";
    }
    $where = count($conditions) ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $sql = "SELECT t.*, m.deadline_at, m.tat_status, m.elapsed_seconds, m.remaining_seconds, m.outcome, m.day_count_mode,
                   COALESCE((SELECT n.Company FROM newcontacts n WHERE n.debtor_pkey=t.debtor_pkey ORDER BY n.pkey ASC LIMIT 1), t.customer_name) AS display_customer,
                   (SELECT n.owner FROM newcontacts n WHERE n.debtor_pkey=t.debtor_pkey ORDER BY n.pkey ASC LIMIT 1) AS display_owner
            FROM crm_tat_samples t
            LEFT JOIN crm_tat_sample_metrics m ON m.source_system=t.source_system AND m.sample_id=t.sample_id" . $where . "
            ORDER BY COALESCE(t.received_at,t.registered_at) DESC, t.id DESC
            LIMIT 500";
    $result = $db->query($sql);
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) $records[] = $row;
        $result->free();
    } else {
        $queryError = $db->error;
    }
} else {
    if ($tableCheck instanceof mysqli_result) $tableCheck->free();
}
$registeredCount = 0;
$receivedCount = 0;
$missingTargetCount = 0;
$issuedCount = 0;
$approachingCount = 0;
$overdueCount = 0;
$withinCount = 0;
$pausedCount = 0;
foreach ($records as $record) {
    if (empty($record['received_at'])) $registeredCount++;
    else $receivedCount++;
    if (empty($record['tat_days']) || (int)$record['tat_days'] <= 0) $missingTargetCount++;
    if (!empty($record['report_issued_at'])) $issuedCount++;
    if (($record['tat_status'] ?? '') === 'approaching_deadline') $approachingCount++;
    if (($record['tat_status'] ?? '') === 'overdue') $overdueCount++;
    if (($record['tat_status'] ?? '') === 'within_tat') $withinCount++;
    if (($record['tat_status'] ?? '') === 'paused') $pausedCount++;
}
unset($extraCrumb);
?>
<style>
.tat-wrap{max-width:1500px;margin:0 auto;padding:20px;color:#2f3540}
.tat-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:16px}
.tat-head h2{margin:0 0 5px;font-size:22px;color:#263746}
.tat-head p{margin:0;color:#687782;font-size:13px}
.tat-link{display:inline-block;background:#315c75;color:#fff!important;text-decoration:none;padding:9px 13px;border-radius:6px;font-size:13px}
.tat-notice{background:#fff8e8;border:1px solid #f0d9a7;border-left:4px solid #d49b2a;padding:12px 14px;border-radius:7px;color:#70551d;font-size:13px;margin-bottom:16px}
.tat-cards{display:grid;grid-template-columns:repeat(4,minmax(130px,1fr));gap:12px;margin-bottom:16px}
.tat-card{background:#fff;border:1px solid #e6eaee;border-radius:9px;padding:15px;box-shadow:0 2px 6px rgba(0,0,0,.035)}
.tat-card .label{font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:#77838c}
.tat-card .value{font-size:27px;font-weight:700;color:#314958;margin-top:5px}
.tat-card .hint{font-size:11px;color:#87919a;margin-top:3px}
.tat-panel{background:#fff;border:1px solid #e6eaee;border-radius:9px;padding:16px;margin-bottom:16px}
.tat-panel h3{font-size:16px;margin:0 0 12px;color:#314958}
.tat-filters{display:grid;grid-template-columns:repeat(5,minmax(130px,1fr));gap:10px;align-items:end}
.tat-filters label{display:block;font-size:11px;color:#65727c;font-weight:600}
.tat-filters input,.tat-filters select{display:block;width:100%;margin-top:5px;padding:9px;border:1px solid #d9e0e5;border-radius:6px;background:#fff;color:#344b59}
.tat-filter-actions{display:flex;gap:7px;align-items:center}
.tat-filter-actions button{border:0;border-radius:6px;padding:9px 13px;background:#315c75;color:#fff;cursor:pointer}
.tat-filter-actions a{font-size:12px;color:#526b7a}
.tat-table-wrap{overflow-x:auto}
.tat-table{width:100%;border-collapse:collapse;min-width:1100px;font-size:12px}
.tat-table th{text-align:left;background:#f3f6f8;color:#52616b;padding:11px 9px;white-space:nowrap}
.tat-table td{padding:11px 9px;border-bottom:1px solid #edf0f2;color:#52616b;vertical-align:top}
.tat-chip{display:inline-block;padding:4px 7px;border-radius:4px;background:#edf1f4;color:#53636d;font-size:11px;font-weight:600}
.tat-chip.received{background:#e8eef7;color:#345b8c}
.tat-chip.issued{background:#dff2e5;color:#216b3a}
.tat-chip.missing{background:#fff0d9;color:#986515}
.tat-empty{text-align:center!important;padding:34px 14px!important;color:#53636d!important}
.tat-empty strong{display:block;color:#344b59;font-size:14px;margin-bottom:5px}
.tat-footer{font-size:11px;color:#89939a;margin-top:12px}
.tat-error{background:#fff0f0;border:1px solid #efcaca;color:#9a3030;padding:10px;border-radius:6px;margin-bottom:12px}
@media(max-width:1000px){.tat-cards{grid-template-columns:repeat(2,minmax(130px,1fr))}.tat-filters{grid-template-columns:repeat(2,minmax(130px,1fr))}}
@media(max-width:520px){.tat-wrap{padding:12px}.tat-cards{grid-template-columns:1fr 1fr}.tat-filters{grid-template-columns:1fr}}
</style>
<div class="tat-wrap">
 <div class="tat-head">
  <div><h2>Laboratory TAT Monitoring</h2><p>Quoted turnaround commitments and sample lifecycle progress.</p></div>
  <a class="tat-link" href="Customers.php">Back to Customers</a>
 </div>
 <?php if (!$projectionReady) { ?>
  <div class="tat-notice"><strong>CRM TAT data migration is pending.</strong> Apply <code>20261216_create_crm_tat_samples.sql</code> and <code>20261216_create_crm_tat_sample_metrics.sql</code> to the CRM database. The laboratory migration must also be applied before new sample events can be projected.</div>
 <?php } else { ?>
  <div class="tat-notice"><strong>Deadline and status values are calculated by the Laboratory Management System.</strong> CRM displays the latest signed projection. The initial laboratory policy uses calendar days; working-day mode requires the laboratory holiday calendar to be maintained.</div>
 <?php } ?>
 <?php if ($queryError !== '') { ?><div class="tat-error">Unable to load TAT records: <?php echo htmlspecialchars($queryError, ENT_QUOTES); ?></div><?php } ?>
 <section class="tat-cards" aria-label="TAT summary">
  <div class="tat-card"><div class="label">Registered, not received</div><div class="value"><?php echo $projectionReady ? $registeredCount : '—'; ?></div><div class="hint">Clock has not started</div></div>
  <div class="tat-card"><div class="label">Physically received</div><div class="value"><?php echo $projectionReady ? $receivedCount : '—'; ?></div><div class="hint">Receipt timestamp recorded</div></div>
  <div class="tat-card"><div class="label">Missing quoted target</div><div class="value"><?php echo $projectionReady ? $missingTargetCount : '—'; ?></div><div class="hint">TAT not specified on quotation</div></div>
  <div class="tat-card"><div class="label">Approaching deadline</div><div class="value"><?php echo $projectionReady ? $approachingCount : '—'; ?></div><div class="hint">Within warning threshold</div></div>
  <div class="tat-card"><div class="label">Overdue</div><div class="value"><?php echo $projectionReady ? $overdueCount : '—'; ?></div><div class="hint">Deadline passed</div></div>
  <div class="tat-card"><div class="label">Within TAT</div><div class="value"><?php echo $projectionReady ? $withinCount : '—'; ?></div><div class="hint">Active and on time</div></div>
  <div class="tat-card"><div class="label">Paused</div><div class="value"><?php echo $projectionReady ? $pausedCount : '—'; ?></div><div class="hint">Authorised hold active</div></div>
  <div class="tat-card"><div class="label">Report issued</div><div class="value"><?php echo $projectionReady ? $issuedCount : '—'; ?></div><div class="hint">Final report issuance recorded</div></div>
 </section>
 <section class="tat-panel">
  <h3>Monitoring filters</h3>
  <form method="get" class="tat-filters">
   <?php if ($contactId > 0) { ?><input type="hidden" name="contact_id" value="<?php echo $contactId; ?>"><?php } ?>
   <label>Customer / sample<input type="text" name="customer" value="<?php echo htmlspecialchars($customerFilter, ENT_QUOTES); ?>" placeholder="Customer, account or sample"></label>
   <label>Sales representative<input type="text" name="salesperson" value="<?php echo htmlspecialchars($ownerFilter, ENT_QUOTES); ?>" placeholder="CRM owner"></label>
   <label>Received from<input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES); ?>"></label>
   <label>Received to<input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES); ?>"></label>
   <label>TAT record status<select name="status">
    <option value="all"<?php echo $statusFilter === 'all' ? ' selected' : ''; ?>>All records</option>
    <option value="registered"<?php echo $statusFilter === 'registered' ? ' selected' : ''; ?>>Awaiting receipt</option>
    <option value="received"<?php echo $statusFilter === 'received' ? ' selected' : ''; ?>>Received / in progress</option>
    <option value="issued"<?php echo $statusFilter === 'issued' ? ' selected' : ''; ?>>Report issued</option>
    <option value="missing_target"<?php echo $statusFilter === 'missing_target' ? ' selected' : ''; ?>>Missing quoted TAT</option>
    <option value="within_tat"<?php echo $statusFilter === 'within_tat' ? ' selected' : ''; ?>>Within TAT</option>
    <option value="approaching_deadline"<?php echo $statusFilter === 'approaching_deadline' ? ' selected' : ''; ?>>Approaching deadline</option>
    <option value="overdue"<?php echo $statusFilter === 'overdue' ? ' selected' : ''; ?>>Overdue</option>
    <option value="paused"<?php echo $statusFilter === 'paused' ? ' selected' : ''; ?>>Paused</option>
    <option value="completed_within_tat"<?php echo $statusFilter === 'completed_within_tat' ? ' selected' : ''; ?>>Completed within TAT</option>
    <option value="completed_late"<?php echo $statusFilter === 'completed_late' ? ' selected' : ''; ?>>Completed late</option>
   </select></label>
   <div class="tat-filter-actions"><button type="submit">Apply filters</button><a href="TATMonitoring.php<?php echo $contactId > 0 ? '?contact_id=' . $contactId : ''; ?>">Reset</a></div>
  </form>
 </section>
 <section class="tat-panel">
  <h3>Sample TAT register (latest 500 records)</h3>
  <div class="tat-table-wrap">
   <table class="tat-table">
    <thead><tr><th>Customer</th><th>CRM Owner</th><th>Sample reference</th><th>Sample batch</th><th>Quotation</th><th>Standard ID</th><th>Quoted TAT</th><th>Registered</th><th>Physically received</th><th>Deadline</th><th>Elapsed</th><th>Remaining / overdue</th><th>Report issued</th><th>Record status</th><th>Details</th></tr></thead>
    <tbody>
    <?php if (!$projectionReady) { ?>
     <tr><td colspan="15" class="tat-empty"><strong>CRM TAT projection is not installed</strong>Apply the CRM migration and enable the laboratory event feed.</td></tr>
    <?php } elseif (!$records) { ?>
     <tr><td colspan="15" class="tat-empty"><strong>No TAT sample records found</strong>New records appear after laboratory registration and physical receipt events reach the CRM.</td></tr>
    <?php } else { foreach ($records as $record) {
      $recordStatus = !empty($record['tat_status']) ? str_replace('_', ' ', $record['tat_status']) : 'Awaiting physical receipt';
      $chipClass = in_array(($record['tat_status'] ?? ''), array('overdue','completed_late'), true) ? 'missing' : (in_array(($record['tat_status'] ?? ''), array('completed_within_tat'), true) ? 'issued' : 'received');
      if (empty($record['tat_days']) || (int)$record['tat_days'] <= 0) { $recordStatus = 'Missing target'; $chipClass = 'missing'; }
      $elapsedLabel = $record['elapsed_seconds'] !== null ? floor((int)$record['elapsed_seconds']/86400) . 'd ' . floor(((int)$record['elapsed_seconds']%86400)/3600) . 'h' : '—';
      $remainingLabel = $record['remaining_seconds'] !== null ? ( ((int)$record['remaining_seconds'] < 0) ? 'Overdue ' : '' ) . floor(abs((int)$record['remaining_seconds'])/86400) . 'd ' . floor((abs((int)$record['remaining_seconds'])%86400)/3600) . 'h' : '—';
    ?>
     <tr>
      <td><strong><?php echo htmlspecialchars($record['display_customer'] ?: $record['customer_name'], ENT_QUOTES); ?></strong><div class="tat-footer"><?php echo htmlspecialchars($record['customer_code'], ENT_QUOTES); ?></div></td>
      <td><?php echo htmlspecialchars($record['display_owner'] ?: 'Unassigned', ENT_QUOTES); ?></td>
      <td><strong><?php echo htmlspecialchars($record['sample_id'], ENT_QUOTES); ?></strong></td>
      <td><?php echo htmlspecialchars($record['sample_document_no'], ENT_QUOTES); ?></td>
      <td><?php echo htmlspecialchars($record['quote_no'], ENT_QUOTES); ?></td>
      <td><?php echo (int)$record['standard_id']; ?></td>
      <td><?php echo !empty($record['tat_days']) ? (int)$record['tat_days'] . ' days' : 'Not specified'; ?></td>
      <td><?php echo htmlspecialchars($record['registered_at'], ENT_QUOTES); ?></td>
      <td><?php echo htmlspecialchars($record['received_at'] ?: 'Not received', ENT_QUOTES); ?></td>
      <td><?php echo htmlspecialchars($record['deadline_at'] ?: 'Not calculated', ENT_QUOTES); ?></td>
      <td><?php echo htmlspecialchars($elapsedLabel, ENT_QUOTES); ?></td>
      <td><?php echo htmlspecialchars($remainingLabel, ENT_QUOTES); ?></td>
      <td><?php echo htmlspecialchars($record['report_issued_at'] ?: 'Not recorded', ENT_QUOTES); ?></td>
      <td><span class="tat-chip <?php echo $chipClass; ?>"><?php echo htmlspecialchars($recordStatus, ENT_QUOTES); ?></span></td>
      <td><a href="TATSample.php?sample_id=<?php echo rawurlencode($record['sample_id']); ?>">Open history</a></td>
     </tr>
    <?php } } ?>
    </tbody>
   </table>
  </div>
  <div class="tat-footer">TAT calculations and status are sourced from the laboratory. Use Open history to inspect the sample lifecycle and the customer's related TAT records.</div>
 </section>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
