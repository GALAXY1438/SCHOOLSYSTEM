<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Checking exams_new Table</h2>";

try {
    // Check table structure
    echo "<h3>Table Structure:</h3>";
    $stmt = $db->query("DESCRIBE exams_new");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<pre>";
    print_r($columns);
    echo "</pre>";
    
    // Check data
    echo "<h3>Sample Data:</h3>";
    $stmt = $db->query("SELECT * FROM exams_new LIMIT 5");
    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<pre>";
    print_r($exams);
    echo "</pre>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
