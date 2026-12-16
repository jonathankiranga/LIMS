<?php
/**
 * Three-stage SmartCRM lead import.
 * Stage 1: upload and inspect workbook.
 * Stage 2: map columns, CRM users and Sectors; preview validation.
 * Stage 3: explicitly confirm and insert.
 */
function crm_import_json($status, $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function crm_import_read_workbook($file)
{
    if (!isset($file) || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        crm_import_json(400, array('ok' => false, 'error' => 'Select a valid Excel file to continue.'));
    }
    if (!isset($file['size']) || $file['size'] <= 0 || $file['size'] > 10485760) {
        crm_import_json(400, array('ok' => false, 'error' => 'The Excel file must be smaller than 10 MB.'));
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, array('xlsx', 'xls'), true)) {
        crm_import_json(400, array('ok' => false, 'error' => 'Only .xlsx and .xls files are supported.'));
    }
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!file_exists($autoload)) {
        crm_import_json(500, array('ok' => false, 'error' => 'The Excel reader is not installed on the server.'));
    }
    require_once $autoload;
    if (!class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
        crm_import_json(500, array('ok' => false, 'error' => 'The Excel reader is unavailable.'));
    }
    try {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file['tmp_name']);
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($file['tmp_name'])->getActiveSheet();
        $rawRows = $sheet->toArray(null, true, true, false);
    } catch (Exception $e) {
        crm_import_json(400, array('ok' => false, 'error' => 'The workbook could not be read. Check that it is a valid Excel file.'));
    }
    if (!$rawRows || count($rawRows) < 2) {
        crm_import_json(400, array('ok' => false, 'error' => 'The workbook must contain a header row and at least one data row.'));
    }
    if (count($rawRows) > 5001) {
        crm_import_json(400, array('ok' => false, 'error' => 'A single import is limited to 5,000 data rows.'));
    }
    $headers = array();
    foreach ($rawRows[0] as $index => $value) {
        $headers[] = trim((string)$value) !== '' ? trim((string)$value) : 'Column ' . ($index + 1);
    }
    $rows = array();
    for ($i = 1; $i < count($rawRows); $i++) {
        $row = array();
        foreach ($headers as $index => $header) {
            $value = isset($rawRows[$i][$index]) ? $rawRows[$i][$index] : '';
            if ($value instanceof DateTimeInterface) {
                $value = $value->format('Y-m-d');
            }
            $row[] = is_scalar($value) ? trim((string)$value) : '';
        }
        if (count(array_filter($row, function ($v) { return $v !== ''; })) > 0) {
            $rows[] = $row;
        }
    }
    if (!$rows) {
        crm_import_json(400, array('ok' => false, 'error' => 'No non-empty data rows were found.'));
    }
    return array($headers, $rows);
}

function crm_import_distinct_values($rows, $index)
{
    $values = array();
    if ($index === null || $index === '') {
        return $values;
    }
    foreach ($rows as $row) {
        $value = isset($row[(int)$index]) ? trim((string)$row[(int)$index]) : '';
        if ($value !== '') {
            $values[$value] = true;
        }
    }
    return array_keys($values);
}

function crm_import_lookup_data()
{
    global $db;
    $users = array();
    $result = DB_query("SELECT userid, realname FROM www_users WHERE blocked = 0 ORDER BY realname ASC", $db, '', '', false, false);
    if ($result === false) {
        crm_import_json(500, array('ok' => false, 'error' => 'Unable to load active CRM users.'));
    }
    while ($row = DB_fetch_array($result)) {
        $users[] = array('id' => (string)$row['userid'], 'name' => (string)$row['realname']);
    }
    $sectors = array();
    $result = DB_query("SELECT id, sector_name FROM crm_sectors WHERE is_active = 1 ORDER BY sector_name ASC", $db, '', '', false, false);
    if ($result === false) {
        crm_import_json(500, array('ok' => false, 'error' => 'Unable to load active Sectors.'));
    }
    while ($row = DB_fetch_array($result)) {
        $sectors[] = array('id' => (int)$row['id'], 'name' => (string)$row['sector_name']);
    }
    return array($users, $sectors);
}

