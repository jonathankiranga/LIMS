<?php
/**
 * Queue a CRM timeline event inside the current SmartLIMS transaction.
 * Delivery is performed asynchronously by cron/publish_crm_events.php.
 */
function lims_queue_crm_event($conn, $eventType, $sampleId, $customerCode, $customerName, $documentNo, $message, $metadata = array()) {
    $eventId = 'lims:' . bin2hex(random_bytes(16));
    // Use the originating lifecycle timestamp when supplied; otherwise use
    // the database clock so event ordering is consistent with persisted rows.
    $eventAt = '';
    if (is_array($metadata)) {
        $timestampKeys = array('registered_at', 'received_at', 'started_at', 'completed_at', 'issued_at', 'calculated_at');
        foreach ($timestampKeys as $timestampKey) {
            if (!empty($metadata[$timestampKey])) {
                $candidate = trim((string)$metadata[$timestampKey]);
                $parsed = DateTime::createFromFormat('Y-m-d H:i:s', $candidate);
                if ($parsed && $parsed->format('Y-m-d H:i:s') === $candidate) {
                    $eventAt = $candidate;
                    break;
                }
            }
        }
    }
    if ($eventAt === '') {
        $clock = $conn->query('SELECT CURRENT_TIMESTAMP AS event_at');
        $clockRow = $clock ? $clock->fetch_assoc() : null;
        $eventAt = $clockRow ? (string)$clockRow['event_at'] : '';
    }
    if ($eventAt === '') {
        error_log('[CRM event outbox] Unable to determine the database event timestamp for sample ' . $sampleId);
        return false;
    }

    $event = array(
        'event_id' => $eventId,
        'source_system' => 'lims',
        'event_type' => (string)$eventType,
        'event_at' => $eventAt,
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

/** Resolve the registered sample's ERP customer code and queue a lifecycle event. */
function lims_queue_crm_sample_stage($conn, $eventType, $sampleId, $message, $metadata = array()) {
    $stmt = $conn->prepare(
        'SELECT h.CustomerID, h.CustomerName, h.DocumentNo
         FROM sample_tests st
         INNER JOIN sample_header h ON h.HeaderID = st.HeaderID
         WHERE st.SampleID = ? LIMIT 1'
    );
    if (!$stmt) {
        error_log('[CRM event outbox] Sample context lookup prepare failed: ' . $conn->error);
        return false;
    }
    $stmt->bind_param('s', $sampleId);
    if (!$stmt->execute()) {
        error_log('[CRM event outbox] Sample context lookup failed: ' . $stmt->error);
        $stmt->close();
        return false;
    }
    $stmt->bind_result($customerCode, $customerName, $documentNo);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) {
        error_log('[CRM event outbox] Sample context not found for ' . $sampleId);
        return false;
    }
    return lims_queue_crm_event(
        $conn,
        $eventType,
        $sampleId,
        $customerCode,
        $customerName,
        $documentNo,
        $message,
        $metadata
    );
}
