<?php
$PageSecurity = 0;
$PathPrefix = './';
$inIframe = true;
$extraCrumb = 'TAT Sample History';
include($PathPrefix . 'includes/session.inc');
include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');
$Title = _('TAT Sample History');
include($PathPrefix . 'includes/header.inc');
echo '<script src="javascripts/crm-session.js"></script>';
echo '<link rel="stylesheet" href="odoo-crm.css">';
$sampleId = isset($_GET['sample_id']) ? trim((string)$_GET['sample_id']) : '';
$record = null;
$history = array();
$events = array();
$performance = array('completed_count' => 0, 'within_count' => 0, 'late_count' => 0, 'average_actual_days' => null, 'average_target_days' => null);
$error = '';
if ($sampleId === '') {
    $error = 'Sample reference is required.';
} else {
    $scope = crm_scope();
    $userId = crm_user_id();
    $sql = "SELECT t.*, m.deadline_at, m.tat_status, m.elapsed_seconds, m.remaining_seconds, m.outcome, m.day_count_mode,
                   (SELECT n.Company FROM newcontacts n WHERE n.debtor_pkey=t.debtor_pkey ORDER BY n.pkey ASC LIMIT 1) AS display_customer,
                   (SELECT n.owner FROM newcontacts n WHERE n.debtor_pkey=t.debtor_pkey ORDER BY n.pkey ASC LIMIT 1) AS display_owner
            FROM crm_tat_samples t
            LEFT JOIN crm_tat_sample_metrics m ON m.source_system=t.source_system AND m.sample_id=t.sample_id
            WHERE t.sample_id=?";
    if ($scope === 'my') {
        $sql .= " AND EXISTS (SELECT 1 FROM newcontacts ns WHERE ns.debtor_pkey=t.debtor_pkey AND ns.owner=?)";
    } elseif ($scope === 'unassigned') {
        $sql .= " AND NOT EXISTS (SELECT 1 FROM newcontacts ns WHERE ns.debtor_pkey=t.debtor_pkey AND ns.owner IS NOT NULL AND TRIM(ns.owner)<>'')";
    }
    $sql .= ' LIMIT 1';
    $stmt = $db->prepare($sql);
    if ($stmt) {
        if ($scope === 'my') $stmt->bind_param('ss', $sampleId, $userId);
        else $stmt->bind_param('s', $sampleId);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $record = $result ? $result->fetch_assoc() : null;
        } else $error = $stmt->error;
        $stmt->close();
    } else $error = $db->error;

    if ($record) {
        $historyStmt = $db->prepare("SELECT t.sample_id,t.sample_document_no,t.quote_no,t.tat_days,t.registered_at,t.received_at,t.report_issued_at,
                    m.deadline_at,m.tat_status,m.elapsed_seconds,m.remaining_seconds,m.outcome
             FROM crm_tat_samples t
             LEFT JOIN crm_tat_sample_metrics m ON m.source_system=t.source_system AND m.sample_id=t.sample_id
             WHERE t.debtor_pkey=? ORDER BY COALESCE(t.received_at,t.registered_at) DESC");
        if ($historyStmt) {
            $debtorPkey = (int)$record['debtor_pkey'];
            $historyStmt->bind_param('i', $debtorPkey);
            if ($historyStmt->execute()) {
                $hr = $historyStmt->get_result();
                while ($hr && ($row = $hr->fetch_assoc())) $history[] = $row;
            }
            $historyStmt->close();
        }
        $performanceStmt = $db->prepare("SELECT COUNT(*) AS completed_count,
                    COALESCE(SUM(m.outcome='completed_within_tat'),0) AS within_count,
                    COALESCE(SUM(m.outcome='completed_late'),0) AS late_count,
                    AVG(m.elapsed_seconds) AS average_actual_seconds,
                    AVG(t.tat_days) AS average_target_days
             FROM crm_tat_samples t
             INNER JOIN crm_tat_sample_metrics m ON m.source_system=t.source_system AND m.sample_id=t.sample_id
             WHERE t.debtor_pkey=? AND t.report_issued_at IS NOT NULL AND m.elapsed_seconds IS NOT NULL AND t.tat_days>0");
        if ($performanceStmt) {
            $performanceStmt->bind_param('i', $debtorPkey);
            if ($performanceStmt->execute()) {
                $performanceResult = $performanceStmt->get_result();
                $performanceRow = $performanceResult ? $performanceResult->fetch_assoc() : null;
                if ($performanceRow) {
                    $performance = array(
                        'completed_count' => (int)$performanceRow['completed_count'],
                        'within_count' => (int)$performanceRow['within_count'],
                        'late_count' => (int)$performanceRow['late_count'],
                        'average_actual_days' => $performanceRow['average_actual_seconds'] !== null ? ((float)$performanceRow['average_actual_seconds'] / 86400) : null,
                        'average_target_days' => $performanceRow['average_target_days'] !== null ? (float)$performanceRow['average_target_days'] : null
                    );
                }
            }
            $performanceStmt->close();
        }
        $eventStmt = $db->prepare("SELECT event_type,message,event_at,created_by,metadata_json
             FROM crm_chatter_messages WHERE source_system='lims' AND source_record_type='sample' AND source_record_id=?
             ORDER BY event_at DESC,id DESC LIMIT 50");
        if ($eventStmt) {
            $eventStmt->bind_param('s', $sampleId);
            if ($eventStmt->execute()) {
                $er = $eventStmt->get_result();
                while ($er && ($row = $er->fetch_assoc())) $events[] = $row;
            }
            $eventStmt->close();
        }
    } elseif ($error === '') {
        $error = 'The sample is not available in your current CRM ownership scope, or its TAT record does not exist.';
    }
}
function tat_sample_duration($seconds) {
    if ($seconds === null || $seconds === '') return '—';
    $seconds = abs((int)$seconds);
    return floor($seconds / 86400) . 'd ' . floor(($seconds % 86400) / 3600) . 'h ' . floor(($seconds % 3600) / 60) . 'm';
}
?>
<style>
.tat-detail{max-width:1400px;margin:0 auto;padding:20px}.tat-detail-card{background:#fff;border:1px solid #e6eaee;border-radius:9px;padding:16px;margin-bottom:16px}.tat-detail-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.tat-detail-field{background:#f6f8fa;padding:12px;border-radius:7px}.tat-detail-field small{display:block;color:#71808b;text-transform:uppercase;font-size:10px;font-weight:700}.tat-detail-field strong{display:block;color:#2e4655;margin-top:5px;overflow-wrap:anywhere}.tat-pill{display:inline-block;padding:4px 8px;border-radius:5px;background:#edf1f4;font-weight:700;font-size:11px}.tat-pill.overdue,.tat-pill.completed_late{background:#fbe5e5;color:#a12b2b}.tat-pill.approaching_deadline{background:#fff0d9;color:#986515}.tat-pill.completed_within_tat{background:#dff2e5;color:#216b3a}.tat-table-wrap{overflow-x:auto}.tat-history{width:100%;border-collapse:collapse;font-size:12px}.tat-history th,.tat-history td{padding:9px;border-bottom:1px solid #edf0f2;text-align:left;white-space:nowrap}.tat-history th{background:#f3f6f8}.tat-muted{color:#77838c;font-size:12px}@media(max-width:850px){.tat-detail-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.tat-detail{padding:10px}.tat-detail-grid{grid-template-columns:1fr}}
</style>
<div class="tat-detail">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div><h2 style="font-size:22px;margin:0">Laboratory TAT — Sample History</h2><div class="tat-muted">Customer and sample-level lifecycle information.</div></div><a href="TATMonitoring.php" class="btn btn-outline-secondary btn-sm">Back to TAT Monitoring</a></div>
 <?php if ($error !== '') { ?><div class="alert alert-warning"><?php echo htmlspecialchars($error, ENT_QUOTES); ?></div><?php } ?>
 <?php if ($record) { ?>
 <section class="tat-detail-card">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><h3 style="font-size:18px;margin:0"><?php echo htmlspecialchars($record['sample_id'], ENT_QUOTES); ?></h3><div class="tat-muted"><?php echo htmlspecialchars($record['display_customer'] ?: $record['customer_name'], ENT_QUOTES); ?> · <?php echo htmlspecialchars($record['customer_code'], ENT_QUOTES); ?> · Batch <?php echo htmlspecialchars($record['sample_document_no'], ENT_QUOTES); ?></div></div><span class="tat-pill <?php echo htmlspecialchars($record['tat_status'] ?? '', ENT_QUOTES); ?>"><?php echo htmlspecialchars(str_replace('_',' ',$record['tat_status'] ?? 'awaiting data'), ENT_QUOTES); ?></span></div>
  <div class="tat-detail-grid">
   <div class="tat-detail-field"><small>Quotation</small><strong><?php echo htmlspecialchars($record['quote_no'] ?: '—', ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Quoted TAT</small><strong><?php echo !empty($record['tat_days']) ? (int)$record['tat_days'].' days' : 'Not specified'; ?></strong></div>
   <div class="tat-detail-field"><small>Day-count rule</small><strong><?php echo htmlspecialchars($record['day_count_mode'] ?: 'Not calculated', ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Deadline</small><strong><?php echo htmlspecialchars($record['deadline_at'] ?: 'Not calculated', ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Registered</small><strong><?php echo htmlspecialchars($record['registered_at'] ?: '—', ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Physically received</small><strong><?php echo htmlspecialchars($record['received_at'] ?: '—', ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Elapsed active time</small><strong><?php echo tat_sample_duration($record['elapsed_seconds']); ?></strong></div>
   <div class="tat-detail-field"><small>Remaining / overdue</small><strong><?php echo $record['remaining_seconds'] === null ? '—' : (($record['remaining_seconds'] < 0 ? 'Overdue ' : '') . tat_sample_duration($record['remaining_seconds'])); ?></strong></div>
   <div class="tat-detail-field"><small>Report issued</small><strong><?php echo htmlspecialchars($record['report_issued_at'] ?: 'Not issued', ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Outcome</small><strong><?php echo htmlspecialchars(str_replace('_',' ',$record['outcome'] ?: 'In progress'), ENT_QUOTES); ?></strong></div>
   <div class="tat-detail-field"><small>Sales representative</small><strong><?php echo htmlspecialchars($record['display_owner'] ?: 'Unassigned', ENT_QUOTES); ?></strong></div>
  </div>
 </section>
 <section class="tat-detail-card">
  <h3 style="font-size:16px">Customer turnaround performance</h3>
  <div class="tat-detail-grid">
   <div class="tat-detail-field"><small>Completed samples</small><strong><?php echo $performance['completed_count']; ?></strong></div>
   <div class="tat-detail-field"><small>Completed within TAT</small><strong><?php echo $performance['within_count']; ?></strong></div>
   <div class="tat-detail-field"><small>Completed late</small><strong><?php echo $performance['late_count']; ?></strong></div>
   <div class="tat-detail-field"><small>Average actual / target</small><strong><?php echo $performance['average_actual_days'] === null ? '—' : number_format($performance['average_actual_days'], 2) . ' / ' . number_format((float)$performance['average_target_days'], 2) . ' days'; ?></strong></div>
  </div>
 </section>
 <section class="tat-detail-card"><h3 style="font-size:16px">Customer TAT history</h3><div class="tat-table-wrap"><table class="tat-history"><thead><tr><th>Sample</th><th>Batch</th><th>Quotation</th><th>TAT</th><th>Received</th><th>Deadline</th><th>Issued</th><th>Status</th></tr></thead><tbody>
 <?php foreach ($history as $item) { ?><tr><td><?php echo htmlspecialchars($item['sample_id'], ENT_QUOTES); ?></td><td><?php echo htmlspecialchars($item['sample_document_no'], ENT_QUOTES); ?></td><td><?php echo htmlspecialchars($item['quote_no'], ENT_QUOTES); ?></td><td><?php echo !empty($item['tat_days']) ? (int)$item['tat_days'].' days' : '—'; ?></td><td><?php echo htmlspecialchars($item['received_at'] ?: '—', ENT_QUOTES); ?></td><td><?php echo htmlspecialchars($item['deadline_at'] ?: '—', ENT_QUOTES); ?></td><td><?php echo htmlspecialchars($item['report_issued_at'] ?: '—', ENT_QUOTES); ?></td><td><?php echo htmlspecialchars(str_replace('_',' ',$item['tat_status'] ?? '—'), ENT_QUOTES); ?></td></tr><?php } ?>
 <?php if (!$history) { ?><tr><td colspan="8">No other customer TAT records found.</td></tr><?php } ?>
 </tbody></table></div></section>
 <section class="tat-detail-card"><h3 style="font-size:16px">Sample lifecycle and notification history</h3><div class="table-responsive"><table class="tat-history"><thead><tr><th>Date/time</th><th>Event</th><th>Message</th><th>Recorded by</th></tr></thead><tbody>
 <?php foreach ($events as $event) { ?><tr><td><?php echo htmlspecialchars($event['event_at'], ENT_QUOTES); ?></td><td><?php echo htmlspecialchars(str_replace('_',' ',$event['event_type']), ENT_QUOTES); ?></td><td><?php echo htmlspecialchars($event['message'], ENT_QUOTES); ?></td><td><?php echo htmlspecialchars($event['created_by'], ENT_QUOTES); ?></td></tr><?php } ?>
 <?php if (!$events) { ?><tr><td colspan="4">No lifecycle events have reached CRM for this sample.</td></tr><?php } ?>
 </tbody></table></div></section>
 <?php } ?>
</div>
<?php include($PathPrefix . 'includes/footer.inc'); ?>
