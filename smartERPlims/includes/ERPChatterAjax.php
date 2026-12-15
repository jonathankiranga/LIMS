<?php
$PageSecurity = 0;
$PathPrefix = '../';
include('session.inc');

header('Content-Type: application/json; charset=utf-8');

function erp_chatter_reply($status, $message, $extra = array()) {
    echo json_encode(array_merge(array('status' => $status, 'message' => $message), $extra));
    exit;
}

/*
 * Chatter currently supports Sales Quotations (document type 54).
 * Other transaction types are added by explicitly mapping their existing page
 * security token here; the storage model itself is transaction-generic.
 */
$documentType = isset($_POST['document_type']) ? (int)$_POST['document_type'] : 0;
$entryNo = isset($_POST['entryno']) ? (int)$_POST['entryno'] : 0;
$allowedPage = ($documentType === 54) ? 'SalesQuotation.php' : '';
if ($allowedPage === '') {
    erp_chatter_reply('error', 'Chatter is not enabled for this transaction type.');
}
$pageSecurity = isset($_SESSION['PageSecurityArray'][$allowedPage]) ? $_SESSION['PageSecurityArray'][$allowedPage] : null;
if ($pageSecurity === null || !isset($_SESSION['AllowedPageSecurityTokens']) || !in_array($pageSecurity, $_SESSION['AllowedPageSecurityTokens'])) {
    http_response_code(403);
    erp_chatter_reply('error', 'You do not have permission to access this transaction Chatter.');
}
if ($entryNo <= 0) {
    erp_chatter_reply('error', 'Invalid transaction reference.');
}
if (!isset($_POST['FormID']) || !isset($_SESSION['FormID']) || !hash_equals((string)$_SESSION['FormID'], (string)$_POST['FormID'])) {
    http_response_code(403);
    erp_chatter_reply('error', 'The request could not be verified. Refresh the page and try again.');
}
$userId = isset($_SESSION['UserID']) ? trim((string)$_SESSION['UserID']) : '';
if ($userId === '') {
    http_response_code(401);
    erp_chatter_reply('error', 'Your ERP session has expired. Sign in again.');
}

$check = $db->prepare('SELECT documentno FROM salesheader WHERE entryno = ? AND documenttype = 54 LIMIT 1');
if (!$check) erp_chatter_reply('error', 'Unable to validate the transaction.');
$check->bind_param('i', $entryNo);
$check->execute();
$check->bind_result($documentNo);
$found = $check->fetch();
$check->close();
if (!$found) erp_chatter_reply('error', 'The quotation could not be found.');

$action = isset($_POST['action']) ? trim((string)$_POST['action']) : '';
$safeUser = $db->real_escape_string($userId);