function crm_import_field_map()
{
    return array(
        'company_name' => 'company_name', 'company name' => 'company_name', 'company' => 'company_name',
        'contact_name' => 'contact_name', 'contact name' => 'contact_name', 'contact' => 'contact_name',
        'email' => 'email', 'phone' => 'phone', 'website' => 'website',
        'location' => 'location', 'address' => 'location',
        'sector' => 'sector', 'sector name' => 'sector',
        'source' => 'source', 'lead source' => 'source', 'source_details' => 'source_details',
        'status' => 'status', 'lead status' => 'status', 'lead_score' => 'lead_score',
        'lead score' => 'lead_score', 'notes' => 'notes', 'city' => 'city', 'country' => 'country',
        'pin_vat' => 'pin_vat', 'pin' => 'pin_vat', 'vat' => 'pin_vat',
        'next_followup' => 'next_followup', 'next followup' => 'next_followup',
        'next follow up' => 'next_followup', 'assigned_to' => 'assigned_to',
        'assigned to' => 'assigned_to', 'assigned user' => 'assigned_to',
        'sales rep' => 'assigned_to', 'owner' => 'assigned_to',
        'created_user' => 'created_by', 'created user' => 'created_by', 'created_by' => 'created_by', 'created by' => 'created_by'
    );
}

function crm_import_mapping_payload()
{
    global $db;
    $token = isset($_POST['import_token']) ? preg_replace('/[^a-f0-9]/', '', (string)$_POST['import_token']) : '';
    if ($token === '' || empty($_SESSION['crm_lead_import']) || !hash_equals($_SESSION['crm_lead_import']['token'], $token)) {
        crm_import_json(400, array('ok' => false, 'error' => 'This import session has expired. Upload the workbook again.'));
    }
    $state = $_SESSION['crm_lead_import'];
    $columnMap = isset($_POST['column_map']) ? json_decode($_POST['column_map'], true) : null;
    $userMap = isset($_POST['user_map']) ? json_decode($_POST['user_map'], true) : array();
    $sectorMap = isset($_POST['sector_map']) ? json_decode($_POST['sector_map'], true) : array();
    if (!is_array($columnMap) || !is_array($userMap) || !is_array($sectorMap)) {
        crm_import_json(400, array('ok' => false, 'error' => 'The column and value mappings are invalid.'));
    }
    $allowed = array('company_name','contact_name','email','phone','website','location','sector','source','source_details','status','lead_score','notes','city','country','pin_vat','next_followup','assigned_to','created_by');
    $normalised = array();
    foreach ($columnMap as $index => $field) {
        $index = (int)$index;
        if (!isset($state['headers'][$index]) || !in_array($field, $allowed, true)) {
            continue;
        }
        if ($field !== 'ignore') {
            if (isset($normalised[$field])) {
                crm_import_json(400, array('ok' => false, 'error' => 'Map each CRM field to no more than one spreadsheet column.'));
            }
            $normalised[$field] = $index;
        }
    }
    if (!isset($normalised['company_name'])) {
        crm_import_json(400, array('ok' => false, 'error' => 'Map a spreadsheet column to Company Name.'));
    }
    if (isset($normalised['sector'])) {
        foreach (crm_import_distinct_values($state['rows'], $normalised['sector']) as $value) {
            if (!isset($sectorMap[$value]) || (int)$sectorMap[$value] <= 0) {
                crm_import_json(400, array('ok' => false, 'error' => 'Map every Sector value, or leave the Sector column unmapped.'));
            }
        }
    }
    foreach (array('assigned_to', 'created_by') as $userField) {
        if (!isset($normalised[$userField])) continue;
        foreach (crm_import_distinct_values($state['rows'], $normalised[$userField]) as $value) {
            if (!isset($userMap[$value]) || trim((string)$userMap[$value]) === '') {
                crm_import_json(400, array('ok' => false, 'error' => 'Map every non-blank ' . ($userField === 'created_by' ? 'Created_User' : 'Assigned To') . ' value to an active CRM user.'));
            }
        }
    }
    list($activeUsers, $activeSectors) = crm_import_lookup_data();
    $validUsers = array();
    foreach ($activeUsers as $user) $validUsers[(string)$user['id']] = true;
    $validSectors = array();
    foreach ($activeSectors as $sector) $validSectors[(string)$sector['id']] = true;
    foreach ($userMap as $userId) {
        if ($userId !== '' && !isset($validUsers[(string)$userId])) {
            crm_import_json(400, array('ok' => false, 'error' => 'A mapped CRM user is no longer active. Reload the import and map again.'));
        }
    }
    foreach ($sectorMap as $sectorId) {
        if ($sectorId !== '' && !isset($validSectors[(string)$sectorId])) {
            crm_import_json(400, array('ok' => false, 'error' => 'A mapped Sector is no longer active. Reload the import and map again.'));
        }
    }
    return array($state, $normalised, $userMap, $sectorMap);
}

