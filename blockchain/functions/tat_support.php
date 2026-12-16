<?php
/**
 * Authoritative sample-level TAT calculations.
 * Requires the laboratory MySQLi connection and crm_event_outbox.php.
 */
require_once __DIR__ . '/crm_event_outbox.php';

function tat_get_policy(mysqli $conn)
{
    $policy = array('day_count_mode' => 'calendar_days', 'warning_hours' => 24, 'timezone_name' => 'Africa/Nairobi');
    $result = $conn->query("SELECT day_count_mode, warning_hours, timezone_name FROM sample_tat_policy WHERE policy_id = 1 LIMIT 1");
    if ($result instanceof mysqli_result) {
        $row = $result->fetch_assoc();
        if ($row) {
            $policy['day_count_mode'] = in_array($row['day_count_mode'], array('calendar_days', 'working_days'), true) ? $row['day_count_mode'] : 'calendar_days';
            $policy['warning_hours'] = max(1, (int)$row['warning_hours']);
            $policy['timezone_name'] = trim((string)$row['timezone_name']) !== '' ? $row['timezone_name'] : 'Africa/Nairobi';
        }
        $result->free();
    }
    return $policy;
}

function tat_get_holidays(mysqli $conn)
{
    $dates = array();
    $result = $conn->query('SELECT holiday_date FROM sample_tat_holidays');
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) $dates[$row['holiday_date']] = true;
        $result->free();
    }
    return $dates;
}

function tat_is_working_date(DateTimeImmutable $date, array $holidays)
{
    $weekday = (int)$date->format('N');
    return $weekday >= 1 && $weekday <= 5 && !isset($holidays[$date->format('Y-m-d')]);
}

function tat_calculate_deadline($receivedAt, $tatDays, array $policy, array $holidays, $pausedSeconds = 0)
{
    if (!$receivedAt || (int)$tatDays <= 0) return null;
    $timezoneName = !empty($policy['timezone_name']) ? $policy['timezone_name'] : 'Africa/Nairobi';
    $timezone = new DateTimeZone($timezoneName);
    $start = new DateTimeImmutable($receivedAt, $timezone);
    $mode = isset($policy['day_count_mode']) ? $policy['day_count_mode'] : 'calendar_days';
    $days = (int)$tatDays;
    $deadline = $start;

    if ($mode === 'working_days') {
        $counted = 0;
        while ($counted < $days) {
            $deadline = $deadline->modify('+1 day');
            if (tat_is_working_date($deadline, $holidays)) $counted++;
        }
    } else {
        $deadline = $deadline->modify('+' . $days . ' days');
    }

    if ((int)$pausedSeconds > 0) {
        $deadline = $deadline->modify('+' . (int)$pausedSeconds . ' seconds');
        if ($mode === 'working_days') {
            while (!tat_is_working_date($deadline, $holidays)) {
                $deadline = $deadline->modify('+1 day');
            }
        }
    }
    return $deadline;
}

function tat_get_pause_seconds(mysqli $conn, $sampleId, $now)
{
    $seconds = 0;
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(TIMESTAMPDIFF(SECOND, paused_at, COALESCE(resumed_at, ?))), 0)
         FROM sample_tat_pauses WHERE sample_id = ?"
    );
    if (!$stmt) throw new RuntimeException('Unable to prepare TAT pause lookup: ' . $conn->error);
    $stmt->bind_param('ss', $now, $sampleId);
    if (!$stmt->execute()) throw new RuntimeException('Unable to read TAT pauses: ' . $stmt->error);
    $stmt->bind_result($seconds);
    $stmt->fetch();
    $stmt->close();
    return max(0, (int)$seconds);
}

function tat_evaluate_sample(mysqli $conn, $sampleId, $now = null)
{
    $now = $now ?: date('Y-m-d H:i:s');
    $stmt = $conn->prepare(
        "SELECT SampleID, tat_days, received_at, report_issued_at
         FROM sample_tat_commitments WHERE SampleID = ? LIMIT 1"
    );
    if (!$stmt) throw new RuntimeException('Unable to prepare TAT commitment lookup: ' . $conn->error);
    $stmt->bind_param('s', $sampleId);
    if (!$stmt->execute()) throw new RuntimeException('Unable to read TAT commitment: ' . $stmt->error);
    $result = $stmt->get_result();
    $commitment = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$commitment) return null;
    $policy = tat_get_policy($conn);
    $receivedAt = $commitment['received_at'];
    $tatDays = (int)$commitment['tat_days'];
    $issuedAt = $commitment['report_issued_at'];
    $deadline = null;
    $elapsed = null;
    $remaining = null;
    $outcome = null;
    $status = 'awaiting_receipt';

    if ($receivedAt && $tatDays > 0) {
        $pauseSeconds = tat_get_pause_seconds($conn, $sampleId, $now);
        $deadlineObject = tat_calculate_deadline($receivedAt, $tatDays, $policy, tat_get_holidays($conn), $pauseSeconds);
        $deadline = $deadlineObject ? $deadlineObject->format('Y-m-d H:i:s') : null;
        $nowObject = new DateTimeImmutable($now, new DateTimeZone($policy['timezone_name']));
        $startObject = new DateTimeImmutable($receivedAt, new DateTimeZone($policy['timezone_name']));
        $elapsed = max(0, $nowObject->getTimestamp() - $startObject->getTimestamp() - $pauseSeconds);
        $remaining = $deadlineObject ? $deadlineObject->getTimestamp() - $nowObject->getTimestamp() : null;

        if ($issuedAt) {
            $issuedObject = new DateTimeImmutable($issuedAt, new DateTimeZone($policy['timezone_name']));
            $outcome = ($deadlineObject && $issuedObject->getTimestamp() <= $deadlineObject->getTimestamp()) ? 'completed_within_tat' : 'completed_late';
            $status = $outcome;
        } elseif ($remaining < 0) {
            $status = 'overdue';
        } elseif ($remaining <= ((int)$policy['warning_hours'] * 3600)) {
            $status = 'approaching_deadline';
        } else {
            $status = 'within_tat';
        }
    } elseif ($receivedAt) {
        $status = 'missing_target';
    }

    return array(
        'sample_id' => $sampleId,
        'tat_days' => $tatDays,
        'received_at' => $receivedAt,
        'report_issued_at' => $issuedAt,
        'deadline_at' => $deadline,
        'tat_status' => $status,
        'elapsed_seconds' => $elapsed,
        'remaining_seconds' => $remaining,
        'outcome' => $outcome,
        'day_count_mode' => $policy['day_count_mode'],
        'warning_hours' => (int)$policy['warning_hours'],
        'calculated_at' => $now
    );
}

