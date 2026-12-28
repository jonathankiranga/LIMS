<?php
require_once __DIR__ . '/../functions/subparameter_support.php';

function assertSameValue($expected, $actual, $message) {
    if ($expected !== $actual) {
        fwrite(STDERR, $message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

function assertThrows(callable $callback, $message) {
    try {
        $callback();
    } catch (Throwable $e) {
        return;
    }
    fwrite(STDERR, $message . ': expected an exception.' . PHP_EOL);
    exit(1);
}

$values = array('A' => 10, 'B' => 20);
$units = array('A' => 'mg/L', 'B' => 'mg/L');

assertSameValue('30.00', calculateSubparameterExpression('A + B', $values, 2, $units, 'mg/L'), 'Addition');
assertSameValue('15.00', calculateSubparameterExpression('(A + B) / 2', $values, 2, $units, 'mg/L'), 'Mean calculation');
assertSameValue('-10.00', calculateSubparameterExpression('-A', $values, 2, $units, 'mg/L'), 'Unary negative');
assertSameValue('0.50', calculateSubparameterExpression('A / B', $values, 2, $units, ''), 'Unit cancellation');

assertThrows(function() use ($values) {
    calculateSubparameterExpression('A + B', $values, 2, array('A' => 'mg/L', 'B' => 'ug/L'), 'mg/L');
}, 'Mismatched units');
assertThrows(function() use ($values, $units) {
    calculateSubparameterExpression('A / 0', $values, 2, $units, 'mg/L');
}, 'Division by zero');
assertThrows(function() use ($values, $units) {
    calculateSubparameterExpression('A + UNKNOWN', $values, 2, $units, 'mg/L');
}, 'Unknown component code');
assertThrows(function() use ($values, $units) {
    calculateSubparameterExpression('A + 1', $values, 2, $units, 'ug/L');
}, 'Parent unit mismatch');

echo "Subparameter calculation tests passed." . PHP_EOL;
