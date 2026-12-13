<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Checking timetable Table</h2>";

// Check if table exists
$stmt = $db->query("SHOW TABLES LIKE 'timetable'");
$table_exists = $stmt->fetch();

if ($table_exists) {
    echo "<h3>Table Structure:</h3>";
    $stmt = $db->query("DESCRIBE timetable");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<pre>";
    print_r($columns);
    echo "</pre>";
    
    echo "<h3>Sample Data:</h3>";
    $stmt = $db->query("SELECT * FROM timetable LIMIT 5");
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<pre>";
    print_r($data);
    echo "</pre>";
} else {
    echo "<p style='color: red;'>Table 'timetable' does not exist!</p>";
}
