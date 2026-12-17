<?php
// Simple JSON API for SmartCRM Kanban (standalone).
$PageSecurity = 0;    // align with SmartERPlims default
$AllowAnyone  = false; // require login/session tokens
$PathPrefix = './';

include($PathPrefix . 'includes/session.inc');

include($PathPrefix . 'includes/session_check.inc');

include($PathPrefix . 'includes/SQL_CommonFunctions.inc');
include($PathPrefix . 'includes/crm_scope.php');

// DB_query() writes an audit-trail row on the same connection after every
// INSERT/UPDATE/DELETE. audittrail has no auto-increment column, so that
// second INSERT resets $db->insert_id to 0 and the real id is lost.
// LAST_INSERT_ID() still reports the last auto-generated value, so read it
// that way immediately after an INSERT.
// (Named crm_* to avoid clashing with the app's dead DB_Last_Insert_ID().)
function crm_opportunity_date_conditions($alias = 'o')
{
    $conditions = array();
    $fromDate = isset($_GET['from_date']) ? trim((string)$_GET['from_date']) : '';
    $toDate = isset($_GET['to_date']) ? trim((string)$_GET['to_date']) : '';

    foreach (array($fromDate, $toDate) as $dateValue) {
        if ($dateValue !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $dateValue);
            if (!$date || $date->format('Y-m-d') !== $dateValue) {
                return array('error' => 'Invalid opportunity date range. Dates must use YYYY-MM-DD format.');
            }
        }
    }
    if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
        return array('error' => 'The opportunity start date cannot be after the end date.');
    }

    if ($fromDate !== '') {
        $conditions[] = $alias . ".created_at >= '" . DB_escape_string($fromDate) . " 00:00:00'";
    }
    if ($toDate !== '') {
        $nextDay = date('Y-m-d', strtotime($toDate . ' +1 day'));
        $conditions[] = $alias . ".created_at < '" . DB_escape_string($nextDay) . " 00:00:00'";
    }
    return $conditions;
}

function crm_last_insert_id($db, $default = null) {
    $res = @$db->query("SELECT LAST_INSERT_ID() AS id");
    if ($res === false) {
        return $default;
    }
    $row = $res->fetch_assoc();
    $id = isset($row['id']) ? (int)$row['id'] : 0;
    return $id > 0 ? $id : $default;
}

/** Add an auditable CRM-originated event to the canonical customer Chatter. */
function crm_chatter_log_event($db, $debtorPkey, $opportunityId, $leadId, $contactId, $eventKey, $eventType, $sourceRecordType, $sourceRecordId, $sourceDocumentNo, $message, $createdBy) {
    $debtorValue = ($debtorPkey === null || $debtorPkey === '') ? null : (int)$debtorPkey;
    $opportunityValue = ($opportunityId === null || (int)$opportunityId <= 0) ? null : (int)$opportunityId;
    $leadValue = ($leadId === null || (int)$leadId <= 0) ? null : (int)$leadId;
    $contactValue = ($contactId === null || (int)$contactId <= 0) ? null : (int)$contactId;
    $stmt = $db->prepare(
        'INSERT INTO crm_chatter_messages
         (debtor_pkey, opportunity_id, lead_id, contact_id, message_type, source_system,
          event_type, source_event_key, source_record_type, source_record_id,
          source_document_no, message, created_by, event_at)
         VALUES (?, ?, ?, ?, "system", "crm", ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    if (!$stmt) {
        log_api_error('CRM Chatter event prepare failed', array('error' => $db->error, 'event_type' => $eventType));
        return false;
    }
    $stmt->bind_param(
        'iiiisssssss',
        $debtorValue,
        $opportunityValue,
        $leadValue,
        $contactValue,
        $eventType,
        $eventKey,
        $sourceRecordType,
        $sourceRecordId,
        $sourceDocumentNo,
        $message,
        $createdBy
    );
    $ok = $stmt->execute();
    $duplicate = (!$ok && $stmt->errno === 1062);
    if (!$ok && !$duplicate) log_api_error('CRM Chatter event insert failed', array('error' => $stmt->error, 'event_type' => $eventType));
    $stmt->close();
    return $ok || $duplicate;
}

$logDir = __DIR__ . '/logs';
$logFile = $logDir . '/api_errors.log';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $logFile);
error_reporting(E_ALL);

function log_api_error($message, array $context = array())
{
    global $logFile;
    $timestamp = date('Y-m-d H:i:s');
    $user = $_SESSION['UserID'] ?? 'unauthenticated';
    
$action = $_POST['action'] ?? $_GET['action'] ?? '';


    $contextText = $context ? json_encode($context) : '';
    error_log(sprintf("[%s] user=%s action=%s %s %s\n", $timestamp, $user, $action ?: '-', $message, $contextText), 3, $logFile);
}

set_exception_handler(function ($ex) {
    log_api_error('Uncaught exception: ' . $ex->getMessage(), array('trace' => $ex->getTraceAsString()));
    http_response_code(200);
    echo json_encode(array('error' => 'Internal server error'));
    exit;
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
        log_api_error('Fatal error: ' . $error['message'], array('file' => $error['file'], 'line' => $error['line']));
    }
});

header('Content-Type: application/json');

$TaskstatusArray = array(
    "0" => 'Not yet begun',
    "1" => 'In progress',
    "2" => 'Almost Done',
    "3" => 'Taking Longer than expected',
    "4" => 'Complete'
);

/**
 * Find contact by company (case-insensitive). If missing, insert minimal row.
 * Returns array(contactId|null, existed:boolean).
 */
function find_or_create_contact($contactName)
{
    global $db;
    if ($contactName === '') {
        return array(null, false);
    }
    $safe = DB_escape_string($contactName);
    $SQL = "SELECT pkey FROM newcontacts WHERE LOWER(Company)=LOWER('$safe') LIMIT 1";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result !== false && DB_num_rows($Result) > 0) {
        $row = DB_fetch_array($Result);
        return array((int)$row['pkey'], true);
    }

    $owner = crm_user_id();
    if ($owner === '') {
        $insertSQL = "INSERT INTO newcontacts (Company) VALUES ('$safe')";
    } else {
        $safeOwner = DB_escape_string($owner);
        $insertSQL = "INSERT INTO newcontacts (Company, owner) VALUES ('$safe', '$safeOwner')";
    }
    $InsertResult = DB_query($insertSQL, $db, '', '', false, false);
    if ($InsertResult === false) {
        log_api_error('quick add contact failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $insertSQL));
        return array(null, false);
    }

        $newId = crm_last_insert_id($db);
        return array($newId ? (int)$newId : null, false);
}

/**
 * Fields an automation rule may use as a condition, per entity type.
 * Keep in sync with CONDITION_FIELDS in Automation.php.
 * Anything not listed here is ignored, so a rule can never probe arbitrary columns.
 */
function crm_condition_fields($entityType) {
    if ($entityType === 'opportunity') {
        return array(
            'pipeline_stage_id'   => 'number',
            'lead_id'             => 'number',
            'probability'         => 'number',
            'expected_value'      => 'number',
            'is_recurring'        => 'number',
            'assigned_to'         => 'text',
            'opportunity_name'    => 'text',
            'competitor'          => 'text',
            'recurring_cycle'     => 'text',
            'expected_close_date' => 'date'
        );
    }
    return array(
        'lead_score'    => 'number',
        'status'        => 'status',
        'source'        => 'text',
        'assigned_to'   => 'text',
        'sector_id'     => 'number',
        'country'       => 'text',
        'city'          => 'text',
        'company_name'  => 'text',
        'contact_name'  => 'text',
        'email'         => 'text',
        'phone'         => 'text',
        'next_followup' => 'date'
    );
}

function crm_condition_compare($actual, $op, $expected) {
    $op = strtolower(trim((string)$op));
    if ($op === '') {
        $op = 'equals';
    }
    $a = ($actual === null) ? '' : trim((string)$actual);
    $e = ($expected === null) ? '' : trim((string)$expected);

    switch ($op) {
        case 'is_empty':     return $a === '';
        case 'not_empty':    return $a !== '';
        case 'equals':       return strcasecmp($a, $e) === 0;
        case 'not_equals':   return strcasecmp($a, $e) !== 0;
        case 'contains':     return $e !== '' && stripos($a, $e) !== false;
        case 'not_contains': return $e !== '' && stripos($a, $e) === false;
        case 'in':
        case 'not_in': {
            $list = array_values(array_filter(array_map('trim', explode(',', $e)), 'strlen'));
            if (!$list) {
                return true;
            }
            $hit = false;
            foreach ($list as $c) {
                if (strcasecmp($a, $c) === 0) {
                    $hit = true;
                    break;
                }
            }
            return $op === 'in' ? $hit : !$hit;
        }
        case 'gt': case 'gte': case 'lt': case 'lte': {
            if ($a === '' || $e === '') {
                return false;
            }
            if (is_numeric($a) && is_numeric($e)) {
                $av = $a + 0;
                $ev = $e + 0;
            } else {
                $av = strtotime($a);
                $ev = strtotime($e);
                if ($av === false || $ev === false) {
                    return false;
                }
            }
            if ($op === 'gt')  { return $av > $ev; }
            if ($op === 'gte') { return $av >= $ev; }
            if ($op === 'lt')  { return $av < $ev; }
            return $av <= $ev;
        }
    }

    // Unknown operator: do not silently block the rule.
    return true;
}

/**
 * Empty/absent conditions mean "always run", which keeps every rule saved before
 * this feature working exactly as it did.
 */
function crm_rule_conditions_match($entity, $conditions, $entityType) {
    if (empty($conditions)) {
        return true;
    }
    if (is_object($conditions)) {
        $conditions = (array)$conditions;
    }

    $conds = array();
    if (isset($conditions['conditions']) && is_array($conditions['conditions'])) {
        $conds = $conditions['conditions'];
    } elseif (isset($conditions[0])) {
        $conds = $conditions;
    }
    if (!$conds) {
        return true;
    }

    $allowed  = crm_condition_fields($entityType);
    $anyMode  = isset($conditions['match']) && strtolower((string)$conditions['match']) === 'any';

    foreach ($conds as $c) {
        if (!is_array($c)) {
            continue;
        }
        $field = trim((string)($c['field'] ?? ''));
        if ($field === '' || !isset($allowed[$field]) || !array_key_exists($field, $entity)) {
            continue;
        }
        $hit = crm_condition_compare($entity[$field], $c['op'] ?? 'equals', $c['value'] ?? '');
        if ($anyMode) {
            if ($hit) {
                return true;
            }
        } elseif (!$hit) {
            return false;
        }
    }

    return !$anyMode;
}

function triggerAutomation($db, $triggerType, $entityType, $entityId) {
    $rules = array();
    $SQL = "SELECT * FROM crm_automation_rules WHERE is_active=1 AND trigger_type='" . DB_escape_string($triggerType) . "'";
    $Result = DB_query($SQL, $db, '', '', false, false);
    while ($row = DB_fetch_array($Result)) {
        $row['trigger_conditions'] = json_decode($row['trigger_conditions'], true);
        $row['actions'] = json_decode($row['actions'], true);
        $rules[] = $row;
    }
    
    if (empty($rules)) return;
    
    $entity = null;
    $table = $entityType === 'lead' ? 'crm_leads' : 'crm_opportunities';
    $SQL = "SELECT * FROM $table WHERE id=" . (int)$entityId . " LIMIT 1";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($row = DB_fetch_array($Result)) {
        $entity = $row;
    }
    
    if (!$entity) return;
    
    foreach ($rules as $rule) {
        if (!crm_rule_conditions_match($entity, $rule['trigger_conditions'], $entityType)) {
            DB_query("INSERT INTO crm_automation_log (rule_id, trigger_type, entity_type, entity_id, execution_result, executed_at)
                    VALUES (" . (int)$rule['id'] . ", '" . DB_escape_string($triggerType) . "', '$entityType', " . (int)$entityId . ", 'skipped:conditions', NOW())", $db);
            continue;
        }
        executeActions($db, $rule, $entity, $entityType);
        
        DB_query("INSERT INTO crm_automation_log (rule_id, trigger_type, entity_type, entity_id, execution_result, executed_at)
                VALUES (" . $rule['id'] . ", '" . DB_escape_string($triggerType) . "', '$entityType', " . (int)$entityId . ", 'success', NOW())", $db);
    }
}

function executeActions($db, $rule, $entity, $entityType) {
    $actions = $rule['actions'] ?? array();
    
    foreach ($actions as $act) {
        $type = $act['type'] ?? '';
        
        switch ($type) {
            case 'update_field':
                $table = $entityType === 'lead' ? 'crm_leads' : 'crm_opportunities';
                $allowed = $entityType === 'lead'
                    ? array('assigned_to', 'status', 'source', 'lead_score', 'notes')
                    : array('assigned_to', 'pipeline_stage_id', 'probability', 'expected_value', 'next_step', 'description');
                $field = $act['field'] ?? '';
                $value = $act['value'] ?? '';
                if ($field && in_array($field, $allowed, true) && $entity['id']) {
                    $SQL = "UPDATE $table SET $field='" . $db->real_escape_string($value) . "' WHERE id=" . (int)$entity['id'];
                    DB_query($SQL, $db, '', '', false, false);
                }
                break;
                
            case 'create_task':
                $title = $act['title'] ?? 'Follow-up Required';
                $dueDays = $act['due_days'] ?? 1;
                $details = $act['details'] ?? '';
                $assignedTo = $entity['assigned_to'] ?? 'admin';
                $SQL = "INSERT INTO tasks (Taskname, Status, Priority, TaskOwner, datedue, taskdetails, datecreated)
                        VALUES ('" . $db->real_escape_string($title) . "', '0', '1', '$assignedTo', DATE_ADD(CURDATE(), INTERVAL $dueDays DAY), 
                        '" . $db->real_escape_string($details) . "', NOW())";
                DB_query($SQL, $db, '', '', false, false);
                break;
                
            case 'send_email':
                $to = $act['to'] ?? $entity['email'] ?? '';
                $subject = $act['subject'] ?? 'Notification';
                $body = $act['body'] ?? 'Notification from SmartCRM';
                $from = $act['from'] ?? 'noreply@smartcrm.com';
                
                if ($to) {
                    $subject = str_replace(['{{name}}', '{{company}}'], [$entity['contact_name'] ?? '', $entity['company_name'] ?? ''], $subject);
                    $body = str_replace(['{{name}}', '{{company}}'], [$entity['contact_name'] ?? '', $entity['company_name'] ?? ''], $body);
                    
                    $smtpConfigFile = __DIR__ . '/smtp_config.php';
                    if (file_exists($smtpConfigFile)) {
                        include($smtpConfigFile);
                        sendSMTPEmail($to, $subject, $body, $from, 'SmartCRM');
                    } else {
                        $headers = "From: $from\r\nContent-Type: text/html; charset=UTF-8\r\n";
                        @mail($to, $subject, $body, $headers);
                    }
                }
                break;
                
            case 'schedule_meeting':
                $title = $act['title'] ?? 'Meeting with {{company}}';
                $description = $act['description'] ?? 'Meeting scheduled from SmartCRM automation';
                $location = $act['location'] ?? '';
                $startDate = $act['start_date'] ?? '';
                $startTime = $act['start_time'] ?? '09:00';
                $duration = $act['duration'] ?? 60;
                
                if ($startDate) {
                    $title = str_replace(['{{name}}', '{{company}}'], [$entity['contact_name'] ?? '', $entity['company_name'] ?? ''], $title);
                    $description = str_replace(['{{name}}', '{{company}}'], [$entity['contact_name'] ?? '', $entity['company_name'] ?? ''], $description);
                    $location = str_replace(['{{name}}', '{{company}}'], [$entity['contact_name'] ?? '', $entity['company_name'] ?? ''], $location);
                    
                    $start = $startDate . ' ' . $startTime;
                    $end = date('Y-m-d H:i:s', strtotime("+{$duration} minutes", strtotime($start)));
                    $to = $entity['email'] ?? $act['to'] ?? '';
                    
                    $smtpConfigFile = __DIR__ . '/smtp_config.php';
                    if ($to && file_exists($smtpConfigFile)) {
                        include($smtpConfigFile);
                        sendICSInvite($to, $title, $description, $start, $end, $location);
                    }
                }
                break;
        }
    }
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (in_array($action, array('importLeads', 'previewLeadImport', 'confirmLeadImport', 'cancelLeadImport'), true)) {
    require_once __DIR__ . '/includes/lead_import.php';
    crm_handle_lead_import($action);
    exit;
}



/* SmartCRM configuration and archive management */
if ($action === 'manageSectors') {
    $mode = isset($_POST['mode']) ? trim($_POST['mode']) : 'list';
    if ($mode === 'list') {
        $result = DB_query("SELECT id, sector_name, sector_key, is_active FROM crm_sectors ORDER BY sector_name", $db, '', '', false, false);
        if ($result === false) {
            http_response_code(500);
            echo json_encode(array('error' => 'Unable to load Sector setup'));
            exit;
        }
        $rows = array();
        while ($row = DB_fetch_array($result)) {
            $row['id'] = (int)$row['id'];
            $row['is_active'] = (int)$row['is_active'];
            $rows[] = $row;
        }
        echo json_encode(array('data' => $rows));
        exit;
    }
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = trim((string)($_POST['sector_name'] ?? ''));
    $key = strtoupper(trim((string)($_POST['sector_key'] ?? '')));
    if ($mode === 'save') {
        if ($name === '' || strlen($name) > 150) {
            http_response_code(400);
            echo json_encode(array('error' => 'Enter a Sector description (maximum 150 characters).'));
            exit;
        }
        if ($key === '' || strlen($key) > 150 || !preg_match('/^[A-Z0-9_-]+$/', $key)) {
            http_response_code(400);
            echo json_encode(array('error' => 'Enter a Sector tag using only letters, numbers, hyphens or underscores (maximum 150 characters).'));
            exit;
        }
        $safeName = DB_escape_string($name);
        $safeKey = DB_escape_string($key);
        $duplicate = DB_query("SELECT id FROM crm_sectors WHERE sector_key='$safeKey' AND id<>" . $id . " LIMIT 1", $db, '', '', false, false);
        if ($duplicate === false || DB_num_rows($duplicate) > 0) {
            http_response_code(409);
            echo json_encode(array('error' => 'That Sector tag is already in use. Choose a unique tag.'));
            exit;
        }
        if ($id > 0) {
            $sql = "UPDATE crm_sectors SET sector_name='$safeName', sector_key='$safeKey' WHERE id=$id";
        } else {
            $sql = "INSERT INTO crm_sectors (sector_name, sector_key, created_by) VALUES ('$safeName', '$safeKey', '" . DB_escape_string(crm_user_id()) . "')";
        }
        if (DB_query($sql, $db, '', '', false, false) === false) {
            http_response_code(500);
            echo json_encode(array('error' => 'Unable to save Sector.'));
            exit;
        }
        echo json_encode(array('ok' => true));
        exit;
    }
    if ($mode === 'toggle' && $id > 0) {
        $active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 0;
        if ($active === 0) {
            $used = DB_query("SELECT COUNT(*) AS total FROM crm_leads WHERE sector_id=$id", $db, '', '', false, false);
            $usedRow = $used ? DB_fetch_array($used) : array('total' => 0);
            if ((int)$usedRow['total'] > 0) {
                // Deactivation is safe: historical Leads retain their Sector label through the inactive lookup.
            }
        }
        if (DB_query("UPDATE crm_sectors SET is_active=" . ($active ? 1 : 0) . " WHERE id=$id", $db, '', '', false, false) === false) {
            http_response_code(500);
            echo json_encode(array('error' => 'Unable to update Sector status.'));
            exit;
        }
        echo json_encode(array('ok' => true));
        exit;
    }
    http_response_code(400);
    echo json_encode(array('error' => 'Invalid Sector operation.'));
    exit;
}

if ($action === 'listArchivedOpportunities') {
    $conditions = array('o.is_archived=1', crm_scope_owner_clause('o.created_by'));
    $search = trim((string)($_GET['search'] ?? ''));
    if ($search !== '') {
        $safe = DB_escape_string($search);
        $conditions[] = "(o.opportunity_name LIKE '%$safe%' OR o.description LIKE '%$safe%')";
    }
    $sql = "SELECT o.id, o.opportunity_name, o.expected_value, o.archived_at, o.archived_by, o.created_by, s.stage_name
            FROM crm_opportunities o LEFT JOIN crm_pipeline_stages s ON s.id=o.pipeline_stage_id"
            . crm_scope_where($conditions) . " ORDER BY o.archived_at DESC";
    $result = DB_query($sql, $db, '', '', false, false);
    if ($result === false) {
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to load archived opportunities.'));
        exit;
    }
    $rows = array();
    while ($row = DB_fetch_array($result)) { $rows[] = $row; }
    echo json_encode(array('data' => $rows));
    exit;
}

if ($action === 'restoreOpportunity') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(array('error' => 'Invalid opportunity.'));
        exit;
    }
    $sql = "UPDATE crm_opportunities SET is_archived=0, archived_at=NULL, archived_by=NULL, updated_at=NOW()
            WHERE id=$id AND is_archived=1"
            . (crm_scope_owner_clause('created_by') !== '' ? " AND " . crm_scope_owner_clause('created_by') : '');
    if (DB_query($sql, $db, '', '', false, false) === false) {
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to restore opportunity.'));
        exit;
    }
    echo json_encode(array('ok' => true));
    exit;
}


 
if ($action === 'downloadLeadImportTemplate') {
    $vendorAutoload = __DIR__ . '/vendor/autoload.php';
    if (!file_exists($vendorAutoload)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Spreadsheet library is not installed.';
        exit;
    }

    require_once $vendorAutoload;

    if (!class_exists('PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Spreadsheet library is unavailable.';
        exit;
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Lead Import');

    $headers = array(
        'company_name', 'contact_name', 'email', 'phone',
        'website', 'location', 'city', 'country', 'sector', 'assigned_to', 'created_user', 'source', 'status', 'lead_score',
        'notes', 'pin_vat', 'next_followup'
    );

    foreach ($headers as $columnIndex => $header) {
        $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1);
        $sheet->setCellValue($column . '1', $header);
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }

    // Populate validation lists from the current active CRM setup.
    $lookupSheet = $spreadsheet->createSheet();
    $lookupSheet->setTitle('Lookup Lists');
    $lookupSheet->setCellValue('A1', 'Active Sectors');
    $lookupSheet->setCellValue('B1', 'Active CRM Users - Assigned To');
    $lookupSheet->setCellValue('C1', 'Active CRM Users - Created User');

    $sectorResult = DB_query("SELECT sector_name FROM crm_sectors WHERE is_active = 1 ORDER BY sector_name ASC", $db, '', '', false, false);
    if ($sectorResult === false) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Unable to load active CRM Sectors for the Excel template.';
        exit;
    }
    $sectorRow = 2;
    while ($sector = DB_fetch_array($sectorResult)) {
        $lookupSheet->setCellValueExplicit('A' . $sectorRow, (string)$sector['sector_name'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sectorRow++;
    }

    $userResult = DB_query("SELECT userid, realname FROM www_users WHERE blocked = 0 ORDER BY realname ASC, userid ASC", $db, '', '', false, false);
    if ($userResult === false) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Unable to load active CRM users for the Excel template.';
        exit;
    }
    $userRow = 2;
    while ($user = DB_fetch_array($userResult)) {
        $userId = trim((string)$user['userid']);
        $userName = trim((string)$user['realname']);
        $label = ($userName !== '' ? $userName : $userId) . ' (' . $userId . ')';
        $lookupSheet->setCellValueExplicit('B' . $userRow, $label, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $lookupSheet->setCellValueExplicit('C' . $userRow, $label, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $userRow++;
    }

    // Named ranges permit Excel validation lists to use values on a hidden worksheet.
    // Created_User uses the same active-user lookup list, but has its own named range.
    if ($userRow > 2) {
        $spreadsheet->addDefinedName(new \PhpOffice\PhpSpreadsheet\NamedRange('CreatedUserOptions', $lookupSheet, '$C$2:$C$' . ($userRow - 1)));
        $createdUserValidation = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
        $createdUserValidation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $createdUserValidation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $createdUserValidation->setAllowBlank(true);
        $createdUserValidation->setShowInputMessage(true);
        $createdUserValidation->setPromptTitle('Select the Original Creator');
        $createdUserValidation->setPrompt('Choose the CRM user who originally created this lead. Leave blank to use the importing user.');
        $createdUserValidation->setShowErrorMessage(true);
        $createdUserValidation->setErrorTitle('Invalid CRM User');
        $createdUserValidation->setError('Select an active CRM user from the drop-down list.');
        $createdUserValidation->setFormula1('=CreatedUserOptions');
        for ($row = 2; $row <= 5001; $row++) {
            $sheet->getCell('K' . $row)->setDataValidation(clone $createdUserValidation);
        }
    }

    if ($sectorRow > 2) {
        $spreadsheet->addDefinedName(new \PhpOffice\PhpSpreadsheet\NamedRange('SectorOptions', $lookupSheet, '$A$2:$A$' . ($sectorRow - 1)));
        $validation = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
        $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setPromptTitle('Select a CRM Sector');
        $validation->setPrompt('Choose a Sector configured in CRM Setup.');
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('Invalid Sector');
        $validation->setError('Select a Sector from the drop-down list.');
        $validation->setFormula1('=SectorOptions');
        for ($row = 2; $row <= 5001; $row++) {
            $sheet->getCell('I' . $row)->setDataValidation(clone $validation);
        }
    }
    if ($userRow > 2) {
        $spreadsheet->addDefinedName(new \PhpOffice\PhpSpreadsheet\NamedRange('AssignedUserOptions', $lookupSheet, '$B$2:$B$' . ($userRow - 1)));
        $validation = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
        $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setPromptTitle('Assign to a CRM User');
        $validation->setPrompt('Choose an active CRM user. Leave blank to keep the lead unassigned.');
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('Invalid CRM User');
        $validation->setError('Select an active CRM user from the drop-down list.');
        $validation->setFormula1('=AssignedUserOptions');
        for ($row = 2; $row <= 5001; $row++) {
            $sheet->getCell('J' . $row)->setDataValidation(clone $validation);
        }
    }

    $sheet->getStyle('A1:Q1')->getFont()->setBold(true);
    $sheet->freezePane('A2');
    $lookupSheet->getColumnDimension('A')->setAutoSize(true);
    $lookupSheet->getColumnDimension('B')->setAutoSize(true);
    $lookupSheet->getColumnDimension('C')->setAutoSize(true);
    $lookupSheet->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);

    header_remove('Content-Type');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="leads_import_template.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    $spreadsheet->disconnectWorksheets();
    exit;
}


/**
 * Send ICS calendar invite manually via API
 * POST { action: 'send_ics_invite', to, subject, description, start, end, location?, from?, fromName? }
 */
if ($action === 'send_ics_invite') {
    $to = $_POST['to'] ?? $_GET['to'] ?? '';
    $subject = $_POST['subject'] ?? $_GET['subject'] ?? '';
    $description = $_POST['description'] ?? $_GET['description'] ?? '';
    $start = $_POST['start'] ?? $_GET['start'] ?? '';
    $end = $_POST['end'] ?? $_GET['end'] ?? '';
    $location = $_POST['location'] ?? $_GET['location'] ?? '';
    $from = $_POST['from'] ?? $_GET['from'] ?? '';
    $fromName = $_POST['fromName'] ?? $_GET['fromName'] ?? '';

    if (empty($to) || empty($subject) || empty($start) || empty($end)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing required parameters: to, subject, start, end']);
        exit;
    }

    $smtpConfigFile = __DIR__ . '/smtp_config.php';
    if (file_exists($smtpConfigFile)) {
        include($smtpConfigFile);
        $result = sendICSInvite($to, $subject, $description, $start, $end, $location, $from, $fromName);
    } else {
        $result = ['success' => false, 'error' => 'SMTP config not found'];
    }

    http_response_code($result['success'] ? 200 : 500);
    echo json_encode($result);
    exit;
}

/**
 * Send email with optional ICS attachment
 * POST { action: 'send_email_with_ics', to, subject, body, start?, end?, location?, from?, fromName? }
 */
if ($action === 'send_email_with_ics') {
    $to = $_POST['to'] ?? $_GET['to'] ?? '';
    $subject = $_POST['subject'] ?? $_GET['subject'] ?? '';
    $body = $_POST['body'] ?? $_GET['body'] ?? '';
    $start = $_POST['start'] ?? $_GET['start'] ?? '';
    $end = $_POST['end'] ?? $_GET['end'] ?? '';
    $location = $_POST['location'] ?? $_GET['location'] ?? '';
    $from = $_POST['from'] ?? $_GET['from'] ?? '';
    $fromName = $_POST['fromName'] ?? $_GET['fromName'] ?? '';

    if (empty($to) || empty($subject) || empty($body)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing required parameters: to, subject, body']);
        exit;
    }

    $smtpConfigFile = __DIR__ . '/smtp_config.php';
    if (file_exists($smtpConfigFile)) {
        include($smtpConfigFile);
        
        if (!empty($start) && !empty($end)) {
            // Send with ICS attachment
            $icsContent = generateICS($subject, $body, $start, $end, $location, '', $from, $fromName);
            
            $mailerPath = __DIR__ . '/Mailer/class.phpmailer.php';
            if (file_exists($mailerPath)) {
                require_once $mailerPath;
                require_once __DIR__ . '/Mailer/class.smtp.php';
                
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host = $smtp_config['host'];
                    $mail->Port = $smtp_config['port'];
                    $mail->SMTPAuth = true;
                    $mail->Username = $smtp_config['username'];
                    $mail->Password = $smtp_config['password'];
                    $secure = strtolower($smtp_config['secure']);
                    if ($secure === 'ssl') $mail->SMTPSecure = 'ssl';
                    elseif ($secure === 'tls') $mail->SMTPSecure = 'tls';
                    
                    $mail->setFrom($from ?: $smtp_config['from_email'], $fromName ?: $smtp_config['from_name']);
                    $mail->addAddress($to);
                    $mail->isHTML(true);
                    $mail->Subject = $subject;
                    $mail->Body = $body;
                    $mail->AltBody = strip_tags($body);
                    $mail->addStringAttachment($icsContent, 'invite.ics', 'base64', 'text/calendar; method=REQUEST; charset=UTF-8');
                    $mail->send();
                    $result = ['success' => true, 'error' => null];
                } catch (Exception $e) {
                    $result = ['success' => false, 'error' => $e->getMessage() . ' | PHPMailer: ' . $mail->ErrorInfo];
                }
            } else {
                $result = ['success' => false, 'error' => 'PHPMailer not found'];
            }
        } else {
            // Regular email
            $result = sendSMTPEmail($to, $subject, $body, $from, $fromName);
        }
    } else {
        $result = ['success' => false, 'error' => 'SMTP config not found'];
    }

    http_response_code($result['success'] ? 200 : 500);
    echo json_encode($result);
    exit;
}

/**
 * Test SMTP connection
 */
if ($action === 'test_smtp') {
    $smtpConfigFile = __DIR__ . '/smtp_config.php';
    if (file_exists($smtpConfigFile)) {
        include($smtpConfigFile);
        $result = testSMTPConnection();
    } else {
        $result = ['success' => false, 'message' => 'SMTP config not found'];
    }
    echo json_encode($result);
    exit;
}

function get_contact_by_id($id)
{
    global $db;
    $id = (int)$id;
    if ($id <= 0) return null;
    $SQL = "SELECT pkey, Company FROM newcontacts WHERE pkey=" . $id . " LIMIT 1";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result !== false && DB_num_rows($Result) > 0) {
        return DB_fetch_array($Result);
    }
    return null;
}

$scopeRaw  = crm_scope_raw();
$reportStalled = (strpos($scopeRaw, 'stalled') !== false);
$reportDue = (strpos($scopeRaw, 'due') !== false && !$reportStalled);
$stageDays = isset($_POST['stageDays']) ? (int)$_POST['stageDays'] : (isset($_GET['stageDays']) ? (int)$_GET['stageDays'] : 3);
$stageDays = $stageDays < 1 ? 1 : $stageDays;
$dueDays = isset($_POST['dueDays']) ? (int)$_POST['dueDays'] : (isset($_GET['dueDays']) ? (int)$_GET['dueDays'] : 7);
$dueDays = $dueDays < 1 ? 1 : $dueDays;

if ($action === 'searchDebtors') {
    $query = trim((string)($_GET['query'] ?? $_POST['query'] ?? ''));
    if (strlen($query) < 2) {
        echo json_encode(array('data' => array()));
        exit;
    }
    $safeQuery = DB_escape_string($query);
    $SQL = "SELECT pkey, itemcode, customer, company, inactive
            FROM debtors
            WHERE itemcode LIKE '%$safeQuery%'
               OR customer LIKE '%$safeQuery%'
               OR company LIKE '%$safeQuery%'
            ORDER BY CASE WHEN itemcode = '$safeQuery' THEN 0 ELSE 1 END, customer ASC
            LIMIT 20";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('searchDebtors query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db)));
        http_response_code(200);
        echo json_encode(array('error' => 'Unable to search ERP customer accounts'));
        exit;
    }
    $debtors = array();
    while ($row = DB_fetch_array($Result)) {
        $debtors[] = array(
            'pkey' => (string)$row['pkey'],
            'itemcode' => trim((string)$row['itemcode']),
            'customer' => trim((string)$row['customer']),
            'company' => trim((string)$row['company']),
            'inactive' => (int)$row['inactive']
        );
    }
    echo json_encode(array('data' => $debtors));
    exit;
}

