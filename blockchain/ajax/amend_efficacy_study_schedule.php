<?php
if (session_status() === PHP_SESSION_NONE) { session_name('BlockchainLIMS'); session_start(); }
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../functions/efficacy_report_support.php';
header('Content-Type: application/json; charset=utf-8');

function efficacy_amend_reply($success, $message, $status = 200, $extra = []) {
    http_response_code($status);
    echo json_encode(array_merge(['success' => (bool)$success, 'message' => (string)$message], $extra));
    exit;
}

$userId = (int)($_SESSION['UserID'] ?? 0);
$userName = trim((string)($_SESSION['full_name'] ?? $_SESSION['User_name'] ?? $_SESSION['username'] ?? ''));
if ($userId <= 0) efficacy_amend_reply(false, 'Session expired.', 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') efficacy_amend_reply(false, 'POST method required.', 405);

$action = trim((string)($_POST['action'] ?? 'request'));
$studyId = (int)($_POST['study_id'] ?? 0);
$amendmentId = (int)($_POST['amendment_id'] ?? 0);
$reason = trim((string)($_POST['reason'] ?? ''));

try {
    if ($action === 'request') {
        if (!efficacy_user_can_access_menu($conn, $userId, 'efficacy_studies.php') && $userId !== 1) {
            efficacy_amend_reply(false, 'Not authorised to request a study amendment.', 403);
        }
        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        if ($studyId <= 0 || $scheduleId <= 0 || strlen($reason) < 10) {
            throw new RuntimeException('Select a new approved schedule and enter a clear amendment reason (at least 10 characters).');
        }
        $conn->begin_transaction();
        $studyStmt = $conn->prepare("SELECT StudyID,MethodID,ScheduleID,ScheduleRevisionNo,StudyStartDate,StudyStatus FROM efficacy_studies WHERE StudyID=? FOR UPDATE");
        $studyStmt->bind_param('i', $studyId);
        $studyStmt->execute();
        $study = $studyStmt->get_result()->fetch_assoc();
        $studyStmt->close();
        if (!$study || $study['StudyStatus'] !== 'in_progress') throw new RuntimeException('Only an in-progress study can be amended.');
        $pending = $conn->prepare("SELECT AmendmentID FROM efficacy_study_amendments WHERE StudyID=? AND AmendmentStatus='pending' LIMIT 1");
        $pending->bind_param('i', $studyId);
        $pending->execute();
        $hasPending = $pending->get_result()->num_rows > 0;
        $pending->close();
        if ($hasPending) throw new RuntimeException('This study already has a pending schedule amendment.');

        $scheduleStmt = $conn->prepare("SELECT ScheduleID,MethodID,ScheduleCode,ScheduleName,RevisionNo,ScheduleStatus,EffectiveFrom,EffectiveTo FROM efficacy_schedules WHERE ScheduleID=? LIMIT 1");
        $scheduleStmt->bind_param('i', $scheduleId);
        $scheduleStmt->execute();
        $schedule = $scheduleStmt->get_result()->fetch_assoc();
        $scheduleStmt->close();
        if (!$schedule || $schedule['ScheduleStatus'] !== 'approved' || (int)$schedule['MethodID'] !== (int)$study['MethodID']) {
            throw new RuntimeException('The replacement schedule must be approved and belong to the study method revision.');
        }
        if ((int)$schedule['ScheduleID'] === (int)$study['ScheduleID']) throw new RuntimeException('Select a different schedule revision from the current study schedule.');
        if (($schedule['EffectiveFrom'] !== null && $study['StudyStartDate'] < $schedule['EffectiveFrom'])
            || ($schedule['EffectiveTo'] !== null && $study['StudyStartDate'] > $schedule['EffectiveTo'])) {
            throw new RuntimeException('The replacement schedule is not effective for this study start date.');
        }

        $oldPointsStmt = $conn->prepare("SELECT StudyPointID,PointCode,PointLabel,DayOffset,DueDate,PointStatus FROM efficacy_study_points WHERE StudyID=? ORDER BY DayOffset");
        $oldPointsStmt->bind_param('i', $studyId);
        $oldPointsStmt->execute();
        $oldPoints = $oldPointsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $oldPointsStmt->close();

        $newPointsStmt = $conn->prepare("SELECT SchedulePointID,PointCode,PointLabel,DayOffset FROM efficacy_schedule_points WHERE ScheduleID=? ORDER BY DayOffset");
        $newPointsStmt->bind_param('i', $scheduleId);
        $newPointsStmt->execute();
        $newPoints = $newPointsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $newPointsStmt->close();
        if (!$newPoints || (int)$newPoints[0]['DayOffset'] !== 0) throw new RuntimeException('The replacement schedule must contain Day 0.');

        $newDays = array_map(static function ($point) { return (int)$point['DayOffset']; }, $newPoints);
        $affected = [];
        foreach ($oldPoints as $oldPoint) {
            if (in_array((int)$oldPoint['DayOffset'], $newDays, true)) continue;
            $obsStmt = $conn->prepare("SELECT ObservationID,ObservationStatus,ReplicateNo,StudyOrganismID FROM efficacy_observations WHERE StudyPointID=? ORDER BY ObservationID");
            $obsStmt->bind_param('i', $oldPoint['StudyPointID']);
            $obsStmt->execute();
            $obsRows = $obsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $obsStmt->close();
            if ($obsRows) $affected[] = ['point' => $oldPoint, 'observations' => $obsRows];
        }
        $oldSnapshot = json_encode(['schedule_id' => (int)$study['ScheduleID'], 'revision' => (int)$study['ScheduleRevisionNo'], 'points' => $oldPoints], JSON_UNESCAPED_UNICODE);
        $newSnapshot = json_encode(['schedule_id' => (int)$schedule['ScheduleID'], 'revision' => (int)$schedule['RevisionNo'], 'code' => $schedule['ScheduleCode'], 'name' => $schedule['ScheduleName'], 'points' => $newPoints], JSON_UNESCAPED_UNICODE);
        $affectedJson = json_encode($affected, JSON_UNESCAPED_UNICODE);
        $insert = $conn->prepare("INSERT INTO efficacy_study_amendments (StudyID,OldScheduleID,NewScheduleID,OldScheduleRevisionNo,NewScheduleRevisionNo,Reason,OldScheduleSnapshot,NewScheduleSnapshot,AffectedObservations,ProposedBy) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $oldScheduleId = (int)$study['ScheduleID'];
        $oldRevision = (int)$study['ScheduleRevisionNo'];
        $newRevision = (int)$schedule['RevisionNo'];
        $insert->bind_param('iiiiissssi', $studyId, $oldScheduleId, $scheduleId, $oldRevision, $newRevision, $reason, $oldSnapshot, $newSnapshot, $affectedJson, $userId);
        $insert->execute();
        $newAmendmentId = (int)$insert->insert_id;
        $insert->close();
        $audit = $conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,EntityID,ActionType,OldValue,NewValue,Reason,UserID,UserName) VALUES (?,'SCHEDULE_AMENDMENT',?,'AMENDMENT_REQUESTED',?,?,?,?,?)");
        $audit->bind_param('iisssis', $studyId, $newAmendmentId, $oldSnapshot, $newSnapshot, $reason, $userId, $userName);
        $audit->execute();
        $audit->close();
        $conn->commit();
        efficacy_amend_reply(true, 'Schedule amendment submitted for independent review.', 200, ['amendment_id' => $newAmendmentId]);
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        if (!efficacy_user_can_access_menu($conn, $userId, 'efficacy_review.php') && $userId !== 1) {
            efficacy_amend_reply(false, 'Not authorised to review study amendments.', 403);
        }
        if ($amendmentId <= 0) throw new RuntimeException('Select a valid schedule amendment.');
        if ($action === 'reject' && strlen($reason) < 10) throw new RuntimeException('Enter a rejection reason of at least 10 characters.');
        $conn->begin_transaction();
        $amendStmt = $conn->prepare("SELECT a.*,es.StudyStatus,es.StudyStartDate,es.MethodID,es.ScheduleID CurrentScheduleID,es.ScheduleRevisionNo CurrentScheduleRevisionNo FROM efficacy_study_amendments a INNER JOIN efficacy_studies es ON es.StudyID=a.StudyID WHERE a.AmendmentID=? FOR UPDATE");
        $amendStmt->bind_param('i', $amendmentId);
        $amendStmt->execute();
        $amendment = $amendStmt->get_result()->fetch_assoc();
        $amendStmt->close();
        if (!$amendment || $amendment['AmendmentStatus'] !== 'pending' || $amendment['StudyStatus'] !== 'in_progress') {
            throw new RuntimeException('This amendment is no longer pending or its study is not in progress.');
        }
        if ((int)$amendment['ProposedBy'] === $userId) throw new RuntimeException('The person who requested an amendment cannot approve or reject it.');
        if ((int)$amendment['CurrentScheduleID'] !== (int)$amendment['OldScheduleID']) throw new RuntimeException('The study schedule has changed since this amendment was requested. Submit a new amendment.');
        if ($action === 'reject') {
            $update = $conn->prepare("UPDATE efficacy_study_amendments SET AmendmentStatus='rejected',ReviewedBy=?,ReviewedAt=NOW(),ReviewReason=? WHERE AmendmentID=? AND AmendmentStatus='pending'");
            $update->bind_param('isi', $userId, $reason, $amendmentId);
            $update->execute();
            $update->close();
            $audit = $conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,EntityID,ActionType,OldValue,NewValue,Reason,UserID,UserName) VALUES (?,'SCHEDULE_AMENDMENT',?,'AMENDMENT_REJECTED','pending','rejected',?,?,?)");
            $audit->bind_param('iisis', $amendment['StudyID'], $amendmentId, $reason, $userId, $userName);
            $audit->execute();
            $audit->close();
            $conn->commit();
            efficacy_amend_reply(true, 'Schedule amendment rejected.');
        }

        $scheduleStmt = $conn->prepare("SELECT ScheduleCode,ScheduleName,RevisionNo,ScheduleStatus,MethodID FROM efficacy_schedules WHERE ScheduleID=? LIMIT 1");
        $scheduleStmt->bind_param('i', $amendment['NewScheduleID']);
        $scheduleStmt->execute();
        $schedule = $scheduleStmt->get_result()->fetch_assoc();
        $scheduleStmt->close();
        if (!$schedule || $schedule['ScheduleStatus'] !== 'approved' || (int)$schedule['MethodID'] !== (int)$amendment['MethodID']) {
            throw new RuntimeException('The replacement schedule is no longer approved for this study method.');
        }
        $newPointsStmt = $conn->prepare("SELECT SchedulePointID,PointCode,PointLabel,DayOffset FROM efficacy_schedule_points WHERE ScheduleID=? ORDER BY DayOffset");
        $newPointsStmt->bind_param('i', $amendment['NewScheduleID']);
        $newPointsStmt->execute();
        $newPoints = $newPointsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $newPointsStmt->close();
        $newDays = array_map(static function ($point) { return (int)$point['DayOffset']; }, $newPoints);
        $oldPointsStmt = $conn->prepare("SELECT StudyPointID,PointCode,PointLabel,DayOffset,DueDate,PointStatus FROM efficacy_study_points WHERE StudyID=? FOR UPDATE");
        $oldPointsStmt->bind_param('i', $amendment['StudyID']);
        $oldPointsStmt->execute();
        $oldPoints = $oldPointsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $oldPointsStmt->close();
        $affectedAtApproval = [];
        foreach ($oldPoints as $oldPoint) {
            if (in_array((int)$oldPoint['DayOffset'], $newDays, true)) continue;
            $obsStmt = $conn->prepare("SELECT ObservationID,ObservationStatus,ReplicateNo,StudyOrganismID FROM efficacy_observations WHERE StudyPointID=? ORDER BY ObservationID");
            $obsStmt->bind_param('i', $oldPoint['StudyPointID']);
            $obsStmt->execute();
            $obsRows = $obsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $obsStmt->close();
            if ($obsRows) {
                $affectedAtApproval[] = ['point' => $oldPoint, 'observations' => $obsRows];
            }
            // A removed period is no longer part of the active schedule. Keep its
            // observations and audit history, but waive it from future completion checks.
            $waive = $conn->prepare("UPDATE efficacy_study_points SET PointStatus='waived' WHERE StudyPointID=?");
            $waive->bind_param('i', $oldPoint['StudyPointID']);
            $waive->execute();
            $waive->close();
        }
        $pointInsert = $conn->prepare("INSERT INTO efficacy_study_points (StudyID,SourceSchedulePointID,PointCode,PointLabel,DayOffset,DueDate) VALUES (?,?,?,?,?,?)");
        foreach ($newPoints as $point) {
            $exists = $conn->prepare("SELECT StudyPointID,PointStatus FROM efficacy_study_points WHERE StudyID=? AND DayOffset=? LIMIT 1");
            $day = (int)$point['DayOffset'];
            $exists->bind_param('ii', $amendment['StudyID'], $day);
            $exists->execute();
            $existingPoint = $exists->get_result()->fetch_assoc();
            $exists->close();
            if ($existingPoint) {
                $restore = $conn->prepare("UPDATE efficacy_study_points SET SourceSchedulePointID=?,PointCode=?,PointLabel=?,PointStatus=CASE WHEN PointStatus='waived' THEN 'pending' ELSE PointStatus END WHERE StudyPointID=?");
                $existingPointId = (int)$existingPoint['StudyPointID'];
                $restore->bind_param('issi', $point['SchedulePointID'], $point['PointCode'], $point['PointLabel'], $existingPointId);
                $restore->execute();
                $restore->close();
                continue;
            }
            $due = new DateTime($amendment['StudyStartDate']);
            $due->modify('+' . $day . ' days');
            $dueDate = $due->format('Y-m-d');
            $sourcePointId = (int)$point['SchedulePointID'];
            $pointCode = $point['PointCode'];
            $pointLabel = $point['PointLabel'];
            $pointInsert->bind_param('iissis', $amendment['StudyID'], $sourcePointId, $pointCode, $pointLabel, $day, $dueDate);
            $pointInsert->execute();
        }
        $pointInsert->close();
        $updateStudy = $conn->prepare("UPDATE efficacy_studies SET ScheduleID=?,ScheduleRevisionNo=?,ScheduleCodeSnapshot=?,ScheduleNameSnapshot=? WHERE StudyID=? AND StudyStatus='in_progress'");
        $updateStudy->bind_param('iissi', $amendment['NewScheduleID'], $amendment['NewScheduleRevisionNo'], $schedule['ScheduleCode'], $schedule['ScheduleName'], $amendment['StudyID']);
        $updateStudy->execute();
        $updateStudy->close();
        $affectedAtApprovalJson = json_encode($affectedAtApproval, JSON_UNESCAPED_UNICODE);
        $approve = $conn->prepare("UPDATE efficacy_study_amendments SET AmendmentStatus='approved',ReviewedBy=?,ReviewedAt=NOW(),ReviewReason=?,AffectedObservations=? WHERE AmendmentID=? AND AmendmentStatus='pending'");
        $approve->bind_param('issi', $userId, $reason, $affectedAtApprovalJson, $amendmentId);
        $approve->execute();
        $approve->close();
        $oldSnapshot = $amendment['OldScheduleSnapshot'];
        $newSnapshot = $amendment['NewScheduleSnapshot'];
        $newAuditValue = json_encode(['schedule' => json_decode($newSnapshot, true), 'affected_observations' => $affectedAtApproval], JSON_UNESCAPED_UNICODE);
        $audit = $conn->prepare("INSERT INTO efficacy_study_audit (StudyID,EntityType,EntityID,ActionType,OldValue,NewValue,Reason,UserID,UserName) VALUES (?,'SCHEDULE_AMENDMENT',?,'AMENDMENT_APPROVED',?,?,?,?,?)");
        $audit->bind_param('iisssis', $amendment['StudyID'], $amendmentId, $oldSnapshot, $newAuditValue, $amendment['Reason'], $userId, $userName);
        $audit->execute();
        $audit->close();
        $conn->commit();
        efficacy_amend_reply(true, 'Schedule amendment approved. Existing observations were retained; new periods were added and unused removed periods were waived.');
    }
    throw new RuntimeException('Unsupported amendment action.');
} catch (Throwable $e) {
    @$conn->rollback();
    error_log('Efficacy schedule amendment: ' . $e->getMessage());
    efficacy_amend_reply(false, $e->getMessage(), 422);
}
