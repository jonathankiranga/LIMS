<?php
/**
 * Snapshot the currently approved component definition when a parent test result
 * is created. Existing standalone parameters are untouched when no approved
 * revision exists.
 */
function snapshotApprovedComponentsForResult($conn, $resultsID, $parameterID, $standardID) {
    $resultsID = (int)$resultsID;
    $parameterID = (int)$parameterID;
    $standardID = (int)$standardID;
    if ($resultsID <= 0 || $parameterID <= 0 || $standardID <= 0) {
        throw new InvalidArgumentException('Invalid result identifiers for component snapshot.');
    }

    // Allow existing LIMS registrations to continue before the additive
    // sub-parameter migration has been installed.
    $tableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return 0;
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

    if (!$revision) return 0;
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
function calculateSubparameterExpression($expression, array $componentValues, $scale = 4) {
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
            $output[] = array('number', (float)$token);
            $expectOperand = false;
        } elseif (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $token)) {
            if (!$expectOperand) throw new RuntimeException('Missing operator in calculation expression.');
            if (!array_key_exists($token, $componentValues)) {
                throw new RuntimeException('Calculation references an unavailable component: ' . $token);
            }
            $value = $componentValues[$token];
            if (!is_numeric($value)) throw new RuntimeException('Calculation component is not numeric: ' . $token);
            $output[] = array('number', (float)$value);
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
            $stack[] = $item[1];
            continue;
        }
        $op = $item[1];
        if ($op === 'u-' || $op === 'u+') {
            if (count($stack) < 1) throw new RuntimeException('Invalid unary operator in calculation.');
            $value = array_pop($stack);
            $stack[] = ($op === 'u-') ? -$value : $value;
            continue;
        }
        if (count($stack) < 2) throw new RuntimeException('Invalid calculation expression.');
        $right = array_pop($stack);
        $left = array_pop($stack);
        if ($op === '+') $value = $left + $right;
        elseif ($op === '-') $value = $left - $right;
        elseif ($op === '*') $value = $left * $right;
        elseif ($op === '/') {
            if ($right == 0.0) throw new RuntimeException('Division by zero in calculation.');
            $value = $left / $right;
        } else {
            throw new RuntimeException('Unsupported calculation operator.');
        }
        if (!is_finite($value)) throw new RuntimeException('Calculation produced a non-finite result.');
        $stack[] = $value;
    }

    if (count($stack) !== 1) throw new RuntimeException('Calculation expression is incomplete.');
    $scale = max(0, min(10, (int)$scale));
    return number_format($stack[0], $scale, '.', '');
}