if ($action === 'listContacts') {
    $customers = array();
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $pageSize = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 25;
    $allowedPageSizes = array(10, 25, 50, 100);
    if (!in_array($pageSize, $allowedPageSizes, true)) {
        $pageSize = 25;
    }
    $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
    $category = isset($_GET['category']) ? trim((string)$_GET['category']) : '';

    $opportunityScope = crm_scope_owner_clause('o.created_by');
    $opportunityScopeSql = $opportunityScope !== '' ? ' AND ' . $opportunityScope : '';
    $activityScope = crm_scope_owner_clause('c.created_by');
    $activityScopeSql = $activityScope !== '' ? ' AND ' . $activityScope : '';
    $quotationScope = crm_scope_owner_or_assignee_clause('qr.requested_by', 'qr.assigned_to');
    $quotationScopeSql = $quotationScope !== '' ? ' AND ' . $quotationScope : '';

    // Customers is the Accounting debtor master list. Do not restrict debtor rows
    // by optional CRM profile ownership; profiles may not exist for every debtor.
    $customerConditions = array();
    if ($search !== '') {
        $safeSearch = DB_escape_string($search);
        $customerConditions[] = "(d.customer LIKE '%" . $safeSearch . "%'
            OR d.itemcode LIKE '%" . $safeSearch . "%'
            OR d.phone LIKE '%" . $safeSearch . "%'
            OR d.email LIKE '%" . $safeSearch . "%'
            OR d.city LIKE '%" . $safeSearch . "%'
            OR d.country LIKE '%" . $safeSearch . "%')";
    }
    if ($category === 'New Client' || $category === 'Existing Client') {
        $customerConditions[] = "cp.client_category='" . DB_escape_string($category) . "'";
    } elseif ($category === '__unclassified__') {
        $customerConditions[] = "(cp.client_category IS NULL OR cp.client_category='')";
    }

    $whereSql = crm_scope_where($customerConditions);
    $countSQL = "SELECT COUNT(*) AS total
                   FROM debtors d
                   LEFT JOIN crm_customer_profiles cp ON cp.debtor_pkey=d.pkey"
        . $whereSql;
    $countResult = DB_query($countSQL, $db, '', '', false, false);
    if ($countResult === false) {
        log_api_error('listContacts count query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $countSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to count customers.'));
        exit;
    }
    $countRow = DB_fetch_array($countResult);
    $total = $countRow ? (int)$countRow['total'] : 0;
    $totalPages = max(1, (int)ceil($total / $pageSize));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $pageSize;

    $SQL = "SELECT d.pkey AS debtor_pkey, d.itemcode AS debtor_itemcode, d.customer AS Company,
                   d.phone, d.email, d.city, d.country, d.curr_cod, d.customerposting, d.inactive,
                   cp.owner, cp.client_category,
                   (SELECT MIN(n.pkey) FROM newcontacts n WHERE n.debtor_pkey=d.pkey) AS contact_id,
                   (SELECT COUNT(*) FROM crm_opportunities o INNER JOIN newcontacts n ON n.pkey=o.contact_id
                     WHERE n.debtor_pkey=d.pkey AND o.is_archived=0" . $opportunityScopeSql . ") AS opportunity_count,
                   (SELECT COUNT(*) FROM crm_communications c INNER JOIN newcontacts n ON n.pkey=c.contact_id
                     WHERE n.debtor_pkey=d.pkey" . $activityScopeSql . ") AS activity_count,
                   (SELECT COUNT(*) FROM crm_quotation_requests qr INNER JOIN newcontacts n ON n.pkey=qr.contact_id
                     WHERE n.debtor_pkey=d.pkey" . $quotationScopeSql . ") AS quotation_request_count,
                   (SELECT COUNT(*) FROM crm_quotation_requests qr INNER JOIN newcontacts n ON n.pkey=qr.contact_id
                     WHERE n.debtor_pkey=d.pkey AND qr.erp_quote_entryno IS NOT NULL" . $quotationScopeSql . ") AS erp_quotation_count
              FROM debtors d
              LEFT JOIN crm_customer_profiles cp ON cp.debtor_pkey=d.pkey"
        . $whereSql
        . " ORDER BY d.customer ASC, d.itemcode ASC, d.pkey ASC
            LIMIT " . (int)$pageSize . " OFFSET " . (int)$offset;
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('listContacts debtor query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to list customers. Apply the CRM customer profile migration first.'));
        exit;
    }
    while ($row = DB_fetch_array($Result)) {
        $customers[] = array(
            'id' => (int)$row['debtor_pkey'], 'debtor_pkey' => (int)$row['debtor_pkey'],
            'contact_id' => $row['contact_id'] !== null ? (int)$row['contact_id'] : null,
            'debtor_itemcode' => $row['debtor_itemcode'], 'name' => $row['Company'],
            'phone' => $row['phone'], 'email' => $row['email'], 'city' => $row['city'],
            'country' => $row['country'], 'currency' => $row['curr_cod'],
            'posting_group' => $row['customerposting'], 'inactive' => $row['inactive'],
            'owner' => $row['owner'], 'client_category' => $row['client_category'],
            'opportunity_count' => (int)$row['opportunity_count'],
            'activity_count' => (int)$row['activity_count'],
            'quotation_request_count' => (int)$row['quotation_request_count'],
            'erp_quotation_count' => (int)$row['erp_quotation_count']
        );
    }
    echo json_encode(array('data' => $customers, 'pagination' => array(
        'page' => $page, 'per_page' => $pageSize, 'total' => $total, 'total_pages' => $totalPages
    )));
    exit;
}

if ($action === 'listUsers') {
    $users = array();
    $SQL = "SELECT userid, realname FROM www_users WHERE blocked = 0 ORDER BY realname ASC";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('listUsers query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error while listing users'));
        exit;
    }
    while ($row = DB_fetch_array($Result)) {
        $users[] = array('id' => $row['userid'], 'name' => $row['realname']);
    }
    echo json_encode(array('data' => $users));
    exit;
}

if ($action === 'assignCommunicationLog') {
    $communicationId = isset($_POST['communication_id']) ? (int)$_POST['communication_id'] : 0;
    $assignedUserId = isset($_POST['user_id']) ? trim((string)$_POST['user_id']) : '';
    $assignedBy = isset($_SESSION['UserID']) ? trim((string)$_SESSION['UserID']) : '';

    if ($communicationId <= 0 || $assignedUserId === '' || $assignedBy === '') {
        http_response_code(400);
        echo json_encode(array('error' => 'A communication, user and authenticated assigning account are required'));
        exit;
    }

    $safeUserId = DB_escape_string($assignedUserId);
    $userSQL = "SELECT userid FROM www_users WHERE userid='" . $safeUserId . "' AND blocked=0 LIMIT 1";
    $userResult = DB_query($userSQL, $db, '', '', false, false);
    if ($userResult === false || DB_num_rows($userResult) === 0) {
        http_response_code(400);
        echo json_encode(array('error' => 'The selected user is not an active account'));
        exit;
    }

    if (!$db->begin_transaction()) {
        echo json_encode(array('error' => 'Unable to start assignment transaction'));
        exit;
    }

    $lockSQL = "SELECT id, created_by FROM crm_communications WHERE id=" . $communicationId . " FOR UPDATE";
    $lockResult = DB_query($lockSQL, $db, '', '', false, false);
    if ($lockResult === false || DB_num_rows($lockResult) === 0) {
        $db->rollback();
        http_response_code(404);
        echo json_encode(array('error' => 'Communication log not found'));
        exit;
    }
    $lockedLog = DB_fetch_array($lockResult);
    if (isset($lockedLog['created_by']) && trim((string)$lockedLog['created_by']) !== '') {
        $db->rollback();
        http_response_code(409);
        echo json_encode(array('error' => 'This log has already been assigned and is read-only'));
        exit;
    }

    $SQL = "UPDATE crm_communications SET created_by='" . $safeUserId . "'
            WHERE id=" . $communicationId . "
              AND (created_by IS NULL OR TRIM(created_by)='')";
    if (DB_query($SQL, $db, '', '', false, false) === false) {
        $db->rollback();
        echo json_encode(array('error' => 'Unable to assign communication log'));
        exit;
    }

    if (!$db->commit()) {
        $db->rollback();
        echo json_encode(array('error' => 'Unable to commit the assignment'));
        exit;
    }

    echo json_encode(array('ok' => true, 'communication_id' => $communicationId, 'user_id' => $assignedUserId));
    exit;
}

if ($action === 'getContact') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        echo json_encode(array('error' => 'Missing contact id'));
        exit;
    }

    $SQL = "SELECT * FROM newcontacts"
        . crm_scope_where(array('pkey=' . $id, crm_scope_owner_clause('owner')))
        . " LIMIT 1";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false || DB_num_rows($Result) === 0) {
        echo json_encode(array('error' => 'Contact not found'));
        exit;
    }

    $row = DB_fetch_array($Result);
    echo json_encode(array('data' => $row));
    exit;
}

if ($action === 'saveCustomerCategory') {
    $debtorPkey = isset($_POST['debtor_pkey']) ? (int)$_POST['debtor_pkey'] : 0;
    $category = isset($_POST['client_category']) ? trim((string)$_POST['client_category']) : '';
    if ($debtorPkey <= 0 || !in_array($category, array('New Client', 'Existing Client'), true)) {
        http_response_code(400);
        echo json_encode(array('error' => 'A valid debtor and customer category are required'));
        exit;
    }
    $check = DB_query("SELECT pkey FROM debtors WHERE pkey=" . $debtorPkey . " LIMIT 1", $db, '', '', false, false);
    if ($check === false || DB_num_rows($check) === 0) {
        http_response_code(404);
        echo json_encode(array('error' => 'Accounting customer not found'));
        exit;
    }
    $owner = DB_escape_string(crm_user_id());
    $safeCategory = DB_escape_string($category);
    $ownerSql = $owner !== '' ? "'" . $owner . "'" : "NULL";
    $SQL = "INSERT INTO crm_customer_profiles (debtor_pkey, owner, client_category, created_at, updated_at)
            VALUES (" . $debtorPkey . ", " . $ownerSql . ", '" . $safeCategory . "', NOW(), NOW())
            ON DUPLICATE KEY UPDATE client_category=VALUES(client_category), updated_at=NOW()";
    if (DB_query($SQL, $db, '', '', false, false) === false) {
        log_api_error('saveCustomerCategory failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to save customer category'));
        exit;
    }
    echo json_encode(array('ok' => true, 'debtor_pkey' => $debtorPkey, 'client_category' => $category));
    exit;
}

if ($action === 'saveContact') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $company = trim($_POST['company'] ?? $_POST['company_name'] ?? '');

    if ($id > 0) {
        $existsSQL = "SELECT pkey FROM newcontacts WHERE pkey=" . $id
            . crm_scope_where(array(crm_scope_owner_clause('owner')))
            . ' LIMIT 1';
        $ExistsResult = DB_query($existsSQL, $db, '', '', false, false);
        if ($ExistsResult === false || DB_num_rows($ExistsResult) === 0) {
            echo json_encode(array('error' => 'Contact not found'));
            exit;
        }
    } elseif ($company === '') {
        echo json_encode(array('error' => 'Contact name is required'));
        exit;
    }

    $updates = array();
    if (isset($_POST['company'])) {
        $updates[] = "Company='" . DB_escape_string($company) . "'";
    }
    if (isset($_POST['client_category'])) {
        $category = trim((string)$_POST['client_category']);
        if (!in_array($category, array('New Client', 'Existing Client'), true)) {
            http_response_code(400);
            echo json_encode(array('error' => 'Invalid client category'));
            exit;
        }
        $updates[] = "client_category='" . DB_escape_string($category) . "'";
    }
    foreach (array('lead_source', 'contact_status') as $optional) {
        if (isset($_POST[$optional])) {
            $updates[] = $optional . "='" . DB_escape_string(trim($_POST[$optional])) . "'";
        }
    }

    if ($id > 0) {
        if (empty($updates)) {
            echo json_encode(array('error' => 'Nothing to update'));
            exit;
        }
        $SQL = "UPDATE newcontacts SET " . implode(', ', $updates) . " WHERE pkey=" . $id;
        $Result = DB_query($SQL, $db, '', '', false, false);
        if ($Result === false) {
            log_api_error('saveContact update failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
            echo json_encode(array('error' => 'Database error while saving contact'));
            exit;
        }
        echo json_encode(array('ok' => true, 'id' => $id));
        exit;
    }

    $owner = crm_user_id();
    $columns = array('Company');
    $values = array("'" . DB_escape_string($company) . "'");
    if ($owner !== '') {
        $columns[] = 'owner';
        $values[] = "'" . DB_escape_string($owner) . "'";
    }
    foreach (array('sector_id', 'lead_source', 'contact_status', 'client_category') as $optional) {
        if (isset($_POST[$optional])) {
            $columns[] = $optional;
            $values[] = "'" . DB_escape_string(trim($_POST[$optional])) . "'";
        }
    }

    $SQL = "INSERT INTO newcontacts (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ")";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('saveContact insert failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        echo json_encode(array('error' => 'Database error while saving contact'));
        exit;
    }

    $newId = crm_last_insert_id($db);
    echo json_encode(array('ok' => true, 'id' => $newId ? (int)$newId : null));
    exit;
}