function erp_chatter_log_event($db, $entryNo, $message, $userId) {
    $stmt = $db->prepare("INSERT INTO erp_chatter_messages (document_type, document_entryno, message_type, message, created_by) VALUES (54, ?, 'system', ?, ?)");
    if (!$stmt) return false;
    $stmt->bind_param('iss', $entryNo, $message, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

if ($action === 'list') {
    $messages = array();
    $stmt = $db->prepare('SELECT id, message_type, message, created_by, DATE_FORMAT(created_at, "%Y-%m-%d %H:%i") AS created_at FROM erp_chatter_messages WHERE document_type = 54 AND document_entryno = ? ORDER BY id DESC LIMIT 200');
    if (!$stmt) erp_chatter_reply('error', 'Unable to load Chatter messages.');
    $stmt->bind_param('i', $entryNo);
    $stmt->execute();
    $stmt->bind_result($id, $messageType, $message, $createdBy, $createdAt);
    while ($stmt->fetch()) {
        $messages[] = array('id' => (int)$id, 'message_type' => $messageType, 'message' => $message, 'created_by' => $createdBy, 'created_at' => $createdAt);
    }
    $stmt->close();

    $activities = array();
    $stmt = $db->prepare('SELECT a.id, a.activity_type, a.subject, a.description, a.assigned_to, COALESCE(NULLIF(u.realname, ""), a.assigned_to, "Unassigned") AS assigned_name, DATE_FORMAT(a.due_at, "%Y-%m-%d %H:%i") AS due_at, a.status FROM erp_chatter_activities a LEFT JOIN www_users u ON u.userid = a.assigned_to WHERE a.document_type = 54 AND a.document_entryno = ? ORDER BY (a.status = "open") DESC, a.due_at IS NULL, a.due_at ASC, a.id DESC LIMIT 200');
    if (!$stmt) erp_chatter_reply('error', 'Unable to load Chatter activities.');
    $stmt->bind_param('i', $entryNo);
    $stmt->execute();
    $stmt->bind_result($activityId, $activityType, $subject, $description, $assignedTo, $assignedName, $dueAt, $activityStatus);
    while ($stmt->fetch()) {
        $activities[] = array('id' => (int)$activityId, 'activity_type' => $activityType, 'subject' => $subject, 'description' => $description, 'assigned_to' => $assignedTo, 'assigned_name' => $assignedName, 'due_at' => $dueAt, 'status' => $activityStatus);
    }
    $stmt->close();
    $users = array();
    $userResult = $db->query("SELECT userid, realname FROM www_users WHERE blocked = 0 OR blocked IS NULL ORDER BY realname");
    if ($userResult) {
        while ($userRow = $userResult->fetch_assoc()) {
            $users[] = array('userid' => $userRow['userid'], 'realname' => $userRow['realname']);
        }
        $userResult->free();
    }
    erp_chatter_reply('success', 'Chatter loaded.', array('messages' => $messages, 'activities' => $activities, 'users' => $users));
}

if ($action === 'post_message') {
    $message = isset($_POST['message']) ? trim((string)$_POST['message']) : '';
    $messageType = isset($_POST['message_type']) ? trim((string)$_POST['message_type']) : 'message';
    if ($message === '' || strlen($message) > 40000) erp_chatter_reply('error', 'Message is required and must not exceed 10,000 characters.');
    if (!in_array($messageType, array('message', 'note'), true)) $messageType = 'message';
    $stmt = $db->prepare('INSERT INTO erp_chatter_messages (document_type, document_entryno, message_type, message, created_by) VALUES (54, ?, ?, ?, ?)');
    if (!$stmt) erp_chatter_reply('error', 'Unable to prepare the message.');
    $stmt->bind_param('isss', $entryNo, $messageType, $message, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    erp_chatter_reply($ok ? 'success' : 'error', $ok ? 'Message posted.' : 'Message could not be posted.');
}

if ($action === 'create_activity') {
    $subject = isset($_POST['subject']) ? trim((string)$_POST['subject']) : '';
    $description = isset($_POST['description']) ? trim((string)$_POST['description']) : '';
    $assignedTo = isset($_POST['assigned_to']) ? trim((string)$_POST['assigned_to']) : '';
    $dueRaw = isset($_POST['due_at']) ? trim((string)$_POST['due_at']) : '';
    if ($subject === '' || strlen($subject) > 255) erp_chatter_reply('error', 'Activity title is required (maximum 255 characters).');
    if (strlen($assignedTo) > 50) erp_chatter_reply('error', 'Assigned user ID is too long.');
    if ($assignedTo !== '') {
        $userCheck = $db->prepare('SELECT userid FROM www_users WHERE userid = ? AND (blocked = 0 OR blocked IS NULL) LIMIT 1');
        if (!$userCheck) erp_chatter_reply('error', 'Unable to validate the assigned ERP user.');
        $userCheck->bind_param('s', $assignedTo);
        $userCheck->execute();
        $userCheck->store_result();
        $userExists = ($userCheck->num_rows > 0);
        $userCheck->close();
        if (!$userExists) erp_chatter_reply('error', 'The selected ERP user is not active.');
    }
    $dueAt = null;
    if ($dueRaw !== '') {
        $date = DateTime::createFromFormat('Y-m-d\\TH:i', $dueRaw);
        if (!$date || $date->format('Y-m-d\\TH:i') !== $dueRaw) erp_chatter_reply('error', 'Invalid activity due date.');
        $dueAt = $date->format('Y-m-d H:i:s');
    }
    $assignedValue = ($assignedTo === '') ? null : $assignedTo;
    $db->begin_transaction();
    $stmt = $db->prepare('INSERT INTO erp_chatter_activities (document_type, document_entryno, subject, description, assigned_to, due_at, created_by) VALUES (54, ?, ?, ?, ?, ?, ?)');
    if (!$stmt) {
        $db->rollback();
        erp_chatter_reply('error', 'Unable to prepare the activity.');
    }
    $stmt->bind_param('isssss', $entryNo, $subject, $description, $assignedValue, $dueAt, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    $eventSaved = $ok ? erp_chatter_log_event($db, $entryNo, 'Activity created: ' . $subject, $userId) : false;
    if (!$ok || !$eventSaved) {
        $db->rollback();
        erp_chatter_reply('error', 'Activity could not be created.');
    }
    $db->commit();
    erp_chatter_reply('success', 'Activity created.');
}

if ($action === 'complete_activity') {
    $activityId = isset($_POST['activity_id']) ? (int)$_POST['activity_id'] : 0;
    if ($activityId <= 0) erp_chatter_reply('error', 'Invalid activity reference.');
    $db->begin_transaction();
    $stmt = $db->prepare('UPDATE erp_chatter_activities SET status = "done", completed_by = ?, completed_at = NOW() WHERE id = ? AND document_type = 54 AND document_entryno = ? AND status = "open"');
    if (!$stmt) {
        $db->rollback();
        erp_chatter_reply('error', 'Unable to update the activity.');
    }
    $stmt->bind_param('sii', $userId, $activityId, $entryNo);
    $ok = $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();
    $eventSaved = ($ok && $changed > 0) ? erp_chatter_log_event($db, $entryNo, 'Activity completed (ID ' . $activityId . ').', $userId) : false;
    if (!$ok || $changed <= 0 || !$eventSaved) {
        $db->rollback();
        erp_chatter_reply('error', 'Activity was already completed or could not be found.');
    }
    $db->commit();
    erp_chatter_reply('success', 'Activity marked as done.');
}

erp_chatter_reply('error', 'Unknown Chatter action.');
?>
