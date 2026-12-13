<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Tables with 'parent' in name ===\n\n";
    
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($tables as $table) {
        if (stripos($table, 'parent') !== false) {
            echo $table . "\n";
            
            // Show structure
            $result = $db->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($result as $col) {
                echo "  - " . $col['Field'] . " (" . $col['Type'] . ")\n";
            }
            echo "\n";
        }
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
