<?php
/*
 * Reusable ERP Chatter panel.
 * Call ERPChatterRender($documentType, $documentEntryNo, $documentNo).
 * The stable transaction key is the header entryno.
 */
if (!function_exists('ERPChatterRender')) {
    function ERPChatterRender($documentType, $documentEntryNo, $documentNo) {
        $documentType = (int)$documentType;
        $documentEntryNo = (int)$documentEntryNo;
        if ($documentType <= 0 || $documentEntryNo <= 0) {
            return;
        }
        $safeDocumentNo = htmlspecialchars((string)$documentNo, ENT_QUOTES, 'UTF-8');
        $formId = isset($_SESSION['FormID']) ? htmlspecialchars($_SESSION['FormID'], ENT_QUOTES, 'UTF-8') : '';
        echo '<section class="erp-chatter" id="erpChatter" data-document-type="' . $documentType . '" data-entryno="' . $documentEntryNo . '" data-form-id="' . $formId . '">';
        echo '<div class="erp-chatter-heading"><div><h3>Chatter</h3><div class="erp-chatter-subtitle">Quotation ' . $safeDocumentNo . '</div></div><span class="erp-chatter-label">Internal ERP discussion</span></div>';
        echo '<div class="erp-chatter-tabs"><button type="button" class="active" data-chatter-tab="messages">Messages</button><button type="button" data-chatter-tab="activities">Activities</button><button type="button" data-chatter-tab="history">History</button></div>';
        echo '<div class="erp-chatter-compose"><div class="erp-chatter-compose-type"><label><input type="radio" name="erpChatterType" value="message" checked> Message</label><label><input type="radio" name="erpChatterType" value="note"> Internal note</label></div><textarea id="erpChatterMessage" rows="3" maxlength="10000" placeholder="Write an update or internal note..."></textarea><div class="erp-chatter-compose-actions"><span id="erpChatterStatus" aria-live="polite"></span><button type="button" id="erpChatterSend">Post</button></div></div>';
        echo '<div class="erp-chatter-activity-form" id="erpChatterActivityForm" hidden><h4>Schedule an activity</h4><input type="text" id="erpChatterActivitySubject" maxlength="255" placeholder="Activity title"><textarea id="erpChatterActivityDescription" rows="2" placeholder="Description (optional)"></textarea><div class="erp-chatter-activity-fields"><input type="text" id="erpChatterActivityAssignee" maxlength="50" placeholder="Assigned user ID (optional)"><input type="datetime-local" id="erpChatterActivityDue"></div><button type="button" id="erpChatterActivityCreate">Create activity</button></div>';
        echo '<div class="erp-chatter-list" id="erpChatterList"><div class="erp-chatter-loading">Loading Chatter…</div></div>';
        echo '</section>';
        echo '<link rel="stylesheet" href="css/erp-chatter.css?v=1.0.0">';
        echo '<script src="javascripts/erp-chatter.js?v=1.0.0"></script>';
    }
}
?>
