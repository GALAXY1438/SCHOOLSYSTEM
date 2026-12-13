<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Checking Exams Table</h2>";

// Check if table exists
try {
    $stmt = $db->query("SHOW TABLES LIKE 'exams'");
    $table_exists = $stmt->fetch();
    
    if ($table_exists) {
        echo "<p style='color: green;'>✓ Exams table exists</p>";
        
        // Check table structure
        echo "<h3>Table Structure:</h3>";
        $stmt = $db->query("DESCRIBE exams");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "<pre>";
        print_r($columns);
        echo "</pre>";
        
        // Check data
        echo "<h3>Exams Data:</h3>";
        $stmt = $db->query("SELECT * FROM exams ORDER BY created_at DESC");
        $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($exams)) {
            echo "<p style='color: red;'>✗ No exams found in the table</p>";
        } else {
            echo "<p style='color: green;'>✓ Found " . count($exams) . " exam(s)</p>";
            echo "<pre>";
            print_r($exams);
            echo "</pre>";
        }
        
    } else {
        echo "<p style='color: red;'>✗ Exams table does not exist</p>";
        
        // Check what tables do exist
        echo "<h3>Available Tables:</h3>";
        $stmt = $db->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        echo "<pre>";
        print_r($tables);
        echo "</pre>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
