<?php
require_once __DIR__ . '/../db_connection.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Laboratory database connection is unavailable.']);
    exit;
}

// This queue is the company-level physical-receipt queue.
// It contains registered samples that do not yet have a physical receipt.
// Department allocation is a separate downstream workflow.
$page = max(1, (int)($_GET['page'] ?? $_POST['page'] ?? 1));
$limit = (int)($_GET['limit'] ?? $_POST['limit'] ?? 20);
if (!in_array($limit, [10, 20, 50, 100], true)) $limit = 20;
$search = trim((string)($_GET['query'] ?? $_POST['query'] ?? ''));
$like = '%' . $search . '%';

$baseFrom = "
    FROM sample_tests st
    INNER JOIN sample_header sh ON sh.HeaderID = st.HeaderID
    LEFT JOIN teststandards ts ON ts.StandardID = st.StandardID
    LEFT JOIN samples_received sr ON sr.sample_id = st.SampleID
    WHERE sr.sample_id IS NULL
      AND (
          ? = ''
          OR st.SampleID LIKE ?
          OR COALESCE(st.ExternalSample, '') LIKE ?
          OR COALESCE(ts.StandardName, '') LIKE ?
          OR COALESCE(st.SKU, '') LIKE ?
          OR COALESCE(st.BatchNo, '') LIKE ?
      )
";

$countStmt = $conn->prepare("SELECT COUNT(DISTINCT st.SampleID) " . $baseFrom);
if (!$countStmt) {
    error_log('[SamplesRecievedList] Count prepare failed: ' . $conn->error);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to prepare the pending sample count.']);
    exit;
}
$countStmt->bind_param('ssssss', $search, $like, $like, $like, $like, $like);
if (!$countStmt->execute()) {
    error_log('[SamplesRecievedList] Count execute failed: ' . $countStmt->error);
    $countStmt->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to count pending samples.']);
    exit;
}
$totalRecords = 0;
$countStmt->bind_result($totalRecords);
$countStmt->fetch();
$countStmt->close();

$sql = "
    SELECT
        st.SampleID,
        COALESCE(MAX(ts.StandardName), CONCAT('Standard ', MAX(st.StandardID))) AS StandardName,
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
    error_log('[SamplesRecievedList] List prepare failed: ' . $conn->error);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to prepare the pending sample list.']);
    exit;
}
$offset = ($page - 1) * $limit;
$stmt->bind_param('ssssssii', $search, $like, $like, $like, $like, $like, $limit, $offset);
if (!$stmt->execute()) {
    error_log('[SamplesRecievedList] List execute failed: ' . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to fetch pending samples.']);
    exit;
}

$stmt->bind_result(
    $sampleId, $standardName, $sampleFileKey, $testId, $sku, $batchNo,
    $batchSize, $manufactureDate, $expDate, $externalSample, $samplingDate, $date, $headerId
);
$samples = [];
while ($stmt->fetch()) {
    $imagePath = trim((string)$sampleFileKey);
    if ($imagePath !== '' && (is_file($imagePath) || is_file(__DIR__ . '/../' . ltrim($imagePath, '/')))) {
        $fileName = basename(str_replace('\\\\', '/', $imagePath));
        $imageUrl = 'uploads/' . rawurlencode($fileName);
    } else {
        $imageUrl = '';
    }
    $samples[] = [
        'SampleID' => $sampleId,
        'StandardName' => $standardName,
        'SampleFileKey' => $imageUrl,
        'TestID' => $testId,
        'SKU' => $sku,
        'BatchNo' => $batchNo,
        'BatchSize' => $batchSize,
        'ManufactureDate' => $manufactureDate,
        'ExpDate' => $expDate,
        'ExternalSample' => $externalSample,
        'SamplingDate' => $samplingDate,
        'Date' => $date,
        'HeaderID' => $headerId
    ];
}
$stmt->close();
$conn->close();

$totalPages = max(1, (int)ceil($totalRecords / $limit));
if ($page > $totalPages) $page = $totalPages;

echo json_encode([
    'success' => true,
    'samples' => $samples,
    'total_records' => (int)$totalRecords,
    'total_pages' => $totalPages,
    'current_page' => $page,
    'records_per_page' => $limit
]);
