<?php
require '../db_connection.php';
require_once '../functions/functions.php';
header('Content-Type: application/json; charset=utf-8');

$sampleID = trim((string)($_REQUEST['SampleID'] ?? $_REQUEST['sampleID'] ?? ''));
$headerID = (int)($_REQUEST['HeaderID'] ?? 0);
if ($sampleID === '' || $headerID <= 0) {
    echo json_encode(['success' => false, 'message' => 'Sample ID and header ID are required.']);
    exit;
}

// Keep approval-window result grading identical to the COA reports.
function validateresults($row) {
    $results = array('results' => '', 'standard' => '', 'grade' => '');
    if (isset($row['MRL_Result']) && $row['MRL_Result'] !== null && $row['MRL_Result'] !== '') {
        $unit = trim((string)($row['MRLUnit'] ?? '')) !== '' ? $row['MRLUnit'] : ($row['UnitOfMeasure'] ?? '');
        $results['results'] = (function_exists('formatResultNumber')
            ? formatResultNumber($row, $row['MRL_Result'])
            : (string)$row['MRL_Result']) . ' ' . (string)$unit;
        $hasMRL = isset($row['MRL']) && $row['MRL'] !== null && trim((string)$row['MRL']) !== '';
        $hasMin = isset($row['MinLimit']) && $row['MinLimit'] !== null && trim((string)$row['MinLimit']) !== '';
        $hasMax = isset($row['MaxLimit']) && $row['MaxLimit'] !== null && trim((string)$row['MaxLimit']) !== '';
        if ($hasMRL) {
            $results['standard'] = $row['MRL'];
            $results['grade'] = ((float)$row['MRL_Result'] < (float)$row['MRL']) ? 'green' : 'red';
        } elseif ($hasMin || $hasMax) {
            $results['standard'] = ($hasMin ? $row['MinLimit'] : '-') . ' - ' . ($hasMax ? $row['MaxLimit'] : '-');
            $results['grade'] = 'green';
            if ($hasMin && (float)$row['MRL_Result'] < (float)$row['MinLimit']) $results['grade'] = 'blue';
            if ($hasMax && (float)$row['MRL_Result'] > (float)$row['MaxLimit']) $results['grade'] = 'red';
        } else {
            $results['standard'] = $row['Limits'] ?? '';
            $results['grade'] = '';
        }
    }
    if (isset($row['ResultStatus']) && $row['ResultStatus'] !== null && $row['ResultStatus'] !== '') {
        $results['results'] = (string)$row['ResultStatus'];
        $results['standard'] = '-';
        $results['grade'] = '';
    }
    if (isset($row['RangeResult']) && $row['RangeResult'] !== null && $row['RangeResult'] !== '') {
        $results['results'] = (function_exists('formatResultNumber')
            ? formatResultNumber($row, $row['RangeResult'])
            : (string)$row['RangeResult']) . ' ' . (string)($row['UnitOfMeasure'] ?? '');
        $results['standard'] = (string)($row['MinLimit'] ?? '') . ' - ' . (string)($row['MaxLimit'] ?? '');
        $hasMin = isset($row['MinLimit']) && trim((string)$row['MinLimit']) !== '';
        $hasMax = isset($row['MaxLimit']) && trim((string)$row['MaxLimit']) !== '';
        $results['grade'] = 'green';

        if ($hasMin && (float)$row['RangeResult'] < (float)$row['MinLimit']) {
            $results['grade'] = 'blue';
        } elseif ($hasMax && (float)$row['RangeResult'] > (float)$row['MaxLimit']) {
            $results['grade'] = 'red';
        }
    }
    return $results;
}

