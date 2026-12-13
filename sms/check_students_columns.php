<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== students table structure ===\n\n";
    
    $result = $db->query("DESCRIBE students")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($result as $col) {
        echo $col['Field'] . " - " . $col['Type'] . "\n";
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