if ($action === 'createActivity') {
    $title    = trim($_POST['title'] ?? '');
    $owner    = trim($_POST['owner'] ?? '');
    $status   = trim($_POST['status'] ?? '0');
    $priority = trim($_POST['priority'] ?? '1');
    $due      = trim($_POST['due'] ?? '');
    $details  = trim($_POST['details'] ?? '');
    $contact  = trim($_POST['contact'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $value    = trim($_POST['value'] ?? '');
    $fromdate = trim($_POST['fromdue'] ?? '');
    $todate   = trim($_POST['todue'] ?? '');
    $actionType = trim($_POST['action_type'] ?? '');
    $relatedId  = isset($_POST['related_id']) ? (int)$_POST['related_id'] : 0;
    $relatedTitle = trim($_POST['related_title'] ?? '');
    $contactIdInput = isset($_POST['contact_id']) ? (int)$_POST['contact_id'] : 0;
    $recurEvery = isset($_POST['recur_every']) ? (int)$_POST['recur_every'] : 0;
    $recurUnit  = trim($_POST['recur_unit'] ?? '');
    $recurCount = isset($_POST['recur_count']) && $_POST['recur_count'] !== '' ? (int)$_POST['recur_count'] : null;
    $recurUntil = trim($_POST['recur_until'] ?? '');

    if ($title === '' || !array_key_exists($status, $TaskstatusArray)) {
        http_response_code(200);
        echo json_encode(array('error' => 'Missing or invalid title/status'));
        exit;
    }

    $safeTitle    = DB_escape_string($title);
    $safeOwner    = DB_escape_string($owner ?: ($_SESSION['UserID'] ?? ''));
    $safeStatus   = (int)$status;
    $safePriority = (int)$priority;
    $safeDue      = $due !== '' ? DB_escape_string($due) : null;

    // Quick add contact into newcontacts if provided.
    $contactId = null;
    $contactExisted = false;
    if ($contactIdInput > 0) {
        $existing = get_contact_by_id($contactIdInput);
        if ($existing) {
            $contactId = (int)$existing['pkey'];
            $contactExisted = true;
            if ($contact === '') {
                $contact = $existing['Company'];
            }
        }
    } elseif ($contact !== '') {
        list($contactId, $contactExisted) = find_or_create_contact($contact);
    }

    $composedDetails = $details;
    if ($actionType !== '')  $composedDetails = '[Action] ' . $actionType . "\n" . $composedDetails;
    if ($location !== '')  $composedDetails .= "\nLocation: " . $location;
    if ($contact !== '')   $composedDetails .= "\nContact: " . $contact;
    if ($value !== '')     $composedDetails .= "\nValue: " . $value;
    if ($fromdate !== '' || $todate !== '') {
        $composedDetails .= "\nWindow: " . trim($fromdate . ' - ' . $todate);
    }
    if ($contactId !== null) {
        $composedDetails .= "\nContact ID: #" . $contactId . ($contactExisted ? ' (existing)' : ' (new)');
    }
    if ($relatedId > 0) {
        $composedDetails .= "\nRelated to task #" . $relatedId;
        if ($relatedTitle !== '') {
            $composedDetails .= " (" . $relatedTitle . ")";
        }
    }
    $safeDetails = DB_escape_string($composedDetails);

    $SQL = sprintf(
        "INSERT INTO tasks (Taskname, Status, Priority, TaskOwner, datedue, taskdetails, datecreated) VALUES ('%s','%s','%s','%s',%s,'%s',NOW())",
        $safeTitle,
        $safeStatus,
        $safePriority,
        $safeOwner,
        $safeDue === null ? 'NULL' : "'$safeDue'",
        $safeDetails
    );

    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('createActivity insert failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error while creating activity'));
        exit;
    }

    $newId = crm_last_insert_id($db);

    // Optional recurrence registration
    $allowedUnits = array('hour','day','week','month');
    if ($recurEvery > 0 && in_array($recurUnit, $allowedUnits, true) && $newId) {
        try {
            $baseDate = $due !== '' ? new DateTime($due) : new DateTime('now');
            switch ($recurUnit) {
                case 'hour':
                    $intervalSpec = 'PT' . $recurEvery . 'H';
                    break;
                case 'day':
                    $intervalSpec = 'P' . $recurEvery . 'D';
                    break;
                case 'week':
                    $intervalSpec = 'P' . $recurEvery . 'W';
                    break;
                case 'month':
                default:
                    $intervalSpec = 'P' . $recurEvery . 'M';
                    break;
            }
            $dtNext = clone $baseDate;
            $dtNext->add(new DateInterval($intervalSpec));
            $nextRun = $dtNext->format('Y-m-d H:i:s');
            $untilSql = $recurUntil !== '' ? "'" . DB_escape_string($recurUntil) . "'" : 'NULL';
            $countSql = $recurCount !== null ? (int)$recurCount : 'NULL';
            $recSQL = sprintf(
                "INSERT INTO recurringactivities (task_id, every_n, unit, max_count, until_date, next_run) VALUES ('%d','%d','%s',%s,%s,'%s')",
                (int)$newId,
                (int)$recurEvery,
                DB_escape_string($recurUnit),
                $countSql,
                $untilSql,
                DB_escape_string($nextRun)
            );
            DB_query($recSQL, $db, '', '', false, false);
        } catch (Exception $e) {
            log_api_error('createActivity recurrence failed: ' . $e->getMessage(), array('task_id' => $newId));
        }
    }

    echo json_encode(array('ok' => true, 'id' => (int)$newId));
    exit;
}

if ($action === 'listTasks') {
    $tasks = array();
    $whereParts = array();
    $ownerClause = crm_scope_owner_clause('TaskOwner');
    if ($ownerClause !== '') {
        $whereParts[] = $ownerClause;
    }
    if ($reportStalled) {
        $whereParts[] = "Status <> 4";
        $whereParts[] = "TIMESTAMPDIFF(DAY, COALESCE(lastactivity, datecreated), NOW()) >= " . (int)$stageDays;
    } elseif ($reportDue) {
        $whereParts[] = "Status <> 4";
        $whereParts[] = "datedue IS NOT NULL";
        $whereParts[] = "datedue <= DATE_ADD(CURDATE(), INTERVAL " . (int)$dueDays . " DAY)";
    }
    $where = '';
    if (!empty($whereParts)) {
        $where = 'WHERE ' . implode(' AND ', $whereParts);
    }

    $selectExtra = '';
    if ($reportStalled) {
        $selectExtra = ", TIMESTAMPDIFF(DAY, COALESCE(lastactivity, datecreated), NOW()) AS days_in_stage";
    } elseif ($reportDue) {
        $selectExtra = ", DATEDIFF(datedue, CURDATE()) AS days_to_due";
    }

    $SQL = "SELECT pkey, Taskname, Status, Priority, TaskOwner, datedue, taskdetails, datecreated, lastactivity
            $selectExtra
            FROM tasks
            $where
            ORDER BY datecreated DESC
            LIMIT 200";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('listTasks query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error while listing tasks'));
        exit;
    }
    while ($row = DB_fetch_array($Result)) {
        $tasks[] = array(
            'id'        => (int)$row['pkey'],
            'title'     => $row['Taskname'],
            'status'    => (string)$row['Status'],
            'priority'  => (string)$row['Priority'],
            'owner'     => $row['TaskOwner'],
            'due'       => $row['datedue'],
            'details'   => $row['taskdetails'],
            'created'   => $row['datecreated'],
            'daysInStage' => isset($row['days_in_stage']) ? (int)$row['days_in_stage'] : null,
            'daysToDue' => isset($row['days_to_due']) ? (int)$row['days_to_due'] : null
        );
    }
    echo json_encode(array('data' => $tasks));
    exit;
}

if ($action === 'updateTaskStatus') {
    $id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status = isset($_POST['status']) ? $_POST['status'] : null;

    if ($id <= 0 || $status === null || !array_key_exists($status, $TaskstatusArray)) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid id or status'));
        exit;
    }

    $SQL = sprintf(
        "UPDATE tasks SET Status='%s', lastactivity=NOW() WHERE pkey='%s'",
        (int)$status,
        $id
    );
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('updateTaskStatus query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL, 'id' => $id, 'status' => $status));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error while updating task status'));
        exit;
    }

    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'saveTask') {
    $id        = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $title     = isset($_POST['title']) ? trim($_POST['title']) : '';
    $status    = isset($_POST['status']) ? (int)$_POST['status'] : 0;
    $priority  = isset($_POST['priority']) ? (int)$_POST['priority'] : 1;
    $duedate   = isset($_POST['duedate']) ? $_POST['duedate'] : null;
    $details   = isset($_POST['details']) ? $_POST['details'] : '';

    if ($title === '') {
        http_response_code(200);
        echo json_encode(array('error' => 'Task name is required'));
        exit;
    }

    $userID = $_SESSION['UserID'] ?? 'admin';

    if ($id > 0) {
        $SQL = sprintf(
            "UPDATE tasks SET Taskname='%s', Status='%s', Priority='%s', datedue='%s', taskdetails='%s', lastactivity=NOW() WHERE pkey='%s'",
            DB_escape_string($title),
            (int)$status,
            (int)$priority,
            $duedate ? DB_escape_string($duedate) : 'NULL',
            DB_escape_string($details),
            $id
        );
    } else {
        $SQL = sprintf(
            "INSERT INTO tasks (Taskname, Status, Priority, datedue, taskdetails, TaskOwner, datecreated, lastactivity) VALUES ('%s', '%s', '%s', '%s', '%s', '%s', NOW(), NOW())",
            DB_escape_string($title),
            (int)$status,
            (int)$priority,
            $duedate ? DB_escape_string($duedate) : 'NULL',
            DB_escape_string($details),
            DB_escape_string($userID)
        );
    }

    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('saveTask query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error while saving task'));
        exit;
    }

    $newId = $id > 0 ? $id : crm_last_insert_id($db, 0);
    echo json_encode(array('ok' => true, 'id' => $newId));
    exit;
}

// ============================================
// LEAD MANAGEMENT API
// ============================================

$LeadStatusArray = array('new', 'contacted', 'qualified', 'quotation', 'negotiation', 'converted', 'lost');

if ($action === 'listLeads') {
    $search = $_POST['search'] ?? $_GET['search'] ?? '';
    $status = $_POST['status'] ?? $_GET['status'] ?? '';
    $assignedTo = $_POST['assigned_to'] ?? $_GET['assigned_to'] ?? '';
    $source = $_POST['source'] ?? $_GET['source'] ?? '';
    $mineOnly = isset($_POST['mine']) || isset($_GET['mine']);
    
    $whereParts = array();
    if ($search !== '') {
        $safeSearch = DB_escape_string($search);
        $whereParts[] = "(company_name LIKE '%$safeSearch%' OR contact_name LIKE '%$safeSearch%' OR email LIKE '%$safeSearch%')";
    }
    if ($status !== '') {
        $whereParts[] = "status='" . DB_escape_string($status) . "'";
    }
    if ($source !== '') {
        $whereParts[] = "source='" . DB_escape_string($source) . "'";
    }
    if ($assignedTo !== '') {
        $whereParts[] = "assigned_to='" . DB_escape_string($assignedTo) . "'";
    }
    $ownerClause = $mineOnly
        ? crm_owner_clause(crm_user_id(), 'assigned_to', false)
        : crm_scope_owner_clause('assigned_to');
    if ($ownerClause !== '') {
        $whereParts[] = $ownerClause;
    }
    
    $where = empty($whereParts) ? '' : 'WHERE ' . implode(' AND ', $whereParts);

    // Server-side pagination: count all matching records before fetching the requested page.
    $perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : (isset($_POST['per_page']) ? (int)$_POST['per_page'] : 50);
    if (!in_array($perPage, array(25, 50, 100, 200), true)) {
        $perPage = 50;
    }
    $page = isset($_GET['page']) ? (int)$_GET['page'] : (isset($_POST['page']) ? (int)$_POST['page'] : 1);
    $page = max(1, $page);

    $countSQL = "SELECT COUNT(*) AS total FROM crm_leads l LEFT JOIN crm_sectors s ON s.id=l.sector_id $where";
    $countResult = DB_query($countSQL, $db, '', '', false, false);
    if ($countResult === false) {
        log_api_error('listLeads count query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db)));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error'));
        exit;
    }
    $countRow = DB_fetch_array($countResult);
    $total = (int)$countRow['total'];
    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $SQL = "SELECT l.*, s.sector_name,
                   COALESCE(NULLIF(assigned_user.realname, ''), CASE WHEN l.assigned_to IS NULL OR l.assigned_to='' THEN 'Unassigned' ELSE 'Unknown user' END) AS assigned_to_name,
                   (SELECT d.itemcode FROM debtors d WHERE d.pkey=l.debtor_pkey LIMIT 1) AS debtor_itemcode
            FROM crm_leads l
            LEFT JOIN crm_sectors s ON s.id=l.sector_id
            LEFT JOIN www_users assigned_user ON BINARY assigned_user.userid = BINARY l.assigned_to
            $where
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT $perPage OFFSET $offset";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('listLeads query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db)));
        http_response_code(200);
        echo json_encode(array('error' => 'Database error'));
        exit;
    }
    $leads = array();
    while ($row = DB_fetch_array($Result)) {
        $leads[] = array(
            'id' => (int)$row['id'],
            'company_name' => $row['company_name'],
            'contact_name' => $row['contact_name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'mobile' => $row['mobile'],
            'website' => $row['website'],
                        'sector_id' => isset($row['sector_id']) ? (int)$row['sector_id'] : null,
            'sector_name' => isset($row['sector_name']) ? $row['sector_name'] : '',
            'source' => $row['source'],
            'source_details' => $row['source_details'],
            'status' => $row['status'],
            'assigned_to' => $row['assigned_to'],
            'assigned_to_name' => $row['assigned_to_name'],
            'lead_score' => (int)$row['lead_score'],
            'notes' => $row['notes'],
            'address' => $row['address'],
            'city' => $row['city'],
            'country' => $row['country'],
            'pin_vat' => $row['pin_vat'],
            'debtor_pkey' => isset($row['debtor_pkey']) ? (string)$row['debtor_pkey'] : '',
            'debtor_itemcode' => isset($row['debtor_itemcode']) ? trim((string)$row['debtor_itemcode']) : '',
            'next_followup' => $row['next_followup'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        );
    }
    echo json_encode(array('data' => $leads, 'pagination' => array('page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => $totalPages, 'from' => $total > 0 ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total))));
    exit;
}

if ($action === 'getLead') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Missing lead id'));
        exit;
    }
    $SQL = "SELECT l.*, d.itemcode AS debtor_itemcode, d.customer AS debtor_customer, d.company AS debtor_company
            FROM crm_leads l
            LEFT JOIN debtors d ON d.pkey = l.debtor_pkey"
        . crm_scope_where(array('l.id=' . $id, crm_scope_owner_clause('l.assigned_to')))
        . ' LIMIT 1';
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false || DB_num_rows($Result) === 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Lead not found'));
        exit;
    }
    $row = DB_fetch_array($Result);
    echo json_encode(array('data' => $row));
    exit;
}

if ($action === 'saveLead') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $fields = array(
        'company_name', 'contact_name', 'email', 'phone', 'mobile', 'website',
        'source', 'source_details', 'status', 'assigned_to',
        'lead_score', 'notes', 'address', 'city', 'country', 'pin_vat',
        'next_followup'
    );
    $sectorId = isset($_POST['sector_id']) && trim((string)$_POST['sector_id']) !== '' ? (int)$_POST['sector_id'] : 0;
    if ($sectorId > 0) {
        $sectorCheck = DB_query("SELECT id FROM crm_sectors WHERE id=" . $sectorId . " AND is_active=1 LIMIT 1", $db, '', '', false, false);
        if ($sectorCheck === false || DB_num_rows($sectorCheck) === 0) {
            http_response_code(400);
            echo json_encode(array('error' => 'Select a valid active Sector'));
            exit;
        }
    }
    $data = array('sector_id' => $sectorId > 0 ? (string)$sectorId : 'NULL');
    if (array_key_exists('debtor_pkey', $_POST)) {
        $debtorPkeyRaw = trim((string)$_POST['debtor_pkey']);
        if ($debtorPkeyRaw === '') {
            $data['debtor_pkey'] = 'NULL';
        } elseif (!ctype_digit($debtorPkeyRaw) || (int)$debtorPkeyRaw <= 0) {
            http_response_code(400);
            echo json_encode(array('error' => 'Select a valid ERP customer account'));
            exit;
        } else {
            $debtorPkey = (int)$debtorPkeyRaw;
            $debtorCheck = DB_query("SELECT pkey FROM debtors WHERE pkey=" . $debtorPkey . " LIMIT 1", $db, '', '', false, false);
            if ($debtorCheck === false || DB_num_rows($debtorCheck) === 0) {
                http_response_code(400);
                echo json_encode(array('error' => 'The selected ERP customer account no longer exists'));
                exit;
            }
            $data['debtor_pkey'] = (string)$debtorPkey;
        }
    }
    foreach ($fields as $f) {
        $val = trim($_POST[$f] ?? '');
        if ($val === '') {
            $data[$f] = 'NULL';
        } else {
            $data[$f] = DB_escape_string($val);
        }
    }
    $user = $_SESSION['UserID'] ?? '';
    $now = date('Y-m-d H:i:s');
    
    if ($id > 0) {
        $setParts = array();
        foreach ($data as $col => $val) {
            if ($val !== 'NULL') {
                $setParts[] = "`$col`='" . $val . "'";
            } else {
                $setParts[] = "`$col`=NULL";
            }
        }
        $setParts[] = "`updated_at`='" . DB_escape_string($now) . "'";
        $SQL = "UPDATE crm_leads SET " . implode(',', $setParts) . " WHERE id=" . $id;
        $Result = DB_query($SQL, $db, '', '', false, false);
        if ($Result === false) {
            http_response_code(200);
            echo json_encode(array('error' => 'Failed to update lead'));
            exit;
        }
        echo json_encode(array('ok' => true, 'id' => $id));
        exit;
    }
    
    $cols = implode(',', array_keys($data)) . ", created_by, created_at, updated_at";
    $vals = '';
    foreach ($data as $v) {
        $vals .= ($vals ? ',' : '') . ($v === 'NULL' ? 'NULL' : "'" . $v . "'");
    }
    $vals .= ", '" . DB_escape_string($user) . "', '" . DB_escape_string($now) . "', '" . DB_escape_string($now) . "'";
    $SQL = "INSERT INTO crm_leads ($cols) VALUES ($vals)";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('saveLead insert failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(200);
        echo json_encode(array('error' => 'Failed to create lead: ' . DB_error_msg($db)));
        exit;
    }
    $newId = crm_last_insert_id($db);
    
    // Fire automation trigger: lead_created
    if ($newId) {
        triggerAutomation($db, 'lead_created', 'lead', $newId);
    }
    
    echo json_encode(array('ok' => true, 'id' => (int)$newId));
    exit;
}

