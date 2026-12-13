<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h3>Checking School Settings Signature:</h3>";

$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<pre>";
echo "School Signature: " . ($school['school_signature'] ?? 'NULL') . "\n";
echo "Principal Signature: " . ($school['principal_signature'] ?? 'NULL') . "\n";
echo "\n";

if (!empty($school['school_signature'])) {
    echo "School signature file exists: " . (file_exists($school['school_signature']) ? 'YES' : 'NO') . "\n";
    echo "Full path: " . $school['school_signature'] . "\n";
}

if (!empty($school['principal_signature'])) {
    echo "Principal signature file exists: " . (file_exists($school['principal_signature']) ? 'YES' : 'NO') . "\n";
    echo "Full path: " . $school['principal_signature'] . "\n";
}

echo "</pre>";

echo "<h4>All school settings:</h4>";
echo "<pre>";
print_r($school);
echo "</pre>";
?>
