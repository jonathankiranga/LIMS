<?php
/*
 * Run from cron/Task Scheduler, e.g. every minute.
 * Requires CRM_WEBHOOK_URL and CRM_INTEGRATION_SECRET environment variables.
 *
 * Each row is claimed atomically before delivery. The lease expires after
 * two minutes if a worker exits unexpectedly. Failed requests use exponential
 * retry delays and are dead-lettered after 20 attempts.
 *
 * Logs are written outside the public web root to ../logs/crm_event_publisher.log.
 */

$logDir = dirname(__DIR__, 2) . '/logs';
$logFile = $logDir . '/crm_event_publisher.log';

if (!is_dir($logDir) && !@mkdir($logDir, 0750, true) && !is_dir($logDir)) {
    error_log('[CRM event publisher] Unable to create log directory: ' . $logDir);
}

function crmPublisherLog($message)
{
    global $logFile;

    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    if (@file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log('[CRM event publisher] ' . $message . ' (also unable to write publisher log)');
    }
}

$runStartedAt = microtime(true);
$runCompleted = false;
$stats = array(
    'selected' => 0,
    'claimed' => 0,
    'sent' => 0,
    'failed' => 0,
    'claim_skipped' => 0,
    'database_update_errors' => 0
);

register_shutdown_function(function () use (&$runCompleted) {
    if (!$runCompleted) {
        $lastError = error_get_last();
        $detail = $lastError
            ? ' Last PHP error: ' . $lastError['message'] . ' in ' . $lastError['file'] . ':' . $lastError['line']
            : '';
        crmPublisherLog('Publisher terminated before normal completion.' . $detail);
    }
});

crmPublisherLog('Publisher started.');

$config = include dirname(__DIR__) . '/include/crm_integration_config.php';
$webhookUrl = isset($config['webhook_url']) ? trim($config['webhook_url']) : '';
$secret = isset($config['shared_secret']) ? (string)$config['shared_secret'] : '';

if ($webhookUrl === '' || strlen($secret) < 32) {
    crmPublisherLog(
        'Configuration validation failed. Webhook URL configured: ' .
        ($webhookUrl !== '' ? 'yes' : 'no') .
        '; integration secret valid (minimum 32 characters): ' .
        (strlen($secret) >= 32 ? 'yes' : 'no') . '.'
    );
    exit(1);
}

crmPublisherLog('Configuration validated. Webhook URL: ' . $webhookUrl . '; secret value not logged.');

require_once dirname(__DIR__) . '/db_connection.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    crmPublisherLog('Database connection was not established.');
    exit(1);
}

if (!function_exists('curl_init')) {
    crmPublisherLog('PHP cURL extension is required but is not available.');
    exit(1);
}

$result = $conn->query(
    'SELECT id, event_id, payload_json, attempts
     FROM crm_event_outbox
     WHERE sent_at IS NULL
       AND dead_lettered_at IS NULL
       AND attempts < 20
       AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
       AND (claim_until IS NULL OR claim_until < NOW())
     ORDER BY id ASC
     LIMIT 50'
);

if (!$result) {
    crmPublisherLog('Unable to load pending events: ' . $conn->error);
    $conn->close();
    exit(1);
}

$stats['selected'] = (int)$result->num_rows;
crmPublisherLog('Pending events selected: ' . $stats['selected'] . '.');