if ($action === 'importLeads') {
    // Check if file was uploaded
    if (!isset($_FILES['importFile']) || $_FILES['importFile']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(array('ok' => false, 'error' => 'No file uploaded or upload error'));
        exit;
    }
    
    $file = $_FILES['importFile'];
    $allowedMimes = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
        'application/vnd.ms-excel' // .xls
    ];
    
    if (!in_array($file['type'], $allowedMimes) && !preg_match('/\.(xlsx|xls)$/i', $file['name'])) {
        http_response_code(400);
        echo json_encode(array('ok' => false, 'error' => 'Invalid file type. Please upload .xlsx or .xls file'));
        exit;
    }
    
    // Get import options
    $defaultSource = trim($_POST['default_source'] ?? '');
    $defaultStatus = trim($_POST['default_status'] ?? '');
    $assignToMe = isset($_POST['assign_to_me']) && $_POST['assign_to_me'] === '1';
    $skipHeader = isset($_POST['skip_header']) && $_POST['skip_header'] === '1';
    
    // Current user for assignment
    $currentUser = $_SESSION['UserID'] ?? '';
    $assignedTo = $assignToMe && $currentUser ? $currentUser : '';
    
    // Move uploaded file to temp location
    $tmpFile = sys_get_temp_dir() . '/leads_import_' . uniqid() . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
    if (!move_uploaded_file($file['tmp_name'], $tmpFile)) {
        http_response_code(500);
        echo json_encode(array('ok' => false, 'error' => 'Failed to save uploaded file'));
        exit;
    }
    
    // Read Excel file - try PhpSpreadsheet first, then fallback
    $spreadsheet = null;
    $reader = null;
    
    // Check if PhpSpreadsheet is available
    $vendorAutoload = __DIR__ . '/vendor/autoload.php';
    
    // Try to load PhpSpreadsheet
    $spreadsheetError = '';
    if (!file_exists($vendorAutoload)) {
        $spreadsheetError = 'vendor/autoload.php not found at: ' . $vendorAutoload;
    } else {
        require_once $vendorAutoload;
        if (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            $spreadsheetError = 'PhpOffice\PhpSpreadsheet\IOFactory class not found after loading autoloader';
        } else {
            try {
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tmpFile);
                $spreadsheet = $reader->load($tmpFile);
            } catch (\Exception $e) {
                $spreadsheetError = 'Error reading file: ' . $e->getMessage();
            }
        }
    }

    if (!$spreadsheet) {
        @unlink($tmpFile);
        http_response_code(500);
        echo json_encode(array('ok' => false, 'error' => $spreadsheetError ?: 'Failed to load spreadsheet'));
        exit;
    }
    
    $sheet = $spreadsheet->getActiveSheet();
    $rows = [];
    
    foreach ($sheet->getRowIterator() as $row) {
        $cellIterator = $row->getCellIterator();
        $cellIterator->setIterateOnlyExistingCells(false);
        $rowData = [];
        foreach ($cellIterator as $cell) {
            $rowData[] = trim($cell->getValue());
        }
        $rows[] = $rowData;
    }
    
    if (empty($rows)) {
        @unlink($tmpFile);
        http_response_code(400);
        echo json_encode(array('ok' => false, 'error' => 'Empty spreadsheet'));
        exit;
    }
    
    // Get headers
    $headers = array_map('strtolower', array_map('trim', $rows[0]));
    $startRow = $skipHeader ? 1 : 0;
    
    // Map column names to database fields
    $fieldMap = [
        'company_name' => 'company_name',
        'contact_name' => 'contact_name',
        'email' => 'email',
        'phone' => 'phone',
        'mobile' => 'mobile',
        'website' => 'website',
        'sector' => 'sector_id',
        'sector_id' => 'sector_id',
        'source' => 'source',
        'source_details' => 'source_details',
        'status' => 'status',
        'lead_score' => 'lead_score',
        'notes' => 'notes',
        'city' => 'city',
        'country' => 'country',
        'pin_vat' => 'pin_vat',
        'next_followup' => 'next_followup',
        // Alternative header names
        'company' => 'company_name',
        'contact' => 'contact_name',
        'company name' => 'company_name',
        'contact name' => 'contact_name',
        'lead source' => 'source',
        'lead status' => 'status',
        'lead score' => 'lead_score',
        'next followup' => 'next_followup',
        'next follow up' => 'next_followup',
        'pin' => 'pin_vat',
        'vat' => 'pin_vat',
    ];
    
    // Build column index map
    $colMap = [];
    foreach ($headers as $idx => $header) {
        if (isset($fieldMap[$header])) {
            $colMap[$idx] = $fieldMap[$header];
        }
    }
    
    if (!isset($colMap[array_search('company_name', $colMap)])) {
        // Check if company_name column exists
        $hasCompany = false;
        foreach ($colMap as $dbField) {
            if ($dbField === 'company_name') { $hasCompany = true; break; }
        }
        if (!$hasCompany) {
            @unlink($tmpFile);
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Required column "company_name" not found in spreadsheet'));
            exit;
        }
    }
    
    $imported = 0;
    $errors = 0;
    $errorDetails = [];
    $now = date('Y-m-d H:i:s');
    
    // Process each data row
    for ($i = $startRow; $i < count($rows); $i++) {
        $row = $rows[$i];
        if (empty(array_filter($row))) continue; // Skip empty rows
        
        $leadData = [];
        foreach ($colMap as $colIdx => $dbField) {
            $val = isset($row[$colIdx]) ? trim($row[$colIdx]) : '';
            if ($val !== '') {
                $leadData[$dbField] = DB_escape_string($val);
            }
        }
        
        // Skip if no company name
        if (empty($leadData['company_name'])) {
            $errors++;
            $errorDetails[] = "Row " . ($i + 1) . ": Missing company_name";
            continue;
        }
        
        // Apply defaults
        if (empty($leadData['source']) && $defaultSource) {
            $leadData['source'] = DB_escape_string($defaultSource);
        }
        if (empty($leadData['status']) && $defaultStatus) {
            $leadData['status'] = DB_escape_string($defaultStatus);
        } elseif (empty($leadData['status'])) {
            $leadData['status'] = 'new';
        }
        
        // Validate status
        if (!in_array($leadData['status'], $LeadStatusArray)) {
            $leadData['status'] = 'new';
        }
        
        // Validate and convert next_followup date
        if (isset($leadData['next_followup']) && $leadData['next_followup'] !== '') {
            $dateVal = $leadData['next_followup'];
            // Excel stores dates as numeric serials - convert them
            if (is_numeric($dateVal)) {
                $dateVal = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$dateVal)->format('Y-m-d');
            } else {
                // Try to parse string date
                $ts = strtotime($dateVal);
                $dateVal = $ts ? date('Y-m-d', $ts) : '';
            }
            if ($dateVal) {
                $leadData['next_followup'] = DB_escape_string($dateVal);
            } else {
                unset($leadData['next_followup']);
            }
        }
        
        // Validate lead_score
        if (isset($leadData['lead_score'])) {
            $leadData['lead_score'] = (int)$leadData['lead_score'];
        }
        
        // Assign to current user if option selected
        if ($assignedTo) {
            $leadData['assigned_to'] = DB_escape_string($assignedTo);
        }
        
        // Build insert
        $leadData['created_by'] = DB_escape_string($currentUser);
        $leadData['created_at'] = $now;
        $leadData['updated_at'] = $now;
        
        $cols = implode(',', array_keys($leadData));
        $vals = '';
        foreach ($leadData as $v) {
            $vals .= ($vals ? ',' : '') . ($v === 'NULL' ? 'NULL' : "'" . $v . "'");
        }
        
        $SQL = "INSERT INTO crm_leads ($cols) VALUES ($vals)";
        $Result = DB_query($SQL, $db, '', '', false, false);
        
        if ($Result !== false) {
            $newId = crm_last_insert_id($db, 0);
            if ($newId) {
                triggerAutomation($db, 'lead_created', 'lead', $newId);
            }
            $imported++;
        } else {
            $errors++;
            $errorDetails[] = "Row " . ($i + 1) . ": " . DB_error_msg($db);
        }
    }
    
    // Cleanup
    @unlink($tmpFile);
    
    // Return results
    $response = array(
        'ok' => true,
        'imported' => $imported,
        'errors' => $errors
    );
    
    if (!empty($errorDetails)) {
        $response['error_details'] = $errorDetails;
    }
    
    echo json_encode($response);
    exit;
}

if ($action === 'updateLeadStatus') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status = isset($_POST['status']) ? $_POST['status'] : '';
    
    if ($id <= 0 || $status === '' || !in_array($status, $LeadStatusArray)) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid id or status'));
        exit;
    }
    
    // Get old status before update
    $oldSQL = "SELECT status FROM crm_leads WHERE id=" . $id;
    $oldResult = DB_query($oldSQL, $db, '', '', false, false);
    $oldRow = DB_fetch_array($oldResult);
    $oldStatus = $oldRow['status'] ?? '';
    
    $SQL = "UPDATE crm_leads SET status='" . DB_escape_string($status) . "', updated_at=NOW() WHERE id=" . $id;
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        http_response_code(200);
        echo json_encode(array('error' => 'Failed to update lead status'));
        exit;
    }
    
    // Fire automation trigger: lead_status_changed
    if ($oldStatus && $oldStatus !== $status) {
        triggerAutomation($db, 'lead_status_changed', 'lead', $id);
    }
    
    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'deleteLead') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid id'));
        exit;
    }
    $SQL = "DELETE FROM crm_leads WHERE id=" . $id;
    $Result = DB_query($SQL, $db, '', '', false, false);
    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'listSectors') {
    $SQL = "SELECT id, sector_name FROM crm_sectors WHERE is_active=1 ORDER BY sector_name";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to load Sectors'));
        exit;
    }
    $sectors = array();
    while ($row = DB_fetch_array($Result)) {
        $sectors[] = array('id' => (int)$row['id'], 'sector_name' => $row['sector_name']);
    }
    echo json_encode(array('data' => $sectors));
    exit;
}

if ($action === 'listLeadStatuses') {
    $SQL = "SELECT * FROM crm_lead_statuses ORDER BY status_order";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $statuses = array();
    while ($row = DB_fetch_array($Result)) {
        $statuses[] = $row;
    }
    echo json_encode(array('data' => $statuses));
    exit;
}

if ($action === 'listLeadSources') {
    $SQL = "SELECT * FROM crm_lead_sources WHERE is_active=1";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $sources = array();
    while ($row = DB_fetch_array($Result)) {
        $sources[] = $row;
    }
    echo json_encode(array('data' => $sources));
    exit;
}

// ============================================
// OPPORTUNITY API
// ============================================

if ($action === 'listOpportunities') {
    $search = $_POST['search'] ?? $_GET['search'] ?? '';
    $stageId = $_POST['stage_id'] ?? $_GET['stage_id'] ?? '';
    $assignedTo = $_POST['assigned_to'] ?? $_GET['assigned_to'] ?? '';
    $mineOnly = isset($_POST['mine']) || isset($_GET['mine']);
    
    $whereParts = array('o.is_archived=0');
    $dateConditions = crm_opportunity_date_conditions('o');
    if (isset($dateConditions['error'])) {
        echo json_encode(array('error' => $dateConditions['error']));
        exit;
    }
    $whereParts = array_merge($whereParts, $dateConditions);
    if ($search !== '') {
        $safeSearch = DB_escape_string($search);
        $whereParts[] = "(opportunity_name LIKE '%$safeSearch%')";
    }
    if ($stageId !== '') {
        $whereParts[] = "pipeline_stage_id=" . (int)$stageId;
    }
    $contactFilter = isset($_GET['contact_id']) ? (int)$_GET['contact_id'] : (isset($_POST['contact_id']) ? (int)$_POST['contact_id'] : 0);
    if ($contactFilter > 0) {
        $whereParts[] = 'o.contact_id=' . $contactFilter;
    }
    if ($assignedTo !== '') {
        $whereParts[] = "o.assigned_to='" . DB_escape_string($assignedTo) . "'";
    }
    $ownerClause = $mineOnly
        ? crm_owner_clause(crm_user_id(), 'o.created_by', false)
        : crm_scope_owner_clause('o.created_by');
    if ($ownerClause !== '') {
        $whereParts[] = $ownerClause;
    }
    
    $where = empty($whereParts) ? '' : 'WHERE ' . implode(' AND ', $whereParts);
    $SQL = "SELECT o.*, s.stage_name, s.probability as stage_probability,
                   COALESCE(NULLIF(creator.realname, ''), CASE WHEN o.created_by IS NULL OR o.created_by='' THEN 'Unassigned' ELSE 'Unknown user' END) AS created_by_name
            FROM crm_opportunities o
            LEFT JOIN crm_pipeline_stages s ON o.pipeline_stage_id = s.id
            LEFT JOIN www_users creator ON BINARY creator.userid = BINARY o.created_by
            $where ORDER BY o.created_at DESC, o.id DESC";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        http_response_code(200);
        echo json_encode(array('error' => 'Database error'));
        exit;
    }
    $opps = array();
    while ($row = DB_fetch_array($Result)) {
        $opps[] = array(
            'id' => (int)$row['id'],
            'opportunity_name' => $row['opportunity_name'],
            'opportunity_type' => $row['opportunity_type'],
            'lead_id' => $row['lead_id'],
            'contact_id' => $row['contact_id'],
            'pipeline_stage_id' => $row['pipeline_stage_id'],
            'stage_name' => $row['stage_name'],
            'stage_probability' => $row['stage_probability'],
            'assigned_to' => $row['assigned_to'],
            'created_by' => $row['created_by'],
            'created_by_name' => $row['created_by_name'],
            'expected_value' => $row['expected_value'],
            'probability' => (int)$row['probability'],
            'expected_close_date' => $row['expected_close_date'],
            'actual_close_date' => $row['actual_close_date'],
            'closed_value' => $row['closed_value'],
            'won_reason' => $row['won_reason'],
            'lost_reason' => $row['lost_reason'],
            'competitor' => $row['competitor'],
            'description' => $row['description'],
            'next_step' => $row['next_step'],
            'created_at' => $row['created_at']
        );
    }
    echo json_encode(array('data' => $opps));
    exit;
}

if ($action === 'getOpportunity') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Missing opportunity id'));
        exit;
    }
    $activityScope = crm_scope_owner_clause('c.created_by');
    $activityScopeSql = $activityScope !== '' ? ' AND ' . $activityScope : '';
    $quotationScope = crm_scope_owner_or_assignee_clause('qr.requested_by', 'qr.assigned_to');
    $quotationScopeSql = $quotationScope !== '' ? ' AND ' . $quotationScope : '';
    $SQL = "SELECT o.*, s.stage_name, s.probability as stage_probability,
                   (SELECT COUNT(*) FROM crm_communications c
                    WHERE c.opportunity_id=o.id" . $activityScopeSql . ") AS activity_count,
                   (SELECT COUNT(*) FROM crm_quotation_requests qr WHERE qr.opportunity_id=o.id" . $quotationScopeSql . ") AS quotation_request_count,
                   (SELECT COUNT(*) FROM crm_quotation_requests qr WHERE qr.opportunity_id=o.id AND qr.erp_quote_entryno IS NOT NULL" . $quotationScopeSql . ") AS erp_quotation_count
            FROM crm_opportunities o
            LEFT JOIN crm_pipeline_stages s ON s.id=o.pipeline_stage_id "
        . crm_scope_where(array('o.id=' . $id, 'o.is_archived=0', crm_scope_owner_clause('o.created_by')))
        . ' LIMIT 1';
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false || DB_num_rows($Result) === 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Opportunity not found'));
        exit;
    }
    $row = DB_fetch_array($Result);
    $row['activity_count'] = (int)$row['activity_count'];
    $row['quotation_request_count'] = (int)$row['quotation_request_count'];
    $row['erp_quotation_count'] = (int)$row['erp_quotation_count'];
    echo json_encode(array('data' => $row));
    exit;
}



if ($action === 'saveOpportunity') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $fields = array(
        'opportunity_name', 'lead_id', 'contact_id', 'opportunity_type', 'pipeline_stage_id', 'assigned_to',
        'expected_value', 'probability', 'expected_close_date', 'actual_close_date',
        'closed_value', 'won_reason', 'lost_reason', 'competitor', 'description', 'next_step'
    );
    $data = array();
    foreach ($fields as $f) {
        $val = trim($_POST[$f] ?? '');
        if ($val === '') {
            $data[$f] = 'NULL';
        } else {
            if ($f === 'expected_value' || $f === 'closed_value' || $f === 'probability') {
                $val = is_numeric($val) ? $val : 0;
            }
            $data[$f] = DB_escape_string($val);
        }
    }
    if (isset($_POST['opportunity_type']) && !in_array(trim((string)$_POST['opportunity_type']), array('New Business', 'Business Expansion'), true)) {
        http_response_code(400);
        echo json_encode(array('error' => 'Invalid opportunity classification'));
        exit;
    }
    $user = $_SESSION['UserID'] ?? '';
    $now = date('Y-m-d H:i:s');
    
    if ($id > 0) {
        $setParts = array();
        foreach ($data as $col => $val) {
            if ($val !== 'NULL') {
                $setParts[] = "`$col`='" . $val . "'";
            } else {
                $setParts[] = "`$col`=NULL";
            }
        }
        $setParts[] = "`updated_at`='" . DB_escape_string($now) . "'";
        $SQL = "UPDATE crm_opportunities SET " . implode(',', $setParts) . " WHERE id=" . $id . " AND is_archived=0";
        $Result = DB_query($SQL, $db, '', '', false, false);
        if ($Result === false) {
            http_response_code(200);
            echo json_encode(array('error' => 'Failed to update opportunity'));
            exit;
        }
        echo json_encode(array('ok' => true, 'id' => $id));
        exit;
    }
    
    $cols = implode(',', array_keys($data)) . ", created_by, created_at, updated_at";
    $vals = '';
    foreach ($data as $v) {
        $vals .= ($vals ? ',' : '') . ($v === 'NULL' ? 'NULL' : "'" . $v . "'");
    }
    $vals .= ", '" . DB_escape_string($user) . "', '" . DB_escape_string($now) . "', '" . DB_escape_string($now) . "'";
    $SQL = "INSERT INTO crm_opportunities ($cols) VALUES ($vals)";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('saveOpportunity insert failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(200);
        echo json_encode(array('error' => 'Failed to create opportunity: ' . DB_error_msg($db)));
        exit;
    }
    $newId = crm_last_insert_id($db);
    echo json_encode(array('ok' => true, 'id' => (int)$newId));
    exit;
}

if ($action === 'updateOpportunityStage') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $stageId = isset($_POST['stage_id']) ? (int)$_POST['stage_id'] : 0;
    
    if ($id <= 0 || $stageId <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid id or stage'));
        exit;
    }
    
    $checkSQL = "SELECT stage_name, probability FROM crm_pipeline_stages WHERE id=" . $stageId;
    $checkResult = DB_query($checkSQL, $db, '', '', false, false);
    $stage = DB_fetch_array($checkResult);
    
    $setParts = array("pipeline_stage_id=" . $stageId, "updated_at=NOW()");
    if ($stage) {
        $setParts[] = "probability=" . (int)$stage['probability'];
        if (stripos($stage['stage_name'], 'Won') !== false) {
            $setParts[] = "actual_close_date=CURDATE()";
            $setParts[] = "closed_value=expected_value";
        } elseif (stripos($stage['stage_name'], 'Lost') !== false) {
            $setParts[] = "actual_close_date=CURDATE()";
        }
    }
    
    $SQL = "UPDATE crm_opportunities SET " . implode(',', $setParts) . " WHERE id=" . $id . " AND is_archived=0";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        http_response_code(200);
        echo json_encode(array('error' => 'Failed to update stage'));
        exit;
    }
    
    // Fire automation trigger: opportunity_won or opportunity_lost or opportunity_stage_changed
    if ($stage) {
        if (stripos($stage['stage_name'], 'Won') !== false) {
            triggerAutomation($db, 'opportunity_won', 'opportunity', $id);
        } elseif (stripos($stage['stage_name'], 'Lost') !== false) {
            triggerAutomation($db, 'opportunity_lost', 'opportunity', $id);
        } else {
            triggerAutomation($db, 'opportunity_stage_changed', 'opportunity', $id);
        }
    }
    
    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'archiveOpportunity' || $action === 'deleteOpportunity') {
    // Keep the legacy action name compatible, but never physically delete opportunities.
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid opportunity id'));
        exit;
    }

    $checkSQL = "SELECT id FROM crm_opportunities"
        . crm_scope_where(array('id=' . $id, 'is_archived=0', crm_scope_owner_clause('created_by')))
        . " LIMIT 1";
    $checkResult = DB_query($checkSQL, $db, '', '', false, false);
    if ($checkResult === false || DB_num_rows($checkResult) === 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Opportunity not found or you do not have permission to archive it'));
        exit;
    }

    $archivedBy = DB_escape_string($_SESSION['UserID'] ?? '');
    $SQL = "UPDATE crm_opportunities
            SET is_archived=1, archived_at=NOW(), archived_by='" . $archivedBy . "', updated_at=NOW()
            WHERE id=" . $id . " AND is_archived=0";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('archiveOpportunity update failed', array('id' => $id, 'errno' => DB_error_no($db), 'error' => DB_error_msg($db)));
        http_response_code(200);
        echo json_encode(array('error' => 'Failed to archive opportunity'));
        exit;
    }
    echo json_encode(array('ok' => true, 'id' => $id, 'archived' => true));
    exit;
}

if ($action === 'listPipelineStages') {
    $SQL = "SELECT * FROM crm_pipeline_stages ORDER BY stage_order";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $stages = array();
    while ($row = DB_fetch_array($Result)) {
        $stages[] = $row;
    }
    echo json_encode(array('data' => $stages));
    exit;
}

if ($action === 'getPipelineStats') {
    $ownerClause = crm_scope_owner_clause('o.created_by');
    $dateConditions = crm_opportunity_date_conditions('o');
    if (isset($dateConditions['error'])) {
        echo json_encode(array('error' => $dateConditions['error']));
        exit;
    }
    $joinCondition = 's.id = o.pipeline_stage_id AND o.is_archived=0';
    if ($ownerClause !== '') {
        $joinCondition .= ' AND ' . $ownerClause;
    }
    if (!empty($dateConditions)) {
        $joinCondition .= ' AND ' . implode(' AND ', $dateConditions);
    }
    $SQL = "SELECT s.id, s.stage_name, s.probability, s.stage_order,
            COUNT(o.id) as opportunity_count,
            COALESCE(SUM(o.expected_value), 0) as total_value,
            COALESCE(SUM(CASE WHEN o.pipeline_stage_id = s.id THEN o.expected_value ELSE 0 END), 0) as stage_value
            FROM crm_pipeline_stages s
            LEFT JOIN crm_opportunities o ON $joinCondition
            GROUP BY s.id, s.stage_name, s.probability, s.stage_order
            ORDER BY s.stage_order";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $stats = array();
    while ($row = DB_fetch_array($Result)) {
        $stats[] = $row;
    }

    // Summary totals cover every active opportunity matching the ownership scope
    // and the selected date range; they are not calculated from rendered cards.
    $summaryWhere = crm_scope_where(array_merge(
        array('o.is_archived=0', crm_scope_owner_clause('o.created_by')),
        $dateConditions
    ));
    $summarySQL = "SELECT
                       COUNT(*) AS total_deals,
                       COALESCE(SUM(o.expected_value), 0) AS pipeline_value,
                       COALESCE(SUM(o.expected_value * COALESCE(o.probability, 50) / 100), 0) AS expected_value,
                       COALESCE(AVG(COALESCE(o.probability, 50)), 0) AS average_probability
                   FROM crm_opportunities o
                   $summaryWhere";
    $summaryResult = DB_query($summarySQL, $db, '', '', false, false);
    $summary = array(
        'total_deals' => 0,
        'pipeline_value' => 0,
        'expected_value' => 0,
        'average_probability' => 0
    );
    if ($summaryResult !== false && ($summaryRow = DB_fetch_array($summaryResult))) {
        $summary = array(
            'total_deals' => (int)$summaryRow['total_deals'],
            'pipeline_value' => (float)$summaryRow['pipeline_value'],
            'expected_value' => (float)$summaryRow['expected_value'],
            'average_probability' => (float)$summaryRow['average_probability']
        );
    }

    // Closed-won value is based on the recorded closed_value. Fall back to
    // expected_value for older Won opportunities whose closed_value is NULL.
    $wonWhere = crm_scope_where(array_merge(
        array("LOWER(s.stage_name) LIKE '%won%'", 'o.is_archived=0', crm_scope_owner_clause('o.created_by')),
        $dateConditions
    ));
    $wonSQL = "SELECT COALESCE(SUM(COALESCE(o.closed_value, o.expected_value, 0)), 0) AS won_business_value
               FROM crm_opportunities o
               INNER JOIN crm_pipeline_stages s ON s.id = o.pipeline_stage_id
               $wonWhere";
    $wonResult = DB_query($wonSQL, $db, '', '', false, false);
    $wonBusinessValue = 0;
    if ($wonResult !== false && ($wonRow = DB_fetch_array($wonResult))) {
        $wonBusinessValue = (float)$wonRow['won_business_value'];
    }

    echo json_encode(array(
        'data' => $stats,
        'summary' => $summary,
        'won_business_value' => $wonBusinessValue
    ));
    exit;
}

