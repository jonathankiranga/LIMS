<?php
require_once __DIR__ . '/../db_connection.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
if ($q === '') {
    echo json_encode(['success' => false, 'message' => 'Enter a Batch Ref or Sample ID.']);
    exit;
}

$like = '%' . $q . '%';
$sql = "
    SELECT
        sh.HeaderID,
        sh.DocumentNo,
        sh.Date,
        (SELECT COUNT(DISTINCT st_count.SampleID)
         FROM sample_tests st_count
         WHERE st_count.HeaderID = sh.HeaderID) AS SampleCount,
        (SELECT COUNT(DISTINCT sr.sample_id)
         FROM sample_tests st_chemical
         INNER JOIN samples_received sr
             ON sr.sample_id = st_chemical.SampleID
            AND sr.assigned_department = 'chemical'
         WHERE st_chemical.HeaderID = sh.HeaderID) AS ChemicalReceivedCount,
        (SELECT COUNT(DISTINCT sr.sample_id)
         FROM sample_tests st_micro
         INNER JOIN samples_received sr
             ON sr.sample_id = st_micro.SampleID
            AND sr.assigned_department = 'microbiological'
         WHERE st_micro.HeaderID = sh.HeaderID) AS MicrobiologicalReceivedCount
    FROM sample_header sh
    WHERE sh.DocumentNo LIKE ?
       OR EXISTS (
            SELECT 1
            FROM sample_tests st_match
            WHERE st_match.HeaderID = sh.HeaderID
              AND st_match.SampleID LIKE ?
       )
    ORDER BY sh.HeaderID DESC
    LIMIT 30
";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to search registrations.']);
    exit;
}
$stmt->bind_param('ss', $like, $like);
$stmt->execute();
$result = $stmt->get_result();
$registrations = [];
while ($result && ($row = $result->fetch_assoc())) {
    $registrations[] = [
        'header_id' => (int)$row['HeaderID'],
        'document_no' => (string)$row['DocumentNo'],
        'date' => (string)$row['Date'],
        'sample_count' => (int)$row['SampleCount'],
        'chemical_received_count' => (int)$row['ChemicalReceivedCount'],
        'microbiological_received_count' => (int)$row['MicrobiologicalReceivedCount']
    ];
}
$stmt->close();
$conn->close();

echo json_encode(['success' => true, 'registrations' => $registrations]);
