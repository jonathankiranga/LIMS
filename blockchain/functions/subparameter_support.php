<?php
/**
 * Snapshot the currently approved component definition when a parent test result
 * is created. Existing standalone parameters are untouched when no approved
 * revision exists.
 */
function subparameterSchemaReady($conn) {
    $requiredTables = array(
        'testparameter_revisions',
        'testparameter_component_revisions',
        'test_result_component_results',
        'testparameter_revision_audit',
        'test_result_component_audit'
    );
    $checkStmt = $conn->prepare("SELECT COUNT(*) AS table_count
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?");
    if (!$checkStmt) return false;
    foreach ($requiredTables as $tableName) {
        $checkStmt->bind_param('s', $tableName);
        if (!$checkStmt->execute()) {
            $checkStmt->close();
            return false;
        }
        $row = $checkStmt->get_result()->fetch_assoc();
        if ((int)($row['table_count'] ?? 0) !== 1) {
            $checkStmt->close();
            return false;
        }
    }
    $checkStmt->close();
    return true;
}

function snapshotApprovedComponentsForResult($conn, $resultsID, $parameterID, $standardID) {
    $resultsID = (int)$resultsID;
    $parameterID = (int)$parameterID;
    $standardID = (int)$standardID;
    if ($resultsID <= 0 || $parameterID <= 0 || $standardID <= 0) {
        throw new InvalidArgumentException('Invalid result identifiers for component snapshot.');
    }

    $parameterCheck = $conn->prepare("SELECT ParameterID FROM testparameters WHERE ParameterID = ? AND StandardID = ? LIMIT 1");
    if (!$parameterCheck) throw new RuntimeException('Unable to verify standard-specific parameter for component snapshot.');
    $parameterCheck->bind_param('ii', $parameterID, $standardID);
    if (!$parameterCheck->execute()) throw new RuntimeException('Unable to verify standard-specific parameter for component snapshot.');
    $parameterExists = $parameterCheck->get_result()->num_rows > 0;
    $parameterCheck->close();
    if (!$parameterExists) return 0;

    // Allow existing LIMS registrations to continue before the additive
    // sub-parameter migration has been installed.
    $tableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
    if (!$tableCheck || $tableCheck->num_rows === 0) return 0;
    if (!subparameterSchemaReady($conn)) {
        throw new RuntimeException('The sub-parameter database migration is incomplete. Complete the migration before registering component-controlled tests.');
    }

    $stmt = $conn->prepare("SELECT RevisionID
                            FROM testparameter_revisions
                            WHERE ParameterID = ? AND RevisionStatus = 'approved'
                            ORDER BY RevisionNo DESC
                            LIMIT 1");
    if (!$stmt) throw new RuntimeException('Unable to look up approved test definition: ' . $conn->error);
    $stmt->bind_param('i', $parameterID);
    if (!$stmt->execute()) throw new RuntimeException('Unable to read approved test definition: ' . $stmt->error);
    $revision = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$revision) {
        $withdrawnStmt = $conn->prepare("SELECT COUNT(*) AS inactive_count
            FROM testparameter_revisions
            WHERE ParameterID = ? AND RevisionStatus IN ('superseded','withdrawn')");
        if (!$withdrawnStmt) throw new RuntimeException('Unable to verify component definition lifecycle.');
        $withdrawnStmt->bind_param('i', $parameterID);
        if (!$withdrawnStmt->execute()) throw new RuntimeException('Unable to verify component definition lifecycle.');
        $inactiveCount = (int)($withdrawnStmt->get_result()->fetch_assoc()['inactive_count'] ?? 0);
        $withdrawnStmt->close();
        if ($inactiveCount > 0) {
            throw new RuntimeException('This test has a withdrawn/superseded component definition but no active approved revision. Contact the laboratory administrator before registration.');
        }
        return 0;
    }
    $revisionID = (int)$revision['RevisionID'];

    $stmt = $conn->prepare("SELECT ComponentRevisionID, ComponentCode, ComponentName, ResultType,
                                   UnitOfMeasure, Method, Limits, MinLimit, MaxLimit, MRL, MRLUnit,
                                   IsMandatory, IsReportable
                            FROM testparameter_component_revisions
                            WHERE RevisionID = ? AND IsActive = 1
                            ORDER BY DisplayOrder, ComponentRevisionID");
    if (!$stmt) throw new RuntimeException('Unable to prepare component snapshot: ' . $conn->error);
    $stmt->bind_param('i', $revisionID);
    if (!$stmt->execute()) throw new RuntimeException('Unable to load approved components: ' . $stmt->error);
    $result = $stmt->get_result();

    $insert = $conn->prepare("INSERT INTO test_result_component_results
        (ParentResultsID, RevisionID, ComponentRevisionID, ComponentCode, ComponentName,
         ResultType, UnitOfMeasure, Method, Limits, MinLimit, MaxLimit, MRL, MRLUnit,
         IsMandatory, IsReportable, StatusID)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    if (!$insert) {
        $stmt->close();
        throw new RuntimeException('Unable to prepare component execution rows: ' . $conn->error);
    }

    $count = 0;
    while ($component = $result->fetch_assoc()) {
        $componentRevisionID = (int)$component['ComponentRevisionID'];
        $componentCode = (string)$component['ComponentCode'];
        $componentName = (string)$component['ComponentName'];
        $resultType = (string)$component['ResultType'];
        $unit = (string)($component['UnitOfMeasure'] ?? '');
        $method = (string)($component['Method'] ?? '');
        $limits = (string)($component['Limits'] ?? '');
        $min = ($component['MinLimit'] !== null && $component['MinLimit'] !== '') ? (float)$component['MinLimit'] : null;
        $max = ($component['MaxLimit'] !== null && $component['MaxLimit'] !== '') ? (float)$component['MaxLimit'] : null;
        $mrl = ($component['MRL'] !== null && $component['MRL'] !== '') ? (float)$component['MRL'] : null;
        $mrlUnit = (string)($component['MRLUnit'] ?? '');
        $mandatory = (int)$component['IsMandatory'];
        $reportable = (int)$component['IsReportable'];

        $insert->bind_param('iiissssssdddsii',
            $resultsID, $revisionID, $componentRevisionID, $componentCode, $componentName,
            $resultType, $unit, $method, $limits, $min, $max, $mrl, $mrlUnit, $mandatory, $reportable);
        if (!$insert->execute()) {
            $insertError = $insert->error;
            $insert->close();
            $stmt->close();
            throw new RuntimeException('Unable to snapshot component ' . $componentName . ': ' . $insertError);
        }
        $count++;
    }

    $insert->close();
    $stmt->close();
    return $count;
}


/**
 * Evaluate a restricted arithmetic expression without eval().
 * Supported syntax: component codes, decimal numbers, + - * / and parentheses.
 */
function calculateSubparameterExpression($expression, array $componentValues, $scale = 4, array $componentUnits = array(), $expectedUnit = '') {
    $expression = trim((string)$expression);
    if ($expression === '') throw new RuntimeException('The approved calculation expression is empty.');

    preg_match_all('/[0-9]+(?:\\.[0-9]+)?|[A-Za-z_][A-Za-z0-9_]*|[()+\\-*\\/]/', $expression, $matches, PREG_OFFSET_CAPTURE);
    $tokens = $matches[0];
    if (!$tokens) throw new RuntimeException('The calculation expression contains no valid tokens.');

    $cursor = 0;
    foreach ($tokens as $token) {
        $gap = substr($expression, $cursor, $token[1] - $cursor);
        if (trim($gap) !== '') throw new RuntimeException('Unsupported character in calculation expression.');
        $cursor = $token[1] + strlen($token[0]);
    }
    if (trim(substr($expression, $cursor)) !== '') throw new RuntimeException('Unsupported character in calculation expression.');

    $output = array();
    $operators = array();
    $expectOperand = true;
    $precedence = array('+' => 1, '-' => 1, '*' => 2, '/' => 2, 'u+' => 3, 'u-' => 3);

    foreach ($tokens as $entry) {
        $token = $entry[0];
        if (preg_match('/^[0-9]+(?:\\.[0-9]+)?$/', $token)) {
            if (!$expectOperand) throw new RuntimeException('Missing operator in calculation expression.');
            $output[] = array('number', (float)$token, '');
            $expectOperand = false;
        } elseif (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $token)) {
            if (!$expectOperand) throw new RuntimeException('Missing operator in calculation expression.');
            if (!array_key_exists($token, $componentValues)) {
                throw new RuntimeException('Calculation references an unavailable component: ' . $token);
            }
            $value = $componentValues[$token];
            if (!is_numeric($value)) throw new RuntimeException('Calculation component is not numeric: ' . $token);
            $output[] = array('number', (float)$value, trim((string)($componentUnits[$token] ?? '')));
            $expectOperand = false;
        } elseif ($token === '(') {
            if (!$expectOperand) throw new RuntimeException('Missing operator before parenthesis.');
            $operators[] = $token;
            $expectOperand = true;
        } elseif ($token === ')') {
            if ($expectOperand) throw new RuntimeException('Incomplete expression before closing parenthesis.');
            $foundOpen = false;
            while ($operators) {
                $op = array_pop($operators);
                if ($op === '(') { $foundOpen = true; break; }
                $output[] = array('operator', $op);
            }
            if (!$foundOpen) throw new RuntimeException('Unmatched closing parenthesis.');
            $expectOperand = false;
        } else {
            $op = $token;
            if ($expectOperand) {
                if ($op !== '+' && $op !== '-') throw new RuntimeException('An operator is missing its left operand.');
                $op = ($op === '-') ? 'u-' : 'u+';
            }
            while ($operators) {
                $top = end($operators);
                if ($top === '(') break;
                $topPrecedence = $precedence[$top] ?? 0;
                $currentPrecedence = $precedence[$op] ?? 0;
                if ($topPrecedence > $currentPrecedence || ($topPrecedence === $currentPrecedence && $op !== 'u-' && $op !== 'u+')) {
                    $output[] = array('operator', array_pop($operators));
                } else {
                    break;
                }
            }
            $operators[] = $op;
            $expectOperand = true;
        }
    }

    if ($expectOperand) throw new RuntimeException('Calculation expression ends with an operator.');
    while ($operators) {
        $op = array_pop($operators);
        if ($op === '(') throw new RuntimeException('Unmatched opening parenthesis.');
        $output[] = array('operator', $op);
    }

    $stack = array();
    foreach ($output as $item) {
        if ($item[0] === 'number') {
            $stack[] = array('value' => $item[1], 'unit' => $item[2]);
            continue;
        }
        $op = $item[1];
        if ($op === 'u-' || $op === 'u+') {
            if (count($stack) < 1) throw new RuntimeException('Invalid unary operator in calculation.');
            $operand = array_pop($stack);
            $stack[] = array('value' => ($op === 'u-') ? -$operand['value'] : $operand['value'], 'unit' => $operand['unit']);
            continue;
        }
        if (count($stack) < 2) throw new RuntimeException('Invalid calculation expression.');
        $right = array_pop($stack);
        $left = array_pop($stack);
        if ($op === '+' || $op === '-') {
            if ($left['unit'] !== $right['unit']) {
                throw new RuntimeException('Addition and subtraction require matching component units. Convert inputs in the approved method before calculation.');
            }
            $value = ($op === '+') ? $left['value'] + $right['value'] : $left['value'] - $right['value'];
            $unit = $left['unit'];
        } elseif ($op === '*') {
            $value = $left['value'] * $right['value'];
            $unit = ($left['unit'] === '') ? $right['unit'] : (($right['unit'] === '') ? $left['unit'] : $left['unit'] . '*' . $right['unit']);
        } elseif ($op === '/') {
            if ($right['value'] == 0.0) throw new RuntimeException('Division by zero in calculation.');
            $value = $left['value'] / $right['value'];
            $unit = ($right['unit'] === '') ? $left['unit'] : (($left['unit'] === $right['unit']) ? '' : $left['unit'] . '/' . $right['unit']);
        } else {
            throw new RuntimeException('Unsupported calculation operator.');
        }
        if (!is_finite($value)) throw new RuntimeException('Calculation produced a non-finite result.');
        $stack[] = array('value' => $value, 'unit' => $unit);
    }

    if (count($stack) !== 1) throw new RuntimeException('Calculation expression is incomplete.');
    $scale = max(0, min(4, (int)$scale));
    $expectedUnit = trim((string)$expectedUnit);
    if ($stack[0]['unit'] !== $expectedUnit) {
        throw new RuntimeException('The calculation output unit (' . ($stack[0]['unit'] !== '' ? $stack[0]['unit'] : 'unitless') .
            ') does not match the configured parent unit (' . ($expectedUnit !== '' ? $expectedUnit : 'unitless') . ').');
    }
    return number_format($stack[0]['value'], $scale, '.', '');
}

function getSubparameterParentDefinition($conn, $resultsID) {
    $tableCheck = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
    $revisionTableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
    if (!$tableCheck || $tableCheck->num_rows === 0 || !$revisionTableCheck || $revisionTableCheck->num_rows === 0) return null;
    if (!subparameterSchemaReady($conn)) throw new RuntimeException('The sub-parameter database migration is incomplete.');

    $stmt = $conn->prepare("SELECT rev.RevisionID, rev.ParentResultMode,
                                   rev.ParentCalculationExpression, rev.ParentRoundingScale, rev.ParentUnitOfMeasure
                            FROM test_result_component_results cr
                            INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID
                            WHERE cr.ParentResultsID = ?
                            LIMIT 1");
    if (!$stmt) throw new RuntimeException('Unable to read component parent definition: ' . $conn->error);
    $stmt->bind_param('i', $resultsID);
    if (!$stmt->execute()) throw new RuntimeException('Unable to read component parent definition: ' . $stmt->error);
    $definition = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $definition ?: null;
}

function getSubparameterCompletionState($conn, $resultsID) {
    $stmt = $conn->prepare("SELECT
        COUNT(*) AS TotalComponents,
        SUM(CASE WHEN IsMandatory = 1 AND StatusID NOT IN (2,3,4) THEN 1 ELSE 0 END) AS RequiredPending,
        SUM(CASE WHEN (MRL_Result IS NOT NULL OR ResultStatus IS NOT NULL OR RangeResult IS NOT NULL)
                      AND StatusID NOT IN (2,3,4) THEN 1 ELSE 0 END) AS EnteredPending
        FROM test_result_component_results
        WHERE ParentResultsID = ?");
    if (!$stmt) throw new RuntimeException('Unable to check component completion: ' . $conn->error);
    $stmt->bind_param('i', $resultsID);
    if (!$stmt->execute()) throw new RuntimeException('Unable to check component completion: ' . $stmt->error);
    $state = $stmt->get_result()->fetch_assoc() ?: array();
    $stmt->close();
    $state['TotalComponents'] = (int)($state['TotalComponents'] ?? 0);
    $state['RequiredPending'] = (int)($state['RequiredPending'] ?? 0);
    $state['EnteredPending'] = (int)($state['EnteredPending'] ?? 0);
    $state['Ready'] = $state['TotalComponents'] > 0
        && $state['RequiredPending'] === 0
        && $state['EnteredPending'] === 0;
    return $state;
}

function finalizeSubparameterParentIfReady($conn, $resultsID, $sampleID, $userID, $userName) {
    $definition = getSubparameterParentDefinition($conn, $resultsID);
    if (!$definition) return array('hasComponents' => false, 'ready' => true, 'parentSubmitted' => false);

    $state = getSubparameterCompletionState($conn, $resultsID);
    if (!$state['Ready']) return array('hasComponents' => true, 'ready' => false, 'parentSubmitted' => false, 'state' => $state);

    // Optional components left blank are explicitly recorded as "Not tested"
    // before the parent can proceed. This avoids silently omitting them on the COA.
    $optionalStmt = $conn->prepare("SELECT ComponentResultID, ComponentCode, ComponentName, ResultType
        FROM test_result_component_results
        WHERE ParentResultsID = ? AND IsMandatory = 0 AND StatusID = 1
          AND MRL_Result IS NULL AND ResultStatus IS NULL AND RangeResult IS NULL
        FOR UPDATE");
    if (!$optionalStmt) throw new RuntimeException('Unable to inspect optional components: ' . $conn->error);
    $optionalStmt->bind_param('i', $resultsID);
    if (!$optionalStmt->execute()) throw new RuntimeException('Unable to inspect optional components: ' . $optionalStmt->error);
    $optionalResult = $optionalStmt->get_result();
    $optionalRows = array();
    while ($optionalRow = $optionalResult->fetch_assoc()) $optionalRows[] = $optionalRow;
    $optionalStmt->close();

    if ($optionalRows) {
        $markOptional = $conn->prepare("UPDATE test_result_component_results
            SET ResultStatus = 'Not tested', User_name = ?, EnteredAt = NOW(), StatusID = 2
            WHERE ComponentResultID = ? AND StatusID = 1");
        $optionalAudit = $conn->prepare("INSERT INTO test_result_component_audit
            (ComponentResultID, ParentResultsID, ActionType, ResultType, OldValue, NewValue, Reason, UserID, UserName, CreatedAt)
            VALUES (?, ?, 'NOT_TESTED', ?, NULL, 'Not tested', 'Optional component not performed', ?, ?, CURRENT_TIMESTAMP)");
        if (!$markOptional || !$optionalAudit) throw new RuntimeException('Unable to prepare optional component disposition.');
        foreach ($optionalRows as $optionalRow) {
            $componentResultID = (int)$optionalRow['ComponentResultID'];
            $componentResultType = (string)$optionalRow['ResultType'];
            $markOptional->bind_param('si', $userName, $componentResultID);
            if (!$markOptional->execute() || $markOptional->affected_rows !== 1) {
                throw new RuntimeException('Unable to record optional component disposition.');
            }
            $optionalAudit->bind_param('iisis', $componentResultID, $resultsID, $componentResultType, $userID, $userName);
            if (!$optionalAudit->execute()) throw new RuntimeException('Unable to audit optional component disposition.');
        }
        $markOptional->close();
        $optionalAudit->close();
    }

    $mode = $definition['ParentResultMode'];
    if ($mode === 'independent') {
        return array('hasComponents' => true, 'ready' => true, 'parentSubmitted' => false, 'state' => $state);
    }

    $calculatedValue = null;
    if ($mode === 'calculated') {
        $stmt = $conn->prepare("SELECT ComponentCode, ResultType, UnitOfMeasure, MRL_Result, ResultStatus, RangeResult
                                FROM test_result_component_results
                                WHERE ParentResultsID = ?
                                ORDER BY ComponentRevisionID");
        if (!$stmt) throw new RuntimeException('Unable to load component values for calculation: ' . $conn->error);
        $stmt->bind_param('i', $resultsID);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load component values for calculation: ' . $stmt->error);
        $result = $stmt->get_result();
        $values = array();
        $units = array();
        while ($row = $result->fetch_assoc()) {
            $units[$row['ComponentCode']] = trim((string)($row['UnitOfMeasure'] ?? ''));
            $values[$row['ComponentCode']] = ($row['ResultType'] === 'quantitativeField')
                ? $row['MRL_Result']
                : (($row['ResultType'] === 'qualitativeField') ? $row['ResultStatus'] : $row['RangeResult']);
        }
        $stmt->close();
        $calculatedValue = calculateSubparameterExpression(
            $definition['ParentCalculationExpression'],
            $values,
            (int)($definition['ParentRoundingScale'] ?? 4),
            $units,
            (string)($definition['ParentUnitOfMeasure'] ?? '')
        );
        if (abs((float)$calculatedValue) > 999999.9999) {
            throw new RuntimeException('Calculated parent result exceeds the supported numeric storage range.');
        }
    }

    if ($mode === 'calculated') {
        $stmt = $conn->prepare("UPDATE test_results
                                SET MRL_Result = ?, ResultStatus = NULL, RangeResult = NULL,
                                    User_name = ?, StatusID = 2, updated_at = NOW()
                                WHERE resultsID = ? AND StatusID = 1");
        if (!$stmt) throw new RuntimeException('Unable to prepare calculated parent result: ' . $conn->error);
        $stmt->bind_param('ssi', $calculatedValue, $userName, $resultsID);
    } else {
        $stmt = $conn->prepare("UPDATE test_results
                                SET StatusID = 2, updated_at = NOW()
                                WHERE resultsID = ? AND StatusID = 1");
        if (!$stmt) throw new RuntimeException('Unable to prepare parent completion update: ' . $conn->error);
        $stmt->bind_param('i', $resultsID);
    }

    if (!$stmt->execute()) throw new RuntimeException('Unable to submit completed parent test: ' . $stmt->error);
    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated === 1 && $mode === 'calculated') {
        $parameterName = '';
        $nameStmt = $conn->prepare("SELECT tp.ParameterName
                                    FROM test_results tr
                                    LEFT JOIN testparameters tp
                                      ON tp.ParameterID = tr.ParameterID AND tp.StandardID = tr.StandardID
                                    WHERE tr.resultsID = ? LIMIT 1");
        if ($nameStmt) {
            $nameStmt->bind_param('i', $resultsID);
            $nameStmt->execute();
            $nameRow = $nameStmt->get_result()->fetch_assoc();
            $parameterName = (string)($nameRow['ParameterName'] ?? 'Calculated parent result');
            $nameStmt->close();
        }
        $resultType = 'quantitativeField';
        $actionType = 'CALCULATED';
        $auditStmt = $conn->prepare("INSERT INTO test_result_audit_trail
            (resultsID, SampleID, ParameterName, ResultType, ResultValue, ActionType, UserID, UserName, CreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
        if (!$auditStmt) throw new RuntimeException('Unable to prepare calculated result audit: ' . $conn->error);
        $auditStmt->bind_param('isssssis', $resultsID, $sampleID, $parameterName, $resultType,
            $calculatedValue, $actionType, $userID, $userName);
        if (!$auditStmt->execute()) throw new RuntimeException('Unable to record calculated result audit: ' . $auditStmt->error);
        $auditStmt->close();
    }

    return array(
        'hasComponents' => true,
        'ready' => true,
        'parentSubmitted' => ($updated === 1),
        'calculatedValue' => $calculatedValue,
        'mode' => $mode,
        'state' => $state
    );
}

function assertSubparameterParentCanBeSubmitted($conn, $resultsID) {
    $definition = getSubparameterParentDefinition($conn, $resultsID);
    if (!$definition) return;
    if ($definition['ParentResultMode'] === 'grouping' || $definition['ParentResultMode'] === 'calculated') {
        throw new RuntimeException('This parent result is controlled by its components and cannot be entered manually.');
    }
    $state = getSubparameterCompletionState($conn, $resultsID);
    if (!$state['Ready']) {
        throw new RuntimeException('Complete all required components and submit any entered optional components before submitting the parent result.');
    }
}


function auditSubparameterStatusTransition($conn, array $parentResultIDs, $oldStatus, $actionType, $userID, $reason = '') {
    if (!subparameterSchemaReady($conn)) throw new RuntimeException('The sub-parameter database migration is incomplete.');
    $parentResultIDs = array_values(array_unique(array_filter(array_map('intval', $parentResultIDs))));
    if (!$parentResultIDs) return 0;

    $userName = 'User ID ' . (int)$userID;
    $userStmt = $conn->prepare("SELECT full_name FROM users WHERE user_id = ? LIMIT 1");
    if ($userStmt) {
        $userStmt->bind_param('i', $userID);
        if ($userStmt->execute()) {
            $userRow = $userStmt->get_result()->fetch_assoc();
            if (!empty($userRow['full_name'])) $userName = (string)$userRow['full_name'];
        }
        $userStmt->close();
    }

    $placeholders = implode(',', array_fill(0, count($parentResultIDs), '?'));
    $sql = "INSERT INTO test_result_component_audit
        (ComponentResultID, ParentResultsID, ActionType, ResultType, OldValue, NewValue, Reason, UserID, UserName, CreatedAt)
        SELECT ComponentResultID, ParentResultsID, ?, ResultType, NULL, NULL, ?, ?, ?, CURRENT_TIMESTAMP
        FROM test_result_component_results
        WHERE ParentResultsID IN ($placeholders) AND StatusID = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new RuntimeException('Unable to prepare component approval audit: ' . $conn->error);

    $types = 'ssis' . str_repeat('i', count($parentResultIDs) + 1);
    $bind = array($types, $actionType, $reason, (int)$userID, $userName);
    foreach ($parentResultIDs as $index => $parentID) $bind[] = &$parentResultIDs[$index];
    $bind[] = &$oldStatus;
    call_user_func_array(array($stmt, 'bind_param'), $bind);

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Unable to record component approval audit: ' . $error);
    }
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}
