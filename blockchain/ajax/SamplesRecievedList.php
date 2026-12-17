<?php
require_once __DIR__ . '/../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

$department = strtolower(trim((string)($_GET['department'] ?? $_POST['department'] ?? '')));
$department = preg_replace('/\\s+department$/i', '', $department);
$department = preg_replace('/\\s+/', ' ', $department);
$departmentAliases = ['chemistry' => 'chemical', 'microbiology' => 'microbiological'];
$department = $departmentAliases[$department] ?? $department;
$allowedDepartments = ['chemical', 'microbiological'];
if (!in_array($department, $allowedDepartments, true)) {
    echo json_encode(['success' => false, 'message' => 'Please select a valid department.']);
    exit;
}

$page = max(1, (int)($_GET['page'] ?? $_POST['page'] ?? 1));
$limit = (int)($_GET['limit'] ?? $_POST['limit'] ?? 20);
$allowedLimits = [10, 20, 50, 100];
if (!in_array($limit, $allowedLimits, true)) {
    $limit = 20;
}
$offset = ($page - 1) * $limit;
$search = trim((string)($_GET['query'] ?? $_POST['query'] ?? ''));
$like = '%' . $search . '%';

$baseFrom = "
    FROM sample_tests st
    INNER JOIN sample_header sh ON sh.HeaderID = st.HeaderID
    INNER JOIN teststandards ts ON ts.StandardID = st.StandardID
    LEFT JOIN samples_received sr
        ON sr.sample_id = st.SampleID
       AND sr.assigned_department = ?
    WHERE sr.sample_id IS NULL
      AND (
          ? = ''
          OR st.SampleID LIKE ?
          OR ts.StandardName LIKE ?
          OR st.SKU LIKE ?
          OR st.BatchNo LIKE ?
      )
";

$countSql = "SELECT COUNT(DISTINCT st.SampleID) AS total " . $baseFrom;
$countStmt = $conn->prepare($countSql);
if (!$countStmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to prepare sample count: ' . $conn->error]);
    exit;
}
$countStmt->bind_param('ssssss', $department, $search, $like, $like, $like, $like);
if (!$countStmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to count pending samples: ' . $countStmt->error]);
    $countStmt->close();
    exit;
}
$countResult = $countStmt->get_result();
$totalRecords = (int)($countResult->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$sql = "
    SELECT
        st.SampleID,
        MAX(ts.StandardName) AS StandardName,
        MAX(st.SampleFileKey) AS SampleFileKey,
        MAX(st.TestID) AS TestID,
        MAX(st.SKU) AS SKU,
        MAX(st.BatchNo) AS BatchNo,
        MAX(st.BatchSize) AS BatchSize,
        MAX(st.ManufactureDate) AS ManufactureDate,
        MAX(st.ExpDate) AS ExpDate,
        MAX(st.ExternalSample) AS ExternalSample,
        MAX(sh.SamplingDate) AS SamplingDate,
        MAX(sh.Date) AS Date,
        MAX(st.HeaderID) AS HeaderID
    " . $baseFrom . "
    GROUP BY st.SampleID
    ORDER BY MAX(sh.HeaderID) DESC, st.SampleID DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to prepare sample list: ' . $conn->error]);
    exit;
}
$stmt->bind_param('ssssssii', $department, $search, $like, $like, $like, $like, $limit, $offset);
if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to fetch pending samples: ' . $stmt->error]);
    $stmt->close();
    exit;
}

$result = $stmt->get_result();
$samples = [];
while ($row = $result->fetch_assoc()) {
    $sampleFileKey = trim((string)($row['SampleFileKey'] ?? ''));
    if ($sampleFileKey !== '' && is_file($sampleFileKey)) {
        $fileName = basename(str_replace('\\', '/', $sampleFileKey));
        $row['SampleFileKey'] = 'uploads/' . rawurlencode($fileName);
    } else {
        $row['SampleFileKey'] = '';
    }
    $samples[] = $row;
}

$stmt->close();
$conn->close();

$totalPages = max(1, (int)ceil($totalRecords / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
}

echo json_encode([
    'success' => true,
    'samples' => $samples,
    'total_records' => $totalRecords,
    'total_pages' => $totalPages,
    'current_page' => $page,
    'records_per_page' => $limit
]);