function crm_communications_report_query($db, $fromDate, $toDate)
{
    $conditions = array();
    if ($fromDate !== '') {
        $conditions[] = "c.posting_date >= '" . DB_escape_string($fromDate) . "'";
    }
    if ($toDate !== '') {
        $conditions[] = "c.posting_date <= '" . DB_escape_string($toDate) . "'";
    }
    $scopeClause = crm_scope_owner_clause('c.created_by');
    if ($scopeClause !== '') {
        $conditions[] = $scopeClause;
    }
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $sql = "SELECT
                c.id, c.posting_date, c.created_at, c.communication_type, c.direction, c.subject, c.content,
                c.from_email, c.to_email, c.from_phone, c.to_phone, c.duration_seconds,
                c.outcome, c.result, c.next_action, c.next_followup,
                c.expected_business_value, c.created_by,
                COALESCE(NULLIF(u.realname, ''), NULLIF(c.created_by, ''), 'Unknown (legacy record)') AS logged_by,
                c.lead_id, l.company_name AS lead_company, l.contact_name AS lead_contact,
                l.email AS lead_email, l.phone AS lead_phone, s.sector_name AS lead_sector,
                c.opportunity_id, o.opportunity_name,
                o.expected_value AS opportunity_expected_value,
                comm_stage.stage_name AS logged_pipeline_stage,
                current_stage.stage_name AS current_opportunity_stage,
                c.contact_id, nc.Company AS linked_contact_company,
                c.task_id, c.attachments, c.metadata
            FROM crm_communications c
            LEFT JOIN crm_leads l ON l.id = c.lead_id
            LEFT JOIN crm_sectors s ON s.id = l.sector_id
            LEFT JOIN crm_opportunities o ON o.id = c.opportunity_id
            LEFT JOIN crm_pipeline_stages comm_stage ON comm_stage.id = c.pipeline_stage_id
            LEFT JOIN crm_pipeline_stages current_stage ON current_stage.id = o.pipeline_stage_id
            LEFT JOIN newcontacts nc ON nc.pkey = c.contact_id
            LEFT JOIN www_users u ON BINARY u.userid = BINARY c.created_by
            " . $where . "
            ORDER BY c.posting_date DESC, c.created_at DESC, c.id DESC";
    return DB_query($sql, $db, '', '', false, false);
}

function crm_valid_report_date($value)
{
    if ($value === '') {
        return true;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

// ============================================
// COMMUNICATIONS API
// ============================================

if ($action === 'communicationsReport' || $action === 'exportCommunicationsExcel') {
    $fromDate = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
    $toDate = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';
    if (!crm_valid_report_date($fromDate) || !crm_valid_report_date($toDate)) {
        echo json_encode(array('error' => 'Dates must use YYYY-MM-DD format'));
        exit;
    }
    if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
        echo json_encode(array('error' => 'The start date cannot be after the end date'));
        exit;
    }

    $reportResult = crm_communications_report_query($db, $fromDate, $toDate);
    if ($reportResult === false) {
        log_api_error('communications report query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db)));
        echo json_encode(array('error' => 'Unable to retrieve communication records'));
        exit;
    }

    if ($action === 'communicationsReport') {
        $rows = array();
        while ($row = DB_fetch_array($reportResult)) {
            $rows[] = $row;
        }
        echo json_encode(array('data' => $rows, 'count' => count($rows)));
        exit;
    }

    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!file_exists($autoload)) {
        echo json_encode(array('error' => 'Excel export unavailable: PhpSpreadsheet autoloader was not found'));
        exit;
    }
    require_once $autoload;
    if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        echo json_encode(array('error' => 'Excel export unavailable: PhpSpreadsheet is not installed'));
        exit;
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Communications');
    $headers = array(
        'Log ID', 'Posting Date', 'Recorded At', 'Communication Type', 'Direction', 'Subject', 'Full Details',
        'Lead / Company', 'Lead Contact', 'Lead Email', 'Lead Phone', 'Sector',
        'Opportunity', 'Expected Business Value (Log)', 'Opportunity Expected Value',
        'Stage at Time of Log', 'Current Opportunity Stage',
        'Contact ID', 'Linked Contact / Company', 'Task ID',
        'From Email', 'To Email', 'From Phone', 'To Phone',
        'Duration (Seconds)', 'Outcome', 'Result', 'Next Action', 'Next Follow-up',
        'Logged By', 'Attachments (JSON)', 'Metadata (JSON)'
    );
    foreach ($headers as $column => $heading) {
        $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column + 1) . '1';
        $sheet->setCellValue($cell, $heading);
    }
    $rowNumber = 2;
    while ($row = DB_fetch_array($reportResult)) {
        $values = array(
            $row['id'], $row['posting_date'], $row['created_at'], $row['communication_type'], $row['direction'],
            $row['subject'], $row['content'], $row['lead_company'],
            $row['lead_contact'], $row['lead_email'], $row['lead_phone'], $row['lead_sector'],
            $row['opportunity_name'], $row['expected_business_value'],
            $row['opportunity_expected_value'], $row['logged_pipeline_stage'],
            $row['current_opportunity_stage'], $row['contact_id'], $row['linked_contact_company'],
            $row['task_id'], $row['from_email'], $row['to_email'], $row['from_phone'],
            $row['to_phone'], $row['duration_seconds'], $row['outcome'], $row['result'],
            $row['next_action'], $row['next_followup'], $row['logged_by'],
            $row['attachments'], $row['metadata']
        );
        foreach ($values as $column => $value) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column + 1) . $rowNumber;
            $textValue = ($value === null) ? '' : (string)$value;
            if ($textValue !== '' && preg_match('/^[=+@\-]/', $textValue)) {
                $textValue = "'" . $textValue;
            }
            $sheet->setCellValueExplicit($cell, $textValue, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $rowNumber++;
    }
    $lastRow = max(1, $rowNumber - 1);
    $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
    $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
    $sheet->getStyle('A1:' . $lastColumn . '1')->getAlignment()->setWrapText(true);
    $sheet->freezePane('A2');
    $sheet->setAutoFilter('A1:' . $lastColumn . $lastRow);
    foreach (range(1, count($headers)) as $column) {
        $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
    }
    $sheet->getColumnDimension('F')->setWidth(60);
    $sheet->getColumnDimension('AD')->setWidth(45);
    $sheet->getColumnDimension('AF')->setWidth(45);
    $filename = 'communications_report_' . date('Ymd_His') . '.xlsx';
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// ============================================
/* DAMARIS: quotation request intake and ERP quote linking.
 * CRM stores the request and a pointer to the ERP quotation only.
 */
/* Return the next CRM quotation-request reference for display only.
 * GetTempNextNo() reads systypes_1 without incrementing the stored sequence.
 */
if ($action === 'previewQuotationRequestNumber') {
    $typeResult = DB_query("SELECT typename FROM systypes_1 WHERE typeid=27 LIMIT 1", $db, '', '', false, false);
    if ($typeResult === false || DB_num_rows($typeResult) === 0) {
        http_response_code(500);
        echo json_encode(array('error'=>'CRM quotation request numbering is not configured. Apply the transaction type 27 migration.'));
        exit;
    }
    $typeRow = DB_fetch_array($typeResult);
    if (trim((string)$typeRow['typename']) !== 'CRM Quotation Request') {
        http_response_code(409);
        echo json_encode(array('error'=>'Transaction type 27 is assigned to a different transaction. Resolve the systypes_1 configuration before continuing.'));
        exit;
    }
    $previewRef = GetTempNextNo(27);
    if ($previewRef === null || trim((string)$previewRef) === '') {
        http_response_code(500);
        echo json_encode(array('error'=>'Unable to preview the next quotation request reference.'));
        exit;
    }
    echo json_encode(array('data'=>array('request_ref'=>$previewRef)));
    exit;
}

if ($action === 'listQuotationRequests') {
    $opportunityId = isset($_GET['opportunity_id']) ? (int)$_GET['opportunity_id'] : 0;
    $conditions = array(crm_scope_owner_or_assignee_clause('qr.requested_by', 'qr.assigned_to'));
    if ($opportunityId > 0) {
        $conditions[] = 'qr.opportunity_id=' . $opportunityId;
    }
    $contactId = isset($_GET['contact_id']) ? (int)$_GET['contact_id'] : 0;
    if ($contactId > 0) {
        $conditions[] = 'qr.contact_id=' . $contactId;
    }
    $linkedOnly = isset($_GET['linked_only']) && (string)$_GET['linked_only'] === '1';
    if ($linkedOnly) {
        $conditions[] = 'qr.erp_quote_entryno IS NOT NULL';
    }
    $SQL = "SELECT qr.*, o.opportunity_name,
                   COALESCE(NULLIF(l.company_name,''), NULLIF(n.Company,''), '') AS customer_name,
                   COALESCE(NULLIF(ru.realname,''), qr.requested_by) AS requested_by_name,
                   COALESCE(NULLIF(au.realname,''), NULLIF(qr.assigned_to,''), 'Unassigned') AS assigned_to_name,
                   sh.documentno AS live_erp_quote_documentno,
                   sh.docdate AS live_erp_quote_date,
                   sh.customername AS live_erp_customer_name,
                   sh.currencycode AS live_erp_currency,
                   sh.status AS live_erp_quote_status
            FROM crm_quotation_requests qr
            INNER JOIN crm_opportunities o ON o.id=qr.opportunity_id
            LEFT JOIN crm_leads l ON l.id=qr.lead_id
            LEFT JOIN newcontacts n ON n.pkey=qr.contact_id
            LEFT JOIN www_users ru ON BINARY ru.userid = BINARY qr.requested_by
            LEFT JOIN www_users au ON BINARY au.userid = BINARY qr.assigned_to
            LEFT JOIN salesheader sh ON sh.entryno=qr.erp_quote_entryno AND sh.documenttype=54"
            . crm_scope_where($conditions) . "
            ORDER BY qr.created_at DESC, qr.id DESC LIMIT 250";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('listQuotationRequests failed', array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db)));
        echo json_encode(array('error'=>'Unable to load quotation requests'));
        exit;
    }
    $rows = array();
    while ($row = DB_fetch_array($Result)) {
        $row['id'] = (int)$row['id'];
        $row['opportunity_id'] = (int)$row['opportunity_id'];
        $row['debtor_pkey'] = $row['debtor_pkey'] === null ? null : (string)$row['debtor_pkey'];
        $rows[] = $row;
    }
    echo json_encode(array('data'=>$rows));
    exit;
}

/**
 * Create the Accounting debtor for a CRM contact when it has no debtor link.
 * Must be called inside the quotation-request transaction.
 */
function crm_create_debtor_for_quotation($db, $customerName, $contactName, $email, $phone, $city, $country, $currency) {
    $customerName = trim((string)$customerName);
    $currency = trim((string)$currency);
    if ($customerName === '' || $currency === '') {
        throw new Exception('The CRM customer name and selected currency are required to create an ERP debtor.');
    }

    $currencySql = "SELECT currabrev FROM currencies WHERE currabrev='" . DB_escape_string($currency) . "' LIMIT 1";
    $currencyResult = DB_query($currencySql, $db, '', '', false, false);
    if ($currencyResult === false || DB_num_rows($currencyResult) !== 1) {
        throw new Exception('The selected customer currency is not configured in SmartERPLIMS.');
    }

    // The Accounting customer-maintenance screen uses the first configured
    // posting group. Keep that same rule; do not introduce a separate default.
    $postingResult = DB_query("SELECT code FROM postinggroups LIMIT 1", $db, '', '', false, false);
    if ($postingResult === false || DB_num_rows($postingResult) < 1) {
        throw new Exception('No customer posting group is configured in SmartERPLIMS.');
    }
    $postingRow = DB_fetch_array($postingResult);
    $postingGroup = trim((string)$postingRow['code']);
    if ($postingGroup === '') {
        throw new Exception('The first Accounting customer posting group has an empty code.');
    }

    // Preserve the ERP's established Triger_debtors item-code convention.
    $countResult = DB_query("SELECT COUNT(*) AS total FROM debtors", $db, '', '', false, false);
    if ($countResult === false) {
        throw new Exception('Unable to allocate an Accounting customer code.');
    }
    $countRow = DB_fetch_array($countResult);
    $number = (int)$countRow['total'];
    $prefix = 'Dr' . substr($customerName, 0, 2);
    $itemCode = '';
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $suffix = str_pad((string)($number + $attempt), 4, '0', STR_PAD_LEFT);
        $candidate = $prefix . $suffix;
        $check = DB_query("SELECT pkey FROM debtors WHERE itemcode='" . DB_escape_string($candidate) . "' LIMIT 1", $db, '', '', false, false);
        if ($check !== false && DB_num_rows($check) === 0) {
            $itemCode = $candidate;
            break;
        }
    }
    if ($itemCode === '') {
        throw new Exception('Unable to generate a unique Accounting customer code.');
    }

    $safe = array(
        'itemcode' => DB_escape_string($itemCode),
        'contact' => DB_escape_string((string)$contactName),
        'customer' => DB_escape_string($customerName),
        'email' => DB_escape_string((string)$email),
        'phone' => DB_escape_string((string)$phone),
        'city' => DB_escape_string((string)$city),
        'country' => DB_escape_string((string)$country),
        'currency' => DB_escape_string($currency),
        'posting' => DB_escape_string($postingGroup)
    );
    $insert = "INSERT INTO debtors
        (itemcode, contact, creditlimit, customer, middlen, phone, fax, company, altcontact, email,
         city, country, inactive, postcode, curr_cod, customerposting, salesman)
        VALUES ('{$safe['itemcode']}', '{$safe['contact']}', 30, '{$safe['customer']}', '',
                '{$safe['phone']}', '', '', '', '{$safe['email']}',
                '{$safe['city']}', '{$safe['country']}', 0, '', '{$safe['currency']}',
                '{$safe['posting']}', '')";
    if (DB_query($insert, $db, '', '', false, false) === false) {
        throw new Exception('Accounting debtor creation failed: ' . DB_error_msg($db));
    }
    $idResult = DB_query("SELECT pkey FROM debtors WHERE itemcode='" . $safe['itemcode'] . "' LIMIT 1", $db, '', '', false, false);
    $idRow = $idResult !== false ? DB_fetch_array($idResult) : false;
    if (!$idRow || (int)$idRow['pkey'] <= 0) {
        throw new Exception('The new Accounting debtor was created but its primary key could not be retrieved.');
    }
    return (int)$idRow['pkey'];
}

if ($action === 'listQuotationCurrencies') {
    $result = DB_query("SELECT currency, currabrev FROM currencies ORDER BY currency", $db, '', '', false, false);
    if ($result === false) {
        http_response_code(500);
        echo json_encode(array('error'=>'Unable to load Accounting currencies.'));
        exit;
    }
    $rows = array();
    while ($row = DB_fetch_array($result)) {
        $rows[] = array('code'=>trim((string)$row['currabrev']), 'name'=>trim((string)$row['currency']));
    }
    echo json_encode(array('data'=>$rows));
    exit;
}

if ($action === 'saveQuotationRequest') {
    $opportunityId = isset($_POST['opportunity_id']) ? (int)$_POST['opportunity_id'] : 0;
    $requestDate = trim((string)($_POST['request_date'] ?? date('Y-m-d')));
    $description = trim((string)($_POST['scope_description'] ?? ''));
    $currency = strtoupper(trim((string)($_POST['currency_code'] ?? '')));
    $user = crm_user_id();
    $dateCheck = DateTime::createFromFormat('!Y-m-d', $requestDate);
    if ($opportunityId <= 0 || $user === '' || !$dateCheck || $dateCheck->format('Y-m-d') !== $requestDate || $description === '' || strlen($description) > 10000 || $currency === '') {
        http_response_code(400);
        echo json_encode(array('error'=>'Select an opportunity and currency, enter a valid request date and describe the quotation scope.'));
        exit;
    }

    $opportunitySQL = "SELECT o.id, o.lead_id, o.contact_id, o.assigned_to, o.opportunity_name,
                              l.debtor_pkey AS lead_debtor_pkey, l.company_name AS lead_company,
                              l.contact_name AS lead_contact, l.email AS lead_email,
                              l.phone AS lead_phone, l.city AS lead_city, l.country AS lead_country,
                              n.debtor_pkey AS contact_debtor_pkey, n.Company AS contact_company
                       FROM crm_opportunities o
                       LEFT JOIN crm_leads l ON l.id=o.lead_id
                       LEFT JOIN newcontacts n ON n.pkey=o.contact_id"
                       . crm_scope_where(array('o.id='.$opportunityId, 'o.is_archived=0', crm_scope_owner_clause('o.created_by')))
                       . ' LIMIT 1';
    $opportunityResult = DB_query($opportunitySQL, $db, '', '', false, false);
    if ($opportunityResult === false || DB_num_rows($opportunityResult) === 0) {
        http_response_code(404);
        echo json_encode(array('error'=>'Opportunity not found or outside your CRM access scope.'));
        exit;
    }
    $opportunity = DB_fetch_array($opportunityResult);
    $leadDebtor = trim((string)($opportunity['lead_debtor_pkey'] ?? ''));
    $contactDebtor = trim((string)($opportunity['contact_debtor_pkey'] ?? ''));
    if ($leadDebtor !== '' && $contactDebtor !== '' && $leadDebtor !== $contactDebtor) {
        http_response_code(409);
        echo json_encode(array('error'=>'The opportunity lead and customer contact point to different ERP debtor accounts.'));
        exit;
    }

    $contactId = (int)($opportunity['contact_id'] ?? 0);
    $customerName = trim((string)($opportunity['contact_company'] ?? ''));
    if ($customerName === '') $customerName = trim((string)($opportunity['lead_company'] ?? ''));
    if ($customerName === '') {
        http_response_code(400);
        echo json_encode(array('error'=>'The opportunity must have a CRM customer contact or lead company before a quotation request can be submitted.'));
        exit;
    }
    $contactName = trim((string)($opportunity['lead_contact'] ?? ''));
    $email = trim((string)($opportunity['lead_email'] ?? ''));
    $phone = trim((string)($opportunity['lead_phone'] ?? ''));
    $city = trim((string)($opportunity['lead_city'] ?? ''));
    $country = trim((string)($opportunity['lead_country'] ?? ''));
    $safeUser = DB_escape_string($user);
    $safeDescription = DB_escape_string($description);
    $safeDate = DB_escape_string($requestDate);
    $safeCurrency = DB_escape_string($currency);
    $assignedTo = trim((string)($opportunity['assigned_to'] ?? ''));
    $assignedSql = $assignedTo === '' ? 'NULL' : "'" . DB_escape_string($assignedTo) . "'";

    if (!$db->begin_transaction()) {
        echo json_encode(array('error'=>'Unable to start the quotation request transaction.'));
        exit;
    }

    try {
        $debtorPkey = $leadDebtor !== '' ? (int)$leadDebtor : ($contactDebtor !== '' ? (int)$contactDebtor : 0);
        if ($debtorPkey <= 0) {
            $debtorPkey = crm_create_debtor_for_quotation($db, $customerName, $contactName, $email, $phone, $city, $country, $currency);
        }

        // The CRM contact is the canonical link used by customer workspaces.
        // If this opportunity originated from a lead without a contact, create
        // the minimal contact record and attach the newly-created debtor to it.
        if ($contactId <= 0) {
            $existingContact = DB_query("SELECT pkey FROM newcontacts WHERE debtor_pkey=".$debtorPkey." LIMIT 1", $db, '', '', false, false);
            $existingContactRow = $existingContact !== false ? DB_fetch_array($existingContact) : false;
            if ($existingContactRow) {
                $contactId = (int)$existingContactRow['pkey'];
            } else {
                $safeCompany = DB_escape_string($customerName);
                $safeOwner = DB_escape_string($user);
                $contactInsert = "INSERT INTO newcontacts (Company, owner, debtor_pkey)
                                  VALUES ('".$safeCompany."', '".$safeOwner."', ".$debtorPkey.")";
                if (DB_query($contactInsert, $db, '', '', false, false) === false) {
                    throw new Exception('The ERP debtor was created but the CRM contact could not be linked: ' . DB_error_msg($db));
                }
                $contactId = (int)crm_last_insert_id($db, 0);
            }
            if ($contactId <= 0) throw new Exception('Unable to retrieve the CRM contact linked to the ERP debtor.');
            if (DB_query("UPDATE crm_opportunities SET contact_id=".$contactId." WHERE id=".$opportunityId, $db, '', '', false, false) === false) {
                throw new Exception('Unable to attach the CRM contact to the opportunity.');
            }
        } elseif ($contactDebtor === '') {
            if (DB_query("UPDATE newcontacts SET debtor_pkey=".$debtorPkey." WHERE pkey=".$contactId." AND (debtor_pkey IS NULL OR debtor_pkey=0)", $db, '', '', false, false) === false) {
                throw new Exception('Unable to link the new ERP debtor to the CRM contact: ' . DB_error_msg($db));
            }
            $verify = DB_query("SELECT debtor_pkey FROM newcontacts WHERE pkey=".$contactId." LIMIT 1", $db, '', '', false, false);
            $verifyRow = $verify !== false ? DB_fetch_array($verify) : false;
            if (!$verifyRow || (int)$verifyRow['debtor_pkey'] !== $debtorPkey) {
                throw new Exception('The CRM contact is already linked to a different ERP debtor.');
            }
        }

        $debtorCurrencyResult = DB_query("SELECT curr_cod FROM debtors WHERE pkey=".$debtorPkey." LIMIT 1", $db, '', '', false, false);
        $debtorCurrencyRow = $debtorCurrencyResult !== false ? DB_fetch_array($debtorCurrencyResult) : false;
        if (!$debtorCurrencyRow || trim((string)$debtorCurrencyRow['curr_cod']) === '') {
            throw new Exception('The linked Accounting debtor has no configured currency.');
        }
        $requestCurrency = DB_escape_string(trim((string)$debtorCurrencyRow['curr_cod']));

        $typeResult = DB_query("SELECT typename FROM systypes_1 WHERE typeid=27 LIMIT 1", $db, '', '', false, false);
        if ($typeResult === false || DB_num_rows($typeResult) === 0) {
            throw new Exception('CRM quotation request numbering is not configured. Apply the transaction type 27 migration.');
        }
        $typeRow = DB_fetch_array($typeResult);
        if (trim((string)$typeRow['typename']) !== 'CRM Quotation Request') {
            throw new Exception('Transaction type 27 is assigned to a different transaction.');
        }
        $requestRef = GetNextTransNo(27, $db);
        if ($requestRef === null || trim((string)$requestRef) === '') {
            throw new Exception('Unable to allocate the quotation request reference.');
        }
        $safeRequestRef = DB_escape_string($requestRef);
        $SQL = "INSERT INTO crm_quotation_requests
                (request_ref, opportunity_id, lead_id, contact_id, debtor_pkey, curr_cod, requested_by, assigned_to, request_date, scope_description, status)
                VALUES ('".$safeRequestRef."', ".$opportunityId.",
                        ".((int)$opportunity['lead_id'] > 0 ? (int)$opportunity['lead_id'] : 'NULL').",
                        ".$contactId.", ".$debtorPkey.", '".$requestCurrency."', '".$safeUser."', ".$assignedSql.",
                        '".$safeDate."', '".$safeDescription."', 'submitted')";
        if (DB_query($SQL, $db, '', '', false, false) === false) {
            throw new Exception('Unable to save quotation request: ' . DB_error_msg($db));
        }
        $requestId = (int)crm_last_insert_id($db, 0);
        if ($requestId <= 0) throw new Exception('Unable to retrieve the new quotation request ID.');

        $requestMessage = 'CRM quotation request ' . $requestRef . ' was submitted. Scope: ' . $description;
        if (!crm_chatter_log_event($db, $debtorPkey, $opportunityId,
            (int)($opportunity['lead_id'] ?? 0), $contactId,
            'crm:quotation_request:' . $requestId . ':created', 'quotation_request_created',
            'crm_quotation_request', (string)$requestId, $requestRef, $requestMessage, $user)) {
            throw new Exception('Unable to record the quotation request in CRM Chatter.');
        }
        if (!$db->commit()) throw new Exception('Unable to commit the quotation request.');
        echo json_encode(array('ok'=>true,'id'=>$requestId,'request_ref'=>$requestRef,'debtor_pkey'=>$debtorPkey));
        exit;
    } catch (Exception $e) {
        $db->rollback();
        log_api_error('saveQuotationRequest failed', array('error'=>$e->getMessage(),'opportunity_id'=>$opportunityId));
        http_response_code(400);
        echo json_encode(array('error'=>$e->getMessage()));
        exit;
    }
}

