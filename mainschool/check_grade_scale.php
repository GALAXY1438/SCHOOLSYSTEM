<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "=== Current Grade Scale Configuration ===\n\n";

$grades = $db->query("SELECT * FROM grade_scale ORDER BY min_percentage DESC")->fetchAll(PDO::FETCH_ASSOC);

foreach ($grades as $g) {
    echo $g['grade_code'] . ": " . $g['min_percentage'] . "% - " . $g['max_percentage'] . "% (" . $g['grade_name'] . ")\n";
}

echo "\n=== Testing 55% ===\n";
foreach ($grades as $g) {
    if (55 >= $g['min_percentage'] && 55 <= $g['max_percentage']) {
        echo "55% falls into: " . $g['grade_code'] . " (" . $g['grade_name'] . ")\n";
        break;
    }
}
?>
