<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name('BlockchainLIMS');
    session_start();
}
$sessionUserID = (int)($_SESSION['UserID'] ?? 0);
$sessionDepartment = strtolower(trim((string)($_SESSION['department'] ?? '')));
$sessionRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
$isSessionAdministrator = ($sessionUserID === 1 || $sessionDepartment === 'admin' || $sessionRole === 'admin');
if ($sessionUserID <= 0) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Your session has expired. Please sign in again.']);
    exit;
}
if (!$isSessionAdministrator) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Administrator authorization is required to assign laboratory work.']);
    exit;
}
require '../db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get JSON input
    $input = file_get_contents('php://input');
    $assignments = json_decode($input, true);

    if (!$assignments) {
        echo json_encode(['success' => false, 'message' => 'Invalid input.']);
        exit;
    }

    // Insert assignments into the database
    $stmt = $conn->prepare("INSERT INTO test_assignments (user_id, resultsID, assigned_at)
        VALUES (?, ?, NOW())  ON DUPLICATE KEY UPDATE   assigned_at = NOW(); ");
    foreach ($assignments as $userID => $tests) {
        foreach ($tests as $resultsID) {
            $stmt->bind_param('ii', $userID, $resultsID);
            if (!$stmt->execute()) {
                echo json_encode(['success' => false, 'message' => 'Failed to save assignments.']);
                exit;
            }
        }
    }

    $stmt->close();
    $conn->close();
}
 echo json_encode(['success' => true, 'message' => 'Assignments saved successfully.']);