if ($action === 'updateQuotationRequestStatus') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status = trim((string)($_POST['status'] ?? ''));
    if ($id <= 0 || !in_array($status, array('submitted','in_progress','cancelled'), true)) {
        http_response_code(400);
        echo json_encode(array('error'=>'Invalid quotation request status.'));
        exit;
    }
    $scope = crm_scope_owner_or_assignee_clause('qr.requested_by', 'qr.assigned_to');
    $requestSQL = "SELECT qr.id, qr.erp_quote_entryno, qr.debtor_pkey, qr.opportunity_id, qr.lead_id, qr.contact_id, qr.request_ref, qr.status FROM crm_quotation_requests qr WHERE qr.id=".$id
        . ($scope !== '' ? ' AND '.$scope : '') . ' LIMIT 1';
    $requestResult = DB_query($requestSQL, $db, '', '', false, false);
    if ($requestResult === false || DB_num_rows($requestResult) === 0) {
        http_response_code(404);
        echo json_encode(array('error'=>'Quotation request not found or outside your access scope.'));
        exit;
    }
    $request = DB_fetch_array($requestResult);
    if (!empty($request['erp_quote_entryno'])) {
        http_response_code(409);
        echo json_encode(array('error'=>'The status is controlled by the linked ERP quotation and cannot be changed here.'));
        exit;
    }
    if ((string)$request['status'] === $status) {
        echo json_encode(array('ok'=>true));
        exit;
    }
    if (!$db->begin_transaction()) {
        echo json_encode(array('error'=>'Unable to start quotation request status update.'));
        exit;
    }
    $update = "UPDATE crm_quotation_requests SET status='".DB_escape_string($status)."' WHERE id=".$id;
    if (DB_query($update, $db, '', '', false, false) === false) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to update quotation request status.'));
        exit;
    }
    $statusMessage = 'CRM quotation request ' . $request['request_ref'] . ' status changed from ' . $request['status'] . ' to ' . $status . '.';
    if (!crm_chatter_log_event(
        $db,
        $request['debtor_pkey'],
        $request['opportunity_id'],
        $request['lead_id'],
        $request['contact_id'],
        'crm:quotation_request:' . $id . ':status:' . $request['status'] . ':' . $status . ':' . uniqid('', true),
        'quotation_request_status_changed',
        'crm_quotation_request',
        (string)$id,
        (string)$request['request_ref'],
        $statusMessage,
        crm_user_id()
    )) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to record the quotation request status in Chatter.'));
        exit;
    }
    if (!$db->commit()) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to commit quotation request status.'));
        exit;
    }
    echo json_encode(array('ok'=>true));
    exit;
}

if ($action === 'listErpQuotesForRequest') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        echo json_encode(array('error'=>'Missing quotation request ID.'));
        exit;
    }
    $scope = crm_scope_owner_or_assignee_clause('qr.requested_by', 'qr.assigned_to');
    $requestSQL = "SELECT qr.id, qr.debtor_pkey, qr.status, qr.erp_quote_entryno,
                          l.debtor_pkey AS lead_debtor_pkey,
                          n.debtor_pkey AS contact_debtor_pkey,
                          d.itemcode
                   FROM crm_quotation_requests qr
                   INNER JOIN crm_opportunities o ON o.id=qr.opportunity_id
                   LEFT JOIN crm_leads l ON l.id=o.lead_id
                   LEFT JOIN newcontacts n ON n.pkey=o.contact_id
                   LEFT JOIN debtors d ON d.pkey=COALESCE(qr.debtor_pkey, l.debtor_pkey, n.debtor_pkey)
                   WHERE qr.id=".$id.($scope !== '' ? ' AND '.$scope : '').' LIMIT 1';
    $requestResult = DB_query($requestSQL, $db, '', '', false, false);
    if ($requestResult === false || DB_num_rows($requestResult) === 0) {
        http_response_code(404);
        echo json_encode(array('error'=>'Quotation request not found or outside your access scope.'));
        exit;
    }
    $request = DB_fetch_array($requestResult);
    $storedDebtorPkey = trim((string)($request['debtor_pkey'] ?? ''));
    $leadDebtorPkey = trim((string)($request['lead_debtor_pkey'] ?? ''));
    $contactDebtorPkey = trim((string)($request['contact_debtor_pkey'] ?? ''));
    if ($storedDebtorPkey === '' && $leadDebtorPkey !== '' && $contactDebtorPkey !== '' && $leadDebtorPkey !== $contactDebtorPkey) {
        http_response_code(409);
        echo json_encode(array('error'=>'The opportunity lead and customer contact now point to different ERP debtor accounts. Resolve the mapping before linking a quotation.'));
        exit;
    }
    $resolvedDebtorPkey = $storedDebtorPkey !== '' ? $storedDebtorPkey : ($leadDebtorPkey !== '' ? $leadDebtorPkey : $contactDebtorPkey);
    if ($request['status'] === 'cancelled') {
        echo json_encode(array('data'=>array(),'error'=>'Cancelled quotation requests cannot be linked to ERP quotations.'));
        exit;
    }
    $customerCode = trim((string)($request['itemcode'] ?? ''));
    if ($customerCode === '') {
        echo json_encode(array('data'=>array(),'error'=>'Link this opportunity to an ERP debtor account before selecting an ERP quotation.'));
        exit;
    }
    $safeCode = DB_escape_string($customerCode);
    $duplicateCode = DB_query("SELECT COUNT(*) AS total FROM debtors WHERE itemcode='".$safeCode."'", $db, '', '', false, false);
    $duplicateRow = $duplicateCode ? DB_fetch_array($duplicateCode) : array('total'=>0);
    if ((int)$duplicateRow['total'] !== 1) {
        echo json_encode(array('data'=>array(),'error'=>'The ERP debtor account code is not unique. A quotation cannot be safely matched to this debtor.'));
        exit;
    }
    $SQL = "SELECT sh.entryno, sh.documentno, sh.docdate, sh.customername, sh.currencycode, sh.status
            FROM salesheader sh
            WHERE sh.documenttype=54 AND sh.customercode='".$safeCode."'
              AND NOT EXISTS (SELECT 1 FROM crm_quotation_requests linked
                              WHERE linked.erp_quote_entryno=sh.entryno AND linked.id<>".$id.")
            ORDER BY sh.docdate DESC, sh.entryno DESC LIMIT 100";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('listErpQuotesForRequest failed', array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db)));
        echo json_encode(array('error'=>'Unable to read ERP quotations.'));
        exit;
    }
    $rows = array();
    while ($row = DB_fetch_array($Result)) {
        $row['entryno'] = (int)$row['entryno'];
        $rows[] = $row;
    }
    echo json_encode(array('data'=>$rows));
    exit;
}

if ($action === 'linkErpQuotation') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $entryno = isset($_POST['erp_quote_entryno']) ? (int)$_POST['erp_quote_entryno'] : 0;
    if ($id <= 0 || $entryno <= 0) {
        http_response_code(400);
        echo json_encode(array('error'=>'Select a quotation request and ERP quotation.'));
        exit;
    }
    $scope = crm_scope_owner_or_assignee_clause('qr.requested_by', 'qr.assigned_to');
    $requestSQL = "SELECT qr.id, qr.debtor_pkey, qr.status, qr.erp_quote_entryno,
                          qr.opportunity_id, qr.lead_id, qr.contact_id, qr.request_ref, qr.scope_description, qr.requested_by, qr.assigned_to,
                          o.opportunity_name,
                          l.debtor_pkey AS lead_debtor_pkey,
                          n.debtor_pkey AS contact_debtor_pkey,
                          d.itemcode
                   FROM crm_quotation_requests qr
                   INNER JOIN crm_opportunities o ON o.id=qr.opportunity_id
                   LEFT JOIN crm_leads l ON l.id=o.lead_id
                   LEFT JOIN newcontacts n ON n.pkey=o.contact_id
                   LEFT JOIN debtors d ON d.pkey=COALESCE(qr.debtor_pkey, l.debtor_pkey, n.debtor_pkey)
                   WHERE qr.id=".$id.($scope !== '' ? ' AND '.$scope : '').' LIMIT 1';
    $requestResult = DB_query($requestSQL, $db, '', '', false, false);
    if ($requestResult === false || DB_num_rows($requestResult) === 0) {
        http_response_code(404);
        echo json_encode(array('error'=>'Quotation request not found or outside your access scope.'));
        exit;
    }
    $request = DB_fetch_array($requestResult);
    $storedDebtorPkey = trim((string)($request['debtor_pkey'] ?? ''));
    $leadDebtorPkey = trim((string)($request['lead_debtor_pkey'] ?? ''));
    $contactDebtorPkey = trim((string)($request['contact_debtor_pkey'] ?? ''));
    if ($storedDebtorPkey === '' && $leadDebtorPkey !== '' && $contactDebtorPkey !== '' && $leadDebtorPkey !== $contactDebtorPkey) {
        http_response_code(409);
        echo json_encode(array('error'=>'The opportunity lead and customer contact now point to different ERP debtor accounts. Resolve the mapping before linking a quotation.'));
        exit;
    }
    $resolvedDebtorPkey = $storedDebtorPkey !== '' ? $storedDebtorPkey : ($leadDebtorPkey !== '' ? $leadDebtorPkey : $contactDebtorPkey);
    if ($request['status'] === 'cancelled') {
        http_response_code(409);
        echo json_encode(array('error'=>'Cancelled quotation requests cannot be linked to ERP quotations.'));
        exit;
    }
    if (!empty($request['erp_quote_entryno']) && (int)$request['erp_quote_entryno'] !== $entryno) {
        http_response_code(409);
        echo json_encode(array('error'=>'This request is already linked to an ERP quotation. Remove or correct the existing link through an authorised correction process.'));
        exit;
    }
    $customerCode = trim((string)($request['itemcode'] ?? ''));
    if ($customerCode === '') {
        http_response_code(409);
        echo json_encode(array('error'=>'The quotation request has no mapped ERP debtor account.'));
        exit;
    }
    $safeCode = DB_escape_string($customerCode);
    $duplicateCode = DB_query("SELECT COUNT(*) AS total FROM debtors WHERE itemcode='".$safeCode."'", $db, '', '', false, false);
    $duplicateRow = $duplicateCode ? DB_fetch_array($duplicateCode) : array('total'=>0);
    if ((int)$duplicateRow['total'] !== 1) {
        http_response_code(409);
        echo json_encode(array('error'=>'The ERP debtor account code is not unique. The quotation cannot be safely linked.'));
        exit;
    }
    $quoteSQL = "SELECT entryno, documentno, customercode
                 FROM salesheader WHERE entryno=".$entryno." AND documenttype=54
                   AND customercode='".$safeCode."' LIMIT 1";
    $quoteResult = DB_query($quoteSQL, $db, '', '', false, false);
    if ($quoteResult === false || DB_num_rows($quoteResult) === 0) {
        http_response_code(404);
        echo json_encode(array('error'=>'The selected ERP quotation does not belong to the mapped debtor account.'));
        exit;
    }
    $quote = DB_fetch_array($quoteResult);
    $linkedElsewhere = DB_query("SELECT id FROM crm_quotation_requests WHERE erp_quote_entryno=".$entryno." AND id<>".$id." LIMIT 1", $db, '', '', false, false);
    if ($linkedElsewhere && DB_num_rows($linkedElsewhere) > 0) {
        http_response_code(409);
        echo json_encode(array('error'=>'This ERP quotation is already linked to another quotation request.'));
        exit;
    }
    if (!$db->begin_transaction()) {
        echo json_encode(array('error'=>'Unable to start the CRM-to-ERP quotation link transaction.'));
        exit;
    }
    $update = "UPDATE crm_quotation_requests
               SET debtor_pkey=COALESCE(debtor_pkey, ".(int)$resolvedDebtorPkey."),
                   erp_quote_entryno=".$entryno.",
                   erp_quote_documentno='".DB_escape_string($quote['documentno'])."',
                   erp_customercode='".$safeCode."', status='quoted'
               WHERE id=".$id;
    if (DB_query($update, $db, '', '', false, false) === false) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to link ERP quotation.'));
        exit;
    }

    $requestRef = (string)($request['request_ref'] ?? ('Request #' . $id));
    $requestScope = trim((string)($request['scope_description'] ?? ''));
    $opportunityName = trim((string)($request['opportunity_name'] ?? ''));
    $requester = trim((string)($request['requested_by'] ?? ''));
    $responsible = trim((string)($request['assigned_to'] ?? ''));
    $crmMessage = 'CRM quotation request ' . $requestRef . ' was linked to ERP quotation ' . $quote['documentno'] . '.'
        . ($opportunityName !== '' ? ' Opportunity: ' . $opportunityName . '.' : '')
        . ($requester !== '' ? ' Requested by: ' . $requester . '.' : '')
        . ($responsible !== '' ? ' Responsible marketer: ' . $responsible . '.' : '')
        . ($requestScope !== '' ? ' Original scope: ' . $requestScope : '');

    if (!crm_chatter_log_event(
        $db,
        $resolvedDebtorPkey,
        $request['opportunity_id'],
        $request['lead_id'],
        $request['contact_id'],
        'crm:quotation_request:' . $id . ':linked:' . $entryno,
        'quotation_request_linked_to_erp',
        'crm_quotation_request',
        (string)$id,
        $requestRef,
        $crmMessage,
        crm_user_id()
    )) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to record the quotation link in CRM Chatter.'));
        exit;
    }

    $erpMessage = 'CRM quotation request ' . $requestRef . ' handed over to Accounting and linked to quotation ' . $quote['documentno'] . '.'
        . ($opportunityName !== '' ? "\nOpportunity: " . $opportunityName : '')
        . ($requester !== '' ? "\nRequested by: " . $requester : '')
        . ($responsible !== '' ? "\nResponsible marketer: " . $responsible : '')
        . ($requestScope !== '' ? "\nOriginal requested scope: " . $requestScope : '');
    $erpUser = 'integration:crm';
    $erpHistory = $db->prepare("INSERT INTO erp_chatter_messages (document_type, document_entryno, message_type, message, created_by) VALUES (54, ?, 'system', ?, ?)");
    if (!$erpHistory) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to prepare the ERP Chatter handover entry.'));
        exit;
    }
    $erpHistory->bind_param('iss', $entryno, $erpMessage, $erpUser);
    $erpHistorySaved = $erpHistory->execute();
    $erpHistory->close();
    if (!$erpHistorySaved) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to record the CRM request in ERP Chatter.'));
        exit;
    }

    if (!$db->commit()) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to commit the CRM-to-ERP quotation link.'));
        exit;
    }
    echo json_encode(array('ok'=>true,'documentno'=>$quote['documentno']));
    exit;
}