function crm_handle_lead_import($action)
{
    global $db;
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if ($action === 'cancelLeadImport') {
        unset($_SESSION['crm_lead_import']);
        crm_import_json(200, array('ok' => true));
    }
    if ($action === 'importLeads') {
        list($headers, $rows) = crm_import_read_workbook(isset($_FILES['importFile']) ? $_FILES['importFile'] : null);
        $token = bin2hex(random_bytes(24));
        $_SESSION['crm_lead_import'] = array('token' => $token, 'headers' => $headers, 'rows' => $rows, 'created' => time());
        list($users, $sectors) = crm_import_lookup_data();
        $fieldMap = crm_import_field_map();
        $suggested = array();
        foreach ($headers as $index => $header) {
            $key = strtolower(trim($header));
            $suggested[$index] = isset($fieldMap[$key]) ? $fieldMap[$key] : 'ignore';
        }
        $columnValues = array();
        foreach ($headers as $index => $header) {
            $columnValues[$index] = crm_import_distinct_values($rows, $index);
        }
        $assignedIndex = null;
        $userIndexes = array();
        $sectorIndex = null;
        foreach ($suggested as $index => $field) {
            if ($field === 'assigned_to' || $field === 'created_by') $userIndexes[] = $index;
            if ($field === 'sector') $sectorIndex = $index;
        }
        $assignedValues = array();
        foreach ($userIndexes as $userIndex) $assignedValues = array_merge($assignedValues, crm_import_distinct_values($rows, $userIndex));
        $assignedValues = array_values(array_unique($assignedValues));
        $sectorValues = crm_import_distinct_values($rows, $sectorIndex);
        $suggestedUserMap = array();
        foreach ($assignedValues as $value) {
            $matches = array();
            foreach ($users as $user) {
                $displayName = trim((string)$user['name']);
                if ($displayName === '') $displayName = (string)$user['id'];
                $label = $displayName . ' (' . $user['id'] . ')';
                if (strcasecmp($value, $label) === 0 || strcasecmp($value, $user['id']) === 0) {
                    $matches[] = $user['id'];
                }
            }
            if (count($matches) === 1) $suggestedUserMap[$value] = $matches[0];
        }
        $suggestedSectorMap = array();
        foreach ($sectorValues as $value) {
            foreach ($sectors as $sector) {
                if (strcasecmp($value, $sector['name']) === 0) {
                    $suggestedSectorMap[$value] = (int)$sector['id'];
                    break;
                }
            }
        }
        crm_import_json(200, array(
            'ok' => true, 'stage' => 'mapping', 'import_token' => $token,
            'headers' => $headers, 'suggested_column_map' => $suggested, 'column_values' => $columnValues,
            'assigned_values' => $assignedValues, 'created_user_values' => $assignedValues, 'sector_values' => $sectorValues,
            'suggested_user_map' => $suggestedUserMap, 'suggested_sector_map' => $suggestedSectorMap,
            'users' => $users, 'sectors' => $sectors, 'row_count' => count($rows)
        ));
    }
    list($state, $columnMap, $userMap, $sectorMap) = crm_import_mapping_payload();
    if ($action === 'previewLeadImport') {
        $preview = array();
        $errors = array();
        foreach ($state['rows'] as $rowIndex => $row) {
            $companyIndex = $columnMap['company_name'];
            $company = isset($row[$companyIndex]) ? trim((string)$row[$companyIndex]) : '';
            $rowErrors = array();
            if ($company === '') $rowErrors[] = 'Company Name is required';
            if (isset($columnMap['email'])) {
                $email = isset($row[$columnMap['email']]) ? trim((string)$row[$columnMap['email']]) : '';
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $rowErrors[] = 'Invalid email address';
            }
            if (isset($columnMap['sector'])) {
                $sector = isset($row[$columnMap['sector']]) ? trim((string)$row[$columnMap['sector']]) : '';
                if ($sector !== '' && (!isset($sectorMap[$sector]) || (int)$sectorMap[$sector] <= 0)) $rowErrors[] = 'Sector is not mapped';
            }
            foreach (array('assigned_to', 'created_by') as $userField) {
                if (!isset($columnMap[$userField])) continue;
                $userValue = isset($row[$columnMap[$userField]]) ? trim((string)$row[$columnMap[$userField]]) : '';
                if ($userValue !== '' && (!isset($userMap[$userValue]) || trim((string)$userMap[$userValue]) === '')) $rowErrors[] = ($userField === 'created_by' ? 'Created_User is not mapped' : 'Assigned user is not mapped');
            }
            if (isset($columnMap['status'])) {
                $statusValue = isset($row[$columnMap['status']]) ? trim((string)$row[$columnMap['status']]) : '';
                if ($statusValue !== '' && !in_array($statusValue, array('new','contacted','qualified','quotation','negotiation','converted','lost'), true)) $rowErrors[] = 'Invalid lead status';
            }
            if (isset($columnMap['lead_score'])) {
                $scoreValue = isset($row[$columnMap['lead_score']]) ? trim((string)$row[$columnMap['lead_score']]) : '';
                if ($scoreValue !== '' && (!is_numeric($scoreValue) || (int)$scoreValue < 0 || (int)$scoreValue > 100)) $rowErrors[] = 'Lead Score must be a number from 0 to 100';
            }
            if (isset($columnMap['next_followup'])) {
                $dateValue = isset($row[$columnMap['next_followup']]) ? trim((string)$row[$columnMap['next_followup']]) : '';
                if ($dateValue !== '' && is_numeric($dateValue) && ((float)$dateValue < 0 || (float)$dateValue > 2958465)) $rowErrors[] = 'Excel date serial is out of range';
                elseif ($dateValue !== '' && !is_numeric($dateValue)) {
                    $parsedDate = DateTime::createFromFormat('!Y-m-d', $dateValue);
                    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $dateValue) $rowErrors[] = 'Next Follow-up must use YYYY-MM-DD';
                }
            }
            if ($rowErrors) $errors[] = array('row' => $rowIndex + 2, 'errors' => $rowErrors);
            if (count($preview) < 25) {
                $preview[] = array('row' => $rowIndex + 2, 'company' => $company, 'sector' => isset($columnMap['sector'], $row[$columnMap['sector']]) ? $row[$columnMap['sector']] : '', 'assigned_to' => isset($columnMap['assigned_to'], $row[$columnMap['assigned_to']]) ? $row[$columnMap['assigned_to']] : '', 'created_by' => isset($columnMap['created_by'], $row[$columnMap['created_by']]) ? $row[$columnMap['created_by']] : '', 'errors' => $rowErrors);
            }
        }
        $_SESSION['crm_lead_import']['mapping'] = array('columns' => $columnMap, 'users' => $userMap, 'sectors' => $sectorMap);
        crm_import_json(200, array('ok' => true, 'stage' => 'preview', 'total_rows' => count($state['rows']), 'valid_rows' => count($state['rows']) - count($errors), 'invalid_rows' => count($errors), 'errors' => $errors, 'preview' => $preview));
    }
    if ($action === 'confirmLeadImport') {
        $saved = isset($_SESSION['crm_lead_import']['mapping']) ? $_SESSION['crm_lead_import']['mapping'] : null;
        if (!$saved || $saved['columns'] !== $columnMap || $saved['users'] !== $userMap || $saved['sectors'] !== $sectorMap) {
            crm_import_json(400, array('ok' => false, 'error' => 'The mapping changed after preview. Preview again before confirming.'));
        }
        $currentUser = isset($_SESSION['UserID']) ? trim((string)$_SESSION['UserID']) : '';
        if ($currentUser === '') crm_import_json(401, array('ok' => false, 'error' => 'Your login session has expired. Please sign in again.'));
        // Revalidate the entire workbook server-side. The confirmation endpoint
        // never partially imports a workbook that contains validation errors.
        $preflightErrors = array();
        $validStatuses = array('new','contacted','qualified','quotation','negotiation','converted','lost');
        foreach ($state['rows'] as $rowIndex => $row) {
            $company = isset($row[$columnMap['company_name']]) ? trim((string)$row[$columnMap['company_name']]) : '';
            if ($company === '') $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Company Name is required';
            if (isset($columnMap['email'])) {
                $email = isset($row[$columnMap['email']]) ? trim((string)$row[$columnMap['email']]) : '';
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Invalid email address';
            }
            if (isset($columnMap['status'])) {
                $status = isset($row[$columnMap['status']]) ? trim((string)$row[$columnMap['status']]) : '';
                if ($status !== '' && !in_array($status, $validStatuses, true)) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Invalid lead status';
            }
            if (isset($columnMap['sector'])) {
                $sectorValue = isset($row[$columnMap['sector']]) ? trim((string)$row[$columnMap['sector']]) : '';
                if ($sectorValue !== '' && (!isset($sectorMap[$sectorValue]) || (int)$sectorMap[$sectorValue] <= 0)) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Sector is not mapped';
            }
            foreach (array('assigned_to', 'created_by') as $userField) {
                if (!isset($columnMap[$userField])) continue;
                $userValue = isset($row[$columnMap[$userField]]) ? trim((string)$row[$columnMap[$userField]]) : '';
                if ($userValue !== '' && (!isset($userMap[$userValue]) || trim((string)$userMap[$userValue]) === '')) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': ' . ($userField === 'created_by' ? 'Created_User' : 'Assigned user') . ' is not mapped';
            }
            if (isset($columnMap['lead_score'])) {
                $scoreValue = isset($row[$columnMap['lead_score']]) ? trim((string)$row[$columnMap['lead_score']]) : '';
                if ($scoreValue !== '' && (!is_numeric($scoreValue) || (int)$scoreValue < 0 || (int)$scoreValue > 100)) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Lead Score must be a number from 0 to 100';
            }
            if (isset($columnMap['next_followup'])) {
                $dateValue = isset($row[$columnMap['next_followup']]) ? trim((string)$row[$columnMap['next_followup']]) : '';
                if ($dateValue !== '' && is_numeric($dateValue) && ((float)$dateValue < 0 || (float)$dateValue > 2958465)) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Excel date serial is out of range';
                elseif ($dateValue !== '' && !is_numeric($dateValue)) {
                    $parsedDate = DateTime::createFromFormat('!Y-m-d', $dateValue);
                    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $dateValue) $preflightErrors[] = 'Row ' . ($rowIndex + 2) . ': Next Follow-up must use YYYY-MM-DD';
                }
            }
        }
        if ($preflightErrors) {
            crm_import_json(422, array('ok' => false, 'error' => 'Validation errors were found. No leads were imported.', 'errors' => $preflightErrors));
        }
        $allowedFields = array('company_name','contact_name','email','phone','website','address','location','source','source_details','status','lead_score','notes','city','country','pin_vat','next_followup');
        $imported = 0;
        $failed = array();
        $statuses = array('new','contacted','qualified','quotation','negotiation','converted','lost');
        foreach ($state['rows'] as $rowIndex => $row) {
            $data = array();
            foreach ($columnMap as $field => $index) {
                $value = isset($row[$index]) ? trim((string)$row[$index]) : '';
                if ($value === '') continue;
                if ($field === 'sector') {
                    $sectorId = isset($sectorMap[$value]) ? (int)$sectorMap[$value] : 0;
                    if ($sectorId > 0) $data['sector_id'] = $sectorId;
                } elseif ($field === 'assigned_to') {
                    $data['assigned_to'] = isset($userMap[$value]) ? trim((string)$userMap[$value]) : '';
                } elseif ($field === 'created_by') {
                    $data['created_by'] = isset($userMap[$value]) ? trim((string)$userMap[$value]) : '';
                } elseif ($field === 'location') {
                    $data['address'] = $value;
                } else {
                    $data[$field] = $value;
                }
            }
            // Created_User is the source of both the audit creator and the assigned CRM user.
            // This deliberately keeps the two database user fields paired for Excel imports.
            if (isset($data['created_by']) && $data['created_by'] !== '') {
                $data['assigned_to'] = $data['created_by'];
            }
            if (empty($data['company_name'])) {
                $failed[] = array('row' => $rowIndex + 2, 'error' => 'Company Name is required');
                continue;
            }
            if (isset($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $failed[] = array('row' => $rowIndex + 2, 'error' => 'Invalid email address');
                continue;
            }
            if (isset($data['status']) && !in_array($data['status'], $statuses, true)) {
                $failed[] = array('row' => $rowIndex + 2, 'error' => 'Invalid lead status');
                continue;
            }
            if (isset($data['lead_score'])) $data['lead_score'] = max(0, min(100, (int)$data['lead_score']));
            if (isset($data['next_followup'])) {
                $date = $data['next_followup'];
                if (is_numeric($date)) {
                    $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$date)->format('Y-m-d');
                } else {
                    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
                    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                        $failed[] = array('row' => $rowIndex + 2, 'error' => 'Next Follow-up must be a valid date');
                        continue;
                    }
                }
                $data['next_followup'] = $date;
            }
            if (!isset($data['status']) || $data['status'] === '') $data['status'] = 'new';
            $insert = array();
            foreach ($data as $field => $value) {
                if ($field === 'sector_id') $insert[$field] = (int)$value;
                elseif ($field === 'assigned_to' || $field === 'created_by') $insert[$field] = "'" . DB_escape_string($value) . "'";
                elseif (in_array($field, $allowedFields, true)) $insert[$field] = "'" . DB_escape_string($value) . "'";
            }
            if (!isset($insert['created_by']) || $insert['created_by'] === "''") $insert['created_by'] = "'" . DB_escape_string($currentUser) . "'";
            $insert['created_at'] = 'NOW()';
            $insert['updated_at'] = 'NOW()';
            $columns = implode(',', array_keys($insert));
            $values = implode(',', array_values($insert));
            $sql = "INSERT INTO crm_leads (" . $columns . ") VALUES (" . $values . ")";
            $result = DB_query($sql, $db, '', '', false, false);
            if ($result === false) {
                $failed[] = array('row' => $rowIndex + 2, 'error' => 'The lead could not be saved.');
                continue;
            }
            $newId = function_exists('crm_last_insert_id') ? crm_last_insert_id($db, 0) : 0;
            if ($newId && function_exists('triggerAutomation')) triggerAutomation($db, 'lead_created', 'lead', $newId);
            $imported++;
        }
        unset($_SESSION['crm_lead_import']);
        crm_import_json(200, array('ok' => true, 'stage' => 'complete', 'imported' => $imported, 'failed' => count($failed), 'errors' => $failed));
    }
    crm_import_json(400, array('ok' => false, 'error' => 'Unknown import stage.'));
}
