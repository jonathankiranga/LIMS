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
