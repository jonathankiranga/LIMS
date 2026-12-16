<?php
/**
 * Run every 5 minutes from Task Scheduler/cron.
 * Recalculates deadlines from laboratory source data and emits one alert per
 * sample/status/deadline. CRM notifications are delivered through the outbox.
 */
require_once dirname(__DIR__) . '/db_connection.php';
require_once dirname(__DIR__) . '/functions/tat_support.php';
$processed=0; $alerts=0; $errors=0;
$result=$conn->query("SELECT SampleID FROM sample_tat_commitments WHERE received_at IS NOT NULL");
if (!$result) { error_log('[TAT] Unable to load commitments: '.$conn->error); exit(1); }
while($row=$result->fetch_assoc()) {
    $sampleId=(string)$row['SampleID'];
    try {
        $metrics=tat_evaluate_sample($conn,$sampleId);
        if (!$metrics) continue;
        $oldStatus='';
        $oldDeadline='';
        $oldStmt=$conn->prepare('SELECT tat_status,deadline_at FROM sample_tat_runtime WHERE sample_id=? LIMIT 1');
        if ($oldStmt) {
            $oldStmt->bind_param('s',$sampleId); $oldStmt->execute(); $oldStmt->bind_result($oldStatus,$oldDeadline); $oldStmt->fetch(); $oldStmt->close();
        }
        tat_store_runtime($conn,$metrics);
        $processed++;
        if ($oldStatus!==$metrics['tat_status'] || $oldDeadline!==$metrics['deadline_at']) {
            tat_publish_metrics($conn,$metrics);
        }
        if (in_array($metrics['tat_status'],array('approaching_deadline','overdue'),true) && $metrics['deadline_at']) {
            $notificationType=$metrics['tat_status'];
            $eventId='tat-alert:'.hash('sha256',$sampleId.'|'.$notificationType.'|'.$metrics['deadline_at']);
            $notice=$conn->prepare('INSERT IGNORE INTO sample_tat_notifications (sample_id,notification_type,deadline_at,event_id) VALUES (?,?,?,?)');
            if ($notice) {
                $notice->bind_param('ssss',$sampleId,$notificationType,$metrics['deadline_at'],$eventId);
                if ($notice->execute() && $notice->affected_rows===1) {
                    $alerts++;
                    tat_publish_metrics($conn,$metrics);
                }
                $notice->close();
            }
        }
    } catch(Throwable $e) {
        $errors++;
        error_log('[TAT] '.$sampleId.': '.$e->getMessage());
    }
}
$result->free();
$conn->close();
echo 'TAT processed='.$processed.' alerts='.$alerts.' errors='.$errors.PHP_EOL;
if ($errors>0) exit(1);
?>