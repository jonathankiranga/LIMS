<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/functions/efficacy_report_support.php';

$userId = (int)($_SESSION['UserID'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo 'Your session has expired. Please sign in again.';
    exit;
}
if (!efficacy_user_can_access_menu($conn, $userId, 'efficacy_reports.php') && $userId !== 1) {
    http_response_code(403);
    echo 'You are not authorised to access efficacy reports.';
    exit;
}

try {
    $studyId = (int)($_GET['study_id'] ?? 0);
    $data = efficacy_get_study_report_data($conn, $studyId);
} catch (Throwable $throwable) {
    http_response_code(404);
    echo '<div style="font-family:Arial;padding:20px;color:#991b1b;">' . efficacy_h($throwable->getMessage()) . '</div>';
    exit;
}
$study = $data['study'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Antimicrobial Efficacy Report — <?= efficacy_h($study['StudyCode']) ?></title>
<style>
body{font-family:Arial,Helvetica,sans-serif;color:#1f2937;margin:0;background:#f1f5f9}
.report-toolbar{display:flex;justify-content:space-between;align-items:center;gap:10px;max-width:1050px;margin:16px auto;padding:0 14px}
.report-toolbar a,.report-toolbar button{border:1px solid #cbd5e1;border-radius:5px;background:#fff;color:#334155;padding:8px 12px;text-decoration:none;cursor:pointer;font-size:13px}
.report-sheet{max-width:1050px;margin:0 auto 24px;background:#fff;padding:22px;box-shadow:0 2px 12px rgba(15,23,42,.08)}
.report-sheet h1{margin:0 0 6px;font-size:21px;color:#17365d}
.report-sheet table{width:100%;border-collapse:collapse}
.report-sheet td,.report-sheet th{border:1px solid #cbd5e1;padding:6px 7px;text-align:left;font-size:12px}
.report-sheet th{background:#e8eef6}
@media print{body{background:#fff}.report-toolbar{display:none}.report-sheet{box-shadow:none;margin:0;max-width:none;padding:0}}
</style>
</head>
<body>
<div class="report-toolbar">
  <a href="efficacy_reports.php">← Back to Efficacy Reports</a>
  <div>
    <button type="button" onclick="window.print()">Print report</button>
    <button type="button" onclick="window.location.href='efficacy_reports.php'">Email PDF</button>
  </div>
</div>
<main class="report-sheet">
<?= efficacy_render_report_html($data) ?>
</main>
</body>
</html>
<?php $conn->close(); ?>
