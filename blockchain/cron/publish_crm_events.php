<?php
/*
 * Run from cron/Task Scheduler, e.g. every minute.
 * Requires CRM_WEBHOOK_URL and CRM_INTEGRATION_SECRET environment variables.
 *
 * Each row is claimed atomically before delivery. The lease expires after
 * two minutes if a worker exits unexpectedly. Failed requests use exponential
 * retry delays and are dead-lettered after 20 attempts.
 */
$config = include dirname(__DIR__) . '/include/crm_integration_config.php';
$webhookUrl = isset($config['webhook_url']) ? trim($config['webhook_url']) : '';
$secret = isset($config['shared_secret']) ? (string)$config['shared_secret'] : '';
if ($webhookUrl === '' || strlen($secret) < 32) {
    error_log('[CRM event publisher] CRM webhook URL/secret is not configured.');
    exit(1);
}
require_once dirname(__DIR__) . '/db_connection.php';
if (!function_exists('curl_init')) {
    error_log('[CRM event publisher] PHP cURL extension is required.');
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
    error_log('[CRM event publisher] Unable to load pending events: ' . $conn->error);
    exit(1);
}

while ($row = $result->fetch_assoc()) {
    $id = (int)$row['id'];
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
        error_log('[CRM event publisher] Unable to prepare event claim: ' . $conn->error);
        continue;
    }
    $claim->bind_param('si', $claimToken, $id);
    $claimed = $claim->execute() && $claim->affected_rows === 1;
    $claim->close();
    if (!$claimed) {
        continue;
    }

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
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-CRM-Timestamp: ' . $timestamp, 'X-CRM-Signature: ' . $signature),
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
    $success = ($response !== false && $httpCode >= 200 && $httpCode < 300 && is_array($responseJson) && !empty($responseJson['success']));
    if ($success) {
        $stmt = $conn->prepare(
            'UPDATE crm_event_outbox
             SET sent_at = NOW(), last_error = NULL, next_attempt_at = NULL,
                 claim_token = NULL, claim_until = NULL
             WHERE id = ? AND claim_token = ? AND sent_at IS NULL'
        );
        if ($stmt) {
            $stmt->bind_param('is', $id, $claimToken);
            if (!$stmt->execute()) error_log('[CRM event publisher] Could not mark event ' . $id . ' as sent: ' . $stmt->error);
            $stmt->close();
        } else {
            error_log('[CRM event publisher] Sent event ' . $id . ' but could not prepare sent-state update: ' . $conn->error);
        }
    } else {
        $error = $curlError !== '' ? $curlError : ('HTTP ' . $httpCode . ': ' . substr((string)$response, 0, 1000));
        // attempts was incremented when the row was claimed.
        $attempts = (int)$row['attempts'] + 1;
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
            if (!$stmt->execute()) error_log('[CRM event publisher] Could not record failed attempt for event ' . $id . ': ' . $stmt->error);
            $stmt->close();
        } else {
            error_log('[CRM event publisher] Could not prepare failed-attempt update for event ' . $id . ': ' . $conn->error);
        }
    }
}
$result->free();
$conn->close();
?>