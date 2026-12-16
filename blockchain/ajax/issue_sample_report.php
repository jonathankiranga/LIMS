<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once '../db_connection.php';
require_once '../functions/crm_event_outbox.php';
require_once '../functions/tat_support.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(array('success' => false, 'message' => 'POST required.'));
    exit;
}
$userId = trim((string)($_SESSION['UserID'] ?? ''));
if ($userId === '') {
    http_response_code(401);
    echo json_encode(array('success' => false, 'message' => 'Your session has expired. Please sign in again.'));
    exit;
}
$sampleId = trim((string)($_POST['sampleID'] ?? ''));
$reportOption = isset($_POST['reportoption']) ? (int)$_POST['reportoption'] : null;
if ($sampleId === '') {
    http_response_code(400);
    echo json_encode(array('success' => false, 'message' => 'Sample ID is required.'));
    exit;
}

try {
    $conn->begin_transaction();
    $check = $conn->prepare('SELECT StatusID FROM test_results WHERE SampleID = ? FOR UPDATE');
    if (!$check) throw new RuntimeException('Unable to prepare final approval validation: ' . $conn->error);
    $check->bind_param('s', $sampleId);
    if (!$check->execute()) throw new RuntimeException('Unable to validate final approval: ' . $check->error);
    $checkResult = $check->get_result();
    $total = 0;
    $approved = 0;
    if ($checkResult) {
        while ($resultRow = $checkResult->fetch_assoc()) {
            $total++;
            if ((int)$resultRow['StatusID'] === 4) $approved++;
        }
    }
    $check->close();
    if ($total < 1 || $approved !== $total) {
        throw new RuntimeException('The report cannot be issued until every result for this sample is finally approved.');
    }

    $stamp = null;
    $existing = $conn->prepare('SELECT report_issued_at FROM sample_tat_commitments WHERE SampleID = ? LIMIT 1 FOR UPDATE');
    if (!$existing) throw new RuntimeException('Unable to inspect the sample TAT record: ' . $conn->error);
    $existing->bind_param('s', $sampleId);
    if (!$existing->execute()) throw new RuntimeException('Unable to inspect the sample TAT record: ' . $existing->error);
    $existing->bind_result($stamp);
    $hasTat = $existing->fetch();
    $existing->close();
    if (!$hasTat) {
        // Older samples may predate TAT capture. Do not block formal report
        // issuance merely because no commercial TAT commitment was recorded.
        $priorIssue = $conn->prepare('SELECT issued_at FROM sample_tat_report_issues WHERE sample_id = ? ORDER BY issued_at ASC LIMIT 1 FOR UPDATE');
        if (!$priorIssue) throw new RuntimeException('Unable to inspect report issuance history: ' . $conn->error);
        $priorIssue->bind_param('s', $sampleId);
        $priorIssue->execute();
        $priorIssue->bind_result($priorIssuedAt);
        $alreadyIssued = $priorIssue->fetch();
        $priorIssue->close();
        if (!$alreadyIssued) {
            $clock = $conn->query('SELECT CURRENT_TIMESTAMP AS issued_at');
            $clockRow = $clock ? $clock->fetch_assoc() : null;
            $issuedAt = $clockRow ? $clockRow['issued_at'] : null;
            if (!$issuedAt) throw new RuntimeException('Unable to read the database report-issuance timestamp.');
            $option = ($reportOption >= 1 && $reportOption <= 3) ? $reportOption : null;
            $issue = $conn->prepare('INSERT IGNORE INTO sample_tat_report_issues (sample_id, issued_at, issued_by, report_option) VALUES (?, ?, ?, ?)');
            if (!$issue) throw new RuntimeException('Unable to prepare report issue audit: ' . $conn->error);
            $issue->bind_param('sssi', $sampleId, $issuedAt, $userId, $option);
            if (!$issue->execute()) throw new RuntimeException('Unable to write report issue audit: ' . $issue->error);
            $issueInserted = ($issue->affected_rows === 1);
            $issue->close();
            if (!$issueInserted) {
                $existingIssue = $conn->prepare('SELECT issued_at FROM sample_tat_report_issues WHERE sample_id=? LIMIT 1');
                if ($existingIssue) {
                    $existingIssue->bind_param('s', $sampleId);
                    $existingIssue->execute();
                    $existingIssue->bind_result($storedIssuedAt);
                    if ($existingIssue->fetch()) $issuedAt = $storedIssuedAt;
                    $existingIssue->close();
                }
            }
            if ($issueInserted) {
                $eventQueued = lims_queue_crm_sample_stage(
                $conn,
                'report_issued',
                $sampleId,
                'The final approved report for sample ' . $sampleId . ' was formally issued; no quoted TAT commitment was recorded.',
                array('issued_at' => $issuedAt, 'issued_by' => $userId, 'tat_tracking' => false, 'report_option' => $option)
                );
                if (!$eventQueued) throw new RuntimeException('Unable to queue report_issued CRM event. Report issuance was rolled back.');
            }
        } else {
            $issuedAt = $priorIssuedAt;
        }
        $conn->commit();
        echo json_encode(array('success' => true, 'sample_id' => $sampleId, 'issued_at' => $issuedAt, 'tat_tracking' => false, 'message' => 'Final report issuance recorded. No TAT commitment exists for this sample.'));
        $conn->close();
        exit;
    }

    if ($stamp === null || $stamp === '') {
        $update = $conn->prepare('UPDATE sample_tat_commitments SET report_issued_at = CURRENT_TIMESTAMP, report_issue_source = ? WHERE SampleID = ? AND report_issued_at IS NULL');
        if (!$update) throw new RuntimeException('Unable to prepare report issuance: ' . $conn->error);
        $source = 'manual_final_issue';
        $update->bind_param('ss', $source, $sampleId);
        if (!$update->execute()) throw new RuntimeException('Unable to record report issuance: ' . $update->error);
        $update->close();

        $issuedAt = null;
        $read = $conn->prepare('SELECT report_issued_at FROM sample_tat_commitments WHERE SampleID = ? LIMIT 1');
        $read->bind_param('s', $sampleId);
        $read->execute();
        $read->bind_result($issuedAt);
        $read->fetch();
        $read->close();

        $issue = $conn->prepare('INSERT INTO sample_tat_report_issues (sample_id, issued_at, issued_by, report_option) VALUES (?, ?, ?, ?)');
        if (!$issue) throw new RuntimeException('Unable to prepare report issue audit: ' . $conn->error);
        $option = ($reportOption >= 1 && $reportOption <= 3) ? $reportOption : null;
        $issue->bind_param('sssi', $sampleId, $issuedAt, $userId, $option);
        if (!$issue->execute()) throw new RuntimeException('Unable to write report issue audit: ' . $issue->error);
        $issue->close();

        $metrics = tat_evaluate_sample($conn, $sampleId, $issuedAt);
        if ($metrics) {
            tat_store_runtime($conn, $metrics);
            tat_publish_metrics($conn, $metrics);
        }
        // Report issuance is a laboratory lifecycle event even when the
        // optional TAT metrics projection cannot be calculated.
        $eventQueued = lims_queue_crm_sample_stage(
            $conn,
            'report_issued',
            $sampleId,
            'The final approved report for sample ' . $sampleId . ' was formally issued.',
            array('issued_at' => $issuedAt, 'issued_by' => $userId, 'report_option' => $option)
        );
        if (!$eventQueued) throw new RuntimeException('Unable to queue report_issued CRM event. Report issuance was rolled back.');
    } else {
        $issuedAt = $stamp;
    }
    $conn->commit();
    echo json_encode(array('success' => true, 'sample_id' => $sampleId, 'issued_at' => $issuedAt, 'message' => 'Final report issuance recorded. The TAT clock is stopped.'));
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(array('success' => false, 'message' => $e->getMessage()));
}
$conn->close();
?>