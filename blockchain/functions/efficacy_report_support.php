<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/certificate_email_support.php';

function efficacy_h($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function efficacy_user_can_access_menu(mysqli $conn, $userId, $menuUrl)
{
    $userId = (int)$userId;
    $menuUrl = trim((string)$menuUrl);
    if ($userId <= 0 || $menuUrl === '') {
        return false;
    }

    $stmt = $conn->prepare("
        SELECT 1
        FROM users u
        INNER JOIN role_security rs ON rs.role_id = u.role
        INNER JOIN menu_items mi ON mi.id = rs.security_id
        WHERE u.user_id = ? AND mi.url = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('is', $userId, $menuUrl);
    $stmt->execute();
    $result = $stmt->get_result();
    $allowed = $result && $result->num_rows > 0;
    $stmt->close();
    return $allowed;
}

function efficacy_get_study_report_data(mysqli $conn, $studyId)
{
    $studyId = (int)$studyId;
    if ($studyId <= 0) {
        throw new InvalidArgumentException('A valid efficacy study is required.');
    }

    $stmt = $conn->prepare("
        SELECT es.*,
               st.HeaderID,
               sh.DocumentNo,
               sh.CustomerName,
               sh.CustomerID,
               sh.SamplingDate,
               sh.ScopeOfWork
        FROM efficacy_studies es
        INNER JOIN sample_tests st ON st.TestID = es.TestID
        INNER JOIN sample_header sh ON sh.HeaderID = st.HeaderID
        WHERE es.StudyID = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Could not prepare efficacy study report query: ' . $conn->error);
    }
    $stmt->bind_param('i', $studyId);
    $stmt->execute();
    $study = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$study) {
        throw new RuntimeException('The selected efficacy study could not be found.');
    }

    $pointsStmt = $conn->prepare("
        SELECT StudyPointID, PointCode, PointLabel, DayOffset, DueDate, PointStatus
        FROM efficacy_study_points
        WHERE StudyID = ?
        ORDER BY DayOffset ASC, StudyPointID ASC
    ");
    $pointsStmt->bind_param('i', $studyId);
    $pointsStmt->execute();
    $points = $pointsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pointsStmt->close();

    $observationsStmt = $conn->prepare("
        SELECT eo.*,
               sp.PointCode, sp.PointLabel, sp.DayOffset, sp.DueDate,
               so.StudyOrganismID, so.OrganismCode, so.OrganismName,
               u.full_name AS AnalystName,
               reviewer.full_name AS ReviewerName,
               approver.full_name AS ApproverName
        FROM efficacy_observations eo
        INNER JOIN efficacy_study_points sp ON sp.StudyPointID = eo.StudyPointID
        INNER JOIN efficacy_study_organisms so ON so.StudyOrganismID = eo.StudyOrganismID
        LEFT JOIN users u ON u.user_id = eo.EnteredBy
        LEFT JOIN users reviewer ON reviewer.user_id = eo.ReviewedBy
        LEFT JOIN users approver ON approver.user_id = eo.ApprovedBy
        WHERE eo.StudyID = ?
        ORDER BY sp.DayOffset ASC, so.DisplayOrder ASC, so.OrganismName ASC, eo.ReplicateNo ASC
    ");
    $observationsStmt->bind_param('i', $studyId);
    $observationsStmt->execute();
    $observations = $observationsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $observationsStmt->close();

    $baselineByReplicate = [];
    foreach ($observations as $observation) {
        if ((int)$observation['DayOffset'] === 0
            && in_array($observation['ObservationStatus'], ['submitted','reviewed','approved'], true)
            && $observation['CountQualifier'] === 'exact'
            && $observation['CountValue'] !== null
            && (float)$observation['CountValue'] > 0) {
            $key = (int)$observation['StudyOrganismID'] . ':' . (int)$observation['ReplicateNo'];
            $baselineByReplicate[$key] = (float)$observation['CountValue'];
        }
    }

    foreach ($observations as &$observation) {
        $key = (int)$observation['StudyOrganismID'] . ':' . (int)$observation['ReplicateNo'];
        $baseline = $baselineByReplicate[$key] ?? null;
        $count = $observation['CountValue'] === null ? null : (float)$observation['CountValue'];
        $observation['ReportLogReduction'] = null;
        $observation['ReportInitialCount'] = $baseline;
        $observation['ReportInterpretation'] = 'Not evaluated';

        if ((int)$observation['DayOffset'] === 0
            && $observation['CountQualifier'] === 'exact'
            && $count !== null
            && $count > 0) {
            $observation['ReportLogReduction'] = 0.0;
            $observation['ReportInterpretation'] = 'Baseline';
        } elseif ((int)$observation['DayOffset'] === 0) {
            $observation['ReportInterpretation'] = 'Baseline recorded; method-specific detection rule required';
        } elseif ($baseline !== null
            && $count !== null
            && $count > 0
            && $observation['CountQualifier'] === 'exact') {
            $observation['ReportLogReduction'] = log10($baseline) - log10($count);
        } elseif ($observation['CountQualifier'] !== 'exact') {
            $observation['ReportInterpretation'] = 'Not calculated — method-specific count qualifier';
        } elseif ($count !== null && $count <= 0) {
            $observation['ReportInterpretation'] = 'Not calculated — zero count requires method-specific detection-limit handling';
        } elseif ($baseline === null) {
            $observation['ReportInterpretation'] = 'Not calculated — matching Day 0 baseline is unavailable';
        }

        $criterionStmt = $conn->prepare("
            SELECT ComparisonRule, MinimumLogReduction, MaximumLogReduction, CriterionText
            FROM efficacy_acceptance_criteria_snapshots
            WHERE StudyID = ?
              AND (StudyOrganismID = ? OR StudyOrganismID IS NULL)
              AND (DayOffset = ? OR DayOffset IS NULL)
            ORDER BY (StudyOrganismID IS NOT NULL AND DayOffset IS NOT NULL) DESC, (StudyOrganismID IS NOT NULL) DESC, (DayOffset IS NOT NULL) DESC
            LIMIT 1
        ");
        if ($criterionStmt) {
            $organismId = (int)$observation['StudyOrganismID'];
            $dayOffset = (int)$observation['DayOffset'];
            $criterionStmt->bind_param('iii', $studyId, $organismId, $dayOffset);
            $criterionStmt->execute();
            $criterion = $criterionStmt->get_result()->fetch_assoc();
            $criterionStmt->close();
        } else {
            $criterion = null;
        }

        $observation['Criterion'] = $criterion;
        if ($criterion && $observation['ReportLogReduction'] !== null) {
            $value = (float)$observation['ReportLogReduction'];
            $rule = $criterion['ComparisonRule'];
            $minimum = $criterion['MinimumLogReduction'] === null ? null : (float)$criterion['MinimumLogReduction'];
            $maximum = $criterion['MaximumLogReduction'] === null ? null : (float)$criterion['MaximumLogReduction'];
            if ($rule === 'minimum' && $minimum !== null) {
                $observation['ReportInterpretation'] = $value >= $minimum ? 'Meets criterion' : 'Does not meet criterion';
            } elseif ($rule === 'maximum' && $maximum !== null) {
                $observation['ReportInterpretation'] = $value <= $maximum ? 'Meets criterion' : 'Does not meet criterion';
            } elseif ($rule === 'range' && $minimum !== null && $maximum !== null) {
                $observation['ReportInterpretation'] = ($value >= $minimum && $value <= $maximum) ? 'Meets criterion' : 'Does not meet criterion';
            } elseif ($rule === 'informational') {
                $observation['ReportInterpretation'] = 'Informational only';
            }
        }
    }
    unset($observation);

    $valuesStmt = $conn->prepare("
        SELECT eov.ObservationID, esp.ParameterCode, esp.ParameterName,
               eov.NumericValue, eov.TextValue, COALESCE(eov.UnitOfMeasure, esp.UnitOfMeasure) AS UnitOfMeasure
        FROM efficacy_observation_values eov
        INNER JOIN efficacy_study_parameters esp ON esp.StudyParameterID = eov.StudyParameterID
        INNER JOIN efficacy_observations eo ON eo.ObservationID = eov.ObservationID
        WHERE eo.StudyID = ?
        ORDER BY esp.DisplayOrder ASC, esp.ParameterName ASC
    ");
    $valuesStmt->bind_param('i', $studyId);
    $valuesStmt->execute();
    $values = $valuesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $valuesStmt->close();

    $valuesByObservation = [];
    foreach ($values as $value) {
        $valuesByObservation[(int)$value['ObservationID']][] = $value;
    }
    foreach ($observations as &$observation) {
        $observation['AdditionalValues'] = $valuesByObservation[(int)$observation['ObservationID']] ?? [];
    }
    unset($observation);

    return [
        'study' => $study,
        'points' => $points,
        'observations' => $observations,
    ];
}

function efficacy_render_report_html(array $data, $observationOnly = null)
{
    $study = $data['study'];
    $observations = $data['observations'];
    if ($observationOnly !== null) {
        $observations = array_values(array_filter($observations, function ($row) use ($observationOnly) {
            return (int)$row['StudyPointID'] === (int)$observationOnly;
        }));
    }

    $html = '<h1 style="font-size:16pt;color:#17365d;">Antimicrobial Efficacy Report</h1>';
    $html .= '<table cellpadding="4" cellspacing="0" border="1" style="font-size:9pt;">';
    $meta = [
        ['Study code', $study['StudyCode'], 'Sample ID', $study['SampleID']],
        ['Customer', $study['CustomerName'], 'Batch / document', $study['DocumentNo']],
        ['Test method', $study['MethodNameSnapshot'], 'Method reference', $study['StandardReferenceSnapshot']],
        ['Schedule', $study['ScheduleNameSnapshot'], 'Schedule revision', $study['ScheduleRevisionNo']],
        ['Study start', $study['StudyStartDate'], 'Study status', strtoupper($study['StudyStatus'])],
        ['Observation points', implode(', ', array_map(function ($point) use ($observationOnly) { return $point['PointLabel']; }, array_values(array_filter($data['points'], function ($point) use ($observationOnly) { return $observationOnly === null || (int)$point['StudyPointID'] === (int)$observationOnly; }))), 'Report generated', date('Y-m-d H:i')],
    ];
    foreach ($meta as $row) {
        $html .= '<tr><td width="18%"><b>' . efficacy_h($row[0]) . '</b></td><td width="32%">' . efficacy_h($row[1]) . '</td><td width="18%"><b>' . efficacy_h($row[2]) . '</b></td><td width="32%">' . efficacy_h($row[3]) . '</td></tr>';
    }
    $html .= '</table><br><h3 style="font-size:11pt;">' . ($observationOnly === null ? 'Observation results — complete study' : 'Observation results — selected observation period') . '</h3>';
    $html .= '<table cellpadding="3" cellspacing="0" border="1" style="font-size:7.5pt;">';
    $html .= '<tr style="background-color:#e8eef6;"><th width="8%">Point</th><th width="15%">Organism</th><th width="5%">Rep.</th><th width="12%">Observed at</th><th width="11%">Initial count</th><th width="12%">Observed count</th><th width="7%">Unit</th><th width="10%">Log reduction</th><th width="13%">Acceptance</th><th width="7%">Status</th></tr>';

    if (!$observations) {
        $html .= '<tr><td colspan="10">No observations have been recorded.</td></tr>';
    } else {
        foreach ($observations as $row) {
            $initialCount = $row['ReportInitialCount'] === null ? '—' : number_format((float)$row['ReportInitialCount'], 4, '.', '');
            $count = $row['CountValue'] === null ? '—' : number_format((float)$row['CountValue'], 4, '.', '');
            $logReduction = $row['ReportLogReduction'] === null ? '—' : number_format((float)$row['ReportLogReduction'], 3, '.', '');
            $criterion = $row['Criterion'];
            $criterionText = $criterion
                ? trim((string)($criterion['CriterionText'] ?? '')) . ' ' .
                  ($criterion['MinimumLogReduction'] !== null ? 'Min ' . $criterion['MinimumLogReduction'] . ' ' : '') .
                  ($criterion['MaximumLogReduction'] !== null ? 'Max ' . $criterion['MaximumLogReduction'] : '')
                : 'Not configured';
            $html .= '<tr>';
            $html .= '<td>' . efficacy_h($row['PointLabel']) . '<br><small>Day ' . (int)$row['DayOffset'] . '</small></td>';
            $html .= '<td>' . efficacy_h($row['OrganismName']) . '</td>';
            $html .= '<td>' . (int)$row['ReplicateNo'] . '</td>';
            $html .= '<td>' . efficacy_h($row['ObservedAt']) . '<br><small>Analyst: ' . efficacy_h($row['AnalystName'] ?? $row['EnteredBy']) . '</small></td>';
            $html .= '<td>' . efficacy_h($initialCount) . '</td>';
            $html .= '<td>' . efficacy_h($count) . '<br><small>' . efficacy_h($row['CountQualifier']) . ($row['DetectionLimit'] !== null ? ' · LOD ' . $row['DetectionLimit'] : '') . '</small></td>';
            $html .= '<td>' . efficacy_h($row['CountUnit']) . '</td>';
            $html .= '<td>' . efficacy_h($logReduction) . '</td>';
            $html .= '<td>' . efficacy_h($criterionText) . '<br>' . efficacy_h($row['ReportInterpretation']) . '</td>';
            $html .= '<td>' . efficacy_h(strtoupper($row['ObservationStatus']))
                . ($row['ReviewerName'] ? '<br><small>Reviewed: ' . efficacy_h($row['ReviewerName']) . '</small>' : '')
                . ($row['ApproverName'] ? '<br><small>Approved: ' . efficacy_h($row['ApproverName']) . '</small>' : '') . '</td>';
            $html .= '</tr>';
            if (trim((string)$row['ObservationNotes']) !== '') {
                $html .= '<tr><td colspan="10"><small>Notes / deviation: ' . efficacy_h($row['ObservationNotes']) . '</small></td></tr>';
            }
            foreach ($row['AdditionalValues'] as $value) {
                $displayValue = $value['NumericValue'] !== null ? $value['NumericValue'] : $value['TextValue'];
                $html .= '<tr><td colspan="2"><small>↳ ' . efficacy_h($value['ParameterName']) . '</small></td><td colspan="8">' . efficacy_h($displayValue) . ' ' . efficacy_h($value['UnitOfMeasure']) . '</td></tr>';
            }
        }
    }
    $html .= '</table>';
    $html .= '<p style="font-size:8pt;color:#555;">Log reduction is calculated only where a valid exact Day 0 baseline and a valid exact observed count are available. Below-detection, not-detected and zero-count results require the applicable method rule and are not silently converted to zero.</p>';
    $html .= '<p style="font-size:8pt;color:#555;">This report reflects the study configuration and observation records stored in the LIMS at the time of generation.</p>';
    return $html;
}

function efficacy_generate_report_pdf(array $data, $observationOnly = null)
{
    if (!class_exists('TCPDF')) {
        throw new RuntimeException('TCPDF is not available through the LIMS vendor autoloader.');
    }

    $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('LIMS');
    $pdf->SetAuthor('Laboratory');
    $pdf->SetTitle('Antimicrobial Efficacy Report - ' . $data['study']['StudyCode']);
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 10);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', '', 8);
    $pdf->writeHTML(efficacy_render_report_html($data, $observationOnly), true, false, true, false, '');
    return $pdf->Output('', 'S');
}
