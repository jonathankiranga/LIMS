<?php
require_once __DIR__ . '/../functions/tat_support.php';

function tat_test_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
    echo "PASS: " . $message . PHP_EOL;
}

$calendarPolicy = array('day_count_mode' => 'calendar_days', 'timezone_name' => 'Africa/Nairobi');
$workingPolicy = array('day_count_mode' => 'working_days', 'timezone_name' => 'Africa/Nairobi');
$noHolidays = array();

$deadline = tat_calculate_deadline('2026-12-16 10:00:00', 2, $calendarPolicy, $noHolidays, 0);
tat_test_assert($deadline->format('Y-m-d H:i:s') === '2026-12-18 10:00:00', 'calendar-day deadline adds the quoted number of dates');

$deadline = tat_calculate_deadline('2026-12-18 10:00:00', 1, $workingPolicy, $noHolidays, 0);
tat_test_assert($deadline->format('Y-m-d H:i:s') === '2026-12-21 10:00:00', 'working-day deadline skips Saturday and Sunday');

$holiday = array('2026-12-21' => true);
$deadline = tat_calculate_deadline('2026-12-18 10:00:00', 1, $workingPolicy, $holiday, 0);
tat_test_assert($deadline->format('Y-m-d H:i:s') === '2026-12-22 10:00:00', 'working-day deadline skips configured public holidays');

$deadline = tat_calculate_deadline('2026-12-16 10:00:00', 1, $calendarPolicy, $noHolidays, 3600);
tat_test_assert($deadline->format('Y-m-d H:i:s') === '2026-12-17 11:00:00', 'authorised pause duration extends the deadline');

tat_test_assert(tat_is_working_date(new DateTimeImmutable('2026-12-18'), $noHolidays), 'Friday is a working date');
tat_test_assert(!tat_is_working_date(new DateTimeImmutable('2026-12-19'), $noHolidays), 'Saturday is not a working date');
tat_test_assert(!tat_is_working_date(new DateTimeImmutable('2026-12-21'), $holiday), 'configured holiday is not a working date');

echo "All TAT calculation tests passed." . PHP_EOL;
?>