/* Read-only Accounting customer financial visibility for SmartCRM payment follow-ups. */
if ($action === 'listCustomerPaymentData') {
    $debtorPkey = isset($_GET['debtor_pkey']) ? (int)$_GET['debtor_pkey'] : 0;
    if ($debtorPkey <= 0) {
        http_response_code(400);
        echo json_encode(array('error' => 'A valid ERP debtor reference is required.'));
        exit;
    }
    $debtorSQL = "SELECT pkey, itemcode, customer, curr_cod
                  FROM debtors WHERE pkey=" . $debtorPkey . " LIMIT 1";
    $debtorResult = DB_query($debtorSQL, $db, '', '', false, false);
    if ($debtorResult === false || DB_num_rows($debtorResult) === 0) {
        http_response_code(404);
        echo json_encode(array('error' => 'ERP customer account not found.'));
        exit;
    }
    $debtor = DB_fetch_array($debtorResult);
    $accountCode = DB_escape_string(trim((string)$debtor['itemcode']));
    if ($accountCode === '') {
        http_response_code(409);
        echo json_encode(array('error' => 'ERP customer account has no account code.'));
        exit;
    }

    $balanceSQL = "SELECT COALESCE(SUM(Grossamount),0) AS account_balance
                   FROM customerstatement WHERE Accountno='" . $accountCode . "'";
    $balanceResult = DB_query($balanceSQL, $db, '', '', false, false);
    if ($balanceResult === false) {
        log_api_error('customer payment balance query failed', array('debtor_pkey'=>$debtorPkey,'error'=>DB_error_msg($db)));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to read the ERP customer balance.'));
        exit;
    }
    $balanceRow = DB_fetch_array($balanceResult);
    $accountBalance = (float)$balanceRow['account_balance'];

    $invoiceSQL = "SELECT cs.Date AS invoice_date, cs.Documentno AS invoice_no,
                          cs.JournalNo AS journal_no, cs.Grossamount AS invoice_total,
                          sh.duedate AS due_date, sh.currencycode AS currency,
                          (cs.Grossamount + COALESCE((
                              SELECT SUM(ra.amount) FROM receiptsallocation ra
                              WHERE ra.itemcode=cs.Accountno
                                AND ra.invoiceno=cs.Documentno
                                AND ra.journalno=cs.JournalNo
                          ),0)) AS outstanding
                   FROM customerstatement cs
                   LEFT JOIN salesheader sh
                     ON sh.documentno=cs.Documentno
                    AND sh.customercode=cs.Accountno
                    AND sh.documenttype=10
                   WHERE cs.Accountno='" . $accountCode . "'
                     AND cs.Documenttype=10
                     AND cs.Grossamount>0
                   ORDER BY cs.Date DESC, cs.JournalNo DESC";
    $invoiceResult = DB_query($invoiceSQL, $db, '', '', false, false);
    if ($invoiceResult === false) {
        log_api_error('customer payment invoice query failed', array('debtor_pkey'=>$debtorPkey,'error'=>DB_error_msg($db),'sql'=>$invoiceSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to read ERP sales invoices.'));
        exit;
    }
    $invoices = array();
    $overdueTotal = 0.0;
    $openInvoiceTotal = 0.0;
    while ($row = DB_fetch_array($invoiceResult)) {
        $outstanding = (float)$row['outstanding'];
        $dueDate = trim((string)$row['due_date']);
        $isOpen = $outstanding > 0.005;
        $isOverdue = $isOpen && $dueDate !== '' && $dueDate !== '0000-00-00' && $dueDate < date('Y-m-d');
        if ($isOpen) $openInvoiceTotal += $outstanding;
        if ($isOverdue) $overdueTotal += $outstanding;
        $invoices[] = array(
            'invoice_date'=>$row['invoice_date'],
            'invoice_no'=>$row['invoice_no'],
            'journal_no'=>$row['journal_no'],
            'invoice_total'=>(float)$row['invoice_total'],
            'due_date'=>$dueDate,
            'currency'=>trim((string)$row['currency']) !== '' ? $row['currency'] : $debtor['curr_cod'],
            'outstanding'=>$outstanding,
            'is_overdue'=>$isOverdue
        );
    }

    $receiptSQL = "SELECT cs.Date AS receipt_date, cs.Documentno AS receipt_no,
                          cs.JournalNo AS receipt_journal,
                          ABS(cs.Grossamount) AS receipt_total,
                          ABS(COALESCE(SUM(ra.amount),0)) AS allocated_total,
                          GREATEST(ABS(cs.Grossamount)-ABS(COALESCE(SUM(ra.amount),0)),0) AS unallocated_total
                   FROM customerstatement cs
                   LEFT JOIN receiptsallocation ra
                     ON ra.itemcode=cs.Accountno
                    AND ra.receiptjournal=cs.JournalNo
                   WHERE cs.Accountno='" . $accountCode . "'
                     AND cs.Documenttype=12
                     AND cs.Grossamount<0
                   GROUP BY cs.Date, cs.Documentno, cs.JournalNo, cs.Grossamount
                   ORDER BY cs.Date DESC, cs.JournalNo DESC";
    $receiptResult = DB_query($receiptSQL, $db, '', '', false, false);
    if ($receiptResult === false) {
        log_api_error('customer payment receipt query failed', array('debtor_pkey'=>$debtorPkey,'error'=>DB_error_msg($db),'sql'=>$receiptSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to read ERP customer receipts.'));
        exit;
    }
    $receipts = array();
    while ($row = DB_fetch_array($receiptResult)) {
        $receipts[] = array(
            'receipt_date'=>$row['receipt_date'],
            'receipt_no'=>$row['receipt_no'],
            'receipt_journal'=>$row['receipt_journal'],
            'receipt_total'=>(float)$row['receipt_total'],
            'allocated_total'=>(float)$row['allocated_total'],
            'unallocated_total'=>(float)$row['unallocated_total']
        );
    }

    $followupSQL = "SELECT c.id, c.communication_type, c.subject, c.content,
                           c.direction, c.outcome, c.result, c.next_action,
                           c.next_followup, c.posting_date, c.created_at, c.created_by,
                           COALESCE(NULLIF(u.realname,''), c.created_by, 'Unknown') AS logged_by,
                           JSON_UNQUOTE(JSON_EXTRACT(c.metadata,'$.payment_followup.invoice_no')) AS invoice_no
                    FROM crm_communications c
                    LEFT JOIN www_users u ON BINARY u.userid=BINARY c.created_by
                    WHERE JSON_UNQUOTE(JSON_EXTRACT(c.metadata,'$.payment_followup.debtor_pkey'))='" . $debtorPkey . "'
                    ORDER BY c.posting_date DESC, c.created_at DESC, c.id DESC
                    LIMIT 100";
    $followupResult = DB_query($followupSQL, $db, '', '', false, false);
    if ($followupResult === false) {
        log_api_error('customer payment follow-up query failed', array('debtor_pkey'=>$debtorPkey,'error'=>DB_error_msg($db)));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to read marketer payment follow-ups.'));
        exit;
    }
    $followups = array();
    while ($row = DB_fetch_array($followupResult)) $followups[] = $row;

    echo json_encode(array(
        'customer'=>array(
            'debtor_pkey'=>(int)$debtor['pkey'],
            'account_code'=>$debtor['itemcode'],
            'customer_name'=>$debtor['customer'],
            'currency'=>$debtor['curr_cod']
        ),
        'summary'=>array(
            'account_balance'=>$accountBalance,
            'open_invoice_balance'=>$openInvoiceTotal,
            'overdue_invoice_balance'=>$overdueTotal
        ),
        'invoices'=>$invoices,
        'receipts'=>$receipts,
        'followups'=>$followups
    ));
    exit;
}

if ($action === 'savePaymentFollowup') {
    $debtorPkey = isset($_POST['debtor_pkey']) ? (int)$_POST['debtor_pkey'] : 0;
    $invoiceNo = trim((string)($_POST['invoice_no'] ?? ''));
    $invoiceJournal = trim((string)($_POST['invoice_journal'] ?? ''));
    $communicationType = trim((string)($_POST['communication_type'] ?? 'call'));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $contentValue = trim((string)($_POST['content'] ?? ''));
    $direction = trim((string)($_POST['direction'] ?? 'outbound'));
    $outcome = trim((string)($_POST['outcome'] ?? ''));
    $resultValue = trim((string)($_POST['result'] ?? ''));
    $nextAction = trim((string)($_POST['next_action'] ?? ''));
    $nextFollowup = trim((string)($_POST['next_followup'] ?? ''));
    $allowedTypes = array('call','email','meeting','note');
    if ($debtorPkey <= 0 || $subject === '' || strlen($subject)>255 ||
        !in_array($communicationType,$allowedTypes,true) ||
        !in_array($direction,array('inbound','outbound'),true) ||
        ($nextFollowup !== '' && !crm_valid_report_date($nextFollowup))) {
        http_response_code(400);
        echo json_encode(array('error'=>'Provide a valid customer, activity type, subject, direction and follow-up date.'));
        exit;
    }
    $debtorResult = DB_query("SELECT pkey,itemcode FROM debtors WHERE pkey=".$debtorPkey." LIMIT 1",$db,'','',false,false);
    if ($debtorResult === false || DB_num_rows($debtorResult)===0) {
        http_response_code(404);
        echo json_encode(array('error'=>'ERP customer account not found.'));
        exit;
    }
    $debtor = DB_fetch_array($debtorResult);
    $accountCode = DB_escape_string(trim((string)$debtor['itemcode']));
    if ($invoiceNo !== '' || $invoiceJournal !== '') {
        if ($invoiceNo === '' || $invoiceJournal === '') {
            http_response_code(400);
            echo json_encode(array('error'=>'Both invoice number and invoice journal reference are required.'));
            exit;
        }
        $invoiceCheck = DB_query(
            "SELECT JournalNo FROM customerstatement
             WHERE Accountno='".$accountCode."'
               AND Documenttype=10
               AND Documentno='".DB_escape_string($invoiceNo)."'
               AND JournalNo='".DB_escape_string($invoiceJournal)."'
             LIMIT 1",$db,'','',false,false
        );
        if ($invoiceCheck === false || DB_num_rows($invoiceCheck)===0) {
            http_response_code(404);
            echo json_encode(array('error'=>'The selected invoice does not belong to this ERP customer.'));
            exit;
        }
    }
    $contactResult = DB_query("SELECT MIN(pkey) AS contact_id FROM newcontacts WHERE debtor_pkey=".$debtorPkey,$db,'','',false,false);
    $contactRow = $contactResult ? DB_fetch_array($contactResult) : array('contact_id'=>null);
    $contactId = !empty($contactRow['contact_id']) ? (int)$contactRow['contact_id'] : null;
    $metadata = array('payment_followup'=>array(
        'debtor_pkey'=>$debtorPkey,
        'invoice_no'=>$invoiceNo,
        'invoice_journal'=>$invoiceJournal
    ));
    $metadataJson = json_encode($metadata);
    $user = DB_escape_string(crm_user_id());
    $safeSubject = DB_escape_string($subject);
    $safeContent = DB_escape_string($contentValue);
    $safeOutcome = DB_escape_string($outcome);
    $safeResult = DB_escape_string($resultValue);
    $safeNextAction = DB_escape_string($nextAction);
    $safeType = DB_escape_string($communicationType);
    $safeDirection = DB_escape_string($direction);
    $safeMetadata = DB_escape_string($metadataJson);
    $contactSql = $contactId ? (string)$contactId : 'NULL';
    $followupSql = $nextFollowup !== '' ? "'" . DB_escape_string($nextFollowup) . "'" : 'NULL';
    $sql = "INSERT INTO crm_communications
            (contact_id, communication_type, subject, content, direction, outcome,
             result, next_action, next_followup, metadata, created_by, posting_date, created_at)
            VALUES (".$contactSql.",'".$safeType."','".$safeSubject."','".$safeContent."',
                    '".$safeDirection."','".$safeOutcome."','".$safeResult."','".$safeNextAction."',
                    ".$followupSql.",'".$safeMetadata."','".$user."',CURDATE(),NOW())";
    if (DB_query($sql,$db,'','',false,false)===false) {
        log_api_error('savePaymentFollowup failed',array('debtor_pkey'=>$debtorPkey,'error'=>DB_error_msg($db),'sql'=>$sql));
        http_response_code(500);
        echo json_encode(array('error'=>'Unable to save the marketer payment follow-up.'));
        exit;
    }
    echo json_encode(array('ok'=>true,'id'=>(int)crm_last_insert_id($db),'debtor_pkey'=>$debtorPkey));
    exit;
}

if ($action === 'listCommunications') {
    $leadId = isset($_GET['lead_id']) ? (int)$_GET['lead_id'] : 0;
    $oppId = isset($_GET['opportunity_id']) ? (int)$_GET['opportunity_id'] : 0;
    $contactId = isset($_GET['contact_id']) ? (int)$_GET['contact_id'] : 0;
    $type = isset($_GET['type']) ? $_GET['type'] : '';
    
    if ($leadId <= 0 && $oppId <= 0 && $contactId <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Must provide lead_id, opportunity_id, or contact_id'));
        exit;
    }
    
    $entityParts = array();
    if ($leadId > 0) $entityParts[] = "c.lead_id=" . $leadId;
    if ($oppId > 0) $entityParts[] = "c.opportunity_id=" . $oppId;
    if ($contactId > 0) $entityParts[] = "c.contact_id=" . $contactId;
    $where = '(' . implode(' OR ', $entityParts) . ')';
    if ($type !== '') $where .= " AND c.communication_type='" . DB_escape_string($type) . "'";
    $scopeClause = crm_scope_owner_clause('c.created_by');
    if ($scopeClause !== '') $where .= " AND " . $scopeClause;
    $SQL = "SELECT c.*, s.stage_name AS pipeline_stage_name,
                   COALESCE(NULLIF(u.realname, ''), NULLIF(c.created_by, ''), 'Unknown (legacy record)') AS created_by_name
            FROM crm_communications c
            LEFT JOIN crm_pipeline_stages s ON s.id=c.pipeline_stage_id
            LEFT JOIN www_users u ON BINARY u.userid = BINARY c.created_by
            WHERE " . $where . " ORDER BY c.posting_date DESC, c.created_at DESC LIMIT 100";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $comms = array();
    while ($row = DB_fetch_array($Result)) {
        $comms[] = $row;
    }
    echo json_encode(array('data' => $comms));
    exit;
}

if ($action === 'getCommunication') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        echo json_encode(array('error' => 'Invalid communication id'));
        exit;
    }
    $scopeClause = crm_scope_owner_strict_clause('c.created_by');
    $SQL = "SELECT c.* FROM crm_communications c WHERE c.id=" . $id
        . ($scopeClause !== '' ? " AND " . $scopeClause : "") . " LIMIT 1";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false || DB_num_rows($Result) === 0) {
        echo json_encode(array('error' => 'Communication not found or you do not have access to edit it'));
        exit;
    }
    echo json_encode(array('data' => DB_fetch_array($Result)));
    exit;
}

if ($action === 'updateCommunication') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $postingDate = trim($_POST['posting_date'] ?? '');
    if ($id <= 0 || !crm_valid_report_date($postingDate) || $postingDate === '') {
        echo json_encode(array('error' => 'A valid communication ID and posting date are required'));
        exit;
    }
    $fields = array('communication_type','direction','subject','content','next_action','next_followup');
    $updates = array("posting_date='" . DB_escape_string($postingDate) . "'");
    foreach ($fields as $field) {
        $value = trim((string)($_POST[$field] ?? ''));
        if ($field === 'subject' && $value === '') {
            echo json_encode(array('error' => 'Subject is required'));
            exit;
        }
        if ($field === 'next_followup' && $value !== '' && !crm_valid_report_date($value)) {
            echo json_encode(array('error' => 'Next follow-up date must use YYYY-MM-DD format'));
            exit;
        }
        $updates[] = $field . ($value === '' && $field === 'next_followup' ? '=NULL' : "='" . DB_escape_string($value) . "'");
    }
    $scopeClause = crm_scope_owner_strict_clause('c.created_by');
    $checkSQL = "SELECT c.id FROM crm_communications c WHERE c.id=" . $id
        . ($scopeClause !== '' ? " AND " . $scopeClause : "") . " LIMIT 1";
    $checkResult = DB_query($checkSQL, $db, '', '', false, false);
    if ($checkResult === false || DB_num_rows($checkResult) === 0) {
        echo json_encode(array('error' => 'Communication not found or you do not have access to edit it'));
        exit;
    }
    $updateScope = crm_scope_owner_clause('created_by');
    $SQL = "UPDATE crm_communications SET " . implode(', ', $updates)
        . " WHERE id=" . $id . ($updateScope !== '' ? " AND " . $updateScope : "");
    if (DB_query($SQL, $db, '', '', false, false) === false) {
        log_api_error('updateCommunication failed', array('id' => $id, 'errno' => DB_error_no($db), 'error' => DB_error_msg($db)));
        echo json_encode(array('error' => 'Unable to update communication'));
        exit;
    }
    echo json_encode(array('ok' => true, 'id' => $id));
    exit;
}

if ($action === 'saveCommunication') {
    $postingDate = trim($_POST['posting_date'] ?? date('Y-m-d'));
    if ($postingDate === '' || !crm_valid_report_date($postingDate)) {
        echo json_encode(array('error' => 'Posting Date must use YYYY-MM-DD format'));
        exit;
    }
    $_POST['posting_date'] = $postingDate;
    $fields = array('lead_id','opportunity_id','contact_id','task_id','posting_date','communication_type','subject','content','direction','from_email','to_email','from_phone','to_phone','duration_seconds','outcome','result','next_action','next_followup','expected_business_value','pipeline_stage_id');
    $nullIfBlank = array('lead_id','opportunity_id','contact_id','task_id','duration_seconds','next_followup','expected_business_value','pipeline_stage_id');
    $enumDefaults = array('direction'=>'outbound','communication_type'=>'note');
    $data = array();
    foreach ($fields as $f) {
        $val = trim($_POST[$f] ?? '');
        if ($val === '' && in_array($f,$nullIfBlank,true)) $data[$f] = 'NULL';
        elseif ($val === '' && isset($enumDefaults[$f])) $data[$f] = DB_escape_string($enumDefaults[$f]);
        else $data[$f] = DB_escape_string($val);
    }

    $opportunityId = isset($_POST['opportunity_id']) ? (int)$_POST['opportunity_id'] : 0;
    $expectedSupplied = isset($_POST['expected_business_value']) && trim((string)$_POST['expected_business_value']) !== '';
    $stageSupplied = isset($_POST['pipeline_stage_id']) && trim((string)$_POST['pipeline_stage_id']) !== '';
    $expectedValue = $expectedSupplied ? trim((string)$_POST['expected_business_value']) : '';
    $stageId = $stageSupplied ? (int)$_POST['pipeline_stage_id'] : 0;
    if ($expectedSupplied && (!is_numeric($expectedValue) || (float)$expectedValue < 0)) {
        echo json_encode(array('error'=>'Expected Business Value must be a valid non-negative amount')); exit;
    }
    if (($expectedSupplied || $stageSupplied) && $opportunityId <= 0) {
        echo json_encode(array('error'=>'Pipeline value and stage require an associated opportunity')); exit;
    }
    if ($stageSupplied && $stageId <= 0) {
        echo json_encode(array('error'=>'Please select a valid pipeline stage')); exit;
    }

    $user = $_SESSION['UserID'] ?? '';
    $now = date('Y-m-d H:i:s');
    $stage = null;
    $oldStageId = 0;
    if (!$db->begin_transaction()) {
        echo json_encode(array('error'=>'Unable to start transaction; communication was not saved')); exit;
    }
    if ($opportunityId > 0) {
        $scopeClause = crm_scope_owner_clause('o.created_by');
        $checkSQL = "SELECT o.id,o.pipeline_stage_id FROM crm_opportunities o WHERE o.id=".$opportunityId
            . ($scopeClause !== '' ? " AND ".$scopeClause : "") . " FOR UPDATE";
        $check = DB_query($checkSQL,$db,'','',false,false);
        if ($check === false || DB_num_rows($check) === 0) {
            $db->rollback();
            echo json_encode(array('error'=>'Opportunity not found or you do not have access to update it')); exit;
        }
        $opp = DB_fetch_array($check);
        $oldStageId = (int)$opp['pipeline_stage_id'];
    }
    if ($stageSupplied) {
        $stageResult = DB_query("SELECT id,stage_name,probability FROM crm_pipeline_stages WHERE id=".$stageId." LIMIT 1",$db,'','',false,false);
        if ($stageResult === false || DB_num_rows($stageResult) === 0) {
            $db->rollback();
            echo json_encode(array('error'=>'Selected pipeline stage does not exist')); exit;
        }
        $stage = DB_fetch_array($stageResult);
    }

    $quoted = array();
    foreach ($data as $f=>$v) $quoted[] = ($v === 'NULL') ? 'NULL' : "'".$v."'";
    $cols = implode(',',array_keys($data)).", created_by, created_at";
    $vals = implode(',',$quoted).", '".DB_escape_string($user)."', '".DB_escape_string($now)."'";
    $SQL = "INSERT INTO crm_communications ($cols) VALUES ($vals)";
    $insert = DB_query($SQL,$db,'','',false,false);
    if ($insert === false) {
        $db->rollback();
        log_api_error('saveCommunication insert failed',array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db),'sql'=>$SQL));
        echo json_encode(array('error'=>'Failed to save communication: '.DB_error_msg($db))); exit;
    }
    $newId = crm_last_insert_id($db);

    if ($opportunityId > 0 && ($expectedSupplied || $stageSupplied)) {
        $set = array("updated_at=NOW()");
        if ($expectedSupplied) $set[] = "expected_value='".DB_escape_string($expectedValue)."'";
        if ($stageSupplied) {
            $set[] = "pipeline_stage_id=".$stageId;
            $set[] = "probability=".(int)$stage['probability'];
            if (stripos($stage['stage_name'],'Won') !== false) {
                $set[] = "actual_close_date=CURDATE()";
                $set[] = "closed_value=".($expectedSupplied ? "'".DB_escape_string($expectedValue)."'" : "expected_value");
            } elseif (stripos($stage['stage_name'],'Lost') !== false) {
                $set[] = "actual_close_date=CURDATE()";
            }
        }
        $updateSQL = "UPDATE crm_opportunities SET ".implode(',',$set)." WHERE id=".$opportunityId;
        if (DB_query($updateSQL,$db,'','',false,false) === false) {
            $db->rollback();
            log_api_error('saveCommunication opportunity update failed',array('opportunity_id'=>$opportunityId,'errno'=>DB_error_no($db),'error'=>DB_error_msg($db),'sql'=>$updateSQL));
            echo json_encode(array('error'=>'Communication and opportunity update failed; transaction rolled back')); exit;
        }
    }
    if (!empty($data['lead_id']) && $data['lead_id'] !== 'NULL') {
        if (DB_query("UPDATE crm_leads SET last_activity_at=NOW() WHERE id=".(int)$data['lead_id'],$db,'','',false,false) === false) {
            $db->rollback();
            echo json_encode(array('error'=>'Communication could not be completed because lead activity update failed')); exit;
        }
    }
    if (!$db->commit()) {
        $db->rollback();
        echo json_encode(array('error'=>'Unable to commit communication and opportunity changes')); exit;
    }
    if ($stageSupplied && $stage && $oldStageId !== $stageId) {
        if (stripos($stage['stage_name'],'Won') !== false) triggerAutomation($db,'opportunity_won','opportunity',$opportunityId);
        elseif (stripos($stage['stage_name'],'Lost') !== false) triggerAutomation($db,'opportunity_lost','opportunity',$opportunityId);
        else triggerAutomation($db,'opportunity_stage_changed','opportunity',$opportunityId);
    }
    echo json_encode(array('ok'=>true,'id'=>(int)$newId));
    exit;
}

// ============================================
// AUTOMATION API
// ============================================

if ($action === 'listAutomationRules') {
    $activeOnly = !isset($_GET['include_inactive']);
    $where = $activeOnly ? "WHERE is_active=1" : "";
    $SQL = "SELECT * FROM crm_automation_rules $where ORDER BY priority DESC, created_at DESC";
    $Result = DB_query($SQL, $db, '', '', false, false);
      $rules = array();
      while ($row = DB_fetch_array($Result)) {
          // mysqli returns every column as a string unless
          // MYSQLI_OPT_INT_AND_FLOAT_NATIVE is set, which it is not. Cast the
          // numeric fields so client-side strict comparisons (===) work.
          $row['id'] = (int)$row['id'];
          $row['priority'] = (int)$row['priority'];
          $row['is_active'] = (int)$row['is_active'];
          $row['trigger_conditions'] = json_decode($row['trigger_conditions'], true);
          $row['actions'] = json_decode($row['actions'], true);
          $rules[] = $row;
      }
      echo json_encode(array('data' => $rules));
      exit;
  }

  if ($action === 'getAutomationRule') {
      $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
      if ($id <= 0) {
          echo json_encode(array('error' => 'Missing rule id'));
          exit;
      }
      $SQL = "SELECT * FROM crm_automation_rules WHERE id=$id LIMIT 1";
      $Result = DB_query($SQL, $db, '', '', false, false);
      if ($Result === false) {
          log_api_error('getAutomationRule query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
          http_response_code(500);
          echo json_encode(array('error' => 'Database error while loading rule'));
          exit;
      }
      if ($row = DB_fetch_array($Result)) {
          $row['id'] = (int)$row['id'];
          $row['priority'] = (int)$row['priority'];
          $row['is_active'] = (int)$row['is_active'];
          $row['trigger_conditions'] = json_decode($row['trigger_conditions'], true);
          $row['actions'] = json_decode($row['actions'], true);
          echo json_encode(array('data' => $row));
          exit;
      }
      echo json_encode(array('error' => 'Rule not found'));
      exit;
  }

if ($action === 'saveAutomationRule') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $rule_name = DB_escape_string($_POST['rule_name'] ?? '');
    $trigger_type = DB_escape_string($_POST['trigger_type'] ?? '');
    $trigger_conditions = $_POST['trigger_conditions'] ?? null;
    $actions = $_POST['actions'] ?? null;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $priority = isset($_POST['priority']) ? (int)$_POST['priority'] : 0;
    
      $actionsArr = is_array($actions) ? $actions : json_decode($actions, true);

      if ($rule_name === '' || $trigger_type === '' || empty($actionsArr)) {
        echo json_encode(array('error' => 'Missing required: rule_name="' . $rule_name . '", trigger_type="' . $trigger_type . '", actions=' . (empty($actionsArr) ? 'empty' : 'present')));
        exit;
    }
    
    $conditionsJson = is_array($trigger_conditions) ? json_encode($trigger_conditions) : $trigger_conditions;
    if ($conditionsJson === null || trim((string)$conditionsJson) === '') {
        $conditionsJson = '{}';
    }
    $actionsJson = is_array($actions) ? json_encode($actions) : $actions;
    if ($actionsJson === null || trim((string)$actionsJson) === '') {
        $actionsJson = '[]';
    }
    
    if ($id > 0) {
        $SQL = "UPDATE crm_automation_rules SET 
                rule_name='$rule_name', trigger_type='$trigger_type',
                trigger_conditions='" . DB_escape_string($conditionsJson) . "',
                actions='" . DB_escape_string($actionsJson) . "',
                is_active=$is_active, priority=$priority
                WHERE id=" . $id;
        $Result = DB_query($SQL, $db, '', '', false, false);
        echo json_encode(array('ok' => true, 'id' => $id));
        exit;
    }
    
    $user = $_SESSION['UserID'] ?? '';
    $SQL = "INSERT INTO crm_automation_rules (rule_name, trigger_type, trigger_conditions, actions, is_active, priority, created_by)
            VALUES ('$rule_name', '$trigger_type', '" . DB_escape_string($conditionsJson) . "', '" . DB_escape_string($actionsJson) . "', $is_active, $priority, '" . DB_escape_string($user) . "')";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('saveAutomationRule INSERT failed', array('sql_error' => $db->error));
        echo json_encode(array('error' => 'Could not save rule: ' . $db->error));
        exit;
    }
    $newId = crm_last_insert_id($db);
    if ($newId <= 0) {
        log_api_error('saveAutomationRule INSERT returned no id', array('insert_id' => $newId));
        echo json_encode(array('error' => 'Rule saved but no id was returned'));
        exit;
    }
    echo json_encode(array('ok' => true, 'id' => $newId));
    exit;
}

  if ($action === 'toggleAutomationRule') {
      $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
      // Accept 1/0, "true"/"false", "yes"/"no", "on"/"off". A raw (int) cast
      // would turn the string "true" into 0, silently disabling the rule.
      $activeRaw = isset($_POST['active']) ? strtolower(trim((string)$_POST['active'])) : '1';
      $active = in_array($activeRaw, array('1', 'true', 'yes', 'on'), true) ? 1 : 0;
      if ($id <= 0) {
          http_response_code(200);
          echo json_encode(array('error' => 'Invalid id'));
          exit;
      }
      $SQL = "UPDATE crm_automation_rules SET is_active=" . ($active ? 1 : 0) . " WHERE id=" . $id;
      if (DB_query($SQL, $db, '', '', false, false) === false) {
          log_api_error('toggleAutomationRule update failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
          http_response_code(500);
          echo json_encode(array('error' => 'Database error while updating rule'));
          exit;
      }
      echo json_encode(array('ok' => true));
      exit;
  }

if ($action === 'deleteAutomationRule') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid id'));
        exit;
    }
    DB_query("DELETE FROM crm_automation_rules WHERE id=" . $id, $db, '', '', false, false);
    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'listAutomationTriggers') {
    $SQL = "SELECT * FROM crm_automation_triggers ORDER BY trigger_name";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $triggers = array();
    while ($row = DB_fetch_array($Result)) {
        $triggers[] = $row;
    }
    echo json_encode(array('data' => $triggers));
    exit;
}

// ============================================
// EMAIL TEMPLATES API
// ============================================

