<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once '../db_connection.php';
require_once '../functions/subparameter_support.php';

header('Content-Type: application/json; charset=utf-8');

$userID = (int)($_SESSION['UserID'] ?? 0);
$userName = trim((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''));
$isAdministrator = ($userID === 1)
    || (isset($_SESSION['role']) && strtolower((string)$_SESSION['role']) === 'admin')
    || (isset($_SESSION['department']) && strtolower((string)$_SESSION['department']) === 'admin');
if (!$isAdministrator || $userID <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Administrator access is required.']);
    exit;
}

$requiredTables = array(
    'testparameter_revisions',
    'testparameter_component_revisions',
    'test_result_component_results',
    'testparameter_revision_audit',
    'test_result_component_audit',
    'test_result_parent_correction_audit'
);
foreach ($requiredTables as $requiredTable) {
    $tableCheck = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($requiredTable) . "'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'The sub-parameter database migration is incomplete or has not been applied.']);
        exit;
    }
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request data.']);
    exit;
}

$action = strtolower(trim((string)($data['action'] ?? 'save')));
$parameterID = (int)($data['parameterID'] ?? 0);
$standardID = (int)($data['standardID'] ?? 0);
$revisionID = (int)($data['revisionID'] ?? 0);

if ($parameterID <= 0 || $standardID <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid parameter and standard are required.']);
    exit;
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("SELECT tp.ParameterID, tp.StandardID, tp.ParameterName, tp.Category, tp.UnitOfMeasure,
                                   COALESCE(NULLIF(sm.standard_method, ''), tp.Method) AS Method, tp.Limits, tp.MinLimit, tp.MaxLimit, tp.MRL, tp.MRLUnit,
                                   COALESCE(bp.ResultType, tp.ResultType, 'quantitativeField') AS ParentResultType
                            FROM testparameters tp
                            LEFT JOIN baseparameters bp ON bp.ParameterID = tp.BaseID
                            LEFT JOIN teststandards ts ON ts.StandardID = tp.StandardID
                            LEFT JOIN standard_methods sm ON sm.MethodID = ts.sm
                            WHERE tp.ParameterID = ? AND tp.StandardID = ?
                            LIMIT 1 FOR UPDATE");
    if (!$stmt) throw new Exception('Unable to prepare parameter lookup: ' . $conn->error);
    $stmt->bind_param('ii', $parameterID, $standardID);
    if (!$stmt->execute()) throw new Exception('Unable to load selected parameter: ' . $stmt->error);
    $parameter = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$parameter) throw new Exception('The selected parameter does not belong to this standard.');

    if ($action === 'submit' || $action === 'approve' || $action === 'return') {
        if ($standardID <= 0) throw new Exception('A valid standard is required.');
        if ($revisionID <= 0) throw new Exception('A revision must be selected.');
        $stmt = $conn->prepare("SELECT RevisionID, RevisionNo, RevisionStatus, CreatedBy, ParentResultMode, ParentResultType, ParentCalculationExpression, ParentRoundingScale, ParentUnitOfMeasure
                                FROM testparameter_revisions
                                WHERE RevisionID = ? AND ParameterID = ?
                                FOR UPDATE");
        if (!$stmt) throw new Exception('Unable to prepare revision lookup: ' . $conn->error);
        $stmt->bind_param('ii', $revisionID, $parameterID);
        if (!$stmt->execute()) throw new Exception('Unable to load revision: ' . $stmt->error);
        $revision = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$revision) throw new Exception('The selected revision was not found.');

        $countStmt = $conn->prepare("SELECT COUNT(*) AS ComponentCount
                                     FROM testparameter_component_revisions
                                     WHERE RevisionID = ? AND IsActive = 1");
        $countStmt->bind_param('i', $revisionID);
        $countStmt->execute();
        $componentCount = (int)$countStmt->get_result()->fetch_assoc()['ComponentCount'];
        $countStmt->close();
        if ($componentCount < 1) throw new Exception('Add at least one active component before submitting a revision.');

        if ($action === 'submit') {
            if ($revision['RevisionStatus'] !== 'draft' || (int)$revision['CreatedBy'] !== $userID) {
                throw new Exception('Only the creator can submit their own draft revision.');
            }
            $stmt = $conn->prepare("UPDATE testparameter_revisions
                                    SET RevisionStatus = 'under_review', SubmittedBy = ?, SubmittedAt = NOW()
                                    WHERE RevisionID = ? AND RevisionStatus = 'draft'");
            $stmt->bind_param('ii', $userID, $revisionID);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new Exception('The draft could not be submitted for review.');
            $stmt->close();

            $auditDetails = json_encode(['revision_no' => (int)$revision['RevisionNo']]);
            $stmt = $conn->prepare("INSERT INTO testparameter_revision_audit
                (RevisionID, ActionType, OldStatus, NewStatus, Details, UserID, UserName)
                VALUES (?, 'SUBMITTED', 'draft', 'under_review', ?, ?, ?)");
            $stmt->bind_param('isis', $revisionID, $auditDetails, $userID, $userName);
            if (!$stmt->execute()) throw new Exception('Unable to record revision submission audit.');
            $stmt->close();

            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'Revision submitted for independent review.']);
            exit;
        }

        if ($action === 'return') {
            $returnReason = trim((string)($data['reason'] ?? ''));
            if (!$isAdministrator || (int)$revision['CreatedBy'] === $userID) {
                throw new Exception('A different administrator must return this revision for correction.');
            }
            if ($revision['RevisionStatus'] !== 'under_review') throw new Exception('Only a revision under review can be returned.');
            if ($returnReason === '') throw new Exception('A reason is required when returning a revision for correction.');

            $stmt = $conn->prepare("UPDATE testparameter_revisions
                SET RevisionStatus = 'draft', SubmittedBy = NULL, SubmittedAt = NULL
                WHERE RevisionID = ? AND RevisionStatus = 'under_review'");
            $stmt->bind_param('i', $revisionID);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new Exception('The revision could not be returned.');
            $stmt->close();

            $returnDetails = json_encode(['revision_no' => (int)$revision['RevisionNo'], 'reason' => $returnReason]);
            $stmt = $conn->prepare("INSERT INTO testparameter_revision_audit
                (RevisionID, ActionType, OldStatus, NewStatus, Details, UserID, UserName)
                VALUES (?, 'RETURNED', 'under_review', 'draft', ?, ?, ?)");
            $stmt->bind_param('isis', $revisionID, $returnDetails, $userID, $userName);
            if (!$stmt->execute()) throw new Exception('Unable to record revision return audit.');
            $stmt->close();

            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'Revision returned to its creator with the review reason recorded.']);
            exit;
        }

        if (!$isAdministrator || (int)$revision['CreatedBy'] === $userID) {
            throw new Exception('A different administrator must approve this revision.');
        }
        if ($revision['RevisionStatus'] !== 'under_review') {
            throw new Exception('Only a revision awaiting review can be approved.');
        }
        if ($revision['ParentResultMode'] === 'calculated') {
            if (($revision['ParentResultType'] ?? '') !== 'quantitativeField') throw new Exception('A calculated parent must have a quantitative result type.');
            $codeStmt = $conn->prepare("SELECT ComponentCode, UnitOfMeasure, ResultType FROM testparameter_component_revisions WHERE RevisionID = ? AND IsActive = 1");
            $codeStmt->bind_param('i', $revisionID);
            $codeStmt->execute();
            $codeResult = $codeStmt->get_result();
            $dummyValues = array();
            $dummyUnits = array();
            $componentTypes = array();
            while ($codeRow = $codeResult->fetch_assoc()) {
                $dummyValues[$codeRow['ComponentCode']] = 1;
                $dummyUnits[$codeRow['ComponentCode']] = trim((string)($codeRow['UnitOfMeasure'] ?? ''));
                $componentTypes[$codeRow['ComponentCode']] = $codeRow['ResultType'];
            }
            preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', (string)$revision['ParentCalculationExpression'], $referencedCodes);
            if (empty($referencedCodes[0])) throw new Exception('A calculated parent must reference at least one component code.');
            foreach (array_unique($referencedCodes[0]) as $referencedCode) {
                if (!isset($componentTypes[$referencedCode])) throw new Exception('Calculation references an unknown component code: ' . $referencedCode);
                if ($componentTypes[$referencedCode] !== 'quantitativeField') throw new Exception('Calculated parent expressions may use quantitative components only: ' . $referencedCode);
            }
            $codeStmt->close();
            calculateSubparameterExpression(
                $revision['ParentCalculationExpression'],
                $dummyValues,
                (int)($revision['ParentRoundingScale'] ?? 4),
                $dummyUnits,
                (string)($revision['ParentUnitOfMeasure'] ?? '')
            );
        }

        $previousStmt = $conn->prepare("SELECT RevisionID, RevisionNo FROM testparameter_revisions
                                          WHERE ParameterID = ? AND RevisionStatus = 'approved'
                                          FOR UPDATE");
        $previousStmt->bind_param('i', $parameterID);
        $previousStmt->execute();
        $previousRevision = $previousStmt->get_result()->fetch_assoc();
        $previousStmt->close();

        $stmt = $conn->prepare("UPDATE testparameter_revisions
                                SET RevisionStatus = 'superseded'
                                WHERE ParameterID = ? AND RevisionStatus = 'approved'");
        $stmt->bind_param('i', $parameterID);
        if (!$stmt->execute()) throw new Exception('Unable to supersede the previous approved revision.');
        $stmt->close();

        if ($previousRevision) {
            $previousDetails = json_encode(['revision_no' => (int)$previousRevision['RevisionNo'], 'superseded_by' => (int)$revision['RevisionNo']]);
            $previousAudit = $conn->prepare("INSERT INTO testparameter_revision_audit
                (RevisionID, ActionType, OldStatus, NewStatus, Details, UserID, UserName)
                VALUES (?, 'SUPERSEDED', 'approved', 'superseded', ?, ?, ?)");
            $previousAudit->bind_param('isis', $previousRevision['RevisionID'], $previousDetails, $userID, $userName);
            if (!$previousAudit->execute()) throw new Exception('Unable to record superseded revision audit.');
            $previousAudit->close();
        }

        $stmt = $conn->prepare("UPDATE testparameter_revisions
                                SET RevisionStatus = 'approved', ApprovedBy = ?, ApprovedAt = NOW(), EffectiveFrom = NOW()
                                WHERE RevisionID = ? AND RevisionStatus = 'under_review'");
        $stmt->bind_param('ii', $userID, $revisionID);
        if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new Exception('The revision could not be approved.');
        $stmt->close();

        $auditDetails = json_encode(['revision_no' => (int)$revision['RevisionNo']]);
        $stmt = $conn->prepare("INSERT INTO testparameter_revision_audit
            (RevisionID, ActionType, OldStatus, NewStatus, Details, UserID, UserName)
            VALUES (?, 'APPROVED', 'under_review', 'approved', ?, ?, ?)");
        $stmt->bind_param('isis', $revisionID, $auditDetails, $userID, $userName);
        if (!$stmt->execute()) throw new Exception('Unable to record revision approval audit.');
        $stmt->close();

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Sub-parameter definition approved. It will apply to new sample executions only.']);
        exit;
    }

    if ($action !== 'save') throw new Exception('Unsupported action.');
    $mode = (string)($data['parentResultMode'] ?? 'grouping');
    $allowedModes = ['grouping', 'independent', 'calculated'];
    if (!in_array($mode, $allowedModes, true)) throw new Exception('Invalid parent result mode.');
    $parentCalculation = trim((string)($data['parentCalculationExpression'] ?? ''));
    $roundingScale = (int)($data['parentRoundingScale'] ?? 4);
    if ($roundingScale < 0 || $roundingScale > 4) throw new Exception('Parent rounding scale must be between 0 and 4 decimal places.');
    if ($mode === 'calculated' && $parentCalculation === '') {
        throw new Exception('A documented parent calculation expression is required for a calculated-result parent.');
    }
    if ($mode !== 'calculated') $parentCalculation = '';

    $components = $data['components'] ?? null;
    if (!is_array($components) || count($components) < 1) throw new Exception('Add at least one component.');
    if (count($components) > 100) throw new Exception('A maximum of 100 components is allowed per test definition.');

    $validated = [];
    $codes = [];
    foreach ($components as $index => $component) {
        if (!is_array($component)) throw new Exception('Invalid component row.');
        $code = trim((string)($component['ComponentCode'] ?? ''));
        $name = trim((string)($component['ComponentName'] ?? ''));
        $type = (string)($component['ResultType'] ?? 'quantitativeField');
        if (!preg_match('/^[A-Za-z0-9_-]{1,60}$/', $code)) throw new Exception('Each component requires a code using letters, numbers, hyphens or underscores.');
        if ($name === '' || mb_strlen($name) > 255) throw new Exception('Each component requires a name of no more than 255 characters.');
        if (isset($codes[strtolower($code)])) throw new Exception('Component codes must be unique within a test definition.');
        $codes[strtolower($code)] = true;
        if (!in_array($type, ['quantitativeField', 'qualitativeField', 'rangeField'], true)) throw new Exception('Unsupported result type for component ' . $name . '.');

        $minRaw = trim((string)($component['MinLimit'] ?? ''));
        $maxRaw = trim((string)($component['MaxLimit'] ?? ''));
        $mrlRaw = trim((string)($component['MRL'] ?? ''));
        foreach (array('minimum limit' => $minRaw, 'maximum limit' => $maxRaw, 'MRL' => $mrlRaw) as $label => $rawValue) {
            if ($rawValue !== '' && !is_numeric($rawValue)) throw new Exception('The ' . $label . ' for ' . $name . ' must be numeric.');
        }
        $min = $minRaw !== '' ? (float)$minRaw : null;
        $max = $maxRaw !== '' ? (float)$maxRaw : null;
        $mrl = $mrlRaw !== '' ? (float)$mrlRaw : null;
        $unit = trim((string)($component['UnitOfMeasure'] ?? ''));
        $mrlUnit = trim((string)($component['MRLUnit'] ?? ''));
        if ($min !== null && $max !== null && $min > $max) throw new Exception('Minimum limit cannot exceed maximum limit for ' . $name . '.');
        if (($min !== null || $max !== null || $mrl !== null) && $unit === '') {
            throw new Exception('A unit of measure is required when limits or MRL are configured for ' . $name . '.');
        }
        if ($mrl !== null && $mrlUnit === '') $mrlUnit = $unit;
        if ($mrl !== null && $mrlUnit !== $unit) {
            throw new Exception('The MRL unit must match the component result unit unless a validated conversion is configured: ' . $name . '.');
        }

        $validated[] = [
            'ComponentCode' => $code,
            'ComponentName' => $name,
            'DisplayOrder' => (int)($component['DisplayOrder'] ?? ($index + 1)),
            'ResultType' => $type,
            'UnitOfMeasure' => $unit,
            'Method' => trim((string)($component['Method'] ?? '')),
            'Limits' => trim((string)($component['Limits'] ?? '')),
            'MinLimit' => $min,
            'MaxLimit' => $max,
            'MRL' => $mrl,
            'MRLUnit' => $mrlUnit,
            'IsMandatory' => !empty($component['IsMandatory']) ? 1 : 0,
            'IsReportable' => !empty($component['IsReportable']) ? 1 : 0,
            'CalculationExpression' => trim((string)($component['CalculationExpression'] ?? ''))
        ];
    }

    if ($revisionID > 0) {
        $stmt = $conn->prepare("SELECT RevisionNo, RevisionStatus, CreatedBy FROM testparameter_revisions
                                WHERE RevisionID = ? AND ParameterID = ? FOR UPDATE");
        $stmt->bind_param('ii', $revisionID, $parameterID);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$existing || $existing['RevisionStatus'] !== 'draft' || (int)$existing['CreatedBy'] !== $userID) {
            throw new Exception('Only your own draft revision can be edited.');
        }
        $stmt = $conn->prepare("UPDATE testparameter_revisions
            SET ParameterName = ?, Category = ?, ParentResultMode = ?, ParentResultType = ?,
                ParentCalculationExpression = ?, ParentUnitOfMeasure = ?, ParentMethod = ?, ParentLimits = ?,
                ParentMRL = ?, ParentMRLUnit = ?, ParentMinLimit = ?, ParentMaxLimit = ?, ParentRoundingScale = ?
            WHERE RevisionID = ?");
        $stmt->bind_param('ssssssssdsddii', $parameter['ParameterName'], $parameter['Category'], $mode,
            $parameter['ParentResultType'], $parentCalculation, $parameter['UnitOfMeasure'],
            $parameter['Method'], $parameter['Limits'], $parameter['MRL'], $parameter['MRLUnit'],
            $parameter['MinLimit'], $parameter['MaxLimit'], $roundingScale, $revisionID);
        if (!$stmt->execute()) throw new Exception('Unable to update draft revision: ' . $stmt->error);
        $stmt->close();
        $stmt = $conn->prepare("DELETE FROM testparameter_component_revisions WHERE RevisionID = ?");
        $stmt->bind_param('i', $revisionID);
        if (!$stmt->execute()) throw new Exception('Unable to replace draft components.');
        $stmt->close();
        $oldStatus = 'draft';
        $revisionNo = (int)$existing['RevisionNo'];
    } else {
        $latestStmt = $conn->prepare("SELECT RevisionStatus, CreatedBy FROM testparameter_revisions
                                      WHERE ParameterID = ? ORDER BY RevisionNo DESC LIMIT 1 FOR UPDATE");
        $latestStmt->bind_param('i', $parameterID);
        $latestStmt->execute();
        $latestRevision = $latestStmt->get_result()->fetch_assoc();
        $latestStmt->close();
        if ($latestRevision && $latestRevision['RevisionStatus'] === 'under_review') {
            throw new Exception('The current revision is awaiting independent review. Wait for that decision before creating another draft.');
        }
        if ($latestRevision && $latestRevision['RevisionStatus'] === 'draft') {
            throw new Exception('A draft revision already exists. Reopen that draft instead of creating a duplicate.');
        }

        $stmt = $conn->prepare("SELECT COALESCE(MAX(RevisionNo), 0) + 1 AS NextRevision
                                FROM testparameter_revisions
                                WHERE ParameterID = ?");
        $stmt->bind_param('i', $parameterID);
        $stmt->execute();
        $revisionNo = (int)$stmt->get_result()->fetch_assoc()['NextRevision'];
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO testparameter_revisions
            (ParameterID, RevisionNo, ParameterName, Category, ParentResultMode, ParentResultType,
             ParentUnitOfMeasure, ParentMethod, ParentLimits, ParentMRL, ParentMRLUnit, ParentMinLimit, ParentMaxLimit,
             ParentCalculationExpression, ParentRoundingScale, RevisionStatus, CreatedBy, CreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, NOW())");
        $stmt->bind_param('iisssssssdsddsii', $parameterID, $revisionNo, $parameter['ParameterName'],
            $parameter['Category'], $mode, $parameter['ParentResultType'], $parameter['UnitOfMeasure'],
            $parameter['Method'], $parameter['Limits'], $parameter['MRL'], $parameter['MRLUnit'],
            $parameter['MinLimit'], $parameter['MaxLimit'], $parentCalculation, $roundingScale, $userID);
        if (!$stmt->execute()) throw new Exception('Unable to create draft revision: ' . $stmt->error);
        $revisionID = (int)$conn->insert_id;
        $stmt->close();
        $oldStatus = null;
    }

    $insert = $conn->prepare("INSERT INTO testparameter_component_revisions
        (RevisionID, ComponentCode, ComponentName, DisplayOrder, ResultType, UnitOfMeasure, Method,
         Limits, MinLimit, MaxLimit, MRL, MRLUnit, IsMandatory, IsReportable, CalculationExpression, IsActive)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    if (!$insert) throw new Exception('Unable to prepare component save: ' . $conn->error);
    foreach ($validated as $component) {
        $insert->bind_param('ississssdddsiis',
            $revisionID, $component['ComponentCode'], $component['ComponentName'], $component['DisplayOrder'],
            $component['ResultType'], $component['UnitOfMeasure'], $component['Method'], $component['Limits'],
            $component['MinLimit'], $component['MaxLimit'], $component['MRL'], $component['MRLUnit'],
            $component['IsMandatory'], $component['IsReportable'], $component['CalculationExpression']);
        if (!$insert->execute()) throw new Exception('Unable to save component ' . $component['ComponentName'] . ': ' . $insert->error);
    }
    $insert->close();

    $auditDetails = json_encode(['revision_no' => $revisionNo, 'parent_result_mode' => $mode, 'component_count' => count($validated), 'components' => $validated]);
    $stmt = $conn->prepare("INSERT INTO testparameter_revision_audit
        (RevisionID, ActionType, OldStatus, NewStatus, Details, UserID, UserName)
        VALUES (?, 'DRAFT_SAVED', ?, 'draft', ?, ?, ?)");
    $stmt->bind_param('issis', $revisionID, $oldStatus, $auditDetails, $userID, $userName);
    if (!$stmt->execute()) throw new Exception('Unable to record draft audit.');
    $stmt->close();

    $conn->commit();
    echo json_encode(['success' => true, 'revisionID' => $revisionID, 'revisionNo' => $revisionNo,
                      'message' => 'Draft revision saved. It does not affect sample execution until independently approved.']);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
$conn->close();
?>