function coaTextDefaults($conn, $sampleID, $headerID) {
    $defaults = ['ResultsInterpretation' => '', 'StatementOfConformity' => '', 'Notes' => ''];

    $stmt = $conn->prepare("SELECT ts.Description
        FROM test_results tr
        JOIN teststandards ts ON ts.StandardID = tr.StandardID
        WHERE tr.SampleID = ? AND tr.HeaderID = ?
        ORDER BY tr.resultsID DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('si', $sampleID, $headerID);
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            $defaults['Notes'] = (string)($row['Description'] ?? '');
        }
        $stmt->close();
    }

    $result = $conn->query("SELECT confvalue FROM config WHERE confname = 'Conformity' LIMIT 1");
    if ($result && ($row = $result->fetch_assoc())) {
        $defaults['StatementOfConformity'] = (string)($row['confvalue'] ?? '');
    }

    // Use the same parameter mapping as ajax/get_test_results.php.
    // Some result rows reference testparameters.BaseID rather than ParameterID.
    $componentTableCheck = $conn->query("SHOW TABLES LIKE 'test_result_component_results'");
    $revisionTableCheck = $conn->query("SHOW TABLES LIKE 'testparameter_revisions'");
    $hasComponentTable = $componentTableCheck && $componentTableCheck->num_rows > 0
        && $revisionTableCheck && $revisionTableCheck->num_rows > 0;
    $parentModeSelect = $hasComponentTable
        ? "(SELECT rev.ParentResultMode FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS ParentResultMode,
           (SELECT rev.ParameterName FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParameterName,
           (SELECT rev.Category FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionCategory,
           (SELECT rev.ParentResultType FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentResultType,
           (SELECT rev.ParentUnitOfMeasure FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentUnit,
           (SELECT rev.ParentMethod FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentMethod,
           (SELECT rev.ParentLimits FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentLimits,
           (SELECT rev.ParentMRL FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentMRL,
           (SELECT rev.ParentMRLUnit FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentMRLUnit,
           (SELECT rev.ParentMinLimit FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentMinLimit,
           (SELECT rev.ParentMaxLimit FROM test_result_component_results cr INNER JOIN testparameter_revisions rev ON rev.RevisionID = cr.RevisionID WHERE cr.ParentResultsID = tr.resultsID LIMIT 1) AS RevisionParentMaxLimit"
        : "NULL AS ParentResultMode, NULL AS RevisionParameterName, NULL AS RevisionCategory,
           NULL AS RevisionParentResultType, NULL AS RevisionParentUnit, NULL AS RevisionParentMethod,
           NULL AS RevisionParentLimits, NULL AS RevisionParentMRL, NULL AS RevisionParentMRLUnit,
           NULL AS RevisionParentMinLimit, NULL AS RevisionParentMaxLimit";
    $stmt = $conn->prepare("SELECT tr.*, tp.ParameterName, tp.MinLimit, tp.MaxLimit, tp.MRL, tp.MRLUnit,
                                  tp.UnitOfMeasure, tp.ResultType AS ParameterResultType,
                                  COALESCE(bp.ResultType, tp.ResultType, 'quantitativeField') AS ResultType, " . $parentModeSelect . "
        FROM test_results tr
        LEFT JOIN testparameters tp
          ON tp.StandardID = tr.StandardID
         AND tp.ParameterID = COALESCE(
              (SELECT exact_tp.ParameterID FROM testparameters exact_tp
               WHERE exact_tp.ParameterID = tr.ParameterID AND exact_tp.StandardID = tr.StandardID
               LIMIT 1),
              (SELECT MIN(base_tp.ParameterID) FROM testparameters base_tp
               WHERE base_tp.BaseID = tr.ParameterID AND base_tp.StandardID = tr.StandardID
                 AND (SELECT COUNT(DISTINCT category_check.Category)
                      FROM testparameters category_check
                      WHERE category_check.BaseID = tr.ParameterID
                        AND category_check.StandardID = tr.StandardID) = 1)
         )
        LEFT JOIN baseparameters bp ON tp.BaseID = bp.ParameterID
        WHERE tr.SampleID = ? AND tr.HeaderID = ? AND tr.StatusID IN (2,3,4)
        ORDER BY tr.resultsID");
    if ($stmt) {
        $stmt->bind_param('si', $sampleID, $headerID);
        if ($stmt->execute()) {
            $rs = $stmt->get_result();
            $parts = [];
            while ($r = $rs->fetch_assoc()) {
                // A grouping-only parent is a label; component measurements
                // are the reportable observations and must not create a fake parent result.
                if (($r['ParentResultMode'] ?? '') === 'grouping') continue;
                if (!empty($r['ParentResultMode'])) {
                    if (!empty($r['RevisionParameterName'])) $r['ParameterName'] = $r['RevisionParameterName'];
                    if (array_key_exists('RevisionParentResultType', $r)) $r['ResultType'] = $r['RevisionParentResultType'];
                    if (array_key_exists('RevisionParentUnit', $r)) $r['UnitOfMeasure'] = $r['RevisionParentUnit'];
                    if (array_key_exists('RevisionParentMethod', $r)) $r['Method'] = $r['RevisionParentMethod'];
                    if (array_key_exists('RevisionParentLimits', $r)) $r['Limits'] = $r['RevisionParentLimits'];
                    if (array_key_exists('RevisionParentMRL', $r)) $r['MRL'] = $r['RevisionParentMRL'];
                    if (array_key_exists('RevisionParentMRLUnit', $r)) $r['MRLUnit'] = $r['RevisionParentMRLUnit'];
                    if (array_key_exists('RevisionParentMinLimit', $r)) $r['MinLimit'] = $r['RevisionParentMinLimit'];
                    if (array_key_exists('RevisionParentMaxLimit', $r)) $r['MaxLimit'] = $r['RevisionParentMaxLimit'];
                }

                // Use the same result/standard/grade rules as the COA validateresults().
                $validated = validateresults($r);
                $grade = $validated['grade'];
                $value = $validated['results'];

                $name = trim((string)($r['ParameterName'] ?? ''));
                if ($name === '') {
                    $parameterID = trim((string)($r['ParameterID'] ?? ''));
                    $name = ($parameterID !== '') ? 'Parameter ' . $parameterID : 'Test parameter';
                }

                $hasMin = isset($r['MinLimit']) && trim((string)$r['MinLimit']) !== '';
                $hasMax = isset($r['MaxLimit']) && trim((string)$r['MaxLimit']) !== '';
                $hasRangeResult = isset($r['RangeResult']) && $r['RangeResult'] !== '' && $r['RangeResult'] !== null;

                if ($value === '') {
                    // Always provide useful default text when no measurement has
                    // been entered. State the available limit accurately; never
                    // claim the result is above/below a limit without a measurement.
                    if ($hasMin && $hasMax) {
                        $parts[] = 'The specified limits for ' . $name . ' are minimum ' . $r['MinLimit'] . ' and maximum ' . $r['MaxLimit'] . '.';
                    } elseif ($hasMin) {
                        $parts[] = 'The minimum specified level for ' . $name . ' is ' . $r['MinLimit'] . '.';
                    } elseif ($hasMax) {
                        $parts[] = 'The maximum specified level for ' . $name . ' is ' . $r['MaxLimit'] . '.';
                    } else {
                        $parts[] = 'The result for ' . $name . ' has not been recorded.';
                    }
                    continue;
                }

                if ($hasRangeResult && $hasMin && !$hasMax) {
                    $interpretation = ((float)$r['RangeResult'] < (float)$r['MinLimit'])
                        ? 'below the minimum specified level'
                        : 'above the minimum specified level';
                } else {
                    $interpretation = ($grade === '')
                        ? $value
                        : (($grade === 'blue') ? 'below the minimum specified level'
                        : (($grade === 'green') ? 'Optimum'
                        : (($grade === 'red') ? 'above the maximum specified level' : $value)));
                }

                if ($interpretation !== '') {
                    $parts[] = 'Test Results for ' . $name . ' are ' . $interpretation . '.';
                }
            }
            $stmt->close();

            // Add reportable component measurements to the default interpretation.
            $componentStmt = $hasComponentTable ? $conn->prepare("SELECT cr.*
                FROM test_result_component_results cr
                INNER JOIN test_results tr ON tr.resultsID = cr.ParentResultsID
                WHERE tr.SampleID = ? AND tr.HeaderID = ?
                  AND cr.IsReportable = 1 AND cr.StatusID IN (2,3,4)
                ORDER BY tr.resultsID, cr.ComponentRevisionID") : null;
            if ($componentStmt) {
                $componentStmt->bind_param('si', $sampleID, $headerID);
                if ($componentStmt->execute()) {
                    $componentResult = $componentStmt->get_result();
                    while ($component = $componentResult->fetch_assoc()) {
                        $validated = validateresults($component);
                        $value = (string)$validated['results'];
                        if ($value === '') continue;
                        $name = trim((string)($component['ComponentName'] ?? 'Component'));
                        $grade = $validated['grade'];
                        $interpretation = ($grade === '')
                            ? $value
                            : (($grade === 'blue') ? 'below the minimum specified level'
                            : (($grade === 'green') ? 'Optimum'
                            : (($grade === 'red') ? 'above the maximum specified level' : $value)));
                        $parts[] = 'Test Results for ' . $name . ' are ' . $interpretation . '.';
                    }
                }
                $componentStmt->close();
            }
            $defaults['ResultsInterpretation'] = implode("\n", $parts);
        }
    }
    return $defaults;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' || !isset($_POST['saveText'])) {
    $defaults = coaTextDefaults($conn, $sampleID, $headerID);
    $stmt = $conn->prepare("SELECT ResultsInterpretation, StatementOfConformity, Notes
        FROM sample_coa_text WHERE HeaderID = ? AND SampleID = ? LIMIT 1");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Unable to read saved COA text.']);
        exit;
    }
    $stmt->bind_param('is', $headerID, $sampleID);
    $stmt->execute();
    $saved = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    // Existing rows may have been created by an earlier approval that saved
    // empty editor values. Use the report defaults for any field not yet saved.
    $texts = [];
    foreach (['ResultsInterpretation', 'StatementOfConformity', 'Notes'] as $field) {
        $savedValue = $saved !== null ? trim((string)($saved[$field] ?? '')) : '';
        // Return the database value unchanged. Quill receives the stored
        // rich-text markup/text directly; do not inject <br> or rewrite newlines.
        $texts[$field] = $savedValue !== ''
            ? (string)$saved[$field]
            : (string)$defaults[$field];
    }
    echo json_encode(['success' => true, 'texts' => $texts]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unsupported operation.']);
