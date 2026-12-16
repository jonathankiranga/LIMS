<?php
/**
 * Opt-in DB integration smoke test. Uses a rollback transaction and synthetic
 * sample identifiers. Configure TAT_TEST_DB_HOST, TAT_TEST_DB_NAME,
 * TAT_TEST_DB_USER and TAT_TEST_DB_PASSWORD for a disposable test database.
 */
require_once __DIR__ . '/../functions/tat_support.php';

$host = getenv('TAT_TEST_DB_HOST');
$name = getenv('TAT_TEST_DB_NAME');
$user = getenv('TAT_TEST_DB_USER');
$password = getenv('TAT_TEST_DB_PASSWORD');
if (!$host || !$name || !$user) {
    fwrite(STDERR, "SKIP: set TAT_TEST_DB_HOST, TAT_TEST_DB_NAME, TAT_TEST_DB_USER and TAT_TEST_DB_PASSWORD." . PHP_EOL);
    exit(77);
}
$conn = new mysqli($host, $user, $password ?: '', $name);
if ($conn->connect_error) {
    fwrite(STDERR, "FAIL: database connection: " . $conn->connect_error . PHP_EOL);
    exit(1);
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+03:00'");
$sampleId = 'TAT_TEST_' . bin2hex(random_bytes(8));
$testId = random_int(100000000, 1900000000);
$headerId = random_int(100000000, 1900000000);
$quoteNo = 'TAT-TEST';
$standardId = 0;
$tatDays = 5;
try {
    $conn->begin_transaction();
    $insert = $conn->prepare("INSERT INTO sample_tat_commitments (TestID,HeaderID,SampleID,QuoteNo,StandardID,tat_days,received_at) VALUES (?,?,?,?,?,?,CURRENT_TIMESTAMP)");
    if (!$insert) throw new RuntimeException('TAT commitments schema missing: ' . $conn->error);
    $insert->bind_param('iissii', $testId, $headerId, $sampleId, $quoteNo, $standardId, $tatDays);
    if (!$insert->execute()) throw new RuntimeException('Unable to create synthetic TAT commitment: ' . $insert->error);
    $insert->close();

    $metrics = tat_evaluate_sample($conn, $sampleId);
    if (!$metrics || empty($metrics['deadline_at']) || !in_array($metrics['tat_status'], array('within_tat','approaching_deadline'), true)) {
        throw new RuntimeException('TAT deadline/status calculation did not return an active deadline.');
    }
    tat_store_runtime($conn, $metrics);

    $pause = $conn->prepare("INSERT INTO sample_tat_pauses (sample_id,paused_at,reason,paused_by) VALUES (?,CURRENT_TIMESTAMP,'automated integration smoke test','tat-test')");
    if (!$pause) throw new RuntimeException('TAT pause schema missing: ' . $conn->error);
    $pause->bind_param('s', $sampleId);
    if (!$pause->execute()) throw new RuntimeException('Unable to create synthetic pause: ' . $pause->error);
    $pause->close();

    $pausedMetrics = tat_evaluate_sample($conn, $sampleId);
    if (!$pausedMetrics || $pausedMetrics['tat_status'] !== 'paused') throw new RuntimeException('Active pause was not reflected in TAT status.');

    $resume = $conn->prepare("UPDATE sample_tat_pauses SET resumed_at=CURRENT_TIMESTAMP,resumed_by='tat-test' WHERE sample_id=? AND resumed_at IS NULL");
    $resume->bind_param('s', $sampleId);
    if (!$resume->execute() || $resume->affected_rows !== 1) throw new RuntimeException('Unable to close synthetic TAT pause.');
    $resume->close();

    $resumedMetrics = tat_evaluate_sample($conn, $sampleId);
    if (!$resumedMetrics || $resumedMetrics['tat_status'] === 'paused') throw new RuntimeException('TAT status did not resume after closing the pause.');

    $conn->rollback();
    echo "PASS: laboratory TAT schema, deadline calculation, runtime persistence, pause and resume." . PHP_EOL;
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FAIL: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $conn->close();
}
?>