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

/* Keep a structured CRM projection of laboratory TAT events.
 * The laboratory remains authoritative; this table is a read-only CRM mirror.
 */
if ($source === 'lims' && in_array($eventType, array('sample_registered', 'sample_physically_received', 'report_issued'), true)) {
    $sampleId = $sourceRecordId;
    if ($sampleId === '') {
        crm_webhook_reply(400, false, 'TAT lifecycle event requires a sample reference.');
    }
    $headerId = isset($metadataValues['header_id']) ? (int)$metadataValues['header_id'] : 0;
    $standardId = isset($metadataValues['standard_id']) ? (int)$metadataValues['standard_id'] : 0;
    $tatDays = isset($metadataValues['tat_days']) && (int)$metadataValues['tat_days'] > 0
        ? (int)$metadataValues['tat_days'] : null;
    $quoteNo = trim((string)($metadataValues['quote_no'] ?? ''));
    $registeredAt = $eventType === 'sample_registered' ? $eventAt : null;
    $receivedAt = null;
    $reportIssuedAt = null;
    if ($eventType === 'sample_physically_received') {
        $receivedAt = trim((string)($metadataValues['received_at'] ?? $eventAt));
    } elseif ($eventType === 'report_issued') {
        $reportIssuedAt = trim((string)($metadataValues['issued_at'] ?? $eventAt));
    }

    $tatStmt = $db->prepare(
        'INSERT INTO crm_tat_samples
         (source_system, sample_id, header_id, debtor_pkey, customer_code, customer_name,
          sample_document_no, quote_no, standard_id, tat_days, registered_at, received_at,
          report_issued_at, last_event_at, last_event_type)
         VALUES (?, ?, NULLIF(?, 0), ?, ?, ?, ?, ?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
          header_id = COALESCE(VALUES(header_id), header_id),
          debtor_pkey = COALESCE(VALUES(debtor_pkey), debtor_pkey),
          customer_code = IF(VALUES(customer_code) <> \'\', VALUES(customer_code), customer_code),
          customer_name = IF(VALUES(customer_name) <> \'\', VALUES(customer_name), customer_name),
          sample_document_no = IF(VALUES(sample_document_no) <> \'\', VALUES(sample_document_no), sample_document_no),
          quote_no = IF(VALUES(quote_no) <> \'\', VALUES(quote_no), quote_no),
          standard_id = COALESCE(VALUES(standard_id), standard_id),
          tat_days = COALESCE(VALUES(tat_days), tat_days),
          registered_at = COALESCE(registered_at, VALUES(registered_at)),
          received_at = COALESCE(received_at, VALUES(received_at)),
          report_issued_at = COALESCE(report_issued_at, VALUES(report_issued_at)),
          last_event_type = IF(VALUES(last_event_at) >= last_event_at, VALUES(last_event_type), last_event_type),
          last_event_at = GREATEST(last_event_at, VALUES(last_event_at))'
    );
    if (!$tatStmt) crm_webhook_reply(500, false, 'Unable to prepare the CRM TAT projection.');
    $tatStmt->bind_param(
        'ssiiisssiisssss',
        $source,
        $sampleId,
        $headerId,
        $entityId,
        $customerCode,
        $customerName,
        $sourceDocumentNo,
        $quoteNo,
        $standardId,
        $tatDays,
        $registeredAt,
        $receivedAt,
        $reportIssuedAt,
        $eventAt,
        $eventType
    );
    if (!$tatStmt->execute()) {
        $tatError = $tatStmt->error;
        $tatStmt->close();
        error_log('[CRM TAT webhook] ' . $tatError);
        crm_webhook_reply(500, false, 'CRM could not update the TAT sample projection.');
    }
    $tatStmt->close();
}

/* Every LIMS sample event advances the CRM sample's latest-event pointer.
 * Detailed intermediate events remain in crm_chatter_messages; this pointer
 * keeps the structured TAT sample projection aligned with the same timeline.
 */
if ($source === 'lims' && $sourceRecordType === 'sample' && $sourceRecordId !== '') {
    $latestEventStmt = $db->prepare(
        'UPDATE crm_tat_samples
         SET last_event_type = IF(? >= last_event_at, ?, last_event_type),
             last_event_at = GREATEST(last_event_at, ?)
         WHERE source_system = ? AND sample_id = ?'
    );
    if (!$latestEventStmt) crm_webhook_reply(500, false, 'Unable to prepare the latest laboratory event projection.');
    $latestEventStmt->bind_param('sssss', $eventAt, $eventType, $eventAt, $source, $sourceRecordId);
    if (!$latestEventStmt->execute()) {
        $latestEventError = $latestEventStmt->error;
        $latestEventStmt->close();
        error_log('[CRM TAT latest event webhook] ' . $latestEventError);
        crm_webhook_reply(500, false, 'CRM could not advance the latest laboratory event pointer.');
    }
    $latestEventStmt->close();
}

/* The laboratory owns deadline calculations. CRM stores the latest calculated
 * values and displays them; it never recalculates contractual TAT.
 */
if ($source === 'lims' && in_array($eventType, array('tat_status_updated', 'tat_approaching_deadline', 'tat_overdue', 'tat_completed'), true)) {
    $sampleId = $sourceRecordId;
    if ($sampleId === '') crm_webhook_reply(400, false, 'TAT metric event requires a sample reference.');
    $deadlineAt = trim((string)($metadataValues['deadline_at'] ?? ''));
    $tatStatus = trim((string)($metadataValues['tat_status'] ?? ''));
    $elapsedSeconds = isset($metadataValues['elapsed_seconds']) ? (int)$metadataValues['elapsed_seconds'] : null;
    $remainingSeconds = isset($metadataValues['remaining_seconds']) ? (int)$metadataValues['remaining_seconds'] : null;
    $outcome = trim((string)($metadataValues['outcome'] ?? ''));
    $dayCountMode = trim((string)($metadataValues['day_count_mode'] ?? ''));
    $calculatedAt = trim((string)($metadataValues['calculated_at'] ?? $eventAt));
    if ($tatStatus === '') crm_webhook_reply(400, false, 'TAT metric event is missing its calculated status.');
    $metricStmt = $db->prepare(
        'INSERT INTO crm_tat_sample_metrics
         (source_system, sample_id, deadline_at, tat_status, elapsed_seconds, remaining_seconds, outcome, day_count_mode, calculated_at)
         VALUES (?, ?, NULLIF(?, \'\'), ?, ?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'), ?)
         ON DUPLICATE KEY UPDATE
          deadline_at=IF(VALUES(calculated_at)>=calculated_at, VALUES(deadline_at), deadline_at),
          tat_status=IF(VALUES(calculated_at)>=calculated_at, VALUES(tat_status), tat_status),
          elapsed_seconds=IF(VALUES(calculated_at)>=calculated_at, VALUES(elapsed_seconds), elapsed_seconds),
          remaining_seconds=IF(VALUES(calculated_at)>=calculated_at, VALUES(remaining_seconds), remaining_seconds),
          outcome=IF(VALUES(calculated_at)>=calculated_at, VALUES(outcome), outcome),
          day_count_mode=IF(VALUES(calculated_at)>=calculated_at, VALUES(day_count_mode), day_count_mode),
          calculated_at=GREATEST(calculated_at, VALUES(calculated_at))'
    );
    if (!$metricStmt) crm_webhook_reply(500, false, 'Unable to prepare CRM TAT metrics projection.');
    $metricStmt->bind_param('ssssiisss', $source, $sampleId, $deadlineAt, $tatStatus, $elapsedSeconds, $remainingSeconds, $outcome, $dayCountMode, $calculatedAt);
    if (!$metricStmt->execute()) {
        $metricError = $metricStmt->error;
        $metricStmt->close();
        error_log('[CRM TAT metrics webhook] ' . $metricError);
        crm_webhook_reply(500, false, 'CRM could not update the calculated TAT metrics.');
    }
    $metricStmt->close();
}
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