while ($row = $result->fetch_assoc()) {
    $id = (int)$row['id'];
    $eventId = isset($row['event_id']) ? (string)$row['event_id'] : '';
    $eventLabel = $eventId !== '' ? $eventId : (string)$id;
    $claimToken = bin2hex(random_bytes(24));

    // The conditional update is the claim operation. Only one overlapping
    // worker can acquire a given row.
    $claim = $conn->prepare(
        'UPDATE crm_event_outbox
         SET claim_token = ?, claim_until = DATE_ADD(NOW(), INTERVAL 120 SECOND),
             attempts = attempts + 1, last_attempt_at = NOW()
         WHERE id = ? AND sent_at IS NULL AND dead_lettered_at IS NULL
           AND attempts < 20
           AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
           AND (claim_until IS NULL OR claim_until < NOW())'
    );

    if (!$claim) {
        $stats['database_update_errors']++;
        crmPublisherLog('Event ' . $eventLabel . ': unable to prepare event claim: ' . $conn->error);
        continue;
    }

    $claim->bind_param('si', $claimToken, $id);
    $claimExecuted = $claim->execute();
    $claimed = $claimExecuted && $claim->affected_rows === 1;
    $claimError = $claimExecuted ? '' : $claim->error;
    $claim->close();

    if (!$claimed) {
        $stats['claim_skipped']++;
        if ($claimError !== '') {
            $stats['database_update_errors']++;
            crmPublisherLog('Event ' . $eventLabel . ': claim execution failed: ' . $claimError);
        } else {
            crmPublisherLog('Event ' . $eventLabel . ': not claimed; another worker may have claimed it or its state changed.');
        }
        continue;
    }

    $stats['claimed']++;
    $attempts = (int)$row['attempts'] + 1;
    crmPublisherLog('Event ' . $eventLabel . ': claimed for delivery; attempt ' . $attempts . '.');

    $timestamp = (string)time();
    $body = $row['payload_json'];
    $signature = hash_hmac('sha256', $timestamp . "\n" . $body, $secret);
    $ch = curl_init($webhookUrl);

    if ($ch === false) {
        $response = false;
        $httpCode = 0;
        $curlError = 'Unable to initialize cURL.';
    } else {
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array(
                'Content-Type: application/json',
                'X-CRM-Timestamp: ' . $timestamp,
                'X-CRM-Signature: ' . $signature
            ),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15
        ));
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
    }

    $responseJson = is_string($response) ? json_decode($response, true) : null;
    $success = (
        $response !== false &&
        $httpCode >= 200 &&
        $httpCode < 300 &&
        is_array($responseJson) &&
        !empty($responseJson['success'])
    );

    if ($success) {
        $stmt = $conn->prepare(
            'UPDATE crm_event_outbox
             SET sent_at = NOW(), last_error = NULL, next_attempt_at = NULL,
                 claim_token = NULL, claim_until = NULL
             WHERE id = ? AND claim_token = ? AND sent_at IS NULL'
        );

        if ($stmt) {
            $stmt->bind_param('is', $id, $claimToken);
            if ($stmt->execute()) {
                if ($stmt->affected_rows === 1) {
                    $stats['sent']++;
                    crmPublisherLog('Event ' . $eventLabel . ': delivered successfully; HTTP ' . $httpCode . '.');
                } else {
                    $stats['database_update_errors']++;
                    crmPublisherLog('Event ' . $eventLabel . ': webhook accepted the event (HTTP ' . $httpCode . ') but the sent-state update affected no rows.');
                }
            } else {
                $stats['database_update_errors']++;
                crmPublisherLog('Event ' . $eventLabel . ': webhook accepted the event (HTTP ' . $httpCode . ') but marking it sent failed: ' . $stmt->error);
            }
            $stmt->close();
        } else {
            $stats['database_update_errors']++;
            crmPublisherLog('Event ' . $eventLabel . ': webhook accepted the event (HTTP ' . $httpCode . ') but preparing the sent-state update failed: ' . $conn->error);
        }
    } else {
        $stats['failed']++;
        $responseDetail = is_string($response) ? substr(preg_replace('/[\\r\\n\\t]+/', ' ', $response), 0, 500) : '';
        $error = $curlError !== ''
            ? $curlError
            : ('HTTP ' . $httpCode . ($responseDetail !== '' ? ': ' . $responseDetail : ''));

        // attempts was incremented when the row was claimed.
        $deadLetter = ($attempts >= 20);
        $delaySeconds = min(3600, 30 * (2 ** min(7, max(0, $attempts - 1))));
        $nextAttemptSql = $deadLetter ? 'NULL' : 'DATE_ADD(NOW(), INTERVAL ' . (int)$delaySeconds . ' SECOND)';
        $deadLetterSql = $deadLetter ? 'NOW()' : 'NULL';

        $stmt = $conn->prepare(
            'UPDATE crm_event_outbox
             SET last_error = ?, next_attempt_at = ' . $nextAttemptSql . ',
                 dead_lettered_at = ' . $deadLetterSql . ',
                 claim_token = NULL, claim_until = NULL
             WHERE id = ? AND claim_token = ? AND sent_at IS NULL'
        );

        if ($stmt) {
            $stmt->bind_param('sis', $error, $id, $claimToken);
            if (!$stmt->execute()) {
                $stats['database_update_errors']++;
                crmPublisherLog('Event ' . $eventLabel . ': delivery failed (HTTP ' . $httpCode . '; cURL error: ' . ($curlError !== '' ? $curlError : 'none') . ') and failure state could not be saved: ' . $stmt->error);
            } else {
                crmPublisherLog(
                    'Event ' . $eventLabel . ': delivery failed; HTTP ' . $httpCode .
                    '; cURL error: ' . ($curlError !== '' ? $curlError : 'none') .
                    '; attempt ' . $attempts .
                    ($deadLetter ? '; moved to dead-letter queue.' : '; retry scheduled in ' . $delaySeconds . ' seconds.')
                );
            }
            $stmt->close();
        } else {
            $stats['database_update_errors']++;
            crmPublisherLog('Event ' . $eventLabel . ': delivery failed, but preparing the failure-state update failed: ' . $conn->error);
        }
    }
}

$result->free();
$conn->close();

$duration = round(microtime(true) - $runStartedAt, 3);
crmPublisherLog(
    'Publisher completed. Selected: ' . $stats['selected'] .
    '; claimed: ' . $stats['claimed'] .
    '; sent: ' . $stats['sent'] .
    '; failed: ' . $stats['failed'] .
    '; claim skipped: ' . $stats['claim_skipped'] .
    '; database update errors: ' . $stats['database_update_errors'] .
    '; duration: ' . $duration . ' seconds.'
);

$runCompleted = true;
?>