function tat_store_runtime(mysqli $conn, array $metrics)
{
    $stmt = $conn->prepare(
        "INSERT INTO sample_tat_runtime
         (sample_id, deadline_at, tat_status, elapsed_seconds, remaining_seconds, outcome, calculated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE deadline_at=VALUES(deadline_at), tat_status=VALUES(tat_status),
          elapsed_seconds=VALUES(elapsed_seconds), remaining_seconds=VALUES(remaining_seconds),
          outcome=VALUES(outcome), calculated_at=VALUES(calculated_at)"
    );
    if (!$stmt) throw new RuntimeException('Unable to prepare TAT runtime update: ' . $conn->error);
    $sampleId = $metrics['sample_id'];
    $deadline = $metrics['deadline_at'];
    $status = $metrics['tat_status'];
    $elapsed = $metrics['elapsed_seconds'];
    $remaining = $metrics['remaining_seconds'];
    $outcome = $metrics['outcome'];
    $calculated = $metrics['calculated_at'];
    $stmt->bind_param('sssii ss', $sampleId, $deadline, $status, $elapsed, $remaining, $outcome, $calculated);
    // mysqli bind_param type strings cannot contain spaces.
    $stmt->close();
    $stmt = $conn->prepare(
        "INSERT INTO sample_tat_runtime
         (sample_id, deadline_at, tat_status, elapsed_seconds, remaining_seconds, outcome, calculated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE deadline_at=VALUES(deadline_at), tat_status=VALUES(tat_status),
          elapsed_seconds=VALUES(elapsed_seconds), remaining_seconds=VALUES(remaining_seconds),
          outcome=VALUES(outcome), calculated_at=VALUES(calculated_at)"
    );
    if (!$stmt) throw new RuntimeException('Unable to prepare TAT runtime update: ' . $conn->error);
    $stmt->bind_param('sss iiss', $sampleId, $deadline, $status, $elapsed, $remaining, $outcome, $calculated);
    $stmt->close();
    // Bind using the valid compact type string.
    $stmt = $conn->prepare(
        "INSERT INTO sample_tat_runtime
         (sample_id, deadline_at, tat_status, elapsed_seconds, remaining_seconds, outcome, calculated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE deadline_at=VALUES(deadline_at), tat_status=VALUES(tat_status),
          elapsed_seconds=VALUES(elapsed_seconds), remaining_seconds=VALUES(remaining_seconds),
          outcome=VALUES(outcome), calculated_at=VALUES(calculated_at)"
    );
    if (!$stmt) throw new RuntimeException('Unable to prepare TAT runtime update: ' . $conn->error);
    $stmt->bind_param('sssiiss', $sampleId, $deadline, $status, $elapsed, $remaining, $outcome, $calculated);
    if (!$stmt->execute()) throw new RuntimeException('Unable to store TAT runtime: ' . $stmt->error);
    $stmt->close();
    return true;
}

function tat_publish_metrics(mysqli $conn, array $metrics)
{
    $stmt = $conn->prepare(
        'SELECT h.CustomerID, h.CustomerName, h.DocumentNo
         FROM sample_tests st JOIN sample_header h ON h.HeaderID=st.HeaderID
         WHERE st.SampleID=? LIMIT 1'
    );
    if (!$stmt) return false;
    $sampleId = $metrics['sample_id'];
    $stmt->bind_param('s', $sampleId);
    if (!$stmt->execute()) { $stmt->close(); return false; }
    $stmt->bind_result($customerCode, $customerName, $documentNo);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) return false;
    $metadata = $metrics;
    $eventType = 'tat_status_updated';
    $message = 'TAT status for sample ' . $sampleId . ' is ' . str_replace('_', ' ', $metrics['tat_status']) . '.';
    if ($metrics['tat_status'] === 'approaching_deadline') $eventType = 'tat_approaching_deadline';
    elseif ($metrics['tat_status'] === 'overdue') $eventType = 'tat_overdue';
    elseif ($metrics['tat_status'] === 'completed_within_tat' || $metrics['tat_status'] === 'completed_late') $eventType = 'tat_completed';
    return lims_queue_crm_event($conn, $eventType, $sampleId, $customerCode, $customerName, $documentNo, $message, $metadata);
}
?>