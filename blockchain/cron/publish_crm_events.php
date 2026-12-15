<?php
/*
 * Run from cron/Task Scheduler, e.g. every minute.
 * Requires CRM_WEBHOOK_URL and CRM_INTEGRATION_SECRET environment variables.
 */
$config = include dirname(__DIR__) . '/include/config.php';
$webhookUrl = isset($config['CRM_WEBHOOK_URL']) ? trim($config['CRM_WEBHOOK_URL']) : '';
$secret = isset($config['CRM_INTEGRATION_SECRET']) ? (string)$config['CRM_INTEGRATION_SECRET'] : '';
if ($webhookUrl === '' || strlen($secret) < 32) {
    error_log('[CRM event publisher] CRM webhook URL/secret is not configured.');
    exit(1);
}
require_once dirname(__DIR__) . '/db_connection.php';
if (!function_exists('curl_init')) {
    error_log('[CRM event publisher] PHP cURL extension is required.');
    exit(1);
}

$result = $conn->query('SELECT id, event_id, payload_json FROM crm_event_outbox WHERE sent_at IS NULL AND attempts < 20 ORDER BY id ASC LIMIT 50');
if (!$result) {
    error_log('[CRM event publisher] Unable to load pending events: ' . $conn->error);
    exit(1);
}
while ($row = $result->fetch_assoc()) {
    $timestamp = (string)time();
    $body = $row['payload_json'];
    $signature = hash_hmac('sha256', $timestamp . "\n" . $body, $secret);
    $ch = curl_init($webhookUrl);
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
    $responseJson = is_string($response) ? json_decode($response, true) : null;
    $success = ($response !== false && $httpCode >= 200 && $httpCode < 300 && is_array($responseJson) && !empty($responseJson['success']));
    if ($success) {
        $stmt = $conn->prepare('UPDATE crm_event_outbox SET sent_at = NOW(), attempts = attempts + 1, last_attempt_at = NOW(), last_error = NULL WHERE id = ? AND sent_at IS NULL');
        if ($stmt) {
            $id = (int)$row['id'];
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        $error = $curlError !== '' ? $curlError : ('HTTP ' . $httpCode . ': ' . substr((string)$response, 0, 1000));
        $stmt = $conn->prepare('UPDATE crm_event_outbox SET attempts = attempts + 1, last_attempt_at = NOW(), last_error = ? WHERE id = ? AND sent_at IS NULL');
        if ($stmt) {
            $id = (int)$row['id'];
            $stmt->bind_param('si', $error, $id);
            $stmt->execute();
            $stmt->close();
        }
    }
}
$result->free();
$conn->close();
?>
