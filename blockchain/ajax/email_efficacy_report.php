<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}

require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../functions/efficacy_report_support.php';

header('Content-Type: application/json; charset=utf-8');

function efficacy_email_response($success, $message, $extra = [])
{
    echo json_encode(array_merge(['success' => (bool)$success, 'message' => (string)$message], $extra));
    exit;
}

$userId = (int)($_SESSION['UserID'] ?? 0);
$userName = trim((string)($_SESSION['full_name'] ?? $_SESSION['User_name'] ?? $_SESSION['username'] ?? ''));
if ($userId <= 0) {
    http_response_code(401);
    efficacy_email_response(false, 'Your session has expired. Please sign in again.');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    efficacy_email_response(false, 'POST method required.');
}
if (!efficacy_user_can_access_menu($conn, $userId, 'efficacy_reports.php') && $userId !== 1) {
    http_response_code(403);
    efficacy_email_response(false, 'You are not authorised to email efficacy reports.');
}

$studyId = (int)($_POST['study_id'] ?? 0);
$recipient = trim((string)($_POST['recipient'] ?? ''));
$cc = trim((string)($_POST['cc'] ?? ''));
$scope = trim((string)($_POST['report_scope'] ?? 'study'));

if ($studyId <= 0 || $scope !== 'study') {
    http_response_code(422);
    efficacy_email_response(false, 'A valid study report selection is required.');
}
if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    efficacy_email_response(false, 'Enter a valid recipient email address.');
}
if ($cc !== '' && !filter_var($cc, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    efficacy_email_response(false, 'The CC email address is invalid.');
}

$subject = 'Antimicrobial Efficacy Report';
$deliveryStatus = 'failure';
$deliveryMessage = '';
$logLines = [];
$studyCode = '';

try {
    $data = efficacy_get_study_report_data($conn, $studyId);
    $study = $data['study'];
    $studyCode = (string)$study['StudyCode'];

    if ($study['StudyStatus'] !== 'approved') {
        throw new RuntimeException('Only approved efficacy studies can be emailed.');
    }
    $approvalStmt = $conn->prepare("
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN ObservationStatus = 'approved' THEN 1 ELSE 0 END) AS approved
        FROM efficacy_observations
        WHERE StudyID = ?
    ");
    $approvalStmt->bind_param('i', $studyId);
    $approvalStmt->execute();
    $approval = $approvalStmt->get_result()->fetch_assoc();
    $approvalStmt->close();
    if ((int)($approval['total'] ?? 0) <= 0
        || (int)($approval['approved'] ?? 0) !== (int)$approval['total']) {
        throw new RuntimeException('All recorded observations must be approved before the report can be emailed.');
    }

    $pdfContent = efficacy_generate_report_pdf($data);
    if (!is_string($pdfContent) || strpos($pdfContent, '%PDF') !== 0) {
        throw new RuntimeException('The efficacy report PDF could not be generated.');
    }

    $subject = 'Antimicrobial Efficacy Report — ' . $studyCode;
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    configure_certificate_mailer($conn, $mail, $logLines);
    $mail->addAddress($recipient);
    if ($cc !== '') {
        $mail->addCC($cc);
    }
    $mail->Subject = $subject;
    $mail->Body = '<p>Dear Customer,</p><p>Please find attached the approved antimicrobial efficacy report for study <strong>'
        . efficacy_h($studyCode) . '</strong> and sample <strong>' . efficacy_h($study['SampleID'])
        . '</strong>.</p><p>Kind regards,<br>Laboratory</p>';
    $mail->AltBody = 'Please find attached the approved antimicrobial efficacy report for study ' . $studyCode
        . ' and sample ' . $study['SampleID'] . '.';
    $filename = 'Antimicrobial-Efficacy-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $studyCode) . '.pdf';
    $mail->addStringAttachment($pdfContent, $filename, 'base64', 'application/pdf');
    $mail->send();

    $deliveryStatus = 'success';
    $deliveryMessage = 'PDF report successfully sent to ' . $recipient . '.';
} catch (Throwable $throwable) {
    $deliveryMessage = $throwable->getMessage();
    error_log('Efficacy report email failed for study ' . $studyId . ': ' . $deliveryMessage);
}

$logStmt = $conn->prepare("
    INSERT INTO efficacy_report_email_log
        (StudyID, ReportScope, RecipientEmail, CcEmail, Subject, DeliveryStatus, DeliveryMessage, SentBy)
    VALUES (?, 'study', ?, ?, ?, ?, ?, ?)
");
if ($logStmt) {
    $logStmt->bind_param('isssssi', $studyId, $recipient, $cc, $subject, $deliveryStatus, $deliveryMessage, $userId);
    $logStmt->execute();
    $emailLogId = (int)$logStmt->insert_id;
    $logStmt->close();

    $auditStmt = $conn->prepare("
        INSERT INTO efficacy_study_audit
            (StudyID, EntityType, EntityID, ActionType, NewValue, Reason, UserID, UserName)
        VALUES (?, 'REPORT', ?, 'REPORT_EMAILED', ?, ?, ?, ?)
    ");
    if ($auditStmt) {
        $auditSummary = json_encode(['recipient' => $recipient, 'cc' => $cc, 'status' => $deliveryStatus], JSON_UNESCAPED_UNICODE);
        $auditStmt->bind_param('iissis', $studyId, $emailLogId, $auditSummary, $deliveryMessage, $userId, $userName);
        $auditStmt->execute();
        $auditStmt->close();
    }
}

$conn->close();
if ($deliveryStatus !== 'success') {
    http_response_code(422);
    efficacy_email_response(false, $deliveryMessage, ['study_code' => $studyCode]);
}
efficacy_email_response(true, $deliveryMessage, ['recipient' => $recipient, 'study_code' => $studyCode]);
