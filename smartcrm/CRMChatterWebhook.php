<?php
/*
 * Server-to-server event intake from SmartERPLIMS and SmartLIMS.
 * Signature: X-CRM-Timestamp + X-CRM-Signature, where signature is
 * HMAC-SHA256(timestamp + "\n" + raw JSON body, shared secret).
 */
$PageSecurity = 0;
$AllowAnyone = true; // This endpoint is authenticated by its HMAC signature, not a browser FormID.
$PathPrefix = './';
include($PathPrefix . 'includes/session.inc');

header('Content-Type: application/json; charset=utf-8');

function crm_webhook_reply($httpCode, $ok, $message, $extra = array()) {
    http_response_code($httpCode);
    echo json_encode(array_merge(array('success' => $ok, 'message' => $message), $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    crm_webhook_reply(405, false, 'POST required.');
}

$secret = getenv('CRM_INTEGRATION_SECRET');
if (!is_string($secret) || strlen($secret) < 32) {
    crm_webhook_reply(503, false, 'CRM integration secret is not configured.');
}

$rawBody = file_get_contents('php://input');
$timestamp = isset($_SERVER['HTTP_X_CRM_TIMESTAMP']) ? trim($_SERVER['HTTP_X_CRM_TIMESTAMP']) : '';
$signature = isset($_SERVER['HTTP_X_CRM_SIGNATURE']) ? trim($_SERVER['HTTP_X_CRM_SIGNATURE']) : '';
if ($timestamp === '' || !ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) {
    crm_webhook_reply(401, false, 'Invalid or expired event timestamp.');
}
$expected = hash_hmac('sha256', $timestamp . "\n" . $rawBody, $secret);
if ($signature === '' || !hash_equals($expected, $signature)) {
    crm_webhook_reply(401, false, 'Invalid event signature.');
}

$event = json_decode($rawBody, true);
if (!is_array($event) || json_last_error() !== JSON_ERROR_NONE) {
    crm_webhook_reply(400, false, 'Invalid JSON event.');
}
$eventId = trim((string)($event['event_id'] ?? ''));
$source = strtolower(trim((string)($event['source_system'] ?? '')));
$eventType = trim((string)($event['event_type'] ?? ''));
$message = trim((string)($event['message'] ?? ''));
$eventAt = trim((string)($event['event_at'] ?? ''));
$sourceRecordType = trim((string)($event['source_record_type'] ?? ''));
$sourceRecordId = trim((string)($event['source_record_id'] ?? ''));
$sourceDocumentNo = trim((string)($event['source_document_no'] ?? ''));
$debtorPkey = isset($event['debtor_pkey']) ? (int)$event['debtor_pkey'] : 0;
$customerCode = trim((string)($event['customer_code'] ?? ''));

if ($eventId === '' || strlen($eventId) > 191 ||
    !in_array($source, array('accounting', 'lims'), true) ||
    $eventType === '' || strlen($eventType) > 80 ||
    $message === '' || strlen($message) > 20000) {
    crm_webhook_reply(400, false, 'Required event fields are missing or invalid.');
}
if ($eventAt !== '') {
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $eventAt);
    if (!$date || $date->format('Y-m-d H:i:s') !== $eventAt) {
        crm_webhook_reply(400, false, 'event_at must use YYYY-MM-DD HH:MM:SS.');
    }
} else {
    $eventAt = date('Y-m-d H:i:s');
}

/* Resolve only through the canonical debtor primary key.
 * customer_code is accepted only when it resolves to exactly one debtors.pkey.
 * Company/customer names are deliberately never used for matching.
 */
if ($debtorPkey <= 0 && $customerCode !== '') {
    $lookup = $db->prepare('SELECT pkey FROM debtors WHERE itemcode = ? LIMIT 2');
    if (!$lookup) crm_webhook_reply(500, false, 'Unable to resolve the customer account.');
    $lookup->bind_param('s', $customerCode);
    $lookup->execute();
    $lookup->bind_result($resolvedPkey);
    $matches = array();
    while ($lookup->fetch()) $matches[] = (int)$resolvedPkey;
    $lookup->close();
    if (count($matches) === 1) $debtorPkey = $matches[0];
}

/* If mapping is missing/ambiguous, retain the event as unlinked for reconciliation. */
$entityId = $debtorPkey > 0 ? $debtorPkey : null;
$metadataValues = (isset($event['metadata']) && is_array($event['metadata'])) ? $event['metadata'] : array();
if ($customerCode !== '') $metadataValues['customer_code'] = $customerCode;
$customerName = trim((string)($event['customer_name'] ?? ''));
if ($customerName !== '') $metadataValues['customer_name'] = $customerName;
$metadata = $metadataValues ? json_encode($metadataValues) : null;
if ($metadata === false) $metadata = null;
$createdBy = 'integration:' . $source;
$stmt = $db->prepare(
    'INSERT INTO crm_chatter_messages
     (debtor_pkey, message_type, source_system, event_type, source_event_key,
      source_record_type, source_record_id, source_document_no, message,
      metadata_json, created_by, event_at)
     VALUES (?, "system", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
if (!$stmt) crm_webhook_reply(500, false, 'Unable to prepare the CRM event.');
$stmt->bind_param(
    'issssssssss',
    $entityId,
    $source,
    $eventType,
    $eventId,
    $sourceRecordType,
    $sourceRecordId,
    $sourceDocumentNo,
    $message,
    $metadata,
    $createdBy,
    $eventAt
);
$ok = $stmt->execute();
$errorNo = $stmt->errno;
$stmt->close();
if (!$ok && $errorNo === 1062) {
    crm_webhook_reply(200, true, 'Event was already received.', array('duplicate' => true));
}
if (!$ok) crm_webhook_reply(500, false, 'CRM could not store the event.');
crm_webhook_reply(200, true, 'Event received.', array('linked' => $debtorPkey > 0, 'debtor_pkey' => $debtorPkey > 0 ? $debtorPkey : null));
?>