if ($action === 'listEmailTemplates') {
    $SQL = "SELECT * FROM crm_email_templates WHERE is_active=1 ORDER BY template_name";
    $Result = DB_query($SQL, $db, '', '', false, false);
    $templates = array();
    while ($row = DB_fetch_array($Result)) {
        $row['variables'] = json_decode($row['variables'], true);
        $templates[] = $row;
    }
    echo json_encode(array('data' => $templates));
    exit;
}

if ($action === 'saveEmailTemplate') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $template_name = DB_escape_string($_POST['template_name'] ?? '');
    $subject = DB_escape_string($_POST['subject'] ?? '');
    $body = DB_escape_string($_POST['body'] ?? '');
    $category = DB_escape_string($_POST['category'] ?? '');
    $variables = $_POST['variables'] ?? null;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if ($template_name === '' || $subject === '' || $body === '') {
        http_response_code(200);
        echo json_encode(array('error' => 'Missing required fields'));
        exit;
    }
    
    $varsJson = is_array($variables) ? json_encode($variables) : $variables;
    if ($varsJson === null || trim((string)$varsJson) === '') {
        $varsJson = '{}';
    }
    $user = $_SESSION['UserID'] ?? '';
    
    if ($template_name === '' || $subject === '' || $body === '') {
        http_response_code(200);
        echo json_encode(array('error' => 'Missing required fields: template_name, subject, or body'));
        exit;
    }
    
    $SQL = "INSERT INTO crm_email_templates (template_name, subject, body, category, variables, is_active, created_by)
            VALUES ('$template_name', '$subject', '$body', '$category', '" . DB_escape_string($varsJson) . "', $is_active, '$user')";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('saveEmailTemplate insert failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        echo json_encode(array('error' => 'Database error while saving template: ' . DB_error_msg($db)));
        exit;
    }
    $newId = crm_last_insert_id($db);
    echo json_encode(array('ok' => true, 'id' => (int)$newId));
    exit;
}

if ($action === 'deleteEmailTemplate') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
        http_response_code(200);
        echo json_encode(array('error' => 'Invalid id'));
        exit;
    }
    DB_query("DELETE FROM crm_email_templates WHERE id=" . $id, $db, '', '', false, false);
    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'saveSMTPConfig') {
    $host = DB_escape_string($_POST['host'] ?? '');
    $port = (int)($_POST['port'] ?? 587);
    $secure = DB_escape_string($_POST['secure'] ?? 'tls');
    $username = DB_escape_string($_POST['username'] ?? '');
    $password = DB_escape_string($_POST['password'] ?? '');
    $fromEmail = DB_escape_string($_POST['from_email'] ?? '');
    $fromName = DB_escape_string($_POST['from_name'] ?? 'SmartCRM');
    
    if ($host === '' || $username === '' || $password === '' || $fromEmail === '') {
        echo json_encode(array('error' => 'Missing required fields'));
        exit;
    }
    
    $config = "<?php\n";
    $config .= "// SMTP Configuration - Generated by SMTP Wizard\n";
    $config .= "\$smtp_config = array(\n";
    $config .= "    'host' => '$host',\n";
    $config .= "    'port' => $port,\n";
    $config .= "    'username' => '$username',\n";
    $config .= "    'password' => '$password',\n";
    $config .= "    'from_email' => '$fromEmail',\n";
    $config .= "    'from_name' => '$fromName',\n";
    $config .= "    'secure' => '$secure',\n";
    $config .= "    'debug' => false\n";
    $config .= ");\n";
    
    $result = file_put_contents(__DIR__ . '/smtp_config.php', $config);
    if ($result === false) {
        echo json_encode(array('error' => 'Failed to write config file'));
        exit;
    }
    
    echo json_encode(array('ok' => true));
    exit;
}

if ($action === 'testSMTP') {
    $host = $_POST['host'] ?? '';
    $port = (int)($_POST['port'] ?? 587);
    $secure = $_POST['secure'] ?? 'tls';
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if ($host === '' || $username === '' || $password === '') {
        echo json_encode(array('success' => false, 'message' => 'Missing required fields'));
        exit;
    }
    
    if (!function_exists('fsockopen')) {
        echo json_encode(array('success' => false, 'message' => 'fsockopen not available'));
        exit;
    }
    
    $errno = 0;
    $errstr = '';
    $timeout = 10;
    
    $connection = @fsockopen($host, $port, $errno, $errstr, $timeout);
    
    if (!$connection) {
        echo json_encode(array('success' => false, 'message' => "Cannot connect: $errstr ($errno)"));
        exit;
    }
    
    fclose($connection);
    echo json_encode(array('success' => true, 'message' => 'Connection successful!'));
    exit;
}

// ============================================
// DASHBOARD STATS API
// ============================================


/* Monthly sales KPI: ERP invoices remain the source of actual sales. */
if ($action === 'getSalesKpi') {
    $month = isset($_GET['month']) ? trim((string)$_GET['month']) : date('Y-m');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        http_response_code(400);
        echo json_encode(array('error' => 'Month must use YYYY-MM format.'));
        exit;
    }
    $monthDate = DateTime::createFromFormat('!Y-m-d', $month . '-01');
    if (!$monthDate || $monthDate->format('Y-m') !== $month) {
        http_response_code(400);
        echo json_encode(array('error' => 'Invalid performance month.'));
        exit;
    }
    $monthStart = $monthDate->format('Y-m-01');
    $monthEnd = $monthDate->modify('+1 month')->format('Y-m-01');
    $safeMonthStart = DB_escape_string($monthStart);
    $safeMonthEnd = DB_escape_string($monthEnd);

    $functionalCurrency = isset($_SESSION['CompanyRecord']['currencydefault'])
        ? trim((string)$_SESSION['CompanyRecord']['currencydefault']) : 'KES';
    if ($functionalCurrency === '') {
        $functionalCurrency = 'KES';
    }
    $safeFunctionalCurrency = DB_escape_string($functionalCurrency);
    $baseCurrencySQL = "SELECT rate FROM currencies WHERE currabrev='$safeFunctionalCurrency' LIMIT 1";
    $baseCurrencyResult = DB_query($baseCurrencySQL, $db, '', '', false, false);
    $baseCurrencyRow = $baseCurrencyResult !== false ? DB_fetch_array($baseCurrencyResult) : false;
    if (!$baseCurrencyRow || (float)$baseCurrencyRow['rate'] <= 0) {
        http_response_code(500);
        echo json_encode(array('error' => 'The company functional currency or its exchange rate is not configured in SmartERPLIMS.'));
        exit;
    }

    $actualByRep = array();
    $unassignedActual = 0.0;
    $invoiceCount = 0;
    $actualSQL = "SELECT h.salespersoncode,
                         COALESCE(SUM(
                             CASE WHEN h.documenttype=13 THEN -1 ELSE 1 END
                             * l.invoiceamount
                             * (document_currency.rate / NULLIF(base_currency.rate,0))
                         ),0) AS actual_sales,
                         COUNT(DISTINCT h.documentno) AS invoice_count
                  FROM salesheader h
                  INNER JOIN salesline l
                    ON l.documentno=h.documentno AND l.documenttype=h.documenttype
                  INNER JOIN currencies document_currency
                    ON document_currency.currabrev=h.currencycode
                  INNER JOIN currencies base_currency
                    ON base_currency.currabrev='$safeFunctionalCurrency'
                  WHERE ((h.documenttype=10 AND h.released=2)
                      OR (h.documenttype=13 AND h.released=3))
                    AND h.postingdate >= '$safeMonthStart'
                    AND h.postingdate < '$safeMonthEnd'
                  GROUP BY h.salespersoncode";
    $actualResult = DB_query($actualSQL, $db, '', '', false, false);
    if ($actualResult === false) {
        log_api_error('getSalesKpi invoice query failed', array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db),'sql'=>$actualSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to read posted sales invoices from SmartERPLIMS.'));
        exit;
    }
    while ($actualRow = DB_fetch_array($actualResult)) {
        $code = trim((string)$actualRow['salespersoncode']);
        $amount = (float)$actualRow['actual_sales'];
        $invoiceCount += (int)$actualRow['invoice_count'];
        if ($code === '') {
            $unassignedActual += $amount;
        } else {
            $actualByRep[$code] = $amount;
        }
    }

    $repSQL = "SELECT r.code, r.salesman,
                      COALESCE(t.target_amount,0) AS target_amount
               FROM salesrepsinfo r
               LEFT JOIN crm_sales_kpi_monthly_targets t
                 ON t.salespersoncode=r.code AND t.target_month='$safeMonthStart'
               WHERE r.inactive IS NULL OR r.inactive=0
               ORDER BY r.salesman";
    $repResult = DB_query($repSQL, $db, '', '', false, false);
    if ($repResult === false) {
        log_api_error('getSalesKpi representative query failed', array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db),'sql'=>$repSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to load sales representatives or monthly targets. Apply the KPI target migration first.'));
        exit;
    }
    $representatives = array();
    $totalTarget = 0.0;
    $totalActual = $unassignedActual;
    while ($rep = DB_fetch_array($repResult)) {
        $code = trim((string)$rep['code']);
        $target = (float)$rep['target_amount'];
        $actual = isset($actualByRep[$code]) ? (float)$actualByRep[$code] : 0.0;
        $totalTarget += $target;
        $totalActual += $actual;
        $representatives[] = array(
            'code' => $code,
            'salesman' => $rep['salesman'],
            'target_amount' => $target,
            'actual_sales' => $actual,
            'variance' => $actual - $target,
            'achievement_percent' => $target > 0 ? ($actual / $target * 100) : null
        );
        unset($actualByRep[$code]);
    }
    // Preserve actuals attached to inactive/unknown codes rather than dropping sales.
    foreach ($actualByRep as $code => $amount) {
        $unassignedActual += (float)$amount;
    }
    if (!empty($actualByRep)) {
        $totalActual += array_sum($actualByRep);
    }
    $salesUsers = array();
    $salesUsersSQL = "SELECT u.userid, u.realname,
                             TRIM(COALESCE(u.salesman,'')) AS salespersoncode,
                             COALESCE(r.salesman, u.salesman, '') AS salesman
                      FROM www_users u
                      LEFT JOIN salesrepsinfo r
                        ON BINARY r.code = BINARY u.salesman
                      WHERE u.blocked=0
                      ORDER BY u.realname, u.userid";
    $salesUsersResult = DB_query($salesUsersSQL, $db, '', '', false, false);
    if ($salesUsersResult === false) {
        log_api_error('getSalesKpi users query failed', array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db),'sql'=>$salesUsersSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to load active sales users.'));
        exit;
    }
    while ($salesUser = DB_fetch_array($salesUsersResult)) {
        $salesUsers[] = array(
            'user_id' => $salesUser['userid'],
            'user_name' => $salesUser['realname'],
            'salespersoncode' => $salesUser['salespersoncode'],
            'salesman' => $salesUser['salesman']
        );
    }
    echo json_encode(array('data' => array(
        'month' => $month,
        'sales_users' => $salesUsers,
        'representatives' => $representatives,
        'total_target' => $totalTarget,
        'total_actual' => $totalActual,
        'unassigned_actual' => $unassignedActual,
        'invoice_count' => $invoiceCount,
        'currency_code' => $functionalCurrency
    )));
    exit;
}

if ($action === 'saveSalesKpiTarget') {
    $month = isset($_POST['month']) ? trim((string)$_POST['month']) : '';
    $salesUserId = isset($_POST['salesuserid']) ? trim((string)$_POST['salesuserid']) : '';
    $targetRaw = isset($_POST['target_amount']) ? trim((string)$_POST['target_amount']) : '';
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        http_response_code(400);
        echo json_encode(array('error' => 'Month must use YYYY-MM format.'));
        exit;
    }
    $monthDate = DateTime::createFromFormat('!Y-m-d', $month . '-01');
    if (!$monthDate || $monthDate->format('Y-m') !== $month) {
        http_response_code(400);
        echo json_encode(array('error' => 'Invalid target month.'));
        exit;
    }
    if ($salesUserId === '' || $targetRaw === '' || !is_numeric($targetRaw) || (float)$targetRaw < 0) {
        http_response_code(400);
        echo json_encode(array('error' => 'Select a system user and enter a valid non-negative target.'));
        exit;
    }
    $safeUserId = DB_escape_string($salesUserId);
    $safeMonth = DB_escape_string($monthDate->format('Y-m-01'));
    $safeTarget = sprintf('%.2F', (float)$targetRaw);
    $userCheckSQL = "SELECT TRIM(COALESCE(u.salesman,'')) AS code
                     FROM www_users u
                     WHERE BINARY u.userid='$safeUserId'
                       AND u.blocked=0
                     LIMIT 1";
    $userCheck = DB_query($userCheckSQL, $db, '', '', false, false);
    if ($userCheck === false || DB_num_rows($userCheck) === 0) {
        http_response_code(400);
        echo json_encode(array('error' => 'The selected user must be unblocked and assigned to an active ERP salesperson in SmartERPLIMS User Maintenance.'));
        exit;
    }
    $userCheckRow = DB_fetch_array($userCheck);
    if (trim((string)$userCheckRow['code']) === '') {
        http_response_code(400);
        echo json_encode(array('error' => 'Assign this user an ERP salesperson in SmartERPLIMS User Maintenance before setting a revenue target.'));
        exit;
    }
    $safeCode = DB_escape_string($userCheckRow['code']);
    $user = DB_escape_string(isset($_SESSION['UserID']) ? (string)$_SESSION['UserID'] : '');
    $saveSQL = "INSERT INTO crm_sales_kpi_monthly_targets
                    (salespersoncode,target_month,target_amount,created_by,updated_by,created_at,updated_at)
                VALUES ('$safeCode','$safeMonth',$safeTarget,'$user','$user',NOW(),NOW())
                ON DUPLICATE KEY UPDATE
                    target_amount=VALUES(target_amount),
                    updated_by=VALUES(updated_by),
                    updated_at=NOW()";
    $saveResult = DB_query($saveSQL, $db, '', '', false, false);
    if ($saveResult === false) {
        log_api_error('saveSalesKpiTarget failed', array('errno'=>DB_error_no($db),'error'=>DB_error_msg($db),'sql'=>$saveSQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Unable to save the monthly sales target.'));
        exit;
    }
    echo json_encode(array('ok' => true, 'month' => $month, 'salesuserid' => $salesUserId, 'salespersoncode' => $safeCode, 'target_amount' => (float)$targetRaw));
    exit;
}


if ($action === 'getDashboardStats') {
    $stats = array('totalLeads' => 0, 'new' => 0, 'converted' => 0, 'oppCount' => 0, 'oppValue' => 0.0);
    $customerCountResult = DB_query("SELECT COUNT(*) AS cnt FROM debtors", $db, '', '', false, false);
    $customerCountRow = $customerCountResult ? DB_fetch_array($customerCountResult) : false;
    $stats['totalCustomers'] = $customerCountRow ? (int)$customerCountRow['cnt'] : 0;

    $SQL = "SELECT status, COUNT(*) as cnt FROM crm_leads"
        . crm_scope_where(array(crm_scope_owner_clause('assigned_to')))
        . " GROUP BY status";
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('getDashboardStats lead query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Database error while loading dashboard stats'));
        exit;
    }
    while ($row = DB_fetch_array($Result)) {
        $cnt = (int)$row['cnt'];
        $stats['totalLeads'] += $cnt;
        $statusKey = strtolower(trim((string)$row['status']));
        if ($statusKey === 'new') {
            $stats['new'] = $cnt;
        } elseif ($statusKey === 'converted') {
            $stats['converted'] = $cnt;
        }
    }

    $opportunityScope = isset($_GET['opportunity_scope']) ? strtolower(trim((string)$_GET['opportunity_scope'])) : 'my';
    if (!in_array($opportunityScope, array('my', 'unassigned', 'all'), true)) {
        $opportunityScope = 'my';
    }
    $opportunityOwnerClause = '';
    if ($opportunityScope === 'my') {
        $opportunityOwnerClause = crm_owner_clause(crm_user_id(), 'created_by', false);
        if (crm_user_id() === '') {
            $opportunityOwnerClause = '1=0';
        }
    } elseif ($opportunityScope === 'unassigned') {
        $opportunityOwnerClause = "(created_by IS NULL OR created_by = '')";
    }

    $SQL = "SELECT COUNT(*) as cnt, COALESCE(SUM(expected_value), 0) as val FROM crm_opportunities"
        . crm_scope_where(array($opportunityOwnerClause));
    $Result = DB_query($SQL, $db, '', '', false, false);
    if ($Result === false) {
        log_api_error('getDashboardStats opportunity query failed', array('errno' => DB_error_no($db), 'error' => DB_error_msg($db), 'sql' => $SQL));
        http_response_code(500);
        echo json_encode(array('error' => 'Database error while loading dashboard stats'));
        exit;
    }
    if ($row = DB_fetch_array($Result)) {
        $stats['oppCount'] = (int)$row['cnt'];
        $stats['oppValue'] = (float)$row['val'];
    }

    echo json_encode(array('data' => $stats));
    exit;
}

// ============================================
// WEEKLY REPORT API
// ============================================

if ($action === 'getWeeklyReport') {
    $weekStart = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 days'));
    
    $report = array(
        'week_start' => $weekStart,
        'week_end' => $weekEnd,
        'tasks_completed' => 0,
        'tasks_created' => 0,
        'leads_created' => 0,
        'opportunities_won' => 0,
        'total_pipeline_value' => 0,
        'recent_tasks' => array(),
        'recent_leads' => array(),
        'recent_opportunities' => array()
    );
    
    $safeStart = DB_escape_string($weekStart);
    $safeEnd = DB_escape_string($weekEnd);
    $taskOwnerClause = crm_scope_owner_clause('TaskOwner');
    $leadOwnerClause = crm_scope_owner_clause('assigned_to');
    $oppOwnerClause = crm_scope_owner_clause('o.created_by');
    
    $tasksResult = DB_query("SELECT pkey, Taskname, Status, TaskOwner, datedue, taskdetails 
                            FROM tasks WHERE datecreated BETWEEN '$safeStart' AND '$safeEnd 23:59:59'"
                            . ($taskOwnerClause !== '' ? " AND $taskOwnerClause" : '') . "
                            ORDER BY datecreated DESC LIMIT 20", $db, '', '', false, false);
    while ($row = DB_fetch_array($tasksResult)) {
        $report['recent_tasks'][] = $row;
        if ($row['Status'] == 4) $report['tasks_completed']++;
    }
    $report['tasks_created'] = count($report['recent_tasks']);
    
    $leadsResult = DB_query("SELECT l.*,
                                      COALESCE(NULLIF(assigned_user.realname, ''), CASE WHEN l.assigned_to IS NULL OR l.assigned_to='' THEN 'Unassigned' ELSE 'Unknown user' END) AS assigned_to_name
                               FROM crm_leads l
                               LEFT JOIN www_users assigned_user ON BINARY assigned_user.userid = BINARY l.assigned_to
                               WHERE l.created_at BETWEEN '$safeStart' AND '$safeEnd 23:59:59'"
        . ($leadOwnerClause !== '' ? " AND $leadOwnerClause" : '')
        . " ORDER BY l.created_at DESC LIMIT 10", $db, '', '', false, false);
    while ($row = DB_fetch_array($leadsResult)) {
        $report['recent_leads'][] = $row;
        $report['leads_created']++;
    }
    
    $oppResult = DB_query("SELECT o.*, s.stage_name FROM crm_opportunities o
                          LEFT JOIN crm_pipeline_stages s ON o.pipeline_stage_id = s.id
                          WHERE o.created_at BETWEEN '$safeStart' AND '$safeEnd 23:59:59' "
        . ($oppOwnerClause !== '' ? "AND $oppOwnerClause " : "")
        . "ORDER BY o.created_at DESC LIMIT 10", $db, '', '', false, false);
    while ($row = DB_fetch_array($oppResult)) {
        $report['recent_opportunities'][] = $row;
        if (stripos($row['stage_name'], 'Won') !== false) $report['opportunities_won']++;
    }
    
    $pipeResult = DB_query("SELECT COALESCE(SUM(expected_value), 0) as total FROM crm_opportunities WHERE pipeline_stage_id NOT IN (SELECT id FROM crm_pipeline_stages WHERE stage_name LIKE '%Won%' OR stage_name LIKE '%Lost%')"
        . ($leadOwnerClause !== '' ? " AND $leadOwnerClause" : ''), $db, '', '', false, false);
    if ($row = DB_fetch_array($pipeResult)) {
        $report['total_pipeline_value'] = (float)$row['total'];
    }
    
    echo json_encode(array('data' => $report));
    exit;
}

if ($action === 'exportWeeklyReport') {
    $weekStart = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    
    $safeStart = DB_escape_string($weekStart);
    $weekEnd = date('Y-m-d', strtotime($safeStart . ' +6 days'));
    $taskOwnerClause = crm_scope_owner_clause('TaskOwner');
    $leadOwnerClause = crm_scope_owner_clause('assigned_to');
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="weekly_report_' . $weekStart . '.csv"');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, array('Weekly Report: ' . $safeStart . ' to ' . $weekEnd));
    fputcsv($output, array(''));
    
    fputcsv($output, array('tasks Created'));
    $tasksResult = DB_query("SELECT Taskname, Status, TaskOwner, datedue FROM tasks WHERE datecreated BETWEEN '$safeStart' AND '$weekEnd 23:59:59'"
        . ($taskOwnerClause !== '' ? " AND $taskOwnerClause" : ''), $db, '', '', false, false);
    fputcsv($output, array('Task Name', 'Status', 'Owner', 'Due Date'));
    while ($row = DB_fetch_array($tasksResult)) {
        fputcsv($output, array($row['Taskname'], $row['Status'], $row['TaskOwner'], $row['datedue']));
    }
    
    fputcsv($output, array(''));
    fputcsv($output, array('Leads Created'));
    $leadsResult = DB_query("SELECT l.company_name, l.contact_name, l.status,
                                    COALESCE(NULLIF(assigned_user.realname, ''), CASE WHEN l.assigned_to IS NULL OR l.assigned_to='' THEN 'Unassigned' ELSE 'Unknown user' END) AS assigned_to_name
                             FROM crm_leads l
                             LEFT JOIN www_users assigned_user ON BINARY assigned_user.userid = BINARY l.assigned_to
                             WHERE l.created_at BETWEEN '$safeStart' AND '$weekEnd 23:59:59'"
        . ($leadOwnerClause !== '' ? " AND $leadOwnerClause" : ''), $db, '', '', false, false);
    fputcsv($output, array('Company', 'Contact', 'Status', 'Assigned To'));
    while ($row = DB_fetch_array($leadsResult)) {
        fputcsv($output, array($row['company_name'], $row['contact_name'], $row['status'], $row['assigned_to_name']));
    }
    
    fclose($output);
    exit;
}

http_response_code(200);
log_api_error('Unknown action requested', array('action' => $action));
echo json_encode(array('error' => 'Unknown action'));
