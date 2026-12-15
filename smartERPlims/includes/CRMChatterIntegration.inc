<?php
/*
 * Best-effort publisher for Accounting -> SmartCRM customer Chatter.
 * SmartCRM and SmartERPLIMS share mozillaerpv2. Customer resolution is
 * deliberately restricted to one unambiguous debtors.itemcode -> debtors.pkey.
 */
function ERPCRMChatterPublishEvent($db, $eventKey, $eventType, $customerCode, $recordType, $recordId, $documentNo, $message, $metadata = array()) {
    $customerCode = trim((string)$customerCode);
    if ($customerCode === '') return false;

    $lookup = $db->prepare('SELECT pkey FROM debtors WHERE itemcode = ? LIMIT 2');
    if (!$lookup) {
        error_log('[ERP CRM Chatter] Customer lookup prepare failed: ' . $db->error);
        return false;
    }
    $lookup->bind_param('s', $customerCode);
    if (!$lookup->execute()) {
        error_log('[ERP CRM Chatter] Customer lookup failed: ' . $lookup->error);
        $lookup->close();
        return false;
    }
    $lookup->bind_result($pkeyValue);
    $matches = array();
    while ($lookup->fetch()) $matches[] = (int)$pkeyValue;
    $lookup->close();
    if (count($matches) !== 1 || $matches[0] <= 0) {
        error_log('[ERP CRM Chatter] Event not linked: ERP customer code is missing or ambiguous (' . $customerCode . ').');
        return false;
    }

    $debtorPkey = $matches[0];
    $metadataJson = json_encode(is_array($metadata) ? $metadata : array());
    if ($metadataJson === false) $metadataJson = null;
    $createdBy = 'integration:accounting';
    $eventAt = date('Y-m-d H:i:s');
    $stmt = $db->prepare(
        'INSERT INTO crm_chatter_messages
         (debtor_pkey, message_type, source_system, event_type, source_event_key,
          source_record_type, source_record_id, source_document_no, message,
          metadata_json, created_by, event_at)
         VALUES (?, "system", "accounting", ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        error_log('[ERP CRM Chatter] Insert prepare failed: ' . $db->error);
        return false;
    }
    $stmt->bind_param(
        'isssssssss',
        $debtorPkey,
        $eventType,
        $eventKey,
        $recordType,
        $recordId,
        $documentNo,
        $message,
        $metadataJson,
        $createdBy,
        $eventAt
    );
    $ok = $stmt->execute();
    if (!$ok && $stmt->errno !== 1062) {
        error_log('[ERP CRM Chatter] Event insert failed: ' . $stmt->error);
    }
    $duplicate = (!$ok && $stmt->errno === 1062);
    $stmt->close();
    return $ok || $duplicate;
}
?>
