<?php
/**
 * Queue a CRM timeline event inside the current SmartLIMS transaction.
 * Delivery is performed asynchronously by cron/publish_crm_events.php.
 */
function lims_queue_crm_event($conn, $eventType, $sampleId, $customerCode, $customerName, $documentNo, $message, $metadata = array()) {
    $eventId = 'lims:' . bin2hex(random_bytes(16));
    $event = array(
        'event_id' => $eventId,
        'source_system' => 'lims',
        'event_type' => (string)$eventType,
        'event_at' => date('Y-m-d H:i:s'),
        'customer_code' => (string)$customerCode,
        'customer_name' => (string)$customerName,
        'source_record_type' => 'sample',
        'source_record_id' => (string)$sampleId,
        'source_document_no' => (string)$documentNo,
        'message' => (string)$message,
        'metadata' => is_array($metadata) ? $metadata : array()
    );
    $json = json_encode($event);
    if ($json === false) {
        error_log('[CRM event outbox] JSON encoding failed for sample ' . $sampleId);
        return false;
    }
    $stmt = $conn->prepare('INSERT INTO crm_event_outbox (event_id, payload_json) VALUES (?, ?)');
    if (!$stmt) {
        error_log('[CRM event outbox] Prepare failed: ' . $conn->error);
        return false;
    }
    $stmt->bind_param('ss', $eventId, $json);
    $ok = $stmt->execute();
    if (!$ok) error_log('[CRM event outbox] Insert failed: ' . $stmt->error);
    $stmt->close();
    return $ok;
}
