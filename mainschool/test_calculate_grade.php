<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

$db = (new Database())->connect();

echo "=== Testing calculateGrade Function ===\n\n";

$test_percentages = [95, 80, 70, 55, 45, 35, 25, 15, 5];

foreach ($test_percentages as $pct) {
    $grade = calculateGrade($pct);
    echo "$pct% = $grade\n";
}

echo "\n=== Specific Test: 55% ===\n";
echo "55% should be ME2, got: " . calculateGrade(55) . "\n";
?>
